<?php
include("admin/config.php");

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_name = $_SESSION['student_name'] ?? '';
$student_id = $_SESSION['student_id'] ?? '';

require_once __DIR__ . '/result-api.php';
require_once __DIR__ . '/includes/breadcrumb-banner.php';
nxr_lang_switch();
$current_lang = nxr_lang();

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
<html lang="<?= nxr_lang() ?>">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title><?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('page_title_notice')) ?></title>
    <link href="assets/images/fav.png" rel="shortcut icon" type="image/x-icon"/>
    <!-- animate css -->
    <link href="assets/css/plugins/animate.min.css" rel="stylesheet"/>
    <!-- fontawesome 6.4.2 -->
    <link href="assets/css/plugins/fontawesome.min.css" rel="stylesheet"/>
    <!-- Reacthemes Icon Css -->
    <link href="assets/fonts/css/rt_icon.css" rel="stylesheet"/>
    <!-- bootstrap min css -->
    <link href="assets/css/vendor/bootstrap.min.css" rel="stylesheet"/>
    <!-- swiper Css 10.2.0 -->
    <link href="assets/css/plugins/swiper.min.css" rel="stylesheet"/>
    <!-- Bootstrap 5.0.2 -->
    <link href="assets/css/vendor/magnific-popup.css" rel="stylesheet"/>
    <!-- metismenu scss -->
    <link href="assets/css/vendor/metismenu.css" rel="stylesheet"/>
    <!-- nice select js -->
    <link href="assets/css/plugins/nice-select.css" rel="stylesheet"/>
    <link href="assets/css/plugins/jquery-ui.css" rel="stylesheet"/>
    <!-- custom style css -->
    <link href="assets/css/style.css" rel="stylesheet"/>
    <link rel="stylesheet" href="assets/css/student-profile.css">
    <style>
    /* Notice details: the notice being read is marked in the notice board */
    .rts-notice-section .single-notice.is-current .notice-content a { color: #890c25; }
    .rts-notice-details .nd-not-found { margin: 0; }
    </style>
</head>

<body>
    <!-- header area start -->
    <header class="header v__5 @@class header__sticky">
      <div class="container-fluid">
        <div class="row">
          <div class="col-xl-12">
              <div class="header__wrapper">
                <div class="header__logo">
                  <a class="header__logo--link" href="student-dashboard.php">
                    <img alt="nexora" src="assets/images/logo/logo-color.png" style="width: 160px; height: 90px;">
                  </a>
                </div>
                <div class="header__menu">
                  <div class="navigation">
                    <nav class="navigation__menu">
                      <ul>
                        <li class="navigation__menu--item">
                          <a href="student-dashboard.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-house"></i> <span><?= nxr_h(nxr_t('nav_home')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-profile.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-user"></i> <span><?= nxr_h(nxr_t('nav_about')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-results.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-chart-column"></i> <span><?= nxr_h(nxr_t('nav_results')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="student-notice.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-circle-exclamation"></i> <span><?= nxr_h(nxr_t('nav_notice')) ?></span>
                          </a>
                        </li>

                        <li class="navigation__menu--item">
                          <a href="logout.php" class="navigation__menu--item__link">
                            <i class="fa-solid fa-right-from-bracket"></i> <span><?= nxr_h(nxr_t('nav_logout')) ?></span>
                          </a>
                        </li>
                      </ul>
                    </nav>
                  </div>
                </div>
                <div class="header__right">
                  <div class="header__right--item">                      
                    <div class="lang__trigger" id="langSwitcher">
                      <span class="selected__lang"><?= nxr_h(nxr_t('lang_' . nxr_lang())) ?></span>
                      <i class="fa-light fa-globe"></i>
                      <div class="translate__lang">
                        <ul>
                          <?php foreach (NXR_LANGS as $nxrL): ?>
                          <li><a class="nx-lang-link<?= nxr_lang() === $nxrL ? ' active' : '' ?>" href="?lang=<?= $nxrL ?>" hreflang="<?= $nxrL ?>"><?= nxr_h(nxr_t('lang_' . $nxrL)) ?></a></li>
                          <?php endforeach; ?>
                        </ul>                        
                      </div>
                    </div>

                    <div class="search__trigger" id="search-btn">
                      <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                    </div>

                    <div class="menu__trigger" id="menu-btn">
                      <img alt="bar" src="assets/images/icon/menu__bar-2.svg"/>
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
    <?php $nxrBB = bb_get($conn, 'student-notice', nxr_lang(), ['home' => nxr_t('nav_home'), 'crumb' => $ndText['page_title'], 'title' => $ndText['page_title']]); ?>
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url('<?= bb_e($nxrBB['image']) ?>');">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="student-dashboard.php"><?= bb_e($nxrBB['home']) ?></a></li>
                            <li class="breadcrumb-item active" aria-current="page"><?= bb_e($nxrBB['crumb']) ?></li>
                        </ul>
                        <h2 class="section-title"><?= bb_e($nxrBB['title']) ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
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
                                                                <a href="student-notice.php?id=<?= (int)$ndItem['id'] ?>&amp;type=right"<?= $ndCurrent ? ' aria-current="page"' : '' ?>>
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

    <!-- footer copyright -->
    <div class="copyright">
      <div class="container">
        <div class="row">
          <div class="col-sm-12">
            <div class="copyright__wrapper text-center">
              <p>
                <span>© <span id="year"></span> <?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('portal_name')) ?></span>
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
    <!-- footer copyright end -->

    <!-- offcanvase menu -->
    <div id="side-bar" class="side-bar">
        <button class="close-icon-menu"><i class="far fa-times"></i></button>
        <div class="inner-main-wrapper-desk">
            <div class="thumbnail">
                <img src="assets/images/logo/logo-color.png" alt="nexora-university">
            </div>
            <div class="inner-content">
                <p class="disc">
                    <?= nxr_h(nxr_t('offcanvas_desc')) ?>
                </p>

                <div class="offcanvase__banner mt--50">
                    <div class="offcanvase__banner--content">
                        <img src="assets/images/offcanvase.jpg" alt="offcanvase">
                        <a href="admission.php" class="rts-theme-btn"><?= nxr_h(nxr_t('apply_now')) ?></a>
                    </div>
                </div>

                <div class="offcanvase__info">
                    <div class="offcanvase__info--content">
                        <a href="callto:+61485826710"><span><i class="fa-sharp fa-light fa-phone"></i></span><span>+(61) 485-826-710</span></a>
                        <a href="javascript:void(0);"><span><i class="fa-sharp fa-light fa-location-dot"></i></span><span><?= nxr_h(nxr_t('offcanvas_address')) ?></span></a>
                        <div class="offcanvase__info--content--social">
                            <p class="title"><?= nxr_h(nxr_t('follow_us')) ?></p>
                            <div class="social__links">
                                <a href="javascript:void(0);"><i class="fa-brands fa-facebook"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-instagram"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-linkedin"></i></a>
                                <a href="javascript:void(0);"><i class="fa-brands fa-youtube"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mobile-menu-main">
            <nav class="mobile-menu">
                <ul class="mainmenu metismenu" id="mobile-menu-active">
                    <li>
                        <a class="mobile-menu-link" href="student-dashboard.php"><i class="fa-solid fa-house"></i> <span><?= nxr_h(nxr_t('nav_home')) ?></span></a>
                    </li>
                    <li>
                        <a class="mobile-menu-link" href="student-profile.php"><i class="fa-solid fa-user"></i> <span><?= nxr_h(nxr_t('nav_about')) ?></span></a>
                    </li>
                    <li>
                        <a class="mobile-menu-link" href="student-results.php"><i class="fa-solid fa-chart-column"></i> <span><?= nxr_h(nxr_t('nav_results')) ?></span></a>
                    </li>
                    <li>
                        <a class="mobile-menu-link" href="student-notice.php"><i class="fa-solid fa-circle-exclamation"></i> <span><?= nxr_h(nxr_t('nav_notice')) ?></span></a>
                    </li>
                    <li>
                        <a class="mobile-menu-link" href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> <span><?= nxr_h(nxr_t('nav_logout')) ?></span></a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>

    <div class="search-input-area">
      <div class="container">
        <div class="search-input-inner">
          <div class="input-div">
            <input autocomplete="off" class="search-input autocomplete ui-autocomplete-input" placeholder="<?= nxr_h(nxr_t('search_placeholder')) ?>" type="text"/>
            <button><i class="far fa-search"></i></button>
          </div>
        </div>
      </div>
      <div class="search-close-icon" id="close"><i class="far fa-times"></i></div>
    </div>

    <!-- rts backto top start -->
    <div class="progress-wrap">
      <svg class="progress-circle svg-content" height="100%" viewbox="-1 -1 102 102" width="100%">
        <path d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98" style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"></path>
      </svg>
    </div>

    <div class="" id="anywhere-home"></div>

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
    <script src="assets/js/global-search.js"></script>
    <script src="assets/js/main.js"></script>
<script>
  /* Language links reload the page with ?lang=xx; stop other click handlers from cancelling them. */
  document.addEventListener("click", function (e) {
    var a = e.target.closest ? e.target.closest(".nx-lang-link") : null;
    if (!a) return;
    e.preventDefault(); e.stopImmediatePropagation();
    window.location.href = a.getAttribute("href");
  }, true);
  (function () { var y = document.getElementById("year"); if (y) y.textContent = new Date().getFullYear(); })();
</script>
</body>
</html>