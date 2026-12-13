<?php

include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

mysqli_set_charset($conn, "utf8mb4");

function ws_langs()
{
    return [
        'en' => 'English',
        'bn' => 'বাংলা',
        'fr' => 'Français',
        'es' => 'Español',
        'ru' => 'Русский'
    ];
}

function ws_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function ws_attr_json($data)
{
    return ws_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function ws_date($v)
{
    return !empty($v) ? date('Y-m-d', strtotime($v)) : '—';
}

function ws_lower($v)
{
    $v = trim((string)$v);
    return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
}

function ws_cut($v, $width)
{
    $v = (string)$v;
    return function_exists('mb_strimwidth') ? mb_strimwidth($v, 0, $width, '...', 'UTF-8') : substr($v, 0, $width);
}

function ws_flash($type, $text)
{
    $_SESSION['ws_flash'] = ['type' => $type, 'text' => $text];
}

function ws_back($anchor = '')
{
    header('Location: web-scholarship.php' . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function ws_status($v)
{
    return ($v === 'Inactive') ? 'Inactive' : 'Active';
}

/* Read "<prefix>_en", "<prefix>_bn", ... from the POST body. */
function ws_post_langs($prefix)
{
    $out = [];
    foreach (array_keys(ws_langs()) as $l) {
        $out[$l] = trim((string)($_POST[$prefix . '_' . $l] ?? ''));
    }
    return $out;
}

/* Pick "<base>_en", "<base>_bn", ... out of a DB row. */
function ws_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(ws_langs()) as $l) {
        $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    }
    return $out;
}

/* ['en' => 'x', 'bn' => 'y'] + 'intro_title'  ->  ['intro_title_en' => 'x', 'intro_title_bn' => 'y'] */
function ws_lang_cols($base, array $values)
{
    $out = [];
    foreach ($values as $l => $v) {
        $out[$base . '_' . $l] = (string)$v;
    }
    return $out;
}

/* Small BN / FR / ES / RU chips: green = translated, grey = missing (website shows English). */
function ws_chips(array $row, array $bases)
{
    $html = '';
    foreach (ws_langs() as $l => $name) {
        if ($l === 'en') {
            continue;
        }
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') {
                $done = false;
            }
        }
        $html .= '<span class="bd-lang' . ($done ? '' : ' miss') . '" title="' . ws_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html;
}

function ws_exec($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return false;
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function ws_rows($conn, $sql)
{
    $rows = [];
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $rows[] = $r;
        }
    }
    return $rows;
}

/* INSERT/UPDATE helpers built from a [column => value] map (all bound as strings except listed ints). */
function ws_insert($conn, $table, array $data, array $intCols = [])
{
    $cols = array_keys($data);
    $types = '';
    foreach ($cols as $c) {
        $types .= in_array($c, $intCols, true) ? 'i' : 's';
    }
    $sql = "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
    return ws_exec($conn, $sql, $types, array_values($data));
}

function ws_update($conn, $table, array $data, $where, $whereTypes, array $whereParams, array $intCols = [])
{
    $sets = [];
    $types = '';
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
        $types .= in_array($c, $intCols, true) ? 'i' : 's';
    }
    $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE $where";
    return ws_exec($conn, $sql, $types . $whereTypes, array_merge(array_values($data), $whereParams));
}

/* Image paths are stored relative to the website root; the admin lives one folder deeper. */
function ws_img_src($path)
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    if (preg_match('~^(https?:)?//~i', $path)) {
        return $path;
    }
    return '../' . ltrim($path, '/');
}

/* Update whitelisted columns of the settings row; optionally stamp one *_updated_at column. */
function ws_update_settings($conn, array $fields, $touch = '')
{
    $allowed = ['intro_image', 'requirements_status'];
    foreach (['intro_title', 'intro_description', 'merit_title', 'specialized_title', 'requirements_title',
        'requirements_description', 'faq_title', 'form_title'] as $base) {
        foreach (array_keys(ws_langs()) as $l) {
            $allowed[] = $base . '_' . $l;
        }
    }
    $sets = [];
    $vals = [];
    foreach ($fields as $col => $val) {
        if (in_array($col, $allowed, true)) {
            $sets[] = "`$col` = ?";
            $vals[] = (string)$val;
        }
    }
    if (in_array($touch, ['intro_updated_at', 'requirements_updated_at'], true)) {
        $sets[] = "`$touch` = NOW()";
    }
    if (!$sets) {
        return false;
    }
    return ws_exec(
        $conn,
        "UPDATE scholarship_page_settings SET " . implode(', ', $sets) . " WHERE id = 1",
        $vals ? str_repeat('s', count($vals)) : '',
        $vals
    );
}

/* Replace every requirement item. $items = list of ['en' => .., 'bn' => .., ...]. */
function ws_replace_req_items($conn, array $items)
{
    if (!mysqli_query($conn, "DELETE FROM scholarship_requirement_items")) {
        return false;
    }
    $order = 1;
    foreach ($items as $item) {
        $data = ws_lang_cols('item_text', $item);
        $data['sort_order'] = $order++;
        if (!ws_insert($conn, 'scholarship_requirement_items', $data, ['sort_order'])) {
            return false;
        }
    }
    return true;
}

function ws_card_data(array $card)
{
    $data = [];
    foreach (['title', 'amount', 'eligibility', 'application'] as $b) {
        $data += ws_lang_cols($b, $card[$b]);
    }
    return $data;
}

/* Save an uploaded JPG/PNG/WEBP (max 5 MB). Returns the stored path, '' if no file, or sets $error. */
function ws_upload_image($field, $dir, $web, &$error)
{
    $error = '';
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Image upload failed. Please choose the image again.';
        return '';
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $error = 'Image must be 5 MB or smaller.';
        return '';
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) {
        $error = 'Only JPG, PNG and WEBP images are allowed.';
        return '';
    }

    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        $error = 'Upload folder is not writable: ' . $web;
        return '';
    }

    $name = 'scholarship-intro-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save the uploaded image.';
        return '';
    }
    return $web . $name;
}

/* Remove an image only if it was uploaded through this page. */
function ws_delete_uploaded($path, $web)
{
    $path = (string)$path;
    if ($path !== '' && strpos($path, $web) === 0) {
        $disk = dirname(__DIR__) . '/' . $path;
        if (is_file($disk)) {
            @unlink($disk);
        }
    }
}

/* ---------- Constants ---------- */
$WS_LANGS = ws_langs();

$WS_SECTIONS = [
    'merit'       => 'Merit-Based Scholarships',
    'specialized' => 'Specialized Scholarships'
];
$WS_SECTION_TITLE_COL = ['merit' => 'merit_title', 'specialized' => 'specialized_title'];
$WS_SECTION_ICON = ['merit' => 'fa-medal', 'specialized' => 'fa-graduation-cap'];

// Card background classes that exist in the website theme.
$WS_BG = [
    'rt-theme-bg'   => 'Light grey (rt-theme-bg)',
    'rt-primary-bg' => 'Maroon (rt-primary-bg)'
];

$WS_APP_STATUS = ['new' => 'New', 'review' => 'Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];
$WS_APP_ICON = ['new' => 'fa-bell', 'review' => 'fa-hourglass-half', 'approved' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark'];

$WS_DEFAULT_IMAGE = 'assets/images/course/scholarship-big.jpg';
$WS_UPLOAD_DIR = dirname(__DIR__) . '/uploads/scholarship-page/';
$WS_UPLOAD_WEB = 'uploads/scholarship-page/';

/* ---------- Default content in 5 languages (used by "Reset Default") ---------- */
$WS_DEFAULT_TEXT = [
    'intro_title' => [
        'en' => 'Scholarship Opportunities at Unipix University',
        'bn' => 'ইউনিপিক্স ইউনিভার্সিটিতে স্কলারশিপের সুযোগ',
        'fr' => 'Opportunités de bourses à l\'Université Unipix',
        'es' => 'Oportunidades de becas en la Universidad Unipix',
        'ru' => 'Стипендиальные возможности в Университете Unipix',
    ],
    'intro_description' => [
        'en' => 'At Unipix University, we are committed to supporting academic excellence and ensuring that deserving students have access to quality education. Through a range of scholarship opportunities, we aim to recognize and reward outstanding achievements. Explore the various scholarships available:',
        'bn' => 'ইউনিপিক্স ইউনিভার্সিটিতে আমরা একাডেমিক উৎকর্ষকে সহায়তা করতে এবং যোগ্য শিক্ষার্থীদের মানসম্মত শিক্ষা নিশ্চিত করতে প্রতিশ্রুতিবদ্ধ। বিভিন্ন স্কলারশিপের মাধ্যমে আমরা অসাধারণ সাফল্যকে স্বীকৃতি ও পুরস্কার দিতে চাই। উপলব্ধ স্কলারশিপগুলো দেখে নিন:',
        'fr' => 'À l\'Université Unipix, nous nous engageons à soutenir l\'excellence académique et à garantir aux étudiants méritants l\'accès à une éducation de qualité. Grâce à diverses bourses, nous souhaitons reconnaître et récompenser les réussites exceptionnelles. Découvrez les bourses disponibles :',
        'es' => 'En la Universidad Unipix nos comprometemos a apoyar la excelencia académica y a garantizar que los estudiantes que lo merecen tengan acceso a una educación de calidad. A través de diversas becas, buscamos reconocer y premiar los logros sobresalientes. Conoce las becas disponibles:',
        'ru' => 'В Университете Unipix мы стремимся поддерживать академическое превосходство и обеспечивать достойным студентам доступ к качественному образованию. С помощью различных стипендий мы признаём и поощряем выдающиеся достижения. Ознакомьтесь с доступными стипендиями:',
    ],
    'merit_title' => [
        'en' => 'Merit-Based Scholarships',
        'bn' => 'মেধাভিত্তিক স্কলারশিপ',
        'fr' => 'Bourses au mérite',
        'es' => 'Becas por mérito',
        'ru' => 'Стипендии за академические заслуги',
    ],
    'specialized_title' => [
        'en' => 'Specialized Scholarships',
        'bn' => 'বিশেষায়িত স্কলারশিপ',
        'fr' => 'Bourses spécialisées',
        'es' => 'Becas especializadas',
        'ru' => 'Специальные стипендии',
    ],
    'requirements_title' => [
        'en' => 'Scholarship Requirements at Unipix University',
        'bn' => 'ইউনিপিক্স ইউনিভার্সিটিতে স্কলারশিপের শর্তাবলি',
        'fr' => 'Conditions d\'obtention des bourses à l\'Université Unipix',
        'es' => 'Requisitos de becas en la Universidad Unipix',
        'ru' => 'Требования к стипендиям в Университете Unipix',
    ],
    'requirements_description' => [
        'en' => 'At Unipix University, we believe in recognizing and supporting exceptional talent and achievements. Our scholarship programs aim to provide financial assistance',
        'bn' => 'ইউনিপিক্স ইউনিভার্সিটিতে আমরা অসাধারণ প্রতিভা ও সাফল্যকে স্বীকৃতি ও সহায়তা দিতে বিশ্বাস করি। আমাদের স্কলারশিপ প্রোগ্রামগুলোর লক্ষ্য আর্থিক সহায়তা প্রদান করা',
        'fr' => 'À l\'Université Unipix, nous croyons qu\'il faut reconnaître et soutenir les talents et les réussites exceptionnels. Nos programmes de bourses visent à offrir une aide financière',
        'es' => 'En la Universidad Unipix creemos en reconocer y apoyar el talento y los logros excepcionales. Nuestros programas de becas buscan brindar ayuda financiera',
        'ru' => 'В Университете Unipix мы стремимся признавать и поддерживать выдающиеся таланты и достижения. Наши стипендиальные программы направлены на оказание финансовой помощи',
    ],
    'faq_title' => [
        'en' => 'Frequently Asked Questions (FAQ)',
        'bn' => 'সচরাচর জিজ্ঞাসিত প্রশ্ন (FAQ)',
        'fr' => 'Foire aux questions (FAQ)',
        'es' => 'Preguntas frecuentes (FAQ)',
        'ru' => 'Часто задаваемые вопросы (FAQ)',
    ],
    'form_title' => [
        'en' => 'Scholarship Application Form',
        'bn' => 'স্কলারশিপ আবেদন ফর্ম',
        'fr' => 'Formulaire de demande de bourse',
        'es' => 'Formulario de solicitud de beca',
        'ru' => 'Форма заявки на стипендию',
    ],
];

$WS_DEFAULT_CARDS = [
    'merit' => [
        [
            'title'       => [
                'en' => 'Presidential Scholarship',
                'bn' => 'প্রেসিডেন্সিয়াল স্কলারশিপ',
                'fr' => 'Bourse présidentielle',
                'es' => 'Beca Presidencial',
                'ru' => 'Президентская стипендия',
            ],
            'amount'      => [
                'en' => '$6,142 per academic year',
                'bn' => 'প্রতি শিক্ষাবর্ষে $6,142',
                'fr' => '6 142 $ par année universitaire',
                'es' => '$6,142 por año académico',
                'ru' => '$6 142 за учебный год',
            ],
            'eligibility' => [
                'en' => 'Awarded to students with exceptional academic achievements.',
                'bn' => 'অসাধারণ একাডেমিক সাফল্য অর্জনকারী শিক্ষার্থীদের দেওয়া হয়।',
                'fr' => 'Attribuée aux étudiants ayant des résultats académiques exceptionnels.',
                'es' => 'Se otorga a estudiantes con logros académicos excepcionales.',
                'ru' => 'Присуждается студентам с выдающимися академическими достижениями.',
            ],
            'application' => [
                'en' => 'Automatically considered during the admissions process.',
                'bn' => 'ভর্তি প্রক্রিয়ার সময় স্বয়ংক্রিয়ভাবে বিবেচনা করা হয়।',
                'fr' => 'Prise en compte automatiquement lors du processus d\'admission.',
                'es' => 'Se considera automáticamente durante el proceso de admisión.',
                'ru' => 'Рассматривается автоматически в процессе поступления.',
            ],
            'bg_class'    => 'rt-theme-bg',
        ],
        [
            'title'       => [
                'en' => 'Innovation Scholarships',
                'bn' => 'ইনোভেশন স্কলারশিপ',
                'fr' => 'Bourses d\'innovation',
                'es' => 'Becas de Innovación',
                'ru' => 'Стипендии за инновации',
            ],
            'amount'      => [
                'en' => '$6,142 per academic year',
                'bn' => 'প্রতি শিক্ষাবর্ষে $6,142',
                'fr' => '6 142 $ par année universitaire',
                'es' => '$6,142 por año académico',
                'ru' => '$6 142 за учебный год',
            ],
            'eligibility' => [
                'en' => 'Awarded to students with exceptional academic achievements.',
                'bn' => 'অসাধারণ একাডেমিক সাফল্য অর্জনকারী শিক্ষার্থীদের দেওয়া হয়।',
                'fr' => 'Attribuée aux étudiants ayant des résultats académiques exceptionnels.',
                'es' => 'Se otorga a estudiantes con logros académicos excepcionales.',
                'ru' => 'Присуждается студентам с выдающимися академическими достижениями.',
            ],
            'application' => [
                'en' => 'Automatically considered during the admissions process.',
                'bn' => 'ভর্তি প্রক্রিয়ার সময় স্বয়ংক্রিয়ভাবে বিবেচনা করা হয়।',
                'fr' => 'Prise en compte automatiquement lors du processus d\'admission.',
                'es' => 'Se considera automáticamente durante el proceso de admisión.',
                'ru' => 'Рассматривается автоматически в процессе поступления.',
            ],
            'bg_class'    => 'rt-primary-bg',
        ],
    ],
    'specialized' => [
        [
            'title'       => [
                'en' => 'Financial Excellence Scholarship',
                'bn' => 'ফিন্যান্সিয়াল এক্সিলেন্স স্কলারশিপ',
                'fr' => 'Bourse d\'excellence financière',
                'es' => 'Beca de Excelencia Financiera',
                'ru' => 'Стипендия за отличие в области финансов',
            ],
            'amount'      => [
                'en' => '$6,142 per academic year',
                'bn' => 'প্রতি শিক্ষাবর্ষে $6,142',
                'fr' => '6 142 $ par année universitaire',
                'es' => '$6,142 por año académico',
                'ru' => '$6 142 за учебный год',
            ],
            'eligibility' => [
                'en' => 'Awarded to students with exceptional academic achievements.',
                'bn' => 'অসাধারণ একাডেমিক সাফল্য অর্জনকারী শিক্ষার্থীদের দেওয়া হয়।',
                'fr' => 'Attribuée aux étudiants ayant des résultats académiques exceptionnels.',
                'es' => 'Se otorga a estudiantes con logros académicos excepcionales.',
                'ru' => 'Присуждается студентам с выдающимися академическими достижениями.',
            ],
            'application' => [
                'en' => 'Automatically considered during the admissions process.',
                'bn' => 'ভর্তি প্রক্রিয়ার সময় স্বয়ংক্রিয়ভাবে বিবেচনা করা হয়।',
                'fr' => 'Prise en compte automatiquement lors du processus d\'admission.',
                'es' => 'Se considera automáticamente durante el proceso de admisión.',
                'ru' => 'Рассматривается автоматически в процессе поступления.',
            ],
            'bg_class'    => 'rt-primary-bg',
        ],
        [
            'title'       => [
                'en' => 'Athletic Scholarships',
                'bn' => 'অ্যাথলেটিক স্কলারশিপ',
                'fr' => 'Bourses sportives',
                'es' => 'Becas Deportivas',
                'ru' => 'Спортивные стипендии',
            ],
            'amount'      => [
                'en' => '$6,142 per academic year',
                'bn' => 'প্রতি শিক্ষাবর্ষে $6,142',
                'fr' => '6 142 $ par année universitaire',
                'es' => '$6,142 por año académico',
                'ru' => '$6 142 за учебный год',
            ],
            'eligibility' => [
                'en' => 'Awarded to students with exceptional academic achievements.',
                'bn' => 'অসাধারণ একাডেমিক সাফল্য অর্জনকারী শিক্ষার্থীদের দেওয়া হয়।',
                'fr' => 'Attribuée aux étudiants ayant des résultats académiques exceptionnels.',
                'es' => 'Se otorga a estudiantes con logros académicos excepcionales.',
                'ru' => 'Присуждается студентам с выдающимися академическими достижениями.',
            ],
            'application' => [
                'en' => 'Automatically considered during the admissions process.',
                'bn' => 'ভর্তি প্রক্রিয়ার সময় স্বয়ংক্রিয়ভাবে বিবেচনা করা হয়।',
                'fr' => 'Prise en compte automatiquement lors du processus d\'admission.',
                'es' => 'Se considera automáticamente durante el proceso de admisión.',
                'ru' => 'Рассматривается автоматически в процессе поступления.',
            ],
            'bg_class'    => 'rt-theme-bg',
        ],
    ],
];

$WS_DEFAULT_REQ_ITEMS = [
    [
        'en' => 'Outstanding academic achievements.',
        'bn' => 'অসাধারণ একাডেমিক সাফল্য।',
        'fr' => 'Résultats académiques exceptionnels.',
        'es' => 'Logros académicos sobresalientes.',
        'ru' => 'Выдающиеся академические достижения.',
    ],
    [
        'en' => 'High school GPA of [3.4 GPA].',
        'bn' => 'উচ্চ মাধ্যমিকে GPA [3.4 GPA]।',
        'fr' => 'Moyenne (GPA) au lycée de [3,4 GPA].',
        'es' => 'Promedio (GPA) de secundaria de [3.4 GPA].',
        'ru' => 'Средний балл (GPA) в школе [3.4 GPA].',
    ],
    [
        'en' => 'Exceptional standardized test scores (SAT/ACT).',
        'bn' => 'স্ট্যান্ডার্ডাইজড টেস্টে (SAT/ACT) অসাধারণ স্কোর।',
        'fr' => 'Excellents résultats aux tests standardisés (SAT/ACT).',
        'es' => 'Puntuaciones excepcionales en pruebas estandarizadas (SAT/ACT).',
        'ru' => 'Высокие результаты стандартизированных тестов (SAT/ACT).',
    ],
    [
        'en' => 'Active involvement in extracurricular activities.',
        'bn' => 'সহশিক্ষা কার্যক্রমে সক্রিয় অংশগ্রহণ।',
        'fr' => 'Participation active aux activités extrascolaires.',
        'es' => 'Participación activa en actividades extracurriculares.',
        'ru' => 'Активное участие во внеучебной деятельности.',
    ],
    [
        'en' => 'Exceptional standardized test scores (SAT/ACT).',
        'bn' => 'স্ট্যান্ডার্ডাইজড টেস্টে (SAT/ACT) অসাধারণ স্কোর।',
        'fr' => 'Excellents résultats aux tests standardisés (SAT/ACT).',
        'es' => 'Puntuaciones excepcionales en pruebas estandarizadas (SAT/ACT).',
        'ru' => 'Высокие результаты стандартизированных тестов (SAT/ACT).',
    ],
    [
        'en' => 'Active involvement in extracurricular activities.',
        'bn' => 'সহশিক্ষা কার্যক্রমে সক্রিয় অংশগ্রহণ।',
        'fr' => 'Participation active aux activités extrascolaires.',
        'es' => 'Participación activa en actividades extracurriculares.',
        'ru' => 'Активное участие во внеучебной деятельности.',
    ],
    [
        'en' => 'Exceptional standardized test scores (SAT/ACT).',
        'bn' => 'স্ট্যান্ডার্ডাইজড টেস্টে (SAT/ACT) অসাধারণ স্কোর।',
        'fr' => 'Excellents résultats aux tests standardisés (SAT/ACT).',
        'es' => 'Puntuaciones excepcionales en pruebas estandarizadas (SAT/ACT).',
        'ru' => 'Высокие результаты стандартизированных тестов (SAT/ACT).',
    ],
    [
        'en' => 'Active involvement in extracurricular activities.',
        'bn' => 'সহশিক্ষা কার্যক্রমে সক্রিয় অংশগ্রহণ।',
        'fr' => 'Participation active aux activités extrascolaires.',
        'es' => 'Participación activa en actividades extracurriculares.',
        'ru' => 'Активное участие во внеучебной деятельности.',
    ],
];

$WS_DEFAULT_FAQS = [
    [
        'question' => [
            'en' => 'What are the admission requirements for Unipix University?',
            'bn' => 'ইউনিপিক্স ইউনিভার্সিটিতে ভর্তির যোগ্যতা কী?',
            'fr' => 'Quelles sont les conditions d\'admission à l\'Université Unipix ?',
            'es' => '¿Cuáles son los requisitos de admisión de la Universidad Unipix?',
            'ru' => 'Каковы требования для поступления в Университет Unipix?',
        ],
        'answer'   => [
            'en' => 'Admission requirements vary by program. Please refer to the Admissions section on our website for detailed information or contact the Admissions Office for assistance.',
            'bn' => 'ভর্তির যোগ্যতা প্রোগ্রাম অনুযায়ী ভিন্ন হয়। বিস্তারিত জানতে আমাদের ওয়েবসাইটের ভর্তি বিভাগ দেখুন অথবা সহায়তার জন্য ভর্তি অফিসে যোগাযোগ করুন।',
            'fr' => 'Les conditions d\'admission varient selon le programme. Consultez la section Admissions de notre site pour plus de détails ou contactez le Bureau des admissions pour obtenir de l\'aide.',
            'es' => 'Los requisitos de admisión varían según el programa. Consulta la sección de Admisiones de nuestro sitio web para obtener información detallada o comunícate con la Oficina de Admisiones para recibir ayuda.',
            'ru' => 'Требования для поступления зависят от программы. Подробную информацию смотрите в разделе «Поступление» на нашем сайте или обратитесь за помощью в приёмную комиссию.',
        ],
    ],
    [
        'question' => [
            'en' => 'How do I apply for financial aid?',
            'bn' => 'আর্থিক সহায়তার জন্য কীভাবে আবেদন করব?',
            'fr' => 'Comment demander une aide financière ?',
            'es' => '¿Cómo solicito ayuda financiera?',
            'ru' => 'Как подать заявку на финансовую помощь?',
        ],
        'answer'   => [
            'en' => 'Admission requirements vary by program. Please refer to the Admissions section on our website for detailed information or contact the Admissions Office for assistance.',
            'bn' => 'ভর্তির যোগ্যতা প্রোগ্রাম অনুযায়ী ভিন্ন হয়। বিস্তারিত জানতে আমাদের ওয়েবসাইটের ভর্তি বিভাগ দেখুন অথবা সহায়তার জন্য ভর্তি অফিসে যোগাযোগ করুন।',
            'fr' => 'Les conditions d\'admission varient selon le programme. Consultez la section Admissions de notre site pour plus de détails ou contactez le Bureau des admissions pour obtenir de l\'aide.',
            'es' => 'Los requisitos de admisión varían según el programa. Consulta la sección de Admisiones de nuestro sitio web para obtener información detallada o comunícate con la Oficina de Admisiones para recibir ayuda.',
            'ru' => 'Требования для поступления зависят от программы. Подробную информацию смотрите в разделе «Поступление» на нашем сайте или обратитесь за помощью в приёмную комиссию.',
        ],
    ],
    [
        'question' => [
            'en' => 'How do I contact Unipix University?',
            'bn' => 'ইউনিপিক্স ইউনিভার্সিটির সাথে কীভাবে যোগাযোগ করব?',
            'fr' => 'Comment contacter l\'Université Unipix ?',
            'es' => '¿Cómo me comunico con la Universidad Unipix?',
            'ru' => 'Как связаться с Университетом Unipix?',
        ],
        'answer'   => [
            'en' => 'Admission requirements vary by program. Please refer to the Admissions section on our website for detailed information or contact the Admissions Office for assistance.',
            'bn' => 'ভর্তির যোগ্যতা প্রোগ্রাম অনুযায়ী ভিন্ন হয়। বিস্তারিত জানতে আমাদের ওয়েবসাইটের ভর্তি বিভাগ দেখুন অথবা সহায়তার জন্য ভর্তি অফিসে যোগাযোগ করুন।',
            'fr' => 'Les conditions d\'admission varient selon le programme. Consultez la section Admissions de notre site pour plus de détails ou contactez le Bureau des admissions pour obtenir de l\'aide.',
            'es' => 'Los requisitos de admisión varían según el programa. Consulta la sección de Admisiones de nuestro sitio web para obtener información detallada o comunícate con la Oficina de Admisiones para recibir ayuda.',
            'ru' => 'Требования для поступления зависят от программы. Подробную информацию смотрите в разделе «Поступление» на нашем сайте или обратитесь за помощью в приёмную комиссию.',
        ],
    ],
    [
        'question' => [
            'en' => 'Are online courses available?',
            'bn' => 'অনলাইন কোর্স কি পাওয়া যায়?',
            'fr' => 'Des cours en ligne sont-ils proposés ?',
            'es' => '¿Hay cursos en línea disponibles?',
            'ru' => 'Доступны ли онлайн-курсы?',
        ],
        'answer'   => [
            'en' => 'Admission requirements vary by program. Please refer to the Admissions section on our website for detailed information or contact the Admissions Office for assistance.',
            'bn' => 'ভর্তির যোগ্যতা প্রোগ্রাম অনুযায়ী ভিন্ন হয়। বিস্তারিত জানতে আমাদের ওয়েবসাইটের ভর্তি বিভাগ দেখুন অথবা সহায়তার জন্য ভর্তি অফিসে যোগাযোগ করুন।',
            'fr' => 'Les conditions d\'admission varient selon le programme. Consultez la section Admissions de notre site pour plus de détails ou contactez le Bureau des admissions pour obtenir de l\'aide.',
            'es' => 'Los requisitos de admisión varían según el programa. Consulta la sección de Admisiones de nuestro sitio web para obtener información detallada o comunícate con la Oficina de Admisiones para recibir ayuda.',
            'ru' => 'Требования для поступления зависят от программы. Подробную информацию смотрите в разделе «Поступление» на нашем сайте или обратитесь за помощью в приёмную комиссию.',
        ],
    ],
];

/* Fixed labels / form text: key => [admin label, default text in 5 languages] */
$WS_LABELS = [
    'amount_label' => [
        'label' => 'Card: Amount label',
        'default' => ['en' => 'Amount:', 'bn' => 'পরিমাণ:', 'fr' => 'Montant :', 'es' => 'Monto:', 'ru' => 'Сумма:'],
    ],
    'eligibility_label' => [
        'label' => 'Card: Eligibility label',
        'default' => [
            'en' => 'Eligibility:',
            'bn' => 'যোগ্যতা:',
            'fr' => 'Admissibilité :',
            'es' => 'Elegibilidad:',
            'ru' => 'Кто может претендовать:',
        ],
    ],
    'application_label' => [
        'label' => 'Card: Application Process label',
        'default' => [
            'en' => 'Application Process:',
            'bn' => 'আবেদন প্রক্রিয়া:',
            'fr' => 'Procédure de candidature :',
            'es' => 'Proceso de solicitud:',
            'ru' => 'Порядок подачи заявки:',
        ],
    ],
    'ph_first_name' => [
        'label' => 'Form: First name placeholder',
        'default' => ['en' => 'First name', 'bn' => 'প্রথম নাম', 'fr' => 'Prénom', 'es' => 'Nombre', 'ru' => 'Имя'],
    ],
    'ph_last_name' => [
        'label' => 'Form: Last name placeholder',
        'default' => ['en' => 'Last name', 'bn' => 'শেষ নাম', 'fr' => 'Nom', 'es' => 'Apellido', 'ru' => 'Фамилия'],
    ],
    'ph_email' => [
        'label' => 'Form: Email placeholder',
        'default' => [
            'en' => 'Email Address',
            'bn' => 'ইমেইল ঠিকানা',
            'fr' => 'Adresse e-mail',
            'es' => 'Correo electrónico',
            'ru' => 'Адрес электронной почты',
        ],
    ],
    'ph_phone' => [
        'label' => 'Form: Phone placeholder',
        'default' => [
            'en' => 'Phone Number',
            'bn' => 'ফোন নম্বর',
            'fr' => 'Numéro de téléphone',
            'es' => 'Número de teléfono',
            'ru' => 'Номер телефона',
        ],
    ],
    'ph_dob' => [
        'label' => 'Form: Date of birth placeholder',
        'default' => ['en' => 'dd/mm/yy', 'bn' => 'দিন/মাস/বছর', 'fr' => 'jj/mm/aa', 'es' => 'dd/mm/aa', 'ru' => 'дд/мм/гг'],
    ],
    'ph_gender' => [
        'label' => 'Form: Gender (first option)',
        'default' => ['en' => 'Gender', 'bn' => 'লিঙ্গ', 'fr' => 'Genre', 'es' => 'Género', 'ru' => 'Пол'],
    ],
    'opt_male' => [
        'label' => 'Form: Male option',
        'default' => ['en' => 'Male', 'bn' => 'পুরুষ', 'fr' => 'Homme', 'es' => 'Masculino', 'ru' => 'Мужской'],
    ],
    'opt_female' => [
        'label' => 'Form: Female option',
        'default' => ['en' => 'Female', 'bn' => 'নারী', 'fr' => 'Femme', 'es' => 'Femenino', 'ru' => 'Женский'],
    ],
    'ph_country' => [
        'label' => 'Form: Country placeholder',
        'default' => ['en' => 'Country', 'bn' => 'দেশ', 'fr' => 'Pays', 'es' => 'País', 'ru' => 'Страна'],
    ],
    'ph_citizenship' => [
        'label' => 'Form: Citizenship placeholder',
        'default' => ['en' => 'Citizenship', 'bn' => 'নাগরিকত্ব', 'fr' => 'Nationalité', 'es' => 'Ciudadanía', 'ru' => 'Гражданство'],
    ],
    'ph_college' => [
        'label' => 'Form: Current college placeholder',
        'default' => [
            'en' => 'Current College',
            'bn' => 'বর্তমান কলেজ',
            'fr' => 'Établissement actuel',
            'es' => 'Colegio actual',
            'ru' => 'Текущее учебное заведение',
        ],
    ],
    'ph_gpa' => [
        'label' => 'Form: Current GPA placeholder',
        'default' => ['en' => 'Current GPA', 'bn' => 'বর্তমান GPA', 'fr' => 'GPA actuel', 'es' => 'GPA actual', 'ru' => 'Текущий средний балл (GPA)'],
    ],
    'btn_submit' => [
        'label' => 'Form: Submit button',
        'default' => ['en' => 'Submit Now', 'bn' => 'এখনই জমা দিন', 'fr' => 'Envoyer', 'es' => 'Enviar ahora', 'ru' => 'Отправить'],
    ],
    'msg_success' => [
        'label' => 'Message: application sent',
        'default' => [
            'en' => 'Thank you! Your scholarship application has been submitted. We will contact you soon.',
            'bn' => 'ধন্যবাদ! আপনার স্কলারশিপ আবেদন জমা হয়েছে। আমরা শীঘ্রই আপনার সাথে যোগাযোগ করব।',
            'fr' => 'Merci ! Votre demande de bourse a bien été envoyée. Nous vous contacterons bientôt.',
            'es' => '¡Gracias! Tu solicitud de beca ha sido enviada. Nos pondremos en contacto contigo pronto.',
            'ru' => 'Спасибо! Ваша заявка на стипендию отправлена. Мы скоро свяжемся с вами.',
        ],
    ],
    'err_first_name' => [
        'label' => 'Error: first name missing',
        'default' => [
            'en' => 'Please enter your first name.',
            'bn' => 'অনুগ্রহ করে প্রথম নাম লিখুন।',
            'fr' => 'Veuillez saisir votre prénom.',
            'es' => 'Por favor, ingresa tu nombre.',
            'ru' => 'Пожалуйста, введите имя.',
        ],
    ],
    'err_last_name' => [
        'label' => 'Error: last name missing',
        'default' => [
            'en' => 'Please enter your last name.',
            'bn' => 'অনুগ্রহ করে শেষ নাম লিখুন।',
            'fr' => 'Veuillez saisir votre nom.',
            'es' => 'Por favor, ingresa tu apellido.',
            'ru' => 'Пожалуйста, введите фамилию.',
        ],
    ],
    'err_email' => [
        'label' => 'Error: invalid email',
        'default' => [
            'en' => 'Please enter a valid email address.',
            'bn' => 'অনুগ্রহ করে একটি সঠিক ইমেইল ঠিকানা লিখুন।',
            'fr' => 'Veuillez saisir une adresse e-mail valide.',
            'es' => 'Por favor, ingresa un correo electrónico válido.',
            'ru' => 'Пожалуйста, введите корректный адрес электронной почты.',
        ],
    ],
    'err_phone' => [
        'label' => 'Error: phone missing',
        'default' => [
            'en' => 'Please enter your phone number.',
            'bn' => 'অনুগ্রহ করে ফোন নম্বর লিখুন।',
            'fr' => 'Veuillez saisir votre numéro de téléphone.',
            'es' => 'Por favor, ingresa tu número de teléfono.',
            'ru' => 'Пожалуйста, введите номер телефона.',
        ],
    ],
    'err_dob' => [
        'label' => 'Error: date of birth missing',
        'default' => [
            'en' => 'Please enter your date of birth.',
            'bn' => 'অনুগ্রহ করে জন্মতারিখ লিখুন।',
            'fr' => 'Veuillez saisir votre date de naissance.',
            'es' => 'Por favor, ingresa tu fecha de nacimiento.',
            'ru' => 'Пожалуйста, введите дату рождения.',
        ],
    ],
    'err_too_long' => [
        'label' => 'Error: text too long',
        'default' => [
            'en' => 'Some fields are too long. Please shorten them and try again.',
            'bn' => 'কিছু ঘরের লেখা খুব বড়। ছোট করে আবার চেষ্টা করুন।',
            'fr' => 'Certains champs sont trop longs. Veuillez les raccourcir et réessayer.',
            'es' => 'Algunos campos son demasiado largos. Acórtalos e inténtalo de nuevo.',
            'ru' => 'Некоторые поля слишком длинные. Сократите их и попробуйте снова.',
        ],
    ],
    'err_failed' => [
        'label' => 'Error: could not save',
        'default' => [
            'en' => 'Sorry, your application could not be submitted right now. Please try again later.',
            'bn' => 'দুঃখিত, এই মুহূর্তে আপনার আবেদন জমা দেওয়া যায়নি। পরে আবার চেষ্টা করুন।',
            'fr' => 'Désolé, votre demande n\'a pas pu être envoyée pour le moment. Veuillez réessayer plus tard.',
            'es' => 'Lo sentimos, tu solicitud no se pudo enviar en este momento. Inténtalo más tarde.',
            'ru' => 'К сожалению, сейчас не удалось отправить заявку. Пожалуйста, попробуйте позже.',
        ],
    ],
];

/* ---------- CSRF token ---------- */
if (empty($_SESSION['ws_csrf'])) {
    $_SESSION['ws_csrf'] = bin2hex(random_bytes(16));
}
$WS_CSRF = $_SESSION['ws_csrf'];

/* ---------- Make sure the tables + settings row exist ---------- */
$wsDbError = '';
$ws = ['intro_image' => $WS_DEFAULT_IMAGE, 'requirements_status' => 'Active'];
foreach ($WS_DEFAULT_TEXT as $base => $vals) {
    $ws += ws_lang_cols($base, $vals);
}

try {
    $wsCheck = @mysqli_query($conn, "SELECT * FROM scholarship_page_settings WHERE id = 1 LIMIT 1");
} catch (Throwable $e) {
    $wsCheck = false;   // PHP 8.1+ throws when the table does not exist
}

if (!$wsCheck) {
    $wsDbError = 'Scholarship tables were not found. Run scholarship_page_full.sql in phpMyAdmin.';
} elseif ($row = mysqli_fetch_assoc($wsCheck)) {
    if (!array_key_exists('intro_title_en', $row)) {
        $wsDbError = 'These scholarship tables are the old English-only version. Run scholarship_page_multilang.sql in phpMyAdmin.';
    } else {
        $ws = array_merge($ws, $row);
    }
} else {
    $data = ['id' => 1, 'intro_image' => $WS_DEFAULT_IMAGE, 'requirements_status' => 'Active'];
    foreach ($WS_DEFAULT_TEXT as $base => $vals) {
        $data += ws_lang_cols($base, $vals);
    }
    try {
        ws_insert($conn, 'scholarship_page_settings', $data, ['id']);
    } catch (Throwable $e) {
        $wsDbError = 'These scholarship tables are the old English-only version. Run scholarship_page_multilang.sql in phpMyAdmin.';
    }
}

/* =====================================================================
   POST actions (Post/Redirect/Get)
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $wsDbError === '') {

    // A file bigger than post_max_size empties $_POST completely.
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        ws_flash('danger', 'The upload is too large for the server. Please choose a smaller image (max 5 MB).');
        ws_back();
    }

    if (!hash_equals($WS_CSRF, (string)($_POST['ws_token'] ?? ''))) {
        ws_flash('danger', 'Your session expired. Please try again.');
        ws_back();
    }

    $action  = $_POST['ws_action'] ?? '';
    $section = $_POST['section'] ?? '';
    $section = isset($WS_SECTIONS[$section]) ? $section : '';

    try {
        switch ($action) {

            /* ----- Intro block ----- */
            case 'intro_save':
                $titles = ws_post_langs('intro_title');
                $descs  = ws_post_langs('intro_description');
                if ($titles['en'] === '' || $descs['en'] === '') {
                    ws_flash('danger', 'English title and paragraph are required.');
                    ws_back('intro');
                }

                $oldImage = trim((string)$ws['intro_image']);
                $image = ($oldImage !== '') ? $oldImage : $WS_DEFAULT_IMAGE;

                $uploadError = '';
                $newImage = ws_upload_image('intro_image_file', $WS_UPLOAD_DIR, $WS_UPLOAD_WEB, $uploadError);
                if ($uploadError !== '') {
                    ws_flash('danger', $uploadError);
                    ws_back('intro');
                }
                if ($newImage !== '') {
                    $image = $newImage;
                } elseif (!empty($_POST['intro_use_default'])) {
                    $image = $WS_DEFAULT_IMAGE;
                }

                $fields = ['intro_image' => $image] + ws_lang_cols('intro_title', $titles) + ws_lang_cols('intro_description', $descs);
                if (ws_update_settings($conn, $fields, 'intro_updated_at')) {
                    if ($image !== $oldImage) {
                        ws_delete_uploaded($oldImage, $WS_UPLOAD_WEB);
                    }
                    ws_flash('success', 'Program intro block saved.');
                } else {
                    if ($newImage !== '') {
                        ws_delete_uploaded($newImage, $WS_UPLOAD_WEB);
                    }
                    ws_flash('danger', 'Could not save the intro block.');
                }
                ws_back('intro');

            case 'intro_reset':
                $oldImage = (string)$ws['intro_image'];
                ws_update_settings(
                    $conn,
                    ['intro_image' => $WS_DEFAULT_IMAGE]
                        + ws_lang_cols('intro_title', $WS_DEFAULT_TEXT['intro_title'])
                        + ws_lang_cols('intro_description', $WS_DEFAULT_TEXT['intro_description']),
                    'intro_updated_at'
                );
                ws_delete_uploaded($oldImage, $WS_UPLOAD_WEB);
                ws_flash('success', 'Program intro block reset to default.');
                ws_back('intro');

            /* ----- Scholarship cards ----- */
            case 'section_title_save':
                $titles = ws_post_langs('section_title');
                if ($section === '' || $titles['en'] === '') {
                    ws_flash('danger', 'The English section title is required.');
                    ws_back($section !== '' ? 'cards-' . $section : '');
                }
                ws_update_settings($conn, ws_lang_cols($WS_SECTION_TITLE_COL[$section], $titles));
                ws_flash('success', 'Section title saved.');
                ws_back('cards-' . $section);

            case 'card_save':
                if ($section === '') {
                    ws_back();
                }
                $id   = (int)($_POST['card_id'] ?? 0);
                $card = [
                    'title'       => ws_post_langs('title'),
                    'amount'      => ws_post_langs('amount'),
                    'eligibility' => ws_post_langs('eligibility'),
                    'application' => ws_post_langs('application'),
                ];
                if ($card['title']['en'] === '' || $card['amount']['en'] === '' || $card['eligibility']['en'] === '' || $card['application']['en'] === '') {
                    ws_flash('danger', 'Please fill all required English (*) fields of the scholarship.');
                    ws_back('cards-' . $section);
                }

                $data = ws_card_data($card);
                $data['bg_class']   = isset($WS_BG[$_POST['bg_class'] ?? '']) ? $_POST['bg_class'] : 'rt-theme-bg';
                $data['sort_order'] = max(1, (int)($_POST['sort_order'] ?? 1));
                $data['status']     = ws_status($_POST['status'] ?? 'Active');

                if ($id > 0) {
                    $ok = ws_update($conn, 'scholarship_cards', $data, 'id = ? AND section = ?', 'is', [$id, $section], ['sort_order']);
                } else {
                    $ok = ws_insert($conn, 'scholarship_cards', ['section' => $section] + $data, ['sort_order']);
                }
                ws_flash($ok ? 'success' : 'danger', $ok ? 'Scholarship saved.' : 'Could not save the scholarship.');
                ws_back('cards-' . $section);

            case 'card_toggle':
                ws_exec($conn, "UPDATE scholarship_cards SET status = IF(status='Active','Inactive','Active') WHERE id=?", 'i', [(int)($_POST['card_id'] ?? 0)]);
                ws_flash('success', 'Scholarship status updated.');
                ws_back($section !== '' ? 'cards-' . $section : '');

            case 'card_delete':
                ws_exec($conn, "DELETE FROM scholarship_cards WHERE id=?", 'i', [(int)($_POST['card_id'] ?? 0)]);
                ws_flash('success', 'Scholarship deleted.');
                ws_back($section !== '' ? 'cards-' . $section : '');

            case 'cards_reset':
                if ($section === '') {
                    ws_back();
                }
                mysqli_begin_transaction($conn);
                $ok = ws_exec($conn, "DELETE FROM scholarship_cards WHERE section=?", 's', [$section]);
                $order = 1;
                foreach ($WS_DEFAULT_CARDS[$section] as $c) {
                    $data = ['section' => $section] + ws_card_data($c)
                        + ['bg_class' => $c['bg_class'], 'sort_order' => $order++, 'status' => 'Active'];
                    $ok = $ok && ws_insert($conn, 'scholarship_cards', $data, ['sort_order']);
                }
                $col = $WS_SECTION_TITLE_COL[$section];
                $ok = $ok && ws_update_settings($conn, ws_lang_cols($col, $WS_DEFAULT_TEXT[$col]));
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash($ok ? 'success' : 'danger', $ok ? $WS_SECTIONS[$section] . ' reset to default.' : 'Reset failed.');
                ws_back('cards-' . $section);

            /* ----- Requirements ----- */
            case 'req_save':
                $titles = ws_post_langs('req_title');
                $descs  = ws_post_langs('req_description');
                $status = ws_status($_POST['req_status'] ?? 'Active');

                // Rows arrive as parallel arrays req_items_en[], req_items_bn[], ...
                $count = 0;
                foreach (array_keys($WS_LANGS) as $l) {
                    $count = max($count, count((array)($_POST['req_items_' . $l] ?? [])));
                }
                $items = [];
                $missingEnglish = false;
                for ($i = 0; $i < $count; $i++) {
                    $row = [];
                    $any = false;
                    foreach (array_keys($WS_LANGS) as $l) {
                        $v = trim((string)(((array)($_POST['req_items_' . $l] ?? []))[$i] ?? ''));
                        $v = function_exists('mb_substr') ? mb_substr($v, 0, 500, 'UTF-8') : substr($v, 0, 500);
                        $row[$l] = $v;
                        if ($v !== '') {
                            $any = true;
                        }
                    }
                    if (!$any) {
                        continue;              // completely empty row: skip
                    }
                    if ($row['en'] === '') {
                        $missingEnglish = true;
                    }
                    $items[] = $row;
                }

                if ($titles['en'] === '' || $descs['en'] === '' || !$items || $missingEnglish) {
                    ws_flash('danger', 'English title, description and the English text of every list item are required.');
                    ws_back('requirements');
                }
                mysqli_begin_transaction($conn);
                $ok = ws_update_settings(
                    $conn,
                    ws_lang_cols('requirements_title', $titles) + ws_lang_cols('requirements_description', $descs) + ['requirements_status' => $status],
                    'requirements_updated_at'
                ) && ws_replace_req_items($conn, $items);
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash($ok ? 'success' : 'danger', $ok ? 'Scholarship requirements saved.' : 'Could not save requirements.');
                ws_back('requirements');

            case 'req_toggle':
                mysqli_query($conn, "UPDATE scholarship_page_settings
                                     SET requirements_status = IF(requirements_status='Active','Inactive','Active'),
                                         requirements_updated_at = NOW()
                                     WHERE id = 1");
                ws_flash('success', 'Requirements status updated.');
                ws_back('requirements');

            case 'req_delete':
                $empty = array_fill_keys(array_keys($WS_LANGS), '');
                mysqli_begin_transaction($conn);
                $ok = ws_update_settings(
                    $conn,
                    ws_lang_cols('requirements_title', $empty) + ws_lang_cols('requirements_description', $empty) + ['requirements_status' => 'Inactive'],
                    'requirements_updated_at'
                ) && ws_replace_req_items($conn, []);
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash('success', 'Requirements section cleared. Use Add / Edit or Reset Default to bring it back.');
                ws_back('requirements');

            case 'req_reset':
                mysqli_begin_transaction($conn);
                $ok = ws_update_settings(
                    $conn,
                    ws_lang_cols('requirements_title', $WS_DEFAULT_TEXT['requirements_title'])
                        + ws_lang_cols('requirements_description', $WS_DEFAULT_TEXT['requirements_description'])
                        + ['requirements_status' => 'Active'],
                    'requirements_updated_at'
                ) && ws_replace_req_items($conn, $WS_DEFAULT_REQ_ITEMS);
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash($ok ? 'success' : 'danger', $ok ? 'Requirements reset to default.' : 'Reset failed.');
                ws_back('requirements');

            /* ----- FAQ ----- */
            case 'faq_title_save':
                $titles = ws_post_langs('faq_title');
                if ($titles['en'] === '') {
                    ws_flash('danger', 'The English FAQ title is required.');
                    ws_back('faq');
                }
                ws_update_settings($conn, ws_lang_cols('faq_title', $titles));
                ws_flash('success', 'FAQ section title saved.');
                ws_back('faq');

            case 'faq_save':
                $id        = (int)($_POST['faq_id'] ?? 0);
                $questions = ws_post_langs('question');
                $answers   = ws_post_langs('answer');
                if ($questions['en'] === '' || $answers['en'] === '') {
                    ws_flash('danger', 'The English question and answer are required.');
                    ws_back('faq');
                }
                $data = ws_lang_cols('question', $questions) + ws_lang_cols('answer', $answers) + [
                    'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                    'status'     => ws_status($_POST['status'] ?? 'Active'),
                ];
                $ok = ($id > 0)
                    ? ws_update($conn, 'scholarship_faqs', $data, 'id = ?', 'i', [$id], ['sort_order'])
                    : ws_insert($conn, 'scholarship_faqs', $data, ['sort_order']);
                ws_flash($ok ? 'success' : 'danger', $ok ? 'FAQ saved.' : 'Could not save the FAQ.');
                ws_back('faq');

            case 'faq_toggle':
                ws_exec($conn, "UPDATE scholarship_faqs SET status = IF(status='Active','Inactive','Active') WHERE id=?", 'i', [(int)($_POST['faq_id'] ?? 0)]);
                ws_flash('success', 'FAQ status updated.');
                ws_back('faq');

            case 'faq_delete':
                ws_exec($conn, "DELETE FROM scholarship_faqs WHERE id=?", 'i', [(int)($_POST['faq_id'] ?? 0)]);
                ws_flash('success', 'FAQ deleted.');
                ws_back('faq');

            case 'faq_reset':
                mysqli_begin_transaction($conn);
                $ok = (bool)mysqli_query($conn, "DELETE FROM scholarship_faqs");
                $order = 1;
                foreach ($WS_DEFAULT_FAQS as $f) {
                    $data = ws_lang_cols('question', $f['question']) + ws_lang_cols('answer', $f['answer'])
                        + ['sort_order' => $order++, 'status' => 'Active'];
                    $ok = $ok && ws_insert($conn, 'scholarship_faqs', $data, ['sort_order']);
                }
                $ok = $ok && ws_update_settings($conn, ws_lang_cols('faq_title', $WS_DEFAULT_TEXT['faq_title']));
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash($ok ? 'success' : 'danger', $ok ? 'FAQs reset to default.' : 'Reset failed.');
                ws_back('faq');

            /* ----- Fixed labels / form text ----- */
            case 'labels_save':
            case 'labels_reset':
                mysqli_begin_transaction($conn);
                $ok = true;
                $order = 1;
                foreach ($WS_LABELS as $key => $info) {
                    $vals = ($action === 'labels_reset') ? $info['default'] : ws_post_langs('label_' . $key);
                    if ($vals['en'] === '') {
                        $vals['en'] = $info['default']['en'];   // English can never be empty
                    }
                    $data = ['label_key' => $key] + ws_lang_cols('value', $vals) + ['sort_order' => $order++];
                    $cols = array_keys($data);
                    $updates = [];
                    foreach ($cols as $c) {
                        if ($c !== 'label_key') {
                            $updates[] = "`$c` = VALUES(`$c`)";
                        }
                    }
                    $sql = "INSERT INTO scholarship_page_labels (`" . implode('`, `', $cols) . "`) VALUES ("
                        . implode(', ', array_fill(0, count($cols), '?')) . ") ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
                    $types = str_repeat('s', count($cols) - 1) . 'i';
                    $ok = $ok && ws_exec($conn, $sql, $types, array_values($data));
                }
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
                ws_flash($ok ? 'success' : 'danger', $ok
                    ? ($action === 'labels_reset' ? 'Labels reset to default.' : 'Labels saved.')
                    : 'Could not save the labels.');
                ws_back('labels');

            /* ----- Application form ----- */
            case 'form_title_save':
                $titles = ws_post_langs('form_title');
                if ($titles['en'] === '') {
                    ws_flash('danger', 'The English form title is required.');
                    ws_back('applications');
                }
                ws_update_settings($conn, ws_lang_cols('form_title', $titles));
                ws_flash('success', 'Application form title saved.');
                ws_back('applications');

            case 'app_save':
                $id     = (int)($_POST['app_id'] ?? 0);
                $status = (string)($_POST['app_status'] ?? '');
                $note   = trim($_POST['app_note'] ?? '');
                if (!isset($WS_APP_STATUS[$status])) {
                    ws_flash('danger', 'Please choose a valid status.');
                    ws_back('applications');
                }
                $ok = ws_exec($conn, "UPDATE scholarship_applications SET status=?, note=? WHERE id=?", 'ssi', [$status, $note, $id]);
                ws_flash($ok ? 'success' : 'danger', $ok ? 'Application updated.' : 'Could not update the application.');
                ws_back('applications');

            case 'app_delete':
                ws_exec($conn, "DELETE FROM scholarship_applications WHERE id=?", 'i', [(int)($_POST['app_id'] ?? 0)]);
                ws_flash('success', 'Application deleted.');
                ws_back('applications');

            default:
                ws_back();
        }
    } catch (Throwable $e) {
        // PHP 8.1+ reports MySQL errors as exceptions: show them instead of a blank fatal error.
        try {
            mysqli_rollback($conn);
        } catch (Throwable $ignore) {
        }
        ws_flash('danger', 'Database error: ' . $e->getMessage());
        ws_back();
    }
}

/* =====================================================================
   Load data for the page
   ===================================================================== */
$wsCards = ['merit' => [], 'specialized' => []];
$wsReqItems = [];
$wsFaqs = [];
$wsApps = [];
$wsAppCounts = array_fill_keys(array_keys($WS_APP_STATUS), 0);
$wsLabels = [];
foreach ($WS_LABELS as $key => $info) {
    $wsLabels[$key] = $info['default'];
}

if ($wsDbError === '') {
    try {
        foreach (ws_rows($conn, "SELECT * FROM scholarship_cards ORDER BY sort_order ASC, id ASC") as $c) {
            if (isset($wsCards[$c['section']])) {
                $wsCards[$c['section']][] = $c;
            }
        }
        $wsReqItems = ws_rows($conn, "SELECT * FROM scholarship_requirement_items ORDER BY sort_order ASC, id ASC");
        $wsFaqs = ws_rows($conn, "SELECT * FROM scholarship_faqs ORDER BY sort_order ASC, id ASC");
        foreach (ws_rows($conn, "SELECT * FROM scholarship_page_labels") as $lr) {
            if (isset($wsLabels[$lr['label_key']])) {
                $wsLabels[$lr['label_key']] = ws_row_langs($lr, 'value');
            }
        }
        $wsApps = ws_rows($conn, "SELECT * FROM scholarship_applications ORDER BY applied_at DESC, id DESC");
        foreach ($wsApps as $a) {
            if (isset($wsAppCounts[$a['status']])) {
                $wsAppCounts[$a['status']]++;
            }
        }
    } catch (Throwable $e) {
        $wsDbError = 'Some scholarship tables are missing (' . $e->getMessage() . '). Run scholarship_page_full.sql in phpMyAdmin.';
    }
}

$wsNextOrder = [];
foreach ($wsCards as $sec => $list) {
    $max = 0;
    foreach ($list as $c) {
        $max = max($max, (int)$c['sort_order']);
    }
    $wsNextOrder[$sec] = $max + 1;
}
$wsFaqNextOrder = 1;
foreach ($wsFaqs as $f) {
    $wsFaqNextOrder = max($wsFaqNextOrder, (int)$f['sort_order'] + 1);
}

$wsIntroImage = trim((string)$ws['intro_image']) !== '' ? $ws['intro_image'] : $WS_DEFAULT_IMAGE;
$wsReqHasData = trim((string)$ws['requirements_title_en']) !== '' || $wsReqItems;
$wsReqRows = $wsReqItems ?: [array_fill_keys(array_map(fn ($l) => 'item_text_' . $l, array_keys($WS_LANGS)), '')];
$wsReqFormTitle = trim((string)$ws['requirements_title_en']) !== '' ? ws_row_langs($ws, 'requirements_title') : $WS_DEFAULT_TEXT['requirements_title'];
$wsReqFormDesc  = trim((string)$ws['requirements_title_en']) !== '' ? ws_row_langs($ws, 'requirements_description') : $WS_DEFAULT_TEXT['requirements_description'];

$wsFlash = $_SESSION['ws_flash'] ?? null;
unset($_SESSION['ws_flash']);

/* Language tab buttons used inside the modals / label editor */
function ws_lang_tabs()
{
    $html = '<div class="bd-tabs" role="tablist" aria-label="Languages">';
    foreach (ws_langs() as $code => $name) {
        $html .= '<button type="button" role="tab" class="bd-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '" aria-selected="' . ($code === 'en' ? 'true' : 'false') . '">'
            . '<span class="bd-tab-code">' . strtoupper($code) . '</span> ' . ws_e($name)
            . ($code === 'en' ? ' <span class="bd-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* A row of 5 inputs (one per language) for short titles. */
function ws_lang_inputs($name, array $values, $maxlength = 255)
{
    $html = '<div class="bd-grid bd-grid-lang">';
    foreach (ws_langs() as $code => $label) {
        $html .= '<div class="bd-field"><label>' . ws_e($label) . ($code === 'en' ? ' <span class="bd-req">*</span>' : '') . '</label>'
            . '<input type="text" name="' . ws_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '"'
            . ' value="' . ws_e($values[$code] ?? '') . '"' . ($code === 'en' ? ' required' : '') . '></div>';
    }
    return $html . '</div>';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Scholarship &middot; Admin Panel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap">
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <?php
    $favFile = __DIR__ . '/images/fav.png';
    $favUrl  = 'images/fav.png' . (is_file($favFile) ? '?v=' . filemtime($favFile) : '');
    ?>
    <link rel="icon" type="image/png" href="<?= $favUrl ?>">
    <link rel="shortcut icon" type="image/png" href="<?= $favUrl ?>">
    <link rel="apple-touch-icon" href="<?= $favUrl ?>">
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
    :root {
        --bd-bg: #ffffff;
        --bd-surface: #fff;
        --bd-border: #eadfd8;
        --bd-border-strong: #e2d4cb;
        --bd-text: #2a1218;
        --bd-muted: #8a7a7f;
        --bd-primary: #8f1a40;
        --bd-primary-600: #6b0f2b;
        --bd-primary-soft: #fbeaf0;
        --bd-success: #16a34a;
        --bd-danger: #e11d48;
        --bd-radius: 16px;
        --bd-shadow: 0 1px 2px rgba(107,15,43,.04),0 8px 24px -12px rgba(107,15,43,.10);
    }

    .main-panel .content-wrapper.bd-wrapper {
        background: var(--bd-bg);
        font-family: 'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
        color: var(--bd-text);
        padding: 28px 32px 0;
    }

    .bd-page {
        max-width: 1280px;
        margin: 0 auto;
    }

    .bd-page * {
        box-sizing: border-box;
    }

    /* Header */
    .bd-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 20px;
        flex-wrap: wrap;
        margin-bottom: 24px;
    }

    .bd-crumbs {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12.5px;
        color: var(--bd-muted);
        margin-bottom: 10px;
        flex-wrap: wrap;
    }

    .bd-crumbs a {
        color: var(--bd-muted);
        text-decoration: none;
    }

    .bd-crumbs a:hover {
        color: var(--bd-primary);
    }

    .bd-crumbs .fa-chevron-right {
        font-size: 9px;
        opacity: .6;
    }

    .bd-crumbs strong {
        color: var(--bd-text);
        font-weight: 600;
    }

    .bd-h1 {
        font-size: 28px;
        font-weight: 700;
        letter-spacing: -.02em;
        margin: 0 0 4px;
        color: var(--bd-text);
    }

    .bd-sub {
        margin: 0;
        color: var(--bd-muted);
        font-size: 14px;
    }

    .bd-status {
        display: flex;
        align-items: center;
        gap: 12px;
        background: var(--bd-surface);
        border: 1px solid var(--bd-border);
        padding: 8px 8px 8px 14px;
        border-radius: 999px;
        box-shadow: var(--bd-shadow);
    }

    .bd-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 600;
    }

    .bd-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: currentColor;
        position: relative;
    }

    .bd-pill.is-active {
        color: var(--bd-success);
    }

    .bd-pill.is-active .bd-dot::after {
        content: "";
        position: absolute;
        inset: -4px;
        border-radius: 50%;
        background: currentColor;
        opacity: .25;
        animation: bdPulse 1.8s infinite;
    }

    .bd-pill.is-inactive {
        color: var(--bd-danger);
    }

    @keyframes bdPulse {
        0% {
            transform: scale(.6);
            opacity: .4;
        }

        100% {
            transform: scale(1.6);
            opacity: 0;
        }
    }

    .bd-switch-form {
        margin: 0;
    }

    .bd-switch {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        border: 0;
        background: #f6ece4;
        color: var(--bd-text);
        padding: 6px 14px 6px 8px;
        border-radius: 999px;
        cursor: pointer;
        font-size: 13px;
        font-weight: 600;
        transition: background .2s;
    }

    .bd-switch:hover {
        background: #efe2d8;
    }

    .bd-switch-track {
        width: 34px;
        height: 20px;
        border-radius: 999px;
        background: #d9cbc2;
        position: relative;
        transition: background .2s;
    }

    .bd-switch-thumb {
        position: absolute;
        top: 2px;
        left: 2px;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        background: #fff;
        box-shadow: 0 1px 3px rgba(0,0,0,.25);
        transition: transform .2s;
    }

    .bd-switch.on .bd-switch-track {
        background: var(--bd-success);
    }

    .bd-switch.on .bd-switch-thumb {
        transform: translateX(14px);
    }

    /* Layout */
    .bd-layout {
        display: grid;
        grid-template-columns: minmax(0,1fr) 380px;
        gap: 24px;
        align-items: start;
    }

    .bd-aside {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    @media(max-width:1199px) {
        .bd-layout {
            grid-template-columns: 1fr;
        }
    }

    /* Cards */
    .bd-card {
        background: var(--bd-surface);
        border: 1px solid var(--bd-border);
        border-radius: var(--bd-radius);
        padding: 24px;
        box-shadow: var(--bd-shadow);
    }

    .bd-card-head {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 20px;
    }

    .bd-card-head h2 {
        font-size: 16px;
        font-weight: 700;
        margin: 0;
        color: var(--bd-text);
        letter-spacing: -.01em;
    }

    .bd-card-head p {
        margin: 2px 0 0;
        font-size: 12.5px;
        color: var(--bd-muted);
    }

    .bd-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        font-size: 17px;
        flex: none;
    }

    .bd-icon-blue {
        background: #fbeaf0;
        color: #8f1a40;
    }

    .bd-icon-violet {
        background: #f3e8ee;
        color: #6b0f2b;
    }

    .bd-icon-green {
        background: #dcf7e6;
        color: #16a34a;
    }

    .bd-icon-pink {
        background: #ffe4ee;
        color: #e11d48;
    }

    /* Tabs */
    .bd-tabs {
        display: flex;
        gap: 4px;
        padding: 4px;
        background: #f6ece4;
        border-radius: 12px;
        margin-bottom: 24px;
        overflow-x: auto;
        scrollbar-width: none;
    }

    .bd-tabs::-webkit-scrollbar {
        display: none;
    }

    .bd-tab {
        flex: 1 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 0;
        background: transparent;
        padding: 9px 16px;
        border-radius: 9px;
        font-size: 13.5px;
        font-weight: 600;
        color: var(--bd-muted);
        cursor: pointer;
        white-space: nowrap;
        transition: all .15s;
    }

    .bd-tab:hover {
        color: var(--bd-text);
    }

    .bd-tab-code {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .05em;
        padding: 2px 6px;
        border-radius: 6px;
        background: rgba(107,15,43,.07);
    }

    .bd-tab.active {
        background: #fff;
        color: var(--bd-primary);
        box-shadow: 0 1px 3px rgba(107,15,43,.12);
    }

    .bd-tab.active .bd-tab-code {
        background: var(--bd-primary-soft);
        color: var(--bd-primary);
    }

    .bdr-panel {
        display: none;
        animation: bdFade .25s ease;
    }

    .bdr-panel.active {
        display: block;
    }

    @keyframes bdFade {
        from {
            opacity: 0;
            transform: translateY(4px);
        }

        to {
            opacity: 1;
            transform: none;
        }
    }

    /* Field groups */
    .bd-group + .bd-group {
        margin-top: 26px;
        padding-top: 24px;
        border-top: 1px dashed var(--bd-border);
    }

    .bd-group-title {
        font-size: 11.5px;
        text-transform: uppercase;
        letter-spacing: .08em;
        color: var(--bd-muted);
        font-weight: 700;
        margin: 0 0 14px;
    }

    .bd-grid {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 16px 18px;
    }

    .bd-stack {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    @media(max-width:767px) {
        .bd-grid {
            grid-template-columns: 1fr;
        }

        .main-panel .content-wrapper.bd-wrapper {
            padding: 20px 14px 0;
        }

        .bd-card {
            padding: 18px;
        }
    }

    /* Inputs */
    .bd-field label {
        display: block;
        font-size: 12.5px;
        font-weight: 600;
        color: #4a3a3f;
        margin-bottom: 6px;
    }

    .bd-field input[type=text] {
        width: 100%;
        height: 42px;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        color: var(--bd-text);
        transition: border-color .15s,box-shadow .15s;
        outline: 0;
    }

    .bd-field input[type=text]:hover {
        border-color: #cdb9ad;
    }

    .bd-field input[type=text]:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    .bd-input-icon {
        position: relative;
    }

    .bd-input-icon > i {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #a89a9e;
        font-size: 14px;
        width: 16px;
        text-align: center;
        pointer-events: none;
        transition: color .15s;
    }

    .bd-input-icon input {
        padding-left: 40px !important;
    }

    .bd-input-icon:focus-within > i {
        color: var(--bd-primary);
    }

    .bd-social-facebook:focus-within > i {
        color: #1877f2;
    }

    .bd-social-instagram:focus-within > i {
        color: #e4405f;
    }

    .bd-social-linkedin:focus-within > i {
        color: #0a66c2;
    }

    .bd-social-pinterest:focus-within > i {
        color: #e60023;
    }

    .bd-social-youtube:focus-within > i {
        color: #ff0000;
    }

    /* Dropzone */
    .bd-drop {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        position: relative;
        overflow: hidden;
        min-height: 190px;
        border: 2px dashed var(--bd-border-strong);
        border-radius: 14px;
        background: #fffdfb;
        cursor: pointer;
        margin: 0;
        transition: all .2s;
        text-align: center;
    }

    .bd-drop:hover,
    .bd-drop.drag {
        border-color: var(--bd-primary);
        background: var(--bd-primary-soft);
    }

    .bd-drop-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        color: var(--bd-muted);
        padding: 24px;
    }

    .bd-drop-empty i {
        font-size: 30px;
        color: var(--bd-primary);
        margin-bottom: 8px;
    }

    .bd-drop-empty strong {
        color: var(--bd-text);
        font-size: 14px;
    }

    .bd-drop-empty small {
        font-size: 12px;
    }

    .bd-drop.has-image {
        border-style: solid;
        border-color: var(--bd-border);
        background: #2a1218;
        min-height: 0;
    }

    .bd-preview {
        display: block;
        width: 100%;
        max-height: 260px;
        object-fit: cover;
    }

    .bd-drop-change {
        position: absolute;
        right: 10px;
        bottom: 10px;
        background: rgba(15,15,20,.72);
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        padding: 7px 12px;
        border-radius: 8px;
        backdrop-filter: blur(4px);
        opacity: 0;
        transform: translateY(4px);
        transition: all .2s;
    }

    .bd-drop.has-image:hover .bd-drop-change {
        opacity: 1;
        transform: none;
    }

    .bd-filename {
        margin: 10px 2px 0;
        font-size: 12px;
        color: var(--bd-muted);
        word-break: break-all;
    }

    .bd-filename i {
        color: var(--bd-success);
        margin-right: 6px;
    }

    /* Buttons */
    .bd-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        height: 42px;
        padding: 0 20px;
        border: 1px solid transparent;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: all .15s;
        font-family: inherit;
    }

    .bd-btn-block {
        width: 100%;
        margin-top: 14px;
    }

    .bd-btn-primary {
        background: var(--bd-primary);
        color: #fff;
        box-shadow: 0 6px 16px -6px rgba(143,26,64,.6);
    }

    .bd-btn-primary:hover {
        background: var(--bd-primary-600);
        color: #fff;
        transform: translateY(-1px);
    }

    .bd-btn-ghost {
        background: #fff;
        color: #4a3a3f;
        border-color: var(--bd-border-strong);
    }

    .bd-btn-ghost:hover {
        background: #f6ece4;
        color: #2a1218;
    }

    .bd-btn-danger-soft {
        background: #fff1f2;
        color: var(--bd-danger);
        border-color: #fecdd3;
    }

    .bd-btn-danger-soft:hover {
        background: var(--bd-danger);
        color: #fff;
        border-color: var(--bd-danger);
    }

    /* Sticky action bar */
    .bd-actionbar {
        position: sticky;
        bottom: 0;
        z-index: 20;
        margin: 28px -32px 0;
        padding: 14px 32px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        background: rgba(255,255,255,.85);
        backdrop-filter: saturate(180%) blur(12px);
        border-top: 1px solid var(--bd-border);
    }

    .bd-actions {
        display: flex;
        gap: 10px;
        margin-left: auto;
    }

    .bd-dirty {
        font-size: 13px;
        font-weight: 600;
        color: #b45309;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .bd-dirty i {
        font-size: 8px;
        color: #f59e0b;
    }

    @media(max-width:767px) {
        .bd-actionbar {
            margin: 24px -14px 0;
            padding: 12px 14px;
        }
    }

    /* Toasts */
    .bd-toasts {
        position: fixed;
        top: 84px;
        right: 24px;
        z-index: 1100;
        display: flex;
        flex-direction: column;
        gap: 10px;
        max-width: calc(100vw - 32px);
    }

    .bd-toast {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 280px;
        max-width: 420px;
        padding: 14px 16px;
        border-radius: 12px;
        background: #fff;
        border: 1px solid var(--bd-border);
        box-shadow: 0 12px 32px -8px rgba(107,15,43,.25);
        font-size: 14px;
        font-weight: 500;
        animation: bdSlide .35s cubic-bezier(.2,.8,.2,1);
    }

    .bd-toast > i:first-child {
        font-size: 18px;
    }

    .bd-toast-success {
        border-left: 4px solid var(--bd-success);
    }

    .bd-toast-success > i:first-child {
        color: var(--bd-success);
    }

    .bd-toast-error {
        border-left: 4px solid var(--bd-danger);
    }

    .bd-toast-error > i:first-child {
        color: var(--bd-danger);
    }

    .bd-toast span {
        flex: 1;
    }

    .bd-toast-close {
        border: 0;
        background: transparent;
        font-size: 20px;
        line-height: 1;
        color: var(--bd-muted);
        cursor: pointer;
        padding: 0 2px;
    }

    .bd-toast.leaving {
        opacity: 0;
        transform: translateX(20px);
        transition: all .3s;
    }

    @keyframes bdSlide {
        from {
            opacity: 0;
            transform: translateX(30px);
        }

        to {
            opacity: 1;
            transform: none;
        }
    }

    /* ---- additions for footer / department pages ---- */
    .bd-col {
        display: flex;
        flex-direction: column;
        gap: 24px;
        min-width: 0;
    }

    .bd-span-2 {
        grid-column: 1/-1;
    }

    .bd-icon-amber {
        background: #fef3c7;
        color: #d97706;
    }

    .bd-field input[type=email],
    .bd-field input[type=url],
    .bd-field textarea {
        width: 100%;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        color: var(--bd-text);
        transition: border-color .15s,box-shadow .15s;
        outline: 0;
        font-family: inherit;
    }

    .bd-field input[type=email],
    .bd-field input[type=url] {
        height: 42px;
    }

    .bd-field textarea {
        padding: 10px 14px;
        line-height: 1.5;
        resize: vertical;
        min-height: 64px;
    }

    .bd-field input[type=email]:hover,
    .bd-field input[type=url]:hover,
    .bd-field textarea:hover {
        border-color: #cdb9ad;
    }

    .bd-field input[type=email]:focus,
    .bd-field input[type=url]:focus,
    .bd-field textarea:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    .bd-help {
        display: block;
        margin-top: 6px;
        font-size: 12px;
        color: var(--bd-muted);
        line-height: 1.45;
    }

    .bd-group-title i {
        margin-right: 6px;
        color: var(--bd-primary);
    }

    .bd-drop-dark.has-image {
        background: #2a1218;
    }

    .bd-drop-dark {
        min-height: 150px;
    }

    .bd-preview-logo {
        max-height: 130px;
        width: auto;
        max-width: 80%;
        object-fit: contain;
        padding: 22px 0;
    }

    .of-active {
        color: var(--bd-success);
    }

    .of-inactive {
        color: var(--bd-danger);
    }

    /* Form toggle */
    .bd-toggle {
        display: flex;
        align-items: center;
        gap: 14px;
        cursor: pointer;
        margin: 0 0 4px;
        padding: 12px 14px;
        border: 1px solid var(--bd-border);
        border-radius: 12px;
        background: #fffdfb;
    }

    .bd-toggle input {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
    }

    .bd-toggle-track {
        width: 44px;
        height: 26px;
        border-radius: 999px;
        background: #d9cbc2;
        position: relative;
        flex: none;
        transition: background .2s;
    }

    .bd-toggle-thumb {
        position: absolute;
        top: 3px;
        left: 3px;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #fff;
        box-shadow: 0 1px 3px rgba(0,0,0,.25);
        transition: transform .2s;
    }

    .bd-toggle input:checked + .bd-toggle-track {
        background: var(--bd-success);
    }

    .bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
        transform: translateX(18px);
    }

    .bd-toggle input:focus-visible + .bd-toggle-track {
        outline: 3px solid rgba(22,163,74,.25);
        outline-offset: 2px;
    }

    .bd-toggle-text {
        display: flex;
        flex-direction: column;
        line-height: 1.3;
    }

    .bd-toggle-text strong {
        font-size: 14px;
    }

    .bd-toggle-text small {
        font-size: 12px;
        color: var(--bd-muted);
    }

    .bd-event-fields {
        margin-top: 18px;
        transition: opacity .2s;
    }

    .bd-event-fields.is-off {
        opacity: .45;
    }

    /* Department chips */
    .bd-toolbar {
        display: flex;
        align-items: center;
        gap: 20px;
        flex-wrap: wrap;
        padding: 16px 20px;
        margin-bottom: 24px;
    }

    .bd-toolbar-label {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .bd-toolbar-label strong {
        display: block;
        font-size: 14px;
    }

    .bd-toolbar-label small {
        display: block;
        font-size: 12px;
        color: var(--bd-muted);
    }

    .bd-toolbar .bd-icon {
        width: 38px;
        height: 38px;
        font-size: 15px;
    }

    .bd-chips {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .bd-chip {
        padding: 8px 16px;
        border-radius: 999px;
        border: 1px solid var(--bd-border-strong);
        background: #fff;
        color: #4a3a3f;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none;
        transition: all .15s;
    }

    .bd-chip:hover {
        border-color: var(--bd-primary);
        color: var(--bd-primary);
        text-decoration: none;
    }

    .bd-chip.active {
        background: var(--bd-primary);
        border-color: var(--bd-primary);
        color: #fff;
        box-shadow: 0 6px 16px -6px rgba(143,26,64,.6);
    }

    .bd-chip.active:hover {
        color: #fff;
    }

    /* page-specific additions */
    .bd-icon-red {
        background: #ffe4e6;
        color: #e11d48;
    }

    .bd-hint {
        margin: 12px 2px 0;
        font-size: 12px;
        color: var(--bd-muted);
        line-height: 1.5;
    }

    .bd-mt {
        margin-top: 18px;
    }

    .bd-danger-card {
        border-color: #fecdd3;
    }

    .bd-danger-card .bd-card-head {
        margin-bottom: 16px;
    }

    .bd-btn-flush {
        margin-top: 0;
    }

    /* ---- additions for home / notice footer pages ---- */
    .bd-section-gap {
        margin-top: 24px;
    }

    .bd-muted {
        color: var(--bd-muted);
        font-weight: 500;
        font-size: 13px;
    }

    .bd-field select,
    .bd-field input[type=number] {
        width: 100%;
        height: 42px;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        color: var(--bd-text);
        transition: border-color .15s,box-shadow .15s;
        outline: 0;
        font-family: inherit;
    }

    .bd-field select {
        padding-right: 34px;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
    }

    .bd-field select:hover,
    .bd-field input[type=number]:hover {
        border-color: #cdb9ad;
    }

    .bd-field select:focus,
    .bd-field input[type=number]:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    /* Tables */
    .bd-table-wrap {
        overflow-x: auto;
        border: 1px solid var(--bd-border);
        border-radius: 12px;
    }

    .bd-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13.5px;
        min-width: 560px;
    }

    .bd-table th {
        background: #fbf6f2;
        color: var(--bd-muted);
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        text-align: left;
        padding: 12px 14px;
        white-space: nowrap;
    }

    .bd-table td {
        padding: 12px 14px;
        border-top: 1px solid var(--bd-border);
        vertical-align: middle;
        color: var(--bd-text);
    }

    .bd-table tbody tr:hover td {
        background: #fffdfb;
    }

    .bd-table tr.is-editing td {
        background: var(--bd-primary-soft);
    }

    .bd-th-actions,
    .bd-td-actions {
        text-align: right;
        white-space: nowrap;
    }

    .bd-td-actions {
        display: table-cell;
    }

    .bd-td-actions > * {
        display: inline-block;
        vertical-align: middle;
        margin-left: 4px;
    }

    .bd-inline {
        display: inline;
        margin: 0;
    }

    .bd-empty {
        text-align: center;
        color: var(--bd-muted);
        padding: 30px 14px !important;
    }

    .bd-empty a {
        color: var(--bd-primary);
        font-weight: 600;
    }

    .bd-url {
        display: inline-block;
        max-width: 220px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        vertical-align: bottom;
        font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
        font-size: 12.5px;
        color: #4a3a3f;
    }

    .bd-thumb {
        width: 64px;
        height: 46px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid var(--bd-border);
        display: block;
    }

    .bd-tag {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
    }

    .bd-tag-blue {
        background: #fbeaf0;
        color: #8f1a40;
    }

    .bd-tag-amber {
        background: #fef3c7;
        color: #b45309;
    }

    .bd-st {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border: 0;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: filter .15s;
        font-family: inherit;
    }

    .bd-st:hover {
        filter: brightness(.95);
    }

    .bd-st.on {
        background: #dcfce7;
        color: #15803d;
    }

    .bd-st.off {
        background: #f6ece4;
        color: #8a7a7f;
    }

    .bd-icon-btn {
        width: 34px;
        height: 34px;
        display: inline-grid;
        place-items: center;
        border-radius: 9px;
        border: 1px solid var(--bd-border-strong);
        background: #fff;
        color: #4a3a3f;
        cursor: pointer;
        text-decoration: none;
        transition: all .15s;
        padding: 0;
        font-size: 13px;
    }

    .bd-icon-btn:hover {
        background: var(--bd-primary-soft);
        border-color: var(--bd-primary);
        color: var(--bd-primary);
        text-decoration: none;
    }

    .bd-icon-btn.danger:hover {
        background: #fff1f2;
        border-color: #fecdd3;
        color: var(--bd-danger);
    }

    /* Card head with button, small buttons, misc */
    .bd-card-head .bd-head-btn {
        margin-left: auto;
    }

    .bd-btn-sm {
        height: 36px;
        padding: 0 14px;
        font-size: 13px;
    }

    .bd-hint-top {
        margin: -4px 2px 16px;
    }

    .bd-hint a {
        color: var(--bd-primary);
        font-weight: 600;
    }

    .bd-inline-alert {
        display: flex;
        gap: 10px;
        align-items: center;
        padding: 12px 14px;
        margin-bottom: 14px;
        border-radius: 10px;
        background: #fff1f2;
        border: 1px solid #fecdd3;
        color: #be123c;
        font-size: 13.5px;
    }

    .bd-form-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin-top: 20px;
        flex-wrap: wrap;
    }

    .bd-tabs-sm {
        margin: 18px 0 16px;
        padding: 3px;
    }

    .bd-tabs-sm .bd-tab {
        padding: 7px 12px;
        font-size: 12.5px;
        flex: 1;
    }

    /* Logo preview background switch */
    .bd-seg {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-bottom: 12px;
        font-size: 12px;
        color: var(--bd-muted);
    }

    .bd-seg button {
        border: 1px solid var(--bd-border-strong);
        background: #fff;
        color: #4a3a3f;
        border-radius: 8px;
        padding: 4px 12px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
    }

    .bd-seg button.active {
        background: var(--bd-primary);
        border-color: var(--bd-primary);
        color: #fff;
    }

    .bd-drop-logo.has-image {
        background: #f6ece4;
        min-height: 150px;
    }

    .bd-drop-logo.dark.has-image {
        background: #2a1218;
    }

    .bd-drop-logo {
        min-height: 150px;
    }

    /* ---- additions for canvas / mobile menu / admission pages ---- */
    .bd-sticky {
        position: sticky;
        top: 84px;
    }

    @media(max-width:1199px) {
        .bd-sticky {
            position: static;
        }
    }

    .bd-header-actions {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .bd-header-actions .bd-switch-form {
        margin: 0;
    }

    .bd-actionbar-inline {
        margin: 4px 0 0;
        padding: 12px 16px;
        bottom: 12px;
        border: 1px solid var(--bd-border);
        border-radius: 14px;
        box-shadow: 0 8px 24px -12px rgba(107,15,43,.25);
    }

    @media(max-width:767px) {
        .bd-actionbar-inline {
            margin: 4px 0 0;
            padding: 12px 14px;
        }
    }

    .bd-group-head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }

    .bd-group-head .bd-group-title {
        margin: 0;
    }

    .bd-group-head .bd-help {
        margin: 0;
    }

    .bd-group-flush {
        margin-top: 22px;
    }

    .bd-req {
        color: var(--bd-danger);
        font-weight: 700;
    }

    .bd-opt {
        color: #a89a9e;
        font-weight: 500;
        font-size: 12px;
    }

    .bd-badge {
        display: inline-block;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        padding: 1px 7px;
        line-height: 1.5;
    }

    .bd-badge-warn {
        background: #fde68a;
        color: #92400e;
    }

    .bd-badge-ok {
        background: #dcfce7;
        color: #166534;
    }

    .bd-badge-req {
        background: rgba(107,15,43,.07);
        color: var(--bd-danger);
    }

    .bd-tab.active .bd-badge-warn,
    .bd-tab.active .bd-badge-ok {
        filter: none;
    }

    .bd-toast-list {
        margin: 6px 0 0 16px;
        padding: 0;
        font-size: 13px;
        font-weight: 400;
    }

    .bd-toast span ul {
        list-style: disc;
    }

    .bd-drop-soft.has-image {
        background: #f6ece4;
        min-height: 120px;
    }

    .bd-note-card .bd-card-head {
        margin-bottom: 12px;
    }

    .bd-branch {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .bd-branch-icon {
        font-size: 10px;
        color: #a89a9e;
    }

    .bd-img-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        align-items: start;
    }

    @media(max-width:767px) {
        .bd-img-row {
            grid-template-columns: 1fr;
        }
    }

    .ars-img-preview {
        width: 100%;
        height: 170px;
        border-radius: 12px;
        border: 1px dashed #d9cbc2;
        background: #3a3a3a center / cover no-repeat;
        position: relative;
        overflow: hidden;
    }

    .ars-img-preview span {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-weight: 600;
        font-size: 13px;
        text-align: center;
        padding: 10px;
    }

    [data-ars-pane][hidden],
    [data-ars-prev][hidden] {
        display: none !important;
    }

    /* Live preview (mirrors the website sidebar) */
    .ars-prev {
        font-family: inherit;
        margin-top: 6px;
    }

    .ars-prev-menu {
        border: 1px solid #e7e7e7;
        background: #fff;
        margin-bottom: 18px;
    }

    .ars-prev-menu h5 {
        font-size: 19px;
        font-weight: 600;
        margin: 0;
        padding: 14px 16px;
        border-bottom: 1px solid #ececec;
        font-family: Georgia,"Times New Roman",serif;
        color: #111;
    }

    .ars-prev-menu ul {
        margin: 0;
        padding: 0;
    }

    .ars-prev-menu li {
        list-style: none;
        border-bottom: 1px solid #f0f0f0;
        padding: 11px 16px;
        font-size: 14px;
        color: #1f2937;
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .ars-prev-menu li:last-child {
        border-bottom: 0;
    }

    .ars-prev-info {
        background: #8b0c23;
        color: #fff;
        padding: 26px 20px;
        text-align: center;
        margin-bottom: 18px;
    }

    .ars-prev-info h5 {
        color: #fff;
        font-family: Georgia,"Times New Roman",serif;
        font-size: 20px;
        margin: 0 0 6px;
    }

    .ars-prev-info .ars-p-sub {
        font-family: Georgia,"Times New Roman",serif;
        font-size: 16px;
        margin: 0 0 18px;
    }

    .ars-prev-info .ars-p-contact h5 {
        font-size: 17px;
        margin-top: 4px;
    }

    .ars-prev-info .ars-p-contact a {
        display: block;
        color: #fff;
        font-size: 14px;
        text-decoration: none;
        margin: 2px 0;
        word-break: break-all;
    }

    .ars-prev-info .ars-p-social {
        margin-top: 18px;
    }

    .ars-prev-info .ars-p-icons {
        display: flex;
        justify-content: center;
        gap: 18px;
        font-size: 18px;
        flex-wrap: wrap;
    }

    .ars-prev-event {
        background: #333 center / cover no-repeat;
        color: #fff;
        padding: 14px;
    }

    .ars-prev-event-inner {
        border: 1px solid rgba(255,255,255,.18);
        padding: 22px 18px;
        text-align: center;
    }

    .ars-prev-event .ars-p-notice {
        font-weight: 600;
        font-size: 14px;
        margin: 0 0 14px;
        color: #fff;
    }

    .ars-prev-event h4 {
        color: #fff;
        font-family: Georgia,"Times New Roman",serif;
        font-size: 24px;
        line-height: 1.2;
        margin: 0 0 14px;
    }

    .ars-prev-event .ars-p-meta {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 6px 14px;
        font-size: 13px;
        margin-bottom: 16px;
    }

    .ars-prev-event .ars-p-btn {
        display: inline-block;
        background: #fff;
        color: #111;
        padding: 10px 18px;
        font-weight: 600;
        font-size: 14px;
    }

    .ars-prev-off {
        opacity: .45;
        filter: grayscale(.6);
    }

    /* ---- additions for events pages ---- */
    .bd-icon-slate {
        background: #f1e8e2;
        color: #4a3a3f;
    }

    .bd-icon-red {
        background: #ffe4e6;
        color: #e11d48;
    }

    .bd-btn-danger {
        background: var(--bd-danger);
        color: #fff;
        box-shadow: 0 6px 16px -6px rgba(225,29,72,.6);
    }

    .bd-btn-danger:hover {
        background: #be123c;
        color: #fff;
    }

    .bd-nowrap {
        white-space: nowrap;
    }

    .bd-stats {
        display: grid;
        grid-template-columns: repeat(3,minmax(0,1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .bd-stat {
        display: flex;
        align-items: center;
        gap: 14px;
        background: #fff;
        border: 1px solid var(--bd-border);
        border-radius: var(--bd-radius);
        padding: 16px 20px;
        box-shadow: var(--bd-shadow);
    }

    .bd-stat strong {
        display: block;
        font-size: 26px;
        line-height: 1.1;
        letter-spacing: -.02em;
    }

    .bd-stat span:not(.bd-icon) {
        font-size: 12.5px;
        color: var(--bd-muted);
        font-weight: 500;
    }

    @media(max-width:640px) {
        .bd-stats {
            grid-template-columns: 1fr;
        }
    }

    .bd-cell-title {
        font-weight: 700;
        line-height: 1.4;
        max-width: 460px;
    }

    .bd-cell-sub {
        color: var(--bd-muted);
        font-size: 12.5px;
        margin-top: 3px;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .bd-langs {
        display: flex;
        gap: 5px;
        margin-top: 8px;
        flex-wrap: wrap;
    }

    .bd-lang {
        font-size: 10.5px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 6px;
        background: #dcfce7;
        color: #15803d;
    }

    .bd-lang.miss {
        background: #f3e9e2;
        color: #a89a9e;
    }

    .bd-avatar {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        object-fit: cover;
        border: 1px solid var(--bd-border);
        background: #f6ece4;
        display: block;
    }

    .bd-empty-icon {
        display: block;
        font-size: 34px;
        color: #d9cbc2;
        margin-bottom: 10px;
    }

    .bd-fill {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #d9cbc2;
        margin-left: 2px;
    }

    .bd-tab.filled .bd-fill {
        background: #16a34a;
    }

    .bd-grid-3 {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    .bd-span-3 {
        grid-column: 1/-1;
    }

    @media(max-width:767px) {
        .bd-grid-3 {
            grid-template-columns: 1fr;
        }
    }

    .bd-field textarea.bd-tall {
        min-height: 260px;
    }

    .bd-check {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-top: 12px;
        font-size: 13.5px;
        font-weight: 600;
        cursor: pointer;
    }

    .bd-check input {
        width: 17px;
        height: 17px;
    }

    /* Side picture box (events) */
    .bd-side {
        border: 1px solid var(--bd-border);
        border-radius: 14px;
        padding: 16px;
        align-self: start;
        background: #fffdfb;
    }

    .bd-side h4 {
        margin: 0 0 12px;
        font-size: 14px;
        font-weight: 700;
    }

    .bd-pv {
        width: 100%;
        aspect-ratio: 3/2;
        border-radius: 10px;
        background: #f3e9e2;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #a89a9e;
        font-size: 30px;
        margin-bottom: 12px;
    }

    .bd-pv img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .bd-pv-wide {
        aspect-ratio: 16/5;
    }

    .bd-pv-square {
        aspect-ratio: 1/1;
        max-width: 200px;
        margin-left: auto;
        margin-right: auto;
    }

    .bd-banner-box {
        max-width: 520px;
    }

    /* Segmented radio (Show / Hide) */
    .bd-radio-seg {
        display: flex;
        gap: 4px;
        padding: 4px;
        background: #f6ece4;
        border-radius: 10px;
        height: 42px;
    }

    .bd-radio-seg label {
        flex: 1;
        margin: 0;
        cursor: pointer;
    }

    .bd-radio-seg input {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
    }

    .bd-radio-seg span {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        height: 100%;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        color: var(--bd-muted);
        transition: all .15s;
    }

    .bd-radio-seg input:checked + span {
        background: #fff;
        color: var(--bd-primary);
        box-shadow: 0 1px 3px rgba(107,15,43,.12);
    }

    .bd-radio-seg input:focus-visible + span {
        outline: 2px solid var(--bd-primary);
    }

    /* Modals */
    .bd-modal {
        position: fixed;
        inset: 0;
        z-index: 2000;
        display: none;
        align-items: flex-start;
        justify-content: center;
        padding: 5vh 16px;
        background: rgba(0,0,0,.5);
        overflow-y: auto;
    }

    .bd-modal.open {
        display: flex;
    }

    .bd-dialog {
        background: #fff;
        border-radius: 18px;
        width: 100%;
        max-width: 960px;
        box-shadow: 0 30px 80px rgba(107,15,43,.35);
        animation: bdIn .18s ease-out;
        font-family: 'Inter',system-ui,sans-serif;
        color: var(--bd-text);
    }

    .bd-dialog.md {
        max-width: 720px;
    }

    .bd-dialog.sm {
        max-width: 440px;
    }

    @keyframes bdIn {
        from {
            opacity: 0;
            transform: translateY(10px) scale(.985);
        }

        to {
            opacity: 1;
            transform: none;
        }
    }

    .bd-dialog * {
        box-sizing: border-box;
    }

    .bd-mh {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 18px 26px;
        border-bottom: 1px solid var(--bd-border);
    }

    .bd-mh h3 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 12px;
        color: var(--bd-text);
    }

    .bd-mh .bd-icon {
        width: 38px;
        height: 38px;
        font-size: 15px;
    }

    .bd-x {
        border: 0;
        background: #f6ece4;
        width: 38px;
        height: 38px;
        border-radius: 50%;
        cursor: pointer;
        font-size: 15px;
        color: #4a3a3f;
    }

    .bd-x:hover {
        background: #ecdfd5;
    }

    .bd-mb {
        padding: 24px 26px;
    }

    .bd-mf {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        padding: 16px 26px;
        border-top: 1px solid var(--bd-border);
        background: #fffdfb;
        border-radius: 0 0 18px 18px;
    }

    .bd-modal-grid {
        display: grid;
        grid-template-columns: minmax(0,1fr) 260px;
        gap: 24px;
    }

    .bd-modal-row {
        display: grid;
        grid-template-columns: repeat(4,minmax(0,1fr));
        gap: 16px;
        margin-top: 6px;
        padding-top: 20px;
        border-top: 1px dashed var(--bd-border);
    }

    .bd-modal-row-2 {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .bd-modal-text {
        margin: 0;
        line-height: 1.6;
        color: #4a3a3f;
    }

    @media(max-width:860px) {
        .bd-modal-grid {
            grid-template-columns: 1fr;
        }

        .bd-modal-row {
            grid-template-columns: 1fr 1fr;
        }

        .bd-mh,
        .bd-mb,
        .bd-mf {
            padding-left: 18px;
            padding-right: 18px;
        }
    }

    @media(prefers-reduced-motion:reduce) {
        .bd-dialog {
            animation: none;
        }
    }

    /* Details page: picker, section nav, labels */
    .bd-picker-card {
        padding: 16px 20px;
        margin-bottom: 16px;
    }

    .bd-picker {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
    }

    .bd-picker-main {
        flex: 1;
        min-width: 240px;
    }

    .bd-picker-main label {
        display: block;
        font-size: 12px;
        font-weight: 700;
        color: var(--bd-muted);
        text-transform: uppercase;
        letter-spacing: .06em;
        margin: 0 0 6px;
    }

    .bd-picker-main select {
        width: 100%;
        height: 42px;
        padding: 0 34px 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        font-weight: 600;
        color: var(--bd-text);
        outline: 0;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
    }

    .bd-picker-main select:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    .bd-picker-meta {
        display: flex;
        gap: 16px;
        color: var(--bd-muted);
        font-size: 13px;
        font-weight: 600;
        flex-wrap: wrap;
    }

    .bd-picker-meta i {
        margin-right: 6px;
    }

    .bd-secnav {
        position: sticky;
        top: 70px;
        z-index: 30;
        display: flex;
        gap: 6px;
        padding: 6px;
        margin-bottom: 24px;
        background: rgba(255,255,255,.92);
        backdrop-filter: saturate(180%) blur(10px);
        border: 1px solid var(--bd-border);
        border-radius: 14px;
        box-shadow: var(--bd-shadow);
        overflow-x: auto;
        scrollbar-width: none;
    }

    .bd-secnav::-webkit-scrollbar {
        display: none;
    }

    .bd-secnav a {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 14px;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 600;
        color: #4a3a3f;
        text-decoration: none;
        white-space: nowrap;
        transition: all .15s;
    }

    .bd-secnav a span {
        display: inline-grid;
        place-items: center;
        width: 20px;
        height: 20px;
        border-radius: 6px;
        background: #f3e9e2;
        font-size: 11px;
        font-weight: 700;
    }

    .bd-secnav a:hover {
        background: #f6ece4;
        color: var(--bd-text);
        text-decoration: none;
    }

    .bd-secnav a.active {
        background: var(--bd-primary-soft);
        color: var(--bd-primary);
    }

    .bd-secnav a.active span {
        background: var(--bd-primary);
        color: #fff;
    }

    .bd-section {
        display: block;
        margin-bottom: 24px;
        scroll-margin-top: 130px;
    }

    .bd-section > .bd-card {
        margin-bottom: 0;
    }

    .bd-card-head h2 .bd-tag {
        margin-left: 8px;
        vertical-align: middle;
        font-size: 11px;
    }

    .bd-card-head p a {
        color: var(--bd-primary);
        font-weight: 600;
    }

    .bd-label-row {
        display: grid;
        grid-template-columns: 220px minmax(0,1fr);
        gap: 16px;
        align-items: center;
        padding: 10px 0;
        border-bottom: 1px solid #f1e8e2;
    }

    .bd-label-row:last-of-type {
        border-bottom: 0;
    }

    .bd-label-row b {
        font-size: 13.5px;
    }

    .bd-label-row small {
        display: block;
        color: var(--bd-muted);
        font-weight: 500;
        margin-top: 2px;
        word-break: break-word;
    }

    .bd-label-row input {
        width: 100%;
        height: 42px;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        font-size: 14px;
        outline: 0;
        font-family: inherit;
    }

    .bd-label-row input:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    @media(max-width:767px) {
        .bd-label-row {
            grid-template-columns: 1fr;
        }
    }

    .bd-noevent {
        text-align: center;
        padding: 50px 20px;
    }

    .bd-noevent i {
        font-size: 42px;
        color: #d9cbc2;
        display: block;
        margin-bottom: 12px;
    }

    .bd-noevent p {
        color: var(--bd-muted);
        margin-bottom: 18px;
    }

    .bd-modal .bd-form-actions {
        margin-top: 0;
    }

    .bd-modal .bd-group-flush {
        margin-top: 8px;
        padding-top: 18px;
    }

    /* ---- additions for the scholarship page ---- */
    .bd-card-head {
        flex-wrap: wrap;
    }

    .bd-head-group {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-left: auto;
        align-items: center;
    }

    .bd-head-group form {
        margin: 0;
    }

    .bd-stats-4 {
        grid-template-columns: repeat(4,minmax(0,1fr));
    }

    @media(max-width:1100px) {
        .bd-stats-4 {
            grid-template-columns: repeat(2,minmax(0,1fr));
        }
    }

    @media(max-width:560px) {
        .bd-stats-4 {
            grid-template-columns: 1fr;
        }
    }

    .bd-stat strong small {
        font-size: 15px;
        font-weight: 600;
        color: var(--bd-muted);
    }

    .bd-grid-lang {
        grid-template-columns: repeat(auto-fit,minmax(200px,1fr));
    }

    [data-lang-pane][hidden] {
        display: none !important;
    }

    .bd-tabpane {
        display: none;
    }

    .bd-tabpane.active {
        display: block;
        animation: bdFade .25s ease;
    }

    .bd-tabs-sec {
        margin-bottom: 22px;
    }

    .bd-tabs-sec .bd-tab i {
        font-size: 13px;
        color: var(--bd-muted);
    }

    .bd-tabs-sec .bd-tab.active i {
        color: var(--bd-primary);
    }

    .bd-tabs-sec .bd-badge {
        margin-left: 2px;
    }

    .bd-anchor {
        scroll-margin-top: 130px;
    }

    .bd-subhead {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }

    .bd-subhead h3 {
        margin: 0;
        font-size: 17px;
        font-weight: 700;
        letter-spacing: -.01em;
    }

    .bd-title-form {
        background: #fffdfb;
        border: 1px solid var(--bd-border);
        border-radius: 14px;
        padding: 16px 18px;
        margin-bottom: 20px;
    }

    .bd-title-label {
        font-size: 12.5px;
        font-weight: 700;
        color: #4a3a3f;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .bd-title-label i {
        color: var(--bd-primary);
    }

    .bd-title-label span {
        color: var(--bd-muted);
        font-weight: 500;
    }

    .bd-title-actions {
        display: flex;
        justify-content: flex-end;
        margin-top: 12px;
    }

    .bd-filter {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: center;
        margin-bottom: 16px;
    }

    .bd-filter .bd-input-icon {
        flex: 1;
        min-width: 240px;
    }

    .bd-filter input[type=text],
    .bd-filter select {
        width: 100%;
        height: 42px;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        color: var(--bd-text);
        outline: 0;
        font-family: inherit;
    }

    .bd-filter input[type=text] {
        padding-left: 40px;
    }

    .bd-filter select {
        width: auto;
        min-width: 160px;
        padding-right: 34px;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
    }

    .bd-filter input[type=text]:focus,
    .bd-filter select:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    .bd-lang-note {
        font-size: 12.5px;
        color: var(--bd-muted);
        margin: -4px 0 16px;
    }

    .bd-mono {
        font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
        font-size: 12px;
        color: #4a3a3f;
    }

    .bd-wrap {
        white-space: normal;
        max-width: 520px;
        line-height: 1.5;
    }

    .bd-swatch {
        display: inline-block;
        width: 14px;
        height: 14px;
        border-radius: 4px;
        border: 1px solid rgba(0,0,0,.12);
        vertical-align: -2px;
        margin-right: 8px;
    }

    .bd-swatch.rt-theme-bg {
        background: #f3f4f6;
    }

    .bd-swatch.rt-primary-bg {
        background: #890c25;
    }

    .bd-cell-sm {
        font-size: 13.5px;
    }

    .bd-muted-note {
        color: var(--bd-muted);
        font-size: 13px;
        margin: 12px 0 0;
    }

    .bd-mt-sm {
        margin-top: 10px;
    }

    .bd-field-error {
        color: var(--bd-danger);
        font-size: 12.5px;
        margin-top: 8px;
    }

    /* Intro */
    .bd-intro {
        display: grid;
        grid-template-columns: minmax(0,340px) minmax(0,1fr);
        gap: 26px;
        align-items: start;
    }

    .bd-intro-img img {
        width: 100%;
        aspect-ratio: 4/3;
        object-fit: cover;
        border-radius: 14px;
        display: block;
        border: 1px solid var(--bd-border);
        background: #f3e9e2;
    }

    .bd-eyebrow {
        display: inline-block;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: var(--bd-primary);
        background: var(--bd-primary-soft);
        padding: 4px 10px;
        border-radius: 999px;
        margin-bottom: 12px;
    }

    .bd-intro-text h3 {
        font-size: 22px;
        font-weight: 700;
        letter-spacing: -.01em;
        margin: 0 0 10px;
        line-height: 1.3;
    }

    .bd-intro-text p {
        color: #4a3a3f;
        line-height: 1.75;
        margin: 0;
        white-space: pre-line;
    }

    @media(max-width:860px) {
        .bd-intro {
            grid-template-columns: 1fr;
        }
    }

    .bd-intro-edit {
        display: grid;
        grid-template-columns: 200px 1fr;
        gap: 18px;
        align-items: center;
        margin-bottom: 22px;
    }

    .bd-pv-intro {
        aspect-ratio: 4/3;
        margin: 0;
    }

    @media(max-width:560px) {
        .bd-intro-edit {
            grid-template-columns: 1fr;
        }
    }

    /* Website previews */
    .bd-preview-box {
        margin-top: 24px;
        border: 1px dashed var(--bd-border-strong);
        border-radius: 14px;
        padding: 18px 20px;
        background: #fffdfb;
    }

    .bd-preview-bar {
        font-size: 12px;
        font-weight: 700;
        color: var(--bd-muted);
        text-transform: uppercase;
        letter-spacing: .06em;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .bd-preview-bar span {
        text-transform: none;
        letter-spacing: 0;
        font-weight: 500;
    }

    .bd-preview-title {
        font-size: 20px;
        font-weight: 700;
        margin: 0 0 14px;
        letter-spacing: -.01em;
    }

    .bd-preview-text {
        color: #4a3a3f;
        line-height: 1.7;
        margin: 0 0 12px;
        white-space: pre-line;
    }

    .bd-sch-grid {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 16px;
    }

    @media(max-width:860px) {
        .bd-sch-grid {
            grid-template-columns: 1fr;
        }
    }

    .sch-card {
        border-radius: 14px;
        padding: 22px;
        box-shadow: 0 10px 24px rgba(107,15,43,.08);
    }

    .sch-card.rt-theme-bg {
        background: #f3f4f6;
        color: #111827;
    }

    .sch-card.rt-primary-bg {
        background: #890c25;
        color: #fff;
    }

    .sch-title {
        font-size: 18px;
        font-weight: 700;
        margin: 0 0 10px;
    }

    .sch-amount {
        margin: 0 0 10px;
        font-weight: 600;
    }

    .sch-card u {
        font-weight: 700;
    }

    .sch-card p {
        margin: 6px 0 12px;
        opacity: .92;
    }

    .bd-bullets {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .bd-bullets li {
        position: relative;
        padding-left: 26px;
        margin: 9px 0;
        color: #1f2937;
    }

    .bd-bullets li:before {
        content: "";
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #890c25;
        position: absolute;
        left: 0;
        top: .5em;
    }

    .bd-acc {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .bd-acc-item {
        border: 1px solid var(--bd-border);
        border-radius: 12px;
        background: #fff;
        overflow: hidden;
    }

    .bd-acc-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        border: 0;
        background: transparent;
        padding: 14px 18px;
        text-align: left;
        font-weight: 600;
        font-size: 14.5px;
        color: var(--bd-text);
        cursor: pointer;
        font-family: inherit;
    }

    .bd-acc-btn i {
        font-size: 12px;
        color: var(--bd-muted);
        transition: transform .2s;
    }

    .bd-acc-item.open .bd-acc-btn i {
        transform: rotate(180deg);
    }

    .bd-acc-item.open .bd-acc-btn {
        background: var(--bd-primary-soft);
        color: var(--bd-primary);
    }

    .bd-acc-body {
        display: none;
        padding: 14px 18px;
        border-top: 1px solid var(--bd-border);
    }

    .bd-acc-item.open .bd-acc-body {
        display: block;
    }

    .bd-acc-body p {
        margin: 0;
        color: #4a3a3f;
        line-height: 1.7;
        white-space: pre-line;
    }

    /* Requirements list editor */
    .bd-li-editor {
        border: 1px solid var(--bd-border);
        border-radius: 14px;
        padding: 12px;
        background: #fffdfb;
    }

    .bd-li {
        display: flex;
        gap: 8px;
        align-items: center;
        margin-bottom: 10px;
    }

    .bd-li:last-child {
        margin-bottom: 0;
    }

    .bd-li-inputs {
        flex: 1;
        min-width: 0;
    }

    .bd-li-inputs input {
        width: 100%;
        height: 42px;
        padding: 0 14px;
        border: 1px solid var(--bd-border-strong);
        border-radius: 10px;
        background: #fff;
        font-size: 14px;
        outline: 0;
        font-family: inherit;
    }

    .bd-li-inputs input:focus {
        border-color: var(--bd-primary);
        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
    }

    .bd-li .bd-icon-btn {
        flex: none;
    }

    /* Applications */
    .bd-app-counts {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .bd-pill-st {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 13px;
        border-radius: 999px;
        font-weight: 700;
        font-size: 12.5px;
        white-space: nowrap;
    }

    .bd-pill-st.st-total {
        background: #f3e9e2;
        color: #2a1218;
    }

    .bd-pill-st.st-new {
        background: #e0f2fe;
        color: #0369a1;
    }

    .bd-pill-st.st-review {
        background: #fef3c7;
        color: #92400e;
    }

    .bd-pill-st.st-approved {
        background: #dcfce7;
        color: #166534;
    }

    .bd-pill-st.st-rejected {
        background: #fee2e2;
        color: #991b1b;
    }

    .bd-student {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .bd-initial {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: var(--bd-primary-soft);
        color: var(--bd-primary);
        font-weight: 700;
        flex: none;
    }

    .bd-modal-row-3 {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    .bd-modal-row-4 {
        grid-template-columns: repeat(4,minmax(0,1fr));
    }

    @media(max-width:860px) {
        .bd-modal-row-3,
        .bd-modal-row-4 {
            grid-template-columns: 1fr 1fr;
        }
    }

    .bd-modal .bd-group {
        margin-top: 18px;
    }

    /* ===== Nexora theme: maroon + gold + cream, serif headings (same tokens as the curriculum pages) ===== */
    :root {
        --bd-radius: 22px;
        --bd-shadow: 0 6px 18px -12px rgba(107,15,43,.18);
        --bd-gold: #c9a46a;
        --bd-serif: 'Cormorant Garamond',Georgia,serif;
        --bd-grad-hero: linear-gradient(120deg,#5e0b27 0%,#8f1a40 55%,#b3264f 100%);
        --bd-grad-accent: linear-gradient(135deg,#6b0f2b,#a31d49);
    }

    .main-panel .content-wrapper.bd-wrapper {
        background: #fff;
    }

    /* hero (page header) */
    .bd-header {
        position: relative;
        overflow: hidden;
        align-items: center;
        border-radius: 26px;
        padding: 28px 30px;
        margin-bottom: 20px;
        color: #fff;
        background: repeating-linear-gradient(135deg,rgba(255,255,255,.045) 0 2px,transparent 2px 16px),var(--bd-grad-hero);
        box-shadow: 0 22px 44px -20px rgba(107,15,43,.6);
    }

    .bd-header::before,
    .bd-header::after {
        content: "";
        position: absolute;
        border-radius: 50%;
        background: rgba(255,255,255,.08);
        pointer-events: none;
    }

    .bd-header::before {
        width: 280px;
        height: 280px;
        right: -60px;
        top: -110px;
    }

    .bd-header::after {
        width: 180px;
        height: 180px;
        right: 150px;
        bottom: -110px;
    }

    .bd-header>* {
        position: relative;
        z-index: 1;
    }

    .bd-h1 {
        font-family: var(--bd-serif);
        font-size: 38px;
        font-weight: 700;
        letter-spacing: 0;
        line-height: 1.1;
        color: #fff;
        margin: 6px 0 8px;
    }

    .bd-sub {
        color: rgba(255,255,255,.84);
        max-width: 640px;
    }

    .bd-crumbs,
    .bd-crumbs a {
        color: rgba(255,255,255,.78);
    }

    .bd-crumbs a:hover {
        color: #fff;
    }

    .bd-crumbs strong {
        color: #fff;
    }

    .bd-header .bd-btn-ghost {
        background: rgba(255,255,255,.14);
        border-color: rgba(255,255,255,.35);
        color: #fff;
    }

    .bd-header .bd-btn-ghost:hover {
        background: rgba(255,255,255,.24);
        color: #fff;
    }

    .bd-header .bd-btn-primary {
        background: #fff;
        color: #8f1a40;
        border-bottom-color: var(--bd-gold);
    }

    /* stats */
    .bd-stat {
        border-radius: 18px;
        border-color: #eadfd8;
    }

    .bd-stat strong {
        font-family: var(--bd-serif);
        font-size: 28px;
        font-weight: 700;
        letter-spacing: 0;
        font-variant-numeric: lining-nums;
        font-feature-settings: "lnum" 1;
    }

    .bd-stat strong small {
        font-family: 'Inter',system-ui,sans-serif;
    }

    .bd-icon-blue,
    .bd-icon-pink {
        background: #fbeaf0;
        color: #8f1a40;
    }

    .bd-icon-violet {
        background: #f3e8ee;
        color: #6b0f2b;
    }

    .bd-icon-green,
    .bd-icon-amber {
        background: #fbf3e3;
        color: #a9812f;
    }

    .bd-stat .bd-icon-green {
        background: #fbeaf0;
        color: #8f1a40;
    }

    .bd-stat .bd-icon-pink {
        background: #f3e8ee;
        color: #6b0f2b;
    }

    .bd-stat .bd-icon-violet {
        background: #fbf3e3;
        color: #a9812f;
    }

    /* section navigation + tabs */
    .bd-secnav {
        background: rgba(255,255,255,.94);
        border-color: #eadfd8;
        border-radius: 18px;
    }

    .bd-secnav a {
        border-radius: 12px;
    }

    .bd-secnav a span {
        background: #fbeaf0;
        color: #8f1a40;
    }

    .bd-secnav a:hover {
        background: #fbf3ee;
        color: #8f1a40;
    }

    .bd-secnav a.active {
        background: var(--bd-grad-accent);
        color: #fff;
        box-shadow: 0 10px 20px -10px rgba(107,15,43,.7);
    }

    .bd-secnav a.active span {
        background: rgba(255,255,255,.22);
        color: #fff;
    }

    .bd-tabs {
        border-radius: 14px;
    }

    .bd-tab {
        border-radius: 11px;
    }

    .bd-tab.active {
        background: var(--bd-grad-accent);
        color: #fff;
        box-shadow: 0 10px 20px -10px rgba(107,15,43,.7);
    }

    .bd-tab.active .bd-tab-code {
        background: rgba(255,255,255,.22);
        color: #fff;
    }

    .bd-tabs-sec .bd-tab.active i {
        color: #fff;
    }

    .bd-tabs-sm .bd-tab.active {
        background: #8f1a40;
        color: #fff;
        box-shadow: 0 4px 10px rgba(143,26,64,.3);
    }

    /* cards */
    .bd-card {
        border-color: #eadfd8;
    }

    .bd-card-head h2 {
        font-family: var(--bd-serif);
        font-size: 23px;
        font-weight: 700;
        letter-spacing: 0;
    }

    .bd-card-head > .bd-icon:not(.bd-icon-red):not(.bd-icon-slate) {
        background: var(--bd-grad-accent);
        color: #fff;
        border-bottom: 3px solid var(--bd-gold);
        font-weight: 800;
        font-variant-numeric: lining-nums;
    }

    .bd-intro-text h3 {
        font-family: var(--bd-serif);
        font-size: 26px;
        font-weight: 700;
        letter-spacing: 0;
    }

    .bd-table-wrap {
        border-radius: 16px;
        border-color: #eadfd8;
    }

    /* buttons */
    .bd-btn {
        border-radius: 12px;
    }

    .bd-btn-primary {
        background: var(--bd-grad-accent);
        border-bottom: 3px solid var(--bd-gold);
        box-shadow: 0 12px 22px -12px rgba(107,15,43,.7);
    }

    .bd-btn-primary:hover {
        background: var(--bd-grad-accent);
        filter: brightness(1.07);
        box-shadow: 0 14px 24px -12px rgba(107,15,43,.8);
    }

    .bd-icon-btn {
        border-radius: 10px;
    }

    /* modals */
    .bd-dialog {
        border-radius: 26px;
        box-shadow: 0 30px 70px -20px rgba(0,0,0,.4);
    }

    .bd-mh h3 {
        font-family: var(--bd-serif);
        font-size: 23px;
        font-weight: 700;
        letter-spacing: 0;
    }

    .bd-mf {
        border-radius: 0 0 26px 26px;
    }

    @media(max-width:767px) {
        .bd-header {
            padding: 22px 20px;
        }

        .bd-h1 {
            font-size: 28px;
        }
    }

    /* ===== Hero: blush-cream gradient + gold rings + dots (Scholarship Portal look) ===== */
    .bd-header {
        color: var(--bd-text);
        border: 1px solid #f0dcd3;
        background: radial-gradient(circle at 100% 0,transparent 0 300px,rgba(201,164,106,.38) 301px 303px,transparent 304px 372px,rgba(201,164,106,.30) 373px 375px,transparent 376px),linear-gradient(120deg,#f6dde0 0%,#fbeeea 42%,#fdf5ef 70%,#f4e2c9 100%);
        box-shadow: 0 22px 44px -28px rgba(107,15,43,.35);
    }

    .bd-header::before {
        width: 230px;
        height: 230px;
        border-radius: 40px;
        right: -50px;
        bottom: -100px;
        top: auto;
        transform: rotate(32deg);
        background: linear-gradient(135deg,rgba(238,200,184,.6),rgba(238,200,184,.18));
    }

    .bd-header::after {
        width: 96px;
        height: 250px;
        right: 190px;
        top: 24px;
        bottom: auto;
        border-radius: 0;
        background: radial-gradient(circle,rgba(143,26,64,.2) 0 3px,transparent 3.6px) 0 0/48px 50px;
    }

    .bd-h1 {
        color: #2a1218;
    }

    .bd-sub {
        color: #6b5a60;
    }

    .bd-crumbs,
    .bd-crumbs a {
        color: #8a7a7f;
    }

    .bd-crumbs a:hover {
        color: #8f1a40;
    }

    .bd-crumbs strong {
        color: #2a1218;
    }

    .bd-header .bd-btn-ghost {
        background: #fff;
        border-color: #eadfd8;
        color: #8f1a40;
    }

    .bd-header .bd-btn-ghost:hover {
        background: #fbeaf0;
        color: #6b0f2b;
    }

    @media(max-width:767px) {
        .bd-header::after {
            display: none;
        }

        .bd-header::before {
            width: 170px;
            height: 170px;
            right: -60px;
            bottom: -80px;
        }
    }
</style>
</head>
<body>
<div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
        <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
            <a class="navbar-brand brand-logo me-5" href="index.php">
                <img src="images/nexora-logo.png" class="me-2" alt="logo" />
            </a>
            <a class="navbar-brand brand-logo-mini" href="index.php">
                <img src="images/logo-mini.png" alt="logo" />
            </a>
        </div>

        <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
            <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                <span class="fa-solid fa-bars"></span>
            </button>
            <ul class="navbar-nav navbar-nav-right">
                <li class="nav-item nav-profile dropdown">
                    <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
                    </div>
                </li>
            </ul>
            <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
                <span class="fa-solid fa-bars"></span>
            </button>
        </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

        <div class="main-panel">
            <div class="content-wrapper bd-wrapper">
                <?php
                $wsAllCards    = array_merge($wsCards['merit'], $wsCards['specialized']);
                $wsActiveCards = count(array_filter($wsAllCards, function ($c) { return $c['status'] === 'Active'; }));
                $wsLabelGroups = [
                    'Scholarship Card'  => ['amount_label', 'eligibility_label', 'application_label'],
                    'Form Fields'       => ['ph_first_name', 'ph_last_name', 'ph_email', 'ph_phone', 'ph_dob', 'ph_gender', 'opt_male', 'opt_female', 'ph_country', 'ph_citizenship', 'ph_college', 'ph_gpa'],
                    'Submit Button'     => ['btn_submit'],
                    'Messages & Errors' => ['msg_success', 'err_first_name', 'err_last_name', 'err_email', 'err_phone', 'err_dob', 'err_too_long', 'err_failed'],
                ];
                $wsGroupedKeys = array_merge(...array_values($wsLabelGroups));
                $wsLeftover = array_values(array_diff(array_keys($WS_LABELS), $wsGroupedKeys));
                if ($wsLeftover) {
                    $wsLabelGroups['Other'] = $wsLeftover;
                }
                $wsWideLabels = ['msg_success', 'err_first_name', 'err_last_name', 'err_email', 'err_phone', 'err_dob', 'err_too_long', 'err_failed'];
                $wsGroupIcon = ['Scholarship Card' => 'fa-award', 'Form Fields' => 'fa-pen-to-square', 'Submit Button' => 'fa-paper-plane', 'Messages & Errors' => 'fa-message', 'Other' => 'fa-tag'];
                ?>

                <div class="bd-page">

                    <!-- Toasts -->
                    <div class="bd-toasts" aria-live="polite">
                        <?php if ($wsFlash): ?>
                            <div class="bd-toast <?= $wsFlash['type'] === 'success' ? 'bd-toast-success' : 'bd-toast-error' ?>" role="<?= $wsFlash['type'] === 'success' ? 'status' : 'alert' ?>">
                                <i class="fa-solid <?= $wsFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                                <span><?= ws_e($wsFlash['text']) ?></span>
                                <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Page header -->
                    <header class="bd-header">
                        <div>
                            <nav class="bd-crumbs" aria-label="Breadcrumb">
                                <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                                <i class="fa-solid fa-chevron-right"></i>
                                <strong>Scholarship</strong>
                            </nav>
                            <h1 class="bd-h1">Scholarship Page</h1>
                            <p class="bd-sub">Intro, scholarships, requirements, FAQ, fixed labels and student applications, all in five languages.</p>
                        </div>
                        <div class="bd-header-actions">
                            <a class="bd-btn bd-btn-ghost" href="../scholarship.php" target="_blank" rel="noopener">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i> View Page
                            </a>
                        </div>
                    </header>

                    <?php if ($wsDbError !== ''): ?>
                        <div class="bd-inline-alert"><i class="fa-solid fa-database"></i> <?= ws_e($wsDbError) ?></div>
                    <?php endif; ?>

                    <!-- Stats -->
                    <div class="bd-stats bd-stats-4">
                        <div class="bd-stat">
                            <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-medal"></i></span>
                            <div><strong><?= (int)$wsActiveCards ?><small>/<?= count($wsAllCards) ?></small></strong><span>Active scholarships</span></div>
                        </div>
                        <div class="bd-stat">
                            <span class="bd-icon bd-icon-green"><i class="fa-solid fa-list-check"></i></span>
                            <div><strong><?= count($wsReqItems) ?></strong><span>Requirement items</span></div>
                        </div>
                        <div class="bd-stat">
                            <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-circle-question"></i></span>
                            <div><strong><?= count($wsFaqs) ?></strong><span>FAQ entries</span></div>
                        </div>
                        <div class="bd-stat">
                            <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-file-pen"></i></span>
                            <div>
                                <strong><?= count($wsApps) ?></strong><span>Applications<?= (int)$wsAppCounts['new'] ? ' &middot; ' . (int)$wsAppCounts['new'] . ' new' : '' ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Section navigation -->
                    <nav class="bd-secnav" aria-label="Sections">
                        <a href="#intro"><span>1</span> Intro</a>
                        <a href="#scholarships"><span>2</span> Scholarships</a>
                        <a href="#requirements"><span>3</span> Requirements</a>
                        <a href="#faq"><span>4</span> FAQ</a>
                        <a href="#labels"><span>5</span> Labels</a>
                        <a href="#applications"><span>6</span> Applications</a>
                    </nav>

                    <!-- ================= 1. Program intro ================= -->
                    <section class="bd-card bd-section" id="intro">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-blue">1</span>
                            <div><h2>Program Intro</h2><p>The image, title and paragraph at the top of scholarship.php.</p></div>
                            <div class="bd-head-group">
                                <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-ws-open="wsIntroModal">
                                    <i class="fa-solid fa-pen-to-square"></i> Edit Block
                                </button>
                                <form method="post" class="bd-inline" onsubmit="return confirm('Reset the program intro block (all 5 languages) to default?');">
                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                    <input type="hidden" name="ws_action" value="intro_reset">
                                    <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                                </form>
                            </div>
                        </div>

                        <div class="bd-intro">
                            <div class="bd-intro-img"><img src="<?= ws_e(ws_img_src($wsIntroImage)) ?>" alt="Program"></div>
                            <div class="bd-intro-text">
                                <span class="bd-eyebrow">Preview &middot; English</span>
                                <h3><?= ws_e($ws['intro_title_en']) ?></h3>
                                <p><?= ws_e($ws['intro_description_en']) ?></p>
                                <div class="bd-langs"><?= ws_chips($ws, ['intro_title', 'intro_description']) ?></div>
                            </div>
                        </div>
                    </section>

                    <!-- ================= 2. Scholarships ================= -->
                    <section class="bd-card bd-section" id="scholarships">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-violet">2</span>
                            <div><h2>Scholarships</h2><p>Cards shown in two sections on the page.</p></div>
                        </div>

                        <div class="bd-tabs bd-tabs-sec" role="tablist" aria-label="Scholarship sections">
                            <?php foreach ($WS_SECTIONS as $sec => $label): ?>
                                <button type="button" role="tab" class="bd-tab<?= $sec === 'merit' ? ' active' : '' ?>" data-ws-tab="<?= $sec ?>-pane" aria-selected="<?= $sec === 'merit' ? 'true' : 'false' ?>">
                                    <i class="fa-solid <?= $WS_SECTION_ICON[$sec] ?>"></i> <?= ws_e($label) ?>
                                    <span class="bd-badge bd-badge-ok"><?= count($wsCards[$sec]) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <?php foreach ($WS_SECTIONS as $sec => $label): ?>
                            <?php
                            $tableId = 'tbl-' . $sec;
                            $titleCol = $WS_SECTION_TITLE_COL[$sec];
                            ?>
                            <div class="bd-tabpane<?= $sec === 'merit' ? ' active' : '' ?>" id="<?= $sec ?>-pane" role="tabpanel">
                                <div id="cards-<?= $sec ?>" class="bd-anchor">

                                    <div class="bd-subhead">
                                        <h3><?= ws_e($label) ?></h3>
                                        <div class="bd-head-group">
                                            <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-ws-card-add="<?= $sec ?>" data-next-order="<?= (int)$wsNextOrder[$sec] ?>">
                                                <i class="fa-solid fa-plus"></i> Add Scholarship
                                            </button>
                                            <form method="post" class="bd-inline" onsubmit="return confirm('Reset <?= ws_e($label) ?> to default? All cards of this section will be replaced.');">
                                                <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                <input type="hidden" name="ws_action" value="cards_reset">
                                                <input type="hidden" name="section" value="<?= $sec ?>">
                                                <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset to Default</button>
                                            </form>
                                        </div>
                                    </div>

                                    <form method="post" class="bd-title-form">
                                        <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                        <input type="hidden" name="ws_action" value="section_title_save">
                                        <input type="hidden" name="section" value="<?= $sec ?>">
                                        <div class="bd-title-label"><i class="fa-solid fa-heading"></i> Section title <span>(shows on the website)</span></div>
                                        <?= ws_lang_inputs('section_title', ws_row_langs($ws, $titleCol)) ?>
                                        <div class="bd-title-actions">
                                            <button type="submit" class="bd-btn bd-btn-ghost bd-btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save Title</button>
                                        </div>
                                    </form>

                                    <div class="bd-filter">
                                        <div class="bd-input-icon">
                                            <i class="fa-solid fa-magnifying-glass"></i>
                                            <input type="text" data-ws-filter="<?= $tableId ?>" placeholder="Search title / amount / text (any language)...">
                                        </div>
                                        <select data-ws-status="<?= $tableId ?>" aria-label="Status filter">
                                            <option value="">All Status</option>
                                            <option value="active">Active</option>
                                            <option value="inactive">Inactive</option>
                                        </select>
                                        <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" data-ws-clear="<?= $tableId ?>"><i class="fa-solid fa-rotate"></i> Reset</button>
                                    </div>

                                    <div class="bd-table-wrap">
                                        <table class="bd-table" id="<?= $tableId ?>">
                                            <thead>
                                                <tr>
                                                    <th style="width:48px">#</th>
                                                    <th>Scholarship</th>
                                                    <th>Amount</th>
                                                    <th>Background</th>
                                                    <th style="width:70px">Order</th>
                                                    <th>Status</th>
                                                    <th>Updated</th>
                                                    <th class="bd-th-actions">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (!$wsCards[$sec]): ?>
                                                    <tr><td colspan="8" class="bd-empty">No scholarships yet. Click <b>Add Scholarship</b>.</td></tr>
                                                <?php endif; ?>
                                                <?php foreach ($wsCards[$sec] as $i => $c): ?>
                                                    <?php
                                                    $search = [];
                                                    foreach (['title', 'amount', 'eligibility', 'application'] as $b) {
                                                        $search[] = implode(' ', ws_row_langs($c, $b));
                                                    }
                                                    $cardJson = [
                                                        'id' => (int)$c['id'], 'section' => $sec, 'bg_class' => $c['bg_class'],
                                                        'sort_order' => (int)$c['sort_order'], 'status' => $c['status'], 'updated' => ws_date($c['updated_at'])
                                                    ];
                                                    foreach (['title', 'amount', 'eligibility', 'application'] as $b) {
                                                        $cardJson[$b] = ws_row_langs($c, $b);
                                                    }
                                                    ?>
                                                    <tr data-search="<?= ws_e(ws_lower(implode(' ', $search))) ?>" data-status="<?= ws_e(strtolower($c['status'])) ?>">
                                                        <td><?= $i + 1 ?></td>
                                                        <td>
                                                            <div class="bd-cell-title"><?= ws_e($c['title_en']) ?></div>
                                                            <div class="bd-cell-sub">Eligibility: <?= ws_e(ws_cut($c['eligibility_en'], 63)) ?></div>
                                                            <div class="bd-langs"><?= ws_chips($c, ['title', 'amount', 'eligibility', 'application']) ?></div>
                                                        </td>
                                                        <td><?= ws_e($c['amount_en']) ?></td>
                                                        <td class="bd-nowrap"><span class="bd-swatch <?= ws_e($c['bg_class']) ?>"></span><span class="bd-mono"><?= ws_e($c['bg_class']) ?></span></td>
                                                        <td><?= (int)$c['sort_order'] ?></td>
                                                        <td><span class="bd-st <?= $c['status'] === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= ws_e($c['status']) ?></span></td>
                                                        <td class="bd-nowrap"><?= ws_e(ws_date($c['updated_at'])) ?></td>
                                                        <td class="bd-td-actions">
                                                            <button type="button" class="bd-icon-btn" title="Edit" data-ws-card="<?= ws_attr_json($cardJson) ?>"><i class="fa-solid fa-pen"></i></button>
                                                            <form method="post" class="bd-inline">
                                                                <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                                <input type="hidden" name="ws_action" value="card_toggle">
                                                                <input type="hidden" name="section" value="<?= $sec ?>">
                                                                <input type="hidden" name="card_id" value="<?= (int)$c['id'] ?>">
                                                                <button type="submit" class="bd-icon-btn" title="Activate / Deactivate"><i class="fa-solid fa-rotate"></i></button>
                                                            </form>
                                                            <form method="post" class="bd-inline" onsubmit="return confirm('Delete this scholarship (all languages)?');">
                                                                <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                                <input type="hidden" name="ws_action" value="card_delete">
                                                                <input type="hidden" name="section" value="<?= $sec ?>">
                                                                <input type="hidden" name="card_id" value="<?= (int)$c['id'] ?>">
                                                                <button type="submit" class="bd-icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="ws-no-match" style="display:none;">
                                                    <td colspan="8" class="bd-empty">No scholarships match the filter.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="bd-preview-box">
                                        <div class="bd-preview-bar"><i class="fa-solid fa-eye"></i> Website preview <span>(English, active cards)</span></div>
                                        <h4 class="bd-preview-title"><?= ws_e($ws[$titleCol . '_en']) ?></h4>
                                        <div class="bd-sch-grid">
                                            <?php $wsActiveCount = 0; ?>
                                            <?php foreach ($wsCards[$sec] as $c): ?>
                                                <?php
                                                if ($c['status'] !== 'Active') {
                                                    continue;
                                                }
                                                $wsActiveCount++;
                                                ?>
                                                <div class="sch-card <?= ws_e($c['bg_class']) ?>">
                                                    <div class="sch-title"><?= ws_e($c['title_en']) ?></div>
                                                    <p class="sch-amount"><u><?= ws_e($wsLabels['amount_label']['en']) ?></u> <?= ws_e($c['amount_en']) ?></p>
                                                    <u><?= ws_e($wsLabels['eligibility_label']['en']) ?></u>
                                                    <p><?= ws_e($c['eligibility_en']) ?></p>
                                                    <u><?= ws_e($wsLabels['application_label']['en']) ?></u>
                                                    <p><?= ws_e($c['application_en']) ?></p>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php if ($wsActiveCount === 0): ?>
                                            <p class="bd-muted-note">No active scholarships, so this section is hidden on the website.</p>
                                        <?php endif; ?>
                                    </div>

                                </div>
                            </div>
                        <?php endforeach; ?>
                    </section>

                    <!-- ================= 3. Requirements ================= -->
                    <section class="bd-card bd-section" id="requirements">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-green">3</span>
                            <div>
                                <h2>Scholarship Requirements</h2>
                                <p>Title, description and the bullet list shown below the scholarships.</p>
                            </div>
                            <div class="bd-head-group">
                                <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-ws-open="wsReqModal"><i class="fa-solid fa-plus"></i> Add / Edit</button>
                                <form method="post" class="bd-inline" onsubmit="return confirm('Reset requirements (all 5 languages) to default?');">
                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                    <input type="hidden" name="ws_action" value="req_reset">
                                    <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                                </form>
                            </div>
                        </div>

                        <div class="bd-table-wrap">
                            <table class="bd-table">
                                <thead>
                                    <tr>
                                        <th style="width:48px">#</th>
                                        <th>Content</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th class="bd-th-actions">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$wsReqHasData): ?>
                                        <tr><td colspan="5" class="bd-empty">No data. Click <b>Add / Edit</b> or <b>Reset Default</b>.</td></tr>
                                    <?php else: ?>
                                        <?php
                                        $wsItemsTranslated = true;
                                        foreach ($wsReqItems as $it) {
                                            foreach (['bn', 'fr', 'es', 'ru'] as $l) {
                                                if (trim((string)$it['item_text_' . $l]) === '') {
                                                    $wsItemsTranslated = false;
                                                }
                                            }
                                        }
                                        ?>
                                        <tr>
                                            <td>1</td>
                                            <td>
                                                <div class="bd-cell-title"><?= ws_e($ws['requirements_title_en']) ?></div>
                                                <div class="bd-cell-sub bd-wrap"><?= ws_e($ws['requirements_description_en']) ?></div>
                                                <div class="bd-cell-sub">Items: <b><?= count($wsReqItems) ?></b><?= $wsItemsTranslated ? '' : ' &middot; some items are not translated yet' ?></div>
                                                <div class="bd-langs"><?= ws_chips($ws, ['requirements_title', 'requirements_description']) ?></div>
                                            </td>
                                            <td>
                                                <span class="bd-st <?= $ws['requirements_status'] === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= ws_e($ws['requirements_status']) ?></span>
                                            </td>
                                            <td class="bd-nowrap"><?= ws_e(ws_date($ws['requirements_updated_at'] ?? '')) ?></td>
                                            <td class="bd-td-actions">
                                                <button type="button" class="bd-icon-btn" title="Edit" data-ws-open="wsReqModal"><i class="fa-solid fa-pen"></i></button>
                                                <form method="post" class="bd-inline">
                                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                    <input type="hidden" name="ws_action" value="req_toggle">
                                                    <button type="submit" class="bd-icon-btn" title="Activate / Deactivate"><i class="fa-solid fa-toggle-on"></i></button>
                                                </form>
                                                <form method="post" class="bd-inline" onsubmit="return confirm('Clear this whole section (all languages)? It will be hidden on the website.');">
                                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                    <input type="hidden" name="ws_action" value="req_delete">
                                                    <button type="submit" class="bd-icon-btn danger" title="Clear"><i class="fa-regular fa-trash-can"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="bd-preview-box">
                            <div class="bd-preview-bar"><i class="fa-solid fa-eye"></i> Website preview <span>(English)</span></div>
                            <?php if ($wsReqHasData && $ws['requirements_status'] === 'Active'): ?>
                                <h4 class="bd-preview-title"><?= ws_e($ws['requirements_title_en']) ?></h4>
                                <p class="bd-preview-text"><?= ws_e($ws['requirements_description_en']) ?></p>
                                <ul class="bd-bullets">
                                    <?php foreach ($wsReqItems as $item): ?>
                                        <li><?= ws_e($item['item_text_en']) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="bd-muted-note">Inactive or empty, so this section is hidden on the website.</p>
                            <?php endif; ?>
                        </div>
                    </section>

                    <!-- ================= 4. FAQ ================= -->
                    <section class="bd-card bd-section" id="faq">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-amber">4</span>
                            <div>
                                <h2>Frequently Asked Questions</h2>
                                <p><?= count($wsFaqs) ?> entr<?= count($wsFaqs) === 1 ? 'y' : 'ies' ?>, shown as an accordion.</p>
                            </div>
                            <div class="bd-head-group">
                                <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-ws-faq-add data-next-order="<?= (int)$wsFaqNextOrder ?>">
                                    <i class="fa-solid fa-plus"></i> Add FAQ
                                </button>
                                <form method="post" class="bd-inline" onsubmit="return confirm('Reset FAQs (all 5 languages) to default? All FAQs will be replaced.');">
                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                    <input type="hidden" name="ws_action" value="faq_reset">
                                    <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                                </form>
                            </div>
                        </div>

                        <form method="post" class="bd-title-form">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="faq_title_save">
                            <div class="bd-title-label"><i class="fa-solid fa-heading"></i> Section title <span>(shows on the website)</span></div>
                            <?= ws_lang_inputs('faq_title', ws_row_langs($ws, 'faq_title')) ?>
                            <div class="bd-title-actions">
                                <button type="submit" class="bd-btn bd-btn-ghost bd-btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save Title</button>
                            </div>
                        </form>

                        <div class="bd-filter">
                            <div class="bd-input-icon">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" data-ws-filter="tbl-faq" placeholder="Search question / answer (any language)...">
                            </div>
                            <select data-ws-status="tbl-faq" aria-label="Status filter">
                                <option value="">All Status</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" data-ws-clear="tbl-faq"><i class="fa-solid fa-rotate"></i> Reset</button>
                        </div>

                        <div class="bd-table-wrap">
                            <table class="bd-table" id="tbl-faq">
                                <thead>
                                    <tr>
                                        <th style="width:48px">#</th>
                                        <th>Question</th>
                                        <th style="width:70px">Order</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th class="bd-th-actions">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$wsFaqs): ?>
                                        <tr><td colspan="6" class="bd-empty">No FAQ yet. Click <b>Add FAQ</b>.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($wsFaqs as $i => $f): ?>
                                        <?php
                                        $faqJson = [
                                            'id' => (int)$f['id'], 'question' => ws_row_langs($f, 'question'), 'answer' => ws_row_langs($f, 'answer'),
                                            'sort_order' => (int)$f['sort_order'], 'status' => $f['status'], 'updated' => ws_date($f['updated_at'])
                                        ];
                                        ?>
                                        <tr data-search="<?= ws_e(ws_lower(implode(' ', ws_row_langs($f, 'question')) . ' ' . implode(' ', ws_row_langs($f, 'answer')))) ?>"
                                            data-status="<?= ws_e(strtolower($f['status'])) ?>">
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div class="bd-cell-title"><?= ws_e($f['question_en']) ?></div>
                                                <div class="bd-cell-sub bd-wrap"><?= ws_e(ws_cut($f['answer_en'], 93)) ?></div>
                                                <div class="bd-langs"><?= ws_chips($f, ['question', 'answer']) ?></div>
                                            </td>
                                            <td><?= (int)$f['sort_order'] ?></td>
                                            <td><span class="bd-st <?= $f['status'] === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= ws_e($f['status']) ?></span></td>
                                            <td class="bd-nowrap"><?= ws_e(ws_date($f['updated_at'])) ?></td>
                                            <td class="bd-td-actions">
                                                <button type="button" class="bd-icon-btn" title="Edit" data-ws-faq="<?= ws_attr_json($faqJson) ?>"><i class="fa-solid fa-pen"></i></button>
                                                <form method="post" class="bd-inline">
                                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                    <input type="hidden" name="ws_action" value="faq_toggle">
                                                    <input type="hidden" name="faq_id" value="<?= (int)$f['id'] ?>">
                                                    <button type="submit" class="bd-icon-btn" title="Activate / Deactivate"><i class="fa-solid fa-power-off"></i></button>
                                                </form>
                                                <form method="post" class="bd-inline" onsubmit="return confirm('Delete this FAQ (all languages)?');">
                                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                    <input type="hidden" name="ws_action" value="faq_delete">
                                                    <input type="hidden" name="faq_id" value="<?= (int)$f['id'] ?>">
                                                    <button type="submit" class="bd-icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="ws-no-match" style="display:none;">
                                        <td colspan="6" class="bd-empty">No FAQ matches the filter.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="bd-preview-box">
                            <div class="bd-preview-bar"><i class="fa-solid fa-eye"></i> Website preview <span>(English accordion)</span></div>
                            <h4 class="bd-preview-title"><?= ws_e($ws['faq_title_en']) ?></h4>
                            <div class="bd-acc">
                                <?php
                                $wsFirst = true;
                                $wsActiveFaq = 0;
                                ?>
                                <?php foreach ($wsFaqs as $f): ?>
                                    <?php
                                    if ($f['status'] !== 'Active') {
                                        continue;
                                    }
                                    $wsActiveFaq++;
                                    ?>
                                    <div class="bd-acc-item<?= $wsFirst ? ' open' : '' ?>">
                                        <button class="bd-acc-btn" type="button" data-ws-acc="wsFaqPrev<?= (int)$f['id'] ?>">
                                            <span><?= ws_e($f['question_en']) ?></span><i class="fa-solid fa-chevron-down"></i>
                                        </button>
                                        <div class="bd-acc-body" id="wsFaqPrev<?= (int)$f['id'] ?>"><p><?= ws_e($f['answer_en']) ?></p></div>
                                    </div>
                                    <?php $wsFirst = false; ?>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($wsActiveFaq === 0): ?>
                                <p class="bd-muted-note">No active FAQ, so this section is hidden on the website.</p>
                            <?php endif; ?>
                        </div>
                    </section>

                    <!-- ================= 5. Fixed labels ================= -->
                    <section class="bd-card bd-section" id="labels">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-blue">5</span>
                            <div>
                                <h2>Fixed Labels &amp; Form Text</h2>
                                <p>&ldquo;Amount:&rdquo;, &ldquo;Eligibility:&rdquo;, form placeholders, the Submit button and form messages.</p>
                            </div>
                            <div class="bd-head-group">
                                <form method="post" class="bd-inline" onsubmit="return confirm('Reset every label (all 5 languages) to default?');">
                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                    <input type="hidden" name="ws_action" value="labels_reset">
                                    <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                                </form>
                            </div>
                        </div>

                        <form method="post" class="ws-lang-scope">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="labels_save">
                            <?= ws_lang_tabs() ?>
                            <?php foreach ($WS_LANGS as $l => $lname): ?>
                                <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                    <?php if ($l !== 'en'): ?>
                                        <div class="bd-lang-note">Leave a field empty to show the English text for it.</div>
                                    <?php endif; ?>
                                    <?php foreach ($wsLabelGroups as $gName => $gKeys): ?>
                                        <div class="bd-group">
                                            <h3 class="bd-group-title"><i class="fa-solid <?= $wsGroupIcon[$gName] ?? 'fa-tag' ?>"></i> <?= ws_e($gName) ?></h3>
                                            <div class="bd-grid">
                                                <?php foreach ($gKeys as $key): if (!isset($WS_LABELS[$key])) continue; $info = $WS_LABELS[$key]; ?>
                                                    <div class="bd-field <?= in_array($key, $wsWideLabels, true) ? 'bd-span-2' : '' ?>">
                                                        <label for="lbl_<?= ws_e($key) ?>_<?= $l ?>"><?= ws_e($info['label']) ?> <span class="bd-opt"><?= ws_e($key) ?></span></label>
                                                        <input type="text" id="lbl_<?= ws_e($key) ?>_<?= $l ?>" name="label_<?= ws_e($key) ?>_<?= $l ?>" maxlength="500"
                                                            value="<?= ws_e($wsLabels[$key][$l] ?? '') ?>" placeholder="<?= ws_e($info['default'][$l]) ?>">
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                            <div class="bd-form-actions">
                                <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Labels</button>
                            </div>
                        </form>
                    </section>

                    <!-- ================= 6. Student applications ================= -->
                    <section class="bd-card bd-section" id="applications">
                        <div class="bd-card-head">
                            <span class="bd-icon bd-icon-pink">6</span>
                            <div>
                                <h2>Student Applications</h2>
                                <p>Submitted from the form on scholarship.php.</p>
                            </div>
                        </div>

                        <div class="bd-app-counts">
                            <span class="bd-pill-st st-total">Total: <?= count($wsApps) ?></span>
                            <?php foreach ($WS_APP_STATUS as $key => $label): ?>
                                <span class="bd-pill-st st-<?= $key ?>">
                                    <i class="fa-solid <?= $WS_APP_ICON[$key] ?>"></i> 
                                    <?= $label ?>: <?= (int)$wsAppCounts[$key] ?>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <form method="post" class="bd-title-form">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="form_title_save">
                            
                            <div class="bd-title-label">
                                <i class="fa-solid fa-heading"></i> Form title 
                                <span>(above the application form)</span>
                            </div>
                            
                            <?= ws_lang_inputs('form_title', ws_row_langs($ws, 'form_title')) ?>
                            <div class="bd-title-actions">
                                <button type="submit" class="bd-btn bd-btn-ghost bd-btn-sm">
                                    <i class="fa-solid fa-floppy-disk"></i> Save Title
                                </button>
                            </div>
                        </form>

                        <div class="bd-filter">
                            <div class="bd-input-icon">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" data-ws-filter="tbl-apps" placeholder="Search name / email / phone / college...">
                            </div>
                            <select data-ws-status="tbl-apps" aria-label="Status filter">
                                <option value="">All Status</option>
                                <?php foreach ($WS_APP_STATUS as $key => $label): ?>
                                    <option value="<?= $key ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" data-ws-clear="tbl-apps"><i class="fa-solid fa-rotate"></i> Reset</button>
                        </div>

                        <div class="bd-table-wrap">
                            <table class="bd-table" id="tbl-apps">
                                <thead>
                                    <tr>
                                        <th style="width:48px">#</th>
                                        <th>Student</th>
                                        <th>Email / Phone</th>
                                        <th>College / GPA</th>
                                        <th>Status</th>
                                        <th>Applied</th>
                                        <th class="bd-th-actions">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$wsApps): ?>
                                        <tr><td colspan="7" class="bd-empty">No applications yet.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($wsApps as $i => $a): ?>
                                        <?php
                                        $fullName = trim($a['first_name'] . ' ' . $a['last_name']);
                                        $meta = trim(implode(' • ', array_filter([$a['country'], $a['citizenship']])));
                                        $st = isset($WS_APP_STATUS[$a['status']]) ? $a['status'] : 'new';
                                        ?>
                                        <tr data-search="<?= ws_e(ws_lower(implode(' ', [$fullName, $a['email'], $a['phone'], $a['college'], $a['country'], $a['citizenship'], $a['gpa']]))) ?>"
                                            data-status="<?= ws_e($st) ?>">
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <div class="bd-student">
                                                    <span class="bd-initial"><?= ws_e(function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($fullName !== '' ? $fullName : '?', 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($fullName !== '' ? $fullName : '?', 0, 1))) ?></span>
                                                    <div>
                                                        <div class="bd-cell-title"><?= ws_e($fullName) ?></div>
                                                        <div class="bd-cell-sub"><?= ws_e($meta) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="bd-cell-title bd-cell-sm"><?= ws_e($a['email']) ?></div>
                                                <div class="bd-cell-sub"><?= ws_e($a['phone']) ?></div>
                                            </td>
                                            <td>
                                                <div class="bd-cell-title bd-cell-sm"><?= ws_e($a['college']) ?></div>
                                                <div class="bd-cell-sub">GPA: <?= ws_e($a['gpa']) ?></div>
                                            </td>
                                            <td><span class="bd-pill-st st-<?= $st ?>"><i class="fa-solid <?= $WS_APP_ICON[$st] ?>"></i> <?= $WS_APP_STATUS[$st] ?></span></td>
                                            <td class="bd-nowrap"><?= ws_e(ws_date($a['applied_at'])) ?></td>
                                            <td class="bd-td-actions">
                                                <button type="button" class="bd-icon-btn" title="View / Update"
                                                    data-ws-app="<?= ws_attr_json([
                                                        'id' => (int)$a['id'], 'first_name' => $a['first_name'], 'last_name' => $a['last_name'],
                                                        'email' => $a['email'], 'phone' => $a['phone'], 'dob' => $a['dob'], 'gender' => $a['gender'],
                                                        'country' => $a['country'], 'citizenship' => $a['citizenship'], 'college' => $a['college'],
                                                        'gpa' => $a['gpa'], 'status' => $st, 'note' => (string)$a['note'],
                                                        'applied' => ws_date($a['applied_at']), 'updated' => ws_date($a['updated_at'])
                                                    ]) ?>">
                                                    <i class="fa-solid fa-eye"></i>
                                                </button>
                                                <form method="post" class="bd-inline" onsubmit="return confirm('Delete this application?');">
                                                    <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                                                    <input type="hidden" name="ws_action" value="app_delete">
                                                    <input type="hidden" name="app_id" value="<?= (int)$a['id'] ?>">
                                                    <button type="submit" class="bd-icon-btn danger" title="Delete">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="ws-no-match" style="display:none;">
                                        <td colspan="7" class="bd-empty">No applications match the filter.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <!-- ================= Modal: Program intro ================= -->
                <div class="bd-modal" id="wsIntroModal" aria-hidden="true">
                    <div class="bd-dialog md" role="dialog" aria-modal="true">
                        <form class="ws-lang-scope" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="intro_save">
                            <div class="bd-mh">
                                <h3>
                                    <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-award"></i></span> Edit Program Intro
                                </h3>
                                <button type="button" class="bd-x" data-ws-close aria-label="Close">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                            <div class="bd-mb">
                                <div class="bd-intro-edit">
                                    <div class="bd-pv bd-pv-intro">
                                        <img id="wsIntroPreview" src="<?= ws_e(ws_img_src($wsIntroImage)) ?>" alt="Preview">
                                    </div>
                                    <div>
                                        <label class="bd-btn bd-btn-ghost bd-btn-sm" for="wsIntroFile">
                                            <i class="fa-solid fa-cloud-arrow-up"></i> Choose image
                                        </label>
                                        <input type="file" name="intro_image_file" id="wsIntroFile" accept="image/jpeg,image/png,image/webp" hidden>
                                        <p class="bd-hint">JPG, PNG or WEBP &middot; max 5 MB. Saved in uploads/scholarship-page/.</p>
                                        <label class="bd-check">
                                            <input type="checkbox" name="intro_use_default" value="1"> Use the default theme image
                                        </label>
                                    </div>
                                </div>

                                <?= ws_lang_tabs() ?>
                                <?php foreach ($WS_LANGS as $l => $lname): ?>
                                    <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                        <?php if ($l !== 'en'): ?>
                                            <div class="bd-lang-note">Empty = English is shown for <?= ws_e($lname) ?>.</div>
                                        <?php endif; ?>
                                        <div class="bd-field">
                                            <label>Title <span class="bd-opt">(<?= ws_e($lname) ?>)</span><?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?></label>
                                            <input type="text" name="intro_title_<?= $l ?>" maxlength="255" value="<?= ws_e($ws['intro_title_' . $l] ?? '') ?>" <?= $l === 'en' ? 'required' : '' ?>>
                                        </div>
                                        <div class="bd-field">
                                            <label>Paragraph <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                <?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?>
                                            </label>
                                            <textarea name="intro_description_<?= $l ?>" rows="5" <?= $l === 'en' ? 'required' : '' ?>><?= ws_e($ws['intro_description_' . $l] ?? '') ?>
                                            </textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <p class="bd-hint">Last updated: <?= ws_e(ws_date($ws['intro_updated_at'] ?? '')) ?></p>
                            </div>
                            <div class="bd-mf">
                                <button type="button" class="bd-btn bd-btn-ghost" data-ws-close>Cancel</button>
                                <button type="submit" class="bd-btn bd-btn-primary">
                                    <i class="fa-solid fa-floppy-disk"></i> Save
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ================= Modal: Scholarship card ================= -->
                <div class="bd-modal" id="wsCardModal" aria-hidden="true">
                    <div class="bd-dialog md" role="dialog" aria-modal="true">
                        <form class="ws-lang-scope" method="post">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="card_save">
                            <input type="hidden" name="section" id="wsCardSection" value="merit">
                            <input type="hidden" name="card_id" id="wsCardId" value="0">
                            <div class="bd-mh">
                                <h3>
                                    <span class="bd-icon bd-icon-violet">
                                        <i class="fa-solid fa-medal"></i>
                                    </span> 
                                    <span id="wsCardModalTitle">Add Scholarship</span>
                                </h3>
                                <button type="button" class="bd-x" data-ws-close aria-label="Close">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                            <div class="bd-mb">
                                <?= ws_lang_tabs() ?>
                                <?php foreach ($WS_LANGS as $l => $lname): ?>
                                    <?php $rq = $l === 'en' ? ' <span class="bd-req">*</span>' : ''; ?>
                                    <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                        <?php if ($l !== 'en'): ?>
                                            <div class="bd-lang-note">Empty fields show the English text for <?= ws_e($lname) ?>.</div>
                                        <?php endif; ?>
                                        <div class="bd-grid">
                                            <div class="bd-field">
                                                <label>Scholarship title 
                                                    <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                    <?= $rq ?>
                                                </label>
                                                <input type="text" name="title_<?= $l ?>" id="wsCard_title_<?= $l ?>" maxlength="255" <?= $l === 'en' ? 'required' : '' ?>>
                                            </div>
                                            <div class="bd-field">
                                                <label>Amount 
                                                    <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                    <?= $rq ?>
                                                </label>
                                                <input type="text" name="amount_<?= $l ?>" id="wsCard_amount_<?= $l ?>" maxlength="255" <?= $l === 'en' ? 'required' : '' ?>>
                                            </div>
                                        </div>
                                        <div class="bd-field">
                                            <label>Eligibility text 
                                                <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                <?= $rq ?>
                                            </label>
                                            <textarea name="eligibility_<?= $l ?>" id="wsCard_eligibility_<?= $l ?>" rows="3" <?= $l === 'en' ? 'required' : '' ?>></textarea>
                                        </div>
                                        <div class="bd-field">
                                            <label>Application process 
                                                <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                <?= $rq ?>
                                            </label>
                                            <textarea name="application_<?= $l ?>" id="wsCard_application_<?= $l ?>" rows="3" <?= $l === 'en' ? 'required' : '' ?>></textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="bd-modal-row bd-modal-row-4">
                                    <div class="bd-field">
                                        <label for="wsCardBg">Background style <span class="bd-req">*</span></label>
                                        <select name="bg_class" id="wsCardBg">
                                            <?php foreach ($WS_BG as $cls => $label): ?>
                                                <option value="<?= ws_e($cls) ?>"><?= ws_e($label) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsCardOrder">Order <span class="bd-req">*</span></label>
                                        <input type="number" name="sort_order" id="wsCardOrder" min="1" required>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsCardStatus">Status</label>
                                        <select name="status" id="wsCardStatus">
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                        </select>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsCardUpdated">Updated</label>
                                        <input type="text" id="wsCardUpdated" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="bd-mf">
                                <button type="button" class="bd-btn bd-btn-ghost" data-ws-close>Cancel</button>
                                <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ================= Modal: Requirements ================= -->
                <div class="bd-modal" id="wsReqModal" aria-hidden="true">
                    <div class="bd-dialog md" role="dialog" aria-modal="true">
                        <form class="ws-lang-scope" method="post" id="wsReqForm">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="req_save">
                            <div class="bd-mh">
                                <h3>
                                    <span class="bd-icon bd-icon-green"><i class="fa-solid fa-list-check"></i></span> Edit Requirements
                                </h3>
                                <button type="button" class="bd-x" data-ws-close aria-label="Close">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                            <div class="bd-mb">
                                <?= ws_lang_tabs() ?>
                                <?php foreach ($WS_LANGS as $l => $lname): ?>
                                    <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                        <?php if ($l !== 'en'): ?>
                                            <div class="bd-lang-note">Empty fields show the English text for <?= ws_e($lname) ?>.</div>
                                        <?php endif; ?>
                                        <div class="bd-field">
                                            <label>Title <span class="bd-opt">(<?= ws_e($lname) ?>)</span><?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?></label>
                                            <input type="text" name="req_title_<?= $l ?>" maxlength="255" value="<?= ws_e($wsReqFormTitle[$l] ?? '') ?>" <?= $l === 'en' ? 'required' : '' ?>>
                                        </div>
                                        <div class="bd-field">
                                            <label>Description <span class="bd-opt">(<?= ws_e($lname) ?>)</span><?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?></label>
                                            <textarea name="req_description_<?= $l ?>" rows="3" <?= $l === 'en' ? 'required' : '' ?>><?= ws_e($wsReqFormDesc[$l] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="bd-field">
                                    <label>Requirement list items <span class="bd-req">*</span></label>
                                    <div class="bd-li-editor" id="wsReqItems">
                                        <?php foreach ($wsReqRows as $item): ?>
                                            <div class="bd-li">
                                                <div class="bd-li-inputs">
                                                    <?php foreach ($WS_LANGS as $l => $lname): ?>
                                                        <input type="text" name="req_items_<?= $l ?>[]" maxlength="500" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>
                                                            value="<?= ws_e($item['item_text_' . $l] ?? '') ?>" placeholder="<?= ws_e($l === 'en' ? 'Requirement (English)' : ($item['item_text_en'] ?? '')) ?>">
                                                    <?php endforeach; ?>
                                                </div>
                                                <button type="button" class="bd-icon-btn" data-li="up" title="Up"><i class="fa-solid fa-arrow-up"></i></button>
                                                <button type="button" class="bd-icon-btn" data-li="down" title="Down"><i class="fa-solid fa-arrow-down"></i></button>
                                                <button type="button" class="bd-icon-btn danger" data-li="remove" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm bd-mt-sm" id="wsReqAddItem">
                                        <i class="fa-solid fa-plus"></i> Add Item
                                    </button>
                                    
                                    <small class="bd-help">Use Up / Down to change the order (applies to all languages). In other languages, the English text is shown as a placeholder.</small>
                                    <div class="bd-field-error" id="wsReqListErr" style="display:none;">At least 1 item is required, and every item needs its English text.</div>
                                </div>

                                <div class="bd-modal-row bd-modal-row-2">
                                    <div class="bd-field">
                                        <label>Status <span class="bd-req">*</span></label>
                                        <select name="req_status">
                                            <option value="Active" <?= $ws['requirements_status'] === 'Active' ? 'selected' : '' ?>>Active</option>
                                            <option value="Inactive" <?= $ws['requirements_status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                                        </select>
                                    </div>
                                    <div class="bd-field">
                                        <label>Updated</label>
                                        <input type="text" value="<?= ws_e(ws_date($ws['requirements_updated_at'] ?? '')) ?>" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="bd-mf">
                                <button type="button" class="bd-btn bd-btn-ghost" data-ws-close>Cancel</button>
                                <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ================= Modal: FAQ ================= -->
                <div class="bd-modal" id="wsFaqModal" aria-hidden="true">
                    <div class="bd-dialog md" role="dialog" aria-modal="true">
                        <form class="ws-lang-scope" method="post">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="faq_save">
                            <input type="hidden" name="faq_id" id="wsFaqId" value="0">
                            <div class="bd-mh">
                                <h3>
                                    <span class="bd-icon bd-icon-amber">
                                        <i class="fa-solid fa-circle-question"></i>
                                    </span> 
                                    <span id="wsFaqModalTitle">Add FAQ</span>
                                </h3>
                                <button type="button" class="bd-x" data-ws-close aria-label="Close">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                            <div class="bd-mb">
                                <?= ws_lang_tabs() ?>
                                <?php foreach ($WS_LANGS as $l => $lname): ?>
                                    <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                        <?php if ($l !== 'en'): ?>
                                            <div class="bd-lang-note">Empty fields show the English text for <?= ws_e($lname) ?>.</div>
                                        <?php endif; ?>
                                        <div class="bd-field">
                                            <label>Question 
                                                <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                <?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?>
                                            </label>
                                            <input type="text" name="question_<?= $l ?>" id="wsFaq_question_<?= $l ?>" maxlength="500" <?= $l === 'en' ? 'required' : '' ?>>
                                        </div>
                                        <div class="bd-field">
                                            <label>Answer 
                                                <span class="bd-opt">(<?= ws_e($lname) ?>)</span>
                                                <?= $l === 'en' ? ' <span class="bd-req">*</span>' : '' ?>
                                            </label>
                                            <textarea name="answer_<?= $l ?>" id="wsFaq_answer_<?= $l ?>" rows="5" <?= $l === 'en' ? 'required' : '' ?>></textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <div class="bd-modal-row bd-modal-row-3">
                                    <div class="bd-field">
                                        <label for="wsFaqOrder">Order <span class="bd-req">*</span></label>
                                        <input type="number" name="sort_order" id="wsFaqOrder" min="1" value="1" required>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsFaqStatus">Status</label>
                                        <select name="status" id="wsFaqStatus">
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                        </select>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsFaqUpdated">Updated</label>
                                        <input type="text" id="wsFaqUpdated" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="bd-mf">
                                <button type="button" class="bd-btn bd-btn-ghost" data-ws-close>Cancel</button>
                                <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ================= Modal: Application details ================= -->
                <div class="bd-modal" id="wsAppModal" aria-hidden="true">
                    <div class="bd-dialog md" role="dialog" aria-modal="true">
                        <form method="post">
                            <input type="hidden" name="ws_token" value="<?= ws_e($WS_CSRF) ?>">
                            <input type="hidden" name="ws_action" value="app_save">
                            <input type="hidden" name="app_id" id="wsAppId" value="0">
                            <div class="bd-mh">
                                <h3>
                                    <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-file-pen"></i></span> Application Details
                                </h3>
                                <button type="button" class="bd-x" data-ws-close aria-label="Close">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                            <div class="bd-mb">
                                <?php
                                $wsAppFields = [
                                    'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone',
                                    'dob' => 'Date of birth', 'gender' => 'Gender', 'country' => 'Country', 'citizenship' => 'Citizenship',
                                    'college' => 'Current College', 'gpa' => 'Current GPA', 'applied' => 'Applied', 'updated' => 'Updated'
                                ];
                                ?>
                                <div class="bd-grid">
                                    <?php foreach ($wsAppFields as $key => $label): ?>
                                        <div class="bd-field">
                                            <label><?= ws_e($label) ?></label>
                                            <input type="text" data-app-field="<?= $key ?>" readonly>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="bd-group bd-group-flush">
                                    <h3 class="bd-group-title">Review</h3>
                                    <div class="bd-field">
                                        <label for="wsAppStatus">Status</label>
                                        <select name="app_status" id="wsAppStatus">
                                            <?php foreach ($WS_APP_STATUS as $key => $label): ?>
                                                <option value="<?= $key ?>"><?= $label ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="bd-help">Workflow: New &rarr; Review &rarr; Approved / Rejected</small>
                                    </div>
                                    <div class="bd-field">
                                        <label for="wsAppNote">Admin note <span class="bd-opt">(optional)</span></label>
                                        <textarea name="app_note" id="wsAppNote" rows="3"></textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="bd-mf">
                                <button type="button" class="bd-btn bd-btn-ghost" data-ws-close>Close</button>
                                <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script src="vendors/base/vendor.bundle.base.js"></script>
<script src="vendors/chart.js/Chart.min.js"></script>
<script src="js/jquery.cookie.js" type="text/javascript"></script>
<script src="js/off-canvas.js"></script>
<script src="js/hoverable-collapse.js"></script>
<script src="js/template.js"></script>
<script src="js/todolist.js"></script>
<script src="js/dashboard.js"></script>
<script src="js/bootstrap.bundle.min.js"></script>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

        toggleLinks.forEach(function(link) {
            link.addEventListener("click", function(e) {
                e.preventDefault();

                const targetSelector = this.getAttribute("href");
                const targetMenu = document.querySelector(targetSelector);

                if (!targetMenu) return;

                const isOpen = targetMenu.classList.contains("show");

                document.querySelectorAll('#sidebar .submenu.show').forEach(function(menu) {
                    if (menu !== targetMenu) {
                        menu.classList.remove("show");
                    }
                });

                document.querySelectorAll('#sidebar .menu-toggle').forEach(function(item) {
                    if (item !== link) {
                        item.setAttribute("aria-expanded", "false");
                    }
                });

                if (isOpen) {
                    targetMenu.classList.remove("show");
                    this.setAttribute("aria-expanded", "false");
                } else {
                    targetMenu.classList.add("show");
                    this.setAttribute("aria-expanded", "true");
                }
            });
        });
    });
</script>

<script>
    (function() {
        "use strict";
        var LANGS = <?= json_encode(array_keys($WS_LANGS)) ?>;
        var $ = function(sel, root) {
            return (root || document).querySelector(sel);
        };
        var $$ = function(sel, root) {
            return Array.prototype.slice.call((root || document).querySelectorAll(sel));
        };
        var today = function() {
            return new Date().toISOString().slice(0, 10);
        };

        /* ---------- Language tabs (inside any .ws-lang-scope) ---------- */
        function setLang(scope, lang) {
            if (!scope) return;
            scope.dataset.lang = lang;
            $$(".bd-tab[data-lang]", scope).forEach(function(t) {
                var on = t.dataset.lang === lang;
                t.classList.toggle("active", on);
                t.setAttribute("aria-selected", on ? "true" : "false");
            });
            $$("[data-lang-pane]", scope).forEach(function(p) {
                p.hidden = p.dataset.langPane !== lang;
            });
        }
        document.addEventListener("click", function(e) {
            var tab = e.target.closest(".bd-tab[data-lang]");
            if (tab) setLang(tab.closest(".ws-lang-scope"), tab.dataset.lang);
        });
        // A required English field on a hidden tab: jump to that tab so the browser can show the message.
        document.addEventListener("invalid", function(e) {
            var pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
            if (pane && pane.hidden) setLang(pane.closest(".ws-lang-scope"), pane.dataset.langPane);
        }, true);

        /* ---------- Modals ---------- */
        function openModal(id) {
            var m = document.getElementById(id);
            if (!m) return;
            var scope = $(".ws-lang-scope", m);
            if (scope) setLang(scope, "en");
            m.classList.add("open");
            m.setAttribute("aria-hidden", "false");
            document.body.style.overflow = "hidden";
            var first = $("input:not([type=hidden]):not([readonly]):not([type=file]), textarea, select", m);
            if (first) setTimeout(function() {
                first.focus();
            }, 50);
        }

        function closeModal(m) {
            if (!m) return;
            m.classList.remove("open");
            m.setAttribute("aria-hidden", "true");
            if (!$(".bd-modal.open")) document.body.style.overflow = "";
        }
        document.addEventListener("click", function(e) {
            var opener = e.target.closest("[data-ws-open]");
            if (opener) {
                openModal(opener.dataset.wsOpen);
                return;
            }
            var closer = e.target.closest("[data-ws-close]");
            if (closer) {
                closeModal(closer.closest(".bd-modal"));
                return;
            }
            if (e.target.classList && e.target.classList.contains("bd-modal")) closeModal(e.target);
        });
        document.addEventListener("keydown", function(e) {
            if (e.key === "Escape") $$(".bd-modal.open").forEach(closeModal);
        });

        /* ---------- Section tabs (Merit / Specialized) ---------- */
        function showTab(paneId) {
            var pane = document.getElementById(paneId);
            if (!pane) return;
            $$("[data-ws-tab]").forEach(function(b) {
                var on = b.dataset.wsTab === paneId;
                b.classList.toggle("active", on);
                b.setAttribute("aria-selected", on ? "true" : "false");
            });
            $$(".bd-tabpane").forEach(function(p) {
                p.classList.toggle("active", p.id === paneId);
            });
        }
        $$("[data-ws-tab]").forEach(function(b) {
            b.addEventListener("click", function() {
                showTab(b.dataset.wsTab);
            });
        });

        // After saving a Specialized card the page returns with #cards-specialized: open that tab.
        var hash = (location.hash || "").replace("#", "");
        if (hash.indexOf("cards-") === 0) {
            showTab(hash.replace("cards-", "") + "-pane");
            var target = document.getElementById(hash);
            if (target) setTimeout(function() {
                target.scrollIntoView({
                    block: "start"
                });
            }, 50);
        }

        /* ---------- Table search / status filters ---------- */
        function applyFilter(tableId) {
            var table = document.getElementById(tableId);
            if (!table) return;
            var qEl = $('[data-ws-filter="' + tableId + '"]');
            var sEl = $('[data-ws-status="' + tableId + '"]');
            var q = qEl ? qEl.value.trim().toLowerCase() : "";
            var st = sEl ? sEl.value.toLowerCase() : "";
            var rows = $$("tbody tr[data-search]", table);
            var shown = 0;
            rows.forEach(function(r) {
                var ok = (!q || r.dataset.search.indexOf(q) !== -1) && (!st || r.dataset.status === st);
                r.style.display = ok ? "" : "none";
                if (ok) shown++;
            });
            var noMatch = $("tbody tr.ws-no-match", table);
            if (noMatch) noMatch.style.display = (rows.length && !shown) ? "" : "none";
        }
        $$("[data-ws-filter]").forEach(function(el) {
            el.addEventListener("input", function() {
                applyFilter(el.dataset.wsFilter);
            });
        });
        $$("[data-ws-status]").forEach(function(el) {
            el.addEventListener("change", function() {
                applyFilter(el.dataset.wsStatus);
            });
        });
        $$("[data-ws-clear]").forEach(function(btn) {
            btn.addEventListener("click", function() {
                var id = btn.dataset.wsClear;
                var qEl = $('[data-ws-filter="' + id + '"]');
                var sEl = $('[data-ws-status="' + id + '"]');
                if (qEl) qEl.value = "";
                if (sEl) sEl.value = "";
                applyFilter(id);
            });
        });

        /* Fill "<prefix>_<field>_<lang>" inputs from {field: {en: .., bn: ..}} */
        function fillLangs(prefix, fields, data) {
            fields.forEach(function(f) {
                LANGS.forEach(function(l) {
                    var el = document.getElementById(prefix + "_" + f + "_" + l);
                    if (el) el.value = (data && data[f] && data[f][l]) || "";
                });
            });
        }

        /* ---------- Scholarship card modal ---------- */
        function fillCard(data, isNew) {
            $("#wsCardModalTitle").textContent = isNew ? "Add Scholarship" : "Edit Scholarship";
            $("#wsCardSection").value = data.section;
            $("#wsCardId").value = data.id || 0;
            fillLangs("wsCard", ["title", "amount", "eligibility", "application"], isNew ? null : data);
            $("#wsCardBg").value = data.bg_class || "rt-theme-bg";
            $("#wsCardOrder").value = data.sort_order || 1;
            $("#wsCardStatus").value = data.status || "Active";
            $("#wsCardUpdated").value = data.updated || today();
            openModal("wsCardModal");
        }
        $$("[data-ws-card-add]").forEach(function(b) {
            b.addEventListener("click", function() {
                fillCard({
                    section: b.dataset.wsCardAdd,
                    sort_order: b.dataset.nextOrder
                }, true);
            });
        });
        $$("[data-ws-card]").forEach(function(b) {
            b.addEventListener("click", function() {
                fillCard(JSON.parse(b.dataset.wsCard), false);
            });
        });

        /* ---------- FAQ modal ---------- */
        function fillFaq(data, isNew) {
            $("#wsFaqModalTitle").textContent = isNew ? "Add FAQ" : "Edit FAQ";
            $("#wsFaqId").value = data.id || 0;
            fillLangs("wsFaq", ["question", "answer"], isNew ? null : data);
            $("#wsFaqOrder").value = data.sort_order || 1;
            $("#wsFaqStatus").value = data.status || "Active";
            $("#wsFaqUpdated").value = data.updated || today();
            openModal("wsFaqModal");
        }
        $$("[data-ws-faq-add]").forEach(function(b) {
            b.addEventListener("click", function() {
                fillFaq({
                    sort_order: b.dataset.nextOrder
                }, true);
            });
        });
        $$("[data-ws-faq]").forEach(function(b) {
            b.addEventListener("click", function() {
                fillFaq(JSON.parse(b.dataset.wsFaq), false);
            });
        });

        /* FAQ preview accordion */
        $$("[data-ws-acc]").forEach(function(btn) {
            btn.addEventListener("click", function() {
                var item = btn.closest(".bd-acc-item");
                if (item) item.classList.toggle("open");
            });
        });

        /* ---------- Application modal ---------- */
        $$("[data-ws-app]").forEach(function(b) {
            b.addEventListener("click", function() {
                var data = JSON.parse(b.dataset.wsApp);
                $("#wsAppId").value = data.id;
                $$("[data-app-field]").forEach(function(inp) {
                    inp.value = data[inp.dataset.appField] || "";
                });
                $("#wsAppStatus").value = data.status || "new";
                $("#wsAppNote").value = data.note || "";
                openModal("wsAppModal");
            });
        });

        /* ---------- Requirements list editor (one row = 5 language inputs) ---------- */
        var list = $("#wsReqItems");
        var reqForm = $("#wsReqForm");

        function newRow() {
            var lang = (reqForm && reqForm.dataset.lang) || "en";
            var row = document.createElement("div");
            row.className = "bd-li";
            var inputs = document.createElement("div");
            inputs.className = "bd-li-inputs";
            LANGS.forEach(function(l) {
                var inp = document.createElement("input");
                inp.type = "text";
                inp.name = "req_items_" + l + "[]";
                inp.maxLength = 500;
                inp.dataset.langPane = l;
                inp.hidden = l !== lang;
                if (l === "en") inp.placeholder = "Requirement (English)";
                inputs.appendChild(inp);
            });
            row.appendChild(inputs);
            row.insertAdjacentHTML("beforeend",
                '<button type="button" class="bd-icon-btn" data-li="up" title="Up"><i class="fa-solid fa-arrow-up"></i></button>' +
                '<button type="button" class="bd-icon-btn" data-li="down" title="Down"><i class="fa-solid fa-arrow-down"></i></button>' +
                '<button type="button" class="bd-icon-btn danger" data-li="remove" title="Remove"><i class="fa-solid fa-xmark"></i></button>');
            return row;
        }

        if (list && reqForm) {
            list.addEventListener("click", function(e) {
                var btn = e.target.closest("[data-li]");
                if (!btn) return;
                var row = btn.closest(".bd-li");
                if (btn.dataset.li === "up" && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
                if (btn.dataset.li === "down" && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
                if (btn.dataset.li === "remove") {
                    row.remove();
                    if (!list.children.length) list.appendChild(newRow());
                }
            });

            $("#wsReqAddItem").addEventListener("click", function() {
                var row = newRow();
                list.appendChild(row);
                var visible = row.querySelector("input:not([hidden])");
                if (visible) visible.focus();
            });

            reqForm.addEventListener("submit", function(e) {
                var kept = 0,
                    missingEnglish = false;
                $$(".bd-li", list).forEach(function(row) {
                    var vals = $$("input", row).map(function(i) {
                        return i.value.trim();
                    });
                    if (vals.some(Boolean)) {
                        kept++;
                        if (!row.querySelector('input[data-lang-pane="en"]').value.trim()) missingEnglish = true;
                    }
                });
                var bad = !kept || missingEnglish;
                $("#wsReqListErr").style.display = bad ? "block" : "none";
                if (bad) {
                    e.preventDefault();
                    setLang(reqForm, "en");
                }
            });
        }

        /* ---------- Intro image preview ---------- */
        var introFile = $("#wsIntroFile");
        if (introFile) {
            introFile.addEventListener("change", function() {
                var f = this.files && this.files[0];
                if (!f) return;
                if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1 || f.size > 5242880) {
                    alert("Choose a JPG, PNG or WEBP image up to 5 MB.");
                    this.value = "";
                    return;
                }
                $("#wsIntroPreview").src = URL.createObjectURL(f);
            });
        }

        /* ---------- Toasts ---------- */
        $$(".bd-toast").forEach(function(t) {
            function close() {
                t.classList.add("leaving");
                setTimeout(function() {
                    t.remove();
                }, 300);
            }
            t.querySelector(".bd-toast-close").addEventListener("click", close);
            if (t.classList.contains("bd-toast-success")) setTimeout(close, 4500);
        });

        /* ---------- Section nav highlights the section in view ---------- */
        var links = $$(".bd-secnav a");
        if (links.length && "IntersectionObserver" in window) {
            var map = {};
            links.forEach(function(a) {
                map[a.getAttribute("href").slice(1)] = a;
            });
            var io = new IntersectionObserver(function(entries) {
                entries.forEach(function(en) {
                    if (en.isIntersecting) {
                        links.forEach(function(a) {
                            a.classList.remove("active");
                        });
                        if (map[en.target.id]) map[en.target.id].classList.add("active");
                    }
                });
            }, {
                rootMargin: "-35% 0px -55% 0px"
            });
            Object.keys(map).forEach(function(id) {
                var el = document.getElementById(id);
                if (el) io.observe(el);
            });
        }
    })();
</script>

</body>

</html>