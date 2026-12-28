@php($channelLabels = $isAdmin ? ['telegram' => 'تلگرام', 'sms' => 'پیامک', 'bale' => 'بله'] : ['sms' => 'پیامک', 'bale' => 'بله'])
<div class="card" style="margin-top:18px">
  <h2>کانال دریافت اعلان‌ها</h2>
  <p class="muted">برای هر نوع اعلان می‌توانید یک یا چند کانال را هم‌زمان انتخاب کنید. اگر ارسال پیامک ناموفق شود، در صورت اتصال حساب، بله نیز به‌عنوان مسیر جایگزین امتحان می‌شود.</p>
  <form method="POST" action="{{ $preferencesRoute }}">
    @csrf
    @foreach($channelTemplateLabels as $key => $label)
      <div style="display:flex;gap:14px;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid var(--line);flex-wrap:wrap">
        <strong>{{ $label }}</strong>
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
          @foreach($channelLabels as $value => $text)
            <label style="display:inline-flex;gap:6px;align-items:center">
              <input type="checkbox" name="channels[{{ $key }}][]" value="{{ $value }}" @checked(in_array($value, $channelPreferences[$key] ?? [], true))>
              {{ $text }}
            </label>
          @endforeach
        </div>
      </div>
    @endforeach
    <button class="btn" type="submit" style="margin-top:14px">ذخیره تنظیمات اعلان‌ها</button>
  </form>
</div>
