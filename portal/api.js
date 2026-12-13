/* Nexora API layer.
   Two modes, same function names:
   - live: talks to server.js (POST/GET /api/...). Chosen automatically when /api/health answers.
   - mock: runs in the browser only (localStorage), so the pages work when you just open index.html.
   Rates below are the single source of truth for the screen. The server keeps its own copy and is the one that charges. */
(function(){
  var CFG = window.NX_CONFIG || {}, TX = window.NXT || {};   /* fee and texts from the database (index.php) */
  var FEE_USD = CFG.fee || 50;          /* fixed application fee in US dollars (admin: Payment List, Settings) */
  /* Units of each currency per 1 USD. Edit these, or load live rates from your server. */
  var RATES = {USD:1,BDT:124,EUR:0.92,GBP:0.79,CNY:7.2,JPY:150,RUB:92,AUD:1.52,CAD:1.37,CHF:0.88,KRW:1330,SGD:1.34,MYR:4.7,AED:3.67,SAR:3.75,INR:83,PKR:280,NPR:133,IDR:15700,PHP:56,THB:35,VND:25000,LKR:300};
  var NAMES = {USD:'US Dollar',BDT:'Bangladeshi Taka',EUR:'Euro',GBP:'British Pound',CNY:'Chinese Yuan',JPY:'Japanese Yen',RUB:'Russian Ruble',AUD:'Australian Dollar',CAD:'Canadian Dollar',CHF:'Swiss Franc',KRW:'South Korean Won',SGD:'Singapore Dollar',MYR:'Malaysian Ringgit',AED:'UAE Dirham',SAR:'Saudi Riyal',INR:'Indian Rupee',PKR:'Pakistani Rupee',NPR:'Nepalese Rupee',IDR:'Indonesian Rupiah',PHP:'Philippine Peso',THB:'Thai Baht',VND:'Vietnamese Dong',LKR:'Sri Lankan Rupee'};
  var OTP_MINUTES = 10, OTP_TRIES = 5, RESEND_SECONDS = 30;
  var live = false, base = window.NEXORA_API_BASE || '/api';   /* set window.NEXORA_API_BASE before this file if your backend lives elsewhere */
  var ratesInfo = {live: false, updated: null};

  function err(code, message){ var e = new Error(message); e.code = code; return e; }
  function money(code, v){
    try { return new Intl.NumberFormat('en', {style:'currency', currency:code, currencyDisplay: code === 'RUB' ? 'narrowSymbol' : 'symbol'}).format(v); }
    catch(e){ return code + ' ' + Number(v).toFixed(2); }
  }
  function decimals(code){ try { return new Intl.NumberFormat('en', {style:'currency', currency:code}).resolvedOptions().maximumFractionDigits; } catch(e){ return 2; } }
  function fee(code){
    var rate = RATES[code] || 1, d = decimals(code), amount = Math.round(FEE_USD * rate * Math.pow(10, d)) / Math.pow(10, d);
    return {usd: FEE_USD, currency: code, rate: rate, amount: amount, text: money(code, amount), usdText: money('USD', FEE_USD)};
  }

  /* ---------- live mode ---------- */
  function call(method, path, body){
    var opt = {method: method, credentials: 'same-origin', headers: {}};
    if (body !== undefined){ opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    return fetch(base + path, opt).then(function(r){
      return r.json().catch(function(){ return {}; }).then(function(j){
        if (!r.ok){ var e = err(j.code || 'ERROR', j.message || TX.err_generic || 'Something went wrong. Try again.'); e.email = j.email; throw e; }
        return j;
      });
    });
  }

  /* ---------- mock mode (browser only, for demos) ---------- */
  var mem = {};
  function get(k, d){ try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch(e){ return mem[k] !== undefined ? mem[k] : d; } }
  function set(k, v){ try { localStorage.setItem(k, JSON.stringify(v)); } catch(e){ mem[k] = v; } }
  function sget(k){ try { return sessionStorage.getItem(k); } catch(e){ return mem['s' + k] || null; } }
  function sset(k, v){ try { if (v === null) sessionStorage.removeItem(k); else sessionStorage.setItem(k, v); } catch(e){ mem['s' + k] = v; } }
  function hash(s){
    if (window.crypto && crypto.subtle && window.TextEncoder){
      return crypto.subtle.digest('SHA-256', new TextEncoder().encode('nexora:' + s)).then(function(b){
        return Array.prototype.map.call(new Uint8Array(b), function(x){ return ('0' + x.toString(16)).slice(-2); }).join('');
      });
    }
    return Promise.resolve('x' + btoa(unescape(encodeURIComponent(s))));
  }
  function norm(p){ return String(p || '').trim().toUpperCase(); }
  function safe(u){ return u ? {passport: u.passport, name: u.name, expiry: u.expiry, email: u.email} : null; }
  function issueOtp(email, purpose){
    var all = get('nexora-otps', {}), k = email + '|' + purpose, old = all[k];
    if (old && Date.now() - old.sent < RESEND_SECONDS * 1000) throw err('OTP_COOLDOWN', 'Wait a few seconds before asking for another code.');
    var code = String(Math.floor(100000 + Math.random() * 900000));
    all[k] = {code: code, exp: Date.now() + OTP_MINUTES * 60000, tries: 0, sent: Date.now()};
    set('nexora-otps', all);
    API.demoCode = code;   /* mock only: shown on screen because no email is sent */
  }
  function checkOtp(email, purpose, code){
    var all = get('nexora-otps', {}), k = email + '|' + purpose, o = all[k];
    if (!o) throw err('OTP_EXPIRED', 'This code has expired. Ask for a new one.');
    if (Date.now() > o.exp){ delete all[k]; set('nexora-otps', all); throw err('OTP_EXPIRED', 'This code has expired. Ask for a new one.'); }
    if (o.tries >= OTP_TRIES) throw err('OTP_LOCKED', 'Too many wrong attempts. Ask for a new code.');
    if (String(code).trim() !== o.code){
      o.tries++; set('nexora-otps', all);
      throw err('OTP_INVALID', 'That code is not correct. ' + Math.max(0, OTP_TRIES - o.tries) + ' attempt(s) left.');
    }
    delete all[k]; set('nexora-otps', all);
  }
  var mock = {
    register: function(d){
      var users = get('nexora-users', {}), pp = norm(d.passport), email = String(d.email).trim().toLowerCase();
      if (users[pp] && users[pp].verified) throw err('PASSPORT_EXISTS', 'An account with this passport number already exists. Log in instead.');
      for (var k in users) if (users[k].email === email && users[k].verified && k !== pp) throw err('EMAIL_EXISTS', 'This email is already used by another account.');
      return hash(d.password).then(function(h){
        users[pp] = {passport: pp, name: d.name.trim(), expiry: d.expiry, email: email, pass: h, verified: false};
        set('nexora-users', users); issueOtp(email, 'verify'); return {email: email};
      });
    },
    verifyEmail: function(d){
      var users = get('nexora-users', {}), email = String(d.email).toLowerCase(); checkOtp(email, 'verify', d.otp);
      for (var k in users) if (users[k].email === email){ users[k].verified = true; set('nexora-users', users); sset('nexora-session', k); return {user: safe(users[k])}; }
      throw err('NOT_FOUND', 'Account not found.');
    },
    resendOtp: function(d){ issueOtp(String(d.email).toLowerCase(), d.purpose || 'verify'); return {ok: true}; },
    login: function(d){
      var users = get('nexora-users', {}), u = users[norm(d.passport)];
      if (!u) throw err('BAD_LOGIN', 'Passport number or password is incorrect.');
      return hash(d.password).then(function(h){
        if (h !== u.pass) throw err('BAD_LOGIN', 'Passport number or password is incorrect.');
        if (!u.verified){ try { issueOtp(u.email, 'verify'); } catch(e){} var e = err('UNVERIFIED', 'Verify your email to continue.'); e.email = u.email; throw e; }
        sset('nexora-session', u.passport); return {user: safe(u)};
      });
    },
    me: function(){ var u = get('nexora-users', {})[sget('nexora-session')]; return {user: u && u.verified ? safe(u) : null}; },
    logout: function(){ sset('nexora-session', null); return {ok: true}; },
    forgot: function(d){
      var email = String(d.email).trim().toLowerCase(), users = get('nexora-users', {}), found = false;
      API.demoCode = null;
      for (var k in users) if (users[k].email === email && users[k].verified) found = true;
      if (found) issueOtp(email, 'reset');
      return {ok: true};   /* same answer whether or not the email exists */
    },
    resetPassword: function(d){
      var email = String(d.email).trim().toLowerCase(), users = get('nexora-users', {}); checkOtp(email, 'reset', d.otp);
      return hash(d.password).then(function(h){
        for (var k in users) if (users[k].email === email) users[k].pass = h;
        set('nexora-users', users); return {ok: true};
      });
    },
    submitApplication: function(d){ var a = get('nexora-apps', {}); a[sget('nexora-session')] = d; set('nexora-apps', a); return {ok: true}; },
    uploadDocument: function(){ return {ok: true}; },
    createCheckout: function(d){
      return new Promise(function(res){
        setTimeout(function(){
          var f = fee(d.currency);
          res({paid: true, ref: 'NXR-' + Math.floor(100000 + Math.random() * 900000), amount: f.amount, currency: d.currency, method: d.method});
        }, 1300);
      });
    },
    paymentMethods: function(){ return {enabled: null}; },   /* null = everything is on in demo mode */
    listDocuments: function(){ return {docs: []}; },
    deleteDocument: function(){ return {ok: true}; },
    verifyPayment: function(){ return {paid: false}; }
  };

  function run(name, args, livePath){
    if (live){
      if (livePath === null) return Promise.resolve({ok: true});
      var lp = livePath(args);
      return call(lp[0], lp[1], lp[2]);
    }
    try { return Promise.resolve(mock[name](args)); } catch(e){ return Promise.reject(e); }
  }

  /* ---------- payment methods (what the screen can offer) ---------- */
  var CARDS = [
    {id:'visa', name:'Visa', sub:TX.card_any || 'Credit or debit'},
    {id:'mastercard', name:'Mastercard', sub:TX.card_any || 'Credit or debit'},
    {id:'credit', name:TX.credit_card || 'Credit Card', sub:TX.card_brand || 'Any major brand'},
    {id:'debit', name:TX.debit_card || 'Debit Card', sub:TX.card_brand || 'Any major brand'},
    {id:'wise', name:'Wise Card', sub:TX.card_wise || 'Multi-currency debit card'}
  ];
  /* Local wallets. cur = the only currency the wallet can pay in (omit to use the country's currency). */
  var WALLETS = {
    bkash:{name:'bKash',cur:'BDT'}, nagad:{name:'Nagad',cur:'BDT'}, rocket:{name:'Rocket',cur:'BDT'},
    upi:{name:'UPI',cur:'INR'}, paytm:{name:'Paytm',cur:'INR'}, phonepe:{name:'PhonePe',cur:'INR'},
    jazzcash:{name:'JazzCash',cur:'PKR'}, easypaisa:{name:'Easypaisa',cur:'PKR'},
    esewa:{name:'eSewa',cur:'NPR'}, khalti:{name:'Khalti',cur:'NPR'},
    alipay:{name:'Alipay',cur:'CNY'}, wechat:{name:'WeChat Pay',cur:'CNY'},
    paypay:{name:'PayPay',cur:'JPY'}, kakaopay:{name:'KakaoPay',cur:'KRW'}, naverpay:{name:'Naver Pay',cur:'KRW'},
    tng:{name:"Touch 'n Go eWallet",cur:'MYR'}, grabpay:{name:'GrabPay'}, paynow:{name:'PayNow',cur:'SGD'},
    gopay:{name:'GoPay',cur:'IDR'}, ovo:{name:'OVO',cur:'IDR'}, dana:{name:'DANA',cur:'IDR'},
    gcash:{name:'GCash',cur:'PHP'}, maya:{name:'Maya',cur:'PHP'},
    promptpay:{name:'PromptPay',cur:'THB'}, truemoney:{name:'TrueMoney',cur:'THB'},
    momo:{name:'MoMo',cur:'VND'}, zalopay:{name:'ZaloPay',cur:'VND'},
    stcpay:{name:'STC Pay',cur:'SAR'}, ideal:{name:'iDEAL',cur:'EUR'}, twint:{name:'TWINT',cur:'CHF'}
  };
  var COUNTRIES = [
    {code:'BD',name:'Bangladesh',cur:'BDT',wallets:['bkash','nagad','rocket']},
    {code:'IN',name:'India',cur:'INR',wallets:['upi','paytm','phonepe']},
    {code:'PK',name:'Pakistan',cur:'PKR',wallets:['jazzcash','easypaisa']},
    {code:'NP',name:'Nepal',cur:'NPR',wallets:['esewa','khalti']},
    {code:'LK',name:'Sri Lanka',cur:'LKR',wallets:[]},
    {code:'CN',name:'China',cur:'CNY',wallets:['alipay','wechat']},
    {code:'JP',name:'Japan',cur:'JPY',wallets:['paypay']},
    {code:'KR',name:'South Korea',cur:'KRW',wallets:['kakaopay','naverpay']},
    {code:'MY',name:'Malaysia',cur:'MYR',wallets:['tng','grabpay']},
    {code:'SG',name:'Singapore',cur:'SGD',wallets:['grabpay','paynow']},
    {code:'ID',name:'Indonesia',cur:'IDR',wallets:['gopay','ovo','dana']},
    {code:'PH',name:'Philippines',cur:'PHP',wallets:['gcash','maya']},
    {code:'TH',name:'Thailand',cur:'THB',wallets:['promptpay','truemoney']},
    {code:'VN',name:'Vietnam',cur:'VND',wallets:['momo','zalopay']},
    {code:'SA',name:'Saudi Arabia',cur:'SAR',wallets:['stcpay']},
    {code:'AE',name:'United Arab Emirates',cur:'AED',wallets:[]},
    {code:'GB',name:'United Kingdom',cur:'GBP',wallets:[]},
    {code:'DE',name:'Germany',cur:'EUR',wallets:[]},
    {code:'NL',name:'Netherlands',cur:'EUR',wallets:['ideal']},
    {code:'CH',name:'Switzerland',cur:'CHF',wallets:['twint']},
    {code:'US',name:'United States',cur:'USD',wallets:[]},
    {code:'CA',name:'Canada',cur:'CAD',wallets:[]},
    {code:'AU',name:'Australia',cur:'AUD',wallets:[]},
    {code:'RU',name:'Russia',cur:'RUB',wallets:[]},
    {code:'XX',name:'Other country',cur:'USD',wallets:[]}
  ];
  function methodName(id){
    for (var i = 0; i < CARDS.length; i++) if (CARDS[i].id === id) return CARDS[i].name;
    return WALLETS[id] ? WALLETS[id].name : 'Card';
  }

  /* ---------- live exchange rates ---------- */
  function mergeRates(src){ Object.keys(RATES).forEach(function(c){ if (c !== 'USD' && typeof src[c] === 'number' && src[c] > 0) RATES[c] = src[c]; }); }
  function loadRates(){
    var p;
    if (live){
      p = call('GET', '/rates').then(function(j){ mergeRates(j.rates || {}); ratesInfo = {live: j.source === 'live', updated: j.updated}; });
    } else {   /* demo mode: try a free public rate feed; if it cannot be reached the sample rates stay */
      var c = new AbortController(), t = setTimeout(function(){ c.abort(); }, 2500);
      p = fetch('https://open.er-api.com/v6/latest/USD', {signal: c.signal}).then(function(r){ clearTimeout(t); return r.json(); }).then(function(j){
        if (j && j.rates){ mergeRates(j.rates); ratesInfo = {live: true, updated: j.time_last_update_utc ? new Date(j.time_last_update_utc).toISOString() : null}; }
      });
    }
    API.ratesReady = p.catch(function(){});
    return API.ratesReady;
  }

  var API = {
    ratesReady: Promise.resolve(), loadRates: loadRates, ratesInfo: function(){ return ratesInfo; },
    CARDS: CARDS, WALLETS: WALLETS, COUNTRIES: COUNTRIES, methodName: methodName,
    FEE_USD: FEE_USD, RATES: RATES, NAMES: NAMES, OTP_MINUTES: OTP_MINUTES, RESEND_SECONDS: RESEND_SECONDS,
    demoCode: null, fee: fee, money: money,
    isLive: function(){ return live; },
    init: function(){
      /* On the website (NEXORA_API_BASE is set in index.html) the server is always used: never fall back to the
         browser-only demo, which would fake a payment if the server had a problem. */
      if (window.NEXORA_API_BASE){ live = true; return Promise.resolve(true); }
      if (!/^https?:$/.test(location.protocol)) return Promise.resolve(false);
      var c = new AbortController(), t = setTimeout(function(){ c.abort(); }, 1500);
      return fetch(base + '/health', {signal: c.signal}).then(function(r){ clearTimeout(t); live = r.ok; return live; }).catch(function(){ live = false; return false; });
    },
    register: function(d){ return run('register', d, function(x){ return ['POST', '/auth/register', x]; }); },
    verifyEmail: function(d){ return run('verifyEmail', d, function(x){ return ['POST', '/auth/verify-email', x]; }); },
    resendOtp: function(d){ return run('resendOtp', d, function(x){ return ['POST', '/auth/resend-otp', x]; }); },
    login: function(d){ return run('login', d, function(x){ return ['POST', '/auth/login', x]; }); },
    me: function(){ return run('me', null, function(){ return ['GET', '/auth/me']; }).catch(function(){ return {user: null}; }); },
    logout: function(){ return run('logout', null, function(){ return ['POST', '/auth/logout', {}]; }); },
    forgot: function(d){ return run('forgot', d, function(x){ return ['POST', '/auth/forgot-password', x]; }); },
    resetPassword: function(d){ return run('resetPassword', d, function(x){ return ['POST', '/auth/reset-password', x]; }); },
    submitApplication: function(d){ return run('submitApplication', d, function(x){ return ['POST', '/application', x]; }); },
    uploadDocument: function(id, file){
      if (!live) return Promise.resolve({ok: true});
      return fetch(base + '/documents/' + encodeURIComponent(id), {method: 'POST', credentials: 'same-origin',   /* POST: many shared hosts block PUT */
        headers: {'Content-Type': file.type || 'application/octet-stream', 'X-Filename': encodeURIComponent(file.name)}, body: file})
        .then(function(r){ return r.json().catch(function(){ return {}; }).then(function(j){ if (!r.ok) throw err(j.code || 'UPLOAD', j.message || TX.err_upload || 'Upload failed. Try again.'); return j; }); });
    },
    paymentMethods: function(){ return run('paymentMethods', null, function(){ return ['GET', '/payments/methods']; }); },
    listDocuments: function(){ return run('listDocuments', null, function(){ return ['GET', '/documents']; }); },
    deleteDocument: function(id){ return run('deleteDocument', id, function(i){ return ['POST', '/documents/' + encodeURIComponent(i) + '/delete', {}]; }); },
    documentUrl: function(id){ return base + '/documents/' + encodeURIComponent(id); },
    createCheckout: function(d){ return run('createCheckout', d, function(x){ return ['POST', '/payments/checkout', x]; }); },
    verifyPayment: function(sessionId){ return run('verifyPayment', sessionId, function(s){ return ['GET', '/payments/verify?session_id=' + encodeURIComponent(s)]; }); }
  };
  window.API = API;
})();
