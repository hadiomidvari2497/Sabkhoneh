<?php

namespace Tests\Feature;

use App\Models\PropertyListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyListingShareSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_page_uses_first_photo_and_a_price_summary_for_link_previews(): void
    {
        $listing = $this->listing([
            'photos' => ['property-listings/a.jpg', 'property-listings/b.jpg'],
        ]);

        $this->get(route('properties.show', $listing))
            ->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('storage/property-listings/a.jpg').'">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="twitter:image" content="'.asset('storage/property-listings/a.jpg').'">', false)
            ->assertSee('تهران، ونک | ۹۵ متر | ۸۰۰ میلیون تومان', false);
    }

    public function test_listing_without_photos_falls_back_to_the_brand_image(): void
    {
        $listing = $this->listing(['photos' => null]);

        $this->get(route('properties.show', $listing))
            ->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('images/og-sabkhoneh.png').'">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false);
    }

    public function test_structured_data_has_offer_in_rials_and_breadcrumbs(): void
    {
        $listing = $this->listing();

        $this->get(route('properties.show', $listing))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"@type":"Offer"', false)
            ->assertSee('"price":8000000000', false)
            ->assertSee('"priceCurrency":"IRR"', false);
    }

    public function test_structured_data_only_exposes_coordinates_when_owner_chose_exact_location(): void
    {
        $listing = $this->listing(['latitude' => 35.7000000, 'longitude' => 51.4000000]);

        $this->get(route('properties.show', $listing))
            ->assertOk()
            ->assertDontSee('GeoCoordinates', false);

        $listing->update(['location_visibility' => 'exact']);

        $this->get(route('properties.show', $listing))
            ->assertOk()
            ->assertSee('GeoCoordinates', false);
    }

    public function test_marketplace_index_uses_the_brand_image_and_summary_card(): void
    {
        $this->get(route('properties.index'))
            ->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('images/og-sabkhoneh.png').'">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false);
    }

    public function test_share_summary_is_valid_utf8_and_json_ld_is_never_empty(): void
    {
        // city که با حرف «ت» (بایت D8) شروع می‌شود؛ trim بایتی روی «،» آن را خراب می‌کرد.
        $listing = $this->listing(['city' => 'تهران', 'neighborhood' => null]);

        $html = $this->get(route('properties.show', $listing))->assertOk()->getContent();

        $this->assertTrue(mb_check_encoding($html, 'UTF-8'));
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $data = json_decode($m[1] ?? '', true);
        $this->assertIsArray($data);
        $this->assertSame('RealEstateListing', $data['@type']);
        $this->assertStringContainsString('تهران', $data['description']);
    }

    private function listing(array $overrides = []): PropertyListing
    {
        $owner = User::create([
            'mobile' => '09'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
            'first_name' => 'کاربر',
            'last_name' => 'آزمایشی',
        ]);

        return PropertyListing::create(array_merge([
            'user_id' => $owner->id,
            'listing_type' => 'sale',
            'property_type' => 'residential',
            'title' => 'آپارتمان نوساز',
            'description' => 'نورگیر عالی و پارکینگ',
            'city' => 'تهران',
            'neighborhood' => 'ونک',
            'area' => 95,
            'price' => 800000000,
            'status' => 'active',
        ], $overrides));
    }
}
