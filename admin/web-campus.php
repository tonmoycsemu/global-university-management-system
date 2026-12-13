<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection is not available. Check admin/config.php.");
}
mysqli_set_charset($conn, "utf8mb4");

/* Campus life page */
$CP_PAGE = 'web-campus.php';
$CP_UPLOAD_DIR = dirname(__DIR__) . '/uploads/campus-life/';
$CP_UPLOAD_WEB = 'uploads/campus-life/';
$CP_LANGS = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
$CP_PARTS = [
    'student_life' => ['Student life', 'section1_title_json', 'Student Life'],
    'arts_culture' => ['Arts and culture', 'section2_title_json', 'Arts & Culture'],
];
$CP_HERO_DEFAULT = 'assets/images/campus/video-bg.jpg';
$CP_CARD_DEFAULT = 'assets/images/campus/01.jpg';
$CP_JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

$CP_TEXTS = [
    'hero_title_json' => ['Heading', false, true],
    'hero_description_json' => ['Paragraph', true, true],
    'stat1_label_json' => ['Label', false, false],
    'stat2_label_json' => ['Label', false, false],
    'stat3_label_json' => ['Label', false, false],
    'section1_title_json' => ['Heading', false, true],
    'section2_title_json' => ['Heading', false, true],
];

/* ---------- Helpers ---------- */
function cp_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function cp_csrf()
{
    if (empty($_SESSION['campus_csrf'])) {
        $_SESSION['campus_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['campus_csrf'];
}

function cp_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . cp_e(cp_csrf()) . '">';
}

function cp_flash($type, $text)
{
    $_SESSION['cp_flash'] = ['type' => $type, 'text' => $text];
}

function cp_back($query = '', $anchor = '')
{
    global $CP_PAGE;
    header('Location: ' . $CP_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function cp_json($json)
{
    $data = json_decode((string)$json, true);
    return is_array($data) ? $data : [];
}

function cp_len($v)
{
    return function_exists('mb_strlen') ? mb_strlen((string)$v, 'UTF-8') : strlen((string)$v);
}

function cp_cut($text, $max)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if (!function_exists('mb_strlen')) {
        return strlen($text) > $max ? substr($text, 0, $max) . '...' : $text;
    }
    return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…' : $text;
}

function cp_src($path)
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

function cp_rows($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($stmt)) {
        return [];
    }
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function cp_exec($conn, $sql, $types = '', array $params = [])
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

/* The five languages of one text from the form. */
function cp_post_lang($name, $multiline)
{
    global $CP_LANGS;
    $out = [];
    foreach (array_keys($CP_LANGS) as $l) {
        $v = str_replace("\r\n", "\n", trim((string)($_POST[$name][$l] ?? '')));
        $out[$l] = $multiline ? $v : preg_replace('/\s+/u', ' ', $v);
    }
    return $out;
}

function cp_missing_lang(array $values)
{
    global $CP_LANGS;
    foreach ($CP_LANGS as $l => $name) {
        if (($values[$l] ?? '') === '') {
            return $name;
        }
    }
    return '';
}

function cp_fail_keep($form, $text, $query, $anchor)
{
    $keep = [];
    foreach ($_POST as $k => $v) {
        if ($k !== 'csrf' && (is_string($v) || is_array($v))) {
            $keep[$k] = $v;
        }
    }
    $_SESSION['cp_old'] = ['form' => $form, 'values' => $keep];
    cp_flash('danger', $text);
    cp_back($query, $anchor);
}

function cp_clean_svg($raw)
{
    if ($raw === '' || stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) {
        return '';
    }
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') {
        return '';
    }
    $xpath = new DOMXPath($dom);
    foreach (iterator_to_array($xpath->query('//*[local-name()="script" or local-name()="foreignObject"]')) as $node) {
        $node->parentNode->removeChild($node);
    }
    foreach ($xpath->query('//*') as $el) {
        if (!$el->hasAttributes()) {
            continue;
        }
        $remove = [];
        foreach ($el->attributes as $attr) {
            $n = strtolower($attr->name);
            $v = trim($attr->value);
            if (strpos($n, 'on') === 0 || $n === 'style') {
                $remove[] = $attr->name;
            }
            elseif (in_array($n, ['href', 'xlink:href'], true) && $v !== '' && $v[0] !== '#') $remove[] = $attr->name;
        }
        foreach ($remove as $n) {
            $el->removeAttribute($n);
        }
    }
    return (string)$dom->saveXML();
}


function cp_upload($input, &$error)
{
    global $CP_UPLOAD_DIR, $CP_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $f = $_FILES[$input];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The picture is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
        return '';
    }
    if ($f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 2 * 1024 * 1024) {
        $error = 'The picture is larger than 2 MB.';
        return '';
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        $error = 'The upload did not finish.';
        return '';
    }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $content = null;
    if (isset($types[$mime])) {
        $ext = $types[$mime];
    } elseif ($mime === 'image/svg+xml' || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) === 'svg') {
        $content = cp_clean_svg((string)file_get_contents($f['tmp_name']));
        if ($content === '') {
            $error = 'The SVG could not be read or is not safe.';
            return '';
        }
        $ext = 'svg';
    } else {
        $error = 'Use an SVG, PNG, JPG or WEBP picture.';
        return '';
    }

    if (!is_dir($CP_UPLOAD_DIR)) {
        @mkdir($CP_UPLOAD_DIR, 0755, true);
    }
    if (!is_dir($CP_UPLOAD_DIR) || !is_writable($CP_UPLOAD_DIR)) {
        $error = 'The folder ' . $CP_UPLOAD_WEB . ' cannot be written to.';
        return '';
    }
    $name = 'campus_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $ok = $content !== null ? file_put_contents($CP_UPLOAD_DIR . $name, $content, LOCK_EX) !== false : move_uploaded_file($f['tmp_name'], $CP_UPLOAD_DIR . $name);
    if (!$ok) {
        $error = 'The picture could not be saved on the server.';
        return '';
    }
    return $CP_UPLOAD_WEB . $name;
}

function cp_delete_upload($conn, $path)
{
    global $CP_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $CP_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) {
        return;
    }
    if (cp_rows($conn, "SELECT id FROM campus_page_settings WHERE hero_image = ? LIMIT 1", 's', [$path])
        || cp_rows($conn, "SELECT id FROM campus_life_items WHERE image_path = ? LIMIT 1", 's', [$path])) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) {
        @unlink($disk);
    }
}

/* ---------- Database check ---------- */
$cpHasSettings = (bool)@mysqli_query($conn, "SELECT id, hero_title_json, section2_title_json FROM campus_page_settings LIMIT 1");
$cpHasItems = (bool)@mysqli_query($conn, "SELECT id, section_key, sort_order, image_path, title_json, description_json, is_active FROM campus_life_items LIMIT 1");

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        cp_flash('danger', 'The picture is larger than the server allows (' . ini_get('post_max_size') . '). Choose a smaller picture.');
        cp_back();
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(cp_csrf(), $_POST['csrf'])) {
        cp_flash('danger', 'Your session expired. Please try again.');
        cp_back();
    }
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {
        case 'settings':
            if (!$cpHasSettings) {
                cp_flash('danger', 'The table campus_page_settings was not found in the database.');
                cp_back();
            }
            $old = cp_rows($conn, "SELECT hero_image FROM campus_page_settings WHERE id = 1")[0] ?? null;
            $data = [];
            foreach ($CP_TEXTS as $col => $info) {
                $v = cp_post_lang($col, $info[1]);
                if ($info[2] && ($missing = cp_missing_lang($v)) !== '') {
                    $where = $col === 'hero_title_json' ? 'the page heading' : ($col === 'hero_description_json' ? 'the page paragraph' : 'the ' . strtolower($col === 'section1_title_json' ? 'Student life' : 'Arts and culture') . ' heading');
                    cp_fail_keep('settings', 'Write ' . $where . ' in ' . $missing . '. Every language is needed.', '', 'cp-top');
                }
                $data[$col] = json_encode($v, $CP_JSON_FLAGS);
            }
            foreach ([1, 2, 3] as $n) {
                $v = preg_replace('/\s+/u', ' ', trim((string)($_POST['stat' . $n . '_value'] ?? '')));
                if (cp_len($v) > 100) {
                    cp_fail_keep('settings', 'Each number can be at most 100 characters.', '', 'cp-stats');
                }
                $data['stat' . $n . '_value'] = $v;
            }
            $hero = cp_upload('hero_image', $err);
            if ($err !== '') {
                cp_fail_keep('settings', 'Hero picture: ' . $err . ' Your text is kept; choose the picture again.', '', 'cp-hero');
            }
            $data['hero_image'] = $hero !== '' ? $hero : (string)($old['hero_image'] ?? '');

            $cols = array_keys($data);
            $ok = cp_exec($conn, "INSERT INTO campus_page_settings (id, `" . implode('`, `', $cols) . "`) VALUES (1, " . implode(', ', array_fill(0, count($cols), '?')) . ")
                    ON DUPLICATE KEY UPDATE " . implode(', ', array_map(function ($c) { return "`$c` = VALUES(`$c`)"; }, $cols)),
                str_repeat('s', count($cols)), array_values($data));
            if (!$ok) {
                if ($hero !== '') {
                    cp_delete_upload($conn, $hero);
                }
                cp_fail_keep('settings', 'The page could not be saved. Try again.', '', 'cp-top');
            }
            if ($old && $hero !== '' && (string)$old['hero_image'] !== $hero) {
                cp_delete_upload($conn, $old['hero_image']);
            }
            cp_flash('success', 'Campus life page saved.');
            cp_back('', 'cp-top');

        /* ----- one card: add / edit ----- */
        case 'save_item':
            if (!$cpHasItems) {
                cp_flash('danger', 'The table campus_life_items was not found in the database.');
                cp_back();
            }
            $id = (int)($_POST['item_id'] ?? 0);
            $section = (string)($_POST['section_key'] ?? '');
            $query = $id > 0 ? 'edit=' . $id : 'new=' . (isset($CP_PARTS[$section]) ? $section : 'student_life');
            if (!isset($CP_PARTS[$section])) {
                cp_fail_keep('item', 'Choose the part of the page for this card.', $query, 'cp-item-form');
            }
            $old = null;
            if ($id > 0) {
                $old = cp_rows($conn, "SELECT image_path FROM campus_life_items WHERE id = ?", 'i', [$id])[0] ?? null;
                if (!$old) {
                    cp_flash('danger', 'This card was deleted in the meantime.');
                    cp_back('', 'cp-part-' . $section);
                }
            }
            $title = cp_post_lang('item_title', false);
            $desc = cp_post_lang('item_description', true);
            if (($missing = cp_missing_lang($title)) !== '') {
                cp_fail_keep('item', 'Write the card title in ' . $missing . '. Every language is needed.', $query, 'cp-item-form');
            }
            if (($missing = cp_missing_lang($desc)) !== '') {
                cp_fail_keep('item', 'Write the card text in ' . $missing . '. Every language is needed.', $query, 'cp-item-form');
            }
            $sortRaw = trim((string)($_POST['sort_order'] ?? ''));
            if ($sortRaw === '' || !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
                $r = cp_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM campus_life_items WHERE section_key = ?", 's', [$section]);
                $sort = (int)($r[0]['n'] ?? 1);
            } else {
                $sort = (int)$sortRaw;
            }
            $active = isset($_POST['is_active']) ? 1 : 0;
            $new = cp_upload('item_image', $err);
            if ($err !== '') {
                cp_fail_keep('item', 'Picture: ' . $err . ' Your text is kept; choose the picture again.', $query, 'cp-item-form');
            }
            $image = $new !== '' ? $new : (string)($old['image_path'] ?? '');
            $tj = json_encode($title, $CP_JSON_FLAGS);
            $dj = json_encode($desc, $CP_JSON_FLAGS);
            if ($id > 0) {
                $ok = cp_exec($conn, "UPDATE campus_life_items SET section_key = ?, sort_order = ?, image_path = ?, title_json = ?, description_json = ?, is_active = ? WHERE id = ?",
                    'sisssii', [$section, $sort, $image, $tj, $dj, $active, $id]);
                $newId = $id;
            } else {
                $ok = cp_exec($conn, "INSERT INTO campus_life_items (section_key, sort_order, image_path, title_json, description_json, is_active) VALUES (?, ?, ?, ?, ?, ?)",
                    'sisssi', [$section, $sort, $image, $tj, $dj, $active]);
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                if ($new !== '') {
                    cp_delete_upload($conn, $new);
                }
                cp_fail_keep('item', 'The card could not be saved. Try again.', $query, 'cp-item-form');
            }
            if ($old && $new !== '' && (string)$old['image_path'] !== $new) {
                cp_delete_upload($conn, $old['image_path']);
            }
            cp_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $title['en'] . ($active ? '' : ' (hidden on the website)'));
            cp_back('', 'card-' . $newId);

        case 'item_row':
            [$what, $id] = array_pad(explode(':', (string)($_POST['row'] ?? ''), 2), 2, '0');
            $id = (int)$id;
            $row = cp_rows($conn, "SELECT section_key, title_json, is_active FROM campus_life_items WHERE id = ?", 'i', [$id])[0] ?? null;
            if (!$row) {
                cp_flash('danger', 'This card was deleted in the meantime.');
                cp_back();
            }
            $name = cp_json($row['title_json'])['en'] ?? 'Card';
            if ($what === 'toggle') {
                $ok = cp_exec($conn, "UPDATE campus_life_items SET is_active = 1 - is_active WHERE id = ?", 'i', [$id]);
                cp_flash($ok ? 'success' : 'danger', $ok ? $name . ((int)$row['is_active'] === 1 ? ' is now hidden on the website.' : ' is now shown on the website.') : 'The card could not be changed. Try again.');
            } elseif ($what === 'up' || $what === 'down') {
                $ids = array_map('intval', array_column(cp_rows($conn, "SELECT id FROM campus_life_items WHERE section_key = ? ORDER BY sort_order, id", 's', [$row['section_key']]), 'id'));
                $pos = array_search($id, $ids, true);
                $to = $what === 'up' ? $pos - 1 : $pos + 1;
                if ($pos !== false && $to >= 0 && $to < count($ids)) {
                    [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                    foreach ($ids as $i => $rid) {
                        cp_exec($conn, "UPDATE campus_life_items SET sort_order = ? WHERE id = ?", 'ii', [$i + 1, $rid]);
                    }
                }
            }
            cp_back('', 'card-' . $id);

        /* ----- one card: delete ----- */
        case 'delete':
            $id = (int)($_POST['item_id'] ?? 0);
            $row = cp_rows($conn, "SELECT section_key, title_json, image_path FROM campus_life_items WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && cp_exec($conn, "DELETE FROM campus_life_items WHERE id = ?", 'i', [$id]);
            if ($ok) {
                cp_delete_upload($conn, $row['image_path']);
            }
            cp_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . (cp_json($row['title_json'])['en'] ?? 'card') : 'The card could not be deleted. It may already be gone.');
            cp_back('', $row ? 'cp-part-' . $row['section_key'] : '');

        default:
            cp_flash('danger', 'Unknown action.');
            cp_back();
    }
}

/* ---------- Load ---------- */
$cpFlash = $_SESSION['cp_flash'] ?? null;
unset($_SESSION['cp_flash']);
$cpOld = $_SESSION['cp_old'] ?? null;
unset($_SESSION['cp_old']);

$cpSettings = $cpHasSettings ? (cp_rows($conn, "SELECT * FROM campus_page_settings WHERE id = 1")[0] ?? []) : [];
$cpText = [];
foreach ($CP_TEXTS as $col => $info) {
    $data = cp_json($cpSettings[$col] ?? '');
    foreach (array_keys($CP_LANGS) as $l) {
        $cpText[$col][$l] = (string)($data[$l] ?? '');
    }
}
$cpStats = [];
foreach ([1, 2, 3] as $n) {
    $cpStats[$n] = (string)($cpSettings['stat' . $n . '_value'] ?? '');
}
if ($cpOld && $cpOld['form'] === 'settings') {
    $v = $cpOld['values'];
    foreach ($CP_TEXTS as $col => $info) {
        foreach (array_keys($CP_LANGS) as $l) {
            $cpText[$col][$l] = (string)($v[$col][$l] ?? '');
        }
    }
    foreach ([1, 2, 3] as $n) {
        $cpStats[$n] = (string)($v['stat' . $n . '_value'] ?? '');
    }
}

$cpItems = array_fill_keys(array_keys($CP_PARTS), []);
if ($cpHasItems) {
    $res = mysqli_query($conn, "SELECT * FROM campus_life_items ORDER BY section_key, sort_order, id");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        if (isset($cpItems[$row['section_key']])) {
            $cpItems[$row['section_key']][] = $row;
        }
    }
}

/* Card editor */
$cpEdit = null;
if (isset($_GET['edit'])) {
    foreach ($cpItems as $rows) {
        foreach ($rows as $r) {
            if ((int)$r['id'] === (int)$_GET['edit']) {
                $cpEdit = $r;
            }
        }
    }
    if (!$cpEdit) {
        $cpFlash = ['type' => 'danger', 'text' => 'This card was not found. It may have been deleted.'];
    }
}
$cpNewPart = isset($_GET['new'], $CP_PARTS[$_GET['new']]) ? (string)$_GET['new'] : '';
$cpCard = null;
if ($cpEdit || $cpNewPart !== '') {
    $part = $cpEdit ? (string)$cpEdit['section_key'] : $cpNewPart;
    $max = 0;
    foreach ($cpItems[$part] as $r) {
        $max = max($max, (int)$r['sort_order']);
    }
    $cpCard = [
        'id' => $cpEdit ? (int)$cpEdit['id'] : 0,
        'section_key' => $part,
        'title' => cp_json($cpEdit['title_json'] ?? ''),
        'description' => cp_json($cpEdit['description_json'] ?? ''),
        'image' => $cpEdit ? trim((string)$cpEdit['image_path']) : '',
        'sort_order' => $cpEdit ? (string)(int)$cpEdit['sort_order'] : (string)($max + 1),
        'is_active' => $cpEdit ? (int)$cpEdit['is_active'] : 1,
    ];
    foreach (array_keys($CP_LANGS) as $l) {
        $cpCard['title'][$l] = (string)($cpCard['title'][$l] ?? '');
        $cpCard['description'][$l] = (string)($cpCard['description'][$l] ?? '');
    }
    if ($cpOld && $cpOld['form'] === 'item' && (int)($cpOld['values']['item_id'] ?? 0) === $cpCard['id']) {
        $v = $cpOld['values'];
        foreach (array_keys($CP_LANGS) as $l) {
            $cpCard['title'][$l] = (string)($v['item_title'][$l] ?? '');
            $cpCard['description'][$l] = (string)($v['item_description'][$l] ?? '');
        }
        if (isset($CP_PARTS[$v['section_key'] ?? ''])) {
            $cpCard['section_key'] = $v['section_key'];
        }
        $cpCard['sort_order'] = (string)($v['sort_order'] ?? '');
        $cpCard['is_active'] = isset($v['is_active']) ? 1 : 0;
    }
}
$cpNextOrder = [];
foreach ($cpItems as $part => $rows) {
    $max = 0;
    foreach ($rows as $r) {
        $max = max($max, (int)$r['sort_order']);
    }
    $cpNextOrder[$part] = $max + 1;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Campus Life Page</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        .main-panel .content-wrapper {
            padding-left: 14px !important;
            padding-right: 14px !important;
        }
        .cp {
            --ink: #1c2230;
            --slate: #5d6677;
            --rule: #dde2ea;
            --board: #eef1f5;
            --paper: #fff;
            --maroon: #890c25;
            --maroon-ink: #6c0a1d;
            --blush: #fbf0f2;
            --ok: #1f7a4d;
            --warn: #b45309;
            --danger: #b42318;
            --serif: Georgia, "Times New Roman", Times, serif;
            max-width: 1280px;
            margin: 0 auto;
            color: var(--ink);
            font-size: 14.5px;
            scroll-margin-top: 80px;
        }
        .cp *,
        .cp *::before,
        .cp *::after {
            box-sizing: border-box;
        }
        .cp :focus-visible {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }
        .cp [hidden] {
            display: none !important;
        }

        /* page header */
        .cp-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            flex-wrap: wrap;
            padding: 6px 2px 20px;
            border-bottom: 1px solid var(--rule);
            margin-bottom: 18px;
        }
        .cp-head-r {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .cp-jump {
            display: flex;
            gap: 4px;
            flex-wrap: wrap;
            padding: 3px;
            background: var(--board);
            border-radius: 10px;
        }
        .cp-jump a {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 12px;
            border-radius: 8px;
            color: var(--slate);
            font-weight: 700;
            font-size: 13.5px;
            text-decoration: none;
        }
        .cp-jump a:hover {
            background: #fff;
            color: var(--ink);
            text-decoration: none;
        }
        .cp-jump span {
            font-size: 12px;
            background: #fff;
            border: 1px solid var(--rule);
            border-radius: 999px;
            padding: 0 7px;
            line-height: 18px;
            color: var(--slate);
        }
        .cp-head h1 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 34px;
            line-height: 1.15;
            margin: 0 0 8px;
            letter-spacing: -0.01em;
        }
        .cp-head p {
            margin: 0;
            color: var(--slate);
            max-width: 70ch;
            line-height: 1.55;
        }

        /* buttons */
        .cp-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            height: 42px;
            padding: 0 18px;
            border-radius: 8px;
            border: 1px solid transparent;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            white-space: nowrap;
            background: none;
            transition:
                background-color 0.15s ease,
                border-color 0.15s ease,
                color 0.15s ease;
        }
        .cp-btn:hover {
            text-decoration: none;
        }
        .cp-btn.primary {
            background: var(--maroon);
            color: #fff;
        }
        .cp-btn.primary:hover {
            background: var(--maroon-ink);
            color: #fff;
        }
        .cp-btn.ghost {
            background: var(--paper);
            color: var(--ink);
            border-color: var(--rule);
        }
        .cp-btn.ghost:hover {
            border-color: #b9c1cd;
            color: var(--ink);
        }
        .cp-btn.quiet {
            color: var(--slate);
            padding: 0 12px;
        }
        .cp-btn.quiet:hover {
            color: var(--ink);
            background: var(--board);
        }
        .cp-btn.danger {
            background: var(--danger);
            color: #fff;
        }
        .cp-btn.danger:hover {
            background: #912018;
        }
        .cp-btn.small {
            height: 36px;
            padding: 0 12px;
            font-size: 13.5px;
        }
        .cp-icon {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            border: 1px solid var(--rule);
            background: var(--paper);
            color: var(--slate);
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
        }
        .cp-icon:hover {
            color: var(--ink);
            border-color: #b9c1cd;
            text-decoration: none;
        }
        .cp-icon:disabled {
            opacity: 0.35;
            cursor: default;
        }
        .cp-icon.off {
            color: var(--warn);
            border-color: #f0d9b5;
            background: #fdf8ef;
        }
        .cp-icon.del:hover {
            color: var(--danger);
            border-color: #f1b6b0;
        }

        /* messages */
        .cp-flash {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            border-radius: 8px;
            padding: 12px 14px;
            margin: 0 0 18px;
            font-weight: 600;
            border: 1px solid;
        }
        .cp-flash.ok {
            background: #f0f8f3;
            border-color: #b7dfc6;
            color: #17573a;
        }
        .cp-flash.err {
            background: #fdf3f2;
            border-color: #f3c3bd;
            color: #912018;
        }
        .cp-flash button {
            margin-left: auto;
            border: 0;
            background: transparent;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            color: inherit;
        }

        /* toolbar */
        .cp-toolbar {
            position: sticky;
            top: 70px;
            z-index: 20;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            background: #fff;
            border: 1px solid var(--rule);
            border-radius: 12px;
            padding: 8px 10px;
            margin: 0 0 22px;
            box-shadow: 0 6px 18px rgba(28, 34, 48, 0.06);
        }
        .cp-toolbar-r {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .cp-toolbar-note {
            color: var(--slate);
            font-size: 12.5px;
        }
        .cp-lang {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 2px;
            padding: 3px;
            background: var(--board);
            border-radius: 10px;
        }
        .cp-seg {
            border: 0;
            background: transparent;
            border-radius: 8px;
            padding: 7px 12px;
            font-weight: 700;
            color: var(--slate);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 13.5px;
        }
        .cp-seg:hover {
            color: var(--ink);
        }
        .cp-seg.active {
            background: #fff;
            color: var(--ink);
            box-shadow: 0 1px 2px rgba(28, 34, 48, 0.12);
        }
        .cp-seg .dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            border: 1.5px solid #b6bdc9;
            display: inline-block;
        }
        .cp-seg .dot.ok {
            background: var(--ok);
            border-color: var(--ok);
        }
        .cp-seg .dot.miss {
            border-color: var(--warn);
        }

        .cp-part {
            margin: 0 0 30px;
            scroll-margin-top: 140px;
        }
        .cp-card {
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            padding: 20px 22px;
        }
        .cp-split {
            display: grid;
            grid-template-columns: 260px minmax(0, 1fr);
            gap: 24px;
            align-items: start;
        }
        .cp-trio {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
        }
        .cp-trio h3,
        .cp-cards-h h3,
        .cp-item-form-h h3 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 18px;
            margin: 0 0 12px;
        }
        .cp-part-h {
            margin: 0 0 12px;
        }
        .cp-part-h h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 24px;
            line-height: 1.25;
            margin: 0 0 3px;
        }
        .cp-part-h p {
            margin: 0;
            color: var(--slate);
            font-size: 13.5px;
            max-width: 72ch;
        }

        /* fields */
        .cp-field {
            margin: 0 0 16px;
        }
        .cp-field:last-child {
            margin-bottom: 0;
        }
        .cp .cp-label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 700;
            font-size: 13px;
            margin: 0 0 6px;
            color: var(--ink);
        }
        .cp .req {
            color: var(--danger);
        }
        .cp-lang-tag {
            font-size: 11px;
            font-weight: 700;
            color: var(--maroon);
            background: var(--blush);
            border-radius: 999px;
            padding: 1px 8px;
        }
        .cp-input {
            width: 100%;
            height: 42px;
            border: 1px solid #cdd3dc;
            border-radius: 8px;
            background: #fff;
            color: var(--ink);
            font-size: 14.5px;
            padding: 0 12px;
        }
        .cp-textarea {
            height: auto;
            min-height: 130px;
            padding: 10px 12px;
            line-height: 1.65;
            resize: vertical;
        }
        .cp-input:focus {
            outline: none;
            border-color: var(--maroon);
            box-shadow: 0 0 0 3px rgba(137, 12, 37, 0.1);
        }
        .cp-input::placeholder {
            color: #a7afbb;
        }
        .cp-number {
            font-family: var(--serif);
            font-size: 20px;
            color: var(--maroon);
        }
        .cp-help {
            margin: 6px 0 0;
            color: var(--slate);
            font-size: 12.5px;
            line-height: 1.5;
        }
        .cp-help a {
            color: var(--maroon);
            font-weight: 700;
        }
        .cp-grid-3 {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 110px minmax(0, 1fr);
            gap: 14px;
        }

        /* picture slots */
        .cp-file {
            margin: 0 0 16px;
        }
        .cp-file-thumb {
            width: 100%;
            aspect-ratio: 4 / 3;
            border-radius: 10px;
            overflow: hidden;
            background: var(--board);
            border: 1px solid var(--rule);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #98a1b0;
            font-size: 26px;
        }
        .cp-file-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .cp-file.is-new .cp-file-thumb {
            border-color: #9cc9b3;
            box-shadow: 0 0 0 2px rgba(31, 122, 77, 0.15);
        }
        .cp-file-body {
            margin-top: 10px;
        }
        .cp-file-name {
            display: block;
            color: var(--slate);
            font-size: 12.5px;
            overflow-wrap: anywhere;
        }
        .cp-file.is-new .cp-file-name {
            color: var(--ok);
            font-weight: 600;
        }
        .cp-file-error {
            margin: 6px 0 0;
            color: var(--danger);
            font-size: 12.5px;
            font-weight: 600;
        }
        .cp-file-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .cp-file-pick {
            position: relative;
        }
        .cp-file-pick input[type="file"] {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            font-size: 0;
        }
        .cp-file-pick:focus-within {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }
        .cp-file.is-icon {
            display: grid;
            grid-template-columns: 64px minmax(0, 1fr);
            gap: 12px;
            align-items: start;
        }
        .cp-file.is-icon .cp-file-thumb {
            width: 64px;
            height: 64px;
            aspect-ratio: auto;
            padding: 10px;
            background-color: #fff;
            background-image:
                linear-gradient(
                    45deg,
                    #f1f3f6 25%,
                    transparent 25%,
                    transparent 75%,
                    #f1f3f6 75%
                ),
                linear-gradient(
                    45deg,
                    #f1f3f6 25%,
                    transparent 25%,
                    transparent 75%,
                    #f1f3f6 75%
                );
            background-size: 12px 12px;
            background-position:
                0 0,
                6px 6px;
        }
        .cp-file.is-icon .cp-file-thumb img {
            object-fit: contain;
        }
        .cp-file.is-icon .cp-file-body {
            margin-top: 0;
        }

        /* switch */
        .cp .cp-switch {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin: 0;
            cursor: pointer;
            font-weight: 700;
            font-size: 13.5px;
            min-height: 42px;
        }
        .cp-switch input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
        }
        .cp-switch .track {
            width: 42px;
            height: 24px;
            border-radius: 999px;
            background: #c5ccd6;
            position: relative;
            transition: background-color 0.15s ease;
            flex: none;
        }
        .cp-switch .track::after {
            content: "";
            position: absolute;
            top: 3px;
            left: 3px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
            transition: transform 0.15s ease;
        }
        .cp-switch input:checked + .track {
            background: var(--ok);
        }
        .cp-switch input:checked + .track::after {
            transform: translateX(18px);
        }
        .cp-switch input:focus-visible + .track {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }
        .cp-switch input:checked ~ span:last-child {
            color: var(--ok);
        }
        .cp-switch input:not(:checked) ~ span:last-child {
            color: var(--warn);
        }

        /* mission and values cards */
        .cp-cards-h {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin: 18px 0 10px;
        }
        .cp-cards-h h3 {
            margin: 0;
        }
        .cp-none {
            margin: 0;
            padding: 16px 18px;
            border: 1px dashed #cdd3dc;
            border-radius: 10px;
            color: var(--slate);
            font-size: 13.5px;
            background: #fbfcfd;
        }
        .cp-cards {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 14px;
        }
        .cp-mcard {
            display: flex;
            flex-direction: column;
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            overflow: hidden;
            scroll-margin-top: 140px;
        }
        .cp-mcard:target,
        .cp-mcard.is-open {
            border-color: var(--maroon);
            box-shadow: 0 0 0 2px rgba(137, 12, 37, 0.12);
        }
        .cp-mcard-img {
            position: relative;
            aspect-ratio: 16 / 10;
            background: var(--board);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #98a1b0;
            font-size: 24px;
            overflow: hidden;
        }
        .cp-mcard-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .cp-mcard.is-off .cp-mcard-img img {
            filter: grayscale(1);
            opacity: 0.55;
        }
        .cp-off-tag {
            position: absolute;
            right: 8px;
            top: 8px;
            padding: 3px 9px;
            border-radius: 999px;
            background: #fdf8ef;
            color: var(--warn);
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #f0d9b5;
        }
        .cp-mcard-b {
            padding: 12px 14px 6px;
            flex: 1;
        }
        .cp-mcard-title {
            font-family: var(--serif);
            font-size: 17px;
            line-height: 1.3;
            color: var(--ink);
            text-decoration: none;
        }
        .cp-mcard-title:hover {
            color: var(--maroon);
            text-decoration: underline;
        }
        .cp-mcard-b p {
            margin: 6px 0 8px;
            color: var(--slate);
            font-size: 13px;
            line-height: 1.5;
        }
        .cp-langs {
            font-size: 12px;
            font-weight: 700;
            color: var(--warn);
        }
        .cp-langs.ok {
            color: var(--ok);
        }
        .cp-mcard-f {
            display: flex;
            gap: 5px;
            align-items: center;
            padding: 8px 12px 12px;
        }
        .cp-move {
            display: inline-flex;
            gap: 4px;
            padding-right: 5px;
            margin-right: auto;
            border-right: 1px solid var(--rule);
        }
        .cp-item-form {
            margin-top: 16px;
            border-color: var(--maroon);
            scroll-margin-top: 140px;
        }
        .cp-item-form-h {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin: 0 0 14px;
        }
        .cp-item-form-h h3 {
            margin: 0;
        }
        .cp-item-form-f {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid var(--rule);
        }
        .cp-item-form-f .cp-help {
            margin: 0;
        }

        .cp-savebar {
            display: flex;
            justify-content: flex-end;
            padding: 6px 0 10px;
        }

        /* delete dialog */
        .cp-dialog {
            border: 0;
            border-radius: 12px;
            padding: 24px;
            width: min(460px, calc(100% - 32px));
            box-shadow: 0 24px 60px rgba(18, 22, 32, 0.25);
            color: var(--ink);
        }
        .cp-dialog::backdrop {
            background: rgba(18, 22, 32, 0.42);
        }
        .cp-dialog h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 22px;
            margin: 0 0 8px;
        }
        .cp-dialog p {
            color: var(--slate);
            margin: 0 0 6px;
            line-height: 1.55;
        }
        .cp-dialog .what {
            font-family: var(--serif);
            font-size: 17px;
            color: var(--ink);
            margin: 10px 0 14px;
        }
        .cp-dialog-f {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 20px;
        }

        @media (max-width: 900px) {
            .cp-split {
                grid-template-columns: 1fr;
            }
            .cp-split > .cp-file {
                max-width: 360px;
            }
            .cp-trio {
                grid-template-columns: 1fr;
            }
            .cp-grid-3 {
                grid-template-columns: 1fr 1fr;
            }
            .cp-toolbar {
                position: static;
            }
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
<?php
    /* One translated text: a label and one box per language (only the chosen language is visible). */
    $cpField = function ($name, $label, $kind, array $values, $form = '', $required = false, $help = '') use ($CP_LANGS) {
            $html = '<div class="cp-field" data-cp-text>';
            $html .= '<label class="cp-label" for="' . cp_e('f-' . $name . '-en') . '" data-cp-for="' . cp_e('f-' . $name) . '">' . cp_e($label)
                    . ($required ? ' <span class="req" title="Needed in every language">*</span>' : '') . ' <span class="cp-lang-tag" data-cp-lang-tag>English</span></label>';
            foreach ($CP_LANGS as $l => $lname) {
                    $id = 'f-' . $name . '-' . $l;
                    $attr = ' id="' . cp_e($id) . '" name="' . cp_e($name . '[' . $l . ']') . '" data-cp-pane="' . $l . '" data-cp-key="' . cp_e($name) . '"'
                            . ($l === 'en' ? '' : ' hidden') . ($form !== '' ? ' form="' . cp_e($form) . '"' : '')
                            . ($l !== 'en' && $values['en'] !== '' ? ' placeholder="' . cp_e(cp_cut($values['en'], 160)) . '"' : '')
                            . ($required ? ' data-cp-required' : '');
                    $html .= $kind === 'textarea'
                            ? '<textarea class="cp-input cp-textarea" rows="5"' . $attr . '>' . cp_e($values[$l]) . '</textarea>'
                            : '<input type="text" class="cp-input" maxlength="1000"' . $attr . ' value="' . cp_e($values[$l]) . '">';
            }
            if ($help !== '') $html .= '<p class="cp-help">' . cp_e($help) . '</p>';
            return $html . '</div>';
    };

    /* One picture or icon slot. */
    $cpFile = function ($input, $label, $help, $current, $fallback, $icon, $form = '') {
            $src = cp_src($current !== '' ? $current : $fallback);
            $nameText = $current !== '' ? basename($current) : 'Nothing uploaded, the template picture is shown';
            $accept = 'image/svg+xml,.svg,image/png,image/jpeg,image/webp';
            $f = $form !== '' ? ' form="' . cp_e($form) . '"' : '';
            return '<div class="cp-file' . ($icon ? ' is-icon' : '') . ' has-file" data-cp-file data-max-mb="2" data-icon="1"'
                    . ' data-current="' . cp_e($src) . '" data-current-name="' . cp_e($nameText) . '">'
                    . '<div class="cp-file-thumb" data-cp-thumb aria-hidden="true"><img src="' . cp_e($src) . '" alt=""></div>'
                    . '<div class="cp-file-body"><label class="cp-label" for="' . cp_e('f-' . $input) . '">' . cp_e($label) . '</label>'
                    . '<span class="cp-file-name" data-cp-filename>' . cp_e($nameText) . '</span>'
                    . ($help !== '' ? '<p class="cp-help">' . cp_e($help) . '</p>' : '')
                    . '<p class="cp-file-error" data-cp-error role="alert" hidden></p>'
                    . '<div class="cp-file-actions"><span class="cp-btn ghost small cp-file-pick"><input type="file" id="' . cp_e('f-' . $input) . '" name="' . cp_e($input) . '" accept="' . $accept . '" data-cp-input' . $f . '>'
                    . '<i class="fa-solid fa-arrow-up-from-bracket"></i> <span>' . ($icon ? 'Replace icon' : 'Replace picture') . '</span></span>'
                    . '<button type="button" class="cp-btn quiet small" data-cp-undo hidden>Cancel</button></div></div></div>';
    };
?>
                    <div class="cp" id="cp-top">

                        <header class="cp-head">
                            <div>
                                <h1>Campus life page</h1>
                                <p>The banner, three numbers and the two groups of cards on the campus life page. Pick a language at the top to write its translation.</p>
                            </div>
                            <div class="cp-head-r">
                                <nav class="cp-jump" aria-label="Parts of this page">
                                    <a href="#cp-hero">Banner</a>
                                    <a href="#cp-stats">Numbers</a>
                                    <?php foreach ($CP_PARTS as $key => $p): ?>
                                        <a href="#cp-part-<?= $key ?>"><?= cp_e($p[0]) ?> <span><?= count($cpItems[$key]) ?></span></a>
                                    <?php endforeach; ?>
                                </nav>
                                <a class="cp-btn ghost small" href="../campus-life.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View page</a>
                            </div>
                        </header>

                        <?php if ($cpFlash): ?>
                            <div class="cp-flash <?= $cpFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                                <i class="fa-solid <?= $cpFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                                <span><?= cp_e($cpFlash['text']) ?></span>
                                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                            </div>
                        <?php endif; ?>

                        <?php if (!$cpHasSettings): ?>
                            <div class="cp-flash err"><i class="fa-solid fa-database"></i> <span>The table campus_page_settings was not found in the database.</span></div>
                        <?php else: ?>

                        <form method="post" enctype="multipart/form-data" id="cpForm" data-cp-form>
                            <?= cp_csrf_field() ?>
                            <input type="hidden" name="action" value="settings">

                            <div class="cp-toolbar">
                                <div class="cp-lang" role="tablist" aria-label="Language">
                                    <?php foreach ($CP_LANGS as $l => $lname): ?>
                                        <button type="button" role="tab" class="cp-seg<?= $l === 'en' ? ' active' : '' ?>" data-cp-lang="<?= $l ?>" aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                                            <i class="dot" aria-hidden="true"></i><?= cp_e($lname) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cp-toolbar-r">
                                    <span class="cp-toolbar-note"><span class="req">*</span> needed in every language</span>
                                    <button type="submit" class="cp-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save page</button>
                                </div>
                            </div>

                            <!-- Banner -->
                            <section class="cp-part" id="cp-hero">
                                <div class="cp-part-h">
                                    <h2>Banner</h2>
                                    <p>The top of the page: a picture with the page heading and a short paragraph.</p>
                                </div>
                                <div class="cp-card cp-split">
                                    <?= $cpFile('hero_image', 'Picture', 'SVG, PNG, JPG or WEBP, up to 2 MB.', trim((string)($cpSettings['hero_image'] ?? '')), $CP_HERO_DEFAULT, false) ?>
                                    <div>
                                        <?= $cpField('hero_title_json', 'Heading', 'text', $cpText['hero_title_json'], '', true) ?>
                                        <?= $cpField('hero_description_json', 'Paragraph', 'textarea', $cpText['hero_description_json'], '', true) ?>
                                    </div>
                                </div>
                            </section>

                            <!-- Numbers -->
                            <section class="cp-part" id="cp-stats">
                                <div class="cp-part-h">
                                    <h2>Numbers</h2>
                                    <p>Three numbers with a label, written the way they should look, for example 120+ or 35%.</p>
                                </div>
                                <div class="cp-trio">
                                    <?php foreach ([1, 2, 3] as $n): ?>
                                        <div class="cp-card cp-stat">
                                            <h3><?= ['', 'First number', 'Second number', 'Third number'][$n] ?></h3>
                                            <div class="cp-field">
                                                <label class="cp-label" for="f-stat<?= $n ?>_value">Number</label>
                                                <input type="text" class="cp-input cp-number" id="f-stat<?= $n ?>_value" name="stat<?= $n ?>_value" maxlength="100" value="<?= cp_e($cpStats[$n]) ?>">
                                            </div>
                                            <?= $cpField('stat' . $n . '_label_json', 'Label', 'text', $cpText['stat' . $n . '_label_json']) ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <!-- The two groups of cards -->
                            <?php foreach ($CP_PARTS as $key => $p): $rows = $cpItems[$key]; ?>
                                <section class="cp-part" id="cp-part-<?= $key ?>">
                                    <div class="cp-part-h">
                                        <h2><?= cp_e($p[0]) ?></h2>
                                        <p>A heading and a card for each <?= $key === 'student_life' ? 'part of student life' : 'art and culture place or activity' ?>. The heading is saved with the page; each card has its own save button.</p>
                                    </div>

                                    <div class="cp-card">
                                        <?= $cpField($p[1], 'Heading', 'text', $cpText[$p[1]], '', true) ?>
                                    </div>

                                    <?php if ($cpHasItems): ?>
                                        <div class="cp-cards-h">
                                            <h3><?= count($rows) === 1 ? '1 card' : count($rows) . ' cards' ?></h3>
                                            <?php if (!$cpCard || $cpCard['section_key'] !== $key || $cpCard['id'] > 0): ?>
                                                <a class="cp-btn ghost small" href="<?= cp_e($CP_PAGE) ?>?new=<?= $key ?>#cp-item-form">
                                                    <i class="fa-solid fa-plus"></i> Add a card
                                                </a>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (!$rows): ?>
                                            <p class="cp-none">No cards yet, so this part is empty on the website.</p>
                                        <?php else: ?>
                                            <ul class="cp-cards">
                                                <?php
                                                foreach ($rows as $i => $c):
                                                    $ct = cp_json($c['title_json']);
                                                    $cd = cp_json($c['description_json']);
                                                    $on = (int)$c['is_active'] === 1;
                                                    $open = $cpEdit && (int)$cpEdit['id'] === (int)$c['id'];
                                                    $done = 0;

                                                    foreach (array_keys($CP_LANGS) as $l) {
                                                        if (trim((string)($ct[$l] ?? '')) !== '' && trim((string)($cd[$l] ?? '')) !== '') {
                                                            $done++;
                                                        }
                                                    }

                                                    $name = ($ct['en'] ?? '') !== '' ? $ct['en'] : 'Untitled';
                                                ?>
                                                    <li class="cp-mcard<?= $on ? '' : ' is-off' ?><?= $open ? ' is-open' : '' ?>" id="card-<?= (int)$c['id'] ?>">
                                                        <div class="cp-mcard-img">
                                                            <img src="<?= cp_e(cp_src(trim((string)$c['image_path']) !== '' ? $c['image_path'] : $CP_CARD_DEFAULT)) ?>" alt="" loading="lazy">
                                                            <?php if (!$on): ?>
                                                                <span class="cp-off-tag">
                                                                    <i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Hidden
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>

                                                        <div class="cp-mcard-b">
                                                            <a class="cp-mcard-title" href="<?= cp_e($CP_PAGE) ?>?edit=<?= (int)$c['id'] ?>#cp-item-form"><?= cp_e($name) ?></a>
                                                            <p><?= cp_e(cp_cut($cd['en'] ?? '', 120)) ?></p>
                                                            <span class="cp-langs<?= $done === 5 ? ' ok' : '' ?>"><?= $done ?> of 5 languages</span>
                                                        </div>

                                                        <div class="cp-mcard-f">
                                                            <span class="cp-move">
                                                                <button
                                                                    type="submit"
                                                                    form="cpRowForm"
                                                                    name="row"
                                                                    value="up:<?= (int)$c['id'] ?>"
                                                                    class="cp-icon"
                                                                    title="Move earlier"
                                                                    aria-label="Move earlier"
                                                                    <?= $i === 0 ? ' disabled' : '' ?>
                                                                >
                                                                    <i class="fa-solid fa-arrow-left"></i>
                                                                </button>
                                                                <button
                                                                    type="submit"
                                                                    form="cpRowForm"
                                                                    name="row"
                                                                    value="down:<?= (int)$c['id'] ?>"
                                                                    class="cp-icon"
                                                                    title="Move later"
                                                                    aria-label="Move later"
                                                                    <?= $i === count($rows) - 1 ? ' disabled' : '' ?>
                                                                >
                                                                    <i class="fa-solid fa-arrow-right"></i>
                                                                </button>
                                                            </span>

                                                            <button
                                                                type="submit"
                                                                form="cpRowForm"
                                                                name="row"
                                                                value="toggle:<?= (int)$c['id'] ?>"
                                                                class="cp-icon<?= $on ? '' : ' off' ?>"
                                                                title="<?= $on ? 'Hide on the website' : 'Show on the website' ?>"
                                                                aria-label="<?= $on ? 'Hide on the website' : 'Show on the website' ?>"
                                                            >
                                                                <i class="fa-regular <?= $on ? 'fa-eye' : 'fa-eye-slash' ?>"></i>
                                                            </button>

                                                            <a
                                                                class="cp-icon"
                                                                href="<?= cp_e($CP_PAGE) ?>?edit=<?= (int)$c['id'] ?>#cp-item-form"
                                                                title="Edit"
                                                                aria-label="Edit"
                                                            >
                                                                <i class="fa-solid fa-pen"></i>
                                                            </a>

                                                            <button
                                                                type="button"
                                                                class="cp-icon del"
                                                                title="Delete"
                                                                aria-label="Delete"
                                                                data-cp-delete="<?= (int)$c['id'] ?>"
                                                                data-cp-name="<?= cp_e($name) ?>"
                                                            >
                                                                <i class="fa-solid fa-trash"></i>
                                                            </button>
                                                        </div>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>

                                        <?php if ($cpCard && $cpCard['section_key'] === $key): ?>
                                            <div class="cp-card cp-item-form" id="cp-item-form">
                                                <div class="cp-item-form-h">
                                                    <h3><?= $cpCard['id'] ? 'Edit card' : 'Add a card to ' . cp_e(strtolower($p[0])) ?></h3>
                                                    <a class="cp-btn quiet small" href="<?= cp_e($CP_PAGE) ?>#cp-part-<?= $key ?>">Close</a>
                                                </div>

                                                <div class="cp-split">
                                                    <?= $cpFile('item_image', 'Picture', 'SVG, PNG, JPG or WEBP, up to 2 MB.', $cpCard['image'], $CP_CARD_DEFAULT, false, 'cpItemForm') ?>
                                                    <div>
                                                        <?= $cpField('item_title', 'Title', 'text', $cpCard['title'], 'cpItemForm', true) ?>
                                                        <?= $cpField('item_description', 'Text', 'textarea', $cpCard['description'], 'cpItemForm', true) ?>

                                                        <div class="cp-grid-3">
                                                            <div class="cp-field">
                                                                <label class="cp-label" for="f-section_key">Part of the page</label>
                                                                <select class="cp-input" id="f-section_key" name="section_key" form="cpItemForm" data-cp-part>
                                                                    <?php foreach ($CP_PARTS as $k2 => $p2): ?>
                                                                        <option value="<?= $k2 ?>"<?= $cpCard['section_key'] === $k2 ? ' selected' : '' ?>><?= cp_e($p2[0]) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>

                                                            <div class="cp-field">
                                                                <label class="cp-label" for="f-sort_order">Order</label>
                                                                <input
                                                                    type="number"
                                                                    class="cp-input"
                                                                    id="f-sort_order"
                                                                    name="sort_order"
                                                                    step="1"
                                                                    value="<?= cp_e($cpCard['sort_order']) ?>"
                                                                    form="cpItemForm"
                                                                    data-cp-order
                                                                >
                                                            </div>

                                                            <div class="cp-field">
                                                                <span class="cp-label">On the website</span>
                                                                <label class="cp-switch">
                                                                    <input
                                                                        type="checkbox"
                                                                        name="is_active"
                                                                        value="1"
                                                                        <?= $cpCard['is_active'] ? ' checked' : '' ?>
                                                                        form="cpItemForm"
                                                                        data-cp-item-active
                                                                    >
                                                                    <span class="track" aria-hidden="true"></span>
                                                                    <span data-cp-item-active-text><?= $cpCard['is_active'] ? 'Shown' : 'Hidden' ?></span>
                                                                </label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="cp-item-form-f">
                                                    <button type="submit" class="cp-btn primary" form="cpItemForm">
                                                        <i class="fa-solid fa-floppy-disk"></i> <?= $cpCard['id'] ? 'Save card' : 'Add card' ?>
                                                    </button>
                                                    <span class="cp-help">Saves only this card. Save the page first if you changed anything above.</span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </section>
                            <?php endforeach; ?>

                            <?php if (!$cpHasItems): ?>
                                <div class="cp-flash err"><i class="fa-solid fa-database"></i> <span>The table campus_life_items was not found in the database.</span></div>
                            <?php endif; ?>

                            <div class="cp-savebar">
                                <button type="submit" class="cp-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save page</button>
                            </div>
                        </form>

                        <!-- Forms used by the cards (their fields sit inside the page above) -->
                        <form method="post" enctype="multipart/form-data" id="cpItemForm">
                            <?= cp_csrf_field() ?>
                            <input type="hidden" name="action" value="save_item">
                            <input type="hidden" name="item_id" value="<?= (int)($cpCard['id'] ?? 0) ?>">
                        </form>
                        <form method="post" id="cpRowForm">
                            <?= cp_csrf_field() ?>
                            <input type="hidden" name="action" value="item_row">
                        </form>
                        <form method="post" id="cpDeleteForm">
                            <?= cp_csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="item_id" value="">
                        </form>
                        <dialog class="cp-dialog" id="cpConfirm" aria-labelledby="cpConfirmTitle">
                            <h2 id="cpConfirmTitle">Delete this card?</h2>
                            <p class="what" data-cp-what></p>
                            <p>It is removed in all five languages, together with its picture. To take it off the page for a while, hide it instead.</p>
                            <div class="cp-dialog-f">
                                <button type="button" class="cp-btn quiet" data-cp-cancel>Cancel</button>
                                <button type="button" class="cp-btn danger" data-cp-ok><i class="fa-solid fa-trash"></i> Delete</button>
                            </div>
                        </dialog>

                        <?php endif; ?>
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

    <?php if ($cpHasSettings): ?>
        <script>
            /* Campus life page admin: languages, pictures, required translations, unsaved changes, delete dialog */
        (function () {
            'use strict';
            const form = document.querySelector('[data-cp-form]');
            if (!form) return;
            const NAMES = <?= json_encode($CP_LANGS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            const NEXT_ORDER = <?= json_encode($cpNextOrder) ?>;
            let lang = 'en';
            let dirty = false;

            /* ---------- languages: one switch for every text on the page ---------- */
            function setLang(next) {
                lang = next;
                document.querySelectorAll('[data-cp-lang]').forEach(b => {
                    const on = b.dataset.cpLang === lang;
                    b.classList.toggle('active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                document.querySelectorAll('[data-cp-pane]').forEach(el => {
                    el.hidden = el.dataset.cpPane !== lang;
                });
                document.querySelectorAll('[data-cp-lang-tag]').forEach(t => {
                    t.textContent = NAMES[lang];
                });
                document.querySelectorAll('[data-cp-for]').forEach(l => {
                    l.htmlFor = l.dataset.cpFor + '-' + lang;
                });
            }
            document
                .querySelectorAll('[data-cp-lang]')
                .forEach(b =>
                    b.addEventListener('click', () => setLang(b.dataset.cpLang)),
                );

            /* Dot per language: green = every text is written in it, amber = something is still empty. */
            function dots() {
                const keys = {};
                document.querySelectorAll('[data-cp-key]').forEach(el => {
                    (keys[el.dataset.cpKey] = keys[el.dataset.cpKey] || {})[
                        el.dataset.cpPane
                    ] = el.value.trim();
                });
                document.querySelectorAll('[data-cp-lang]').forEach(b => {
                    const l = b.dataset.cpLang;
                    let done = true;
                    Object.values(keys).forEach(v => {
                        if (
                            !v[l] &&
                            (l === 'en' ? Object.keys(v).some(k => v[k]) : v.en)
                        )
                            done = false;
                    });
                    document
                        .querySelectorAll(
                            "[data-cp-required][data-cp-pane='" + l + "']",
                        )
                        .forEach(el => {
                            if (!el.value.trim()) done = false;
                        });
                    const dot = b.querySelector('.dot');
                    dot.classList.toggle('ok', done);
                    dot.classList.toggle('miss', !done);
                });
            }
            document.addEventListener('input', e => {
                if (e.target.matches('[data-cp-key]')) dots();
            });
            dots();

            /* Texts marked * are needed in all five languages: show the first empty one. */
            function checkRequired(owner, e) {
                const empty = Array.from(
                    document.querySelectorAll('[data-cp-required]'),
                ).find(el => el.form === owner && !el.value.trim());
                if (!empty) return true;
                e.preventDefault();
                setLang(empty.dataset.cpPane);
                empty.focus();
                empty.setCustomValidity(
                    'Write this in ' +
                        NAMES[empty.dataset.cpPane] +
                        ' too. Every language is needed.',
                );
                empty.reportValidity();
                empty.addEventListener('input', () => empty.setCustomValidity(''), {
                    once: true,
                });
                return false;
            }
            form.addEventListener('submit', e => {
                if (checkRequired(form, e)) dirty = false;
            });

            /* ---------- card form ---------- */
            const itemForm = document.getElementById('cpItemForm');
            if (itemForm)
                itemForm.addEventListener('submit', e => {
                    if (!checkRequired(itemForm, e)) return;
                    if (
                        dirty &&
                        !window.confirm(
                            'You changed texts of the page that are not saved yet. Save the card anyway? The page changes will be lost.',
                        )
                    ) {
                        e.preventDefault();
                        return;
                    }
                    dirty = false;
                });
            const part = document.querySelector('[data-cp-part]');
            const order = document.querySelector('[data-cp-order]');
            let orderTouched = <?= $cpCard && $cpCard['id'] ? 'true' : 'false' ?>;
            if (order)
                order.addEventListener('input', () => {
                    orderTouched = true;
                });
            if (part && order)
                part.addEventListener('change', () => {
                    if (!orderTouched) order.value = NEXT_ORDER[part.value] || 1;
                });
            const active = document.querySelector('[data-cp-item-active]');
            const activeText = document.querySelector('[data-cp-item-active-text]');
            if (active && activeText)
                active.addEventListener('change', () => {
                    activeText.textContent = active.checked ? 'Shown' : 'Hidden';
                });

            /* ---------- pictures ---------- */
            document.querySelectorAll('[data-cp-file]').forEach(box => {
                const input = box.querySelector('[data-cp-input]');
                const undo = box.querySelector('[data-cp-undo]');
                const thumb = box.querySelector('[data-cp-thumb]');
                const name = box.querySelector('[data-cp-filename]');
                const error = box.querySelector('[data-cp-error]');
                const TYPES = [
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                    'image/svg+xml',
                ];
                let url = '';
                function paint() {
                    const f = input.files && input.files[0];
                    if (url) {
                        URL.revokeObjectURL(url);
                        url = '';
                    }
                    if (f) url = URL.createObjectURL(f);
                    thumb.textContent = '';
                    const img = document.createElement('img');
                    img.src = f ? url : box.dataset.current;
                    img.alt = '';
                    thumb.appendChild(img);
                    box.classList.toggle('is-new', !!f);
                    name.textContent = f
                        ? f.name +
                          ' (saved with the ' +
                          (input.form === form ? 'page' : 'card') +
                          ')'
                        : box.dataset.currentName;
                    undo.hidden = !f;
                }
                const showError = msg => {
                    error.textContent = msg;
                    error.hidden = !msg;
                };
                input.addEventListener('change', () => {
                    const f = input.files && input.files[0];
                    showError('');
                    if (f && !(TYPES.includes(f.type) || /\.svg$/i.test(f.name))) {
                        showError('Choose an SVG, PNG, JPG or WEBP picture.');
                        input.value = '';
                    } else if (f && f.size > 2 * 1024 * 1024) {
                        showError(
                            'This picture is larger than 2 MB. Choose a smaller one.',
                        );
                        input.value = '';
                    }
                    paint();
                    if (input.form === form) dirty = true;
                });
                undo.addEventListener('click', () => {
                    input.value = '';
                    showError('');
                    paint();
                    input.focus();
                });
            });

            /* ---------- unsaved changes in the page ---------- */
            form.addEventListener('input', e => {
                if (e.target.form === form) dirty = true;
            });
            form.addEventListener('change', e => {
                if (e.target.form === form) dirty = true;
            });
            window.addEventListener('beforeunload', e => {
                if (!dirty) return;
                e.preventDefault();
                e.returnValue = '';
            });
            const rowForm = document.getElementById('cpRowForm');
            if (rowForm)
                rowForm.addEventListener('submit', e => {
                    if (
                        dirty &&
                        !window.confirm(
                            'You changed texts of the page that are not saved yet. Continue anyway? The page changes will be lost.',
                        )
                    ) {
                        e.preventDefault();
                        return;
                    }
                    dirty = false;
                });

            /* ---------- delete dialog ---------- */
            const dialog = document.getElementById('cpConfirm');
            const del = document.getElementById('cpDeleteForm');
            if (!dialog || !del) return;
            const what = dialog.querySelector('[data-cp-what]');
            const ok = dialog.querySelector('[data-cp-ok]');
            let opener = null;
            document.querySelectorAll('[data-cp-delete]').forEach(btn =>
                btn.addEventListener('click', () => {
                    what.textContent = btn.dataset.cpName;
                    del.elements.item_id.value = btn.dataset.cpDelete;
                    opener = btn;
                    if (typeof dialog.showModal === 'function') {
                        dialog.showModal();
                        dialog.querySelector('[data-cp-cancel]').focus();
                    } else if (window.confirm('Delete ' + btn.dataset.cpName + '?')) {
                        dirty = false;
                        del.submit();
                    }
                }),
            );
            ok.addEventListener('click', () => {
                ok.disabled = true;
                dirty = false;
                del.submit();
            });
            dialog
                .querySelector('[data-cp-cancel]')
                .addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', e => {
                if (e.target === dialog) dialog.close();
            });
            dialog.addEventListener('close', () => {
                ok.disabled = false;
                if (opener) opener.focus();
            });
        })();
        </script>
    <?php endif; ?>
</body>

</html>