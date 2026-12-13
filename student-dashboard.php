<?php
include("admin/config.php");

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_name = $_SESSION['student_name'] ?? '';
$student_id = $_SESSION['student_id'] ?? '';

mysqli_set_charset($conn, "utf8mb4");
require_once __DIR__ . '/result-api.php';
nxr_lang_switch();
$nxrLang = nxr_lang();
$current_lang = $nxrLang;

/* HOME PAGE TEXTS FROM THE DATABASE  */
$hp_lang = strtolower(substr((string)($current_lang ?? ($_SESSION['lang'] ?? 'en')), 0, 2));
if (!in_array($hp_lang, ['en', 'bn', 'fr', 'es', 'ru'], true)) $hp_lang = 'en';

if (!function_exists('hp_rows')) {
    function hp_rows($conn, $sql, $types = '', array $params = [])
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
if (!function_exists('hp_e')) {
    function hp_e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}
/* English when the translation is empty. */
if (!function_exists('hp_pick')) {
    function hp_pick($row, $field, $lang, $fallback = '')
    {
        $v = trim((string)($row[$field . '_' . $lang] ?? ''));
        if ($v === '') $v = trim((string)($row[$field . '_en'] ?? ''));
        return $v !== '' ? $v : $fallback;
    }
}
$hp_labels = [];
foreach (hp_rows($conn, "SELECT * FROM home_page_labels") as $hp_row) $hp_labels[$hp_row['label_key']] = $hp_row;
if (!function_exists('hp_t')) {
    function hp_t($key, $fallback = '')
    {
        global $hp_labels, $hp_lang;
        return isset($hp_labels[$key]) ? hp_pick($hp_labels[$key], 'text', $hp_lang, $fallback) : $fallback;
    }
}

$hp_apply_image = 'assets/images/feature/admission-form.jpg';
$hp_row = hp_rows($conn, "SELECT image FROM home_apply_settings WHERE id = 1 LIMIT 1")[0] ?? null;
if ($hp_row && trim((string)$hp_row['image']) !== '') $hp_apply_image = $hp_row['image'];

$hp_newsletter = hp_rows($conn, "SELECT * FROM newsletter_settings WHERE page_key = 'index' LIMIT 1")[0] ?? null;
$hp_newsletter_on = !$hp_newsletter || ($hp_newsletter['status'] ?? 'Active') === 'Active';
$hp_newsletter_bg = ($hp_newsletter && trim((string)$hp_newsletter['bg_image']) !== '') ? $hp_newsletter['bg_image'] : 'assets/images/newsletter/bg-1.jpg';
$hp_newsletter_title = $hp_newsletter ? hp_pick($hp_newsletter, 'title', $hp_lang, 'Don’t Miss Awesome Story From Our Alumni') : 'Don’t Miss Awesome Story From Our Alumni';
$hp_newsletter_placeholder = $hp_newsletter ? hp_pick($hp_newsletter, 'placeholder', $hp_lang, 'Enter Your mail') : 'Enter Your mail';
$hp_newsletter_button = $hp_newsletter ? hp_pick($hp_newsletter, 'button', $hp_lang, 'Subscribe') : 'Subscribe';

$hp_messages = [];
foreach (hp_rows($conn, "SELECT * FROM newsletter_messages") as $hp_row) $hp_messages[$hp_row['msg_key']] = $hp_row;
$hp_msg_fallback = [
    'required' => 'Email is required.', 'invalid' => 'Please enter a valid email.', 'success' => 'Subscribed successfully.',
    'resubscribed' => 'You have been subscribed again.', 'already' => 'This email is already subscribed.', 'failed' => 'Subscription failed. Please try again.',
];

$apply_message = "";
$newsletter_msg = "";

/* ---------- Newsletter (Post / Redirect / Get, so a refresh does not send it again) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["newsletter_subscribe"])) {
    $hp_email = trim((string)($_POST["subscription"] ?? ""));
    $hp_source = 'student_dashboard';
    if ($hp_email === "") {
        $hp_result = 'required';
    } elseif (!filter_var($hp_email, FILTER_VALIDATE_EMAIL) || strlen($hp_email) > 190) {
        $hp_result = 'invalid';
    } else {
        $hp_result = 'failed';
        try {
            $hp_found = hp_rows($conn, "SELECT id, status FROM newsletter_subscribers WHERE email = ? LIMIT 1", 's', [$hp_email]);
            if ($hp_found) {
                if ($hp_found[0]['status'] === 'Unsubscribed') {
                    $hp_stmt = mysqli_prepare($conn, "UPDATE newsletter_subscribers SET status = 'Active', source_page = ?, updated_at = NOW() WHERE id = ?");
                    $hp_id = (int)$hp_found[0]['id'];
                    mysqli_stmt_bind_param($hp_stmt, 'si', $hp_source, $hp_id);
                    if (mysqli_stmt_execute($hp_stmt)) $hp_result = 'resubscribed';
                } else {
                    $hp_result = 'already';
                }
            } else {
                $hp_stmt = mysqli_prepare($conn, "INSERT INTO newsletter_subscribers (email, source_page, status) VALUES (?, ?, 'Active')");
                mysqli_stmt_bind_param($hp_stmt, 'ss', $hp_email, $hp_source);
                if (mysqli_stmt_execute($hp_stmt)) $hp_result = 'success';
            }
        } catch (Throwable $e) {
            $hp_result = 'failed';
        }
    }
    $_SESSION['hp_newsletter'] = $hp_result;
    header('Location: student-dashboard.php#newsletter');
    exit();
}
$hp_newsletter_key = $_SESSION['hp_newsletter'] ?? '';
unset($_SESSION['hp_newsletter']);
if ($hp_newsletter_key !== '' && isset($hp_msg_fallback[$hp_newsletter_key])) {
    $hp_text = isset($hp_messages[$hp_newsletter_key]) ? hp_pick($hp_messages[$hp_newsletter_key], 'text', $hp_lang, $hp_msg_fallback[$hp_newsletter_key]) : $hp_msg_fallback[$hp_newsletter_key];
    $hp_class = in_array($hp_newsletter_key, ['success', 'resubscribed'], true) ? 'alert-success' : ($hp_newsletter_key === 'already' ? 'alert-warning' : 'alert-danger');
    $newsletter_msg = '<div class="alert ' . $hp_class . ' mt-3">' . hp_e($hp_text) . '</div>';
}

$slider_query = mysqli_query($conn, "SELECT * FROM hero_slides WHERE status='Active' AND connect_key='index#hero' AND language='$current_lang' ORDER BY sort_order ASC, id DESC");
$slides = [];

if ($slider_query) {
    while ($row = mysqli_fetch_assoc($slider_query)) {
        $slides[] = $row;
    }
}

if (count($slides) === 0) {
    $slides[] = [
        'subtitle' => 'knowledge meets innovation',
        'title' => "Inspiring Minds\nShaping Futures",
        'description' => 'Remember to tailor the section names to fit the specific needs and structure of your university website.',
        'button_text' => 'View Our Program',
        'button_link' => 'academic-overview.php',
        'bg_image' => 'assets/images/banner/slider__4.jpg'
    ];
}

/* HOMEPAGE CAMPUS LIFE DATA BLOCK. */
$campus_life = null;
$campus_lang = strtolower(substr($current_lang ?? ($_SESSION['lang'] ?? 'en'), 0, 2));
$campus_allowed_langs = ['en','bn','fr','es','ru'];
if (!in_array($campus_lang, $campus_allowed_langs, true)) {
    $campus_lang = 'en';
}
$campus_query = mysqli_prepare($conn, "SELECT * FROM campus_life_sections WHERE section_key='index#campus-life' AND status='Active' LIMIT 1");
if ($campus_query) {
    mysqli_stmt_execute($campus_query);
    $campus_result = mysqli_stmt_get_result($campus_query);
    if ($campus_result) {
        $campus_life = mysqli_fetch_assoc($campus_result) ?: null;
    }
    mysqli_stmt_close($campus_query);
}
if ($campus_life) {
    $campus_title = $campus_life['title_'.$campus_lang] ?: $campus_life['title_en'];
    $campus_description = $campus_life['description_'.$campus_lang] ?: $campus_life['description_en'];
    $campus_button_text = $campus_life['button_text_'.$campus_lang] ?: $campus_life['button_text_en'];
}

/* HOMEPAGE SCHOLARSHIP SECTION DATA BLOCK */
$scholarship_home = null;
$scholarship_lang = strtolower(substr($current_lang ?? ($_SESSION['lang'] ?? 'en'), 0, 2));
$scholarship_allowed_langs = ['en','bn','fr','es','ru'];

if (!in_array($scholarship_lang, $scholarship_allowed_langs, true)) {
    $scholarship_lang = 'en';
}

$scholarship_result = mysqli_query(
    $conn,
    "SELECT * FROM scholarship_home_section WHERE status='Active' ORDER BY id ASC LIMIT 1"
);

if ($scholarship_result && mysqli_num_rows($scholarship_result) > 0) {
    $scholarship_home = mysqli_fetch_assoc($scholarship_result);
}

if ($scholarship_home) {
    $scholarship_title_key = 'title_' . $scholarship_lang;
    $scholarship_description_key = 'description_' . $scholarship_lang;
    $scholarship_button_key = 'button_text_' . $scholarship_lang;

    $scholarship_title = trim($scholarship_home[$scholarship_title_key] ?? '') !== ''
        ? $scholarship_home[$scholarship_title_key]
        : $scholarship_home['title_en'];

    $scholarship_description = trim($scholarship_home[$scholarship_description_key] ?? '') !== ''
        ? $scholarship_home[$scholarship_description_key]
        : $scholarship_home['description_en'];

    $scholarship_button_text = trim($scholarship_home[$scholarship_button_key] ?? '') !== ''
        ? $scholarship_home[$scholarship_button_key]
        : $scholarship_home['button_text_en'];

    $scholarship_button_url = $scholarship_home['button_url'] ?: 'scholarship.php';
    $scholarship_background_image = $scholarship_home['background_image'] ?? '';
}



/* Apply Procedure Section */
$apply_procedure_section=null;$apply_procedure_steps=[];
$apply_front_lang=strtolower(substr($current_lang??($_SESSION['lang']??'en'),0,2));
if(!in_array($apply_front_lang,['en','bn','fr','es','ru'],true))$apply_front_lang='en';
$s=mysqli_prepare($conn,"SELECT * FROM apply_procedure_settings WHERE id=1 AND status='Active' LIMIT 1");
if($s){mysqli_stmt_execute($s);$r=mysqli_stmt_get_result($s);if($r)$apply_procedure_section=mysqli_fetch_assoc($r)?:null;mysqli_stmt_close($s);}
if($apply_procedure_section){
 $r=mysqli_query($conn,"SELECT * FROM apply_procedure_steps WHERE status='Active' ORDER BY sort_order ASC,id ASC");
 if($r)while($row=mysqli_fetch_assoc($r))$apply_procedure_steps[]=$row;
}
if(!function_exists('apply_front_value')){
 function apply_front_value($row,$field,$language,$fallback=''){
  $k=$field.'_'.$language;if(!empty($row[$k]))return $row[$k];
  if(trim((string)$fallback)!=='')return $fallback;
  $en=$field.'_en';return $row[$en]??'';
 }
}
$apply_procedure_title=$apply_procedure_section?apply_front_value($apply_procedure_section,'title',$apply_front_lang,hp_t('how_to_apply')):'';
$apply_procedure_description=$apply_procedure_section?apply_front_value($apply_procedure_section,'description',$apply_front_lang,hp_t('apply_description')):'';
$apply_language_keys=[
 'create_account'=>['title'=>'create_account','description'=>'create_account_desc'],
 'online_application'=>['title'=>'online_application','description'=>'online_application_desc'],
 'program_requirements'=>['title'=>'program_requirements','description'=>'program_requirements_desc']
];

/* ALUMNI EVENT FRONTEND DATA BLOCK */
mysqli_set_charset($conn, 'utf8mb4');
$alumni_front_lang = strtolower(substr($current_lang ?? ($_SESSION['lang'] ?? 'en'), 0, 2));
if (!in_array($alumni_front_lang, ['en','bn','fr','es','ru'], true)) $alumni_front_lang = 'en';
if (!function_exists('alumni_front_value')) {
    function alumni_front_value($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') return $row[$key];
        $englishKey = $field . '_en';
        if (isset($row[$englishKey]) && trim((string)$row[$englishKey]) !== '') return $row[$englishKey];
        return $fallback;
    }
}
if (!function_exists('alumni_front_e')) {
    function alumni_front_e($value) { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
}
$alumni_front_active = false;
$alumni_settings_q = mysqli_query($conn, "SELECT status FROM alumni_event_settings WHERE id=1 LIMIT 1");
if ($alumni_settings_q && mysqli_num_rows($alumni_settings_q)) {
    $alumni_settings_row = mysqli_fetch_assoc($alumni_settings_q);
    $alumni_front_active = ($alumni_settings_row['status'] ?? 'Inactive') === 'Active';
}
$alumni_front_items = [];
if ($alumni_front_active) {
    $alumni_items_q = mysqli_query($conn, "SELECT * FROM alumni_event_items WHERE status='Active' ORDER BY sort_order ASC,event_date ASC,id ASC LIMIT 3");
    if ($alumni_items_q) while ($alumni_item = mysqli_fetch_assoc($alumni_items_q)) $alumni_front_items[] = $alumni_item;
}



/* NOTICE BOARD FRONTEND DATA BLOCK */
mysqli_set_charset($conn, 'utf8mb4');
$notice_front_lang = strtolower(substr($current_lang ?? ($_SESSION['lang'] ?? 'en'), 0, 2));
if (!in_array($notice_front_lang, ['en','bn','fr','es','ru'], true)) $notice_front_lang = 'en';

if (!function_exists('notice_front_value')) {
    function notice_front_value($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') return $row[$key];
        $englishKey = $field . '_en';
        if (isset($row[$englishKey]) && trim((string)$row[$englishKey]) !== '') return $row[$englishKey];
        return $fallback;
    }
}
if (!function_exists('notice_front_e')) {
    function notice_front_e($value) { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
}

$notice_front_settings = null;
$notice_front_active = false;
$notice_front_query = mysqli_query($conn, "SELECT * FROM notice_board_settings WHERE id=1 LIMIT 1");
if ($notice_front_query && mysqli_num_rows($notice_front_query)) {
    $notice_front_settings = mysqli_fetch_assoc($notice_front_query);
    $notice_front_active = (($notice_front_settings['status'] ?? 'Inactive') === 'Active');
}
$notice_front_title = $notice_front_settings
    ? notice_front_value($notice_front_settings, 'title', $notice_front_lang, hp_t('notice_board', 'Notice Board'))
    : (hp_t('notice_board', 'Notice Board'));

$notice_front_items = ['latest'=>[], 'exam'=>[], 'admission'=>[]];
if ($notice_front_active) {
    $notice_front_result = mysqli_query($conn, "SELECT * FROM notice_board_items WHERE status='Active' ORDER BY notice_date DESC, sort_order ASC, id DESC");
    if ($notice_front_result) {
        while ($notice_front_row = mysqli_fetch_assoc($notice_front_result)) {
            $category = $notice_front_row['category'] ?? 'latest';
            if (isset($notice_front_items[$category]) && count($notice_front_items[$category]) < 5) {
                $notice_front_items[$category][] = $notice_front_row;
            }
        }
    }
}

/* Brand Slider */
if (!function_exists('brand_front_e')) {
    function brand_front_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$brand_front_items = [];
$brandQuery = mysqli_query($conn, "SELECT logo_image, website_url FROM homepage_brand_slider WHERE status = 'Active' ORDER BY sort_order ASC, id ASC");
if ($brandQuery) {
    while ($brandRow = mysqli_fetch_assoc($brandQuery)) {
        $brand_front_items[] = $brandRow;
    }
}


/* ---------- Welcome banner + Academic snapshot (the logged-in student's own data) ---------- */
$sdStudent = null;
$sdT = ['semesters' => [], 'completed' => 0, 'credits_earned' => 0, 'cgpa' => 0, 'letter' => '-'];
$sdTotalSem = 0;
$sdTotalCredits = 0.0;
try {
    $sdStudent = nxr_current_student();
    if ($sdStudent) {
        $sdT = nxr_transcript((int)$sdStudent['id'], 0, $nxrLang);
        $sdTotalSem = (int)(nxr_q("SELECT COUNT(*) AS n FROM department_curriculum_semesters WHERE department_id = ? AND program = ?",
            'ss', [$sdStudent['department_id'], $sdStudent['program']])[0]['n'] ?? 0);
        $sdTotalCredits = (float)(nxr_q("SELECT COALESCE(SUM(m.credits), 0) AS c FROM department_semester_courses m
            JOIN department_curriculum_semesters s ON s.department_id = m.department_id AND s.semester_key = m.semester_key
            WHERE s.department_id = ? AND s.program = ?", 'ss', [$sdStudent['department_id'], $sdStudent['program']])[0]['c'] ?? 0);
    }
} catch (Throwable $e) {
    error_log('[student-dashboard] ' . $e->getMessage());
}
$sdName = $sdStudent['full_name'] ?? ($student_name !== '' ? $student_name : '');
$sdFirst = trim(explode(' ', trim($sdName))[0] ?? '');
$sdLevel = (($sdStudent['level'] ?? 'UG') === 'PG') ? 'PG' : 'UG';
$sdSems = $sdT['semesters'];
$sdLast = $sdSems ? $sdSems[count($sdSems) - 1] : null;
$sdPrev = count($sdSems) > 1 ? $sdSems[count($sdSems) - 2] : null;
$sdTrend = !$sdLast ? '' : (!$sdPrev ? 'first' : ($sdLast['gpa'] > $sdPrev['gpa'] ? 'up' : ($sdLast['gpa'] < $sdPrev['gpa'] ? 'down' : 'same')));
$sdCgpa = (float)$sdT['cgpa'];
$sdRing = 2 * M_PI * 54;
$sdSemPct = $sdTotalSem > 0 ? min(100, round($sdT['completed'] / $sdTotalSem * 100)) : 0;
$sdCrPct = $sdTotalCredits > 0 ? min(100, round($sdT['credits_earned'] / $sdTotalCredits * 100)) : 0;

/* GPA line chart points (SVG 600 x 230) */
$sdChart = [];
if ($sdSems) {
    $sdMin = min(2.0, min(array_column($sdSems, 'gpa')));
    $sdMin = floor($sdMin * 2) / 2;
    $sdW = 600; $sdH = 300; $sdPadL = 40; $sdPadR = 20; $sdPadT = 24; $sdPadB = 36;
    $sdN = count($sdSems);
    foreach ($sdSems as $i => $sm) {
        $x = $sdN === 1 ? ($sdPadL + ($sdW - $sdPadL - $sdPadR) / 2) : $sdPadL + $i * (($sdW - $sdPadL - $sdPadR) / ($sdN - 1));
        $y = $sdPadT + (1 - (($sm['gpa'] - $sdMin) / (4 - $sdMin))) * ($sdH - $sdPadT - $sdPadB);
        $sdChart[] = ['x' => round($x, 1), 'y' => round($y, 1), 'gpa' => $sm['gpa'], 'label' => $sdLevel . '-' . $sm['semester_no']];
    }
    $sdGrid = [];
    for ($g = $sdMin; $g <= 4.0001; $g += 0.5) {
        $sdGrid[] = ['v' => $g, 'y' => round($sdPadT + (1 - (($g - $sdMin) / (4 - $sdMin))) * ($sdH - $sdPadT - $sdPadB), 1)];
    }
}

?>
<!DOCTYPE html>
<html lang="<?= nxr_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= nxr_h(nxr_t('university_name')) ?> | <?= nxr_h(nxr_t('page_title_dashboard')) ?></title>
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
    <link rel="stylesheet" href="assets/css/student-profile.css">

    <style>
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
    /* ===== Student dashboard: welcome banner + academic snapshot ===== */
    .sd-welcome-wrap{position:relative;z-index:5;margin-top:-80px}
    .sd-welcome{background:#fff;border-radius:24px;box-shadow:0 24px 60px rgba(17,24,39,.14);padding:30px 34px;display:flex;align-items:center;gap:28px;flex-wrap:wrap}
    .sd-avatar{width:96px;height:96px;border-radius:50%;object-fit:cover;flex:0 0 auto;border:4px solid #fff;box-shadow:0 0 0 3px #890c25;background:#fbeef1;display:flex;align-items:center;justify-content:center;color:#890c25;font-size:34px;font-weight:700}
    .sd-hello{flex:1 1 320px;min-width:0}
    .sd-hello h3{margin:0 0 6px;font-size:30px;line-height:1.2}
    .sd-hello p{margin:0 0 12px;color:#5d6677;font-size:16px}
    .sd-chips{display:flex;gap:8px;flex-wrap:wrap}
    .sd-chip{display:inline-flex;align-items:center;gap:7px;background:#f4f5f8;border-radius:999px;padding:6px 13px;font-size:14px;font-weight:600;color:#1c2230}
    .sd-chip i{color:#890c25}
    .sd-quick{flex:0 0 100%;display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;margin-top:6px;padding-top:22px;border-top:1px solid #eceef3}
    .sd-qbtn{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;width:100%;height:92px;padding:0 6px;line-height:1.25;border-radius:18px;border:1px solid #eceef3;background:#fff;color:#1c2230;font-weight:600;font-size:14px;text-align:center;transition:all .2s}
    .sd-qbtn i{font-size:22px;color:#890c25;transition:color .2s}
    .sd-qbtn:hover{background:#890c25;border-color:#890c25;color:#fff;transform:translateY(-3px)}
    .sd-qbtn:hover i{color:#fff}

    .sd-snap{position:relative;padding:110px 0;background-size:cover;background-position:center;overflow:hidden}
    .sd-snap:before{content:"";position:absolute;inset:0;background:linear-gradient(135deg,rgba(18,10,16,.88),rgba(110,10,32,.78))}
    .sd-snap .container{position:relative;z-index:1}
    .sd-snap-head{text-align:center;color:#fff;margin-bottom:46px}
    .sd-snap-head h2{color:#fff;margin:0 0 10px}
    .sd-snap-head p{color:rgba(255,255,255,.78);margin:0;font-size:17px}
    .sd-glass{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.18);border-radius:22px;backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);color:#fff;height:100%}
    .sd-cgpa{padding:30px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}
    .sd-ring{position:relative;width:170px;height:170px}
    .sd-ring svg{transform:rotate(-90deg)}
    .sd-ring .val{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
    .sd-ring .val b{font-size:44px;line-height:1;font-weight:700}
    .sd-ring .val small{opacity:.7;font-size:14px;margin-top:4px}
    .sd-cgpa .lbl{margin-top:16px;font-size:13px;letter-spacing:.12em;text-transform:uppercase;opacity:.78;font-weight:600}
    .sd-cgpa .grade{margin-top:8px;display:inline-block;background:#fff;color:#890c25;border-radius:999px;padding:3px 16px;font-weight:700}
    .sd-stats{display:grid;gap:16px;height:100%}
    .sd-stat{padding:20px 22px}
    .sd-stat .lbl{font-size:13px;letter-spacing:.1em;text-transform:uppercase;opacity:.75;font-weight:600}
    .sd-stat .num{font-size:30px;font-weight:700;margin:6px 0 10px}
    .sd-stat .num small{font-size:16px;opacity:.7;font-weight:500}
    .sd-bar{height:8px;border-radius:999px;background:rgba(255,255,255,.18);overflow:hidden}
    .sd-bar span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#ffb4c2,#fff)}
    .sd-trend{display:inline-flex;align-items:center;gap:6px;font-size:14px;opacity:.9}
    .sd-trend.up i{color:#7ee2a8} .sd-trend.down i{color:#ffb4a8}
    .sd-chart{padding:24px 24px 14px;display:flex;flex-direction:column;justify-content:center}
    .sd-chart h5{color:#fff;margin:0 0 10px;font-size:18px}
    .sd-chart svg{width:100%;height:auto;display:block}
    .sd-chart .gl{stroke:rgba(255,255,255,.14);stroke-width:1}
    .sd-chart .gt{fill:rgba(255,255,255,.6);font-size:12px}
    .sd-chart .xt{fill:rgba(255,255,255,.75);font-size:12px;text-anchor:middle}
    .sd-chart .vt{fill:#fff;font-size:12px;font-weight:700;text-anchor:middle}
    .sd-snap-cta{text-align:center;margin-top:40px}
    .sd-empty{padding:50px 20px;text-align:center;color:#fff;font-size:18px}
    .sd-empty i{display:block;font-size:40px;margin-bottom:14px;opacity:.7}
    @media (max-width:991px){.sd-welcome-wrap{margin-top:30px}.sd-welcome{padding:24px}.sd-quick{width:100%}.sd-qbtn{flex:1 1 90px}}
    @media (max-width:575px){.sd-hello h3{font-size:24px}.sd-snap{padding:70px 0}}

    /* Theme Logo Filter */
        .header__logo img,
        .header__logo--link img {
            filter: none !important;
            -webkit-filter: none !important;
            opacity: 1 !important;
            visibility: visible !important;
        }
    </style>
</head>

<body>
    <!-- header area start -->
    <header class="header header__sticky v__1">
      <div class="container-fluid">
        <div class="row">
          <div class="col-xl-12">
            <div class="header__wrapper">

              <!-- Logo -->
              <div class="header__logo">
                <a href="student-dashboard.php" class="header__logo--link">
                  <img id="siteLogo" src="assets/images/logo/logo.png" alt="nexora" style="width: 160px; height: 90px;">
                </a>
              </div>

              <!-- Menu -->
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
                      <img alt="bar" src="assets/images/icon/bar__line.svg"/>
                    </div>
                  </div>
                </div>
              </div>  
            </div>
          </div>
        </div>
      </div>
    </header>
    <!-- header area end -->


    <!-- hero slider start -->
    <div class="rts-hero-slider rt-relative v_2">
        <div class="rts-hero-slider-active swiper swiper-data" data-swiper='{
            "slidesPerView":1,
            "effect":"fade",
            "loop":false,
            "speed":1000,
            "navigation":{"nextEl":".rt-next","prevEl":".rt-prev"},
            "autoplay":{"delay":"7000"}
        }'>
            <div class="swiper-wrapper">
                <?php foreach ($slides as $slide) { ?>
                <div class="swiper-slide">
                    <div class="rts-slider-height rts-slider-overlay rt-relative">
                        <div class="rts-slider-bg"
                             data-background="<?php echo htmlspecialchars($slide['bg_image']); ?>"
                             style="background-image: url('<?php echo htmlspecialchars($slide['bg_image']); ?>');"></div>
                        <div class="container">
                            <div class="row justify-content-center">
                                <div class="col-lg-6 col-xl-6 col-md-8 col-sm-9">
                                    <div class="rts-slider">
                                        <div class="rts-slider-content">
                                            <h6 class="rts-subtitle">
                                                <img src="assets/images/icon/e-cap.svg" alt="education hat">
                                                <?php echo htmlspecialchars($slide['subtitle']); ?>
                                            </h6>
                                            <h1 class="rts-slider-title">
                                                <?php echo nl2br(htmlspecialchars($slide['title'])); ?>
                                            </h1>
                                            <p class="rts-slider-desc text-center mx-auto">
                                                <?php echo htmlspecialchars($slide['description']); ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php } ?>
            </div>
            <div class="rts-slider-arrow">
                <div class="rt-slider-btn rt-next">
                    <i class="fa-regular fa-arrow-left"></i>
                </div>
                <div class="rt-slider-btn rt-prev">
                    <i class="fa-regular fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </div>
    <!-- hero slider end -->


    <!-- welcome banner (student's own data) -->
    <section class="sd-welcome-wrap">
        <div class="container">
            <div class="sd-welcome">
                <?php if (!empty($sdStudent['image'])): ?>
                    <img class="sd-avatar" src="<?= nxr_h($sdStudent['image']) ?>" alt="<?= nxr_h($sdName) ?>">
                <?php else: ?>
                    <div class="sd-avatar"><?= nxr_h(strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($sdName !== '' ? $sdName : '?')), 0, 2))))) ?></div>
                <?php endif; ?>
                <div class="sd-hello">
                    <h3><?= nxr_h(strtr(nxr_t('welcome_back', 'Welcome back, {name}'), ['{name}' => $sdFirst])) ?> 👋</h3>
                    <p><?= nxr_h(nxr_t('welcome_sub')) ?></p>
                    <?php if ($sdStudent): ?>
                    <div class="sd-chips">
                        <span class="sd-chip"><i class="fa-solid fa-id-card"></i> <?= nxr_h($sdStudent['student_id']) ?></span>
                        <span class="sd-chip"><i class="fa-solid fa-graduation-cap"></i> <?= nxr_h(nxr_program_label($sdStudent['department_id'], $sdStudent['program'], $nxrLang)) ?></span>
                        <?php if (!empty($sdStudent['batch'])): ?><span class="sd-chip"><i class="fa-solid fa-calendar"></i> <?= nxr_h(nxr_tv($sdStudent['batch'])) ?></span><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="sd-quick">
                    <a class="sd-qbtn" href="student-profile.php"><i class="fa-solid fa-user"></i><?= nxr_h(nxr_t('quick_profile')) ?></a>
                    <a class="sd-qbtn" href="student-results.php"><i class="fa-solid fa-chart-column"></i><?= nxr_h(nxr_t('quick_results')) ?></a>
                    <a class="sd-qbtn" href="student-notice.php"><i class="fa-solid fa-bullhorn"></i><?= nxr_h(nxr_t('quick_notices')) ?></a>
                    <a class="sd-qbtn" href="course-enrollment.php"><i class="fa-solid fa-book-open-reader"></i><?= nxr_h(nxr_t('quick_enroll', 'Enrollment')) ?></a>
                    <a class="sd-qbtn" href="student-fees.php"><i class="fa-solid fa-money-bill-wave"></i><?= nxr_h(nxr_t('quick_fees', 'Fees')) ?></a>
                    <a class="sd-qbtn" href="academic-schedule.php"><i class="fa-solid fa-calendar-days"></i><?= nxr_h(nxr_t('quick_schedule', 'Schedule')) ?></a>
                </div>
            </div>
        </div>
    </section>
    <!-- welcome banner end -->



    <!-- academic snapshot (student's own published results) -->
    <section class="sd-snap rts-scholarship-bg"<?php if (!empty($scholarship_background_image)): ?> style="background-image:url('<?= nxr_h($scholarship_background_image) ?>');"<?php endif; ?>>
        <div class="container">
            <div class="sd-snap-head">
                <h2 class="rts-section-title"><?= nxr_h(nxr_t('snap_title')) ?></h2>
                <p><?= nxr_h(nxr_t('snap_sub')) ?></p>
            </div>

            <?php if (!$sdSems): ?>
                <div class="sd-glass sd-empty"><i class="fa-regular fa-hourglass-half"></i><?= nxr_h(nxr_t('snap_empty')) ?></div>
            <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-3 col-md-6">
                    <div class="sd-glass sd-cgpa">
                        <div class="sd-ring">
                            <svg width="170" height="170" viewBox="0 0 120 120" aria-hidden="true">
                                <circle cx="60" cy="60" r="54" fill="none" stroke="rgba(255,255,255,.18)" stroke-width="9"/>
                                <circle cx="60" cy="60" r="54" fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round"
                                        stroke-dasharray="<?= round($sdRing, 2) ?>" stroke-dashoffset="<?= round($sdRing * (1 - min(4, $sdCgpa) / 4), 2) ?>"/>
                            </svg>
                            <div class="val"><b><?= number_format($sdCgpa, 2) ?></b><small>/ 4.00</small></div>
                        </div>
                        <div class="lbl"><?= nxr_h(nxr_t('snap_cgpa')) ?></div>
                        <span class="grade"><?= nxr_h($sdT['letter']) ?></span>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="sd-stats">
                        <div class="sd-glass sd-stat">
                            <div class="lbl"><?= nxr_h(nxr_t('snap_semesters')) ?></div>
                            <div class="num"><?= (int)$sdT['completed'] ?><?php if ($sdTotalSem): ?> <small><?= nxr_h(nxr_t('snap_of')) ?> <?= (int)$sdTotalSem ?></small><?php endif; ?></div>
                            <div class="sd-bar"><span style="width:<?= (int)$sdSemPct ?>%"></span></div>
                        </div>
                        <div class="sd-glass sd-stat">
                            <div class="lbl"><?= nxr_h(nxr_t('snap_credits')) ?></div>
                            <div class="num"><?= nxr_fmt_credit((float)$sdT['credits_earned']) ?><?php if ($sdTotalCredits > 0): ?> <small><?= nxr_h(nxr_t('snap_of')) ?> <?= nxr_fmt_credit($sdTotalCredits) ?></small><?php endif; ?></div>
                            <div class="sd-bar"><span style="width:<?= (int)$sdCrPct ?>%"></span></div>
                        </div>
                        <div class="sd-glass sd-stat">
                            <div class="lbl"><?= nxr_h(nxr_t('snap_last_gpa')) ?> · <?= nxr_h($sdLevel . '-' . $sdLast['semester_no']) ?></div>
                            <div class="num"><?= number_format($sdLast['gpa'], 2) ?></div>
                            <span class="sd-trend <?= nxr_h($sdTrend) ?>">
                                <i class="fa-solid <?= $sdTrend === 'up' ? 'fa-arrow-trend-up' : ($sdTrend === 'down' ? 'fa-arrow-trend-down' : 'fa-minus') ?>"></i>
                                <?= nxr_h(nxr_t($sdTrend === 'up' ? 'snap_up' : ($sdTrend === 'down' ? 'snap_down' : ($sdTrend === 'same' ? 'snap_same' : 'snap_first')))) ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="sd-glass sd-chart">
                        <h5><?= nxr_h(nxr_t('snap_chart')) ?></h5>
                        <svg viewBox="0 0 600 300" role="img" aria-label="<?= nxr_h(nxr_t('snap_chart')) ?>">
                            <defs>
                                <linearGradient id="sdArea" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0" stop-color="#fff" stop-opacity=".35"/>
                                    <stop offset="1" stop-color="#fff" stop-opacity="0"/>
                                </linearGradient>
                            </defs>
                            <?php foreach ($sdGrid as $g): ?>
                                <line class="gl" x1="40" x2="580" y1="<?= $g['y'] ?>" y2="<?= $g['y'] ?>"/>
                                <text class="gt" x="4" y="<?= $g['y'] + 4 ?>"><?= number_format($g['v'], 1) ?></text>
                            <?php endforeach; ?>
                            <?php
                                $sdPts = implode(' ', array_map(fn($p) => $p['x'] . ',' . $p['y'], $sdChart));
                                $sdBase = 300 - 36;
                            ?>
                            <?php if (count($sdChart) > 1): ?>
                                <polygon fill="url(#sdArea)" points="<?= $sdChart[0]['x'] ?>,<?= $sdBase ?> <?= $sdPts ?> <?= end($sdChart)['x'] ?>,<?= $sdBase ?>"/>
                                <polyline fill="none" stroke="#fff" stroke-width="3" stroke-linejoin="round" stroke-linecap="round" points="<?= $sdPts ?>"/>
                            <?php endif; ?>
                            <?php foreach ($sdChart as $p): ?>
                                <circle cx="<?= $p['x'] ?>" cy="<?= $p['y'] ?>" r="5.5" fill="#890c25" stroke="#fff" stroke-width="3"/>
                                <text class="vt" x="<?= $p['x'] ?>" y="<?= $p['y'] - 12 ?>"><?= number_format($p['gpa'], 2) ?></text>
                                <text class="xt" x="<?= $p['x'] ?>" y="292"><?= nxr_h($p['label']) ?></text>
                            <?php endforeach; ?>
                        </svg>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="sd-snap-cta">
                <a href="student-results.php" class="rts-theme-btn btn-arrow">
                    <b><?= nxr_h(nxr_t('snap_view')) ?></b>
                    <span><i class="fa fa-arrow-right"></i></span>
                </a>
            </div>
        </div>
    </section>
    <!-- academic snapshot end -->


    <!-- DYNAMIC ALUMNI EVENT + NOTICE BOARD START -->
    <section class="rts-notice rts-section-padding rts-section-padding">
        <div class="container">
            <div class="row gy-5 gy-lg-0 justify-content-md-center">
                <!-- LEFT COLUMN: ALUMNI EVENT -->
                <?php if (!empty($alumni_front_active)): ?>
                <div class="col-md-11 col-lg-7">
                    <div class="rts-event-section">
                        <h4 class="rts-section-title mb--25">
                            <?= htmlspecialchars(hp_t('alumni_event', 'Alumni Event'), ENT_QUOTES, 'UTF-8') ?>
                        </h4>

                        <div class="rts-event-section-content">
                            <ul class="list-unstyled rts-counter">
                                <?php foreach ($alumni_front_items as $event):

                                    $eventTitle = alumni_front_value(
                                        $event, 'title', $alumni_front_lang, ''
                                    );

                                    $eventLocation = alumni_front_value(
                                        $event, 'location', $alumni_front_lang, ''
                                    );

                                    $eventDate = '';

                                    if (!empty($event['event_date'])) {
                                        $eventTimestamp = strtotime($event['event_date']);

                                        if ($eventTimestamp !== false) {
                                            $eventDate = date('F j, Y', $eventTimestamp);
                                        }
                                    }

                                    $eventTime = $event['event_time'] ?? '';
                                    $eventHref = '';

                                ?>

                                <li class="single-event">

                                    <div class="single-event-counter">
                                        <div class="count-number rt-clip-text"></div>
                                    </div>

                                    <div class="single-event-content">
                                        <h5 class="event-title">
                                            <?php if ($eventHref !== ''): ?>

                                                <a href="<?= alumni_front_e($eventHref) ?>">
                                                    <?= alumni_front_e($eventTitle) ?>
                                                </a>

                                            <?php else: ?>
                                                <?= alumni_front_e($eventTitle) ?>
                                            <?php endif; ?>
                                        </h5>

                                        <div class="single-event-content-meta">
                                            <div class="event-date">
                                                <span>
                                                    <i class="fal fa-calendar"></i>
                                                </span>

                                                <span>
                                                    <?= alumni_front_e($eventDate) ?>
                                                </span>
                                            </div>

                                            <?php if ($eventTime !== ''): ?>
                                            <div class="event-time">
                                                <span>
                                                    <i class="fa-sharp fa-thin fa-clock"></i>
                                                </span>

                                                <span>
                                                    <?= alumni_front_e($eventTime) ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>

                                            <?php if ($eventLocation !== ''): ?>
                                            <div class="event-place">
                                                <span>
                                                    <i class="fa-sharp fa-thin fa-location-dot"></i>
                                                </span>

                                                <span>
                                                    <?= alumni_front_e($eventLocation) ?>
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- RIGHT COLUMN: NOTICE BOARD -->
                <?php if (!empty($notice_front_active)): ?>
                <div class="col-md-11 col-lg-5">
                    <div class="rts-notice-section">
                        <div class="rts-section rt-between pb--25 rts-border-bottom-2">
                            <h4 class="rts-section-title">
                                <?= notice_front_e($notice_front_title) ?>
                            </h4>

                            <a href="student-notice.php" class="rts-arrow">
                                <?= notice_front_e(hp_t('view_all', 'View All')) ?>
                                <span>
                                    <i class="fa-sharp fa-regular fa-arrow-right"></i>
                                </span>
                            </a>
                        </div>

                        <div class="rts-tab">
                            <ul class="nav nav-pills pb--30" id="pills-tab" role="tablist">
                                <?php
                                $noticeCategories = ['latest', 'exam', 'admission'];

                                foreach ($noticeCategories as $index => $category):
                                ?>

                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?= $index === 0 ? 'active' : '' ?>"
                                        id="pills-<?= $category ?>-tab"
                                        data-bs-toggle="pill"
                                        data-bs-target="#pills-<?= $category ?>"
                                        type="button"
                                        role="tab"
                                        aria-controls="pills-<?= $category ?>"
                                        aria-selected="<?= $index === 0 ? 'true' : 'false' ?>">

                                        <?= notice_front_e(
                                            hp_t('tab_' . $category, ucfirst($category))
                                        ) ?>

                                    </button>
                                </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="tab-content" id="pills-tabContent">
                                <?php foreach ($noticeCategories as $index => $noticeCategory):
                                    $categoryItems = $notice_front_items[$noticeCategory] ?? [];

                                ?>

                                <div class="tab-pane fade <?= $index === 0 ? 'show active' : '' ?>"
                                    id="pills-<?= $noticeCategory ?>"
                                    role="tabpanel"
                                    aria-labelledby="pills-<?= $noticeCategory ?>-tab"
                                    tabindex="0">

                                    <ul class="list-unstyled notice-content-box">

                                        <?php foreach ($categoryItems as $noticeItem):

                                            $noticeTitle = notice_front_value(
                                                $noticeItem,
                                                'title',
                                                $notice_front_lang,
                                                ''
                                            );

                                            $noticeDescription = notice_front_value(
                                                $noticeItem,
                                                'description',
                                                $notice_front_lang,
                                                ''
                                            );

                                            $noticeTimestamp = !empty($noticeItem['notice_date'])
                                                ? strtotime($noticeItem['notice_date'])
                                                : false;

                                            $noticeDay = $noticeTimestamp !== false
                                                ? date('d', $noticeTimestamp)
                                                : '';

                                            $noticeMonth = $noticeTimestamp !== false
                                                ? date('M', $noticeTimestamp)
                                                : '';

                                            $noticeUrl = trim(
                                                $noticeItem['detail_url'] ?? ''
                                            ) ?: 'notice-details.php';
                                            $noticeUrl = preg_replace('~^notice-details\.php~', 'student-notice.php', $noticeUrl);

                                        ?>

                                        <li class="single-notice">
                                            <div class="single-notice-item">
                                                <div class="notice-date">
                                                    <?= notice_front_e($noticeDay) ?>
                                                    <span>
                                                        <?= notice_front_e($noticeMonth) ?>
                                                    </span>
                                                </div>

                                                <div class="notice-content">
                                                    <p>
                                                        <a href="<?= notice_front_e($noticeUrl) ?>">
                                                            <?= notice_front_e($noticeTitle) ?>
                                                        </a>
                                                    </p>
                                                </div>
                                            </div>
                                        </li>
                                        <?php endforeach; ?>

                                        <?php if (empty($categoryItems)): ?>
                                        <li class="single-notice">
                                            <div class="single-notice-item">
                                                <div class="notice-content">
                                                    <p class="text-muted mb-0">
                                                        <?= notice_front_e(
                                                            hp_t('no_notice', 'No notices available.')
                                                        ) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <!-- DYNAMIC ALUMNI EVENT + NOTICE BOARD END -->

    <!-- Brand Slider Start -->
    <?php if (!empty($brand_front_items)): ?>
    <div class="rts-brand v_1 pb--120">
        <div class="container">
            <div class="row justify-content-md-center">
                <div class="col-lg-12 col-md-11">
                    <div class="rts-brand-slider swiper swiper-data" data-swiper='{
                        "slidesPerView":6,
                        "loop":true,
                        "autoplay":{"delay":"3000"},
                        "breakpoints":{
                            "320":{"slidesPerView":3,"centeredSlides":true},
                            "575":{"slidesPerView":4,"centeredSlides":true},
                            "768":{"slidesPerView":5,"centeredSlides":true},
                            "991":{"slidesPerView":6,"centeredSlides":true},
                            "1201":{"slidesPerView":6}
                        }
                    }'>
                        <div class="swiper-wrapper">
                            <?php foreach ($brand_front_items as $brand): ?>
                                <?php $brandUrl = trim($brand['website_url'] ?? ''); ?>
                                <div class="swiper-slide">
                                    <div class="single-brand-logo">
                                        <?php if ($brandUrl !== ''): ?>
                                            <a href="<?= brand_front_e($brandUrl) ?>" target="_blank" rel="noopener noreferrer">
                                                <img src="<?= brand_front_e($brand['logo_image']) ?>" alt="Partner logo" loading="lazy">
                                            </a>
                                        <?php else: ?>
                                            <div>
                                                <img src="<?= brand_front_e($brand['logo_image']) ?>" alt="Partner logo" loading="lazy">
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- Brand Slider End -->

    <!-- Newsletter (admin > Subscribers > Newsletter box) -->
    <?php if ($hp_newsletter_on): ?>
    <div class="rts-newsletter v_1 rts-cta-background" id="newsletter">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="rts-newsletter-box" style="background-image: url('<?= hp_e($hp_newsletter_bg) ?>');">
                        <div class="rts-newsletter-box-content">
                            <h4 class="newsletter-title"><?= hp_e($hp_newsletter_title) ?></h4>
                            <div class="newsletter-form w-530">
                                <?php echo $newsletter_msg; ?>
                                <form action="student-dashboard.php#newsletter" method="POST">
                                    <input type="hidden" name="source_page" value="student_dashboard">
                                    <input type="email" name="subscription" id="subscription" placeholder="<?= hp_e($hp_newsletter_placeholder) ?>" maxlength="190" required>
                                    <button type="submit" name="newsletter_subscribe" class="rts-nbg-btn btn-arrow">
                                        <span><?= hp_e($hp_newsletter_button) ?></span>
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

        <!-- mobile menu area start -->
        <div class="mobile-menu-main">
    <nav class="mobile-menu">
        <ul class="mainmenu metismenu" id="mobile-menu-active">
            <li>
                <a class="mobile-menu-link" href="student-dashboard.php">
                    <i class="fa-solid fa-house"></i>
                    <span><?= nxr_h(nxr_t('nav_home')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-profile.php">
                    <i class="fa-solid fa-user"></i>
                    <span><?= nxr_h(nxr_t('nav_about')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-results.php">
                    <i class="fa-solid fa-chart-column"></i>
                    <span><?= nxr_h(nxr_t('nav_results')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="student-notice.php">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= nxr_h(nxr_t('nav_notice')) ?></span>
                </a>
            </li>
            <li>
                <a class="mobile-menu-link" href="logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span><?= nxr_h(nxr_t('nav_logout')) ?></span>
                </a>
            </li>
        </ul>
    </nav>
</div>
</div>

    <div class="search-input-area">
        <div class="container">
            <div class="search-input-inner">
                <div class="input-div">
                    <input class="search-input autocomplete ui-autocomplete-input" type="text" placeholder="<?= nxr_h(nxr_t('search_placeholder')) ?>" autocomplete="off">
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
  /* Language links reload the page with ?lang=xx; stop other click handlers from cancelling them. */
  document.addEventListener("click", function (e) {
    var a = e.target.closest ? e.target.closest(".nx-lang-link") : null;
    if (!a) return;
    e.preventDefault(); e.stopImmediatePropagation();
    window.location.href = a.getAttribute("href");
  }, true);
  (function () { var y = document.getElementById("year"); if (y) y.textContent = new Date().getFullYear(); })();
</script>

<script>
(function () {
    var logo = document.getElementById('siteLogo');
    if (!logo) return;

    var whiteLogo = 'assets/images/logo/logo.png';       
    var colorLogo = 'assets/images/logo/logo-color.png';  

    // colorful logo age thekei load kore rakhi, jate swap e blink na kore
    new Image().src = colorLogo;

    function updateLogo() {
        var scrolled = window.pageYOffset || document.documentElement.scrollTop;
        var wanted = scrolled > 80 ? colorLogo : whiteLogo;
        if (logo.getAttribute('src') !== wanted) {
            logo.setAttribute('src', wanted);
        }
    }

    window.addEventListener('scroll', updateLogo, { passive: true });
    updateLogo();
})();
</script>
</body>

</html>