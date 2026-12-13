<?php

require __DIR__ . '/../admin/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
mysqli_set_charset($conn, 'utf8mb4');
$coLogo = '../assets/images/logo/logo-color.png';
try {
    $coRes = mysqli_query($conn, "SELECT value FROM portal_settings WHERE setting_key = 'logo'");
    $coRow = $coRes ? mysqli_fetch_assoc($coRes) : null;
    if ($coRow && trim((string)$coRow['value']) !== '') $coLogo = '../' . trim((string)$coRow['value']);
} catch (Throwable $e) {
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Secure Checkout | Nexora Pay</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Inter,system-ui,sans-serif;color:#1a1f36;background:#f6f8fb}
.co{min-height:100vh;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
.co-left{background:#0f2147;color:#fff;padding:56px 7vw;display:flex;flex-direction:column;gap:28px}
.co-left img{height:46px;width:auto;align-self:flex-start;background:#fff;border-radius:8px;padding:6px 10px}
.co-left .lbl{font-size:14px;color:rgba(255,255,255,.65)}
.co-left .amt{font-size:40px;font-weight:700;letter-spacing:-.02em;margin-top:6px}
.co-left .sub{font-size:13px;color:rgba(255,255,255,.65);margin-top:4px}
.co-lines{border-top:1px solid rgba(255,255,255,.15);padding-top:18px;display:grid;gap:12px;font-size:14px}
.co-lines div{display:flex;justify-content:space-between;gap:16px}
.co-lines span:first-child{color:rgba(255,255,255,.65)}
.co-lines span:last-child{text-align:right}
.co-secure{margin-top:auto;font-size:12px;color:rgba(255,255,255,.55);display:flex;align-items:center;gap:8px}
.co-right{padding:56px 7vw;display:flex;align-items:flex-start;justify-content:center}
.co-form{width:100%;max-width:440px}
.co-form h1{font-size:22px;margin:0 0 6px}
.co-form p.hint{margin:0 0 24px;color:#697386;font-size:14px}
.co-method{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #e3e8ee;border-radius:8px;background:#fff;margin-bottom:22px;font-weight:600}
.co-method i{width:34px;height:24px;border-radius:4px;background:linear-gradient(135deg,#3b5bdb,#0f2147);display:inline-block}
label{display:block;font-size:13px;font-weight:500;color:#3c4257;margin:0 0 6px}
.f{margin-bottom:16px}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
input{width:100%;height:44px;padding:0 12px;border:1px solid #e3e8ee;border-radius:8px;font:inherit;font-size:15px;background:#fff;box-shadow:0 1px 1px rgba(0,0,0,.03)}
input:focus{outline:none;border-color:#3b5bdb;box-shadow:0 0 0 3px rgba(59,91,219,.18)}
input.bad{border-color:#df1b41}
.err{color:#df1b41;font-size:13px;min-height:18px;margin:-4px 0 10px}
button.pay{width:100%;height:48px;border:0;border-radius:8px;background:#3b5bdb;color:#fff;font:inherit;font-size:16px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px}
button.pay:disabled{opacity:.75;cursor:default}
.spin{width:18px;height:18px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:s 0.8s linear infinite;display:none}
.busy .spin{display:inline-block}
@keyframes s{to{transform:rotate(360deg)}}
.cancel{display:block;text-align:center;margin-top:16px;color:#697386;font-size:14px;background:none;border:0;cursor:pointer;width:100%}
.done{text-align:center;padding-top:40px}
.done .tick{width:64px;height:64px;border-radius:50%;background:#e6f6ee;color:#11845b;display:grid;place-items:center;margin:0 auto 16px;font-size:32px}
.demo-note{margin-top:28px;font-size:12px;color:#8792a2;text-align:center}
@media (max-width:860px){.co{grid-template-columns:1fr}.co-left,.co-right{padding:32px 6vw}.co-secure{margin-top:8px}}
</style>
</head>
<body>
<div class="co">
  <aside class="co-left">
    <img src="<?= htmlspecialchars($coLogo, ENT_QUOTES, 'UTF-8') ?>" alt="Logo">
    <div>
      <div class="lbl">Pay Nexora University</div>
      <div class="amt" id="coAmount">&nbsp;</div>
      <div class="sub" id="coUsd"></div>
    </div>
    <div class="co-lines">
      <div><span>Application fee</span><span id="coProgram"></span></div>
      <div><span>Applicant</span><span id="coName"></span></div>
      <div><span>Email</span><span id="coEmail"></span></div>
      <div><span>Reference</span><span id="coRef"></span></div>
    </div>
    <div class="co-secure">&#128274; Secured connection &middot; Nexora Pay</div>
  </aside>

  <main class="co-right">
    <div class="co-form" id="coForm">
      <h1 id="coTitle">Pay with card</h1>
      <p class="hint" id="coHint">Enter your card details to complete the payment.</p>
      <div class="co-method"><i></i><span id="coMethod"></span></div>

      <form id="cardForm" novalidate>
        <div class="f"><label for="cNum">Card number</label><input id="cNum" inputmode="numeric" autocomplete="off" placeholder="1234 1234 1234 1234" maxlength="19"></div>
        <div class="row">
          <div class="f"><label for="cExp">Expiry</label><input id="cExp" inputmode="numeric" autocomplete="off" placeholder="MM / YY" maxlength="7"></div>
          <div class="f"><label for="cCvc">CVC</label><input id="cCvc" inputmode="numeric" autocomplete="off" placeholder="123" maxlength="4"></div>
        </div>
        <div class="f"><label for="cName">Name on card</label><input id="cName" autocomplete="off" placeholder="Full name"></div>
      </form>

      <form id="walletForm" novalidate hidden>
        <div class="f"><label for="wNum">Mobile number or wallet ID</label><input id="wNum" inputmode="tel" autocomplete="off" placeholder="Registered mobile number"></div>
        <div class="f"><label for="wPin">PIN</label><input id="wPin" type="password" inputmode="numeric" autocomplete="off" placeholder="&bull;&bull;&bull;&bull;&bull;" maxlength="6"></div>
      </form>

      <div class="err" id="coErr"></div>
      <button class="pay" type="button" id="coPay"><span class="spin"></span><span id="coPayLabel">Pay</span></button>
      <button class="cancel" type="button" id="coCancel">Cancel and return</button>
      <div class="demo-note">Demo checkout for presentations: no real payment is taken.</div>
    </div>
  </main>
</div>

<script>
(function () {
  var base = 'api.php?r=';
  var t = new URLSearchParams(location.search).get('t') || '';
  var CARDS = {visa: 'Visa', mastercard: 'Mastercard', credit: 'Credit Card', debit: 'Debit Card', wise: 'Wise Card'};
  var NAMES = {alipay: 'Alipay', wechat: 'WeChat Pay', bkash: 'bKash', nagad: 'Nagad', rocket: 'Rocket', upi: 'UPI', paytm: 'Paytm', phonepe: 'PhonePe',
    jazzcash: 'JazzCash', easypaisa: 'Easypaisa', esewa: 'eSewa', khalti: 'Khalti', paypay: 'PayPay', kakaopay: 'KakaoPay', naverpay: 'Naver Pay',
    tng: "Touch 'n Go eWallet", grabpay: 'GrabPay', paynow: 'PayNow', gopay: 'GoPay', ovo: 'OVO', dana: 'DANA', gcash: 'GCash', maya: 'Maya',
    promptpay: 'PromptPay', truemoney: 'TrueMoney', momo: 'MoMo', zalopay: 'ZaloPay', stcpay: 'STC Pay', ideal: 'iDEAL', twint: 'TWINT'};
  var $ = function (id) { return document.getElementById(id); };
  var isCard = true, back = './#payment';

  function call(method, path, body) {
    var o = {method: method, credentials: 'same-origin', headers: {}};
    if (body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(base + path, o).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Payment failed.'); return j; }); });
  }
  function money(c, v) {
    try { return new Intl.NumberFormat('en', {style: 'currency', currency: c}).format(v); } catch (e) { return c + ' ' + v; }
  }

  call('GET', '/payments/demo&t=' + encodeURIComponent(t)).then(function (d) {
    if (d.status === 'paid') { location.href = './?session_id=demo_' + t; return; }
    isCard = !!CARDS[d.method];
    var amt = money(d.currency, d.amount);
    $('coAmount').textContent = amt + (amt.indexOf(d.currency) < 0 ? ' ' + d.currency : '');
    $('coUsd').textContent = d.currency === 'USD' ? '' : 'US$ ' + d.usd.toFixed(2) + ' equivalent';
    $('coProgram').textContent = d.program;
    $('coName').textContent = d.name;
    $('coEmail').textContent = d.email;
    $('coRef').textContent = 'NXR-' + d.ref.slice(-8);
    $('coMethod').textContent = CARDS[d.method] || NAMES[d.method] || d.method;
    $('coPayLabel').textContent = 'Pay ' + $('coAmount').textContent;
    if (!isCard) {
      $('cardForm').hidden = true; $('walletForm').hidden = false;
      $('coTitle').textContent = 'Pay with ' + (NAMES[d.method] || 'wallet');
      $('coHint').textContent = 'Enter your wallet account number and PIN to confirm.';
    } else {
      $('cName').value = d.name;
    }
  }).catch(function (e) { $('coErr').textContent = e.message; $('coPay').disabled = true; });

  /* input formatting like a real card form */
  $('cNum').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1 '); });
  $('cExp').addEventListener('input', function () { var v = this.value.replace(/\D/g, '').slice(0, 4); this.value = v.length > 2 ? v.slice(0, 2) + ' / ' + v.slice(2) : v; });
  $('cCvc').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 4); });
  $('wPin').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });

  function check() {
    var bad = [];
    document.querySelectorAll('input').forEach(function (i) { i.classList.remove('bad'); });
    if (isCard) {
      if ($('cNum').value.replace(/\D/g, '').length < 16) bad.push('cNum');
      var e = $('cExp').value.replace(/\D/g, ''), mm = +e.slice(0, 2);
      if (e.length !== 4 || mm < 1 || mm > 12) bad.push('cExp');
      if ($('cCvc').value.length < 3) bad.push('cCvc');
      if ($('cName').value.trim().length < 2) bad.push('cName');
    } else {
      if ($('wNum').value.replace(/\D/g, '').length < 8) bad.push('wNum');
      if ($('wPin').value.length < 4) bad.push('wPin');
    }
    bad.forEach(function (id) { $(id).classList.add('bad'); });
    $('coErr').textContent = bad.length ? 'Check the highlighted fields.' : '';
    return !bad.length;
  }

  $('coPay').addEventListener('click', function () {
    if (!check()) return;
    var b = this; b.disabled = true; b.classList.add('busy'); $('coPayLabel').textContent = 'Processing...';
    setTimeout(function () {
      call('POST', '/payments/demo', {t: t}).then(function (r) {
        $('coForm').innerHTML = '<div class="done"><div class="tick">&#10003;</div><h1>Payment successful</h1><p class="hint">Returning to the portal...</p></div>';
        setTimeout(function () { location.href = r.back; }, 1500);
      }).catch(function (e) { b.disabled = false; b.classList.remove('busy'); $('coPayLabel').textContent = 'Pay'; $('coErr').textContent = e.message; });
    }, 1800);
  });
  $('coCancel').addEventListener('click', function () {
    call('POST', '/payments/demo', {t: t, cancel: true}).then(function (r) { location.href = r.back; }).catch(function () { location.href = back; });
  });
})();
</script>
</body>
</html>
