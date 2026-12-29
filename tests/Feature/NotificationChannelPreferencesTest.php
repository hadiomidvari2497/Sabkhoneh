<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BaleConnection;
use App\Models\User;
use App\Services\AdminTelegramService;
use App\Services\NotificationChannelPreferences;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationChannelPreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bale.bot_token' => 'test-bale-token',
            'bale.bot_username' => 'sabkhoneh_bot',
            'sms.driver' => 'log',
            'sms.queue' => false,
            'telegram.bot_token' => 'test-telegram-token',
        ]);
        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2]]),
        ]);
    }

    public function test_user_and_admin_can_store_independent_notification_channel_preferences(): void
    {
        $user = User::create(['mobile' => '09123456789', 'status' => 'active']);
        $admin = AdminUser::create(['username' => 'channel-admin', 'password' => 'secret-pass-1', 'status' => 'active']);
        $service = app(NotificationChannelPreferences::class);

        $service->save($user, ['task_created' => ['sms', 'bale']]);
        $service->save($admin, ['admin_alert' => 'bale']);

        $this->assertSame('both', $service->channel($user->fresh(), 'task_created'));
        $this->assertSame(['sms', 'bale'], $service->channels($user->fresh(), 'task_created'));
        $this->assertSame('bale', $service->channel($admin->fresh(), 'admin_alert'));
        $this->assertSame('telegram', $service->channel($admin->fresh(), 'admin_alert_unknown'));
        $this->assertSame('sms', $service->channel($user->fresh(), 'receipt_approved'));
    }

    public function test_bale_only_preference_sends_through_bale_without_attempting_sms(): void
    {
        $user = User::create(['mobile' => '09123456780', 'status' => 'active']);
        $user->forceFill(['notification_channels' => ['task_created' => 'bale']])->save();
        BaleConnection::create([
            'connectable_type' => User::class, 'connectable_id' => $user->id,
            'chat_id' => '123456789', 'connected_at' => now(),
        ]);

        $log = app(SmsSender::class)->sendTemplate('task_created', $user->mobile, ['title' => 'تست', 'number' => '42'], $user->id);

        $this->assertSame('sent', $log->fresh()->status);
        $this->assertSame('Bale', $log->fresh()->gateway);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && $request['chat_id'] === '123456789'
            && str_contains($request['text'], 'تست'));
        Http::assertSentCount(1);
    }

    public function test_failed_sms_falls_back_to_bale_even_when_bale_was_not_selected_for_that_alert(): void
    {
        $user = User::create(['mobile' => '09123456781', 'status' => 'active']);
        BaleConnection::create([
            'connectable_type' => User::class, 'connectable_id' => $user->id,
            'chat_id' => '987654321', 'connected_at' => now(),
        ]);

        $log = app(SmsSender::class)->sendTemplate('task_created', $user->mobile, ['title' => 'تست', 'number' => '43'], $user->id);

        $this->assertSame('failed', $log->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && $request['chat_id'] === '987654321');
    }

    public function test_admin_test_notification_uses_every_selected_channel_and_only_targets_that_admin(): void
    {
        $admin = AdminUser::create([
            'username' => 'multi-channel-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
            'telegram_chat_id' => 'telegram-chat-123',
            'telegram_verified_at' => now(),
            'notification_channels' => ['admin_alert' => ['telegram', 'bale']],
        ]);
        BaleConnection::create([
            'connectable_type' => AdminUser::class,
            'connectable_id' => $admin->id,
            'chat_id' => 'bale-chat-456',
            'connected_at' => now(),
        ]);

        app(AdminTelegramService::class)->sendTestToAdmin($admin);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && ($request['chat_id'] ?? null) === 'telegram-chat-123'
            && str_contains((string) ($request['text'] ?? ''), 'اعلان آزمایشی'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'tapi.bale.ai')
            && ($request['chat_id'] ?? null) === 'bale-chat-456'
            && str_contains((string) ($request['text'] ?? ''), 'اعلان آزمایشی'));
        Http::assertSentCount(2);
    }


    public function test_user_can_open_dedicated_notification_settings_and_save_preferences_there(): void
    {
        $user = User::create(['mobile' => '09123456783', 'status' => 'active']);

        $this->actingAs($user)
            ->get(route('profile.notification-channels.edit'))
            ->assertOk()
            ->assertSee('تنظیمات کانال دریافت اعلان‌ها')
            ->assertSee('task_created');

        $this->actingAs($user)
            ->post(route('profile.notification-channels'), [
                'channels' => ['task_created' => ['sms', 'bale']],
            ])
            ->assertRedirect(route('profile.notification-channels.edit'));

        $this->assertSame(
            ['sms', 'bale'],
            app(NotificationChannelPreferences::class)->channels($user->fresh(), 'task_created')
        );
    }


    public function test_admin_can_open_the_dedicated_notification_settings_page(): void
    {
        $admin = AdminUser::create([
            'username' => 'notification-settings-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.account.notification-channels'))
            ->assertOk()
            ->assertSee('تنظیمات کانال دریافت اعلان‌ها')
            ->assertSee('تلگرام')
            ->assertSee('پیامک')
            ->assertSee('بله')
            ->assertSee('ارسال اعلان آزمایشی')
            ->assertSee(route('admin.account.notification-channels.test'), false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.account.bale'))
            ->assertOk()
            ->assertDontSee('ارسال آزمایشی اعلان');
    }

    public function test_admin_test_notification_action_redirects_to_notification_settings_page(): void
    {
        $admin = AdminUser::create([
            'username' => 'notification-test-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
            'telegram_chat_id' => 'telegram-chat-789',
            'telegram_verified_at' => now(),
            'notification_channels' => ['admin_alert' => ['telegram']],
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.account.notification-channels.test'))
            ->assertRedirect(route('admin.account.notification-channels'))
            ->assertSessionHas('status');
    }

}
