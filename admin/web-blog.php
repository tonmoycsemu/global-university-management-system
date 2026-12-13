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

$BP_PAGE = 'web-blog.php';
/* Upload folders */
$BP_UPLOAD_DIR = dirname(__DIR__) . '/uploads/blogs/';
$BP_UPLOAD_WEB = 'uploads/blogs/';
$BP_CRUMB_DIR = dirname(__DIR__) . '/uploads/breadcrumb-banner/';
$BP_CRUMB_WEB = 'uploads/breadcrumb-banner/';
$BP_CRUMB_DEFAULT_IMAGE = 'assets/images/banner/breadcrumb.jpg';
$BP_LEGACY_WEB = ['uploads/blog-page/']; 
$BP_CRUMB_TEXT = [
    'home' => ['en' => 'Home', 'bn' => 'হোম', 'fr' => 'Accueil', 'es' => 'Inicio', 'ru' => 'Главная'],
    'parent' => ['en' => 'Blogs', 'bn' => 'ব্লগ', 'fr' => 'Blogs', 'es' => 'Blogs', 'ru' => 'Блоги'],
    'title' => ['en' => 'University Blog', 'bn' => 'বিশ্ববিদ্যালয় ব্লগ', 'fr' => "Blog de l'université", 'es' => 'Blog universitario', 'ru' => 'Блог университета'],
    'page_title' => ['en' => 'Unipix University | Blog', 'bn' => 'Unipix University | ব্লগ', 'fr' => 'Unipix University | Blog', 'es' => 'Unipix University | Blog', 'ru' => 'Unipix University | Блог'],
];

/* Default content */
$BP_DEFAULT_TEXT = [
    'read_more' => ['en' => 'Read More', 'bn' => 'আরও পড়ুন', 'fr' => 'Lire la suite', 'es' => 'Leer más', 'ru' => 'Читать далее'],
    'empty_text' => ['en' => 'No blog posts yet. Please check back soon.', 'bn' => 'এখনো কোনো ব্লগ পোস্ট নেই। শীঘ্রই আবার দেখুন।', 'fr' => 'Aucun article pour le moment. Revenez bientôt.', 'es' => 'Aún no hay publicaciones. Vuelve pronto.', 'ru' => 'Пока нет записей. Загляните позже.'],
];
$BP_DEFAULT_PUBLISHED = '2024-01-20 22:30:00';
$BP_DEFAULT_POSTS = [
    ['image' => 'assets/images/blog/01.jpg', 'title' => ['en' => 'Classroom community-building It\'s ok to try something new feature!', 'bn' => 'ক্লাসরুমে কমিউনিটি গড়ে তোলা: নতুন কিছু চেষ্টা করাই যায়!', 'fr' => 'Créer une communauté en classe : on peut essayer quelque chose de nouveau !', 'es' => 'Construir comunidad en el aula: ¡está bien probar algo nuevo!', 'ru' => 'Сплочение класса: пробовать что-то новое — это нормально!']],
    ['image' => 'assets/images/blog/02.jpg', 'title' => ['en' => 'Those inequalities are inequalities that occur within households', 'bn' => 'এই বৈষম্যগুলো ঘটে পরিবারের ভেতরেই', 'fr' => 'Ces inégalités sont des inégalités qui surviennent au sein des ménages', 'es' => 'Esas desigualdades son desigualdades que ocurren dentro de los hogares', 'ru' => 'Это неравенство, которое возникает внутри домохозяйств']],
    ['image' => 'assets/images/blog/03.jpg', 'title' => ['en' => 'After decades of improvement, cardiovascular health rates', 'bn' => 'কয়েক দশকের উন্নতির পর হৃদ্‌স্বাস্থ্যের হার', 'fr' => 'Après des décennies de progrès, les indicateurs de santé cardiovasculaire', 'es' => 'Tras décadas de mejora, las tasas de salud cardiovascular', 'ru' => 'После десятилетий улучшений: показатели здоровья сердечно-сосудистой системы']],
    ['image' => 'assets/images/blog/01.jpg', 'title' => ['en' => 'Classroom community-building It\'s ok to try something new feature!', 'bn' => 'ক্লাসরুমে কমিউনিটি গড়ে তোলা: নতুন কিছু চেষ্টা করাই যায়!', 'fr' => 'Créer une communauté en classe : on peut essayer quelque chose de nouveau !', 'es' => 'Construir comunidad en el aula: ¡está bien probar algo nuevo!', 'ru' => 'Сплочение класса: пробовать что-то новое — это нормально!']],
    ['image' => 'assets/images/blog/02.jpg', 'title' => ['en' => 'Those inequalities are inequalities that occur within households', 'bn' => 'এই বৈষম্যগুলো ঘটে পরিবারের ভেতরেই', 'fr' => 'Ces inégalités sont des inégalités qui surviennent au sein des ménages', 'es' => 'Esas desigualdades son desigualdades que ocurren dentro de los hogares', 'ru' => 'Это неравенство, которое возникает внутри домохозяйств']],
    ['image' => 'assets/images/blog/03.jpg', 'title' => ['en' => 'After decades of improvement, cardiovascular health rates', 'bn' => 'কয়েক দশকের উন্নতির পর হৃদ্‌স্বাস্থ্যের হার', 'fr' => 'Après des décennies de progrès, les indicateurs de santé cardiovasculaire', 'es' => 'Tras décadas de mejora, las tasas de salud cardiovascular', 'ru' => 'После десятилетий улучшений: показатели здоровья сердечно-сосудистой системы']],
];

/* ---------- Helpers ---------- */
function bp_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function bp_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bp_attr_json($data)
{
    return bp_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function bp_lower($v)
{
    return function_exists('mb_strtolower') ? mb_strtolower((string)$v, 'UTF-8') : strtolower((string)$v);
}

function bp_flash($type, $text)
{
    $_SESSION['bp_flash'] = ['type' => $type, 'text' => $text];
}

function bp_back($anchor = '')
{
    global $BP_PAGE;
    header('Location: ' . $BP_PAGE . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function bp_fail($text, $anchor = '')
{
    bp_flash('danger', $text);
    bp_back($anchor);
}

function bp_csrf()
{
    if (empty($_SESSION['bp_csrf'])) {
        $_SESSION['bp_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['bp_csrf'];
}

function bp_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . bp_e(bp_csrf()) . '">';
}

function bp_post_langs($prefix, $max = 255)
{
    $out = [];
    foreach (array_keys(bp_langs()) as $l) {
        $v = preg_replace('/\s+/u', ' ', trim((string)($_POST[$prefix . '_' . $l] ?? '')));
        $out[$l] = mb_substr($v, 0, $max);
    }
    return $out;
}

function bp_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(bp_langs()) as $l) {
        $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    }
    return $out;
}

function bp_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(bp_langs()) as $l) {
        $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    }
    return $out;
}

function bp_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

/* BN / FR / ES / RU chips: green = translated, grey = missing (website shows English). */
function bp_chips(array $row, array $bases)
{
    $html = '<div class="bp-chips">';
    foreach (bp_langs() as $l => $name) {
        if ($l === 'en') {
            continue;
        }
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_en'] ?? '')) === '') {
                continue;
            }
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') {
                $done = false;
            }
        }
        $html .= '<span class="bp-chip ' . ($done ? 'ok' : 'miss') . '" title="' . bp_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</div>';
}

function bp_lang_tabs()
{
    $html = '<div class="bp-lang-tabs" role="tablist">';
    foreach (bp_langs() as $code => $name) {
        $html .= '<button type="button" class="bp-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . bp_e($name) . ($code === 'en' ? ' <span class="bp-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input per language; only the active language is visible. */
function bp_lang_input($name, array $values, $maxlength = 255, $placeholder = '', $required = true)
{
    $html = '';
    foreach (bp_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : $label . ' (empty = English)';
        $html .= '<input type="text" class="bp-input" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . bp_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" value="' . bp_e($values[$code] ?? '') . '"'
            . ' placeholder="' . bp_e($ph) . '"' . ($code === 'en' && $required ? ' required' : '') . '>';
    }
    return $html;
}

/* Card date in the visitor's language */
function bp_date($value, $lang, $withTime = true)
{
    $ts = strtotime((string)$value);
    if (!$ts) {
        return '';
    }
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
    if ($lang === 'bn') {
        $out = strtr($out, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
    return $out;
}

function bp_exec($conn, $sql, $types = '', array $params = [])
{
    try {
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
    } catch (Throwable $e) {
        return false;
    }
}

function bp_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $rows[] = $r;
            }
        }
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

function bp_insert($conn, $table, array $data)
{
    $cols = array_keys($data);
    return bp_exec($conn, "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES ("
        . implode(', ', array_fill(0, count($cols), '?')) . ")", str_repeat('s', count($cols)), array_values($data));
}

function bp_update($conn, $table, array $data, $id)
{
    $sets = [];
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
    }
    return bp_exec($conn, "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE id = ?",
        str_repeat('s', count($data)) . 'i', array_merge(array_values($data), [(int)$id]));
}


function bp_img_src($path)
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


function bp_delete_upload($conn, $path)
{
    global $BP_UPLOAD_WEB, $BP_CRUMB_WEB, $BP_LEGACY_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, '..') !== false) {
        return;
    }
    $okPrefix = false;
    foreach (array_merge([$BP_UPLOAD_WEB, $BP_CRUMB_WEB], $BP_LEGACY_WEB) as $pre) {
        if (strpos($path, $pre) === 0) {
            $okPrefix = true;
        }
    }
    if (!$okPrefix) {
        return;
    }
    if (bp_rows($conn, "SELECT id FROM blog_page_posts WHERE image = ? LIMIT 1", 's', [$path])) {
        return;
    }
    // The breadcrumb banner may share a file name only if it is the same path; never delete one still in use.
    if (bp_rows($conn, "SELECT id FROM blog_page_crumb WHERE image = ? LIMIT 1", 's', [$path])) {
        return;
    }
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) {
        @unlink($disk);
    }
}


function bp_upload_image($field, &$error, $dir = null, $web = null, $prefix = 'blog')
{
    global $BP_UPLOAD_DIR, $BP_UPLOAD_WEB;
    if ($dir === null) {
        $dir = $BP_UPLOAD_DIR;
    }
    if ($web === null) {
        $web = $BP_UPLOAD_WEB;
    }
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
    $name = $prefix . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save the uploaded image.';
        return '';
    }
    return $web . $name;
}


function bp_parse_datetime($v)
{
    $d = DateTime::createFromFormat('!Y-m-d\TH:i', trim((string)$v));
    if (!$d) {
        $d = DateTime::createFromFormat('!Y-m-d\TH:i:s', trim((string)$v));
    }
    if (!$d || (int)$d->format('Y') < 1970 || (int)$d->format('Y') > 2100) {
        return '';
    }
    return $d->format('Y-m-d H:i:00');
}

function bp_default_settings()
{
    global $BP_DEFAULT_TEXT;
    $data = ['show_time' => 'Yes'];
    foreach ($BP_DEFAULT_TEXT as $base => $values) {
        $data += bp_lang_cols($base, $values);
    }
    return $data;
}

/* ---------- Tables present? ---------- */
$bpDbError = '';
foreach (['blog_page_settings', 'blog_page_posts'] as $bpTable) {
    try {
        if (!mysqli_query($conn, "SELECT 1 FROM `$bpTable` LIMIT 1")) {
            throw new Exception('missing');
        }
    } catch (Throwable $e) {
        $bpDbError = "Table `$bpTable` was not found. Import blog_page.sql in phpMyAdmin.";
        break;
    }
}


if ($bpDbError === '') {
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `blog_page_crumb` (
            `id` INT NOT NULL PRIMARY KEY,
            `image` VARCHAR(255) NOT NULL DEFAULT '',
            `home_en` VARCHAR(255) NOT NULL DEFAULT '', `home_bn` VARCHAR(255) NOT NULL DEFAULT '', `home_fr` VARCHAR(255) NOT NULL DEFAULT '', `home_es` VARCHAR(255) NOT NULL DEFAULT '', `home_ru` VARCHAR(255) NOT NULL DEFAULT '',
            `parent_en` VARCHAR(255) NOT NULL DEFAULT '', `parent_bn` VARCHAR(255) NOT NULL DEFAULT '', `parent_fr` VARCHAR(255) NOT NULL DEFAULT '', `parent_es` VARCHAR(255) NOT NULL DEFAULT '', `parent_ru` VARCHAR(255) NOT NULL DEFAULT '',
            `title_en` VARCHAR(255) NOT NULL DEFAULT '', `title_bn` VARCHAR(255) NOT NULL DEFAULT '', `title_fr` VARCHAR(255) NOT NULL DEFAULT '', `title_es` VARCHAR(255) NOT NULL DEFAULT '', `title_ru` VARCHAR(255) NOT NULL DEFAULT '',
            `page_title_en` VARCHAR(255) NOT NULL DEFAULT '', `page_title_bn` VARCHAR(255) NOT NULL DEFAULT '', `page_title_fr` VARCHAR(255) NOT NULL DEFAULT '', `page_title_es` VARCHAR(255) NOT NULL DEFAULT '', `page_title_ru` VARCHAR(255) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!bp_rows($conn, "SELECT id FROM blog_page_crumb WHERE id = 1 LIMIT 1")) {
            $seed = ['id' => '1', 'image' => $BP_CRUMB_DEFAULT_IMAGE];
            foreach ($BP_CRUMB_TEXT as $base => $values) {
                $seed += bp_lang_cols($base, $values);
            }
            bp_insert($conn, 'blog_page_crumb', $seed);
        }
    } catch (Throwable $e) {
        $bpDbError = 'Could not create the table `blog_page_crumb`. Check the database user permissions.';
    }
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($bpDbError !== '') {
        bp_fail($bpDbError);
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(bp_csrf(), $_POST['csrf'])) {
        bp_fail('Your session expired. Please try again.');
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- "Read More" text, "no posts" message, show time ----- */
        case 'settings_save':
            $readMore = bp_post_langs('read_more', 100);
            $empty = bp_post_langs('empty_text', 255);
            if ($readMore['en'] === '') {
                bp_fail('English "Read More" button text is required.', 'bp-settings');
            }
            if ($empty['en'] === '') {
                bp_fail('English "no posts" message is required.', 'bp-settings');
            }
            $ok = bp_update($conn, 'blog_page_settings', bp_lang_cols('read_more', $readMore) + bp_lang_cols('empty_text', $empty)
                + ['show_time' => (($_POST['show_time'] ?? 'Yes') === 'No') ? 'No' : 'Yes'], 1);
            bp_flash($ok ? 'success' : 'danger', $ok ? 'Page texts saved.' : 'Could not save the page texts.');
            bp_back('bp-settings');

        /* ----- breadcrumb banner image + texts of blog.php ----- */
        case 'crumb_save':
            $data = [];
            foreach (['home' => 255, 'parent' => 255, 'title' => 255, 'page_title' => 255] as $base => $max) {
                $vals = bp_post_langs($base, $max);
                if ($vals['en'] === '') {
                    bp_fail('English text is required for: ' . str_replace('_', ' ', $base) . '.', 'bp-crumb');
                }
                $data += bp_lang_cols($base, $vals);
            }
            $cur = bp_rows($conn, "SELECT image FROM blog_page_crumb WHERE id = 1");
            $oldImage = $cur ? (string)$cur[0]['image'] : '';
            $newImage = bp_upload_image('crumb_image', $upErr, $BP_CRUMB_DIR, $BP_CRUMB_WEB, 'blogbanner');
            if ($upErr !== '') {
                bp_fail($upErr, 'bp-crumb');
            }
            if ($newImage !== '') {
                $data['image'] = $newImage;
            }
            elseif (!empty($_POST['remove_crumb_image'])) $data['image'] = $BP_CRUMB_DEFAULT_IMAGE;
            $ok = bp_update($conn, 'blog_page_crumb', $data, 1);
            if ($ok && isset($data['image']) && $data['image'] !== $oldImage) {
                bp_delete_upload($conn, $oldImage);
            }
            elseif (!$ok && $newImage !== '') bp_delete_upload($conn, $newImage);
            bp_flash($ok ? 'success' : 'danger', $ok ? 'Breadcrumb banner and texts saved.' : 'Could not save the breadcrumb.');
            bp_back('bp-crumb');

        /* ----- add / edit one blog card ----- */
        case 'post_save':
            $title = bp_post_langs('title', 255);
            if ($title['en'] === '') {
                bp_fail('English title is required.', 'bp-posts');
            }
            $published = bp_parse_datetime($_POST['published_at'] ?? '');
            if ($published === '') {
                bp_fail('Please choose a valid date and time.', 'bp-posts');
            }
            $status = (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active';

            $old = null;
            if ($id > 0) {
                $found = bp_rows($conn, "SELECT id, image FROM blog_page_posts WHERE id = ?", 'i', [$id]);
                if (!$found) {
                    bp_fail('This post no longer exists.', 'bp-posts');
                }
                $old = $found[0];
            }
            $newImage = bp_upload_image('image_file', $upErr);
            if ($upErr !== '') {
                bp_fail($upErr, 'bp-posts');
            }
            if (!$old && $newImage === '') {
                bp_fail('Please choose an image for the new post.', 'bp-posts');
            }

            $data = bp_lang_cols('title', $title) + ['published_at' => $published, 'status' => $status];
            if ($newImage !== '') {
                $data['image'] = $newImage;
            }
            $ok = $old ? bp_update($conn, 'blog_page_posts', $data, $id) : bp_insert($conn, 'blog_page_posts', $data);
            if ($ok && $old && $newImage !== '') {
                bp_delete_upload($conn, $old['image']);
            }
            if (!$ok && $newImage !== '') {
                bp_delete_upload($conn, $newImage);
            }
            bp_flash($ok ? 'success' : 'danger', $ok ? ($old ? 'Post updated.' : 'Post added.') : 'Could not save the post.');
            bp_back('bp-posts');

        case 'post_toggle':
            $ok = bp_exec($conn, "UPDATE blog_page_posts SET status = IF(status = 'Active', 'Inactive', 'Active') WHERE id = ?", 'i', [$id]);
            bp_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.');
            bp_back('bp-posts');

        case 'post_delete':
            $found = bp_rows($conn, "SELECT image FROM blog_page_posts WHERE id = ?", 'i', [$id]);
            $ok = $found && bp_exec($conn, "DELETE FROM blog_page_posts WHERE id = ?", 'i', [$id]);
            if ($ok) {
                bp_delete_upload($conn, $found[0]['image']);
            }
            bp_flash($ok ? 'success' : 'danger', $ok ? 'Post deleted.' : 'Could not delete the post.');
            bp_back('bp-posts');

        /* ----- the original 6 posts and texts back (5 languages) ----- */
        case 'reset_all':
            $oldImages = array_column(bp_rows($conn, "SELECT image FROM blog_page_posts"), 'image');
            try {
                mysqli_begin_transaction($conn);
            } catch (Throwable $e) {
            }
            $ok = bp_update($conn, 'blog_page_settings', bp_default_settings(), 1) && bp_exec($conn, "DELETE FROM blog_page_posts");
            foreach ($BP_DEFAULT_POSTS as $p) {
                $ok = $ok && bp_insert($conn, 'blog_page_posts', bp_lang_cols('title', $p['title'])
                    + ['image' => $p['image'], 'published_at' => $BP_DEFAULT_PUBLISHED, 'status' => 'Active']);
            }
            try {
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
            } catch (Throwable $e) {
            }
            if ($ok) {
                foreach (array_unique($oldImages) as $img) {
                    bp_delete_upload($conn, $img);
                }
            }
            bp_flash($ok ? 'success' : 'danger', $ok ? 'Default blog page restored (6 posts, 5 languages).' : 'Could not restore the defaults.');
            bp_back();

        default:
            bp_fail('Unknown action.');
    }
}

/* ---------- Load ---------- */
$bpFlash = $_SESSION['bp_flash'] ?? null;
unset($_SESSION['bp_flash']);
$BP_LANG_LIST = bp_langs();

$bpSet = [];
$bpPosts = [];
$bpCrumb = [];
if ($bpDbError === '') {
    $rows = bp_rows($conn, "SELECT * FROM blog_page_settings WHERE id = 1 LIMIT 1");
    if (!$rows) {
        bp_insert($conn, 'blog_page_settings', ['id' => '1'] + bp_default_settings());
        $rows = bp_rows($conn, "SELECT * FROM blog_page_settings WHERE id = 1 LIMIT 1");
    }
    $bpSet = $rows ? $rows[0] : [];
    $crow = bp_rows($conn, "SELECT * FROM blog_page_crumb WHERE id = 1 LIMIT 1");
    $bpCrumb = $crow ? $crow[0] : [];
    // Same order as the website: newest date first (same date: the one added first comes first).
    $bpPosts = bp_rows($conn, "SELECT * FROM blog_page_posts ORDER BY published_at DESC, id ASC");
}
$bpActive = array_values(array_filter($bpPosts, function ($p) { return $p['status'] === 'Active'; }));
$bpShowTime = ($bpSet['show_time'] ?? 'Yes') !== 'No';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Blog Page</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        /* ===== Admin UI v3 — design system ===== */
        .bp {
            --ink: #0b1020;
            --ink-2: #1b2240;
            --text: #111827;
            --muted: #6b7280;
            --line: #e6e8f0;
            --canvas: #f4f5fb;
            --card: #fff;
            --a: #5b5bf0;
            --a2: #8b5cf6;
            --a-soft: #eeefff;
            --ok: #059669;
            --ok-soft: #d9f7ea;
            --bad: #e11d48;
            --bad-soft: #ffe4ea;
            --warn: #d97706;
            --r: 18px;
            --sh:
                0 1px 2px rgba(16, 24, 60, 0.05),
                0 18px 40px -22px rgba(30, 32, 110, 0.28);
            max-width: 1320px;
            margin: 0 auto;
            color: var(--text);
            font-family:
                "Inter",
                "Segoe UI",
                system-ui,
                -apple-system,
                sans-serif;
            font-size: 14px;
            -webkit-font-smoothing: antialiased;
        }
        .bp *,
        .bp *::before,
        .bp *::after {
            box-sizing: border-box;
        }
        .bp h1,
        .bp h2,
        .bp h3,
        .bp h4,
        .bp h5 {
            font-family: inherit;
        }
        .main-panel {
            background: #f4f5fb !important;
        }
        .main-panel .content-wrapper {
            padding-left: 16px !important;
            padding-right: 16px !important;
            background: #f4f5fb !important;
        }

        /* hero */
        .bp-hero {
            position: relative;
            overflow: hidden;
            border-radius: 24px;
            padding: 30px 32px 26px;
            margin: 0 0 18px;
            color: #fff;
            background:
                radial-gradient(
                    900px 300px at 100% -10%,
                    rgba(139, 92, 246, 0.55),
                    transparent 60%
                ),
                radial-gradient(
                    600px 260px at 0% 120%,
                    rgba(91, 91, 240, 0.5),
                    transparent 60%
                ),
                linear-gradient(135deg, #0b1020, #1b2240);
            box-shadow: 0 30px 60px -30px rgba(11, 16, 32, 0.7);
        }
        .bp-hero::after {
            content: "";
            position: absolute;
            inset: 0;
            background-image: radial-gradient(
                rgba(255, 255, 255, 0.07) 1px,
                transparent 1px
            );
            background-size: 22px 22px;
            mask-image: linear-gradient(120deg, transparent 30%, #000);
            -webkit-mask-image: linear-gradient(120deg, transparent 30%, #000);
            pointer-events: none;
        }
        .bp-hero > * {
            position: relative;
            z-index: 1;
        }
        .bp-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 18px;
            flex-wrap: wrap;
        }
        .bp-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #c7c9ff;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 999px;
            padding: 5px 12px;
        }
        .bp h1 {
            margin: 12px 0 6px;
            font-size: 32px;
            line-height: 1.1;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: #fff;
        }
        .bp-sub {
            color: #b9bdd9;
            font-size: 13.5px;
            max-width: 640px;
            line-height: 1.55;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .bp-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.16);
            color: #e5e7ff;
        }
        .bp-pill code {
            color: #fde68a;
            font-size: 12px;
            font-weight: 700;
            background: none;
            padding: 0;
        }
        .bp-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }
        .bp-actions form,
        .bp-inline {
            display: inline;
            margin: 0;
        }
        .bp-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-top: 24px;
        }
        .bp-stat {
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 16px;
            padding: 14px 16px;
            backdrop-filter: blur(6px);
        }
        .bp-stat b {
            display: block;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1;
        }
        .bp-stat span {
            display: block;
            margin-top: 6px;
            color: #b9bdd9;
            font-size: 12px;
            font-weight: 600;
        }
        @media (max-width: 800px) {
            .bp-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .bp h1 {
                font-size: 26px;
            }
            .bp-hero {
                padding: 22px 20px;
            }
        }

        /* sticky jump nav */
        .bp-nav,
        .bp-jump {
            position: sticky;
            top: 64px;
            z-index: 20;
            display: flex;
            gap: 6px;
            flex-wrap: nowrap;
            overflow-x: auto;
            padding: 6px;
            margin: 0 0 20px;
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--line);
            border-radius: 16px;
            box-shadow: var(--sh);
            scrollbar-width: none;
        }
        .bp-nav::-webkit-scrollbar,
        .bp-jump::-webkit-scrollbar {
            display: none;
        }
        .bp-nav a,
        .bp-jump a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 15px;
            border-radius: 11px;
            color: #475569;
            font-weight: 700;
            font-size: 13px;
            text-decoration: none;
            white-space: nowrap;
            border: 0;
            background: transparent;
            transition:
                background 0.15s,
                color 0.15s;
        }
        .bp-nav a:hover,
        .bp-jump a:hover {
            background: var(--a-soft);
            color: var(--a);
            text-decoration: none;
        }
        .bp-nav a i,
        .bp-jump a i {
            opacity: 0.8;
        }
        .bp-jump {
            margin: 18px 0 0;
            position: static;
            box-shadow: none;
            background: #f8f9fe;
        }

        /* section cards */
        .bp-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: var(--r);
            box-shadow: var(--sh);
            padding: 26px 28px;
            margin: 0 0 22px;
            scroll-margin-top: 130px;
        }
        .bp-card[id] {
            scroll-margin-top: 130px;
        }
        .bp-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .bp h3 {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .bp h3 > i {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            box-shadow: 0 10px 20px -8px rgba(91, 91, 240, 0.7);
        }
        .bp-muted {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
            margin-top: 6px;
        }
        .bp-req {
            color: var(--bad);
        }
        .bp-mt {
            margin-top: 16px !important;
        }
        .bp-help {
            color: var(--muted);
            font-size: 12px;
            margin-top: 6px;
        }

        /* buttons */
        .bp-btn {
            border: 0;
            cursor: pointer;
            border-radius: 12px;
            padding: 11px 18px;
            font-weight: 700;
            font-size: 13.5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition:
                transform 0.15s,
                box-shadow 0.15s,
                background 0.15s;
            line-height: 1.2;
        }
        .bp-btn:hover {
            transform: translateY(-2px);
            text-decoration: none;
        }
        .bp-btn-primary {
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(91, 91, 240, 0.9);
        }
        .bp-btn-primary:hover {
            color: #fff;
            box-shadow: 0 16px 26px -10px rgba(91, 91, 240, 1);
        }
        .bp-btn-danger {
            background: linear-gradient(135deg, #fb7185, var(--bad));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(225, 29, 72, 0.8);
        }
        .bp-btn-danger:hover {
            color: #fff;
        }
        .bp-btn-light {
            background: #fff;
            color: var(--ink);
            border: 1px solid var(--line);
            box-shadow: 0 1px 2px rgba(16, 24, 60, 0.05);
        }
        .bp-btn-light:hover {
            border-color: #c9cdea;
            color: var(--a);
        }
        .bp-hero .bp-btn-light {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
            border-color: rgba(255, 255, 255, 0.25);
            box-shadow: none;
        }
        .bp-hero .bp-btn-light:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
        }
        .bp-hero .bp-btn-primary {
            background: #fff;
            color: #3b3bd6;
            box-shadow: 0 12px 24px -10px rgba(0, 0, 0, 0.5);
        }
        .bp-hero .bp-btn-primary:hover {
            color: #3b3bd6;
        }
        .bp-btn-sq {
            height: 44px;
        }

        /* alerts */
        .bp-alert {
            position: relative;
            border-radius: 14px;
            padding: 13px 44px 13px 16px;
            margin: 16px 0 0;
            font-weight: 600;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .bp-alert.ok {
            background: var(--ok-soft);
            color: #065f46;
            border: 1px solid #9fe8c9;
        }
        .bp-alert.err {
            background: var(--bad-soft);
            color: #9f1239;
            border: 1px solid #fecdd6;
        }
        .bp-alert-x {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            color: inherit;
        }

        /* language tabs, chips */
        .bp-lang-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 4px;
            margin: 0 0 16px;
            padding: 4px;
            background: #f1f2fa;
            border-radius: 13px;
            max-width: 100%;
        }
        .bp-lang-tab {
            border: 0;
            background: transparent;
            border-radius: 10px;
            padding: 7px 15px;
            font-weight: 700;
            font-size: 12.5px;
            color: #5b6178;
            cursor: pointer;
            transition: all 0.15s;
        }
        .bp-lang-tab:hover {
            background: #e5e7f6;
            color: var(--ink);
        }
        .bp-lang-tab.active {
            background: #fff;
            color: var(--a);
            box-shadow: 0 3px 10px -2px rgba(60, 60, 160, 0.25);
        }
        .bp-lang-scope [data-lang-pane][hidden] {
            display: none !important;
        }
        .bp-lang-name {
            font-weight: 600;
            color: var(--a);
            font-size: 11px;
            text-transform: none;
            letter-spacing: 0;
        }
        .bp-lang-now {
            position: sticky;
            top: 116px;
            z-index: 5;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(8px);
            padding: 8px 0;
        }
        .bp-chips {
            display: flex;
            gap: 4px;
            margin-top: 6px;
            flex-wrap: wrap;
        }
        .bp-chip {
            display: inline-block;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.04em;
            border-radius: 999px;
            padding: 3px 8px;
        }
        .bp-chip.ok {
            background: var(--ok-soft);
            color: #047857;
        }
        .bp-chip.miss {
            background: #f1f2f7;
            color: #9aa0b4;
            text-decoration: line-through;
        }

        /* form controls */
        .bp label {
            display: block;
            margin: 0 0 7px;
            font-weight: 700;
            font-size: 12px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #4b5266;
        }
        .bp-input,
        .bp-select {
            width: 100%;
            height: 46px;
            border-radius: 12px;
            border: 1.5px solid #dfe2ef;
            padding: 0 14px;
            font-size: 14.5px;
            outline: none;
            background: #fbfbfe;
            color: var(--text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s,
                background 0.15s;
        }
        .bp-input:hover,
        .bp-select:hover {
            border-color: #c5cae4;
        }
        .bp-input:focus,
        .bp-select:focus {
            background: #fff;
            border-color: var(--a);
            box-shadow: 0 0 0 4px rgba(91, 91, 240, 0.15);
        }
        .bp-textarea {
            height: auto;
            min-height: 100px;
            padding: 12px 14px;
            line-height: 1.55;
            resize: vertical;
        }
        .bp-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .bp-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        @media (max-width: 1100px) {
            .bp-grid-4 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 700px) {
            .bp-grid-4,
            .bp-grid-2 {
                grid-template-columns: 1fr;
            }
        }
        .bp-form-foot {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px dashed var(--line);
        }
        .bp input[type="checkbox"] {
            accent-color: var(--a);
            width: 16px;
            height: 16px;
        }
        .bp-check {
            display: flex !important;
            align-items: center;
            gap: 9px;
            margin: 14px 0 0 !important;
            font-weight: 600 !important;
            font-size: 13px !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
            color: #374151 !important;
            cursor: pointer;
        }

        /* upload */
        .bp-file {
            display: block;
            width: 100%;
            border: 2px dashed #c9cdee;
            border-radius: 16px;
            background: linear-gradient(180deg, #fafaff, #f3f4ff);
            padding: 22px 14px;
            text-align: center;
            cursor: pointer;
            font-weight: 700;
            color: #2d3250;
            text-transform: none;
            letter-spacing: 0;
            font-size: 13.5px;
            transition: all 0.15s;
        }
        .bp-file:hover {
            border-color: var(--a);
            background: #eef0ff;
            transform: translateY(-1px);
        }
        .bp-file i {
            font-size: 26px;
            color: var(--a);
            display: block;
            margin-bottom: 8px;
        }
        .bp-file small {
            display: block;
            color: #7c829c;
            font-weight: 500;
            margin-top: 5px;
            font-size: 12px;
        }
        .bp-img-row {
            display: grid;
            grid-template-columns: 1fr 260px;
            gap: 18px;
            align-items: start;
            margin-top: 18px;
        }
        @media (max-width: 700px) {
            .bp-img-row {
                grid-template-columns: 1fr;
            }
        }
        .bp-img-prev {
            width: 100%;
            aspect-ratio: 5/3;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid var(--line);
            background: #f1f2fa;
            display: block;
        }
        .bp-imgbox {
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 14px;
            background: #fafaff;
        }
        .bp-imgbox .bp-img-prev {
            aspect-ratio: 16/10;
            margin-bottom: 12px;
        }
        .bp-imgbox .bp-file {
            padding: 12px;
        }
        .bp-imgbox .bp-file i {
            font-size: 18px;
            margin-bottom: 4px;
        }
        .bp-imgs {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        @media (max-width: 1300px) {
            .bp-imgs {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 600px) {
            .bp-imgs {
                grid-template-columns: 1fr;
            }
        }

        /* toolbar */
        .bp-toolbar {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 10px;
            background: #f7f8fd;
            border: 1px solid var(--line);
            border-radius: 16px;
        }
        .bp-toolbar > div {
            flex: 1 1 220px;
            min-width: 0;
        }
        .bp-toolbar > div + div {
            flex: 0 0 190px;
        }
        .bp-toolbar label {
            display: none;
        }
        .bp-toolbar .bp-input,
        .bp-toolbar .bp-select {
            background: #fff;
        }
        .bp-toolbar .bp-btn {
            flex: 0 0 auto;
        }

        /* table (articles list) */
        .bp-tablewrap {
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: auto;
            background: #fff;
        }
        .bp-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 900px;
        }
        .bp-table thead th {
            background: #f7f8fd;
            padding: 13px 14px;
            text-align: left;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #6b7186;
            border-bottom: 1px solid var(--line);
            white-space: nowrap;
        }
        .bp-table td {
            padding: 14px;
            border-top: 1px solid #eff1f8;
            vertical-align: middle;
            font-size: 14px;
        }
        .bp-table tbody tr:first-child td {
            border-top: 0;
        }
        .bp-table tbody tr {
            transition: background 0.12s;
        }
        .bp-table tbody tr:hover {
            background: #f8f8ff;
        }
        .bp-thumb {
            width: 112px;
            height: auto;
            aspect-ratio: 5/3;
            object-fit: cover;
            border-radius: 12px;
            display: block;
            background: #f1f2fa;
            box-shadow: 0 6px 14px -6px rgba(16, 24, 60, 0.35);
        }
        .bp-link {
            color: var(--muted);
            font-size: 12px;
            margin-top: 4px;
            word-break: break-all;
        }
        .bp-level {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 800;
            color: #fff;
            background: var(--ink);
        }
        .bp-date-cell {
            white-space: nowrap;
            font-weight: 700;
            color: #374151;
        }
        .bp-date-cell small {
            display: block;
            font-weight: 600;
            color: var(--muted);
            margin-top: 3px;
        }
        .bp-empty td {
            text-align: center;
            color: var(--muted);
            padding: 34px !important;
        }

        /* state badges & icon buttons */
        .bp-badge {
            border: 0;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 11.5px;
            transition: transform 0.15s;
        }
        .bp-badge:hover {
            transform: scale(1.04);
        }
        .bp-badge.active {
            background: var(--ok-soft);
            color: #047857;
        }
        .bp-badge.inactive {
            background: var(--bad-soft);
            color: #be123c;
        }
        .bp-badge.none {
            background: #f1f2f7;
            color: #6b7186;
        }
        .bp-state {
            display: inline-block;
            font-size: 11px;
            font-weight: 800;
            border-radius: 999px;
            padding: 4px 10px;
            vertical-align: 3px;
            margin-left: 6px;
        }
        .bp-state.on {
            background: var(--ok-soft);
            color: #047857;
        }
        .bp-state.off {
            background: var(--bad-soft);
            color: #be123c;
        }
        .bp-iconbtns,
        .bp-actions-col {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        .bp-icon {
            border: 0;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            cursor: pointer;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition:
                transform 0.15s,
                box-shadow 0.15s;
            text-decoration: none;
        }
        .bp-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 16px -8px rgba(16, 24, 60, 0.5);
            color: #fff;
        }
        .bp-icon.edit {
            background: linear-gradient(135deg, #6366f1, #4f46e5);
        }
        .bp-icon.del {
            background: linear-gradient(135deg, #fb7185, #e11d48);
        }
        .bp-icon.view {
            background: linear-gradient(135deg, #38bdf8, #0ea5e9);
        }

        /* modal */
        body.bp-modal-open {
            overflow: hidden !important;
        }
        .bp-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(11, 16, 32, 0.6);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 24px;
            z-index: 9999;
            overflow-y: auto;
        }
        .bp-backdrop.show {
            display: flex;
        }
        .bp-modal {
            width: min(900px, 100%);
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 40px 100px -20px rgba(11, 16, 32, 0.6);
            overflow: hidden;
            max-height: calc(100vh - 48px);
            display: flex;
            flex-direction: column;
            animation: bppop 0.2s ease;
        }
        @keyframes bppop {
            from {
                opacity: 0;
                transform: translateY(12px) scale(0.98);
            }
            to {
                opacity: 1;
                transform: none;
            }
        }
        .bp-modal > form {
            display: flex;
            flex-direction: column;
            min-height: 0;
            max-height: calc(100vh - 48px);
            margin: 0;
        }
        .bp-modal-sm {
            width: min(500px, 100%);
        }
        .bp-modal-h {
            padding: 20px 26px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex: 0 0 auto;
            background: linear-gradient(180deg, #f8f8ff, #fff);
        }
        .bp-modal-h h3 {
            font-size: 19px;
        }
        .bp-x {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            border: 1px solid var(--line);
            background: #fff;
            cursor: pointer;
            font-size: 22px;
            line-height: 1;
            color: #4b5266;
            transition: background 0.15s;
        }
        .bp-x:hover {
            background: #f1f2fa;
        }
        .bp-modal-b {
            padding: 22px 26px;
            overflow-y: auto;
            flex: 1 1 auto;
            min-height: 0;
        }
        .bp-modal-f {
            padding: 16px 26px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex: 0 0 auto;
            background: #fafaff;
        }
        @media (max-width: 700px) {
            .bp-card {
                padding: 20px 18px;
            }
            .bp-backdrop {
                padding: 10px;
            }
        }

        /* ---- blog.php admin specifics ---- */
        .bp-crumb-grid {
            display: grid;
            grid-template-columns: minmax(0, 5fr) minmax(0, 6fr);
            gap: 28px;
            align-items: start;
        }
        @media (max-width: 1000px) {
            .bp-crumb-grid {
                grid-template-columns: 1fr;
            }
        }
        .bp-frame {
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 20px 40px -24px rgba(16, 24, 60, 0.5);
            background: #fff;
        }
        .bp-frame-bar {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 9px 12px;
            background: #f1f2fa;
            border-bottom: 1px solid var(--line);
        }
        .bp-frame-bar i {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #d3d6e6;
            display: block;
        }
        .bp-frame-bar span {
            margin-left: 8px;
            font-size: 11px;
            color: #8087a0;
            font-weight: 600;
        }
        .bp-crumb-prev {
            aspect-ratio: 16/7;
            background: #1e293b center/cover no-repeat;
            position: relative;
        }
        .bp-crumb-prev::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(
                90deg,
                rgba(11, 16, 32, 0.65),
                rgba(11, 16, 32, 0.1)
            );
        }
        .bp-crumb-prev-in {
            position: relative;
            z-index: 1;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 0 26px;
            color: #fff;
            gap: 6px;
        }
        .bp-crumb-prev-in small {
            font-size: 12.5px;
            opacity: 0.9;
        }
        .bp-crumb-prev-in strong {
            font-size: clamp(18px, 2.2vw, 28px);
            font-weight: 800;
            line-height: 1.15;
        }

        .bp-posts {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }
        @media (max-width: 1250px) {
            .bp-posts {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 760px) {
            .bp-posts {
                grid-template-columns: 1fr;
            }
        }
        .bp-post {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition:
                transform 0.18s,
                box-shadow 0.18s;
        }
        .bp-post:hover {
            transform: translateY(-4px);
            box-shadow: 0 24px 40px -24px rgba(30, 32, 110, 0.55);
        }
        .bp-post-img {
            position: relative;
            aspect-ratio: 5/3;
            background: #eef0fa;
        }
        .bp-post-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .bp-post-img form {
            position: absolute;
            top: 12px;
            left: 12px;
            margin: 0;
        }
        .bp-post-img .bp-badge {
            box-shadow: 0 6px 14px -4px rgba(0, 0, 0, 0.35);
            backdrop-filter: blur(4px);
        }
        .bp-post-no {
            position: absolute;
            top: 12px;
            right: 12px;
            min-width: 30px;
            height: 30px;
            padding: 0 9px;
            border-radius: 999px;
            background: rgba(11, 16, 32, 0.65);
            color: #fff;
            font-weight: 800;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .bp-post-body {
            padding: 16px 18px 6px;
            flex: 1;
        }
        .bp-post-date {
            font-size: 12px;
            color: var(--muted);
            font-weight: 600;
            display: flex;
            gap: 7px;
            align-items: center;
        }
        .bp-post-date i {
            color: var(--a);
        }
        .bp-post-title {
            margin: 8px 0 0;
            font-size: 16px;
            font-weight: 700;
            line-height: 1.35;
            color: var(--ink);
            letter-spacing: -0.01em;
        }
        .bp-post-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 18px 16px;
        }
        .bp-post-foot .bp-link {
            margin: 0;
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .bp-nomatch {
            grid-column: 1/-1;
            text-align: center;
            color: var(--muted);
            padding: 40px;
            border: 2px dashed var(--line);
            border-radius: 18px;
        }

        .bp-pv-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }
        @media (max-width: 1200px) {
            .bp-pv-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 700px) {
            .bp-pv-grid {
                grid-template-columns: 1fr;
            }
        }
        .bp-pv-card {
            border: 1px solid #e5e7eb;
            background: #fff;
            display: flex;
            flex-direction: column;
        }
        .bp-pv-card img {
            width: 100%;
            aspect-ratio: 5/3;
            object-fit: cover;
            display: block;
            background: #f1f5f9;
        }
        .bp-pv-body {
            padding: 20px 22px 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .bp-pv-date {
            color: #6b7280;
            font-size: 13.5px;
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 12px;
        }
        .bp-pv-date i {
            color: #8b0c23;
        }
        .bp-pv-title {
            font-family: Georgia, "Times New Roman", serif;
            font-size: 20px;
            line-height: 1.3;
            color: #111;
            font-weight: 500;
            margin: 0 0 18px;
            flex: 1;
        }
        .bp-pv-btn {
            align-self: flex-start;
            background: #8b0c23;
            color: #fff;
            font-weight: 700;
            font-size: 14px;
            padding: 11px 20px;
            display: inline-flex;
            gap: 10px;
            align-items: center;
        }
        .bp-pv-empty {
            border: 2px dashed #cbd5e1;
            border-radius: 16px;
            padding: 30px;
            text-align: center;
            color: #64748b;
        }

        /* ===== Light hero (replaces the dark one) ===== */
        .bp-hero {
            color: var(--ink);
            border: 1px solid #e3e5f6;
            background:
                radial-gradient(
                    520px 280px at 100% -10%,
                    rgba(167, 139, 250, 0.42),
                    transparent 65%
                ),
                radial-gradient(
                    460px 260px at 62% 125%,
                    rgba(56, 189, 248, 0.32),
                    transparent 65%
                ),
                radial-gradient(
                    420px 240px at 0% -10%,
                    rgba(253, 186, 140, 0.42),
                    transparent 65%
                ),
                #fff;
            box-shadow: 0 24px 50px -30px rgba(60, 60, 160, 0.45);
        }
        .bp-hero::after {
            background-image: radial-gradient(
                rgba(91, 91, 240, 0.16) 1px,
                transparent 1px
            );
            mask-image: linear-gradient(120deg, transparent 35%, #000);
            -webkit-mask-image: linear-gradient(120deg, transparent 35%, #000);
        }
        .bp-hero h1 {
            color: var(--ink);
        }
        .bp-eyebrow {
            color: var(--a);
            background: #fff;
            border: 1px solid #dcdffa;
            box-shadow: 0 4px 12px -6px rgba(91, 91, 240, 0.5);
        }
        .bp-sub {
            color: #555c7a;
        }
        .bp-pill {
            background: #fff;
            border: 1px solid #dcdffa;
            color: var(--ink);
        }
        .bp-pill code {
            color: var(--a);
        }
        .bp-hero .bp-btn-light {
            background: #fff;
            color: var(--ink);
            border: 1px solid #dcdffa;
            box-shadow: 0 6px 14px -8px rgba(60, 60, 160, 0.4);
        }
        .bp-hero .bp-btn-light:hover {
            background: #fff;
            color: var(--a);
            border-color: var(--a);
        }
        .bp-hero .bp-btn-primary {
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(91, 91, 240, 0.9);
        }
        .bp-hero .bp-btn-primary:hover {
            color: #fff;
        }
        .bp-stat {
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid #e3e5f6;
            box-shadow: 0 10px 24px -16px rgba(60, 60, 160, 0.45);
        }
        .bp-stat b {
            background: linear-gradient(135deg, var(--a), var(--a2));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            -webkit-text-fill-color: transparent;
        }
        .bp-stat span {
            color: #5b6178;
        }
        .bp-stat:nth-child(2) b {
            background: linear-gradient(135deg, #059669, #10b981);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bp-stat:nth-child(3) b {
            background: linear-gradient(135deg, #d97706, #f59e0b);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bp-stat:nth-child(4) b {
            background: linear-gradient(135deg, #0284c7, #38bdf8);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bp-hero .bp-alert.ok {
            background: var(--ok-soft);
        }
    </style>
</head>

<body>
    <div class="container-scroller">
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.php">
                    <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
                </a>
                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo"/>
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
                <div class="content-wrapper">
                    <div class="bp">

                        <!-- ===== Header ===== -->
                        <div class="bp-hero">
                            <div class="bp-top">
                                <div>
                                    <span class="bp-eyebrow"><i class="fa-solid fa-layer-group"></i> Content manager</span>
                                    <h1>Blog Page</h1>
                                    <div class="bp-sub">Manage the banner, texts and cards of <span class="bp-pill"><code>blog.php</code></span> in 5 languages.</div>
                                </div>
                                <?php if (!$bpDbError): ?>
                                <div class="bp-actions">
                                    <a class="bp-btn bp-btn-light" href="../blog.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View Page</a>
                                    <form method="post" onsubmit="return confirm('Reset the blog page to the 6 default posts and texts (5 languages)? All current posts will be replaced.');">
                                        <?= bp_csrf_field() ?>
                                        <input type="hidden" name="action" value="reset_all">
                                        <button type="submit" class="bp-btn bp-btn-light"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                                    </form>
                                    <button type="button" class="bp-btn bp-btn-primary" data-bp-open="bpPostModal" data-bp-title="Add Post"
                                                    data-bp-fill="<?= bp_attr_json(['published_at' => date('Y-m-d\TH:i'), 'status' => 'Active', '__img' => '']) ?>">
                                        <i class="fa-solid fa-plus"></i> Add Post
                                    </button>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php if (!$bpDbError): ?>
                            <div class="bp-stats">
                                <div class="bp-stat"><b><?= count($bpPosts) ?></b><span>Total posts</span></div>
                                <div class="bp-stat"><b><?= count($bpActive) ?></b><span>Visible on website</span></div>
                                <div class="bp-stat"><b><?= count($bpPosts) - count($bpActive) ?></b><span>Hidden</span></div>
                                <div class="bp-stat"><b>5</b><span>Languages</span></div>
                            </div>
                            <?php endif; ?>
                            <?php if ($bpFlash): ?>
                                <div class="bp-alert <?= $bpFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="alert">
                                    <i class="fa-solid <?= $bpFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                                    <?= bp_e($bpFlash['text']) ?>
                                    <button type="button" class="bp-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                                </div>
                            <?php endif; ?>
                            <?php if ($bpDbError): ?>
                                <div class="bp-alert err"><i class="fa-solid fa-database"></i> <?= bp_e($bpDbError) ?></div>
                            <?php endif; ?>
                        </div>

                        <?php if (!$bpDbError): ?>
                        <nav class="bp-nav">
                            <a href="#bp-crumb"><i class="fa-solid fa-image"></i> Banner</a>
                            <a href="#bp-settings"><i class="fa-solid fa-font"></i> Texts</a>
                            <a href="#bp-posts"><i class="fa-solid fa-table-cells-large"></i> Posts</a>
                            <a href="#bp-preview"><i class="fa-solid fa-eye"></i> Preview</a>
                        </nav>

                        <!-- ===== Breadcrumb banner & texts ===== -->
                        <form method="post" enctype="multipart/form-data" class="bp-card bp-lang-scope" id="bp-crumb">
                            <?= bp_csrf_field() ?>
                            <input type="hidden" name="action" value="crumb_save">
                            <div class="bp-head">
                                <div>
                                    <h3><i class="fa-solid fa-image"></i> Breadcrumb Banner &amp; Texts</h3>
                                    <div class="bp-muted">The top banner of blog.php: background image, "Home", "Blogs", the big title and the browser tab title.</div>
                                </div>
                                <?= bp_chips($bpCrumb, ['home', 'parent', 'title', 'page_title']) ?>
                            </div>
                            <?php
                                $crumbImg = trim((string)($bpCrumb['image'] ?? '')) ?: $BP_CRUMB_DEFAULT_IMAGE;
                                $crumbEn = bp_t($bpCrumb, 'title', 'en');
                            ?>
                            <div class="bp-crumb-grid">
                                <div>
                                    <div class="bp-frame"><div class="bp-frame-bar"><i></i><i></i><i></i><span>blog.php</span></div>
                                    <div class="bp-crumb-prev" style="background-image:url('<?= bp_e(bp_img_src($crumbImg)) ?>')" id="bpCrumbPrev">
                                        <div class="bp-crumb-prev-in">
                                            <small><span data-bp-live="home">Home</span> &nbsp;/&nbsp; <b data-bp-live="parent">Blogs</b></small>
                                            <strong data-bp-live="title"><?= bp_e($crumbEn) ?></strong>
                                        </div>
                                    </div></div>
                                    <label class="bp-file bp-mt" for="bpCrumbFile"><i class="fa-solid fa-cloud-arrow-up"></i> Choose new banner<small>JPG, PNG or WEBP, max 5 MB - saved in uploads/breadcrumb-banner/</small></label>
                                    <input type="file" id="bpCrumbFile" name="crumb_image" accept="image/jpeg,image/png,image/webp" hidden>
                                    <label class="bp-check"><input type="checkbox" name="remove_crumb_image" value="1"> Use the default banner</label>
                                </div>
                                <div>
                                    <?= bp_lang_tabs() ?>
                                    <div class="bp-grid-2">
                                        <div>
                                            <label>"Home" word <span class="bp-req">*</span></label>
                                            <?= bp_lang_input('home', bp_row_langs($bpCrumb, 'home'), 255, 'Home') ?>
                                        </div>
                                        <div>
                                            <label>Second word (page name) <span class="bp-req">*</span></label>
                                            <?= bp_lang_input('parent', bp_row_langs($bpCrumb, 'parent'), 255, 'Blogs') ?>
                                        </div>
                                    </div>
                                    <div class="bp-mt">
                                        <label>Big title <span class="bp-req">*</span></label>
                                        <?= bp_lang_input('title', bp_row_langs($bpCrumb, 'title'), 255, 'University Blog') ?>
                                    </div>
                                    <div class="bp-mt">
                                        <label>Browser tab title <span class="bp-req">*</span></label>
                                        <?= bp_lang_input('page_title', bp_row_langs($bpCrumb, 'page_title'), 255, 'Unipix University | Blog') ?>
                                    </div>
                                </div>
                            </div>
                            <div class="bp-form-foot">
                                <button type="submit" class="bp-btn bp-btn-primary bp-btn-sq"><i class="fa-solid fa-floppy-disk"></i> Save Breadcrumb</button>
                            </div>
                        </form>

                        <!-- ===== Page texts ===== -->
                        <form method="post" class="bp-card bp-lang-scope" id="bp-settings">
                            <?= bp_csrf_field() ?>
                            <input type="hidden" name="action" value="settings_save">
                            <div class="bp-head">
                                <div>
                                    <h3><i class="fa-solid fa-font"></i> Page Texts</h3>
                                </div>
                                <?= bp_chips($bpSet, ['read_more', 'empty_text']) ?>
                            </div>
                            <?= bp_lang_tabs() ?>
                            <div class="bp-grid-2">
                                <div>
                                    <label>Button text <span class="bp-req">*</span> <span class="bp-lang-name" data-bp-lang-name></span></label>
                                    <?= bp_lang_input('read_more', bp_row_langs($bpSet, 'read_more'), 100, 'Read More') ?>
                                </div>
                                <div>
                                    <label>Message when there is no post <span class="bp-req">*</span></label>
                                    <?= bp_lang_input('empty_text', bp_row_langs($bpSet, 'empty_text'), 255, 'No blog posts yet. Please check back soon.') ?>
                                </div>
                                <div>
                                    <label>Date on the cards</label>
                                    <select class="bp-select" name="show_time">
                                        <option value="Yes"<?= $bpShowTime ? ' selected' : '' ?>>Date and time (20 Jan 2024, 10:30 pm)</option>
                                        <option value="No"<?= $bpShowTime ? '' : ' selected' ?>>Date only (20 Jan 2024)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="bp-form-foot">
                                <button type="submit" class="bp-btn bp-btn-primary bp-btn-sq"><i class="fa-solid fa-floppy-disk"></i> Save Texts</button>
                            </div>
                        </form>

                        <!-- ===== Posts ===== -->
                        <div class="bp-card" id="bp-posts">
                            <div class="bp-head">
                                <div>
                                    <h3><i class="fa-solid fa-table-cells-large"></i> Blog Posts</h3>
                                </div>
                            </div>

                            <div class="bp-toolbar">
                                <div>
                                    <label>Search</label>
                                    <input type="text" class="bp-input" data-bp-filter placeholder="Search title (any language)...">
                                </div>
                                <div>
                                    <label>Status</label>
                                    <select class="bp-select" data-bp-status>
                                        <option value="">All Status</option>
                                        <option value="Active">Active</option>
                                        <option value="Inactive">Inactive</option>
                                    </select>
                                </div>
                                <button type="button" class="bp-btn bp-btn-light bp-btn-sq" data-bp-clear><i class="fa-solid fa-rotate"></i> Reset</button>
                            </div>

                            <div class="bp-posts" id="bpGrid">
                                <?php if (!$bpPosts): ?>
                                    <div class="bp-nomatch">No post yet. Click <b>Add Post</b>.</div>
                                <?php endif; ?>
                                <?php foreach ($bpPosts as $i => $p):
                                    $search = [];
                                    foreach ($BP_LANG_LIST as $l => $n) $search[] = $p['title_' . $l];
                                    $fill = ['id' => (int)$p['id'], 'published_at' => date('Y-m-d\TH:i', strtotime($p['published_at'])), 'status' => $p['status'],
                                        '__img' => bp_img_src($p['image'])] + bp_lang_cols('title', bp_row_langs($p, 'title'));
                                    $on = $p['status'] === 'Active';
                                ?>
                                    <article class="bp-post" data-search="<?= bp_e(bp_lower(implode(' ', $search))) ?>" data-status="<?= bp_e($p['status']) ?>">
                                        <div class="bp-post-img">
                                            <img src="<?= bp_e(bp_img_src($p['image'])) ?>" alt="">
                                            <form method="post" class="bp-inline">
                                                <?= bp_csrf_field() ?>
                                                <input type="hidden" name="action" value="post_toggle">
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="bp-badge <?= $on ? 'active' : 'inactive' ?>" title="Click to <?= $on ? 'hide' : 'show' ?>">● <?= $on ? 'Active' : 'Hidden' ?></button>
                                            </form>
                                            <span class="bp-post-no">#<?= $i + 1 ?></span>
                                        </div>
                                        <div class="bp-post-body">
                                            <div class="bp-post-date"><i class="fa-regular fa-calendar"></i> <?= bp_e(bp_date($p['published_at'], 'en', true)) ?></div>
                                            <h4 class="bp-post-title"><?= bp_e($p['title_en']) ?></h4>
                                            <?= bp_chips($p, ['title']) ?>
                                        </div>
                                        <div class="bp-post-foot">
                                            <div class="bp-link"><i class="fa-solid fa-link"></i> blog-details.php?id=<?= (int)$p['id'] ?></div>
                                            <div class="bp-iconbtns">
                                                <button type="button" class="bp-icon edit" title="Edit" data-bp-open="bpPostModal" data-bp-title="Edit Post" data-bp-fill="<?= bp_attr_json($fill) ?>"><i class="fa-solid fa-pen"></i></button>
                                                <button type="button" class="bp-icon del" title="Delete" data-bp-open="bpDelModal" data-bp-fill="<?= bp_attr_json(['id' => (int)$p['id'], '__text' => $p['title_en']]) ?>"><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                                <?php if ($bpPosts): ?>
                                    <div class="bp-nomatch" id="bpNoMatch" style="display:none">No post matches the search.</div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- ===== Frontend preview ===== -->
                        <div class="bp-card bp-lang-scope" id="bp-preview">
                            <div class="bp-head">
                                <div>
                                    <h3><i class="fa-solid fa-eye"></i> Frontend Preview</h3>
                                </div>
                            </div>
                            <?= bp_lang_tabs() ?>
                            <?php foreach ($BP_LANG_LIST as $l => $lname): ?>
                                <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                                    <?php if (!$bpActive): ?>
                                        <div class="bp-pv-empty"><?= bp_e(bp_t($bpSet, 'empty_text', $l)) ?></div>
                                    <?php else: ?>
                                        <div class="bp-pv-grid">
                                            <?php foreach ($bpActive as $p): ?>
                                                <div class="bp-pv-card">
                                                    <img src="<?= bp_e(bp_img_src($p['image'])) ?>" alt="">
                                                    <div class="bp-pv-body">
                                                        <div class="bp-pv-date"><i class="fa-regular fa-calendar"></i> <?= bp_e(bp_date($p['published_at'], $l, $bpShowTime)) ?></div>
                                                        <h5 class="bp-pv-title"><?= bp_e(bp_t($p, 'title', $l)) ?></h5>
                                                        <span class="bp-pv-btn"><?= bp_e(bp_t($bpSet, 'read_more', $l)) ?> <i class="fa-solid fa-arrow-right"></i></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php endif; ?>
                    </div>
                </div><!-- /.content-wrapper -->
            </div><!-- /.main-panel -->
        </div><!-- /.page-body-wrapper -->
    </div><!-- /.container-scroller -->

    <?php if (!$bpDbError): ?>
    <!-- ===== Modal: Add / Edit post ===== -->
    <div class="bp-backdrop" id="bpPostModal" aria-hidden="true">
        <div class="bp-modal bp" role="dialog" aria-modal="true" aria-labelledby="bpPostTitle">
            <form method="post" enctype="multipart/form-data" class="bp-lang-scope">
                <?= bp_csrf_field() ?>
                <input type="hidden" name="action" value="post_save">
                <input type="hidden" name="id" value="">
                <div class="bp-modal-h">
                    <div>
                        <h3 id="bpPostTitle" data-bp-modal-title>Add Post</h3>
                    </div>
                    <button type="button" class="bp-x" data-bp-close aria-label="Close">&times;</button>
                </div>
                <div class="bp-modal-b">
                    <?= bp_lang_tabs() ?>
                    <label>Title <span class="bp-req">*</span> <span class="bp-lang-name" data-bp-lang-name></span></label>
                    <?= bp_lang_input('title', [], 255, 'Classroom community-building It\'s ok to try something new feature!') ?>

                    <div class="bp-grid-2 bp-mt">
                        <div>
                            <label>Date &amp; time <span class="bp-req">*</span></label>
                            <input type="datetime-local" class="bp-input" name="published_at" required>
                            <div class="bp-help">Posts with newer dates will appear first in the list.</div>
                        </div>
                        <div>
                            <label>Status <span class="bp-req">*</span></label>
                            <select class="bp-select" name="status">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="bp-img-row">
                        <div>
                            <label>Image (same for every language) <span class="bp-req" data-bp-img-req>*</span></label>
                            <label class="bp-file" for="bpImageFile">
                                <i class="fa-regular fa-image"></i> Click to choose an image
                                <small>JPG, PNG, WEBP · Max 5 MB · Recommended size: 830 × 500 · Leave empty to keep the existing image when editing</small>
                            </label>
                            <input type="file" id="bpImageFile" name="image_file" accept="image/jpeg,image/png,image/webp" hidden>
                        </div>
                        <div>
                            <label>Preview</label>
                            <img class="bp-img-prev" id="bpImgPrev" alt="" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">
                        </div>
                    </div>
                </div>
                <div class="bp-modal-f">
                    <button type="button" class="bp-btn bp-btn-light" data-bp-close>Cancel</button>
                    <button type="submit" class="bp-btn bp-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== Modal: Delete ===== -->
    <div class="bp-backdrop" id="bpDelModal" aria-hidden="true">
        <div class="bp-modal bp-modal-sm bp" role="dialog" aria-modal="true">
            <form method="post">
                <?= bp_csrf_field() ?>
                <input type="hidden" name="action" value="post_delete">
                <input type="hidden" name="id" value="">
                <div class="bp-modal-h">
                    <h3>Delete Post</h3>
                    <button type="button" class="bp-x" data-bp-close aria-label="Close">&times;</button>
                </div>
                <div class="bp-modal-b">
                    আপনি কি নিশ্চিত? এই post টি website থেকে মুছে যাবে।
                    <div style="margin-top:8px;font-weight:800" data-bp-text></div>
                </div>
                <div class="bp-modal-f">
                    <button type="button" class="bp-btn bp-btn-light" data-bp-close>Cancel</button>
                    <button type="submit" class="bp-btn bp-btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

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
        document.addEventListener('DOMContentLoaded', function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute('href');
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains('show');

                    document
                        .querySelectorAll('#sidebar .submenu.show')
                        .forEach(function (menu) {
                            if (menu !== targetMenu) {
                                menu.classList.remove('show');
                            }
                        });

                    document
                        .querySelectorAll('#sidebar .menu-toggle')
                        .forEach(function (item) {
                            if (item !== link) {
                                item.setAttribute('aria-expanded', 'false');
                            }
                        });

                    if (isOpen) {
                        targetMenu.classList.remove('show');
                        this.setAttribute('aria-expanded', 'false');
                    } else {
                        targetMenu.classList.add('show');
                        this.setAttribute('aria-expanded', 'true');
                    }
                });
            });
        });
    </script>

    <script>
        /* Blog Page admin: language tabs, modals, filters, image preview */
        (function () {
            'use strict';
            const $ = (sel, root) => (root || document).querySelector(sel);
            const $$ = (sel, root) =>
                Array.from((root || document).querySelectorAll(sel));
            const LANG_NAMES = {
                en: 'English',
                bn: 'বাংলা',
                fr: 'Français',
                es: 'Español',
                ru: 'Русский',
            };
            const BLANK = 'data:image/gif;base64,R0lGODlhAQABAAAAACw=';

            function setLang(scope, lang) {
                if (!scope) return;
                $$('.bp-lang-tab', scope).forEach(t => {
                    if (t.closest('.bp-lang-scope') === scope)
                        t.classList.toggle('active', t.dataset.lang === lang);
                });
                $$('[data-lang-pane]', scope).forEach(p => {
                    if (p.closest('.bp-lang-scope') === scope)
                        p.hidden = p.dataset.langPane !== lang;
                });
                $$('[data-bp-lang-name]', scope).forEach(n => {
                    n.textContent = '(' + (LANG_NAMES[lang] || lang) + ')';
                });
            }
            document.addEventListener('click', function (e) {
                const tab = e.target.closest('.bp-lang-tab');
                if (tab) setLang(tab.closest('.bp-lang-scope'), tab.dataset.lang);
            });
            document.addEventListener(
                'invalid',
                function (e) {
                    const pane = e.target.closest
                        ? e.target.closest('[data-lang-pane]')
                        : null;
                    if (pane && pane.hidden)
                        setLang(pane.closest('.bp-lang-scope'), pane.dataset.langPane);
                },
                true,
            );
            $$('.bp-lang-scope').forEach(s => setLang(s, 'en'));

            /* ---------- Breadcrumb card: live preview ---------- */
            (function () {
                const f = document.getElementById('bp-crumb');
                if (!f) return;
                const prev = document.getElementById('bpCrumbPrev');
                const file = document.getElementById('bpCrumbFile');
                function live() {
                    const tab = $('.bp-lang-tab.active', f);
                    const lang = tab ? tab.dataset.lang : 'en';
                    ['home', 'parent', 'title'].forEach(function (k) {
                        const el = $('[name="' + k + '_' + lang + '"]', f),
                            en = $('[name="' + k + '_en"]', f);
                        const out = $('[data-bp-live="' + k + '"]', f);
                        if (out)
                            out.textContent =
                                (el && el.value.trim()) ||
                                (en && en.value.trim()) ||
                                '';
                    });
                }
                f.addEventListener('input', live);
                f.addEventListener('click', function (e) {
                    if (e.target.closest('.bp-lang-tab')) setTimeout(live, 0);
                });
                if (file)
                    file.addEventListener('change', function () {
                        if (file.files && file.files[0])
                            prev.style.backgroundImage =
                                "url('" + URL.createObjectURL(file.files[0]) + "')";
                    });
                live();
            })();

            /* ---------- Modals ---------- */
            const imgPrev = document.getElementById('bpImgPrev');
            const fileIn = document.getElementById('bpImageFile');
            function openModal(id, opener) {
                const m = document.getElementById(id);
                if (!m) return;
                let fill = {};
                try {
                    fill = JSON.parse(opener.dataset.bpFill || '{}');
                } catch (err) {
                    fill = {};
                }
                const form = $('form', m);
                form.reset();
                $$('input[type="hidden"]', form).forEach(h => {
                    if (h.name === 'csrf') return;
                    if (!('orig' in h.dataset)) h.dataset.orig = h.defaultValue;
                    h.value = h.dataset.orig;
                });
                Object.keys(fill).forEach(k => {
                    if (k.indexOf('__') === 0) return;
                    $$('[name="' + k + '"]', m).forEach(el => {
                        el.value = fill[k] === null ? '' : fill[k];
                    });
                });
                const title = $('[data-bp-modal-title]', m);
                if (title && opener.dataset.bpTitle)
                    title.textContent = opener.dataset.bpTitle;
                const text = $('[data-bp-text]', m);
                if (text) text.textContent = fill.__text || '';
                if (m.id === 'bpPostModal' && imgPrev) {
                    imgPrev.src = fill.__img || BLANK;
                    imgPrev.dataset.current = fill.__img || BLANK;
                }
                $$('.bp-lang-scope', m).forEach(s => setLang(s, 'en'));
                m.classList.add('show');
                m.setAttribute('aria-hidden', 'false');
                document.body.classList.add('bp-modal-open');
                const first = $(
                    'input:not([type=hidden]):not([hidden]):not([type=file]), select',
                    m,
                );
                if (first) setTimeout(() => first.focus(), 60);
            }
            function closeModal(m) {
                if (!m) return;
                m.classList.remove('show');
                m.setAttribute('aria-hidden', 'true');
                if (!$('.bp-backdrop.show'))
                    document.body.classList.remove('bp-modal-open');
            }
            document.addEventListener('click', function (e) {
                const opener = e.target.closest('[data-bp-open]');
                if (opener) {
                    e.preventDefault();
                    openModal(opener.dataset.bpOpen, opener);
                    return;
                }
                const closer = e.target.closest('[data-bp-close]');
                if (closer) {
                    closeModal(closer.closest('.bp-backdrop'));
                    return;
                }
                if (e.target.classList && e.target.classList.contains('bp-backdrop'))
                    closeModal(e.target);
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') $$('.bp-backdrop.show').forEach(closeModal);
            });

            if (fileIn)
                fileIn.addEventListener('change', function () {
                    const f = this.files && this.files[0];
                    if (!f) {
                        imgPrev.src = imgPrev.dataset.current || BLANK;
                        return;
                    }
                    if (
                        ['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) ===
                            -1 ||
                        f.size > 5 * 1024 * 1024
                    ) {
                        alert('Please choose a JPG, PNG or WEBP image up to 5 MB.');
                        this.value = '';
                        return;
                    }
                    imgPrev.src = URL.createObjectURL(f);
                });

            const postForm = fileIn ? fileIn.form : null;
            if (postForm)
                postForm.addEventListener('submit', function (e) {
                    if (
                        !this.elements.id.value &&
                        !(fileIn.files && fileIn.files.length)
                    ) {
                        e.preventDefault();
                        alert('Please choose an image for the new post.');
                    }
                });

            /* ---------- Filters ---------- */
            const q = $('[data-bp-filter]'),
                st = $('[data-bp-status]');
            function applyFilter() {
                const grid = document.getElementById('bpGrid');
                if (!grid) return;
                const qs = q ? q.value.trim().toLowerCase() : '';
                let shown = 0;
                const items = $$('[data-search]', grid);
                items.forEach(r => {
                    const ok =
                        (!qs || r.dataset.search.indexOf(qs) !== -1) &&
                        (!st || !st.value || r.dataset.status === st.value);
                    r.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });
                const none = document.getElementById('bpNoMatch');
                if (none) none.style.display = items.length && !shown ? '' : 'none';
            }
            [q, st].forEach(el => {
                if (el) el.addEventListener(el === q ? 'input' : 'change', applyFilter);
            });
            const clr = $('[data-bp-clear]');
            if (clr)
                clr.addEventListener('click', () => {
                    if (q) q.value = '';
                    if (st) st.value = '';
                    applyFilter();
                });
        })();
    </script>
</body>

</html>