@extends('admin.layout')
@section('title', 'ارسال پیامک انبوه')
@push('styles')<link rel="stylesheet" href="{{ asset('css/admin-sms-broadcast.css') }}">@endpush
@section('content')
@php($F = \App\Support\Fa::class)
@php($dateHelper = \App\Support\JalaliDate::class)
@php($statusLabels = ['pending' => 'در انتظار ارسال', 'processing' => 'در حال پردازش', 'completed' => 'اجرا شد', 'cancelled' => 'لغو شد', 'failed' => 'ناموفق'])
@php($statusTones = ['pending' => 'var(--info)', 'processing' => 'var(--warn)', 'completed' => 'var(--ok)', 'cancelled' => 'var(--muted)', 'failed' => 'var(--danger)'])
@php($initialMode = (old('_mode') === 'schedule' || $errors->has('date') || $errors->has('time')) ? 'schedule' : 'now')
@php($pendingCount = $scheduledBroadcasts->where('status', 'pending')->count())

<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <defs>
    <symbol id="bc-i-send" viewBox="0 0 24 24"><path d="M21.5 2.5 10.8 13.2"/><path d="M21.5 2.5 14.6 21.5l-3.8-8.3-8.3-3.8z"/></symbol>
    <symbol id="bc-i-bolt" viewBox="0 0 24 24"><path d="M13 2.5 4.5 13.5H11l-1 8 8.5-11H12z"/></symbol>
    <symbol id="bc-i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.4 2"/></symbol>
    <symbol id="bc-i-cal" viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M8 3v4M16 3v4M3.5 10h17"/></symbol>
    <symbol id="bc-i-users" viewBox="0 0 24 24"><circle cx="9" cy="8.5" r="3.6"/><path d="M2.5 20c.6-3.7 3.2-5.6 6.5-5.6s5.9 1.9 6.5 5.6"/><path d="M16 5.2a3.4 3.4 0 0 1 0 6.6M18 14.6c2 .6 3.2 2.3 3.5 5.4"/></symbol>
    <symbol id="bc-i-plug" viewBox="0 0 24 24"><path d="M9 3v5M15 3v5M6.5 8h11v3.5a5.5 5.5 0 0 1-11 0z"/><path d="M12 17v4"/></symbol>
    <symbol id="bc-i-shield" viewBox="0 0 24 24"><path d="M12 3 4.5 6v5.6c0 4.3 3 8 7.5 9.4 4.5-1.4 7.5-5.1 7.5-9.4V6z"/><path d="m8.8 12 2.4 2.4 4.2-4.6"/></symbol>
    <symbol id="bc-i-chv" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="bc-i-search" viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.6"/><path d="m16 16 4.4 4.4"/></symbol>
    <symbol id="bc-i-alert" viewBox="0 0 24 24"><path d="M12 3.5 2.8 19.5h18.4z"/><path d="M12 10v4.2M12 17.2v.1"/></symbol>
    <symbol id="bc-i-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12.4 2.8 2.8L16.2 9.5"/></symbol>
    <symbol id="bc-i-archive" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="5" rx="1.8"/><path d="M5 9v9.2A1.8 1.8 0 0 0 6.8 20h10.4a1.8 1.8 0 0 0 1.8-1.8V9M10 13h4"/></symbol>
    <symbol id="bc-i-chat" viewBox="0 0 24 24"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H11l-4.5 4v-4h0A2.5 2.5 0 0 1 4 13.5z"/><path d="M8.5 8.5h7M8.5 11.5h4"/></symbol>
  </defs>
</svg>

<div class="bc" id="bc-root" data-mode="{{ $initialMode }}">

  {{-- ───── هدر ───── --}}
  <header class="bc-hero">
    <div class="bc-hero-main">
      <div class="bc-hero-ic"><svg><use href="#bc-i-chat"/></svg></div>
      <div>
        <h2>ارسال پیامک انبوه</h2>
        <p>متن دلخواهت را برای کاربران فعالی که شماره موبایلشان را تأیید کرده‌اند ارسال کن؛ همین حالا یا در تاریخ و ساعتی که مشخص می‌کنی. هر پیام قبل از ارسال، با پیش‌نمایش زنده و چک‌لیست ایمنی بررسی می‌شود.</p>
      </div>
    </div>
    <div class="bc-hero-actions">
      @if($canViewLogs)<a class="bc-ghost" href="{{ route('admin.sms.logs.index') }}"><svg><use href="#bc-i-archive"/></svg>آرشیو پیامک‌ها</a>@endif
      @if($canManageProviders)<a class="bc-ghost" href="{{ route('admin.sms.providers.index') }}"><svg><use href="#bc-i-plug"/></svg>تنظیمات اتصال</a>@endif
    </div>
  </header>

  {{-- ───── آمار ───── --}}
  <section class="bc-stats" aria-label="خلاصه وضعیت">
    <div class="bc-stat" style="--tone:var(--brand)">
      <div class="bc-stat-ic"><svg><use href="#bc-i-users"/></svg></div>
      <div><small>گیرندگان واجد شرایط</small><strong>{{ $F::num($recipientCount) }}</strong><small>کاربر فعال با موبایل تأییدشده</small></div>
    </div>
    <div class="bc-stat" style="--tone:{{ $providerReady ? 'var(--ok)' : 'var(--danger)' }}">
      <div class="bc-stat-ic"><svg><use href="#bc-i-plug"/></svg></div>
      <div style="min-width:0"><small>اتصال پیامکی پیش‌فرض</small><strong class="is-text">{{ $provider?->name ?? 'تنظیم نشده' }}</strong><em>{{ $providerReady ? 'تست اتصال موفق' : 'اتصال آماده ارسال نیست' }}</em></div>
    </div>
    <div class="bc-stat" style="--tone:var(--warn)">
      <div class="bc-stat-ic"><svg><use href="#bc-i-shield"/></svg></div>
      <div><small>سقف هر نوبت ارسال</small><strong>{{ $F::num($maxRecipients) }}</strong><small>نفر در هر ارسال یا زمان‌بندی</small></div>
    </div>
    <div class="bc-stat" style="--tone:var(--info)">
      <div class="bc-stat-ic"><svg><use href="#bc-i-clock"/></svg></div>
      <div><small>زمان‌بندی‌های در انتظار</small><strong>{{ $F::num($pendingCount) }}</strong><small>منتظر اجرا در موعد مقرر</small></div>
    </div>
  </section>

  {{-- ───── هشدارها ───── --}}
  @if(!$providerReady)
    <div class="bc-alert" style="--tone:var(--danger)" role="alert"><svg><use href="#bc-i-alert"/></svg><div>برای فعال شدن ارسال، ابتدا یک اپراتور پیش‌فرض را فعال کن و تست ارسال موفق بگیر. @if($canManageProviders)<a href="{{ route('admin.sms.providers.index') }}">رفتن به تنظیمات اتصال پیامک</a>@endif</div></div>
  @endif
  @if($recipientCount > $maxRecipients)
    <div class="bc-alert" style="--tone:var(--warn)" role="alert"><svg><use href="#bc-i-alert"/></svg><div>تعداد کل کاربران واجد شرایط از سقف هر نوبت (<b>{{ $F::num($maxRecipients) }}</b>) بیشتر است؛ می‌توانی تا {{ $F::num($maxRecipients) }} نفر را به‌صورت انتخابی مشخص کنی.</div></div>
  @endif
  @if(session('status'))
    <div class="bc-alert" style="--tone:var(--ok)" role="status"><svg><use href="#bc-i-check"/></svg><div>{{ session('status') }}</div></div>
  @endif
  @if($errors->any())
    <div class="bc-alert" style="--tone:var(--danger)" role="alert"><svg><use href="#bc-i-alert"/></svg><div><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
  @endif

  {{-- ───── فرم اصلی ───── --}}
  <form id="bc-form" class="bc-grid" method="POST"
        action="{{ $initialMode === 'schedule' ? route('admin.sms.broadcast.schedule') : route('admin.sms.broadcast.send') }}"
        data-send-url="{{ route('admin.sms.broadcast.send') }}"
        data-schedule-url="{{ route('admin.sms.broadcast.schedule') }}"
        data-search-url="{{ $recipientSearchUrl }}"
        data-all-count="{{ $recipientCount }}"
        data-max="{{ $maxRecipients }}"
        data-provider-ready="{{ $providerReady ? 1 : 0 }}"
        autocomplete="off" novalidate>
    @csrf
    <input type="hidden" name="expected_count" value="{{ $recipientCount }}">

    <div class="bc-main">

      {{-- نوع ارسال --}}
      <div class="bc-card">
        <div class="bc-modes" role="radiogroup" aria-label="نوع ارسال">
          <label class="bc-mode">
            <input type="radio" name="_mode" value="now" @checked($initialMode === 'now')>
            <svg><use href="#bc-i-bolt"/></svg>
            <span><b>ارسال فوری</b><small>همین حالا به صف ارسال برود</small></span>
          </label>
          <label class="bc-mode">
            <input type="radio" name="_mode" value="schedule" @checked($initialMode === 'schedule')>
            <svg><use href="#bc-i-cal"/></svg>
            <span><b>زمان‌بندی</b><small>در تاریخ و ساعت مشخص اجرا شود</small></span>
          </label>
        </div>
      </div>

      {{-- ۱. متن پیام --}}
      <div class="bc-card">
        <div class="bc-step"><div class="bc-step-n">۱</div><div><h3>متن پیامک</h3><small>متن دقیقاً برای همه گیرندگان یکسان ارسال می‌شود.</small></div></div>
        <div class="bc-msg">
          <textarea id="bc-message" name="message" maxlength="1000" required placeholder="متن دلخواه پیامک را اینجا بنویس...">{{ old('message') }}</textarea>
          <div class="bc-msg-bar"><div class="bc-meter" id="bc-meter"><i></i></div><span class="bc-count" id="bc-count">۰ / ۱٬۰۰۰</span></div>
        </div>
        <div class="bc-msg-meta">
          <span class="bc-chip">تعداد پارت تقریبی: <b id="bc-parts">۰</b></span>
          <span class="bc-chip">نوع متن: <b id="bc-enc">—</b></span>
          <span class="bc-chip">مجموع پیامک تقریبی: <b id="bc-total">۰</b></span>
        </div>
        <p class="bc-hint">حداقل ۳ و حداکثر ۱۰۰۰ کاراکتر. متن فارسی معمولاً در پارت اول ۷۰ و در پارت‌های بعدی ۶۷ کاراکتر جا می‌گیرد؛ عدد بالا فقط برآورد است و محاسبه نهایی با اپراتور است.</p>
      </div>

      {{-- ۲. گیرندگان --}}
      <div class="bc-card">
        <div class="bc-step"><div class="bc-step-n">۲</div><div><h3>انتخاب گیرندگان</h3><small>فقط کاربران فعال با شماره معتبر ایرانی و تأییدشده.</small></div></div>
        <div class="bc-opts">
          <label class="bc-opt">
            <input type="radio" name="recipient_mode" value="all" checked>
            <span class="dot"></span>
            <span><b>همه کاربران واجد شرایط</b><small>{{ $F::num($recipientCount) }} نفر</small></span>
          </label>
          <label class="bc-opt">
            <input type="radio" name="recipient_mode" value="selected">
            <span class="dot"></span>
            <span><b>انتخاب شخص یا اشخاص خاص</b><small>جستجو بر اساس نام یا شماره</small></span>
          </label>
        </div>

        <div class="bc-pick" id="bc-pick">
          <div class="bc-s2" id="bc-s2">
            <div class="bc-s2-box" id="bc-s2-box">
              <span class="bc-s2-chips" id="bc-chips"></span>
              <input type="text" id="bc-search" class="bc-s2-input" role="combobox" aria-expanded="false" aria-controls="bc-s2-list" aria-autocomplete="list" placeholder="جستجو و انتخاب گیرندگان…" autocomplete="off" aria-label="جستجوی کاربران">
              <span class="bc-spin" id="bc-spin" hidden></span>
              <svg class="bc-s2-arrow"><use href="#bc-i-chv"/></svg>
            </div>
            <div class="bc-s2-menu" id="bc-s2-menu" hidden>
              <div class="bc-s2-status" id="bc-search-hint" aria-live="polite"></div>
              <div class="bc-s2-list" id="bc-s2-list" role="listbox" aria-multiselectable="true"></div>
              <div class="bc-s2-foot"><button type="button" class="bc-btn-mini" id="bc-pick-all" hidden></button><span class="bc-s2-tip">↑ ↓ برای حرکت، Enter برای انتخاب، Esc برای بستن</span></div>
            </div>
          </div>
          <div class="bc-sel-head"><span><b>انتخاب‌شده‌ها:</b> <span id="bc-sel-count">۰</span> نفر</span><button type="button" class="bc-btn-mini is-link" id="bc-clear" hidden>پاک کردن همه</button></div>
          <div id="bc-hidden"></div>
        </div>
      </div>

      {{-- ۳. زمان‌بندی (فقط حالت زمان‌بندی) --}}
      <div class="bc-card bc-sched-card">
        <div class="bc-step"><div class="bc-step-n">۳</div><div><h3>زمان ارسال</h3><small>تاریخ را شمسی انتخاب کن. سیستم در موعد مقرر، فهرست گیرندگان ثبت‌شده را به صف می‌فرستد؛ لازم نیست صفحه باز بماند.</small></div></div>
        <div class="bc-sched-grid">
          <div class="bc-field">
            <label for="scheduled-date">تاریخ ارسال (شمسی)</label>
            <input id="scheduled-date" name="date" class="jdate" data-min="today" required inputmode="numeric" autocomplete="off" placeholder="۱۴۰۵/۰۸/۲۵" pattern="[۰-۹0-9]{4}/[۰-۹0-9]{1,2}/[۰-۹0-9]{1,2}" value="{{ old('date') }}" @disabled($initialMode !== 'schedule')>
          </div>
          <div class="bc-field">
            <label for="scheduled-time">ساعت ارسال</label>
            <input id="scheduled-time" name="time" type="time" required value="{{ old('time', '09:00') }}" @disabled($initialMode !== 'schedule')>
          </div>
        </div>
        <div class="bc-quick" role="group" aria-label="انتخاب سریع زمان">
          <button type="button" data-quick="hour">یک ساعت دیگر</button>
          <button type="button" data-quick="tonight">امشب ۲۰:۰۰</button>
          <button type="button" data-quick="tomorrow">فردا ۰۹:۰۰</button>
          <button type="button" data-quick="week">یک هفته دیگر ۰۹:۰۰</button>
        </div>
        <div class="bc-when" id="bc-when" hidden></div>
        <p class="bc-hint">فهرست شماره‌ها در لحظه ثبت زمان‌بندی ذخیره می‌شود و بعداً با تغییر کاربران عوض نخواهد شد. تا قبل از اجرا می‌توانی آن را لغو کنی.</p>
      </div>

      {{-- ۳/۴. تأیید --}}
      <div class="bc-card">
        <div class="bc-step"><div class="bc-step-n" id="bc-confirm-n">۳</div><div><h3>تأیید نهایی</h3><small>برای جلوگیری از ارسال ناخواسته، دو تأیید لازم است.</small></div></div>
        <label class="bc-agree">
          <input type="checkbox" name="authorized" value="1" required>
          <span id="bc-agree-text">تأیید می‌کنم ارسال این پیام برای تمام گیرندگان مجاز است و رضایت/مجوز لازم را دارم.</span>
        </label>
        <div class="bc-confirm" id="bc-confirm-box">
          <label for="bc-confirmation">برای تأیید نهایی، عبارت <b id="bc-phrase">ارسال</b> را وارد کن</label>
          <div class="wrap">
            <input id="bc-confirmation" name="confirmation" required autocomplete="off" placeholder="ارسال">
            <svg class="ok"><use href="#bc-i-check"/></svg>
          </div>
        </div>
      </div>
    </div>

    {{-- ───── ستون کناری ───── --}}
    <aside class="bc-side" aria-label="پیش‌نمایش و خلاصه">
      <div class="bc-card bc-phone-card">
        <h4><svg style="font-size:16px"><use href="#bc-i-chat"/></svg>پیش‌نمایش زنده پیام</h4>
        <div class="bc-phone">
          <div class="bc-screen">
            <div class="bc-notch"></div>
            <div class="bc-scr-head"><div class="a">ص</div><div><b>صابخونه</b><small>پیامک</small></div></div>
            <div class="bc-scr-body">
              <div class="bc-bubble is-empty" id="bc-bubble">متن پیام اینجا نمایش داده می‌شود…</div>
              <div class="bc-time" id="bc-time"></div>
            </div>
          </div>
        </div>
      </div>

      <div class="bc-card bc-sum">
        <div class="bc-sum-top"><small>گیرندگان این نوبت</small><strong><span id="bc-recipient-count">{{ $F::num($recipientCount) }}</span><i>نفر</i></strong></div>
        <ul class="bc-rows">
          <li><span>نوع ارسال</span><b id="bc-sum-mode">ارسال فوری</b></li>
          <li><span>انتخاب گیرندگان</span><b id="bc-sum-rec">همه کاربران واجد شرایط</b></li>
          <li data-when-row hidden><span>زمان اجرا</span><b id="bc-sum-when">—</b></li>
        </ul>
        <ul class="bc-check" id="bc-check" aria-label="پیش‌نیازهای ارسال">
          <li data-check="provider">اتصال پیامکی پیش‌فرض آماده است</li>
          <li data-check="message">متن پیام وارد شده است</li>
          <li data-check="recipients">حداقل یک و حداکثر {{ $F::num($maxRecipients) }} گیرنده انتخاب شده است</li>
          <li data-check="schedule" class="is-hide">تاریخ و ساعت معتبر وارد شده است</li>
          <li data-check="consent">مجوز ارسال و عبارت تأیید ثبت شده است</li>
        </ul>
        <button class="bc-submit" id="bc-submit" type="submit" disabled>
          <svg id="bc-submit-ic"><use href="#bc-i-send"/></svg><span id="bc-submit-label">ارسال فوری به {{ $F::num($recipientCount) }} کاربر</span>
        </button>
        <p class="bc-foot">پیامک ارسال‌شده قابل بازگشت نیست. ارسال‌های زمان‌بندی‌شده تا قبل از اجرا قابل لغو هستند.</p>
      </div>
    </aside>
  </form>

  {{-- ───── ارسال‌های زمان‌بندی‌شده ───── --}}
  <section class="bc-card" aria-labelledby="bc-list-title">
    <div class="bc-list-head"><h3 id="bc-list-title"><svg><use href="#bc-i-clock"/></svg>ارسال‌های زمان‌بندی‌شده</h3><small>۲۰ مورد اخیر</small></div>
    @if($scheduledBroadcasts->isEmpty())
      <div class="bc-empty"><div class="ic"><svg><use href="#bc-i-cal"/></svg></div><b>هنوز ارسال زمان‌بندی‌شده‌ای ثبت نشده است</b><span>از بخش بالا، حالت «زمان‌بندی» را انتخاب کن تا اولین ارسال برنامه‌ریزی‌شده‌ات اینجا نمایش داده شود.</span></div>
    @else
      <div style="overflow-x:auto">
        <table class="bc-table">
          <thead><tr><th>تاریخ و ساعت اجرا</th><th>تعداد</th><th>متن پیام</th><th>وضعیت</th><th>نتیجه</th><th>عملیات</th></tr></thead>
          <tbody>
          @foreach($scheduledBroadcasts as $broadcast)
            @php($total = max(1, (int) $broadcast->recipient_count))
            @php($pctS = min(100, round(($broadcast->sent_count / $total) * 100)))
            @php($pctQ = min(100 - $pctS, round(($broadcast->queued_count / $total) * 100)))
            @php($pctF = min(100 - $pctS - $pctQ, round(($broadcast->failed_count / $total) * 100)))
            <tr>
              <td data-label="تاریخ و ساعت اجرا" class="bc-when-c"><span><b>{{ $dateHelper::format($broadcast->scheduled_at) }}</b><small>ساعت {{ $broadcast->scheduled_at->format('H:i') }}</small></span></td>
              <td data-label="تعداد">{{ $F::num($broadcast->recipient_count) }} نفر</td>
              <td data-label="متن پیام"><div class="bc-msg-c" title="{{ $broadcast->message }}">{{ \Illuminate\Support\Str::limit($broadcast->message, 120) }}</div></td>
              <td data-label="وضعیت"><span class="bc-badge {{ $broadcast->status }}" style="--tone:{{ $statusTones[$broadcast->status] ?? 'var(--muted)' }}">{{ $statusLabels[$broadcast->status] ?? $broadcast->status }}</span></td>
              <td data-label="نتیجه">
                @if($broadcast->status === 'pending')
                  <span style="color:var(--muted);font-size:11.5px">هنوز اجرا نشده</span>
                @else
                  <div class="bc-prog">
                    <div class="bc-prog-bar" role="img" aria-label="نتیجه ارسال"><i class="s" style="width:{{ $pctS }}%"></i><i class="q" style="width:{{ $pctQ }}%"></i><i class="f" style="width:{{ $pctF }}%"></i></div>
                    <small><span>ارسال: <b>{{ $F::num($broadcast->sent_count) }}</b></span><span>صف: <b>{{ $F::num($broadcast->queued_count) }}</b></span><span>ناموفق: <b>{{ $F::num($broadcast->failed_count) }}</b></span></small>
                  </div>
                @endif
              </td>
              <td data-label="عملیات">
                @if($broadcast->status === 'pending')
                  <form method="POST" action="{{ route('admin.sms.broadcast.cancel', $broadcast) }}" data-confirm="این زمان‌بندی لغو شود؟" data-confirm-title="لغو ارسال زمان‌بندی‌شده" data-confirm-icon="warning" style="margin:0">
                    @csrf @method('DELETE')
                    <button class="bc-cancel" type="submit">لغو ارسال</button>
                  </form>
                @else
                  <span style="color:var(--muted)">—</span>
                @endif
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/admin-sms-broadcast.js') }}"></script>@endpush
