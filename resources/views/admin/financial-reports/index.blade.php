@extends('admin.layout')
@section('title', 'گزارش‌های مالی جامع')
@section('content')
@php
  $F = \App\Support\Fa::class;
  $gatewayLabels = ['zarinpal' => 'زرین‌پال', 'bitpay' => 'بپی', 'paystar' => 'پی‌استار', 'card_to_card' => 'کارت‌به‌کارت'];
@endphp
@if(session('success'))
  <div class="card" style="border-right:3px solid var(--success,#23865b);color:var(--success,#23865b)">{{ session('success') }}</div>
@endif

<div class="card">
  <div class="page-h">
    <div><h2>مرکز گزارش‌های مالی</h2><p style="color:var(--muted);font-size:13px;line-height:1.9;margin:7px 0 0">گزارش تجمیعی درآمدهای تأییدشده صابخونه از اشتراک ساختمان‌ها و خدمات بازار املاک.</p></div>
    <a class="btn sec" href="{{ route('admin.financial-reports.export', request()->query()) }}">خروجی اکسل‌خوان CSV</a>
    <form method="POST" action="{{ route('admin.financial-reports.cleanup') }}" data-confirm="هشدار: تمام سوابق پرداخت و سفارش‌های مالی نمایش‌داده‌شده در این گزارش، شامل موفق، در انتظار و ناموفق، برای همه تاریخ‌ها حذف می‌شوند. اعتبار فعلی کاربران، دفتر گردش اعتبار و اشتراک‌های فعال حفظ می‌شوند. ادامه می‌دهید؟" data-confirm-title="پاک‌سازی اطلاعات مالی" data-confirm-icon="warning">
      @csrf
      <input type="hidden" name="confirm_cleanup" value="1">
      <button class="btn" type="submit" style="background:#a83232;color:#fff;border-color:#a83232">پاک‌سازی اطلاعات مالی</button>
    </form>
  </div>
  <form method="GET" action="{{ route('admin.financial-reports.index') }}" class="fgrid" style="grid-template-columns:repeat(3,minmax(0,1fr));align-items:end;margin-top:18px">
    <div class="fld"><label for="from">از تاریخ شمسی</label><input id="from" name="from" class="jdate" data-clearable="1" autocomplete="off" placeholder="۱۴۰۵/۰۱/۰۱" value="{{ $filters['from_input'] }}"></div>
    <div class="fld"><label for="to">تا تاریخ شمسی</label><input id="to" name="to" class="jdate" data-clearable="1" autocomplete="off" placeholder="۱۴۰۵/۱۲/۲۹" value="{{ $filters['to_input'] }}"></div>
    <div class="fld"><label for="group">نحوه تجمیع گزارش</label><select id="group" name="group"><option value="monthly" @selected($filters['group'] === 'monthly')>ماهانه</option><option value="yearly" @selected($filters['group'] === 'yearly')>سالانه</option></select></div>
    <div class="fld"><label for="source">منبع درآمد</label><select id="source" name="source"><option value="all">همه منابع</option><option value="subscription_payments" @selected($filters['source'] === 'subscription_payments')>اشتراک ساختمان‌ها</option><option value="property_listing_package_orders" @selected($filters['source'] === 'property_listing_package_orders')>خرید اعتبار آگهی</option><option value="property_listing_subscription_orders" @selected($filters['source'] === 'property_listing_subscription_orders')>اشتراک ویژه بازار املاک</option></select></div>
    <div class="fld"><label for="status">وضعیت تراکنش</label><select id="status" name="status"><option value="all">همه وضعیت‌ها</option><option value="paid" @selected($filters['status'] === 'paid')>موفق</option><option value="pending" @selected($filters['status'] === 'pending')>در انتظار</option><option value="failed" @selected($filters['status'] === 'failed')>ناموفق</option></select></div>
    <div class="fld" style="display:flex;gap:8px;align-items:end"><button class="btn" type="submit">اعمال فیلتر</button><a class="btn sec" href="{{ route('admin.financial-reports.index') }}">پاک‌کردن</a></div>
  </form>
</div>

<div class="feat">
  <div class="card"><small style="color:var(--muted)">درآمد قطعی</small><h2>{{ $F::money($summary['revenue']) }}</h2><small style="color:var(--muted)">فقط پرداخت‌های تأییدشده</small></div>
  <div class="card"><small style="color:var(--muted)">تعداد پرداخت موفق</small><h2>{{ $F::num($summary['paid_count']) }}</h2><small style="color:var(--muted)">تراکنش‌های قطعی</small></div>
  <div class="card"><small style="color:var(--muted)">در انتظار پرداخت</small><h2>{{ $F::num($summary['pending_count']) }}</h2><small style="color:var(--muted)">مبلغ بالقوه: {{ $F::money($summary['pending_amount']) }}</small></div>
  <div class="card"><small style="color:var(--muted)">پرداخت ناموفق</small><h2>{{ $F::num($summary['failed_count']) }}</h2><small style="color:var(--muted)">در بازه انتخابی</small></div>
</div>

<div class="card">
  <div class="page-h"><h2>روند درآمد {{ $filters['group'] === 'yearly' ? 'سالانه' : 'ماهانه' }}</h2><span class="pill">{{ $F::num(count($buckets)) }} دوره</span></div>
  @if(count($buckets))
    @php $maxRevenue = max(1, ...array_column($buckets, 'revenue')); @endphp
    <div style="display:flex;align-items:end;gap:10px;min-height:190px;overflow-x:auto;padding:16px 4px 4px">
      @foreach($buckets as $bucket)
        <div style="min-width:54px;flex:1;display:flex;flex-direction:column;align-items:center;justify-content:end;gap:7px">
          <b style="font-size:10px;white-space:nowrap">{{ $F::short($bucket['revenue']) }}</b>
          <div title="{{ $F::money($bucket['revenue']) }}" style="height:{{ max(5, (int) round($bucket['revenue'] / $maxRevenue * 112)) }}px;width: min(34px,75%);border-radius:8px 8px 3px 3px;background:var(--primary,#1c6b5c)"></div>
          <small style="font-size:10px;color:var(--muted);white-space:nowrap">{{ $bucket['label'] }}</small>
          <small style="font-size:9px;color:var(--muted)">{{ $F::num($bucket['transactions']) }} پرداخت</small>
        </div>
      @endforeach
    </div>
  @else
    <div class="empty">برای این بازه پرداخت موفقی ثبت نشده است.</div>
  @endif
</div>

<div class="card">
  <div class="page-h"><h2>تفکیک درآمد بر اساس محصول</h2></div>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>منبع درآمد</th><th>درآمد قطعی</th><th>پرداخت موفق</th><th>در انتظار</th><th>ناموفق</th><th>مبلغ در انتظار</th></tr></thead><tbody>
  @forelse($breakdown as $item)
    <tr><td><b>{{ $item['label'] }}</b></td><td><b>{{ $F::money($item['revenue']) }}</b></td><td>{{ $F::num($item['paid_count']) }}</td><td>{{ $F::num($item['pending_count']) }}</td><td>{{ $F::num($item['failed_count']) }}</td><td>{{ $F::money($item['pending_amount']) }}</td></tr>
  @empty
    <tr><td colspan="6">منبع مالی قابل گزارش در پایگاه داده پیدا نشد.</td></tr>
  @endforelse
  </tbody></table></div>
  <p style="color:var(--muted);font-size:11px;line-height:1.8;margin:10px 0 0">مبالغ بر اساس فیلد مبلغ ذخیره‌شده در سفارش و تراکنش، با واحد تومان نمایش داده می‌شوند. سفارش‌های در انتظار یا ناموفق جزو درآمد قطعی نیستند.</p>
</div>

<div class="card">
  <div class="page-h"><h2>آخرین تراکنش‌ها</h2><span class="pill">{{ $F::num(count($payments)) }} مورد</span></div>
  @if(count($payments))
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>منبع</th><th>شناسه</th><th>تاریخ ثبت</th><th>تاریخ پرداخت</th><th>مبلغ</th><th>درگاه</th><th>وضعیت</th><th>شماره پیگیری</th></tr></thead><tbody>
    @foreach($payments as $payment)
      <tr><td>{{ $payment['source'] }}</td><td>#{{ $F::num($payment['id']) }}</td><td>{{ $payment['created_at'] ? $F::date(\Carbon\Carbon::parse($payment['created_at']), 'Y/m/d H:i') : '—' }}</td><td>{{ $payment['paid_at'] ? $F::date(\Carbon\Carbon::parse($payment['paid_at']), 'Y/m/d H:i') : '—' }}</td><td><b>{{ $F::money($payment['amount']) }}</b></td><td>{{ $gatewayLabels[$payment['gateway']] ?? $payment['gateway'] }}</td><td><span class="pill">{{ $payment['status'] }}</span></td><td dir="ltr">{{ $payment['ref_id'] }}</td></tr>
    @endforeach
    </tbody></table></div>
  @else
    <div class="empty">تراکنشی مطابق فیلترها وجود ندارد.</div>
  @endif
</div>

<div class="card" style="border-right:3px solid var(--warning,#d59b35)">
  <b>درباره سود و هزینه‌ها</b>
  <p style="color:var(--muted);font-size:12px;line-height:1.9;margin:7px 0 0">این نسخه درآمد ناخالص دریافتی از پرداخت‌های تأییدشده را گزارش می‌کند. هزینه‌های عملیاتی، کارمزد درگاه، مالیات و استرداد وجه هنوز در یک دفتر هزینه/استرداد یکپارچه ثبت نمی‌شوند؛ بنابراین عدد سود خالص نمایش داده نمی‌شود تا اطلاعات ناقص به‌عنوان سود واقعی گزارش نشود.</p>
</div>

<style>
@media(max-width:850px){.feat{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:560px){form.fgrid{grid-template-columns:minmax(0,1fr)!important}.feat{grid-template-columns:minmax(0,1fr)!important}}
</style>
@endsection
