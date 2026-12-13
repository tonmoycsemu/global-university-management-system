<?php

require __DIR__ . '/../admin/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
mysqli_set_charset($conn, 'utf8mb4');

$nxLangs = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
$nxLang = strtolower((string)($_SESSION['lang'] ?? 'en'));
if (!isset($nxLangs[$nxLang])) {
    $nxLang = 'en';
}

/* SELECT helper: [] when a table is missing (SQL not imported yet). */
function nxp_rows($conn, $sql)
{
    $rows = [];
    try {
        $res = mysqli_query($conn, $sql);
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $rows[] = $row;
        }
    } catch (Throwable $e) {
        $rows = [];
    }
    return $rows;
}

/* Text of "<base>_<lang>", falling back to English. */
function nxp_pick(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

$nxT = [];
foreach (nxp_rows($conn, 'SELECT * FROM portal_texts') as $r) {
    $nxT[$r['text_key']] = nxp_pick($r, 'value', $nxLang);
}
function t($key)
{
    global $nxT;
    return $nxT[$key] ?? $key;
}
function te($key)
{
    return htmlspecialchars(t($key), ENT_QUOTES, 'UTF-8');
}
function nxp_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$nxSet = [];
foreach (nxp_rows($conn, 'SELECT setting_key, value FROM portal_settings') as $r) {
    $nxSet[$r['setting_key']] = (string)$r['value'];
}
$nxLogo = ($nxSet['logo'] ?? '') !== '' ? '../' . $nxSet['logo'] : '../assets/images/logo/logo-color.png';
$nxBg = ($nxSet['auth_bg'] ?? '') !== '' ? '../' . $nxSet['auth_bg'] : '';
$nxEmail = $nxSet['contact_email'] ?? '';
$nxPhone = $nxSet['contact_phone'] ?? '';

/* Lists. The English value is what is saved with the application, so the admin lists stay in one language. */
$nxLists = ['program' => ['bachelor' => [], 'master' => []], 'intake' => [], 'nationality' => [], 'heard' => []];
foreach (nxp_rows($conn, "SELECT * FROM portal_options WHERE status = 'Active' ORDER BY sort_order, id") as $r) {
    $item = ['v' => $r['value_en'], 'l' => nxp_pick($r, 'value', $nxLang)];
    if ($r['kind'] === 'program') {
        if (isset($nxLists['program'][$r['level']])) $nxLists['program'][$r['level']][] = $item;
    } elseif (isset($nxLists[$r['kind']])) {
        $nxLists[$r['kind']][] = $item;
    }
}

$nxIcons = ['passport' => 'id', 'degree' => 'cap', 'fatherId' => 'user', 'motherId' => 'user', 'ielts' => 'award', 'ref' => 'users'];
$nxDocs = [];
foreach (nxp_rows($conn, "SELECT * FROM portal_doc_slots WHERE status = 'Active' ORDER BY sort_order, id") as $r) {
    $nxDocs[] = [
        'id' => $r['doc_key'], 'label' => nxp_pick($r, 'label', $nxLang), 'req' => (int)$r['required'],
        'master' => $r['level'] === 'master' ? 1 : 0, 'icon' => $nxIcons[$r['doc_key']] ?? 'file',
    ];
}

/* Everything the page script needs, in one object. */
$nxConfig = [
    'lang' => $nxLang, 'texts' => $nxT, 'programs' => $nxLists['program'], 'docs' => $nxDocs,
    'fee' => (float)($nxSet['fee_usd'] ?? 50), 'email' => $nxEmail, 'phone' => $nxPhone,
];

function nxp_options($list, $placeholder = null)
{
    $out = $placeholder !== null ? '<option value="">' . te($placeholder) . '</option>' : '';
    foreach ($list as $o) {
        $out .= '<option value="' . nxp_e($o['v']) . '">' . nxp_e($o['l']) . '</option>';
    }
    return $out;
}
?>
<!doctype html>
<html lang="<?= nxp_e($nxLang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= te('site_title') ?></title>
<link rel="shortcut icon" type="image/x-icon" href="../assets/images/fav.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap">
<style>
/* Layout: 3-column portal (stepper | form | guidance + live checklist). Stepper becomes a scroll strip on phones. */
:root{
  --bg:#edf0f6; --surface:#ffffff; --surface-2:#f3f5fa; --line:#d3dae6;
  --fg:#18233a; --muted:#59667f; --accent:#2756d0; --accent-ink:#ffffff; --accent-soft:#e4ebfc;
  --ok:#1b8049; --err:#c0392b; --err-soft:#fdecea; --ok-soft:#e3f4ea;
  --font-display:"Space Grotesk","Inter",system-ui,sans-serif;
  --font-body:"Inter",system-ui,-apple-system,"Segoe UI",sans-serif;
  --shadow:0 1px 2px rgba(24,35,58,.06);
}
@media (prefers-color-scheme: dark){
  :root:not([data-theme="light"]){
    --bg:#0e1420; --surface:#161e2d; --surface-2:#1c2637; --line:#2b3850;
    --fg:#e5eaf4; --muted:#97a4bd; --accent:#7399f4; --accent-ink:#0a1325; --accent-soft:#1b2b52;
    --ok:#4cc38a; --err:#ff8070; --err-soft:#3a1d1d; --ok-soft:#173226;
    --shadow:none; color-scheme:dark;
  }
}
:root[data-theme="dark"]{
  --bg:#0e1420; --surface:#161e2d; --surface-2:#1c2637; --line:#2b3850;
  --fg:#e5eaf4; --muted:#97a4bd; --accent:#7399f4; --accent-ink:#0a1325; --accent-soft:#1b2b52;
  --ok:#4cc38a; --err:#ff8070; --err-soft:#3a1d1d; --ok-soft:#173226;
  --shadow:none; color-scheme:dark;
}
*{box-sizing:border-box}
body{background:var(--bg);color:var(--fg);font-family:var(--font-body);font-size:14px;line-height:1.5;min-height:100%}
h1,h2,h3{font-family:var(--font-display);margin:0;font-weight:600;letter-spacing:-.01em}
button,input,select,textarea{font:inherit;color:inherit}
a{color:var(--accent)}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.wrap{max-width:1360px;margin:0 auto;padding-left:max(16px,env(safe-area-inset-left,0px));padding-right:max(16px,env(safe-area-inset-right,0px))}

/* header */
.top{background:var(--surface);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;gap:24px;min-height:68px;flex-wrap:wrap;padding-block:10px}
.brand{display:flex;align-items:center;gap:12px;text-decoration:none;color:var(--fg);background:none;border:0;cursor:pointer;padding:0}
.brand svg{width:44px;height:34px;flex:none}
.brand b{font-family:var(--font-display);font-size:17px;letter-spacing:.06em;line-height:1.1;text-align:left}
.brand small{display:block;font-family:var(--font-body);font-weight:500;letter-spacing:.08em;font-size:11px;color:var(--muted)}
.nav{display:flex;gap:6px;margin-inline:auto;flex-wrap:wrap}
.nav button{background:none;border:0;padding:8px 12px;border-radius:6px;cursor:pointer;color:var(--fg);font-weight:500;border-bottom:2px solid transparent;border-radius:0}
.nav button:hover{color:var(--accent)}
.nav button[aria-current="page"]{border-bottom-color:var(--accent);color:var(--accent)}
.top-actions{display:flex;gap:10px;align-items:center}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:9px 18px;border-radius:6px;border:1px solid var(--line);background:var(--surface);cursor:pointer;font-weight:600}
.btn:hover{border-color:var(--accent)}
.btn.primary{background:var(--accent);color:var(--accent-ink);border-color:var(--accent)}
.btn.primary:hover{filter:brightness(1.08)}
.btn[disabled]{opacity:.5;cursor:not-allowed}
.btn svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}

/* portal grid */
.portal{display:grid;grid-template-columns:260px minmax(0,1fr) 300px;gap:20px;align-items:start;padding-block:24px 40px}
.panel{background:var(--surface);border:1px solid var(--line);border-radius:8px;box-shadow:var(--shadow)}
.steps{padding:20px 16px;position:sticky;top:16px}
.steps h2{font-size:17px;margin:0 8px 16px}
.steps ol{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
.steps li{position:relative}
.steps li:not(:last-child)::after{content:"";position:absolute;left:25px;top:44px;bottom:-4px;width:1px;background:var(--line)}
.step-btn{display:flex;align-items:center;gap:14px;width:100%;padding:8px 10px;border:0;border-radius:6px;background:none;cursor:pointer;text-align:left;font-weight:500}
.step-btn:hover{background:var(--surface-2)}
.step-btn .dot{flex:none;width:30px;height:30px;border-radius:50%;border:1px solid var(--muted);display:grid;place-items:center;font-size:13px;background:var(--surface);position:relative;z-index:1}
.step-btn .dot svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:2.5;stroke-linecap:round;stroke-linejoin:round;display:none}
.step-btn[aria-current="step"]{background:var(--accent-soft);color:var(--accent)}
.step-btn[aria-current="step"] .dot{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)}
.step-btn.done .dot{border-color:var(--ok);color:var(--ok)}
.step-btn.done .dot svg{display:block}
.step-btn.done .dot span{display:none}
.step-btn[aria-current="step"].done .dot{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)}
.help{margin:18px 6px 0;padding:14px;border:1px solid var(--line);border-radius:8px;background:var(--surface-2);font-size:13px}
.help b{display:block;margin-bottom:2px}
.help p{margin:0 0 10px;color:var(--muted)}

/* main form */
.main{padding:24px 24px 0;min-width:0}
.main > header{margin-bottom:18px}
.main h1{font-size:26px}
.main > header p{margin:4px 0 0;color:var(--muted)}
.step{display:none}
.step.active{display:block}
.group{border:1px solid var(--line);border-radius:6px;margin-bottom:16px;overflow:hidden}
.group > h3{font-size:15px;padding:10px 14px;background:var(--surface-2);border-bottom:1px solid var(--line)}
.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px 18px;padding:14px}
.field{min-width:0;display:flex;flex-direction:column;gap:5px}
.field.wide{grid-column:1/-1}
.field label{font-weight:500;font-size:13px}
.field label i{color:var(--err);font-style:normal;margin-left:2px}
.field input,.field select,.field textarea{width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:6px;background:var(--surface);min-height:38px}
.field textarea{min-height:110px;resize:vertical}
.field input::placeholder,.field textarea::placeholder{color:var(--muted);opacity:.8}
.field.invalid input,.field.invalid select,.field.invalid textarea{border-color:var(--err);background:var(--err-soft)}
.field .msg{display:none;color:var(--err);font-size:12px}
.field.invalid .msg{display:block}
.hint{font-size:12px;color:var(--muted)}
.check{display:flex;gap:10px;align-items:flex-start;padding:2px 0}
.check input{width:18px;height:18px;min-height:0;margin-top:2px;accent-color:var(--accent);flex:none}
.check label{font-weight:400}

/* uploads */
.docs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.doc{border:1px solid var(--line);border-radius:6px;overflow:hidden;min-width:0}
.doc > h4{margin:0;padding:9px 12px;background:var(--surface-2);border-bottom:1px solid var(--line);font-size:13.5px;font-weight:600;display:flex;gap:8px;align-items:baseline}
.doc > h4 i{color:var(--err);font-style:normal}
.doc > h4 em{font-style:normal;font-weight:400;color:var(--muted);font-size:12px}
.doc-body{display:flex;gap:12px;align-items:stretch;padding:10px}
.doc-icon{flex:none;width:44px;display:grid;place-items:center;color:var(--muted)}
.doc-icon svg{width:26px;height:26px;fill:none;stroke:currentColor;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}
.drop{flex:1;min-width:0;display:flex;align-items:center;gap:12px;padding:12px;border:1.5px dashed var(--accent);border-radius:6px;cursor:pointer;background:transparent;text-align:left;color:inherit}
.drop:hover,.drop.over{background:var(--accent-soft)}
.drop svg{flex:none;width:30px;height:30px;fill:none;stroke:var(--accent);stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}
.drop span{min-width:0;display:block}
.drop strong{display:block;font-weight:500;font-size:13px;overflow-wrap:anywhere}
.drop small{color:var(--muted);font-size:12px}
.doc.has .drop{border-style:solid;border-color:var(--ok);background:var(--ok-soft)}
.doc.has .drop svg{stroke:var(--ok)}
.doc.invalid .drop{border-color:var(--err)}
.doc .err{display:none;padding:0 12px 10px;color:var(--err);font-size:12px}
.doc.invalid .err,.doc.bad .err{display:block}
.doc-actions{display:none;gap:16px;padding:0 12px 10px;flex-wrap:wrap}
.doc.has .doc-actions{display:flex}
.doc-actions button{background:none;border:0;color:var(--accent);cursor:pointer;padding:0;font-size:12.5px;font-weight:600}
.doc-actions button:hover{text-decoration:underline}
.doc-actions .remove{color:var(--err);font-weight:500}
.doc > h4 .attached{display:none;margin-left:auto;font-size:11.5px;font-weight:600;color:var(--ok);background:var(--ok-soft);border-radius:999px;padding:1px 9px;white-space:nowrap}
.doc.has > h4 .attached{display:inline-block}
.viewer{position:fixed;inset:0;background:rgba(6,12,28,.72);display:grid;place-items:center;padding:16px;z-index:50}
.viewer-card{width:min(980px,100%);height:min(90vh,100%);background:var(--surface);border:1px solid var(--line);border-radius:8px;display:flex;flex-direction:column;overflow:hidden}
.viewer-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 16px;border-bottom:1px solid var(--line)}
.viewer-head .t{flex:1;min-width:160px}
.viewer-head b{display:block;overflow-wrap:anywhere}
.viewer-head small{color:var(--muted)}
.viewer-head a{color:var(--accent);font-weight:600}
.viewer-body{flex:1;min-height:0;background:var(--surface-2);display:grid;place-items:center;overflow:auto}
.viewer-body iframe{width:100%;height:100%;border:0;background:#fff}
.viewer-body img{max-width:100%;max-height:100%;object-fit:contain}
.methods.two{grid-template-columns:repeat(auto-fit,minmax(210px,1fr))}
.method .badge{margin-left:auto;font-size:11px;padding:2px 8px;border-radius:999px;background:var(--surface-2);color:var(--muted);border:1px solid var(--line);white-space:nowrap}
.doc input[type=file]{display:none}

/* review */
.sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px 18px;padding:14px;margin:0}
.sum div{min-width:0}
.sum dt{font-size:12px;color:var(--muted)}
.sum dd{margin:0;font-weight:500;overflow-wrap:anywhere}
.sum dd.empty{color:var(--err);font-weight:400}
.group .edit{float:right;font-weight:500;font-size:13px;background:none;border:0;color:var(--accent);cursor:pointer;text-decoration:underline;font-family:var(--font-body)}
.issues{border:1px solid var(--err);background:var(--err-soft);border-radius:6px;padding:12px 14px;margin-bottom:16px}
.issues[hidden]{display:none}
.issues ul{margin:6px 0 0;padding-left:18px}
.issues button{background:none;border:0;color:var(--accent);text-decoration:underline;cursor:pointer;padding:0}

.foot{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 0 20px;border-top:1px solid var(--line);margin-top:8px}
.status{color:var(--muted);font-size:13px;flex:1;text-align:center;min-width:140px}
.status.warn{color:var(--err)}

/* side */
.side{display:flex;flex-direction:column;gap:16px;position:sticky;top:16px;min-width:0}
.side h3{font-size:15px;padding:12px 14px;background:var(--surface-2);border-bottom:1px solid var(--line);display:flex;align-items:center;gap:10px}
.side .panel{overflow:hidden}
.side ol{margin:0;padding:12px 14px 14px 32px;color:var(--fg);font-size:13px}
.side ol li{margin-bottom:6px}
.bar{height:6px;background:var(--surface-2);border-radius:3px;margin:12px 14px 0;overflow:hidden;border:1px solid var(--line)}
.bar > div{height:100%;background:var(--accent);width:0;transition:width .3s}
.pct{margin:6px 14px 0;font-size:12px;color:var(--muted)}
.checklist{list-style:none;margin:0;padding:10px 14px 14px}
.checklist li{display:flex;align-items:center;gap:10px;padding:5px 0;font-size:13px}
.checklist .box{flex:none;width:17px;height:17px;border:1.5px solid var(--muted);border-radius:3px;display:grid;place-items:center}
.checklist .box svg{width:12px;height:12px;stroke:var(--accent-ink);stroke-width:3;fill:none;display:none;stroke-linecap:round;stroke-linejoin:round}
.checklist li.ok .box{background:var(--ok);border-color:var(--ok)}
.checklist li.ok .box svg{display:block}
.checklist li.ok{color:var(--muted)}
.contact{padding:12px 14px 14px;font-size:13px}
.contact b{display:block;margin-bottom:4px}
.contact p{margin:2px 0;overflow-wrap:anywhere}

.done-card{text-align:center;padding:40px 16px 48px}
.done-card .tick{width:56px;height:56px;border-radius:50%;background:var(--ok-soft);color:var(--ok);display:grid;place-items:center;margin:0 auto 14px}
.done-card .tick svg{width:28px;height:28px;fill:none;stroke:currentColor;stroke-width:2.5;stroke-linecap:round;stroke-linejoin:round}
.done-card code{display:inline-block;margin:10px 0;padding:6px 12px;border-radius:6px;background:var(--surface-2);border:1px solid var(--line);font-size:15px;font-weight:600}

#toast{position:fixed;left:50%;bottom:calc(20px + env(safe-area-inset-bottom,0px));transform:translate(-50%,20px);background:var(--fg);color:var(--bg);padding:10px 16px;border-radius:6px;opacity:0;pointer-events:none;transition:.25s;z-index:20;max-width:calc(100% - 32px);font-size:13px}
#toast.show{opacity:1;transform:translate(-50%,0)}

@media (max-width:1100px){
  .portal{grid-template-columns:230px minmax(0,1fr)}
  .side{grid-column:1/-1;position:static;display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:start}
}
@media (max-width:760px){
  .portal{grid-template-columns:minmax(0,1fr);padding-top:16px}
  .steps{position:static;padding:10px}
  .steps h2{display:none}
  .steps ol{flex-direction:row;overflow-x:auto;gap:4px}
  .steps li::after{display:none}
  .step-btn{width:auto;white-space:nowrap;padding:8px 12px}
  .help{display:none}
  .nav{display:none}
  .top-actions{margin-left:auto}
  .main{padding:18px 14px 0}
  .main h1{font-size:22px}
  .docs{grid-template-columns:minmax(0,1fr)}
  .status{order:3;flex-basis:100%}
}
@media (prefers-reduced-motion:reduce){*{transition:none!important}}

/* Logo slot: put your image at assets/logo.png (PNG, SVG or JPG renamed to logo.png). The dashed box disappears once the image loads. */
.logo-slot{position:relative;flex:none;width:56px;height:44px;display:grid;place-items:center;border:1.5px dashed var(--muted);border-radius:6px;color:var(--muted);font-size:10px;font-weight:600;letter-spacing:.1em}
.logo-slot img{display:none;max-width:100%;max-height:100%;object-fit:contain}
.logo-slot.has-logo{border:0;width:auto;min-width:44px;max-width:120px}
.logo-slot.has-logo img{display:block;height:44px;width:auto}
.logo-slot.has-logo .ph{display:none}
.brand svg{width:auto}

/* payment */
.pay-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:16px;align-items:start}
.methods{display:grid;gap:10px;padding:14px}
.method{display:flex;gap:12px;align-items:center;padding:12px 14px;border:1px solid var(--line);border-radius:6px;cursor:pointer;background:var(--surface);text-align:left;width:100%}
.method:hover{border-color:var(--accent)}
.method[aria-checked="true"]{border-color:var(--accent);background:var(--accent-soft)}
.method .radio{flex:none;width:18px;height:18px;border-radius:50%;border:1.5px solid var(--muted);display:grid;place-items:center}
.method[aria-checked="true"] .radio{border-color:var(--accent)}
.method[aria-checked="true"] .radio::after{content:"";width:9px;height:9px;border-radius:50%;background:var(--accent)}
.method b{display:block;font-weight:600}
.method small{display:block;color:var(--muted);font-size:12px}
.fee{margin:0;padding:6px 14px}
.fee div{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid var(--line)}
.fee dt{color:var(--muted)}
.fee dd{margin:0;font-weight:500;text-align:right;overflow-wrap:anywhere}
.fee .total{border-bottom:0;padding-top:14px}
.fee .total dt{color:var(--fg);font-weight:600}
.fee .total dd{font-family:var(--font-display);font-size:22px;font-weight:600;color:var(--accent)}
@media (max-width:760px){.pay-grid{grid-template-columns:minmax(0,1fr)}}

[hidden]{display:none!important}
body{margin:0}
.fee .total dt{white-space:nowrap}
.top .head{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:16px;min-height:76px}
.head-logo{display:flex;align-items:center}
.logo-slot{width:72px;height:52px}
.logo-slot.has-logo{width:auto;max-width:160px}
.logo-slot.has-logo img{height:52px}
.welcome{font-size:clamp(18px,2.6vw,26px);text-align:center;letter-spacing:-.015em}
.userbox{display:flex;justify-content:flex-end;align-items:center;gap:12px;font-weight:500;min-width:0}
.userbox span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:180px}
.locked{background:var(--surface-2)!important;color:var(--muted)}
@media (max-width:640px){.top .head{grid-template-columns:auto 1fr;grid-template-areas:"logo user" "title title"}.head-logo{grid-area:logo}.userbox{grid-area:user}.welcome{grid-area:title;text-align:left}.userbox span{display:none}}

/* auth */
.auth-wrap{display:grid;justify-items:center;padding-block:36px 56px}
.auth-card{width:min(100%,560px);background:var(--surface);border:1px solid var(--line);border-radius:8px;padding:28px}
.auth-card h2{font-size:22px;margin-bottom:4px}
.auth-card > section > p{margin:0 0 18px;color:var(--muted)}
.auth-card form{display:grid;gap:14px}
.auth-card .two{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
.auth-card .field input{min-height:42px}
.auth-card .btn.primary{width:100%;min-height:44px}
.pw{position:relative;display:flex}
.pw input{padding-right:62px}
.pw-toggle{position:absolute;right:6px;top:50%;transform:translateY(-50%);background:none;border:0;color:var(--accent);font-weight:600;cursor:pointer;padding:6px 8px}
.form-err{padding:10px 12px;border-radius:6px;background:var(--err-soft);color:var(--err);border:1px solid var(--err)}
.notice{padding:10px 12px;border-radius:6px;background:var(--ok-soft);color:var(--ok);border:1px solid var(--ok);margin-bottom:14px}
.demo{padding:10px 12px;border-radius:6px;background:var(--accent-soft);color:var(--fg);border:1px dashed var(--accent);margin-bottom:14px;font-size:13px}
.linkrow{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:16px;font-size:13px}
.link-btn{background:none;border:0;padding:0;color:var(--accent);cursor:pointer;font-weight:600;font-size:inherit}
.link-btn:disabled{color:var(--muted);cursor:default}
.otp{display:flex;gap:8px;justify-content:space-between}
.otp input{width:100%;max-width:56px;min-width:0;height:54px;text-align:center;font-size:22px;font-weight:600;border:1px solid var(--line);border-radius:6px;background:var(--surface)}
.otp input:focus{border-color:var(--accent)}
.strong-email{font-weight:600;overflow-wrap:anywhere}

/* Login / register / forgot-password backdrop.
   To use your own photo, save it as assets/auth-bg.jpg (about 1920x1080, landscape). The layers below keep text readable on any photo.
   Without the file you see the built-in navy gradient. */
#authView{min-height:100vh;min-height:100dvh;display:grid;place-items:center;position:relative;isolation:isolate;
  padding:32px max(16px,env(safe-area-inset-left,0px)) 32px max(16px,env(safe-area-inset-right,0px));
  background:
    linear-gradient(180deg,rgba(8,16,36,.38),rgba(8,16,36,.6)),
    url("assets/auth-bg.jpg") center/cover no-repeat,
    radial-gradient(900px 520px at 85% 8%,rgba(86,128,236,.55),transparent 60%),
    radial-gradient(700px 480px at 8% 92%,rgba(40,170,200,.32),transparent 62%),
    linear-gradient(135deg,#0c1a3d 0%,#14306b 55%,#0e2250 100%);
  background-color:#0c1a3d}
#authView::before{content:"";position:absolute;inset:0;z-index:-1;opacity:.5;pointer-events:none;
  background-image:linear-gradient(rgba(255,255,255,.05) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.05) 1px,transparent 1px);
  background-size:56px 56px;-webkit-mask-image:radial-gradient(ellipse at center,#000 30%,transparent 78%);mask-image:radial-gradient(ellipse at center,#000 30%,transparent 78%)}
#authView .wrap{width:100%}
#authView .auth-wrap{padding:0;width:100%}
#authView .auth-card{box-shadow:0 24px 60px rgba(4,10,28,.45);border-color:rgba(255,255,255,.18);backdrop-filter:blur(2px)}
</style>
<style>
/* Language switcher and the login background chosen in the admin */
.lang-pick{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--muted)}
.lang-pick select{padding:6px 8px;border:1px solid var(--line);border-radius:6px;background:var(--surface);font:inherit;color:inherit}
.auth-lang{display:flex;justify-content:flex-end;margin:-6px 0 10px}
.help a.btn{text-decoration:none;display:inline-flex}
<?php if ($nxBg !== ''): ?>
#authView{background:linear-gradient(180deg,rgba(8,16,36,.38),rgba(8,16,36,.6)),url("<?= nxp_e($nxBg) ?>") center/cover no-repeat,#0c1a3d}
<?php endif; ?>
</style>
</head>
<body>

<header class="top" id="siteHeader" hidden>
  <div class="wrap head">
    <div class="head-logo"><span class="logo-slot" id="logoSlot"><img id="logoImg" src="<?= nxp_e($nxLogo) ?>" alt="Logo"><span class="ph">LOGO</span></span></div>
    <h1 class="welcome"><?= te('welcome') ?></h1>
    <div class="userbox" id="userBox" hidden>
      <label class="lang-pick"><select data-lang-pick aria-label="<?= te('language') ?>"><?php foreach ($nxLangs as $code => $name): ?><option value="<?= $code ?>"<?= $code === $nxLang ? ' selected' : '' ?>><?= nxp_e($name) ?></option><?php endforeach; ?></select></label>
      <span id="userName"></span><button class="btn" id="logoutBtn" type="button"><?= te('logout') ?></button>
    </div>
  </div>
</header>

<div id="authView" hidden>
<div class="wrap"><div class="auth-wrap"><div class="auth-card">

  <div class="auth-lang"><label class="lang-pick"><?= te('language') ?> <select data-lang-pick><?php foreach ($nxLangs as $code => $name): ?><option value="<?= $code ?>"<?= $code === $nxLang ? ' selected' : '' ?>><?= nxp_e($name) ?></option><?php endforeach; ?></select></label></div>

  <section data-view="login">
    <h2><?= te('login_title') ?></h2><p><?= te('login_sub') ?></p>
    <div class="notice" id="loginNotice" hidden></div>
    <form id="loginForm" novalidate>
      <div class="field"><label for="lgPassport"><?= te('passport_number') ?></label><input id="lgPassport" type="text" placeholder="<?= te('ph_passport') ?>" autocomplete="username" autocapitalize="characters"><span class="msg"></span></div>
      <div class="field"><label for="lgPassword"><?= te('password') ?></label><div class="pw"><input id="lgPassword" type="password" placeholder="<?= te('ph_password') ?>" autocomplete="current-password"><button type="button" class="pw-toggle" aria-label="<?= te('show_password') ?>"><?= te('show') ?></button></div><span class="msg"></span></div>
      <div class="form-err" id="loginErr" role="alert" hidden></div>
      <button class="btn primary" type="submit" id="loginBtn"><?= te('login_btn') ?></button>
    </form>
    <div class="linkrow"><button class="link-btn" type="button" id="toForgot"><?= te('forgot_link') ?></button><span><?= te('new_here') ?> <button class="link-btn" type="button" id="toRegister"><?= te('create_account_link') ?></button></span></div>
  </section>

  <section data-view="register" hidden>
    <h2><?= te('reg_title') ?></h2><p><?= te('reg_sub') ?></p>
    <form id="registerForm" novalidate>
      <div class="field"><label for="rgName"><?= te('full_name_passport') ?></label><input id="rgName" type="text" placeholder="<?= te('ph_full_name') ?>" autocomplete="name"><span class="msg"></span></div>
      <div class="two">
        <div class="field"><label for="rgPassport"><?= te('passport_number') ?></label><input id="rgPassport" type="text" placeholder="<?= te('ph_passport') ?>" autocomplete="off" autocapitalize="characters"><span class="msg"></span></div>
        <div class="field"><label for="rgExpiry"><?= te('passport_expiry') ?></label><input id="rgExpiry" type="date"><span class="msg"></span></div>
      </div>
      <div class="field"><label for="rgEmail"><?= te('email') ?></label><input id="rgEmail" type="email" placeholder="you@example.com" autocomplete="email"><span class="msg"></span></div>
      <div class="two">
        <div class="field"><label for="rgPass"><?= te('password') ?></label><div class="pw"><input id="rgPass" type="password" placeholder="<?= te('ph_pw_new') ?>" autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="<?= te('show_password') ?>"><?= te('show') ?></button></div><span class="msg"></span></div>
        <div class="field"><label for="rgPass2"><?= te('confirm_password') ?></label><div class="pw"><input id="rgPass2" type="password" placeholder="<?= te('ph_pw_repeat') ?>" autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="<?= te('show_password') ?>"><?= te('show') ?></button></div><span class="msg"></span></div>
      </div>
      <div class="form-err" id="registerErr" role="alert" hidden></div>
      <button class="btn primary" type="submit" id="registerBtn"><?= te('reg_btn') ?></button>
    </form>
    <div class="linkrow"><span><?= te('already_registered') ?> <button class="link-btn" type="button" data-go-login><?= te('login_btn') ?></button></span></div>
  </section>

  <section data-view="otp" hidden>
    <h2><?= te('otp_title') ?></h2><p><?= str_replace('{email}', '<span class="strong-email" id="otpEmail"></span>', te('otp_sub')) ?></p>
    <div class="demo" data-demo-banner hidden></div>
    <form id="otpForm" novalidate>
      <div class="otp" id="otpBoxes" role="group" aria-label="<?= te('otp_title') ?>"></div>
      <div class="form-err" id="otpErr" role="alert" hidden></div>
      <button class="btn primary" type="submit" id="otpBtn"><?= te('otp_btn') ?></button>
    </form>
    <div class="linkrow"><button class="link-btn" type="button" id="otpResend"><?= te('resend') ?></button><button class="link-btn" type="button" data-go-login><?= te('back_login') ?></button></div>
  </section>

  <section data-view="forgot" hidden>
    <h2><?= te('forgot_title') ?></h2><p><?= te('forgot_sub') ?></p>
    <form id="forgotForm" novalidate>
      <div class="field"><label for="fgEmail"><?= te('email') ?></label><input id="fgEmail" type="email" placeholder="you@example.com" autocomplete="email"><span class="msg"></span></div>
      <div class="form-err" id="forgotErr" role="alert" hidden></div>
      <button class="btn primary" type="submit" id="forgotBtn"><?= te('send_code') ?></button>
    </form>
    <div class="linkrow"><button class="link-btn" type="button" data-go-login><?= te('back_login') ?></button></div>
  </section>

  <section data-view="reset" hidden>
    <h2><?= te('reset_title') ?></h2><p><?= str_replace('{email}', '<span class="strong-email" id="rsEmail"></span>', te('reset_sub')) ?></p>
    <div class="demo" data-demo-banner hidden></div>
    <form id="resetForm" novalidate>
      <div class="otp" id="rsBoxes" role="group" aria-label="<?= te('reset_title') ?>"></div>
      <div class="field"><label for="rsPass"><?= te('new_password') ?></label><div class="pw"><input id="rsPass" type="password" placeholder="<?= te('ph_pw_new') ?>" autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="<?= te('show_password') ?>"><?= te('show') ?></button></div><span class="msg"></span></div>
      <div class="field"><label for="rsPass2"><?= te('confirm_new_password') ?></label><div class="pw"><input id="rsPass2" type="password" placeholder="<?= te('ph_pw_repeat_new') ?>" autocomplete="new-password"><button type="button" class="pw-toggle" aria-label="<?= te('show_password') ?>"><?= te('show') ?></button></div><span class="msg"></span></div>
      <div class="form-err" id="resetErr" role="alert" hidden></div>
      <button class="btn primary" type="submit" id="resetBtn"><?= te('change_pw_btn') ?></button>
    </form>
    <div class="linkrow"><button class="link-btn" type="button" id="rsResend"><?= te('resend') ?></button><button class="link-btn" type="button" data-go-login><?= te('back_login') ?></button></div>
  </section>

</div></div></div>
</div>
<div id="portalView" hidden>
<div class="wrap">
<div class="portal">

  <aside class="panel steps" aria-label="<?= te('intl_admission') ?>">
    <h2><?= te('intl_admission') ?></h2>
    <ol id="stepList"></ol>
    <div class="help">
      <b><?= te('need_help') ?></b>
      <p><?= te('help_text') ?></p>
      <?php if ($nxEmail !== ''): ?><a class="btn" href="mailto:<?= nxp_e($nxEmail) ?>"><?= te('contact_us') ?></a><?php endif; ?>
    </div>
  </aside>

  <main class="panel main" id="mainPanel">
    <header>
      <h1 id="pageTitle"><?= te('title_bachelor') ?></h1>
      <p id="pageSub"><?= te('page_sub') ?></p>
    </header>

    <form id="form" novalidate>

      <!-- 1 PROGRAM -->
      <section class="step" data-step="program" aria-label="<?= te('step_program') ?>">
        <div class="group"><h3><?= te('program_info') ?></h3>
          <div class="fields">
            <div class="field"><label for="admType"><?= te('adm_type') ?><i>*</i></label>
              <select id="admType" data-req data-label="<?= te('adm_type') ?>">
                <option value="bachelor"><?= te('opt_bachelor') ?></option>
                <option value="master"><?= te('opt_master') ?></option>
              </select></div>
            <div class="field"><label for="program"><?= te('academic_program') ?><i>*</i></label>
              <select id="program" data-req data-label="<?= te('academic_program') ?>"></select></div>
            <div class="field"><label for="intake"><?= te('intake') ?><i>*</i></label>
              <select id="intake" data-req data-label="<?= te('intake') ?>"><?= nxp_options($nxLists['intake']) ?></select></div>
          </div>
        </div>
      </section>

      <!-- 2 PERSONAL -->
      <section class="step" data-step="personal" aria-label="<?= te('step_personal') ?>">
        <div class="group"><h3><?= te('personal_info') ?></h3>
          <div class="fields">
            <div class="field"><label for="fullName"><?= te('full_name_passport') ?><i>*</i></label>
              <input id="fullName" data-req data-label="<?= te('full_name') ?>" placeholder="<?= te('ph_full_name') ?>" autocomplete="name"><span class="msg"><?= te('msg_full_name') ?></span></div>
            <div class="field"><label for="dob"><?= te('dob') ?><i>*</i></label>
              <input id="dob" type="date" data-req data-label="<?= te('dob') ?>"><span class="msg"><?= te('msg_dob') ?></span></div>
            <div class="field"><label for="gender"><?= te('gender') ?><i>*</i></label>
              <select id="gender" data-req data-label="<?= te('gender') ?>"><option value=""><?= te('opt_select_gender') ?></option><option value="Female"><?= te('opt_female') ?></option><option value="Male"><?= te('opt_male') ?></option><option value="Other"><?= te('opt_other') ?></option></select><span class="msg"><?= te('msg_select') ?></span></div>
            <div class="field"><label for="nationality"><?= te('nationality') ?><i>*</i></label>
              <select id="nationality" data-req data-label="<?= te('nationality') ?>"><?= nxp_options($nxLists['nationality'], 'opt_select_nationality') ?></select><span class="msg"><?= te('msg_nationality') ?></span></div>
            <div class="field"><label for="passportNo"><?= te('passport_number') ?><i>*</i></label>
              <input id="passportNo" data-req data-label="<?= te('passport_number') ?>" placeholder="<?= te('ph_passport') ?>" autocomplete="off"><span class="msg"><?= te('msg_passport') ?></span></div>
            <div class="field"><label for="passportExp"><?= te('passport_expiry') ?><i>*</i></label>
              <input id="passportExp" type="date" data-req data-label="<?= te('passport_expiry') ?>"><span class="msg"><?= te('err_expiry') ?></span></div>
          </div>
        </div>
        <div class="group"><h3><?= te('family_info') ?></h3>
          <div class="fields">
            <div class="field"><label for="fatherName"><?= te('father_name') ?><i>*</i></label>
              <input id="fatherName" data-req data-label="<?= te('father_name') ?>" placeholder="<?= te('ph_father') ?>"><span class="msg"><?= te('msg_father') ?></span></div>
            <div class="field"><label for="motherName"><?= te('mother_name') ?><i>*</i></label>
              <input id="motherName" data-req data-label="<?= te('mother_name') ?>" placeholder="<?= te('ph_mother') ?>"><span class="msg"><?= te('msg_mother') ?></span></div>
          </div>
        </div>
      </section>

      <!-- 3 ACADEMIC -->
      <section class="step" data-step="academic" aria-label="<?= te('step_academic') ?>">
        <div class="group master-only" hidden><h3><?= te('bachelor_degree') ?></h3>
          <div class="fields">
            <div class="field"><label for="bUni"><?= te('university') ?><i>*</i></label><input id="bUni" data-req data-label="<?= te('lbl_b_uni') ?>" placeholder="<?= te('ph_university') ?>"><span class="msg"><?= te('msg_university') ?></span></div>
            <div class="field"><label for="bSubject"><?= te('degree_major') ?><i>*</i></label><input id="bSubject" data-req data-label="<?= te('lbl_b_subject') ?>" placeholder="<?= te('ph_degree') ?>"><span class="msg"><?= te('msg_degree') ?></span></div>
            <div class="field"><label for="bCgpa"><?= te('cgpa') ?><i>*</i></label><input id="bCgpa" data-req data-label="<?= te('lbl_b_cgpa') ?>" inputmode="decimal" placeholder="<?= te('ph_cgpa') ?>"><span class="msg"><?= te('msg_cgpa') ?></span></div>
            <div class="field"><label for="bYear"><?= te('passing_year') ?><i>*</i></label><input id="bYear" data-req data-label="<?= te('lbl_b_year') ?>" inputmode="numeric" placeholder="<?= te('ph_year') ?>"><span class="msg"><?= te('msg_year') ?></span></div>
          </div>
        </div>
        <div class="group"><h3><?= te('hsc_title') ?></h3>
          <div class="fields">
            <div class="field"><label for="hscInst"><?= te('institution') ?><i>*</i></label><input id="hscInst" data-req data-label="<?= te('lbl_hsc_inst') ?>" placeholder="<?= te('ph_college') ?>"><span class="msg"><?= te('msg_institution') ?></span></div>
            <div class="field"><label for="hscGpa"><?= te('gpa5') ?><i>*</i></label><input id="hscGpa" data-req data-label="<?= te('lbl_hsc_gpa') ?>" inputmode="decimal" placeholder="<?= te('ph_gpa') ?>"><span class="msg"><?= te('msg_gpa') ?></span></div>
            <div class="field"><label for="hscYear"><?= te('passing_year') ?><i>*</i></label><input id="hscYear" data-req data-label="<?= te('lbl_hsc_year') ?>" inputmode="numeric" placeholder="<?= te('ph_year') ?>"><span class="msg"><?= te('msg_year') ?></span></div>
          </div>
        </div>
        <div class="group"><h3><?= te('ssc_title') ?></h3>
          <div class="fields">
            <div class="field"><label for="sscInst"><?= te('institution') ?><i>*</i></label><input id="sscInst" data-req data-label="<?= te('lbl_ssc_inst') ?>" placeholder="<?= te('ph_school') ?>"><span class="msg"><?= te('msg_institution') ?></span></div>
            <div class="field"><label for="sscGpa"><?= te('gpa5') ?><i>*</i></label><input id="sscGpa" data-req data-label="<?= te('lbl_ssc_gpa') ?>" inputmode="decimal" placeholder="<?= te('ph_gpa') ?>"><span class="msg"><?= te('msg_gpa') ?></span></div>
            <div class="field"><label for="sscYear"><?= te('passing_year') ?><i>*</i></label><input id="sscYear" data-req data-label="<?= te('lbl_ssc_year') ?>" inputmode="numeric" placeholder="<?= te('ph_year') ?>"><span class="msg"><?= te('msg_year') ?></span></div>
          </div>
        </div>
        <div class="group"><h3><?= te('english_title') ?></h3>
          <div class="fields">
            <div class="field"><label for="ieltsScore"><?= te('ielts_band') ?><i>*</i></label><input id="ieltsScore" data-req data-label="<?= te('ielts_band') ?>" inputmode="decimal" placeholder="<?= te('ph_band') ?>"><span class="msg"><?= te('msg_band') ?></span></div>
            <div class="field"><label for="ieltsDate"><?= te('test_date') ?><i>*</i></label><input id="ieltsDate" type="date" data-req data-label="<?= te('lbl_ielts_date') ?>"><span class="msg"><?= te('msg_test_date') ?></span></div>
          </div>
        </div>
      </section>

      <!-- 4 DOCUMENTS -->
      <section class="step" data-step="documents" aria-label="<?= te('step_documents') ?>">
        <div class="docs" id="docsGrid"></div>
      </section>

      <!-- 5 ADDITIONAL -->
      <section class="step" data-step="additional" aria-label="<?= te('step_additional') ?>">
        <div class="group"><h3><?= te('additional_info') ?></h3>
          <div class="fields">
            <div class="field"><label for="heard"><?= te('heard') ?></label>
              <select id="heard" data-label="<?= te('lbl_heard') ?>"><?= nxp_options($nxLists['heard'], 'opt_select') ?></select></div>
            <div class="field"><label for="phone"><?= te('phone') ?></label>
              <input id="phone" data-label="<?= te('phone_label') ?>" inputmode="tel" placeholder="+880 1XXX XXXXXX" autocomplete="tel"></div>
            <div class="field wide"><label for="note"><?= te('note') ?></label>
              <textarea id="note" data-label="<?= te('lbl_note') ?>" placeholder="<?= te('ph_note') ?>"></textarea></div>
            <div class="field wide">
              <div class="check"><input type="checkbox" id="scholar" data-label="<?= te('lbl_scholar') ?>"><label for="scholar"><?= te('scholar') ?></label></div>
              <div class="check"><input type="checkbox" id="housing" data-label="<?= te('lbl_housing') ?>"><label for="housing"><?= te('housing') ?></label></div>
            </div>
          </div>
        </div>
      </section>

      <!-- 6 REVIEW -->
      <section class="step" data-step="review" aria-label="<?= te('step_review') ?>">
        <div class="issues" id="issues" hidden role="alert"></div>
        <div id="summary"></div>
        <div class="group"><h3><?= te('declaration') ?></h3>
          <div class="fields"><div class="field wide">
            <div class="check"><input type="checkbox" id="declare"><label for="declare"><?= te('declare_text') ?></label></div>
            <span class="hint"><?= te('declare_hint') ?></span>
          </div></div>
        </div>
      </section>

      <!-- 7 PAYMENT -->
      <section class="step" data-step="payment" aria-label="<?= te('step_payment') ?>">
        <div class="pay-grid">
          <div>
            <div class="group"><h3><?= te('pay_from') ?></h3>
              <div class="fields">
                <div class="field"><label for="country"><?= te('country') ?></label><select id="country"></select></div>
                <div class="field"><label for="currency"><?= te('pay_in') ?></label><select id="currency"></select></div>
              </div>
              <p class="hint" id="rateNote" style="margin:0;padding:0 14px 14px"></p>
            </div>
            <div class="group"><h3><?= te('cards') ?></h3>
              <div class="methods two" id="cardMethods" role="radiogroup" aria-label="<?= te('cards') ?>"></div>
            </div>
            <div class="group" id="walletGroup"><h3 id="walletTitle"></h3>
              <div class="methods two" id="walletMethods" role="radiogroup" aria-label="<?= te('mobile_wallet') ?>"></div>
              <p class="hint" id="walletNote" style="margin:0;padding:0 14px 14px"></p>
            </div>
            <p class="hint" id="noMethods" hidden style="color:var(--err)"><?= te('no_methods') ?></p>
            <p class="hint"><?= te('gateway_hint') ?></p>
          </div>
          <div class="group"><h3><?= te('fee_summary') ?></h3>
            <dl class="fee">
              <div><dt><?= te('fee_fixed') ?></dt><dd id="feeBase"></dd></div>
              <div><dt><?= te('exchange_rate') ?></dt><dd id="feeRate"></dd></div>
              <div><dt><?= te('pay_with') ?></dt><dd id="feeMethod"></dd></div>
              <div><dt><?= te('applicant') ?></dt><dd id="feeName"></dd></div>
              <div><dt><?= te('program') ?></dt><dd id="feeProg"></dd></div>
              <div class="total"><dt><?= te('you_pay') ?></dt><dd><span id="feeTotal"></span> <small id="feeCode" style="font-size:12px;color:var(--muted)"></small></dd></div>
            </dl>
            <p class="hint" style="margin:0;padding:0 14px 14px"><?= te('fee_hint') ?></p>
          </div>
        </div>
      </section>

    </form>

    <div class="foot" id="foot">
      <button class="btn" type="button" id="prev"><svg viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></svg><?= te('previous') ?></button>
      <span class="status" id="status" role="status"></span>
      <button class="btn primary" type="button" id="next"><span id="nextLabel"><?= te('save_next') ?></span><svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
    </div>
  </main>

  <aside class="side" aria-label="<?= te('progress_title') ?>">
    <section class="panel">
      <h3><?= te('progress_title') ?></h3>
      <div class="bar"><div id="barFill"></div></div>
      <div class="pct" id="pct"></div>
      <ol id="guide" style="padding-top:10px"></ol>
    </section>
    <section class="panel">
      <h3><?= te('checklist_title') ?></h3>
      <ul class="checklist" id="checklist"></ul>
    </section>
    <?php if ($nxEmail !== '' || $nxPhone !== ''): ?>
    <section class="panel">
      <h3><?= te('support_title') ?></h3>
      <div class="contact">
        <b><?= te('office_name') ?></b>
        <?php if ($nxEmail !== ''): ?><p><?= te('email_label') ?>: <a href="mailto:<?= nxp_e($nxEmail) ?>"><?= nxp_e($nxEmail) ?></a></p><?php endif; ?>
        <?php if ($nxPhone !== ''): ?><p><?= te('phone_label') ?>: <a href="tel:<?= nxp_e(preg_replace('/[^\d+]/', '', $nxPhone)) ?>"><?= nxp_e($nxPhone) ?></a></p><?php endif; ?>
      </div>
    </section>
    <?php endif; ?>
  </aside>

</div>
</div>
</div>
<div class="viewer" id="viewer" hidden role="dialog" aria-modal="true" aria-labelledby="viewerTitle">
  <div class="viewer-card">
    <div class="viewer-head"><div class="t"><b id="viewerTitle"></b><small id="viewerMeta"></small></div>
      <a id="viewerOpen" href="#" target="_blank" rel="noopener"><?= te('open_new_tab') ?></a>
      <button class="btn" type="button" id="viewerClose"><?= te('close') ?></button></div>
    <div class="viewer-body" id="viewerBody"></div>
  </div>
</div>
<div id="toast" role="status"></div>

<!-- Page data from the database; the PHP backend (api.php) answers every portal call -->
<script>
window.NX_CONFIG = <?= json_encode($nxConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.NXT = window.NX_CONFIG.texts;
window.NEXORA_API_BASE = 'api.php?r=';
/* language switcher: same as the website (set-language.php), then reload */
document.querySelectorAll('[data-lang-pick]').forEach(function (s) {
  s.addEventListener('change', function () {
    fetch('../set-language.php', {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'lang=' + encodeURIComponent(s.value)})
      .then(function () { location.reload(); });
  });
});
</script>
<script src="api.js"></script>
<script>
(function(){
  /* Texts, programs and document slots come from the database (see index.php) */
  var C=window.NX_CONFIG||{},T=window.NXT||{};
  function F(s,o){return String(s==null?'':s).replace(/\{(\w+)\}/g,function(m,k){return o&&o[k]!==undefined?o[k]:m})}
  var STEPS=['program','personal','academic','documents','additional','review','payment'].map(function(id){return {id:id,label:T['step_'+id]||id,sub:T['step_'+id+'_sub']||''}});
  var PROGRAMS=C.programs||{bachelor:[],master:[]};
  var ICON={
    id:'<rect x="5" y="3" width="14" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M9 17h6"/>',
    cap:'<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
    file:'<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
    user:'<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    award:'<circle cx="12" cy="9" r="5"/><path d="M9 13l-2 8 5-3 5 3-2-8"/>',
    users:'<circle cx="9" cy="8" r="3.5"/><circle cx="17" cy="9" r="2.5"/><path d="M2 20c0-4 3-6 7-6s7 2 7 6M16 14c3 0 6 1.5 6 5"/>'
  };
  var CLOUD='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18a4 4 0 010-8 5 5 0 019.6-1A4.5 4.5 0 0117 18"/><path d="M12 12v7M9 15l3-3 3 3"/></svg>';
  var CHECK='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>';
  var DOCS=C.docs||[];
  var GUIDE=[T.guide_1,T.guide_2,T.guide_3,T.guide_4,T.guide_5].filter(Boolean);

  var $=function(s,r){return (r||document).querySelector(s)};
  var $$=function(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s))};
  var files={};            // docId -> {name,size}
  var visited={};          // stepId -> true
  var submitted=false;
  var pending='',pendingWarn=false;
  var cur='program';
  var form=$('#form');

  /* ---------- storage (best effort) ---------- */
  var KEY='nexora-draft';
  function save(){try{var o={};$$('input,select,textarea',form).forEach(function(e){if(!e.id||e.type==='file')return;o[e.id]=e.type==='checkbox'?e.checked:e.value});localStorage.setItem(KEY,JSON.stringify(o))}catch(e){}}
  function restore(){try{var o=JSON.parse(localStorage.getItem(KEY)||'{}');Object.keys(o).forEach(function(k){var e=document.getElementById(k);if(!e)return;if(e.type==='checkbox')e.checked=!!o[k];else e.value=o[k]})}catch(e){}}

  /* ---------- helpers ---------- */
  function isMaster(){var e=$('#admType');return !!e&&e.value==='master'}
  function toast(t){var el=$('#toast');el.textContent=t;el.classList.add('show');clearTimeout(toast.t);toast.t=setTimeout(function(){el.classList.remove('show')},2600)}
  function stepIndex(id){for(var i=0;i<STEPS.length;i++)if(STEPS[i].id===id)return i;return 0}
  function activeDocs(){return DOCS.filter(function(d){return !d.master||isMaster()})}
  function fieldsOf(id){return $$('[data-req]',$('[data-step="'+id+'"]')).filter(function(e){return !e.closest('[hidden]')})}
  function missing(id){
    var out=[];
    if(id==='documents'){activeDocs().forEach(function(d){if(d.req&&!files[d.id])out.push({label:d.label,doc:d.id})})}
    else fieldsOf(id).forEach(function(e){if(!String(e.value).trim())out.push({label:e.getAttribute('data-label'),el:e})});
    return out;
  }
  function stepDone(id){if(id==='payment')return paid;if(id==='additional'||id==='review')return !!visited[id];return !!visited[id]&&missing(id).length===0}
  function fmtSize(n){return n>1048576?(n/1048576).toFixed(1)+' MB':Math.max(1,Math.round(n/1024))+' KB'}

  /* ---------- rendering ---------- */
  function renderStepper(){
    var ol=$('#stepList');ol.innerHTML='';
    STEPS.forEach(function(s,i){
      var li=document.createElement('li');var b=document.createElement('button');
      b.type='button';b.className='step-btn'+(stepDone(s.id)?' done':'');
      if(s.id===cur)b.setAttribute('aria-current','step');
      b.innerHTML='<span class="dot"><span>'+(i+1)+'</span>'+CHECK+'</span><span>'+s.label+'</span>';
      b.addEventListener('click',function(){go(s.id)});
      li.appendChild(b);ol.appendChild(li);
    });
  }
  function renderDocs(){
    var g=$('#docsGrid');g.innerHTML='';
    activeDocs().forEach(function(d,i){
      var f=files[d.id];
      var el=document.createElement('div');el.className='doc'+(f?' has':'');el.dataset.doc=d.id;
      el.innerHTML='<h4>'+(i+1)+'. '+esc(d.label)+(d.req?'<i>*</i>':'<em>'+esc(T.optional)+'</em>')+'<span class="attached">&#10003; '+esc(T.attached)+'</span></h4>'+
        '<div class="doc-body"><div class="doc-icon"><svg viewBox="0 0 24 24" aria-hidden="true">'+ICON[d.icon]+'</svg></div>'+
        '<button type="button" class="drop" aria-label="'+esc((f?T.replace:T.upload)+': '+d.label)+'">'+(f?CHECK:CLOUD)+
        '<span><strong>'+(f?esc(f.name):esc(T.drop_hint))+'</strong><small>'+(f?(f.type==='application/pdf'?'PDF':'JPG')+' &middot; '+fmtSize(f.size)+' &middot; '+esc(T.uploaded):esc(T.file_rule))+'</small></span></button>'+
        '<input type="file" accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" tabindex="-1"></div>'+
        '<div class="doc-actions"><button type="button" class="view">'+esc(T.view_file)+'</button><button type="button" class="replace">'+esc(T.replace)+'</button><button type="button" class="remove">'+esc(T.remove)+'</button></div>'+
        '<div class="err">'+(d.req?esc(T.doc_required):'')+'</div>';
      var inp=$('input',el),drop=$('.drop',el);
      drop.addEventListener('click',function(){inp.click()});
      $('.replace',el).addEventListener('click',function(){inp.click()});
      $('.view',el).addEventListener('click',function(){openViewer(d.id)});
      inp.addEventListener('change',function(){if(inp.files[0])setFile(d.id,inp.files[0],el)});
      ['dragenter','dragover'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.add('over')})});
      ['dragleave','drop'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.remove('over')})});
      drop.addEventListener('drop',function(e){var f2=e.dataTransfer&&e.dataTransfer.files[0];if(f2)setFile(d.id,f2,el)});
      $('.remove',el).addEventListener('click',function(){
        API.deleteDocument(d.id).catch(function(){}).then(function(){
          if(files[d.id]&&files[d.id].blob)URL.revokeObjectURL(files[d.id].url);
          delete files[d.id];renderDocs();refresh();
        });
      });
      g.appendChild(el);
    });
  }
  function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
  function setFile(id,f,el){
    var err=$('.err',el);
    function fail(t){el.classList.add('bad');el.classList.remove('has');err.textContent=t}
    el.classList.remove('bad');
    var okType=/\.(pdf|jpe?g)$/i.test(f.name)||/^(application\/pdf|image\/jpeg)$/.test(f.type);
    if(!okType)return fail(T.err_type);
    if(f.size===0)return fail(T.err_empty);
    if(f.size>5*1048576)return fail(T.err_size);
    err.textContent='';el.querySelector('.drop strong').textContent=F(T.checking,{name:f.name});
    /* look at the first bytes so a renamed or damaged file is caught before it is sent */
    f.slice(0,8).arrayBuffer().then(function(buf){
      var b=new Uint8Array(buf),pdf=b[0]===0x25&&b[1]===0x50&&b[2]===0x44&&b[3]===0x46,jpg=b[0]===0xFF&&b[1]===0xD8&&b[2]===0xFF;
      if(!pdf&&!jpg)throw new Error(T.err_fake);
      return API.uploadDocument(id,f).then(function(){
        if(files[id]&&files[id].blob)URL.revokeObjectURL(files[id].url);
        files[id]={name:f.name,size:f.size,type:pdf?'application/pdf':'image/jpeg',url:URL.createObjectURL(f),blob:true};
        renderDocs();refresh();
      });
    }).catch(function(er){renderDocs();var e2=$('[data-doc="'+id+'"]');e2.classList.add('bad');$('.err',e2).textContent=er.message});
  }
  /* file viewer: the student can open what they attached and check it is the right file */
  function openViewer(id){
    var f=files[id];if(!f)return;
    var d=DOCS.filter(function(x){return x.id===id})[0];
    $('#viewerTitle').textContent=(d?d.label+': ':'')+f.name;
    $('#viewerMeta').textContent=(f.type==='application/pdf'?'PDF':'JPG')+' \u00b7 '+fmtSize(f.size)+' \u00b7 '+T.attached;
    $('#viewerOpen').href=f.url;
    var body=$('#viewerBody');body.innerHTML='';
    if(f.type==='application/pdf'){var fr=document.createElement('iframe');fr.src=f.url;fr.title=f.name;body.appendChild(fr)}
    else{var im=document.createElement('img');im.src=f.url;im.alt=f.name;body.appendChild(im)}
    $('#viewer').hidden=false;$('#viewerClose').focus();
  }
  function closeViewer(){$('#viewer').hidden=true;$('#viewerBody').innerHTML=''}
  $('#viewerClose').addEventListener('click',closeViewer);
  $('#viewer').addEventListener('click',function(e){if(e.target===this)closeViewer()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!$('#viewer').hidden)closeViewer()});
  function renderChecklist(){
    var ul=$('#checklist');ul.innerHTML='';
    activeDocs().forEach(function(d){
      var li=document.createElement('li');li.className=files[d.id]?'ok':'';
      li.innerHTML='<span class="box">'+CHECK+'</span><span>'+esc(d.label)+(d.req?'':' '+esc(T.optional))+'</span>';ul.appendChild(li);
    });
  }
  function renderProgress(){
    var total=0,done=0;
    STEPS.slice(0,4).forEach(function(s){
      if(s.id==='documents'){activeDocs().forEach(function(d){if(d.req){total++;if(files[d.id])done++}})}
      else fieldsOf(s.id).forEach(function(e){total++;if(String(e.value).trim())done++});
    });
    var p=total?Math.round(done/total*100):0;
    $('#barFill').style.width=p+'%';$('#pct').textContent=F(T.progress_line,{p:p,done:done,total:total});
  }
  function renderSummary(){
    var box=$('#summary');box.innerHTML='';
    STEPS.slice(0,5).forEach(function(s){
      var g=document.createElement('div');g.className='group';
      var h=document.createElement('h3');h.innerHTML='<button type="button" class="edit">'+esc(T.edit)+'</button>'+esc(s.label);
      $('.edit',h).addEventListener('click',function(){go(s.id)});
      g.appendChild(h);
      var dl=document.createElement('dl');dl.className='sum';
      if(s.id==='documents'){
        activeDocs().forEach(function(d){
          var f=files[d.id],r=row(d.label,f?f.name:'',d.req);
          if(f){var b=document.createElement('button');b.type='button';b.className='link-btn';b.textContent=T.view;b.style.marginLeft='10px';b.addEventListener('click',function(){openViewer(d.id)});$('dd',r).appendChild(b)}
          dl.appendChild(r);
        });
      }else{
        $$('input,select,textarea',$('[data-step="'+s.id+'"]')).filter(function(e){return e.getAttribute('data-label')&&!e.closest('[hidden]')}).forEach(function(e){
          var v=e.type==='checkbox'?(e.checked?T.yes:T.no):(e.tagName==='SELECT'?(e.selectedIndex>=0&&e.value?e.options[e.selectedIndex].text:''):e.value.trim());
          dl.appendChild(row(e.getAttribute('data-label'),v,e.hasAttribute('data-req')));
        });
      }
      g.appendChild(dl);box.appendChild(g);
    });
    function row(k,v,req){var d=document.createElement('div');d.innerHTML='<dt>'+esc(k)+'</dt><dd'+(v?'':' class="empty"')+'>'+(v?esc(v):esc(req?T.missing:T.not_provided))+'</dd>';return d}
  }
  function allMissing(){
    var out=[];STEPS.slice(0,4).forEach(function(s){missing(s.id).forEach(function(m){m.step=s.id;out.push(m)})});return out;
  }
  function renderIssues(show){
    var box=$('#issues');var m=allMissing();
    if(!show||!m.length){box.hidden=true;box.innerHTML='';return}
    box.hidden=false;
    box.innerHTML='<b>'+esc(F(T.items_missing,{n:m.length}))+'</b><ul></ul>';
    m.forEach(function(x){var li=document.createElement('li');li.innerHTML=esc(x.label)+' &middot; <button type="button">'+esc(STEPS[stepIndex(x.step)].label)+'</button>';
      $('button',li).addEventListener('click',function(){go(x.step)});$('ul',box).appendChild(li)});
  }
  function showErrors(id){
    if(id==='documents'){$$('.doc').forEach(function(el){el.classList.toggle('invalid',!files[el.dataset.doc]&&(DOCS.filter(function(d){return d.id===el.dataset.doc})[0].req===1))})}
    else fieldsOf(id).forEach(function(e){e.closest('.field').classList.toggle('invalid',!String(e.value).trim())});
  }

  /* ---------- navigation ---------- */
  function go(id){if(location.hash.slice(1)===id)show(id);else location.hash=id}
  function show(id){
    if(stepIndex(id)<0)id='program';
    if(id==='payment'&&(allMissing().length||!$('#declare').checked)){id='review';if(location.hash.slice(1)==='payment')history.replaceState(null,'','#review')}
    var prev=cur;if(prev!==id&&!submitted){visited[prev]=true}
    cur=id;visited[id]=visited[id]||false;
    $$('.step').forEach(function(s){s.classList.toggle('active',s.dataset.step===id)});
    var i=stepIndex(id),s=STEPS[i];
    $('#pageSub').textContent=s.sub;
    $('#pageTitle').textContent=(id==='program'||id==='personal')?(isMaster()?T.title_master:T.title_bachelor):s.label;
    $('#prev').style.visibility=i===0?'hidden':'visible';
    $('#nextLabel').textContent=id==='payment'?T.pay_now:T.save_next;$('#next').disabled=false;
    $('#status').textContent=pending;$('#status').className='status'+(pending&&pendingWarn?' warn':'');
    pending='';pendingWarn=false;
    if(id==='review'){renderSummary();renderIssues(true)}
    if(id==='payment'){renderPay();API.ratesReady.then(function(){if(cur==='payment')renderPay()})}
    refresh();
    window.scrollTo({top:0,behavior:'auto'});
  }
  function refresh(){renderStepper();renderChecklist();renderProgress();if(cur==='review'){renderSummary();renderIssues(true)}}

  function next(){
    var i=stepIndex(cur);save();
    if(cur==='review')return submit();
    if(cur==='payment')return pay();
    visited[cur]=true;showErrors(cur);
    var m=missing(cur);
    pending=m.length?F(T.saved_missing,{step:i+1,n:m.length}):T.saved;
    pendingWarn=m.length>0;
    go(STEPS[i+1].id);
  }
  function submit(){
    var m=allMissing(),st=$('#status');
    renderIssues(true);
    if(m.length){st.textContent=T.complete_missing;st.className='status warn';return}
    if(!$('#declare').checked){st.textContent=T.tick_declaration;st.className='status warn';return}
    st.textContent=T.saving_application;st.className='status';
    API.submitApplication(collect()).then(function(){visited.review=true;go('payment')}).catch(function(er){st.textContent=er.message;st.className='status warn'});
  }

  /* ---------- payment ---------- */
  /* The fee (USD 50), rates, countries and wallets live in api.js. The server recomputes the amount and checks the method; it never trusts the browser. */
  var NATIONALITY_COUNTRY={Bangladeshi:'BD',Indian:'IN',Nepalese:'NP',Pakistani:'PK','Sri Lankan':'LK'};
  var country=null,currency='USD',method='visa',paid=false,enabled=null,methodsAsked=false;
  function ctry(){var L=API.COUNTRIES;for(var i=0;i<L.length;i++)if(L[i].code===country)return L[i];return L[L.length-1]}
  function on(id){return enabled===null||enabled.indexOf(id)>-1}
  function wcur(id){var w=API.WALLETS[id];return w?(w.cur||ctry().cur):null}
  function pickCountry(code){
    country=code;var c=ctry();if(API.RATES[c.cur])currency=c.cur;
    if(API.WALLETS[method]&&c.wallets.indexOf(method)<0)method='visa';
  }
  function mbtn(id,name,sub,badge){
    var b=document.createElement('button');b.type='button';b.className='method';b.setAttribute('role','radio');b.setAttribute('aria-checked',id===method?'true':'false');
    b.innerHTML='<span class="radio"></span><span><b>'+esc(name)+'</b><small>'+esc(sub)+'</small></span>'+(badge?'<span class="badge">'+esc(badge)+'</span>':'');
    b.addEventListener('click',function(){method=id;var wc=wcur(id);if(wc&&API.RATES[wc])currency=wc;renderPay()});
    return b;
  }
  function renderPay(){
    if(!country)pickCountry(NATIONALITY_COUNTRY[$('#nationality').value]||'XX');
    if(!methodsAsked){methodsAsked=true;API.paymentMethods().then(function(r){enabled=r.enabled||null;renderPay()}).catch(function(){})}
    var c=ctry();
    var cs=$('#country');if(!cs.options.length){API.COUNTRIES.forEach(function(x){var o=document.createElement('option');o.value=x.code;o.textContent=x.name;cs.appendChild(o)})}
    cs.value=country;
    var sel=$('#currency');if(!sel.options.length){Object.keys(API.RATES).forEach(function(k){var o=document.createElement('option');o.value=k;o.textContent=k+' - '+API.NAMES[k];sel.appendChild(o)})}
    /* a wallet only pays in its own currency */
    var wc=wcur(method);if(wc&&wc!==currency)method='visa';
    /* fall back to something that is switched on */
    var cards=API.CARDS.filter(function(m){return on(m.id)}),wallets=c.wallets.filter(on);
    if(!on(method)||(!API.WALLETS[method]&&!cards.some(function(m){return m.id===method}))){method=cards.length?cards[0].id:(wallets[0]||'')}
    sel.value=currency;
    var f=API.fee(currency),rt=f.rate.toLocaleString('en',{maximumFractionDigits:4});
    var ri=API.ratesInfo(),when='';if(ri.updated&&!isNaN(new Date(ri.updated))){try{when=new Date(ri.updated).toLocaleString(C.lang||'en',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'})}catch(e){}}
    $('#rateNote').textContent=(currency==='USD'?F(T.fee_usd_line,{fee:API.FEE_USD}):F(T.fee_rate_line,{fee:API.FEE_USD,rate:rt,cur:currency}))+' '+(ri.live?(when?F(T.rate_live_date,{date:when}):T.rate_live):T.rate_approx);
    $('#feeBase').textContent=f.usdText;
    $('#feeRate').textContent=currency==='USD'?'1 USD = 1 USD':'1 USD = '+rt+' '+currency;
    $('#feeTotal').textContent=f.text;$('#feeCode').textContent=currency;
    $('#feeName').textContent=$('#fullName').value.trim()||T.not_provided;
    $('#feeProg').textContent=$('#program').selectedIndex>=0?$('#program').options[$('#program').selectedIndex].text:'';
    $('#feeMethod').textContent=method?API.methodName(method):T.not_selected;
    var cb=$('#cardMethods');cb.innerHTML='';cards.forEach(function(m){cb.appendChild(mbtn(m.id,m.name,m.sub))});
    $('#cardMethods').parentNode.hidden=!cards.length;
    var wb=$('#walletMethods');wb.innerHTML='';
    $('#walletTitle').textContent=F(T.wallets_in,{country:c.name});
    wallets.forEach(function(id){wb.appendChild(mbtn(id,API.WALLETS[id].name,T.mobile_wallet,wcur(id)))});
    $('#walletNote').textContent=wallets.length?F(T.wallet_note,{cur:wcur(wallets[0])||c.cur}):'';
    $('#walletGroup').hidden=!wallets.length;
    $('#noMethods').hidden=!!(cards.length||wallets.length);
    if(cur==='payment')$('#next').disabled=!method;
  }
  function pay(){
    var st=$('#status'),btn=$('#next');
    btn.disabled=true;st.textContent=T.connecting;st.className='status';
    API.createCheckout({currency:currency,method:method,country:country}).then(function(r){
      if(r.url){location.href=r.url;return}   /* live: hosted gateway page, which returns here with ?session_id=... */
      done(r);
    }).catch(function(er){btn.disabled=false;st.textContent=er.message;st.className='status warn'});
  }
  function done(r){
    paid=true;submitted=true;
    var mname=API.methodName(r.method);
    try{localStorage.removeItem(KEY)}catch(e){}
    var amt=API.money(r.currency,r.amount);
    var paidOn='';try{paidOn=new Date(r.paidAt||Date.now()).toLocaleDateString(C.lang||'en',{day:'2-digit',month:'short',year:'numeric'})}catch(e){}
    $('#mainPanel').innerHTML='<div class="done-card"><div class="tick">'+CHECK+'</div><h1>'+esc(T.done_title)+'</h1><p>'+esc(T.done_ref)+'</p><code>'+esc(r.ref||'')+'</code>'+
      '<dl class="fee" style="max-width:360px;margin:8px auto 0;text-align:left"><div><dt>'+esc(T.amount_paid)+'</dt><dd>'+esc(amt)+(amt.indexOf(r.currency)<0?' '+esc(r.currency):'')+'</dd></div><div><dt>'+esc(T.method)+'</dt><dd>'+esc(mname)+'</dd></div><div><dt>'+esc(T.date)+'</dt><dd>'+esc(paidOn)+'</dd></div></dl>'+
      '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:18px">'+
      (isMaster()?'':'<a class="btn primary" href="exam.php" style="text-decoration:none">'+esc(T.exam_go||'Go to Entrance Exam')+'</a>')+
      '<button class="btn" type="button" id="again">'+esc(T.back_start)+'</button></div></div>';
    $('#again').addEventListener('click',function(){location.hash='program';location.reload()});
    STEPS.forEach(function(s){visited[s.id]=true});renderStepper();
  }
  function collect(){var o={};$$('input,select,textarea',form).forEach(function(e){if(e.id&&e.type!=='file')o[e.id]=e.type==='checkbox'?e.checked:e.value});o.documents=Object.keys(files);return o}

  /* ---------- program / type switching ---------- */
  function fillPrograms(){
    var sel=$('#program'),keep=sel.value;sel.innerHTML='';
    var list=PROGRAMS[$('#admType').value]||[];
    list.forEach(function(p){var o=document.createElement('option');o.textContent=p.l;o.value=p.v;sel.appendChild(o)});
    if(keep&&list.some(function(p){return p.v===keep}))sel.value=keep;
  }
  function applyType(){
    fillPrograms();
    $$('.master-only').forEach(function(e){e.hidden=!isMaster()});
    renderDocs();
  }

  /* ---------- wiring ---------- */
  $('#admType').addEventListener('change',function(){applyType();if(cur==='program')$('#pageTitle').textContent=isMaster()?T.title_master:T.title_bachelor;save();refresh()});
  form.addEventListener('input',function(e){
    var f=e.target.closest('.field');if(f&&String(e.target.value).trim())f.classList.remove('invalid');
    save();renderProgress();renderStepper();
  });
  form.addEventListener('submit',function(e){e.preventDefault()});
  $('#currency').addEventListener('change',function(){currency=this.value;renderPay()});
  $('#country').addEventListener('change',function(){pickCountry(this.value);renderPay()});
  $('#next').addEventListener('click',next);
  $('#prev').addEventListener('click',function(){var i=stepIndex(cur);if(i>0)go(STEPS[i-1].id)});
  $$('[data-demo]').forEach(function(b){b.addEventListener('click',function(){var t=b.getAttribute('data-demo');toast(t.length>12?t:t+' is not part of this prototype')})});
  var started=false;
  window.addEventListener('hashchange',function(){if(started&&!submitted)show(location.hash.slice(1))});

  var ol=$('#guide');GUIDE.forEach(function(t){var li=document.createElement('li');li.textContent=t;ol.appendChild(li)});
  function start(user){
    KEY='nexora-draft-'+user.passport;
    restore();applyType();
    [['fullName',user.name],['passportNo',user.passport],['passportExp',user.expiry]].forEach(function(p){
      var e=$('#'+p[0]);e.value=p[1];e.readOnly=true;e.classList.add('locked');e.title=T.locked_field;
    });
    started=true;
    API.listDocuments().then(function(r){
      (r.docs||[]).forEach(function(x){files[x.id]={name:x.name,size:x.size,type:x.type,url:API.documentUrl(x.id)}});
      renderDocs();refresh();
    }).catch(function(){});
    show(location.hash.slice(1)||'program');
  }
  window.NexoraPortal={start:start,completePayment:function(r){done(r)}};
})();

(function(){var i=document.getElementById('logoImg'),s=document.getElementById('logoSlot');
if(!i||!s)return;function ok(){if(i.naturalWidth>0)s.classList.add('has-logo')}
i.addEventListener('load',ok);if(i.complete)ok()})();
</script>
<script src="auth.js"></script>

</body>
</html>
