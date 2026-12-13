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

/* Staff directory */
$ST_PAGE = 'staff-edit.php';
$ST_UPLOAD_DIR = dirname(__DIR__) . '/uploads/staff/';
$ST_UPLOAD_WEB = 'uploads/staff/';
$ST_LANGS = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
$ST_TEXTS = [
    'heading' => ['Section heading', 255, 'Administrative & Academic Support Staff'],
    'load_more' => ['Load more button', 100, 'Load More'],
];

/* ---------- Helpers ---------- */
function st_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function st_csrf()
{
    if (empty($_SESSION['st_csrf'])) $_SESSION['st_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['st_csrf'];
}

function st_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . st_e(st_csrf()) . '">';
}

function st_flash($type, $text)
{
    $_SESSION['st_flash'] = ['type' => $type, 'text' => $text];
}

function st_back($query = '', $anchor = '')
{
    global $ST_PAGE;
    header('Location: ' . $ST_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function st_rows($conn, $sql, $types = '', array $params = [])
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

function st_exec($conn, $sql, $types = '', array $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function st_len($v)
{
    return function_exists('mb_strlen') ? mb_strlen((string)$v, 'UTF-8') : strlen((string)$v);
}

/* Paths are stored relative to the website root; the admin lives one folder deeper. */
function st_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}

/* Typed values are kept when the server says no, so nothing has to be written twice. */
function st_fail_keep($text, $id)
{
    $_SESSION['st_old'] = [
        'id' => $id,
        'name' => (string)($_POST['name'] ?? ''),
        'role' => (string)($_POST['role'] ?? ''),
        'phone' => (string)($_POST['phone'] ?? ''),
        'sort_order' => (string)($_POST['sort_order'] ?? ''),
        'status' => isset($_POST['status']) ? 1 : 0,
    ];
    st_flash('danger', $text);
    st_back($id > 0 ? 'edit=' . $id : 'new=1', 'st-editor');
}

/* Saves the uploaded photo. Returns the stored path, '' when no file was chosen, or sets $error. */
function st_upload($input, &$error)
{
    global $ST_UPLOAD_DIR, $ST_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$input];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The photo is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
        return '';
    }
    if ($f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 5 * 1024 * 1024) { $error = 'The photo is larger than 5 MB.'; return ''; }
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'The upload did not finish.'; return ''; }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) { $error = 'Only JPG, PNG or WEBP photos can be used.'; return ''; }

    if (!is_dir($ST_UPLOAD_DIR)) @mkdir($ST_UPLOAD_DIR, 0755, true);
    if (!is_dir($ST_UPLOAD_DIR) || !is_writable($ST_UPLOAD_DIR)) { $error = 'The folder ' . $ST_UPLOAD_WEB . ' cannot be written to.'; return ''; }
    $name = 'staff_' . time() . '_' . random_int(1000, 9999) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], $ST_UPLOAD_DIR . $name)) { $error = 'The photo could not be saved on the server.'; return ''; }
    return $ST_UPLOAD_WEB . $name;
}

/* Removes an uploaded photo when nobody uses it any more (only files in uploads/staff/). */
function st_delete_upload($conn, $path)
{
    global $ST_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $ST_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) return;
    if (st_rows($conn, "SELECT id FROM staff WHERE image = ? LIMIT 1", 's', [$path])) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) @unlink($disk);
}

/* ---------- Database check ---------- */
$stDbError = '';
if (!@mysqli_query($conn, "SELECT id, name, role, phone, image, sort_order, status FROM staff LIMIT 1")) {
    $stDbError = 'The table staff was not found in the database.';
}
$stHasTexts = (bool)@mysqli_query($conn, "SELECT heading_en, load_more_ru FROM staff_page_content LIMIT 1");

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($stDbError !== '') { st_flash('danger', $stDbError); st_back(); }
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        st_flash('danger', 'The photo is larger than the server allows (' . ini_get('post_max_size') . '). Choose a smaller photo.');
        st_back();
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(st_csrf(), $_POST['csrf'])) {
        st_flash('danger', 'Your session expired. Please try again.');
        st_back();
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- add / edit one person ----- */
        case 'save':
            $old = null;
            if ($id > 0) {
                $old = st_rows($conn, "SELECT image FROM staff WHERE id = ?", 'i', [$id])[0] ?? null;
                if (!$old) { st_flash('danger', 'This person was deleted in the meantime.'); st_back(); }
            }
            $name = preg_replace('/\s+/u', ' ', trim((string)($_POST['name'] ?? '')));
            $role = preg_replace('/\s+/u', ' ', trim((string)($_POST['role'] ?? '')));
            $phone = preg_replace('/\s+/u', ' ', trim((string)($_POST['phone'] ?? '')));
            if ($name === '') st_fail_keep('Write the name.', $id);
            if ($role === '') st_fail_keep('Write the role, for example Office Assistant.', $id);
            if ($phone === '') st_fail_keep('Write the phone number.', $id);
            if (st_len($name) > 150 || st_len($role) > 150) st_fail_keep('The name and the role can be at most 150 characters.', $id);
            if (st_len($phone) > 50 || !preg_match('/^[0-9+()\-.\s\/x]+$/i', $phone)) st_fail_keep('The phone number can only have digits, spaces and + ( ) - .', $id);

            $sortRaw = trim((string)($_POST['sort_order'] ?? ''));
            if ($sortRaw === '' || !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
                $r = st_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM staff");
                $sort = (int)($r[0]['n'] ?? 1);
            } else {
                $sort = (int)$sortRaw;
            }
            $status = isset($_POST['status']) ? 1 : 0;

            $photo = st_upload('image', $upErr);
            if ($upErr !== '') st_fail_keep('Photo: ' . $upErr . ' Your text is kept; choose the photo again.', $id);
            if ($photo === '' && !$old) st_fail_keep('Choose a photo. Every person on the staff page has one.', $id);
            $image = $photo !== '' ? $photo : (string)$old['image'];

            if ($id > 0) {
                $ok = st_exec($conn, "UPDATE staff SET name = ?, role = ?, phone = ?, image = ?, sort_order = ?, status = ? WHERE id = ?", 'ssssiii',
                    [$name, $role, $phone, $image, $sort, $status, $id]);
                $newId = $id;
            } else {
                $ok = st_exec($conn, "INSERT INTO staff (name, role, phone, image, sort_order, status) VALUES (?, ?, ?, ?, ?, ?)", 'ssssii',
                    [$name, $role, $phone, $image, $sort, $status]);
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                if ($photo !== '') st_delete_upload($conn, $photo);
                st_fail_keep('The details could not be saved. Try again.', $id);
            }
            if ($old && $photo !== '' && $old['image'] !== $photo) st_delete_upload($conn, $old['image']);
            st_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $name . ($status ? '' : ' (hidden on the website)'));
            st_back('', 'person-' . $newId);

        /* ----- show / hide on the website ----- */
        case 'toggle':
            $row = st_rows($conn, "SELECT name, status FROM staff WHERE id = ?", 'i', [$id])[0] ?? null;
            if (!$row) { st_flash('danger', 'This person was deleted in the meantime.'); st_back(); }
            $ok = st_exec($conn, "UPDATE staff SET status = IF(status = 1, 0, 1) WHERE id = ?", 'i', [$id]);
            st_flash($ok ? 'success' : 'danger', $ok ? $row['name'] . ((int)$row['status'] === 1 ? ' is now hidden on the website.' : ' is now shown on the website.') : 'The change could not be saved. Try again.');
            st_back('', 'person-' . $id);

        /* ----- move one place earlier or later ----- */
        case 'move':
            $ids = array_map('intval', array_column(st_rows($conn, "SELECT id FROM staff ORDER BY sort_order ASC, id DESC"), 'id'));
            $pos = array_search($id, $ids, true);
            $to = ($_POST['dir'] ?? '') === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && $to >= 0 && $to < count($ids)) {
                [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                foreach ($ids as $i => $rid) st_exec($conn, "UPDATE staff SET sort_order = ? WHERE id = ?", 'ii', [$i + 1, $rid]);
            }
            st_back('', 'person-' . $id);

        /* ----- delete one person ----- */
        case 'delete':
            $row = st_rows($conn, "SELECT name, image FROM staff WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && st_exec($conn, "DELETE FROM staff WHERE id = ?", 'i', [$id]);
            if ($ok) st_delete_upload($conn, $row['image']);
            st_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . $row['name'] : 'The person could not be deleted. They may already be gone.');
            st_back('', 'st-list');

        /* ----- texts on the staff page ----- */
        case 'texts':
            if (!$stHasTexts) { st_flash('danger', 'The table staff_page_content was not found in the database.'); st_back(); }
            $cols = [];
            foreach ($ST_TEXTS as $key => $info) {
                foreach ($ST_LANGS as $l => $lname) {
                    $v = preg_replace('/\s+/u', ' ', trim((string)($_POST[$key . '_' . $l] ?? '')));
                    if ($v === '') { st_flash('danger', $info[0] . ' (' . $lname . ') is empty. Write it in every language.'); st_back('', 'st-texts'); }
                    if (st_len($v) > $info[1]) { st_flash('danger', $info[0] . ' (' . $lname . ') can be at most ' . $info[1] . ' characters.'); st_back('', 'st-texts'); }
                    $cols[$key . '_' . $l] = $v;
                }
            }
            $names = array_keys($cols);
            $sql = "INSERT INTO staff_page_content (id, `" . implode('`, `', $names) . "`) VALUES (1, " . implode(', ', array_fill(0, count($names), '?')) . ")
                    ON DUPLICATE KEY UPDATE " . implode(', ', array_map(function ($c) { return "`$c` = VALUES(`$c`)"; }, $names));
            $ok = st_exec($conn, $sql, str_repeat('s', count($names)), array_values($cols));
            st_flash($ok ? 'success' : 'danger', $ok ? 'Page texts saved.' : 'The page texts could not be saved. Try again.');
            st_back('', 'st-texts');

        default:
            st_flash('danger', 'Unknown action.');
            st_back();
    }
}

/* ---------- Load ---------- */
$stFlash = $_SESSION['st_flash'] ?? null;
unset($_SESSION['st_flash']);

$stStaff = [];
$stRoles = [];
$stEdit = null;
$stTexts = [];
if ($stDbError === '') {
    $res = mysqli_query($conn, "SELECT id, name, role, phone, image, sort_order, status FROM staff ORDER BY sort_order ASC, id DESC");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $stStaff[] = $row;
        $stRoles[$row['role']] = ($stRoles[$row['role']] ?? 0) + 1;
    }
    ksort($stRoles, SORT_NATURAL | SORT_FLAG_CASE);

    if (isset($_GET['edit'])) {
        $stEdit = st_rows($conn, "SELECT * FROM staff WHERE id = ?", 'i', [(int)$_GET['edit']])[0] ?? null;
        if (!$stEdit) $stFlash = ['type' => 'danger', 'text' => 'This person was not found. They may have been deleted.'];
    }

    /* Page texts: the saved row, or the column defaults of the table when nothing is saved yet. */
    if ($stHasTexts) {
        $row = st_rows($conn, "SELECT * FROM staff_page_content WHERE id = 1")[0] ?? null;
        if (!$row) {
            $row = [];
            $res = mysqli_query($conn, "SHOW COLUMNS FROM staff_page_content");
            while ($res && ($c = mysqli_fetch_assoc($res))) $row[$c['Field']] = (string)$c['Default'];
        }
        foreach ($ST_TEXTS as $key => $info) foreach (array_keys($ST_LANGS) as $l) $stTexts[$key . '_' . $l] = (string)($row[$key . '_' . $l] ?? '');
    }
}

$stMaxOrder = 0;
foreach ($stStaff as $s) $stMaxOrder = max($stMaxOrder, (int)$s['sort_order']);
$stForm = [
    'id' => $stEdit ? (int)$stEdit['id'] : 0,
    'name' => $stEdit ? (string)$stEdit['name'] : '',
    'role' => $stEdit ? (string)$stEdit['role'] : '',
    'phone' => $stEdit ? (string)$stEdit['phone'] : '',
    'sort_order' => $stEdit ? (string)(int)$stEdit['sort_order'] : (string)($stMaxOrder + 1),
    'status' => $stEdit ? (int)$stEdit['status'] : 1,
    'image' => $stEdit ? trim((string)$stEdit['image']) : '',
];
$old = $_SESSION['st_old'] ?? null;
unset($_SESSION['st_old']);
if ($old && (int)$old['id'] === $stForm['id']) {
    foreach (['name', 'role', 'phone', 'sort_order'] as $k) $stForm[$k] = (string)$old[$k];
    $stForm['status'] = (int)$old['status'];
}
$stShown = count(array_filter($stStaff, function ($s) { return (int)$s['status'] === 1; }));
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Staff</title>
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

  .st {
    --ink: #1c2230;
    --slate: #5d6677;
    --rule: #dde2ea;
    --board: #eef1f5;
    --paper: #fff;
    --maroon: #890c25;
    --maroon-ink: #6c0a1d;
    --ok: #1f7a4d;
    --warn: #b45309;
    --danger: #b42318;
    --serif: Georgia, "Times New Roman", Times, serif;
    max-width: 1280px;
    margin: 0 auto;
    color: var(--ink);
    font-size: 14.5px;
  }

  .st *,
  .st *::before,
  .st *::after {
    box-sizing: border-box;
  }

  .st :focus-visible {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  .st [hidden] {
    display: none !important;
  }

  .st-visually-hidden {
    position: absolute !important;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
  }

  /* page header */
  .st-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    padding: 6px 2px 22px;
    border-bottom: 1px solid var(--rule);
    margin-bottom: 22px;
  }

  .st-head h1 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 34px;
    line-height: 1.15;
    margin: 0 0 8px;
    letter-spacing: -.01em;
  }

  .st-head p {
    margin: 0;
    color: var(--slate);
    max-width: 64ch;
    line-height: 1.55;
  }

  .st-head-actions {
    display: flex;
    gap: 10px;
  }

  /* buttons */
  .st-btn {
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

  .st-btn:hover {
    text-decoration: none;
  }

  .st-btn.primary {
    background: var(--maroon);
    color: #fff;
  }

  .st-btn.primary:hover {
    background: var(--maroon-ink);
    color: #fff;
  }

  .st-btn.ghost {
    background: var(--paper);
    color: var(--ink);
    border-color: var(--rule);
  }

  .st-btn.ghost:hover {
    border-color: #b9c1cd;
    color: var(--ink);
  }

  .st-btn.quiet {
    color: var(--slate);
    padding: 0 12px;
  }

  .st-btn.quiet:hover {
    color: var(--ink);
    background: var(--board);
  }

  .st-btn.quiet.danger {
    background: transparent;
    color: var(--danger);
  }

  .st-btn.quiet.danger:hover {
    background: #fdf3f2;
  }

  .st-btn.danger {
    background: var(--danger);
    color: #fff;
  }

  .st-btn.danger:hover {
    background: #912018;
  }

  .st-btn.small {
    height: 36px;
    padding: 0 12px;
    font-size: 13.5px;
  }

  .st-icon {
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
    font-size: 13px;
  }

  .st-icon:hover {
    color: var(--ink);
    border-color: #b9c1cd;
  }

  .st-icon:disabled {
    opacity: .35;
    cursor: default;
  }

  .st-icon.off {
    color: var(--warn);
    border-color: #f0d9b5;
    background: #fdf8ef;
  }

  .st-icon.del:hover {
    color: var(--danger);
    border-color: #f1b6b0;
  }

  /* messages */
  .st-flash {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border-radius: 8px;
    padding: 12px 14px;
    margin: 0 0 20px;
    font-weight: 600;
    border: 1px solid;
  }

  .st-flash.ok {
    background: #f0f8f3;
    border-color: #b7dfc6;
    color: #17573a;
  }

  .st-flash.err {
    background: #fdf3f2;
    border-color: #f3c3bd;
    color: #912018;
  }

  .st-flash button {
    margin-left: auto;
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    color: inherit;
  }

  /* layout: directory and the form beside it */
  .st-desk {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 360px;
    gap: 22px;
    align-items: start;
  }

  .st-box {
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    padding: 20px 22px;
  }

  /* filters */
  .st-tools {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
    margin: 0 0 14px;
  }

  .st-input {
    width: 100%;
    height: 42px;
    border: 1px solid #cdd3dc;
    border-radius: 8px;
    background: #fff;
    color: var(--ink);
    font-size: 14.5px;
    padding: 0 12px;
  }

  .st-input:focus {
    outline: none;
    border-color: var(--maroon);
    box-shadow: 0 0 0 3px rgba(137, 12, 37, .10);
  }

  .st-input::placeholder {
    color: #a7afbb;
  }

  .st-tools select.st-input {
    width: auto;
    min-width: 200px;
    padding-right: 8px;
  }

  .st-search {
    position: relative;
    flex: 1;
    min-width: 200px;
  }

  .st-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #98a1b0;
    font-size: 13px;
    pointer-events: none;
  }

  .st-search .st-input {
    padding-left: 34px;
  }

  .st-count {
    margin: 0 0 0 4px;
    color: var(--slate);
    font-size: 13px;
    white-space: nowrap;
  }

  /* cards, like staff ID badges */
  .st-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 16px;
  }

  .st-card {
    display: flex;
    flex-direction: column;
    background: var(--paper);
    border: 1px solid var(--rule);
    border-radius: 12px;
    overflow: hidden;
    scroll-margin-top: 90px;
    transition: border-color .15s ease, box-shadow .15s ease;
  }

  .st-card:hover {
    border-color: #c6cdd8;
  }

  .st-card:target,
  .st-card.is-open {
    border-color: var(--maroon);
    box-shadow: 0 0 0 2px rgba(137, 12, 37, .15);
  }

  .st-photo {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    aspect-ratio: 4 / 4.4;
    background: var(--board);
    color: #98a1b0;
    font-size: 40px;
    overflow: hidden;
  }

  .st-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
    display: block;
  }

  .st-card.is-off .st-photo img {
    filter: grayscale(1);
    opacity: .55;
  }

  .st-pos {
    position: absolute;
    left: 10px;
    top: 10px;
    min-width: 28px;
    height: 28px;
    padding: 0 6px;
    border-radius: 999px;
    background: rgba(255, 255, 255, .94);
    color: var(--maroon);
    font-family: var(--serif);
    font-size: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .15);
  }

  .st-off-tag {
    position: absolute;
    right: 10px;
    top: 10px;
    padding: 3px 9px;
    border-radius: 999px;
    background: #fdf8ef;
    color: var(--warn);
    font-size: 12px;
    font-weight: 700;
    border: 1px solid #f0d9b5;
  }

  .st-card-b {
    padding: 12px 14px 8px;
    flex: 1;
  }

  .st-card-b h3 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 17px;
    line-height: 1.3;
    margin: 0;
  }

  .st-card-b h3 a {
    color: var(--ink);
    text-decoration: none;
  }

  .st-card-b h3 a:hover {
    color: var(--maroon);
    text-decoration: underline;
  }

  .st-role {
    margin: 3px 0 0;
    color: var(--maroon);
    font-weight: 700;
    font-size: 13px;
  }

  .st-phone {
    margin: 6px 0 0;
    color: var(--slate);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
  }

  .st-phone i {
    font-size: 11px;
    margin-right: 4px;
    color: #98a1b0;
  }

  .st-card-f {
    display: flex;
    gap: 5px;
    align-items: center;
    padding: 8px 12px 12px;
  }

  .st-card-f form {
    display: inline-flex;
    gap: 4px;
    margin: 0;
  }

  .st-move {
    padding-right: 5px;
    margin-right: auto !important;
    border-right: 1px solid var(--rule);
  }

  .st-card-f .del {
    margin-left: auto;
  }

  .st-empty {
    padding: 46px 16px 40px;
    text-align: center;
    color: var(--slate);
    line-height: 1.6;
    background: var(--paper);
    border: 1px dashed #cdd3dc;
    border-radius: 12px;
  }

  .st-empty.small {
    padding: 28px 16px;
    margin-top: 12px;
  }

  .st-empty i {
    display: block;
    font-size: 28px;
    color: #b6bdc9;
    margin-bottom: 12px;
  }

  .st-empty b {
    display: block;
    color: var(--ink);
    font-size: 16px;
    margin-bottom: 4px;
  }

  /* form */
  .st-side {
    position: sticky;
    top: 90px;
  }

  .st-editor {
    scroll-margin-top: 90px;
  }

  .st-editor-h {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin: 0 0 16px;
  }

  .st-editor-h h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0;
  }

  .st-field {
    margin: 0 0 16px;
  }

  .st .st-label {
    display: block;
    font-weight: 700;
    font-size: 13px;
    margin: 0 0 6px;
    color: var(--ink);
  }

  .st .req {
    color: var(--danger);
  }

  .st-help {
    margin: 6px 0 0;
    color: var(--slate);
    font-size: 12.5px;
    line-height: 1.5;
  }

  .st-grid-2 {
    display: grid;
    grid-template-columns: 100px minmax(0, 1fr);
    gap: 14px;
  }

  .st-grid-2 .st-field {
    margin-bottom: 0;
  }

  .st-editor-f {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid var(--rule);
  }

  .st-file {
    display: grid;
    grid-template-columns: 104px minmax(0, 1fr);
    gap: 14px;
    align-items: start;
    padding: 12px;
    border: 1px solid var(--rule);
    border-radius: 10px;
    margin: 0 0 18px;
  }

  .st-file.is-new {
    border-color: #9cc9b3;
    background: #f6fbf8;
  }

  .st-file-thumb {
    width: 104px;
    aspect-ratio: 4 / 4.4;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: var(--board);
    color: #98a1b0;
    font-size: 30px;
    border: 1px dashed #c6cdd8;
  }

  .st-file.has-file .st-file-thumb {
    border-style: solid;
    border-color: var(--rule);
  }

  .st-file-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
    display: block;
  }

  .st .st-file-body .st-label {
    margin-bottom: 2px;
  }

  .st-file-name {
    display: block;
    color: var(--slate);
    font-size: 12.5px;
    overflow-wrap: anywhere;
  }

  .st-file.is-new .st-file-name {
    color: var(--ok);
    font-weight: 600;
  }

  .st-file-error {
    margin: 6px 0 0;
    color: var(--danger);
    font-size: 12.5px;
    font-weight: 600;
  }

  .st-file-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    margin-top: 10px;
  }

  .st-file-pick {
    position: relative;
  }

  .st-file-pick input[type=file] {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
    font-size: 0;
  }

  .st-file-pick:focus-within {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  .st .st-switch {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    height: 42px;
    margin: 0;
    cursor: pointer;
    font-weight: 700;
  }

  .st-switch input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
  }

  .st-switch .track {
    width: 42px;
    height: 24px;
    border-radius: 999px;
    background: #c5ccd6;
    position: relative;
    transition: background-color .15s ease;
    flex: none;
  }

  .st-switch .track::after {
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

  .st-switch input:checked + .track {
    background: var(--ok);
  }

  .st-switch input:checked + .track::after {
    transform: translateX(18px);
  }

  .st-switch input:focus-visible + .track {
    outline: 2px solid var(--maroon);
    outline-offset: 2px;
  }

  .st-switch input:checked ~ span:last-child {
    color: var(--ok);
  }

  .st-switch input:not(:checked) ~ span:last-child {
    color: var(--warn);
  }

  /* page texts */
  .st-texts {
    margin-top: 26px;
    scroll-margin-top: 90px;
  }

  .st-texts-h {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    flex-wrap: wrap;
    margin: 0 0 14px;
  }

  .st-texts-h h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 4px;
  }

  .st-texts-h p {
    margin: 0;
    color: var(--slate);
    font-size: 13.5px;
  }

  .st-table-wrap {
    overflow-x: auto;
  }

  .st-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 620px;
  }

  .st-table th {
    font-size: 12.5px;
    font-weight: 700;
    color: var(--slate);
    text-align: left;
    padding: 8px 10px 8px 0;
    white-space: nowrap;
  }

  .st-table tbody th {
    color: var(--ink);
    font-size: 13.5px;
    width: 110px;
  }

  .st-table td {
    padding: 5px 10px 5px 0;
  }

  .st-table tbody tr + tr th,
  .st-table tbody tr + tr td {
    border-top: 1px solid #edf0f4;
  }

  /* delete dialog */
  .st-dialog {
    border: 0;
    border-radius: 12px;
    padding: 24px;
    width: min(460px, calc(100% - 32px));
    box-shadow: 0 24px 60px rgba(18, 22, 32, .25);
    color: var(--ink);
  }

  .st-dialog::backdrop {
    background: rgba(18, 22, 32, .42);
  }

  .st-dialog h2 {
    font-family: var(--serif);
    font-weight: 400;
    font-size: 22px;
    margin: 0 0 8px;
  }

  .st-dialog p {
    color: var(--slate);
    margin: 0 0 6px;
    line-height: 1.55;
  }

  .st-dialog .what {
    font-family: var(--serif);
    font-size: 17px;
    color: var(--ink);
    margin: 10px 0 14px;
  }

  .st-dialog-f {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
  }

  @media (max-width: 1100px) {
    .st-desk {
      grid-template-columns: 1fr;
    }

    .st-side {
      position: static;
    }

    .st-desk.is-editing .st-side {
      order: -1;
    }
  }

  @media (max-width: 560px) {
    .st-grid {
      grid-template-columns: 1fr;
      gap: 10px;
    }

    .st-tools select.st-input {
      width: 100%;
    }

    .st-card {
      display: grid;
      grid-template-columns: 104px minmax(0, 1fr);
    }

    .st-photo {
      grid-row: 1 / span 2;
      aspect-ratio: auto;
      min-height: 130px;
    }

    .st-pos {
      left: 6px;
      top: 6px;
      min-width: 24px;
      height: 24px;
      font-size: 12.5px;
    }

    .st-off-tag {
      left: 6px;
      right: auto;
      top: auto;
      bottom: 6px;
    }

    .st-card-b {
      padding: 12px 12px 4px;
    }

    .st-card-f {
      padding: 6px 12px 12px;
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
          <div class="st">

            <header class="st-head">
              <div>
                <h1><i class="fa-solid fa-clipboard-user"></i> Staff</h1>
                <p>The administrative and academic support staff on the website, in the order shown here. Click a card to edit it.</p>
              </div>
              <?php if (!$stDbError): ?>
                <div class="st-head-actions">
                  <a class="st-btn primary" href="<?= st_e($ST_PAGE) ?>?new=1#st-editor"><i class="fa-solid fa-user-plus"></i> Add a person</a>
                </div>
              <?php endif; ?>
            </header>

            <?php if ($stFlash): ?>
              <div class="st-flash <?= $stFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $stFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= st_e($stFlash['text']) ?></span>
                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
              </div>
            <?php endif; ?>

            <?php if ($stDbError): ?>
              <div class="st-flash err"><i class="fa-solid fa-database"></i> <span><?= st_e($stDbError) ?></span></div>
            <?php else: ?>

            <div class="st-desk<?= $stEdit || isset($_GET['new']) ? ' is-editing' : '' ?>">

              <!-- ===== Directory ===== -->
              <section class="st-list" id="st-list" aria-label="Staff">
                <div class="st-tools">
                  <label class="st-visually-hidden" for="stRole">Role</label>
                  <select id="stRole" class="st-input" data-st-role>
                    <option value="">Every role (<?= count($stStaff) ?>)</option>
                    <?php foreach ($stRoles as $role => $n): ?>
                      <option value="<?= st_e($role) ?>"><?= st_e($role) ?> (<?= (int)$n ?>)</option>
                    <?php endforeach; ?>
                  </select>
                  <div class="st-search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <label class="st-visually-hidden" for="stSearch">Search staff</label>
                    <input type="search" id="stSearch" class="st-input" placeholder="Search name, role or phone" autocomplete="off" data-st-search>
                  </div>
                  <p class="st-count" data-st-count aria-live="polite">
                    <?= count($stStaff) ?> <?= count($stStaff) === 1 ? 'person' : 'people' ?><?= $stShown !== count($stStaff) ? ', ' . (count($stStaff) - $stShown) . ' hidden' : '' ?>
                  </p>
                </div>

                <?php if (!$stStaff): ?>
                  <div class="st-empty">
                    <i class="fa-regular fa-id-badge" aria-hidden="true"></i>
                    <b>No staff yet</b>
                    Add the first person with the form on the right.
                  </div>
                <?php else: ?>
                  <div class="st-grid">
                    <?php foreach ($stStaff as $i => $s):
                      $on = (int)$s['status'] === 1;
                      $open = $stEdit && (int)$stEdit['id'] === (int)$s['id'];
                    ?>
                      <article class="st-card<?= $on ? '' : ' is-off' ?><?= $open ? ' is-open' : '' ?>" id="person-<?= (int)$s['id'] ?>" data-st-card
                               data-role="<?= st_e($s['role']) ?>" data-search="<?= st_e(strtolower($s['name'] . ' ' . $s['role'] . ' ' . $s['phone'])) ?>">
                        <a class="st-photo" href="<?= st_e($ST_PAGE) ?>?edit=<?= (int)$s['id'] ?>#st-editor" aria-label="Edit <?= st_e($s['name']) ?>">
                          <?php if (trim((string)$s['image']) !== ''): ?>
                            <img src="<?= st_e(st_src($s['image'])) ?>" alt="" loading="lazy">
                          <?php else: ?>
                            <i class="fa-regular fa-user" aria-hidden="true"></i>
                          <?php endif; ?>
                          <span class="st-pos" title="Position on the website"><?= $i + 1 ?></span>
                          <?php if (!$on): ?><span class="st-off-tag"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Hidden</span><?php endif; ?>
                        </a>
                        <div class="st-card-b">
                          <h3><a href="<?= st_e($ST_PAGE) ?>?edit=<?= (int)$s['id'] ?>#st-editor"><?= st_e($s['name']) ?></a></h3>
                          <p class="st-role"><?= st_e($s['role']) ?></p>
                          <p class="st-phone"><i class="fa-solid fa-phone" aria-hidden="true"></i> <?= st_e($s['phone']) ?></p>
                        </div>
                        <div class="st-card-f">
                          <form method="post" class="st-move">
                            <?= st_csrf_field() ?>
                            <input type="hidden" name="action" value="move">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button type="submit" name="dir" value="up" class="st-icon" title="Move earlier" aria-label="Move <?= st_e($s['name']) ?> earlier"<?= $i === 0 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-left"></i></button>
                            <button type="submit" name="dir" value="down" class="st-icon" title="Move later" aria-label="Move <?= st_e($s['name']) ?> later"<?= $i === count($stStaff) - 1 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-right"></i></button>
                          </form>
                          <form method="post">
                            <?= st_csrf_field() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button type="submit" class="st-icon<?= $on ? '' : ' off' ?>" title="<?= $on ? 'Hide on the website' : 'Show on the website' ?>" aria-label="<?= $on ? 'Hide' : 'Show' ?> <?= st_e($s['name']) ?> on the website"><i class="fa-regular <?= $on ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
                          </form>
                          <button type="button" class="st-icon del" title="Delete" aria-label="Delete <?= st_e($s['name']) ?>" data-st-delete="<?= (int)$s['id'] ?>" data-st-name="<?= st_e($s['name']) ?>"><i class="fa-solid fa-trash"></i></button>
                        </div>
                      </article>
                    <?php endforeach; ?>
                  </div>
                  <div class="st-empty small" data-st-nomatch hidden>
                    <b>Nobody matches</b>
                    Try another role or search.
                  </div>
                <?php endif; ?>
              </section>

              <!-- ===== Add / edit one person ===== -->
              <aside class="st-side">
                <form method="post" enctype="multipart/form-data" class="st-box st-editor" id="st-editor" data-st-editor>
                  <?= st_csrf_field() ?>
                  <input type="hidden" name="action" value="save">
                  <input type="hidden" name="id" value="<?= (int)$stForm['id'] ?>">

                  <div class="st-editor-h">
                    <h2><?= $stEdit ? 'Edit person' : 'Add a person' ?></h2>
                    <?php if ($stEdit): ?><a class="st-btn quiet small" href="<?= st_e($ST_PAGE) ?>#person-<?= (int)$stEdit['id'] ?>">Close</a><?php endif; ?>
                  </div>

                  <div class="st-file<?= $stForm['image'] !== '' ? ' has-file' : '' ?>" data-st-file data-current="<?= st_e(st_src($stForm['image'])) ?>" data-current-name="<?= st_e($stForm['image'] !== '' ? basename($stForm['image']) : '') ?>">
                    <div class="st-file-thumb" data-st-thumb aria-hidden="true">
                      <?php if ($stForm['image'] !== ''): ?><img src="<?= st_e(st_src($stForm['image'])) ?>" alt=""><?php else: ?><i class="fa-regular fa-user"></i><?php endif; ?>
                    </div>
                    <div class="st-file-body">
                      <label class="st-label" for="stPhoto">Photo<?= $stEdit ? '' : ' <span class="req">*</span>' ?></label>
                      <span class="st-file-name" data-st-filename><?= $stForm['image'] !== '' ? st_e(basename($stForm['image'])) : 'No photo yet' ?></span>
                      <p class="st-help">JPG, PNG or WEBP, up to 5 MB. A portrait photo, taller than it is wide, fills the card best.</p>
                      <p class="st-file-error" data-st-error role="alert" hidden></p>
                      <div class="st-file-actions">
                        <span class="st-btn ghost small st-file-pick">
                          <input type="file" id="stPhoto" name="image" accept="image/jpeg,image/png,image/webp" data-st-input<?= $stEdit ? '' : ' required' ?>>
                          <i class="fa-solid fa-arrow-up-from-bracket"></i> <span data-st-pick-text><?= $stForm['image'] !== '' ? 'Replace photo' : 'Choose photo' ?></span>
                        </span>
                        <button type="button" class="st-btn quiet small" data-st-undo hidden>Cancel</button>
                      </div>
                    </div>
                  </div>

                  <div class="st-field">
                    <label class="st-label" for="stName">Name <span class="req">*</span></label>
                    <input type="text" class="st-input" id="stName" name="name" maxlength="150" required value="<?= st_e($stForm['name']) ?>" placeholder="Michael Thompson">
                  </div>
                  <div class="st-field">
                    <label class="st-label" for="stRoleInput">Role <span class="req">*</span></label>
                    <input type="text" class="st-input" id="stRoleInput" name="role" maxlength="150" required value="<?= st_e($stForm['role']) ?>" placeholder="Office Assistant" list="stRoleList" autocomplete="off">
                    <datalist id="stRoleList">
                      <?php foreach (array_keys($stRoles) as $role): ?><option value="<?= st_e($role) ?>"></option><?php endforeach; ?>
                    </datalist>
                    <p class="st-help">Pick a role that is already used so people with the same job are filtered together.</p>
                  </div>
                  <div class="st-field">
                    <label class="st-label" for="stPhone">Phone <span class="req">*</span></label>
                    <input type="tel" class="st-input" id="stPhone" name="phone" maxlength="50" required value="<?= st_e($stForm['phone']) ?>" placeholder="+1 415-782-3412">
                  </div>
                  <div class="st-grid-2">
                    <div class="st-field">
                      <label class="st-label" for="stOrder">Order</label>
                      <input type="number" class="st-input" id="stOrder" name="sort_order" step="1" value="<?= st_e($stForm['sort_order']) ?>">
                    </div>
                    <div class="st-field">
                      <span class="st-label">On the website</span>
                      <label class="st-switch">
                        <input type="checkbox" name="status" value="1"<?= $stForm['status'] ? ' checked' : '' ?> data-st-status>
                        <span class="track" aria-hidden="true"></span>
                        <span data-st-status-text><?= $stForm['status'] ? 'Shown' : 'Hidden' ?></span>
                      </label>
                    </div>
                  </div>
                  <p class="st-help">Lower numbers come first. The arrows on each card change the order too.</p>

                  <div class="st-editor-f">
                    <button type="submit" class="st-btn primary"><i class="fa-solid fa-floppy-disk"></i> <?= $stEdit ? 'Save changes' : 'Add person' ?></button>
                    <?php if ($stEdit): ?>
                      <button type="button" class="st-btn quiet danger" data-st-delete="<?= (int)$stEdit['id'] ?>" data-st-name="<?= st_e($stEdit['name']) ?>"><i class="fa-solid fa-trash"></i> Delete</button>
                    <?php endif; ?>
                  </div>
                </form>
              </aside>
            </div>

            <!-- ===== Texts on the staff page ===== -->
            <?php if ($stHasTexts): ?>
            <form method="post" class="st-box st-texts" id="st-texts">
              <?= st_csrf_field() ?>
              <input type="hidden" name="action" value="texts">
              <div class="st-texts-h">
                <div>
                  <h2>Texts on the staff page</h2>
                  <p>The heading above the staff cards and the button that shows more people. Write every language.</p>
                </div>
                <button type="submit" class="st-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save texts</button>
              </div>
              <div class="st-table-wrap">
                <table class="st-table">
                  <thead>
                    <tr>
                      <th scope="col">Language</th>
                      <?php foreach ($ST_TEXTS as $info): ?><th scope="col"><?= st_e($info[0]) ?></th><?php endforeach; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($ST_LANGS as $l => $lname): ?>
                      <tr>
                        <th scope="row"><?= st_e($lname) ?></th>
                        <?php foreach ($ST_TEXTS as $key => $info): ?>
                          <td>
                            <input type="text" class="st-input" name="<?= $key . '_' . $l ?>" maxlength="<?= (int)$info[1] ?>" required
                                   value="<?= st_e($stTexts[$key . '_' . $l]) ?>" aria-label="<?= st_e($info[0] . ', ' . $lname) ?>"
                                   placeholder="<?= st_e($l === 'en' ? $info[2] : $stTexts[$key . '_en']) ?>">
                          </td>
                        <?php endforeach; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </form>
            <?php endif; ?>

            <form method="post" id="stDeleteOne">
              <?= st_csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="">
            </form>
            <dialog class="st-dialog" id="stConfirm" aria-labelledby="stConfirmTitle">
              <h2 id="stConfirmTitle">Delete this person?</h2>
              <p class="what" data-st-what></p>
              <p>They are removed from the staff page together with their photo. To take them off the website for a while, hide them instead.</p>
              <div class="st-dialog-f">
                <button type="button" class="st-btn quiet" data-st-cancel>Cancel</button>
                <button type="button" class="st-btn danger" data-st-ok><i class="fa-solid fa-trash"></i> Delete</button>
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

  <?php if (!$stDbError): ?>
  <script>
    /* Staff admin: filters, photo preview, delete dialog */
    (function () {
      "use strict";

      /* ---------- filter by role and search ---------- */
      const roleSel = document.querySelector("[data-st-role]");
      const search = document.querySelector("[data-st-search]");
      const cards = Array.from(document.querySelectorAll("[data-st-card]"));
      const count = document.querySelector("[data-st-count]");
      const noMatch = document.querySelector("[data-st-nomatch]");
      const countText = count ? count.textContent.trim() : "";
      function filter() {
        const role = roleSel ? roleSel.value : "";
        const q = search ? search.value.trim().toLowerCase() : "";
        let n = 0;
        cards.forEach(c => {
          const show = (!role || c.dataset.role === role) && (!q || c.dataset.search.includes(q));
          c.hidden = !show;
          if (show) n++;
        });
        if (noMatch) noMatch.hidden = n > 0 || !cards.length;
        if (count) count.textContent = role || q ? n + " of " + cards.length + " shown" : countText;
      }
      if (roleSel) roleSel.addEventListener("change", filter);
      if (search) search.addEventListener("input", filter);
      window.addEventListener("pageshow", filter);

      /* ---------- photo ---------- */
      const box = document.querySelector("[data-st-file]");
      if (box) {
        const input = box.querySelector("[data-st-input]");
        const undo = box.querySelector("[data-st-undo]");
        const thumb = box.querySelector("[data-st-thumb]");
        const name = box.querySelector("[data-st-filename]");
        const pick = box.querySelector("[data-st-pick-text]");
        const error = box.querySelector("[data-st-error]");
        const current = box.dataset.current || "";
        const currentName = box.dataset.currentName || "";
        const TYPES = ["image/jpeg", "image/png", "image/webp"];
        let url = "";
        function paint() {
          const f = input.files && input.files[0];
          if (url) { URL.revokeObjectURL(url); url = ""; }
          if (f) url = URL.createObjectURL(f);
          const src = f ? url : current;
          thumb.textContent = "";
          if (src) { const img = document.createElement("img"); img.src = src; img.alt = ""; thumb.appendChild(img); }
          else { const i = document.createElement("i"); i.className = "fa-regular fa-user"; thumb.appendChild(i); }
          box.classList.toggle("is-new", !!f);
          box.classList.toggle("has-file", !!src);
          name.textContent = f ? f.name : (currentName || "No photo yet");
          pick.textContent = f || current ? "Replace photo" : "Choose photo";
          undo.hidden = !f;
        }
        const showError = msg => { error.textContent = msg; error.hidden = !msg; };
        input.addEventListener("change", () => {
          const f = input.files && input.files[0];
          showError("");
          if (f && !TYPES.includes(f.type)) { showError("Choose a JPG, PNG or WEBP photo."); input.value = ""; }
          else if (f && f.size > 5 * 1024 * 1024) { showError("This photo is larger than 5 MB. Choose a smaller one."); input.value = ""; }
          paint();
        });
        undo.addEventListener("click", () => { input.value = ""; showError(""); paint(); input.focus(); });
        paint();
      }

      /* ---------- shown / hidden switch ---------- */
      const status = document.querySelector("[data-st-status]");
      const statusText = document.querySelector("[data-st-status-text]");
      if (status) status.addEventListener("change", () => { statusText.textContent = status.checked ? "Shown" : "Hidden"; });

      /* ---------- delete dialog ---------- */
      const dialog = document.getElementById("stConfirm");
      const form = document.getElementById("stDeleteOne");
      if (!dialog || !form) return;
      const what = dialog.querySelector("[data-st-what]");
      const ok = dialog.querySelector("[data-st-ok]");
      let opener = null;
      document.querySelectorAll("[data-st-delete]").forEach(btn => btn.addEventListener("click", () => {
        what.textContent = btn.dataset.stName;
        form.elements.id.value = btn.dataset.stDelete;
        opener = btn;
        if (typeof dialog.showModal === "function") {
          dialog.showModal();
          dialog.querySelector("[data-st-cancel]").focus();
        } else if (window.confirm("Delete " + btn.dataset.stName + "?")) {
          form.submit();
        }
      }));
      ok.addEventListener("click", () => { ok.disabled = true; form.submit(); });
      dialog.querySelector("[data-st-cancel]").addEventListener("click", () => dialog.close());
      dialog.addEventListener("click", e => { if (e.target === dialog) dialog.close(); });
      dialog.addEventListener("close", () => { ok.disabled = false; if (opener) opener.focus(); });
    })();
  </script>
  <?php endif; ?>
</body>

</html>