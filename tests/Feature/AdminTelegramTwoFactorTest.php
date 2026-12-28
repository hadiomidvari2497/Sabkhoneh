<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BaleConnection;
use App\Services\Sms\SmsGateway;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTelegramTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        config(['telegram.bot_token' => 'test-token', 'bale.bot_token' => 'bale-test-token', 'bale.bot_username' => 'sabkhoneh_bot']);
        $this->gateway = new class implements SmsGateway {
            public array $sent = [];
            public function send(string $mobile, string $text, ?string $templateKey = null, array $templateVars = []): string
            {
                $this->sent[] = [$mobile, $text];
                return 'fake-sms';
            }
        };
        $this->app->instance(SmsGateway::class, $this->gateway);
    }

    private function admin(array $attributes = []): AdminUser
    {
        static $number = 0;
        $number++;
        return AdminUser::create($attributes + [
            'username' => 'telegram-admin-'.$number,
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
            'two_factor_enabled' => true,
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_telegram_enabled' => true,
            'telegram_chat_id' => '998877',
            'telegram_verified_at' => now(),
        ]);
    }


    public function test_admin_can_complete_two_factor_login_using_bale_when_account_is_linked(): void
    {
        $code = null;
        Http::fake(['https://tapi.bale.ai/*' => function ($request) use (&$code) {
            preg_match('/کد تأیید: (\d{6})/', (string) ($request->data()['text'] ?? ''), $matches);
            $code = $matches[1] ?? null;

            return Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200);
        }]);

        $admin = $this->admin([
            'two_factor_telegram_enabled' => false,
            'telegram_chat_id' => null,
            'telegram_verified_at' => null,
        ]);
        BaleConnection::create([
            'connectable_type' => AdminUser::class,
            'connectable_id' => $admin->id,
            'chat_id' => 'bale-admin-chat-123',
            'connected_at' => now(),
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->get(route('admin.two-factor.challenge'))->assertOk()
            ->assertSee('پیامک، تلگرام یا بله')
            ->assertSee('ارسال از طریق بله');
        $this->post(route('admin.two-factor.bale.request'))->assertRedirect();
        $this->assertNotNull($code);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'tapi.bale.ai')
            && ($request->data()['chat_id'] ?? null) === 'bale-admin-chat-123');
        $this->assertSame([], $this->gateway->sent);

        $this->post(route('admin.two-factor.otp.verify'), ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_admin_without_linked_bale_account_does_not_see_bale_login_option(): void
    {
        $admin = $this->admin([
            'two_factor_telegram_enabled' => false,
            'telegram_chat_id' => null,
            'telegram_verified_at' => null,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->get(route('admin.two-factor.challenge'))->assertOk()
            ->assertDontSee('ارسال از طریق بله');
        $this->post(route('admin.two-factor.bale.request'))->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_complete_two_factor_login_using_telegram_without_mobile(): void
    {
        $code = null;
        Http::fake(['https://api.telegram.org/*' => function ($request) use (&$code) {
            preg_match('/کد تأیید: (\d{6})/', (string) ($request->data()['text'] ?? ''), $matches);
            $code = $matches[1] ?? null;
            return Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200);
        }]);

        $admin = $this->admin();
        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->get(route('admin.two-factor.challenge'))->assertOk()->assertSee('پیامک، تلگرام یا بله')->assertSee('ارسال از طریق تلگرام');
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertNotNull($code);
        $this->post(route('admin.two-factor.otp.verify'), ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_selected_telegram_channel_sends_only_to_telegram_when_both_channels_are_enabled(): void
    {
        $telegramCode = null;
        Http::fake(['https://api.telegram.org/*' => function ($request) use (&$telegramCode) {
            preg_match('/کد تأیید: (\\d{6})/', (string) ($request->data()['text'] ?? ''), $matches);
            $telegramCode = $matches[1] ?? null;
            return Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200);
        }]);

        $admin = $this->admin([
            'mobile' => '09123456789',
            'mobile_verified_at' => now(),
            'two_factor_sms_enabled' => true,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->get(route('admin.two-factor.challenge'))->assertOk()
            ->assertSee('پیامک، تلگرام یا بله')
            ->assertSee('ارسال از طریق پیامک')
            ->assertSee('ارسال از طریق تلگرام');
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertNotNull($telegramCode);
        $this->assertSame([], $this->gateway->sent);

        $this->post(route('admin.two-factor.otp.verify'), ['code' => $telegramCode])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_selected_sms_channel_sends_only_sms_when_telegram_is_also_enabled(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'should not be called'], 503)]);
        $admin = $this->admin([
            'mobile' => '09123456789',
            'mobile_verified_at' => now(),
            'two_factor_sms_enabled' => true,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->post(route('admin.two-factor.sms.request'))->assertRedirect();
        $this->assertCount(1, $this->gateway->sent);
        Http::assertNothingSent();

        preg_match('/\\b(\\d{6})\\b/', $this->gateway->sent[0][1], $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->post(route('admin.two-factor.otp.verify'), ['code' => $matches[1]])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_selected_telegram_channel_does_not_fall_back_to_sms_when_delivery_fails(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'unavailable'], 503)]);
        $admin = $this->admin([
            'mobile' => '09123456789',
            'mobile_verified_at' => now(),
            'two_factor_sms_enabled' => true,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->post(route('admin.two-factor.telegram.request'))
            ->assertRedirect()
            ->assertSessionHasErrors('otp_code');
        $this->assertCount(0, $this->gateway->sent);
    }
}
