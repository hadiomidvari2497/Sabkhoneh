<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<link rel="icon" href="/favicon.ico" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png"><link rel="icon" type="image/png" sizes="192x192" href="/pwa/icon-192.png"><link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0a1f26">
<meta name="color-scheme" content="light">
<title>@yield('title', 'پنل مدیریت سیستم') | صابخونه</title>
<link rel="preload" href="{{ asset('fonts/vazirmatn/Vazirmatn-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
<link rel="stylesheet" href="{{ asset('css/auth.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap-toast.rtl.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/sweetalert2/sweetalert2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/notify.css') }}">
<link rel="stylesheet" href="{{ asset('css/admin-auth.css') }}?v={{ @filemtime(public_path('css/admin-auth.css')) }}">
</head>
<body class="auth admin-auth">
@if(session('status'))<div data-borjik-flash="status" hidden>{{ session('status') }}</div>@endif
@if(session('success'))<div data-borjik-flash="success" hidden>{{ session('success') }}</div>@endif
@if(session('warning'))<div data-borjik-flash="warning" hidden>{{ session('warning') }}</div>@endif
@if(session('error'))<div data-borjik-flash="error" hidden>{{ session('error') }}</div>@endif
<div class="shell">
  <aside class="brand-panel">
    <div class="bp-top"><div class="logo logo-img"><img src="{{ asset('images/sabkhoneh-mark.png') }}" alt="" width="40" height="40"></div><b>صابخونه</b></div>
    <div class="bp-mid">
      <h2>چراغ کل ساختمان‌ها از این‌جا روشن می‌ماند</h2>
      <p>اشتراک‌ها، پیامک، تنظیمات سایت و دسترسی‌های مدیران.</p>
    </div>
    <div class="facade" aria-hidden="true">
      @for($i = 0; $i < 42; $i++)<i @class(['on' => in_array($i, [3, 16, 37], true)])></i>@endfor
    </div>
  </aside>

  <main class="form-panel">
    <div class="fp-inner">
      @yield('content')
    </div>
  </main>
</div>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script src="{{ asset('js/ui.js') }}"></script>
<script src="{{ asset('js/auth.js') }}"></script>
</body>
</html>
