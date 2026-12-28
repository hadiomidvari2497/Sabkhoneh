(function () {
  var form = document.getElementById('admin-login');
  if (!form) return;
  var user = form.username, pass = form.password, button = form.querySelector('[type=submit]');
  var warning = document.getElementById('key-warning'), label = button.textContent, caps = false;

  // پنجره‌ها با تایپ روشن می‌شوند؛ ترتیب ثابت است تا هنگام پاک‌کردن هم طبیعی باشد
  var windows = [].slice.call(document.querySelectorAll('.facade i:not(.on)'));
  var order = windows.map(function (w, i) { return { w: w, k: (i * 17) % windows.length }; })
    .sort(function (a, b) { return a.k - b.k; });
  // روی موبایل فقط ردیف اول دیده می‌شود
  if (window.matchMedia('(max-width:900px)').matches) order = order.filter(function (o) { return o.w.offsetParent; });

  function update() {
    var count = user.value.length + pass.value.length;
    order.forEach(function (o, i) { o.w.classList.toggle('lit', i < count); });
    var text = /[\u0600-\u06FF]/.test(pass.value) ? 'صفحه‌کلید روی فارسی است.' : (caps ? 'Caps Lock روشن است.' : '');
    warning.textContent = text;
    warning.hidden = !text;
  }
  form.addEventListener('input', update);
  pass.addEventListener('keyup', function (e) { if (e.getModifierState) { caps = e.getModifierState('CapsLock'); update(); } });

  form.addEventListener('submit', function () {
    button.disabled = true;
    button.textContent = button.getAttribute('data-busy-label');
  });
  // بازگشت با دکمه‌ی Back مرورگر نباید دکمه را قفل نگه دارد
  window.addEventListener('pageshow', function () { button.disabled = false; button.textContent = label; update(); });
  update();
})();
