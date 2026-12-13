<?php
include("admin/config.php");
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

$ndLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($ndLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $ndLang = 'en';
}

if (!function_exists('nd_e')) {
    function nd_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Text in the visitor's language. The column without a suffix is English. */
if (!function_exists('nd_t')) {
    function nd_t(array $row, $base, $lang)
    {
        if ($lang !== 'en') {
            $v = trim((string)($row[$base . '_' . $lang] ?? ''));
            if ($v !== '') return $v;
        }
        return trim((string)($row[$base] ?? ''));
    }
}

/* Paragraphs: a blank line starts a new <p>, a single line break stays a line break. */
if (!function_exists('nd_paras')) {
    function nd_paras($text)
    {
        $html = '';
        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim((string)$text))) as $p) {
            $p = trim($p);
            if ($p !== '') $html .= '<p>' . nl2br(nd_e($p), false) . "</p>\n";
        }
        return $html;
    }
}

/* Digits in the visitor's language: $digits is the "digits" text (0 to 9) saved in the admin. */
if (!function_exists('nd_num')) {
    function nd_num($value, $digits)
    {
        $value = (string)$value;
        if (!function_exists('mb_strlen') || mb_strlen($digits, 'UTF-8') !== 10) return $value;
        $map = [];
        for ($d = 0; $d <= 9; $d++) $map[(string)$d] = mb_substr($digits, $d, 1, 'UTF-8');
        return strtr($value, $map);
    }
}

/* The admin saves the month as Jan ... Dec; $months is the "months" text (12 names, comma separated). */
if (!function_exists('nd_month')) {
    function nd_month($code, $months)
    {
        $codes = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $names = array_map('trim', explode(',', (string)$months));
        $i = array_search(ucfirst(strtolower(trim((string)$code))), $codes, true);
        if ($i === false || count($names) !== 12 || $names[$i] === '') return (string)$code;
        return $names[$i];
    }
}

/* Only web links and paths inside the site (no javascript: links). */
if (!function_exists('nd_url')) {
    function nd_url($url)
    {
        $url = trim((string)$url);
        if ($url === '' || preg_match('~^\s*(javascript|data|vbscript):~i', $url)) return '';
        return $url;
    }
}

/* Rows of one prepared query; a missing table (PHP 8.1+ throws) gives an empty list. */
if (!function_exists('nd_rows')) {
    function nd_rows($conn, $sql, $types = '', array $params = [])
    {
        $rows = [];
        try {
            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) return [];
            if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
            mysqli_stmt_close($stmt);
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

/* ---------- Page texts (English fallback only if the table is missing) ---------- */
$ndFallback = [
    'page_title' => 'Notice Details',
    'crumb_home' => 'Home',
    'date_label' => 'Date:',
    'subject_label' => 'Subject:',
    'category_label' => 'Category:',
    'regards' => 'Best regards,',
    'download' => 'Download',
    'nf_title' => 'Notice Not Found',
    'nf_text' => 'No notice found.',
    'nl_title' => 'Don’t Miss Awesome Story From Our Alumni',
    'nl_placeholder' => 'Enter Your mail',
    'nl_button' => 'Subscribe',
    'nl_success' => 'Subscribed successfully.',
    'nl_resubscribed' => 'Resubscribed successfully.',
    'nl_already' => 'Already subscribed.',
    'nl_required' => 'Email is required.',
    'nl_invalid' => 'Invalid email.',
    'nl_failed' => 'Subscription failed. Please try again.',
    'sidebar_title' => 'Notice',
    'tab_latest' => 'Latest',
    'tab_exam' => 'Exam',
    'tab_admission' => 'Admission',
    'empty_latest' => 'No latest notice available.',
    'empty_exam' => 'No exam notice available.',
    'empty_admission' => 'No admission notice available.',
    'months' => 'Jan, Feb, Mar, Apr, May, Jun, Jul, Aug, Sep, Oct, Nov, Dec',
    'digits' => '0123456789',
];
$ndLabels = [];
foreach (nd_rows($conn, "SELECT * FROM notice_details_labels") as $ndRow) $ndLabels[$ndRow['label_key']] = $ndRow;
$ndText = [];
foreach ($ndFallback as $ndKey => $ndEn) {
    $ndValue = '';
    if (isset($ndLabels[$ndKey])) {
        $ndValue = trim((string)($ndLabels[$ndKey]['text_' . $ndLang] ?? ''));
        if ($ndValue === '') $ndValue = trim((string)($ndLabels[$ndKey]['text_en'] ?? ''));
    }
    $ndText[$ndKey] = $ndValue !== '' ? $ndValue : $ndEn;
}

/* ---------- Newsletter box from admin > Subscribers > Newsletter box ----------
   newsletter_settings (page_key = 'notice_details'): background, title, placeholder, button
   newsletter_messages: result messages. When a table is missing, the texts above are used. */
$ndNl = nd_rows($conn, "SELECT * FROM newsletter_settings WHERE page_key = 'notice_details' LIMIT 1")[0] ?? null;
$ndNlOn = !$ndNl || ($ndNl['status'] ?? 'Active') === 'Active';
$ndNlBg = ($ndNl && trim((string)$ndNl['bg_image']) !== '') ? $ndNl['bg_image'] : 'assets/images/newsletter/bg-1.jpg';
if ($ndNl) {
    foreach (['nl_title' => 'title', 'nl_placeholder' => 'placeholder', 'nl_button' => 'button'] as $ndKey => $ndField) {
        $ndValue = trim((string)($ndNl[$ndField . '_' . $ndLang] ?? ''));
        if ($ndValue === '') $ndValue = trim((string)($ndNl[$ndField . '_en'] ?? ''));
        if ($ndValue !== '') $ndText[$ndKey] = $ndValue;
    }
}
foreach (nd_rows($conn, "SELECT * FROM newsletter_messages") as $ndRow) {
    $ndMap = ['required' => 'nl_required', 'invalid' => 'nl_invalid', 'success' => 'nl_success', 'resubscribed' => 'nl_resubscribed', 'already' => 'nl_already', 'failed' => 'nl_failed'];
    if (!isset($ndMap[$ndRow['msg_key']])) continue;
    $ndValue = trim((string)($ndRow['text_' . $ndLang] ?? ''));
    if ($ndValue === '') $ndValue = trim((string)($ndRow['text_en'] ?? ''));
    if ($ndValue !== '') $ndText[$ndMap[$ndRow['msg_key']]] = $ndValue;
}

/* ---------- Newsletter (Post / Redirect / Get, so a refresh does not send it again) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["newsletter_subscribe"])) {
    $ndEmail = trim((string)($_POST["subscription"] ?? ""));
    $ndSource = 'notice_details';
    if ($ndEmail === "") {
        $ndResult = 'nl_required';
    } elseif (!filter_var($ndEmail, FILTER_VALIDATE_EMAIL) || strlen($ndEmail) > 190) {
        $ndResult = 'nl_invalid';
    } else {
        $ndResult = 'nl_failed';
        try {
            $ndFound = nd_rows($conn, "SELECT id, status FROM newsletter_subscribers WHERE email = ? LIMIT 1", 's', [$ndEmail]);
            if ($ndFound) {
                if ($ndFound[0]['status'] === 'Unsubscribed') {
                    $ndStmt = mysqli_prepare($conn, "UPDATE newsletter_subscribers SET status = 'Active', source_page = ?, updated_at = NOW() WHERE id = ?");
                    $ndId = (int)$ndFound[0]['id'];
                    mysqli_stmt_bind_param($ndStmt, 'si', $ndSource, $ndId);
                    if (mysqli_stmt_execute($ndStmt)) $ndResult = 'nl_resubscribed';
                } else {
                    $ndResult = 'nl_already';
                }
            } else {
                $ndStmt = mysqli_prepare($conn, "INSERT INTO newsletter_subscribers (email, source_page, status) VALUES (?, ?, 'Active')");
                mysqli_stmt_bind_param($ndStmt, 'ss', $ndEmail, $ndSource);
                if (mysqli_stmt_execute($ndStmt)) $ndResult = 'nl_success';
            }
        } catch (Throwable $e) {
            $ndResult = 'nl_failed';
        }
    }
    $_SESSION['nd_newsletter'] = $ndResult;
    $ndBack = 'notice-details.php';
    $ndQuery = [];
    if (in_array($_GET['type'] ?? '', ['left', 'right'], true)) $ndQuery['type'] = $_GET['type'];
    if ((int)($_GET['id'] ?? 0) > 0) $ndQuery['id'] = (int)$_GET['id'];
    header('Location: ' . $ndBack . ($ndQuery ? '?' . http_build_query($ndQuery) : '') . '#newsletter');
    exit();
}
$ndNewsletterKey = $_SESSION['nd_newsletter'] ?? '';
unset($_SESSION['nd_newsletter']);
$ndNewsletterOk = in_array($ndNewsletterKey, ['nl_success', 'nl_resubscribed'], true);
$ndNewsletterMsg = isset($ndText[$ndNewsletterKey]) ? $ndText[$ndNewsletterKey] : '';
$ndNewsletterClass = $ndNewsletterOk ? 'alert-success' : ($ndNewsletterKey === 'nl_already' ? 'alert-warning' : 'alert-danger');

/* ---------- The notice ---------- */
$ndType = (($_GET['type'] ?? '') === 'right') ? 'right' : 'left';
$ndId = (int)($_GET['id'] ?? 0);
$ndNotice = null;
if ($ndId > 0) {
    $ndNotice = nd_rows($conn, "SELECT * FROM " . ($ndType === 'right' ? 'right_notices' : 'left_notices') . " WHERE id = ? LIMIT 1", 'i', [$ndId])[0] ?? null;
    if (!$ndNotice) http_response_code(404);
} else {
    $ndType = 'left';
    $ndNotice = nd_rows($conn, "SELECT * FROM left_notices ORDER BY id DESC LIMIT 1")[0] ?? null;
}

/* ---------- Notice board on the right ---------- */
$ndTabs = [
    'Latest' => ['tab' => 'tab_latest', 'empty' => 'empty_latest', 'id' => 'pills-home'],
    'Exam' => ['tab' => 'tab_exam', 'empty' => 'empty_exam', 'id' => 'pills-profile'],
    'Admission' => ['tab' => 'tab_admission', 'empty' => 'empty_admission', 'id' => 'pills-contact'],
];
$ndBoard = ['Latest' => [], 'Exam' => [], 'Admission' => []];
foreach (nd_rows($conn, "SELECT * FROM right_notices ORDER BY id DESC") as $ndRow) {
    if (isset($ndBoard[$ndRow['category']])) $ndBoard[$ndRow['category']][] = $ndRow;
}
/* Open the tab of the notice being read. */
$ndActiveTab = ($ndNotice && $ndType === 'right' && isset($ndBoard[$ndNotice['category'] ?? ''])) ? $ndNotice['category'] : 'Latest';

$ndTitle = $ndNotice ? nd_t($ndNotice, 'title', $ndLang) : $ndText['nf_title'];
$ndLangNames = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
?>
<!DOCTYPE html>
<html lang="<?= nd_e($ndLang) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= nd_e($ndTitle) ?> | <?= nd_e($ndText['page_title']) ?></title>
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

        /* newsletter form layout fix */
.rts-newsletter-box .newsletter-form form {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: nowrap;
}

.rts-newsletter-box .newsletter-form form input[type="email"] {
    flex: 1 1 auto;
    min-width: 0;
    height: 62px;
    padding: 0 24px;
    border-radius: 999px;
    border: 1px solid rgba(255,255,255,0.6);
    background: transparent;
    color: #fff;
}

/* subscribe button full reset */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn,
.rts-newsletter-box .newsletter-form form button[type="submit"] {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex-direction: row !important;
    gap: 10px !important;
    width: 200px;
    min-width: 200px;
    height: 62px;
    padding: 0 28px !important;
    border-radius: 999px !important;
    white-space: nowrap !important;
    text-align: center !important;
    writing-mode: horizontal-tb !important;
    transform: none !important;
    rotate: 0deg !important;
    skew: none !important;
    position: relative;
    overflow: hidden;
}

/* button er vitorer shob element reset */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn *,
.rts-newsletter-box .newsletter-form form button[type="submit"] * {
    writing-mode: horizontal-tb !important;
    transform: none !important;
    rotate: 0deg !important;
    text-orientation: mixed !important;
    white-space: nowrap !important;
}

/* text span */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn span:first-child,
.rts-newsletter-box .newsletter-form form button[type="submit"] span:first-child {
    display: inline-block !important;
    line-height: 1 !important;
}

/* icon span */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn span:last-child,
.rts-newsletter-box .newsletter-form form button[type="submit"] span:last-child {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}

/* icon fix */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn i,
.rts-newsletter-box .newsletter-form form button[type="submit"] i {
    display: inline-block !important;
    transform: none !important;
    rotate: 0deg !important;
    line-height: 1 !important;
}

/* pseudo element thakle off kore dao */
.rts-newsletter-box .newsletter-form form .rts-nbg-btn::before,
.rts-newsletter-box .newsletter-form form .rts-nbg-btn::after,
.rts-newsletter-box .newsletter-form form button[type="submit"]::before,
.rts-newsletter-box .newsletter-form form button[type="submit"]::after {
    transform: none !important;
    rotate: 0deg !important;
}


    </style>

    <style>
    /* Notice details: the notice being read is marked in the notice board */
    .rts-notice-section .single-notice.is-current .notice-content a { color: #890c25; }
    .rts-notice-details .nd-not-found { margin: 0; }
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
                                    <span class="selected__lang" id="currentLang"><?= nd_e($ndLangNames[$ndLang]) ?></span>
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
    <?php bb_render($conn, 'notice-details', ['home' => $ndText['crumb_home'], 'crumb' => $ndText['page_title'], 'title' => $ndText['page_title']]); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- Notice Details -->
    <div class="rts-notice-details rts-section-padding">
        <div class="container">
            <div class="row justify-content-md-center justify-content-start">
                <div class="col-lg-7 col-md-10 mb-5 mb-lg-0">
                    <div class="rts-notice-full">
                        <div class="notice-content">
                            <h4 class="notice-title mb--40"><?= nd_e($ndTitle) ?></h4>

                            <div class="notice-content__description">
                                <?php if ($ndNotice && $ndType === 'left'):
                                    $ndLogo = nd_url($ndNotice['logo'] ?? '');
                                    $ndDate = nd_t($ndNotice, 'notice_date', $ndLang);
                                    $ndGreeting = nd_t($ndNotice, 'greeting', $ndLang);
                                    $ndSubject = nd_t($ndNotice, 'subject_line', $ndLang);
                                    $ndIntro = nd_t($ndNotice, 'intro', $ndLang);
                                    $ndHelp = nd_t($ndNotice, 'help_text', $ndLang);
                                    $ndClosing = nd_t($ndNotice, 'closing_text', $ndLang);
                                    $ndSignName = nd_t($ndNotice, 'sign_name', $ndLang);
                                    $ndSignImg = nd_url($ndNotice['sign_img'] ?? '');
                                    $ndDesignation = nd_t($ndNotice, 'designation', $ndLang);
                                    $ndInstitute = nd_t($ndNotice, 'institute', $ndLang);
                                    $ndColon = $ndLang === 'fr' ? ' :' : ':';
                                ?>
                                    <?php if ($ndLogo !== ''): ?>
                                        <img src="<?= nd_e($ndLogo) ?>" alt="unilogo" class="institute-logo mb--25">
                                    <?php endif; ?>

                                    <?php if ($ndDate !== ''): ?>
                                        <p><b><?= nd_e($ndText['date_label']) ?></b> <?= nd_e($ndDate) ?></p>
                                    <?php endif; ?>

                                    <?php if ($ndGreeting !== ''): ?>
                                        <p><?= nl2br(nd_e($ndGreeting)) ?></p>
                                    <?php endif; ?>

                                    <?php if ($ndSubject !== ''): ?>
                                        <p><b><?= nd_e($ndText['subject_label']) ?> <?= nd_e($ndSubject) ?></b></p>
                                    <?php endif; ?>

                                    <?php if ($ndIntro !== ''): ?>
                                        <p><?= nl2br(nd_e($ndIntro)) ?></p>
                                    <?php endif; ?>

                                    <?php for ($ndN = 1; $ndN <= 4; $ndN++):
                                        $ndSection = nd_t($ndNotice, 'section' . $ndN, $ndLang);
                                        if ($ndSection === '') continue;
                                        $ndHeading = nd_t($ndNotice, 'section' . $ndN . '_heading', $ndLang);
                                    ?>
                                        <?php if ($ndHeading !== ''): ?>
                                            <p><b><?= nd_e(nd_num($ndN, $ndText['digits']) . '. ' . $ndHeading . $ndColon) ?></b> <?= nl2br(nd_e($ndSection)) ?></p>
                                        <?php else: ?>
                                            <p><?= nl2br(nd_e($ndSection)) ?></p>
                                        <?php endif; ?>
                                    <?php endfor; ?>

                                    <?php if ($ndHelp !== ''): ?>
                                        <p><?= nl2br(nd_e($ndHelp)) ?></p>
                                    <?php endif; ?>

                                    <?php if ($ndClosing !== ''): ?>
                                        <p><?= nl2br(nd_e($ndClosing)) ?></p>
                                    <?php endif; ?>

                                    <?php if ($ndSignName !== '' || $ndSignImg !== '' || $ndDesignation !== '' || $ndInstitute !== ''): ?>
                                        <p><?= nd_e($ndText['regards']) ?></p>
                                    <?php endif; ?>

                                    <?php if ($ndSignName !== ''): ?>
                                        <p><b><?= nd_e($ndSignName) ?></b></p>
                                    <?php endif; ?>

                                    <?php if ($ndSignImg !== ''): ?>
                                        <img src="<?= nd_e($ndSignImg) ?>" alt="sign" class="mb--25">
                                    <?php endif; ?>

                                    <?php if ($ndDesignation !== ''): ?>
                                        <p><b><?= nd_e($ndDesignation) ?></b></p>
                                    <?php endif; ?>

                                    <?php if ($ndInstitute !== ''): ?>
                                        <p><b><?= nd_e($ndInstitute) ?></b></p>
                                    <?php endif; ?>

                                <?php elseif ($ndNotice && $ndType === 'right'):
                                    $ndCategory = $ndNotice['category'] ?? '';
                                    $ndCategoryName = isset($ndTabs[$ndCategory]) ? $ndText[$ndTabs[$ndCategory]['tab']] : $ndCategory;
                                ?>
                                    <p><b><?= nd_e($ndText['date_label']) ?></b> <?= nd_e(nd_num($ndNotice['day'] ?? '', $ndText['digits']) . ' ' . nd_month($ndNotice['month'] ?? '', $ndText['months'])) ?></p>
                                    <p><b><?= nd_e($ndText['category_label']) ?></b> <?= nd_e($ndCategoryName) ?></p>
                                    <?php $ndDetails = nd_t($ndNotice, 'details', $ndLang); ?>
                                    <?= $ndDetails !== '' ? nd_paras($ndDetails) : '<p>' . nl2br(nd_e($ndTitle)) . '</p>' ?>

                                <?php else: ?>
                                    <p class="nd-not-found"><?= nd_e($ndText['nf_text']) ?></p>
                                <?php endif; ?>
                            </div>

                            <?php if ($ndNotice && $ndType === 'left' && nd_url($ndNotice['pdf_url'] ?? '') !== ''):
                                $ndPdfText = nd_t($ndNotice, 'pdf_text', $ndLang);
                            ?>
                                <div class="notice-content__download mt--30">
                                    <a href="<?= nd_e(nd_url($ndNotice['pdf_url'])) ?>" class="rts-theme-btn" download>
                                        <span><?= nd_e($ndPdfText !== '' ? $ndPdfText : $ndText['download']) ?></span>
                                        <span><i class="fa-sharp fa-light fa-file-pdf"></i></span>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5 col-md-10">
                    <div class="rts-notice-section">
                        <div class="rts-section rt-between pb--25 rts-border-bottom-2">
                            <h4 class="rts-section-title"><?= nd_e($ndText['sidebar_title']) ?></h4>
                        </div>

                        <div class="rts-tab">
                            <ul class="nav nav-pills pb--30" id="pills-tab" role="tablist">
                                <?php foreach ($ndTabs as $ndCat => $ndTab): $ndOn = $ndCat === $ndActiveTab; ?>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link<?= $ndOn ? ' active' : '' ?>" id="<?= $ndTab['id'] ?>-tab" data-bs-toggle="pill" data-bs-target="#<?= $ndTab['id'] ?>" type="button" role="tab" aria-controls="<?= $ndTab['id'] ?>" aria-selected="<?= $ndOn ? 'true' : 'false' ?>"><?= nd_e($ndText[$ndTab['tab']]) ?></button>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="tab-content" id="pills-tabContent">
                                <?php foreach ($ndTabs as $ndCat => $ndTab): $ndOn = $ndCat === $ndActiveTab; ?>
                                    <div class="tab-pane fade<?= $ndOn ? ' show active' : '' ?>" id="<?= $ndTab['id'] ?>" role="tabpanel" aria-labelledby="<?= $ndTab['id'] ?>-tab" tabindex="0">
                                        <ul class="list-unstyled notice-content-box">
                                            <?php if (!$ndBoard[$ndCat]): ?>
                                                <li class="single-notice">
                                                    <div class="single-notice-item">
                                                        <div class="notice-content">
                                                            <p><?= nd_e($ndText[$ndTab['empty']]) ?></p>
                                                        </div>
                                                    </div>
                                                </li>
                                            <?php endif; ?>
                                            <?php foreach ($ndBoard[$ndCat] as $ndItem):
                                                $ndCurrent = $ndNotice && $ndType === 'right' && (int)$ndNotice['id'] === (int)$ndItem['id'];
                                            ?>
                                                <li class="single-notice<?= $ndCurrent ? ' is-current' : '' ?>">
                                                    <div class="single-notice-item">
                                                        <div class="notice-date">
                                                            <?= nd_e(nd_num($ndItem['day'], $ndText['digits'])) ?>
                                                            <span><?= nd_e(nd_month($ndItem['month'], $ndText['months'])) ?></span>
                                                        </div>
                                                        <div class="notice-content">
                                                            <p>
                                                                <a href="notice-details.php?id=<?= (int)$ndItem['id'] ?>&amp;type=right"<?= $ndCurrent ? ' aria-current="page"' : '' ?>>
                                                                    <?= nd_e(nd_t($ndItem, 'title', $ndLang)) ?>
                                                                </a>
                                                            </p>
                                                        </div>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
    <!-- Notice Details End -->

    <!-- Newsletter (admin > Subscribers > Newsletter box) -->
    <?php if ($ndNlOn): ?>
    <div class="rts-newsletter v_1 rts-cta-background" id="newsletter">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="rts-newsletter-box" style="background-image: url('<?= nd_e($ndNlBg) ?>');">
                        <div class="rts-newsletter-box-content">
                            <h4 class="newsletter-title"><?= nd_e($ndText['nl_title']) ?></h4>
                            <div class="newsletter-form w-530">

                                <?php if ($ndNewsletterMsg !== ''): ?>
                                    <div class="alert <?= $ndNewsletterClass ?> mt-3"><?= nd_e($ndNewsletterMsg) ?></div>
                                <?php endif; ?>

                                <form action="" method="POST">
                                    <input type="hidden" name="source_page" value="notice_details">
                                    <input type="email" name="subscription" id="subscription" placeholder="<?= nd_e($ndText['nl_placeholder']) ?>" maxlength="190" required>
                                    <button type="submit" name="newsletter_subscribe" class="rts-nbg-btn btn-arrow">
                                        <span><?= nd_e($ndText['nl_button']) ?></span>
                                        <span><i class="fa-sharp fa-regular fa-arrow-right"></i></span>
                                    </button>
                                </form>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- Newsletter end -->

    <!-- Notice Footer -->
    <?php include __DIR__ . '/includes/notice-footer.php'; ?>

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