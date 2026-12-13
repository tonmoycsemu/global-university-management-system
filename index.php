<?php

header('Content-Type: text/html; charset=UTF-8');
include("admin/config.php");

// UTF-8 Support
mysqli_set_charset($conn, "utf8mb4");

include("includes/language.php");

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

/* DECOR IMAGES (Campus History line + Apply Now shapes). Managed in admin/web-home.php, files in uploads/decor/ */
$hp_decor_defaults = [
    'campus_line' => 'uploads/decor/bg-line.svg',
    'apply_1'     => 'uploads/decor/01.png',
    'apply_2'     => 'uploads/decor/02.png',
    'apply_3'     => 'uploads/decor/03.png',
    'apply_4'     => 'uploads/decor/04.png',
    'testi_quote' => 'assets/images/testimonial/quote.svg',
    'testi_play'  => 'assets/images/icon/video-btn.svg',
    'campus_play_round' => 'assets/images/icon/play-round.svg',
    'campus_play_icon'  => 'assets/images/icon/play-icon.svg',
];
$hp_decor = [];
foreach ($hp_decor_defaults as $hp_k => $hp_p) $hp_decor[$hp_k] = ['image' => $hp_p, 'on' => true];
foreach (hp_rows($conn, "SELECT slot_key, image, status FROM home_decor_images") as $hp_r) {
    $hp_k = $hp_r['slot_key'];
    if (!isset($hp_decor[$hp_k])) continue;
    if (trim((string)$hp_r['image']) !== '') $hp_decor[$hp_k]['image'] = $hp_r['image'];
    $hp_decor[$hp_k]['on'] = ($hp_r['status'] ?? 'Active') === 'Active';
}
if (!function_exists('hp_decor_src')) {
    function hp_decor_src($key)
    {
        global $hp_decor;
        if (empty($hp_decor[$key]['on'])) return '';
        $p = (string)$hp_decor[$key]['image'];
        if ($p === '' || strpos($p, '..') !== false) return '';
        $f = __DIR__ . '/' . $p;
        return is_file($f) ? $p . '?v=' . filemtime($f) : '';
    }
}
if (!function_exists('hp_decor_img')) {
    function hp_decor_img($key, $cls)
    {
        $src = hp_decor_src($key);
        return $src === '' ? '' : '<img class="' . hp_e($cls) . '" src="' . hp_e($src) . '" alt="" aria-hidden="true">';
    }
}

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

/* ---------- Newsletter ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["newsletter_subscribe"])) {
    $hp_email = trim((string)($_POST["subscription"] ?? ""));
    $hp_source = 'index';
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
    header('Location: index.php#newsletter');
    exit();
}
$hp_newsletter_key = $_SESSION['hp_newsletter'] ?? '';
unset($_SESSION['hp_newsletter']);
if ($hp_newsletter_key !== '' && isset($hp_msg_fallback[$hp_newsletter_key])) {
    $hp_text = isset($hp_messages[$hp_newsletter_key]) ? hp_pick($hp_messages[$hp_newsletter_key], 'text', $hp_lang, $hp_msg_fallback[$hp_newsletter_key]) : $hp_msg_fallback[$hp_newsletter_key];
    $hp_class = in_array($hp_newsletter_key, ['success', 'resubscribed'], true) ? 'alert-success' : ($hp_newsletter_key === 'already' ? 'alert-warning' : 'alert-danger');
    $newsletter_msg = '<div class="alert ' . $hp_class . ' mt-3">' . hp_e($hp_text) . '</div>';
}

/* ---------- Application form ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["apply_now_submit"])) {
    $hp_f = [];
    foreach (['fname' => 100, 'lname' => 100, 'email' => 190, 'phone' => 40, 'address' => 255, 'city' => 100, 'country' => 100, 'zip' => 20, 'apply_date' => 40, 'subject' => 190, 'msg' => 5000] as $hp_k => $hp_max) {
        $hp_v = trim((string)($_POST[$hp_k] ?? ''));
        $hp_f[$hp_k] = function_exists('mb_substr') ? mb_substr($hp_v, 0, $hp_max, 'UTF-8') : substr($hp_v, 0, $hp_max);
    }
    if ($hp_f['fname'] === "" || $hp_f['lname'] === "" || $hp_f['email'] === "" || $hp_f['phone'] === "" ||
        $hp_f['address'] === "" || $hp_f['city'] === "" || $hp_f['country'] === "" || $hp_f['zip'] === "" || $hp_f['apply_date'] === "") {
        $apply_message = '<div class="alert alert-danger mt-3">' . hp_e(hp_t('msg_apply_required', 'Please fill in all required fields.')) . '</div>';
    } elseif (!filter_var($hp_f['email'], FILTER_VALIDATE_EMAIL)) {
        $apply_message = '<div class="alert alert-danger mt-3">' . hp_e(hp_t('msg_apply_invalid_email', 'Please enter a valid email.')) . '</div>';
    } else {
        $hp_ok = false;
        try {
            $hp_stmt = mysqli_prepare($conn, "INSERT INTO student_applications
                (first_name, last_name, email, phone, address, city, country, zip_code, apply_date, subject, message, status, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'New', NOW())");
            mysqli_stmt_bind_param($hp_stmt, 'sssssssssss', $hp_f['fname'], $hp_f['lname'], $hp_f['email'], $hp_f['phone'], $hp_f['address'],
                $hp_f['city'], $hp_f['country'], $hp_f['zip'], $hp_f['apply_date'], $hp_f['subject'], $hp_f['msg']);
            $hp_ok = mysqli_stmt_execute($hp_stmt);
        } catch (Throwable $e) {
            $hp_ok = false;
        }
        $apply_message = $hp_ok
            ? '<div class="alert alert-success mt-3">' . hp_e(hp_t('msg_apply_success', 'Application submitted successfully.')) . '</div>'
            : '<div class="alert alert-danger mt-3">' . hp_e(hp_t('msg_apply_failed', 'Failed to submit application. Please try again.')) . '</div>';
    }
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

/* HOMEPAGE PROGRAM SECTION DATA BLOCK */

$program_section = [];
$program_section_items = [];

$program_settings_result = mysqli_query($conn, "SELECT * FROM program_section_settings WHERE id=1 AND status='Active' LIMIT 1");
if ($program_settings_result && mysqli_num_rows($program_settings_result) > 0) {
    $program_section = mysqli_fetch_assoc($program_settings_result);

    $program_items_result = mysqli_query($conn, "SELECT * FROM program_section_items WHERE status='Active' ORDER BY FIELD(layout_group,'left','middle','right'), sort_order ASC, id ASC");
    if ($program_items_result) {
        while ($program_item_row = mysqli_fetch_assoc($program_items_result)) {
            $program_section_items[$program_item_row['item_key']] = $program_item_row;
        }
    }
}

/* Common language variables and defaults to English. */
$program_lang_code = $current_lang ?? ($_SESSION['lang'] ?? ($_SESSION['language'] ?? 'en'));
$program_lang_code = in_array($program_lang_code, ['en','bn','fr','es','ru'], true) ? $program_lang_code : 'en';

function program_front_value($row, $field, $lang_code, $fallback = '') {
    $key = $field . '_' . $lang_code;
    if (isset($row[$key]) && trim((string)$row[$key]) !== '') {
        return $row[$key];
    }
    $english_key = $field . '_en';
    if (isset($row[$english_key]) && trim((string)$row[$english_key]) !== '') {
        return $row[$english_key];
    }
    return $fallback;
}

$program_section_title = program_front_value(
    $program_section,
    'section_title',
    $program_lang_code,
    hp_t('discover_program', 'Discover Our Program')
);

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

/* RESEARCH AREA FRONTEND DATA BLOCK */
$research_lang = strtolower(substr($current_lang ?? 'en', 0, 2));
if (!in_array($research_lang, ['en','bn','fr','es','ru'], true)) $research_lang = 'en';
if (!function_exists('research_front_value')) {
    function research_front_value($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') return $row[$key];
        $english = $field . '_en';
        return isset($row[$english]) && trim((string)$row[$english]) !== '' ? $row[$english] : $fallback;
    }
}
$research_section = [];
$research_topics = [];
$research_settings_result = mysqli_query($conn, "SELECT * FROM research_area_settings WHERE id=1 AND status='Active' LIMIT 1");
if ($research_settings_result && mysqli_num_rows($research_settings_result)) {
    $research_section = mysqli_fetch_assoc($research_settings_result);
    $research_topics_result = mysqli_query($conn, "SELECT * FROM research_area_topics WHERE status='Active' ORDER BY sort_order ASC,id ASC");
    if ($research_topics_result) while ($research_topic_row = mysqli_fetch_assoc($research_topics_result)) $research_topics[] = $research_topic_row;
}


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

/* HOMEPAGE TESTIMONIAL FRONTEND DATA BLOCK */
$testi_front_lang = strtolower(substr($current_lang ?? ($_SESSION['lang'] ?? 'en'), 0, 2));
if (!in_array($testi_front_lang, ['en','bn','fr','es','ru'], true)) $testi_front_lang = 'en';
if (!function_exists('testi_front_e')) {
    function testi_front_e($value) { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('testi_front_value')) {
    function testi_front_value($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') return $row[$key];
        $englishKey = $field . '_en';
        if (isset($row[$englishKey]) && trim((string)$row[$englishKey]) !== '') return $row[$englishKey];
        return $fallback;
    }
}
$testi_front_settings = null;
$testi_front_items = [];
$testi_front_settings_q = mysqli_query($conn, "SELECT * FROM testimonial_section_settings WHERE id=1 AND status='Active' LIMIT 1");
if ($testi_front_settings_q && mysqli_num_rows($testi_front_settings_q)) {
    $testi_front_settings = mysqli_fetch_assoc($testi_front_settings_q);
    $testi_front_items_q = mysqli_query($conn, "SELECT * FROM testimonial_items WHERE status='Active' ORDER BY sort_order ASC,id ASC");
    if ($testi_front_items_q) while ($testi_front_row = mysqli_fetch_assoc($testi_front_items_q)) $testi_front_items[] = $testi_front_row;
}
$testi_front_title = $testi_front_settings
    ? (trim((string)($testi_front_settings['title_'.$testi_front_lang] ?? '')) !== '' ? $testi_front_settings['title_'.$testi_front_lang] : ($testi_front_settings['title_en'] ?? (hp_t('student_feedback', 'Student Feedback'))))
    : (hp_t('student_feedback', 'Student Feedback'));
$testi_front_main_image = $testi_front_settings['main_image'] ?? 'assets/images/testimonial/testimonial-big.jpg';
$testi_front_video_url = trim((string)($testi_front_settings['video_url'] ?? ''));

/* HOMEPAGE BLOG DATA BLOCK */

$blog_front_lang = strtolower(substr((string)($current_lang ?? ($_SESSION['lang'] ?? 'en')), 0, 2));

if (!in_array($blog_front_lang, ['en', 'bn', 'fr', 'es', 'ru'], true)) {
    $blog_front_lang = 'en';
}

if (!function_exists('blog_front_value')) {
    function blog_front_value($row, $field, $language, $fallback = '') {
        $key = $field . '_' . $language;

        if (isset($row[$key]) && trim((string)$row[$key]) !== '') {
            return $row[$key];
        }

        $english_key = $field . '_en';

        if (isset($row[$english_key]) && trim((string)$row[$english_key]) !== '') {
            return $row[$english_key];
        }

        return $fallback;
    }
}

if (!function_exists('blog_front_e')) {
    function blog_front_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* "January 20, 2024" in the visitor's language. */
if (!function_exists('blog_front_date')) {
    function blog_front_date($value, $language) {
        $ts = strtotime((string)$value);
        if (!$ts) return '';

        $months = [
            'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'bn' => ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'],
            'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
            'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
            'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
        ];

        $day   = date('j', $ts);
        $month = ($months[$language] ?? $months['en'])[(int)date('n', $ts) - 1];
        $year  = date('Y', $ts);

        switch ($language) {
            case 'bn':
                return strtr($day . ' ' . $month . ' ' . $year, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
            case 'es':
                return $day . ' de ' . $month . ' de ' . $year;
            case 'fr':
            case 'ru':
                return $day . ' ' . $month . ' ' . $year;
            default:
                return $month . ' ' . $day . ', ' . $year;
        }
    }
}

/* Newest active Blog Page Post */
if (!function_exists('blog_front_latest_posts')) {
    function blog_front_latest_posts($conn, $limit) {
        $posts = [];
        $limit = max(1, (int)$limit);

        try {
            $res = mysqli_query(
                $conn,
                "SELECT id, title_en, title_bn, title_fr, title_es, title_ru, image, published_at
                 FROM blog_page_posts
                 WHERE status = 'Active'
                 ORDER BY published_at DESC, id ASC
                 LIMIT " . $limit
            );

            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $row['detail_url'] = 'blog-details.php?id=' . (int)$row['id'];

                if (trim((string)$row['image']) === '') {
                    $row['image'] = 'assets/images/blog/01.jpg';
                }

                $posts[] = $row;
            }
        } catch (Throwable $e) {
            return [];
        }

        return $posts;
    }
}

$blog_front_settings = null;
$blog_front_items = [];

/* Blog Section Settings */
try {
    $blog_settings_q = mysqli_query(
        $conn,
        "SELECT * FROM blog_section_settings
         WHERE id = 1 AND status = 'Active'
         LIMIT 1"
    );

    if ($blog_settings_q && mysqli_num_rows($blog_settings_q) > 0) {
        $blog_front_settings = mysqli_fetch_assoc($blog_settings_q);
    }
} catch (Throwable $e) {
    $blog_front_settings = null;
}

/* First post large, next three small */
if ($blog_front_settings) {
    $blog_front_items = blog_front_latest_posts($conn, 4);
}

$blog_front_title = $blog_front_settings
    ? blog_front_value($blog_front_settings, 'title', $blog_front_lang, 'Latest From Our Blogs')
    : '';

$blog_front_description = $blog_front_settings
    ? blog_front_value($blog_front_settings, 'description', $blog_front_lang, '')
    : '';

$blog_front_view_all_text = $blog_front_settings
    ? blog_front_value($blog_front_settings, 'view_all_text', $blog_front_lang, 'View All')
    : '';

$blog_front_view_all_url = trim((string)($blog_front_settings['view_all_url'] ?? ''));

if ($blog_front_view_all_url === '') {
    $blog_front_view_all_url = 'blog.php';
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


?>

<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexora University</title>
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

        /* ===============================
           DISCOVER OUR PROGRAM FINAL FIX
        ================================= */

        .rts-program .row.justify-content-center.g-0 {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: stretch !important;
        }

        .rts-program .row.justify-content-center.g-0 > .col-lg-4,
        .rts-program .row.justify-content-center.g-0 > .col-md-10 {
            display: flex !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .rts-program-single,
        .rts-program-single__content,
        .rts-program-hover {
            width: 100% !important;
            height: 100% !important;
        }

        /* left + right box */
        .rts-program-hover:not(.center-item) {
            min-height: 430px !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: center !important;
            text-align: center !important;
            padding: 55px 35px !important;
        }

        /* icon center */
        .rts-program-hover:not(.center-item) .icon {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            margin: 0 0 22px 0 !important;
        }

        /* title center */
        .rts-program-hover:not(.center-item) .program-link {
            display: block !important;
            text-align: center !important;
            margin: 0 0 14px 0 !important;
        }

        /* paragraph exact center */
        .rts-program-hover:not(.center-item) p {
            max-width: 320px !important;
            margin: 0 auto 24px auto !important;
            text-align: center !important;
            line-height: 1.6 !important;
        }

        /* button center */
        .rts-program-hover:not(.center-item) .about-btn {
            display: inline-flex !important;
            justify-content: center !important;
            align-items: center !important;
            margin: 0 auto !important;
            align-self: center !important;
            text-align: center !important;
        }

        /* middle red box */
        .rts-program-hover.center-item {
            min-height: 430px !important;
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            padding: 35px 40px !important;
        }

        .rts-program-hover.center-item ul {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .rts-program-hover.center-item ul li.single-program {
            min-height: 110px !important;
            display: flex !important;
            align-items: center !important;
            padding: 0 28px !important;
        }

        .rts-program-hover.center-item ul li.single-program .icon-box {
            flex: 0 0 72px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .rts-program-hover.center-item ul li.single-program a {
            display: block !important;
            margin: 0 !important;
            line-height: 1.3 !important;
        }

        /* text overflow protection */
        .rts-program-hover .program-link,
        .rts-program-hover p,
        .rts-program-hover .about-btn,
        .rts-program-hover.center-item ul li a {
            word-break: break-word !important;
            overflow-wrap: break-word !important;
        }

        /* desktop equal width */
        @media (min-width: 992px) {
            .rts-program .row.justify-content-center.g-0 > .col-lg-4 {
                flex: 0 0 33.333333% !important;
                max-width: 33.333333% !important;
            }
        }

        /* mobile/tablet */
        @media (max-width: 991px) {
            .rts-program-hover:not(.center-item),
            .rts-program-hover.center-item {
                min-height: auto !important;
            }

            .rts-program-hover:not(.center-item) {
                padding: 40px 25px !important;
            }

            .rts-program-hover.center-item {
                padding: 30px 25px !important;
            }
        }

        .header-search-fixed .header__logo img,
        .header-search-fixed .header__logo--link img {
            filter: none !important;
            -webkit-filter: none !important;
            mix-blend-mode: normal !important;
            opacity: 1 !important;
            visibility: visible !important;
        }
            </style>

    <style>
        /* Home blog section: posts come from the Blog page, so every picture is cut to the same shape. */
        #home-latest-blog .blog-thumb {
            display: block;
            overflow: hidden;
        }

        #home-latest-blog .blog-v-full .blog-thumb img {
            display: block;
            width: 100%;
            height: auto;
            aspect-ratio: 16 / 10;
            object-fit: cover;
        }

        #home-latest-blog .rts-blog-post:not(.blog-v-full) .blog-thumb {
            flex-shrink: 0;
        }

        #home-latest-blog .rts-blog-post:not(.blog-v-full) .blog-thumb img {
            display: block;
            width: 200px;
            max-width: 100%;
            height: 150px;
            object-fit: cover;
        }

        @media (max-width: 575px) {
            #home-latest-blog .rts-blog-post:not(.blog-v-full) .blog-thumb img {
                width: 120px;
                height: 90px;
            }
        }

        /* Theme Logo Filter */
        .header__logo img,
        .header__logo--link img {
            filter: none !important;
            -webkit-filter: none !important;
            opacity: 1 !important;
            visibility: visible !important;
        }

        .research-shape {
          position: absolute;
          z-index: 2;
          width: 70px;
          height: 70px;
          object-fit: contain;
          pointer-events: none;
          animation: researchFloat 4s ease-in-out infinite;
        }

        .research-shape-1 {
          top: 14%;
          right: 10%;
        }

        .research-shape-2 {
          bottom: 29%;
          right: 9%;
          animation-delay: 1s;
        }

        .research-shape-3 {
          bottom: 5%;
          left: 30%;
          animation-delay: 2s;
        }

        @keyframes researchFloat {
          50% {
            transform: translateY(-18px) rotate(6deg);
          }
        }

        @media (max-width: 991px) {
          .research-shape {
            display: none;
          }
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
                        <div class="header__logo">
                            <a href="index.php" class="header__logo--link">
                                <img id="siteLogo" src="assets/images/logo/logo.png" alt="nexora" style="width: 160px; height: 90px;">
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

                                <div id="menu-btn" class="menu__trigger">
                                    <img src="assets/images/icon/bar__line.svg" alt="bar">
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
                                            <div class="rts-slider-btn">
                                                <a href="<?php echo htmlspecialchars($slide['button_link']); ?>" class="rts-theme-btn btn-arrow">
                                                    <b><?php echo htmlspecialchars($slide['button_text']); ?></b>
                                                    <span><i class="fa fa-arrow-right"></i></span>
                                                </a>
                                            </div>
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

    <!-- apply start -->
    <section class="rts-application-area rts-section-padding v_2">
        <style>.rts-application-area.v_2 { overflow-x: clip; } .rts-application-area.v_2 .rt-shape { pointer-events: none; }</style>
        <div class="container">
            <div class="row justify-content-center">
                <div class="rts-section rt-center mb--80">
                    <h2 class="rts-section-title"><?= hp_e(hp_t('apply_heading', 'Apply Now')) ?></h2>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-lg-12">
                    <div class="rts-admission-form-image">
                        <img src="<?= hp_e($hp_apply_image) ?>" alt="<?= hp_e(hp_t('form_title', 'Application Form')) ?>">
                    </div>
                </div>

                <div class="col-lg-10">
                    <div class="rts-application-form">
                        <div class="rts-application-form-content v__2">
                            <h5 class="heading-title mb--25"><?= hp_e(hp_t('form_title', 'Application Form')) ?></h5>

                            <?php echo $apply_message; ?>

                            <form action="" method="POST" class="rts-form">
                                <div class="rts-input rt-flex">
                                    <div class="single-input">
                                        <input type="text" name="fname" placeholder="<?= hp_e(hp_t('ph_first_name', 'First Name')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="lname" placeholder="<?= hp_e(hp_t('ph_last_name', 'Last Name')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="email" name="email" placeholder="<?= hp_e(hp_t('ph_email', 'Email')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="phone" placeholder="<?= hp_e(hp_t('ph_phone', 'Phone')) ?>" required>
                                    </div>
                                </div>

                                <div class="rts-input rt-flex">
                                    <div class="single-input">
                                        <input type="text" name="address" placeholder="<?= hp_e(hp_t('ph_address', 'Address')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="city" placeholder="<?= hp_e(hp_t('ph_city', 'City')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="country" placeholder="<?= hp_e(hp_t('ph_country', 'Country')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="zip" placeholder="<?= hp_e(hp_t('ph_zip', 'Zip Code')) ?>" required>
                                    </div>
                                </div>

                                <div class="rts-input rt-flex">
                                    <div class="single-input">
                                        <input type="text" name="apply_date" id="datepicker" placeholder="<?= hp_e(hp_t('ph_apply_date', 'Apply Date')) ?>" required>
                                    </div>
                                    <div class="single-input">
                                        <input type="text" name="subject" placeholder="<?= hp_e(hp_t('ph_subject', 'Your Subject')) ?>">
                                    </div>
                                </div>

                                <div class="rts-input w-full">
                                    <div class="single-input">
                                        <textarea name="msg" placeholder="<?= hp_e(hp_t('ph_comments', 'Enter Your Comments')) ?>"></textarea>
                                    </div>
                                </div>

                                <button type="submit" name="apply_now_submit" class="rts-theme-btn rts-nbg-btn btn-arrow v2 full-btn">
                                    <b><?= hp_e(hp_t('apply_button', 'Apply Now')) ?></b>
                                    <span><i class="fa fa-arrow-right"></i></span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php $hp_shapes = ''; foreach ([1, 2, 3, 4] as $hp_n) $hp_shapes .= hp_decor_img('apply_' . $hp_n, 'rt-shape__' . $hp_n); ?>
            <?php if ($hp_shapes !== ''): ?>
            <div class="rt-shape"><?= $hp_shapes ?></div>
            <?php endif; ?>
        </div>
    </section>
    <!-- apply end -->
   
    <!-- Dynamic Campus Life Section -->
    <?php if (!empty($campus_life)): ?>

    <?php
    $campus_title_parts = preg_split('/\s+/', trim($campus_title), 2);

    $campus_title_first = $campus_title_parts[0] ?? '';
    $campus_title_second = $campus_title_parts[1] ?? '';
    ?>

    <?php $hp_line = hp_decor_src('campus_line'); ?>
    <style>.rts-campus.v_2.rts-campus-bg::before { background-image: <?= $hp_line !== '' ? "url('" . hp_e($hp_line) . "')" : 'none' ?> !important; }</style>
    <div class="rts-campus rts-campus-bg v_2">
        <div class="container">
            <div class="row g-40 align-items-center">
                <!-- Left Content -->
                <div class="col-lg-6">
                    <div class="rts-left-section">
                        <h2 class="section-title">
                            <?= htmlspecialchars($campus_title_first); ?>

                            <?php if (!empty($campus_title_second)): ?>
                                <span>
                                    <?= htmlspecialchars($campus_title_second); ?>
                                </span>
                            <?php endif; ?>
                        </h2>

                        <div class="left-section-content">
                            <p>
                                <?= htmlspecialchars($campus_description); ?>
                            </p>

                            <a href="<?= htmlspecialchars($campus_life['button_link']); ?>"
                               class="rts-theme-btn primary btn-arrow">
                                <b>
                                    <?= htmlspecialchars($campus_button_text); ?>
                                </b>

                                <span>
                                    <i class="fa fa-arrow-right"></i>
                                </span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Right Image & Video -->
                <div class="col-lg-6">
                    <div class="rts-right-section rt-relative">
                        <div class="campus-video">
                            <img
                                src="<?= htmlspecialchars($campus_life['image_path']); ?>"
                                alt="<?= htmlspecialchars($campus_title); ?>"
                            >

                            <?php
                            /* Play button images are managed in admin/web-home.php > Decor Images (saved in uploads/decor/) */
                            $campus_play_round = hp_decor_src('campus_play_round');
                            $campus_play_icon  = hp_decor_src('campus_play_icon');
                            ?>
                            <?php if (trim((string)$campus_life['video_url']) !== '' && ($campus_play_round !== '' || $campus_play_icon !== '')): ?>
                            <a class="video-play popup-video"
                               href="<?= htmlspecialchars($campus_life['video_url']); ?>">
                                <?php if ($campus_play_round !== ''): ?>
                                <img src="<?= hp_e($campus_play_round) ?>"
                                     class="round" alt="">
                                <?php endif; ?>

                                <?php if ($campus_play_icon !== ''): ?>
                                <img src="<?= hp_e($campus_play_icon) ?>"
                                     class="play-icon" alt="">
                                <?php endif; ?>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Dynamic Program Section Start -->
    <?php if (!empty($program_section) && !empty($program_section_items)): ?>
    <section class="rts-program v_2 rts-section-padding">
        <div class="container">
            <div class="row rt-center">
                <div class="col-sm-12">
                    <div class="rts__section--wrapper v__5">
                        <h2 class="rts__section--title">
                            <?= htmlspecialchars($program_section_title, ENT_QUOTES, 'UTF-8'); ?>
                        </h2>
                    </div>
                </div>
            </div>

            <div class="row justify-content-center g-0">

                <?php if (!empty($program_section_items['scholarship'])):
                    $item = $program_section_items['scholarship']; ?>
                    <div class="col-lg-4 col-md-10">
                        <div class="rts-program-single">
                            <div class="rts-program-single__content">
                                <div class="rts-program-hover">
                                    <div class="icon">
                                        <img src="<?= htmlspecialchars($item['icon_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                             alt="<?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                    <a href="<?= htmlspecialchars($item['link_url'], ENT_QUOTES, 'UTF-8'); ?>" class="program-link">
                                        <?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                    <p><?= htmlspecialchars(program_front_value($item, 'description', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <a href="<?= htmlspecialchars($item['link_url'], ENT_QUOTES, 'UTF-8'); ?>" class="about-btn rts-nbg-btn btn-arrow rt-white before-white">
                                        <b><?= htmlspecialchars(program_front_value($item, 'button_text', $program_lang_code, hp_t('visit_program', 'Visit Program')), ENT_QUOTES, 'UTF-8'); ?></b>
                                        <span><i class="fa fa-arrow-right"></i></span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php
                $middle_keys = ['undergraduate','graduate','tuition_fee'];
                $has_middle = false;
                foreach ($middle_keys as $middle_key) {
                    if (!empty($program_section_items[$middle_key])) { $has_middle = true; break; }
                }
                ?>
                <?php if ($has_middle): ?>
                    <div class="col-lg-4 col-md-10">
                        <div class="rts-program-single">
                            <div class="rts-program-single__content">
                                <div class="rts-program-hover center-item rt-primary-bg">
                                    <ul class="list-unstyled">
                                        <?php foreach ($middle_keys as $middle_key):
                                            if (empty($program_section_items[$middle_key])) continue;
                                            $item = $program_section_items[$middle_key]; ?>
                                            <li class="single-program">
                                                <div class="icon-box">
                                                    <img src="<?= htmlspecialchars($item['icon_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                                         alt="<?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>">
                                                </div>
                                                <a href="<?= htmlspecialchars($item['link_url'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($program_section_items['admission_intake'])):
                    $item = $program_section_items['admission_intake']; ?>
                    <div class="col-lg-4 col-md-10">
                        <div class="rts-program-single">
                            <div class="rts-program-single__content">
                                <div class="rts-program-hover">
                                    <div class="icon">
                                        <img src="<?= htmlspecialchars($item['icon_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                             alt="<?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                    <a href="<?= htmlspecialchars($item['link_url'], ENT_QUOTES, 'UTF-8'); ?>" class="program-link">
                                        <?= htmlspecialchars(program_front_value($item, 'title', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                    <p><?= htmlspecialchars(program_front_value($item, 'description', $program_lang_code), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <a href="<?= htmlspecialchars($item['link_url'], ENT_QUOTES, 'UTF-8'); ?>" class="about-btn rts-nbg-btn btn-arrow rt-white before-white">
                                        <b><?= htmlspecialchars(program_front_value($item, 'button_text', $program_lang_code, hp_t('visit_program', 'Visit Program')), ENT_QUOTES, 'UTF-8'); ?></b>
                                        <span><i class="fa fa-arrow-right"></i></span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <!-- Dynamic Program Section End -->

    <!-- DYNAMIC SCHOLARSHIP APPLICATION SECTION START -->
    <?php if (!empty($scholarship_home)): ?>
    <section class="rts-scholarship rts-scholarship-bg rts-section-height"
        <?php if (!empty($scholarship_background_image)): ?>
            style="background-image:url('<?= htmlspecialchars($scholarship_background_image, ENT_QUOTES, 'UTF-8'); ?>');"
        <?php endif; ?>>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="rts-scholarship-info">

                        <h2 class="rts-section-title">
                            <?= htmlspecialchars($scholarship_title, ENT_QUOTES, 'UTF-8'); ?>
                        </h2>

                        <p class="w-740 mb--50" style="text-align: center;">
                            <?= nl2br(htmlspecialchars($scholarship_description, ENT_QUOTES, 'UTF-8')); ?>
                        </p>

                        <a href="<?= htmlspecialchars($scholarship_button_url, ENT_QUOTES, 'UTF-8'); ?>"
                           class="rts-theme-btn btn-arrow">
                            <b><?= htmlspecialchars($scholarship_button_text, ENT_QUOTES, 'UTF-8'); ?></b>
                            <span><i class="fa fa-arrow-right"></i></span>
                        </a>

                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>


    <!-- DYNAMIC SCHOLARSHIP APPLICATION SECTION END -->
    <?php if($apply_procedure_section && !empty($apply_procedure_steps)): ?>
        <!-- Application Procedure Section -->
        <section class="rts-application-procedure rts-section-padding">
            <div class="container">
                <!-- Section Heading & Description -->
                <div class="row justify-content-sm-center">
                    <div class="col-lg-12 col-sm-11">
                        <div class="rts-section mb--40 rt-between">
                            <h2 class="rts-section-title w-440">
                                <?= htmlspecialchars($apply_procedure_title,ENT_QUOTES,'UTF-8') ?>
                            </h2>

                            <p class="w-520">
                                <?= nl2br(htmlspecialchars($apply_procedure_description,ENT_QUOTES,'UTF-8')) ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Application Procedure Steps -->
                <div class="row justify-content-sm-center justify-content-md-start g-5">

                    <?php foreach($apply_procedure_steps as $step):

                        $key=$step['step_key']??'custom';
                        $tf='';
                        $df='';

                        if(isset($apply_language_keys[$key])){
                            $tf='';
                            $df='';
                        }

                        $title=apply_front_value($step,'title',$apply_front_lang,$tf);
                        $description=apply_front_value($step,'description',$apply_front_lang,$df);

                    ?>

                        <!-- Single Procedure Card -->
                        <div class="col-lg-4 col-md-6 col-sm-11">
                            <div class="single-procedure">
                                <!-- Procedure Image -->
                                <div class="procedure-image">
                                    <img src="<?= htmlspecialchars($step['image_path'],ENT_QUOTES,'UTF-8') ?>"
                                        alt="<?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?>">
                                </div>

                                <!-- Procedure Serial Number -->
                                <div class="rt-clip-serial rt-clip-text">
                                    <?= sprintf('%02d',(int)$step['sort_order']) ?>
                                </div>

                                <!-- Procedure Icon -->
                                <div class="icon">
                                    <img src="<?= htmlspecialchars($step['icon_path'],ENT_QUOTES,'UTF-8') ?>"
                                        alt="">
                                </div>

                                <!-- Procedure Title -->
                                <a href="<?= htmlspecialchars($step['link_url'],ENT_QUOTES,'UTF-8') ?>">
                                    <?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?>
                                </a>

                                <!-- Procedure Description -->
                                <p>
                                    <?= nl2br(htmlspecialchars($description,ENT_QUOTES,'UTF-8')) ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
    
    <?php if (!empty($research_section)): ?>
        <!-- Dynamic Research Area Section -->
        <section class="rts-research rt-relative research-bg rts-section-height">
            <style>
                .research-shape { position: absolute; z-index: 2; width: 70px; height: 70px; object-fit: contain; pointer-events: none; animation: researchFloat 4s ease-in-out infinite; }
                .research-shape-1 { top: 14%; right: 10%; }
                .research-shape-2 { bottom: 29%; right: 9%; animation-delay: 1s; }
                .research-shape-3 { bottom: 5%; left: 30%; animation-delay: 2s; }
                @keyframes researchFloat { 50% { transform: translateY(-18px) rotate(6deg); } }
                @media (max-width: 991px) { .research-shape { display: none; } }
            </style>
            <?php foreach ([1, 2, 3] as $n): if (!empty($research_section['shape_' . $n])): ?>
                <img class="research-shape research-shape-<?= $n ?>" src="<?= htmlspecialchars($research_section['shape_' . $n], ENT_QUOTES, 'UTF-8') ?>" alt="" aria-hidden="true">
            <?php endif; endforeach; ?>
            <div class="container">
                <div class="section-bg rt-relative">
                    <div class="row justify-content-md-center">
                        <!-- Research Main Image -->
                        <div class="col-lg-5 col-md-11">
                            <div class="rts-research-image">
                                <img src="<?= htmlspecialchars($research_section['main_image'],ENT_QUOTES,'UTF-8') ?>" alt="research" loading="lazy">
                            </div>
                        </div>

                        <!-- Research Content -->
                        <div class="col-lg-7 col-md-11">
                            <div class="research-content-area">
                                <!-- Section Title -->
                                <h2 class="rts-section-title mt--80 mb--20">
                                    <?= htmlspecialchars(research_front_value($research_section,'section_title',$research_lang),ENT_QUOTES,'UTF-8') ?>
                                </h2>

                                <!-- Section Description -->
                                <p>
                                    <?= nl2br(htmlspecialchars(research_front_value($research_section,'description',$research_lang),ENT_QUOTES,'UTF-8')) ?>
                                </p>

                                <!-- Research Topics -->
                                <?php if (!empty($research_topics)): ?>
                                    <div class="research-subject mt--30">
                                        <?php foreach ($research_topics as $topic): ?>
                                            <div class="single-research">
                                                <!-- Topic Icon -->
                                                <div class="icon">
                                                    <img src="<?= htmlspecialchars($topic['icon_path'],ENT_QUOTES,'UTF-8') ?>" alt="<?= htmlspecialchars(research_front_value($topic,'title',$research_lang),ENT_QUOTES,'UTF-8') ?>">
                                                </div>

                                                <!-- Topic Content -->
                                                <div class="content">
                                                    <h6>
                                                        <?= htmlspecialchars(research_front_value($topic,'title',$research_lang),ENT_QUOTES,'UTF-8') ?>
                                                    </h6>

                                                    <p>
                                                        <?= nl2br(htmlspecialchars(research_front_value($topic,'description',$research_lang),ENT_QUOTES,'UTF-8')) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Research Meta Information -->
                                <div class="research-meta-info mt--50 mb--70">
                                    <!-- Join Community Button -->
                                    <a href="<?= htmlspecialchars($research_section['button_link'],ENT_QUOTES,'UTF-8') ?>" class="rts-theme-btn btn-arrow">

                                        <b>
                                            <?= htmlspecialchars(research_front_value($research_section,'button_text',$research_lang),ENT_QUOTES,'UTF-8') ?>
                                        </b>

                                        <span>
                                            <i class="fa fa-arrow-right"></i>
                                        </span>
                                    </a>

                                    <!-- Research Manager Information -->
                                    <div class="research-author">
                                        <div class="image">
                                            <img src="<?= htmlspecialchars($research_section['manager_image'],ENT_QUOTES,'UTF-8') ?>" alt="<?= htmlspecialchars($research_section['manager_name'],ENT_QUOTES,'UTF-8') ?>">
                                        </div>
                                        <div class="info">
                                            <h6>
                                                <?= htmlspecialchars($research_section['manager_name'],ENT_QUOTES,'UTF-8') ?>
                                            </h6>

                                            <p>
                                                <?= htmlspecialchars(research_front_value($research_section,'manager_role',$research_lang),ENT_QUOTES,'UTF-8') ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Contact Phone Information -->
                                    <div class="research-author">
                                        <div class="image">
                                            <img src="<?= htmlspecialchars($research_section['phone_icon'],ENT_QUOTES,'UTF-8') ?>" alt="phone">
                                        </div>

                                        <div class="info">
                                            <h6>
                                                <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/','',$research_section['phone_value']),ENT_QUOTES,'UTF-8') ?>">

                                                    <?= htmlspecialchars($research_section['phone_value'],ENT_QUOTES,'UTF-8') ?>
                                                </a>
                                            </h6>
                                            <p>
                                                <?= htmlspecialchars(research_front_value($research_section,'phone_label',$research_lang),ENT_QUOTES,'UTF-8') ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Community Background Text -->
                            <div class="research-big-text rt-clip-text">
                                <?= htmlspecialchars(research_front_value($research_section,'community_text',$research_lang),ENT_QUOTES,'UTF-8') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <br><br>
    <?php endif; ?>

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
                                    $eventHref = trim($event['event_url'] ?? '');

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

                            <a href="notice-details.php" class="rts-arrow">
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

    <!-- DYNAMIC TESTIMONIAL SECTION -->
    <?php if (!empty($testi_front_settings) && !empty($testi_front_items)): ?>
    <section class="rts-testimonial v_2 rt-relative pt--120 pb--120">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-lg-12 col-md-10">
            <div class="rts-section text-center mb--45">
              <h2 class="rts-section-title"><?= testi_front_e($testi_front_title) ?></h2>
            </div>
          </div>
        </div>
        <div class="row justify-content-center">
          <div class="col-lg-12 col-md-10">
            <div class="rts-testimonial-box">
              <div class="testimonial-item rt-flex">
                <div class="testimonial-item-image save-from-hidden">
                  <img src="<?= testi_front_e($testi_front_main_image) ?>" alt="testimonial thumbnail">
                  <?php $testi_play_icon = hp_decor_src('testi_play'); ?>
                  <?php if ($testi_front_video_url !== '' && $testi_play_icon !== ''): ?>
                    <a href="<?= testi_front_e($testi_front_video_url) ?>" class="video-play popup-video">
                      <img src="<?= hp_e($testi_play_icon) ?>" alt="video">
                    </a>
                  <?php endif; ?>
                </div>
                <div class="testimonial-item-content w-630 rt-relative">
                  <div class="testmonial-v2">
                    <div class="swiper-wrapper">
                      <?php foreach ($testi_front_items as $testimonial):
                        $reviewText = testi_front_value($testimonial, 'testimonial_text', $testi_front_lang);
                        $studentName = testi_front_value($testimonial, 'student_name', $testi_front_lang);
                        $studentPosition = testi_front_value($testimonial, 'student_position', $testi_front_lang);
                        $rating = max(0, min(5, (float)$testimonial['rating']));
                        $fullStars = (int)floor($rating);
                        $hasHalf = ($rating - $fullStars) >= 0.5;
                      ?>
                        <div class="swiper-slide">
                          <div class="single-testimonial">
                            <div class="rt-between mb--50">
                              <div class="rt-icon"><?php $testi_quote_icon = hp_decor_src('testi_quote'); if ($testi_quote_icon !== ''): ?><img src="<?= hp_e($testi_quote_icon) ?>" alt="quote icon"><?php endif; ?></div>
                              <div class="rt-review">
                                <div class="rating-star mb--10">
                                  <?php for ($star=1; $star<=5; $star++): ?>
                                    <?php if ($star <= $fullStars): ?>
                                      <i class="fa-sharp fa-solid fa-star"></i>
                                    <?php elseif ($star === $fullStars + 1 && $hasHalf): ?>
                                      <i class="fa-sharp fa-solid fa-star-half-stroke"></i>
                                    <?php else: ?>
                                      <i class="fa-sharp fa-regular fa-star"></i>
                                    <?php endif; ?>
                                  <?php endfor; ?>
                                </div>
                                <p class="rt-secondary rt-medium --p-s"><?= number_format($rating,1) ?> (<?= (int)$testimonial['review_count'] ?> <?= testi_front_e(hp_t('review', 'Review')) ?>)</p>
                              </div>
                            </div>
                            <p class="testimonial-text"><?= nl2br(testi_front_e(html_entity_decode((string)$reviewText, ENT_QUOTES, 'UTF-8'))) ?></p>
                            <div class="rt-testimonial-author mt--50">
                              <div class="rt-author-meta rt-flex rt-gap-20">
                                <div class="rt-author-img"><img src="<?= testi_front_e($testimonial['author_image'] ?: 'assets/images/testimonial/author-1.png') ?>" alt="<?= testi_front_e($studentName) ?>"></div>
                                <div class="rt-author-info">
                                  <h5 class="mb-1"><?= testi_front_e($studentName) ?></h5>
                                  <p><?= testi_front_e($studentPosition) ?></p>
                                </div>
                              </div>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
    <?php endif; ?>
    <!-- DYNAMIC TESTIMONIAL SECTION END -->

    <?php if (!empty($blog_front_settings) && !empty($blog_front_items)): ?>
    <!-- DYNAMIC BLOG SECTION START -->
    <div class="rts-blog rts-section-padding v_2 no-bg" id="home-latest-blog">
        <div class="container">
            <div class="row justify-content-md-center">
                <div class="col-md-11 col-lg-12">
                    <div class="rts-section rts-border-bottom-1 mb--50 pb--20">
                        <h2 class="rts-section-title"><?= blog_front_e($blog_front_title) ?></h2>
                        <?php if (trim((string)$blog_front_description) !== ''): ?>
                            <p class="rts-section-description"><?= blog_front_e($blog_front_description) ?></p>
                        <?php endif; ?>
                        <?php if (trim((string)$blog_front_view_all_text) !== ''): ?>
                            <a href="<?= blog_front_e($blog_front_view_all_url) ?>" class="rts-arrow">
                                <?= blog_front_e($blog_front_view_all_text) ?>
                                <span><i class="fa-sharp fa-regular fa-arrow-right"></i></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="row g-5">
                <?php $blog_big = $blog_front_items[0]; $blog_big_title = blog_front_value($blog_big, 'title', $blog_front_lang); ?>
                <div class="col-lg-6">
                    <div class="rts-blog-post blog-v-full">
                        <div class="single-blog-post">
                            <a href="<?= blog_front_e($blog_big['detail_url']) ?>" class="blog-thumb">
                                <img src="<?= blog_front_e($blog_big['image']) ?>" alt="<?= blog_front_e($blog_big_title) ?>">
                            </a>
                            <div class="blog-content">
                                <div class="post-meta">
                                    <div class="rt-date">
                                        <span><i class="fal fa-calendar"></i></span>
                                        <span><?= blog_front_e(blog_front_date($blog_big['published_at'], $blog_front_lang)) ?></span>
                                    </div>
                                </div>
                                <a href="<?= blog_front_e($blog_big['detail_url']) ?>" class="post-title">
                                    <?= blog_front_e($blog_big_title) ?>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (count($blog_front_items) > 1): ?>
                    <div class="col-lg-6">
                        <div class="rts-blog-post">
                            <?php foreach (array_slice($blog_front_items, 1) as $blog_small): $blog_small_title = blog_front_value($blog_small, 'title', $blog_front_lang); ?>
                                <div class="single-blog-post">
                                    <div class="blog-thumb">
                                        <a href="<?= blog_front_e($blog_small['detail_url']) ?>">
                                            <img src="<?= blog_front_e($blog_small['image']) ?>" alt="<?= blog_front_e($blog_small_title) ?>">
                                        </a>
                                    </div>
                                    <div class="blog-content">
                                        <div class="post-meta">
                                            <div class="rt-date">
                                                <span><i class="fal fa-calendar"></i></span>
                                                <span><?= blog_front_e(blog_front_date($blog_small['published_at'], $blog_front_lang)) ?></span>
                                            </div>
                                        </div>
                                        <a href="<?= blog_front_e($blog_small['detail_url']) ?>" class="post-title">
                                            <?= blog_front_e($blog_small_title) ?>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- DYNAMIC BLOG SECTION END -->
    <?php endif; ?>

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
                                <form action="index.php#newsletter" method="POST">
                                    <input type="hidden" name="source_page" value="index">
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

    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/home-footer.php'; ?>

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

    <script>
(function () {
    var logo = document.getElementById('siteLogo');
    if (!logo) return;

    var whiteLogo = 'assets/images/logo/logo.png';        
    var colorLogo = 'assets/images/logo/logo-color.png'; 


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