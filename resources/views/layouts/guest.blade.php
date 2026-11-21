<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png"><link rel="icon" type="image/png" sizes="192x192" href="/pwa/icon-192.png"><link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#2a9b8f">
<meta name="color-scheme" content="light">
<title>@yield('title', 'صابخونه')</title>
<link rel="preload" href="{{ asset('fonts/vazirmatn/Vazirmatn-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
<link rel="stylesheet" href="{{ asset('css/auth.css') }}">
<link rel="stylesheet" href="{{ asset('css/auth-polish.css') }}?v={{ @filemtime(public_path('css/auth-polish.css')) }}">
<link rel="stylesheet" href="{{ asset('css/jdate.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap-toast.rtl.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/sweetalert2/sweetalert2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/notify.css') }}">
</head>
<body class="auth">
@if(session('status'))<div data-borjik-flash="status" hidden>{{ session('status') }}</div>@endif
@if(session('success'))<div data-borjik-flash="success" hidden>{{ session('success') }}</div>@endif
@if(session('warning'))<div data-borjik-flash="warning" hidden>{{ session('warning') }}</div>@endif
@if(session('error'))<div data-borjik-flash="error" hidden>{{ session('error') }}</div>@endif
@if($errors->has('general'))<div data-borjik-flash="error" hidden>{{ $errors->first('general') }}</div>@endif
<div class="shell">
  @php
    // «بازار» فقط روی صفحه‌های ورود نمایش داده می‌شود؛ پروفایل و دعوت همیشه نسخه‌ی مدیریت ساختمان را دارند.
    $isLoginPage = request()->routeIs('login', 'two-factor.challenge');
    $loginContext = $isLoginPage && session('login_origin') === 'market' ? 'market' : 'building';
@endphp
<aside class="brand-panel" data-context="{{ $loginContext }}">
    <div class="bp-top"><div class="logo logo-img"><img src="{{ asset('images/sabkhoneh-mark.png') }}" alt="" width="40" height="40"></div><b>صابخونه</b><span class="bp-chip">{{ $loginContext === 'market' ? 'بازار املاک' : 'مدیریت ساختمان' }}</span></div>
    <div class="bp-mid">
      @if($loginContext === 'market')
      <h2>خانه‌ی بعدی‌ات،<br><em>یک جست‌وجو</em> فاصله دارد</h2>
      <p>آگهی‌های خرید، فروش و اجاره را ببین، نشان کن و مستقیم با مالک یا مشاور گفتگو کن.</p>
      <ul class="bp-list">
        <li><i>✓</i><div><b>آگهی‌های تازه و معتبر</b><span>فیلتر دقیق شهر، محله، قیمت و متراژ</span></div></li>
        <li><i>✓</i><div><b>گفتگوی مستقیم</b><span>بدون واسطه با مالک یا مشاور پیام بده</span></div></li>
        <li><i>✓</i><div><b>نشان کن و پیگیری کن</b><span>آگهی‌های موردعلاقه‌ات همیشه دم دست است</span></div></li>
      </ul>
      @else
      <h2>مدیریت ساختمان،<br><em>ساده و شفاف</em></h2>
      <p>شارژ، پرداخت، درخواست‌ها و اطلاع‌رسانی ساختمان شما در یک سامانه‌ی فارسی.</p>
      <ul class="bp-list">
        <li><i>✓</i><div><b>شارژ خودکار</b><span>۱۰ روش محاسبه و صدور صورت‌حساب با یک کلید</span></div></li>
        <li><i>✓</i><div><b>پرداخت و تأیید فیش</b><span>وضعیت مالی هر واحد همیشه به‌روز</span></div></li>
        <li><i>✓</i><div><b>برای مدیران و ساکنین</b><span>هر کس فقط چیزی را می‌بیند که به او مربوط است</span></div></li>
      </ul>
      @endif
    </div>
    <div class="bp-foot">© صابخونه — سامانه‌ی مدیریت ساختمان</div>
  </aside>

  <main class="form-panel">
    @if($isLoginPage)
    <a class="back-link" href="{{ $loginContext === 'market' ? route('properties.index') : route('home') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>{{ $loginContext === 'market' ? 'بازگشت به بازار املاک' : 'بازگشت به صفحه اصلی' }}</a>
    @endif
    <div class="fp-inner @yield('wide')">
      @yield('content')
    </div>
  </main>
</div>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script src="{{ asset('js/ui.js') }}"></script>
<script src="{{ asset('js/jdate.js') }}"></script>
<script src="{{ asset('js/auth.js') }}"></script>
</body>
</html>
