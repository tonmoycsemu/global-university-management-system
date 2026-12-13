<?php

include_once __DIR__ . '/admin/config.php';
include("includes/language.php");

$researchPageDb = $conn ?? $con ?? $mysqli ?? null;
if (!$researchPageDb instanceof mysqli) {
    die('Database connection not found. Please check config.php.');
}
$researchPageDb->set_charset('utf8mb4');



$researchPageLang = strtolower(
    substr(
        (string)($current_lang ?? ($_SESSION['lang'] ?? ($_SESSION['language'] ?? 'en'))),
        0,
        2
    )
);

$researchPageLanguages = ['en', 'bn', 'fr', 'es', 'ru'];

if (!in_array($researchPageLang, $researchPageLanguages, true)) {
    $researchPageLang = 'en';
}


$researchPageLanguageNames = [
    'en' => 'English',
    'bn' => 'Bengali',
    'fr' => 'French',
    'es' => 'Spanish',
    'ru' => 'Russian'
];

$currentLanguageName = $researchPageLanguageNames[$researchPageLang];

function research_page_escape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function research_page_translation($json, $language = 'en'): string {
    $translations = json_decode((string)$json, true);
    if (!is_array($translations)) return '';
    return (string)($translations[$language] ?? $translations['en'] ?? '');
}

$researchPageContent = [
    'hero' => [],
    'stat' => [],
    'enterprise' => [],
    'area_intro' => [],
    'area_card' => [],
    'area_text' => []
];

$researchQuery = $researchPageDb->query(
    "SELECT * FROM research_content
     WHERE is_active = 1
     ORDER BY FIELD(section,'hero','stat','enterprise','area_intro','area_card','area_text'),
              sort_order ASC, id ASC"
);

if ($researchQuery) {
    while ($researchItem = $researchQuery->fetch_assoc()) {
        $sectionName = $researchItem['section'];
        if (array_key_exists($sectionName, $researchPageContent)) {
            $researchPageContent[$sectionName][] = $researchItem;
        }
    }
}

$researchHero = $researchPageContent['hero'][0] ?? [];
$researchAreaIntro = $researchPageContent['area_intro'][0] ?? [];
?>

<!DOCTYPE html>
<html lang="<?=research_page_escape($researchPageLang)?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Research</title>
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
        ========================== */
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
        ========================== */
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
        ========================== */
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
        ========================== */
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
        ========================== */
        .submenu.sub__style li:hover > a {
            background: transparent !important;
            box-shadow: none !important;
        }

        /* =========================
           CLEAN UNDERLINE ANIMATION
        ========================== */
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

        /* parent row */
.research__items .row {
    display: flex;
    flex-wrap: wrap;
}

/* column */
.research__items .col-lg-4 {
    display: flex;
}

/* card */
.research-procedure {
    display: flex;
    flex-direction: column;
    justify-content: center;   /* vertical center */
    align-items: center;       /* horizontal center */
    text-align: center;

    height: 100%;
    width: 100%;
    padding: 30px;

    background: #f9f9f9; /* optional */
}

/* content spacing fix */
.research-procedure a,
.research-procedure p {
    margin-top: 10px;
}

/* icon fix */
.research-procedure .icon img {
    width: 40px;
    height: auto;
    margin-bottom: 10px;
}

/* serial position (optional) */
.rt-serial {
    position: absolute;
    top: -15px;
    right: -15px;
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
                                    <span class="selected__lang" id="currentLang">
                                        <?=research_page_escape($currentLanguageName)?>
                                    </span>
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
                                <!-- LANGUAGE SWITCHER END -->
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

    <!-- Research Start -->
    <?php if (!empty($researchHero)): ?>
    <div class="rts-campus-life rts-section-padding">
        <div class="container">
            <div class="row">
                <div class="campus-life">
                    <div class="campus-life__content">
                        <h1 class="rts-section-title"><?=research_page_escape(research_page_translation($researchHero['title_i18n'], $researchPageLang))?></h1>
                        <p class="description w-680" style="text-align: center;"><?=nl2br(research_page_escape(research_page_translation($researchHero['body_i18n'], $researchPageLang)))?></p>
                        <?php if (!empty($researchHero['image_path'])): ?>
                            <div class="campus-video">
                                <img src="<?=research_page_escape($researchHero['image_path'])?>" alt="<?=research_page_escape(research_page_translation($researchHero['title_i18n'], $researchPageLang))?>">
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- Research End -->

    <!-- funfact -->
    <?php if (!empty($researchPageContent['stat'])): ?>
    <div class="rts-funfact v_3">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10 col-lg-12 col-xl-10">
                    <div class="rts-funfact-wrapper">                    
                        <?php foreach ($researchPageContent['stat'] as $stat): ?>
                            <?php
                            // Main statistics value
                            $statValue = research_page_translation(
                                $stat['metric_i18n'] ?? '',
                                $researchPageLang
                            );

                            // Bottom description: body first, then title, then extra
                            $statDescription = research_page_translation(
                                $stat['body_i18n'] ?? '',
                                $researchPageLang
                            );

                            if ($statDescription === '') {
                                $statDescription = research_page_translation(
                                    $stat['title_i18n'] ?? '',
                                    $researchPageLang
                                );
                            }

                            if ($statDescription === '') {
                                $statDescription = research_page_translation(
                                    $stat['extra_i18n'] ?? '',
                                    $researchPageLang
                                );
                            }
                            ?>

                            <div class="single-cta-item">
                                <h2 class="single-cta-item__title">
                                    <?=research_page_escape($statValue)?>
                                </h2>

                                <?php if ($statDescription !== ''): ?>
                                    <p>
                                        <?=research_page_escape($statDescription)?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- funfact end-->

    <!-- research enterprise -->
    <?php if (!empty($researchPageContent['enterprise'])): ?>
    <div class="rts-campus-section rts-section-padding pb-0 v_3">
        <div class="container">
            <div class="row">
                <div class="rts-section rt-center mb--45">
                    <?php
                    $enterpriseHeading = '';
                    foreach ($researchPageContent['enterprise'] as $enterpriseItem) {
                        $enterpriseHeading = research_page_translation($enterpriseItem['extra_i18n'], $researchPageLang);
                        if ($enterpriseHeading !== '') break;
                    }
                    ?>
                    <h3 class="rts-section-title"><?=research_page_escape($enterpriseHeading ?: 'The Research Enterprise')?></h3>
                </div>
            </div>
            <div class="row g-5">
                <?php foreach ($researchPageContent['enterprise'] as $enterpriseItem): ?>
                    <div class="col-lg-4 col-md-6 col-sm-6">
                        <div class="single-item">
                            <div class="single-item__content">
                                <?php if (!empty($enterpriseItem['image_path'])): ?>
                                    <div class="single-item__image">
                                        <img src="<?=research_page_escape($enterpriseItem['image_path'])?>" alt="<?=research_page_escape(research_page_translation($enterpriseItem['title_i18n'], $researchPageLang))?>">
                                    </div>
                                <?php endif; ?>
                                <div class="single-item__meta">
                                    <h5 class="item-title">
                                        <a href="<?=research_page_escape($enterpriseItem['link_url'] ?: 'javascript:void(0);')?>"><?=research_page_escape(research_page_translation($enterpriseItem['title_i18n'], $researchPageLang))?></a>
                                    </h5>
                                    <p class="item-description"><?=research_page_escape(research_page_translation($enterpriseItem['body_i18n'], $researchPageLang))?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- research enterprise end -->

    <!-- research area -->
    <?php if (!empty($researchAreaIntro) || !empty($researchPageContent['area_card']) || !empty($researchPageContent['area_text'])): ?>
    <section class="rts-research-section rts-section-padding">
        <div class="container">
            <div class="row">
                <?php if (!empty($researchAreaIntro)): ?>
                    <div class="rts-research-section__content">
                        <?php if (!empty($researchAreaIntro['image_path'])): ?>
                            <div class="research-image">
                                <img src="<?=research_page_escape($researchAreaIntro['image_path'])?>" alt="<?=research_page_escape(research_page_translation($researchAreaIntro['title_i18n'], $researchPageLang))?>">
                            </div>
                        <?php endif; ?>
                        <div class="rts-section">
                            <h3 class="rts-section-title"><?=research_page_escape(research_page_translation($researchAreaIntro['title_i18n'], $researchPageLang))?></h3>
                            <p class="description"><?=nl2br(research_page_escape(research_page_translation($researchAreaIntro['body_i18n'], $researchPageLang)))?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($researchPageContent['area_card'])): ?>
                    <div class="research__items">
                        <div class="row justify-content-sm-center justify-content-md-start g-5">
                            <?php $researchSerial = 1; ?>
                            <?php foreach ($researchPageContent['area_card'] as $areaCard): ?>
                                <div class="col-lg-4 col-md-6 col-sm-11">
                                    <div class="research-procedure <?=$researchSerial === 2 ? 'primary-style' : ''?>">
                                        <?php if (!empty($areaCard['image_path'])): ?>
                                            <div class="research-image">
                                                <img src="<?=research_page_escape($areaCard['image_path'])?>" alt="<?=research_page_escape(research_page_translation($areaCard['title_i18n'], $researchPageLang))?>">
                                            </div>
                                        <?php endif; ?>
                                        <div class="rt-serial"><?=sprintf('%02d', $researchSerial)?></div>
                                        <?php if (!empty($areaCard['icon_path'])): ?>
                                            <div class="icon"><img src="<?=research_page_escape($areaCard['icon_path'])?>" alt="icon"></div>
                                        <?php endif; ?>
                                        <a href="<?=research_page_escape($areaCard['link_url'] ?: 'javascript:void(0);')?>"><?=research_page_escape(research_page_translation($areaCard['title_i18n'], $researchPageLang))?></a>
                                        <p><?=research_page_escape(research_page_translation($areaCard['body_i18n'], $researchPageLang))?></p>
                                    </div>
                                </div>
                                <?php $researchSerial++; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($researchPageContent['area_text'])): ?>
                    <div class="research__text">
                        <?php foreach ($researchPageContent['area_text'] as $areaText): ?>
                            <div class="research__text--single">
                                <h5 class="rts-section-title"><?=research_page_escape(research_page_translation($areaText['title_i18n'], $researchPageLang))?></h5>
                                <p class="description"><?=nl2br(research_page_escape(research_page_translation($areaText['body_i18n'], $researchPageLang)))?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <!-- research area end -->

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