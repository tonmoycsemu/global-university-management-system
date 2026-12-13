
<?php

// Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Connection
require_once __DIR__ . '/admin/config.php';

// Language System
require_once __DIR__ . '/includes/language.php';

// Current Language
$aboutLang = $_SESSION['lang'] ?? 'en';

if (!in_array($aboutLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $aboutLang = 'en';
}

// Multilingual Text Function
function aboutPageText($json, $language, $fallback = '') {
    $data = json_decode((string)$json, true);

    if (!is_array($data)) {
        return $fallback;
    }

    $value = $data[$language] ?? $data['en'] ?? '';

    return trim((string)$value) !== ''
        ? $value
        : $fallback;
}

// Image Function
function aboutPageImage($path, $fallback) {
    $path = trim((string)$path);

    return htmlspecialchars(
        $path !== '' ? $path : $fallback,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Fetch About Settings
$aboutSettingsResult = $conn->query(
    "SELECT * FROM about_page_settings
     WHERE id=1 AND is_active=1 LIMIT 1"
);

$aboutSettings = $aboutSettingsResult
    ? $aboutSettingsResult->fetch_assoc()
    : null;

if ($aboutSettings):
    $aboutMissionResult = $conn->query(
        "SELECT * FROM about_mission_items
         WHERE is_active=1
         ORDER BY sort_order ASC, id ASC"
    );

    $aboutMissionItems = [];

    if ($aboutMissionResult) {
        while ($missionRow = $aboutMissionResult->fetch_assoc()) {
            $aboutMissionItems[] = $missionRow;
        }
    }

?>

<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | About University</title>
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

        /* About Page - Funfact Text Fix */
        .rts-funfact-wrapper .single-cta-item {
            text-align: center !important;
            padding: 20px 15px;
            min-width: 0;
        }

        .rts-funfact-wrapper .single-cta-item__title {
            text-align: center !important;
            white-space: nowrap;
        }

        .rts-funfact-wrapper .single-cta-item p {
            text-align: center !important;
            word-spacing: normal !important;
            letter-spacing: normal !important;
            line-height: 1.7;
            max-width: 220px;
            margin: 10px auto 0;
            overflow-wrap: normal;
            word-break: normal;
        }

        .rts-funfact-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 15px;
        }

        .rts-funfact-wrapper .single-cta-item {
            flex: 1 1 200px;
        }

        @media (max-width: 767px) {
            .rts-funfact-wrapper {
                flex-direction: column;
            }

            .rts-funfact-wrapper .single-cta-item {
                width: 100%;
            }
        }

        /* Equal Height: About Image & Statistics Cards */

        .rts-about-university .row.g-5 {
            align-items: stretch !important;
        }

        .rts-about-university .rts-about-section {
            height: 100%;
        }

        .rts-about-university .rts-about-section img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .rts-about-university .rts-about-details {
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 15px;
        }

        .rts-about-university .single-about-info {
            flex: 1;
            min-height: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 20px 25px;
        }

        .rts-about-university .single-about-info .content img {
            width: 65px !important;
            height: 65px !important;
            object-fit: contain;
            flex-shrink: 0;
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
    <?php bb_render($conn, 'about'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- about university -->
    <section class="rts-about-university rts-section-padding">
        <div class="container">
            <div class="row">
                <div class="rts-section">
                    <div class="col-lg-4 col-md-5">
                        <h3 class="rts-section-title"><?= htmlspecialchars(aboutPageText($aboutSettings['about_title_json'], $aboutLang, $lang['about_university'] ?? 'About University'), ENT_QUOTES, 'UTF-8'); ?></h3>
                    </div>
                    <div class="col-lg-8 col-md-7">
                        <p class="rts-section-description"><?= nl2br(htmlspecialchars(aboutPageText($aboutSettings['about_description_json'], $aboutLang, $lang['about_university_description'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                    </div>
                </div>
            </div>
            <div class="row g-5 justify-content-md-center justify-content-start">
                <div class="col-lg-7 col-xl-8 col-md-11">
                    <div class="rts-about-section">
                        <img src="<?= aboutPageImage($aboutSettings['about_image'], 'assets/images/about/about-01.jpg'); ?>" alt="About University">
                    </div>
                </div>
                <div class="col-lg-5 col-xl-4 col-md-11">
                    <div class="rts-about-details">
                        <?php foreach ([
                            ['students_value', 'students_label_json', 'students_icon', 'assets/images/icon/11.svg', 'undergraduate_graduate_students'],
                            ['faculty_value', 'faculty_label_json', 'faculty_icon', 'assets/images/icon/12.svg', 'faculty_staff'],
                            ['alumni_value', 'alumni_label_json', 'alumni_icon', 'assets/images/icon/13.svg', 'alumni_worldwide']
                        ] as $stat): ?>
                        <div class="single-about-info">
                            <div class="content">
                                <h3 class="title"><?= htmlspecialchars($aboutSettings[$stat[0]] ?? '', ENT_QUOTES, 'UTF-8'); ?></h3>
                                <img src="<?= aboutPageImage($aboutSettings[$stat[2]] ?? '', $stat[3]); ?>" alt="">
                            </div>
                            <div class="desc">
                                <p><?= htmlspecialchars(aboutPageText($aboutSettings[$stat[1]], $aboutLang, $lang[$stat[4]] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- about university end -->

    <!-- history -->
    <div class="rts-history">
        <div class="container">
            <div class="row g-5 justify-content-md-center justify-content-start align-items-center">
                <div class="col-lg-6 col-md-11">
                    <div class="rts-history-image">
                        <img src="<?= aboutPageImage($aboutSettings['history_image'], 'assets/images/about/history.jpg'); ?>" alt="History">
                    </div>
                </div>
                <div class="col-lg-6 col-md-11">
                    <div class="rts-history-section">
                        <h4 class="rts-section-title mb--40"><?= htmlspecialchars(aboutPageText($aboutSettings['history_title_json'], $aboutLang, $lang['history_of_unipix'] ?? 'History of Unipix'), ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p><?= nl2br(htmlspecialchars(aboutPageText($aboutSettings['history_description_json'], $aboutLang, $lang['history_description'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- history end -->

    <!-- funfact -->
    <div class="rts-funfact rts-section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="rts-funfact-wrapper">
                        <?php
                        $facts = [
                            ['funfact_one_value', 'funfact_one_label_json', 'post_graduation_success'],
                            ['funfact_two_value', 'funfact_two_label_json', 'create_futures'],
                            ['funfact_three_value', 'funfact_three_label_json', 'materials_rd']
                        ];

                        foreach ($facts as $fact):
                            $factValue = $aboutSettings[$fact[0]] ?? '';
                            $factLabel = aboutPageText(
                                $aboutSettings[$fact[1]] ?? '',
                                $aboutLang,
                                $lang[$fact[2]] ?? ''
                            );
                        ?>
                        <div class="single-cta-item">
                            <h2 class="single-cta-item__title">
                                <?= htmlspecialchars($factValue, ENT_QUOTES, 'UTF-8'); ?>
                            </h2>
                            <p>
                                <?= htmlspecialchars($factLabel, ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- funfact end -->

    <!-- mission -->
    <section class="rts-mission">
        <div class="container">
            <div class="row justify-content-center rt-center">
                <div class="rts-section mb--50">
                    <h2 class="rts-section-title"><?= htmlspecialchars(aboutPageText($aboutSettings['mission_title_json'], $aboutLang, $lang['mission_values'] ?? 'Mission & Values'), ENT_QUOTES, 'UTF-8'); ?></h2>
                </div>
            </div>
            <div class="row">
                <div class="col-lg-12">
                    <div class="rts-timeline-section">
                        <div class="rts-timeline-content">
                            <div class="left-side">
                                <?php
                                foreach ($aboutMissionItems as $index => $mission):
                                    if ($index < (int)ceil(count($aboutMissionItems) / 2)):
                                ?>
                                <div class="single-timeline-item">
                                    <h5 class="timeline-title"><?= htmlspecialchars(aboutPageText($mission['title_json'], $aboutLang), ENT_QUOTES, 'UTF-8'); ?></h5>
                                    <p><?= nl2br(htmlspecialchars(aboutPageText($mission['description_json'], $aboutLang), ENT_QUOTES, 'UTF-8')); ?></p>
                                    <?php if (!empty($mission['image'])): ?>
                                    <img src="<?= aboutPageImage($mission['image'], ''); ?>" alt="<?= htmlspecialchars(aboutPageText($mission['title_json'], $aboutLang), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php endif; ?>
                                </div>
                                <?php endif; endforeach; ?>
                            </div>
                            <div class="separator"></div>
                            <div class="right-side">
                                <?php
                                foreach ($aboutMissionItems as $index => $mission):
                                    if ($index >= (int)ceil(count($aboutMissionItems) / 2)):
                                ?>
                                <div class="single-timeline-item">
                                    <h5 class="timeline-title"><?= htmlspecialchars(aboutPageText($mission['title_json'], $aboutLang), ENT_QUOTES, 'UTF-8'); ?></h5>
                                    <p><?= nl2br(htmlspecialchars(aboutPageText($mission['description_json'], $aboutLang), ENT_QUOTES, 'UTF-8')); ?></p>
                                    <?php if (!empty($mission['image'])): ?>
                                    <img src="<?= aboutPageImage($mission['image'], ''); ?>" alt="<?= htmlspecialchars(aboutPageText($mission['title_json'], $aboutLang), ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php endif; ?>
                                </div>
                                <?php endif; endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- mission end -->

    <!-- campus tour -->
    <section class="rts-campus-tour rts-section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <h2 class="section-title rt-center mb--50"><?= htmlspecialchars(aboutPageText($aboutSettings['campus_title_json'], $aboutLang, $lang['campus_tour'] ?? 'Campus Tour'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <div class="col-12">
                    <div class="rts-video-section height-500 mb--50">
                        <a href="<?= htmlspecialchars($aboutSettings['campus_video_url'] ?: 'https://www.youtube.com/watch?v=Uwq1uiuM_9w', ENT_QUOTES, 'UTF-8'); ?>" class="rts-video-section-player popup-video video-btn">
                            <i class="fa-sharp fa-solid fa-play"></i>
                        </a>
                        <img src="<?= aboutPageImage($aboutSettings['campus_thumbnail'], 'assets/images/about/video-thumb.jpg'); ?>" alt="Campus tour">
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="rts-video-section-text rt-center mx-3">
                        <p><?= nl2br(htmlspecialchars(aboutPageText($aboutSettings['campus_description_json'], $aboutLang, $lang['campus_tour_description'] ?? ''), ENT_QUOTES, 'UTF-8')); ?></p>
                        <a href="campus-life.php" class="mt--15 about-btn rts-nbg-btn btn-arrow">
                            <span class="btn-text"><?= htmlspecialchars(aboutPageText($aboutSettings['campus_button_json'], $aboutLang, $lang['visit_campus'] ?? 'Visit Campus'), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="btn-icon"><i class="fa-solid fa-arrow-right"></i></span>
                        </a>
                    </div>
                </div>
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
