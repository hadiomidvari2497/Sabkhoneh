@extends('admin.layout')
@section('title','اتصال بله')
@section('content')
<div class="card">
  <div class="page-h"><h2>اتصال بازوی بله صابخونه</h2></div>
  <p style="line-height:1.9">این اتصال برای حساب مدیر پنل اصلی سایت است و مستقل از اتصال تلگرام عمل می‌کند.</p>
  @if(!$baleConfigured)
    <p class="muted">توکن و شناسه بازوی بله هنوز در تنظیمات امن سرور ثبت نشده‌اند.</p>
  @elseif($connection)
    <p><span class="pill">حساب بله متصل است</span></p>
    <p class="muted">تاریخ اتصال: {{ $connection->connected_at?->format('Y/m/d H:i') }}</p>
    <form method="POST" action="{{ route('admin.account.bale.disconnect') }}" data-confirm="اتصال بله از حساب مدیر قطع شود؟">@csrf @method('DELETE')<button class="btn dng" type="submit">قطع اتصال بله</button></form>
  @else
    <form method="POST" action="{{ route('admin.account.bale.connect') }}">@csrf<button class="btn" type="submit">ساخت لینک اتصال به بله</button></form>
    @if(session('bale_link'))
      <div style="margin-top:16px;padding:14px;border:1px dashed var(--line);border-radius:12px">
        <p>لینک را باز کنید و در بازوی صابخونه Start را بزنید.</p>
        <a href="{{ session('bale_link') }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ session('bale_link') }}</a>
        <p class="muted">لینک یک‌بارمصرف است و پس از ۱۰ دقیقه منقضی می‌شود.</p>
      </div>
    @endif
  @endif
  @error('bale')<p class="e">{{ $message }}</p>@enderror
  <p style="margin-top:16px"><a class="btn sec" href="{{ route('admin.account.notification-channels') }}">تنظیمات کانال دریافت اعلان‌ها</a></p>
  <form method="POST" action="{{ route('admin.account.bale.test-notification') }}" style="margin-top:16px" data-confirm="یک اعلان آزمایشی به کانال‌های انتخاب‌شده همین حساب ارسال شود؟">
    @csrf
    <button class="btn" type="submit">ارسال آزمایشی اعلان</button>
    <p class="muted" style="margin-top:8px">پیام آزمایشی فقط برای همین حساب مدیریت و از طریق کانال‌های انتخاب‌شده ارسال می‌شود.</p>
  </form>
  @error('notification_test')<p class="e">{{ $message }}</p>@enderror
  <p style="margin-top:18px"><a href="{{ route('admin.account') }}">بازگشت به حساب من</a></p>
</div>
@endsection
