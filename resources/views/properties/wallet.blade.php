@extends('layouts.marketplace')
@section('title', 'کیف پول و ارتقای حساب')
@push('head')<link rel="stylesheet" href="{{ asset('css/wallet.css') }}?v={{ @filemtime(public_path('css/wallet.css')) }}"><link rel="stylesheet" href="{{ asset('css/market-polish-pages.css') }}?v={{ @filemtime(public_path('css/market-polish-pages.css')) }}">@endpush
@push('scripts')<script src="{{ asset('js/wallet.js') }}?v={{ @filemtime(public_path('js/wallet.js')) }}" defer></script>@endpush
@section('content')
@php
    $F = \App\Support\Fa::class;
    $ico = function (string $name): string {
        $paths = [
            'up' => 'M12 19V5M5 12l7-7 7 7',
            'down' => 'M12 5v14M19 12l-7 7-7-7',
            'renew' => 'M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5',
            'check' => 'M20 6 9 17l-5-5',
            'clock' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
            'x' => 'M18 6 6 18M6 6l12 12',
            'crown' => 'M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5L3 8z',
            'copy' => 'M9 9h10v10H9zM5 15V5h10',
            'bolt' => 'M13 2 4 14h7l-1 8 9-12h-7l1-8z',
            'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3zM9 12l2 2 4-4',
            'plus' => 'M12 5v14M5 12h14',
        ];

        return '<svg class="wl-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.($paths[$name] ?? '').'"/></svg>';
    };
    $gatewayCount = count($paymentGateways);
    $canPay = $gatewayCount > 0;
    $firstGateway = $canPay ? array_key_first($paymentGateways) : '';
    $daysLeft = $subscription ? max(0, (int) ceil(now()->diffInDays($subscription->expires_at, false))) : 0;
    $hasBuildingSubscription = $buildingSubscription !== null;
    $statusMap = ['paid' => ['پرداخت موفق', 'ok'], 'pending' => ['در انتظار پرداخت', 'wait'], 'failed' => ['ناموفق', 'bad']];
    $typeMap = ['purchase' => ['خرید اعتبار', 'up'], 'consume' => ['مصرف اعتبار', 'down'], 'renewal' => ['تمدید آگهی', 'renew']];
@endphp

{{-- ───── کارت کیف پول ───── --}}
<section class="wl-hero" aria-labelledby="wl-title">
    <div class="wl-card">
        <div class="wl-card-top">
            <div>
                <span class="wl-eyebrow">حساب بازار املاک</span>
                <h1 id="wl-title">کیف پول و ارتقای حساب</h1>
                <p>اعتبار آگهی‌ها، اشتراک ویژه و تمام پرداخت‌های بازار املاک را یکجا مدیریت کنید.</p>
            </div>
            <span class="wl-plan-chip @if($subscription || $hasBuildingSubscription) is-pro @endif">{!! $ico($subscription || $hasBuildingSubscription ? 'crown' : 'shield') !!}{{ $hasBuildingSubscription ? 'اشتراک ساختمان فعال' : ($subscription ? 'اشتراک ویژه فعال' : 'حساب عادی') }}</span>
        </div>
        <div class="wl-balance" role="group" aria-label="موجودی اعتبار">
            <small>اعتبار قابل استفاده</small>
            <div class="wl-balance-num"><strong data-count-to="{{ (int) $availableCredits }}">{{ $F::num($availableCredits) }}</strong><span>اعتبار آگهی</span></div>
        </div>
        <dl class="wl-stats">
            <div><dt>کل اعتبار دریافتی</dt><dd>{{ $F::num($creditStats['added']) }}</dd></div>
            <div><dt>اعتبار مصرف‌شده</dt><dd>{{ $F::num($creditStats['used']) }}</dd></div>
            <div><dt>{{ $hasBuildingSubscription ? 'اشتراک ساختمان' : ($subscription ? 'روز باقی‌مانده اشتراک' : 'اشتراک ویژه') }}</dt><dd>{{ $hasBuildingSubscription ? 'فعال' : ($subscription ? $F::num($daysLeft) : 'غیرفعال') }}</dd></div>
        </dl>
        <div class="wl-actions">
            <a class="wl-btn wl-btn-solid" href="#credits">{!! $ico('plus') !!}خرید اعتبار</a>
            <a class="wl-btn wl-btn-ghost" href="#subscription">{!! $ico('crown') !!}اشتراک ویژه</a>
            <a class="wl-btn wl-btn-ghost" href="{{ route('properties.create') }}">ثبت آگهی جدید</a>
        </div>
    </div>
</section>

@if(session('status'))<div class="wl-alert is-ok" role="status">{!! $ico('check') !!}<span>{{ session('status') }}</span></div>@endif
@if(session('error'))<div class="wl-alert is-bad" role="alert">{!! $ico('x') !!}<span>{{ session('error') }}</span></div>@endif
@if($errors->any())<div class="wl-alert is-bad" role="alert">{!! $ico('x') !!}<span>{{ $errors->first() }}</span></div>@endif
@if($availableCredits <= 0 && ! $subscription && ! $hasBuildingSubscription)
    <div class="wl-alert is-warn" role="status">{!! $ico('bolt') !!}<span>اعتبار شما تمام شده است؛ برای انتشار و تمدید آگهی یک بسته اعتبار یا اشتراک ویژه تهیه کنید.</span></div>
@endif

{{-- ───── روش پرداخت (یک انتخاب برای همه‌ی خریدها) ───── --}}
@if($canPay)
    <section class="wl-pay" aria-labelledby="wl-pay-title" data-gateway-picker>
        <div class="wl-pay-head">
            <h2 id="wl-pay-title">{!! $ico('shield') !!}پرداخت امن</h2>
            <p>پرداخت در درگاه بانکی انجام می‌شود و اعتبار پس از تأیید قطعی پرداخت به حساب شما افزوده خواهد شد.</p>
        </div>
        @if($gatewayCount > 1)
            <div class="wl-gateways" role="radiogroup" aria-label="درگاه پرداخت">
                @foreach($paymentGateways as $gatewayId => $gateway)
                    <label class="wl-gateway"><input type="radio" name="wallet_gateway" value="{{ $gatewayId }}" @checked($loop->first)><span>{{ $gateway['provider_name'] ?? $gateway['driver'] }}</span></label>
                @endforeach
            </div>
        @else
            <span class="wl-gateway-one">درگاه: {{ $paymentGateways[$firstGateway]['provider_name'] ?? $paymentGateways[$firstGateway]['driver'] }}</span>
        @endif
    </section>
@endif

{{-- ───── اشتراک ویژه ───── --}}
<section class="wl-section" id="subscription" aria-labelledby="wl-sub-title">
    <div class="wl-head">
        <div><h2 id="wl-sub-title">اشتراک ویژه بازار املاک</h2><p>با اشتراک ویژه، ثبت و تمدید آگهی بدون مصرف اعتبار انجام می‌شود؛ ویژه‌سازی و نردبان همچنان از اعتبار کسر می‌شوند.</p></div>
        @if($subscription)<span class="wl-badge is-ok">اشتراک فعال</span>@endif
    </div>

    @if($buildingSubscription)
        <div class="wl-empty">
            اشتراک فعال ساختمان{{ $buildingSubscription->building?->name ? ' «'.$buildingSubscription->building->name.'»' : '' }} برای حساب شما ثبت شده است؛ به همین دلیل ثبت و تمدید آگهی در بازار املاک برای شما نامحدود و بدون نیاز به اعتبار یا اشتراک ویژه بازار است. خرید اشتراک ویژه بازار برای این حساب غیرفعال است.
        </div>
    @elseif($subscription)
        <div class="wl-active">
            <div class="wl-ring" style="--p:{{ $subscriptionProgress ?? 100 }}" role="img" aria-label="{{ $F::num($daysLeft) }} روز از اشتراک باقی مانده است"><span><strong>{{ $F::num($daysLeft) }}</strong><small>روز</small></span></div>
            <dl class="wl-active-info">
                <div><dt>اشتراک فعلی</dt><dd>{{ $subscription->plan_name }}</dd></div>
                <div><dt>اعتبار تا</dt><dd>{{ $F::date($subscription->expires_at, 'Y/m/d H:i') }}</dd></div>
                @if($subscription->starts_at)<div><dt>شروع اشتراک</dt><dd>{{ $F::date($subscription->starts_at, 'Y/m/d') }}</dd></div>@endif
            </dl>
        </div>
        <p class="wl-note">با خرید پلن جدید، مدت آن به پایان اشتراک فعلی اضافه می‌شود.</p>
    @else
        <p class="wl-note">در حال حاضر اشتراک ویژه فعالی ندارید. یکی از پلن‌های زیر را انتخاب کنید.</p>
    @endif

    @if($plans->isEmpty())
        <div class="wl-empty">هنوز پلن اشتراک فعالی برای خرید تعریف نشده است.</div>
    @elseif(! $canPay)
        <div class="wl-empty">درگاه پرداخت آنلاین فعال نیست؛ خرید اشتراک فعلاً امکان‌پذیر نیست.</div>
    @else
        <div class="wl-grid">
            @foreach($plans as $plan)
                <article class="wl-plan @if($plan['best']) is-best @endif">
                    @if($plan['best'])<span class="wl-ribbon">به‌صرفه‌ترین</span>@endif
                    <h3>{{ $plan['name'] }}</h3>
                    @if(! empty($plan['description']))<p class="wl-desc">{{ $plan['description'] }}</p>@endif
                    <div class="wl-price"><strong>{{ $F::money((int) $plan['price']) }}</strong><small>برای {{ $F::num((int) $plan['duration_days']) }} روز@if($plan['per_day']) · روزی حدود {{ $F::num($plan['per_day']) }} تومان @endif</small></div>
                    <ul class="wl-perks">
                        <li>{!! $ico('check') !!}ثبت و تمدید آگهی بدون مصرف اعتبار</li>
                        <li>{!! $ico('check') !!}مدت اشتراک به اشتراک فعلی اضافه می‌شود</li>
                    </ul>
                    <form class="wl-buy" method="POST" action="{{ route('properties.subscriptions.buy') }}">
                        @csrf
                        <input type="hidden" name="plan_key" value="{{ $plan['key'] }}">
                        <input type="hidden" name="gateway_id" value="{{ $firstGateway }}">
                        <button class="wl-btn wl-btn-solid wl-block" type="submit" data-loading-text="در حال انتقال به درگاه…">{{ $subscription ? 'تمدید با این پلن' : 'خرید اشتراک' }}</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
</section>

{{-- ───── خرید اعتبار ───── --}}
<section class="wl-section" id="credits" aria-labelledby="wl-credit-title">
    <div class="wl-head">
        <div><h2 id="wl-credit-title">خرید اعتبار آگهی</h2><p>برای انتشار آگهی‌های بیشتر، ویژه‌سازی و نردبان از اعتبار استفاده کنید.</p></div>
        <span class="wl-badge">{{ $F::num($availableCredits) }} اعتبار</span>
    </div>
    @if($packages->isEmpty())
        <div class="wl-empty">در حال حاضر بسته اعتباری فعالی برای خرید وجود ندارد.</div>
    @elseif(! $canPay)
        <div class="wl-empty">درگاه پرداخت آنلاین فعال نیست؛ خرید اعتبار فعلاً امکان‌پذیر نیست.</div>
    @else
        <div class="wl-grid">
            @foreach($packages as $package)
                <article class="wl-package @if($package['best']) is-best @endif">
                    @if($package['best'])<span class="wl-ribbon">به‌صرفه‌ترین</span>@endif
                    <div class="wl-qty"><strong>{{ $F::num((int) $package['quantity']) }}</strong><span>اعتبار</span></div>
                    <div class="wl-price"><strong>{{ $F::money((int) $package['price']) }}</strong>
                        <small>@if($package['per_credit'])هر اعتبار حدود {{ $F::num($package['per_credit']) }} تومان @endif @if($package['saving'] > 0)<em class="wl-save">{{ $F::num($package['saving']) }}٪ ارزان‌تر</em>@endif</small>
                    </div>
                    <form class="wl-buy" method="POST" action="{{ route('properties.packages.buy') }}">
                        @csrf
                        <input type="hidden" name="quantity" value="{{ (int) $package['quantity'] }}">
                        <input type="hidden" name="gateway_id" value="{{ $firstGateway }}">
                        <button class="wl-btn {{ $package['best'] ? 'wl-btn-solid' : 'wl-btn-outline' }} wl-block" type="submit" data-loading-text="در حال انتقال به درگاه…">خرید اعتبار</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
</section>

{{-- ───── تاریخچه ───── --}}
<section class="wl-section" id="history" aria-labelledby="wl-history-title" data-tabs>
    <div class="wl-head">
        <h2 id="wl-history-title">تاریخچه</h2>
        <div class="wl-tabs" role="tablist" aria-label="نوع تاریخچه">
            <button type="button" role="tab" id="tab-ledger" aria-controls="panel-ledger" aria-selected="true">گردش اعتبار</button>
            <button type="button" role="tab" id="tab-payments" aria-controls="panel-payments" aria-selected="false" tabindex="-1">پرداخت‌ها</button>
        </div>
    </div>

    <div id="panel-ledger" role="tabpanel" aria-labelledby="tab-ledger" tabindex="0">
        <h3 class="wl-panel-title">گردش اعتبار</h3>
        @if($transactions->isEmpty())
            <div class="wl-empty">هنوز تراکنشی برای اعتبار حساب شما ثبت نشده است.</div>
        @else
            <ul class="wl-list">
                @foreach($transactions as $transaction)
                    @php([$typeLabel, $typeIcon] = $typeMap[$transaction->type] ?? ['تراکنش اعتبار', $transaction->quantity > 0 ? 'up' : 'down'])
                    <li class="wl-row">
                        <span class="wl-row-ico {{ $transaction->quantity > 0 ? 'is-in' : 'is-out' }}">{!! $ico($typeIcon) !!}</span>
                        <div class="wl-row-main"><b>{{ $transaction->description ?: $typeLabel }}</b><small>{{ $typeLabel }} · {{ $F::date($transaction->created_at, 'Y/m/d H:i') }}</small></div>
                        <span class="wl-delta {{ $transaction->quantity > 0 ? 'wallet-positive' : 'wallet-negative' }}">{{ $transaction->quantity > 0 ? '+' : '−' }}{{ $F::num(abs($transaction->quantity)) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div id="panel-payments" role="tabpanel" aria-labelledby="tab-payments" tabindex="0">
        <h3 class="wl-panel-title">تاریخچه پرداخت‌ها</h3>
        @if($payments->isEmpty())
            <div class="wl-empty">هنوز پرداختی برای بازار املاک ثبت نشده است.</div>
        @else
            <ul class="wl-list">
                @foreach($payments as $payment)
                    @php([$statusLabel, $statusClass] = $statusMap[$payment['status']] ?? [$payment['status'], 'wait'])
                    <li class="wl-row">
                        <span class="wl-row-ico is-{{ $statusClass }}">{!! $ico($statusClass === 'ok' ? 'check' : ($statusClass === 'bad' ? 'x' : 'clock')) !!}</span>
                        <div class="wl-row-main">
                            <b>{{ $payment['title'] }}</b>
                            <small>{{ $F::date($payment['date'], 'Y/m/d H:i') }}
                                @if($payment['ref']) · کد پیگیری: <button type="button" class="wl-copy" data-copy="{{ $payment['ref'] }}" aria-label="کپی کد پیگیری {{ $payment['ref'] }}"><bdi>{{ $payment['ref'] }}</bdi>{!! $ico('copy') !!}</button>@endif
                            </small>
                        </div>
                        <div class="wl-row-side"><b>{{ $F::money($payment['amount']) }}</b><span class="wl-status is-{{ $statusClass }}">{{ $statusLabel }}</span></div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>

{{-- ───── سؤال‌های رایج ───── --}}
<section class="wl-faq" aria-labelledby="wl-faq-title">
    <h2 id="wl-faq-title">سؤال‌های رایج</h2>
    <details><summary>اعتبار برای چه کارهایی مصرف می‌شود؟</summary><p>برای انتشار آگهی‌های بیشتر، تمدید، ویژه‌سازی و نردبان از اعتبار استفاده می‌شود. اگر اشتراک ویژه فعال باشد، ثبت و تمدید آگهی بدون مصرف اعتبار انجام می‌شود اما ویژه‌سازی و نردبان همچنان از اعتبار کسر می‌شوند.</p></details>
    <details><summary>اعتبار چه زمانی به حساب من اضافه می‌شود؟</summary><p>اعتبار پس از تأیید قطعی پرداخت به حساب شما افزوده می‌شود. اگر پرداخت ناموفق باشد، چیزی به حساب شما اضافه نمی‌شود و می‌توانید دوباره تلاش کنید.</p></details>
    <details><summary>اگر اشتراک داشته باشم و پلن جدید بخرم چه می‌شود؟</summary><p>مدت پلن جدید به پایان اشتراک فعلی اضافه می‌شود و زمانی از دست نمی‌رود.</p></details>
</section>
@endsection
