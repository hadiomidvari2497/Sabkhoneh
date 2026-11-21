<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PropertyListingSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.property-listings.settings', [
            'freeLimit' => (int) SiteSetting::get('property_listings.free_limit', 3),
            'durationDays' => (int) SiteSetting::get('property_listings.duration_days', 30),
            'featuredDays' => (int) SiteSetting::get('property_listings.featured_days', 7),
            'featuredCreditCost' => (int) SiteSetting::get('property_listings.featured_credit_cost', 3),
            'bumpCreditCost' => (int) SiteSetting::get('property_listings.bump_credit_cost', 1),
            'bumpCooldownHours' => (int) SiteSetting::get('property_listings.bump_cooldown_hours', 24),
            'packages' => SiteSetting::get('property_listings.packages', [
                ['quantity' => 1, 'price' => 50000, 'active' => true],
                ['quantity' => 3, 'price' => 120000, 'active' => true],
                ['quantity' => 10, 'price' => 350000, 'active' => true],
            ]),
            'subscriptionPlans' => SiteSetting::get('property_listings.subscription_plans', [
                ['key' => 'monthly', 'name' => 'یک‌ماهه', 'duration_days' => 30, 'price' => 0, 'description' => '۳۰ روز ثبت و تمدید نامحدود آگهی', 'active' => false],
                ['key' => 'quarterly', 'name' => 'سه‌ماهه', 'duration_days' => 90, 'price' => 0, 'description' => '۹۰ روز ثبت و تمدید نامحدود آگهی', 'active' => false],
                ['key' => 'yearly', 'name' => 'یک‌ساله', 'duration_days' => 365, 'price' => 0, 'description' => '۳۶۵ روز ثبت و تمدید نامحدود آگهی', 'active' => false],
            ]),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'free_limit' => ['required', 'integer', 'min:0', 'max:100'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'featured_days' => ['required', 'integer', 'min:1', 'max:90'],
            'featured_credit_cost' => ['required', 'integer', 'min:1', 'max:1000'],
            'bump_credit_cost' => ['required', 'integer', 'min:1', 'max:1000'],
            'bump_cooldown_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'packages' => ['required', 'array', 'min:1', 'max:10'],
            'packages.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'packages.*.price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'packages.*.active' => ['nullable', 'boolean'],
            'subscription_plans' => ['required', 'array', 'min:1', 'max:10'],
            'subscription_plans.*.key' => ['required', 'string', 'alpha_dash', 'max:80'],
            'subscription_plans.*.name' => ['required', 'string', 'max:120'],
            'subscription_plans.*.duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'subscription_plans.*.price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'subscription_plans.*.description' => ['nullable', 'string', 'max:500'],
            'subscription_plans.*.active' => ['nullable', 'boolean'],
        ]);

        $packages = collect($data['packages'])->map(function (array $package) {
            return [
                'quantity' => (int) $package['quantity'],
                'price' => (int) $package['price'],
                'active' => (bool) ($package['active'] ?? false),
            ];
        })->values();

        if ($packages->pluck('quantity')->unique()->count() !== $packages->count()) {
            throw ValidationException::withMessages([
                'packages' => 'تعداد آگهی در هر بسته باید یکتا باشد.',
            ]);
        }

        SiteSetting::set('property_listings.free_limit', (int) $data['free_limit']);
        SiteSetting::set('property_listings.duration_days', (int) $data['duration_days']);
        SiteSetting::set('property_listings.featured_days', (int) $data['featured_days']);
        SiteSetting::set('property_listings.featured_credit_cost', (int) $data['featured_credit_cost']);
        SiteSetting::set('property_listings.bump_credit_cost', (int) $data['bump_credit_cost']);
        SiteSetting::set('property_listings.bump_cooldown_hours', (int) $data['bump_cooldown_hours']);
        SiteSetting::set('property_listings.packages', $packages->all());

        $subscriptionPlans = collect($data['subscription_plans'])->map(fn (array $plan) => [
            'key' => trim($plan['key']),
            'name' => trim($plan['name']),
            'duration_days' => (int) $plan['duration_days'],
            'price' => (int) $plan['price'],
            'description' => trim((string) ($plan['description'] ?? '')),
            'active' => (bool) ($plan['active'] ?? false),
        ])->values();
        if ($subscriptionPlans->pluck('key')->unique()->count() !== $subscriptionPlans->count()) {
            throw ValidationException::withMessages(['subscription_plans' => 'شناسه هر پلن اشتراک باید یکتا باشد.']);
        }
        SiteSetting::set('property_listings.subscription_plans', $subscriptionPlans->all());

        return redirect()->route('admin.property-listings.settings')
            ->with('status', 'تنظیمات بازارچه آگهی‌های ملکی ذخیره شد.');
    }
}
