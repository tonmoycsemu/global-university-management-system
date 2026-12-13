<?php
include("admin/config.php");
include("includes/language.php");
include("includes/faculty-i18n.php");

$faculty_slug = "faculty-economics";
$faculty_page = null;
$stmt = mysqli_prepare($conn, "SELECT * FROM faculty_pages WHERE slug = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $faculty_slug);
mysqli_stmt_execute($stmt);
$faculty_page = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$faculty_members = [];
$stmt2 = mysqli_prepare($conn, "SELECT * FROM faculty_members WHERE faculty_slug = ? AND status = 'active' ORDER BY sort_order ASC, id ASC");
mysqli_stmt_bind_param($stmt2, "s", $faculty_slug);
mysqli_stmt_execute($stmt2);
$res2 = mysqli_stmt_get_result($stmt2);
while ($m = mysqli_fetch_assoc($res2)) { $faculty_members[] = $m; }
if (!$faculty_page) { http_response_code(404); exit("Faculty information not found."); }
$crumb = faculty_banner($conn, $faculty_page, 'assets/images/banner/breadcrumb-2.jpg');
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <!-- Meta -->
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= htmlspecialchars(($lang['faculty_members'] ?? 'Faculty Members') . ' – ' . $crumb['title']); ?> | Nexora University</title>

    <!-- Favicon -->
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.png" />

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/plugins/animate.min.css" />
    <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css" />
    <link rel="stylesheet" href="assets/fonts/css/rt_icon.css" />
    <link rel="stylesheet" href="assets/css/vendor/bootstrap.min.css" />
    <link rel="stylesheet" href="assets/css/plugins/swiper.min.css" />
    <link rel="stylesheet" href="assets/css/vendor/magnific-popup.css" />
    <link rel="stylesheet" href="assets/css/vendor/metismenu.css" />
    <link rel="stylesheet" href="assets/css/plugins/nice-select.css" />
    <link rel="stylesheet" href="assets/css/plugins/jquery-ui.css" />
    <link rel="stylesheet" href="assets/css/style.css" />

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

.program-event .rts-theme-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    background: #fff;
    padding: 12px 18px;
    border-radius: 4px;

    transform: none !important;
}

.program-event .rts-theme-btn * {
    transform: none !important;
}
/* ======================================
   FACULTY CARD FINAL CSS
   - keeps image + button visually together
   - fixes alignment
   - fixes text spacing
====================================== */

.single-staff {
    height: 100%;
}

.single-staff__content {
    height: 100%;
    display: flex;
    align-items: stretch;
}

.staf-image {
    flex: 0 0 48%;
    display: flex;
}

.staf-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.staf-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 22px 24px;
}

/* name + designation */
.staf-info .name {
    line-height: 1.2;
    margin-bottom: 6px;
}

.staf-info .designation {
    margin-bottom: 12px;
    line-height: 1.35;
}

/* social */
.staf-info__social {
    margin-bottom: 12px;
    line-height: 1;
}

/* contact */
.email-contact,
.phone-contact {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 4px;
    line-height: 1.4;
}

/* speciality */
.staf-info__speciality {
    margin-top: 10px;
    margin-bottom: 16px;
    min-height: 72px;
    display: flex;
    align-items: flex-start;
}

.staf-info__speciality p {
    margin: 0;
    font-size: 15px;
    line-height: 1.45;
    letter-spacing: 0 !important;
    word-spacing: 0 !important;
    text-align: left !important;
    white-space: normal;
    word-break: normal;
    overflow-wrap: break-word;
}

/* button: natural position, not forced to bottom */
.staf-info .rts-theme-btn.border-btn {
    margin-top: 6px;
    align-self: flex-start;
}

/* responsive */
@media (max-width: 991.98px) {
    .single-staff__content {
        flex-direction: column;
    }

    .staf-image {
        flex: unset;
    }

    .staf-image img {
        height: auto;
    }

    .staf-info {
        padding: 18px;
    }

    .staf-info__speciality {
        min-height: auto;
    }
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

    <!-- =========================
         BREADCRUMB AREA START
    ========================== -->
    <section class="rts-breadcrumb breadcrumb-height breadcrumb-height-full breadcumb-bg" style="background-image: url(<?= htmlspecialchars($crumb['image']); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= htmlspecialchars($crumb['home']); ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($crumb['label']); ?></li>
                        </ul>
                        <h2 class="section-title"><?= htmlspecialchars($crumb['title']); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- =========================
         BREADCRUMB AREA END
    ========================== -->

    <!-- =========================
     CONTENT START
    ========================== -->
    <div class="rts-faculty-details rts-section-padding">
        <div class="container">

            <div class="row">
                <div class="rts-section mb--60">
                    <h3 class="rts-section-title">
                        <?= htmlspecialchars(faculty_label('message_from_head')); ?>
                    </h3>
                </div>
            </div>

            <div class="row">

                <!-- Faculty Head Image -->
                <div class="col-lg-4 col-md-8">
                    <div class="faculty-image text-center">

                        <img
                            class="img-fluid mw-100"
                            src="<?= htmlspecialchars($faculty_page['image_main']); ?>"
                            alt="faculty image"
                        />

                        <div class="h5 mb-2 mt-5">
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'head_name')); ?>
                        </div>

                        <span>
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'head_designation')); ?>
                        </span>

                    </div>
                </div>

                <!-- Head Message -->
                <div class="col-lg-8">
                    <div class="faculty-content-text ms-lg-5 mt-5 mt-lg-0">

                        <p class="h6 mb-4">
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'title_1')); ?>
                        </p>

                        <p class="mb-5">
                            <?= nl2br(htmlspecialchars(faculty_tr($faculty_page, 'desc_1'))); ?>
                        </p>


                        <p class="h6 mb-4">
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'title_2')); ?>
                        </p>

                        <p class="mb-5">
                            <?= nl2br(htmlspecialchars(faculty_tr($faculty_page, 'desc_2'))); ?>
                        </p>


                        <p class="h6 mb-4">
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'title_3')); ?>
                        </p>

                        <p>
                            <?= nl2br(htmlspecialchars(faculty_tr($faculty_page, 'desc_3'))); ?>
                        </p>

                    </div>
                </div>


                <!-- Border -->
                <div class="border-top my-60"></div>


                <!-- Mission + Vision -->
                <div class="row align-items-center justify-content-md-center">

                    <div class="col-lg-6 col-md-11">

                        <div class="faculty-content-text me-5">

                            <h4 class="font-32 mb-4">
                                <?= htmlspecialchars(faculty_label('mission')); ?>
                            </h4>

                            <p>
                                <?= nl2br(htmlspecialchars(faculty_tr($faculty_page, 'mission'))); ?>
                            </p>


                            <h4 class="font-32 mb-4 mt-5">
                                <?= htmlspecialchars(faculty_label('vision')); ?>
                            </h4>

                            <p>
                                <?= nl2br(htmlspecialchars(faculty_tr($faculty_page, 'vision'))); ?>
                            </p>

                        </div>

                    </div>


                    <!-- Bottom Image -->
                    <div class="col-lg-6 col-md-11">

                        <figure class="mt-5 mt-lg-0">

                            <img
                                class="mw-100"
                                src="<?= htmlspecialchars($faculty_page['image_bottom']); ?>"
                                alt="faculty vision image"
                            />

                        </figure>

                    </div>

                </div>

            </div>
        </div>
    </div>
    <!-- =========================
         CONTENT END
    ========================== -->


    <!-- =========================
     FACULTY DIRECTORY START
    ========================== -->
    <section class="rts-faculty rts-section-padding">

        <div class="container">

            <!-- Faculty Title -->
            <div class="row justify-content-md-center">

                <div class="col-lg-12 col-md-11">

                    <div class="rts-section mb--50">

                        <h3 class="rts-section-title">
                            <?= htmlspecialchars(faculty_tr($faculty_page, 'faculty_name')); ?>
                        </h3>

                    </div>

                </div>

            </div>


            <!-- Faculty Members -->
            <div class="row justify-content-md-center g-5">

                <?php if (empty($faculty_members)): ?>

                    <div class="col-12 text-center">
                        <p class="text-muted">
                            <?= htmlspecialchars(faculty_label('no_members')); ?>
                        </p>
                    </div>

                <?php else: ?>

                    <?php foreach ($faculty_members as $member): ?>

                        <div class="col-lg-6 col-md-11">

                            <div class="single-staff">

                                <div class="single-staff__content">

                                    <!-- Faculty Image -->
                                    <div class="staf-image">

                                        <img
                                            src="<?= htmlspecialchars($member['image']); ?>"
                                            alt="<?= htmlspecialchars(faculty_tr($member, 'name')); ?>"
                                        />

                                    </div>


                                    <!-- Faculty Information -->
                                    <div class="staf-info">

                                        <!-- Name -->
                                        <h5 class="name">
                                            <?= htmlspecialchars(faculty_tr($member, 'name')); ?>
                                        </h5>


                                        <!-- Designation -->
                                        <span class="designation">
                                            <?= htmlspecialchars(faculty_tr($member, 'designation')); ?>
                                        </span>


                                        <!-- Social Links -->
                                        <div class="staf-info__social">

                                            <?php if (!empty($member['fb']) && $member['fb'] !== '#'): ?>

                                                <a
                                                    href="<?= htmlspecialchars($member['fb']); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="fa-brands fa-facebook-f"></i>
                                                </a>

                                            <?php else: ?>

                                                <a href="javascript:void(0);">
                                                    <i class="fa-brands fa-facebook-f"></i>
                                                </a>

                                            <?php endif; ?>


                                            <?php if (!empty($member['li']) && $member['li'] !== '#'): ?>

                                                <a
                                                    href="<?= htmlspecialchars($member['li']); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="fa-brands fa-linkedin-in"></i>
                                                </a>

                                            <?php else: ?>

                                                <a href="javascript:void(0);">
                                                    <i class="fa-brands fa-linkedin-in"></i>
                                                </a>

                                            <?php endif; ?>


                                            <?php if (!empty($member['md']) && $member['md'] !== '#'): ?>

                                                <a
                                                    href="<?= htmlspecialchars($member['md']); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="fa-brands fa-medium"></i>
                                                </a>

                                            <?php else: ?>

                                                <a href="javascript:void(0);">
                                                    <i class="fa-brands fa-medium"></i>
                                                </a>

                                            <?php endif; ?>


                                            <?php if (!empty($member['yt']) && $member['yt'] !== '#'): ?>

                                                <a
                                                    href="<?= htmlspecialchars($member['yt']); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    <i class="fa-brands fa-youtube"></i>
                                                </a>

                                            <?php else: ?>

                                                <a href="javascript:void(0);">
                                                    <i class="fa-brands fa-youtube"></i>
                                                </a>

                                            <?php endif; ?>

                                        </div>


                                        <!-- Email -->
                                        <a
                                            href="mailto:<?= htmlspecialchars($member['email']); ?>"
                                            class="email-contact"
                                        >

                                            <span>
                                                <i class="fa-light fa-envelope"></i>
                                            </span>

                                            <span>
                                                <?= htmlspecialchars($member['email']); ?>
                                            </span>

                                        </a>


                                        <!-- Phone -->
                                        <a
                                            href="tel:<?= htmlspecialchars($member['phone']); ?>"
                                            class="phone-contact"
                                        >

                                            <span>
                                                <i class="fa-light fa-phone"></i>
                                            </span>

                                            <span>
                                                <?= htmlspecialchars($member['phone']); ?>
                                            </span>

                                        </a>


                                        <!-- Speciality -->
                                        <div class="staf-info__speciality">

                                            <p>
                                                <?= htmlspecialchars(faculty_tr($member, 'speciality')); ?>
                                            </p>

                                        </div>


                                        <!-- More Details -->
                                        <a
                                            href="faculty-details.php?id=<?= (int)$member['id']; ?>"
                                            class="rts-theme-btn border-btn"
                                        >
                                            <?= htmlspecialchars(faculty_label('more_details')); ?>
                                        </a>

                                    </div>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </section>
    <!-- =========================
         FACULTY DIRECTORY END
    ========================== -->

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