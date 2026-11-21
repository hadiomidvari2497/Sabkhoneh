/* رفتار صفحه‌ی کیف پول: شمارش موجودی، انتخاب درگاه، تب‌های تاریخچه، کپی کد پیگیری و جلوگیری از ارسال دوباره */
(function () {
    'use strict';
    var FA = '۰۱۲۳۴۵۶۷۸۹';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function fa(n) { return String(n).replace(/\d/g, function (d) { return FA[d]; }).replace(/,/g, '٬'); }
    function group(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }

    /* ۱. شمارش تدریجی موجودی */
    document.querySelectorAll('[data-count-to]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-count-to'), 10);
        if (reduce || !isFinite(target) || target <= 0 || target > 1e9) { return; }
        var start = null, duration = 700;
        function step(ts) {
            if (start === null) { start = ts; }
            var t = Math.min(1, (ts - start) / duration), eased = 1 - Math.pow(1 - t, 3);
            el.textContent = fa(group(Math.round(target * eased)));
            if (t < 1) { requestAnimationFrame(step); } else { el.textContent = fa(group(target)); }
        }
        el.textContent = fa(0);
        requestAnimationFrame(step);
    });

    /* ۲. یک انتخاب درگاه برای همه‌ی فرم‌های خرید */
    var picker = document.querySelector('[data-gateway-picker]');
    function syncGateway() {
        var checked = picker && picker.querySelector('input[name="wallet_gateway"]:checked');
        if (!checked) { return; }
        document.querySelectorAll('.wl-buy input[name="gateway_id"]').forEach(function (input) { input.value = checked.value; });
    }
    if (picker) { picker.addEventListener('change', syncGateway); syncGateway(); }

    /* ۳. تب‌های تاریخچه (بدون جاوااسکریپت هر دو پنل زیر هم نمایش داده می‌شوند) */
    var tabsRoot = document.querySelector('[data-tabs]');
    if (tabsRoot) {
        var tabs = Array.prototype.slice.call(tabsRoot.querySelectorAll('[role=tab]'));
        var show = function (tab, focus) {
            tabs.forEach(function (t) {
                var on = t === tab;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
            });
            if (focus) { tab.focus(); }
        };
        tabsRoot.classList.add('is-js');
        show(tabs[0], false);
        tabs.forEach(function (tab, i) {
            tab.addEventListener('click', function () { show(tab, false); });
            tab.addEventListener('keydown', function (e) {
                var dir = e.key === 'ArrowLeft' ? 1 : (e.key === 'ArrowRight' ? -1 : 0); // صفحه راست‌به‌چپ است
                if (!dir) { return; }
                e.preventDefault();
                show(tabs[(i + dir + tabs.length) % tabs.length], true);
            });
        });
        if (location.hash === '#history-payments') { show(tabs[1], false); }
    }

    /* ۴. کپی کد پیگیری */
    document.addEventListener('click', function (e) {
        var button = e.target.closest('[data-copy]');
        if (!button) { return; }
        var value = button.getAttribute('data-copy');
        var done = function () {
            button.classList.add('is-copied');
            var label = button.querySelector('bdi'), old = label ? label.textContent : '';
            if (label) { label.textContent = 'کپی شد'; }
            setTimeout(function () { button.classList.remove('is-copied'); if (label) { label.textContent = old; } }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(done, function () {});
        } else {
            var area = document.createElement('textarea');
            area.value = value; area.style.position = 'fixed'; area.style.opacity = '0';
            document.body.appendChild(area); area.select();
            try { if (document.execCommand('copy')) { done(); } } catch (err) {}
            area.remove();
        }
    });

    /* ۵. جلوگیری از کلیک دوباره هنگام انتقال به درگاه */
    function resetButtons() {
        document.querySelectorAll('.wl-buy button[data-original]').forEach(function (b) {
            b.disabled = false; b.textContent = b.getAttribute('data-original'); b.removeAttribute('data-original');
        });
    }
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('wl-buy')) { return; }
        var button = form.querySelector('button[type=submit]');
        if (!button || button.disabled) { e.preventDefault(); return; }
        setTimeout(function () {
            button.setAttribute('data-original', button.textContent);
            button.textContent = button.getAttribute('data-loading-text') || 'در حال انتقال…';
            button.disabled = true;
        }, 0);
    });
    // بازگشت از درگاه با دکمه‌ی back مرورگر
    window.addEventListener('pageshow', function (e) { if (e.persisted) { resetButtons(); } });
})();
