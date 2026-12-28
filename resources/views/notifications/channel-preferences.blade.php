@php($channelLabels = $isAdmin ? ['telegram' => 'تلگرام', 'sms' => 'پیامک', 'bale' => 'فقط بله', 'both' => 'پیامک و بله'] : ['sms' => 'پیامک', 'bale' => 'فقط بله', 'both' => 'پیامک و بله'])
<div class="card" style="margin-top:18px">
  <h2>کانال دریافت اعلان‌ها</h2>
  <p class="muted">برای هر نوع اعلان، روش دلخواه را جداگانه انتخاب کنید. اگر پیامک انتخاب شده باشد و ارسال آن ناموفق شود، صابخونه در صورت اتصال حساب، پیام را از طریق بله هم ارسال می‌کند.</p>
  <form method="POST" action="{{ $preferencesRoute }}">
    @csrf
    @foreach($channelTemplateLabels as $key => $label)
      <div style="display:flex;gap:12px;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line);flex-wrap:wrap">
        <strong>{{ $label }}</strong>
        <select name="channels[{{ $key }}]" aria-label="کانال {{ $label }}" style="min-width:160px">
          @foreach($channelLabels as $value => $text)
            <option value="{{ $value }}" @selected(($channelPreferences[$key] ?? ($isAdmin ? 'telegram' : 'sms')) === $value)>{{ $text }}</option>
          @endforeach
        </select>
      </div>
    @endforeach
    <button class="btn" type="submit" style="margin-top:14px">ذخیره تنظیمات اعلان‌ها</button>
  </form>
</div>
