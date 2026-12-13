<?php
include("admin/config.php");
include("includes/language.php");
include("includes/faculty-i18n.php");

/* ---------- load member by ?id= ---------- */
$member_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$member = null; $details = []; $faculty_page = null;

if ($member_id > 0) {
    $st = mysqli_prepare($conn, "SELECT * FROM faculty_members WHERE id = ? AND status = 'active' LIMIT 1");
    mysqli_stmt_bind_param($st, "i", $member_id);
    mysqli_stmt_execute($st);
    $member = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
}
if (!$member) {
    http_response_code(404);
    exit("Faculty member not found.");
}

// Extra profile data (table: faculty_member_details). Missing row => sections are simply hidden.
$st = mysqli_prepare($conn, "SELECT * FROM faculty_member_details WHERE member_id = ? LIMIT 1");
if ($st) {
    mysqli_stmt_bind_param($st, "i", $member_id);
    mysqli_stmt_execute($st);
    $details = mysqli_fetch_assoc(mysqli_stmt_get_result($st)) ?: [];
}

// Department / faculty page (for breadcrumb + back link)
$st = mysqli_prepare($conn, "SELECT * FROM faculty_pages WHERE slug = ? LIMIT 1");
mysqli_stmt_bind_param($st, "s", $member['faculty_slug']);
mysqli_stmt_execute($st);
$faculty_page = mysqli_fetch_assoc(mysqli_stmt_get_result($st));

$m_name        = faculty_tr($member, 'name');
$m_designation = faculty_tr($member, 'designation');
$faculty_title = $faculty_page ? faculty_tr($faculty_page, 'faculty_name') : '';
$faculty_link  = $faculty_page ? $faculty_page['slug'] . '.php' : 'faculty-members.php';

$d_intro      = $details ? faculty_tr($details, 'intro') : '';
$d_biography  = $details ? faculty_tr($details, 'biography') : '';
$d_education  = $details ? faculty_lines(faculty_tr($details, 'education')) : [];
$d_expertise  = $details ? faculty_tr($details, 'expertise') : '';
$d_courses    = $details ? faculty_lines(faculty_tr($details, 'courses')) : [];
$d_pubs       = $details ? faculty_lines(faculty_tr($details, 'publications')) : [];
// Breadcrumb banner / label come from the DB (table faculty_page_banners) with safe fallbacks
$crumb  = faculty_banner($conn, $faculty_page, 'assets/images/banner/breadcrumb.jpg');
$banner = $crumb['image'];
$m_image      = !empty($member['image']) ? $member['image'] : 'assets/images/faculty/mem-1.jpg';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($_SESSION['lang'] ?? 'en'); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($m_name); ?> – <?= htmlspecialchars(faculty_label('faculty_details')); ?> | Nexora University</title>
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
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url(<?= htmlspecialchars($banner); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.php"><?= htmlspecialchars($crumb['home']); ?></a></li>
                            <li class="breadcrumb-item"><a href="faculty-members.php"><?= htmlspecialchars($crumb['label']); ?></a></li>
                            <?php if ($faculty_title !== ''): ?>
                                <li class="breadcrumb-item"><a href="<?= htmlspecialchars($faculty_link); ?>"><?= htmlspecialchars($faculty_title); ?></a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($m_name); ?></li>
                        </ul>
                        <h2 class="section-title"><?= htmlspecialchars(faculty_label('faculty_details')); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- BREADCRUMB AREA END -->

    <!-- faculty directory -->
    <section class="rts-faculty-details  rts-section-padding">
        <div class="container">
            <div class="row sticky-coloum-wrap justify-content-sm-center g-5">
                <div class="col-lg-4 col-md-10 col-sm-10 sticky-coloum-item">
                    <div class="faculty-member">
                        <div class="faculty-member__details rt-center ">
                            <div class="faculty-member__image">
                                <img src="<?= htmlspecialchars($m_image); ?>" alt="<?= htmlspecialchars($m_name); ?>">
                            </div>
                            <div class="faculty-member__info">
                                <div class="faculty-member__info--social">
                                    <?php
                                    $socials = ['fb' => 'fa-facebook-f', 'li' => 'fa-linkedin-in', 'md' => 'fa-medium', 'yt' => 'fa-youtube'];
                                    foreach ($socials as $k => $icon):
                                        $has = !empty($member[$k]) && $member[$k] !== '#';
                                    ?>
                                        <?php if ($has): ?>
                                            <a href="<?= htmlspecialchars($member[$k]); ?>" target="_blank" rel="noopener"><i class="fa-brands <?= $icon; ?>"></i></a>
                                        <?php else: ?>
                                            <a href="javascript:void(0);"><i class="fa-brands <?= $icon; ?>"></i></a>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (!empty($member['email'])): ?>
                                    <a href="mailto:<?= htmlspecialchars($member['email']); ?>" class="email-contact"><span><i class="fa-light fa-envelope"></i></span><?= htmlspecialchars($member['email']); ?></a>
                                <?php endif; ?>
                                <?php if (!empty($member['phone'])): ?>
                                    <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $member['phone'])); ?>" class="phone-contact"><span><i class="fa-light fa-phone"></i></span><?= htmlspecialchars($member['phone']); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8 col-md-10 col-sm-10">
                    <div class="member-info ">
                        <div class="member-info__details">
                            <div class="short-info">
                                <h4 class="rts-section-title mb--15"><?= htmlspecialchars($m_name); ?></h4>
                                <span class="designation"><?= htmlspecialchars($m_designation); ?></span>
                                <?php if ($d_intro !== ''): ?>
                                    <p class="description"><?= nl2br(htmlspecialchars($d_intro)); ?></p>
                                <?php endif; ?>
                            </div>

                            <?php if ($d_biography !== '' || $d_education || $d_expertise !== ''): ?>
                            <div class="short-info">
                                <?php if ($d_biography !== ''): ?>
                                    <h5 class="rts-section-title"><?= htmlspecialchars(faculty_label('biography')); ?></h5>
                                    <p class="description"><?= nl2br(htmlspecialchars($d_biography)); ?></p>
                                <?php endif; ?>
                                <?php if ($d_education): ?>
                                    <h5 class="rts-section-title"><?= htmlspecialchars(faculty_label('education')); ?></h5>
                                    <?php foreach ($d_education as $line): ?>
                                        <p class="description"><?= htmlspecialchars($line); ?></p>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <?php if ($d_expertise !== ''): ?>
                                    <h5 class="rts-section-title" style="text-transform:uppercase"><?= htmlspecialchars(faculty_label('expertise')); ?></h5>
                                    <p class="description"><?= nl2br(htmlspecialchars($d_expertise)); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <?php if ($d_courses): ?>
                            <div class="short-info">
                                <h5 class="rts-section-title" style="text-transform:uppercase"><?= htmlspecialchars(faculty_label('courses')); ?></h5>
                                <div class="course__single">
                                    <ul class="list-unstyled">
                                        <?php foreach ($d_courses as $line): ?>
                                            <li><a href="javascript:void(0);"><?= htmlspecialchars($line); ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($d_pubs): ?>
                            <div class="short-info">
                                <h5 class="rts-section-title" style="text-transform:uppercase"><?= htmlspecialchars(faculty_label('publications')); ?></h5>
                                <?php foreach ($d_pubs as $line): ?>
                                    <p><?= htmlspecialchars($line); ?></p>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                            <div class="short-info">
                                <a href="<?= htmlspecialchars($faculty_link); ?>" class="rts-theme-btn border-btn"><?= htmlspecialchars(faculty_label('back_to_faculty')); ?></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- faculty directory end -->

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