<?php
require_once __DIR__ . '/admin/config.php';
require_once __DIR__ . '/result-api.php';
include("includes/language.php");
$nxrLevel = 'UG';
$nxrDepts = []; $nxrSessions = []; $nxrSemCount = 12;
try {
    $nxrCodes = array_keys(array_filter(nxr_programs(), fn($p) => $p[1] === $nxrLevel));
    foreach (nxr_q("SELECT DISTINCT department_id, program FROM department_curriculum_semesters") as $r) {
        if (in_array($r['program'], $nxrCodes, true)) { $nxrDepts[$r['department_id']] = nxr_dept_label($r['department_id'], nxr_lang()); }
    }
    $nxrSemCount = nxr_semester_count($nxrLevel);
    $nxrSessions = nxr_sessions($nxrLevel);
} catch (Throwable $e) {
    error_log('[result page] ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="<?= nxr_h(nxr_lang()) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= nxr_e('university_name', 'Nexora University') ?> | <?= nxr_e('rp_page_title_ug', 'Undergraduate Result') ?></title>
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.png">
    <!-- animate css -->
    <link rel="stylesheet" href="assets/css/plugins/animate.min.css">
    <!-- fontawesome 6.4.2 -->
    <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css">
    <!-- Reacthemes Icon Css -->
    <link rel="stylesheet" href="assets/fonts/css/rt_icon.css">
    <!-- bootstrap min css -->
    <link rel="stylesheet" href="assets/css/vendor/bootstrap.min.css">
    <!-- swiper Css 10.2.0 -->
    <link rel="stylesheet" href="assets/css/plugins/swiper.min.css">
    <!-- Bootstrap 5.0.2 -->
    <link rel="stylesheet" href="assets/css/vendor/magnific-popup.css">
    <!-- metismenu scss -->
    <link rel="stylesheet" href="assets/css/vendor/metismenu.css">
    <!-- nice select js -->
    <link rel="stylesheet" href="assets/css/plugins/nice-select.css">
    <link rel="stylesheet" href="assets/css/plugins/jquery-ui.css">
    <!-- custom style css -->
    <link rel="stylesheet" href="assets/css/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Bengali:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style id="nxr-i18n-style">
/* Other languages: suitable fonts, no letter-spacing / forced capitals (they break Bengali letters) */
html[lang="bn"] .rp-section, html[lang="bn"] .transcript-sheet, html[lang="bn"] .rp-section .result-title, html[lang="bn"] .transcript-uni, html[lang="bn"] .transcript-doc-title { font-family: "Noto Sans Bengali", "Hind Siliguri", "Segoe UI", Inter, sans-serif; }
html[lang="bn"] .rp-section .rp-top em, html[lang="bn"] .rp-section .rp-top strong, html[lang="bn"] .rp-section .rp-chip, html[lang="bn"] .rp-section .rp-group,
html[lang="bn"] .rp-section .result-field label, html[lang="bn"] .rp-section .result-btn, html[lang="bn"] .transcript-dept, html[lang="bn"] .transcript-sum-label,
html[lang="bn"] .transcript-table thead th, html[lang="bn"] .transcript-section-head h3, html[lang="bn"] .rp-section .rp-body .result-title { letter-spacing: 0; text-transform: none; }
html[lang="ru"] .rp-section .rp-top em, html[lang="ru"] .rp-section .rp-group, html[lang="ru"] .rp-section .result-field label, html[lang="ru"] .transcript-dept, html[lang="ru"] .transcript-sum-label { letter-spacing: .06em; }
html[lang="ru"] .rp-section .result-btn, html[lang="fr"] .rp-section .result-btn, html[lang="es"] .rp-section .result-btn { letter-spacing: .03em; }
.rp-section .result-tab .rt-txt b, .rp-section .result-tab .rt-txt small { overflow-wrap: anywhere; }
</style>
<style id="scoped-transcript-style">
.transcript-wrap{margin-top:32px}
.transcript-wrap *{box-sizing:border-box}
.transcript-sheet{max-width:980px;margin:0 auto;background:#fff;border:1px solid #e9edf3;box-shadow:0 12px 28px rgba(17,24,39,.08);border-radius:14px;overflow:hidden;color:#111827;font-family:Inter,Arial,sans-serif}
.transcript-toolbar{display:flex;justify-content:flex-end;gap:10px;padding:16px;border-bottom:1px solid #e9edf3;background:#fbfcfe}
.transcript-btn{border:none;border-radius:10px;padding:11px 18px;font-weight:700;font-size:14px;cursor:pointer;display:block;align-items:center;gap:8px;color:#fff}
.transcript-btn-print{background:#1f2937}.transcript-btn-pdf{background:#b10f2e}
.transcript-area{padding:28px 34px 30px}
.transcript-header{text-align:center;border-bottom:1px solid #d7dce5;padding-bottom:18px;margin-bottom:18px}
.transcript-crest{width:88px;height:88px;margin:0 auto 8px;display:block}
.transcript-uni{font-family:"Cormorant Garamond",serif;font-size:34px;line-height:1;font-weight:700;letter-spacing:.2px;margin:0;color:#0f172a}
.transcript-dept{margin:8px 0 0;font-weight:700;color:#7a1026;letter-spacing:.12em;text-transform:uppercase;font-size:12px}
.transcript-contact{margin:10px 0 0;color:#4b5563;font-size:14px;line-height:1.7}
.transcript-doc-title{margin:16px 0 0;font-family:"Cormorant Garamond",serif;font-size:30px;font-weight:700;color:#111827}
.transcript-subnote{margin:4px 0 0;color:#6b7280;font-size:13px}
.transcript-student-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px 24px;margin:18px 0 12px;padding:16px 0 8px}
.transcript-meta{display:flex;gap:8px;line-height:1.55;min-height:28px}
.transcript-meta-k{min-width:170px;font-weight:800;color:#111827}
.transcript-meta-v{color:#1f2937;font-weight:500}
.transcript-rule{border-top:1px solid #d7dce5;margin:10px 0 16px}
.transcript-section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:16px 0 10px}
.transcript-section-head h3{margin:0;font-size:18px;font-weight:800;letter-spacing:.02em}
.transcript-badge{display:inline-flex;align-items:center;gap:8px;border:1px solid #d7dce5;background:#f8fafc;border-radius:999px;padding:7px 12px;font-size:12px;font-weight:800;color:#374151}
.transcript-sem-block{border:1px solid #e9edf3;border-radius:12px;overflow:hidden;margin-top:14px}
.transcript-sem-top{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 16px;background:#fafbfd;border-bottom:1px solid #e9edf3;flex-wrap:wrap}
.transcript-sem-title{font-weight:900;font-size:18px}
.transcript-sem-meta{display:flex;gap:10px;flex-wrap:wrap}
.transcript-table{width:100%;border-collapse:collapse;margin:0}
.transcript-table thead th{background:#fff;color:#111827;font-size:13px;font-weight:800;letter-spacing:.02em;padding:12px 14px;border-bottom:1px solid #d7dce5;text-align:left;white-space:nowrap}
.transcript-table tbody td{padding:12px 14px;border-bottom:1px solid #e9edf3;font-size:14px;vertical-align:top}
.transcript-table tbody tr:last-child td{border-bottom:none}
.transcript-num{text-align:center}
.transcript-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:18px}
.transcript-sum-box{border:1px solid #d7dce5;border-radius:12px;padding:14px;text-align:center;background:#fcfcfd}
.transcript-sum-label{font-size:12px;color:#6b7280;font-weight:700;margin-bottom:6px;text-transform:uppercase;letter-spacing:.06em}
.transcript-sum-value{font-size:32px;font-weight:900;color:#7a1026;line-height:1}
.transcript-footer{margin-top:18px;border-top:1px solid #d7dce5;padding-top:12px;display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap;color:#4b5563;font-size:12px}
.transcript-sign{min-width:240px;text-align:right}
.transcript-sign-line{border-top:1px solid #111827;margin-top:34px;padding-top:6px;font-weight:700;color:#111827}
@media (max-width:900px){.transcript-student-grid,.transcript-summary{grid-template-columns:1fr 1fr}.transcript-meta-k{min-width:140px}}
@media (max-width:640px){.transcript-area{padding:20px 16px 22px}.transcript-student-grid,.transcript-summary{grid-template-columns:1fr}.transcript-toolbar{justify-content:center}.transcript-uni{font-size:28px}.transcript-doc-title{font-size:24px}.transcript-meta{flex-direction:column;gap:2px}.transcript-meta-k{min-width:auto}}
@media print{.transcript-toolbar{display:none!important}.transcript-sheet{box-shadow:none;border:none;border-radius:0}.transcript-sem-block,.transcript-summary{break-inside:avoid}}

/* =========================
   NAV + HEADER FIX
========================= */
.header__wrapper {
    align-items: center;
}

.navigation__menu > ul {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 50px;
}

.navigation__menu--item__link {
    white-space: nowrap;
    font-size: 15px;
}

.translate__lang ul li a {
    white-space: nowrap;
}

/* =========================
   SUBMENU BASE STYLE
========================= */
.navigation__menu,
.navigation__menu > ul,
.navigation__menu > ul > li,
.submenu.sub__style li {
    position: relative;
}

.submenu.sub__style {
    min-width: 260px;
    width: max-content;
    white-space: nowrap;
    background: #fff !important;
    z-index: 9999;
    padding: 14px 0;
    box-shadow: none !important;
}

.submenu.sub__style li {
    min-width: 100%;
    background: #fff !important;
}

.submenu.sub__style li a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    white-space: nowrap;
    background: transparent !important;
    box-shadow: none !important;
    text-shadow: none !important;
    filter: none !important;
}

/* =========================
   LEVEL POSITIONING
========================= */
.navigation__menu > ul > li > .submenu.sub__style {
    position: absolute;
    top: 100%;
    left: 0;
}

.submenu.sub__style li > .submenu.sub__style {
    position: absolute;
    left: 100%;
    top: -2px;
}

.submenu.sub__style li > .submenu.sub__style li > .submenu.sub__style {
    left: 100%;
    top: -2px;
}

/* =========================
   REMOVE THEME EXTRA EFFECT
========================= */
.submenu.sub__style::before,
.submenu.sub__style::after,
.submenu.sub__style li::before,
.submenu.sub__style li::after,
.submenu.sub__style li a::before {
    display: none !important;
    content: none !important;
    box-shadow: none !important;
}

/* =========================
   NO HOVER SHADOW / NO GREY BLOCK
========================= */
.submenu.sub__style li:hover > a {
    background: transparent !important;
    box-shadow: none !important;
}

/* =========================
   CLEAN UNDERLINE ANIMATION
========================= */
.submenu.sub__style li > a {
    position: relative;
    padding-bottom: 6px;
}

.submenu.sub__style li > a::after {
    content: "";
    position: absolute;
    left: 0;
    bottom: 2px;
    width: 0;
    height: 1px;
    background: #e7b7c1;
    transition: width 0.25s ease;
    box-shadow: none !important;
}

.submenu.sub__style li:hover > a::after,
.submenu.sub__style li.active > a::after,
.submenu.sub__style li.current > a::after {
    width: 100%;
}

.btn-arrow .btn-text,
.btn-arrow .btn-icon {
    display: inline-flex;
    align-items: center;
}

.btn-arrow .btn-text {
    transform: none !important;
}

.btn-arrow .btn-icon i {
    line-height: 1;
}
</style>


<style id="transcript-fix-tweaks">
.transcript-wrap{
  clear: both;
}
.result-card .transcript-wrap{
  margin-top: 32px;
}
.transcript-sheet{
  width: 100%;
}
.transcript-toolbar{
  position: relative;
  z-index: 1;
}
@media (max-width: 640px){
  .transcript-toolbar{
    gap: 8px;
  }
  .transcript-btn{
    min-width: 140px;
    justify-content: center;
  }
}

.transcript-table thead th{
  background:#fff;
  color:#111827;
  font-size:13px;
  font-weight:800;
  letter-spacing:.02em;
  padding:12px 14px;
  border-bottom:1px solid #d7dce5;
  text-align:center;   /* middle alignment */
  white-space:nowrap;
}

.transcript-table tbody td{
  padding:12px 14px;
  border-bottom:1px solid #e9edf3;
  font-size:14px;
  vertical-align:middle;
  text-align:center;
}
</style>

<?= nxr_sign_css() ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&display=swap" rel="stylesheet">
<style id="result-portal-aurora">
/* ===== Result portal – abstract + glass UI (design only, logic untouched) ===== */
.rp-section{--rp-brand:#8b1538;--rp-brand-2:#a51b45;--rp-dark:#590b22;--rp-gold:#b79a5b;--rp-gold-soft:#ecdcb6;--rp-ink:#21161b;--rp-muted:#7d706b;--rp-line:#e9dec9;
  --rp-serif:'Cormorant Garamond','Playfair Display',Georgia,'Times New Roman',serif;
  position:relative;overflow:hidden;background:linear-gradient(180deg,#fdf9f3 0%,#f6ede2 100%)}
.rp-section>.container{position:relative;z-index:2}
.rp-section .result-portal-wrap{max-width:980px;margin:0 auto}

/* ---------- abstract background ---------- */
.rp-bg{position:absolute;inset:0;z-index:0;overflow:hidden;pointer-events:none}
.rp-bg i{position:absolute;display:block}
.rp-bg .b1{width:640px;height:640px;left:-200px;top:-180px;border-radius:50%;filter:blur(8px);
  background:radial-gradient(circle at 35% 35%,rgba(170,30,76,.55),rgba(139,21,56,.14) 55%,transparent 72%);animation:rpDriftA 20s ease-in-out infinite}
.rp-bg .b2{width:580px;height:580px;right:-190px;top:16%;border-radius:50%;filter:blur(8px);
  background:radial-gradient(circle at 60% 40%,rgba(214,180,104,.6),rgba(183,154,91,.14) 55%,transparent 72%);animation:rpDriftB 24s ease-in-out infinite}
.rp-bg .b3{width:640px;height:640px;left:32%;bottom:-300px;border-radius:50%;filter:blur(10px);
  background:radial-gradient(circle at 50% 40%,rgba(89,11,34,.38),rgba(89,11,34,.08) 55%,transparent 72%);animation:rpDriftA 26s ease-in-out infinite reverse}
.rp-bg .ring{width:460px;height:460px;right:5%;top:-150px;border-radius:50%;
  background:repeating-radial-gradient(circle at center,transparent 0 38px,rgba(183,154,91,.42) 38px 39px);
  -webkit-mask-image:radial-gradient(circle,#000 35%,transparent 72%);mask-image:radial-gradient(circle,#000 35%,transparent 72%);animation:rpSpin 90s linear infinite}
.rp-bg .dots{width:320px;height:230px;left:3%;bottom:7%;
  background-image:radial-gradient(rgba(139,21,56,.34) 1.4px,transparent 1.8px);background-size:22px 22px;
  -webkit-mask-image:linear-gradient(135deg,#000,transparent 78%);mask-image:linear-gradient(135deg,#000,transparent 78%)}
.rp-bg .lines{width:560px;height:320px;right:-70px;bottom:-50px;
  background:repeating-linear-gradient(120deg,rgba(139,21,56,.13) 0 2px,transparent 2px 17px);
  -webkit-mask-image:radial-gradient(circle at 80% 88%,#000,transparent 70%);mask-image:radial-gradient(circle at 80% 88%,#000,transparent 70%)}
.rp-bg .diamond{width:230px;height:230px;left:11%;top:7%;clip-path:polygon(50% 0,100% 50%,50% 100%,0 50%);
  background:linear-gradient(135deg,rgba(183,154,91,.38),rgba(183,154,91,0));transform:rotate(12deg);animation:rpFloat 14s ease-in-out infinite}
.rp-bg .diamond2{width:120px;height:120px;right:14%;bottom:26%;clip-path:polygon(50% 0,100% 50%,50% 100%,0 50%);
  background:linear-gradient(135deg,rgba(139,21,56,.28),rgba(139,21,56,0));transform:rotate(-14deg);animation:rpFloat 11s ease-in-out infinite reverse}
.rp-bg .wave{left:0;right:0;bottom:0;height:270px;opacity:.55;
  background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1440 270' preserveAspectRatio='none'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' x2='1'%3E%3Cstop offset='0' stop-color='%238b1538' stop-opacity='.2'/%3E%3Cstop offset='1' stop-color='%23b79a5b' stop-opacity='.26'/%3E%3C/linearGradient%3E%3C/defs%3E%3Cpath fill='url(%23g)' d='M0 130C240 40 480 210 760 140C1040 70 1240 190 1440 100L1440 270L0 270Z'/%3E%3Cpath fill='none' stroke='%23b79a5b' stroke-opacity='.5' d='M0 160C260 70 500 240 780 170C1060 100 1250 220 1440 130'/%3E%3C/svg%3E") bottom/100% 100% no-repeat}
@keyframes rpDriftA{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(50px,36px) scale(1.07)}}
@keyframes rpDriftB{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(-44px,30px) scale(1.06)}}
@keyframes rpFloat{0%,100%{translate:0 0}50%{translate:0 -18px}}
@keyframes rpSpin{to{transform:rotate(360deg)}}

/* ---------- level switch (two cards) ---------- */
.rp-section .result-tabs{display:grid;grid-template-columns:1fr 1fr;gap:14px;width:100%;max-width:580px;margin:0 auto 32px;padding:0;background:transparent;border:0;box-shadow:none;border-radius:0;animation:rpUp .5s ease both}
.rp-section .result-tabs .result-tab{display:flex;align-items:center;gap:14px;margin:0;padding:14px 18px;border-radius:20px;text-align:left;text-decoration:none;
  background:rgba(255,255,255,.72)!important;color:#3a2d31!important;border:1px solid rgba(183,154,91,.4);box-shadow:0 10px 26px rgba(80,15,40,.07);
  -webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px);transition:transform .25s,box-shadow .25s,background .25s}
.rp-section .result-tabs .result-tab:hover{transform:translateY(-3px);box-shadow:0 18px 34px rgba(80,15,40,.14)}
.rp-section .result-tabs .result-tab .rt-ico{flex:0 0 46px;height:46px;border-radius:15px;display:grid;place-items:center;font-size:19px;background:#f4e8cf;color:var(--rp-brand)}
.rp-section .result-tabs .result-tab .rt-txt b{display:block;font-size:16px;font-weight:800;line-height:1.2;color:inherit}
.rp-section .result-tabs .result-tab .rt-txt small{display:block;margin-top:3px;font-size:12.5px;color:#8c7e79}
.rp-section .result-tabs .result-tab.active{background:linear-gradient(135deg,var(--rp-brand-2),var(--rp-dark))!important;color:#fff!important;border-color:transparent;box-shadow:0 20px 40px rgba(139,21,56,.38)}
.rp-section .result-tabs .result-tab.active .rt-ico{background:rgba(255,255,255,.17);color:#fff}
.rp-section .result-tabs .result-tab.active .rt-txt small{color:rgba(255,255,255,.8)}

/* ---------- glass card ---------- */
.rp-section .result-card{position:relative;padding:0;border:1px solid rgba(255,255,255,.75);border-radius:32px;
  background:rgba(255,255,255,.86);-webkit-backdrop-filter:blur(18px) saturate(1.2);backdrop-filter:blur(18px) saturate(1.2);
  box-shadow:0 44px 110px rgba(80,15,40,.2),0 0 0 1px rgba(183,154,91,.28);animation:rpUp .6s .08s ease both}
.rp-section .rp-top{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:18px 28px;border-radius:32px 32px 0 0;color:#fff;
  background:linear-gradient(120deg,var(--rp-dark),var(--rp-brand-2) 55%,#7a1230);position:relative;overflow:hidden}
.rp-section .rp-top:after{content:"";position:absolute;inset:0;pointer-events:none;background:repeating-linear-gradient(135deg,rgba(255,255,255,.05) 0 1px,transparent 1px 14px)}
.rp-section .rp-top>*{position:relative;z-index:1}
.rp-section .rp-top-l{display:flex;align-items:center;gap:14px}
.rp-section .rp-seal{width:46px;height:46px;border-radius:14px;display:grid;place-items:center;font-size:20px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.3)}
.rp-section .rp-top em{display:block;font-style:normal;font-size:11px;font-weight:800;letter-spacing:.26em;text-transform:uppercase;color:var(--rp-gold-soft)}
.rp-section .rp-top strong{display:block;margin-top:2px;font-size:16.5px;font-weight:700;letter-spacing:.01em}
.rp-section .rp-chip{display:inline-flex;align-items:center;gap:8px;padding:8px 15px;border-radius:999px;font-size:12.5px;font-weight:800;letter-spacing:.06em;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.34)}
.rp-section .rp-chip i{color:var(--rp-gold-soft)}
.rp-section .rp-body{padding:46px 52px 42px}
.rp-section .rp-body .result-title{margin:0 0 12px;text-align:left;color:var(--rp-ink);font-family:var(--rp-serif);font-size:42px;line-height:1.05;font-weight:700;letter-spacing:-.01em}
.rp-section .rp-body .result-subtitle{max-width:none;margin:0 0 34px;text-align:left;color:var(--rp-muted);font-size:16px;line-height:1.7}

/* ---------- form ---------- */
.rp-section .result-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:22px 22px}
.rp-section .rp-span-2{grid-column:span 2}
.rp-section .rp-span-3{grid-column:span 3}
.rp-section .rp-group{grid-column:1/-1;display:flex;align-items:center;gap:12px;margin-top:10px;color:#6a5a52;font-size:11.5px;font-weight:800;letter-spacing:.2em;text-transform:uppercase}
.rp-section .rp-group:first-child{margin-top:0}
.rp-section .rp-group b{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;flex:0 0 32px;font-size:11px;letter-spacing:0;color:var(--rp-brand);background:#fff;border:1.5px solid var(--rp-gold)}
.rp-section .rp-group:after{content:"";flex:1;height:1px;background:linear-gradient(90deg,#e0d1b4,transparent)}
.rp-section .result-field{position:relative;display:flex;flex-direction:column;gap:8px;margin:0;min-width:0}
.rp-section .result-field label{margin:0;color:#5e504b;font-size:12px;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
.rp-section .result-field input,
.rp-section .result-field select{width:100%;height:56px;padding:0 16px 0 52px;border:1.5px solid var(--rp-line);border-radius:16px;background:rgba(253,250,245,.95);
  color:var(--rp-ink);font-size:16px;font-weight:500;outline:none;box-shadow:inset 0 1px 2px rgba(80,15,40,.04);transition:border-color .2s,box-shadow .2s,background .2s,transform .2s}
.rp-section .result-field input::placeholder{color:#b2a69f;font-weight:400}
.rp-section .result-field input:hover,.rp-section .result-field select:hover{border-color:#d6c4a2;background:#fff}
.rp-section .result-field input:focus,.rp-section .result-field select:focus{border-color:var(--rp-brand);background:#fff;box-shadow:0 0 0 4px rgba(139,21,56,.11),0 10px 22px rgba(139,21,56,.08)}
.rp-section .result-field select{appearance:none;-webkit-appearance:none;padding-right:44px;cursor:pointer;
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%238b1538' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
  background-repeat:no-repeat;background-position:right 18px center}
.rp-section .result-field select:invalid{color:#b2a69f}
.rp-section .result-field select option{color:var(--rp-ink)}
.rp-section .rf-ico{position:absolute;left:10px;bottom:9px;width:38px;height:38px;border-radius:12px;display:grid;place-items:center;font-size:15px;
  color:var(--rp-brand);background:#f4e8cf;pointer-events:none;transition:background .2s,color .2s}
.rp-section .result-field:focus-within .rf-ico{background:var(--rp-brand);color:#fff}

.rp-section .result-btn-wrap{grid-column:1/-1;margin-top:10px}
.rp-section .result-btn{position:relative;overflow:hidden;width:100%;height:60px;display:flex;align-items:center;justify-content:center;gap:12px;border:0;border-radius:18px;cursor:pointer;
  color:#fff;font-size:16px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;background:linear-gradient(120deg,var(--rp-dark),var(--rp-brand-2) 60%,#8b1538);
  box-shadow:0 18px 36px rgba(139,21,56,.36),inset 0 -3px 0 rgba(183,154,91,.95);transition:transform .2s,box-shadow .2s}
.rp-section .result-btn:before{content:"";position:absolute;top:0;bottom:0;left:-40%;width:30%;transform:skewX(-20deg);background:linear-gradient(90deg,transparent,rgba(255,255,255,.28),transparent);animation:rpShine 4.5s ease-in-out infinite}
.rp-section .result-btn:hover{transform:translateY(-2px);box-shadow:0 24px 44px rgba(139,21,56,.45),inset 0 -3px 0 rgba(183,154,91,.95)}
.rp-section .result-btn:active{transform:translateY(0)}
.rp-section .result-btn:disabled{opacity:.7;cursor:not-allowed;transform:none}
@keyframes rpShine{0%,55%{left:-40%}100%{left:130%}}

.rp-section #resultNotFound{background:#fff4f4;border:1px solid #f1c9cf;border-left:4px solid var(--rp-brand);border-radius:14px;padding:15px 20px!important;margin-top:26px!important;text-align:left!important}
.rp-section .result-card>.transcript-wrap{margin:30px clamp(14px,3.2vw,44px) 10px}
.rp-section .result-card>.result-note{display:flex;align-items:flex-start;gap:12px;margin:22px clamp(14px,3.2vw,44px) 34px;padding:16px 20px;
  background:#fbf5ea;border:1px solid #eadcbd;border-left:4px solid var(--rp-gold);border-radius:14px;color:#6d1130;font-size:14.5px;font-weight:600;line-height:1.55}
.rp-section .result-card>.result-note i{margin-top:3px;font-size:17px;color:var(--rp-brand)}

@keyframes rpUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion:reduce){.rp-bg i,.rp-section .result-tabs,.rp-section .result-card,.rp-section .result-btn:before{animation:none!important}}

/* ---------- responsive ---------- */
@media (max-width:991px){
  .rp-section .rp-body{padding:38px 30px 34px}
  .rp-section .rp-span-2,.rp-section .rp-span-3{grid-column:span 3}
  .rp-section .rp-span-2:has(#dob){grid-column:span 6}
}
@media (max-width:575px){
  .rp-section .result-tabs{grid-template-columns:1fr}
  .rp-section .result-card,.rp-section .rp-top{border-radius:24px}
  .rp-section .rp-top{border-radius:24px 24px 0 0;padding:15px 18px}
  .rp-section .rp-top strong{font-size:14.5px}
  .rp-section .rp-body{padding:30px 20px 28px}
  .rp-section .rp-body .result-title{font-size:33px}
  .rp-section .rp-span-2,.rp-section .rp-span-3{grid-column:span 6}
  .rp-section .rp-bg .ring,.rp-section .rp-bg .diamond2{display:none}
}
@media print{
  .rp-bg,.rp-section .rp-top{display:none!important}
  .rp-section .result-card{box-shadow:none!important;background:#fff;animation:none;border:0}
}
</style>

</head>

<body>
    <!-- =========================
         HEADER START
    ========================== -->
    <header class="header v__5 header__sticky">
        <div class="container-fluid">
            <div class="row">
                <div class="col-xl-12">
                    <div class="header__wrapper">

                        <!-- Logo -->
                        <div class="header__logo">
                            <a class="header__logo--link" href="index.php">
                                <img src="assets/images/logo/logo-color.png" alt="nexora" style="width: 160px; height: 90px;">
                            </a>
                        </div>

                        <!-- Main Menu -->
                        <div class="header__menu">
                            <div class="navigation">
                                <nav class="navigation__menu">
                                    <ul>
                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="index.php">
                                                <?= $lang['home']; ?>
                                            </a>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['about']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="about.php"><?= $lang['about_university']; ?></a></li>
                                                <li><a href="athletics.php"><?= $lang['athletics']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['faculty']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li>
                                                            <a class="mobile-menu-link" href="faculty-members.php">
                                                                <?= $lang['faculty_members']; ?>
                                                            </a>
                                                        </li>

                                                        <li class="has-child has-arrow">
                                                            <a href="javascript:void(0);"><?= $lang['departments']; ?></a>
                                                            <ul class="submenu sub__style">
                                                                <li><a class="mobile-menu-link" href="department-cse.php"><?= $lang['cse']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-swe.php"><?= $lang['swe']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-ds.php"><?= $lang['ds']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-eee.php"><?= $lang['eee']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-bba.php"><?= $lang['bba']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-economics.php"><?= $lang['economics']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-english.php"><?= $lang['english']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-law.php"><?= $lang['law']; ?></a></li>
                                                            </ul>
                                                        </li>
                                                    </ul>
                                                </li>

                                                <li><a href="staff.php"><?= $lang['staff']; ?></a></li>
                                                <li><a href="research.php"><?= $lang['research']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['academics']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="academic-overview.php"><?= $lang['academic_overview']; ?></a></li>
                                                <li><a href="admission.php"><?= $lang['admission']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['programs']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li><a href="undergraduate-programs.php"><?= $lang['undergraduate']; ?></a></li>
                                                        <li><a href="graduate-programs.php"><?= $lang['graduate']; ?></a></li>
                                                    </ul>
                                                </li>

                                                <li><a href="academic-area.php"><?= $lang['academic_areas']; ?></a></li>
                                                <li><a href="tuition-fee.php"><?= $lang['tuition_fee']; ?></a></li>
                                                <li><a href="scholarship.php"><?= $lang['scholarship']; ?></a></li>
                                                <li><a href="campus-life.php"><?= $lang['campus_life']; ?></a></li>
                                                <li><a href="alumni.php"><?= $lang['alumni']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['result']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="result-undergraduate.php"><?= $lang['undergraduate']; ?></a></li>
                                                <li><a href="result-graduate.php"><?= $lang['graduate']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['events']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="event.php"><?= $lang['all_events']; ?></a></li>
                                                <li><a href="upcoming-events.php"><?= $lang['upcoming_events']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="blog.php"><?= $lang['blog']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="contact.php"><?= $lang['contact']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="login.php"><?= $lang['login']; ?></a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                        </div>

                        <!-- Header Right -->
                        <div class="header__right">
                            <div class="header__right--item">
                                <div class="lang__trigger" id="langSwitcher">
                                    <span class="selected__lang" id="currentLang">English</span>
                                    <i class="fa-light fa-globe"></i>

                                    <div class="translate__lang">
                                        <ul> 
                                            <li><a href="#" onclick="changeLanguage('en')">English</a></li>
                                            <li><a href="#" onclick="changeLanguage('bn')">Bengali</a></li>
                                            <li><a href="#" onclick="changeLanguage('fr')">French</a></li>
                                            <li><a href="#" onclick="changeLanguage('es')">Spanish</a></li>
                                            <li><a href="#" onclick="changeLanguage('ru')">Russian</a></li> 
                                        </ul>
                                    </div>
                                </div>

                                <div class="search__trigger" id="search-btn">
                                    <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                                </div>

                                <div class="menu__trigger" id="menu-btn">
                                    <img src="assets/images/icon/menu__bar-2.svg" alt="bar" />
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- =========================
         HEADER END
    ========================== -->


    <!-- BREADCRUMB AREA -->
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'result-undergraduate'); ?>
    <!-- BREADCRUMB AREA END -->

    <section class="rts-page-content rts-section-padding rp-section">
    <div class="rp-bg" aria-hidden="true">
        <i class="b1"></i><i class="b2"></i><i class="b3"></i><i class="ring"></i><i class="dots"></i><i class="lines"></i><i class="diamond"></i><i class="diamond2"></i><i class="wave"></i>
    </div>

        <div class="container">
            <div class="result-portal-wrap">

                <!-- Tabs -->
                <div class="result-tabs">
                    <a href="result-undergraduate.php" class="result-tab active"><span class="rt-ico"><i class="fa-solid fa-graduation-cap"></i></span><span class="rt-txt"><b><?= nxr_e('rp_ug', 'Undergraduate') ?></b><small><?= nxr_e('rp_ug_sub', "Bachelor's programs") ?></small></span></a>
                    <a href="result-graduate.php" class="result-tab"><span class="rt-ico"><i class="fa-solid fa-user-graduate"></i></span><span class="rt-txt"><b><?= nxr_e('rp_pg', 'Graduate') ?></b><small><?= nxr_e('rp_pg_sub', "Master's programs") ?></small></span></a>
                </div>

                <!-- Card -->
                <div class="result-card">
                    <div class="rp-top">
                        <div class="rp-top-l">
                            <span class="rp-seal"><i class="fa-solid fa-landmark"></i></span>
                            <div><em><?= nxr_e('university_name', 'Nexora University') ?></em><strong><?= nxr_e('rp_verify', 'Official Result Verification') ?></strong></div>
                        </div>
                        <span class="rp-chip"><i class="fa-solid fa-circle-check"></i> <?= nxr_e('rp_ug', 'Undergraduate') ?></span>
                    </div>
                    <div class="rp-body">
                    <h3 class="result-title"><?= nxr_e('rp_title_ug', 'Undergraduate Result Portal') ?></h3>
                    <p class="result-subtitle">
                        <?= nxr_h(strtr(nxr_t('rp_sub_ug', 'Enter your ID, DOB, batch and select department & trimester (1–{max}) to view your result.'), ['{max}' => $nxrSemCount])) ?>
                    </p>

                    <form action="#" method="post" class="result-form">
                        <div class="result-grid">
                            <!-- Student ID -->
                            <div class="rp-group"><b>01</b><span><?= nxr_e('rp_g1', 'Student identity') ?></span></div>
                            <div class="result-field rp-span-2">
                                <label for="studentId"><?= nxr_e('lbl_student_id', 'Student ID') ?></label>
                                <input type="text" id="studentId" name="student_id" placeholder="<?= nxr_e('rp_ph_sid', 'Enter Student ID') ?>" required>
                                <span class="rf-ico"><i class="fa-solid fa-id-card"></i></span>
                            </div>

                            <!-- Registration No -->
                            <div class="result-field rp-span-2">
                                <label for="regNo"><?= nxr_e('lbl_reg_no', 'Registration No.') ?></label>
                                <input type="text" id="regNo" name="registration_no" placeholder="<?= nxr_e('rp_ph_reg', 'Enter Registration No.') ?>" required>
                                <span class="rf-ico"><i class="fa-solid fa-hashtag"></i></span>
                            </div>

                            <!-- DOB -->
                            <div class="result-field rp-span-2">
                                <label for="dob"><?= nxr_e('lbl_dob', 'Date of Birth') ?></label>
                                <input type="date" id="dob" name="dob" required>
                                <span class="rf-ico"><i class="fa-solid fa-cake-candles"></i></span>
                            </div>

                            <!-- Batch -->
                            <div class="rp-group"><b>02</b><span><?= nxr_e('rp_g2', 'Academic details') ?></span></div>
                            <div class="result-field rp-span-3">
                                <label for="batch"><?= nxr_e('lbl_batch', 'Batch') ?></label>
                                <input type="text" id="batch" name="batch" placeholder="<?= nxr_e('rp_ph_batch', 'e.g., Fall 2022 / Batch 45') ?>" required>
                                <span class="rf-ico"><i class="fa-solid fa-users"></i></span>
                            </div>

                            <!-- Department/Subject (UG only) -->
                            <div class="result-field rp-span-3">
                                <label for="dept"><?= nxr_e('rp_dept_subject', 'Department / Subject') ?></label>
                                <select id="dept" name="department" required>
                                    <option value="" selected disabled><?= nxr_e('rp_sel_dept', 'Select Department') ?></option>
                                    <?php foreach ($nxrDepts as $nxrId => $nxrLabel): ?>
                                    <option value="<?= nxr_h($nxrId) ?>"><?= nxr_h($nxrLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="rf-ico"><i class="fa-solid fa-building-columns"></i></span>
                            </div>

                            <!-- Semester -->
                            <div class="rp-group"><b>03</b><span><?= nxr_e('rp_g3', 'Result selection') ?></span></div>
                            <div class="result-field rp-span-3">
                                <label for="semester"><?= nxr_e('lbl_semester', 'Semester') ?></label>
                                <select id="semester" name="semester" required>
                                    <option value="" selected disabled><?= nxr_e('rp_sel_sem', 'Select Semester') ?></option>
                                    <?php for ($nxrI = 1; $nxrI <= $nxrSemCount; $nxrI++): ?>
                                    <option value="<?= $nxrI ?>"><?= nxr_h(strtr(nxr_t('rp_semester_n', 'Semester {n}'), ['{n}' => $nxrI])) ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="rf-ico"><i class="fa-solid fa-layer-group"></i></span>
                            </div>

                            <!-- Exam Session -->
                            <div class="result-field rp-span-3">
                                <label for="session"><?= nxr_e('rp_exam_session', 'Exam Session / Year') ?></label>
                                <select id="session" name="session" required>
                                    <option value="" selected disabled><?= nxr_e('rp_sel_session', 'Select Session') ?></option>
                                    <?php foreach ($nxrSessions as $nxrS): ?>
                                    <option value="<?= nxr_h($nxrS) ?>"><?= nxr_h(nxr_tv($nxrS)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="rf-ico"><i class="fa-solid fa-calendar-days"></i></span>
                            </div>

                            <!-- Button -->
                            <div class="result-field result-btn-wrap">
                                <button type="button" id="checkResultBtn" class="result-btn">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <span><?= nxr_e('rp_check', 'Check Result') ?></span>
                                </button>
                            </div>
                        </div>
                    </form>

                    <div id="resultNotFound" style="display:none; color:#b20838; font-weight:700; margin-top:20px; text-align:center;">
                        <?= nxr_e('rp_not_found', 'No result found. Please check your information again.') ?>
                    </div>
                    </div>

                    <div class="transcript-wrap" id="transcriptSection" style="display:none;">
                        <div class="transcript-sheet">
                            <div class="transcript-toolbar">
                                <button class="transcript-btn transcript-btn-print" onclick="window.print()"><?= nxr_e('btn_print', 'Print') ?></button>
                                <button class="transcript-btn transcript-btn-pdf" id="downloadTranscriptPdfBtn"><?= nxr_e('btn_pdf', 'Download PDF') ?></button>
                            </div>

                            <div class="transcript-area" id="transcriptArea">
                                <div class="transcript-header">
                                    <?= nxr_logo_html() ?>

                                    <h1 class="transcript-uni"><?= nxr_e('university_name', 'Nexora University') ?></h1>
                                    <div class="transcript-dept"><?= nxr_e('office_coe', 'Office of the Controller of Examinations') ?></div>
                                    <div class="transcript-contact">
                                        <span><?= nxr_e('tr_address', '400 Broome St, New York, NY 10013, USA') ?></span><br>
                                        <span><?= nxr_e('tr_contact', 'Phone: +44 20 4154 2541 | Email: info@nexora.edu') ?></span>
                                    </div>
                                    <div class="transcript-doc-title"><?= nxr_e('tr_title', 'Official Academic Transcript') ?></div>
                                    <div class="transcript-subnote"><?= nxr_e('tr_subtitle', 'Issued for academic and administrative use') ?></div>
                                </div>

                                <div class="transcript-student-grid">
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_student_name', 'Student Name') ?></div><div class="transcript-meta-v" id="studentNameText">Tonmoy Singh Tonu</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_student_id', 'Student ID') ?></div><div class="transcript-meta-v" id="studentIdText">221-15-1001</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_reg_no', 'Registration No.') ?></div><div class="transcript-meta-v" id="regNoText">REG-2023-0001</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_batch', 'Batch') ?></div><div class="transcript-meta-v" id="batchText">Fall 2024</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_department', 'Department') ?></div><div class="transcript-meta-v" id="departmentText">Computer Science & Engineering</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_program', 'Program') ?></div><div class="transcript-meta-v" id="programText">B.Sc. in Computer Science & Engineering</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_level', 'Level') ?></div><div class="transcript-meta-v" id="levelText">Undergraduate</div></div>
                                    <div class="transcript-meta"><div class="transcript-meta-k"><?= nxr_e('lbl_academic_status', 'Academic Status') ?></div><div class="transcript-meta-v" id="academicStatusText">Active</div></div>
                                </div>

                                <div class="transcript-rule"></div>

                                <div class="transcript-section-head">
                                    <h3><?= nxr_e('rp_section_head', 'Semester-wise Academic Record') ?></h3>
                                    <div class="transcript-badge"><?= nxr_e('rp_published_only', 'Published Results Only') ?></div>
                                </div>

                                <div class="transcript-sem-block">
                                    <div class="transcript-sem-top">
                                        <div class="transcript-sem-title" id="semesterText">Semester UG-5</div>
                                        <div class="transcript-sem-meta">
                                            <div class="transcript-badge"><span><?= nxr_e('lbl_session', 'Session') ?>:</span> <span id="sessionText">Fall 2026</span></div>
                                            <div class="transcript-badge"><span><?= nxr_e('lbl_sem_gpa', 'Semester GPA') ?>:</span> <span id="semesterGpaText">3.75</span></div>
                                        </div>
                                    </div>

                                    <table class="transcript-table">
                                        <thead>
                                            <tr>
                                                <th style="width:70px">#</th>
                                                <th><?= nxr_e('th_code', 'Course Code') ?></th>
                                                <th><?= nxr_e('th_title', 'Course Title') ?></th>
                                                <th class="transcript-num" style="width:90px"><?= nxr_e('th_credit', 'Credit') ?></th>
                                                <th class="transcript-num" style="width:90px"><?= nxr_e('th_grade', 'Grade') ?></th>
                                                <th class="transcript-num" style="width:120px"><?= nxr_e('th_gp', 'Grade Point') ?></th>
                                            </tr>
                                        </thead>
                                        <tbody id="resultCourseBody"></tbody>
                                    </table>
                                </div>

                                <div class="transcript-summary">
                                    <div class="transcript-sum-box"><div class="transcript-sum-label"><?= nxr_e('sum_completed', 'Completed Semesters') ?></div><div class="transcript-sum-value" id="completedSemText">0</div></div>
                                    <div class="transcript-sum-box"><div class="transcript-sum-label"><?= nxr_e('sum_credits', 'Total Credit Earned') ?></div><div class="transcript-sum-value" id="creditEarnedText">72</div></div>
                                    <div class="transcript-sum-box"><div class="transcript-sum-label"><?= nxr_e('rp_final_cgpa', 'Final CGPA') ?></div><div class="transcript-sum-value" id="cgpaText">3.62</div></div>
                                    <div class="transcript-sum-box"><div class="transcript-sum-label"><?= nxr_e('rp_final_grade', 'Final Grade') ?></div><div class="transcript-sum-value" id="finalGradeText">B+</div></div>
                                </div>

                                <div class="transcript-footer">
                                    <div>
                                        <?= nxr_e('footer_note', 'This transcript contains the published academic performance of the student up to the current semester.') ?><br>
                                        <?= nxr_e('rp_footer_note2', 'Any alteration or unauthorized reproduction invalidates this document.') ?>
                                    </div>
                                    <div class="transcript-sign">
                                        <?= nxr_sign_html() ?>
                                        <div class="transcript-sign-line"><?= nxr_e('coe_title', 'Controller of Examinations') ?></div>
                                        <span><?= nxr_e('university_name', 'Nexora University') ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="result-note">
                        <i class="fa-regular fa-circle-info"></i>
                        <span><?= nxr_e('rp_note', 'Make sure your information matches your admission records.') ?></span>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/others-footer.php'; ?>

    <!-- Offcanvas Menu Part -->
    <?php include __DIR__ . '/includes/offcanvas-menu.php'; ?>


    <!-- Search Area -->
    <div class="search-input-area">
        <div class="container">
            <div class="search-input-inner">
                <div class="input-div">
                    <input class="search-input autocomplete ui-autocomplete-input" type="text" data-placeholder="search_placeholder" placeholder="Search by keyword or #" autocomplete="off">
                    <button><i class="far fa-search"></i></button>
                </div>
            </div>
        </div>
        <div id="close" class="search-close-icon">
            <i class="far fa-times"></i>
        </div>
    </div>

    <!-- Back To Top -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" width="100%" height="100%" viewBox="-1 -1 102 102">
            <path
                d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98"
                style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"
            ></path>
        </svg>
    </div>

    <div id="anywhere-home" class=""></div>


    <!-- scripts -->
    <!-- jquery js -->
    <script src="assets/js/vendor/jquery.min.js"></script>
    <!-- bootstrap 5.0.2 -->
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <!-- jquery ui js -->
    <script src="assets/js/vendor/jquery-ui.js"></script>
    <!-- wow js -->
    <script src="assets/js/vendor/waw.js"></script>
    <!-- mobile menu -->
    <script src="assets/js/vendor/metismenu.js"></script>
    <!-- magnific popup -->
    <script src="assets/js/vendor/magnifying-popup.js"></script>
    <!-- swiper JS 10.2.0 -->
    <script src="assets/js/plugins/swiper.js"></script>
    <!-- counterup -->
    <script src="assets/js/plugins/counterup.js"></script>
    <script src="assets/js/vendor/waypoint.js"></script>
    <script src="assets/js/plugins/jarallax.min.js"></script>
    <!-- isotop mesonary -->
    <script src="assets/js/plugins/isotop.js"></script>
    <script src="assets/js/plugins/imagesloaded.pkgd.min.js"></script>
    <script src="assets/js/plugins/sticky-sidebar.js"></script>
    <script src="assets/js/plugins/resize-sensor.js"></script>
    <script src="assets/js/plugins/twinmax.js"></script>
    <!-- dymanic Contact Form -->
    <script src="assets/js/plugins/contact.form.js"></script>
    <script src="assets/js/plugins/nice-select.min.js"></script>
    <!-- main Js -->
    <script src="assets/js/main.js"></script>
    <script src="assets/js/global-search.js"></script>


<script>
window.NXR_I18N = <?= json_encode([
    'pdfFail'  => nxr_t('rp_pdf_fail', 'PDF download failed in this browser. Please use Print and then choose Save as PDF.'),
    'fillAll'  => nxr_t('rp_fill_all', 'Please fill in all the fields.'),
    'notFound' => nxr_t('rp_not_found', 'No result found. Please check your information again.'),
    'active'   => nxr_t('status_active', 'Active'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var btn = document.getElementById('downloadTranscriptPdfBtn');
  if (!btn) return;

  btn.addEventListener('click', async function () {
    var area = document.getElementById('transcriptArea');
    var toolbar = document.querySelector('.transcript-toolbar');
    var jsPDFObj = window.jspdf && window.jspdf.jsPDF;

    if (!area || !jsPDFObj || typeof html2canvas === 'undefined') {
      alert(window.NXR_I18N.pdfFail);
      return;
    }

    try {
      if (toolbar) toolbar.style.display = 'none';

      var canvas = await html2canvas(area, {
        scale: 2,
        useCORS: true,
        backgroundColor: '#ffffff',
        scrollX: 0,
        scrollY: -window.scrollY,
        windowWidth: document.documentElement.scrollWidth
      });

      var imgData = canvas.toDataURL('image/jpeg', 0.98);
      var pdf = new jsPDFObj('p', 'mm', 'a4');

      var pageWidth = 210;
      var pageHeight = 297;
      var margin = 8;
      var usableWidth = pageWidth - (margin * 2);
      var usableHeight = pageHeight - (margin * 2);

      var imgWidth = usableWidth;
      var imgHeight = canvas.height * imgWidth / canvas.width;

      // Fit whole transcript into ONE page to avoid duplicate footer/signature on page 2
      if (imgHeight > usableHeight) {
        imgHeight = usableHeight;
        imgWidth = canvas.width * imgHeight / canvas.height;
      }

      var x = (pageWidth - imgWidth) / 2;
      var y = margin;

      pdf.addImage(imgData, 'JPEG', x, y, imgWidth, imgHeight, '', 'FAST');
      pdf.save('official-transcript-nexora.pdf');

    } catch (e) {
      alert(window.NXR_I18N.pdfFail);
    } finally {
      if (toolbar) toolbar.style.display = 'flex';
    }
  });
});
</script>



<script>
document.addEventListener("DOMContentLoaded", function () {
  var btn = document.getElementById("checkResultBtn");
  if (!btn) return;
  var esc = function (v) {
    return String(v == null ? "" : v).replace(/[&<>"']/g, function (c) {
      return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[c];
    });
  };
  var set = function (id, v) { var el = document.getElementById(id); if (el) el.textContent = v; };

  btn.addEventListener("click", async function () {
    var val = function (id) { var el = document.getElementById(id); return el ? el.value.trim() : ""; };
    var transcript = document.getElementById("transcriptSection");
    var notFound = document.getElementById("resultNotFound");
    var payload = {
      level: "UG", student_id: val("studentId"), reg_no: val("regNo"), dob: val("dob"), batch: val("batch"),
      department: val("dept"), semester: val("semester"), session: val("session")
    };
    if (!payload.student_id || !payload.reg_no || !payload.dob || !payload.department || !payload.semester || !payload.session) {
      transcript.style.display = "none"; notFound.textContent = window.NXR_I18N.fillAll; notFound.style.display = "block"; return;
    }
    btn.disabled = true;
    try {
      var r = await fetch("result-api.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload), credentials: "same-origin" });
      var j = await r.json();
      if (!j.ok) throw new Error(j.error || window.NXR_I18N.notFound);
      var s = j.student, m = j.semester, t = j.summary;
      set("studentNameText", s.name); set("studentIdText", s.student_id); set("regNoText", s.reg_no || "-");
      set("batchText", s.batch || "-"); set("departmentText", s.department); set("programText", s.program);
      set("levelText", s.level); set("academicStatusText", s.academic_status || window.NXR_I18N.active);
      set("semesterText", m.label); set("sessionText", m.session); set("semesterGpaText", m.gpa);
      set("completedSemText", t.completed); set("creditEarnedText", t.credits); set("cgpaText", t.cgpa); set("finalGradeText", t.letter);
      document.getElementById("resultCourseBody").innerHTML = m.courses.map(function (c, i) {
        return '<tr><td class="transcript-num">' + (i + 1) + '</td><td>' + esc(c.code) + '</td><td>' + esc(c.title) +
          '</td><td class="transcript-num">' + esc(c.credit) + '</td><td class="transcript-num">' + esc(c.grade) +
          '</td><td class="transcript-num">' + esc(c.gp) + '</td></tr>';
      }).join("");
      notFound.style.display = "none";
      transcript.style.display = "block";
      transcript.scrollIntoView({ behavior: "smooth", block: "start" });
    } catch (e) {
      transcript.style.display = "none";
      notFound.textContent = e.message || window.NXR_I18N.notFound;
      notFound.style.display = "block";
    } finally {
      btn.disabled = false;
    }
  });
});
</script>

<script>
    function changeLanguage(lang){
        fetch("set-language.php", {
            method: "POST",
            headers: {"Content-Type":"application/x-www-form-urlencoded"},
            body: "lang=" + lang
        }).then(function(){
            location.reload();
        });
    }
    </script>
</body>

</html>