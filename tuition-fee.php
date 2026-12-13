<?php
include("admin/config.php");
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

$tfeeLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($tfeeLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $tfeeLang = 'en';
}

if (!function_exists('tfee_e')) {
    function tfee_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tfee_rows')) {
    function tfee_rows($conn, $sql)
    {
        $rows = [];
        try {
            $res = mysqli_query($conn, $sql);
            if ($res) {
                while ($row = mysqli_fetch_assoc($res)) $rows[] = $row;
            }
        } catch (Throwable $e) {
            $rows = [];
        }
        return $rows;
    }
}

if (!function_exists('tfee_t')) {
    function tfee_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        if ($v === '') $v = trim((string)($row[$base . '_en'] ?? ''));
        return $v;
    }
}

if (!function_exists('tfee_money')) {
    function tfee_money($v, $cur)
    {
        if ($v === null || $v === '') return '';
        return $cur . number_format((float)$v, 2);
    }
}

/* Sum one amount column; null when no row has a number. */
if (!function_exists('tfee_sum')) {
    function tfee_sum(array $rows, $col)
    {
        $sum = null;
        foreach ($rows as $r) {
            if ($r[$col] === null || $r[$col] === '') continue;
            $sum = ($sum ?? 0) + (float)$r[$col];
        }
        return $sum;
    }
}

/* ---------- Section text ---------- */
$tfeeSetRows = tfee_rows($conn, "SELECT * FROM tuition_page_settings WHERE id = 1 LIMIT 1");
$tfeeSet = $tfeeSetRows ? $tfeeSetRows[0] : [];
$tfeeCur = trim((string)($tfeeSet['currency_symbol'] ?? '$'));
if ($tfeeCur === '') $tfeeCur = '$';

$tfeeText = [];
foreach (['flat_title', 'flat_term', 'flat_col_charge', 'flat_col_in', 'flat_col_out', 'flat_total_label', 'flat_other_label',
          'credit_title', 'credit_col_in', 'credit_col_out', 'credit_total_label'] as $tfeeField) {
    $tfeeText[$tfeeField] = tfee_t($tfeeSet, $tfeeField, $tfeeLang);
}

/* ---------- Intro blocks ---------- */
$tfeeIntro = [];
foreach (tfee_rows($conn, "SELECT * FROM tuition_intro_blocks WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $tfeeRow) {
    $tfeeTitle = tfee_t($tfeeRow, 'title', $tfeeLang);
    $tfeeDesc = tfee_t($tfeeRow, 'description', $tfeeLang);
    if ($tfeeTitle === '' && $tfeeDesc === '') continue;
    $tfeeIntro[] = ['title' => $tfeeTitle, 'description' => $tfeeDesc];
}

/* ---------- Fee tables ---------- */
$tfeeTables = ['flat' => [], 'credit' => []];
$tfeeById = [];
foreach (tfee_rows($conn, "SELECT * FROM tuition_tables WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $tfeeRow) {
    if (!isset($tfeeTables[$tfeeRow['type']])) continue;
    $tfeeById[(int)$tfeeRow['id']] = $tfeeRow + ['groups' => [], 'charges' => [], 'other' => []];
}
if ($tfeeById) {
    $tfeeIds = implode(',', array_keys($tfeeById));
    $tfeeGroups = [];
    foreach (tfee_rows($conn, "SELECT * FROM tuition_groups WHERE status = 'Active' AND table_id IN ($tfeeIds) ORDER BY sort_order ASC, id ASC") as $tfeeRow) {
        $tfeeGroups[(int)$tfeeRow['id']] = $tfeeRow + ['rows' => []];
    }
    foreach (tfee_rows($conn, "SELECT * FROM tuition_rows WHERE table_id IN ($tfeeIds) ORDER BY sort_order ASC, id ASC") as $tfeeRow) {
        $tfeeTid = (int)$tfeeRow['table_id'];
        $tfeeGid = (int)($tfeeRow['group_id'] ?? 0);
        if ($tfeeRow['row_type'] === 'other') {
            $tfeeById[$tfeeTid]['other'][] = $tfeeRow;
        } elseif ($tfeeGid) {
            if (isset($tfeeGroups[$tfeeGid])) $tfeeGroups[$tfeeGid]['rows'][] = $tfeeRow;   // rows of an inactive group are skipped
        } else {
            $tfeeById[$tfeeTid]['charges'][] = $tfeeRow;
        }
    }
    foreach ($tfeeGroups as $tfeeGroup) {
        if ($tfeeGroup['rows'] && isset($tfeeById[(int)$tfeeGroup['table_id']])) {
            $tfeeById[(int)$tfeeGroup['table_id']]['groups'][] = $tfeeGroup;
        }
    }
    foreach ($tfeeById as $tfeeTable) {
        $tfeeHasRows = $tfeeTable['type'] === 'flat' ? ($tfeeTable['groups'] || $tfeeTable['other']) : ($tfeeTable['charges'] || $tfeeTable['other']);
        if ($tfeeHasRows) $tfeeTables[$tfeeTable['type']][] = $tfeeTable;
    }
}

$tfeeShowFlat = ($tfeeSet['flat_status'] ?? 'Active') === 'Active' && $tfeeTables['flat'];
$tfeeShowCredit = ($tfeeSet['credit_status'] ?? 'Active') === 'Active' && $tfeeTables['credit'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Tution Fee Information</title>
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
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'tuition-fee'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- TUITION FEE CONTENT -->
    <?php if ($tfeeIntro): ?>
    <div class="page-content-top pt--120 pt__md--80">
        <div class="container">
            <div class="row">
                <?php foreach ($tfeeIntro as $tfeeBlock): ?>
                <?php if ($tfeeBlock['title'] !== ''): ?>
                <h3 class="rts-section-title"><?= tfee_e($tfeeBlock['title']) ?></h3>
                <?php endif; ?>
                <?php if ($tfeeBlock['description'] !== ''): ?>
                <p class="desc">
                    <?= nl2br(tfee_e($tfeeBlock['description']), false) ?>
                </p>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- SEMESTER FEE CHART -->
    <?php if ($tfeeShowFlat || $tfeeShowCredit): ?>
    <div class="semister-fee pb--120 pb__md--80<?= $tfeeIntro ? '' : ' pt--120 pt__md--80' ?>">
        <div class="container">
            <div class="row">

                <?php if ($tfeeShowFlat): ?>
                <!-- FLAT RATE -->
                <div class="semister-fee__content">
                    <h5 class="rts-section-title"><?= tfee_e($tfeeText['flat_title']) ?></h5>
                    <?php if ($tfeeText['flat_term'] !== ''): ?>
                    <p class="rt-regular"><?= tfee_e($tfeeText['flat_term']) ?></p>
                    <?php endif; ?>

                    <div class="rts-fee-chart">
                        <div class="rts-fee-chart__tab">
                            <nav>
                                <div class="nav nav-tabs" id="nav-tab" role="tablist">
                                    <?php foreach ($tfeeTables['flat'] as $tfeeI => $tfeeTable): $tfeePane = 'tuition-flat-' . (int)$tfeeTable['id']; ?>
                                    <button class="nav-link<?= $tfeeI === 0 ? ' active' : '' ?>"
                                        id="<?= $tfeePane ?>-tab"
                                        data-bs-toggle="tab"
                                        data-bs-target="#<?= $tfeePane ?>"
                                        type="button"
                                        role="tab"
                                        aria-controls="<?= $tfeePane ?>"
                                        aria-selected="<?= $tfeeI === 0 ? 'true' : 'false' ?>">
                                        <?= tfee_e(tfee_t($tfeeTable, 'tab_label', $tfeeLang)) ?>
                                    </button>
                                    <?php endforeach; ?>
                                </div>
                            </nav>
                        </div>

                        <div class="rts-fee-chart__content" id="nav-tabContent">
                            <?php foreach ($tfeeTables['flat'] as $tfeeI => $tfeeTable): $tfeePane = 'tuition-flat-' . (int)$tfeeTable['id']; ?>
                            <div class="tab-pane fade<?= $tfeeI === 0 ? ' show active' : '' ?>"
                                id="<?= $tfeePane ?>"
                                role="tabpanel"
                                aria-labelledby="<?= $tfeePane ?>-tab">

                                <table class="table">
                                    <thead class="table-theme">
                                        <tr>
                                            <th><?= tfee_e(tfee_t($tfeeTable, 'col_first', $tfeeLang)) ?></th>
                                            <th><?= tfee_e($tfeeText['flat_col_charge']) ?></th>
                                            <th><?= tfee_e($tfeeText['flat_col_in']) ?></th>
                                            <th><?= tfee_e($tfeeText['flat_col_out']) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $tfeeLastGroup = count($tfeeTable['groups']) - 1; ?>
                                        <?php foreach ($tfeeTable['groups'] as $tfeeG => $tfeeGroup): ?>
                                        <?php foreach ($tfeeGroup['rows'] as $tfeeR => $tfeeRow): ?>
                                        <tr>
                                            <?php if ($tfeeR === 0): ?>
                                            <td rowspan="<?= count($tfeeGroup['rows']) ?>"><?= tfee_e(tfee_t($tfeeGroup, 'name', $tfeeLang)) ?></td>
                                            <?php endif; ?>
                                            <td><?= tfee_e(tfee_t($tfeeRow, 'label', $tfeeLang)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['in_state'], $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['out_state'], $tfeeCur)) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <tr class="table-theme<?= $tfeeG === $tfeeLastGroup ? ' border-none' : '' ?>">
                                            <td><?= tfee_e($tfeeText['flat_total_label']) ?></td>
                                            <td></td>
                                            <td><?= tfee_e(tfee_money(tfee_sum($tfeeGroup['rows'], 'in_state'), $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money(tfee_sum($tfeeGroup['rows'], 'out_state'), $tfeeCur)) ?></td>
                                        </tr>

                                        <?php endforeach; ?>
                                        <?php foreach ($tfeeTable['other'] as $tfeeR => $tfeeRow): ?>
                                        <tr class="table-theme-theme">
                                            <?php if ($tfeeR === 0): ?>
                                            <td rowspan="<?= count($tfeeTable['other']) ?>"><?= tfee_e($tfeeText['flat_other_label']) ?></td>
                                            <?php endif; ?>
                                            <td><?= tfee_e(tfee_t($tfeeRow, 'label', $tfeeLang)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['in_state'], $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['out_state'], $tfeeCur)) ?></td>
                                        </tr>
                                        <?php endforeach; ?>

                                    </tbody>
                                </table>
                            </div>
                            <?php endforeach; ?>

                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($tfeeShowCredit): ?>
                <!-- PER CREDIT RATE -->
                <div class="semister-fee__content<?= $tfeeShowFlat ? ' mt--80' : '' ?> v_2">
                    <h5 class="rts-section-title"><?= tfee_e($tfeeText['credit_title']) ?></h5>

                    <div class="rts-fee-chart">
                        <div class="rts-fee-chart__tab">
                            <nav>
                                <div class="nav nav-tabs" id="nav-tab2" role="tablist">
                                    <?php foreach ($tfeeTables['credit'] as $tfeeI => $tfeeTable): $tfeePane = 'tuition-credit-' . (int)$tfeeTable['id']; ?>
                                    <button class="nav-link<?= $tfeeI === 0 ? ' active' : '' ?>"
                                        id="<?= $tfeePane ?>-tab"
                                        data-bs-toggle="tab"
                                        data-bs-target="#<?= $tfeePane ?>"
                                        type="button"
                                        role="tab"
                                        aria-controls="<?= $tfeePane ?>"
                                        aria-selected="<?= $tfeeI === 0 ? 'true' : 'false' ?>">
                                        <?= tfee_e(tfee_t($tfeeTable, 'tab_label', $tfeeLang)) ?>
                                    </button>
                                    <?php endforeach; ?>
                                </div>
                            </nav>
                        </div>

                        <div class="rts-fee-chart__content" id="nav-tabContent2">
                            <?php foreach ($tfeeTables['credit'] as $tfeeI => $tfeeTable): $tfeePane = 'tuition-credit-' . (int)$tfeeTable['id']; ?>
                            <div class="tab-pane fade<?= $tfeeI === 0 ? ' show active' : '' ?>"
                                id="<?= $tfeePane ?>"
                                role="tabpanel"
                                aria-labelledby="<?= $tfeePane ?>-tab">

                                <table class="table">
                                    <thead class="table-theme">
                                        <tr>
                                            <td><?= tfee_e(tfee_t($tfeeTable, 'col_first', $tfeeLang)) ?></td>
                                            <td><?= tfee_e($tfeeText['credit_col_in']) ?></td>
                                            <td><?= tfee_e($tfeeText['credit_col_out']) ?></td>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tfeeTable['charges'] as $tfeeRow): ?>
                                        <tr>
                                            <td><?= tfee_e(tfee_t($tfeeRow, 'label', $tfeeLang)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['in_state'], $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['out_state'], $tfeeCur)) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if ($tfeeTable['charges']): ?>
                                        <tr class="table-theme">
                                            <td><?= tfee_e($tfeeText['credit_total_label']) ?></td>
                                            <td><?= tfee_e(tfee_money(tfee_sum($tfeeTable['charges'], 'in_state'), $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money(tfee_sum($tfeeTable['charges'], 'out_state'), $tfeeCur)) ?></td>
                                        </tr>
                                        <?php endif; ?>
                                        <?php foreach ($tfeeTable['other'] as $tfeeRow): ?>
                                        <tr class="table-theme-theme">
                                            <td><?= tfee_e(tfee_t($tfeeRow, 'label', $tfeeLang)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['in_state'], $tfeeCur)) ?></td>
                                            <td><?= tfee_e(tfee_money($tfeeRow['out_state'], $tfeeCur)) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endforeach; ?>

                        </div>
                    </div>
                </div>
                <!-- PER CREDIT RATE END -->
                <?php endif; ?>

            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- TUITION FEE END -->

    <!-- Others Footer Part -->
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