<?php
include("admin/config.php");
include("includes/language.php");

mysqli_set_charset($conn, "utf8mb4");

$schLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($schLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $schLang = 'en';
}

if (!function_exists('sch_e')) {
    function sch_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Multi-line text: escape it and keep the line breaks */
if (!function_exists('sch_text')) {
    function sch_text($v)
    {
        return nl2br(sch_e(trim((string)$v)), false);
    }
}

/* Run a SELECT and return all rows; */
if (!function_exists('sch_rows')) {
    function sch_rows($conn, $sql)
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

/* Text of falling back to English */
if (!function_exists('sch_t')) {
    function sch_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        if ($v === '') $v = trim((string)($row[$base . '_en'] ?? ''));
        if ($v === '') $v = trim((string)($row[$base] ?? ''));
        return $v;
    }
}

/* ---------- Fixed labels / form text (English defaults, then the database) ---------- */
$schLabels = [
    'amount_label' => 'Amount:',
    'eligibility_label' => 'Eligibility:',
    'application_label' => 'Application Process:',
    'ph_first_name' => 'First name',
    'ph_last_name' => 'Last name',
    'ph_email' => 'Email Address',
    'ph_phone' => 'Phone Number',
    'ph_dob' => 'dd/mm/yy',
    'ph_gender' => 'Gender',
    'opt_male' => 'Male',
    'opt_female' => 'Female',
    'ph_country' => 'Country',
    'ph_citizenship' => 'Citizenship',
    'ph_college' => 'Current College',
    'ph_gpa' => 'Current GPA',
    'btn_submit' => 'Submit Now',
    'apply_band_title' => 'Ready to apply?',
    'apply_band_text' => 'Apply online in the Scholarship Portal. Fill in your details and your financial statement, verify your email with a code, and follow the status with your reference number.',
    'btn_portal' => 'Go to Scholarship Portal',
    'card_apply' => 'Apply for this scholarship',
    'who_title' => 'Who can apply?',
    'who_students' => 'Nexora University students',
    'who_students_text' => 'No account needed. Logged-in students get their details filled in.',
    'who_intl' => 'International students',
    'who_intl_text' => 'No account needed. Verify your email with a one-time code.',
    'how_title' => 'How it works',
    'how_1' => 'Fill the form and financial statement',
    'how_2' => 'Verify your email with a code',
    'how_3' => 'Track your status with your reference number',
    'msg_success' => 'Thank you! Your scholarship application has been submitted. We will contact you soon.',
    'err_first_name' => 'Please enter your first name.',
    'err_last_name' => 'Please enter your last name.',
    'err_email' => 'Please enter a valid email address.',
    'err_phone' => 'Please enter your phone number.',
    'err_dob' => 'Please enter your date of birth.',
    'err_too_long' => 'Some fields are too long. Please shorten them and try again.',
    'err_failed' => 'Sorry, your application could not be submitted right now. Please try again later.',
];

/* Built-in translations for the apply parts */
$schBuiltin = [
    'bn' => [
        'apply_band_title' => 'আবেদন করতে প্রস্তুত?',
        'apply_band_text' => 'বৃত্তি পোর্টালে অনলাইনে আবেদন করুন। আপনার তথ্য ও আর্থিক বিবরণী পূরণ করুন, কোড দিয়ে ইমেইল যাচাই করুন এবং রেফারেন্স নম্বর দিয়ে স্ট্যাটাস দেখুন।',
        'btn_portal' => 'বৃত্তি পোর্টালে যান',
        'card_apply' => 'এই বৃত্তির জন্য আবেদন করুন',
        'who_title' => 'কারা আবেদন করতে পারবে?',
        'who_students' => 'নেক্সোরা ইউনিভার্সিটির শিক্ষার্থী',
        'who_students_text' => 'কোনো অ্যাকাউন্ট লাগবে না। লগইন করা শিক্ষার্থীদের তথ্য নিজে থেকেই পূরণ হয়ে যাবে।',
        'who_intl' => 'ইন্টারন্যাশনাল শিক্ষার্থী',
        'who_intl_text' => 'কোনো অ্যাকাউন্ট লাগবে না। একটি ওয়ান-টাইম কোড দিয়ে ইমেইল যাচাই করুন।',
        'how_title' => 'কীভাবে কাজ করে',
        'how_1' => 'ফর্ম ও আর্থিক বিবরণী পূরণ করুন',
        'how_2' => 'কোড দিয়ে ইমেইল যাচাই করুন',
        'how_3' => 'রেফারেন্স নম্বর দিয়ে স্ট্যাটাস দেখুন',
    ],
    'fr' => [
        'apply_band_title' => 'Prêt à postuler ?',
        'apply_band_text' => 'Postulez en ligne sur le Portail des bourses. Remplissez vos informations et votre situation financière, vérifiez votre e-mail avec un code et suivez l\'état avec votre numéro de référence.',
        'btn_portal' => 'Accéder au portail des bourses',
        'card_apply' => 'Postuler à cette bourse',
        'who_title' => 'Qui peut postuler ?',
        'who_students' => 'Étudiants de l\'Université Nexora',
        'who_students_text' => 'Aucun compte nécessaire. Les étudiants connectés voient leurs informations déjà remplies.',
        'who_intl' => 'Étudiants internationaux',
        'who_intl_text' => 'Aucun compte nécessaire. Vérifiez votre e-mail avec un code à usage unique.',
        'how_title' => 'Comment ça marche',
        'how_1' => 'Remplir le formulaire et la situation financière',
        'how_2' => 'Vérifier votre e-mail avec un code',
        'how_3' => 'Suivre l\'état avec votre numéro de référence',
    ],
    'es' => [
        'apply_band_title' => '¿Listo para solicitar?',
        'apply_band_text' => 'Solicita en línea en el Portal de becas. Completa tus datos y tu declaración financiera, verifica tu correo con un código y sigue el estado con tu número de referencia.',
        'btn_portal' => 'Ir al Portal de becas',
        'card_apply' => 'Solicitar esta beca',
        'who_title' => '¿Quién puede solicitar?',
        'who_students' => 'Estudiantes de la Universidad Nexora',
        'who_students_text' => 'No necesitas cuenta. Si has iniciado sesión como estudiante, tus datos se completan solos.',
        'who_intl' => 'Estudiantes internacionales',
        'who_intl_text' => 'No necesitas cuenta. Verifica tu correo con un código de un solo uso.',
        'how_title' => 'Cómo funciona',
        'how_1' => 'Completar el formulario y la declaración financiera',
        'how_2' => 'Verificar tu correo con un código',
        'how_3' => 'Seguir el estado con tu número de referencia',
    ],
    'ru' => [
        'apply_band_title' => 'Готовы подать заявку?',
        'apply_band_text' => 'Подайте заявку онлайн на портале стипендий. Заполните свои данные и финансовые сведения, подтвердите e-mail кодом и следите за статусом по номеру заявки.',
        'btn_portal' => 'Перейти на портал стипендий',
        'card_apply' => 'Подать заявку на эту стипендию',
        'who_title' => 'Кто может подать заявку?',
        'who_students' => 'Студенты Университета Nexora',
        'who_students_text' => 'Учётная запись не нужна. У студентов, вошедших в систему, данные заполняются автоматически.',
        'who_intl' => 'Иностранные студенты',
        'who_intl_text' => 'Учётная запись не нужна. Подтвердите e-mail одноразовым кодом.',
        'how_title' => 'Как это работает',
        'how_1' => 'Заполнить форму и финансовые сведения',
        'how_2' => 'Подтвердить e-mail кодом',
        'how_3' => 'Следить за статусом по номеру заявки',
    ],
];
if (isset($schBuiltin[$schLang])) {
    foreach ($schBuiltin[$schLang] as $schK => $schV) $schLabels[$schK] = $schV;
}
foreach (sch_rows($conn, "SELECT * FROM scholarship_page_labels") as $schRow) {
    if (!isset($schLabels[$schRow['label_key']])) continue;
    $schValue = sch_t($schRow, 'value', $schLang);
    if ($schValue !== '') $schLabels[$schRow['label_key']] = $schValue;
}

/* ---------- Page settings: intro block + section titles (row id = 1) ---------- */
$schSettingsRows = sch_rows($conn, "SELECT * FROM scholarship_page_settings WHERE id = 1 LIMIT 1");
$schSettingsRow = $schSettingsRows ? $schSettingsRows[0] : [];

$schIntroImage = trim((string)($schSettingsRow['intro_image'] ?? ''));
if ($schIntroImage === '') $schIntroImage = 'assets/images/course/scholarship-big.jpg';

$schText = [];
foreach (['intro_title', 'intro_description', 'merit_title', 'specialized_title', 'requirements_title',
          'requirements_description', 'faq_title', 'form_title'] as $schField) {
    $schText[$schField] = sch_t($schSettingsRow, $schField, $schLang);
}
if ($schText['form_title'] === '') $schText['form_title'] = 'Scholarship Application Form';

/* ---------- Scholarship cards (active only), grouped by section ---------- */
$schSectionTitles = [
    'merit'       => $schText['merit_title'],
    'specialized' => $schText['specialized_title']
];
$schCards = ['merit' => [], 'specialized' => []];
$schBgAllowed = ['rt-theme-bg', 'rt-primary-bg'];

foreach (sch_rows($conn, "SELECT * FROM scholarship_cards WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $schRow) {
    if (!isset($schCards[$schRow['section']])) continue;
    $schCards[$schRow['section']][] = [
        'id'          => (int)$schRow['id'],
        'title'       => sch_t($schRow, 'title', $schLang),
        'amount'      => sch_t($schRow, 'amount', $schLang),
        'eligibility' => sch_t($schRow, 'eligibility', $schLang),
        'application' => sch_t($schRow, 'application', $schLang),
        'bg_class'    => in_array($schRow['bg_class'], $schBgAllowed, true) ? $schRow['bg_class'] : 'rt-theme-bg',
    ];
}

/* ---------- Scholarship requirements ---------- */
$schReqItems = [];
foreach (sch_rows($conn, "SELECT * FROM scholarship_requirement_items ORDER BY sort_order ASC, id ASC") as $schRow) {
    $schItem = sch_t($schRow, 'item_text', $schLang);
    if ($schItem !== '') $schReqItems[] = $schItem;
}
$schShowRequirements = ($schSettingsRow['requirements_status'] ?? 'Inactive') === 'Active'
    && ($schText['requirements_title'] !== '' || $schReqItems);

/* ---------- FAQ (active only) ---------- */
$schFaqs = [];
foreach (sch_rows($conn, "SELECT * FROM scholarship_faqs WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $schRow) {
    $schFaqs[] = [
        'id'       => (int)$schRow['id'],
        'question' => sch_t($schRow, 'question', $schLang),
        'answer'   => sch_t($schRow, 'answer', $schLang),
    ];
}

/* ---------- Scholarship portal ---------- */
$schPortalUrl = 'scholarship-portal.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Scholarship Information</title>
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

        /* =========================
           SCHOLARSHIP APPLY PARTS
        ========================== */
        .sch-band { display:flex; align-items:center; justify-content:space-between; gap:24px; flex-wrap:wrap;
                    background:#8b1538; color:#fff; padding:28px 32px; margin:40px 0 10px; }
        .sch-band h4 { color:#fff; margin:0 0 6px; }
        .sch-band p { color:rgba(255,255,255,.85); margin:0; max-width:520px; }
        .sch-band__btn { display:inline-flex; align-items:center; gap:10px; background:#fff; color:#8b1538 !important;
                         padding:14px 22px; font-weight:600; text-decoration:none !important; white-space:nowrap; transition:.2s; }
        .sch-band__btn:hover { background:#1a1a1a; color:#fff !important; }
        .sch-card-apply { display:inline-flex; align-items:center; gap:8px; margin-top:18px; font-weight:600;
                  text-decoration:underline !important; text-underline-offset:4px; }
        .rt-theme-bg .sch-card-apply   { color:#000 !important; }
        .rt-primary-bg .sch-card-apply { color:#fff !important; }
        .sch-card-apply:hover { opacity:.8; }
        .sch-who { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin:20px 0 34px; }
        .sch-who__box { border:1px solid #8b1538; padding:24px; }
        .sch-who__box i { font-size:26px; color:#8b1538; display:block; margin-bottom:12px; }
        .sch-who__box b { display:block; font-size:18px; margin-bottom:4px; }
        .sch-who__box span { color:#6b7280; }
        .sch-how-title { margin:0 0 16px; }
        .sch-how { list-style:none; padding:0; margin:0 0 30px; display:grid; grid-template-columns:repeat(3,1fr); gap:20px; }
        .sch-how li { display:flex; align-items:center; gap:12px; background:#f6f6f6; padding:16px 18px; }
        .sch-how li span { flex:0 0 34px; height:34px; border-radius:50%; background:#8b1538; color:#fff; display:grid; place-items:center; font-weight:700; }
        @media (max-width:767px) { .sch-who, .sch-how { grid-template-columns:1fr; } .sch-band { padding:24px 20px; } }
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
    <?php bb_render($conn, 'scholarship'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- Scholarship content -->
    <div class="rts-scholarship rts-section-padding">
        <div class="container">
            <div class="rts-scholarship-description">
                <div class="row sticky-coloum-wrap justify-content-md-center justify-content-start">
                    <div class="col-lg-8 col-md-11">
                        <div class="program-description-area">
                            <div class="program-big-thumb">
                                <img src="<?= sch_e($schIntroImage) ?>" alt="<?= sch_e($schText['intro_title'] !== '' ? $schText['intro_title'] : 'program') ?>">
                            </div>

                            <?php if ($schText['intro_title'] !== '' || $schText['intro_description'] !== ''): ?>
                            <div class="program-about">
                                <h4 class="title">
                                    <?= sch_e($schText['intro_title']) ?>
                                </h4>
                                <p>
                                    <?= sch_text($schText['intro_description']) ?>
                                </p>
                            </div>
                            <?php endif; ?>

                            <!-- Apply band -->
                            <div class="sch-band">
                                <div>
                                    <h4><?= sch_e($schLabels['apply_band_title']) ?></h4>
                                    <p><?= sch_e($schLabels['apply_band_text']) ?></p>
                                </div>
                                <a class="sch-band__btn" href="<?= sch_e($schPortalUrl) ?>"><?= sch_e($schLabels['btn_portal']) ?> <i class="fa-solid fa-arrow-right"></i></a>
                            </div>

                            <!-- Merit-Based + Specialized scholarships (a section is hidden when it has no active card) -->
                            <?php $schFirstSection = true; ?>
                            <?php foreach ($schCards as $schSection => $schSectionCards): ?>
                                <?php if (!$schSectionCards) continue; ?>
                            <div class="repeating-content<?= $schFirstSection ? '' : ' mt--50' ?>">
                                <?php if ($schSectionTitles[$schSection] !== ''): ?>
                                <h5 class="title"><?= sch_e($schSectionTitles[$schSection]) ?></h5>
                                <?php endif; ?>
                                <div class="row g-5">
                                    <?php foreach ($schSectionCards as $schCard): ?>
                                    <div class="col-lg-6">
                                        <div class="single-information-box <?= sch_e($schCard['bg_class']) ?>">
                                            <div class="single-info">
                                                <h4 class="title"><?= sch_e($schCard['title']) ?></h4>
                                                <p class="amount">
                                                    <u><?= sch_e($schLabels['amount_label']) ?></u><?= sch_e($schCard['amount']) ?>
                                                </p>
                                                <u class="eligibility"><?= sch_e($schLabels['eligibility_label']) ?></u>
                                                <p>
                                                    <?= sch_text($schCard['eligibility']) ?>
                                                </p>
                                                <u class="application"><?= sch_e($schLabels['application_label']) ?></u>
                                                <p>
                                                    <?= sch_text($schCard['application']) ?>
                                                </p>
                                                <a class="sch-card-apply" href="<?= sch_e($schPortalUrl) ?>?card=<?= (int)$schCard['id'] ?>"><?= sch_e($schLabels['card_apply']) ?> <i class="fa-solid fa-arrow-right"></i></a>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                                <?php $schFirstSection = false; ?>
                            <?php endforeach; ?>

                            <!-- scholarship requirement -->
                            <?php if ($schShowRequirements): ?>
                            <div class="si">
                                <h4 class="title">
                                    <?= sch_e($schText['requirements_title']) ?>
                                </h4>
                                <?php if ($schText['requirements_description'] !== ''): ?>
                                <p>
                                    <?= sch_text($schText['requirements_description']) ?>
                                </p>
                                <?php endif; ?>

                                <?php if ($schReqItems): ?>
                                <div class="si__list">
                                    <ul class="list-unstyled">
                                        <?php foreach ($schReqItems as $schItem): ?>
                                        <li class="si__list--single"><?= sch_e($schItem) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <!-- faq -->
                            <?php if ($schFaqs): ?>
                            <div class="program-credit-area faq mt--50">
                                <h4 class="title"><?= sch_e($schText['faq_title']) ?></h4>
                                <div class="program-accordion">
                                    <div class="accordion" id="rts-accordion">
                                        <?php foreach ($schFaqs as $schIndex => $schFaq): ?>
                                            <?php
                                                $schCollapseId = 'schFaq' . $schFaq['id'];
                                                $schOpen = ($schIndex === 0);
                                            ?>
                                        <div class="accordion-item">
                                            <button
                                                class="accordion-button<?= $schOpen ? '' : ' collapsed' ?>"
                                                type="button"
                                                data-bs-toggle="collapse"
                                                data-bs-target="#<?= $schCollapseId ?>"
                                                aria-expanded="<?= $schOpen ? 'true' : 'false' ?>"
                                                aria-controls="<?= $schCollapseId ?>"
                                            >
                                                <?= sch_e($schFaq['question']) ?>
                                            </button>
                                            <div
                                                id="<?= $schCollapseId ?>"
                                                class="accordion-collapse collapse<?= $schOpen ? ' show' : '' ?>"
                                                data-bs-parent="#rts-accordion"
                                            >
                                                <div class="accordion-body">
                                                    <p>
                                                        <?= sch_text($schFaq['answer']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- who can apply + how it works -->
                            <div class="sch-apply mt--50" id="scholarship-form">
                                <h3 class="title"><?= sch_e($schLabels['who_title']) ?></h3>
                                <div class="sch-who">
                                    <div class="sch-who__box">
                                        <i class="fa-solid fa-user-graduate"></i>
                                        <b><?= sch_e($schLabels['who_students']) ?></b>
                                        <span><?= sch_e($schLabels['who_students_text']) ?></span>
                                    </div>
                                    <div class="sch-who__box">
                                        <i class="fa-solid fa-earth-americas"></i>
                                        <b><?= sch_e($schLabels['who_intl']) ?></b>
                                        <span><?= sch_e($schLabels['who_intl_text']) ?></span>
                                    </div>
                                </div>

                                <h4 class="sch-how-title"><?= sch_e($schLabels['how_title']) ?></h4>
                                <ol class="sch-how">
                                    <li><span>1</span><?= sch_e($schLabels['how_1']) ?></li>
                                    <li><span>2</span><?= sch_e($schLabels['how_2']) ?></li>
                                    <li><span>3</span><?= sch_e($schLabels['how_3']) ?></li>
                                </ol>

                                <a class="rts-theme-btn primary with-arrow" href="<?= sch_e($schPortalUrl) ?>">
                                    <?= sch_e($schLabels['btn_portal']) ?>
                                    <span><i class="fa-thin fa-arrow-right"></i></span>
                                </a>
                            </div>
                        </div>
                    </div>
                    <!-- Scholarship Right Side Part -->
                    <?php include __DIR__ . '/includes/scholarship-right-side.php'; ?>
                </div>
            </div>
        </div>
    </div>
    <!-- program content end -->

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

    <!-- Language switcher (header): saves the language in the session, then reloads the page -->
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