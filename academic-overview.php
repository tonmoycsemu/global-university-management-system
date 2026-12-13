<?php

// Database Connection
include("admin/config.php");

// Language System
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

// Current Language
$aoLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($aoLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $aoLang = 'en';
}

if (!function_exists('ao_e')) {
    function ao_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Text in the visitor's language, English when the translation is empty. */
if (!function_exists('ao_t')) {
    function ao_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
    }
}

/* Paragraph text: escaped, line breaks kept. */
if (!function_exists('ao_p')) {
    function ao_p($v)
    {
        return nl2br(ao_e($v), false);
    }
}

/* Empty link = button / item stays on the page (same as before). */
if (!function_exists('ao_href')) {
    function ao_href($url)
    {
        $url = trim((string)$url);
        return $url !== '' ? $url : 'javascript:void(0);';
    }
}

/* Rows of one query; a missing table (PHP 8.1+ throws) only hides that part instead of breaking the page. */
if (!function_exists('ao_fetch')) {
    function ao_fetch($conn, $sql)
    {
        $rows = [];
        try {
            $res = mysqli_query($conn, $sql);
            while ($res && ($row = mysqli_fetch_assoc($res)))
                $rows[] = $row;
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

// Page Data
$aoSet = ao_fetch(
    $conn,
    "SELECT * FROM academic_overview_settings
     WHERE id = 1
     LIMIT 1"
)[0] ?? [];

$aoStats = ao_fetch(
    $conn,
    "SELECT * FROM academic_overview_stats
     WHERE status = 'Active'
     ORDER BY sort_order ASC, id ASC"
);

$aoLearning = ao_fetch(
    $conn,
    "SELECT * FROM academic_overview_learning
     WHERE status = 'Active'
     ORDER BY sort_order ASC, id ASC"
);

$aoPrograms = ['undergraduate' => [], 'graduate' => []];

foreach (
    ao_fetch(
        $conn,
        "SELECT * FROM academic_overview_programs
         WHERE status = 'Active'
         ORDER BY sort_order ASC, id ASC"
    ) as $aoRow
) {
    if (isset($aoPrograms[$aoRow['level']]))
        $aoPrograms[$aoRow['level']][] = $aoRow;
}

/* Which sections are switched on in the admin panel. */
$aoShow = [];
foreach (['intro', 'stats', 'ug', 'gr', 'learn', 'tour'] as $aoKey) {
    $aoShow[$aoKey] = $aoSet && ($aoSet[$aoKey . '_status'] ?? 'Active') === 'Active';
}
$aoShow['stats'] = $aoShow['stats'] && $aoStats;
$aoShow['learn'] = $aoShow['learn'] && $aoLearning;

/* Undergraduate / Graduate rows: same layout, image on opposite sides. */
$aoRows = [];
foreach (['ug' => 'undergraduate', 'gr' => 'graduate'] as $aoKey => $aoLevel) {
    if (!$aoShow[$aoKey])
        continue;

    $aoRows[$aoKey] = [
        'title'    => ao_t($aoSet, $aoKey . '_title', $aoLang),
        'desc'     => ao_t($aoSet, $aoKey . '_desc', $aoLang),
        'btn'      => ao_t($aoSet, $aoKey . '_btn', $aoLang),
        'btn_url'  => ao_href($aoSet[$aoKey . '_btn_url'] ?? ''),
        'image'    => (string)($aoSet[$aoKey . '_image'] ?? ''),
        'programs' => $aoPrograms[$aoLevel],
    ];
}
$aoVideo = trim((string)($aoSet['tour_video_url'] ?? ''));
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Academic Overview</title>
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.svg">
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
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'academic-overview'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- about university -->
    <?php
    if ($aoShow['intro']):
        $aoIntroTitle = ao_t($aoSet, 'intro_title', $aoLang);
        $aoIntroDesc = ao_t($aoSet, 'intro_desc', $aoLang);
    ?>
    <section class="rts-about-university pt--100 pb--80">
        <div class="container">
            <div class="row">
                <div class="rts-section">
                    <div class="col-lg-4 col-md-3 col-sm-12">
                        <h3 class="rts-section-title"><?= ao_e($aoIntroTitle) ?></h3>
                    </div>
                    <?php if ($aoIntroDesc !== ''): ?>
                    <div class="col-lg-8 col-md-9 col-sm-12">
                        <p class="rts-section-description">
                            <?= ao_p($aoIntroDesc) ?>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($aoSet['intro_image'])): ?>
            <div class="row">
                <div class="col-12">
                    <div class="academic-picture">
                        <img src="<?= ao_e($aoSet['intro_image']) ?>" alt="<?= ao_e($aoIntroTitle) ?>">
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
    <!-- about university end -->

    <?php if ($aoShow['stats']): ?>
    <div class="rts-funfact ">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10 ">
                    <div class="rts-funfact-wrapper">
                        <?php foreach ($aoStats as $aoStat): ?>
                        <div class="single-cta-item">
                            <h2 class="single-cta-item__title"><?= ao_e(ao_t($aoStat, 'value', $aoLang)) ?></h2>
                            <p><?= ao_e(ao_t($aoStat, 'text', $aoLang)) ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- multi row item -->
    <?php if ($aoRows || $aoShow['learn']): ?>
    <div class="rts-multi-row-section pt--100">
        <div class="container">
            <?php
            if (isset($aoRows['ug'])):
                $aoRow = $aoRows['ug'];
            ?>
            <!-- undergraduate education (image left) -->
            <div class="row g-5 justify-content-center justify-content-start align-items-center">
                <div class="col-lg-7 col-md-11">
                    <div class="rts-multi-row-image">
                        <img src="<?= ao_e($aoRow['image']) ?>" alt="<?= ao_e($aoRow['title']) ?>">
                    </div>
                </div>
                <div class="col-lg-5 col-md-11">
                    <div class="rts-multi-row-content">
                        <h4 class="row-title"><?= ao_e($aoRow['title']) ?></h4>
                        <?php if ($aoRow['desc'] !== ''): ?>
                        <p><?= ao_p($aoRow['desc']) ?></p>
                        <?php endif; ?>
                        <div class="program-list">
                            <?php foreach ($aoRow['programs'] as $aoProg): ?>
                            <a href="<?= ao_e(ao_href($aoProg['link_url'])) ?>" class="program-item">
                                <span><?= ao_e(ao_t($aoProg, 'name', $aoLang)) ?></span> 
                                <i class="fa-regular fa-chevron-right"></i> 
                                <span><?= ao_e(ao_t($aoProg, 'badge', $aoLang)) ?></span>
                            </a>
                            <?php endforeach; ?>
                            <?php if ($aoRow['btn'] !== ''): ?>
                            <a href="<?= ao_e($aoRow['btn_url']) ?>" class="mt--15 about-btn rts-nbg-btn btn-arrow"><span class="btn-text"><?= ao_e($aoRow['btn']) ?></span> <span class="btn-icon"><i class="fa-solid fa-arrow-right"></i></span></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php
            if (isset($aoRows['gr'])):
                $aoRow = $aoRows['gr'];
            ?>
            <!-- graduate education (image right) -->
            <div class="row g-5 justify-content-center justify-content-start align-items-center">
                <div class="col-lg-5 col-md-11">
                    <div class="rts-multi-row-content left-side">
                        <h3 class="row-title"><?= ao_e($aoRow['title']) ?></h3>
                        <?php if ($aoRow['desc'] !== ''): ?>
                        <p><?= ao_p($aoRow['desc']) ?></p>
                        <?php endif; ?>
                        <div class="program-list">
                            <?php foreach ($aoRow['programs'] as $aoProg): ?>
                            <a href="<?= ao_e(ao_href($aoProg['link_url'])) ?>" class="program-item"><span><?= ao_e(ao_t($aoProg, 'name', $aoLang)) ?></span> <i class="fa-regular fa-chevron-right"></i> <span><?= ao_e(ao_t($aoProg, 'badge', $aoLang)) ?></span></a>
                            <?php endforeach; ?>
                            <?php if ($aoRow['btn'] !== ''): ?>
                            <a href="<?= ao_e($aoRow['btn_url']) ?>" class="mt--15 about-btn rts-nbg-btn btn-arrow"><span class="btn-text"><?= ao_e($aoRow['btn']) ?></span> <span class="btn-icon"><i class="fa-solid fa-arrow-right"></i></span></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7 col-md-11">
                    <div class="rts-multi-row-image">
                        <img src="<?= ao_e($aoRow['image']) ?>" alt="<?= ao_e($aoRow['title']) ?>">
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($aoShow['learn']): ?>
            <!-- lifelong learning / professional development -->
            <div class="row g-5 justify-content-center justify-content-start align-items-center">
                <div class="col-lg-7 col-md-11">
                    <div class="rts-multi-row-image">
                        <img src="<?= ao_e($aoSet['learn_image'] ?? '') ?>" alt="<?= ao_e(ao_t($aoLearning[0], 'title', $aoLang)) ?>">
                    </div>
                </div>
                <div class="col-lg-5 col-md-11">
                    <div class="rts-multi-row-content">
                        <div class="program-list">
                            <?php
                            foreach ($aoLearning as $aoItem):
                                $aoItemDesc = ao_t($aoItem, 'desc', $aoLang);
                                $aoItemBtn = ao_t($aoItem, 'btn_text', $aoLang);
                            ?>
                            <div class="single-list">
                                <h4 class="row-title"><?= ao_e(ao_t($aoItem, 'title', $aoLang)) ?></h4>
                                <?php if ($aoItemDesc !== ''): ?>
                                <p><?= ao_p($aoItemDesc) ?></p>
                                <?php endif; ?>
                                <?php if ($aoItemBtn !== ''): ?>
                                <a href="<?= ao_e(ao_href($aoItem['btn_url'])) ?>" class="about-btn rts-nbg-btn btn-arrow"><span class="btn-text"><?= ao_e($aoItemBtn) ?></span> <span class="btn-icon"><i class="fa-solid fa-arrow-right"></i></span></a>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <!-- multi row item end -->

    <!-- campus tour -->
    <?php
    if ($aoShow['tour']):
        $aoTourTitle = ao_t($aoSet, 'tour_title', $aoLang);
        $aoTourDesc = ao_t($aoSet, 'tour_desc', $aoLang);
        $aoTourBtn = ao_t($aoSet, 'tour_btn', $aoLang);
    ?>
    <section class="rts-campus-tour rts-section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <h2 class="section-title rt-center mb--50"><?= ao_e($aoTourTitle) ?></h2>
                <?php if (!empty($aoSet['tour_image'])): ?>
                <div class="col-12">
                    <div class="rts-video-section height-500 mb--50">
                        <?php if ($aoVideo !== ''): ?>
                        <a href="<?= ao_e($aoVideo) ?>" class="rts-video-section-player popup-video video-btn">
                            <i class="fa-sharp fa-solid fa-play"></i>
                        </a>
                        <?php endif; ?>
                        <img src="<?= ao_e($aoSet['tour_image']) ?>" alt="<?= ao_e($aoTourTitle) ?>">
                    </div>
                </div>
                <?php endif; ?>
                <?php if ($aoTourDesc !== '' || $aoTourBtn !== ''): ?>
                <div class="col-lg-8">
                    <div class="rts-video-section-text rt-center mx-3">
                        <?php if ($aoTourDesc !== ''): ?>
                        <p><?= ao_p($aoTourDesc) ?></p>
                        <?php endif; ?>
                        <?php if ($aoTourBtn !== ''): ?>
                        <a href="<?= ao_e(ao_href($aoSet['tour_btn_url'] ?? '')) ?>" class="mt--15 about-btn rts-nbg-btn btn-arrow">
                            <span class="btn-text"><?= ao_e($aoTourBtn) ?></span>
                            <span class="btn-icon"><i class="fa-solid fa-arrow-right"></i></span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <!-- campus tour end -->
    <?php endif; ?>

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
        function changeLanguage(lang) {
            fetch("set-language.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: "lang=" + lang
            }).then(function () {
                location.reload();
            });
        }
    </script>
</body>

</html>
