<?php
include("admin/config.php");

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_name = $_SESSION['student_name'] ?? '';
$student_id = $_SESSION['student_id'] ?? '';

require_once __DIR__ . '/result-api.php';
require_once __DIR__ . '/includes/breadcrumb-banner.php';
nxr_lang_switch();
$nxrLang = nxr_lang();
$nxrStudent = null;
$nxrT = ['semesters' => [], 'completed' => 0, 'credits_earned' => 0, 'cgpa' => 0, 'letter' => '-'];
try {
    $nxrStudent = nxr_current_student();
    if ($nxrStudent) { $nxrT = nxr_transcript((int)$nxrStudent['id'], 0, nxr_lang()); }
} catch (Throwable $e) {
    error_log('[student-results] ' . $e->getMessage());
}
$nxrLvl = ($nxrStudent['level'] ?? 'UG') === 'PG' ? 'PG' : 'UG';
$nxrFlash = (string)($_SESSION['tr_flash'] ?? '');
unset($_SESSION['tr_flash']);
?>

<!DOCTYPE html>
<html lang="<?= nxr_lang() ?>">
<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title><?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('page_title_results')) ?></title>

  <link href="assets/images/fav.png" rel="shortcut icon" type="image/x-icon" />
  <link href="assets/css/plugins/animate.min.css" rel="stylesheet" />
  <link href="assets/css/plugins/fontawesome.min.css" rel="stylesheet" />
  <link href="assets/fonts/css/rt_icon.css" rel="stylesheet" />
  <link href="assets/css/vendor/bootstrap.min.css" rel="stylesheet" />
  <link href="assets/css/plugins/swiper.min.css" rel="stylesheet" />
  <link href="assets/css/vendor/magnific-popup.css" rel="stylesheet" />
  <link href="assets/css/vendor/metismenu.css" rel="stylesheet" />
  <link href="assets/css/plugins/nice-select.css" rel="stylesheet" />
  <link href="assets/css/plugins/jquery-ui.css" rel="stylesheet" />
  <link href="assets/css/style.css" rel="stylesheet" />

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Inter:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
  />

  <style id="transcript-scoped-style">
  .transcript-page {
    padding: 120px 0 70px;
    background: #f6f8fc;
  }

  .transcript-shell {
    max-width: 1140px;
    margin: 0 auto;
    padding: 0 12px;
  }

  .transcript-card {
    background: #fff;
    border: 1px solid #e8edf5;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 12px 34px rgba(17, 24, 39, 0.08);
    font-family: Inter, Arial, sans-serif;
    color: #111827;
  }

  .transcript-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding: 18px 24px;
    border-bottom: 1px solid #edf1f6;
    background: #fbfcff;
  }

  .transcript-toolbar h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 800;
  }

  .transcript-toolbar p {
    margin: 4px 0 0;
    color: #6b7280;
    font-size: 14px;
  }

  /* ===== Toolbar buttons (Download PDF) ===== */
  .transcript-toolbar .transcript-btns {
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    gap: 12px !important;
    width: auto !important;
  }

  .transcript-toolbar .transcript-btns .transcript-btn {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 10px;
    flex: 0 0 210px !important;
    width: 210px !important;
    min-width: 210px !important;
    max-width: 210px !important;
    height: 48px !important;
    margin: 0 !important;
    padding: 0 !important;
    box-sizing: border-box !important;
    border: none;
    border-radius: 999px;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: .3px;
    white-space: nowrap;
    color: #fff;
    cursor: pointer;
    position: relative;
    overflow: hidden;
    transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
  }

  .transcript-btn i { font-size: 15px; transition: transform .2s ease; }

  .transcript-btn.pdf {
    background: linear-gradient(135deg, #b10f2e, #e11d48);
    box-shadow: 0 6px 16px rgba(177, 15, 46, .32);
  }

  .transcript-btn:hover { transform: translateY(-3px); filter: brightness(1.08); }
  .transcript-btn.pdf:hover { box-shadow: 0 10px 22px rgba(177, 15, 46, .42); }
  .transcript-btn:hover i { transform: scale(1.15); }
  .transcript-btn:active { transform: translateY(0) scale(.97); }
  .transcript-btn:focus-visible { outline: 3px solid rgba(177, 15, 46, .35); outline-offset: 3px; }

  .transcript-btn::after {
    content: "";
    position: absolute;
    top: 0; left: -75%;
    width: 50%; height: 100%;
    background: linear-gradient(120deg, transparent, rgba(255,255,255,.35), transparent);
    transform: skewX(-20deg);
    transition: left .6s ease;
  }
  .transcript-btn:hover::after { left: 130%; }

  a.transcript-btn, a.transcript-btn:hover, a.transcript-btn:focus { color: #fff; text-decoration: none; }
  .transcript-flash, .transcript-qr-note { margin: 0; padding: 12px 24px; font-size: 14px; border-bottom: 1px solid #edf1f6; display: flex; gap: 10px; align-items: center; }
  .transcript-flash { background: #fff4f4; color: #9b1c35; }
  .transcript-qr-note { background: #f6f9ff; color: #2b4c7e; }
  @media print { .transcript-flash, .transcript-qr-note { display: none !important; } }

  .transcript-area {
    padding: 28px 28px 30px;
  }

  .transcript-head {
    border-bottom: 1px solid #dde4ef;
    text-align: center;
    padding-bottom: 20px;
    margin-bottom: 22px;
  }

  .transcript-crest {
    width: 100px;
    height: 100px;
    margin: 0 auto 8px;
    display: block;
  }

  .transcript-uni {
    margin: 0;
    font-family: "Cormorant Garamond", serif;
    font-size: 40px;
    line-height: 1;
    font-weight: 700;
    color: #0f172a;
  }

  .transcript-office {
    margin: 8px 0 0;
    color: #7a1026;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.18em;
    text-transform: uppercase;
  }

  .transcript-contact {
    margin: 10px 0 0;
    color: #4b5563;
    font-size: 14px;
    line-height: 1.75;
  }

  .transcript-title {
    margin: 18px 0 0;
    font-family: "Cormorant Garamond", serif;
    font-size: 34px;
    font-weight: 700;
    color: #111827;
  }

  .transcript-subtitle {
    margin: 4px 0 0;
    color: #6b7280;
    font-size: 13px;
  }

  .transcript-student-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px 40px;
    padding: 8px 0 2px;
  }

  .transcript-meta {
    display: flex;
    gap: 10px;
    line-height: 1.65;
  }

  .transcript-meta-k {
    min-width: 210px;
    font-weight: 800;
    color: #111827;
  }

  .transcript-meta-v {
    font-weight: 500;
    color: #1f2937;
  }

  .transcript-rule {
    border-top: 1px solid #dde4ef;
    margin: 18px 0;
  }

  .transcript-semester {
    margin-top: 18px;
    border: 1px solid #d7dce5;
    border-radius: 16px;
    overflow: hidden;
    background: #fff;
  }

  .transcript-semester-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 16px 20px;
    background: #fafbfd;
    border-bottom: 1px solid #d7dce5;
  }

  .transcript-semester-title {
    font-size: 18px;
    font-weight: 900;
    color: #111827;
  }

  .transcript-pill-group {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }

  .transcript-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border: 1px solid #d7dce5;
    border-radius: 999px;
    background: #fff;
    color: #374151;
    font-size: 13px;
    font-weight: 800;
  }

  .transcript-table-wrap {
    overflow-x: auto;
    overflow-y: hidden;
  }

  .transcript-table {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
  }

  

  .transcript-table tbody tr:last-child td {
    border-bottom: none;
  }

  .ta-center {
    text-align: center;
  }

  .transcript-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-top: 22px;
  }

  .transcript-box {
    border: 1px solid #d8e0ec;
    border-radius: 16px;
    padding: 18px 14px;
    text-align: center;
    background: #fcfcfd;
  }

  .transcript-box .label {
    font-size: 12px;
    color: #6b7280;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    margin-bottom: 8px;
  }

  .transcript-box .value {
    font-size: 34px;
    line-height: 1;
    font-weight: 900;
    color: #7a1026;
  }

  .transcript-grading {
    margin-top: 22px;
    border: 1px solid #e8edf5;
    border-radius: 16px;
    overflow: hidden;
  }

  .transcript-grading h4 {
    margin: 0;
    padding: 14px 18px;
    background: #fafbfd;
    border-bottom: 1px solid #e8edf5;
    font-size: 18px;
    font-weight: 900;
  }

  .transcript-grading .transcript-table thead th:first-child,
  .transcript-grading .transcript-table tbody td:first-child {
    text-align: center;
  }

  .transcript-footer {
    margin-top: 20px;
    border-top: 1px solid #dde4ef;
    padding-top: 14px;
    display: flex;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    font-size: 12px;
    color: #4b5563;
  }

  .transcript-sign {
    min-width: 240px;
    text-align: right;
  }

  .transcript-sign-line {
    border-top: 1px solid #111827;
    padding-top: 8px;
    margin-top: 28px;
    font-size: 13px;
    font-weight: 800;
    color: #111827;
  }

  .transcript-note {
    font-size: 12px;
    color: #6b7280;
    margin-top: 8px;
  }

  @media (max-width: 991px) {
    .transcript-student-grid,
    .transcript-summary {
      grid-template-columns: 1fr 1fr;
    }

    .transcript-meta-k {
      min-width: 170px;
    }
  }

  @media (max-width: 767px) {
    .transcript-page {
      padding: 100px 0 50px;
    }

    .transcript-area {
      padding: 20px 16px 22px;
    }

    .transcript-toolbar {
      padding: 16px;
    }

    .transcript-student-grid,
    .transcript-summary {
      grid-template-columns: 1fr;
    }

    .transcript-meta {
      flex-direction: column;
      gap: 2px;
    }

    .transcript-meta-k {
      min-width: auto;
    }

    .transcript-uni {
      font-size: 32px;
    }

    .transcript-title {
      font-size: 28px;
    }

    .transcript-toolbar .transcript-btns {
      width: 100% !important;
    }

    .transcript-toolbar .transcript-btns .transcript-btn {
      flex: 1 1 auto !important;
      width: 100% !important;
      max-width: 100% !important;
    }

    .transcript-semester-top {
      padding: 14px 14px;
    }

    .transcript-semester-title {
      font-size: 16px;
    }

    .transcript-pill {
      font-size: 12px;
      padding: 7px 10px;
    }

    .transcript-table thead th,
    .transcript-table tbody td {
      padding: 10px 10px;
      font-size: 13px;
    }
  }

  @media (max-width: 640px) {
    .transcript-crest {
      width: 70px;
      height: 70px;
    }
  }

  @media print {
    body {
      background: #fff;
    }

    header,
    .rts-breadcrumb,
    .copyright,
    .search-input-area,
    .progress-wrap,
    .side-bar,
    #anywhere-home,
    .transcript-toolbar {
      display: none !important;
    }

    .transcript-page {
      padding: 0;
      background: #fff;
    }

    .transcript-card {
      box-shadow: none;
      border: none;
      border-radius: 0;
    }

    .transcript-semester,
    .transcript-summary,
    .transcript-grading {
      break-inside: avoid;
    }
  }

/* PDF / print stability fixes */
.transcript-semester,
.transcript-summary,
.transcript-grading,
.transcript-head,
.transcript-footer {
  break-inside: avoid;
  page-break-inside: avoid;
}

.transcript-semester {
  margin-bottom: 14px;
}

@media print {
  .transcript-semester,
  .transcript-summary,
  .transcript-grading,
  .transcript-head,
  .transcript-footer {
    break-inside: avoid !important;
    page-break-inside: avoid !important;
  }

  .transcript-table thead {
    display: table-header-group;
  }

  .transcript-table tr,
  .transcript-table td,
  .transcript-table th {
    break-inside: avoid !important;
    page-break-inside: avoid !important;
  }
}

.transcript-semester{
  margin-top:18px;
  border:1px solid #e9edf3;
  border-radius:12px;
  overflow:hidden;
  background:#fff;
}

.transcript-semester-top{
  display:flex;
  justify-content:space-between;
  align-items:center;
  gap:12px;
  padding:12px 16px;
  background:#fafbfd;
  border-bottom:1px solid #e9edf3;
  flex-wrap:wrap;
}

.transcript-semester-title{
  font-weight:900;
  font-size:18px;
  color:#111827;
}

.transcript-pill-group{
  display:flex;
  gap:10px;
  flex-wrap:wrap;
}

.transcript-pill{
  display:inline-flex;
  align-items:center;
  gap:8px;
  border:1px solid #d7dce5;
  background:#f8fafc;
  border-radius:999px;
  padding:7px 12px;
  font-size:12px;
  font-weight:800;
  color:#374151;
}

.transcript-table{
  width:100%;
  border-collapse:collapse;
  margin:0;
}

.transcript-table thead th{
  background:#fff;
  color:#111827;
  font-size:13px;
  font-weight:800;
  letter-spacing:.02em;
  padding:12px 14px;
  border-bottom:1px solid #d7dce5;
  border-right:none !important;
  text-align:center;
  white-space:nowrap;
}

.transcript-table tbody td{
  padding:12px 14px;
  border-bottom:1px solid #e9edf3;
  border-right:none !important;
  font-size:14px;
  vertical-align:middle;
  text-align:center;
  color:#111827;
}

.transcript-table tbody tr:last-child td{
  border-bottom:none;
}

/* ===== FORCE PDF RIGHT BORDER FIX ===== */
.transcript-semester{
  border:1px solid #e9edf3 !important;
  border-right:1px solid #e9edf3 !important;
  box-sizing:border-box !important;
  overflow:hidden !important;
}

.transcript-table-wrap{
  border-right:1px solid #e9edf3 !important;
  box-sizing:border-box !important;
}

.transcript-table{
  width:100% !important;
  border-collapse:collapse !important;
}

.transcript-table thead th,
.transcript-table tbody td{
  border-right:none !important;
}

.transcript-table thead th:last-child,
.transcript-table tbody td:last-child{
  border-right:1px solid #e9edf3 !important;
}

@media print{
  .transcript-semester{
    border:1px solid #e9edf3 !important;
    border-right:1px solid #e9edf3 !important;
    box-sizing:border-box !important;
  }

  .transcript-table-wrap{
    border-right:1px solid #e9edf3 !important;
    box-sizing:border-box !important;
  }

  .transcript-table thead th:last-child,
  .transcript-table tbody td:last-child{
    border-right:1px solid #e9edf3 !important;
  }
}
</style>
<?= nxr_sign_css() ?>
</head>

<body>
  <!-- header area start -->
    <header class="header v__5 @@class header__sticky">
      <div class="container-fluid">
        <div class="row">
          <div class="col-xl-12">
              <div class="header__wrapper">
                <div class="header__logo">
                  <a class="header__logo--link" href="student-dashboard.php">
                    <img alt="nexora" src="assets/images/logo/logo-color.png" style="width: 160px; height: 90px;">
                  </a>
                </div>
                <div class="header__menu">
                  <div class="navigation">
                    <nav class="navigation__menu">
                      <ul>
                        <li class="navigation__menu--item">
                          <a href="student-dashboard.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-house"></i> <span><?= nxr_h(nxr_t('nav_home')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-profile.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-user"></i> <span><?= nxr_h(nxr_t('nav_about')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-results.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-chart-column"></i> <span><?= nxr_h(nxr_t('nav_results')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-notice.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-circle-exclamation"></i> <span><?= nxr_h(nxr_t('nav_notice')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="logout.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-right-from-bracket"></i> <span><?= nxr_h(nxr_t('nav_logout')) ?></span>
                          </a>
                        </li>
                      </ul>
                    </nav>
                  </div>
                </div>
                <div class="header__right">
                  <div class="header__right--item">                      
                    <div class="lang__trigger" id="langSwitcher">
                      <span class="selected__lang"><?= nxr_h(nxr_t('lang_' . nxr_lang())) ?></span>
                      <i class="fa-light fa-globe"></i>
                      <div class="translate__lang">
                        <ul>
                          <?php foreach (NXR_LANGS as $nxrL): ?>
                          <li><a class="nx-lang-link<?= nxr_lang() === $nxrL ? ' active' : '' ?>" href="?lang=<?= $nxrL ?>" hreflang="<?= $nxrL ?>"><?= nxr_h(nxr_t('lang_' . $nxrL)) ?></a></li>
                          <?php endforeach; ?>
                        </ul>                         
                      </div>
                    </div>

                    <div class="search__trigger" id="search-btn">
                      <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                    </div>

                    <div class="menu__trigger" id="menu-btn">
                      <img alt="bar" src="assets/images/icon/menu__bar-2.svg"/>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
    </header>
    <!-- header area end -->

  <!-- Breadcrumb -->
  <?php $nxrBB = bb_get($conn, 'student-results', nxr_lang(), ['home' => nxr_t('nav_home'), 'crumb' => nxr_t('nav_results'), 'title' => nxr_t('results_heading')]); ?>
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url('<?= bb_e($nxrBB['image']) ?>');">
    <div class="container">
      <div class="row">
        <div class="col-12">
          <div class="breadcrumb-content">
            <ul class="breadcrumb">
              <li class="breadcrumb-item"><a href="student-dashboard.php"><?= bb_e($nxrBB['home']) ?></a></li>
              <li class="breadcrumb-item active" aria-current="page"><?= bb_e($nxrBB['crumb']) ?></li>
            </ul>
            <h2 class="section-title"><?= bb_e($nxrBB['title']) ?></h2>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Transcript Section -->
  <section class="transcript-page">
    <div class="transcript-shell">
      <div class="transcript-card">
        <!-- Toolbar -->
        <div class="transcript-toolbar">
          <div>
            <h3><?= nxr_h(nxr_t('toolbar_title')) ?></h3>
            <p><?= nxr_h(nxr_t('toolbar_sub')) ?></p>
          </div>

          <div class="transcript-btns">
            <?php if ($nxrStudent && $nxrT['semesters']): ?>
            <a class="transcript-btn pdf" href="transcript-pdf.php" id="officialTranscriptPdf">
              <i class="fa-solid fa-file-arrow-down"></i> <?= nxr_h(nxr_t('btn_pdf')) ?>
            </a>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($nxrFlash !== ''): ?>
        <div class="transcript-flash" role="alert"><i class="fa-solid fa-circle-info"></i> <?= nxr_h($nxrFlash) ?></div>
        <?php elseif ($nxrStudent && $nxrT['semesters']): ?>
        <div class="transcript-qr-note"><i class="fa-solid fa-qrcode"></i> <?= nxr_h(nxr_t('tr_qr_note', 'The PDF is an official transcript with a QR code. Anyone (for example an employer or embassy) can scan it to check that it is genuine.')) ?></div>
        <?php endif; ?>

        <!-- Transcript Area -->
        <div class="transcript-area" id="transcriptArea">
          <!-- Transcript Header -->
          <div class="transcript-head">
            <?= nxr_logo_html() ?>
            <h1 class="transcript-uni"><?= nxr_h(nxr_t('university_name')) ?></h1>
            <div class="transcript-office"><?= nxr_h(nxr_t('office_coe')) ?></div>
            <div class="transcript-contact">
              <?= nxr_h(nxr_t('tr_address')) ?><br />
              <?= nxr_h(nxr_t('tr_contact')) ?>
            </div>
            <div class="transcript-title"><?= nxr_h(nxr_t('tr_title')) ?></div>
            <div class="transcript-subtitle"><?= nxr_h(nxr_t('tr_subtitle')) ?></div>
          </div>

          <?php if (!$nxrStudent): ?>
          <div class="transcript-semester" style="padding:28px;text-align:center;color:#6b7280">
            <?= nxr_h(nxr_t('msg_no_record')) ?>
          </div>
          <?php else: ?>
          <!-- Student Info -->
          <div class="transcript-student-grid">
            <?php foreach ([
                nxr_t('lbl_student_name')    => $nxrStudent['full_name'],
                nxr_t('lbl_student_id')      => $nxrStudent['student_id'],
                nxr_t('lbl_reg_no')          => $nxrStudent['reg_no'] ?: '-',
                nxr_t('lbl_batch')           => $nxrStudent['batch'] ? nxr_tv($nxrStudent['batch']) : '-',
                nxr_t('lbl_department')      => nxr_dept_label($nxrStudent['department_id'], $nxrLang),
                nxr_t('lbl_program')         => nxr_program_label($nxrStudent['department_id'], $nxrStudent['program'], $nxrLang),
                nxr_t('lbl_level')           => nxr_t($nxrLvl === 'PG' ? 'level_pg' : 'level_ug'),
                nxr_t('lbl_academic_status') => nxr_tv($nxrStudent['academic_status'] ?: 'Active'),
            ] as $nxrK => $nxrV): ?>
            <div class="transcript-meta">
              <div class="transcript-meta-k"><?= nxr_h($nxrK) ?></div>
              <div class="transcript-meta-v"><?= nxr_h($nxrV) ?></div>
            </div>
            <?php endforeach; ?>
          </div>

          <div class="transcript-rule"></div>

          <?php if (!$nxrT['semesters']): ?>
          <div class="transcript-semester" style="padding:28px;text-align:center;color:#6b7280">
            <?= nxr_h(nxr_t('msg_no_results')) ?>
          </div>
          <?php endif; ?>

          <?php foreach ($nxrT['semesters'] as $nxrSem): ?>
          <div class="transcript-semester">
            <div class="transcript-semester-top">
              <div class="transcript-semester-title"><?= nxr_h(nxr_t('lbl_semester')) ?> <?= $nxrLvl ?>-<?= (int)$nxrSem['semester_no'] ?></div>
              <div class="transcript-pill-group">
                <div class="transcript-pill"><?= nxr_h(nxr_t('lbl_session')) ?>: <?= nxr_h(nxr_tv($nxrSem['session'])) ?></div>
                <div class="transcript-pill"><?= nxr_h(nxr_t('lbl_sem_gpa')) ?>: <?= number_format($nxrSem['gpa'], 2) ?></div>
                <div class="transcript-pill"><?= nxr_h(nxr_t('lbl_cgpa')) ?>: <?= number_format($nxrSem['cgpa'], 2) ?></div>
              </div>
            </div>

            <div class="transcript-table-wrap">
              <table class="transcript-table">
                <thead>
                  <tr>
                    <th style="width: 60px">#</th>
                    <th><?= nxr_h(nxr_t('th_code')) ?></th>
                    <th><?= nxr_h(nxr_t('th_title')) ?></th>
                    <th class="ta-center"><?= nxr_h(nxr_t('th_credit')) ?></th>
                    <th class="ta-center"><?= nxr_h(nxr_t('th_grade')) ?></th>
                    <th class="ta-center"><?= nxr_h(nxr_t('th_gp')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($nxrSem['courses'] as $nxrI => $nxrC): ?>
                  <tr>
                    <td class="ta-center"><?= $nxrI + 1 ?></td>
                    <td><?= nxr_h($nxrC['course_code']) ?></td>
                    <td><?= nxr_h($nxrC['course_title']) ?></td>
                    <td class="ta-center"><?= nxr_fmt_credit($nxrC['credit']) ?></td>
                    <td class="ta-center"><?= nxr_h($nxrC['grade']) ?></td>
                    <td class="ta-center"><?= number_format($nxrC['grade_point'], 2) ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
          <?php endforeach; ?>

          <!-- Summary -->
          <div class="transcript-summary">
            <div class="transcript-box">
              <div class="label"><?= nxr_h(nxr_t('sum_completed')) ?></div>
              <div class="value"><?= (int)$nxrT['completed'] ?></div>
            </div>
            <div class="transcript-box">
              <div class="label"><?= nxr_h(nxr_t('sum_credits')) ?></div>
              <div class="value"><?= nxr_fmt_credit((float)$nxrT['credits_earned']) ?></div>
            </div>
            <div class="transcript-box">
              <div class="label"><?= nxr_h(nxr_t('sum_cgpa')) ?></div>
              <div class="value"><?= number_format((float)$nxrT['cgpa'], 2) ?></div>
            </div>
            <div class="transcript-box">
              <div class="label"><?= nxr_h(nxr_t('sum_grade')) ?></div>
              <div class="value"><?= nxr_h($nxrT['letter']) ?></div>
            </div>
          </div>
          <?php endif; ?>

          <!-- Grading System -->
          <div class="transcript-grading">
            <h4><?= nxr_h(nxr_t('grading_title')) ?></h4>
            <div class="transcript-table-wrap">
              <table class="transcript-table">
                <thead>
                  <tr>
                    <th><?= nxr_h(nxr_t('th_marks')) ?></th>
                    <th class="ta-center"><?= nxr_h(nxr_t('th_letter')) ?></th>
                    <th class="ta-center"><?= nxr_h(nxr_t('th_gp')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_80')) ?></td>
                    <td class="ta-center">A+</td>
                    <td class="ta-center">4.0</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_75')) ?></td>
                    <td class="ta-center">A</td>
                    <td class="ta-center">3.75</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_70')) ?></td>
                    <td class="ta-center">A-</td>
                    <td class="ta-center">3.5</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_65')) ?></td>
                    <td class="ta-center">B+</td>
                    <td class="ta-center">3.25</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_60')) ?></td>
                    <td class="ta-center">B</td>
                    <td class="ta-center">3.0</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_55')) ?></td>
                    <td class="ta-center">B-</td>
                    <td class="ta-center">2.75</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_50')) ?></td>
                    <td class="ta-center">C+</td>
                    <td class="ta-center">2.5</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_45')) ?></td>
                    <td class="ta-center">C</td>
                    <td class="ta-center">2.25</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_40')) ?></td>
                    <td class="ta-center">D</td>
                    <td class="ta-center">2.0</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_lt40')) ?></td>
                    <td class="ta-center">F</td>
                    <td class="ta-center">0.0</td>
                  </tr>
                  <tr>
                    <td><?= nxr_h(nxr_t('g_incomplete')) ?></td>
                    <td class="ta-center">I</td>
                    <td class="ta-center">0.0</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Footer -->
          <div class="transcript-footer">
            <div>
              <?= nxr_h(nxr_t('footer_note')) ?>
              <div class="transcript-note">
                <?= nxr_h(nxr_t('footer_cgpa_note')) ?>
              </div>
            </div>
            <div class="transcript-sign">
              <?= nxr_sign_html() ?>
                <div class="transcript-sign-line"><?= nxr_h(nxr_t('coe_title')) ?></div>
              <?= nxr_h(nxr_t('university_name')) ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

    <!-- footer copyright -->
    <div class="copyright">
      <div class="container">
        <div class="row">
          <div class="col-sm-12">
            <div class="copyright__wrapper text-center">
              <p>
                <span>© <span id="year"></span> <?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('portal_name')) ?></span>
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
    <!-- footer copyright end -->

  <!-- offcanvase menu -->
    <div id="side-bar" class="side-bar">
        <button class="close-icon-menu"><i class="far fa-times"></i></button>
        <div class="inner-main-wrapper-desk">
            <div class="thumbnail">
                <img src="assets/images/logo/logo-color.png" alt="nexora-university">
            </div>
            <div class="inner-content">
                <p class="disc">
                    <?= nxr_h(nxr_t('offcanvas_desc')) ?>
                </p>

                <div class="offcanvase__banner mt--50">
                    <div class="offcanvase__banner--content">
                        <img src="assets/images/offcanvase.jpg" alt="offcanvase">
                        <a href="admission.php" class="rts-theme-btn"><?= nxr_h(nxr_t('apply_now')) ?></a>
                    </div>
                </div>

                <div class="offcanvase__info">
                    <div class="offcanvase__info--content">
                        <a href="callto:+61485826710"><span><i class="fa-sharp fa-light fa-phone"></i></span><span>+(61) 485-826-710</span></a>
                        <a href="javascript:void(0);"><span><i class="fa-sharp fa-light fa-location-dot"></i></span><span><?= nxr_h(nxr_t('offcanvas_address')) ?></span></a>
                        <div class="offcanvase__info--content--social">
                            <p class="title"><?= nxr_h(nxr_t('follow_us')) ?></p>
                            <div class="social__links">
                                <a href="javascript:void(0);"><i class="fa-brands fa-facebook"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-instagram"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-linkedin"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-youtube"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <div class="mobile-menu-main">
    <nav class="mobile-menu">
        <ul class="mainmenu metismenu" id="mobile-menu-active">
            <li>
                <a class="mobile-menu-link" href="student-dashboard.php">
                    <i class="fa-solid fa-house"></i>
                    <span><?= nxr_h(nxr_t('nav_home')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-profile.php">
                    <i class="fa-solid fa-user"></i>
                    <span><?= nxr_h(nxr_t('nav_about')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-results.php">
                    <i class="fa-solid fa-chart-column"></i>
                    <span><?= nxr_h(nxr_t('nav_results')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-notice.php">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= nxr_h(nxr_t('nav_notice')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span><?= nxr_h(nxr_t('nav_logout')) ?></span>
                </a>
            </li>
        </ul>
    </nav>
</div>
</div>

  <!-- Search -->
  <div class="search-input-area">
    <div class="container">
      <div class="search-input-inner">
        <div class="input-div">
          <input
            autocomplete="off"
            class="search-input autocomplete ui-autocomplete-input"
            placeholder="<?= nxr_h(nxr_t('search_placeholder')) ?>"
            type="text"
          />
          <button>
            <i class="far fa-search"></i>
          </button>
        </div>
      </div>
    </div>

    <div class="search-close-icon" id="close">
      <i class="far fa-times"></i>
    </div>
  </div>

  <!-- Progress -->
  <div class="progress-wrap">
    <svg class="progress-circle svg-content" height="100%" viewBox="-1 -1 102 102" width="100%">
      <path d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98"></path>
    </svg>
  </div>

  <div id="anywhere-home"></div>

  <!-- Scripts -->
  <script src="assets/js/vendor/jquery.min.js"></script>
  <script src="assets/js/plugins/bootstrap.min.js"></script>
  <script src="assets/js/vendor/jquery-ui.js"></script>
  <script src="assets/js/vendor/waw.js"></script>
  <script src="assets/js/vendor/metismenu.js"></script>
  <script src="assets/js/vendor/magnifying-popup.js"></script>
  <script src="assets/js/plugins/swiper.js"></script>
  <script src="assets/js/plugins/counterup.js"></script>
  <script src="assets/js/vendor/waypoint.js"></script>
  <script src="assets/js/plugins/jarallax.min.js"></script>
  <script src="assets/js/plugins/isotop.js"></script>
  <script src="assets/js/plugins/imagesloaded.pkgd.min.js"></script>
  <script src="assets/js/plugins/sticky-sidebar.js"></script>
  <script src="assets/js/plugins/resize-sensor.js"></script>
  <script src="assets/js/plugins/twinmax.js"></script>
  <script src="assets/js/plugins/contact.form.js"></script>
  <script src="assets/js/plugins/nice-select.min.js"></script>
  <script src="assets/js/main.js"></script>
  <script src="assets/js/global-search.js"></script>

  

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    const yearSpan = document.getElementById("year");

    if (yearSpan) {
      yearSpan.textContent = new Date().getFullYear();
    }
  });
</script>
<script>
  /* Language links reload the page with ?lang=xx; stop other click handlers from cancelling them. */
  document.addEventListener("click", function (e) {
    var a = e.target.closest ? e.target.closest(".nx-lang-link") : null;
    if (!a) return;
    e.preventDefault(); e.stopImmediatePropagation();
    window.location.href = a.getAttribute("href");
  }, true);
</script>
</body>
</html>