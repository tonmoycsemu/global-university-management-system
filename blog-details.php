<?php
include("admin/config.php");
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

$bdpLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($bdpLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $bdpLang = 'en';
}

if (!function_exists('bdp_e')) {
    function bdp_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Text in the visitor's language, English when the translation is empty. */
if (!function_exists('bdp_t')) {
    function bdp_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
    }
}

/* Paragraphs */
if (!function_exists('bdp_paras')) {
    function bdp_paras($text)
    {
        $html = '';
        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim((string)$text))) as $p) {
            $p = trim($p);
            if ($p !== '') $html .= '<p>' . nl2br(bdp_e($p), false) . "</p>\n";
        }
        return $html;
    }
}

/* Date in the visitor's language */
if (!function_exists('bdp_date')) {
    function bdp_date($value, $lang, $withTime = true)
    {
        $ts = strtotime((string)$value);
        if (!$ts) return '';
        $months = [
            'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'bn' => ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'],
            'fr' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'],
            'es' => ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'],
            'ru' => ['янв.', 'февр.', 'марта', 'апр.', 'мая', 'июня', 'июля', 'авг.', 'сент.', 'окт.', 'нояб.', 'дек.'],
        ];
        $m = $months[$lang] ?? $months['en'];
        $out = date('j', $ts) . ' ' . $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
        if ($withTime) {
            $h = (int)date('G', $ts);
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
        if ($lang === 'bn') $out = strtr($out, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        return $out;
    }
}

/* Rows of one query */
if (!function_exists('bdp_fetch')) {
    function bdp_fetch($conn, $sql)
    {
        $rows = [];
        try {
            $res = mysqli_query($conn, $sql);
            while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

/* ---------- Page texts ---------- */
$bdpFallback = [
    'crumb_home' => 'Home',
    'crumb_parent' => 'Blogs',
    'crumb_title' => 'University Blog',
    'share_label' => 'Share:',
    'form_title' => 'Share your opinion here!',
    'ph_name' => 'Enter your name',
    'ph_email' => 'Enter your email',
    'ph_subject' => 'Enter your Subject',
    'ph_message' => 'Enter Your Message',
    'btn_submit' => 'Submit Review',
    'msg_success' => 'Review submitted successfully.',
    'msg_required' => 'Please fill in all fields.',
    'msg_email' => 'Please enter a valid email address.',
    'msg_failed' => 'Sorry, your review could not be submitted. Please try again.',
    'nf_title' => 'Article not found',
    'nf_text' => 'The article you are looking for is not available. It may have been removed or hidden.',
    'nf_button' => 'Back to Blog',
];
$bdpLabels = [];
foreach (bdp_fetch($conn, "SELECT * FROM blog_details_labels") as $bdpRow) $bdpLabels[$bdpRow['label_key']] = $bdpRow;
$bdpText = [];
foreach ($bdpFallback as $bdpKey => $bdpEn) {
    $bdpValue = isset($bdpLabels[$bdpKey]) ? bdp_t($bdpLabels[$bdpKey], 'text', $bdpLang) : '';
    $bdpText[$bdpKey] = $bdpValue !== '' ? $bdpValue : $bdpEn;
}

$bdpSet = bdp_fetch($conn, "SELECT * FROM blog_details_settings WHERE id = 1 LIMIT 1")[0] ?? [];
$bdpCrumbImage = trim((string)($bdpSet['crumb_image'] ?? '')) ?: 'assets/images/banner/breadcrumb.jpg';
$bdpPageSet = bdp_fetch($conn, "SELECT show_time FROM blog_page_settings WHERE id = 1 LIMIT 1")[0] ?? [];
$bdpShowTime = ($bdpPageSet['show_time'] ?? 'Yes') !== 'No';

/* ---------- The post: ?id=, or the newest active post when no id is given ---------- */
$bdpId = (int)($_GET['id'] ?? 0);
$bdpPost = $bdpId > 0
    ? (bdp_fetch($conn, "SELECT * FROM blog_page_posts WHERE id = " . $bdpId . " AND status = 'Active' LIMIT 1")[0] ?? null)
    : (bdp_fetch($conn, "SELECT * FROM blog_page_posts WHERE status = 'Active' ORDER BY published_at DESC, id ASC LIMIT 1")[0] ?? null);
$bdpArticle = $bdpPost ? (bdp_fetch($conn, "SELECT * FROM blog_post_details WHERE post_id = " . (int)$bdpPost['id'] . " LIMIT 1")[0] ?? []) : [];
if (!$bdpPost) {
    http_response_code(404);
}

$bdpTitle = '';
$bdpCrumbTitle = $bdpText['crumb_title'];
if ($bdpPost) {
    $bdpTitle = bdp_t($bdpArticle, 'detail_title', $bdpLang);
    if ($bdpTitle === '') $bdpTitle = bdp_t($bdpPost, 'title', $bdpLang);
    $bdpArticleCrumb = bdp_t($bdpArticle, 'crumb_title', $bdpLang);
    if ($bdpArticleCrumb !== '') $bdpCrumbTitle = $bdpArticleCrumb;
}
$bdpPageTitle = $bdpPost ? $bdpTitle : $bdpText['nf_title'];

/* ---------- Review form (saved into student_reviews) ---------- */
$bdpShowForm = $bdpPost && ($bdpSet['form_status'] ?? 'Active') === 'Active';
$bdpReviewMsg = '';
$bdpReviewOk = false;
$bdpOld = ['student_name' => '', 'student_email' => '', 'subject' => '', 'message' => ''];
if ($bdpShowForm && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    foreach ($bdpOld as $bdpKey => $bdpV) $bdpOld[$bdpKey] = trim(str_replace("\r\n", "\n", (string)($_POST[$bdpKey] ?? '')));
    $bdpBack = 'blog-details.php?id=' . (int)$bdpPost['id'] . '&review=sent#comment-form';

    if (trim((string)($_POST['website'] ?? '')) !== '') {
        
        header('Location: ' . $bdpBack);
        exit();
    }
    if (in_array('', $bdpOld, true)) {
        $bdpReviewMsg = $bdpText['msg_required'];
    } elseif (!filter_var($bdpOld['student_email'], FILTER_VALIDATE_EMAIL)) {
        $bdpReviewMsg = $bdpText['msg_email'];
    } else {
        $bdpSaved = false;
        try {
            $bdpStmt = mysqli_prepare($conn, "INSERT INTO student_reviews (student_name, student_email, subject, message) VALUES (?, ?, ?, ?)");
            if ($bdpStmt) {
                $bdpName = mb_substr($bdpOld['student_name'], 0, 150);
                $bdpEmail = mb_substr($bdpOld['student_email'], 0, 150);
                $bdpSubject = mb_substr($bdpOld['subject'], 0, 255);
                $bdpMessage = mb_substr($bdpOld['message'], 0, 5000);
                mysqli_stmt_bind_param($bdpStmt, 'ssss', $bdpName, $bdpEmail, $bdpSubject, $bdpMessage);
                $bdpSaved = mysqli_stmt_execute($bdpStmt);
                mysqli_stmt_close($bdpStmt);
            }
        } catch (Throwable $e) {
            $bdpSaved = false;
        }
        if ($bdpSaved) {
            
            header('Location: ' . $bdpBack);
            exit();
        }
        $bdpReviewMsg = $bdpText['msg_failed'];
    }
}
if ($bdpShowForm && ($_GET['review'] ?? '') === 'sent') {
    $bdpReviewOk = true;
    $bdpReviewMsg = $bdpText['msg_success'];
}

/* ---------- Share buttons: {url} ---------- */
$bdpShare = [];
if ($bdpPost && ($bdpSet['share_status'] ?? 'Active') === 'Active') {
    $bdpHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $bdpSelf = ($bdpHttps ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
        . strtok((string)($_SERVER['REQUEST_URI'] ?? '/blog-details.php'), '?') . '?id=' . (int)$bdpPost['id'];
    $bdpShareIcons = ['share_facebook' => 'fa-facebook-f', 'share_instagram' => 'fa-instagram', 'share_linkedin' => 'fa-linkedin', 'share_twitter' => 'fa-twitter', 'share_behance' => 'fa-behance'];
    foreach ($bdpShareIcons as $bdpCol => $bdpIcon) {
        $bdpLink = trim((string)($bdpSet[$bdpCol] ?? ''));
        if ($bdpLink === '' || !preg_match('~^https?://~i', $bdpLink)) continue;
        $bdpShare[] = [strtr($bdpLink, ['{url}' => rawurlencode($bdpSelf), '{title}' => rawurlencode($bdpTitle)]), $bdpIcon];
    }
}

/* ---------- Article parts ---------- */
$bdpA = function ($base) use ($bdpArticle, $bdpLang) {
    return bdp_t($bdpArticle, $base, $bdpLang);
};
$bdpFeatured = $bdpPost ? (trim((string)($bdpArticle['featured_image'] ?? '')) ?: (string)$bdpPost['image']) : '';
$bdpRowImages = array_values(array_filter([trim((string)($bdpArticle['image_1'] ?? '')), trim((string)($bdpArticle['image_2'] ?? ''))]));
$bdpCheckImage = trim((string)($bdpArticle['image_3'] ?? ''));
$bdpChecks = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r\n", "\n", $bdpA('checks')))), 'strlen'));
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | <?= bdp_e($bdpPageTitle) ?></title>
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

    /* Blog details */
    .rts-blog-details .bdp-not-found {
      border: 1px solid #e5e7eb;
      padding: 60px 30px;
      text-align: center;
    }

    .rts-blog-details .bdp-not-found p {
      margin: 14px 0 28px;
    }

    .rts-blog-details .bdp-hp {
      position: absolute;
      left: -9999px;
      width: 1px;
      height: 1px;
      overflow: hidden;
    }

    /* Every picture fills its column */
    .rts-blog-details .blog-details__featured-image img {
      display: block;
      width: 100%;
      height: auto;
      aspect-ratio: 16 / 9;
      object-fit: cover;
    }

    .rts-blog-details .blog-details .post-image img {
      display: block;
      width: 100%;
      height: auto;
      aspect-ratio: 3 / 2;
      object-fit: cover;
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
    <!-- breadcrumb -->

    <!-- BREADCRUMB AREA -->
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url(<?= bdp_e($bdpCrumbImage) ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.php"><?= bdp_e($bdpText['crumb_home']) ?></a></li>
                            <li class="breadcrumb-item active" aria-current="page"><?= bdp_e($bdpText['crumb_parent']) ?></li>
                        </ul>
                        <h2 class="section-title"><?= bdp_e($bdpCrumbTitle) ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- BREADCRUMB AREA END -->

    <!-- blog details -->
    <div class="rts-blog-details rts-section-padding">
        <div class="container">
            <div class="row sticky-coloum-wrap justify-content-center g-5">
                <div class="col-lg-8 col-md-10">
                    <?php if (!$bdpPost): ?>
                    <div class="bdp-not-found">
                        <h3 class="blog-title"><?= bdp_e($bdpText['nf_title']) ?></h3>
                        <p><?= bdp_e($bdpText['nf_text']) ?></p>
                        <a href="blog.php" class="rts-theme-btn primary with-arrow">
                            <span class="btn-text"><?= bdp_e($bdpText['nf_button']) ?></span>
                            <span class="btn-icon"><i class="fa-thin fa-arrow-right"></i></span>
                        </a>
                    </div>
                    <?php else: ?>
                    <article class="blog-details">
                        <?php if ($bdpFeatured !== ''): ?>
                        <div class="blog-details__featured-image">
                            <img src="<?= bdp_e($bdpFeatured) ?>" alt="<?= bdp_e($bdpTitle) ?>">
                        </div>
                        <?php endif; ?>
                        <div class="blog-details__article-meta mt--40">
                            <span><span><i class="fa-light fa-clock"></i></span><span><?= bdp_e(bdp_date($bdpPost['published_at'], $bdpLang, $bdpShowTime)) ?></span></span>
                        </div>

                        <h3 class="blog-title"><?= bdp_e($bdpTitle) ?></h3>
                        <?= bdp_paras($bdpA('intro')) ?>

                        <?php if ($bdpA('heading1') !== ''): ?>
                        <h5><?= bdp_e($bdpA('heading1')) ?></h5>
                        <?php endif; ?>
                        <?= bdp_paras($bdpA('para1')) ?>

                        <?php if ($bdpA('heading2') !== ''): ?>
                        <h5><?= bdp_e($bdpA('heading2')) ?></h5>
                        <?php endif; ?>
                        <?= bdp_paras($bdpA('para2')) ?>

                        <?php if ($bdpA('quote_title') !== '' || $bdpA('quote_text') !== '' || $bdpA('quote_author') !== ''): ?>
                        <blockquote class="rts-blockquote">
                            <?php if ($bdpA('quote_title') !== ''): ?>
                            <h4><?= bdp_e($bdpA('quote_title')) ?></h4>
                            <?php endif; ?>
                            <?= bdp_paras($bdpA('quote_text')) ?>
                            <?php if ($bdpA('quote_author') !== ''): ?>
                            <span><?= bdp_e($bdpA('quote_author')) ?></span>
                            <?php endif; ?>
                        </blockquote>
                        <?php endif; ?>

                        <?= bdp_paras($bdpA('after_quote')) ?>
                        <?php if ($bdpRowImages): ?>
                        <div class="row mb-5">
                            <?php foreach ($bdpRowImages as $bdpImg): ?>
                            <div class="<?= count($bdpRowImages) === 2 ? 'col-md-6' : 'col-12' ?>">
                                <div class="post-image">
                                    <img src="<?= bdp_e($bdpImg) ?>" alt="<?= bdp_e($bdpTitle) ?>">
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($bdpA('sub_title') !== ''): ?>
                        <h3 class="sub-title"><?= bdp_e($bdpA('sub_title')) ?></h3>
                        <?php endif; ?>
                        <?= bdp_paras($bdpA('sub_text')) ?>

                        <?php if ($bdpCheckImage !== '' || $bdpChecks): ?>
                        <div class="row mb-5 align-items-center">
                            <?php if ($bdpCheckImage !== ''): ?>
                            <div class="<?= $bdpChecks ? 'col-md-5' : 'col-12' ?>">
                                <div class="post-image mb-5">
                                    <img src="<?= bdp_e($bdpCheckImage) ?>" alt="<?= bdp_e($bdpTitle) ?>">
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if ($bdpChecks): ?>
                            <div class="<?= $bdpCheckImage !== '' ? 'col-md-7' : 'col-12' ?>">
                                <div class="check-area-details">
                                    <?php foreach ($bdpChecks as $bdpCheck): ?>
                                    <div class="single-check">
                                        <i class="far fa-check-circle"></i>
                                        <span><?= bdp_e($bdpCheck) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?= bdp_paras($bdpA('end_text')) ?>
                    </article>

                    <?php if ($bdpShare): ?>
                    <div class="blog-info">
                        <div class="blog-share">
                            <div class="share"><?= bdp_e($bdpText['share_label']) ?></div>
                            <div class="social__media--list">
                                <?php foreach ($bdpShare as [$bdpLink, $bdpIcon]): ?>
                                <a href="<?= bdp_e($bdpLink) ?>" class="media" target="_blank" rel="noopener"><i class="fa-brands <?= bdp_e($bdpIcon) ?>"></i></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($bdpShowForm): ?>
                    <div class="blog-comment mb-5 mb-lg-0" id="comment-form">
                        <div class="blog-comment__template">
                            <h4><?= bdp_e($bdpText['form_title']) ?></h4>
                            <?php if ($bdpReviewMsg !== ''): ?>
                              <div class="alert <?= $bdpReviewOk ? 'alert-success' : 'alert-danger' ?> mt-3 mb-3"><?= bdp_e($bdpReviewMsg) ?></div>
                            <?php endif; ?>
                            <form action="blog-details.php?id=<?= (int)$bdpPost['id'] ?>#comment-form" method="POST" class="comment-template">
                                <div class="input-area">
                                    <input type="text" name="student_name" maxlength="150" placeholder="<?= bdp_e($bdpText['ph_name']) ?>" value="<?= bdp_e($bdpOld['student_name']) ?>" required>
                                    <input type="email" name="student_email" maxlength="150" placeholder="<?= bdp_e($bdpText['ph_email']) ?>" value="<?= bdp_e($bdpOld['student_email']) ?>" required>
                                </div>
                                <div class="input-area-full">
                                    <input type="text" name="subject" maxlength="255" placeholder="<?= bdp_e($bdpText['ph_subject']) ?>" value="<?= bdp_e($bdpOld['subject']) ?>" required>
                                </div>
                                <textarea name="message" class="input-area-full w-full" maxlength="5000" placeholder="<?= bdp_e($bdpText['ph_message']) ?>" required><?= bdp_e($bdpOld['message']) ?></textarea>
                                <div class="bdp-hp" aria-hidden="true">
                                    <input type="text" name="website" value="" tabindex="-1" autocomplete="off">
                                </div>
                                <button class="rts-theme-btn with-arrow" type="submit" name="submit_review">
                                    <span class="btn-text"><?= bdp_e($bdpText['btn_submit']) ?></span>
                                    <span class="btn-icon"><i class="fa-sharp fa-regular fa-arrow-right"></i></span>
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
                <!-- Footer Part -->
                <?php include __DIR__ . '/includes/blog-details-right-side.php'; ?>
            </div>
        </div>
    </div>
    <!-- blog details end -->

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