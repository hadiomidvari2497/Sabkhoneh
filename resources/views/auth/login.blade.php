@extends('layouts.guest')
@section('title', 'ورود | صابخونه')
@section('content')
@if($step === 'code')
  <span class="fp-badge" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.500-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
  <h1 class="h1">کد تأیید را وارد کنید</h1>
  <p class="lead">کد ۶ رقمی از طریق <b>{{ $otpChannel === 'bale' ? 'بله' : 'پیامک' }}</b> برای شماره‌ی <b dir="ltr">{{ \\App\\Support\\Fa::digits($mobile) }}</b> ارسال شد.</p>
  <form method="POST" action="{{ route('login.otp.verify') }}">@csrf
    <div class="field">
      <input class="otp" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••" data-digits required>
      @error('code')<div class="err">{{ $message }}</div>@enderror
    </div>
    <button class="btn" type="submit">ورود <svg class="btn-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></button>
  </form>
  <div class="row">
    <form method="POST" action="{{ route('login.reset') }}">@csrf<button class="lnk" type="submit">ویرایش شماره</button></form>
    <form method="POST" action="{{ route('login.otp') }}" data-countdown="60">@csrf
      <input type="hidden" name="mobile" value="{{ $mobile }}">
      <input type="hidden" name="channel" value="{{ $otpChannel }}">
      <button class="lnk" type="submit" data-resend>ارسال دوباره‌ی کد<span data-count-label></span></button>
    </form>
  </div>
  @error('mobile')<div class="alert err" style="margin-top:14px">{{ $message }}</div>@enderror
@else
  <span class="fp-badge" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg></span>
  <h1 class="h1">ورود به صابخونه</h1>
  @if($otpEnabled)
  <p class="lead">با شماره‌ی موبایل وارد شوید یا ثبت‌نام کنید؛ نیازی به رمز عبور نیست.</p>
  @else
  <p class="lead">با شماره‌ی موبایل و رمز عبور وارد شوید.</p>
  @endif

  @if($otpEnabled && $passwordEnabled)
  <div class="seg" role="tablist">
    <button type="button" class="on" data-tab="otp" role="tab">کد ورود</button>
    <button type="button" data-tab="pw" role="tab">رمز عبور</button>
  </div>
  @endif

  @if(! $otpEnabled && ! $passwordEnabled)
    <div class="alert err">ورود به سامانه موقتاً غیرفعال است. لطفاً بعداً تلاش کنید.</div>
  @endif

  @if($otpEnabled)
  <form method="POST" action="{{ route('login.otp') }}" data-pane="otp">@csrf
    <div class="field">
      <label for="m1">شماره‌ی موبایل</label>
      <div class="phone"><input id="m1" name="mobile" inputmode="tel" autocomplete="tel" placeholder="۹۱۲۳۴۵۶۷۸۹" value="{{ old('mobile') }}" required></div>
      @error('mobile')<div class="err">{{ $message }}</div>@enderror
    </div>
    <fieldset class="field" style="border:0;padding:0;margin:0 0 18px">
      <legend style="font-size:13px;font-weight:700;margin-bottom:9px">روش دریافت کد ورود</legend>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <label style="display:flex;align-items:center;gap:7px;padding:10px 14px;border:1px solid var(--border,#d8e2dc);border-radius:12px;cursor:pointer">
          <input type="radio" name="channel" value="sms" @checked(old('channel', 'sms') === 'sms')>
          پیامک
        </label>
        <label style="display:flex;align-items:center;gap:7px;padding:10px 14px;border:1px solid var(--border,#d8e2dc);border-radius:12px;cursor:pointer">
          <input type="radio" name="channel" value="bale" @checked(old('channel') === 'bale')>
          بله
        </label>
      </div>
      <p class="fine" style="margin-top:8px">برای دریافت کد از بله، باید حساب بله‌ات را قبلاً به صابخونه متصل کرده باشی.</p>
    </fieldset>
    <button class="btn" type="submit">دریافت کد تأیید <svg class="btn-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></button>
  </form>
  @endif

  @if($passwordEnabled)
  <form method="POST" action="{{ route('login.password') }}" data-pane="pw" @if($otpEnabled) hidden @endif>@csrf
    <div class="field">
      <label for="m2">شماره‌ی موبایل</label>
      <div class="phone"><input id="m2" name="mobile" inputmode="tel" autocomplete="tel" placeholder="۹۱۲۳۴۵۶۷۸۹" value="{{ old('mobile') }}" required></div>
    </div>
    <div class="field">
      <label for="pw">رمز عبور</label>
      <div class="pw"><input id="pw" type="password" name="password" autocomplete="current-password" required><button type="button">نمایش</button></div>
    </div>
    <button class="btn" type="submit">ورود <svg class="btn-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></button>
  </form>
  @endif

  <p class="fine"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>با ورود، قوانین و حریم خصوصی صابخونه را می‌پذیرید.</p>
@endif
@endsection
