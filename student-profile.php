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
    if ($nxrStudent) $nxrT = nxr_transcript((int)$nxrStudent['id'], 0, $nxrLang);
} catch (Throwable $e) {
    error_log('[student-profile] ' . $e->getMessage());
}
?>

<!DOCTYPE html>

<html lang="<?= nxr_lang() ?>">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title><?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('page_title_profile')) ?></title>
    <link href="assets/images/fav.png" rel="shortcut icon" type="image/x-icon"/>
    <!-- animate css -->
    <link href="assets/css/plugins/animate.min.css" rel="stylesheet"/>
    <!-- fontawesome 6.4.2 -->
    <link href="assets/css/plugins/fontawesome.min.css" rel="stylesheet"/>
    <!-- Reacthemes Icon Css -->
    <link href="assets/fonts/css/rt_icon.css" rel="stylesheet"/>
    <!-- bootstrap min css -->
    <link href="assets/css/vendor/bootstrap.min.css" rel="stylesheet"/>
    <!-- swiper Css 10.2.0 -->
    <link href="assets/css/plugins/swiper.min.css" rel="stylesheet"/>
    <!-- Bootstrap 5.0.2 -->
    <link href="assets/css/vendor/magnific-popup.css" rel="stylesheet"/>
    <!-- metismenu scss -->
    <link href="assets/css/vendor/metismenu.css" rel="stylesheet"/>
    <!-- nice select js -->
    <link href="assets/css/plugins/nice-select.css" rel="stylesheet"/>
    <link href="assets/css/plugins/jquery-ui.css" rel="stylesheet"/>
    <!-- custom style css -->
    <link href="assets/css/style.css" rel="stylesheet"/>
    <link rel="stylesheet" href="assets/css/student-profile.css">

    <style>
    /* ===== Student profile (sp-*) ===== */
    .sp-page{background:#f4f5f9;padding:70px 0 90px}
    .sp-wrap{max-width:1140px;margin:0 auto;padding:0 15px}
    .sp-card{background:#fff;border-radius:22px;box-shadow:0 14px 40px rgba(17,24,39,.07);border:1px solid #eceef3}
    .sp-hero{overflow:hidden}
    .sp-cover{height:150px;background:linear-gradient(120deg,#5e0a1d 0%,#890c25 45%,#c23a55 100%);position:relative}
    .sp-cover:after{content:"";position:absolute;inset:0;background:radial-gradient(circle at 85% -20%,rgba(255,255,255,.22),transparent 55%),radial-gradient(circle at 10% 120%,rgba(255,255,255,.12),transparent 45%)}
    .sp-hero-body{display:flex;align-items:flex-start;gap:26px;padding:0 34px 26px;position:relative;flex-wrap:wrap}
    .sp-avatar{width:140px;height:140px;border-radius:50%;object-fit:cover;border:6px solid #fff;box-shadow:0 10px 26px rgba(0,0,0,.16);background:#fbeef1;color:#890c25;display:flex;align-items:center;justify-content:center;font-size:48px;font-weight:700;flex:0 0 auto;margin-top:-70px}
    .sp-id{flex:1 1 300px;min-width:0;padding-top:18px}
    .sp-id h1{font-size:32px;margin:0 0 4px;line-height:1.2;color:#111827;word-break:break-word}
    .sp-id .prog{color:#5d6677;font-size:17px;margin:0 0 12px}
    .sp-tags{display:flex;gap:8px;flex-wrap:wrap}
    .sp-tag{display:inline-flex;align-items:center;gap:7px;background:#f4f5f8;border-radius:999px;padding:6px 14px;font-size:14px;font-weight:600;color:#1c2230}
    .sp-tag i{color:#890c25}
    .sp-tag.ok{background:#e8f6ee;color:#1f7a4d} .sp-tag.ok i{color:#1f7a4d}
    .sp-hero-cta{padding-top:24px;margin-left:auto}
    .sp-stats{display:grid;grid-template-columns:repeat(3,1fr);border-top:1px solid #eceef3}
    .sp-stat{padding:20px 26px;display:flex;align-items:center;gap:14px}
    .sp-stat + .sp-stat{border-left:1px solid #eceef3}
    .sp-stat .ic{width:46px;height:46px;border-radius:14px;background:#fbeef1;color:#890c25;display:flex;align-items:center;justify-content:center;font-size:19px;flex:0 0 auto}
    .sp-stat b{display:block;font-size:24px;line-height:1.1;color:#111827}
    .sp-stat span{font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:.06em;font-weight:600}
    .sp-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:24px;margin-top:24px}
    .sp-sec{padding:26px 28px}
    .sp-sec + .sp-sec{margin-top:24px}
    .sp-sec h3{font-size:19px;margin:0 0 18px;display:flex;align-items:center;gap:10px;color:#111827}
    .sp-sec h3 i{width:34px;height:34px;border-radius:10px;background:#890c25;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:15px}
    .sp-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px 28px}
    .sp-field{padding:12px 0;border-bottom:1px dashed #e5e7eb;min-width:0}
    .sp-field small{display:block;font-size:12.5px;color:#6b7280;text-transform:uppercase;letter-spacing:.06em;font-weight:600;margin-bottom:4px}
    .sp-field div{font-size:17px;font-weight:600;color:#1f2937;word-break:break-word}
    .sp-contact{list-style:none;margin:0;padding:0}
    .sp-contact li{display:flex;gap:14px;align-items:flex-start;padding:12px 0;border-bottom:1px dashed #e5e7eb}
    .sp-contact li:last-child{border-bottom:0}
    .sp-contact .ic{width:40px;height:40px;border-radius:12px;background:#f4f5f8;color:#890c25;display:flex;align-items:center;justify-content:center;flex:0 0 auto}
    .sp-contact small{display:block;font-size:12.5px;color:#6b7280;text-transform:uppercase;letter-spacing:.06em;font-weight:600}
    .sp-contact a,.sp-contact span{font-size:16px;font-weight:600;color:#1f2937;word-break:break-word}
    .sp-contact a:hover{color:#890c25}
    .sp-empty{padding:60px 30px;text-align:center}
    .sp-empty i{font-size:42px;color:#c9ced8;margin-bottom:14px;display:block}
    .sp-empty h2{font-size:24px;margin:0 0 8px}
    .sp-empty p{color:#6b7280;margin:0}
    @media (max-width:991px){.sp-grid{grid-template-columns:1fr}.sp-hero-cta{width:100%}}
    @media (max-width:640px){
      .sp-page{padding:40px 0 60px}.sp-hero-body{padding:0 20px 22px;gap:12px}
      .sp-avatar{width:112px;height:112px;font-size:38px;margin-top:-56px}.sp-id{padding-top:4px}.sp-hero-cta{padding-top:6px;margin-left:0}.sp-id h1{font-size:25px}
      .sp-stats{grid-template-columns:1fr}.sp-stat + .sp-stat{border-left:0;border-top:1px solid #eceef3}
      .sp-sec{padding:22px 20px}.sp-fields{grid-template-columns:1fr}
    }
  </style>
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

    <!-- BREADCRUMB AREA -->
    <?php $nxrBB = bb_get($conn, 'student-profile', nxr_lang(), ['home' => nxr_t('nav_home'), 'crumb' => nxr_t('profile_heading'), 'title' => nxr_t('profile_heading')]); ?>
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url('<?= bb_e($nxrBB['image']) ?>');">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <div class="breadcrumb-content">
              <ul class="breadcrumb">
                <li class="breadcrumb-item"><a href="student-dashboard.php"><?= bb_e($nxrBB['home']) ?></a></li>                
                <li aria-current="page" class="breadcrumb-item active"><?= bb_e($nxrBB['crumb']) ?></li>
              </ul>
              <h2 class="section-title"><?= bb_e($nxrBB['title']) ?></h2>
            </div>
          </div>
        </div>
      </div>
    </section>
    <!-- BREADCRUMB AREA END -->

    <!-- =========================
      Student Result Profile Page
      ========================= -->

    <div class="sp-page">
      <div class="sp-wrap">
      <?php if (!$nxrStudent): ?>
        <div class="sp-card sp-empty">
          <i class="fa-regular fa-id-card"></i>
          <h2><?= nxr_h($student_name ?: nxr_t('details_title')) ?></h2>
          <p><?= nxr_h(nxr_t('msg_no_profile')) ?></p>
        </div>
      <?php else:
        $nxrProg = nxr_program_label($nxrStudent['department_id'], $nxrStudent['program'], $nxrLang);
        $nxrDob  = $nxrStudent['dob'] ? date('d/m/Y', strtotime($nxrStudent['dob'])) : '-';
        $nxrStatus = $nxrStudent['academic_status'] ?: 'Active';
        $nxrInitials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($nxrStudent['full_name'])), 0, 2))));
      ?>
        <!-- identity card -->
        <div class="sp-card sp-hero">
          <div class="sp-cover"></div>
          <div class="sp-hero-body">
            <?php if ($nxrStudent['image'] !== ''): ?>
              <img class="sp-avatar" src="<?= nxr_h($nxrStudent['image']) ?>" alt="<?= nxr_h(nxr_t('photo_alt')) ?>">
            <?php else: ?>
              <div class="sp-avatar"><?= nxr_h($nxrInitials) ?></div>
            <?php endif; ?>
            <div class="sp-id">
              <h1><?= nxr_h($nxrStudent['full_name']) ?></h1>
              <p class="prog"><?= nxr_h($nxrProg) ?></p>
              <div class="sp-tags">
                <span class="sp-tag"><i class="fa-solid fa-id-card"></i> <?= nxr_h($nxrStudent['student_id']) ?></span>
                <span class="sp-tag"><i class="fa-solid fa-layer-group"></i> <?= nxr_h(nxr_t($nxrStudent['level'] === 'PG' ? 'level_pg' : 'level_ug')) ?></span>
                <span class="sp-tag<?= $nxrStatus === 'Active' ? ' ok' : '' ?>"><i class="fa-solid fa-circle-check"></i> <?= nxr_h(nxr_tv($nxrStatus)) ?></span>
              </div>
            </div>
            <div class="sp-hero-cta">
              <a href="student-results.php" class="rts-theme-btn btn-arrow">
                <b><?= nxr_h(nxr_t('btn_results')) ?></b>
                <span><i class="fa fa-arrow-right"></i></span>
              </a>
            </div>
          </div>
          <div class="sp-stats">
            <div class="sp-stat"><div class="ic"><i class="fa-solid fa-chart-line"></i></div><div><b><?= $nxrT['semesters'] ? number_format((float)$nxrT['cgpa'], 2) : '-' ?></b><span><?= nxr_h(nxr_t('snap_cgpa')) ?></span></div></div>
            <div class="sp-stat"><div class="ic"><i class="fa-solid fa-book-open"></i></div><div><b><?= (int)$nxrT['completed'] ?></b><span><?= nxr_h(nxr_t('snap_semesters')) ?></span></div></div>
            <div class="sp-stat"><div class="ic"><i class="fa-solid fa-award"></i></div><div><b><?= nxr_fmt_credit((float)$nxrT['credits_earned']) ?></b><span><?= nxr_h(nxr_t('snap_credits')) ?></span></div></div>
          </div>
        </div>

        <div class="sp-grid">
          <div>
            <!-- academic -->
            <div class="sp-card sp-sec">
              <h3><i class="fa-solid fa-graduation-cap"></i><?= nxr_h(nxr_t('sec_academic')) ?></h3>
              <div class="sp-fields">
                <?php foreach ([
                    nxr_t('lbl_student_id')      => $nxrStudent['student_id'],
                    nxr_t('lbl_reg_no')          => $nxrStudent['reg_no'] ?: '-',
                    nxr_t('lbl_department')      => nxr_dept_label($nxrStudent['department_id'], $nxrLang),
                    nxr_t('lbl_program')         => $nxrProg,
                    nxr_t('lbl_level')           => nxr_t($nxrStudent['level'] === 'PG' ? 'level_pg' : 'level_ug'),
                    nxr_t('lbl_batch')           => $nxrStudent['batch'] ? nxr_tv($nxrStudent['batch']) : '-',
                    nxr_t('lbl_academic_status') => nxr_tv($nxrStatus),
                ] as $nxrK => $nxrV): ?>
                  <div class="sp-field"><small><?= nxr_h($nxrK) ?></small><div><?= nxr_h($nxrV) ?></div></div>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- personal -->
            <div class="sp-card sp-sec">
              <h3><i class="fa-solid fa-user"></i><?= nxr_h(nxr_t('sec_personal')) ?></h3>
              <div class="sp-fields">
                <div class="sp-field"><small><?= nxr_h(nxr_t('lbl_student_name')) ?></small><div><?= nxr_h($nxrStudent['full_name']) ?></div></div>
                <div class="sp-field"><small><?= nxr_h(nxr_t('lbl_dob')) ?></small><div><?= nxr_h($nxrDob) ?></div></div>
                <div class="sp-field"><small><?= nxr_h(nxr_t('lbl_gender')) ?></small><div><?= nxr_h($nxrStudent['gender'] ? nxr_tv($nxrStudent['gender']) : '-') ?></div></div>
              </div>
            </div>
          </div>

          <!-- contact -->
          <div>
            <div class="sp-card sp-sec">
              <h3><i class="fa-solid fa-address-book"></i><?= nxr_h(nxr_t('sec_contact')) ?></h3>
              <ul class="sp-contact">
                <li><div class="ic"><i class="fa-solid fa-phone"></i></div><div><small><?= nxr_h(nxr_t('lbl_phone')) ?></small>
                  <?php if ($nxrStudent['phone'] !== ''): ?><a href="tel:<?= nxr_h(preg_replace('/[^0-9+]/', '', $nxrStudent['phone'])) ?>"><?= nxr_h($nxrStudent['phone']) ?></a><?php else: ?><span>-</span><?php endif; ?></div></li>
                <li><div class="ic"><i class="fa-solid fa-envelope"></i></div><div><small><?= nxr_h(nxr_t('lbl_email')) ?></small>
                  <?php if ($nxrStudent['email'] !== ''): ?><a href="mailto:<?= nxr_h($nxrStudent['email']) ?>"><?= nxr_h($nxrStudent['email']) ?></a><?php else: ?><span>-</span><?php endif; ?></div></li>
                <li><div class="ic"><i class="fa-solid fa-location-dot"></i></div><div><small><?= nxr_h(nxr_t('lbl_address')) ?></small><span><?= nxr_h($nxrStudent['address'] ?: '-') ?></span></div></li>
              </ul>
            </div>
          </div>
        </div>
      <?php endif; ?>
      </div>
    </div>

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

    <div class="search-input-area">
      <div class="container">
        <div class="search-input-inner">
          <div class="input-div">
            <input autocomplete="off" class="search-input autocomplete ui-autocomplete-input" placeholder="<?= nxr_h(nxr_t('search_placeholder')) ?>" type="text"/>
            <button><i class="far fa-search"></i></button>
          </div>
        </div>
      </div>
      <div class="search-close-icon" id="close"><i class="far fa-times"></i></div>
    </div>

    <!-- rts backto top start -->
    <div class="progress-wrap">
      <svg class="progress-circle svg-content" height="100%" viewbox="-1 -1 102 102" width="100%">
        <path d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98" style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"></path>
      </svg>
    </div>

    <div class="" id="anywhere-home"></div>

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
  (function () { var y = document.getElementById("year"); if (y) y.textContent = new Date().getFullYear(); })();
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