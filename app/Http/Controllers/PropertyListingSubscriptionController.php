<?php

namespace App\Http\Controllers;

use App\Models\PropertyListingSubscription;
use App\Models\PropertyListingSubscriptionOrder;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Payments\BitpayGateway;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Services\Payments\PaystarGateway;
use App\Services\Payments\ZarinpalGateway;
use App\Services\PropertyListingQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PropertyListingSubscriptionController extends Controller
{
    public function buy(Request $request, PaymentGatewayRegistry $registry, ZarinpalGateway $zarinpal, BitpayGateway $bitpay, PaystarGateway $paystar, PropertyListingQuota $quota)
    {
        if ($quota->hasActiveBuildingSubscription((int) $request->user()->id)) {
            return back()->with('error', 'اشتراک فعال ساختمان شما، ثبت و تمدید نامحدود آگهی را پوشش می‌دهد؛ نیازی به خرید اشتراک ویژه بازار ندارید.');
        }

        $data = $request->validate([
            'plan_key' => ['required', 'string', 'max:80'],
            'gateway_id' => ['nullable', 'string', 'max:100'],
        ]);
        $plans = SiteSetting::get('property_listings.subscription_plans', []);
        $plan = collect(is_array($plans) ? $plans : [])->first(fn ($item) =>
            is_array($item) && ! empty($item['active']) && (string) ($item['key'] ?? '') === $data['plan_key']
        );
        if (! $plan || (int) ($plan['price'] ?? 0) <= 0 || (int) ($plan['duration_days'] ?? 0) < 1) {
            return back()->withErrors(['plan_key' => 'این اشتراک در حال حاضر قابل خرید نیست.']);
        }

        $gateways = $registry->active();
        $gatewayId = trim((string) ($data['gateway_id'] ?? ''));
        if ($gatewayId === '' && count($gateways) === 1) {
            $gatewayId = (string) array_key_first($gateways);
        }
        $settings = $gateways[$gatewayId] ?? null;
        $driver = (string) data_get($settings, 'driver', '');
        if (! is_array($settings) || ! in_array($driver, ['zarinpal', 'bitpay', 'paystar'], true)) {
            return back()->with('error', 'درگاه پرداخت آنلاین معتبری برای خرید اشتراک فعال نیست.');
        }

        $order = PropertyListingSubscriptionOrder::create([
            'user_id' => $request->user()->id,
            'plan_key' => (string) $plan['key'],
            'plan_name' => (string) $plan['name'],
            'duration_days' => (int) $plan['duration_days'],
            'amount' => (int) $plan['price'],
            'gateway' => $driver,
            'gateway_id' => $gatewayId,
            'status' => 'pending',
            'raw_response' => ['gateway_name' => (string) ($settings['provider_name'] ?? $driver)],
        ]);

        try {
            $requestSettings = $settings;
            $requestSettings['_gateway_id'] = $gatewayId;
            $callbackUrl = route('properties.subscriptions.callback', ['gateway_id' => $gatewayId]);
            $result = match ($driver) {
                'bitpay' => $bitpay->request($order->amount * 10, $order->id, $request->user(), $requestSettings, $callbackUrl),
                'paystar' => $paystar->request($order->amount * 10, 'PLS'.$order->id, $request->user(), $requestSettings, $callbackUrl),
                default => $zarinpal->request($order->amount * 10, $order->id, $request->user(), $requestSettings, $callbackUrl),
            };
            $gatewayResponse = match ($driver) {
                'bitpay' => ['request' => $result['response']],
                'paystar' => ['paystar_order_id' => $result['order_id'], 'ref_num' => $result['ref_num'], 'paystar_token' => $result['token'], 'request' => $result['response']],
                default => ['request' => $result['response']],
            };
            $order->update([
                'authority' => $driver === 'zarinpal' ? $result['authority'] : null,
                'id_get' => $driver === 'bitpay' ? $result['id_get'] : null,
                'raw_response' => array_merge($order->raw_response ?? [], $gatewayResponse, ['amount_rial' => $order->amount * 10]),
            ]);

            return redirect()->away($result['payment_url']);
        } catch (\Throwable $e) {
            $order->update(['status' => 'failed', 'raw_response' => array_merge($order->raw_response ?? [], ['request_error' => mb_substr($e->getMessage(), 0, 500)])]);
            Log::warning('Property listing subscription payment request failed', ['order_id' => $order->id, 'exception' => $e::class]);
            return back()->with('error', 'شروع پرداخت اشتراک ناموفق بود؛ تنظیمات درگاه را بررسی کنید.');
        }
    }

    public function callback(Request $request, PaymentGatewayRegistry $registry, ZarinpalGateway $zarinpal, BitpayGateway $bitpay, PaystarGateway $paystar)
    {
        $authority = (string) $request->input('Authority', '');
        $status = strtoupper((string) $request->input('Status', ''));
        $idGet = trim((string) $request->input('id_get', ''));
        $transId = trim((string) $request->input('trans_id', ''));
        $refNum = trim((string) $request->input('ref_num', ''));
        $paystarOrderId = trim((string) $request->input('order_id', ''));
        $cardNumber = trim((string) $request->input('card_number', ''));
        $trackingCode = trim((string) $request->input('tracking_code', ''));
        $gatewayId = trim((string) $request->input('gateway_id', ''));
        $isPaystar = $refNum !== '' || $paystarOrderId !== '';
        $isBitpay = ! $isPaystar && $idGet !== '' && $transId !== '';

        $order = $isPaystar
            ? PropertyListingSubscriptionOrder::query()->where('gateway', 'paystar')->where('status', 'pending')
                ->where(fn ($q) => ($refNum !== '' ? $q->where('raw_response->ref_num', $refNum) : $q)
                    ->when($paystarOrderId !== '', fn ($query) => $query->orWhere('raw_response->paystar_order_id', $paystarOrderId)))->first()
            : ($isBitpay
                ? PropertyListingSubscriptionOrder::query()->where('gateway', 'bitpay')->where('status', 'pending')->where('id_get', $idGet)->first()
                : PropertyListingSubscriptionOrder::query()->where('gateway', 'zarinpal')->where('status', 'pending')->where('authority', $authority)
                    ->when($gatewayId !== '', fn ($q) => $q->where('gateway_id', $gatewayId))->first());

        if (! $order || ($isPaystar ? ($refNum === '' && $paystarOrderId === '') : ($isBitpay ? ($idGet === '' || $transId === '') : ($authority === '' || $status !== 'OK')))) {
            if ($order && $status !== 'OK') {
                $order->update(['status' => 'failed']);
            }
            return redirect()->route('properties.wallet')->with('error', 'تراکنش معتبر یا پرداخت موفقی برای اشتراک پیدا نشد.');
        }

        try {
            $settings = $registry->find($order->gateway_id);
            if (! is_array($settings)) {
                throw new RuntimeException('Configured payment gateway is unavailable.');
            }
            $amountRial = (int) data_get($order->raw_response, 'amount_rial', 0);
            if ($amountRial <= 0 || $amountRial !== (int) $order->amount * 10) {
                throw new RuntimeException('Stored subscription payment amount is invalid.');
            }
            if ($isPaystar) {
                $storedRef = (string) data_get($order->raw_response, 'ref_num', '');
                $storedOrder = (string) data_get($order->raw_response, 'paystar_order_id', '');
                if (($refNum !== '' && ($storedRef === '' || ! hash_equals($storedRef, $refNum)))
                    || ($paystarOrderId !== '' && ($storedOrder === '' || ! hash_equals($storedOrder, $paystarOrderId)))
                    || $refNum === '' || $cardNumber === '' || $trackingCode === '') {
                    throw new RuntimeException('Paystar callback data does not match the pending order.');
                }
            }
            $verification = $isPaystar
                ? $paystar->verify($refNum, $amountRial, $cardNumber, $trackingCode, $settings)
                : ($isBitpay ? $bitpay->verify($idGet, $transId, $settings) : $zarinpal->verify($authority, $amountRial, $settings));
            $verified = $isPaystar
                ? (bool) data_get($verification, 'verified', false)
                : ($isBitpay
                    ? (int) data_get($verification, 'status', 0) === 1 && (int) data_get($verification, 'amount', 0) === $amountRial && (string) data_get($verification, 'factorId', '') === (string) $order->id
                    : in_array((int) data_get($verification, 'data.code', 0), [100, 101], true));
            if (! $verified) {
                throw new RuntimeException('Gateway did not verify the subscription payment.');
            }

            DB::transaction(function () use ($order, $verification, $isPaystar, $isBitpay, $refNum, $transId, $authority) {
                User::query()->whereKey($order->user_id)->lockForUpdate()->firstOrFail();
                $locked = PropertyListingSubscriptionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'paid') {
                    return;
                }
                if ($locked->status !== 'pending') {
                    throw new RuntimeException('Subscription order is no longer pending.');
                }
                $now = now();
                $current = PropertyListingSubscription::query()->where('user_id', $locked->user_id)
                    ->where('status', 'active')->where('expires_at', '>', $now)->lockForUpdate()->latest('expires_at')->first();
                $start = $current ? $current->expires_at->copy() : $now;
                $end = $start->copy()->addDays((int) $locked->duration_days);
                if ($current) {
                    $current->update(['plan_key' => $locked->plan_key, 'plan_name' => $locked->plan_name, 'expires_at' => $end]);
                } else {
                    PropertyListingSubscription::create([
                        'user_id' => $locked->user_id, 'plan_key' => $locked->plan_key, 'plan_name' => $locked->plan_name,
                        'status' => 'active', 'starts_at' => $start, 'expires_at' => $end,
                    ]);
                }
                $locked->update([
                    'status' => 'paid', 'paid_at' => $now,
                    'ref_id' => $isPaystar ? $refNum : ($isBitpay ? $transId : (string) data_get($verification, 'data.ref_id', $authority)),
                    'raw_response' => array_merge($locked->raw_response ?? [], ['verification' => $verification]),
                ]);
            });

            return redirect()->route('properties.wallet')->with('status', 'پرداخت تأیید شد؛ اشتراک ویژه بازار املاک برای حساب شما فعال شد.');
        } catch (\Throwable $e) {
            Log::warning('Property listing subscription payment verification failed', ['order_id' => $order->id, 'exception' => $e::class]);
            return redirect()->route('properties.wallet')->with('error', 'تأیید پرداخت اشتراک از سمت درگاه ممکن نشد؛ اشتراک فعال نشد.');
        }
    }
}
