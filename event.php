<?php
include("admin/config.php");
include("includes/language.php");

/* Current language $_SESSION['lang']) */
$evLang = $_SESSION['lang'] ?? 'en';
if (!in_array($evLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) { $evLang = 'en'; }

/* DB handle (config.php) */
$evDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) { $evDb = $$__v; break; }
}

if (!function_exists('ev_fmt_date')) {
    function ev_digits($s, $lang) {
        return $lang === 'bn'
            ? strtr($s, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯'])
            : $s;
    }
    function ev_fmt_date($date, $lang) {
        $months = [
            'en' => ['January','February','March','April','May','June','July','August','September','October','November','December'],
            'bn' => ['জানুয়ারি','ফেব্রুয়ারি','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টেম্বর','অক্টোবর','নভেম্বর','ডিসেম্বর'],
            'fr' => ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'],
            'es' => ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'],
            'ru' => ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'],
        ];
        $t = strtotime($date);
        $d = date('j', $t); $y = date('Y', $t);
        $m = $months[$lang][(int)date('n', $t) - 1];
        switch ($lang) {
            case 'en': $s = "$m $d, $y"; break;
            case 'es': $s = "$d de $m de $y"; break;
            default:   $s = "$d $m $y";
        }
        return ev_digits($s, $lang);
    }
    function ev_fmt_time($time, $lang) {
        $t = strtotime($time);
        if ($lang === 'en') return date('g:i a', $t);
        if ($lang === 'bn') {
            return ev_digits(date('g:i', $t), 'bn') . ' ' . (date('a', $t) === 'am' ? 'পূর্বাহ্ণ' : 'অপরাহ্ণ');
        }
        return date('H:i', $t); 
    }
}

/* ---------- Breadcrumb texts + banner ---------- */
$evLabelDef = [
    'home'        => ['Home', 'হোম', 'Accueil', 'Inicio', 'Главная'],
    'list_events' => ['Events', 'ইভেন্ট', 'Événements', 'Eventos', 'События'],
    'list_title'  => ['University Event', 'বিশ্ববিদ্যালয় ইভেন্ট', 'Événements universitaires', 'Eventos universitarios', 'Университетские мероприятия'],
    'list_empty'  => ['No events available right now.', 'এখন কোনো ইভেন্ট নেই।', 'Aucun événement disponible pour le moment.', 'No hay eventos disponibles por ahora.', 'Сейчас нет доступных мероприятий.'],
];
$evLabelRows = [];
$evBanner = 'assets/images/banner/breadcrumb.jpg';
if ($evDb) {
    try {
        $evDb->set_charset('utf8mb4');
        if ($r = $evDb->query("SELECT * FROM web_event_labels")) { while ($x = $r->fetch_assoc()) { $evLabelRows[$x['label_key']] = $x; } }
        if ($r = $evDb->query("SELECT image FROM web_event_banners WHERE page_key = 'list' LIMIT 1")) {
            $x = $r->fetch_assoc();
            if ($x && $x['image'] !== '' && strpos($x['image'], '..') === false && is_file(__DIR__ . '/' . $x['image'])) { $evBanner = $x['image']; }
        }
    } catch (Throwable $e) { }
}
if (!function_exists('ev_lab')) {
    function ev_lab($key) {               
        global $evLabelRows, $evLabelDef, $evLang;
        $idx = ['en' => 0, 'bn' => 1, 'fr' => 2, 'es' => 3, 'ru' => 4];
        $row = $evLabelRows[$key] ?? null;
        if ($row) {
            $v = trim((string)($row['label_' . $evLang] ?? ''));
            if ($v === '') $v = trim((string)($row['label_en'] ?? ''));
            if ($v !== '') return $v;
        }
        $d = $evLabelDef[$key] ?? null;
        return $d ? ($d[$idx[$evLang]] ?? $d[0]) : $key;
    }
}

$evRows = [];
if ($evDb) {
    $evDb->set_charset('utf8mb4');
    require_once __DIR__ . '/admin/event-archive-lib.php';
    ev_archive_past_upcoming($evDb);   // past upcoming events move into this list
    // $evLang whitelist kora, tai column name safe. Khali thakle English fallback.
    $sql = "SELECT id, image, event_date, event_time,
                   COALESCE(NULLIF(title_{$evLang}, ''), title_en)       AS title,
                   COALESCE(NULLIF(location_{$evLang}, ''), location_en) AS location
            FROM web_events
            WHERE status = 1
            ORDER BY sort_order ASC, id ASC";
    $evRes = $evDb->query($sql);
    while ($r = $evRes->fetch_assoc()) { $evRows[] = $r; }
}

/* short month for the date */
$evMons = [
    'en' => ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
    'bn' => ['জানু','ফেব্রু','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টে','অক্টো','নভে','ডিসে'],
    'fr' => ['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'],
    'es' => ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'],
    'ru' => ['янв','фев','мар','апр','май','июн','июл','авг','сен','окт','ноя','дек'],
][$evLang];
$evViewTxt = ['en' => 'View details', 'bn' => 'বিস্তারিত দেখুন', 'fr' => 'Voir les détails', 'es' => 'Ver detalles', 'ru' => 'Подробнее'][$evLang];
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <!-- Meta -->
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Nexora University | <?= htmlspecialchars(ev_lab('list_events'), ENT_QUOTES, 'UTF-8'); ?></title>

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

        /* ==========================
           EVENT LIST - POSTER CARDS
        ========================== */
        :root {
          --evc-red: #b5002d;
          --evc-dark: #14161c;
        }

        .evc-wrap {
          padding: 90px 0 110px;
          background: linear-gradient(180deg, #fff 0%, #fbf6f7 100%);
        }

        .evc-grid {
          display: grid;
          grid-template-columns: repeat(3, 1fr);
          gap: 40px 30px;
        }

        .evc-card {
          position: relative;
          display: flex;
          flex-direction: column;
          border-radius: 22px;
          background: #fff;
          box-shadow: 0 12px 34px rgba(20, 22, 28, .10);
          transition: transform .35s ease, box-shadow .35s ease;
        }

        .evc-card:hover {
          transform: translateY(-8px);
          box-shadow: 0 26px 50px rgba(181, 0, 45, .20);
        }

        .evc-img {
          display: block;
          position: relative;
          aspect-ratio: 3 / 2;
          border-radius: 22px 22px 0 0;
          overflow: hidden;
          background: #1a0c12;
        }

        .evc-img img {
          width: 100%;
          height: 100%;
          object-fit: cover;
          display: block;
          transition: transform .6s ease;
        }

        .evc-card:hover .evc-img img {
          transform: scale(1.06);
        }

        .evc-stamp {
          position: absolute;
          z-index: 2;
          left: 22px;
          top: 0;
          transform: translateY(-50%);
          width: 64px;
          padding: 9px 0 8px;
          border-radius: 16px;
          background: var(--evc-red);
          color: #fff;
          text-align: center;
          line-height: 1;
          box-shadow: 0 10px 22px rgba(181, 0, 45, .35);
        }

        .evc-stamp b {
          display: block;
          font-size: 25px;
        }

        .evc-stamp small {
          display: block;
          margin-top: 4px;
          font-size: 11px;
          font-weight: 700;
          text-transform: uppercase;
          opacity: .92;
        }

        .evc-year {
          position: absolute;
          z-index: 2;
          right: 20px;
          top: 0;
          transform: translateY(-50%);
          padding: 7px 15px;
          border-radius: 999px;
          background: #fff;
          color: var(--evc-red);
          border: 1px solid rgba(181, 0, 45, .25);
          font-size: 13px;
          font-weight: 700;
          box-shadow: 0 8px 18px rgba(20, 22, 28, .12);
        }

        .evc-body {
          flex: 1;
          display: flex;
          flex-direction: column;
          padding: 46px 24px 24px;
        }

        .evc-title {
          margin: 0 0 16px;
          font-size: 20px;
          line-height: 1.4;
          min-height: 84px;
        }

        .evc-title a {
          color: var(--evc-dark);
          display: -webkit-box;
          -webkit-line-clamp: 3;
          -webkit-box-orient: vertical;
          overflow: hidden;
          transition: color .25s;
        }

        .evc-title a:hover {
          color: var(--evc-red);
        }

        .evc-meta {
          display: flex;
          flex-wrap: wrap;
          gap: 8px;
          margin-bottom: 20px;
        }

        .evc-meta span {
          display: inline-flex;
          align-items: center;
          gap: 7px;
          padding: 7px 13px;
          border-radius: 999px;
          background: #f6eef0;
          color: #444;
          font-size: 13px;
        }

        .evc-meta i {
          color: var(--evc-red);
        }

        .evc-more {
          margin-top: auto;
          display: inline-flex;
          align-items: center;
          gap: 8px;
          font-weight: 600;
          color: var(--evc-red);
        }

        .evc-more i {
          transition: transform .25s;
        }

        .evc-more:hover i {
          transform: translateX(5px);
        }

        .evc-empty {
          text-align: center;
          padding: 60px 0;
        }

        @media (max-width: 991px) {
          .evc-grid {
            grid-template-columns: repeat(2, 1fr);
          }
        }

        @media (max-width: 600px) {
          .evc-grid {
            grid-template-columns: 1fr;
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
    <section class="rts-breadcrumb breadcrumb-height breadcumb-bg" style="background-image: url(<?= htmlspecialchars($evBanner, ENT_QUOTES, 'UTF-8'); ?>);">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="breadcrumb-content">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php"><?= htmlspecialchars(ev_lab('home'), ENT_QUOTES, 'UTF-8'); ?></a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars(ev_lab('list_events'), ENT_QUOTES, 'UTF-8'); ?></li>
                        </ul>
                        <h2 class="section-title"><?= htmlspecialchars(ev_lab('list_title'), ENT_QUOTES, 'UTF-8'); ?></h2>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- =========================
        BREADCRUMB AREA END
    ========================== -->

    <!-- =========================
        EVENT LIST START
    ========================== -->
    <div class="evc-wrap">
        <div class="container">
            <?php if (!$evRows): ?>
                <div class="evc-empty"><p><?= htmlspecialchars(ev_lab('list_empty'), ENT_QUOTES, 'UTF-8'); ?></p></div>
            <?php else: ?>
            <div class="evc-grid">
                <?php foreach ($evRows as $ev):
                    $evTs = strtotime($ev['event_date']);
                    $evHref = 'event-details.php?id=' . (int)$ev['id'];
                ?>
                <!-- Event Item <?= (int)$ev['id']; ?> -->
                <article class="evc-card">
                    <a class="evc-img" href="<?= $evHref; ?>">
                        <img src="<?= htmlspecialchars($ev['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" />
                    </a>
                    <div class="evc-stamp"><b><?= ev_digits(date('d', $evTs), $evLang); ?></b><small><?= htmlspecialchars($evMons[(int)date('n', $evTs) - 1], ENT_QUOTES, 'UTF-8'); ?></small></div>
                    <span class="evc-year"><?= ev_digits(date('Y', $evTs), $evLang); ?></span>
                    <div class="evc-body">
                        <h5 class="evc-title"><a href="<?= $evHref; ?>"><?= htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?></a></h5>
                        <div class="evc-meta">
                            <span><i class="fa-sharp fa-thin fa-clock"></i><?= htmlspecialchars(ev_fmt_time($ev['event_time'], $evLang), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span><i class="fa-sharp fa-thin fa-location-dot"></i><?= htmlspecialchars($ev['location'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <a class="evc-more" href="<?= $evHref; ?>"><?= htmlspecialchars($evViewTxt, ENT_QUOTES, 'UTF-8'); ?> <i class="fa-regular fa-arrow-right"></i></a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <!-- =========================
        EVENT LIST END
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

    <div id="anywhere-home" class=""></div>

    <!-- SCRIPTS -->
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