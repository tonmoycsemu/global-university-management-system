<?php  
include("admin/config.php");
include("includes/language.php");

/* UG Dynamic */
$programLevel = 'undergraduate';

$progDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link', 'connection', 'dbh', 'mysql'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) { $progDb = $$__v; break; }
}
if (!$progDb) { die('Database connection variable not found in admin/config.php'); }
$progDb->set_charset('utf8mb4');

$pgLang = 'en';
foreach ([$_SESSION['lang'] ?? null, $_SESSION['language'] ?? null, $_COOKIE['lang'] ?? null] as $__c) {
    if (is_string($__c) && in_array($__c, ['en', 'bn', 'fr', 'es', 'ru'], true)) { $pgLang = $__c; break; }
}

if (!function_exists('pg_rows')) {
    function pg_rows(mysqli $db, string $sql, string $types, array $params): array {
        $st = $db->prepare($sql);
        $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $st->close();
        return $rows;
    }
    function pg_e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
    function pg_paras($t): string {
        $out = '';
        foreach (preg_split('/\R{2,}/', trim((string)$t)) as $p) {
            $p = trim($p);
            if ($p !== '') { $out .= '<p>' . nl2br(pg_e($p)) . '</p>'; }
        }
        return $out;
    }
}

$pgHasBc = (bool)$progDb->query("SHOW COLUMNS FROM prog_pages LIKE 'breadcrumb_image'")->num_rows;
$pgBcCol = $pgHasBc ? 'p.breadcrumb_image' : "''";

$pgPage = pg_rows($progDb,
    "SELECT p.main_image, $pgBcCol AS breadcrumb_image,
            COALESCE(NULLIF(t.home_label,''),   e.home_label)   AS home_label,
            COALESCE(NULLIF(t.page_title,''),   e.page_title)   AS page_title,
            COALESCE(NULLIF(t.intro_title,''),  e.intro_title)  AS intro_title,
            COALESCE(NULLIF(t.intro_text,''),   e.intro_text)   AS intro_text,
            COALESCE(NULLIF(t.list_title,''),   e.list_title)   AS list_title,
            COALESCE(NULLIF(t.view_details,''), e.view_details) AS view_details
       FROM prog_pages p
       LEFT JOIN prog_page_tr t ON t.page_id = p.id AND t.lang = ?
       LEFT JOIN prog_page_tr e ON e.page_id = p.id AND e.lang = 'en'
      WHERE p.level = ? LIMIT 1", 'ss', [$pgLang, $programLevel])[0]
    ?? ['main_image' => '', 'breadcrumb_image' => '', 'home_label' => 'Home', 'page_title' => '', 'intro_title' => '', 'intro_text' => '', 'list_title' => '', 'view_details' => 'View Details'];

$pgSections = pg_rows($progDb,
    "SELECT s.id,
            COALESCE(NULLIF(t.title,''),   e.title)   AS title,
            COALESCE(NULLIF(t.content,''), e.content) AS content
       FROM prog_sections s
       LEFT JOIN prog_section_tr t ON t.section_id = s.id AND t.lang = ?
       LEFT JOIN prog_section_tr e ON e.section_id = s.id AND e.lang = 'en'
      WHERE s.level = ? AND s.status = 1
      ORDER BY s.sort_order, s.id", 'ss', [$pgLang, $programLevel]);

$pgDegrees = pg_rows($progDb,
    "SELECT d.id, d.image, d.link,
            COALESCE(NULLIF(t.title,''), e.title) AS title
       FROM prog_degrees d
       LEFT JOIN prog_degree_tr t ON t.degree_id = d.id AND t.lang = ?
       LEFT JOIN prog_degree_tr e ON e.degree_id = d.id AND e.lang = 'en'
      WHERE d.level = ? AND d.status = 1
      ORDER BY d.sort_order, d.id", 'ss', [$pgLang, $programLevel]);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Undergraduate Programs</title>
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


.cat-title {
    min-height: 60px;   /* adjust based on design */
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.single-cat-item {
    height: 100%;
    display: flex;
    flex-direction: column;
}

.cat-meta {
    flex-grow: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.cat-thumb img {
    width: 100%;
    height: 200px;
    object-fit: cover;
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


    <!-- BREADCRUMB AREA -->
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg"
        style="background-image: url(<?= pg_e(!empty($pgPage['breadcrumb_image']) ? $pgPage['breadcrumb_image'] : 'assets/images/banner/breadcrumb.jpg'); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= pg_e($pgPage['home_label']); ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page">
                                <?= pg_e($pgPage['page_title']); ?>
                            </li>
                        </ul>
                        <h2 class="section-title"><?= pg_e($pgPage['page_title']); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- BREADCRUMB AREA END -->

    <!-- program content -->
    <div class="rts-program rts-section-padding">
        <div class="container">

            <div class="rts-program-single-header">
                <div class="row align-items-center g-3">
                    <div class="col-lg-6">
                        <h3 class="rts-section-title">
                            <?= pg_e($pgPage['intro_title']); ?>
                        </h3>
                    </div>
                    <div class="col-lg-6">
                        <p class="rts-section-description">
                            <?= nl2br(pg_e($pgPage['intro_text'])); ?>
                        </p>
                    </div>
                </div>
            </div>

            <div class="rts-program-description">
                <div class="row sticky-coloum-wrap">
                    <div class="col-lg-12">
                        <div class="program-description-area" id="curriculum">

                            <?php if (!empty($pgPage['main_image'])): ?>
                            <div class="program-big-thumb">
                                <img src="<?= pg_e($pgPage['main_image']); ?>" alt="<?= pg_e($pgPage['page_title']); ?>">
                            </div>
                            <?php endif; ?>

                            <div class="program-about">
                                <?php foreach ($pgSections as $i => $sec): ?>
                                <h4 class="title<?= $i > 0 ? ' mt--40' : ''; ?>"><?= pg_e($sec['title']); ?></h4>
                                <?= pg_paras($sec['content']); ?>
                                <?php endforeach; ?>
                            </div>

                            <div class="row g-5 faculty-sub-details mt--40">
                                <div class="rts-section mb-4 text-start">
                                    <h3 class="rts-section-title">
                                        <?= pg_e($pgPage['list_title']); ?>
                                    </h3>
                                </div>

                                <?php foreach ($pgDegrees as $deg): ?>
                                <div class="col-lg-3 col-md-4 col-sm-6">
                                    <div class="single-cat-item">
                                        <div class="cat-thumb">
                                            <img src="<?= pg_e($deg['image']); ?>" alt="<?= pg_e($deg['title']); ?>">
                                        </div>
                                        <div class="cat-meta">
                                            <div class="cat-title">
                                                <?= pg_e($deg['title']); ?>
                                            </div>
                                            <div class="cat-btn mt-3">
                                                <a href="<?= pg_e($deg['link'] !== '' ? $deg['link'] : '#'); ?>" class="view-details-btn">
                                                    <?= pg_e($pgPage['view_details']); ?>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div> <!-- row -->

                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
    <!-- program content end -->
    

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