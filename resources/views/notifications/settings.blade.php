@extends($isAdmin ? 'admin.layout' : 'layouts.app')
@section('title', 'تنظیمات اعلان‌ها')
@section('content')
<div class="card" style="margin-bottom:18px">
  <div class="page-h" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div>
      <h2>تنظیمات کانال دریافت اعلان‌ها</h2>
      <p class="muted" style="line-height:1.9;margin:8px 0 0">مشخص کنید هر نوع پیام از چه راهی برای شما ارسال شود. می‌توانید چند کانال را هم‌زمان فعال کنید.</p>
    </div>
    @if($isAdmin)
      <a class="btn sec" href="{{ route('admin.account') }}">بازگشت به حساب مدیر</a>
    @else
      <a class="btn sec" href="{{ route('profile.edit') }}">بازگشت به پروفایل</a>
    @endif
  </div>
</div>

@include('notifications.channel-preferences')

@if($isAdmin)
  <div class="card" style="margin-top:18px">
    <div class="page-h"><h2>ارسال اعلان آزمایشی</h2></div>
    <p class="muted" style="line-height:1.9;margin:8px 0 14px">برای بررسی عملکرد کانال‌های انتخاب‌شده، یک پیام آزمایشی فقط به حساب مدیریت فعلی ارسال می‌شود. این بخش مستقل از تنظیمات اتصال ربات بله است.</p>
    <form method="POST" action="{{ route('admin.account.notification-channels.test') }}" data-confirm="یک اعلان آزمایشی به کانال‌های انتخاب‌شده همین حساب ارسال شود؟">
      @csrf
      <button class="btn" type="submit">ارسال آزمایشی اعلان</button>
    </form>
    @error('notification_test')<p class="e" style="margin-top:10px">{{ $message }}</p>@enderror
  </div>
@endif
@endsection
