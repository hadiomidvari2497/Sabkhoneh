/*
 * صفحه‌ی «ارسال پیامک انبوه» (پنل مدیریت)
 * - یک فرم برای دو حالت «ارسال فوری» و «زمان‌بندی» (آدرس فرم و فیلدهای زمان با حالت عوض می‌شود)
 * - پیش‌نمایش زنده، شمارنده‌ی کاراکتر/پارت، چک‌لیست پیش‌نیازها و جلوگیری از ارسال دوباره
 * - جستجوی گیرندگان با debounce (مسیر جستجو throttle دارد)
 * قرارداد فیلدهای فرم با SmsBroadcastController تغییری نکرده است.
 */
(function () {
  'use strict';

  var form = document.getElementById('bc-form');
  if (!form) return;
  var root = document.getElementById('bc-root');
  var $ = function (id) { return document.getElementById(id); };

  var TEHRAN_OFFSET_MS = 3.5 * 3600 * 1000;   // منطقه‌ی زمانی برنامه: Asia/Tehran
  var PHRASES = { now: 'ارسال', schedule: 'زمان‌بندی' };
  var MAX = Number(form.dataset.max || 2000);
  var ALL = Number(form.dataset.allCount || 0);
  var PROVIDER_READY = form.dataset.providerReady === '1';
  var FA = '۰۱۲۳۴۵۶۷۸۹';

  var el = {
    message: $('bc-message'), meter: $('bc-meter'), count: $('bc-count'),
    parts: $('bc-parts'), enc: $('bc-enc'), total: $('bc-total'),
    bubble: $('bc-bubble'), time: $('bc-time'),
    pick: $('bc-pick'), search: $('bc-search'), spin: $('bc-spin'), hint: $('bc-search-hint'),
    s2: $('bc-s2'), box: $('bc-s2-box'), menu: $('bc-s2-menu'), list: $('bc-s2-list'), pickAll: $('bc-pick-all'),
    chips: $('bc-chips'), hidden: $('bc-hidden'),
    selCount: $('bc-sel-count'), clear: $('bc-clear'),
    date: $('scheduled-date'), timeInput: $('scheduled-time'), when: $('bc-when'),
    agree: form.querySelector('input[name=authorized]'), agreeText: $('bc-agree-text'),
    confirm: $('bc-confirmation'), confirmBox: $('bc-confirm-box'), phrase: $('bc-phrase'), confirmN: $('bc-confirm-n'),
    expected: form.querySelector('[name=expected_count]'),
    recCount: $('bc-recipient-count'), sumMode: $('bc-sum-mode'), sumRec: $('bc-sum-rec'),
    sumWhen: $('bc-sum-when'), sumWhenRow: form.querySelector('[data-when-row]'),
    checks: form.querySelectorAll('#bc-check [data-check]'),
    submit: $('bc-submit'), submitLabel: $('bc-submit-label'), submitIc: $('bc-submit-ic')
  };

  var fa = function (v) { return String(v).replace(/\d/g, function (d) { return FA[d]; }); };
  var latin = function (s) {
    return String(s || '').replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; });
  };
  var nf = new Intl.NumberFormat('fa-IR');
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var norm = function (s) { return String(s || '').replace(/[\s‌‍‎‏]/g, '').replace(/ي/g, 'ی').replace(/ك/g, 'ک'); };

  var state = {
    mode: root.dataset.mode === 'schedule' ? 'schedule' : 'now',
    selected: new Map(),
    submitting: false
  };
  var recMode = function () {
    var r = form.querySelector('input[name=recipient_mode]:checked');
    return r ? r.value : 'all';
  };
  var chosenCount = function () { return recMode() === 'all' ? ALL : state.selected.size; };

  /* ───── پیام: شمارنده، پارت و پیش‌نمایش ───── */
  function messageStats(text) {
    var len = text.length;
    var unicode = /[^\x00-\x7F]/.test(text);
    var single = unicode ? 70 : 160, multi = unicode ? 67 : 153;
    var parts = len === 0 ? 0 : (len <= single ? 1 : Math.ceil(len / multi));
    return { len: len, unicode: unicode, parts: parts };
  }
  function nowLabel() { var t = new Date(Date.now() + TEHRAN_OFFSET_MS); return fa(pad(t.getUTCHours()) + ':' + pad(t.getUTCMinutes())); }

  function renderMessage() {
    var text = el.message.value;
    var s = messageStats(text);
    el.count.textContent = nf.format(s.len) + ' / ' + nf.format(1000);
    el.meter.firstElementChild.style.width = Math.min(100, (s.len / 1000) * 100) + '%';
    el.meter.classList.toggle('is-warn', s.len > 800 && s.len < 1000);
    el.meter.classList.toggle('is-over', s.len >= 1000);
    el.parts.textContent = nf.format(s.parts);
    el.enc.textContent = s.len === 0 ? '—' : (s.unicode ? 'یونیکد (فارسی)' : 'لاتین');
    el.total.textContent = nf.format(s.parts * chosenCount());
    var empty = text.trim() === '';
    el.bubble.classList.toggle('is-empty', empty);
    el.bubble.textContent = empty ? 'متن پیام اینجا نمایش داده می‌شود…' : text;
  }

  /* ───── تاریخ و ساعت ───── */
  function readSchedule() {
    if (state.mode !== 'schedule') return null;
    var J = window.JDate;
    var raw = latin(el.date.value).trim();
    var t = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(el.timeInput.value || '');
    if (!raw || !t) return null;
    var p = J ? J.parse(raw) : (function () {
      var m = /^(\d{4})\/(\d{1,2})\/(\d{1,2})$/.exec(raw);
      return m ? { y: +m[1], m: +m[2], d: +m[3] } : null;
    })();
    if (!p) return null;
    var out = { label: fa(p.y + '/' + pad(p.m) + '/' + pad(p.d)), time: fa(t[1] + ':' + t[2]), past: false };
    if (J) {
      var g = J.toGregorian(p.y, p.m, p.d);
      var at = Date.UTC(g.gy, g.gm - 1, g.gd, +t[1], +t[2]) - TEHRAN_OFFSET_MS;
      out.past = at < Date.now() + 60 * 1000;
    }
    return out;
  }

  function setSchedule(offsetDays, hh, mm, plusMs) {
    var J = window.JDate;
    if (!J) return;
    var base = new Date(Date.now() + TEHRAN_OFFSET_MS + (plusMs || 0) + offsetDays * 86400000);
    if (hh == null) {            // ساعت = اکنون + بازه، گردشده به ۵ دقیقه‌ی بعد
      var total = base.getUTCHours() * 60 + base.getUTCMinutes();
      total = Math.ceil(total / 5) * 5;
      if (total >= 1440) { total -= 1440; base = new Date(base.getTime() + 86400000); }
      hh = Math.floor(total / 60); mm = total % 60;
    }
    var j = J.toJalali(base.getUTCFullYear(), base.getUTCMonth() + 1, base.getUTCDate());
    el.date.value = fa(j.jy + '/' + pad(j.jm) + '/' + pad(j.jd));
    el.timeInput.value = pad(hh) + ':' + pad(mm);
    sync();
  }

  /* ───── حالت ارسال ───── */
  function applyMode() {
    var schedule = state.mode === 'schedule';
    root.dataset.mode = state.mode;
    form.action = schedule ? form.dataset.scheduleUrl : form.dataset.sendUrl;
    el.date.disabled = el.timeInput.disabled = !schedule;
    el.phrase.textContent = PHRASES[state.mode];
    el.confirm.placeholder = PHRASES[state.mode];
    el.confirmN.textContent = schedule ? '۴' : '۳';
    el.agreeText.textContent = schedule
      ? 'تأیید می‌کنم ارسال این پیام در زمان تعیین‌شده برای تمام گیرندگان مجاز است و رضایت/مجوز لازم را دارم.'
      : 'تأیید می‌کنم ارسال این پیام برای تمام گیرندگان مجاز است و رضایت/مجوز لازم را دارم.';
    el.sumMode.textContent = schedule ? 'زمان‌بندی' : 'ارسال فوری';
    el.sumWhenRow.hidden = !schedule;
    form.querySelector('[data-check=schedule]').classList.toggle('is-hide', !schedule);
    el.submitIc.firstElementChild.setAttribute('href', schedule ? '#bc-i-clock' : '#bc-i-send');
    if (norm(el.confirm.value) !== norm(PHRASES[state.mode])) el.confirm.value = '';
  }

  /* ───── همگام‌سازی کل رابط ───── */
  function sync() {
    var n = chosenCount();
    var schedule = state.mode === 'schedule';
    var selectedMode = recMode() === 'selected';
    el.expected.value = String(n);
    el.recCount.textContent = nf.format(n);
    el.sumRec.textContent = selectedMode ? 'انتخابی (' + nf.format(state.selected.size) + ' نفر)' : 'همه کاربران واجد شرایط';
    el.pick.classList.toggle('is-on', selectedMode);
    if (!selectedMode && menu && menu.open) closeMenu();

    // چیپ‌ها و ورودی‌های مخفی
    el.chips.replaceChildren(); el.hidden.replaceChildren();
    state.selected.forEach(function (user, id) {
      var tag = document.createElement('span'); tag.className = 'bc-tag';
      var name = document.createElement('b'); name.textContent = user.name;
      var mob = document.createElement('span'); mob.textContent = user.mobile;
      var rm = document.createElement('button'); rm.type = 'button'; rm.textContent = '×'; rm.setAttribute('aria-label', 'حذف ' + user.name);
      rm.addEventListener('mousedown', function (e) { e.preventDefault(); });
      rm.addEventListener('click', function () { state.selected.delete(id); sync(); renderOptions(); });
      tag.append(name, mob, rm); el.chips.append(tag);
      if (selectedMode) {
        var input = document.createElement('input'); input.type = 'hidden'; input.name = 'recipient_ids[]'; input.value = String(id); el.hidden.append(input);
      }
    });
    el.selCount.textContent = nf.format(state.selected.size);
    el.clear.hidden = state.selected.size === 0;

    renderMessage();

    // زمان
    var sch = readSchedule();
    el.when.hidden = !schedule || !sch;
    if (schedule && sch) {
      el.when.textContent = sch.past
        ? 'این زمان گذشته یا کمتر از یک دقیقه‌ی دیگر است؛ زمانی دیرتر انتخاب کن.'
        : 'ارسال در تاریخ ' + sch.label + ' ساعت ' + sch.time + ' انجام می‌شود.';
      el.sumWhen.textContent = sch.label + ' — ' + sch.time;
      el.time.textContent = sch.time;
    } else {
      el.sumWhen.textContent = '—';
      el.time.textContent = nowLabel();
    }

    // تأیید
    var phraseOk = norm(el.confirm.value) === norm(PHRASES[state.mode]);
    el.confirmBox.classList.toggle('is-valid', phraseOk);

    // چک‌لیست
    var ok = {
      provider: PROVIDER_READY,
      message: el.message.value.trim().length >= 3,
      recipients: n >= 1 && n <= MAX,
      schedule: !schedule || !!(sch && !sch.past),
      consent: el.agree.checked && phraseOk
    };
    var all = true;
    el.checks.forEach(function (li) {
      var key = li.dataset.check;
      if (key === 'schedule' && !schedule) return;
      li.classList.toggle('is-ok', !!ok[key]);
      if (!ok[key]) all = false;
    });
    el.submit.disabled = !all || state.submitting;
    el.submitLabel.textContent = schedule
      ? 'ثبت زمان‌بندی برای ' + nf.format(n) + ' کاربر'
      : 'ارسال فوری به ' + nf.format(n) + ' کاربر';

    // پیام تأیید نهایی (SweetAlert پروژه از data-confirm استفاده می‌کند)
    form.setAttribute('data-confirm', schedule
      ? 'ارسال این پیام برای ' + nf.format(n) + ' نفر' + (sch ? ' در تاریخ ' + sch.label + ' ساعت ' + sch.time : '') + ' زمان‌بندی شود؟'
      : 'این پیام همین حالا برای ' + nf.format(n) + ' نفر ارسال می‌شود و قابل بازگشت نیست. ادامه می‌دهی؟');
    form.setAttribute('data-confirm-title', schedule ? 'ثبت زمان‌بندی' : 'ارسال پیامک انبوه');
    form.setAttribute('data-confirm-icon', 'warning');
    form.setAttribute('data-confirm-ok', schedule ? 'بله، زمان‌بندی کن' : 'بله، ارسال کن');
    form.setAttribute('data-confirm-cancel', 'انصراف');
  }

  /* ───── انتخابگر چندگزینه‌ای گیرندگان (شبیه Select2) ───── */
  var lastResults = [];
  var controller = null, timer = null;
  var menu = { open: false, active: -1, loaded: false };

  function setStatus(text) { el.hint.textContent = text || ''; }
  function initials(name) {
    var parts = String(name).trim().split(/\s+/);
    return (parts[0] ? parts[0][0] : '؟') + (parts[1] ? parts[1][0] : '');
  }
  function toggleUser(user) {
    var id = Number(user.id);
    if (state.selected.has(id)) { state.selected.delete(id); return true; }
    if (state.selected.size >= MAX) { setStatus('حداکثر ' + nf.format(MAX) + ' گیرنده قابل انتخاب است.'); return false; }
    state.selected.set(id, user);
    return true;
  }
  function openMenu() {
    if (menu.open || recMode() !== 'selected') return;
    menu.open = true; el.menu.hidden = false; el.s2.classList.add('is-open'); el.search.setAttribute('aria-expanded', 'true');
    if (!menu.loaded) runSearch();
  }
  function closeMenu() {
    if (!menu.open) return;
    menu.open = false; el.menu.hidden = true; el.s2.classList.remove('is-open'); el.search.setAttribute('aria-expanded', 'false');
  }
  function setActive(i) {
    var opts = el.list.children;
    if (!opts.length) { menu.active = -1; return; }
    menu.active = (i + opts.length) % opts.length;
    Array.prototype.forEach.call(opts, function (o, k) { o.classList.toggle('is-active', k === menu.active); });
    opts[menu.active].scrollIntoView({ block: 'nearest' });
  }
  function renderOptions() {
    el.list.replaceChildren();
    lastResults.forEach(function (user, idx) {
      var selected = state.selected.has(Number(user.id));
      var row = document.createElement('div'); row.className = 'bc-s2-opt' + (selected ? ' is-selected' : '');
      row.setAttribute('role', 'option'); row.setAttribute('aria-selected', selected ? 'true' : 'false');
      var av = document.createElement('div'); av.className = 'bc-av'; av.textContent = initials(user.name);
      var t = document.createElement('div'); t.className = 'bc-res-t';
      var b = document.createElement('b'); b.textContent = user.name;
      var m = document.createElement('span'); m.textContent = user.mobile;
      t.append(b, m);
      var tick = document.createElement('span'); tick.className = 'tick';
      tick.innerHTML = '<svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
      row.append(av, t, tick);
      row.addEventListener('mousedown', function (e) { e.preventDefault(); });   // فوکوس از ورودی نرود
      row.addEventListener('mouseenter', function () { setActive(idx); });
      row.addEventListener('click', function () { if (toggleUser(user)) { sync(); renderOptions(); setActive(idx); } });
      el.list.append(row);
    });
    var fresh = lastResults.filter(function (u) { return !state.selected.has(Number(u.id)); });
    el.pickAll.hidden = fresh.length < 2;
    el.pickAll.textContent = 'انتخاب همه‌ی ' + nf.format(fresh.length) + ' نتیجه';
    if (menu.active >= 0 && menu.active < lastResults.length) setActive(menu.active);
  }
  el.pickAll.addEventListener('mousedown', function (e) { e.preventDefault(); });
  el.pickAll.addEventListener('click', function () {
    lastResults.forEach(function (u) { if (!state.selected.has(Number(u.id)) && state.selected.size < MAX) state.selected.set(Number(u.id), u); });
    sync(); renderOptions();
  });
  function runSearch() {
    var q = el.search.value.trim();
    if (controller) controller.abort();
    controller = new AbortController();
    el.spin.hidden = false; setStatus('در حال جستجو…');
    fetch(form.dataset.searchUrl + (q ? '?q=' + encodeURIComponent(q) : ''), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal })
      .then(function (r) { if (!r.ok) { var e = new Error('HTTP ' + r.status); e.status = r.status; throw e; } return r.json(); })
      .then(function (payload) {
        el.spin.hidden = true; menu.loaded = true;
        lastResults = Array.isArray(payload.data) ? payload.data : [];
        setStatus(lastResults.length
          ? (q ? nf.format(lastResults.length) + ' نتیجه' : 'نمایش ' + nf.format(lastResults.length) + ' کاربر اول؛ برای محدود کردن، نام یا شماره را تایپ کن.')
          : 'کاربری با این مشخصات پیدا نشد (فقط کاربران فعال با موبایل تأییدشده).');
        menu.active = lastResults.length ? 0 : -1;
        renderOptions();
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        el.spin.hidden = true;
        setStatus('جستجوی کاربران انجام نشد' + (err && err.status ? ' (خطای ' + fa(err.status) + ')' : '') + '؛ دوباره تلاش کن.');
      });
  }
  el.search.addEventListener('input', function () { openMenu(); clearTimeout(timer); timer = setTimeout(runSearch, 250); });
  el.search.addEventListener('focus', openMenu);
  el.box.addEventListener('mousedown', function (e) { if (e.target !== el.search && !e.target.closest('button')) { e.preventDefault(); el.search.focus(); openMenu(); } });
  el.search.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); if (!menu.open) openMenu(); else setActive(menu.active + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); if (menu.open) setActive(menu.active - 1); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (menu.open && menu.active >= 0 && lastResults[menu.active] && toggleUser(lastResults[menu.active])) { sync(); renderOptions(); }
    }
    else if (e.key === 'Escape') { if (menu.open) { e.preventDefault(); closeMenu(); } }
    else if (e.key === 'Backspace' && el.search.value === '' && state.selected.size) {
      var last = Array.from(state.selected.keys()).pop(); state.selected.delete(last); sync(); renderOptions();
    }
    else if (e.key === 'Tab') closeMenu();
  });
  document.addEventListener('mousedown', function (e) { if (!el.s2.contains(e.target)) closeMenu(); });
  el.clear.addEventListener('click', function () { state.selected.clear(); sync(); renderOptions(); });

  /* ───── رویدادها ───── */
  form.querySelectorAll('input[name=_mode]').forEach(function (r) {
    r.addEventListener('change', function () { if (r.checked) { state.mode = r.value; applyMode(); sync(); } });
  });
  form.querySelectorAll('input[name=recipient_mode]').forEach(function (r) {
    r.addEventListener('change', function () { sync(); if (recMode() === 'selected') { el.search.focus(); openMenu(); } else closeMenu(); });
  });
  ['input', 'change'].forEach(function (evt) {
    el.message.addEventListener(evt, sync);
    el.confirm.addEventListener(evt, sync);
    el.date.addEventListener(evt, sync);
    el.timeInput.addEventListener(evt, sync);
  });
  el.agree.addEventListener('change', sync);

  form.querySelectorAll('[data-quick]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var k = btn.dataset.quick;
      if (k === 'hour') setSchedule(0, null, null, 3600 * 1000);
      else if (k === 'tonight') {
        var t = new Date(Date.now() + TEHRAN_OFFSET_MS);
        setSchedule(t.getUTCHours() >= 20 ? 1 : 0, 20, 0);
      }
      else if (k === 'tomorrow') setSchedule(1, 9, 0);
      else if (k === 'week') setSchedule(7, 9, 0);
    });
  });

  form.addEventListener('submit', function (e) {
    var sch = readSchedule();
    var valid = !el.submit.disabled && (state.mode !== 'schedule' || (sch && !sch.past));
    if (!valid || state.submitting) { e.preventDefault(); return; }
    // عبارت تأیید را به شکل دقیق مورد انتظار سرور (با نیم‌فاصله) بفرست
    el.confirm.value = PHRASES[state.mode];
    state.submitting = true;
    el.submit.classList.add('is-loading');
    el.submitLabel.textContent = 'در حال ثبت…';
    el.submitIc.replaceWith(Object.assign(document.createElement('span'), { className: 'bc-spin' }));
    setTimeout(function () { el.submit.disabled = true; }, 0);   // بعد از ساخت داده‌ی فرم
  });

  // بازگشت با دکمه‌ی back مرورگر: وضعیت ارسال را از نو بسنج
  window.addEventListener('pageshow', function (ev) {
    if (ev.persisted) location.reload();
  });

  applyMode();
  sync();
  // برخی مرورگرها بعد از لود وضعیت فرم را برمی‌گردانند؛ یک بار دیگر همگام می‌کنیم.
  window.addEventListener('load', function () { applyMode(); sync(); });
  setInterval(function () { if (state.mode === 'now') el.time.textContent = nowLabel(); }, 30000);
})();
