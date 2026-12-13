/* Nexora auth screens: login, register, email OTP, forgot password, reset password. */
(function(){
  var T = window.NXT || {};   /* texts from the database (index.php) */
  var $ = function(s, r){ return (r || document).querySelector(s); };
  var $$ = function(s, r){ return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var ctx = {email: '', purpose: 'verify'};
  var otps = {};

  function view(name, notice){
    $$('[data-view]').forEach(function(v){ v.hidden = v.dataset.view !== name; });
    $$('.form-err').forEach(function(e){ e.hidden = true; e.textContent = ''; });
    $$('#authView .field.invalid').forEach(function(f){ f.classList.remove('invalid'); });
    var n = $('#loginNotice'); n.hidden = !(name === 'login' && notice); n.textContent = notice || '';
    if (name === 'otp') $('#otpEmail').textContent = ctx.email;
    if (name === 'reset') $('#rsEmail').textContent = ctx.email;
    demoBanner();
    var first = $('[data-view="' + name + '"] input:not([type=hidden])');
    if (first && name !== 'otp' && name !== 'reset') first.focus();
    if (otps[name]) otps[name].focus();
  }
  function demoBanner(){
    $$('[data-demo-banner]').forEach(function(b){
      if (API.isLive()){ b.hidden = true; return; }
      b.hidden = false;
      b.textContent = API.demoCode
        ? 'Demo mode: no email is sent. Your code is ' + API.demoCode + '.'
        : 'Demo mode: no email is sent. No account uses this email, so no code was created.';
    });
  }
  function formErr(id, msg){ var e = $('#' + id); e.textContent = msg || ''; e.hidden = !msg; }
  function fieldBad(id, msg){
    var el = $('#' + id), f = el.closest('.field'); f.classList.toggle('invalid', !!msg);
    var m = $('.msg', f); if (m && msg) m.textContent = msg; return !!msg;
  }
  function busy(btn, on, label){
    btn.disabled = on;
    if (on){ btn.dataset.label = btn.textContent; btn.textContent = label || T.please_wait; }
    else if (btn.dataset.label) btn.textContent = btn.dataset.label;
  }

  /* 6-box one-time code input */
  function makeOtp(el){
    var inputs = [];
    for (var i = 0; i < 6; i++){
      var inp = document.createElement('input');
      inp.type = 'text'; inp.inputMode = 'numeric'; inp.maxLength = 6; inp.autocomplete = i === 0 ? 'one-time-code' : 'off';
      inp.setAttribute('aria-label', String(T.otp_digit || 'Digit {n} of 6').replace('{n}', i + 1)); el.appendChild(inp); inputs.push(inp);
      (function(i, inp){
        inp.addEventListener('input', function(){
          var d = inp.value.replace(/\D/g, '');
          if (d.length > 1){   /* SMS autofill or paste puts the whole code in one box: spread it out */
            d = d.slice(0, 6 - i);
            d.split('').forEach(function(ch, k){ inputs[i + k].value = ch; });
            inputs[Math.min(i + d.length, 5)].focus(); return;
          }
          inp.value = d;
          if (d && inputs[i + 1]) inputs[i + 1].focus();
        });
        inp.addEventListener('keydown', function(e){
          if (e.key === 'Backspace' && !inp.value && inputs[i - 1]){ inputs[i - 1].focus(); inputs[i - 1].value = ''; }
          if (e.key === 'ArrowLeft' && inputs[i - 1]) inputs[i - 1].focus();
          if (e.key === 'ArrowRight' && inputs[i + 1]) inputs[i + 1].focus();
        });
        inp.addEventListener('paste', function(e){
          var t = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
          if (!t) return; e.preventDefault();
          t.split('').forEach(function(ch, k){ inputs[k].value = ch; });
          inputs[Math.min(t.length, 5)].focus();
        });
      })(i, inp);
    }
    return {
      value: function(){ return inputs.map(function(x){ return x.value; }).join(''); },
      clear: function(){ inputs.forEach(function(x){ x.value = ''; }); },
      focus: function(){ inputs[0].focus(); }
    };
  }
  otps.otp = makeOtp($('#otpBoxes'));
  otps.reset = makeOtp($('#rsBoxes'));

  /* resend cooldown */
  var timers = {};
  function cooldown(btn){
    var left = API.RESEND_SECONDS; clearInterval(timers[btn.id]);
    function tick(){
      if (left <= 0){ clearInterval(timers[btn.id]); btn.disabled = false; btn.textContent = T.resend; return; }
      btn.disabled = true; btn.textContent = String(T.resend_wait).replace('{s}', left); left--;
    }
    tick(); timers[btn.id] = setInterval(tick, 1000);
  }

  /* validators */
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  function pwProblem(p){
    if (p.length < 8) return T.err_pw_length;
    if (!/[A-Za-z]/.test(p) || !/\d/.test(p)) return T.err_pw_mix;
    return '';
  }

  /* show / hide password */
  $$('.pw-toggle').forEach(function(b){
    b.addEventListener('click', function(){
      var i = b.previousElementSibling, show = i.type === 'password';
      i.type = show ? 'text' : 'password'; b.textContent = show ? T.hide : T.show;
      b.setAttribute('aria-label', show ? T.hide_password : T.show_password);
    });
  });
  $$('#authView input').forEach(function(i){ i.addEventListener('input', function(){ var f = i.closest('.field'); if (f) f.classList.remove('invalid'); }); });

  /* ---- login ---- */
  $('#loginForm').addEventListener('submit', function(e){
    e.preventDefault(); var btn = $('#loginBtn'), bad = false;
    var pp = $('#lgPassport').value.trim(), pw = $('#lgPassword').value;
    bad = fieldBad('lgPassport', pp ? '' : T.err_enter_passport) || bad;
    bad = fieldBad('lgPassword', pw ? '' : T.err_enter_password) || bad;
    if (bad) return; formErr('loginErr', ''); busy(btn, true, T.logging_in);
    API.login({passport: pp, password: pw}).then(enter).catch(function(er){
      busy(btn, false);
      if (er.code === 'UNVERIFIED'){ ctx = {email: er.email, purpose: 'verify'}; view('otp'); cooldown($('#otpResend')); formErr('otpErr', T.login_unverified); return; }
      formErr('loginErr', er.message);
    });
  });
  $('#toRegister').addEventListener('click', function(){ view('register'); });
  $('#toForgot').addEventListener('click', function(){ view('forgot'); });
  $$('[data-go-login]').forEach(function(b){ b.addEventListener('click', function(){ view('login'); }); });

  /* ---- register ---- */
  $('#registerForm').addEventListener('submit', function(e){
    e.preventDefault(); var btn = $('#registerBtn'), bad = false;
    var name = $('#rgName').value.trim(), pp = $('#rgPassport').value.trim().toUpperCase(), exp = $('#rgExpiry').value,
        email = $('#rgEmail').value.trim(), p1 = $('#rgPass').value, p2 = $('#rgPass2').value;
    bad = fieldBad('rgName', name.length >= 2 && /[A-Za-z]/.test(name) ? '' : T.err_name) || bad;
    bad = fieldBad('rgPassport', /^[A-Z0-9]{6,12}$/.test(pp) ? '' : T.err_passport_format) || bad;
    var today = new Date().toISOString().slice(0, 10);
    bad = fieldBad('rgExpiry', !exp ? T.err_expiry : (exp <= today ? T.err_expired : '')) || bad;
    bad = fieldBad('rgEmail', EMAIL.test(email) ? '' : T.err_email) || bad;
    bad = fieldBad('rgPass', pwProblem(p1)) || bad;
    bad = fieldBad('rgPass2', p1 === p2 ? '' : T.err_pw_match) || bad;
    if (bad) return; formErr('registerErr', ''); busy(btn, true, T.creating_account);
    API.register({name: name, passport: pp, expiry: exp, email: email, password: p1}).then(function(r){
      busy(btn, false); ctx = {email: r.email || email.toLowerCase(), purpose: 'verify'};
      otps.otp.clear(); view('otp'); cooldown($('#otpResend'));
    }).catch(function(er){ busy(btn, false); formErr('registerErr', er.message); });
  });

  /* ---- verify email ---- */
  $('#otpForm').addEventListener('submit', function(e){
    e.preventDefault(); var code = otps.otp.value(), btn = $('#otpBtn');
    if (code.length !== 6){ formErr('otpErr', T.err_code6); return; }
    formErr('otpErr', ''); busy(btn, true, T.verifying);
    API.verifyEmail({email: ctx.email, otp: code}).then(enter).catch(function(er){ busy(btn, false); otps.otp.clear(); otps.otp.focus(); formErr('otpErr', er.message); });
  });
  $('#otpResend').addEventListener('click', function(){
    API.resendOtp({email: ctx.email, purpose: 'verify'}).then(function(){ demoBanner(); formErr('otpErr', ''); cooldown($('#otpResend')); }).catch(function(er){ formErr('otpErr', er.message); });
  });

  /* ---- forgot password ---- */
  $('#forgotForm').addEventListener('submit', function(e){
    e.preventDefault(); var email = $('#fgEmail').value.trim(), btn = $('#forgotBtn');
    if (fieldBad('fgEmail', EMAIL.test(email) ? '' : T.err_reg_email)) return;
    formErr('forgotErr', ''); busy(btn, true, T.sending_code);
    API.forgot({email: email}).then(function(){
      busy(btn, false); ctx = {email: email.toLowerCase(), purpose: 'reset'}; otps.reset.clear(); view('reset'); cooldown($('#rsResend'));
    }).catch(function(er){ busy(btn, false); formErr('forgotErr', er.message); });
  });
  $('#rsResend').addEventListener('click', function(){
    API.forgot({email: ctx.email}).then(function(){ demoBanner(); formErr('resetErr', ''); cooldown($('#rsResend')); }).catch(function(er){ formErr('resetErr', er.message); });
  });

  /* ---- reset password ---- */
  $('#resetForm').addEventListener('submit', function(e){
    e.preventDefault(); var code = otps.reset.value(), p1 = $('#rsPass').value, p2 = $('#rsPass2').value, btn = $('#resetBtn'), bad = false;
    bad = fieldBad('rsPass', pwProblem(p1)) || bad;
    bad = fieldBad('rsPass2', p1 === p2 ? '' : T.err_pw_match) || bad;
    if (code.length !== 6){ formErr('resetErr', T.err_code_email); return; }
    if (bad) return; formErr('resetErr', ''); busy(btn, true, T.saving);
    API.resetPassword({email: ctx.email, otp: code, password: p1}).then(function(){
      busy(btn, false); $('#resetForm').reset(); view('login', T.password_changed);
    }).catch(function(er){ busy(btn, false); formErr('resetErr', er.message); });
  });

  /* ---- enter the portal ---- */
  function enter(user){
    user = user.user || user;
    $('#authView').hidden = true; $('#portalView').hidden = false; $('#siteHeader').hidden = false;
    $('#userBox').hidden = false; $('#userName').textContent = user.name;
    NexoraPortal.start(user);
    var q = new URLSearchParams(location.search), sid = q.get('session_id');
    if (sid) history.replaceState(null, '', location.pathname + location.hash);
    /* already paid: show the receipt instead of the form */
    if (user.payment && user.payment.paid){ NexoraPortal.completePayment(user.payment); return; }
    if (sid) API.verifyPayment(sid).then(function(r){ if (r.paid) NexoraPortal.completePayment(r); });
  }
  $('#logoutBtn').addEventListener('click', function(){
    API.logout().then(function(){ try { location.hash = ''; } catch(e){} location.reload(); });
  });

  /* ---- boot ---- */
  API.init().then(function(){ API.loadRates(); return API.me(); }).then(function(r){
    if (r && r.user) enter(r.user); else { $('#authView').hidden = false; view('login'); }
  });
})();
