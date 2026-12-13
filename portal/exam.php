<?php
/* Online entrance exam page for bachelor applicants (same login as the portal). Data comes from exam-api.php. */
require __DIR__ . '/../admin/config.php';
require __DIR__ . '/../includes/exam/lib.php';

$u = exam_portal_user($conn);
if (!$u) {
    header('Location: index.php');
    exit;
}
$logo = exam_setting($conn, 'logo');
$logo = $logo !== '' ? '../' . $logo : '../assets/images/logo/logo-color.png';
$contact = exam_setting($conn, 'contact_email');
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Online Entrance Exam - Nexora University</title>
<link rel="shortcut icon" type="image/x-icon" href="../assets/images/fav.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap">
<style>
:root{
  --bg:#edf0f6; --surface:#fff; --surface-2:#f3f5fa; --line:#d3dae6;
  --fg:#18233a; --muted:#59667f; --accent:#2756d0; --accent-ink:#fff; --accent-soft:#e4ebfc;
  --ok:#1b8049; --ok-soft:#e3f4ea; --warn:#a86400; --warn-soft:#fff3dc; --err:#c0392b; --err-soft:#fdecea;
  --font-display:"Space Grotesk","Inter",system-ui,sans-serif; --font-body:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif;
}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--fg);font:14px/1.55 var(--font-body)}
h1,h2,h3{font-family:var(--font-display);margin:0;font-weight:600;letter-spacing:-.01em}
button,input,select{font:inherit;color:inherit}
a{color:var(--accent)}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.wrap{max-width:1360px;margin:0 auto;padding:0 max(16px,env(safe-area-inset-left,0px))}
[hidden]{display:none!important}

/* header */
.top{background:var(--surface);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;gap:20px;min-height:64px;flex-wrap:wrap;padding-block:8px}
.top img{height:70px}
.top h1{font-size:18px;margin-right:auto}
.who{display:flex;gap:12px;align-items:center;color:var(--muted)}
.who b{color:var(--fg)}

.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:9px 18px;border-radius:6px;border:1px solid var(--line);background:var(--surface);cursor:pointer;font-weight:600;text-decoration:none;color:var(--fg)}
.btn:hover{border-color:var(--accent)}
.btn.primary{background:var(--accent);color:var(--accent-ink);border-color:var(--accent)}
.btn.primary:hover{filter:brightness(1.08)}
.btn.danger{color:var(--err)}
.btn.big{padding:12px 24px;font-size:15px}
.btn[disabled]{opacity:.5;cursor:not-allowed}
.btn svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}

/* layout */
.layout{display:grid;grid-template-columns:250px minmax(0,1fr) 290px;gap:20px;align-items:start;padding-block:24px 40px}
.panel{background:var(--surface);border:1px solid var(--line);border-radius:8px}
.pad{padding:22px}
.steps{padding:18px 14px;position:sticky;top:16px}
.steps h2{font-size:16px;margin:0 8px 14px}
.steps ol{list-style:none;margin:0;padding:0}
.steps li{display:flex;gap:12px;align-items:center;padding:9px 10px;border-radius:6px;font-weight:500}
.steps li .dot{width:28px;height:28px;border-radius:50%;border:1px solid var(--muted);display:grid;place-items:center;font-size:13px;flex:none}
.steps li.current{background:var(--accent-soft);color:var(--accent)}
.steps li.current .dot{background:var(--accent);border-color:var(--accent);color:#fff}
.steps li.done .dot{border-color:var(--ok);color:var(--ok)}
.steps li small{display:block;color:var(--muted);font-weight:400;font-size:12px}
.side h3{font-size:15px;padding:16px 18px 0}
.side ul{margin:8px 0 0;padding:0 18px 16px 34px;color:var(--muted)}
.side ul li{margin:4px 0}
.side + .side{margin-top:16px}
.head{margin-bottom:18px}
.head h2{font-size:22px}
.head p{color:var(--muted);margin:4px 0 0}
.note{padding:12px 14px;border-radius:8px;background:var(--surface-2);border:1px solid var(--line);color:var(--muted);margin:14px 0}
.note.warn{background:var(--warn-soft);border-color:#f0d49a;color:var(--warn)}
.note.err{background:var(--err-soft);border-color:#f2c0b9;color:var(--err)}
.note.ok{background:var(--ok-soft);border-color:#b8e0c8;color:var(--ok)}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.muted{color:var(--muted)}

/* camera */
.cam{position:relative;width:100%;max-width:480px;aspect-ratio:4/3;background:#0b1220;border-radius:10px;overflow:hidden;margin:6px 0 14px}
.cam video{width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
.cam .oval{position:absolute;left:50%;top:48%;width:46%;height:70%;transform:translate(-50%,-50%);border:3px dashed rgba(255,255,255,.65);border-radius:50%}
.cam .say{position:absolute;left:0;right:0;bottom:0;padding:10px 12px;background:rgba(10,18,32,.78);color:#fff;font-weight:600;text-align:center}
.cam .ph{position:absolute;inset:0;display:grid;place-items:center;color:#9fb0cf;text-align:center;padding:20px}
.chal{list-style:none;padding:0;margin:0 0 14px;display:flex;gap:8px;flex-wrap:wrap}
.chal li{padding:6px 12px;border-radius:999px;border:1px solid var(--line);color:var(--muted);font-weight:500;font-size:13px}
.chal li.now{border-color:var(--accent);color:var(--accent);background:var(--accent-soft)}
.chal li.ok{border-color:var(--ok);color:var(--ok);background:var(--ok-soft)}
.consent{display:flex;gap:10px;align-items:flex-start;margin:12px 0}
.consent input{margin-top:3px}

/* calendar */
.cal-head{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.cal-head h3{font-size:17px;margin-right:auto}
.cal{display:grid;grid-template-columns:repeat(7,1fr);gap:6px}
.cal .wd{font-size:12px;color:var(--muted);text-align:center;font-weight:600;padding:4px 0}
.day{min-height:64px;border:1px solid var(--line);border-radius:8px;background:var(--surface);padding:6px;text-align:left;cursor:default;display:flex;flex-direction:column;gap:2px}
.day .n{font-weight:600}
.day .s{font-size:11.5px;color:var(--muted)}
.day.empty{border:0;background:none}
.day.off{background:var(--surface-2);color:#a1abbe}
.day.has{cursor:pointer;border-color:#b7c6ee}
.day.has .s{color:var(--ok);font-weight:600}
.day.has.full .s{color:var(--err)}
.day.has:hover{border-color:var(--accent)}
.day.sel{outline:2px solid var(--accent);background:var(--accent-soft)}
.day.mine{border-color:var(--ok);box-shadow:inset 0 0 0 1px var(--ok)}
.slots{margin-top:18px}
.slots h3{font-size:16px;margin-bottom:10px}
.slot{display:grid;grid-template-columns:1fr auto;gap:6px 14px;align-items:center;padding:12px 14px;border:1px solid var(--line);border-radius:8px;margin-bottom:8px}
.slot b{font-size:15px}
.slot .local{color:var(--muted);font-size:12.5px}
.seat{height:6px;border-radius:3px;background:var(--surface-2);overflow:hidden;grid-column:1/-1}
.seat i{display:block;height:100%;background:var(--accent)}
.slot.full{opacity:.65}
.slot.full .seat i{background:var(--err)}
.slot.mine{border-color:var(--ok);background:var(--ok-soft)}

/* booking card */
.big-date{font-family:var(--font-display);font-size:24px;font-weight:600;margin:4px 0}
.count{display:flex;gap:10px;margin:14px 0}
.count div{background:var(--surface-2);border:1px solid var(--line);border-radius:8px;padding:10px 14px;text-align:center;min-width:72px}
.count b{display:block;font-family:var(--font-display);font-size:22px}
.count small{color:var(--muted)}
dl.kv{display:grid;grid-template-columns:170px 1fr;gap:8px 14px;margin:14px 0}
dl.kv dt{color:var(--muted)} dl.kv dd{margin:0;font-weight:500;word-break:break-word}

/* exam */
body.in-exam .layout{grid-template-columns:minmax(0,1fr)}
body.in-exam .steps,body.in-exam .side{display:none}
body.in-exam{user-select:none}
.exbar{position:sticky;top:0;z-index:5;background:var(--surface);border:1px solid var(--line);border-radius:8px;padding:12px 16px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:16px}
.pills{display:flex;gap:6px;flex-wrap:wrap;margin-right:auto}
.pill{padding:5px 11px;border-radius:999px;border:1px solid var(--line);font-size:12.5px;font-weight:600;color:var(--muted)}
.pill.current{border-color:var(--accent);background:var(--accent);color:#fff}
.pill.done{border-color:var(--ok);color:var(--ok);background:var(--ok-soft)}
.timer{font-family:var(--font-display);font-size:24px;font-weight:700;min-width:88px;text-align:right}
.timer.low{color:var(--err)}
.warns{font-size:12.5px;font-weight:600;padding:5px 10px;border-radius:6px;background:var(--surface-2);color:var(--muted)}
.warns.bad{background:var(--err-soft);color:var(--err)}
.passage{background:#fffaf0;border:1px solid #efd9a7;border-radius:8px;padding:14px 16px;margin:0 0 14px;line-height:1.7}
.passage b{display:block;margin-bottom:6px}
.q{padding:16px 0;border-top:1px solid var(--line)}
.q:first-of-type{border-top:0}
.q p{margin:0 0 10px;font-weight:600;font-size:15px}
.q p span{color:var(--muted);margin-right:6px}
.opts{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.opts label{display:flex;gap:10px;align-items:center;padding:10px 12px;border:1px solid var(--line);border-radius:8px;cursor:pointer}
.opts label:hover{border-color:var(--accent)}
.opts input{accent-color:var(--accent)}
.opts label.on{border-color:var(--accent);background:var(--accent-soft)}
.exfoot{display:flex;gap:12px;align-items:center;justify-content:flex-end;margin-top:16px;padding-top:16px;border-top:1px solid var(--line)}
.exfoot .muted{margin-right:auto}
.pip{position:fixed;right:16px;bottom:16px;width:168px;aspect-ratio:4/3;border-radius:10px;overflow:hidden;border:2px solid var(--ok);background:#000;z-index:20;box-shadow:0 4px 18px rgba(0,0,0,.25)}
.pip video{width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
.pip span{position:absolute;left:0;right:0;bottom:0;font-size:11px;padding:3px 6px;background:rgba(0,0,0,.6);color:#fff}
.pip.bad{border-color:var(--err)}
.blocker{position:fixed;inset:0;z-index:40;background:rgba(10,18,32,.92);color:#fff;display:grid;place-items:center;text-align:center;padding:24px}
.blocker h2{font-size:24px;margin-bottom:8px}
.blocker p{color:#c9d3e6;max-width:520px;margin:0 auto 18px}

/* result */
.score{display:flex;gap:24px;align-items:center;flex-wrap:wrap;margin:8px 0 18px}
.ring{width:132px;height:132px;border-radius:50%;display:grid;place-items:center;background:conic-gradient(var(--c) calc(var(--p)*1%),var(--surface-2) 0)}
.ring div{width:104px;height:104px;border-radius:50%;background:var(--surface);display:grid;place-items:center;text-align:center}
.ring b{font-family:var(--font-display);font-size:30px;line-height:1}
.badge{display:inline-block;padding:6px 14px;border-radius:999px;font-weight:700}
.badge.eligible{background:var(--ok-soft);color:var(--ok)}
.badge.waiting{background:var(--warn-soft);color:var(--warn)}
.badge.not_eligible{background:var(--err-soft);color:var(--err)}
.bars{display:grid;gap:10px;margin:6px 0 18px}
.bars div{display:grid;grid-template-columns:170px 1fr 56px;gap:12px;align-items:center}
.bars .b{height:10px;border-radius:5px;background:var(--surface-2);overflow:hidden}
.bars .b i{display:block;height:100%;background:var(--accent)}

/* dialog + toast */
.modal{position:fixed;inset:0;z-index:50;background:rgba(10,18,32,.55);display:grid;place-items:center;padding:16px}
.modal .box{background:var(--surface);border-radius:10px;max-width:520px;width:100%;padding:22px}
.modal h3{font-size:18px;margin-bottom:8px}
.modal .row{justify-content:flex-end;margin-top:18px}
#toast{position:fixed;left:50%;top:18px;transform:translateX(-50%);z-index:60;background:var(--fg);color:#fff;padding:10px 16px;border-radius:8px;font-weight:500;opacity:0;pointer-events:none;transition:opacity .2s;max-width:92vw}
#toast.on{opacity:1}
#toast.bad{background:var(--err)}
.spin{width:18px;height:18px;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:sp .8s linear infinite;display:inline-block}
@keyframes sp{to{transform:rotate(360deg)}}

@media (max-width:1100px){.layout{grid-template-columns:220px minmax(0,1fr)}.layout>.sidecol{display:none}}
@media (max-width:760px){.layout{grid-template-columns:1fr}.steps{position:static}.opts{grid-template-columns:1fr}.cal{gap:3px}.day{min-height:52px;padding:4px}.day .s{font-size:10px}.bars div{grid-template-columns:110px 1fr 48px}dl.kv{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top">
  <div class="wrap">
    <img src="<?= exam_e($logo) ?>" alt="Nexora University">
    <h1>Online Entrance Exam</h1>
    <div class="who"><span><b><?= exam_e($u['full_name']) ?></b> &middot; <?= exam_e($u['passport']) ?></span><a class="btn" href="index.php" id="backPortal">Portal</a></div>
  </div>
</header>

<div class="wrap layout">
  <nav class="panel steps" aria-label="Exam steps">
    <h2>Your steps</h2>
    <ol id="steps">
      <li data-s="enroll"><span class="dot">1</span><span>Face registration<small>One-time photo check</small></span></li>
      <li data-s="book"><span class="dot">2</span><span>Book exam slot<small>Date and time</small></span></li>
      <li data-s="lobby"><span class="dot">3</span><span>Exam day<small>Verify face, start</small></span></li>
      <li data-s="result"><span class="dot">4</span><span>Result<small>Score and certificate</small></span></li>
    </ol>
  </nav>

  <main class="panel pad" id="main" aria-live="polite">
    <div class="row muted"><span class="spin"></span> Loading...</div>
  </main>

  <div class="sidecol">
    <aside class="panel side">
      <h3>Exam rules</h3>
      <ul id="rules"></ul>
    </aside>
    <aside class="panel side">
      <h3>Before the exam</h3>
      <ul>
        <li>Laptop or desktop with a webcam (Chrome, Edge or Firefox)</li>
        <li>Good light on your face, plain background</li>
        <li>Stable internet; close other apps and tabs</li>
        <li>Only you in the room and in the camera</li>
      </ul>
    </aside>
    <?php if ($contact !== ''): ?>
    <aside class="panel side">
      <h3>Need help?</h3>
      <ul style="list-style:none;padding-left:18px"><li><a href="mailto:<?= exam_e($contact) ?>"><?= exam_e($contact) ?></a></li></ul>
    </aside>
    <?php endif; ?>
  </div>
</div>

<div id="toast" role="status"></div>
<script src="exam-face.js?v=3"></script>
<script src="exam.js?v=3"></script>
</body>
</html>
