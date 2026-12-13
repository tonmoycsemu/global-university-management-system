/* Nexora online entrance exam: page logic (face registration, booking calendar, exam, result). */
(function () {
  var API = 'exam-api.php?r=';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var main = $('#main');
  var S = null;               /* state from /state */
  var timers = [];            /* intervals to clear when the view changes */

  /* ---------------------------------------------------------------- helpers */
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
  function call(path, body) {
    var o = {method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', headers: {}};
    if (body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(API + path, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 401) { location.href = 'index.php'; throw new Error('login'); }
        if (!r.ok) { var e = new Error(j.message || 'Something went wrong. Please try again.'); e.data = j; e.status = r.status; throw e; }
        return j;
      });
    });
  }
  var toastT;
  function toast(msg, bad) {
    var t = $('#toast'); t.textContent = msg; t.className = 'on' + (bad ? ' bad' : '');
    clearTimeout(toastT); toastT = setTimeout(function () { t.className = ''; }, 4200);
  }
  function clearTimers() { timers.forEach(clearInterval); timers = []; }
  function local(iso, withDate) {
    var d = new Date(iso);
    var o = withDate ? {weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit'} : {hour: 'numeric', minute: '2-digit'};
    try { return d.toLocaleString(undefined, o); } catch (e) { return d.toString(); }
  }
  function myZone() { try { return Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { return 'your time'; } }
  function confirmBox(title, html, okLabel, danger) {
    return new Promise(function (res) {
      var m = document.createElement('div'); m.className = 'modal';
      m.innerHTML = '<div class="box" role="dialog" aria-modal="true"><h3>' + esc(title) + '</h3><div>' + html + '</div><div class="row"><button class="btn" data-no>Cancel</button><button class="btn ' + (danger ? 'danger' : 'primary') + '" data-yes>' + esc(okLabel) + '</button></div></div>';
      document.body.appendChild(m);
      $('[data-yes]', m).focus();
      m.addEventListener('click', function (e) {
        if (e.target.hasAttribute('data-yes')) { m.remove(); res(true); }
        else if (e.target.hasAttribute('data-no') || e.target === m) { m.remove(); res(false); }
      });
    });
  }
  function busy(btn, on, label) {
    if (!btn) return;
    btn.disabled = on;
    if (on) { btn.dataset.l = btn.innerHTML; btn.innerHTML = '<span class="spin"></span> ' + esc(label || 'Please wait'); }
    else if (btn.dataset.l) btn.innerHTML = btn.dataset.l;
  }

  /* ---------------------------------------------------------------- sidebar */
  function renderSide() {
    var r = S.rules, g = S.group;
    var li = [];
    if (g) li.push('Group: <b>' + esc(g.label) + '</b>');
    if (g) li.push(g.sections.map(function (s) { return esc(s.name) + ' (' + s.count + ')'; }).join(', '));
    li.push(r.total + ' marks, ' + r.duration + ' minutes, one attempt');
    li.push('Sections open one by one; you cannot go back');
    li.push(r.eligibleMin + '-' + r.total + ': eligible &middot; ' + r.waitingMin + '-' + (r.eligibleMin - 1) + ': waiting list &middot; below ' + r.waitingMin + ': not eligible');
    li.push('Max ' + r.capacity + ' students per slot');
    li.push('Change your slot until ' + r.cutoffHours + ' h before (max ' + r.maxReschedules + ' times)');
    li.push('After ' + r.maxViolations + ' warnings the exam is submitted automatically');
    $('#rules').innerHTML = li.map(function (x) { return '<li>' + x + '</li>'; }).join('');
    var order = ['enroll', 'book', 'lobby', 'result'], cur = S.stage === 'exam' ? 'lobby' : S.stage;
    var ci = order.indexOf(cur);
    $$('#steps li').forEach(function (el, i) {
      el.className = i < ci || (cur === 'result') && i <= ci ? 'done' : (i === ci ? 'current' : '');
      if (i === 0 && !S.face.required) el.hidden = true;
    });
  }

  /* ---------------------------------------------------------------- router */
  function load() {
    return call('/state').then(function (s) { S = s; show(); }).catch(function (e) { if (e.message !== 'login') main.innerHTML = '<div class="note err">' + esc(e.message) + '</div>'; });
  }
  function show() {
    clearTimers();
    if (S.stage !== 'exam' && S.stage !== 'enroll' && S.stage !== 'lobby') NxFace.stopCamera();
    renderSide();
    document.body.classList.remove('in-exam');
    ({apply: viewInfo, pay: viewInfo, not_needed: viewInfo, enroll: viewEnroll, book: viewBook, lobby: viewLobby, exam: viewResume, result: viewResult}[S.stage] || viewInfo)();
  }

  /* ---------------------------------------------------------------- info */
  function viewInfo() {
    var t = S.stage === 'not_needed' ? 'No entrance exam needed' : (S.stage === 'pay' ? 'Payment needed first' : 'Application needed first');
    main.innerHTML = '<div class="head"><h2>' + esc(t) + '</h2><p>' + esc(S.message || '') + '</p></div>' +
      '<a class="btn primary" href="index.php">Go to the application portal</a>';
  }

  /* ---------------------------------------------------------------- face registration */
  function cameraBox(id) {
    return '<div class="cam" id="' + id + '"><video autoplay muted playsinline></video><div class="oval" hidden></div><div class="ph">Camera is off</div><div class="say" hidden></div></div>';
  }
  function chalList(steps, idx) {
    var names = {left: 'Turn left', right: 'Turn right', mouth: 'Open mouth', center: 'Look straight'};
    return steps.map(function (s, i) { return '<li class="' + (i < idx ? 'ok' : (i === idx ? 'now' : '')) + '">' + (i < idx ? '&#10003; ' : '') + names[s] + '</li>'; }).join('');
  }
  /* camera + liveness; resolves {descriptor, photo} */
  function runLiveness(box, list, btn) {
    var video = $('video', box), say = $('.say', box);
    $('.ph', box).hidden = false; $('.ph', box).textContent = 'Loading face check (first time can take ~20 seconds)...';
    return NxFace.load().then(function () {
      $('.ph', box).textContent = 'Starting camera...';
      return NxFace.startCamera(video);
    }).then(function () {
      $('.ph', box).hidden = true; $('.oval', box).hidden = false; say.hidden = false;
      return NxFace.liveness(video, function (i, steps, msg) { say.textContent = msg; list.innerHTML = chalList(steps, i); });
    });
  }

  function viewEnroll() {
    main.innerHTML = '<div class="head"><h2>Step 1: Register your face</h2><p>We take one photo now. On the exam day the camera checks that the same person is taking the exam.</p></div>' +
      cameraBox('camE') + '<ul class="chal" id="chalE"></ul>' +
      '<label class="consent"><input type="checkbox" id="agree"><span>I agree that Nexora University stores my face photo and face data for exam identity checks. They are deleted after the admission process.</span></label>' +
      '<div class="row"><button class="btn primary big" id="goE" disabled>Start face registration</button></div>' +
      '<div class="note" style="margin-top:16px">Tips: sit in front of a window or lamp, remove sunglasses, cap or mask, keep your whole face inside the oval.</div><div id="errE"></div>';
    $('#agree').addEventListener('change', function () { $('#goE').disabled = !this.checked; });
    $('#goE').addEventListener('click', function () {
      var btn = this; busy(btn, true, 'Follow the steps on the camera'); $('#errE').innerHTML = '';
      runLiveness($('#camE'), $('#chalE'), btn).then(function (r) {
        return call('/face/enroll', {descriptor: r.descriptor, photo: r.photo, liveness: true});
      }).then(function (j) {
        NxFace.stopCamera(); toast('Face registered.'); S = j.state; show();
      }).catch(function (e) {
        busy(btn, false); $('#errE').innerHTML = '<div class="note err">' + esc(e.message) + '</div>';
      });
    });
  }

  /* ---------------------------------------------------------------- booking calendar */
  var calMonth = null, calDays = {}, selDay = null, rescheduling = false;
  function ym(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2); }

  function viewBook() {
    rescheduling = !!S.booking;
    main.innerHTML = '<div class="head"><h2>' + (rescheduling ? 'Choose a new date and time' : 'Step 2: Book your exam slot') + '</h2>' +
      '<p>Pick a day with free seats, then a time. Each slot has at most ' + S.rules.capacity + ' students. Times are ' + esc(S.tzLabel) + '; your own time (' + esc(myZone()) + ') is shown too.</p></div>' +
      (rescheduling ? '<div class="note warn">Current booking: <b>' + esc(S.booking.label) + '</b>. Reschedules left: ' + S.booking.reschedulesLeft + '. <button class="btn" id="backLobby" style="margin-left:8px">Keep current booking</button></div>' : '') +
      '<div class="cal-head"><h3 id="calTitle"></h3><button class="btn" id="prevM" aria-label="Previous month">&larr;</button><button class="btn" id="nextM" aria-label="Next month">&rarr;</button></div>' +
      '<div class="cal" id="cal"></div><div class="slots" id="slots"></div>';
    if (rescheduling) $('#backLobby').addEventListener('click', function () { S.stage = 'lobby'; show(); });
    $('#prevM').addEventListener('click', function () { var d = new Date(calMonth + '-01T12:00:00'); d.setMonth(d.getMonth() - 1); loadMonth(ym(d)); });
    $('#nextM').addEventListener('click', function () { var d = new Date(calMonth + '-01T12:00:00'); d.setMonth(d.getMonth() + 1); loadMonth(ym(d)); });
    loadMonth(calMonth || ym(new Date()), true);
  }

  function loadMonth(m, jump) {
    calMonth = m; selDay = null;
    $('#cal').innerHTML = '<span class="muted"><span class="spin"></span> Loading...</span>'; $('#slots').innerHTML = '';
    call('/slots&month=' + m).then(function (j) {
      var any = Object.keys(j.days).some(function (d) { return j.days[d].some(function (s) { return s.bookable; }); });
      if (jump && !any && j.nextFree && j.nextFree !== m) return loadMonth(j.nextFree, false);
      calDays = j.days; drawCal();
      if (!Object.keys(j.days).length) $('#slots').innerHTML = '<div class="note">No exam slots in this month' + (j.nextFree ? '. The next free slot is in <a href="#" id="jump">' + esc(new Date(j.nextFree + '-01T12:00:00').toLocaleString(undefined, {month: 'long', year: 'numeric'})) + '</a>.' : ' yet. Please check again later.') + '</div>';
      var jl = $('#jump'); if (jl) jl.addEventListener('click', function (e) { e.preventDefault(); loadMonth(j.nextFree); });
    }).catch(function (e) { $('#cal').innerHTML = '<div class="note err">' + esc(e.message) + '</div>'; });
  }

  function drawCal() {
    var first = new Date(calMonth + '-01T12:00:00');
    $('#calTitle').textContent = first.toLocaleString(undefined, {month: 'long', year: 'numeric'});
    var html = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map(function (d) { return '<div class="wd">' + d + '</div>'; }).join('');
    for (var i = 0; i < first.getDay(); i++) html += '<div class="day empty"></div>';
    var dim = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    for (var d = 1; d <= dim; d++) {
      var key = calMonth + '-' + ('0' + d).slice(-2), list = calDays[key] || [];
      var free = list.filter(function (s) { return s.bookable; }).reduce(function (a, s) { return a + s.left; }, 0);
      var mine = list.some(function (s) { return s.mine; });
      var cls = 'day' + (list.length ? ' has' + (free ? '' : ' full') : ' off') + (key === selDay ? ' sel' : '') + (mine ? ' mine' : '');
      var sub = list.length ? (mine ? 'Your exam' : (free ? free + ' seats' : 'Full')) : '';
      html += list.length
        ? '<button type="button" class="' + cls + '" data-day="' + key + '"><span class="n">' + d + '</span><span class="s">' + sub + '</span></button>'
        : '<div class="' + cls + '"><span class="n">' + d + '</span></div>';
    }
    $('#cal').innerHTML = html;
    $$('#cal [data-day]').forEach(function (b) { b.addEventListener('click', function () { selDay = b.dataset.day; drawCal(); drawSlots(); }); });
  }

  function drawSlots() {
    var list = calDays[selDay] || [];
    var nice = new Date(selDay + 'T12:00:00').toLocaleDateString(undefined, {weekday: 'long', day: 'numeric', month: 'long'});
    var html = '<h3>' + esc(nice) + '</h3>';
    list.forEach(function (s) {
      var taken = s.capacity - s.left, pct = Math.round(taken / s.capacity * 100);
      var state = s.mine ? 'mine' : (!s.bookable ? 'full' : '');
      var btn = s.mine ? '<span class="badge eligible">Your slot</span>'
        : (s.bookable ? '<button class="btn primary" data-slot="' + s.id + '">' + (rescheduling ? 'Move here' : 'Book') + '</button>'
          : '<button class="btn" disabled>' + (s.left ? 'Closed' : 'Full') + '</button>');
      html += '<div class="slot ' + state + '"><div><b>' + esc(s.time) + '</b> <span class="local">&middot; ' + esc(local(s.start, true)) + ' your time</span><br><span class="muted">' +
        (s.left ? s.left + ' of ' + s.capacity + ' seats free' : 'No seats left - choose another time or date') + '</span></div>' + btn +
        '<div class="seat"><i style="width:' + pct + '%"></i></div></div>';
    });
    $('#slots').innerHTML = html;
    $$('#slots [data-slot]').forEach(function (b) {
      b.addEventListener('click', function () {
        var s = list.filter(function (x) { return String(x.id) === b.dataset.slot; })[0];
        var when = new Date(s.start).toLocaleString(undefined, {weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit'});
        confirmBox(rescheduling ? 'Move your exam?' : 'Book this slot?', '<p><b>' + esc(nice) + ', ' + esc(s.time) + '</b> (' + esc(S.tzLabel) + ')<br><span class="muted">Your time: ' + esc(when) + '</span></p>' +
          (rescheduling ? '<p class="muted">This uses 1 of your ' + S.booking.reschedulesLeft + ' remaining reschedules.</p>' : '') +
          '<p class="muted">A confirmation with the video link is sent to ' + esc(S.user.email) + '.</p>', rescheduling ? 'Move exam' : 'Book slot')
          .then(function (ok) {
            if (!ok) return;
            busy(b, true, 'Booking');
            call('/book', {slotId: s.id}).then(function (j) {
              toast(j.rescheduled ? 'Exam moved. Email sent.' : 'Slot booked. Email sent.'); S = j.state; show();
            }).catch(function (e) {
              busy(b, false); toast(e.message, true);
              if (e.data && e.data.full) loadMonth(calMonth);   /* someone took the last seat: refresh the seats */
            });
          });
      });
    });
  }

  /* ---------------------------------------------------------------- exam day lobby */
  function viewLobby() {
    var b = S.booking;
    main.innerHTML = '<div class="head"><h2>Step 3: Exam day</h2><p>Your seat is booked.</p></div>' +
      '<div class="big-date">' + esc(b.label) + '</div><div class="muted">Your time: ' + esc(local(b.start, true)) + ' (' + esc(myZone()) + ')</div>' +
      '<div class="count" id="count"></div>' +
      '<dl class="kv"><dt>Program</dt><dd>' + esc(S.application.program) + '</dd><dt>Live invigilation</dt><dd><a href="' + esc(b.meet) + '" target="_blank" rel="noopener">' + esc(b.meet) + '</a></dd>' +
      '<dt>Reschedules left</dt><dd>' + b.reschedulesLeft + '</dd></dl>' +
      (S.demoMode ? '<div class="note warn"><b>Demo mode is on:</b> the exam can be started now without waiting for the slot time (turn off in includes/exam/config.php).</div>' : '') +
      '<div class="row" style="margin-top:8px"><button class="btn primary big" id="startBtn">' + (S.face.required ? 'Verify face and start exam' : 'Start exam') + '</button>' +
      '<a class="btn" href="' + esc(b.meet) + '" target="_blank" rel="noopener">Open video link</a>' +
      '<button class="btn" id="resBtn"' + (b.canChange ? '' : ' disabled title="' + esc(b.changeBlock) + '"') + '>Reschedule</button>' +
      '<button class="btn danger" id="cancelBtn"' + (b.canChange ? '' : ' disabled') + '>Cancel booking</button></div>' +
      (b.canChange ? '' : '<p class="muted" style="margin-top:8px">' + esc(b.changeBlock) + '</p>') +
      '<div id="verify" hidden style="margin-top:20px"><h3 style="font-size:17px;margin-bottom:6px">Face verification</h3>' + cameraBox('camV') + '<ul class="chal" id="chalV"></ul><div id="errV"></div></div>';

    var startBtn = $('#startBtn');
    function tick() {
      var now = Date.now(), opens = new Date(b.opensAt).getTime(), closes = new Date(b.closesAt).getTime();
      var open = S.demoMode || (now >= opens && now <= closes);
      startBtn.disabled = !open;
      var c = $('#count');
      if (now < opens) {
        var s = Math.floor((opens - now) / 1000), d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
        c.innerHTML = [[d, 'days'], [h, 'hours'], [m, 'min'], [x, 'sec']].map(function (p) { return '<div><b>' + p[0] + '</b><small>' + p[1] + '</small></div>'; }).join('');
      } else if (now <= closes) {
        c.innerHTML = '<div class="note ok" style="margin:0">The exam is open now. Start before ' + esc(local(b.closesAt)) + '.</div>';
      } else {
        c.innerHTML = '<div class="note err" style="margin:0">The start time has passed. Please contact the admission office.</div>';
      }
    }
    tick(); timers.push(setInterval(tick, 1000));

    $('#resBtn').addEventListener('click', function () { S.stage = 'book'; show(); });
    $('#cancelBtn').addEventListener('click', function () {
      confirmBox('Cancel your booking?', '<p>Your seat will be given to another student. You can book again later if seats are free.</p>', 'Cancel booking', true).then(function (ok) {
        if (!ok) return;
        call('/cancel', {}).then(function (j) { toast('Booking cancelled.'); S = j.state; show(); }).catch(function (e) { toast(e.message, true); });
      });
    });
    startBtn.addEventListener('click', function () {
      confirmBox('Start the exam now?', '<ul style="padding-left:18px;margin:0"><li>' + S.rules.duration + ' minutes for all sections; the timer does not stop.</li><li>Sections open one by one. You cannot go back.</li>' +
        '<li>The exam runs in full screen. Leaving the tab or full screen gives a warning; after ' + S.rules.maxViolations + ' warnings it is submitted.</li><li>The camera stays on and checks your face during the exam.</li></ul>', 'I am ready').then(function (ok) {
        if (!ok) return;
        /* full screen needs this click, so ask for it now */
        try { document.documentElement.requestFullscreen && document.documentElement.requestFullscreen().catch(function () {}); } catch (e) {}
        if (!S.face.required) return startExam(startBtn);
        $('#verify').hidden = false; busy(startBtn, true, 'Verifying your face');
        $('#errV').innerHTML = '';
        runLiveness($('#camV'), $('#chalV'), startBtn).then(function (r) {
          return call('/face/verify', {descriptor: r.descriptor, photo: r.photo, liveness: true});
        }).then(function () {
          toast('Face verified.'); startExam(startBtn);
        }).catch(function (e) {
          busy(startBtn, false);
          $('#errV').innerHTML = '<div class="note err">' + esc(e.message) + '</div>';
        });
      });
    });
  }

  function startExam(btn) {
    busy(btn, true, 'Opening the exam');
    call('/exam/start', {}).then(function (j) { S.stage = 'exam'; enterExam(j.section); })
      .catch(function (e) { busy(btn, false); toast(e.message, true); if (e.data && e.data.finished) load(); });
  }

  /* reload during the exam: one click to go back to full screen, then continue */
  function viewResume() {
    main.innerHTML = '<div class="head"><h2>Your exam is in progress</h2><p>The timer kept running while this page was closed.</p></div>' +
      '<button class="btn primary big" id="resume">Continue exam</button>';
    $('#resume').addEventListener('click', function () {
      try { document.documentElement.requestFullscreen && document.documentElement.requestFullscreen().catch(function () {}); } catch (e) {}
      var b = this; busy(b, true, 'Loading');
      call('/exam/section').then(function (j) { enterExam(j.section); }).catch(function (e) { busy(b, false); toast(e.message, true); if (e.data && e.data.finished) load(); });
    });
  }

  /* ---------------------------------------------------------------- the exam */
  var X = null;   /* {sec, answers, deadline, saveT, finishing} */
  function enterExam(sec) {
    clearTimers();
    document.body.classList.add('in-exam');
    X = {sec: sec, answers: {}, deadline: Date.now() + sec.secondsLeft * 1000, finishing: false};
    proctorStart();
    drawSection();
    timers.push(setInterval(clock, 500));
  }

  function drawSection() {
    var sec = X.sec;
    X.answers = {};
    sec.questions.forEach(function (q) { if (q.chosen) X.answers[q.id] = q.chosen; });
    var pills = sec.sections.map(function (s, i) { return '<span class="pill ' + s.state + '">' + (i + 1) + '. ' + esc(s.name) + '</span>'; }).join('');
    var html = '<div class="exbar"><div class="pills">' + pills + '</div><span class="warns" id="warns"></span><span class="timer" id="timer">--:--</span></div>' +
      '<div class="head"><h2>Section ' + (sec.index + 1) + ' of ' + sec.total + ': ' + esc(sec.name) + '</h2><p>' + sec.questions.length + ' questions, 1 mark each. Answers are saved as you click.</p></div>';
    var lastPassage = null;
    sec.questions.forEach(function (q) {
      if (q.passage && q.passage !== lastPassage) html += '<div class="passage"><b>Read the passage and answer the questions below.</b>' + esc(q.passage) + '</div>';
      lastPassage = q.passage;
      html += '<div class="q" data-q="' + q.id + '"><p><span>' + q.no + '.</span>' + esc(q.text) + '</p><div class="opts">' +
        ['a', 'b', 'c', 'd'].map(function (k) {
          var on = X.answers[q.id] === k;
          return '<label class="' + (on ? 'on' : '') + '"><input type="radio" name="q' + q.id + '" value="' + k + '"' + (on ? ' checked' : '') + '><span><b>' + k.toUpperCase() + '.</b> ' + esc(q.options[k]) + '</span></label>';
        }).join('') + '</div></div>';
    });
    var last = sec.index === sec.total - 1;
    html += '<div class="exfoot"><span class="muted" id="answered"></span><button class="btn primary big" id="nextSec">' + (last ? 'Finish exam' : 'Submit section and continue') + '</button></div>';
    main.innerHTML = html;
    window.scrollTo(0, 0);
    $$('.q input', main).forEach(function (inp) {
      inp.addEventListener('change', function () {
        var q = inp.closest('.q');
        X.answers[q.dataset.q] = inp.value;
        $$('label', q).forEach(function (l) { l.classList.toggle('on', $('input', l).checked); });
        countAnswered(); autosave();
      });
    });
    $('#nextSec').addEventListener('click', submitSection);
    countAnswered(); showWarns(sec.violations, sec.maxViolations); clock();
  }
  function countAnswered() {
    var n = Object.keys(X.answers).length, t = X.sec.questions.length;
    $('#answered').textContent = n + ' of ' + t + ' answered' + (n < t ? ' - unanswered questions get 0 marks' : '');
  }
  function showWarns(v, max) {
    var w = $('#warns'); if (!w) return;
    w.textContent = 'Warnings: ' + v + ' / ' + max; w.className = 'warns' + (v ? ' bad' : '');
  }
  function autosave() {
    clearTimeout(X.saveT);
    X.saveT = setTimeout(function () { call('/exam/answer', {answers: X.answers}).catch(handleExamErr); }, 700);
  }
  function clock() {
    if (!X) return;
    var left = Math.max(0, Math.round((X.deadline - Date.now()) / 1000));
    var t = $('#timer'); if (t) { t.textContent = Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2); t.classList.toggle('low', left <= 300); }
    if (left === 300 && !X.warned5) { X.warned5 = true; toast('5 minutes left.'); }
    if (left <= 0 && !X.finishing) finish(true);
  }
  function submitSection() {
    var sec = X.sec, last = sec.index === sec.total - 1, n = Object.keys(X.answers).length, t = sec.questions.length;
    confirmBox(last ? 'Finish the exam?' : 'Submit this section?', '<p>' + n + ' of ' + t + ' questions answered.</p><p><b>You cannot come back to ' + esc(sec.name) + ' after this.</b></p>', last ? 'Finish exam' : 'Submit section').then(function (ok) {
      if (!ok) return;
      var b = $('#nextSec'); busy(b, true, 'Saving');
      clearTimeout(X.saveT);
      call('/exam/next', {index: sec.index, answers: X.answers}).then(function (j) {
        if (j.finished) return done(j.state);
        X.sec = j.section; drawSection();
      }).catch(function (e) { busy(b, false); handleExamErr(e); });
    });
  }
  function finish(auto) {
    if (X.finishing) return; X.finishing = true;
    clearTimeout(X.saveT);
    if (auto) toast('Time is over. Submitting your answers...');
    call('/exam/finish', {answers: X.answers, auto: !!auto}).then(function (j) { done(j.state); })
      .catch(function () { setTimeout(function () { X.finishing = false; finish(auto); }, 3000); });   /* retry on a network problem */
  }
  function handleExamErr(e) {
    if (e && e.data && e.data.finished) { load(); return; }
    toast((e && e.message) || 'Network problem - retrying.', true);
  }
  function done(state) {
    proctorStop();
    X = null; clearTimers();
    try { document.fullscreenElement && document.exitFullscreen(); } catch (e) {}
    S = state; show();
  }

  /* ---------------------------------------------------------------- proctoring */
  var P = null;
  function proctorStart() {
    if (P) return;
    P = {lastHide: 0, block: null};
    document.addEventListener('visibilitychange', onVis);
    document.addEventListener('fullscreenchange', onFs);
    ['copy', 'cut', 'paste', 'contextmenu'].forEach(function (ev) { document.addEventListener(ev, stop, true); });
    if (S.face.required) {
      var pip = document.createElement('div'); pip.className = 'pip'; pip.innerHTML = '<video autoplay muted playsinline></video><span>Camera on</span>';
      document.body.appendChild(pip); P.pip = pip;
      NxFace.load().then(function () { return NxFace.startCamera($('video', pip)); }).then(scheduleCheck)
        .catch(function (e) { $('span', pip).textContent = 'Camera off'; pip.classList.add('bad'); report('camera_off', e.message); });
    }
    if (document.fullscreenEnabled && !document.fullscreenElement) setTimeout(onFs, 800);
  }
  function proctorStop() {
    if (!P) return;
    document.removeEventListener('visibilitychange', onVis);
    document.removeEventListener('fullscreenchange', onFs);
    ['copy', 'cut', 'paste', 'contextmenu'].forEach(function (ev) { document.removeEventListener(ev, stop, true); });
    clearTimeout(P.checkT);
    if (P.pip) P.pip.remove();
    if (P.block) P.block.remove();
    NxFace.stopCamera();
    P = null;
  }
  function stop(e) { e.preventDefault(); }
  function report(type, detail) {
    if (!X) return;
    call('/exam/event', {type: type, detail: detail || ''}).then(afterViolation).catch(handleExamErr);
  }
  function afterViolation(j) {
    if (j.finished) { toast('The exam was submitted because of too many warnings.', true); return done(j.state); }
    if (X) { X.sec.violations = j.violations; showWarns(j.violations, X.sec.maxViolations); }
  }
  function onVis() {
    if (document.hidden && X && Date.now() - P.lastHide > 3000) {
      P.lastHide = Date.now();
      report('tab_hidden', 'left the exam tab');
      setTimeout(function () { toast('Warning: you left the exam tab. This was recorded.', true); }, 300);
    }
  }
  function onFs() {
    if (!P || !X || !document.fullscreenEnabled) return;
    if (document.fullscreenElement) { if (P.block) { P.block.remove(); P.block = null; } return; }
    if (P.block) return;
    if (P.fsSeen) report('fullscreen_exit', 'left full screen');
    P.fsSeen = true;
    var b = document.createElement('div'); b.className = 'blocker';
    b.innerHTML = '<div><h2>Full screen is required</h2><p>The exam continues only in full screen. Your timer is still running.' + (P.fsSeenOnce ? ' Leaving full screen again counts as a warning.' : '') + '</p><button class="btn primary big">Return to full screen</button></div>';
    $('button', b).addEventListener('click', function () { document.documentElement.requestFullscreen().catch(function () {}); });
    document.body.appendChild(b); P.block = b; P.fsSeenOnce = true;
  }
  function scheduleCheck() {
    if (!P) return;
    var min = S.face.checkMin, max = S.face.checkMax;
    P.checkT = setTimeout(function () {
      if (!P || !X) return;
      NxFace.check($('video', P.pip)).then(function (r) {
        var bad = r.faces !== 1;
        P.pip.classList.toggle('bad', bad);
        $('span', P.pip).textContent = r.faces === 0 ? 'No face!' : (r.faces > 1 ? 'More than 1 face!' : 'Camera on');
        return call('/exam/face-check', {faces: r.faces, descriptor: r.descriptor, photo: r.photo});
      }).then(function (j) {
        if (j.problem) {
          var msg = {no_face: 'Warning: no face in the camera.', multi_face: 'Warning: more than one person in the camera.', face_mismatch: 'Warning: the face does not match the registered face.'}[j.problem];
          toast(msg, true); P.pip.classList.add('bad');
        }
        afterViolation(j);
      }).catch(handleExamErr).then(scheduleCheck);
    }, (min + Math.random() * (max - min)) * 1000);
  }

  /* ---------------------------------------------------------------- result */
  function viewResult() {
    var r = S.result, total = S.rules.total, pct = Math.round(r.score / total * 100);
    var col = r.result === 'eligible' ? 'var(--ok)' : (r.result === 'waiting' ? 'var(--warn)' : 'var(--err)');
    var msg = {
      eligible: 'Congratulations! You are eligible to continue to study at Nexora University. The admission office will send your letter of acceptance after the final review.',
      waiting: 'You are on the waiting list. If a seat becomes free, the admission office will contact you by email.',
      not_eligible: 'Your score is below ' + S.rules.waitingMin + ' marks, so you are not eligible for this intake. You are welcome to apply again later.'
    }[r.result];
    var bars = r.sections.map(function (s) {
      return '<div><span>' + esc(s.name) + '</span><span class="b"><i style="width:' + Math.round(s.correct / s.of * 100) + '%"></i></span><b>' + s.correct + '/' + s.of + '</b></div>';
    }).join('');
    main.innerHTML = '<div class="head"><h2>Your result</h2><p>' + esc(S.application.program) + ' &middot; submitted ' + esc(local(r.submittedAt, true)) + (r.auto ? ' (submitted automatically)' : '') + '</p></div>' +
      '<div class="score"><div class="ring" style="--p:' + pct + ';--c:' + col + '"><div><span><b>' + r.score + '</b><br><span class="muted">of ' + total + '</span></span></div></div>' +
      '<div><span class="badge ' + r.result + '">' + esc(r.label) + '</span><p style="max-width:460px">' + esc(msg) + '</p></div></div>' +
      '<div class="bars">' + bars + '</div>' +
      (r.certificate ? '<div class="row"><a class="btn primary" href="' + API + '/document&kind=certificate" target="_blank" rel="noopener">View certificate (PDF)</a>' +
        '<a class="btn" href="' + API + '/document&kind=certificate&dl=1">Download</a>' +
        (r.acceptance ? '<a class="btn primary" href="' + API + '/document&kind=acceptance" target="_blank" rel="noopener">Letter of acceptance (PDF)</a>' : '') + '</div>' +
        '<p class="muted">Certificate no. <b>' + esc(r.certificate) + '</b>' + (r.emailed ? ' &middot; also sent to ' + esc(S.user.email) : '') +
        '. Anyone can check it at <a href="../verify.php?c=' + encodeURIComponent(r.certificate) + '" target="_blank" rel="noopener">the verification page</a>.</p>' : '');
  }

  load();
})();
