<?php
include("admin/config.php");
include("includes/language.php");
$campusSettings = [];
$campusItems = ['student_life'=>[], 'arts_culture'=>[]];
if (isset($conn) && $conn instanceof mysqli) {
    $r=$conn->query("SELECT * FROM campus_page_settings WHERE id=1 LIMIT 1");
    if($r) $campusSettings=$r->fetch_assoc() ?: [];
    $r=$conn->query("SELECT * FROM campus_life_items WHERE is_active=1 ORDER BY section_key,sort_order,id");
    if($r) while($x=$r->fetch_assoc()) if(isset($campusItems[$x['section_key']])) $campusItems[$x['section_key']][]=$x;
}
$campusLang=$_SESSION['lang'] ?? 'en';
function campus_text($json,$lang,$fallback='') {
    $a=json_decode($json ?? '',true);
    return is_array($a) ? ($a[$lang] ?? $a['en'] ?? $fallback) : $fallback;
}
function campus_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function campus_setting_text($key,$fallback=''){
    global $campusSettings,$campusLang;
    return campus_text($campusSettings[$key] ?? '',$campusLang,$fallback);
}


function campus_image_url($path, $fallback = '') {

    $path = trim((string)$path);

    if ($path === '') {
        return $fallback;
    }

    // External image URL
    if (preg_match('#^(https?:)?//#i', $path)) {
        return $path;
    }

    // Normalize path
    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    // Remove incorrect old admin/uploads prefix
    if (strpos($path, 'admin/uploads/') === 0) {
        $path = substr($path, strlen('admin/'));
    }

    // Correct project root image paths
    if (
        strpos($path, 'uploads/') === 0 ||
        strpos($path, 'assets/') === 0
    ) {
        return $path;
    }

    return $path;
}


?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Campus Life</title>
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

    /* ==========================
       CAMPUS LIFE CARD FIX
    ========================== */

    .rts-campus-section .row {
        align-items: stretch;
    }

    .rts-campus-section .col-lg-4 {
        display: flex;
    }

    .rts-campus-section .single-item {
        width: 100%;
        height: 100%;
    }

    .rts-campus-section .single-item__content {
        height: 100%;
        display: flex;
        flex-direction: column;
    }

    .rts-campus-section .single-item__image {
        height: 330px;
        overflow: hidden;
    }

    .rts-campus-section .single-item__image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .rts-campus-section .single-item__meta {
        flex: 1;
        display: flex;
        flex-direction: column;
        padding: 25px;
    }

    .rts-campus-section .item-title {
        min-height: 35px;
    }

    .rts-campus-section .item-description {
        flex-grow: 1;
    }


    /* Mobile responsive */
    @media(max-width:768px){

        .rts-campus-section .single-item__image {
            height: 250px;
        }

    }


    /* Campus Life - Card Text Alignment Fix */

    .rts-campus-section .single-item__meta {
        text-align: left !important;
        padding: 25px 28px 28px;
    }

    .rts-campus-section .single-item__meta .item-title {
        text-align: left !important;
        margin-bottom: 14px;
    }

    .rts-campus-section .single-item__meta .item-title a {
        text-align: left !important;
    }

    .rts-campus-section .single-item__meta .item-description {
        text-align: left !important;
        text-align-last: left !important;
        line-height: 1.7;
        word-spacing: normal !important;
        letter-spacing: normal !important;
        margin-bottom: 0;
    }

    /* Keep all card content aligned */
    .rts-campus-section .single-item__content {
        height: 100%;
        display: flex;
        flex-direction: column;
    }

    .rts-campus-section .single-item__meta {
        flex: 1;
    }

    /* Responsive */
    @media (max-width: 767px) {
        .rts-campus-section .single-item__meta {
            padding: 20px;
        }

        .rts-campus-section .single-item__meta .item-description {
            font-size: 15px;
            line-height: 1.7;
        }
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

    
    <!-- CAMPUS LIFE DYNAMIC -->

    <div class="rts-campus-life rts-section-padding">
        <div class="container">
            <div class="row">
                <div class="campus-life">
                    <div class="campus-life__content">

                        <h1 class="section-title">
                            <?= campus_e(campus_setting_text('hero_title_json', $lang['campus_life'] ?? 'Campus Life')); ?>
                        </h1>

                        <p class="description w-680" style="text-align:center;">
                            <?= nl2br(campus_e(campus_setting_text('hero_description_json', $lang['campus_life_description'] ?? 'Discover our vibrant campus community.'))); ?>
                        </p>

                        <div class="campus-video">
                            <img
                                src="<?= campus_e(campus_image_url($campusSettings['hero_image'] ?? '', 'assets/images/campus/video-bg.jpg')); ?>"
                                alt="Campus Life"
                                style="width:100%;height:auto;object-fit:cover"
                            >
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="rts-funfact v_2 stroke">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="rts-funfact-wrapper">

                        <?php
                        for ($i = 1; $i <= 3; $i++):
                            $v = $campusSettings["stat{$i}_value"] ?? '';
                            $l = campus_setting_text("stat{$i}_label_json", '');

                            if ($v !== '' || $l !== ''):
                        ?>
                            <div class="single-cta-item">
                                <h2 class="single-cta-item__title">
                                    <?= campus_e($v); ?>
                                </h2>

                                <p style="text-align:center;">
                                    <?= campus_e($l); ?>
                                </p>
                            </div>
                        <?php
                            endif;
                        endfor;
                        ?>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="rts-campus-section rts-section-padding">
        <div class="container">

            <div class="row">
                <div class="rts-section rt-center mb--45">
                    <h3 class="rts-section-title">
                        <?= campus_e(campus_setting_text('section1_title_json', $lang['student_life'] ?? 'Student Life')); ?>
                    </h3>
                </div>
            </div>

            <div class="row g-5">
                <?php foreach ($campusItems['student_life'] as $item): ?>
                    <div class="col-lg-4 col-md-6 col-sm-6">
                        <div class="single-item">
                            <div class="single-item__content">

                                <div class="single-item__image">
                                    <img
                                        src="<?= campus_e(campus_image_url($item['image_path'], 'assets/images/campus/01.jpg')); ?>"
                                        alt="<?= campus_e(campus_text($item['title_json'], $campusLang)); ?>"
                                    >
                                </div>

                                <div class="single-item__meta">
                                    <h5 class="item-title">
                                        <?= campus_e(campus_text($item['title_json'], $campusLang)); ?>
                                    </h5>

                                    <p class="item-description">
                                        <?= nl2br(campus_e(campus_text($item['description_json'], $campusLang))); ?>
                                    </p>
                                </div>

                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>

    <div class="rts-campus-section rts-section-padding v_2">
        <div class="container">

            <div class="row">
                <div class="rts-section rt-center mb--45">
                    <h3 class="rts-section-title">
                        <?= campus_e(campus_setting_text('section2_title_json', $lang['arts_culture'] ?? 'Arts & Culture')); ?>
                    </h3>
                </div>
            </div>

            <div class="row g-5">
                <?php foreach ($campusItems['arts_culture'] as $item): ?>
                    <div class="col-lg-4 col-md-6 col-sm-6">
                        <div class="single-item">
                            <div class="single-item__content">

                                <div class="single-item__image">
                                    <img
                                        src="<?= campus_e(campus_image_url($item['image_path'], 'assets/images/campus/04.jpg')); ?>"
                                        alt="<?= campus_e(campus_text($item['title_json'], $campusLang)); ?>"
                                    >
                                </div>

                                <div class="single-item__meta">
                                    <h5 class="item-title">
                                        <?= campus_e(campus_text($item['title_json'], $campusLang)); ?>
                                    </h5>

                                    <p class="item-description">
                                        <?= nl2br(campus_e(campus_text($item['description_json'], $campusLang))); ?>
                                    </p>
                                </div>

                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>

    <!-- CAMPUS LIFE DYNAMIC END -->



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