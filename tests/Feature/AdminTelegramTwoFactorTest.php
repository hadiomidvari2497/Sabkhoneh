<?php

namespace Tests\Feature;

use App\Models\AdminUser;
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
        config(['telegram.bot_token' => 'test-token']);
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
        $this->get(route('admin.two-factor.challenge'))->assertOk()->assertSee('تلگرام')->assertDontSee('ارسال کد به تلگرام و پیامک');
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertNotNull($code);
        $this->post(route('admin.two-factor.telegram.verify'), ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_same_two_factor_code_is_sent_to_telegram_and_sms_when_both_are_enabled(): void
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
        $this->get(route('admin.two-factor.challenge'))->assertOk()->assertSee('تلگرام')->assertSee('پیامک');
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertNotNull($telegramCode);
        $this->assertCount(1, $this->gateway->sent);
        preg_match('/\\b(\\d{6})\\b/', $this->gateway->sent[0][1], $smsMatches);
        $this->assertSame($telegramCode, $smsMatches[1] ?? null);

        $this->post(route('admin.two-factor.sms.verify'), ['code' => $telegramCode])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_sms_is_sent_even_when_telegram_delivery_fails_and_code_remains_usable(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'unavailable'], 503)]);
        $admin = $this->admin([
            'mobile' => '09123456789',
            'mobile_verified_at' => now(),
            'two_factor_sms_enabled' => true,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertCount(1, $this->gateway->sent);
        preg_match('/\\b(\\d{6})\\b/', $this->gateway->sent[0][1], $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->post(route('admin.two-factor.sms.verify'), ['code' => $matches[1]])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_sms_is_used_only_when_telegram_delivery_fails(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'unavailable'], 503)]);
        $admin = $this->admin([
            'mobile' => '09123456789',
            'mobile_verified_at' => now(),
            'two_factor_sms_enabled' => true,
        ]);

        $this->post(route('admin.login.submit'), ['username' => $admin->username, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->post(route('admin.two-factor.telegram.request'))->assertRedirect();
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame('09123456789', $this->gateway->sent[0][0]);
    }
}
