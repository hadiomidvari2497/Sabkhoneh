<?php

namespace Tests\Feature;

use App\Models\PropertyListingCreditTransaction;
use App\Models\PropertyListingSubscription;
use App\Models\PropertyListingSubscriptionOrder;
use App\Models\Building;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\PropertyListingQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PropertyListingWalletTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'mobile' => '09120000991',
            'first_name' => 'کاربر',
            'last_name' => 'کیف پول',
            'status' => 'active',
            'profile_completed_at' => now(),
        ]);

        SiteSetting::set('property_listings.packages', [
            ['quantity' => 2, 'price' => 80000, 'active' => true],
        ]);
        SiteSetting::set('property_listings.subscription_plans', [
            ['key' => 'monthly', 'name' => 'یک‌ماهه', 'duration_days' => 30, 'price' => 290000, 'description' => 'ثبت و تمدید نامحدود آگهی', 'active' => true],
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

    public function test_wallet_shows_credit_packages_and_marketplace_subscription_plans(): void
    {
        $this->actingAs($this->user)->get(route('properties.wallet'))
            ->assertOk()
            ->assertSee('کیف پول و ارتقای حساب')
            ->assertSee('خرید اعتبار آگهی')
            ->assertSee('یک‌ماهه')
            ->assertSee('۲۹۰٬۰۰۰');
    }

    public function test_marketplace_subscription_is_activated_only_after_gateway_verification(): void
    {
        Http::fake([
            '*/payment/request.json' => Http::response([
                'data' => ['code' => 100, 'authority' => 'A-MARKET-SUB-123'],
            ], 200),
            '*/payment/verify.json' => Http::response([
                'data' => ['code' => 100, 'ref_id' => 998877],
            ], 200),
        ]);

        $this->actingAs($this->user)->post(route('properties.subscriptions.buy'), [
            'plan_key' => 'monthly',
            'gateway_id' => 'legacy',
        ])->assertRedirect('https://sandbox.zarinpal.com/pg/StartPay/A-MARKET-SUB-123');

        $order = PropertyListingSubscriptionOrder::query()->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertDatabaseCount('property_listing_subscriptions', 0);

        $this->get(route('properties.subscriptions.callback', [
            'gateway_id' => 'legacy',
            'Authority' => $order->authority,
            'Status' => 'OK',
        ]))->assertRedirect(route('properties.wallet'))->assertSessionHas('status');

        $this->assertSame('paid', $order->fresh()->status);
        $subscription = PropertyListingSubscription::query()->where('user_id', $this->user->id)->firstOrFail();
        $this->assertTrue($subscription->isActive());
        $this->assertSame('monthly', $subscription->plan_key);
        $this->assertSame($subscription->starts_at->copy()->addDays(30)->timestamp, $subscription->expires_at->timestamp);
        $this->assertSame(0, PropertyListingCreditTransaction::query()->count());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/payment/verify.json')
            && $request['amount'] === 2900000
            && $request['authority'] === 'A-MARKET-SUB-123');
    }

    public function test_active_building_subscription_grants_unlimited_marketplace_listing_access(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'اشتراک ساختمان',
            'units_limit' => 10,
            'duration_months' => 1,
            'price' => 100000,
            'is_active' => true,
        ]);
        $building = Building::create([
            'name' => 'ساختمان آزمایشی',
            'code' => 'B0091',
            'created_by' => $this->user->id,
        ]);
        Subscription::create([
            'user_id' => $this->user->id,
            'building_id' => $building->id,
            'plan_id' => $plan->id,
            'units_limit' => 10,
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
            'status' => 'active',
        ]);

        $quota = app(PropertyListingQuota::class);
        $this->assertTrue($quota->hasActiveBuildingSubscription($this->user->id));
        $this->assertTrue($quota->hasUnlimitedAccess($this->user->id));
        $this->assertNull($quota->consumeForNewListing($this->user));
        $this->assertDatabaseCount('property_listing_credit_transactions', 0);
    }

    public function test_active_building_subscription_blocks_marketplace_subscription_checkout_and_hides_plans(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'اشتراک ساختمان',
            'units_limit' => 10,
            'duration_months' => 1,
            'price' => 100000,
            'is_active' => true,
        ]);
        $building = Building::create([
            'name' => 'ساختمان دارای اشتراک',
            'code' => 'B0092',
            'created_by' => $this->user->id,
        ]);
        Subscription::create([
            'user_id' => $this->user->id,
            'building_id' => $building->id,
            'plan_id' => $plan->id,
            'units_limit' => 10,
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
            'status' => 'active',
        ]);

        $this->actingAs($this->user)->post(route('properties.subscriptions.buy'), [
            'plan_key' => 'monthly',
            'gateway_id' => 'legacy',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseCount('property_listing_subscription_orders', 0);

        $this->actingAs($this->user)->get(route('properties.wallet'))
            ->assertOk()
            ->assertSee('اشتراک فعال ساختمان')
            ->assertSee('ثبت و تمدید آگهی در بازار املاک برای شما نامحدود')
            ->assertDontSee('یک‌ماهه');
    }

    public function test_active_marketplace_subscription_bypasses_credit_consumption_for_new_listings(): void
    {
        PropertyListingSubscription::create([
            'user_id' => $this->user->id,
            'plan_key' => 'monthly',
            'plan_name' => 'یک‌ماهه',
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        $this->assertTrue(app(PropertyListingQuota::class)->hasUnlimitedAccess($this->user->id));
        $this->assertNull(app(PropertyListingQuota::class)->consumeForNewListing($this->user));
        $this->assertDatabaseCount('property_listing_credit_transactions', 0);
    }
}
