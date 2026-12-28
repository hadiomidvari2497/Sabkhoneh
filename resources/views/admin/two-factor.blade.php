@extends('layouts.admin-guest')
@section('title', 'تأیید دومرحله‌ای مدیر')
@section('content')
<div class="two-factor-page">
  <div class="two-factor-heading">
    <h1 class="h1">تأیید دومرحله‌ای</h1>
    <p class="lead">کد ۶ رقمی را وارد کنید.</p>
  </div>
  @php($tab = session('two_factor_tab', 'authenticator'))
  @php($otpOn = $tab === 'otp' && ($smsAvailable || $telegramAvailable || $baleAvailable))

  @if($smsAvailable || $telegramAvailable || $baleAvailable)
    <div class="two-factor-tabs" role="tablist" aria-label="روش تأیید هویت">
      <button class="two-factor-tab {{ $otpOn ? '' : 'is-active' }}" id="authenticator-tab" type="button" role="tab" aria-selected="{{ $otpOn ? 'false' : 'true' }}" aria-controls="authenticator-panel" data-tab="authenticator">برنامه رمزساز</button>
      <button class="two-factor-tab {{ $otpOn ? 'is-active' : '' }}" id="otp-tab" type="button" role="tab" aria-selected="{{ $otpOn ? 'true' : 'false' }}" aria-controls="otp-panel" data-tab="otp">پیامک، تلگرام یا بله</button>
    </div>
  @endif

  <section class="two-factor-panel {{ $otpOn ? '' : 'is-visible' }}" id="authenticator-panel" role="tabpanel" data-panel="authenticator" {{ $otpOn ? 'hidden' : '' }}>
    <form method="POST" action="{{ route('admin.two-factor.verify') }}">@csrf
      <div class="field">
        <input class="otp" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••" aria-label="کد Google Authenticator" data-digits required autofocus>
        @error('code')<div class="err" role="alert">{{ $message }}</div>@enderror
      </div>
      <button class="btn" type="submit">تأیید و ورود</button>
    </form>
    <p class="app-hint">کد را از Google Authenticator یا برنامه مشابه بردارید.</p>
  </section>

  @if($smsAvailable || $telegramAvailable || $baleAvailable)
    <section class="two-factor-panel {{ $otpOn ? 'is-visible' : '' }}" id="otp-panel" role="tabpanel" aria-labelledby="otp-tab" data-panel="otp" {{ $otpOn ? '' : 'hidden' }}>
      <p class="send-label">کد را بفرست با:</p>
      <div class="send-row">
        @if($smsAvailable)
          <form method="POST" action="{{ route('admin.two-factor.sms.request') }}">@csrf
            <button class="send-btn" type="submit" aria-label="ارسال از طریق پیامک" title="ارسال از طریق پیامک">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 10.5h8"/></svg>
              <span>پیامک<small dir="ltr">{{ $maskedMobile }}</small></span>
            </button>
          </form>
        @endif
        @if($telegramAvailable)
          <form method="POST" action="{{ route('admin.two-factor.telegram.request') }}">@csrf
            <button class="send-btn" type="submit" aria-label="ارسال از طریق تلگرام" title="ارسال از طریق تلگرام">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 4 3 11l6 2 2 6 3-4 5 4z"/><path d="m9 13 8-6"/></svg>
              <span>تلگرام<small>ربات متصل</small></span>
            </button>
          </form>
        @endif
        @if($baleAvailable)
          <form method="POST" action="{{ route('admin.two-factor.bale.request') }}">@csrf
            <button class="send-btn" type="submit" aria-label="ارسال از طریق بله" title="ارسال از طریق بله">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4a8 8 0 1 1-4 15l-4 1 1-4a8 8 0 0 1 7-12Z"/><path d="m8.5 12 2.5 2.5 4.500-5"/></svg>
              <span>بله<small>ربات متصل</small></span>
            </button>
          </form>
        @endif
      </div>
      <form method="POST" action="{{ route('admin.two-factor.otp.verify') }}">@csrf
        <div class="field">
          <input class="otp" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••" aria-label="کد دریافتی" data-digits required>
          @error('otp_code')<div class="err" role="alert">{{ $message }}</div>@enderror
        </div>
        <button class="btn" type="submit">تأیید و ورود</button>
      </form>
    </section>
  @endif

  @if($recoveryAvailable)
    <div class="recovery-access" id="recovery-access" data-delay="{{ $recoveryDelay }}" {{ $recoveryDelay > 0 && !session('show_recovery_form') ? 'hidden' : '' }}>
      <a href="#recovery-panel" id="show-recovery-form" aria-controls="recovery-panel" aria-expanded="{{ session('show_recovery_form') ? 'true' : 'false' }}">استفاده از کد اضطراری</a>
      <span id="recovery-countdown" aria-live="polite">{{ $recoveryDelay > 0 ? 'این گزینه پس از دو دقیقه فعال می‌شود.' : 'در صورت از کار افتادن روش‌های دیگر، از کد بازیابی استفاده کنید.' }}</span>
    </div>
    <section class="two-factor-panel recovery-panel {{ session('show_recovery_form') ? 'is-visible' : '' }}" id="recovery-panel" {{ session('show_recovery_form') ? '' : 'hidden' }}>
      <p class="method-description">یکی از کدهای بازیابی ذخیره‌شده را وارد کنید. هر کد یک‌بارمصرف است.</p>
      <form method="POST" action="{{ route('admin.two-factor.recovery.verify') }}">@csrf
        <div class="field">
          <input class="otp" name="code" inputmode="text" maxlength="19" autocomplete="off" placeholder="XXXX-XXXX-XXXX-XXXX" dir="ltr" style="letter-spacing:.12em" data-recovery-code required>
          @error('recovery_code')<div class="err">{{ $message }}</div>@enderror
        </div>
        <button class="btn" type="submit">استفاده از کد اضطراری و ورود</button>
      </form>
    </section>
  @endif

  <p class="fine"><a href="{{ route('admin.login') }}">بازگشت به ورود</a></p>
</div>

<script>
document.addEventListener('DOMContentLoaded',function(){
  const tabs=[...document.querySelectorAll('[data-tab]')];
  const panels=[...document.querySelectorAll('[data-panel]')];
  function activate(name,moveFocus){
    tabs.forEach(function(tab){
      const active=tab.dataset.tab===name;
      tab.classList.toggle('is-active',active);
      tab.setAttribute('aria-selected',active?'true':'false');
      tab.tabIndex=active?0:-1;
      if(active&&moveFocus)tab.focus();
    });
    panels.forEach(function(panel){
      const active=panel.dataset.panel===name;
      panel.hidden=!active;
      panel.classList.toggle('is-visible',active);
    });
  }
  tabs.forEach(function(tab,index){
    tab.addEventListener('click',function(){activate(tab.dataset.tab,false)});
    tab.addEventListener('keydown',function(event){
      if(event.key!=='ArrowLeft'&&event.key!=='ArrowRight')return;
      event.preventDefault();
      const next=(index+(event.key==='ArrowLeft'?1:-1)+tabs.length)%tabs.length;
      activate(tabs[next].dataset.tab,true);
    });
  });
  const initial=tabs.find(tab=>tab.classList.contains('is-active'))||tabs[0];
  if(initial)activate(initial.dataset.tab,false);

  document.querySelectorAll('[data-recovery-code]').forEach(function(input){
    input.addEventListener('input',function(){
      const cursor=input.selectionStart??input.value.length;
      const validBefore=(input.value.slice(0,cursor).match(/[a-fA-F0-9]/g)||[]).length;
      const raw=(input.value.match(/[a-fA-F0-9]/g)||[]).join('').slice(0,16).toUpperCase();
      const formatted=raw.match(/.{1,4}/g)?.join('-')||'';
      input.value=formatted;
      const position=validBefore===0?0:validBefore+Math.floor((validBefore-1)/4);
      input.setSelectionRange(position,position);
    });
  });

  const recoveryAccess=document.getElementById('recovery-access');
  const recoveryCountdown=document.getElementById('recovery-countdown');
  const recoveryLink=document.getElementById('show-recovery-form');
  const recoveryPanel=document.getElementById('recovery-panel');
  if(recoveryAccess&&recoveryCountdown&&recoveryLink&&recoveryPanel){
    let remaining=Math.max(0,Number(recoveryAccess.dataset.delay)||0);
    function updateRecoveryAvailability(){
      if(remaining>0){
        recoveryCountdown.textContent='این گزینه پس از '+remaining+' ثانیه فعال می‌شود.';
        remaining-=1;
        window.setTimeout(updateRecoveryAvailability,1000);
      }else{
        recoveryAccess.hidden=false;
        recoveryCountdown.textContent='در صورت از کار افتادن روش‌های دیگر، از کد بازیابی استفاده کنید.';
      }
    }
    if(remaining>0)updateRecoveryAvailability();
    recoveryLink.addEventListener('click',function(event){
      event.preventDefault();
      if(remaining>0)return;
      recoveryPanel.hidden=false;
      recoveryPanel.classList.add('is-visible');
      recoveryLink.setAttribute('aria-expanded','true');
      recoveryPanel.querySelector('input[name="code"]')?.focus();
    });
  }
});
</script>
@endsection
