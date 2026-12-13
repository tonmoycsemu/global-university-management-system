<?php

// Database Connection
require_once __DIR__ . '/admin/config.php';

// Language System
require_once __DIR__ . '/includes/language.php';

// Dynamic Alumni Content

$alumniLang = $_SESSION['lang'] ?? 'en';

$allowedAlumniLangs = ['en', 'bn', 'fr', 'es', 'ru'];

if (!in_array($alumniLang, $allowedAlumniLangs, true)) {
    $alumniLang = 'en';
}


// Fetch Alumni Sections
$alumniSections = [];

$alumniSql = "
    SELECT
        s.section_key,
        s.image_path,
        t.title,
        t.description
    FROM alumni_sections s
    LEFT JOIN alumni_translations t
        ON t.section_id = s.id
        AND t.lang_code = ?
    WHERE s.is_active = 1
    ORDER BY s.sort_order, s.id
";

$stmt = $conn->prepare($alumniSql);

if ($stmt) {

    $stmt->bind_param('s', $alumniLang);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $alumniSections[$row['section_key']] = $row;
    }

    $stmt->close();
}


// Fetch Alumni Gallery
$alumniGallery = [];

$galleryHeading = [
    'en' => 'Reunion Gallery',
    'bn' => 'পুনর্মিলনী গ্যালারি',
    'fr' => 'Galerie des retrouvailles',
    'es' => 'Galería del reencuentro',
    'ru' => 'Галерея встречи выпускников'
][$alumniLang];

$headingStmt = $conn->prepare("
    SELECT heading FROM alumni_gallery_heading_translations WHERE lang_code = ? LIMIT 1
");
if ($headingStmt) {
    $headingStmt->bind_param('s', $alumniLang);
    $headingStmt->execute();
    $headingRow = $headingStmt->get_result()->fetch_assoc();
    if (!empty($headingRow['heading'])) $galleryHeading = $headingRow['heading'];
    $headingStmt->close();
}

$galleryStmt = $conn->prepare("
    SELECT g.id, g.image_path, COALESCE(NULLIF(t.caption, ''), NULLIF(g.caption, ''), '') AS caption
    FROM alumni_gallery g
    LEFT JOIN alumni_gallery_translations t
        ON t.gallery_id = g.id AND t.lang_code = ?
    WHERE g.is_active = 1
      AND g.image_path IS NOT NULL
      AND g.image_path != ''
    ORDER BY g.sort_order, g.id DESC
");
if ($galleryStmt) {
    $galleryStmt->bind_param('s', $alumniLang);
    $galleryStmt->execute();
    $galleryResult = $galleryStmt->get_result();
    while ($row = $galleryResult->fetch_assoc()) $alumniGallery[] = $row;
    $galleryStmt->close();
}



// ========================================
// IMAGE PATH HELPER
// ========================================

$alumniImage = function($key) use ($alumniSections) {

    $path = trim($alumniSections[$key]['image_path'] ?? '');

    if ($path === '') {
        return '';
    }

    return $path;
};


// ========================================
// TEXT HELPER
// NO LANGUAGE FALLBACK
// ========================================

$alumniText = function($key, $field) use ($alumniSections) {

    $value = trim($alumniSections[$key][$field] ?? '');

    return htmlspecialchars(
        $value,
        ENT_QUOTES,
        'UTF-8'
    );
};

?>


<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Alumni</title>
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

.with-arrow .btn-text,
.btn-arrow .btn-text {
    display: inline-block;
    transform: none !important;
    writing-mode: horizontal-tb !important;
    white-space: nowrap;
}

.with-arrow .btn-icon,
.btn-arrow .btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transform: none !important;
}


/* Student Stories - View All Button */

.alumni-story-button {
    margin-top: 25px;
}

.alumni-story-button a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    min-width: 212px;
    padding: 18px 25px;
    background: #98102d;
    color: #fff !important;
    font-size: 16px;
    font-weight: 600;
    text-decoration: none !important;
    transition: .3s ease;
}

.alumni-story-button a:hover {
    background: #720b22;
}

.alumni-story-button a span {
    font-size: 22px;
    transition: .3s ease;
}

.alumni-story-button a:hover span {
    transform: translateX(5px);
}


/* Reunion Gallery Heading */
.rts-gallery .alumni-gallery-heading {
    width: 100%;
    margin: 0 0 42px;
    text-align: center;
    color: #222;
    font-family: inherit;
    font-size: clamp(34px, 4vw, 52px);
    font-weight: 500;
    line-height: 1.2;
}

/* Reunion Gallery - Two Images Per Row */

.rts-gallery .single-gallery {
    width: 100%;
    overflow: hidden;
}


.alumni-main-lightbox .lightbox-content {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    max-width: 94vw;
    max-height: 94vh;
}

.alumni-main-lightbox .lightbox-caption {
    color: #fff;
    text-align: center;
    margin-top: 14px;
    font-size: 17px;
    line-height: 1.5;
    max-width: 900px;
}

.rts-gallery .single-gallery__item {
    display: block;
    width: 100%;
    overflow: hidden;
    cursor: zoom-in;
}

.rts-gallery .single-gallery__item img {
    display: block;
    width: 100%;
    aspect-ratio: 1 / 1;
    object-fit: cover;
    transition: transform .4s ease;
}

.rts-gallery .single-gallery__item:hover img {
    transform: scale(1.04);
}


/* Reunion Gallery Main Image Lightbox */

.alumni-main-lightbox {
    position: fixed;
    inset: 0;
    z-index: 999999;
    background: rgba(0, 0, 0, .93);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 35px;
}

.alumni-main-lightbox.active {
    display: flex;
}

.alumni-main-lightbox img {
    max-width: 92%;
    max-height: 88vh;
    width: auto;
    height: auto;
    object-fit: contain;
}

.alumni-main-lightbox .lightbox-close {
    position: absolute;
    top: 15px;
    right: 30px;
    color: #fff;
    font-size: 42px;
    background: none;
    border: none;
    cursor: pointer;
}

@media(max-width: 767px) {
    .alumni-main-lightbox {
        padding: 15px;
    }

    .alumni-main-lightbox img {
        max-width: 100%;
        max-height: 80vh;
    }
}


/* Independent content card below the left student-story image */
.alumni-stories .alumni-left-bottom-content {
    position: relative;
    margin-top: 24px;
    padding: 28px 30px 26px;
    background: #fbf6f7;
    border-left: 4px solid #98102d;
    border-radius: 0 10px 10px 0;
}

.alumni-stories .alumni-left-bottom-label {
    display: inline-block;
    margin-bottom: 11px;
    color: #98102d;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.8px;
    line-height: 1.4;
}

.alumni-stories .alumni-left-bottom-title {
    margin: 0 0 12px;
    color: #172033;
    font-size: 25px;
    line-height: 1.3;
    font-weight: 600;
}

.alumni-stories .alumni-left-bottom-description {
    margin: 0;
    color: #626b78;
    font-size: 15px;
    line-height: 1.85;
}

@media (max-width: 767px) {
    .alumni-stories .alumni-left-bottom-content {
        margin-top: 18px;
        padding: 22px 20px;
    }

    .alumni-stories .alumni-left-bottom-title {
        font-size: 21px;
    }
}



/* Gallery: remove only the unused right-side space; preserve the theme's original plus icon. */
.rts-gallery .gallery-area .single-gallery {
    width: 100%;
    overflow: hidden;
}

.rts-gallery .gallery-area .single-gallery > a.alumni-gallery-popup {
    display: block;
    width: 100%;
    max-width: 100%;
    margin: 0;
    padding: 0;
    overflow: hidden;
}

.rts-gallery .gallery-area .single-gallery > a.alumni-gallery-popup > img {
    display: block;
    width: 100%;
    max-width: 100%;
    height: auto;
    margin: 0;
    padding: 0;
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
    <?php bb_render($conn, 'alumni'); ?>
    <!-- BREADCRUMB AREA END -->
    
    
    <!-- Alumni Banner -->
    <?php
    $bannerTitle = $alumniText('banner', 'title');
    $bannerDesc  = $alumniText('banner', 'description');
    $bannerImage = $alumniImage('banner');
    ?>

    <?php if ($bannerTitle !== '' || $bannerDesc !== '' || $bannerImage !== ''): ?>

    <div class="alumni-banner rts-section-padding">
        <div class="container">

            <div class="row">
                <div class="col-sm-12">
                    <div class="rts__section--wrapper v__9">

                        <?php if ($bannerTitle !== ''): ?>
                            <h2 class="rts__section--title">
                                <?= $bannerTitle ?>
                            </h2>
                        <?php endif; ?>

                        <?php if ($bannerDesc !== ''): ?>
                            <p class="rts__section--description">
                                <?= $bannerDesc ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($bannerImage !== ''): ?>
            <div class="row">
                <div class="col-sm-12">
                    <div class="alumni__banner__image">
                        <?php $bannerImage = $alumniImage('banner'); ?>
                        <?php if ($bannerImage !== ''): ?>
                            <img src="<?= htmlspecialchars($bannerImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Alumni reunion">
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>

    <?php endif; ?>
    <!-- Alumni Banner End -->


    <!-- Student Stories -->
    <?php
    $leftTitle = $alumniText('story_left', 'title');
    $leftDesc  = $alumniText('story_left', 'description');
    $leftImage = $alumniImage('story_left');

    // Separate content displayed below the left-side image
    $leftBottomTitle = $alumniText('story_left_bottom', 'title');
    $leftBottomDesc  = $alumniText('story_left_bottom', 'description');

    $rightTitle = $alumniText('story_right', 'title');
    $rightDesc  = $alumniText('story_right', 'description');
    $rightImage = $alumniImage('story_right');
    ?>

    <?php if (
        $leftTitle !== '' || $leftDesc !== '' || $leftImage !== '' ||
        $leftBottomTitle !== '' || $leftBottomDesc !== '' ||
        $rightTitle !== '' || $rightDesc !== '' || $rightImage !== ''
    ): ?>

    <section class="alumni-stories rts-section-padding">
        <div class="container">

            <div class="row g-5 g-md-0 justify-content-sm-center">

                <!-- Left Story -->
                <?php if ($leftTitle !== '' || $leftDesc !== '' || $leftImage !== ''): ?>

                <div class="col-xl-5 col-lg-6 col-md-6 col-sm-11">
                    <div class="left__side">

                        <div class="rts__section--wrapper v__7">

                            <?php if ($leftTitle !== ''): ?>
                            <h2 class="rts__section--title">
                                <?= $leftTitle ?>
                            </h2>
                            <?php endif; ?>

                            <?php if ($leftDesc !== ''): ?>
                            <p class="rts__section--description">
                                <?= $leftDesc ?>
                            </p>
                            <?php endif; ?>

                        </div>

                        <?php if ($leftImage !== ''): ?>
                        <div class="left__side__image">

                            <?php $storyLeftImage = $alumniImage('story_left'); ?>
                            <?php if ($storyLeftImage !== ''): ?>
                                <img src="<?= htmlspecialchars($storyLeftImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Alumni story">
                                <?php if ($leftBottomTitle !== '' || $leftBottomDesc !== ''): ?>
                                    <div class="alumni-left-bottom-content">
                                        <span class="alumni-left-bottom-label">ALUMNI SPOTLIGHT</span>

                                        <?php if ($leftBottomTitle !== ''): ?>
                                            <h3 class="alumni-left-bottom-title">
                                                <?= $leftBottomTitle ?>
                                            </h3>
                                        <?php endif; ?>

                                        <?php if ($leftBottomDesc !== ''): ?>
                                            <p class="alumni-left-bottom-description">
                                                <?= $leftBottomDesc ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                        </div>
                        <?php endif; ?>

                    </div>
                </div>

                <?php endif; ?>


                <!-- Right Story -->
                <?php if ($rightTitle !== '' || $rightDesc !== '' || $rightImage !== ''): ?>

                <div class="col-lg-6 col-md-6 offset-xl-1 col-sm-11">

                    <div class="right__side">

                        <?php if ($rightImage !== ''): ?>
                        <div class="right__side__image">

                            <?php $storyRightImage = $alumniImage('story_right'); ?>
                            <?php if ($storyRightImage !== ''): ?>
                                <img src="<?= htmlspecialchars($storyRightImage, ENT_QUOTES, 'UTF-8'); ?>" alt="Student story">
                            <?php endif; ?>

                        </div>
                        <?php endif; ?>

                        <?php if ($rightTitle !== ''): ?>
                        <h5 class="right__side__title">
                            <?= $rightTitle ?>
                        </h5>
                        <?php endif; ?>

                        <?php if ($rightDesc !== ''): ?>
                        <p class="right__side__description">
                            <?= $rightDesc ?>
                        </p>
                        <?php endif; ?>
                        <!-- View All Story Button -->
                        <div class="right__side__link">
                            <a href="javascript:void(0);" class="rts-theme-btn btn-arrow">
                                <span class="btn-text">View all story</span>
                                <span class="btn-icon">
                                    <i class="fa-regular fa-arrow-right"></i>
                                </span>
                            </a>
                        </div>
                    </div>

                </div>

                <?php endif; ?>

            </div>

        </div>
    </section>

    <?php endif; ?>
    <!-- Student Stories End -->


    <!-- Reunion Gallery -->
    <?php if (!empty($alumniGallery)): ?>

    <div class="rts-gallery rts__light rts-section-padding">

        <div class="container">

            <div class="gallery-area">

                <h2 class="alumni-gallery-heading"><?= htmlspecialchars($galleryHeading, ENT_QUOTES, 'UTF-8') ?></h2>

                <div class="row g-5">

                    <?php foreach ($alumniGallery as $photo):

                        $galleryPath = $photo['image_path'];

                        $galleryPath = htmlspecialchars(
                            $galleryPath,
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $caption = htmlspecialchars(
                            $photo['caption'] ?: 'Alumni Gallery',
                            ENT_QUOTES,
                            'UTF-8'
                        );

                    ?>

                    <div class="col-lg-6 col-md-6 col-12">

                        <div class="single-gallery">

                            <a href="<?= $galleryPath ?>"
                                class="alumni-gallery-popup">

                                <img src="<?= $galleryPath ?>"
                                     alt="<?= $caption ?>"
                                     data-caption="<?= $caption ?>">

                                <div class="single-gallery__icon">
                                    <i class="fa-light fa-circle-plus"></i>
                                </div>

                            </a>

                        </div>

                    </div>

                    <?php endforeach; ?>

                </div>

            </div>

        </div>

    </div>

    <?php endif; ?>
    <!-- Reunion Gallery End -->

    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/others-footer.php'; ?>

    <!-- Offcanvas Menu Part -->
    <?php include __DIR__ . '/includes/offcanvas-menu.php'; ?>

    <div class="search-input-area">
    <div class="container">
        <div class="search-input-inner">
            <div class="input-div">
                <input class="search-input autocomplete ui-autocomplete-input" type="text" placeholder="Search by keyword or #" autocomplete="off">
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


<script>
document.addEventListener('DOMContentLoaded', function () {

    // Create Main Image Lightbox
    const lightbox = document.createElement('div');

    lightbox.className = 'alumni-main-lightbox';

    lightbox.innerHTML = `
        <button class="lightbox-close" type="button">&times;</button>
        <div class="lightbox-content">
            <img src="" alt="Reunion Gallery">
            <div class="lightbox-caption"></div>
        </div>
    `;

    document.body.appendChild(lightbox);

    const mainImage = lightbox.querySelector('img');
    const closeButton = lightbox.querySelector('.lightbox-close');
    const lightboxCaption = lightbox.querySelector('.lightbox-caption');

    // Thumbnail Click
    document.querySelectorAll('.alumni-gallery-popup')
        .forEach(function(item) {

            item.addEventListener('click', function(e) {

                e.preventDefault();

                mainImage.src = this.href;

                mainImage.alt =
                    this.querySelector('img')?.alt || 'Reunion Gallery';
                lightboxCaption.textContent =
                    this.querySelector('img')?.dataset.caption || '';

                lightbox.classList.add('active');

                document.body.style.overflow = 'hidden';

            });

        });

    // Close Function
    function closeLightbox() {

        lightbox.classList.remove('active');

        mainImage.src = '';
        lightboxCaption.textContent = '';

        document.body.style.overflow = '';

    }

    closeButton.addEventListener('click', closeLightbox);

    // Outside Click
    lightbox.addEventListener('click', function(e) {

        if (e.target === lightbox) {
            closeLightbox();
        }

    });

    // ESC Button
    document.addEventListener('keydown', function(e) {

        if (e.key === 'Escape') {
            closeLightbox();
        }

    });

});
</script>

</body>

</html>