<?php

namespace Tests\Feature;

use App\Models\PropertyListing;
use App\Models\PropertyListingCreditTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyListingPromotionsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::create([
            'first_name' => 'مالک',
            'last_name' => 'آزمایشی',
            'mobile' => '09129998881',
            'status' => 'active',
            'profile_completed_at' => now(),
        ]);
    }

    private function listing(User $owner, array $attributes = []): PropertyListing
    {
        return PropertyListing::create(array_merge([
            'user_id' => $owner->id,
            'listing_type' => 'sale',
            'property_type' => 'residential',
            'title' => 'آگهی آزمایشی',
            'description' => 'توضیحات کافی برای آگهی آزمایشی',
            'city' => 'تهران',
            'price' => 500000000,
            'status' => 'active',
            'expires_at' => now()->addDays(20),
        ], $attributes));
    }

    private function grantCredits(User $owner, int $quantity = 10): void
    {
        PropertyListingCreditTransaction::create([
            'user_id' => $owner->id,
            'quantity' => $quantity,
            'type' => 'purchase',
            'description' => 'اعتبار آزمایشی',
        ]);
    }

    public function test_owner_can_feature_active_listing_and_credits_are_consumed_atomically(): void
    {
        $owner = $this->owner();
        $listing = $this->listing($owner);
        $this->grantCredits($owner, 5);

        $this->actingAs($owner)->post(route('properties.feature', $listing))->assertRedirect();

        $this->assertEquals(now()->addDays(7)->timestamp, $listing->fresh()->featured_until->timestamp);
        $this->assertSame(2, app(\App\Services\PropertyListingQuota::class)->availableCredits($owner->id));
        $this->assertDatabaseHas('property_listing_credit_transactions', [
            'user_id' => $owner->id,
            'property_listing_id' => $listing->id,
            'quantity' => -3,
            'type' => 'featured',
        ]);
    }

    public function test_owner_can_bump_listing_once_per_cooldown_and_cannot_be_charged_twice(): void
    {
        $owner = $this->owner();
        $listing = $this->listing($owner);
        $this->grantCredits($owner, 4);

        $this->actingAs($owner)->post(route('properties.bump', $listing))->assertRedirect();
        $this->assertNotNull($listing->fresh()->bumped_at);
        $this->assertSame(3, app(\App\Services\PropertyListingQuota::class)->availableCredits($owner->id));

        $this->post(route('properties.bump', $listing))->assertStatus(422);
        $this->assertSame(3, app(\App\Services\PropertyListingQuota::class)->availableCredits($owner->id));
    }

    public function test_promotions_require_listing_owner_active_listing_and_sufficient_credits(): void
    {
        $owner = $this->owner();
        $other = User::create([
            'first_name' => 'کاربر', 'last_name' => 'دیگر', 'mobile' => '09129998882',
            'status' => 'active', 'profile_completed_at' => now(),
        ]);
        $listing = $this->listing($owner);
        $this->actingAs($other)->post(route('properties.feature', $listing))->assertForbidden();
        $this->actingAs($owner)->post(route('properties.bump', $listing))->assertForbidden();

        $inactive = $this->listing($owner, ['status' => 'closed']);
        $this->post(route('properties.feature', $inactive))->assertStatus(422);

        $this->assertSame(0, app(\App\Services\PropertyListingQuota::class)->availableCredits($owner->id));
    }

    public function test_featured_and_bumped_listings_are_prioritized_in_default_market_results(): void
    {
        $owner = $this->owner();
        $ordinary = $this->listing($owner, ['title' => 'آگهی عادی']);
        $bumped = $this->listing($owner, ['title' => 'آگهی نردبان‌شده', 'bumped_at' => now()]);
        $featured = $this->listing($owner, ['title' => 'آگهی ویژه', 'featured_until' => now()->addDays(3)]);

        $this->get(route('properties.index'))->assertOk()
            ->assertSeeInOrder(['آگهی ویژه', 'آگهی نردبان‌شده', 'آگهی عادی']);
    }
}
