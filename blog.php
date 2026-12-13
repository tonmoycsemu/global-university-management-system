<?php
include("admin/config.php");
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

$bpLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($bpLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $bpLang = 'en';
}

if (!function_exists('bp_e')) {
    function bp_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Text in the visitor's language, English when the translation is empty. */
if (!function_exists('bp_t')) {
    function bp_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
    }
}

/* Card date in the visitor's language */
if (!function_exists('bp_date')) {
    function bp_date($value, $lang, $withTime = true)
    {
        $ts = strtotime((string)$value);
        if (!$ts) {
            return '';
        }

        $months = [
            'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'bn' => ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'],
            'fr' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'],
            'es' => ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'],
            'ru' => ['янв.', 'февр.', 'марта', 'апр.', 'мая', 'июня', 'июля', 'авг.', 'сент.', 'окт.', 'нояб.', 'дек.'],
        ];

        $m   = $months[$lang] ?? $months['en'];
        $out = date('j', $ts) . ' ' . $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);

        if ($withTime) {
            $h   = (int)date('G', $ts);
            $h12 = ($h % 12) ?: 12;
            $min = date('i', $ts);

            if ($lang === 'bn') {
                $part = $h < 4 ? 'রাত' : ($h < 6 ? 'ভোর' : ($h < 12 ? 'সকাল' : ($h < 15 ? 'দুপুর' : ($h < 18 ? 'বিকাল' : ($h < 20 ? 'সন্ধ্যা' : 'রাত')))));
                $out .= ', ' . $part . ' ' . $h12 . ':' . $min;
            } elseif ($lang === 'es') {
                $out .= ', ' . $h12 . ':' . $min . ($h < 12 ? ' a. m.' : ' p. m.');
            } elseif ($lang === 'fr' || $lang === 'ru') {
                $out .= ', ' . date('H:i', $ts);
            } else {
                $out .= ', ' . date('g:i a', $ts);
            }
        }

        if ($lang === 'bn') {
            $out = strtr($out, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        }

        return $out;
    }
}

/* Rows of one query */
if (!function_exists('bp_fetch')) {
    function bp_fetch($conn, $sql)
    {
        $rows = [];
        try {
            $res = mysqli_query($conn, $sql);
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $rows[] = $row;
            }
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

$bpSet = bp_fetch($conn, "SELECT * FROM blog_page_settings WHERE id = 1 LIMIT 1")[0] ?? [];
// Newest date first
$bpPosts = bp_fetch($conn, "SELECT * FROM blog_page_posts WHERE status = 'Active' ORDER BY published_at DESC, id ASC");

$bpReadMore = bp_t($bpSet, 'read_more', $bpLang);
if ($bpReadMore === '') {
    $bpReadMore = 'Read More';
}

$bpEmptyText = bp_t($bpSet, 'empty_text', $bpLang);
if ($bpEmptyText === '') {
    $bpEmptyText = 'No blog posts yet. Please check back soon.';
}

$bpShowTime = ($bpSet['show_time'] ?? 'Yes') !== 'No';

/* Breadcrumb banner + texts */
$bpCrumb       = bp_fetch($conn, "SELECT * FROM blog_page_crumb WHERE id = 1 LIMIT 1")[0] ?? [];
$bpCrumbHome   = bp_t($bpCrumb, 'home', $bpLang)   ?: 'Home';
$bpCrumbParent = bp_t($bpCrumb, 'parent', $bpLang) ?: 'Blogs';
$bpCrumbTitle  = bp_t($bpCrumb, 'title', $bpLang)  ?: 'University Blog';
$bpPageTitle   = bp_t($bpCrumb, 'page_title', $bpLang) ?: 'Nexora University | Blog';
$bpCrumbImage  = trim((string)($bpCrumb['image'] ?? ''));

if ($bpCrumbImage === '' || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|/)|\.\.~i', $bpCrumbImage) || !is_file(__DIR__ . '/' . $bpCrumbImage)) {
    $bpCrumbImage = 'assets/images/banner/breadcrumb.jpg';
}
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= bp_e($bpPageTitle); ?></title>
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

    <style>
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

    /* =========================
       BLOG / BLOG DETAILS BUTTON FIX
    ========================= */

    .rts-theme-btn.with-arrow,
    .rts-theme-btn.btn-arrow,
    .rts-theme-btn.primary.with-arrow,
    .rts-theme-btn.with-arrow.btn-white {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        white-space: nowrap;
    }

    .rts-theme-btn.with-arrow .btn-text,
    .rts-theme-btn.btn-arrow .btn-text,
    .rts-theme-btn.primary.with-arrow .btn-text,
    .rts-theme-btn.with-arrow.btn-white .btn-text {
        display: inline-block !important;
        transform: none !important;
        writing-mode: horizontal-tb !important;
        white-space: nowrap !important;
        line-height: 1.2;
        text-align: center;
    }

    .rts-theme-btn.with-arrow .btn-icon,
    .rts-theme-btn.btn-arrow .btn-icon,
    .rts-theme-btn.primary.with-arrow .btn-icon,
    .rts-theme-btn.with-arrow.btn-white .btn-icon {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        transform: none !important;
        line-height: 1;
    }

    .rts-theme-btn.with-arrow .btn-icon i,
    .rts-theme-btn.btn-arrow .btn-icon i,
    .rts-theme-btn.primary.with-arrow .btn-icon i,
    .rts-theme-btn.with-arrow.btn-white .btn-icon i {
        transform: none !important;
        line-height: 1;
    }
    
    /* BLOG CARDS */
    :root {
      --bpc-red: #b5002d;
      --bpc-dark: #1a1a2e;
    }

    .rts-blog.v_3 .row {
      row-gap: 56px;
    }

    .rts-blog.v_3 .row > [class*="col-"] {
      display: flex;
    }

    .bpc-card {
      position: relative;
      width: 100%;
      display: flex;
      flex-direction: column;
      border-radius: 22px;
      background: #fff;
      box-shadow: 0 12px 34px rgba(20, 22, 28, .10);
      transition: transform .35s ease, box-shadow .35s ease;
    }

    .bpc-card:hover {
      transform: translateY(-8px);
      box-shadow: 0 26px 50px rgba(181, 0, 45, .20);
    }

    .bpc-img {
      display: block;
      border-radius: 22px 22px 0 0;
      overflow: hidden;
      background: #1a0c12;
    }

    .bpc-img img {
      display: block;
      width: 100%;
      aspect-ratio: 5 / 3;
      object-fit: cover;
      transition: transform .6s ease;
    }

    .bpc-card:hover .bpc-img img {
      transform: scale(1.06);
    }

    .bpc-stamp {
      position: absolute;
      z-index: 2;
      left: 22px;
      top: 0;
      transform: translateY(-50%);
      width: 64px;
      padding: 9px 0 8px;
      border-radius: 16px;
      background: var(--bpc-red);
      color: #fff;
      text-align: center;
      line-height: 1;
      box-shadow: 0 10px 22px rgba(181, 0, 45, .35);
    }

    .bpc-stamp b {
      display: block;
      font-size: 25px;
      color: #fff;
    }

    .bpc-stamp small {
      display: block;
      margin-top: 4px;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      color: rgba(255, 255, 255, .92);
    }

    .bpc-year {
      position: absolute;
      z-index: 2;
      right: 20px;
      top: 0;
      transform: translateY(-50%);
      padding: 7px 15px;
      border-radius: 999px;
      background: #fff;
      color: var(--bpc-red);
      border: 1px solid rgba(181, 0, 45, .25);
      font-size: 13px;
      font-weight: 700;
      box-shadow: 0 8px 18px rgba(20, 22, 28, .12);
    }

    .bpc-body {
      flex: 1;
      display: flex;
      flex-direction: column;
      padding: 44px 24px 24px;
    }

    .bpc-title {
      margin: 0 0 14px;
      font-size: 20px;
      line-height: 1.4;
      min-height: 56px;
    }

    .bpc-title a {
      color: var(--bpc-dark);
      display: -webkit-box;
      -webkit-line-clamp: 3;
      -webkit-box-orient: vertical;
      overflow: hidden;
      overflow-wrap: anywhere;
      transition: color .25s;
    }

    .bpc-title a:hover {
      color: var(--bpc-red);
    }

    .bpc-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 4px;
    }

    .bpc-meta span {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 7px 13px;
      border-radius: 999px;
      background: #f6eef0;
      color: #444;
      font-size: 13px;
    }

    .bpc-meta i {
      color: var(--bpc-red);
    }

    .bpc-link {
      margin-top: auto;
      padding-top: 18px;
      display: inline-flex;
      align-items: center;
      gap: 9px;
      color: var(--bpc-red);
      font-size: 17px;
      font-weight: 600;
      transition: gap .25s;
    }

    .bpc-link:hover {
      gap: 14px;
      color: #8f0023;
    }

    .rts-blog.v_3 .bp-empty-text {
      text-align: center;
      font-size: 18px;
      padding: 40px 0;
      margin: 0;
    }
    </style>
</head>

<body>
    <!-- header area start -->
    <header class="header v__5  header__sticky">
        <div class="container-fluid">
            <div class="row">
                <div class="col-xl-12">
                    <div class="header__wrapper">
                        <div class="header__logo">
                            <a href="index.php" class="header__logo--link">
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

                                <div id="search-btn" class="search__trigger">
                                    <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                                </div>

                                <div id="menu-btn" class="menu__trigger">
                                    <img src="assets/images/icon/menu__bar-2.svg" alt="bar">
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
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url(<?= bp_e($bpCrumbImage); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.php"><?= bp_e($bpCrumbHome); ?></a></li>
                            <li class="breadcrumb-item active" aria-current="page"><?= bp_e($bpCrumbParent); ?></li>
                        </ul>
                        <h2 class="section-title"><?= bp_e($bpCrumbTitle); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- BREADCRUMB AREA END -->


    <!-- university blog list -->
    <div class="rts-blog v_3 rts-section-padding">
        <div class="container">
            <div class="row justify-content-md-start justify-content-sm-center g-5">
                <?php if (!$bpPosts): ?>
                <div class="col-12">
                    <p class="bp-empty-text"><?= bp_e($bpEmptyText) ?></p>
                </div>
                <?php endif; ?>
                <?php foreach ($bpPosts as $bpPost):
                    $bpUrl = 'blog-details.php?id=' . (int)$bpPost['id'];
                    $bpTitle = bp_t($bpPost, 'title', $bpLang);
                ?>
                <!-- single blog item (same card style as the Events page) -->
                <?php
                    $bpTs   = strtotime((string)$bpPost['published_at']);
                    $bpFull = bp_date($bpPost['published_at'], $bpLang, $bpShowTime);
                    $bpTime = ($bpShowTime && strpos($bpFull, ', ') !== false) ? substr($bpFull, strpos($bpFull, ', ') + 2) : '';
                    $bpShortM = ['en'=>['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
                                 'bn'=>['জানু','ফেব্রু','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টে','অক্টো','নভে','ডিসে'],
                                 'fr'=>['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'],
                                 'es'=>['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'],
                                 'ru'=>['янв','фев','мар','апр','май','июн','июл','авг','сен','окт','ноя','дек']][$bpLang] ?? [];
                    $bpDay = $bpTs ? date('d', $bpTs) : ''; $bpYear = $bpTs ? date('Y', $bpTs) : '';
                    if ($bpLang === 'bn') { $bn = ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']; $bpDay = strtr($bpDay, $bn); $bpYear = strtr($bpYear, $bn); }
                    $bpMon = ($bpTs && $bpShortM) ? $bpShortM[(int)date('n', $bpTs) - 1] : '';
                ?>
                <div class="col-sm-10 col-md-6 col-lg-6 col-xl-4">
                    <article class="bpc-card">
                        <a class="bpc-img" href="<?= bp_e($bpUrl) ?>">
                            <img src="<?= bp_e($bpPost['image']) ?>" alt="<?= bp_e($bpTitle) ?>" loading="lazy">
                        </a>
                        <?php if ($bpTs): ?>
                        <div class="bpc-stamp"><b><?= bp_e($bpDay) ?></b><small><?= bp_e($bpMon) ?></small></div>
                        <span class="bpc-year"><?= bp_e($bpYear) ?></span>
                        <?php endif; ?>
                        <div class="bpc-body">
                            <h5 class="bpc-title"><a href="<?= bp_e($bpUrl) ?>"><?= bp_e($bpTitle) ?></a></h5>
                            <?php if ($bpTime !== ''): ?>
                            <div class="bpc-meta"><span><i class="fa-sharp fa-thin fa-clock"></i><?= bp_e($bpTime) ?></span></div>
                            <?php endif; ?>
                            <a href="<?= bp_e($bpUrl) ?>" class="bpc-link"><?= bp_e($bpReadMore) ?> <i class="fa-regular fa-arrow-right"></i></a>
                        </div>
                    </article>
                </div>
                <!-- single blog item end -->
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <!-- university blog list end -->

    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/others-footer.php'; ?>

    <!-- Offcanvas Menu Part -->
    <?php include __DIR__ . '/includes/offcanvas-menu.php'; ?>

    <div class="search-input-area">
    <div class="container">
        <div class="search-input-inner">
            <div class="input-div">
                <input class="search-input autocomplete ui-autocomplete-input" type="text" data-placeholder="search_placeholder" placeholder="Search by keyword or #" autocomplete="off">
                <button><i class="far fa-search"></i></button>
            </div>
        </div>
    </div>
        <div id="close" class="search-close-icon"><i class="far fa-times"></i></div>
    </div>

    <!-- rts backto top start -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" width="100%" height="100%" viewBox="-1 -1 102 102">
            <path d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98" style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"></path>
        </svg>
    </div>
    <!-- rts back to top end -->
    <div id="anywhere-home" class="">
    </div>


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