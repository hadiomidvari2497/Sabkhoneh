@extends('layouts.app')
@section('title','اتصال بله')
@section('content')
<div class="card" style="max-width:760px;margin:0 auto">
  <h2 style="font-size:20px;font-weight:800">اتصال بازوی بله صابخونه</h2>
  <p style="line-height:1.9;color:var(--muted)">اتصال کاملاً اختیاری است. با اتصال حساب بله، در مراحل بعد می‌توانید نوع اعلان‌هایی را که از این مسیر دریافت می‌کنید، جداگانه انتخاب کنید. پیامک فعلی شما بدون تغییر باقی می‌ماند.</p>
  @if(!$baleConfigured)
    <p class="hint">بازوی بله هنوز در تنظیمات سرور فعال نشده است.</p>
  @elseif($connection)
    <p style="color:var(--success);font-weight:700">حساب بله متصل است</p>
    <p class="hint">تاریخ اتصال: {{ $connection->connected_at?->format('Y/m/d H:i') }}</p>
    <form method="POST" action="{{ route('profile.bale.disconnect') }}" data-confirm="اتصال بله از حساب شما قطع شود؟">@csrf @method('DELETE')<button class="btn" type="submit">قطع اتصال بله</button></form>
  @else
    <form method="POST" action="{{ route('profile.bale.connect') }}">@csrf<button class="btn" type="submit">ساخت لینک اتصال به بله</button></form>
    @if(session('bale_link'))
      <div style="margin-top:16px;padding:14px;border:1px dashed var(--line);border-radius:12px">
        <p>لینک زیر را باز کنید و در بازوی صابخونه دکمه شروع را بزنید.</p>
        <a href="{{ session('bale_link') }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ session('bale_link') }}</a>
        <p class="hint">این لینک یک‌بارمصرف است و پس از ۱۰ دقیقه منقضی می‌شود.</p>
      </div>
    @endif
  @endif
  @error('bale')<p style="color:var(--danger)">{{ $message }}</p>@enderror
  <p style="margin-top:18px"><a href="{{ route('profile.edit') }}">بازگشت به پروفایل</a></p>
</div>
@endsection
