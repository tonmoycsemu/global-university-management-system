(function () {
  'use strict';

  /* show / hide password */
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = btn.parentElement.querySelector('input');
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? btn.dataset.hide : btn.dataset.show;
    });
  });

  /* password strength meter + live rules */
  document.querySelectorAll('input[data-pw-meter]').forEach(function (input) {
    var box   = document.getElementById(input.dataset.pwMeter);
    if (!box) return;
    var meter = box.querySelector('.ax-meter');
    var label = box.querySelector('.ax-meter-label b');
    var names = [box.dataset.weak, box.dataset.weak, box.dataset.fair, box.dataset.good, box.dataset.strong];
    function score(v) {
      var s = 0;
      if (v.length >= 8) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v)) s++;
      if (v.length < 8) s = Math.min(s, 1);
      return v.length ? Math.max(s, 1) : 0;
    }
    function update() {
      var lv = score(input.value);
      meter.dataset.level = lv;
      label.textContent = lv ? names[lv] : '—';
    }
    input.addEventListener('input', update);
    update();
  });

  /* resend countdown */
  var cd = document.querySelector('[data-countdown]');
  if (cd) {
    var left = parseInt(cd.dataset.countdown, 10) || 0;
    var btn  = document.querySelector('[data-resend-btn]');
    var tpl  = cd.dataset.tpl || '{seconds}';
    function tick() {
      if (left > 0) {
        cd.textContent = tpl.replace('{seconds}', left);
        if (btn) btn.disabled = true;
        left--; setTimeout(tick, 1000);
      } else {
        cd.textContent = '';
        if (btn) btn.disabled = false;
      }
    }
    tick();
  }

  /* OTP input: digits only (also Bangla / Arabic-Indic digits) */
  document.querySelectorAll('[data-otp]').forEach(function (el) {
    el.addEventListener('input', function () {
      var map = {'০':0,'১':1,'২':2,'৩':3,'৪':4,'৫':5,'৬':6,'৭':7,'৮':8,'৯':9,'٠':0,'١':1,'٢':2,'٣':3,'٤':4,'٥':5,'٦':6,'٧':7,'٨':8,'٩':9};
      el.value = el.value.replace(/[০-৯٠-٩]/g, function (c) { return map[c]; }).replace(/\D/g, '').slice(0, 6);
    });
  });

  /* stop double submit */
  document.querySelectorAll('form[data-once]').forEach(function (f) {
    f.addEventListener('submit', function () {
      var b = f.querySelector('button[type="submit"]');
      if (b) setTimeout(function () { b.disabled = true; }, 0);
    });
  });
})();
