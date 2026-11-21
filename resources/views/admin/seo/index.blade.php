@extends('admin.layout')
@section('title', 'مرکز سئو')
@section('content')
<div class="card" style="margin-bottom:18px;border:1px solid var(--gb)">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div>
      <span class="badge success">هدف‌گذاری سئو</span>
      <h3 style="margin:9px 0 5px">کلمات کلیدی هدف</h3>
      <p style="color:var(--muted);line-height:1.9;margin:0">عبارت‌هایی را وارد کن که می‌خواهی صابخونه برای آن‌ها در نتایج جست‌وجو بهتر دیده شود. هر عبارت را در یک خط بنویس.</p>
    </div>
    <form method="POST" action="{{ route('admin.seo.audit') }}">
      @csrf
      <button class="btn" type="submit">اجرای تحلیل کلمات کلیدی</button>
    </form>
  </div>
  <form method="POST" action="{{ route('admin.seo.target-keywords.update') }}" style="margin-top:16px">
    @csrf
    @method('PUT')
    <div class="fld">
      <label for="target_keywords">عبارت‌های موردنظر (حداکثر ۳۰ عبارت)</label>
      <textarea id="target_keywords" name="target_keywords" rows="5" maxlength="3000" placeholder="نرم افزار مدیریت ساختمان&#10;مدیریت شارژ ساختمان&#10;ثبت آگهی ملک">{{ old('target_keywords', $settings['target_keywords'] ?? '') }}</textarea>
      <small style="color:var(--muted)">می‌توانی عبارت‌ها را با رفتن به خط بعد یا ویرگول از هم جدا کنی. پس از ذخیره، تحلیل را اجرا کن تا امتیاز پوشش و پیشنهادهای هر صفحه ساخته شود.</small>
      @error('target_keywords')<div class="e">{{ $message }}</div>@enderror
    </div>
    <div class="fbar"><button class="btn" type="submit">ذخیره کلمات کلیدی</button></div>
  </form>
</div>
<div class="card">
  @php($auditReport = \App\Models\SiteSetting::get('seo.last_audit', []))
  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:18px">
    <div>
      <span class="badge success">ابزار تحلیل فنی</span>
      <h3 style="margin:10px 0 5px">اسکنر سئوی صفحات عمومی</h3>
      <p style="color:var(--muted);line-height:1.9;margin:0">صفحات موجود در sitemap را بررسی می‌کند و ایرادهای قابل تشخیص در عنوان، توضیحات متا، تیتر اصلی، Canonical، تصاویر و وضعیت ایندکس را گزارش می‌دهد.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button type="button" class="btn secondary seo-copy-all-prompts">کپی یک‌جای همه گزارش‌ها</button>
      <form method="POST" action="{{ route('admin.seo.audit') }}">
        @csrf
        <button class="btn" type="submit"> <span aria-hidden="true">⌕</span> اجرای اسکن جدید</button>
      </form>
    </div>
  </div>
  @if(!empty($auditReport['summary']))
    <div class="fgrid" style="margin:16px 0">
      <div class="card"><small style="color:var(--muted)">صفحات بررسی‌شده</small><strong style="display:block;font-size:25px;margin-top:6px">{{ \App\Support\Fa::num($auditReport['summary']['pages_checked'] ?? 0) }}</strong></div>
      <div class="card"><small style="color:var(--muted)">ایرادهای مهم</small><strong style="display:block;font-size:25px;margin-top:6px;color:var(--danger,#c44)">{{ \App\Support\Fa::num($auditReport['summary']['errors'] ?? 0) }}</strong></div>
      <div class="card"><small style="color:var(--muted)">نیازمند بهبود</small><strong style="display:block;font-size:25px;margin-top:6px;color:var(--warning,#a76a18)">{{ \App\Support\Fa::num($auditReport['summary']['warnings'] ?? 0) }}</strong></div>
      <div class="card"><small style="color:var(--muted)">بررسی‌های موفق</small><strong style="display:block;font-size:25px;margin-top:6px;color:var(--success,#278778)">{{ \App\Support\Fa::num($auditReport['summary']['passed'] ?? 0) }}</strong></div>
    </div>
    <p style="font-size:11px;color:var(--muted)">آخرین اسکن: {{ \App\Support\Fa::date(\Carbon\Carbon::parse($auditReport['scanned_at'])) }} — حداکثر ۸ صفحه اول نقشه سایت بررسی می‌شوند.</p>
    <div style="display:grid;gap:12px;margin-top:14px">
      @foreach(($auditReport['pages'] ?? []) as $page)
        <article class="card" style="padding:15px">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div style="min-width:0;flex:1">
              <a href="{{ $page['url'] }}" target="_blank" rel="noopener noreferrer" style="font-weight:800;overflow-wrap:anywhere">{{ parse_url($page['url'], PHP_URL_PATH) ?: '/' }}</a>
              <div style="font-size:11px;color:var(--muted);margin-top:5px;overflow-wrap:anywhere">{{ $page['title'] ?: 'بدون عنوان صفحه' }}</div>
            </div>
            <span class="badge {{ ($page['status'] ?? 0) >= 200 && ($page['status'] ?? 0) < 300 ? 'success' : 'warning' }}">HTTP {{ $page['status'] ?? 'نامشخص' }}</span>
          </div>
          @if(!empty($page['description']))<p style="font-size:11px;line-height:1.8;color:var(--muted);margin:9px 0">{{ $page['description'] }}</p>@endif
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;font-size:10px;color:var(--muted)">
            <span>H1: {{ \App\Support\Fa::num($page['h1_count'] ?? 0) }}</span>
            <span>تصاویر: {{ \App\Support\Fa::num($page['image_count'] ?? 0) }}</span>
            <span>تصاویر بدون alt: {{ \App\Support\Fa::num($page['images_missing_alt'] ?? 0) }}</span>
            <span>لینک داخلی: {{ \App\Support\Fa::num($page['internal_links'] ?? 0) }}</span>
          </div>
          @if(!empty($page['issues']))
            <div style="display:grid;gap:7px;margin-top:12px">
              @foreach($page['issues'] as $issue)
                <div style="display:flex;gap:8px;align-items:flex-start;padding:9px 10px;border-radius:10px;background:var(--soft,rgba(0,0,0,.035))">
                  <span style="color:{{ $issue['severity'] === 'error' ? 'var(--danger,#c44)' : ($issue['severity'] === 'warning' ? 'var(--warning,#a76a18)' : 'var(--success,#278778)') }}">●</span>
                  <div><strong style="font-size:11px">{{ $issue['title'] }}</strong><p style="font-size:10px;color:var(--muted);line-height:1.8;margin:3px 0 0">{{ $issue['detail'] }}</p></div>
                </div>
              @endforeach
            </div>
          @endif
          @if(!empty($page['keyword_analysis']))
            <section style="margin-top:16px;padding-top:14px;border-top:1px solid var(--gb)">
              <strong style="font-size:13px">بررسی کلمات کلیدی هدف</strong>
              <p style="font-size:10px;color:var(--muted);margin:5px 0 10px">این امتیاز فقط میزان حضور کلمه در عناصر صفحه را می‌سنجد؛ رتبه گوگل یا میزان جست‌وجوی آن نیست.</p>
              <div style="display:grid;gap:10px">
                @foreach($page['keyword_analysis'] as $keywordResult)
                  @php($copyPrompt = "لطفاً برای بهبود سئوی صفحه صابخونه، این گزارش را بررسی و یک برنامه اصلاحی دقیق ارائه کن.\nکلمه کلیدی هدف: ".$keywordResult['keyword']."\nآدرس صفحه: ".$page['url']."\nعنوان فعلی: ".$page['title']."\nتوضیحات متا: ".$page['description']."\nتعداد تکرار در متن: ".$keywordResult['body_occurrences']."\nپیشنهادهای اسکنر: ".implode(' | ', $keywordResult['recommendations'])."\nلطفاً نیت جست‌وجو، تناسب موضوعی، عنوان، توضیحات، H1، ساختار محتوا و لینک‌سازی داخلی را بررسی کن. متن پیشنهادی آماده انتشار و تغییرات لازم را مرحله‌به‌مرحله بنویس. هیچ تغییری را بدون تأیید من منتشر نکن و URL را بدون برنامه ریدایرکت تغییر نده.")
                  <div style="padding:12px;border:1px solid var(--gb);border-radius:12px">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
                      <strong>{{ $keywordResult['keyword'] }}</strong>
                      <span class="badge {{ ($keywordResult['score'] ?? 0) >= 70 ? 'success' : 'warning' }}">امتیاز پوشش: {{ \App\Support\Fa::num($keywordResult['score'] ?? 0) }} از ۱۰۰</span>
                    </div>
                    <div style="display:flex;gap:7px;flex-wrap:wrap;margin:8px 0;font-size:10px;color:var(--muted)">
                      <span>عنوان: {{ $keywordResult['title_match'] ? 'دارد' : 'ندارد' }}</span>
                      <span>متا: {{ $keywordResult['description_match'] ? 'دارد' : 'ندارد' }}</span>
                      <span>H1: {{ $keywordResult['h1_match'] ? 'دارد' : 'ندارد' }}</span>
                      <span>آدرس: {{ $keywordResult['url_match'] ? 'دارد' : 'ندارد' }}</span>
                      <span>تکرار در متن: {{ \App\Support\Fa::num($keywordResult['body_occurrences']) }}</span>
                    </div>
                    <strong style="font-size:11px">به زبان ساده چه کار کنم؟</strong>
                    <ul style="padding-right:20px;margin:6px 0;line-height:1.9;font-size:11px">
                      @foreach($keywordResult['recommendations'] as $recommendation)
                        <li>{{ $recommendation }}</li>
                      @endforeach
                    </ul>
                    <div style="display:flex;justify-content:flex-end;margin-top:8px">
                      <button type="button" class="btn secondary seo-copy-prompt" data-copy-text="{{ $copyPrompt }}">کپی گزارش برای ارسال به ChatGPT</button>
                    </div>
                  </div>
                @endforeach
              </div>
            </section>
          @endif
        </article>
      @endforeach
    </div>
  @else
    <div style="padding:22px;border:1px dashed var(--gb);border-radius:14px;text-align:center;color:var(--muted);line-height:2">هنوز گزارشی ثبت نشده است. پس از تنظیم دامنه HTTPS و در دسترس بودن sitemap.xml، اسکن را اجرا کن.</div>
  @endif
</div>
<div class="card">
  <div class="page-h"><h2>مرکز سئو و آمادگی انتشار</h2><a class="btn secondary" href="{{ route('admin.settings.edit') }}">تنظیمات سایت</a></div>
  <p style="color:var(--muted);line-height:1.9">این بخش تنظیمات پایهٔ سئوی صفحات عمومی صابخونه را مدیریت می‌کند. تا زمانی که دامنهٔ واقعی و HTTPS آماده نشده‌اند، ایندکس عمومی را فعال نکن.</p>
  <div class="fgrid" style="margin:18px 0">
    <div class="card"><strong>دامنهٔ عمومی</strong><p style="margin-top:8px;overflow-wrap:anywhere">{{ $configuredUrl }}</p><span class="badge {{ $isPublicUrl ? 'success' : 'warning' }}">{{ $isPublicUrl ? 'آدرس عمومی شناسایی شد' : 'هنوز دامنهٔ عمومی تنظیم نشده' }}</span></div>
    <div class="card"><strong>مقالات منتشرشده</strong><p style="font-size:28px;font-weight:800;margin-top:8px">{{ \App\Support\Fa::num($publishedArticles) }}</p><small style="color:var(--muted)">مقاله در نقشهٔ سایت عمومی</small></div>
    <div class="card"><strong>وضعیت ایندکس</strong><p style="margin-top:8px">{{ $settings['indexing_enabled'] && $isPublicUrl && app()->environment('production') ? 'آمادهٔ اجازهٔ ایندکس' : 'فعلاً محافظت‌شده' }}</p><small style="color:var(--muted)">در محیط لوکال، ربات‌ها مسدود می‌مانند.</small></div>
  </div>
  <h3 style="margin:18px 0 8px">چک‌لیست انتشار</h3>
  <ul style="line-height:2.1;padding-right:22px;color:var(--muted)">
    <li>دامنهٔ واقعی و گواهی HTTPS را روی هاست فعال کن.</li>
    <li>آدرس نهایی دامنه را در فیلد زیر ثبت کن؛ از localhost استفاده نکن.</li>
    <li>پس از انتشار، ایندکس را فعال و مالکیت دامنه را در Google Search Console تأیید کن.</li>
    <li>نقشهٔ سایت در <code>/sitemap.xml</code> و دستورهای خزنده در <code>/robots.txt</code> ارائه می‌شوند.</li>
    <li>این ابزار تنظیمات فنی پایه را فراهم می‌کند؛ رتبهٔ گوگل تضمین‌شدنی نیست و به محتوا، رقابت و تجربهٔ کاربری هم بستگی دارد.</li>
  </ul>
  <form method="POST" action="{{ route('admin.seo.update') }}" style="margin-top:22px">
    @csrf @method('PUT')
    <div class="fgrid">
      <div class="fld"><label for="site_url">آدرس اصلی سایت (Canonical Base URL)</label><input id="site_url" name="site_url" type="url" dir="ltr" placeholder="https://example.com" value="{{ old('site_url', $settings['site_url']) }}"><small style="color:var(--muted)">بعد از خرید دامنه وارد کن؛ بدون اسلش انتهایی بهتر است.</small>@error('site_url')<div class="e">{{ $message }}</div>@enderror</div>
      <div class="fld"><label for="title">عنوان پیش‌فرض سئو *</label><input id="title" name="title" maxlength="70" required value="{{ old('title', $settings['title']) }}">@error('title')<div class="e">{{ $message }}</div>@enderror</div>
      <div class="fld" style="grid-column:1/-1"><label for="description">توضیحات پیش‌فرض متا *</label><textarea id="description" name="description" rows="3" maxlength="320" required>{{ old('description', $settings['description']) }}</textarea><small style="color:var(--muted)">برای صفحهٔ اصلی و صفحات عمومی؛ توضیح هر مقاله از متن همان مقاله ساخته می‌شود.</small>@error('description')<div class="e">{{ $message }}</div>@enderror</div>
      <div class="fld" style="grid-column:1/-1"><label for="google_verification">کد تأیید Google Search Console (اختیاری)</label><input id="google_verification" name="google_verification" dir="ltr" maxlength="200" value="{{ old('google_verification', $settings['google_verification']) }}" placeholder="content value فقط، نه کل تگ meta"></div>
    </div>
    <label style="display:flex;gap:10px;align-items:flex-start;margin-top:18px"><input type="checkbox" name="indexing_enabled" value="1" style="width:auto;margin-top:5px" @checked(old('indexing_enabled', $settings['indexing_enabled']))><span><strong>اجازهٔ ایندکس سایت عمومی</strong><small style="display:block;color:var(--muted)">فقط وقتی فعال کن که سایت روی دامنهٔ واقعی و محیط production منتشر شده باشد.</small></span></label>
    <div class="fbar"><button class="btn" type="submit">ذخیره تنظیمات سئو</button></div>
  </form>
</div>

<script>
async function seoCopyText(value) {
  if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(value);
    return;
  }
  const field = document.createElement('textarea');
  field.value = value;
  field.style.position = 'fixed';
  field.style.opacity = '0';
  document.body.appendChild(field);
  field.select();
  const copied = document.execCommand('copy');
  field.remove();
  if (!copied) throw new Error('Clipboard copy failed');
}

document.addEventListener('click', async function (event) {
  const allButton = event.target.closest('.seo-copy-all-prompts');
  const singleButton = event.target.closest('.seo-copy-prompt');
  const button = allButton || singleButton;
  if (!button) return;

  const original = button.textContent;
  let value = button.getAttribute('data-copy-text') || '';
  if (allButton) {
    const reports = Array.from(document.querySelectorAll('.seo-copy-prompt'))
      .map((item, index) => 'گزارش شماره ' + (index + 1) + '\\n' + (item.getAttribute('data-copy-text') || '').trim())
      .filter(report => report.length > 30);
    if (!reports.length) {
      button.textContent = 'ابتدا تحلیل را اجرا کن';
      window.setTimeout(() => button.textContent = original, 2200);
      return;
    }
    value = 'گزارش یکپارچه تحلیل سئوی کلمات کلیدی سایت صابخونه\\n'
      + 'لطفاً تمام گزارش‌های زیر را در کنار یکدیگر بررسی کن، اولویت‌بندی انجام بده، موارد تکراری را ادغام کن و یک برنامه اجرایی مرحله‌به‌مرحله برای بهبود سئوی سایت ارائه بده. برای هر صفحه، پیشنهاد عنوان، توضیحات متا، H1 و اصلاح محتوای لازم را مشخص کن. نیت جست‌وجو و هم‌پوشانی کلمات کلیدی بین صفحات را هم بررسی کن. هیچ تغییری را بدون تأیید من منتشر نکن و URLها را بدون برنامه ریدایرکت تغییر نده.\\n\\n'
      + reports.join('\\n\\n' + '='.repeat(48) + '\\n\\n');
  }

  try {
    await seoCopyText(value);
    button.textContent = 'همه گزارش‌ها کپی شد';
    window.setTimeout(() => button.textContent = original, 1800);
  } catch (error) {
    button.textContent = 'کپی انجام نشد';
    window.setTimeout(() => button.textContent = original, 2200);
  }
});
</script>
@endsection
