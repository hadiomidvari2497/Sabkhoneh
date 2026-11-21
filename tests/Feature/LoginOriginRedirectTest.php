<?php

namespace Tests\Feature;

use App\Services\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ورود از بازار در بازار می‌ماند؛ ورود از جاهای دیگر مثل قبل به پنل مدیریت ساختمان می‌رود. */
class LoginOriginRedirectTest extends TestCase
{
    use RefreshDatabase;

    private const MOBILE = '09123456789';

    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new class implements SmsGateway {
            public array $sent = [];

            public function send(string $mobile, string $text, ?string $templateKey = null, array $templateVars = []): string
            {
                $this->sent[] = [$mobile, $text];

                return 'fake';
            }
        };
        $this->app->instance(SmsGateway::class, $this->gateway);
    }

    private function code(): string
    {
        $this->post(route('login.otp'), ['mobile' => self::MOBILE]);
        preg_match('/\d{6}/', end($this->gateway->sent)[1], $m);

        return $m[0];
    }

    public function test_login_link_from_the_market_remembers_the_origin(): void
    {
        $this->get(route('login', ['from' => 'market']))
            ->assertOk()
            ->assertSessionHas('login_origin', 'market');
    }

    public function test_market_origin_logs_in_and_lands_on_the_market(): void
    {
        $code = $this->code();

        $this->withSession(['otp_mobile' => self::MOBILE, 'login_origin' => 'market'])
            ->post(route('login.otp.verify'), ['code' => $code])
            ->assertRedirect(route('properties.index'));

        $this->assertAuthenticated();
    }

    public function test_login_without_origin_still_goes_to_the_building_panel(): void
    {
        $code = $this->code();

        $this->withSession(['otp_mobile' => self::MOBILE])
            ->post(route('login.otp.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));
    }

    public function test_visiting_the_login_page_fresh_clears_a_stale_market_origin(): void
    {
        $this->withSession(['login_origin' => 'market'])
            ->get(route('login'))
            ->assertOk()
            ->assertSessionMissing('login_origin');
    }

    public function test_origin_survives_the_code_step_of_a_login_in_progress(): void
    {
        $this->withSession(['login_origin' => 'market', 'otp_mobile' => self::MOBILE])
            ->get(route('login'))
            ->assertOk()
            ->assertSessionHas('login_origin', 'market');
    }

    public function test_market_redirect_param_returns_the_user_to_that_listing_page(): void
    {
        $this->get(route('login', ['redirect' => url('/properties/12?tab=photos')]))
            ->assertSessionHas('login_origin', 'market')
            ->assertSessionHas('url.intended', '/properties/12?tab=photos');

        $code = $this->code();

        $this->withSession(['otp_mobile' => self::MOBILE, 'login_origin' => 'market', 'url.intended' => '/properties/12?tab=photos'])
            ->post(route('login.otp.verify'), ['code' => $code])
            ->assertRedirect(url('/properties/12?tab=photos'));
    }

    public function test_guest_who_opened_a_protected_market_page_stays_in_the_market_after_login(): void
    {
        $this->withSession(['url.intended' => url('/properties/create')])
            ->get(route('login'))
            ->assertSessionHas('login_origin', 'market');

        $code = $this->code();

        $this->withSession(['otp_mobile' => self::MOBILE, 'url.intended' => url('/properties/create')])
            ->post(route('login.otp.verify'), ['code' => $code])
            ->assertRedirect(url('/properties/create'));
    }

    public function test_foreign_or_non_market_redirect_targets_are_ignored(): void
    {
        foreach ([
            'https://evil.example/properties/1',
            '//evil.example/properties/1',
            '/\\evil.example/properties/1',
            'javascript:alert(1)',
            '/dashboard',
            '/admin/plans',
            '/properties/../dashboard',
        ] as $target) {
            $this->get(route('login', ['redirect' => $target]))
                ->assertOk()
                ->assertSessionMissing('url.intended')
                ->assertSessionMissing('login_origin');
        }
    }
}
