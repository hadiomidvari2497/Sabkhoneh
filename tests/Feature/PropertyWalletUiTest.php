<?php

namespace Tests\Feature;

use App\Models\PropertyListingCreditTransaction;
use App\Models\PropertyListingPackageOrder;
use App\Models\PropertyListingSubscription;
use App\Models\PropertyListingSubscriptionOrder;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyWalletUiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'mobile' => '09120000881',
            'first_name' => 'کاربر',
            'last_name' => 'کیف پول',
            'status' => 'active',
            'profile_completed_at' => now(),
        ]);

        SiteSetting::set('property_listings.packages', [
            ['quantity' => 2, 'price' => 80000, 'active' => true],
            ['quantity' => 10, 'price' => 300000, 'active' => true],
            ['quantity' => 30, 'price' => 750000, 'active' => true],
        ]);
        SiteSetting::set('property_listings.subscription_plans', [
            ['key' => 'monthly', 'name' => 'یک‌ماهه', 'duration_days' => 30, 'price' => 290000, 'description' => 'ثبت و تمدید آگهی', 'active' => true],
            ['key' => 'yearly', 'name' => 'یک‌ساله', 'duration_days' => 365, 'price' => 2400000, 'description' => 'مناسب مشاوران', 'active' => true],
        ]);
        SiteSetting::set('payment.gateway', [
            'provider_name' => 'زرین‌پال آزمایشی',
            'driver' => 'zarinpal',
            'environment' => 'sandbox',
            'api_base_url' => 'https://sandbox.zarinpal.com/pg/v4',
            'merchant_id' => '00000000-0000-0000-0000-000000000000',
            'active' => true,
        ]);
    }

    public function test_wallet_page_has_hero_actions_history_tabs_and_assets(): void
    {
        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('کیف پول و ارتقای حساب')
            ->assertSee('class="wl-card"', false)
            ->assertSee('data-count-to="0"', false)
            ->assertSee('کل اعتبار دریافتی')
            ->assertSee('href="#credits"', false)
            ->assertSee('role="tablist"', false)
            ->assertSee('id="panel-payments"', false)
            ->assertSee('سؤال‌های رایج')
            ->assertSee('css/wallet.css', false)
            ->assertSee('js/wallet.js', false)
            ->assertSee('درگاه: زرین‌پال آزمایشی')
            ->getContent();

        $this->assertStringNotContainsString('<style>', $html, 'wallet styles live in wallet.css');
    }

    public function test_best_value_badges_and_savings_are_derived_from_the_configured_prices(): void
    {
        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('هر اعتبار حدود ۲۵٬۰۰۰ تومان')
            ->assertSee('۳۸٪ ارزان‌تر')
            ->assertSee('۲۵٪ ارزان‌تر')
            ->assertSee('روزی حدود ۶٬۵۷۵ تومان')
            ->getContent();

        // یک بسته‌ی به‌صرفه‌ترین و یک پلن به‌صرفه‌ترین
        $this->assertSame(2, substr_count($html, 'class="wl-ribbon">به‌صرفه‌ترین'));
        $this->assertMatchesRegularExpression('/wl-package\s+is-best/', $html);
        $this->assertMatchesRegularExpression('/wl-plan\s+is-best/', $html);
    }

    public function test_no_best_value_badge_when_there_is_nothing_to_compare(): void
    {
        SiteSetting::set('property_listings.packages', [['quantity' => 2, 'price' => 80000, 'active' => true]]);
        SiteSetting::set('property_listings.subscription_plans', [['key' => 'monthly', 'name' => 'یک‌ماهه', 'duration_days' => 30, 'price' => 290000, 'active' => true]]);

        $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertDontSee('به‌صرفه‌ترین')
            ->assertDontSee('ارزان‌تر');
    }

    public function test_credit_stats_and_ledger_rows_reflect_the_transactions(): void
    {
        PropertyListingCreditTransaction::create(['user_id' => $this->user->id, 'quantity' => 10, 'type' => 'purchase', 'description' => 'خرید بسته']);
        PropertyListingCreditTransaction::create(['user_id' => $this->user->id, 'quantity' => -3, 'type' => 'consume', 'description' => 'ثبت آگهی نمونه']);

        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('ثبت آگهی نمونه')
            ->assertSee('+۱۰')
            ->assertSee('−۳')
            ->getContent();

        $this->assertMatchesRegularExpression('/کل اعتبار دریافتی<\/dt>\s*<dd>۱۰<\/dd>/u', $html);
        $this->assertMatchesRegularExpression('/اعتبار مصرف‌شده<\/dt>\s*<dd>۳<\/dd>/u', $html);
    }

    public function test_payments_are_merged_newest_first_with_status_badges_and_copyable_reference(): void
    {
        PropertyListingPackageOrder::create([
            'user_id' => $this->user->id, 'quantity' => 5, 'amount' => 150000, 'gateway' => 'zarinpal',
            'gateway_id' => 'legacy', 'authority' => 'A-1', 'ref_id' => '12345', 'status' => 'paid', 'paid_at' => now(),
        ])->forceFill(['created_at' => now()->subDay()])->save();
        PropertyListingSubscriptionOrder::create([
            'user_id' => $this->user->id, 'plan_key' => 'monthly', 'plan_name' => 'یک‌ماهه', 'duration_days' => 30,
            'amount' => 290000, 'gateway' => 'zarinpal', 'gateway_id' => 'legacy', 'authority' => 'A-2', 'status' => 'failed',
        ]);

        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('خرید ۵ اعتبار آگهی')
            ->assertSee('اشتراک یک‌ماهه (۳۰ روز)')
            ->assertSee('پرداخت موفق')
            ->assertSee('ناموفق')
            ->assertSee('data-copy="12345"', false)
            ->getContent();

        $this->assertLessThan(strpos($html, 'خرید ۵ اعتبار آگهی'), strpos($html, 'اشتراک یک‌ماهه (۳۰ روز)'), 'newest payment first');
    }

    public function test_active_subscription_shows_progress_ring_and_days_left(): void
    {
        PropertyListingSubscription::create([
            'user_id' => $this->user->id, 'plan_key' => 'monthly', 'plan_name' => 'یک‌ماهه', 'status' => 'active',
            'starts_at' => now()->subDays(10), 'expires_at' => now()->addDays(20),
        ]);

        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('class="wl-ring"', false)
            ->assertSee('اشتراک ویژه فعال')
            ->assertSee('تمدید با این پلن')
            ->assertDontSee('اعتبار شما تمام شده است')
            ->getContent();

        // ۲۰ روز از ۳۰ روز باقی مانده است (حدود ۶۷٪)
        $this->assertSame(1, preg_match('/wl-ring" style="--p:(\d+)"/', $html, $m));
        $this->assertGreaterThanOrEqual(64, (int) $m[1]);
        $this->assertLessThanOrEqual(69, (int) $m[1]);
    }

    public function test_empty_wallet_nudges_to_buy_and_without_gateway_purchases_are_disabled(): void
    {
        SiteSetting::set('payment.gateway', ['provider_name' => 'غیرفعال', 'driver' => 'zarinpal', 'merchant_id' => 'x', 'active' => false]);

        $html = $this->actingAs($this->user)->get(route('properties.wallet'))->assertOk()
            ->assertSee('اعتبار شما تمام شده است')
            ->assertSee('درگاه پرداخت آنلاین فعال نیست؛ خرید اعتبار فعلاً امکان‌پذیر نیست.')
            ->assertSee('درگاه پرداخت آنلاین فعال نیست؛ خرید اشتراک فعلاً امکان‌پذیر نیست.')
            ->getContent();

        $this->assertStringNotContainsString('class="wl-buy"', $html);
    }

    public function test_wallet_assets_follow_marketplace_rules(): void
    {
        $css = file_get_contents(public_path('css/wallet.css'));
        preg_match_all('/font-size:\s*([0-9.]+)px/', $css, $m);
        foreach ($m[1] as $size) {
            $this->assertGreaterThanOrEqual(12.0, (float) $size, "wallet.css has font-size:{$size}px");
        }

        $js = file_get_contents(public_path('js/wallet.js'));
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.$])(?:alert|confirm|prompt)\s*\(/', $js);
        $this->assertStringContainsString('prefers-reduced-motion', $js);
    }
}
