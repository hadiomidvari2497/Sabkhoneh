/* نوار مراحل فرم آگهی: از روی کارت‌های قابل‌مشاهده ساخته می‌شود؛
   با تغییر نوع آگهی (نمایش/مخفی‌شدن کارت‌ها) دوباره ساخته می‌شود. */
(function () {
  'use strict';
  var nav = document.getElementById('form-steps');
  var form = document.getElementById('listing-form');
  if (!nav || !form || !('IntersectionObserver' in window)) { if (nav) { nav.hidden = true; } return; }

  var io = null;

  function faDigits(n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }

  function visibleCards() {
    return Array.prototype.filter.call(form.querySelectorAll('.form-card'), function (c) {
      return !c.hidden && c.getClientRects().length > 0 && c.querySelector('h2[id]');
    });
  }

  function labelOf(h2) {
    var clone = h2.cloneNode(true);
    Array.prototype.forEach.call(clone.querySelectorAll('.step'), function (s) { s.remove(); });
    return clone.textContent.replace(/\s+/g, ' ').trim();
  }

  function build() {
    var cards = visibleCards();
    nav.textContent = '';
    if (io) { io.disconnect(); }
    cards.forEach(function (card, i) {
      var h2 = card.querySelector('h2[id]');
      var a = document.createElement('a');
      a.href = '#' + h2.id;
      a.dataset.target = h2.id;
      var n = document.createElement('i'); n.textContent = faDigits(i + 1);
      var t = document.createElement('span'); t.textContent = labelOf(h2);
      a.append(n, t);
      a.addEventListener('click', function (e) {
        e.preventDefault();
        card.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
      });
      nav.appendChild(a);
    });
    nav.hidden = cards.length < 2;

    io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) { return; }
        var id = en.target.querySelector('h2[id]').id;
        Array.prototype.forEach.call(nav.children, function (a) {
          var on = a.dataset.target === id;
          if (on) { a.setAttribute('aria-current', 'step'); if (nav.scrollWidth > nav.clientWidth) { a.scrollIntoView({ inline: 'center', block: 'nearest' }); } }
          else { a.removeAttribute('aria-current'); }
        });
      });
    }, { rootMargin: '-35% 0px -55% 0px' });
    cards.forEach(function (c) { io.observe(c); });
  }

  build();
  var type = document.getElementById('f-listing_type');
  if (type) { type.addEventListener('change', function () { setTimeout(build, 0); }); }
})();
