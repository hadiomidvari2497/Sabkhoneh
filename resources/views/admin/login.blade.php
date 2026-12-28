@extends('layouts.admin-guest')
@section('title', 'ورود مدیر سیستم')
@section('content')
<h1 class="h1">پنل مدیریت سیستم</h1>
<p class="lead">نام کاربری و رمز عبور حساب مدیریت را وارد کنید.</p>

@if($errors->any())
  <div class="login-error" role="alert" id="login-error">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('admin.login.submit') }}" id="admin-login">
  @csrf
  <div class="field">
    <label for="username">نام کاربری</label>
    <input id="username" name="username" dir="ltr" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="60" required
      @error('username') aria-invalid="true" aria-describedby="login-error" @enderror {{ old('username') ? '' : 'autofocus' }}>
  </div>
  <div class="field">
    <label for="password">رمز عبور</label>
    <div class="pw">
      <input id="password" type="password" name="password" dir="ltr" autocomplete="current-password" required aria-describedby="key-warning" {{ old('username') ? 'autofocus' : '' }}>
      <button type="button" aria-controls="password">نمایش</button>
    </div>
    <p class="key-warning" id="key-warning" role="status" hidden></p>
  </div>
  <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> مرا در این دستگاه وارد نگه دار</label>
  <button class="btn" type="submit" data-busy-label="در حال بررسی…">ورود به پنل</button>
</form>
<p class="fine">این صفحه مخصوص مدیران سامانه است. <a href="{{ url('/login') }}">ورود ساکنان و مدیران ساختمان</a></p>
<script src="{{ asset('js/admin-login.js') }}?v={{ @filemtime(public_path('js/admin-login.js')) }}" defer></script>
@endsection
