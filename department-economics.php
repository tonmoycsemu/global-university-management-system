<?php 
include("admin/config.php"); 
include("includes/language.php");
include("includes/dept-breadcrumb.php"); 
 
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
} 
 
$eco_lang = $_SESSION['lang'] ?? 'en'; 
 
if (!in_array($eco_lang, ['en','bn','es','fr','ru'], true)) { 
    $eco_lang = 'en'; 
} 
 
function eco_front_text($row, $base, $lang) { 
    $v = $row[$base . '_' . $lang] ?? ''; 
    if ($v === '') $v = $row[$base . '_en'] ?? ''; 
    return $v; 
} 
 
/* Economics Intro */ 
$eco_intro = null; 
$stmt = mysqli_prepare($conn, "SELECT * FROM department_intro_content WHERE department_id='economics' AND status='active' AND language_code=? LIMIT 1"); 
mysqli_stmt_bind_param($stmt, "s", $eco_lang); 
mysqli_stmt_execute($stmt); 
$eco_intro = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null; 
mysqli_stmt_close($stmt); 
 
/* Economics About */ 
$eco_about = null; 
$stmt = mysqli_prepare($conn, "SELECT * FROM department_about_content WHERE department_id='economics' AND status='active' AND language_code=? LIMIT 1"); 
mysqli_stmt_bind_param($stmt, "s", $eco_lang); 
mysqli_stmt_execute($stmt); 
$eco_about = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null; 
mysqli_stmt_close($stmt); 
 
/* Economics Curriculum */ 
$eco_years = []; 
$res = mysqli_query($conn, "SELECT * FROM department_curriculum_years WHERE department_id='economics' ORDER BY program, sort_order, id"); 
while ($r = mysqli_fetch_assoc($res)) $eco_years[] = $r; 
$all_eco_years = $eco_years;
 
$eco_semesters = []; 
$res = mysqli_query($conn, "SELECT * FROM department_curriculum_semesters WHERE department_id='economics' ORDER BY program, sort_order, id"); 
while ($r = mysqli_fetch_assoc($res)) $eco_semesters[] = $r; 
 
$eco_course_rows = []; 
$res = mysqli_query($conn, "SELECT sc.*, c.course_code, c.name_en, c.name_bn, c.name_es, c.name_fr, c.name_ru 
    FROM department_semester_courses sc 
    JOIN department_courses c ON c.id=sc.course_id 
    WHERE sc.department_id='economics' 
    ORDER BY sc.semester_key, sc.sort_order, sc.id"); 
while ($r = mysqli_fetch_assoc($res)) $eco_course_rows[] = $r; 
 
$eco_rows_by_sem = []; 
foreach ($eco_course_rows as $r) { 
    $eco_rows_by_sem[$r['semester_key']][] = $r; 
} 

/* Total credits per program (calculated from DB) */
$eco_total_credits = ['bss' => 0.0, 'mss' => 0.0];
foreach ($eco_semesters as $sem) {
    $pg = $sem['program'];
    if (!isset($eco_total_credits[$pg])) continue;
    foreach (($eco_rows_by_sem[$sem['semester_key']] ?? []) as $cr) {
        $eco_total_credits[$pg] += (float)$cr['credits'];
    }
}

function eco_fmt_credit($n) { return rtrim(rtrim(number_format((float)$n, 1, '.', ''), '0'), '.'); }
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Nexora University | Department of Economics</title>

    <link href="assets/images/fav.png" rel="shortcut icon" type="image/x-icon" />

    <!-- animate css -->
    <link href="assets/css/plugins/animate.min.css" rel="stylesheet" />

    <!-- fontawesome 6.4.2 -->
    <link href="assets/css/plugins/fontawesome.min.css" rel="stylesheet" />

    <!-- Reacthemes Icon Css -->
    <link href="assets/fonts/css/rt_icon.css" rel="stylesheet" />

    <!-- bootstrap min css -->
    <link href="assets/css/vendor/bootstrap.min.css" rel="stylesheet" />

    <!-- swiper Css 10.2.0 -->
    <link href="assets/css/plugins/swiper.min.css" rel="stylesheet" />

    <!-- Bootstrap 5.0.2 -->
    <link href="assets/css/vendor/magnific-popup.css" rel="stylesheet" />

    <!-- metismenu scss -->
    <link href="assets/css/vendor/metismenu.css" rel="stylesheet" />

    <!-- nice select js -->
    <link href="assets/css/plugins/nice-select.css" rel="stylesheet" />
    <link href="assets/css/plugins/jquery-ui.css" rel="stylesheet" />

    <!-- custom style css -->
    <link href="assets/css/style.css" rel="stylesheet" />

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

/* Department Contact Info Center Fix */

.program-info {
    width: 100%;
    text-align: center;
}


.program-info h5 {
    text-align: center;
    margin-bottom: 15px;
}


.program-info p {
    text-align: center;
    margin-bottom: 35px;
}


/* Contact Section */

.contact-info {
    text-align: center;
    margin-bottom: 35px;
}


.contact-info h5 {
    margin-bottom: 15px;
}


.contact-info a {
    display: block;
    color: #fff;
    text-decoration: none;
    margin-bottom: 8px;
}


/* Social Section */

.social-info {
    text-align: center;
    width: 100%;
}


.social-info h5 {
    margin-bottom: 20px;
}


.social-info-link {
    width: 100%;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 18px;
}


.social-info-link a {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    color: #fff;
    font-size: 18px;
}


.social-info-link a:hover {
    opacity: 0.8;
}
</style>
</head>

<body>
    <!-- header area start -->
    <header class="header v__5 header__sticky">
        <div class="container-fluid">
            <div class="row">
                <div class="col-xl-12">
                    <div class="header__wrapper">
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
                                    <img alt="bar" src="assets/images/icon/menu__bar-2.svg" />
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
    <?php $bc = dept_breadcrumb($conn, 'economics'); ?>
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url('<?= $bc['image']; ?>');">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= $bc['home']; ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page">
                                <?= $bc['label']; ?>
                            </li>
                        </ul>

                        <h2 class="section-title">
                            <?= $bc['title']; ?>
                        </h2>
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
                        <h3 class="rts-section-title" data-html="eco_intro_title">
                            <?= htmlspecialchars($eco_intro['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                        </h3>
                    </div>

                    <div class="col-lg-6">
                        <p class="rts-section-description">
                            <?= htmlspecialchars($eco_intro['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
            </div>

            <div class="rts-program-description">
                <div class="row sticky-coloum-wrap">
                    <div class="col-lg-8">
                        <div class="program-description-area" id="curriculum">
                            <div class="program-big-thumb">
                                <img src="<?= htmlspecialchars($eco_about['image'] ?? 'uploads/banner/dept-economics.jpg', ENT_QUOTES, 'UTF-8'); ?>" alt="program" />
                            </div>

                            <div class="program-about">
                                <h4 class="title"><?= htmlspecialchars($eco_about['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?></h4>

                                <p>
                                    <?= htmlspecialchars($eco_about['p1'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </p>

                                <p>
                                    <?= htmlspecialchars($eco_about['p2'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </p>

                                <p>
                                    <?= htmlspecialchars($eco_about['p3'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            </div>

                            <!-- =========================
                                 UNDERGRADUATE CURRICULUM
                            ========================== -->
                            <div class="program-credit-area">
                                <h5 class="title">
                                    <?= htmlspecialchars($eco_intro['ug_heading'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </h5>
                                <?php if (!empty($eco_intro['ug_credit_text'])): ?><p><?= htmlspecialchars($eco_intro['ug_credit_text'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

                                <div class="program-accordion">
                                    <div class="accordion" id="rts-accordion">
                                    <?php
                                    
                                        $eco_years = array_values(array_filter($all_eco_years, function($y){
                                            return ($y['program'] === 'bss' || strpos($y['year_key'], 'bss_') === 0);
                                        }));
                                        foreach ($eco_years as $yi => $year):
                                    ?>
                                        <div class="accordion-item">
                                            <button class="accordion-button <?= $yi ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#front_<?= htmlspecialchars($year['year_key'], ENT_QUOTES, 'UTF-8'); ?>" aria-expanded="<?= $yi ? 'false' : 'true'; ?>">
                                                <?= htmlspecialchars(eco_front_text($year,'title',$eco_lang), ENT_QUOTES, 'UTF-8'); ?>
                                            </button>
                                            <div id="front_<?= htmlspecialchars($year['year_key'], ENT_QUOTES, 'UTF-8'); ?>" class="accordion-collapse collapse <?= $yi ? '' : 'show'; ?>" data-bs-parent="#rts-accordion">
                                                <div class="accordion-body-content">
                                                    <?php
                                                    $year_sems = array_values(array_filter($eco_semesters, fn($s) => $s['year_key'] === $year['year_key']));
                                                    foreach ($year_sems as $semester):
                                                    ?>
                                                    <table class="table">
                                                        <thead class="table-theme">
                                                            <tr>
                                                                <th style="min-width:80%;"><?= htmlspecialchars(eco_front_text($semester,'name',$eco_lang), ENT_QUOTES, 'UTF-8'); ?>
                                                                </th>
                                                                <th><?= $lang['credits']; ?></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach (($eco_rows_by_sem[$semester['semester_key']] ?? []) as $course): ?>
                                                            <tr>
                                                                <td><?= htmlspecialchars($course['course_code'] . ': ' . eco_front_text($course,'name',$eco_lang), ENT_QUOTES, 'UTF-8'); ?></td>
                                                                <td><?= rtrim(rtrim(number_format((float)$course['credits'], 1, '.', ''), '0'), '.'); ?></td>
                                                            </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- =========================
                                 POSTGRADUATE CURRICULUM
                            ========================== -->
                            <div class="program-credit-area">
                                <h5 class="title">
                                    <?= htmlspecialchars($eco_intro['pg_heading'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                </h5>
                                <?php if (!empty($eco_intro['pg_credit_text'])): ?><p><?= htmlspecialchars($eco_intro['pg_credit_text'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

                                <div class="program-accordion">
                                    <div class="accordion" id="pg-accordion">
                                    <?php
                                        $mss_years = array_values(array_filter($all_eco_years, function($y){
                                            return ($y['program'] === 'mss' || strpos($y['year_key'], 'mss_') === 0);
                                        }));
                                        foreach ($mss_years as $yi => $year):
                                    ?>
                                        <div class="accordion-item">
                                            <button class="accordion-button <?= $yi ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#front_pg_<?= htmlspecialchars($year['year_key'], ENT_QUOTES, 'UTF-8'); ?>" aria-expanded="<?= $yi ? 'false' : 'true'; ?>">
                                                <?= htmlspecialchars(eco_front_text($year,'title',$eco_lang), ENT_QUOTES, 'UTF-8'); ?>
                                            </button>
                                            <div id="front_pg_<?= htmlspecialchars($year['year_key'], ENT_QUOTES, 'UTF-8'); ?>" class="accordion-collapse collapse <?= $yi ? '' : 'show'; ?>" data-bs-parent="#pg-accordion">
                                                <div class="accordion-body-content">
                                                    <?php
                                                    $year_sems = array_values(array_filter($eco_semesters, fn($s) => $s['year_key'] === $year['year_key']));
                                                    foreach ($year_sems as $semester):
                                                    ?>
                                                    <table class="table">
                                                        <thead class="table-theme">
                                                            <tr>
                                                                <th style="min-width:80%;"><?= htmlspecialchars(eco_front_text($semester,'name',$eco_lang), ENT_QUOTES, 'UTF-8'); ?></th>
                                                                <th><?= $lang['credits']; ?></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach (($eco_rows_by_sem[$semester['semester_key']] ?? []) as $course): ?>
                                                            <tr>
                                                                <td><?= htmlspecialchars($course['course_code'] . ': ' . eco_front_text($course,'name',$eco_lang), ENT_QUOTES, 'UTF-8'); ?></td>
                                                                <td><?= rtrim(rtrim(number_format((float)$course['credits'], 1, '.', ''), '0'), '.'); ?></td>
                                                            </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Department Pages Right Side Part -->
                    <?php
                        $department_slug = 'economics';
                        include __DIR__ . '/includes/department-right-sidebar.php';
                    ?>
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

    <!-- back to top -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" height="100%" viewBox="-1 -1 102 102" width="100%">
            <path
                d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98"
                style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"
            ></path>
        </svg>
    </div>

    <div id="anywhere-home"></div>

    <!-- scripts -->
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