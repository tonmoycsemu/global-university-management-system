<?php

include_once("admin/config.php");
require_once __DIR__ . '/admin/um-lib.php';
require_once __DIR__ . '/result-api.php';
require_once __DIR__ . '/includes/breadcrumb-banner.php';
um_ensure_schema($conn);

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}
nxr_lang_switch();
$nxrLang = nxr_lang();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

$umsfStudent = nxr_current_student();
if (!$umsfStudent) {
    header("Location: student-dashboard.php");
    exit();
}

/* $title = page title, $key = banner page key (the banner picture can be changed in the admin Breadcrumb Banner page) */
function umsf_top($title, $key = 'student-extra')
{
    global $conn, $umsfStudent;
    $flash = um_flash_get();
    $nxrBB = bb_get($conn, $key, nxr_lang(), ['home' => nxr_t('nav_home'), 'crumb' => $title, 'title' => $title]);
?>
<!DOCTYPE html>
<html lang="<?= nxr_lang() ?>">
<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title><?= nxr_h(nxr_t('university_name')) ?> | <?= um_e($title) ?></title>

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
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
  .um-s-page{padding:70px 0 70px;background:#f6f8fc}
  .um-s-wrap{max-width:1140px;margin:0 auto;padding:0 18px}
  .um-s{--ink:#1c2230;--slate:#5d6677;--rule:#dde2ea;--maroon:#890c25;--ok:#1f7a4d;--bad:#b42318;--warn:#a15c07;color:var(--ink);font-size:15px;line-height:1.55;font-family:'Inter',Arial,sans-serif}
  .um-s *{box-sizing:border-box}
  .um-s .sub{color:var(--slate);margin:0 0 22px}
  .um-s .card{display:block;background:#fff;border:1px solid var(--rule);border-radius:14px;padding:20px;margin:0 0 20px;box-shadow:none}
  .um-s .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;align-items:end}
  .um-s .k{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--slate)}
  .um-s .v{font-size:24px;font-weight:700;line-height:1.3}
  .um-s .wrap{overflow-x:auto;border:1px solid var(--rule);border-radius:14px;background:#fff;margin:0 0 20px}
  .um-s table{width:100%;border-collapse:collapse;min-width:620px;margin:0}
  .um-s th{background:#f6f7f9;text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--slate);padding:11px 14px;border-bottom:1px solid var(--rule);font-weight:700}
  .um-s td{padding:11px 14px;border-bottom:1px solid #eef0f4;vertical-align:top;color:var(--ink)}
  .um-s tr:last-child td{border-bottom:0}
  .um-s .pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#eef0f4;color:var(--slate)}
  .um-s .pill.ok{background:#e9f7ef;color:var(--ok)} .um-s .pill.warn{background:#fdf3e1;color:var(--warn)} .um-s .pill.bad{background:#fdf1f0;color:var(--bad)}
  .um-s .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:42px;padding:0 20px;border-radius:999px;border:1px solid var(--maroon);background:var(--maroon);color:#fff;font-weight:700;font-size:14px;cursor:pointer;text-decoration:none;line-height:1}
  .um-s .btn:hover{background:#6c0a1d;border-color:#6c0a1d;color:#fff}
  .um-s .btn.ghost{background:#fff;color:var(--ink);border-color:var(--rule)}
  .um-s .btn.ghost:hover{background:#f5f6f8;color:var(--ink)}
  .um-s .btn.sm{height:34px;padding:0 14px;font-size:13px}
  .um-s label{display:block;font-weight:600;font-size:13px;margin:0 0 6px;color:var(--ink)}
  .um-s input,.um-s select{width:100%;height:46px;border:1px solid var(--rule);border-radius:10px;padding:0 14px;font-size:14px;background:#fff;color:var(--ink)}
  .um-s .nice-select{width:100%;height:46px;line-height:44px;border-radius:10px;border:1px solid var(--rule);float:none}
  .um-s .nice-select .list{width:100%;max-height:280px;overflow:auto}
  .um-s .flash{padding:12px 16px;border-radius:10px;margin-bottom:18px;font-weight:600}
  .um-s .flash.ok{background:#e9f7ef;color:var(--ok)} .um-s .flash.err{background:#fdf1f0;color:var(--bad)}
  .um-s .empty{padding:26px;text-align:center;color:var(--slate)}
  .um-s :focus-visible{outline:2px solid var(--maroon);outline-offset:2px}
  /* plain native scrolling, footer always reachable */
  .rts-breadcrumb,.breadcumb-bg{background-attachment:scroll !important}
  html{scroll-behavior:auto !important;height:auto !important;overflow-y:auto !important}
  body{height:auto !important;min-height:100vh;overflow-y:visible !important;position:static !important}
  .copyright{display:block !important;position:relative !important;clear:both}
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

  <!-- Breadcrumb -->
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

  <section class="um-s-page">
    <div class="um-s-wrap"><div class="um-s">
<?php if ($flash): ?>
      <div class="flash <?= $flash['type'] === 'success' ? 'ok' : 'err' ?>" role="status"><?= um_e($flash['text']) ?></div>
<?php endif; ?>
<?php
}

function umsf_bottom()
{
?>
    </div></div>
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
<?php
}