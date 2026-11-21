<?php

namespace Tests\Feature;

use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\SmsLog;
use App\Models\SmsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminSmsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $perms): AdminUser
    {
        static $n = 0; $n++;
        $u = AdminUser::create(['username' => "sms{$n}", 'password' => 'secret-pass-1', 'status' => 'active', 'is_super' => false]);
        $r = AdminRole::create(['name' => "smsrole{$n}"]);
        $r->syncPermissions($perms);
        $u->roles()->attach($r->id);

        return $u;
    }

    private function sup(): AdminUser
    {
        return $this->admin(['sms.settings', 'sms.logs', 'sms.broadcast']);
    }

    private function payload(array $o = []): array
    {
        return $o + [
            'name' => 'اپراتور تست', 'method' => 'POST', 'number_format' => 'local',
            'url' => 'https://api.example.com/send', 'body_type' => 'form',
            'body' => "to={{mobile}}\ntext={{message}}\nkey={{api_key}}",
            'params' => [['name' => 'api_key', 'value' => 'TOPSECRET', 'secret' => '1']],
            'timeout' => 10, 'is_active' => 1,
        ];
    }

    private function make(array $o = []): SmsProvider
    {
        $this->actingAs($this->sup(), 'admin')->post(route('admin.sms.providers.store'), $this->payload($o))->assertSessionHasNoErrors();

        return SmsProvider::latest('id')->first();
    }

    public function test_permissions_required(): void
    {
        $this->actingAs($this->admin(['plans.manage']), 'admin');
        $this->get(route('admin.sms.providers.index'))->assertForbidden();
        $this->get(route('admin.sms.logs.index'))->assertForbidden();
        $this->get(route('admin.sms.broadcast.index'))->assertForbidden();
    }

    public function test_pages_render(): void
    {
        $this->actingAs($this->sup(), 'admin');
        $this->get(route('admin.sms.providers.index'))->assertOk();
        $this->get(route('admin.sms.providers.create'))->assertOk()->assertSee('کاوه');
        $this->get(route('admin.sms.logs.index'))->assertOk();
        $this->get(route('admin.sms.broadcast.index'))->assertOk()->assertSee('ارسال پیامک انبوه');
    }

    public function test_store_encrypts_and_edit_does_not_leak_secret(): void
    {
        $p = $this->make();
        $this->assertStringNotContainsString('TOPSECRET', (string) \DB::table('sms_providers')->value('config'));
        $this->get(route('admin.sms.providers.edit', $p->id))->assertOk()->assertDontSee('TOPSECRET');
    }

    public function test_blank_secret_keeps_old_value(): void
    {
        $p = $this->make();
        $pl = $this->payload(['name' => 'جدید', 'params' => [['name' => 'api_key', 'value' => '', 'secret' => '1']]]);
        $this->put(route('admin.sms.providers.update', $p->id), $pl)->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('TOPSECRET', $p->settings()['params'][0]['value']);
        $this->assertSame('جدید', $p->name);
    }

    public function test_validation(): void
    {
        $this->actingAs($this->sup(), 'admin');
        $this->post(route('admin.sms.providers.store'), $this->payload(['body' => 'x={{nope}}']))->assertSessionHasErrors();
        $this->post(route('admin.sms.providers.store'), $this->payload(['url' => 'ftp://x.com/a']))->assertSessionHasErrors('url');
        $this->post(route('admin.sms.providers.store'), $this->payload(['body_type' => 'json', 'body' => '{bad']))->assertSessionHasErrors();
        $this->post(route('admin.sms.providers.store'), $this->payload(['is_active' => 0, 'is_default' => 1]))->assertSessionHasErrors();
        $this->assertSame(0, SmsProvider::count());
    }

    public function test_default_switch_and_toggle(): void
    {
        $a = $this->make(['name' => 'A', 'is_default' => 1]);
        $b = $this->make(['name' => 'B']);
        $this->post(route('admin.sms.providers.default', $b->id));
        $this->assertFalse($a->fresh()->is_default);
        $this->assertTrue($b->fresh()->is_default);
        $this->post(route('admin.sms.providers.toggle', $b->id));
        $this->assertFalse($b->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_default);
    }

    public function test_test_send_success_and_failure(): void
    {
        $p = $this->make();
        Http::fake(['api.example.com/*' => Http::sequence()->push('{"ok":1}', 200)->push('err', 500)]);
        $this->post(route('admin.sms.providers.test', $p->id), ['mobile' => '09123456789', 'message' => 'سلام'])
            ->assertSessionHas('sms_test', fn ($t) => $t['ok'] === true);
        $this->assertTrue($p->fresh()->last_test_ok);
        $this->assertDatabaseHas('sms_logs', ['template_key' => 'admin_test']);

        $this->post(route('admin.sms.providers.test', $p->id), ['mobile' => '09123456789'])
            ->assertSessionHas('sms_test', fn ($t) => $t['ok'] === false);
        $this->assertFalse($p->fresh()->last_test_ok);
    }

    public function test_logs_filter_and_csv_sanitized(): void
    {
        $this->actingAs($this->sup(), 'admin');
        SmsLog::create(['mobile' => '09120000001', 'body' => '=HYPERLINK("x")', 'status' => 'sent', 'template_key' => 'otp']);
        SmsLog::create(['mobile' => '09120000002', 'body' => 'b', 'status' => 'failed', 'template_key' => 'otp', 'error' => 'boom']);
        $this->get(route('admin.sms.logs.index', ['status' => 'failed']))->assertOk()->assertSee('09120000002')->assertDontSee('09120000001');
        $csv = $this->get(route('admin.sms.logs.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
    public function test_bulk_broadcast_preview_and_queue_only_active_verified_users(): void
    {
        $provider = $this->make(['is_default' => 1]);
        $provider->update(['last_test_ok' => true]);
        $this->actingAs($this->sup(), 'admin');

        $verified = \App\Models\User::create(['mobile' => '09120000011', 'mobile_verified_at' => now(), 'status' => 'active']);
        \App\Models\User::create(['mobile' => '09120000012', 'mobile_verified_at' => null, 'status' => 'active']);
        \App\Models\User::create(['mobile' => '09120000013', 'mobile_verified_at' => now(), 'status' => 'inactive']);

        $this->get(route('admin.sms.broadcast.index'))
            ->assertOk()
            ->assertSee('۱', false)
            ->assertSee('ارسال پیامک انبوه');

        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('admin.sms.broadcast.send'), [
            'message' => 'سلام؛ این یک اطلاع‌رسانی از صابخونه است.',
            'expected_count' => 1,
            'recipient_mode' => 'all',
            'confirmation' => 'ارسال',
            'authorized' => '1',
        ])->assertRedirect(route('admin.sms.broadcast.index'));

        $this->assertDatabaseHas('sms_logs', [
            'user_id' => $verified->id,
            'mobile' => '09120000011',
            'template_key' => 'admin_broadcast',
            'status' => 'queued',
        ]);
        $this->assertDatabaseMissing('sms_logs', ['mobile' => '09120000012']);
        $this->assertDatabaseMissing('sms_logs', ['mobile' => '09120000013']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendSmsJob::class, 1);
    }

    public function test_bulk_broadcast_requires_confirmed_count_and_tested_provider(): void
    {
        $this->actingAs($this->sup(), 'admin');
        \App\Models\User::create(['mobile' => '09120000021', 'mobile_verified_at' => now(), 'status' => 'active']);

        $this->post(route('admin.sms.broadcast.send'), [
            'message' => 'پیام تست', 'expected_count' => 99, 'recipient_mode' => 'all', 'confirmation' => 'ارسال', 'authorized' => '1',
        ])->assertSessionHasErrors('expected_count');

        $provider = $this->make(['is_default' => 1]);
        $provider->update(['last_test_ok' => false]);
        $this->post(route('admin.sms.broadcast.send'), [
            'message' => 'پیام تست', 'expected_count' => 1, 'recipient_mode' => 'all', 'confirmation' => 'ارسال', 'authorized' => '1',
        ])->assertSessionHasErrors('provider');
        $this->assertSame(0, SmsLog::where('template_key', 'admin_broadcast')->count());
    }


    public function test_bulk_broadcast_can_be_scheduled_and_cancelled(): void
    {
        $provider = $this->make(['is_default' => 1]);
        $provider->update(['last_test_ok' => true]);
        $this->actingAs($this->sup(), 'admin');

        $user = \App\Models\User::create([
            'mobile' => '09120000031',
            'mobile_verified_at' => now(),
            'status' => 'active',
        ]);
        $when = now()->addHours(2);

        $this->post(route('admin.sms.broadcast.schedule'), [
            'message' => 'اطلاع‌رسانی زمان‌بندی‌شده',
            'expected_count' => 1,
            'recipient_mode' => 'selected',
            'recipient_ids' => [$user->id],
            'date' => \App\Support\JalaliDate::format($when),
            'time' => $when->format('H:i'),
            'confirmation' => 'زمان‌بندی',
            'authorized' => '1',
        ])->assertRedirect(route('admin.sms.broadcast.index'));

        $broadcast = \App\Models\SmsBroadcast::latest('id')->first();
        $this->assertNotNull($broadcast);
        $this->assertSame('pending', $broadcast->status);
        $this->assertSame(1, $broadcast->recipient_count);
        $this->assertSame($user->id, $broadcast->recipients[0]['user_id']);

        $this->delete(route('admin.sms.broadcast.cancel', $broadcast))
            ->assertRedirect(route('admin.sms.broadcast.index'));
        $this->assertSame('cancelled', $broadcast->fresh()->status);
    }

    public function test_due_scheduled_broadcast_dispatches_only_at_due_time(): void
    {
        $provider = $this->make(['is_default' => 1]);
        $provider->update(['last_test_ok' => true]);
        $this->actingAs($this->sup(), 'admin');

        \App\Models\User::create([
            'mobile' => '09120000041',
            'mobile_verified_at' => now(),
            'status' => 'active',
        ]);

        $broadcast = \App\Models\SmsBroadcast::create([
            'admin_user_id' => auth('admin')->id(),
            'message' => 'پیامک سر موعد',
            'recipients' => [['user_id' => null, 'mobile' => '09120000041']],
            'recipient_count' => 1,
            'scheduled_at' => now()->subMinute(),
            'status' => 'pending',
        ]);

        \Illuminate\Support\Facades\Queue::fake();
        $this->artisan('sms:broadcasts:dispatch')->assertExitCode(0);

        $this->assertSame('completed', $broadcast->fresh()->status);
        $this->assertSame(1, $broadcast->fresh()->queued_count);
        $this->assertDatabaseHas('sms_logs', [
            'mobile' => '09120000041',
            'template_key' => 'admin_broadcast',
            'status' => 'queued',
        ]);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendSmsJob::class, 1);
    }

    public function test_admin_can_search_and_send_to_selected_users_only(): void
    {
        $provider = $this->make(['is_default' => 1]);
        $provider->update(['last_test_ok' => true]);
        $this->actingAs($this->sup(), 'admin');
        $chosen = \App\Models\User::create(['first_name' => 'علی', 'last_name' => 'رضایی', 'mobile' => '09120000051', 'mobile_verified_at' => now(), 'status' => 'active']);
        \App\Models\User::create(['first_name' => 'رضا', 'last_name' => 'محمدی', 'mobile' => '09120000052', 'mobile_verified_at' => now(), 'status' => 'active']);
        $this->get(route('admin.sms.broadcast.recipients', ['q' => 'علی']))
            ->assertOk()->assertJsonPath('data.0.id', $chosen->id)->assertJsonPath('data.0.mobile', '09120000051');
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('admin.sms.broadcast.send'), [
            'message' => 'پیام اختصاصی برای یک کاربر',
            'expected_count' => 1,
            'recipient_mode' => 'selected',
            'recipient_ids' => [$chosen->id],
            'confirmation' => 'ارسال',
            'authorized' => '1',
        ])->assertRedirect(route('admin.sms.broadcast.index'));
        $this->assertDatabaseHas('sms_logs', ['user_id' => $chosen->id, 'mobile' => '09120000051', 'template_key' => 'admin_broadcast']);
        $this->assertDatabaseMissing('sms_logs', ['mobile' => '09120000052', 'template_key' => 'admin_broadcast']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendSmsJob::class, 1);
    }


    public function test_recipient_search_handles_persian_digits_and_arabic_letters(): void
    {
        $this->actingAs($this->sup(), 'admin');
        $u = \App\Models\User::create(['first_name' => 'كيان', 'last_name' => 'رضایی', 'mobile' => '+989120000077', 'mobile_verified_at' => now(), 'status' => 'active']);
        foreach (['۰۹۱۲۰۰۰۰۰۷۷', '09120000077', '9120000077', 'کیان', 'كيان'] as $q) {
            $this->get(route('admin.sms.broadcast.recipients', ['q' => $q]))
                ->assertOk()->assertJsonPath('data.0.id', $u->id)->assertJsonPath('data.0.mobile', '09120000077');
        }
    }

    public function test_recipient_search_without_query_lists_eligible_users(): void
    {
        $this->actingAs($this->sup(), 'admin');
        $a = \App\Models\User::create(['first_name' => 'الف', 'mobile' => '09120000091', 'mobile_verified_at' => now(), 'status' => 'active']);
        \App\Models\User::create(['first_name' => 'ب', 'mobile' => '09120000092', 'mobile_verified_at' => null, 'status' => 'active']);
        $this->get(route('admin.sms.broadcast.recipients'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
    }
}
