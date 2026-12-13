<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

mysqli_set_charset($conn, "utf8mb4");

/* About page */
$AB_PAGE = 'web-about.php';
$AB_UPLOAD_DIR = dirname(__DIR__) . '/uploads/about/';
$AB_UPLOAD_WEB = 'uploads/about/';
$AB_LANGS = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

/* Pictures of the page */
$AB_IMAGES = [
    'about_image' => ['Picture', 'JPG, PNG or WEBP, up to 8 MB.', 'assets/images/about/about-01.jpg'],
    'history_image' => ['Picture', 'JPG, PNG or WEBP, up to 8 MB.', 'assets/images/about/history.jpg'],
    'campus_thumbnail' => ['Video cover picture', 'Shown before the video plays. JPG, PNG or WEBP, up to 8 MB.', 'assets/images/about/video-thumb.jpg'],
];
/* The three numbers */
$AB_STATS = [
    'students' => ['Students', 'assets/images/icon/11.svg'],
    'faculty' => ['Faculty and staff', 'assets/images/icon/12.svg'],
    'alumni' => ['Alumni', 'assets/images/icon/13.svg'],
];
$AB_FUNFACTS = ['one' => 'First fact', 'two' => 'Second fact', 'three' => 'Third fact'];

/* Every translated text of the settings row */
$AB_TEXTS = [
    'about_title_json' => ['Heading', 'text'],
    'about_description_json' => ['Paragraph', 'textarea'],
    'students_label_json' => ['Label', 'text'],
    'faculty_label_json' => ['Label', 'text'],
    'alumni_label_json' => ['Label', 'text'],
    'history_title_json' => ['Heading', 'text'],
    'history_description_json' => ['Paragraph', 'textarea'],
    'funfact_one_label_json' => ['Text', 'text'],
    'funfact_two_label_json' => ['Text', 'text'],
    'funfact_three_label_json' => ['Text', 'text'],
    'mission_title_json' => ['Heading', 'text'],
    'campus_title_json' => ['Heading', 'text'],
    'campus_description_json' => ['Paragraph', 'textarea'],
    'campus_button_json' => ['Button text', 'text'],
];
$AB_VALUES = ['students_value', 'faculty_value', 'alumni_value', 'funfact_one_value', 'funfact_two_value', 'funfact_three_value'];

/* ---------- Helpers ---------- */
function ab_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function ab_csrf()
{
    if (empty($_SESSION['ab_csrf'])) $_SESSION['ab_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['ab_csrf'];
}

function ab_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . ab_e(ab_csrf()) . '">';
}

function ab_flash($type, $text)
{
    $_SESSION['ab_flash'] = ['type' => $type, 'text' => $text];
}

function ab_back($query = '', $anchor = '')
{
    global $AB_PAGE;
    header('Location: ' . $AB_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function ab_json($json)
{
    $data = json_decode((string)$json, true);
    return is_array($data) ? $data : [];
}

function ab_len($v)
{
    return function_exists('mb_strlen') ? mb_strlen((string)$v, 'UTF-8') : strlen((string)$v);
}

function ab_cut($text, $max)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if (!function_exists('mb_strlen')) return strlen($text) > $max ? substr($text, 0, $max) . '...' : $text;
    return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…' : $text;
}


function ab_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}

function ab_rows($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) return [];
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}

function ab_exec($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function ab_post_json($name, $multiline)
{
    global $AB_LANGS;
    $out = [];
    foreach (array_keys($AB_LANGS) as $l) {
        $v = str_replace("\r\n", "\n", trim((string)($_POST[$name][$l] ?? '')));
        $out[$l] = $multiline ? $v : preg_replace('/\s+/u', ' ', $v);
    }
    return $out;
}


function ab_fail_keep($form, $text, $query, $anchor)
{
    $keep = [];
    foreach ($_POST as $k => $v) if ($k !== 'csrf' && (is_string($v) || is_array($v))) $keep[$k] = $v;
    $_SESSION['ab_old'] = ['form' => $form, 'values' => $keep];
    ab_flash('danger', $text);
    ab_back($query, $anchor);
}


function ab_upload($input, $icon, &$error)
{
    global $AB_UPLOAD_DIR, $AB_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$input];
    $max = $icon ? 2 : 8;
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The file is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
        return '';
    }
    if ($f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $max * 1024 * 1024) { $error = 'The file is larger than ' . $max . ' MB.'; return ''; }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { $error = 'The upload did not finish.'; return ''; }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $content = null;
    if (isset($types[$mime])) {
        if (@getimagesize($f['tmp_name']) === false) { $error = 'The picture could not be read.'; return ''; }
        $ext = $types[$mime];
    } elseif ($icon && strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) === 'svg') {
        $content = ab_clean_svg((string)file_get_contents($f['tmp_name']));
        if ($content === '') { $error = 'The SVG icon could not be read or is not safe.'; return ''; }
        $ext = 'svg';
    } else {
        $error = $icon ? 'Use an SVG, PNG, JPG or WEBP icon.' : 'Use a JPG, PNG or WEBP picture.';
        return '';
    }

    if (!is_dir($AB_UPLOAD_DIR)) @mkdir($AB_UPLOAD_DIR, 0755, true);
    if (!is_dir($AB_UPLOAD_DIR) || !is_writable($AB_UPLOAD_DIR)) { $error = 'The folder ' . $AB_UPLOAD_WEB . ' cannot be written to.'; return ''; }
    $name = ($icon ? 'about_icon_' : 'about_') . bin2hex(random_bytes(10)) . '.' . $ext;
    $ok = $content !== null ? file_put_contents($AB_UPLOAD_DIR . $name, $content, LOCK_EX) !== false : move_uploaded_file($f['tmp_name'], $AB_UPLOAD_DIR . $name);
    if (!$ok) { $error = 'The file could not be saved on the server.'; return ''; }
    return $AB_UPLOAD_WEB . $name;
}


function ab_clean_svg($raw)
{
    if ($raw === '' || stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) return '';
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->localName) !== 'svg') return '';
    $xpath = new DOMXPath($dom);
    foreach (iterator_to_array($xpath->query('//*[local-name()="script" or local-name()="foreignObject"]')) as $node) {
        $node->parentNode->removeChild($node);
    }
    foreach ($xpath->query('//*') as $el) {
        if (!$el->hasAttributes()) continue;
        $remove = [];
        foreach ($el->attributes as $attr) {
            $n = strtolower($attr->name);
            $v = trim($attr->value);
            if (strpos($n, 'on') === 0 || $n === 'style') $remove[] = $attr->name;
            elseif (in_array($n, ['href', 'xlink:href'], true) && $v !== '' && $v[0] !== '#') $remove[] = $attr->name;
        }
        foreach ($remove as $n) $el->removeAttribute($n);
    }
    return (string)$dom->saveXML();
}


function ab_delete_upload($conn, $path)
{
    global $AB_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $AB_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) return;
    $used = ab_rows($conn, "SELECT id FROM about_page_settings WHERE ? IN (IFNULL(about_image,''), IFNULL(history_image,''), IFNULL(campus_thumbnail,''),
            IFNULL(students_icon,''), IFNULL(faculty_icon,''), IFNULL(alumni_icon,'')) LIMIT 1", 's', [$path])
        || ab_rows($conn, "SELECT id FROM about_mission_items WHERE image = ? LIMIT 1", 's', [$path]);
    if ($used) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) @unlink($disk);
}

/* ---------- Database check ---------- */
$abHasSettings = (bool)@mysqli_query($conn, "SELECT id, about_title_json, campus_button_json, is_active FROM about_page_settings LIMIT 1");
$abHasMission = (bool)@mysqli_query($conn, "SELECT id, title_json, description_json, image, sort_order, is_active FROM about_mission_items LIMIT 1");

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        ab_flash('danger', 'The pictures are larger than the server allows (' . ini_get('post_max_size') . ' in total). Choose smaller pictures.');
        ab_back();
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(ab_csrf(), $_POST['csrf'])) {
        ab_flash('danger', 'Your session expired. Please try again.');
        ab_back();
    }
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {
        /* ----- every text, number and picture of the page ----- */
        case 'settings_save':
            if (!$abHasSettings) { ab_flash('danger', 'The table about_page_settings was not found in the database.'); ab_back(); }
            $old = ab_rows($conn, "SELECT * FROM about_page_settings WHERE id = 1")[0] ?? null;

            $data = [];
            foreach ($AB_TEXTS as $col => $info) $data[$col] = json_encode(ab_post_json($col, $info[1] === 'textarea'), JSON_UNESCAPED_UNICODE);
            foreach ($AB_VALUES as $col) {
                $v = preg_replace('/\s+/u', ' ', trim((string)($_POST[$col] ?? '')));
                if (ab_len($v) > 50) ab_fail_keep('settings', 'Each number can be at most 50 characters.', '', 'ab-stats');
                $data[$col] = $v;
            }
            $video = trim((string)($_POST['campus_video_url'] ?? ''));
            if ($video !== '' && (!preg_match('~^https?://~i', $video) || strlen($video) > 500 || !filter_var($video, FILTER_VALIDATE_URL))) {
                ab_fail_keep('settings', 'The video link must be a full address that starts with https://', '', 'ab-campus');
            }
            $data['campus_video_url'] = $video;
            $data['is_active'] = isset($_POST['is_active']) ? 1 : 0;

            
            $uploaded = [];
            $files = [];
            foreach (array_keys($AB_IMAGES) as $col) $files[$col] = false;
            foreach (array_keys($AB_STATS) as $k) $files[$k . '_icon'] = true;
            foreach ($files as $col => $isIcon) {
                $new = ab_upload('file_' . $col, $isIcon, $err);
                if ($err !== '') {
                    foreach ($uploaded as $u) ab_delete_upload($conn, $u);
                    $where = $isIcon ? ($AB_STATS[substr($col, 0, -5)][0] . ' icon') : ($col === 'campus_thumbnail' ? 'Video cover picture' : ucfirst(strtok($col, '_')) . ' picture');
                    ab_fail_keep('settings', $where . ': ' . $err . ' Your text is kept; choose the pictures again.', '', 'ab-top');
                }
                if ($new !== '') $uploaded[] = $new;
                $default = $isIcon ? $AB_STATS[substr($col, 0, -5)][1] : '';
                $data[$col] = $new !== '' ? $new : (string)($old[$col] ?? $default);
            }

            $cols = array_keys($data);
            $types = '';
            foreach ($cols as $c) $types .= $c === 'is_active' ? 'i' : 's';
            if ($old) {
                $ok = ab_exec($conn, "UPDATE about_page_settings SET " . implode(', ', array_map(function ($c) { return "`$c` = ?"; }, $cols)) . ", updated_at = NOW() WHERE id = 1",
                    $types, array_values($data));
            } else {
                $ok = ab_exec($conn, "INSERT INTO about_page_settings (id, `" . implode('`, `', $cols) . "`) VALUES (1, " . implode(', ', array_fill(0, count($cols), '?')) . ")",
                    $types, array_values($data));
            }
            if (!$ok) {
                foreach ($uploaded as $u) ab_delete_upload($conn, $u);
                ab_fail_keep('settings', 'The page could not be saved. Try again.', '', 'ab-top');
            }
            if ($old) foreach ($files as $col => $isIcon) if ((string)$old[$col] !== $data[$col]) ab_delete_upload($conn, $old[$col]);
            ab_flash('success', 'About page saved.' . ($data['is_active'] ? '' : ' It is hidden on the website.'));
            ab_back('', 'ab-top');

        /* ----- one mission and values card: add / edit ----- */
        case 'mission_save':
            if (!$abHasMission) { ab_flash('danger', 'The table about_mission_items was not found in the database.'); ab_back(); }
            $id = (int)($_POST['item_id'] ?? 0);
            $query = $id > 0 ? 'edit=' . $id : 'new=1';
            $old = null;
            if ($id > 0) {
                $old = ab_rows($conn, "SELECT image FROM about_mission_items WHERE id = ?", 'i', [$id])[0] ?? null;
                if (!$old) { ab_flash('danger', 'This card was deleted in the meantime.'); ab_back('', 'ab-mission'); }
            }
            $title = ab_post_json('mission_item_title', false);
            $desc = ab_post_json('mission_item_description', true);
            if ($title['en'] === '') ab_fail_keep('mission', 'Write the English title of the card. It is shown when a translation is empty.', $query, 'ab-mission-form');
            $sortRaw = trim((string)($_POST['sort_order'] ?? ''));
            if ($sortRaw === '' || !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
                $r = ab_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM about_mission_items");
                $sort = (int)($r[0]['n'] ?? 1);
            } else {
                $sort = (int)$sortRaw;
            }
            $active = isset($_POST['item_active']) ? 1 : 0;
            $new = ab_upload('mission_image_file', false, $err);
            if ($err !== '') ab_fail_keep('mission', 'Picture: ' . $err . ' Your text is kept; choose the picture again.', $query, 'ab-mission-form');
            $image = $new !== '' ? $new : (string)($old['image'] ?? '');
            $tj = json_encode($title, JSON_UNESCAPED_UNICODE);
            $dj = json_encode($desc, JSON_UNESCAPED_UNICODE);
            if ($id > 0) {
                $ok = ab_exec($conn, "UPDATE about_mission_items SET title_json = ?, description_json = ?, image = ?, sort_order = ?, is_active = ?, updated_at = NOW() WHERE id = ?",
                    'sssiii', [$tj, $dj, $image, $sort, $active, $id]);
                $newId = $id;
            } else {
                $ok = ab_exec($conn, "INSERT INTO about_mission_items (title_json, description_json, image, sort_order, is_active) VALUES (?, ?, ?, ?, ?)",
                    'sssii', [$tj, $dj, $image, $sort, $active]);
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                if ($new !== '') ab_delete_upload($conn, $new);
                ab_fail_keep('mission', 'The card could not be saved. Try again.', $query, 'ab-mission-form');
            }
            if ($old && $new !== '' && (string)$old['image'] !== $new) ab_delete_upload($conn, $old['image']);
            ab_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $title['en'] . ($active ? '' : ' (hidden on the website)'));
            ab_back('', 'card-' . $newId);

        /* ----- one card: show / hide, move ----- */
        case 'mission_row':
            [$what, $id] = array_pad(explode(':', (string)($_POST['row'] ?? ''), 2), 2, '0');
            $id = (int)$id;
            $row = ab_rows($conn, "SELECT title_json, is_active FROM about_mission_items WHERE id = ?", 'i', [$id])[0] ?? null;
            if (!$row) { ab_flash('danger', 'This card was deleted in the meantime.'); ab_back('', 'ab-mission'); }
            $name = ab_json($row['title_json'])['en'] ?? 'Card';
            if ($what === 'toggle') {
                $ok = ab_exec($conn, "UPDATE about_mission_items SET is_active = IF(is_active = 1, 0, 1), updated_at = NOW() WHERE id = ?", 'i', [$id]);
                ab_flash($ok ? 'success' : 'danger', $ok ? $name . ((int)$row['is_active'] === 1 ? ' is now hidden on the website.' : ' is now shown on the website.') : 'The card could not be changed. Try again.');
            } elseif ($what === 'up' || $what === 'down') {
                $ids = array_map('intval', array_column(ab_rows($conn, "SELECT id FROM about_mission_items ORDER BY sort_order ASC, id ASC"), 'id'));
                $pos = array_search($id, $ids, true);
                $to = $what === 'up' ? $pos - 1 : $pos + 1;
                if ($pos !== false && $to >= 0 && $to < count($ids)) {
                    [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                    foreach ($ids as $i => $rid) ab_exec($conn, "UPDATE about_mission_items SET sort_order = ? WHERE id = ?", 'ii', [$i + 1, $rid]);
                }
            }
            ab_back('', 'card-' . $id);

        /* ----- one card: delete ----- */
        case 'mission_delete':
            $id = (int)($_POST['item_id'] ?? 0);
            $row = ab_rows($conn, "SELECT title_json, image FROM about_mission_items WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && ab_exec($conn, "DELETE FROM about_mission_items WHERE id = ?", 'i', [$id]);
            if ($ok) ab_delete_upload($conn, $row['image']);
            ab_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . (ab_json($row['title_json'])['en'] ?? 'card') : 'The card could not be deleted. It may already be gone.');
            ab_back('', 'ab-mission');

        default:
            ab_flash('danger', 'Unknown action.');
            ab_back();
    }
}

/* ---------- Load ---------- */
$abFlash = $_SESSION['ab_flash'] ?? null;
unset($_SESSION['ab_flash']);
$abOld = $_SESSION['ab_old'] ?? null;
unset($_SESSION['ab_old']);


$abSettings = [];
if ($abHasSettings) {
    $abSettings = ab_rows($conn, "SELECT * FROM about_page_settings WHERE id = 1")[0] ?? [];
    if (!$abSettings) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM about_page_settings");
        while ($res && ($c = mysqli_fetch_assoc($res))) $abSettings[$c['Field']] = $c['Default'];
        $abSettings['is_active'] = 1;
    }
}
$abText = [];
foreach ($AB_TEXTS as $col => $info) {
    $data = ab_json($abSettings[$col] ?? '');
    foreach (array_keys($AB_LANGS) as $l) $abText[$col][$l] = (string)($data[$l] ?? '');
}
$abPlain = [];
foreach (array_merge($AB_VALUES, ['campus_video_url']) as $col) $abPlain[$col] = (string)($abSettings[$col] ?? '');
$abActive = (int)($abSettings['is_active'] ?? 1);
if ($abOld && $abOld['form'] === 'settings') {
    $v = $abOld['values'];
    foreach ($AB_TEXTS as $col => $info) foreach (array_keys($AB_LANGS) as $l) $abText[$col][$l] = (string)($v[$col][$l] ?? '');
    foreach ($abPlain as $col => $x) $abPlain[$col] = (string)($v[$col] ?? '');
    $abActive = isset($v['is_active']) ? 1 : 0;
}

/* Mission and values cards */
$abCards = [];
if ($abHasMission) {
    $res = mysqli_query($conn, "SELECT * FROM about_mission_items ORDER BY sort_order ASC, id ASC");
    while ($res && ($row = mysqli_fetch_assoc($res))) $abCards[] = $row;
}
$abEdit = null;
if (isset($_GET['edit'])) {
    foreach ($abCards as $c) if ((int)$c['id'] === (int)$_GET['edit']) $abEdit = $c;
    if (!$abEdit) $abFlash = ['type' => 'danger', 'text' => 'This card was not found. It may have been deleted.'];
}
$abMaxOrder = 0;
foreach ($abCards as $c) $abMaxOrder = max($abMaxOrder, (int)$c['sort_order']);
$abCard = [
    'id' => $abEdit ? (int)$abEdit['id'] : 0,
    'title' => ab_json($abEdit['title_json'] ?? ''),
    'description' => ab_json($abEdit['description_json'] ?? ''),
    'image' => $abEdit ? trim((string)$abEdit['image']) : '',
    'sort_order' => $abEdit ? (string)(int)$abEdit['sort_order'] : (string)($abMaxOrder + 1),
    'is_active' => $abEdit ? (int)$abEdit['is_active'] : 1,
];
foreach (array_keys($AB_LANGS) as $l) {
    $abCard['title'][$l] = (string)($abCard['title'][$l] ?? '');
    $abCard['description'][$l] = (string)($abCard['description'][$l] ?? '');
}
if ($abOld && $abOld['form'] === 'mission' && (int)($abOld['values']['item_id'] ?? 0) === $abCard['id']) {
    $v = $abOld['values'];
    foreach (array_keys($AB_LANGS) as $l) {
        $abCard['title'][$l] = (string)($v['mission_item_title'][$l] ?? '');
        $abCard['description'][$l] = (string)($v['mission_item_description'][$l] ?? '');
    }
    $abCard['sort_order'] = (string)($v['sort_order'] ?? '');
    $abCard['is_active'] = isset($v['item_active']) ? 1 : 0;
}
$abCardOpen = $abEdit || isset($_GET['new']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>About Page</title>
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

.ab {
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

.ab *,
.ab *::before,
.ab *::after {
    box-sizing: border-box;
}

.ab :focus-visible {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
}

.ab [hidden] {
    display: none !important;
}

/* Page header */
.ab-head {
    padding: 6px 2px 20px;
    border-bottom: 1px solid var(--rule);
    margin-bottom: 18px;
}

.ab-head h1 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 34px;
    line-height: 1.15;
    margin: 0 0 8px;
    letter-spacing: -.01em;
}

.ab-head p {
    margin: 0;
    color: var(--slate);
    max-width: 70ch;
    line-height: 1.55;
}

/* Buttons */
.ab-btn {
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
    transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}

.ab-btn:hover {
    text-decoration: none;
}

.ab-btn.primary {
    background: var(--maroon);
    color: #fff;
}

.ab-btn.primary:hover {
    background: var(--maroon-ink);
    color: #fff;
}

.ab-btn.ghost {
    background: var(--paper);
    color: var(--ink);
    border-color: var(--rule);
}

.ab-btn.ghost:hover {
    border-color: #b9c1cd;
    color: var(--ink);
}

.ab-btn.quiet {
    color: var(--slate);
    padding: 0 12px;
}

.ab-btn.quiet:hover {
    color: var(--ink);
    background: var(--board);
}

.ab-btn.danger {
    background: var(--danger);
    color: #fff;
}

.ab-btn.danger:hover {
    background: #912018;
}

.ab-btn.small {
    height: 36px;
    padding: 0 12px;
    font-size: 13.5px;
}

.ab-icon {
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

.ab-icon:hover {
    color: var(--ink);
    border-color: #b9c1cd;
    text-decoration: none;
}

.ab-icon:disabled {
    opacity: .35;
    cursor: default;
}

.ab-icon.off {
    color: var(--warn);
    border-color: #f0d9b5;
    background: #fdf8ef;
}

.ab-icon.del:hover {
    color: var(--danger);
    border-color: #f1b6b0;
}

/* Messages */
.ab-flash {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border-radius: 8px;
    padding: 12px 14px;
    margin: 0 0 18px;
    font-weight: 600;
    border: 1px solid;
}

.ab-flash.ok {
    background: #f0f8f3;
    border-color: #b7dfc6;
    color: #17573a;
}

.ab-flash.err {
    background: #fdf3f2;
    border-color: #f3c3bd;
    color: #912018;
}

.ab-flash button {
    margin-left: auto;
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    color: inherit;
}

/* Toolbar */
.ab-toolbar {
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
    box-shadow: 0 6px 18px rgba(28, 34, 48, .06);
}

.ab-toolbar-r {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}

.ab-lang {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 2px;
    padding: 3px;
    background: var(--board);
    border-radius: 10px;
}

.ab-seg {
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

.ab-seg:hover {
    color: var(--ink);
}

.ab-seg.active {
    background: #fff;
    color: var(--ink);
    box-shadow: 0 1px 2px rgba(28, 34, 48, .12);
}

.ab-seg .dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    border: 1.5px solid #b6bdc9;
    display: inline-block;
}

.ab-seg .dot.ok {
    background: var(--ok);
    border-color: var(--ok);
}

.ab-seg .dot.miss {
    border-color: var(--warn);
}

/* Layout with left table of contents */
.ab-layout {
    display: grid;
    grid-template-columns: 190px minmax(0, 1fr);
    gap: 26px;
    align-items: start;
}

.ab-toc {
    position: sticky;
    top: 150px;
    display: flex;
    flex-direction: column;
    border-left: 2px solid var(--rule);
}

.ab-toc a {
    padding: 7px 0 7px 14px;
    margin-left: -2px;
    border-left: 2px solid transparent;
    color: var(--slate);
    font-weight: 600;
    font-size: 13.5px;
    text-decoration: none;
}

.ab-toc a:hover {
    color: var(--ink);
    text-decoration: none;
}

.ab-toc a.active {
    color: var(--maroon);
    border-left-color: var(--maroon);
}

.ab-part {
    margin: 0 0 30px;
    scroll-margin-top: 150px;
}

.ab-part-h {
    margin: 0 0 12px;
}

.ab-part-h h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 24px;
    line-height: 1.25;
    margin: 0 0 3px;
}

.ab-part-h p {
    margin: 0;
    color: var(--slate);
    font-size: 13.5px;
    max-width: 72ch;
}

.ab-card {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    padding: 20px 22px;
}

.ab-split {
    display: grid;
    grid-template-columns: 260px minmax(0, 1fr);
    gap: 24px;
    align-items: start;
}

.ab-trio {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.ab-trio h3,
.ab-cards-h h3,
.ab-mission-form-h h3 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 18px;
    margin: 0 0 12px;
}

/* Fields */
.ab-field {
    margin: 0 0 16px;
}

.ab-field:last-child {
    margin-bottom: 0;
}

.ab .ab-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
    font-size: 13px;
    margin: 0 0 6px;
    color: var(--ink);
}

.ab .req {
    color: var(--danger);
}

.ab-lang-tag {
    font-size: 11px;
    font-weight: 700;
    color: var(--maroon);
    background: var(--blush);
    border-radius: 999px;
    padding: 1px 8px;
}

.ab-input {
    width: 100%;
    height: 42px;
    border: 1px solid #cdd3dc;
    border-radius: 8px;
    background: #fff;
    color: var(--ink);
    font-size: 14.5px;
    padding: 0 12px;
}

.ab-textarea {
    height: auto;
    min-height: 130px;
    padding: 10px 12px;
    line-height: 1.65;
    resize: vertical;
}

.ab-input:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(137, 12, 37, .10);
}

.ab-input::placeholder {
    color: #a7afbb;
}

.ab-number {
    font-family: var(--serif);
    font-size: 20px;
    color: var(--maroon);
}

.ab-help {
    margin: 6px 0 0;
    color: var(--slate);
    font-size: 12.5px;
    line-height: 1.5;
}

.ab-help a {
    color: var(--maroon);
    font-weight: 700;
}

.ab-grid-2 {
    display: grid;
    grid-template-columns: 110px minmax(0, 1fr);
    gap: 14px;
}

/* Picture slots */
.ab-file {
    margin: 0 0 16px;
}

.ab-file-thumb {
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

.ab-file-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ab-file.is-new .ab-file-thumb {
    border-color: #9cc9b3;
    box-shadow: 0 0 0 2px rgba(31, 122, 77, .15);
}

.ab-file-body {
    margin-top: 10px;
}

.ab-file-name {
    display: block;
    color: var(--slate);
    font-size: 12.5px;
    overflow-wrap: anywhere;
}

.ab-file.is-new .ab-file-name {
    color: var(--ok);
    font-weight: 600;
}

.ab-file-error {
    margin: 6px 0 0;
    color: var(--danger);
    font-size: 12.5px;
    font-weight: 600;
}

.ab-file-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    margin-top: 8px;
}

.ab-file-pick {
    position: relative;
}

.ab-file-pick input[type=file] {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
    font-size: 0;
}

.ab-file-pick:focus-within {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
}

.ab-file.is-icon {
    display: grid;
    grid-template-columns: 64px minmax(0, 1fr);
    gap: 12px;
    align-items: start;
}

.ab-file.is-icon .ab-file-thumb {
    width: 64px;
    height: 64px;
    aspect-ratio: auto;
    padding: 10px;
    background-color: #fff;
    background-image: linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%), linear-gradient(45deg, #f1f3f6 25%, transparent 25%, transparent 75%, #f1f3f6 75%);
    background-size: 12px 12px;
    background-position: 0 0, 6px 6px;
}

.ab-file.is-icon .ab-file-thumb img {
    object-fit: contain;
}

.ab-file.is-icon .ab-file-body {
    margin-top: 0;
}

/* Switch */
.ab .ab-switch {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin: 0;
    cursor: pointer;
    font-weight: 700;
    font-size: 13.5px;
    min-height: 42px;
}

.ab-switch input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.ab-switch .track {
    width: 42px;
    height: 24px;
    border-radius: 999px;
    background: #c5ccd6;
    position: relative;
    transition: background-color .15s ease;
    flex: none;
}

.ab-switch .track::after {
    content: "";
    position: absolute;
    top: 3px;
    left: 3px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 2px rgba(0, 0, 0, .2);
    transition: transform .15s ease;
}

.ab-switch input:checked + .track {
    background: var(--ok);
}

.ab-switch input:checked + .track::after {
    transform: translateX(18px);
}

.ab-switch input:focus-visible + .track {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
}

.ab-switch input:checked ~ span:last-child {
    color: var(--ok);
}

.ab-switch input:not(:checked) ~ span:last-child {
    color: var(--warn);
}

/* Mission and values cards */
.ab-cards-h {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin: 18px 0 10px;
}

.ab-none {
    margin: 0;
    padding: 16px 18px;
    border: 1px dashed #cdd3dc;
    border-radius: 10px;
    color: var(--slate);
    font-size: 13.5px;
    background: #fbfcfd;
}

.ab-cards {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 14px;
}

.ab-mcard {
    display: flex;
    flex-direction: column;
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    overflow: hidden;
    scroll-margin-top: 150px;
}

.ab-mcard:target,
.ab-mcard.is-open {
    border-color: var(--maroon);
    box-shadow: 0 0 0 2px rgba(137, 12, 37, .12);
}

.ab-mcard-img {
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

.ab-mcard-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.ab-mcard.is-off .ab-mcard-img img {
    filter: grayscale(1);
    opacity: .55;
}

.ab-off-tag {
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

.ab-mcard-b {
    padding: 12px 14px 6px;
    flex: 1;
}

.ab-mcard-title {
    font-family: var(--serif);
    font-size: 17px;
    line-height: 1.3;
    color: var(--ink);
    text-decoration: none;
}

.ab-mcard-title:hover {
    color: var(--maroon);
    text-decoration: underline;
}

.ab-mcard-b p {
    margin: 6px 0 8px;
    color: var(--slate);
    font-size: 13px;
    line-height: 1.5;
}

.ab-langs {
    font-size: 12px;
    font-weight: 700;
    color: var(--warn);
}

.ab-langs.ok {
    color: var(--ok);
}

.ab-mcard-f {
    display: flex;
    gap: 5px;
    align-items: center;
    padding: 8px 12px 12px;
}

.ab-move {
    display: inline-flex;
    gap: 4px;
    padding-right: 5px;
    margin-right: auto;
    border-right: 1px solid var(--rule);
}

.ab-mission-form {
    margin-top: 16px;
    border-color: var(--maroon);
    scroll-margin-top: 150px;
}

.ab-mission-form-h {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin: 0 0 14px;
}

.ab-mission-form-f {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
    margin-top: 18px;
    padding-top: 16px;
    border-top: 1px solid var(--rule);
}

.ab-mission-form-f .ab-help {
    margin: 0;
}

.ab-savebar {
    display: flex;
    justify-content: flex-end;
    padding: 6px 0 10px;
}

/* Delete dialog */
.ab-dialog {
    border: 0;
    border-radius: 12px;
    padding: 24px;
    width: min(460px, calc(100% - 32px));
    box-shadow: 0 24px 60px rgba(18, 22, 32, .25);
    color: var(--ink);
}

.ab-dialog::backdrop {
    background: rgba(18, 22, 32, .42);
}

.ab-dialog h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 8px;
}

.ab-dialog p {
    color: var(--slate);
    margin: 0 0 6px;
    line-height: 1.55;
}

.ab-dialog .what {
    font-family: var(--serif);
    font-size: 17px;
    color: var(--ink);
    margin: 10px 0 14px;
}

.ab-dialog-f {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
}

/* Responsive */
@media (max-width: 1200px) {
    .ab-layout {
        grid-template-columns: 1fr;
    }

    .ab-toc {
        display: none;
    }
}

@media (max-width: 900px) {
    .ab-split {
        grid-template-columns: 1fr;
    }

    .ab-split > .ab-file {
        max-width: 360px;
    }

    .ab-trio {
        grid-template-columns: 1fr;
    }

    .ab-toolbar {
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
  $abField = function ($name, $label, $kind, array $values, $form = '', $required = false, $help = '') use ($AB_LANGS) {
      $html = '<div class="ab-field" data-ab-text>';
      $html .= '<label class="ab-label" for="' . ab_e('f-' . $name . '-en') . '" data-ab-for="' . ab_e('f-' . $name) . '">' . ab_e($label)
          . ($required ? ' <span class="req">*</span>' : '') . ' <span class="ab-lang-tag" data-ab-lang-tag>English</span></label>';
      foreach ($AB_LANGS as $l => $lname) {
          $id = 'f-' . $name . '-' . $l;
          $attr = ' id="' . ab_e($id) . '" name="' . ab_e($name . '[' . $l . ']') . '" data-ab-pane="' . $l . '" data-ab-key="' . ab_e($name) . '"'
              . ($l === 'en' ? '' : ' hidden') . ($form !== '' ? ' form="' . ab_e($form) . '"' : '')
              . ($l !== 'en' && $values['en'] !== '' ? ' placeholder="' . ab_e(ab_cut($values['en'], 160)) . '"' : '')
              . ($l === 'en' && $required ? ' data-ab-required' : '');
          $html .= $kind === 'textarea'
              ? '<textarea class="ab-input ab-textarea" rows="5"' . $attr . '>' . ab_e($values[$l]) . '</textarea>'
              : '<input type="text" class="ab-input" maxlength="1000"' . $attr . ' value="' . ab_e($values[$l]) . '">';
      }
      if ($help !== '') $html .= '<p class="ab-help">' . ab_e($help) . '</p>';
      return $html . '</div>';
  };

  /* One picture or icon slot. */
  $abFile = function ($input, $label, $help, $current, $fallback, $icon, $form = '') {
      $src = ab_src($current !== '' ? $current : $fallback);
      $nameText = $current !== '' ? basename($current) : 'Nothing uploaded, the template picture is shown';
      $accept = $icon ? 'image/svg+xml,.svg,image/png,image/jpeg,image/webp' : 'image/jpeg,image/png,image/webp';
      $f = $form !== '' ? ' form="' . ab_e($form) . '"' : '';
      return '<div class="ab-file' . ($icon ? ' is-icon' : '') . ' has-file" data-ab-file data-max-mb="' . ($icon ? 2 : 8) . '" data-icon="' . ($icon ? 1 : 0) . '"'
          . ' data-current="' . ab_e($src) . '" data-current-name="' . ab_e($nameText) . '">'
          . '<div class="ab-file-thumb" data-ab-thumb aria-hidden="true"><img src="' . ab_e($src) . '" alt=""></div>'
          . '<div class="ab-file-body"><label class="ab-label" for="' . ab_e('f-' . $input) . '">' . ab_e($label) . '</label>'
          . '<span class="ab-file-name" data-ab-filename>' . ab_e($nameText) . '</span>'
          . ($help !== '' ? '<p class="ab-help">' . ab_e($help) . '</p>' : '')
          . '<p class="ab-file-error" data-ab-error role="alert" hidden></p>'
          . '<div class="ab-file-actions"><span class="ab-btn ghost small ab-file-pick"><input type="file" id="' . ab_e('f-' . $input) . '" name="' . ab_e($input) . '" accept="' . $accept . '" data-ab-input' . $f . '>'
          . '<i class="fa-solid fa-arrow-up-from-bracket"></i> <span>' . ($icon ? 'Replace icon' : 'Replace picture') . '</span></span>'
          . '<button type="button" class="ab-btn quiet small" data-ab-undo hidden>Cancel</button></div></div></div>';
  };
?>
          <div class="ab" id="ab-top">

            <header class="ab-head">
              <div>
                <h1><i class="fa-solid fa-circle-info"></i> About page</h1>
                <p>Every text, number and picture on the about page. Pick a language at the top to write its translation; a language left empty shows English on the website.</p>
              </div>
            </header>

            <?php if ($abFlash): ?>
              <div class="ab-flash <?= $abFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $abFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= ab_e($abFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>

            <?php if (!$abHasSettings): ?>
              <div class="ab-flash err"><i class="fa-solid fa-database"></i> <span>The table about_page_settings was not found in the database.</span></div>
            <?php else: ?>

            <form method="post" enctype="multipart/form-data" id="abForm" data-ab-form>
              <?= ab_csrf_field() ?>
              <input type="hidden" name="action" value="settings_save">

              <!-- Toolbar: language, visibility, save -->
              <div class="ab-toolbar">
                <div class="ab-lang" role="tablist" aria-label="Language">
                  <?php foreach ($AB_LANGS as $l => $lname): ?>
                    <button type="button" role="tab" class="ab-seg<?= $l === 'en' ? ' active' : '' ?>" data-ab-lang="<?= $l ?>" aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                      <i class="dot" aria-hidden="true"></i><?= ab_e($lname) ?>
                    </button>
                  <?php endforeach; ?>
                </div>
                <div class="ab-toolbar-r">
                  <label class="ab-switch" title="Shows or hides the whole about content on the website">
                    <input type="checkbox" name="is_active" value="1"<?= $abActive ? ' checked' : '' ?> data-ab-active>
                    <span class="track" aria-hidden="true"></span>
                    <span data-ab-active-text><?= $abActive ? 'Shown on the website' : 'Hidden on the website' ?></span>
                  </label>
                  <button type="submit" class="ab-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save page</button>
                </div>
              </div>

              <div class="ab-layout">
                <nav class="ab-toc" aria-label="Parts of the about page">
                  <a href="#ab-about">About the university</a>
                  <a href="#ab-stats">Statistics</a>
                  <a href="#ab-history">History</a>
                  <a href="#ab-facts">Fun facts</a>
                  <a href="#ab-mission">Mission and values</a>
                  <a href="#ab-campus">Campus tour</a>
                </nav>

                <div class="ab-main">

                  <!-- About the university -->
                  <section class="ab-part" id="ab-about">
                    <div class="ab-part-h">
                      <h2>About the university</h2>
                      <p>The opening block: a picture, a heading and a paragraph.</p>
                    </div>
                    <div class="ab-card ab-split">
                      <?= $abFile('file_about_image', $AB_IMAGES['about_image'][0], $AB_IMAGES['about_image'][1], trim((string)($abSettings['about_image'] ?? '')), $AB_IMAGES['about_image'][2], false) ?>
                      <div>
                        <?= $abField('about_title_json', 'Heading', 'text', $abText['about_title_json']) ?>
                        <?= $abField('about_description_json', 'Paragraph', 'textarea', $abText['about_description_json']) ?>
                      </div>
                    </div>
                  </section>

                  <!-- Statistics -->
                  <section class="ab-part" id="ab-stats">
                    <div class="ab-part-h">
                      <h2>Statistics</h2>
                      <p>Three numbers, each with an icon and a label. Write the number the way it should look, for example 20,000 or 300k.</p>
                    </div>
                    <div class="ab-trio">
                      <?php foreach ($AB_STATS as $k => $info): ?>
                        <div class="ab-card ab-stat">
                          <h3><?= ab_e($info[0]) ?></h3>
                          <?= $abFile('file_' . $k . '_icon', 'Icon', 'SVG, PNG, JPG or WEBP, up to 2 MB.', trim((string)($abSettings[$k . '_icon'] ?? '')), $info[1], true) ?>
                          <div class="ab-field">
                            <label class="ab-label" for="f-<?= $k ?>_value">Number</label>
                            <input type="text" class="ab-input ab-number" id="f-<?= $k ?>_value" name="<?= $k ?>_value" maxlength="50" value="<?= ab_e($abPlain[$k . '_value']) ?>">
                          </div>
                          <?= $abField($k . '_label_json', 'Label', 'text', $abText[$k . '_label_json']) ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </section>

                  <!-- History -->
                  <section class="ab-part" id="ab-history">
                    <div class="ab-part-h">
                      <h2>History</h2>
                      <p>A picture with the story of the university.</p>
                    </div>
                    <div class="ab-card ab-split">
                      <?= $abFile('file_history_image', $AB_IMAGES['history_image'][0], $AB_IMAGES['history_image'][1], trim((string)($abSettings['history_image'] ?? '')), $AB_IMAGES['history_image'][2], false) ?>
                      <div>
                        <?= $abField('history_title_json', 'Heading', 'text', $abText['history_title_json']) ?>
                        <?= $abField('history_description_json', 'Paragraph', 'textarea', $abText['history_description_json']) ?>
                      </div>
                    </div>
                  </section>

                  <!-- Fun facts -->
                  <section class="ab-part" id="ab-facts">
                    <div class="ab-part-h">
                      <h2>Fun facts</h2>
                      <p>Three short facts, each a big value with a line of text, for example 90% and what it means.</p>
                    </div>
                    <div class="ab-trio">
                      <?php foreach ($AB_FUNFACTS as $k => $name): ?>
                        <div class="ab-card ab-fact">
                          <h3><?= ab_e($name) ?></h3>
                          <div class="ab-field">
                            <label class="ab-label" for="f-funfact_<?= $k ?>_value">Value</label>
                            <input type="text" class="ab-input ab-number" id="f-funfact_<?= $k ?>_value" name="funfact_<?= $k ?>_value" maxlength="50" value="<?= ab_e($abPlain['funfact_' . $k . '_value']) ?>">
                          </div>
                          <?= $abField('funfact_' . $k . '_label_json', 'Text', 'text', $abText['funfact_' . $k . '_label_json']) ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </section>

                  <!-- Mission and values -->
                  <section class="ab-part" id="ab-mission">
                    <div class="ab-part-h">
                      <h2>Mission and values</h2>
                      <p>A heading and a card for each value. The heading is saved with the page; each card has its own save button.</p>
                    </div>
                    <div class="ab-card">
                      <?= $abField('mission_title_json', 'Heading', 'text', $abText['mission_title_json']) ?>
                    </div>

                    <?php if (!$abHasMission): ?>
                      <div class="ab-flash err"><i class="fa-solid fa-database"></i> <span>The table about_mission_items was not found in the database.</span></div>
                    <?php else: ?>
                      <div class="ab-cards-h">
                        <h3><?= count($abCards) === 1 ? '1 card' : count($abCards) . ' cards' ?></h3>
                        <?php if (!$abCardOpen): ?>
                          <a class="ab-btn ghost small" href="<?= ab_e($AB_PAGE) ?>?new=1#ab-mission-form"><i class="fa-solid fa-plus"></i> Add a card</a>
                        <?php endif; ?>
                      </div>

                      <?php if (!$abCards): ?>
                        <p class="ab-none">No cards yet, so this part is empty on the website.</p>
                      <?php else: ?>
                        <ul class="ab-cards">
                          <?php foreach ($abCards as $i => $c):
                            $ct = ab_json($c['title_json']);
                            $cd = ab_json($c['description_json']);
                            $on = (int)$c['is_active'] === 1;
                            $open = $abEdit && (int)$abEdit['id'] === (int)$c['id'];
                            $done = 0;
                            foreach (array_keys($AB_LANGS) as $l) if (trim((string)($ct[$l] ?? '')) !== '' && (trim((string)($cd['en'] ?? '')) === '' || trim((string)($cd[$l] ?? '')) !== '')) $done++;
                          ?>
                            <li class="ab-mcard<?= $on ? '' : ' is-off' ?><?= $open ? ' is-open' : '' ?>" id="card-<?= (int)$c['id'] ?>">
                              <div class="ab-mcard-img">
                                <?php if (trim((string)$c['image']) !== ''): ?><img src="<?= ab_e(ab_src($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="fa-regular fa-image" aria-hidden="true"></i><?php endif; ?>
                                <?php if (!$on): ?><span class="ab-off-tag"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Hidden</span><?php endif; ?>
                              </div>
                              <div class="ab-mcard-b">
                                <a class="ab-mcard-title" href="<?= ab_e($AB_PAGE) ?>?edit=<?= (int)$c['id'] ?>#ab-mission-form"><?= ab_e(($ct['en'] ?? '') !== '' ? $ct['en'] : 'Untitled') ?></a>
                                <p><?= ab_e(ab_cut($cd['en'] ?? '', 120)) ?></p>
                                <span class="ab-langs<?= $done === 5 ? ' ok' : '' ?>"><?= $done ?> of 5 languages</span>
                              </div>
                              <div class="ab-mcard-f">
                                <span class="ab-move">
                                  <button type="submit" form="abRowForm" name="row" value="up:<?= (int)$c['id'] ?>" class="ab-icon" title="Move earlier" aria-label="Move earlier"<?= $i === 0 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-left"></i></button>
                                  <button type="submit" form="abRowForm" name="row" value="down:<?= (int)$c['id'] ?>" class="ab-icon" title="Move later" aria-label="Move later"<?= $i === count($abCards) - 1 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-right"></i></button>
                                </span>
                                <button type="submit" form="abRowForm" name="row" value="toggle:<?= (int)$c['id'] ?>" class="ab-icon<?= $on ? '' : ' off' ?>" title="<?= $on ? 'Hide on the website' : 'Show on the website' ?>" aria-label="<?= $on ? 'Hide on the website' : 'Show on the website' ?>"><i class="fa-regular <?= $on ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
                                <a class="ab-icon" href="<?= ab_e($AB_PAGE) ?>?edit=<?= (int)$c['id'] ?>#ab-mission-form" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></a>
                                <button type="button" class="ab-icon del" title="Delete" aria-label="Delete" data-ab-delete="<?= (int)$c['id'] ?>" data-ab-name="<?= ab_e(($ct['en'] ?? '') !== '' ? $ct['en'] : 'Untitled') ?>"><i class="fa-solid fa-trash"></i></button>
                              </div>
                            </li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>

                      <?php if ($abCardOpen): ?>
                        <div class="ab-card ab-mission-form" id="ab-mission-form">
                          <div class="ab-mission-form-h">
                            <h3><?= $abEdit ? 'Edit card' : 'Add a card' ?></h3>
                            <a class="ab-btn quiet small" href="<?= ab_e($AB_PAGE) ?>#ab-mission">Close</a>
                          </div>
                          <div class="ab-split">
                            <?= $abFile('mission_image_file', 'Picture', 'JPG, PNG or WEBP, up to 8 MB.', $abCard['image'], 'assets/images/about/mission-1.jpg', false, 'abMissionForm') ?>
                            <div>
                              <?= $abField('mission_item_title', 'Title', 'text', $abCard['title'], 'abMissionForm', true) ?>
                              <?= $abField('mission_item_description', 'Text', 'textarea', $abCard['description'], 'abMissionForm') ?>
                              <div class="ab-grid-2">
                                <div class="ab-field">
                                  <label class="ab-label" for="f-sort_order">Order</label>
                                  <input type="number" class="ab-input" id="f-sort_order" name="sort_order" step="1" value="<?= ab_e($abCard['sort_order']) ?>" form="abMissionForm">
                                </div>
                                <div class="ab-field">
                                  <span class="ab-label">On the website</span>
                                  <label class="ab-switch">
                                    <input type="checkbox" name="item_active" value="1"<?= $abCard['is_active'] ? ' checked' : '' ?> form="abMissionForm" data-ab-item-active>
                                    <span class="track" aria-hidden="true"></span>
                                    <span data-ab-item-active-text><?= $abCard['is_active'] ? 'Shown' : 'Hidden' ?></span>
                                  </label>
                                </div>
                              </div>
                            </div>
                          </div>
                          <div class="ab-mission-form-f">
                            <button type="submit" class="ab-btn primary" form="abMissionForm"><i class="fa-solid fa-floppy-disk"></i> <?= $abEdit ? 'Save card' : 'Add card' ?></button>
                            <span class="ab-help">Saves only this card. Save the page first if you changed anything above.</span>
                          </div>
                        </div>
                      <?php endif; ?>
                    <?php endif; ?>
                  </section>

                  <!-- Campus tour -->
                  <section class="ab-part" id="ab-campus">
                    <div class="ab-part-h">
                      <h2>Campus tour</h2>
                      <p>The video block: a cover picture, a heading, a paragraph and a button that plays the video.</p>
                    </div>
                    <div class="ab-card ab-split">
                      <?= $abFile('file_campus_thumbnail', $AB_IMAGES['campus_thumbnail'][0], $AB_IMAGES['campus_thumbnail'][1], trim((string)($abSettings['campus_thumbnail'] ?? '')), $AB_IMAGES['campus_thumbnail'][2], false) ?>
                      <div>
                        <div class="ab-field">
                          <label class="ab-label" for="f-campus_video_url">Video link</label>
                          <input type="url" class="ab-input" id="f-campus_video_url" name="campus_video_url" maxlength="500" value="<?= ab_e($abPlain['campus_video_url']) ?>" placeholder="https://www.youtube.com/watch?v=...">
                          <p class="ab-help">The full YouTube or video address, the same in every language. <a href="<?= ab_e($abPlain['campus_video_url'] !== '' ? $abPlain['campus_video_url'] : '#') ?>" target="_blank" rel="noopener" data-ab-video-link<?= $abPlain['campus_video_url'] !== '' ? '' : ' hidden' ?>>Open the video</a></p>
                        </div>
                        <?= $abField('campus_title_json', 'Heading', 'text', $abText['campus_title_json']) ?>
                        <?= $abField('campus_description_json', 'Paragraph', 'textarea', $abText['campus_description_json']) ?>
                        <?= $abField('campus_button_json', 'Button text', 'text', $abText['campus_button_json']) ?>
                      </div>
                    </div>
                  </section>

                  <div class="ab-savebar">
                    <button type="submit" class="ab-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save page</button>
                  </div>
                </div>
              </div>
            </form>

            <!-- Forms used by the mission and values cards (their fields sit inside the page above) -->
            <form method="post" enctype="multipart/form-data" id="abMissionForm">
              <?= ab_csrf_field() ?>
              <input type="hidden" name="action" value="mission_save">
              <input type="hidden" name="item_id" value="<?= (int)$abCard['id'] ?>">
            </form>
            <form method="post" id="abRowForm">
              <?= ab_csrf_field() ?>
              <input type="hidden" name="action" value="mission_row">
            </form>
            <form method="post" id="abDeleteForm">
              <?= ab_csrf_field() ?>
              <input type="hidden" name="action" value="mission_delete">
              <input type="hidden" name="item_id" value="">
            </form>
            <dialog class="ab-dialog" id="abConfirm" aria-labelledby="abConfirmTitle">
              <h2 id="abConfirmTitle">Delete this card?</h2>
              <p class="what" data-ab-what></p>
              <p>It is removed in all five languages, together with its picture. To take it off the page for a while, hide it instead.</p>
              <div class="ab-dialog-f">
                <button type="button" class="ab-btn quiet" data-ab-cancel>Cancel</button>
                <button type="button" class="ab-btn danger" data-ab-ok><i class="fa-solid fa-trash"></i> Delete</button>
              </div>
            </dialog>

            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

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

  <?php if ($abHasSettings): ?>
  <script>
    /* About page admin: languages, pictures, unsaved changes, parts list, delete dialog */
    (function () {
      "use strict";
      const form = document.querySelector("[data-ab-form]");
      if (!form) return;
      const NAMES = <?= json_encode($AB_LANGS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      let lang = "en";

      /* ---------- languages: one switch for every text on the page ---------- */
      function setLang(next) {
        lang = next;
        document.querySelectorAll("[data-ab-lang]").forEach(b => {
          const on = b.dataset.abLang === lang;
          b.classList.toggle("active", on);
          b.setAttribute("aria-selected", on ? "true" : "false");
        });
        document.querySelectorAll("[data-ab-pane]").forEach(el => { el.hidden = el.dataset.abPane !== lang; });
        document.querySelectorAll("[data-ab-lang-tag]").forEach(t => { t.textContent = NAMES[lang]; });
        document.querySelectorAll("[data-ab-for]").forEach(l => { l.htmlFor = l.dataset.abFor + "-" + lang; });
      }
      document.querySelectorAll("[data-ab-lang]").forEach(b => b.addEventListener("click", () => setLang(b.dataset.abLang)));

      /* Dot per language: green = every text that has English is translated, amber = something still shows English. */
      function dots() {
        const keys = {};
        document.querySelectorAll("[data-ab-key]").forEach(el => { (keys[el.dataset.abKey] = keys[el.dataset.abKey] || {})[el.dataset.abPane] = el.value.trim(); });
        document.querySelectorAll("[data-ab-lang]").forEach(b => {
          const l = b.dataset.abLang;
          let done = true;
          Object.values(keys).forEach(v => { if (l !== "en" && v.en && !v[l]) done = false; });
          if (l === "en") Object.values(keys).forEach(v => { if (!v.en && Object.keys(v).some(k => v[k])) done = false; });
          const dot = b.querySelector(".dot");
          dot.classList.toggle("ok", done);
          dot.classList.toggle("miss", !done);
        });
      }
      document.addEventListener("input", e => { if (e.target.matches("[data-ab-key]")) dots(); });
      dots();

      /* ---------- switches ---------- */
      const pairs = [["[data-ab-active]", "[data-ab-active-text]", "Shown on the website", "Hidden on the website"], ["[data-ab-item-active]", "[data-ab-item-active-text]", "Shown", "Hidden"]];
      pairs.forEach(([box, text, on, off]) => {
        const b = document.querySelector(box), t = document.querySelector(text);
        if (b && t) b.addEventListener("change", () => { t.textContent = b.checked ? on : off; });
      });
      const video = document.getElementById("f-campus_video_url");
      const videoLink = document.querySelector("[data-ab-video-link]");
      if (video && videoLink) video.addEventListener("input", () => {
        const v = video.value.trim();
        videoLink.hidden = !/^https?:\/\//i.test(v);
        videoLink.href = v || "#";
      });

      /* ---------- pictures and icons ---------- */
      document.querySelectorAll("[data-ab-file]").forEach(box => {
        const input = box.querySelector("[data-ab-input]");
        const undo = box.querySelector("[data-ab-undo]");
        const thumb = box.querySelector("[data-ab-thumb]");
        const name = box.querySelector("[data-ab-filename]");
        const error = box.querySelector("[data-ab-error]");
        const icon = box.dataset.icon === "1";
        const maxMb = Number(box.dataset.maxMb) || 8;
        const TYPES = ["image/jpeg", "image/png", "image/webp"].concat(icon ? ["image/svg+xml"] : []);
        let url = "";
        function paint() {
          const f = input.files && input.files[0];
          if (url) { URL.revokeObjectURL(url); url = ""; }
          if (f) url = URL.createObjectURL(f);
          thumb.textContent = "";
          const img = document.createElement("img");
          img.src = f ? url : box.dataset.current;
          img.alt = "";
          thumb.appendChild(img);
          box.classList.toggle("is-new", !!f);
          name.textContent = f ? f.name + " (saved with the " + (input.form && input.form.id === "abMissionForm" ? "card" : "page") + ")" : box.dataset.currentName;
          undo.hidden = !f;
        }
        const showError = msg => { error.textContent = msg; error.hidden = !msg; };
        input.addEventListener("change", () => {
          const f = input.files && input.files[0];
          showError("");
          const okType = f && (TYPES.includes(f.type) || (icon && /\.svg$/i.test(f.name)));
          if (f && !okType) { showError(icon ? "Choose an SVG, PNG, JPG or WEBP icon." : "Choose a JPG, PNG or WEBP picture."); input.value = ""; }
          else if (f && f.size > maxMb * 1024 * 1024) { showError("This file is larger than " + maxMb + " MB. Choose a smaller one."); input.value = ""; }
          paint();
          if (input.form === form) dirty = true;
        });
        undo.addEventListener("click", () => { input.value = ""; showError(""); paint(); input.focus(); });
      });

      /* ---------- unsaved changes in the page ---------- */
      let dirty = false;
      form.addEventListener("input", e => { if (e.target.form === form) dirty = true; });
      form.addEventListener("change", e => { if (e.target.form === form) dirty = true; });
      form.addEventListener("submit", () => { dirty = false; });
      window.addEventListener("beforeunload", e => {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = "";
      });

      /* The card title in English is required: show the English box when it is empty. */
      const missionForm = document.getElementById("abMissionForm");
      if (missionForm) missionForm.addEventListener("submit", e => {
        const t = document.querySelector('[data-ab-key="mission_item_title"][data-ab-pane="en"]');
        if (t && !t.value.trim()) {
          e.preventDefault();
          setLang("en");
          t.focus();
          t.setCustomValidity("Write the English title first.");
          t.reportValidity();
          t.addEventListener("input", () => t.setCustomValidity(""), { once: true });
          return;
        }
        if (dirty && !window.confirm("You changed texts of the page that are not saved yet. Save the card anyway? The page changes will be lost.")) {
          e.preventDefault();
          return;
        }
        dirty = false;
      });
      const rowForm = document.getElementById("abRowForm");
      if (rowForm) rowForm.addEventListener("submit", e => {
        if (dirty && !window.confirm("You changed texts of the page that are not saved yet. Continue anyway? The page changes will be lost.")) { e.preventDefault(); return; }
        dirty = false;
      });

      /* ---------- parts list follows the scroll ---------- */
      const links = Array.from(document.querySelectorAll(".ab-toc a"));
      if (links.length && "IntersectionObserver" in window) {
        const io = new IntersectionObserver(entries => {
          entries.forEach(en => {
            if (!en.isIntersecting) return;
            links.forEach(a => a.classList.toggle("active", a.getAttribute("href") === "#" + en.target.id));
          });
        }, { rootMargin: "-160px 0px -60% 0px" });
        links.forEach(a => { const s = document.querySelector(a.getAttribute("href")); if (s) io.observe(s); });
      }

      /* ---------- delete dialog ---------- */
      const dialog = document.getElementById("abConfirm");
      const del = document.getElementById("abDeleteForm");
      if (!dialog || !del) return;
      const what = dialog.querySelector("[data-ab-what]");
      const ok = dialog.querySelector("[data-ab-ok]");
      let opener = null;
      document.querySelectorAll("[data-ab-delete]").forEach(btn => btn.addEventListener("click", () => {
        what.textContent = btn.dataset.abName;
        del.elements.item_id.value = btn.dataset.abDelete;
        opener = btn;
        if (typeof dialog.showModal === "function") {
          dialog.showModal();
          dialog.querySelector("[data-ab-cancel]").focus();
        } else if (window.confirm("Delete " + btn.dataset.abName + "?")) {
          dirty = false;
          del.submit();
        }
      }));
      ok.addEventListener("click", () => { ok.disabled = true; dirty = false; del.submit(); });
      dialog.querySelector("[data-ab-cancel]").addEventListener("click", () => dialog.close());
      dialog.addEventListener("click", e => { if (e.target === dialog) dialog.close(); });
      dialog.addEventListener("close", () => { ok.disabled = false; if (opener) opener.focus(); });
    })();
  </script>
  <?php endif; ?>
</body>

</html>