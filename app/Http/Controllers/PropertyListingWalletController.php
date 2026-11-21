<?php

namespace App\Http\Controllers;

use App\Models\PropertyListingCreditTransaction;
use App\Models\PropertyListingPackageOrder;
use App\Models\PropertyListingSubscription;
use App\Models\PropertyListingSubscriptionOrder;
use App\Models\Subscription;
use App\Models\SiteSetting;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Services\PropertyListingQuota;
use App\Support\Fa;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PropertyListingWalletController extends Controller
{
    public function index(Request $request, PropertyListingQuota $quota, PaymentGatewayRegistry $gateways)
    {
        $userId = (int) $request->user()->id;
        $packages = collect(SiteSetting::get('property_listings.packages', []))
            ->filter(fn ($package) => is_array($package) && ! empty($package['active']) && (int) ($package['price'] ?? 0) > 0)
            ->values();
        $buildingSubscription = Subscription::query()
            ->where('user_id', $userId)->whereNotNull('building_id')
            ->where('status', 'active')->where('expires_at', '>', now())
            ->with(['building', 'plan'])->latest('expires_at')->first();
        $plans = collect(SiteSetting::get('property_listings.subscription_plans', []))
            ->filter(fn ($plan) => is_array($plan) && ! empty($plan['active']) && (int) ($plan['price'] ?? 0) > 0)
            ->values();
        if ($buildingSubscription) {
            $plans = collect();
        }
        $packages = $this->decoratePackages($packages);
        $plans = $this->decoratePlans($plans);
        $subscription = PropertyListingSubscription::query()
            ->where('user_id', $userId)->where('status', 'active')
            ->where('expires_at', '>', now())->latest('expires_at')->first();
        $paymentGateways = collect($gateways->active())->filter(fn ($gateway) =>
            in_array((string) ($gateway['driver'] ?? ''), ['zarinpal', 'bitpay', 'paystar'], true)
        )->all();

        $packageOrders = PropertyListingPackageOrder::query()->where('user_id', $userId)->latest()->limit(10)->get();
        $subscriptionOrders = PropertyListingSubscriptionOrder::query()->where('user_id', $userId)->latest()->limit(10)->get();
        $ledger = PropertyListingCreditTransaction::query()->where('user_id', $userId);

        return view('properties.wallet', [
            'creditStats' => [
                'added' => (int) (clone $ledger)->where('quantity', '>', 0)->sum('quantity'),
                'used' => abs((int) (clone $ledger)->where('quantity', '<', 0)->sum('quantity')),
            ],
            'subscriptionProgress' => $this->subscriptionProgress($subscription),
            'payments' => $this->payments($packageOrders, $subscriptionOrders),
            'availableCredits' => $quota->availableCredits($userId),
            'packages' => $packages,
            'plans' => $plans,
            'subscription' => $subscription,
            'buildingSubscription' => $buildingSubscription,
            'paymentGateways' => $paymentGateways,
            'packageOrders' => $packageOrders,
            'subscriptionOrders' => $subscriptionOrders,
            'transactions' => PropertyListingCreditTransaction::query()->where('user_id', $userId)->latest()->limit(15)->get(),
        ]);
    }

    /** قیمت هر اعتبار، درصد صرفه‌جویی نسبت به گران‌ترین بسته و نشان «به‌صرفه‌ترین». */
    private function decoratePackages(Collection $packages): Collection
    {
        $perCredit = fn (array $p) => (int) ($p['quantity'] ?? 0) > 0 ? ((int) $p['price']) / (int) $p['quantity'] : null;
        $rates = $packages->map($perCredit)->filter(fn ($rate) => $rate !== null);
        $highest = $rates->max();
        $lowest = $rates->min();

        return $packages->map(function (array $package) use ($perCredit, $highest, $lowest, $packages) {
            $rate = $perCredit($package);
            $package['per_credit'] = $rate === null ? null : (int) round($rate);
            $package['saving'] = ($rate !== null && $highest && $rate < $highest) ? (int) round((1 - $rate / $highest) * 100) : 0;
            $package['best'] = $packages->count() > 1 && $rate !== null && $rate === $lowest && $lowest < $highest;

            return $package;
        });
    }

    /** هزینه‌ی هر روز و نشان «به‌صرفه‌ترین» برای پلن‌های اشتراک. */
    private function decoratePlans(Collection $plans): Collection
    {
        $perDay = fn (array $p) => (int) ($p['duration_days'] ?? 0) > 0 ? ((int) $p['price']) / (int) $p['duration_days'] : null;
        $rates = $plans->map($perDay)->filter(fn ($rate) => $rate !== null);
        $lowest = $rates->min();
        $highest = $rates->max();

        return $plans->map(function (array $plan) use ($perDay, $lowest, $highest, $plans) {
            $rate = $perDay($plan);
            $plan['per_day'] = $rate === null ? null : (int) round($rate);
            $plan['best'] = $plans->count() > 1 && $rate !== null && $rate === $lowest && $lowest < $highest;

            return $plan;
        });
    }

    /** درصد زمان باقی‌مانده‌ی اشتراک فعال (۰ تا ۱۰۰)؛ بدون تاریخ شروع null است. */
    private function subscriptionProgress(?PropertyListingSubscription $subscription): ?int
    {
        if (! $subscription || ! $subscription->starts_at || ! $subscription->expires_at) {
            return null;
        }
        $total = $subscription->starts_at->diffInSeconds($subscription->expires_at, false);
        if ($total <= 0) {
            return null;
        }
        $left = max(0, now()->diffInSeconds($subscription->expires_at, false));

        return (int) max(0, min(100, round($left / $total * 100)));
    }

    /** سفارش‌های اعتبار و اشتراک را در یک فهرست زمانی یکپارچه می‌کند. */
    private function payments(Collection $packageOrders, Collection $subscriptionOrders): Collection
    {
        $rows = $packageOrders->map(fn ($order) => [
            'kind' => 'credit',
            'title' => 'خرید '.Fa::num($order->quantity).' اعتبار آگهی',
            'date' => $order->created_at,
            'amount' => (int) $order->amount,
            'status' => (string) $order->status,
            'ref' => $order->ref_id,
        ])->concat($subscriptionOrders->map(fn ($order) => [
            'kind' => 'subscription',
            'title' => 'اشتراک '.$order->plan_name.' ('.Fa::num($order->duration_days).' روز)',
            'date' => $order->created_at,
            'amount' => (int) $order->amount,
            'status' => (string) $order->status,
            'ref' => $order->ref_id,
        ]));

        return $rows->sortByDesc('date')->take(12)->values();
    }
}
