<?php
include("admin/config.php");
include("includes/language.php");

/* =====================================================================
   Admission page content: First-Year Applicants, requirements, deadlines
   and the application form come from the database in the visitor's
   language (en, bn, fr, es, ru). An empty translation falls back to English.
   Managed in admin/web-admission.php (tables: admission_page_full.sql).
   ===================================================================== */
mysqli_set_charset($conn, "utf8mb4");

$admLang = strtolower((string)($current_lang ?? $language ?? $_SESSION['lang'] ?? 'en'));
if (!in_array($admLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $admLang = 'en';
}

if (!function_exists('adm_e')) {
    function adm_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Multi-line text: escape it and keep the line breaks typed in the admin. */
if (!function_exists('adm_text')) {
    function adm_text($v)
    {
        return nl2br(adm_e(trim((string)$v)), false);
    }
}

/* Run a SELECT and return all rows; [] if the table is missing (PHP 8.1+ throws instead of returning false). */
if (!function_exists('adm_rows')) {
    function adm_rows($conn, $sql)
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

/* Text of "<base>_<lang>", falling back to English. */
if (!function_exists('adm_t')) {
    function adm_t(array $row, $base, $lang)
    {
        $v = trim((string)($row[$base . '_' . $lang] ?? ''));
        if ($v === '') $v = trim((string)($row[$base . '_en'] ?? ''));
        return $v;
    }
}

/* ---------- Form texts (English defaults, then the database) ---------- */
$admLabels = [
    'form_title' => 'Application Details',
    'personal_information' => 'Personal Information',
    'academic_information' => 'Academic Information',
    'financial_information' => 'Financial Information',
    'agreement_submission' => 'Agreement and Submission',
    'first_name' => 'First Name',
    'ph_first_name' => 'First name',
    'last_name' => 'Last Name',
    'ph_last_name' => 'Last name',
    'email' => 'Email',
    'ph_email' => 'Enter your mail',
    'phone' => 'Phone Number',
    'ph_phone' => 'Enter Phone Number',
    'dob' => 'Date Of Birth',
    'ph_dob' => 'dd/mm/yy',
    'gender' => 'Gender',
    'opt_gender' => 'Gender',
    'opt_male' => 'Male',
    'opt_female' => 'Female',
    'country' => 'Select Your Country',
    'ph_country' => 'Country',
    'college' => 'College Name',
    'ph_college' => 'College Name',
    'gpa' => 'Enter Your GPA',
    'ph_gpa' => 'Enter your GPA',
    'current_college' => 'Current College',
    'ph_current_college' => 'Current college',
    'current_gpa' => 'Current GPA',
    'ph_current_gpa' => 'Current GPA',
    'income' => 'Household Income',
    'income_options' => 'Less than $1k
Less than $2k
Less than $3k',
    'need_aid' => 'Applying For Need-Based Financial Aid',
    'opt_yes' => 'Yes',
    'opt_no' => 'No',
    'agreement_text' => 'By submitting this application, I confirm that all information provided is accurate and complete. I understand that any false information may result in the disqualification of my application.',
    'attachment' => 'Application Submission',
    'privacy_notice' => 'By submitting this form, you agree to the Nexora University Privacy Notice',
    'btn_submit' => 'Submit Application',
    'msg_success' => 'Thank you! Your application has been submitted successfully. Our admissions team will contact you soon.',
    'err_required' => 'Please fill in all required fields: first name, last name, email, phone number and country.',
    'err_email' => 'Please enter a valid email address.',
    'err_agree' => 'Please accept the privacy notice to submit your application.',
    'err_file' => 'The file must be a PDF, Word document or image (JPG, PNG) of 5 MB or less.',
    'err_too_long' => 'One of the fields is too long. Please shorten it and try again.',
    'err_failed' => 'Sorry, your application could not be saved. Please try again later.',
    /* Apply block above the form: local students use this page, international students use the Nexora Portal */
    'nx_title' => 'How would you like to apply?',
    'nx_subtitle' => 'Choose the route that matches where you study from.',
    'nx_local_title' => 'Domestic Applicants',
    'nx_local_text' => 'Fill in the application form on this page and upload your documents. Our admission team will contact you after you submit.',
    'nx_local_btn' => 'Go to the application form',
    'nx_intl_tag' => 'International students',
    'nx_intl_title' => 'Apply through the Nexora Portal',
    'nx_intl_steps' => 'Create an account with your passport details
Verify your email with a one-time code
Fill in the application and upload your documents
Pay the application fee in your own currency',
    'nx_portal_btn' => 'Open the Nexora Portal',
    'nx_login_link' => 'Already registered? Log in',
    'nx_fee_label' => 'International application fee:',
    'nx_fee_show_in' => 'Show in',
    'nx_fee_about' => 'about {amount}',
    'nx_rate_live_date' => 'Live exchange rate, updated {date}.',
    'nx_rate_live' => 'Live exchange rate.',
    'nx_rate_approx' => 'Approximate rate.',
    'nx_rate_tail' => 'The exact amount is shown at checkout, and you pay in the currency you choose there.',
];
$admTextDefaults = [
    'intro_title' => 'First-Year Applicants',
    'requirements_title' => 'Admission Requirements & Deadlines',
    'deadlines_title' => 'Application Deadlines',
    'col_event' => 'Event',
    'col_early' => 'Restrictive Early Action',
    'col_regular' => 'Regular Decision',
    'note1' => 'Nexora reserves the right to evaluate an application and render a final decision even if all pieces of the application have not been received.',
    'note2' => 'Applicants are limited to a total of three applications for undergraduate admission, whether for first-year admission, transfer admission or a combination of both. If you have submitted fewer than three applications to Nexora, you may reapply.',
];
foreach (adm_rows($conn, "SELECT * FROM admission_page_labels") as $admRow) {
    if (!isset($admLabels[$admRow['label_key']])) continue;
    $admValue = adm_t($admRow, 'value', $admLang);
    if ($admValue !== '') $admLabels[$admRow['label_key']] = $admValue;
}

/* ---------- Settings: First-Year block, titles, table headers, notes (row id = 1) ---------- */
$admSetRows = adm_rows($conn, "SELECT * FROM admission_page_settings WHERE id = 1 LIMIT 1");
$admSet = $admSetRows ? $admSetRows[0] : [];
$admText = [];
foreach ($admTextDefaults as $admField => $admDefault) {
    $admText[$admField] = $admSet ? adm_t($admSet, $admField, $admLang) : $admDefault;
}
$admIntroImage = trim((string)($admSet['intro_image'] ?? ''));
if ($admIntroImage === '') $admIntroImage = 'assets/images/course/admission-bg.jpg';
$admShowNotes = ($admSet['notes_status'] ?? 'Active') === 'Active';

/* ---------- Requirements + deadlines (active only) ---------- */
$admRequirements = [];
foreach (adm_rows($conn, "SELECT * FROM admission_requirements WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $admRow) {
    $admItem = adm_t($admRow, 'text', $admLang);
    if ($admItem !== '') $admRequirements[] = $admItem;
}

$admDeadlines = [];
foreach (adm_rows($conn, "SELECT * FROM admission_deadlines WHERE status = 'Active' ORDER BY sort_order ASC, id ASC") as $admRow) {
    $admDeadlines[] = [
        'event'   => adm_t($admRow, 'event', $admLang),
        'early'   => adm_t($admRow, 'early', $admLang),
        'regular' => adm_t($admRow, 'regular', $admLang),
    ];
}

/* ---------- Select options ---------- */
// Stored values stay English, so the admin list is the same whatever language the visitor used.
$admGenders = ['Male' => 'opt_male', 'Female' => 'opt_female'];
$admAidOptions = ['Yes' => 'opt_yes', 'No' => 'opt_no'];
$admIncomeShown = array_values(array_filter(array_map('trim', (preg_split('/\R/u', $admLabels['income_options']) ?: []))));
$admIncomeEnglish = $admIncomeShown;
foreach (adm_rows($conn, "SELECT value_en FROM admission_page_labels WHERE label_key = 'income_options'") as $admRow) {
    $admIncomeEnglish = array_values(array_filter(array_map('trim', (preg_split('/\R/u', (string)$admRow['value_en']) ?: []))));
}

/* ---------- Apply block: route choice + international fee converter ---------- */
// The international fee and live rates come from portal/rates.php; the portal itself is in portal/.
$admNxSteps = array_values(array_filter(array_map('trim', (preg_split('/\R/u', $admLabels['nx_intl_steps']) ?: []))));
$admNxText = [
    'about'    => $admLabels['nx_fee_about'],
    'liveDate' => $admLabels['nx_rate_live_date'],
    'live'     => $admLabels['nx_rate_live'],
    'approx'   => $admLabels['nx_rate_approx'],
    'tail'     => $admLabels['nx_rate_tail'],
];
$admNxCurrencies = [
    'USD' => 'US Dollar', 'BDT' => 'Bangladeshi Taka', 'EUR' => 'Euro', 'GBP' => 'British Pound', 'CNY' => 'Chinese Yuan',
    'JPY' => 'Japanese Yen', 'RUB' => 'Russian Ruble', 'AUD' => 'Australian Dollar', 'CAD' => 'Canadian Dollar', 'CHF' => 'Swiss Franc',
    'KRW' => 'South Korean Won', 'SGD' => 'Singapore Dollar', 'MYR' => 'Malaysian Ringgit', 'AED' => 'UAE Dirham', 'SAR' => 'Saudi Riyal',
    'INR' => 'Indian Rupee', 'PKR' => 'Pakistani Rupee', 'NPR' => 'Nepalese Rupee', 'IDR' => 'Indonesian Rupiah', 'PHP' => 'Philippine Peso',
    'THB' => 'Thai Baht', 'VND' => 'Vietnamese Dong', 'LKR' => 'Sri Lankan Rupee',
];

/* ---------- Application form -> admission_applications ---------- */
$admFormLimits = [
    'first_name' => 100, 'last_name' => 100, 'email' => 190, 'phone' => 50, 'dob' => 30, 'gender' => 20,
    'country' => 100, 'college' => 190, 'gpa' => 20, 'current_college' => 190, 'current_gpa' => 20,
    'income' => 10, 'need_aid' => 10,
];
$admFormOld = array_fill_keys(array_keys($admFormLimits), '');
$admFormAgree = false;
$admFormErrors = [];
$admFormSuccess = isset($_GET['applied']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admission_apply'])) {
    foreach ($admFormLimits as $admField => $admMax) {
        $admFormOld[$admField] = trim((string)($_POST[$admField] ?? ''));
    }
    $admFormAgree = !empty($_POST['agree']);

    // Hidden "website" field: real visitors leave it empty, spam bots fill it in.
    $admIsBot = trim((string)($_POST['website'] ?? '')) !== '';

    if ($admFormOld['first_name'] === '' || $admFormOld['last_name'] === '' || $admFormOld['email'] === ''
        || $admFormOld['phone'] === '' || $admFormOld['country'] === '') {
        $admFormErrors[] = $admLabels['err_required'];
    }
    if ($admFormOld['email'] !== '' && !filter_var($admFormOld['email'], FILTER_VALIDATE_EMAIL)) {
        $admFormErrors[] = $admLabels['err_email'];
    }
    if (!$admFormAgree) {
        $admFormErrors[] = $admLabels['err_agree'];
    }
    foreach ($admFormLimits as $admField => $admMax) {
        $admLen = function_exists('mb_strlen') ? mb_strlen($admFormOld[$admField], 'UTF-8') : strlen($admFormOld[$admField]);
        if ($admLen > $admMax) {
            $admFormErrors[] = $admLabels['err_too_long'];
            break;
        }
    }
    if (!isset($admGenders[$admFormOld['gender']])) $admFormOld['gender'] = '';
    if (!isset($admAidOptions[$admFormOld['need_aid']])) $admFormOld['need_aid'] = '';
    $admIncomeIndex = ctype_digit($admFormOld['income']) ? (int)$admFormOld['income'] : -1;
    if (!isset($admIncomeShown[$admIncomeIndex])) $admFormOld['income'] = '';

    /* Optional file: PDF, Word, JPG or PNG up to 5 MB, kept outside public reach (.htaccess). */
    $admUpload = null;
    if (!$admFormErrors && isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
        $admFile = $_FILES['attachment'];
        $admTypes = [
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];
        $admMime = ($admFile['error'] === UPLOAD_ERR_OK && is_uploaded_file($admFile['tmp_name']))
            ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($admFile['tmp_name']) : '';
        if ($admFile['error'] !== UPLOAD_ERR_OK || $admFile['size'] > 5 * 1024 * 1024 || !isset($admTypes[$admMime])) {
            $admFormErrors[] = $admLabels['err_file'];
        } else {
            $admDir = __DIR__ . '/uploads/admission-applications/';
            if (!is_dir($admDir)) @mkdir($admDir, 0775, true);
            if (is_dir($admDir) && !is_file($admDir . '.htaccess')) {
                @file_put_contents($admDir . '.htaccess', "# Applicant documents: only admin/web-admission.php may read them\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
                @file_put_contents($admDir . 'index.html', '');
            }
            $admName = 'application-' . date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $admTypes[$admMime];
            if (!$admIsBot && is_dir($admDir) && move_uploaded_file($admFile['tmp_name'], $admDir . $admName)) {
                $admUpload = [
                    'path' => 'uploads/admission-applications/' . $admName,
                    'name' => mb_substr(basename((string)$admFile['name']), 0, 200),
                ];
            } elseif (!$admIsBot) {
                $admFormErrors[] = $admLabels['err_failed'];
            }
        }
    }

    if (!$admFormErrors && !$admIsBot) {
        $admOk = false;
        $admValues = $admFormOld;
        $admValues['income'] = $admFormOld['income'] !== '' ? ($admIncomeEnglish[$admIncomeIndex] ?? $admIncomeShown[$admIncomeIndex]) : '';
        try {
            $admStmt = mysqli_prepare(
                $conn,
                "INSERT INTO admission_applications
                    (first_name, last_name, email, phone, dob, gender, country, college, gpa, current_college, current_gpa,
                     income, need_aid, attachment, attachment_name, lang, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($admStmt) {
                $admParams = array_values($admValues);
                $admParams[] = $admUpload['path'] ?? '';
                $admParams[] = $admUpload['name'] ?? '';
                $admParams[] = $admLang;
                $admParams[] = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
                mysqli_stmt_bind_param($admStmt, str_repeat('s', count($admParams)), ...$admParams);
                $admOk = mysqli_stmt_execute($admStmt);
                mysqli_stmt_close($admStmt);
            }
        } catch (Throwable $e) {
            $admOk = false;
        }
        if (!$admOk) {
            $admFormErrors[] = $admLabels['err_failed'];
            if ($admUpload && is_file(__DIR__ . '/' . $admUpload['path'])) @unlink(__DIR__ . '/' . $admUpload['path']);
        }
    }

    if (!$admFormErrors) {
        if (!headers_sent()) {
            header('Location: admission.php?applied=1#application-form');
            exit();
        }
        $admFormSuccess = true;
        $admFormOld = array_fill_keys(array_keys($admFormLimits), '');
        $admFormAgree = false;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University | Admission</title>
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

.with-arrow .btn-text,
.btn-arrow .btn-text {
    display: inline-block;
    transform: none !important;
    writing-mode: horizontal-tb !important;
    white-space: nowrap;
}

.with-arrow .btn-icon,
.btn-arrow .btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transform: none !important;
}

/* =========================
   APPLY BLOCK (local form or Nexora Portal)
========================= */
.nx-apply { --nx-accent: var(--rt-primary, #890c25); --nx-ink: #1d1a1b; --nx-muted: #6a6264; --nx-line: #e5dcde; --nx-soft: #faf5f6; margin: 0 0 56px; color: var(--nx-ink); }
.nx-apply * { box-sizing: border-box; }
.nx-apply .nx-head { margin: 0 0 24px; }
.nx-apply .nx-head .rts-section-title { margin-bottom: 0; }
.nx-apply .nx-head p { margin: 8px 0 0; color: var(--nx-muted); }
.nx-apply .nx-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
.nx-apply .nx-card { border: 1px solid var(--nx-line); padding: 28px; background: #fff; display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.nx-apply .nx-card h4 { margin: 0; font-size: 24px; line-height: 1.25; }
.nx-apply .nx-card p { margin: 0; color: var(--nx-muted); line-height: 1.6; }
.nx-apply .nx-intl { background: var(--nx-accent); border-color: var(--nx-accent); color: #fff; }
.nx-apply .nx-intl h4 { color: #fff; }
.nx-apply .nx-intl li { color: rgba(255, 255, 255, .9); }
.nx-apply .nx-tag { align-self: flex-start; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; font-weight: 600; padding: 4px 10px; border: 1px solid rgba(255, 255, 255, .5); }
.nx-apply .nx-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; counter-reset: nxs; }
.nx-apply .nx-steps li { display: flex; gap: 12px; align-items: baseline; line-height: 1.45; }
.nx-apply .nx-steps li::before { counter-increment: nxs; content: counter(nxs); flex: none; width: 24px; height: 24px; border: 1px solid rgba(255, 255, 255, .6); border-radius: 50%; display: grid; place-items: center; font-size: 12px; font-weight: 600; }
.nx-apply .nx-actions { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; margin-top: auto; padding-top: 6px; }
.nx-apply .nx-btn { display: inline-flex; align-items: center; gap: 10px; padding: 14px 26px; background: #fff; color: var(--nx-accent); font-weight: 600; text-decoration: none; border: 1px solid #fff; transition: background .2s, filter .2s; }
.nx-apply .nx-btn:hover { background: var(--nx-soft); color: var(--nx-accent); }
.nx-apply .nx-btn.nx-dark { background: var(--nx-accent); color: #fff; border-color: var(--nx-accent); }
.nx-apply .nx-btn.nx-dark:hover { filter: brightness(1.12); color: #fff; }
.nx-apply .nx-link { color: #fff; font-weight: 500; text-decoration: underline; text-underline-offset: 3px; }
.nx-apply .nx-link:hover { color: #fff; }
.nx-apply a:focus-visible, .nx-apply select:focus-visible { outline: 2px solid var(--nx-accent); outline-offset: 3px; }
.nx-apply .nx-intl a:focus-visible { outline-color: #fff; }
.nx-apply .nx-fee { margin-top: 20px; border: 1px solid var(--nx-line); background: var(--nx-soft); padding: 18px 24px; display: flex; gap: 12px 28px; align-items: center; flex-wrap: wrap; }
.nx-apply .nx-fee strong { font-size: 1.05em; }
.nx-apply .nx-fee-pick { display: flex; gap: 10px; align-items: center; color: var(--nx-muted); }
.nx-apply .nx-fee-pick label { margin: 0; }
.nx-apply .nx-fee select { padding: 9px 12px; border: 1px solid var(--nx-line); background: #fff; font: inherit; color: var(--nx-ink); max-width: 240px; }
.nx-apply .nx-fee .nice-select { float: none; display: inline-block; min-width: 230px; background: #fff; }
.nx-apply .nx-fee .nice-select .list { max-height: 280px; overflow-y: auto; width: 100%; }
.nx-apply .nx-amount { font-size: 1.35em; font-weight: 600; color: var(--nx-accent); font-variant-numeric: tabular-nums; }
.nx-apply .nx-note { flex-basis: 100%; margin: 0; font-size: 13px; color: var(--nx-muted); }
@media (max-width: 767px) {
    .nx-apply .nx-grid { grid-template-columns: minmax(0, 1fr); }
    .nx-apply .nx-card { padding: 22px; }
    .nx-apply .nx-fee { padding: 16px; }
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


    <!-- BREADCRUMB AREA -->
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'admission'); ?>
    <!-- BREADCRUMB AREA END -->


    <!-- admission page content -->
    <div class="rts-page-content rts-section-padding">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="admission-content-top">
                        <?php if ($admText['intro_title'] !== ''): ?>
                        <h3 class="rts-section-title">
                            <?= adm_e($admText['intro_title']) ?>
                        </h3>
                        <?php endif; ?>

                        <div class="admission-big-thumb">
                            <img src="<?= adm_e($admIntroImage) ?>" alt="<?= adm_e($admText['intro_title'] !== '' ? $admText['intro_title'] : 'admission') ?>">
                        </div>

                        <?php if ($admRequirements): ?>
                        <div class="requirement-deadline">
                            <h3 class="rts-section-title"><?= adm_e($admText['requirements_title']) ?></h3>
                            <div class="requirement-deadline__content">
                                <ul>
                                    <?php foreach ($admRequirements as $admItem): ?>
                                    <li class="single-requirement"><?= adm_e($admItem) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php
                        $admNote1 = $admShowNotes ? $admText['note1'] : '';
                        $admNote2 = $admShowNotes ? $admText['note2'] : '';
                        ?>
                        <?php if ($admDeadlines || $admNote1 !== '' || $admNote2 !== ''): ?>
                        <div class="application-deadline">
                            <h3 class="rts-section-title"><?= adm_e($admText['deadlines_title']) ?></h3>
                            <div class="application-deadline__content">
                                <?php if ($admDeadlines): ?>
                                <div class="application-deadline__content--table">
                                    <table class="table">
                                        <thead class="table-theme">
                                            <tr>
                                                <td><?= adm_e($admText['col_event']) ?></td>
                                                <td><?= adm_e($admText['col_early']) ?></td>
                                                <td><?= adm_e($admText['col_regular']) ?></td>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($admDeadlines as $admRow): ?>
                                            <tr>
                                                <td><?= adm_e($admRow['event']) ?></td>
                                                <td><?= adm_e($admRow['early']) ?></td>
                                                <td><?= adm_e($admRow['regular']) ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                                <?php if ($admNote1 !== ''): ?>
                                <p><?= adm_text($admNote1) ?></p>
                                <?php endif; ?>
                                <?php if ($admNote2 !== ''): ?>
                                <p class="w-95 mx-0"><?= adm_text($admNote2) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="row sticky-coloum-wrap g-5 mt--45">
                <div class="col-lg-8">
                    <!-- Apply block: local students use the form below, international students use the Nexora Portal -->
                    <section class="nx-apply" aria-labelledby="nx-apply-title" data-rates-url="portal/rates.php"
                        data-lang="<?= adm_e($admLang) ?>" data-text="<?= adm_e(json_encode($admNxText, JSON_UNESCAPED_UNICODE)) ?>">
                        <div class="nx-head">
                            <h3 class="rts-section-title" id="nx-apply-title"><?= adm_e($admLabels['nx_title']) ?></h3>
                            <?php if ($admLabels['nx_subtitle'] !== ''): ?>
                            <p><?= adm_e($admLabels['nx_subtitle']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="nx-grid">
                            <article class="nx-card">
                                <h4><?= adm_e($admLabels['nx_local_title']) ?></h4>
                                <p><?= adm_text($admLabels['nx_local_text']) ?></p>
                                <div class="nx-actions">
                                    <a class="nx-btn nx-dark" href="#application-form"><?= adm_e($admLabels['nx_local_btn']) ?></a>
                                </div>
                            </article>

                            <article class="nx-card nx-intl">
                                <span class="nx-tag"><?= adm_e($admLabels['nx_intl_tag']) ?></span>
                                <h4><?= adm_e($admLabels['nx_intl_title']) ?></h4>
                                <?php if ($admNxSteps): ?>
                                <ol class="nx-steps">
                                    <?php foreach ($admNxSteps as $admNxStep): ?>
                                    <li><?= adm_e($admNxStep) ?></li>
                                    <?php endforeach; ?>
                                </ol>
                                <?php endif; ?>
                                <div class="nx-actions">
                                    <a class="nx-btn" href="portal/"><?= adm_e($admLabels['nx_portal_btn']) ?></a>
                                    <a class="nx-link" href="portal/"><?= adm_e($admLabels['nx_login_link']) ?></a>
                                </div>
                            </article>
                        </div>

                        <div class="nx-fee" role="group" aria-labelledby="nx-fee-label">
                            <strong id="nx-fee-label"><?= adm_e($admLabels['nx_fee_label']) ?> US$ <span class="nx-usd">50</span></strong>
                            <div class="nx-fee-pick">
                                <label for="nx-cur"><?= adm_e($admLabels['nx_fee_show_in']) ?></label>
                                <select id="nx-cur" class="nx-cur">
                                    <?php foreach ($admNxCurrencies as $admNxCode => $admNxName): ?>
                                    <option value="<?= adm_e($admNxCode) ?>"<?= $admNxCode === 'USD' ? ' selected' : '' ?>><?= adm_e($admNxCode . ' - ' . $admNxName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <span class="nx-amount" aria-live="polite"></span>
                            <p class="nx-note"></p>
                        </div>
                    </section>

                    <div class="rts-ap-section" id="application-form" style="scroll-margin-top: 140px;">
                        <h3 class="rts-section-title mb--30"><?= adm_e($admLabels['form_title']) ?></h3>

                        <?php if ($admFormSuccess): ?>
                        <div role="status" style="margin:0 0 24px;padding:16px 20px;border-radius:6px;background:#e8f7ee;color:#0f5132;border:1px solid #b7ebc9;">
                            <?= adm_e($admLabels['msg_success']) ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($admFormErrors): ?>
                        <div role="alert" style="margin:0 0 24px;padding:16px 20px;border-radius:6px;background:#fdecee;color:#842029;border:1px solid #f5c2c7;">
                            <?php foreach (array_unique($admFormErrors) as $admError): ?>
                            <div><?= adm_e($admError) ?></div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <div class="rts-application-form">
                            <form action="admission.php#application-form" method="post" enctype="multipart/form-data">
                                <input type="hidden" name="admission_apply" value="1">

                                <!-- Spam trap: hidden from visitors, bots fill it in -->
                                <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                                    <input type="text" name="website" value="" tabindex="-1" autocomplete="off">
                                </div>

                                <div class="single-form-part">
                                    <h5 class="form-title"><?= adm_e($admLabels['personal_information']) ?></h5>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="fname"><?= adm_e($admLabels['first_name']) ?></label>
                                            <input type="text" id="fname" name="first_name" maxlength="100" required placeholder="<?= adm_e($admLabels['ph_first_name']) ?>" value="<?= adm_e($admFormOld['first_name']) ?>">
                                        </div>
                                        <div class="single-input-item">
                                            <label for="lname"><?= adm_e($admLabels['last_name']) ?></label>
                                            <input type="text" id="lname" name="last_name" maxlength="100" required placeholder="<?= adm_e($admLabels['ph_last_name']) ?>" value="<?= adm_e($admFormOld['last_name']) ?>">
                                        </div>
                                    </div>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="email2"><?= adm_e($admLabels['email']) ?></label>
                                            <input type="email" id="email2" name="email" maxlength="190" required placeholder="<?= adm_e($admLabels['ph_email']) ?>" value="<?= adm_e($admFormOld['email']) ?>">
                                        </div>
                                        <div class="single-input-item">
                                            <label for="phone"><?= adm_e($admLabels['phone']) ?></label>
                                            <input type="tel" id="phone" name="phone" maxlength="50" required placeholder="<?= adm_e($admLabels['ph_phone']) ?>" value="<?= adm_e($admFormOld['phone']) ?>">
                                        </div>
                                    </div>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="datepicker"><?= adm_e($admLabels['dob']) ?></label>
                                            <input type="text" id="datepicker" name="dob" maxlength="30" autocomplete="off" placeholder="<?= adm_e($admLabels['ph_dob']) ?>" value="<?= adm_e($admFormOld['dob']) ?>">
                                        </div>
                                        <div class="single-input-item">
                                            <label for="gender"><?= adm_e($admLabels['gender']) ?></label>
                                            <select name="gender" id="gender">
                                                <option value=""<?= $admFormOld['gender'] === '' ? ' selected' : '' ?>><?= adm_e($admLabels['opt_gender']) ?></option>
                                                <?php foreach ($admGenders as $admValue => $admKey): ?>
                                                <option value="<?= adm_e($admValue) ?>"<?= $admFormOld['gender'] === $admValue ? ' selected' : '' ?>><?= adm_e($admLabels[$admKey]) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="country"><?= adm_e($admLabels['country']) ?></label>
                                            <input id="country" type="text" name="country" maxlength="100" required placeholder="<?= adm_e($admLabels['ph_country']) ?>" value="<?= adm_e($admFormOld['country']) ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="single-form-part">
                                    <h5 class="form-title"><?= adm_e($admLabels['academic_information']) ?></h5>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="cname"><?= adm_e($admLabels['college']) ?></label>
                                            <input id="cname" type="text" name="college" maxlength="190" placeholder="<?= adm_e($admLabels['ph_college']) ?>" value="<?= adm_e($admFormOld['college']) ?>">
                                        </div>
                                        <div class="single-input-item">
                                            <label for="gpa"><?= adm_e($admLabels['gpa']) ?></label>
                                            <input id="gpa" type="text" name="gpa" maxlength="20" placeholder="<?= adm_e($admLabels['ph_gpa']) ?>" value="<?= adm_e($admFormOld['gpa']) ?>">
                                        </div>
                                    </div>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="cname2"><?= adm_e($admLabels['current_college']) ?></label>
                                            <input id="cname2" type="text" name="current_college" maxlength="190" placeholder="<?= adm_e($admLabels['ph_current_college']) ?>" value="<?= adm_e($admFormOld['current_college']) ?>">
                                        </div>
                                        <div class="single-input-item">
                                            <label for="gpa2"><?= adm_e($admLabels['current_gpa']) ?></label>
                                            <input type="text" id="gpa2" name="current_gpa" maxlength="20" placeholder="<?= adm_e($admLabels['ph_current_gpa']) ?>" value="<?= adm_e($admFormOld['current_gpa']) ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="single-form-part">
                                    <h5 class="form-title"><?= adm_e($admLabels['financial_information']) ?></h5>
                                    <div class="single-input">
                                        <div class="single-input-item">
                                            <label for="income"><?= adm_e($admLabels['income']) ?></label>
                                            <select name="income" id="income">
                                                <?php foreach ($admIncomeShown as $admIndex => $admOption): ?>
                                                <option value="<?= (int)$admIndex ?>"<?= $admFormOld['income'] === (string)$admIndex ? ' selected' : '' ?>><?= adm_e($admOption) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="single-input-item">
                                            <label for="yes"><?= adm_e($admLabels['need_aid']) ?></label>
                                            <select name="need_aid" id="yes">
                                                <?php foreach ($admAidOptions as $admValue => $admKey): ?>
                                                <option value="<?= adm_e($admValue) ?>"<?= $admFormOld['need_aid'] === $admValue ? ' selected' : '' ?>><?= adm_e($admLabels[$admKey]) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                </div>
                                <div class="single-form-part">
                                    <h5 class="form-title"><?= adm_e($admLabels['agreement_submission']) ?></h5>
                                    <p><?= adm_text($admLabels['agreement_text']) ?></p>
                                    <div class="single-input-item">
                                        <label for="sub"><?= adm_e($admLabels['attachment']) ?></label>
                                        <input type="file" id="sub" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                    </div>

                                    <div class="d-flex align-items-center single-checkbox mt--20">
                                        <input type="checkbox" id="exampleCheck1" name="agree" value="1" required<?= $admFormAgree ? ' checked' : '' ?>>
                                        <label for="exampleCheck1"><?= adm_e($admLabels['privacy_notice']) ?></label>
                                    </div>
                                </div>
                                <button type="submit" class="rts-theme-btn primary with-arrow">
                                    <span class="btn-text"><?= adm_e($admLabels['btn_submit']) ?></span>
                                    <span class="btn-icon"><i class="fa-thin fa-arrow-right"></i></span>
                                </button>
                            </form>

                        </div>
                    </div>
                </div>
                <!-- Admission RIght Side -->
                <?php include __DIR__ . '/includes/admission-right-sidebar.php'; ?>
            </div>
        </div>
    </div>
    <!-- admission page content end -->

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

    <!-- Apply block: shows the international fee (fixed in US$) in the visitor's currency -->
    <script>
    (function () {
        var root = document.querySelector('.nx-apply');
        if (!root) return;
        var T = {};
        try { T = JSON.parse(root.getAttribute('data-text') || '{}'); } catch (e) {}
        var lang = root.getAttribute('data-lang') || 'en';
        var url = root.getAttribute('data-rates-url');
        var FEE = 50;
        var rates = {USD:1,BDT:124,EUR:.92,GBP:.79,CNY:7.2,JPY:150,RUB:92,AUD:1.52,CAD:1.37,CHF:.88,KRW:1330,SGD:1.34,MYR:4.7,AED:3.67,SAR:3.75,INR:83,PKR:280,NPR:133,IDR:15700,PHP:56,THB:35,VND:25000,LKR:300};
        var byRegion = {BD:'BDT',IN:'INR',PK:'PKR',NP:'NPR',LK:'LKR',CN:'CNY',JP:'JPY',KR:'KRW',MY:'MYR',SG:'SGD',ID:'IDR',PH:'PHP',TH:'THB',VN:'VND',SA:'SAR',AE:'AED',GB:'GBP',DE:'EUR',FR:'EUR',NL:'EUR',IT:'EUR',ES:'EUR',CH:'CHF',CA:'CAD',AU:'AUD',RU:'RUB',US:'USD'};
        var live = false, updated = null;
        var sel = root.querySelector('.nx-cur'), amt = root.querySelector('.nx-amount'), note = root.querySelector('.nx-note');
        var region = '';
        try { region = new Intl.Locale(navigator.language).region || ''; } catch (e) {}
        var cur = byRegion[region] || sel.value || 'USD';

        /* currency names in the page language, when the browser knows them */
        try {
            var dn = new Intl.DisplayNames([lang, 'en'], {type: 'currency'});
            Array.prototype.forEach.call(sel.options, function (o) {
                var n = dn.of(o.value);
                if (n && n !== o.value) o.textContent = o.value + ' - ' + n;
            });
        } catch (e) {}

        function fill(text, key, value) { return String(text || '').split('{' + key + '}').join(value); }
        function money(c, v) {
            try { return new Intl.NumberFormat(lang, {style: 'currency', currency: c, currencyDisplay: c === 'RUB' ? 'narrowSymbol' : 'symbol'}).format(v); }
            catch (e) { return c + ' ' + v.toFixed(2); }
        }
        function syncNiceSelect() {
            if (window.jQuery && jQuery.fn.niceSelect && jQuery(sel).next('.nice-select').length) jQuery(sel).niceSelect('update');
        }
        function render() {
            sel.value = cur;
            var dec = 2;
            try { dec = new Intl.NumberFormat('en', {style: 'currency', currency: cur}).resolvedOptions().maximumFractionDigits; } catch (e) {}
            var v = Math.round(FEE * rates[cur] * Math.pow(10, dec)) / Math.pow(10, dec);
            var t = money(cur, v);
            amt.textContent = cur === 'USD' ? '' : fill(T.about || '{amount}', 'amount', t + (t.indexOf(cur) < 0 ? ' ' + cur : ''));
            var when = '';
            if (updated && !isNaN(new Date(updated))) {
                try { when = new Date(updated).toLocaleDateString(lang, {day: '2-digit', month: 'short'}); } catch (e) { when = ''; }
            }
            var lead = live ? (when ? fill(T.liveDate, 'date', when) : T.live) : T.approx;
            note.textContent = [lead, T.tail].filter(Boolean).join(' ');
        }
        function onChange() { cur = sel.value; render(); }
        if (window.jQuery) jQuery(sel).on('change', onChange); else sel.addEventListener('change', onChange);
        render();
        syncNiceSelect();

        if (url && window.fetch) {
            fetch(url).then(function (r) { return r.json(); }).then(function (j) {
                if (!j || !j.rates) return;
                Object.keys(rates).forEach(function (c) { if (typeof j.rates[c] === 'number' && j.rates[c] > 0) rates[c] = j.rates[c]; });
                live = j.source === 'live';
                updated = j.updated;
                if (j.fee) { FEE = j.fee; root.querySelector('.nx-usd').textContent = FEE; }
                render();
            }).catch(function () {});
        }
    })();
    </script>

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