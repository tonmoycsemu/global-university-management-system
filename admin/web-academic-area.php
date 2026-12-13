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

$AA_PAGE = 'web-academic-area.php';
$AA_UPLOAD_DIR = dirname(__DIR__) . '/uploads/academic-area/';
$AA_UPLOAD_WEB = 'uploads/academic-area/';
$AA_LEVELS = ['undergraduate' => 'Undergraduate', 'graduate' => 'Graduate'];
$AA_PAGES = ['department-cse.php', 'department-swe.php', 'department-ds.php', 'department-eee.php', 'department-bba.php',
             'department-economics.php', 'department-english.php', 'department-law.php', 'undergraduate-programs.php', 'graduate-programs.php'];

/* Default content (same as academic_area.sql). Used by Reset Default. */
$AA_DEFAULT_SETTINGS = [
    'title' => ['en' => 'Academic Areas of Study', 'bn' => 'অধ্যয়নের একাডেমিক ক্ষেত্রসমূহ', 'fr' => 'Domaines d\'études', 'es' => 'Áreas académicas de estudio', 'ru' => 'Направления обучения'],
    'label_ug' => ['en' => 'Undergraduate', 'bn' => 'স্নাতক', 'fr' => 'Premier cycle', 'es' => 'Pregrado', 'ru' => 'Бакалавриат'],
    'label_gr' => ['en' => 'Graduate', 'bn' => 'স্নাতকোত্তর', 'fr' => 'Cycles supérieurs', 'es' => 'Posgrado', 'ru' => 'Магистратура'],
    'btn_text' => ['en' => 'View Details', 'bn' => 'বিস্তারিত দেখুন', 'fr' => 'Voir les détails', 'es' => 'Ver detalles', 'ru' => 'Подробнее'],
];
$AA_DEFAULT_ITEMS = [
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bsc-cse.jpg', 'link_url' => 'department-cse.php', 'title' => ['en' => 'B.Sc. in Computer Science & Engineering', 'bn' => 'কম্পিউটার সায়েন্স অ্যান্ড ইঞ্জিনিয়ারিংয়ে বিএসসি', 'fr' => 'Licence (B.Sc.) en informatique et ingénierie', 'es' => 'Grado (B.Sc.) en Ciencias de la Computación e Ingeniería', 'ru' => 'Бакалавр (B.Sc.) компьютерных наук и инженерии']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bachelor-business.jpg', 'link_url' => 'department-bba.php', 'title' => ['en' => 'Business Administration', 'bn' => 'বিজনেস অ্যাডমিনিস্ট্রেশন', 'fr' => 'Administration des affaires', 'es' => 'Administración de Empresas', 'ru' => 'Деловое администрирование']],
    ['level' => 'graduate', 'image' => 'assets/images/course/masters-english.jpg', 'link_url' => 'department-english.php', 'title' => ['en' => 'Masters of Arts in English', 'bn' => 'ইংরেজিতে মাস্টার অব আর্টস', 'fr' => 'Master ès lettres en anglais', 'es' => 'Máster en Artes en Inglés', 'ru' => 'Магистр гуманитарных наук (английский язык)']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bachelor-laws.jpg', 'link_url' => 'department-law.php', 'title' => ['en' => 'Bachelor of Laws in Law & Justice', 'bn' => 'আইন ও বিচারে ব্যাচেলর অব লজ', 'fr' => 'Licence en droit et justice', 'es' => 'Grado en Derecho y Justicia', 'ru' => 'Бакалавр права (право и правосудие)']],
    ['level' => 'graduate', 'image' => 'assets/images/course/masters-business.jpg', 'link_url' => 'department-bba.php', 'title' => ['en' => 'Masters of Business Administration', 'bn' => 'মাস্টার অব বিজনেস অ্যাডমিনিস্ট্রেশন', 'fr' => 'Master en administration des affaires (MBA)', 'es' => 'Máster en Administración de Empresas (MBA)', 'ru' => 'Магистр делового администрирования (MBA)']],
    ['level' => 'graduate', 'image' => 'assets/images/course/masters-laws.jpg', 'link_url' => 'department-law.php', 'title' => ['en' => 'Masters of Laws in Law & Justice', 'bn' => 'আইন ও বিচারে মাস্টার অব লজ', 'fr' => 'Master en droit et justice (LL.M.)', 'es' => 'Máster en Derecho y Justicia (LL.M.)', 'ru' => 'Магистр права (право и правосудие)']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bsc-eee.jpg', 'link_url' => 'department-eee.php', 'title' => ['en' => 'B.Sc. in Electrical & Electronic Engineering', 'bn' => 'ইলেকট্রিক্যাল অ্যান্ড ইলেকট্রনিক ইঞ্জিনিয়ারিংয়ে বিএসসি', 'fr' => 'Licence (B.Sc.) en génie électrique et électronique', 'es' => 'Grado (B.Sc.) en Ingeniería Eléctrica y Electrónica', 'ru' => 'Бакалавр (B.Sc.) электротехники и электроники']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bsc-swe.jpg', 'link_url' => 'department-swe.php', 'title' => ['en' => 'B.Sc. in Software Engineering', 'bn' => 'সফটওয়্যার ইঞ্জিনিয়ারিংয়ে বিএসসি', 'fr' => 'Licence (B.Sc.) en génie logiciel', 'es' => 'Grado (B.Sc.) en Ingeniería de Software', 'ru' => 'Бакалавр (B.Sc.) программной инженерии']],
    ['level' => 'graduate', 'image' => 'assets/images/course/msc-cse.jpg', 'link_url' => 'department-cse.php', 'title' => ['en' => 'M.Sc. in Computer Science & Engineering', 'bn' => 'কম্পিউটার সায়েন্স অ্যান্ড ইঞ্জিনিয়ারিংয়ে এমএসসি', 'fr' => 'Master (M.Sc.) en informatique et ingénierie', 'es' => 'Máster (M.Sc.) en Ciencias de la Computación e Ingeniería', 'ru' => 'Магистр (M.Sc.) компьютерных наук и инженерии']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bachelor-economics.jpg', 'link_url' => 'department-economics.php', 'title' => ['en' => 'Bachelor of Social Science in Economics', 'bn' => 'অর্থনীতিতে ব্যাচেলর অব সোশ্যাল সায়েন্স', 'fr' => 'Licence en sciences sociales, mention économie', 'es' => 'Grado en Ciencias Sociales en Economía', 'ru' => 'Бакалавр социальных наук (экономика)']],
    ['level' => 'graduate', 'image' => 'assets/images/course/masters-economics.jpg', 'link_url' => 'department-economics.php', 'title' => ['en' => 'Masters of Social Science in Economics', 'bn' => 'অর্থনীতিতে মাস্টার অব সোশ্যাল সায়েন্স', 'fr' => 'Master en sciences sociales, mention économie', 'es' => 'Máster en Ciencias Sociales en Economía', 'ru' => 'Магистр социальных наук (экономика)']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bsc-ds.jpg', 'link_url' => 'department-ds.php', 'title' => ['en' => 'B.Sc. in Data Science', 'bn' => 'ডেটা সায়েন্সে বিএসসি', 'fr' => 'Licence (B.Sc.) en science des données', 'es' => 'Grado (B.Sc.) en Ciencia de Datos', 'ru' => 'Бакалавр (B.Sc.) науки о данных']],
    ['level' => 'undergraduate', 'image' => 'assets/images/course/bachelor-english.jpg', 'link_url' => 'department-english.php', 'title' => ['en' => 'Bachelor of Arts in English', 'bn' => 'ইংরেজিতে ব্যাচেলর অব আর্টস', 'fr' => 'Licence ès lettres en anglais', 'es' => 'Grado en Artes en Inglés', 'ru' => 'Бакалавр гуманитарных наук (английский язык)']],
    ['level' => 'graduate', 'image' => 'assets/images/course/msc-eee.jpg', 'link_url' => 'department-eee.php', 'title' => ['en' => 'M.Sc. in Electrical & Electronic Engineering', 'bn' => 'ইলেকট্রিক্যাল অ্যান্ড ইলেকট্রনিক ইঞ্জিনিয়ারিংয়ে এমএসসি', 'fr' => 'Master (M.Sc.) en génie électrique et électronique', 'es' => 'Máster (M.Sc.) en Ingeniería Eléctrica y Electrónica', 'ru' => 'Магистр (M.Sc.) электротехники и электроники']],
    ['level' => 'graduate', 'image' => 'assets/images/course/msc-ds.jpg', 'link_url' => 'department-ds.php', 'title' => ['en' => 'M.Sc. in Data Science', 'bn' => 'ডেটা সায়েন্সে এমএসসি', 'fr' => 'Master (M.Sc.) en science des données', 'es' => 'Máster (M.Sc.) en Ciencia de Datos', 'ru' => 'Магистр (M.Sc.) науки о данных']],
    ['level' => 'graduate', 'image' => 'assets/images/course/msc-swe.jpg', 'link_url' => 'department-swe.php', 'title' => ['en' => 'M.Sc. in Software Engineering', 'bn' => 'সফটওয়্যার ইঞ্জিনিয়ারিংয়ে এমএসসি', 'fr' => 'Master (M.Sc.) en génie logiciel', 'es' => 'Máster (M.Sc.) en Ingeniería de Software', 'ru' => 'Магистр (M.Sc.) программной инженерии']],
];

/* ---------- Helpers ---------- */
function aa_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function aa_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function aa_attr_json($data)
{
    return aa_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function aa_date($v)
{
    return !empty($v) ? date('Y-m-d', strtotime($v)) : '—';
}

function aa_lower($v)
{
    $v = trim((string)$v);
    return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
}

function aa_flash($type, $text)
{
    $_SESSION['aa_flash'] = ['type' => $type, 'text' => $text];
}

function aa_back($anchor = '')
{
    global $AA_PAGE;
    header('Location: ' . $AA_PAGE . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function aa_csrf()
{
    if (empty($_SESSION['aa_csrf'])) $_SESSION['aa_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['aa_csrf'];
}

function aa_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . aa_e(aa_csrf()) . '">';
}

function aa_post_langs($prefix, $max = 255)
{
    $out = [];
    foreach (array_keys(aa_langs()) as $l) $out[$l] = mb_substr(trim((string)($_POST[$prefix . '_' . $l] ?? '')), 0, $max);
    return $out;
}

function aa_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(aa_langs()) as $l) $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    return $out;
}

function aa_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(aa_langs()) as $l) $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    return $out;
}

function aa_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

/* BN / FR / ES / RU chips: green = translated, grey = missing (website shows English). */
function aa_chips(array $row, array $bases)
{
    $html = '<div class="aa-chips">';
    foreach (aa_langs() as $l => $name) {
        if ($l === 'en') continue;
        $done = true;
        foreach ($bases as $b) if (trim((string)($row[$b . '_' . $l] ?? '')) === '') $done = false;
        $html .= '<span class="aa-chip ' . ($done ? 'ok' : 'miss') . '" title="' . aa_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</div>';
}

function aa_lang_tabs()
{
    $html = '<div class="aa-lang-tabs" role="tablist">';
    foreach (aa_langs() as $code => $name) {
        $html .= '<button type="button" class="aa-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . aa_e($name) . ($code === 'en' ? ' <span class="aa-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input per language; only the active language is visible. */
function aa_lang_input($name, array $values, $maxlength = 255, $placeholder = '')
{
    $html = '';
    foreach (aa_langs() as $code => $label) {
        $html .= '<input type="text" class="aa-input" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . aa_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" value="' . aa_e($values[$code] ?? '') . '"'
            . ' placeholder="' . aa_e($code === 'en' ? $placeholder : $label . ' (empty = English)') . '"' . ($code === 'en' ? ' required' : '') . '>';
    }
    return $html;
}

function aa_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return false;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function aa_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

function aa_insert($conn, $table, array $data, array $intCols = [])
{
    $cols = array_keys($data);
    $types = '';
    foreach ($cols as $c) $types .= in_array($c, $intCols, true) ? 'i' : 's';
    return aa_exec($conn, "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES ("
        . implode(', ', array_fill(0, count($cols), '?')) . ")", $types, array_values($data));
}

/* Website link: a page of this site (department-cse.php), "#", or http(s)://... */
function aa_url_ok($url)
{
    if ($url === '#' || preg_match('~^https?://[^\s<>"\']+$~i', $url)) return true;
    return (bool)preg_match('~^[a-z0-9_\-./?=&%#]+$~i', $url) && !preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url);
}

/* Paths are stored relative to the website root; the admin lives one folder deeper. */
function aa_img_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}

/* Remove an uploaded image when no card uses it any more (theme images are never deleted). */
function aa_delete_upload($conn, $path, $web)
{
    $path = (string)$path;
    if ($path === '' || strpos($path, $web) !== 0 || strpos($path, '..') !== false) return;
    if (aa_rows($conn, "SELECT id FROM academic_area_items WHERE image = ? LIMIT 1", 's', [$path])) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) @unlink($disk);
}

/* Save an uploaded JPG/PNG/WEBP (max 5 MB). Returns the stored path, '' if no file, or sets $error. */
function aa_upload_image($field, $dir, $web, &$error)
{
    $error = '';
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'Image upload failed. Please choose the image again.'; return ''; }
    if ($f['size'] > 5 * 1024 * 1024) { $error = 'Image must be 5 MB or smaller.'; return ''; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) { $error = 'Only JPG, PNG and WEBP images are allowed.'; return ''; }
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_dir($dir) || !is_writable($dir)) { $error = 'Upload folder is not writable: ' . $web; return ''; }
    $name = 'program-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { $error = 'Could not save the uploaded image.'; return ''; }
    return $web . $name;
}

/* ---------- Tables present? ---------- */
$aaDbError = '';
foreach (['academic_area_settings', 'academic_area_items'] as $aaTable) {
    try {
        if (!mysqli_query($conn, "SELECT 1 FROM `$aaTable` LIMIT 1")) throw new Exception('missing');
    } catch (Throwable $e) {
        $aaDbError = "Table `$aaTable` was not found. Import academic_area.sql in phpMyAdmin.";
        break;
    }
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($aaDbError !== '') { aa_flash('danger', $aaDbError); aa_back(); }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(aa_csrf(), $_POST['csrf'])) {
        aa_flash('danger', 'Your session expired. Please try again.');
        aa_back();
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        case 'settings_save':
            $fields = [];
            foreach (array_keys($AA_DEFAULT_SETTINGS) as $base) {
                $v = aa_post_langs($base);
                if ($v['en'] === '') { aa_flash('danger', 'English section title, badge texts and button text are required.'); aa_back('section'); }
                $fields += aa_lang_cols($base, $v);
            }
            $fields['status'] = (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active';
            $sets = [];
            foreach (array_keys($fields) as $c) $sets[] = "`$c` = ?";
            $ok = aa_exec($conn, "UPDATE academic_area_settings SET " . implode(', ', $sets) . " WHERE id = 1",
                str_repeat('s', count($fields)), array_values($fields));
            aa_flash($ok ? 'success' : 'danger', $ok ? 'Section text saved.' : 'Could not save the section text.');
            aa_back('section');

        case 'item_save':
            $title = aa_post_langs('title');
            $level = (string)($_POST['level'] ?? '');
            $link = trim((string)($_POST['link_url'] ?? ''));
            if ($link === '') $link = '#';
            if ($title['en'] === '') { aa_flash('danger', 'English program title is required.'); aa_back('programs'); }
            if (!isset($AA_LEVELS[$level])) { aa_flash('danger', 'Please choose Undergraduate or Graduate.'); aa_back('programs'); }
            if (!aa_url_ok($link)) { aa_flash('danger', 'Link must be a page like department-cse.php, # or a full https:// link.'); aa_back('programs'); }

            $old = $id > 0 ? aa_rows($conn, "SELECT image FROM academic_area_items WHERE id = ?", 'i', [$id]) : [];
            if ($id > 0 && !$old) { aa_flash('danger', 'This program no longer exists.'); aa_back('programs'); }
            $oldImage = $old ? (string)$old[0]['image'] : '';
            $newImage = aa_upload_image('image_file', $AA_UPLOAD_DIR, $AA_UPLOAD_WEB, $upErr);
            if ($upErr !== '') { aa_flash('danger', $upErr); aa_back('programs'); }
            $image = $newImage !== '' ? $newImage : $oldImage;
            if ($image === '') { aa_flash('danger', 'Please upload an image for the new program.'); aa_back('programs'); }

            $data = aa_lang_cols('title', $title) + [
                'level' => $level, 'image' => $image, 'link_url' => mb_substr($link, 0, 255),
                'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                'status' => (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active',
            ];
            if ($id > 0) {
                $sets = [];
                foreach (array_keys($data) as $c) $sets[] = "`$c` = ?";
                $types = str_repeat('s', count($data) - 2) . 'is';   // sort_order is the 2nd last column
                $ok = aa_exec($conn, "UPDATE academic_area_items SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ?",
                    $types . 'i', array_merge(array_values($data), [$id]));
            } else {
                $ok = aa_insert($conn, 'academic_area_items', $data, ['sort_order']);
            }
            if ($ok && $newImage !== '' && $oldImage !== '') aa_delete_upload($conn, $oldImage, $AA_UPLOAD_WEB);
            if (!$ok && $newImage !== '') aa_delete_upload($conn, $newImage, $AA_UPLOAD_WEB);
            aa_flash($ok ? 'success' : 'danger', $ok ? 'Program saved.' : 'Could not save the program.');
            aa_back('programs');

        case 'item_toggle':
            $ok = aa_exec($conn, "UPDATE academic_area_items SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ?", 'i', [$id]);
            aa_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.');
            aa_back('programs');

        case 'item_delete':
            $old = aa_rows($conn, "SELECT image FROM academic_area_items WHERE id = ?", 'i', [$id]);
            $ok = aa_exec($conn, "DELETE FROM academic_area_items WHERE id = ?", 'i', [$id]);
            if ($ok && $old) aa_delete_upload($conn, $old[0]['image'], $AA_UPLOAD_WEB);
            aa_flash($ok ? 'success' : 'danger', $ok ? 'Program deleted.' : 'Could not delete the program.');
            aa_back('programs');

        case 'reset_all':
            $uploads = aa_rows($conn, "SELECT image FROM academic_area_items WHERE image LIKE ?", 's', [$AA_UPLOAD_WEB . '%']);
            $fields = ['status' => 'Active'];
            foreach ($AA_DEFAULT_SETTINGS as $base => $values) $fields += aa_lang_cols($base, $values);
            $sets = [];
            foreach (array_keys($fields) as $c) $sets[] = "`$c` = ?";
            $ok = aa_exec($conn, "UPDATE academic_area_settings SET " . implode(', ', $sets) . " WHERE id = 1", str_repeat('s', count($fields)), array_values($fields))
                && aa_exec($conn, "DELETE FROM academic_area_items");
            $order = 1;
            foreach ($AA_DEFAULT_ITEMS as $it) {
                $ok = $ok && aa_insert($conn, 'academic_area_items', aa_lang_cols('title', $it['title']) + [
                    'level' => $it['level'], 'image' => $it['image'], 'link_url' => $it['link_url'], 'sort_order' => $order++, 'status' => 'Active',
                ], ['sort_order']);
            }
            if ($ok) foreach ($uploads as $u) aa_delete_upload($conn, $u['image'], $AA_UPLOAD_WEB);
            aa_flash($ok ? 'success' : 'danger', $ok ? 'Default title and 16 programs restored (5 languages).' : 'Could not restore the defaults.');
            aa_back();

        default:
            aa_flash('danger', 'Unknown action.');
            aa_back();
    }
}

/* ---------- Load ---------- */
$aaFlash = $_SESSION['aa_flash'] ?? null;
unset($_SESSION['aa_flash']);
$AA_LANG_LIST = aa_langs();

$aaSet = [];
$aaItems = [];
if ($aaDbError === '') {
    $rows = aa_rows($conn, "SELECT * FROM academic_area_settings WHERE id = 1 LIMIT 1");
    if (!$rows) {
        $data = ['id' => 1];
        foreach ($AA_DEFAULT_SETTINGS as $base => $values) $data += aa_lang_cols($base, $values);
        aa_insert($conn, 'academic_area_settings', $data, ['id']);
        $rows = aa_rows($conn, "SELECT * FROM academic_area_settings WHERE id = 1 LIMIT 1");
    }
    $aaSet = $rows ? $rows[0] : [];
    $aaItems = aa_rows($conn, "SELECT * FROM academic_area_items ORDER BY sort_order ASC, id ASC");
}
$aaNextOrder = 1;
foreach ($aaItems as $it) $aaNextOrder = max($aaNextOrder, (int)$it['sort_order'] + 1);
$aaActiveCount = count(array_filter($aaItems, function ($it) { return $it['status'] === 'Active'; }));
$aaSectionOn = ($aaSet['status'] ?? 'Active') === 'Active';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Academic Areas</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
    .aa {
        --text: #0f172a;
        --muted: #64748b;
        --line: #e7edf5;
        --primary: #1d4ed8;
        --danger: #dc2626;
        --maroon: #8b0c23;
        --shadow: 0 14px 40px rgba(16, 24, 40, .08);
        max-width: 1280px;
        margin: 0 auto;
        color: var(--text);
    }

    .aa-card {
        background: #fff;
        border: 1px solid rgba(231, 237, 245, .9);
        border-radius: 18px;
        box-shadow: var(--shadow);
        padding: 24px;
        margin: 0 0 22px;
    }

    @media (min-width: 992px) {
        .aa-card {
            padding: 28px 32px;
        }
    }

    .aa-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }

    .aa h1 {
        margin: 0;
        font-size: 38px;
        line-height: 1.1;
        font-weight: 900;
        letter-spacing: -.03em;
    }

    .aa h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 900;
    }

    .aa-sub {
        margin-top: 8px;
        color: var(--muted);
        font-size: 13px;
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .aa-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        border: 1px solid var(--line);
        background: #fff;
    }

    .aa-pill code {
        font-size: 12px;
        color: #b91c1c;
        font-weight: 700;
    }

    .aa-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: center;
    }

    .aa-actions form,
    .aa-inline {
        display: inline;
        margin: 0;
    }

    .aa-btn {
        border: 0;
        cursor: pointer;
        border-radius: 999px;
        padding: 12px 18px;
        font-weight: 800;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 10px 20px rgba(0, 0, 0, .08);
        text-decoration: none;
        transition: transform .15s ease, filter .15s ease;
    }

    .aa-btn:hover {
        transform: translateY(-1px);
        filter: brightness(.96);
    }

    .aa-btn-primary {
        background: var(--primary);
        color: #fff;
    }

    .aa-btn-danger {
        background: var(--danger);
        color: #fff;
    }

    .aa-btn-light {
        background: #fff;
        color: #0f172a;
        border: 1px solid var(--line);
        box-shadow: none;
    }

    .aa-btn-sq {
        border-radius: 12px;
        height: 46px;
    }

    .aa-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }

    .aa-muted {
        color: var(--muted);
        font-size: 13px;
    }

    .aa-req {
        color: #dc2626;
    }

    .aa-alert {
        position: relative;
        border-radius: 12px;
        padding: 12px 44px 12px 14px;
        margin: 14px 0 0;
        font-weight: 600;
    }

    .aa-alert.ok {
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .aa-alert.err {
        background: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }

    .aa-alert-x {
        position: absolute;
        right: 10px;
        top: 8px;
        border: 0;
        background: transparent;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        color: inherit;
    }

    .aa-lang-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 0 0 14px;
        padding: 4px;
        background: #f3f4f6;
        border-radius: 12px;
    }

    .aa-lang-tab {
        border: 0;
        background: transparent;
        border-radius: 9px;
        padding: 8px 14px;
        font-weight: 700;
        color: #374151;
        cursor: pointer;
    }

    .aa-lang-tab:hover {
        background: #e5e7eb;
    }

    .aa-lang-tab.active {
        background: #fff;
        color: #111827;
        box-shadow: 0 2px 8px rgba(16, 24, 40, .10);
    }

    .aa-lang-scope [data-lang-pane][hidden] {
        display: none !important;
    }

    .aa-lang-name {
        font-weight: 600;
        color: #6b7280;
        font-size: 12px;
    }

    .aa-chips {
        display: block;
        margin-top: 4px;
    }

    .aa-chip {
        display: inline-block;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .3px;
        border-radius: 6px;
        padding: 2px 6px;
        margin: 2px 4px 0 0;
    }

    .aa-chip.ok {
        background: #dcfce7;
        color: #166534;
    }

    .aa-chip.miss {
        background: #f3f4f6;
        color: #9ca3af;
        text-decoration: line-through;
    }

    .aa label {
        font-weight: 800;
        font-size: 13px;
        display: block;
        margin: 0 0 6px;
    }

    .aa-input,
    .aa-select {
        width: 100%;
        height: 46px;
        border-radius: 12px;
        border: 1px solid #cfd8e3;
        padding: 0 14px;
        font-size: 15px;
        outline: none;
        background: #fff;
        color: #0f172a;
    }

    .aa-input:focus,
    .aa-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(29, 78, 216, .12);
    }

    .aa-grid-4 {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }

    .aa-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    @media (max-width: 1100px) {
        .aa-grid-4 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 700px) {
        .aa-grid-4,
        .aa-grid-2 {
            grid-template-columns: 1fr;
        }
    }

    .aa-form-foot {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
    }

    .aa-toolbar {
        display: grid;
        grid-template-columns: 1fr 190px 170px auto;
        gap: 12px;
        align-items: end;
        margin-bottom: 14px;
    }

    @media (max-width: 900px) {
        .aa-toolbar {
            grid-template-columns: 1fr;
        }
    }

    .aa-tablewrap {
        border: 1px solid var(--line);
        border-radius: 14px;
        overflow: auto;
    }

    .aa-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 900px;
    }

    .aa-table thead th {
        background: #f8fafc;
        padding: 13px 12px;
        text-align: left;
        font-weight: 900;
        font-size: 13px;
        border-bottom: 1px solid var(--line);
        white-space: nowrap;
    }

    .aa-table td {
        padding: 12px;
        border-top: 1px solid var(--line);
        vertical-align: middle;
        font-size: 14px;
    }

    .aa-table tbody tr:hover {
        background: #fafbfd;
    }

    .aa-thumb {
        width: 96px;
        height: 64px;
        object-fit: cover;
        border-radius: 10px;
        border: 1px solid var(--line);
        display: block;
        background: #f1f5f9;
    }

    .aa-link {
        color: var(--muted);
        font-size: 12px;
        margin-top: 3px;
        word-break: break-all;
    }

    .aa-level {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 800;
        color: #fff;
        background: var(--maroon);
    }

    .aa-level.graduate {
        background: #1f2937;
    }

    .aa-badge {
        border: 0;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 999px;
        font-weight: 900;
        font-size: 12px;
    }

    .aa-badge.active {
        background: #dcfce7;
        color: #065f46;
    }

    .aa-badge.inactive {
        background: #fee2e2;
        color: #991b1b;
    }

    .aa-iconbtns {
        display: flex;
        gap: 6px;
    }

    .aa-icon {
        border: 0;
        width: 40px;
        height: 36px;
        border-radius: 10px;
        cursor: pointer;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .aa-icon.edit {
        background: #1d4ed8;
    }

    .aa-icon.del {
        background: #ef4444;
    }

    .aa-empty td {
        text-align: center;
        color: var(--muted);
        padding: 26px !important;
    }

    /* Preview (looks like the website cards) */
    .aa-prev-title {
        font-family: Georgia, "Times New Roman", serif;
        font-size: 34px;
        font-weight: 500;
        margin: 0 0 18px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--line);
    }

    .aa-prev-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 20px;
    }

    @media (max-width: 1100px) {
        .aa-prev-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    .aa-prev-item {
        border: 1px solid #e5e7eb;
        background: #fff;
    }

    .aa-prev-thumb {
        position: relative;
        aspect-ratio: 9 / 8;
        background: #f1f5f9 center / cover no-repeat;
    }

    .aa-prev-thumb span {
        position: absolute;
        left: 14px;
        top: 14px;
        background: var(--maroon);
        color: #fff;
        font-size: 13px;
        padding: 4px 10px;
    }

    .aa-prev-meta {
        padding: 16px 12px 18px;
        text-align: center;
    }

    .aa-prev-meta b {
        display: block;
        font-size: 16px;
        line-height: 1.35;
        margin-bottom: 14px;
        min-height: 44px;
    }

    .aa-prev-meta em {
        display: inline-block;
        font-style: normal;
        border: 2px solid #111;
        border-radius: 999px;
        padding: 7px 18px;
        font-weight: 700;
        font-size: 12px;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .aa-prev-off {
        opacity: .45;
    }

    /* Modal (own class names, no Bootstrap JS needed) */
    body.aa-modal-open {
        overflow: hidden !important;
    }

    .aa-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(2, 6, 23, .55);
        display: none;
        align-items: flex-start;
        justify-content: center;
        padding: 20px;
        z-index: 9999;
        overflow-y: auto;
    }

    .aa-backdrop.show {
        display: flex;
    }

    .aa-modal {
        width: min(900px, 100%);
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 28px 80px rgba(0, 0, 0, .35);
        overflow: hidden;
        max-height: calc(100vh - 40px);
        display: flex;
        flex-direction: column;
    }

    .aa-modal > form {
        display: flex;
        flex-direction: column;
        min-height: 0;
        max-height: calc(100vh - 40px);
        margin: 0;
    }

    .aa-modal-sm {
        width: min(520px, 100%);
    }

    .aa-modal-h {
        padding: 16px 20px;
        border-bottom: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex: 0 0 auto;
    }

    .aa-modal-h h3 {
        font-size: 19px;
    }

    .aa-x {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        border: 1px solid var(--line);
        background: #fff;
        cursor: pointer;
        font-size: 22px;
        line-height: 1;
    }

    .aa-modal-b {
        padding: 18px 20px;
        overflow-y: auto;
        flex: 1 1 auto;
        min-height: 0;
    }

    .aa-modal-f {
        padding: 14px 20px;
        border-top: 1px solid var(--line);
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        flex: 0 0 auto;
    }

    .aa-img-row {
        display: grid;
        grid-template-columns: 1fr 240px;
        gap: 16px;
        align-items: start;
        margin-top: 16px;
    }

    @media (max-width: 700px) {
        .aa-img-row {
            grid-template-columns: 1fr;
        }
    }

    .aa-img-prev {
        width: 100%;
        aspect-ratio: 9 / 8;
        object-fit: cover;
        border-radius: 12px;
        border: 1px dashed #bbc7d6;
        background: #f8fafc;
    }

    .aa-file {
        display: block;
        width: 100%;
        border: 2px dashed #cfd5e4;
        border-radius: 14px;
        background: #f8faff;
        padding: 22px 14px;
        text-align: center;
        cursor: pointer;
        font-weight: 700;
        color: #2d3142;
    }

    .aa-file:hover {
        border-color: #4b49ac;
        background: #f3f4ff;
    }

    .aa-file i {
        font-size: 28px;
        color: #4b49ac;
        display: block;
        margin-bottom: 6px;
    }

    .aa-file small {
        display: block;
        color: #8a90a2;
        font-weight: 500;
        margin-top: 4px;
    }

    .main-panel .content-wrapper {
        padding-left: 12px !important;
        padding-right: 12px !important;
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
          <div class="aa">

            <!-- ===== Header ===== -->
            <div class="aa-card">
              <div class="aa-top">
                <div>
                  <h1><i class="fa-solid fa-graduation-cap"></i> Academic Areas</h1>
                </div>
                <?php if (!$aaDbError): ?>
                <div class="aa-actions">
                  <button type="button" class="aa-btn aa-btn-primary" data-aa-open="aaItemModal" data-aa-title="Add Program"
                          data-aa-fill="<?= aa_attr_json(['sort_order' => $aaNextOrder, 'status' => 'Active', 'level' => 'undergraduate', 'link_url' => 'department-cse.php']) ?>">
                    <i class="fa-solid fa-plus"></i> Add Program
                  </button>
                  <form method="post" onsubmit="return confirm('Reset to the default title and the 16 default programs (5 languages)? Your current programs will be replaced.');">
                    <?= aa_csrf_field() ?>
                    <input type="hidden" name="action" value="reset_all">
                    <button type="submit" class="aa-btn aa-btn-danger"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                  </form>
                </div>
                <?php endif; ?>
              </div>

              <?php if ($aaFlash): ?>
                <div class="aa-alert <?= $aaFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="alert">
                  <i class="fa-solid <?= $aaFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                  <?= aa_e($aaFlash['text']) ?>
                  <button type="button" class="aa-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                </div>
              <?php endif; ?>
              <?php if ($aaDbError): ?>
                <div class="aa-alert err"><i class="fa-solid fa-database"></i> <?= aa_e($aaDbError) ?></div>
              <?php endif; ?>
            </div>

            <?php if (!$aaDbError): ?>

            <!-- ===== Section text ===== -->
            <form method="post" class="aa-card aa-lang-scope" id="section">
              <?= aa_csrf_field() ?>
              <input type="hidden" name="action" value="settings_save">
              <div class="aa-head">
                <div>
                  <h3><i class="fa-solid fa-heading"></i> Section text</h3>
                </div>
                <?= aa_chips($aaSet, array_keys($AA_DEFAULT_SETTINGS)) ?>
              </div>
              <?= aa_lang_tabs() ?>
              <div class="aa-grid-4">
                <div>
                  <label>Section title <span class="aa-lang-name" data-aa-lang-name></span></label>
                  <?= aa_lang_input('title', aa_row_langs($aaSet, 'title'), 255, 'Academic Areas of Study') ?>
                </div>
                <div>
                  <label>“Undergraduate” badge</label>
                  <?= aa_lang_input('label_ug', aa_row_langs($aaSet, 'label_ug'), 100, 'Undergraduate') ?>
                </div>
                <div>
                  <label>“Graduate” badge</label>
                  <?= aa_lang_input('label_gr', aa_row_langs($aaSet, 'label_gr'), 100, 'Graduate') ?>
                </div>
                <div>
                  <label>Button text</label>
                  <?= aa_lang_input('btn_text', aa_row_langs($aaSet, 'btn_text'), 100, 'View Details') ?>
                </div>
              </div>
              <div class="aa-form-foot" style="justify-content:space-between;align-items:end">
                <div style="min-width:240px">
                  <label>Show this section on the website</label>
                  <select class="aa-select" name="status">
                    <option value="Active" <?= $aaSectionOn ? 'selected' : '' ?>>Show (Active)</option>
                    <option value="Inactive" <?= $aaSectionOn ? '' : 'selected' ?>>Hide (Inactive)</option>
                  </select>
                </div>
                <button type="submit" class="aa-btn aa-btn-primary aa-btn-sq"><i class="fa-solid fa-floppy-disk"></i> Save Section Text</button>
              </div>
            </form>

            <!-- ===== Programs ===== -->
            <div class="aa-card" id="programs">
              <div class="aa-head">
                <div>
                  <h3><i class="fa-solid fa-layer-group"></i> Programs</h3>
                </div>
              </div>

              <div class="aa-toolbar">
                <div>
                  <label>Search</label>
                  <input type="text" class="aa-input" data-aa-filter placeholder="Search program title (any language) / link...">
                </div>
                <div>
                  <label>Level</label>
                  <select class="aa-select" data-aa-level>
                    <option value="">All Levels</option>
                    <?php foreach ($AA_LEVELS as $k => $v): ?><option value="<?= $k ?>"><?= aa_e($v) ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <label>Status</label>
                  <select class="aa-select" data-aa-status>
                    <option value="">All Status</option>
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                  </select>
                </div>
                <button type="button" class="aa-btn aa-btn-light aa-btn-sq" data-aa-clear><i class="fa-solid fa-rotate"></i> Reset</button>
              </div>

              <div class="aa-tablewrap">
                <table class="aa-table" id="aaTable">
                  <thead>
                    <tr>
                      <th style="width:50px">#</th>
                      <th style="width:120px">Image</th>
                      <th>Program</th>
                      <th style="width:140px">Level</th>
                      <th style="width:80px">Order</th>
                      <th style="width:120px">Status</th>
                      <th style="width:115px">Updated</th>
                      <th style="width:110px">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!$aaItems): ?>
                      <tr class="aa-empty"><td colspan="8">No program yet. Click <b>Add Program</b>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($aaItems as $i => $it):
                      $search = [$it['link_url']];
                      foreach ($AA_LANG_LIST as $l => $n) $search[] = $it['title_' . $l];
                      $fill = ['id' => (int)$it['id'], 'level' => $it['level'], 'link_url' => $it['link_url'], 'sort_order' => (int)$it['sort_order'],
                               'status' => $it['status'], '__img' => aa_img_src($it['image'])] + aa_lang_cols('title', aa_row_langs($it, 'title'));
                      $on = $it['status'] === 'Active';
                    ?>
                      <tr data-search="<?= aa_e(aa_lower(implode(' ', $search))) ?>" data-level="<?= aa_e($it['level']) ?>" data-status="<?= aa_e($it['status']) ?>">
                        <td><?= $i + 1 ?></td>
                        <td><img class="aa-thumb" src="<?= aa_e(aa_img_src($it['image'])) ?>" alt="" loading="lazy"></td>
                        <td>
                          <b><?= aa_e($it['title_en']) ?></b>
                          <div class="aa-link"><i class="fa-solid fa-link"></i> <?= aa_e($it['link_url']) ?></div>
                          <?= aa_chips($it, ['title']) ?>
                        </td>
                        <td><span class="aa-level <?= aa_e($it['level']) ?>"><?= aa_e(aa_t($aaSet, $it['level'] === 'graduate' ? 'label_gr' : 'label_ug', 'en')) ?></span></td>
                        <td><?= (int)$it['sort_order'] ?></td>
                        <td>
                          <form method="post" class="aa-inline">
                            <?= aa_csrf_field() ?>
                            <input type="hidden" name="action" value="item_toggle">
                            <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                            <button type="submit" class="aa-badge <?= $on ? 'active' : 'inactive' ?>" title="Click to <?= $on ? 'hide' : 'show' ?>">● <?= $on ? 'Active' : 'Inactive' ?></button>
                          </form>
                        </td>
                        <td class="aa-muted"><?= aa_e(aa_date($it['updated_at'])) ?></td>
                        <td>
                          <div class="aa-iconbtns">
                            <button type="button" class="aa-icon edit" title="Edit" data-aa-open="aaItemModal" data-aa-title="Edit Program" data-aa-fill="<?= aa_attr_json($fill) ?>"><i class="fa-solid fa-pen"></i></button>
                            <button type="button" class="aa-icon del" title="Delete" data-aa-open="aaDelModal"
                                    data-aa-fill="<?= aa_attr_json(['id' => (int)$it['id'], '__text' => $it['title_en']]) ?>"><i class="fa-solid fa-trash"></i></button>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <tr class="aa-empty aa-no-match" style="display:none"><td colspan="8">No program matches the filter.</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- ===== Frontend preview ===== -->
            <div class="aa-card aa-lang-scope">
              <div class="aa-head">
                <div>
                  <h3><i class="fa-solid fa-eye"></i> Frontend Preview</h3>
                </div>
              </div>
              <?= aa_lang_tabs() ?>
              <?php foreach ($AA_LANG_LIST as $l => $lname): ?>
                <div class="<?= $aaSectionOn ? '' : 'aa-prev-off' ?>" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                  <h2 class="aa-prev-title"><?= aa_e(aa_t($aaSet, 'title', $l)) ?></h2>
                  <div class="aa-prev-grid">
                    <?php foreach ($aaItems as $it): if ($it['status'] !== 'Active') continue; ?>
                      <div class="aa-prev-item">
                        <div class="aa-prev-thumb" style="background-image:url('<?= aa_e(aa_img_src($it['image'])) ?>')">
                          <span><?= aa_e(aa_t($aaSet, $it['level'] === 'graduate' ? 'label_gr' : 'label_ug', $l)) ?></span>
                        </div>
                        <div class="aa-prev-meta">
                          <b><?= aa_e(aa_t($it, 'title', $l)) ?></b>
                          <em><?= aa_e(aa_t($aaSet, 'btn_text', $l)) ?></em>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <?php if (!$aaActiveCount): ?><div class="aa-muted">No active program.</div><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>

            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <?php if (!$aaDbError): ?>
  <!-- ===== Modal: Add / Edit program ===== -->
  <div class="aa-backdrop" id="aaItemModal" aria-hidden="true">
    <div class="aa-modal aa" role="dialog" aria-modal="true" aria-labelledby="aaItemTitle">
      <form method="post" enctype="multipart/form-data" class="aa-lang-scope">
        <?= aa_csrf_field() ?>
        <input type="hidden" name="action" value="item_save">
        <input type="hidden" name="id" value="">
        <div class="aa-modal-h">
          <div>
            <h3 id="aaItemTitle" data-aa-modal-title>Add Program</h3>
          </div>
          <button type="button" class="aa-x" data-aa-close aria-label="Close">&times;</button>
        </div>
        <div class="aa-modal-b">
          <?= aa_lang_tabs() ?>
          <label>Program title <span class="aa-req">*</span> <span class="aa-lang-name" data-aa-lang-name></span></label>
          <?= aa_lang_input('title', [], 255, 'B.Sc. in Computer Science & Engineering') ?>

          <div class="aa-grid-2" style="margin-top:14px">
            <div>
              <label>Level (badge) <span class="aa-req">*</span></label>
              <select class="aa-select" name="level">
                <?php foreach ($AA_LEVELS as $k => $v): ?><option value="<?= $k ?>"><?= aa_e($v) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Link (badge + View Details button)</label>
              <input type="text" class="aa-input" name="link_url" list="aaPages" maxlength="255" placeholder="department-cse.php">
              <datalist id="aaPages"><?php foreach ($AA_PAGES as $pg): ?><option value="<?= aa_e($pg) ?>"><?php endforeach; ?></datalist>
            </div>
            <div>
              <label>Order <span class="aa-req">*</span></label>
              <input type="number" class="aa-input" name="sort_order" min="1" value="1" required>
            </div>
            <div>
              <label>Status <span class="aa-req">*</span></label>
              <select class="aa-select" name="status">
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
              </select>
            </div>
          </div>

          <div class="aa-img-row">
            <div>
              <label>Card image (same for every language)</label>
              <label class="aa-file" for="aaImageFile">
                <i class="fa-regular fa-image"></i> Click to choose an image                
                <small>JPG, PNG, WEBP · Max 5 MB · Recommended size: 600 × 530 · Leave empty to keep the existing image when editing</small>
              </label>
              <input type="file" id="aaImageFile" name="image_file" accept="image/jpeg,image/png,image/webp" hidden>
            </div>
            <div>
              <label>Preview</label>
              <img class="aa-img-prev" id="aaImgPrev" alt="" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">
            </div>
          </div>
        </div>
        <div class="aa-modal-f">
          <button type="button" class="aa-btn aa-btn-light" data-aa-close>Cancel</button>
          <button type="submit" class="aa-btn aa-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Modal: Delete ===== -->
  <div class="aa-backdrop" id="aaDelModal" aria-hidden="true">
    <div class="aa-modal aa-modal-sm aa" role="dialog" aria-modal="true">
      <form method="post">
        <?= aa_csrf_field() ?>
        <input type="hidden" name="action" value="item_delete">
        <input type="hidden" name="id" value="">
        <div class="aa-modal-h">
          <h3>Delete Program</h3>
          <button type="button" class="aa-x" data-aa-close aria-label="Close">&times;</button>
        </div>        
        <div class="aa-modal-b">
            Are you sure? This program will be permanently removed from the website.
            <div style="margin-top:8px;font-weight:800" data-aa-text></div>
        </div>
        <div class="aa-modal-f">
          <button type="button" class="aa-btn aa-btn-light" data-aa-close>Cancel</button>
          <button type="submit" class="aa-btn aa-btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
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
  document.addEventListener("DOMContentLoaded", function () {
    const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

    toggleLinks.forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();

        const targetSelector = this.getAttribute("href");
        const targetMenu = document.querySelector(targetSelector);

        if (!targetMenu) return;

        const isOpen = targetMenu.classList.contains("show");

        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
          if (menu !== targetMenu) {
            menu.classList.remove("show");
          }
        });

        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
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
    /* Academic Areas admin: language tabs, modals, filters, image preview */
    (function () {
      "use strict";
      const $ = (sel, root) => (root || document).querySelector(sel);
      const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
      const LANG_NAMES = { en: "English", bn: "বাংলা", fr: "Français", es: "Español", ru: "Русский" };
      const BLANK = "data:image/gif;base64,R0lGODlhAQABAAAAACw=";

      function setLang(scope, lang) {
        if (!scope) return;
        $$(".aa-lang-tab", scope).forEach(t => { if (t.closest(".aa-lang-scope") === scope) t.classList.toggle("active", t.dataset.lang === lang); });
        $$("[data-lang-pane]", scope).forEach(p => { if (p.closest(".aa-lang-scope") === scope) p.hidden = p.dataset.langPane !== lang; });
        $$("[data-aa-lang-name]", scope).forEach(n => { n.textContent = "(" + (LANG_NAMES[lang] || lang) + ")"; });
      }
      document.addEventListener("click", function (e) {
        const tab = e.target.closest(".aa-lang-tab");
        if (tab) setLang(tab.closest(".aa-lang-scope"), tab.dataset.lang);
      });
      document.addEventListener("invalid", function (e) {
        const pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
        if (pane && pane.hidden) setLang(pane.closest(".aa-lang-scope"), pane.dataset.langPane);
      }, true);
      $$(".aa-lang-scope").forEach(s => setLang(s, "en"));

      /* ---------- Modals ---------- */
      const imgPrev = document.getElementById("aaImgPrev");
      const fileIn = document.getElementById("aaImageFile");
      function openModal(id, opener) {
        const m = document.getElementById(id);
        if (!m) return;
        let fill = {};
        try { fill = JSON.parse(opener.dataset.aaFill || "{}"); } catch (err) { fill = {}; }
        const form = $("form", m);
        form.reset();
        $$('input[type="hidden"]', form).forEach(h => { if (h.name !== "csrf") h.value = h.defaultValue; });
        Object.keys(fill).forEach(k => {
          if (k.indexOf("__") === 0) return;
          $$('[name="' + k + '"]', m).forEach(el => { el.value = fill[k] === null ? "" : fill[k]; });
        });
        const title = $("[data-aa-modal-title]", m);
        if (title && opener.dataset.aaTitle) title.textContent = opener.dataset.aaTitle;
        const text = $("[data-aa-text]", m);
        if (text) text.textContent = fill.__text || "";
        if (m.id === "aaItemModal" && imgPrev) {
          imgPrev.src = fill.__img || BLANK;
          imgPrev.dataset.current = fill.__img || BLANK;
        }
        $$(".aa-lang-scope", m).forEach(s => setLang(s, "en"));
        m.classList.add("show");
        m.setAttribute("aria-hidden", "false");
        document.body.classList.add("aa-modal-open");
        const first = $("input:not([type=hidden]):not([hidden]):not([type=file]), select", m);
        if (first) setTimeout(() => first.focus(), 60);
      }
      function closeModal(m) {
        if (!m) return;
        m.classList.remove("show");
        m.setAttribute("aria-hidden", "true");
        if (!$(".aa-backdrop.show")) document.body.classList.remove("aa-modal-open");
      }
      document.addEventListener("click", function (e) {
        const opener = e.target.closest("[data-aa-open]");
        if (opener) { e.preventDefault(); openModal(opener.dataset.aaOpen, opener); return; }
        const closer = e.target.closest("[data-aa-close]");
        if (closer) { closeModal(closer.closest(".aa-backdrop")); return; }
        if (e.target.classList && e.target.classList.contains("aa-backdrop")) closeModal(e.target);
      });
      document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") $$(".aa-backdrop.show").forEach(closeModal);
      });

      if (fileIn) fileIn.addEventListener("change", function () {
        const f = this.files && this.files[0];
        if (!f) { imgPrev.src = imgPrev.dataset.current || BLANK; return; }
        if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1 || f.size > 5 * 1024 * 1024) {
          alert("Please choose a JPG, PNG or WEBP image up to 5 MB.");
          this.value = "";
          return;
        }
        imgPrev.src = URL.createObjectURL(f);
      });

      /* ---------- Filters ---------- */
      const q = $("[data-aa-filter]"), lv = $("[data-aa-level]"), st = $("[data-aa-status]");
      function applyFilter() {
        const table = document.getElementById("aaTable");
        if (!table) return;
        const qs = q ? q.value.trim().toLowerCase() : "";
        let shown = 0;
        const rows = $$("tbody tr[data-search]", table);
        rows.forEach(r => {
          const ok = (!qs || r.dataset.search.indexOf(qs) !== -1) && (!lv || !lv.value || r.dataset.level === lv.value) && (!st || !st.value || r.dataset.status === st.value);
          r.style.display = ok ? "" : "none";
          if (ok) shown++;
        });
        const none = $("tr.aa-no-match", table);
        if (none) none.style.display = (rows.length && !shown) ? "" : "none";
      }
      [q, lv, st].forEach(el => { if (el) el.addEventListener(el === q ? "input" : "change", applyFilter); });
      const clr = $("[data-aa-clear]");
      if (clr) clr.addEventListener("click", () => { if (q) q.value = ""; if (lv) lv.value = ""; if (st) st.value = ""; applyFilter(); });
    })();
  </script>
</body>

</html>
