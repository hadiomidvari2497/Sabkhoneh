<?php

namespace Tests\Feature;

use App\Models\PropertyListing;
use App\Models\PropertyListingInquiry;
use App\Models\PropertyRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_browse_open_property_requests_but_not_closed_requests(): void
    {
        $user = $this->makeUser();
        $open = PropertyRequest::create([
            'user_id' => $user->id, 'request_type' => 'buy', 'property_type' => 'residential',
            'city' => 'تهران', 'description' => 'به دنبال آپارتمان مناسب در محدوده مرکزی هستم.',
            'status' => 'open',
        ]);
        PropertyRequest::create([
            'user_id' => $user->id, 'request_type' => 'rent', 'property_type' => 'residential',
            'city' => 'تهران', 'description' => 'درخواست بسته‌شده برای اجاره ملک.',
            'status' => 'closed',
        ]);

        $this->get(route('property-requests.index'))->assertOk()->assertSee('تهران')->assertSee(route('property-requests.show', $open), false);
    }

    public function test_authenticated_user_can_create_a_property_request(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post(route('property-requests.store'), [
            'request_type' => 'rent', 'property_type' => 'residential', 'city' => 'تهران',
            'min_budget' => 500000000, 'max_budget' => 1000000000, 'min_area' => 70,
            'max_area' => 110, 'bedrooms' => 2,
            'description' => 'آپارتمان دوخوابه با نور مناسب و دسترسی خوب می‌خواهم.',
        ])->assertRedirect();

        $this->assertDatabaseHas('property_requests', [
            'user_id' => $user->id, 'request_type' => 'rent', 'city' => 'تهران', 'status' => 'open',
        ]);
    }

    public function test_listing_owner_can_offer_a_matching_active_listing_and_request_owner_can_accept_it(): void
    {
        $requester = $this->makeUser();
        $seller = $this->makeUser();
        $request = PropertyRequest::create([
            'user_id' => $requester->id, 'request_type' => 'buy', 'property_type' => 'residential',
            'city' => 'تهران', 'description' => 'آپارتمان دوخوابه با پارکینگ می‌خواهم.',
            'status' => 'open',
        ]);
        $listing = PropertyListing::create([
            'user_id' => $seller->id, 'listing_type' => 'sale', 'property_type' => 'residential',
            'title' => 'آپارتمان پیشنهادی', 'description' => 'توضیحات آگهی',
            'city' => 'تهران', 'status' => 'active',
        ]);

        $this->actingAs($seller)->post(route('property-requests.offers.store', $request), [
            'property_listing_id' => $listing->id, 'message' => 'این ملک با مشخصات درخواستی شما هماهنگ است.',
        ])->assertRedirect();

        $this->assertDatabaseHas('property_request_offers', [
            'property_request_id' => $request->id, 'property_listing_id' => $listing->id, 'status' => 'pending',
        ]);

        $offerId = (int) \Illuminate\Support\Facades\DB::table('property_request_offers')->value('id');
        $this->actingAs($requester)->patch(route('property-requests.offers.update', [$request, $offerId]), [
            'status' => 'accepted',
        ])->assertRedirect();

        $this->assertDatabaseHas('property_request_offers', ['id' => $offerId, 'status' => 'accepted']);
        $inquiry = PropertyListingInquiry::query()
            ->where('property_listing_id', $listing->id)
            ->where('sender_user_id', $requester->id)
            ->where('recipient_user_id', $seller->id)
            ->firstOrFail();
        $this->assertDatabaseHas('property_listing_chat_messages', [
            'inquiry_id' => $inquiry->id,
            'sender_user_id' => $requester->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $seller->id,
            'type' => \App\Notifications\PropertyListingNotification::class,
        ]);
        $this->assertDatabaseCount('property_listing_inquiries', 1);
    }

    public function test_user_cannot_offer_their_own_listing_to_their_request(): void
    {
        $owner = $this->makeUser();
        $request = PropertyRequest::create([
            'user_id' => $owner->id, 'request_type' => 'buy', 'property_type' => 'residential',
            'city' => 'تهران', 'description' => 'درخواست خرید یک واحد مسکونی مناسب دارم.',
            'status' => 'open',
        ]);
        $listing = PropertyListing::create([
            'user_id' => $owner->id, 'listing_type' => 'sale', 'property_type' => 'residential',
            'title' => 'آگهی خودم', 'description' => 'توضیحات', 'city' => 'تهران', 'status' => 'active',
        ]);

        $this->actingAs($owner)->post(route('property-requests.offers.store', $request), [
            'property_listing_id' => $listing->id, 'message' => 'این آگهی را به خودم پیشنهاد می‌کنم.',
        ])->assertForbidden();
    }

    private function makeUser(): User
    {
        return User::create([
            'mobile' => '09'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
            'first_name' => 'کاربر', 'last_name' => 'آزمایشی',
        ]);
    }
}
