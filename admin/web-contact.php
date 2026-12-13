<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

mysqli_set_charset($conn, "utf8mb4");

/* Contact page */
$CT_PAGE = 'web-contact.php';
$CT_UPLOAD_DIR = dirname(__DIR__) . '/uploads/contact/';
$CT_UPLOAD_WEB = 'uploads/contact/';
$CT_DEFAULT_CAMPUS_IMAGE = 'assets/images/contact/01.jpg';
$CT_LANGS = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

/* Contact item types: key => [name, icon, fields shown (column => label, placeholder)] */
$CT_TYPES = [
    'address' => ['Address', 'fa-location-dot', [
        'title' => ['First line', '400 Broome St, New York,'],
        'subtitle' => ['Second line', 'NY 10013, USA'],
    ]],
    'phone' => ['Phone', 'fa-phone', [
        'title' => ['Phone number', '+44 20 4154 2541'],
        'extra' => ['Second phone number', '+44 20 4154 2542'],
    ]],
    'hours' => ['Office hours', 'fa-clock', [
        'title' => ['First line', 'Mon-Fri: 9 AM - 6 PM'],
        'subtitle' => ['Second line', 'Saturday: 9 AM - 4 PM'],
    ]],
];

/* The two headings on the contact page */
$CT_HEADINGS = [
    'general_contact_information' => ['Heading above the address, phone and hours boxes', 'General Contact Information'],
    'other_campus_contacts' => ['Heading above the campus cards', 'Other Campus Contacts'],
];

/* ---------- Helpers ---------- */
function ct_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function ct_csrf()
{
    if (empty($_SESSION['ct_csrf'])) {
        $_SESSION['ct_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['ct_csrf'];
}

function ct_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . ct_e(ct_csrf()) . '">';
}

function ct_flash($type, $text)
{
    $_SESSION['ct_flash'] = ['type' => $type, 'text' => $text];
}

function ct_back($query = '', $anchor = '')
{
    global $CT_PAGE;
    header('Location: ' . $CT_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function ct_rows($conn, $sql, $types = '', array $params = [])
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

function ct_exec($conn, $sql, $types = '', array $params = [])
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

function ct_len($v)
{
    return function_exists('mb_strlen') ? mb_strlen((string)$v, 'UTF-8') : strlen((string)$v);
}

function ct_line($v)
{
    return preg_replace('/\s+/u', ' ', trim((string)$v));
}

/* Paths are stored relative to the website root; the admin lives one folder deeper. */
function ct_src($path)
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

/* Typed values are kept when the server says no, so nothing has to be written twice. */
function ct_fail_keep($form, $text, $id)
{
    $keep = [];
    foreach ($_POST as $k => $v) {
        if (is_string($v) && $k !== 'csrf') {
            $keep[$k] = $v;
        }
    }
    $_SESSION['ct_old'] = ['form' => $form, 'id' => $id, 'values' => $keep];
    ct_flash('danger', $text);
    if ($form === 'contact') {
        ct_back($id > 0 ? 'edit_contact=' . $id : '', 'ct-general');
    }
    ct_back($id > 0 ? 'edit_campus=' . $id : '', 'ct-campus');
}

/* Saves the uploaded campus picture. Returns the stored path, '' when no file was chosen, or sets $error. */
function ct_upload($input, &$error)
{
    global $CT_UPLOAD_DIR, $CT_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $f = $_FILES[$input];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The picture is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
        return '';
    }
    if ($f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 5 * 1024 * 1024) {
        $error = 'The picture is larger than 5 MB.';
        return '';
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'The upload did not finish.';
        return '';
    }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) {
        $error = 'Only JPG, PNG or WEBP pictures can be used.';
        return '';
    }

    if (!is_dir($CT_UPLOAD_DIR)) {
        @mkdir($CT_UPLOAD_DIR, 0755, true);
    }
    if (!is_dir($CT_UPLOAD_DIR) || !is_writable($CT_UPLOAD_DIR)) {
        $error = 'The folder ' . $CT_UPLOAD_WEB . ' cannot be written to.';
        return '';
    }
    $name = time() . '_' . bin2hex(random_bytes(4)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], $CT_UPLOAD_DIR . $name)) {
        $error = 'The picture could not be saved on the server.';
        return '';
    }
    return $CT_UPLOAD_WEB . $name;
}

/* Removes an uploaded campus picture when no campus uses it any more (only files in uploads/contact/). */
function ct_delete_upload($conn, $path)
{
    global $CT_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $CT_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) {
        return;
    }
    if (ct_rows($conn, "SELECT id FROM campus_contacts WHERE image = ? LIMIT 1", 's', [$path])) {
        return;
    }
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) {
        @unlink($disk);
    }
}

/* ---------- Database check ---------- */
$ctHasInfo = (bool)@mysqli_query($conn, "SELECT id, type, title, subtitle, extra, sort_order FROM contact_info LIMIT 1");
$ctHasCampus = (bool)@mysqli_query($conn, "SELECT id, title, address, phone, email, image FROM campus_contacts LIMIT 1");
$ctHasHeadings = (bool)@mysqli_query($conn, "SELECT heading_key, en, bn, fr, es, ru FROM contact_page_headings LIMIT 1");

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        ct_flash('danger', 'The picture is larger than the server allows (' . ini_get('post_max_size') . '). Choose a smaller picture.');
        ct_back('', 'ct-campus');
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(ct_csrf(), $_POST['csrf'])) {
        ct_flash('danger', 'Your session expired. Please try again.');
        ct_back();
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- general contact information: add / edit ----- */
        case 'contact_save':
            if (!$ctHasInfo) {
                ct_flash('danger', 'The table contact_info was not found in the database.');
                ct_back();
            }
            if ($id > 0 && !ct_rows($conn, "SELECT id FROM contact_info WHERE id = ?", 'i', [$id])) {
                ct_flash('danger', 'This item was deleted in the meantime.');
                ct_back('', 'ct-general');
            }
            $type = (string)($_POST['type'] ?? '');
            if (!isset($CT_TYPES[$type])) {
                ct_fail_keep('contact', 'Choose what this box shows: address, phone or office hours.', $id);
            }
            $title = ct_line($_POST['title'] ?? '');
            $subtitle = ct_line($_POST['subtitle'] ?? '');
            $extra = ct_line($_POST['extra'] ?? '');
            if ($title === '') {
                ct_fail_keep('contact', 'Write the ' . strtolower($CT_TYPES[$type][2]['title'][0]) . '.', $id);
            }
            foreach ([$title, $subtitle, $extra] as $v) {
                if (ct_len($v) > 255) {
                    ct_fail_keep('contact', 'Each line can be at most 255 characters.', $id);
                }
            }

            if ($id > 0) {
                $ok = ct_exec($conn, "UPDATE contact_info SET type = ?, title = ?, subtitle = ?, extra = ? WHERE id = ?", 'ssssi', [$type, $title, $subtitle, $extra, $id]);
                $newId = $id;
            } else {
                $r = ct_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM contact_info");
                $ok = ct_exec($conn, "INSERT INTO contact_info (type, title, subtitle, extra, sort_order) VALUES (?, ?, ?, ?, ?)", 'ssssi',
                    [$type, $title, $subtitle, $extra, (int)($r[0]['n'] ?? 1)]);
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                ct_fail_keep('contact', 'The item could not be saved. Try again.', $id);
            }
            ct_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $CT_TYPES[$type][0] . ', ' . $title);
            ct_back('', 'info-' . $newId);

        /* ----- general contact information: move ----- */
        case 'contact_move':
            $ids = array_map('intval', array_column(ct_rows($conn, "SELECT id FROM contact_info ORDER BY sort_order ASC, id ASC"), 'id'));
            $pos = array_search($id, $ids, true);
            $to = ($_POST['dir'] ?? '') === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && $to >= 0 && $to < count($ids)) {
                [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                foreach ($ids as $i => $rid) {
                    ct_exec($conn, "UPDATE contact_info SET sort_order = ? WHERE id = ?", 'ii', [$i + 1, $rid]);
                }
            }
            ct_back('', 'info-' . $id);

        /* ----- general contact information: delete ----- */
        case 'contact_delete':
            $row = ct_rows($conn, "SELECT type, title FROM contact_info WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && ct_exec($conn, "DELETE FROM contact_info WHERE id = ?", 'i', [$id]);
            ct_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . ($CT_TYPES[$row['type']][0] ?? 'Item') . ', ' . $row['title'] : 'The item could not be deleted. It may already be gone.');
            ct_back('', 'ct-general');

        /* ----- campus contacts: add / edit ----- */
        case 'campus_save':
            if (!$ctHasCampus) {
                ct_flash('danger', 'The table campus_contacts was not found in the database.');
                ct_back();
            }
            $old = null;
            if ($id > 0) {
                $old = ct_rows($conn, "SELECT image FROM campus_contacts WHERE id = ?", 'i', [$id])[0] ?? null;
                if (!$old) {
                    ct_flash('danger', 'This campus was deleted in the meantime.');
                    ct_back('', 'ct-campus');
                }
            }
            $title = ct_line($_POST['title'] ?? '');
            $address = trim(str_replace("\r\n", "\n", (string)($_POST['address'] ?? '')));
            $phone = ct_line($_POST['phone'] ?? '');
            $email = trim((string)($_POST['email'] ?? ''));
            if ($title === '') {
                ct_fail_keep('campus', 'Write the campus name.', $id);
            }
            if ($address === '') {
                ct_fail_keep('campus', 'Write the campus address.', $id);
            }
            if (ct_len($title) > 100 || ct_len($phone) > 100 || ct_len($email) > 100) {
                ct_fail_keep('campus', 'The name, phone and email can be at most 100 characters each.', $id);
            }
            if ($phone !== '' && !preg_match('/^[0-9+()\-.\s\/x]+$/i', $phone)) {
                ct_fail_keep('campus', 'The phone number can only have digits, spaces and + ( ) - .', $id);
            }
            if ($email !== '' && !preg_match('/^[^\s@<>"]+@[^\s@<>"]+$/', $email)) {
                ct_fail_keep('campus', 'The email address does not look right.', $id);
            }

            $photo = ct_upload('image', $upErr);
            if ($upErr !== '') {
                ct_fail_keep('campus', 'Picture: ' . $upErr . ' Your text is kept; choose the picture again.', $id);
            }
            $image = $photo !== '' ? $photo : ($old ? (string)$old['image'] : $CT_DEFAULT_CAMPUS_IMAGE);

            if ($id > 0) {
                $ok = ct_exec($conn, "UPDATE campus_contacts SET title = ?, address = ?, phone = ?, email = ?, image = ? WHERE id = ?", 'sssssi',
                    [$title, $address, $phone, $email, $image, $id]);
                $newId = $id;
            } else {
                $ok = ct_exec($conn, "INSERT INTO campus_contacts (title, address, phone, email, image) VALUES (?, ?, ?, ?, ?)", 'sssss',
                    [$title, $address, $phone, $email, $image]);
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                if ($photo !== '') {
                    ct_delete_upload($conn, $photo);
                }
                ct_fail_keep('campus', 'The campus could not be saved. Try again.', $id);
            }
            if ($old && $photo !== '' && $old['image'] !== $photo) {
                ct_delete_upload($conn, $old['image']);
            }
            ct_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $title . ($photo === '' && !$old ? ' (with the default picture)' : ''));
            ct_back('', 'campus-' . $newId);

        /* ----- campus contacts: delete ----- */
        case 'campus_delete':
            $row = ct_rows($conn, "SELECT title, image FROM campus_contacts WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && ct_exec($conn, "DELETE FROM campus_contacts WHERE id = ?", 'i', [$id]);
            if ($ok) {
                ct_delete_upload($conn, $row['image']);
            }
            ct_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . $row['title'] : 'The campus could not be deleted. It may already be gone.');
            ct_back('', 'ct-campus');

        /* ----- the two headings in five languages ----- */
        case 'headings':
            if (!$ctHasHeadings) {
                ct_flash('danger', 'The table contact_page_headings was not found in the database.');
                ct_back();
            }
            $save = [];
            foreach ($CT_HEADINGS as $key => $info) {
                foreach ($CT_LANGS as $l => $lname) {
                    $v = ct_line($_POST[$key . '_' . $l] ?? '');
                    if ($v === '') {
                        ct_flash('danger', $info[1] . ' (' . $lname . ') is empty. Write it in every language.');
                        ct_back('', 'ct-headings');
                    }
                    if (ct_len($v) > 255) {
                        ct_flash('danger', $info[1] . ' (' . $lname . ') can be at most 255 characters.');
                        ct_back('', 'ct-headings');
                    }
                    $save[$key][$l] = $v;
                }
            }
            $ok = true;
            foreach ($save as $key => $v) {
                $ok = ct_exec($conn, "INSERT INTO contact_page_headings (heading_key, en, bn, fr, es, ru) VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE en = VALUES(en), bn = VALUES(bn), fr = VALUES(fr), es = VALUES(es), ru = VALUES(ru)", 'ssssss',
                    [$key, $v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru']]) && $ok;
            }
            ct_flash($ok ? 'success' : 'danger', $ok ? 'Headings saved.' : 'The headings could not be saved. Try again.');
            ct_back('', 'ct-headings');

        default:
            ct_flash('danger', 'Unknown action.');
            ct_back();
    }
}

/* ---------- Load ---------- */
$ctFlash = $_SESSION['ct_flash'] ?? null;
unset($_SESSION['ct_flash']);
$ctOld = $_SESSION['ct_old'] ?? null;
unset($_SESSION['ct_old']);

$ctInfo = [];
if ($ctHasInfo) {
    $res = mysqli_query($conn, "SELECT id, type, title, subtitle, extra, sort_order FROM contact_info ORDER BY sort_order ASC, id ASC");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $ctInfo[] = $row;
    }
}
$ctCampus = [];
if ($ctHasCampus) {
    $res = mysqli_query($conn, "SELECT id, title, address, phone, email, image FROM campus_contacts ORDER BY id ASC");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $ctCampus[] = $row;
    }
}
$ctHeadings = [];
foreach ($CT_HEADINGS as $key => $info) {
    foreach (array_keys($CT_LANGS) as $l) {
        $ctHeadings[$key][$l] = $l === 'en' ? $info[1] : '';
    }
}
if ($ctHasHeadings) {
    $res = mysqli_query($conn, "SELECT heading_key, en, bn, fr, es, ru FROM contact_page_headings");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        if (!isset($ctHeadings[$row['heading_key']])) {
            continue;
        }
        foreach (array_keys($CT_LANGS) as $l) {
            if ((string)$row[$l] !== '') {
                $ctHeadings[$row['heading_key']][$l] = (string)$row[$l];
            }
        }
    }
}

/* Contact item form */
$ctEditInfo = null;
if (isset($_GET['edit_contact'])) {
    foreach ($ctInfo as $row) {
        if ((int)$row['id'] === (int)$_GET['edit_contact']) {
            $ctEditInfo = $row;
        }
    }
    if (!$ctEditInfo) {
        $ctFlash = ['type' => 'danger', 'text' => 'This item was not found. It may have been deleted.'];
    }
}
$ctInfoForm = [
    'id' => $ctEditInfo ? (int)$ctEditInfo['id'] : 0,
    'type' => $ctEditInfo ? (string)$ctEditInfo['type'] : 'address',
    'title' => $ctEditInfo ? (string)$ctEditInfo['title'] : '',
    'subtitle' => $ctEditInfo ? (string)$ctEditInfo['subtitle'] : '',
    'extra' => $ctEditInfo ? (string)$ctEditInfo['extra'] : '',
];
if ($ctOld && $ctOld['form'] === 'contact' && (int)$ctOld['id'] === $ctInfoForm['id']) {
    foreach (['type', 'title', 'subtitle', 'extra'] as $k) {
        if (isset($ctOld['values'][$k])) {
            $ctInfoForm[$k] = (string)$ctOld['values'][$k];
        }
    }
    if (!isset($CT_TYPES[$ctInfoForm['type']])) {
        $ctInfoForm['type'] = 'address';
    }
}

/* Campus form */
$ctEditCampus = null;
if (isset($_GET['edit_campus'])) {
    foreach ($ctCampus as $row) {
        if ((int)$row['id'] === (int)$_GET['edit_campus']) {
            $ctEditCampus = $row;
        }
    }
    if (!$ctEditCampus) {
        $ctFlash = ['type' => 'danger', 'text' => 'This campus was not found. It may have been deleted.'];
    }
}
$ctCampusForm = [
    'id' => $ctEditCampus ? (int)$ctEditCampus['id'] : 0,
    'title' => $ctEditCampus ? (string)$ctEditCampus['title'] : '',
    'address' => $ctEditCampus ? (string)$ctEditCampus['address'] : '',
    'phone' => $ctEditCampus ? (string)$ctEditCampus['phone'] : '',
    'email' => $ctEditCampus ? (string)$ctEditCampus['email'] : '',
    'image' => $ctEditCampus ? trim((string)$ctEditCampus['image']) : '',
];
if ($ctOld && $ctOld['form'] === 'campus' && (int)$ctOld['id'] === $ctCampusForm['id']) {
    foreach (['title', 'address', 'phone', 'email'] as $k) {
        if (isset($ctOld['values'][$k])) {
            $ctCampusForm[$k] = (string)$ctOld['values'][$k];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Web-Contact</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        /* ===== Contact page admin (ct-*): same look as the other admin pages ===== */
        .main-panel .content-wrapper {
            padding-left: 14px !important;
            padding-right: 14px !important;
        }
        .ct {
            --ink: #1c2230;
            --slate: #5d6677;
            --rule: #dde2ea;
            --board: #eef1f5;
            --paper: #fff;
            --maroon: #890c25;
            --maroon-ink: #6c0a1d;
            --blush: #fbf0f2;
            --ok: #1f7a4d;
            --danger: #b42318;
            --serif: Georgia, "Times New Roman", Times, serif;
            max-width: 1280px;
            margin: 0 auto;
            color: var(--ink);
            font-size: 14.5px;
        }
        .ct *,
        .ct *::before,
        .ct *::after {
            box-sizing: border-box;
        }
        .ct :focus-visible {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }
        .ct [hidden] {
            display: none !important;
        }

        /* page header */
        .ct-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            flex-wrap: wrap;
            padding: 6px 2px 22px;
            border-bottom: 1px solid var(--rule);
            margin-bottom: 22px;
        }
        .ct-head h1 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 34px;
            line-height: 1.15;
            margin: 0 0 8px;
            letter-spacing: -0.01em;
        }
        .ct-head p {
            margin: 0;
            color: var(--slate);
            max-width: 62ch;
            line-height: 1.55;
        }
        .ct-jump {
            display: flex;
            gap: 4px;
            flex-wrap: wrap;
            padding: 3px;
            background: var(--board);
            border-radius: 10px;
        }
        .ct-jump a {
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
        .ct-jump a:hover {
            background: #fff;
            color: var(--ink);
            text-decoration: none;
        }
        .ct-jump span {
            font-size: 12px;
            background: #fff;
            border: 1px solid var(--rule);
            border-radius: 999px;
            padding: 0 7px;
            line-height: 18px;
            color: var(--slate);
        }

        /* buttons */
        .ct-btn {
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
        .ct-btn:hover {
            text-decoration: none;
        }
        .ct-btn.primary {
            background: var(--maroon);
            color: #fff;
        }
        .ct-btn.primary:hover {
            background: var(--maroon-ink);
            color: #fff;
        }
        .ct-btn.ghost {
            background: var(--paper);
            color: var(--ink);
            border-color: var(--rule);
        }
        .ct-btn.ghost:hover {
            border-color: #b9c1cd;
            color: var(--ink);
        }
        .ct-btn.quiet {
            color: var(--slate);
            padding: 0 12px;
        }
        .ct-btn.quiet:hover {
            color: var(--ink);
            background: var(--board);
        }
        .ct-btn.quiet.danger {
            background: transparent;
            color: var(--danger);
        }
        .ct-btn.quiet.danger:hover {
            background: #fdf3f2;
        }
        .ct-btn.danger {
            background: var(--danger);
            color: #fff;
        }
        .ct-btn.danger:hover {
            background: #912018;
        }
        .ct-btn.small {
            height: 36px;
            padding: 0 12px;
            font-size: 13.5px;
        }
        .ct-icon {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            border: 1px solid var(--rule);
            background: var(--paper);
            color: var(--slate);
            cursor: pointer;
            text-decoration: none;
        }
        .ct-icon:hover {
            color: var(--ink);
            border-color: #b9c1cd;
            text-decoration: none;
        }
        .ct-icon:disabled {
            opacity: 0.35;
            cursor: default;
        }
        .ct-icon.del:hover {
            color: var(--danger);
            border-color: #f1b6b0;
        }

        /* messages */
        .ct-flash {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            border-radius: 8px;
            padding: 12px 14px;
            margin: 0 0 20px;
            font-weight: 600;
            border: 1px solid;
        }
        .ct-flash.ok {
            background: #f0f8f3;
            border-color: #b7dfc6;
            color: #17573a;
        }
        .ct-flash.err {
            background: #fdf3f2;
            border-color: #f3c3bd;
            color: #912018;
        }
        .ct-flash button {
            margin-left: auto;
            border: 0;
            background: transparent;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            color: inherit;
        }

        /* parts */
        .ct-part {
            margin: 0 0 34px;
            scroll-margin-top: 90px;
        }
        .ct-part-h {
            margin: 0 0 16px;
        }
        .ct-part-h h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 25px;
            line-height: 1.25;
            margin: 0 0 4px;
        }
        .ct-part-h p {
            margin: 0;
            color: var(--slate);
            font-size: 13.5px;
            max-width: 70ch;
        }
        .ct-desk {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 22px;
            align-items: start;
        }
        .ct-box {
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            padding: 20px 22px;
        }
        .ct-empty {
            padding: 40px 16px;
            text-align: center;
            color: var(--slate);
            line-height: 1.6;
            background: var(--paper);
            border: 1px dashed #cdd3dc;
            border-radius: 12px;
        }
        .ct-empty i {
            display: block;
            font-size: 26px;
            color: #b6bdc9;
            margin-bottom: 10px;
        }
        .ct-empty b {
            display: block;
            color: var(--ink);
            font-size: 16px;
            margin-bottom: 4px;
        }

        /* contact boxes: the icon disc from the website, one row each */
        .ct-info-list {
            display: grid;
            gap: 10px;
        }
        .ct-info {
            display: grid;
            grid-template-columns: 56px minmax(0, 1fr) auto;
            gap: 16px;
            align-items: center;
            padding: 14px 16px;
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            scroll-margin-top: 90px;
        }
        .ct-info:target,
        .ct-info.is-open {
            border-color: var(--maroon);
            box-shadow: 0 0 0 2px rgba(137, 12, 37, 0.12);
        }
        .ct-info-icon {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: var(--blush);
            color: var(--maroon);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .ct-info-type {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--maroon);
            margin-bottom: 2px;
        }
        .ct-info-b p {
            margin: 0;
            font-size: 15px;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }
        .ct-info-actions {
            display: flex;
            gap: 6px;
            align-items: center;
        }
        .ct-info-actions form {
            display: inline-flex;
            gap: 4px;
            margin: 0;
        }
        .ct-move {
            padding-right: 6px;
            margin-right: 2px !important;
            border-right: 1px solid var(--rule);
        }

        /* campus cards */
        .ct-campus-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 16px;
        }
        .ct-campus-grid .ct-empty {
            grid-column: 1 / -1;
        }
        .ct-campus {
            display: flex;
            flex-direction: column;
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            overflow: hidden;
            scroll-margin-top: 90px;
        }
        .ct-campus:target,
        .ct-campus.is-open {
            border-color: var(--maroon);
            box-shadow: 0 0 0 2px rgba(137, 12, 37, 0.12);
        }
        .ct-campus-img {
            display: flex;
            align-items: center;
            justify-content: center;
            aspect-ratio: 16 / 9;
            background: var(--board);
            color: #98a1b0;
            font-size: 28px;
            overflow: hidden;
        }
        .ct-campus-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .ct-campus-b {
            padding: 14px 16px 6px;
            flex: 1;
        }
        .ct-campus-b h3 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 20px;
            margin: 0 0 6px;
        }
        .ct-campus-b h3 a {
            color: var(--ink);
            text-decoration: none;
        }
        .ct-campus-b h3 a:hover {
            color: var(--maroon);
            text-decoration: underline;
        }
        .ct-campus-addr {
            margin: 0 0 8px;
            color: var(--slate);
            font-size: 13.5px;
            line-height: 1.55;
        }
        .ct-campus-line {
            margin: 2px 0 0;
            font-size: 13.5px;
            overflow-wrap: anywhere;
        }
        .ct-campus-line i {
            width: 16px;
            color: #98a1b0;
            font-size: 12px;
        }
        .ct-campus-f {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding: 10px 16px 14px;
        }

        /* forms */
        .ct-form {
            position: sticky;
            top: 90px;
            scroll-margin-top: 90px;
        }
        .ct-form-h {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin: 0 0 16px;
        }
        .ct-form-h h3 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 21px;
            margin: 0;
        }
        .ct-field {
            margin: 0 0 16px;
        }
        .ct .ct-label {
            display: block;
            font-weight: 700;
            font-size: 13px;
            margin: 0 0 6px;
            color: var(--ink);
            padding: 0;
            border: 0;
            width: auto;
            float: none;
        }
        .ct .req {
            color: var(--danger);
        }
        .ct-input {
            width: 100%;
            height: 42px;
            border: 1px solid #cdd3dc;
            border-radius: 8px;
            background: #fff;
            color: var(--ink);
            font-size: 14.5px;
            padding: 0 12px;
        }
        .ct-textarea {
            height: auto;
            min-height: 88px;
            padding: 10px 12px;
            line-height: 1.55;
            resize: vertical;
        }
        .ct-input:focus {
            outline: none;
            border-color: var(--maroon);
            box-shadow: 0 0 0 3px rgba(137, 12, 37, 0.1);
        }
        .ct-input::placeholder {
            color: #a7afbb;
        }
        .ct-help {
            margin: 6px 0 0;
            color: var(--slate);
            font-size: 12.5px;
            line-height: 1.5;
        }
        .ct-form-f {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--rule);
        }

        .ct-types {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
            margin: 0 0 18px;
            padding: 0;
            border: 0;
            min-width: 0;
        }
        .ct-types legend {
            grid-column: 1 / -1;
        }
        .ct-type {
            margin: 0;
            cursor: pointer;
        }
        .ct-type input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
        }
        .ct-type span {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            padding: 10px 6px;
            border: 1px solid var(--rule);
            border-radius: 10px;
            font-weight: 700;
            font-size: 12.5px;
            color: var(--slate);
            text-align: center;
        }
        .ct-type span i {
            font-size: 16px;
        }
        .ct-type:hover span {
            border-color: #b9c1cd;
            color: var(--ink);
        }
        .ct-type input:checked + span {
            border-color: var(--maroon);
            background: var(--blush);
            color: var(--maroon);
        }
        .ct-type input:focus-visible + span {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }

        .ct-preview {
            margin: 4px 0 0;
        }
        .ct-preview-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--slate);
            margin: 0 0 6px;
        }
        .ct-preview-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            padding: 20px 16px;
            border-radius: 12px;
            background: #fcfcfd;
            border: 1px dashed #cdd3dc;
            text-align: center;
        }
        .ct-preview-icon {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            background: var(--blush);
            color: var(--maroon);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        .ct-preview-box p {
            margin: 0;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }
        .ct-preview-box p.muted {
            color: #a7afbb;
        }

        .ct-file {
            display: grid;
            grid-template-columns: 120px minmax(0, 1fr);
            gap: 14px;
            align-items: start;
            padding: 12px;
            border: 1px solid var(--rule);
            border-radius: 10px;
            margin: 0 0 18px;
        }
        .ct-file.is-new {
            border-color: #9cc9b3;
            background: #f6fbf8;
        }
        .ct-file-thumb {
            width: 120px;
            aspect-ratio: 16 / 10;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: var(--board);
            color: #98a1b0;
            font-size: 24px;
            border: 1px dashed #c6cdd8;
        }
        .ct-file.has-file .ct-file-thumb {
            border-style: solid;
            border-color: var(--rule);
        }
        .ct-file-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .ct-file .ct-label {
            margin-bottom: 2px;
        }
        .ct-file-name {
            display: block;
            color: var(--slate);
            font-size: 12.5px;
            overflow-wrap: anywhere;
        }
        .ct-file.is-new .ct-file-name {
            color: var(--ok);
            font-weight: 600;
        }
        .ct-file-error {
            margin: 6px 0 0;
            color: var(--danger);
            font-size: 12.5px;
            font-weight: 600;
        }
        .ct-file-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        .ct-file-pick {
            position: relative;
        }
        .ct-file-pick input[type="file"] {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            font-size: 0;
        }
        .ct-file-pick:focus-within {
            outline: 2px solid var(--maroon);
            outline-offset: 2px;
        }

        /* headings table */
        .ct-headings-h {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            flex-wrap: wrap;
            margin: 0 0 14px;
        }
        .ct-headings-h h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 25px;
            margin: 0 0 4px;
        }
        .ct-headings-h p {
            margin: 0;
            color: var(--slate);
            font-size: 13.5px;
        }
        .ct-table-wrap {
            overflow-x: auto;
        }
        .ct-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 620px;
        }
        .ct-table th {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--slate);
            text-align: left;
            padding: 8px 10px 8px 0;
        }
        .ct-table tbody th {
            color: var(--ink);
            font-size: 13.5px;
            width: 110px;
            white-space: nowrap;
        }
        .ct-table td {
            padding: 5px 10px 5px 0;
        }
        .ct-table tbody tr + tr th,
        .ct-table tbody tr + tr td {
            border-top: 1px solid #edf0f4;
        }

        /* delete dialog */
        .ct-dialog {
            border: 0;
            border-radius: 12px;
            padding: 24px;
            width: min(460px, calc(100% - 32px));
            box-shadow: 0 24px 60px rgba(18, 22, 32, 0.25);
            color: var(--ink);
        }
        .ct-dialog::backdrop {
            background: rgba(18, 22, 32, 0.42);
        }
        .ct-dialog h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 22px;
            margin: 0 0 8px;
        }
        .ct-dialog p {
            color: var(--slate);
            margin: 0 0 6px;
            line-height: 1.55;
        }
        .ct-dialog .what {
            font-family: var(--serif);
            font-size: 17px;
            color: var(--ink);
            margin: 10px 0 14px;
            overflow-wrap: anywhere;
        }
        .ct-dialog-f {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 20px;
        }

        @media (max-width: 1100px) {
            .ct-desk {
                grid-template-columns: 1fr;
            }
            .ct-form {
                position: static;
            }
        }
        @media (max-width: 560px) {
            .ct-info {
                grid-template-columns: 44px minmax(0, 1fr);
            }
            .ct-info-icon {
                width: 44px;
                height: 44px;
                font-size: 16px;
            }
            .ct-info-actions {
                grid-column: 1 / -1;
                justify-content: flex-end;
            }
            .ct-file {
                grid-template-columns: 1fr;
            }
            .ct-file-thumb {
                width: 100%;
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
                    <span class="ti-view-list"></span>
                </button>

                <ul class="navbar-nav navbar-nav-right">
                    <li class="nav-item nav-profile dropdown">
                        <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">

                        </div>
                    </li>
                </ul>

                <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
                    <span class="ti-view-list"></span>
                </button>
            </div>
        </nav>

        <div class="container-fluid page-body-wrapper">
            <!-- Sidebar -->
            <?php include __DIR__ . '/partials/sidebar.php'; ?>

            <div class="main-panel">
                <div class="content-wrapper">
                    <div class="ct">

                        <header class="ct-head">
                            <div>
                                <h1><i class="fa-solid fa-address-book menu-icon"></i> Contact page</h1>
                                <p>The boxes with the address, phone numbers and office hours, the campus cards below them, and the two headings in five languages.</p>
                            </div>
                            <nav class="ct-jump" aria-label="Parts of this page">
                                <a href="#ct-general">Contact information <span><?= count($ctInfo) ?></span></a>
                                <a href="#ct-campus">Campuses <span><?= count($ctCampus) ?></span></a>
                                <a href="#ct-headings">Headings</a>
                            </nav>
                        </header>

                        <?php if ($ctFlash): ?>
                            <div class="ct-flash <?= $ctFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                                <i class="fa-solid <?= $ctFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                                <span><?= ct_e($ctFlash['text']) ?></span>
                                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                            </div>
                        <?php endif; ?>

                        <!-- ===== 1. General contact information ===== -->
                        <section class="ct-part" id="ct-general" aria-labelledby="ctGeneralTitle">
                            <div class="ct-part-h">
                                <h2 id="ctGeneralTitle"><?= ct_e($ctHeadings['general_contact_information']['en']) ?></h2>
                                <p>Each box on the website shows one address, the phone numbers or the office hours, in the order below.</p>
                            </div>

                            <?php if (!$ctHasInfo): ?>
                                <div class="ct-flash err"><i class="fa-solid fa-database"></i> <span>The table contact_info was not found in the database.</span></div>
                            <?php else: ?>
                            <div class="ct-desk">
                                <div class="ct-info-list">
                                    <?php if (!$ctInfo): ?>
                                        <div class="ct-empty"><i class="fa-regular fa-address-card" aria-hidden="true"></i><b>No contact boxes yet</b>Add the address, phone numbers and office hours with the form.</div>
                                    <?php endif; ?>
                                    <?php foreach ($ctInfo as $i => $row):
                                        $t = $CT_TYPES[$row['type']] ?? $CT_TYPES['address'];
                                        $open = $ctEditInfo && (int)$ctEditInfo['id'] === (int)$row['id'];
                                    ?>
                                        <article class="ct-info<?= $open ? ' is-open' : '' ?>" id="info-<?= (int)$row['id'] ?>">
                                            <span class="ct-info-icon" aria-hidden="true"><i class="fa-solid <?= $t[1] ?>"></i></span>
                                            <div class="ct-info-b">
                                                <span class="ct-info-type"><?= ct_e($t[0]) ?></span>
                                                <?php
                                                foreach ($t[2] as $col => $f):
                                                    if (trim((string)$row[$col]) === '') {
                                                        continue;
                                                    }
                                                ?>
                                                    <p><?= ct_e($row[$col]) ?></p>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="ct-info-actions">
                                                <form method="post" class="ct-move">
                                                    <?= ct_csrf_field() ?>
                                                    <input type="hidden" name="action" value="contact_move">
                                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                    <button type="submit" name="dir" value="up" class="ct-icon" title="Move up" aria-label="Move up"<?= $i === 0 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-up"></i></button>
                                                    <button type="submit" name="dir" value="down" class="ct-icon" title="Move down" aria-label="Move down"<?= $i === count($ctInfo) - 1 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-down"></i></button>
                                                </form>
                                                <a class="ct-icon" href="<?= ct_e($CT_PAGE) ?>?edit_contact=<?= (int)$row['id'] ?>#ct-general" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></a>
                                                <button type="button" class="ct-icon del" title="Delete" aria-label="Delete" data-ct-delete="contact_delete" data-ct-id="<?= (int)$row['id'] ?>" data-ct-label="<?= ct_e($t[0] . ': ' . $row['title']) ?>"><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>

                                <form method="post" class="ct-box ct-form" id="ct-info-form" data-ct-info-form>
                                    <?= ct_csrf_field() ?>
                                    <input type="hidden" name="action" value="contact_save">
                                    <input type="hidden" name="id" value="<?= (int)$ctInfoForm['id'] ?>">
                                    <div class="ct-form-h">
                                        <h3><?= $ctEditInfo ? 'Edit box' : 'Add a box' ?></h3>
                                        <?php if ($ctEditInfo): ?><a class="ct-btn quiet small" href="<?= ct_e($CT_PAGE) ?>#info-<?= (int)$ctEditInfo['id'] ?>">Close</a><?php endif; ?>
                                    </div>

                                    <fieldset class="ct-types">
                                        <legend class="ct-label">What it shows</legend>
                                        <?php foreach ($CT_TYPES as $key => $t): ?>
                                            <label class="ct-type">
                                                <input type="radio" name="type" value="<?= $key ?>"<?= $ctInfoForm['type'] === $key ? ' checked' : '' ?> data-ct-type>
                                                <span><i class="fa-solid <?= $t[1] ?>" aria-hidden="true"></i> <?= ct_e($t[0]) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </fieldset>

                                    <?php
                                        $labels = [];
                                        foreach ($CT_TYPES as $key => $t) foreach ($t[2] as $col => $f) $labels[$key][$col] = $f;
                                        $shown = $CT_TYPES[$ctInfoForm['type']][2];
                                    ?>
                                    <?php foreach (['title' => 255, 'subtitle' => 255, 'extra' => 255] as $col => $max): ?>
                                        <div class="ct-field" data-ct-col="<?= $col ?>"<?= isset($shown[$col]) ? '' : ' hidden' ?>>
                                            <label class="ct-label" for="ctInfo-<?= $col ?>"><span data-ct-col-label><?= ct_e($shown[$col][0] ?? $col) ?></span><?= $col === 'title' ? ' <span class="req">*</span>' : '' ?></label>
                                            <input type="text" class="ct-input" id="ctInfo-<?= $col ?>" name="<?= $col ?>" maxlength="<?= $max ?>" value="<?= ct_e($ctInfoForm[$col]) ?>"
                                                placeholder="<?= ct_e($shown[$col][1] ?? '') ?>"<?= $col === 'title' ? ' required' : '' ?> data-ct-preview-src="<?= $col ?>">
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="ct-preview" aria-hidden="true">
                                        <span class="ct-preview-label">On the website</span>
                                        <div class="ct-preview-box">
                                            <span class="ct-preview-icon"><i class="fa-solid <?= $CT_TYPES[$ctInfoForm['type']][1] ?>" data-ct-preview-icon></i></span>
                                            <div data-ct-preview-lines></div>
                                        </div>
                                    </div>

                                    <div class="ct-form-f">
                                        <button type="submit" class="ct-btn primary"><i class="fa-solid fa-floppy-disk"></i> <?= $ctEditInfo ? 'Save changes' : 'Add box' ?></button>
                                        <?php if ($ctEditInfo): ?>
                                            <button type="button" class="ct-btn quiet danger" data-ct-delete="contact_delete" data-ct-id="<?= (int)$ctEditInfo['id'] ?>" data-ct-label="<?= ct_e(($CT_TYPES[$ctEditInfo['type']][0] ?? 'Item') . ': ' . $ctEditInfo['title']) ?>"><i class="fa-solid fa-trash"></i> Delete</button>
                                        <?php endif; ?>
                                    </div>
                                    <script type="application/json" data-ct-labels><?= json_encode(['labels' => $labels, 'icons' => array_map(function ($t) { return $t[1]; }, $CT_TYPES)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                                </form>
                            </div>
                            <?php endif; ?>
                        </section>

                        <!-- ===== 2. Other campus contacts ===== -->
                        <section class="ct-part" id="ct-campus" aria-labelledby="ctCampusTitle">
                            <div class="ct-part-h">
                                <h2 id="ctCampusTitle"><?= ct_e($ctHeadings['other_campus_contacts']['en']) ?></h2>
                                <p>A card for every other campus: a picture, the name, the address, a phone number and an email. They show in the order they were added.</p>
                            </div>

                            <?php if (!$ctHasCampus): ?>
                                <div class="ct-flash err"><i class="fa-solid fa-database"></i> <span>The table campus_contacts was not found in the database.</span></div>
                            <?php else: ?>
                            <div class="ct-desk">
                                <div class="ct-campus-grid">
                                    <?php if (!$ctCampus): ?>
                                        <div class="ct-empty"><i class="fa-regular fa-building" aria-hidden="true"></i><b>No campuses yet</b>Add the first campus with the form.</div>
                                    <?php endif; ?>
                                    <?php foreach ($ctCampus as $row): $open = $ctEditCampus && (int)$ctEditCampus['id'] === (int)$row['id']; ?>
                                        <article class="ct-campus<?= $open ? ' is-open' : '' ?>" id="campus-<?= (int)$row['id'] ?>">
                                            <a class="ct-campus-img" href="<?= ct_e($CT_PAGE) ?>?edit_campus=<?= (int)$row['id'] ?>#ct-campus" aria-label="Edit <?= ct_e($row['title']) ?>">
                                                <?php if (trim((string)$row['image']) !== ''): ?>
                                                    <img src="<?= ct_e(ct_src($row['image'])) ?>" alt="" loading="lazy">
                                                <?php else: ?>
                                                    <i class="fa-regular fa-image" aria-hidden="true"></i>
                                                <?php endif; ?>
                                            </a>
                                            <div class="ct-campus-b">
                                                <h3><a href="<?= ct_e($CT_PAGE) ?>?edit_campus=<?= (int)$row['id'] ?>#ct-campus"><?= ct_e($row['title']) ?></a></h3>
                                                <p class="ct-campus-addr"><?= nl2br(ct_e($row['address'])) ?></p>
                                                <?php if (trim((string)$row['phone']) !== ''): ?><p class="ct-campus-line"><i class="fa-solid fa-phone" aria-hidden="true"></i> <?= ct_e($row['phone']) ?></p><?php endif; ?>
                                                <?php if (trim((string)$row['email']) !== ''): ?><p class="ct-campus-line"><i class="fa-regular fa-envelope" aria-hidden="true"></i> <?= ct_e($row['email']) ?></p><?php endif; ?>
                                            </div>
                                            <div class="ct-campus-f">
                                                <a class="ct-btn ghost small" href="<?= ct_e($CT_PAGE) ?>?edit_campus=<?= (int)$row['id'] ?>#ct-campus"><i class="fa-solid fa-pen"></i> Edit</a>
                                                <button type="button" class="ct-icon del" title="Delete" aria-label="Delete <?= ct_e($row['title']) ?>" data-ct-delete="campus_delete" data-ct-id="<?= (int)$row['id'] ?>" data-ct-label="<?= ct_e($row['title']) ?>"><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>

                                <form method="post" enctype="multipart/form-data" class="ct-box ct-form" id="ct-campus-form">
                                    <?= ct_csrf_field() ?>
                                    <input type="hidden" name="action" value="campus_save">
                                    <input type="hidden" name="id" value="<?= (int)$ctCampusForm['id'] ?>">
                                    <div class="ct-form-h">
                                        <h3><?= $ctEditCampus ? 'Edit campus' : 'Add a campus' ?></h3>
                                        <?php if ($ctEditCampus): ?><a class="ct-btn quiet small" href="<?= ct_e($CT_PAGE) ?>#campus-<?= (int)$ctEditCampus['id'] ?>">Close</a><?php endif; ?>
                                    </div>

                                    <div class="ct-file<?= $ctCampusForm['image'] !== '' ? ' has-file' : '' ?>" data-ct-file data-current="<?= ct_e(ct_src($ctCampusForm['image'])) ?>" data-current-name="<?= ct_e($ctCampusForm['image'] !== '' ? basename($ctCampusForm['image']) : '') ?>">
                                        <div class="ct-file-thumb" data-ct-thumb aria-hidden="true">
                                            <?php if ($ctCampusForm['image'] !== ''): ?><img src="<?= ct_e(ct_src($ctCampusForm['image'])) ?>" alt=""><?php else: ?><i class="fa-regular fa-image"></i><?php endif; ?>
                                        </div>
                                        <div>
                                            <label class="ct-label" for="ctCampusImage">Picture</label>
                                            <span class="ct-file-name" data-ct-filename><?= $ctCampusForm['image'] !== '' ? ct_e(basename($ctCampusForm['image'])) : 'The default campus picture is used' ?></span>
                                            <p class="ct-help">JPG, PNG or WEBP, up to 5 MB. A wide picture fits the card best.</p>
                                            <p class="ct-file-error" data-ct-error role="alert" hidden></p>
                                            <div class="ct-file-actions">
                                                <span class="ct-btn ghost small ct-file-pick">
                                                    <input type="file" id="ctCampusImage" name="image" accept="image/jpeg,image/png,image/webp" data-ct-input>
                                                    <i class="fa-solid fa-arrow-up-from-bracket"></i> <span data-ct-pick-text><?= $ctCampusForm['image'] !== '' ? 'Replace picture' : 'Choose picture' ?></span>
                                                </span>
                                                <button type="button" class="ct-btn quiet small" data-ct-undo hidden>Cancel</button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ct-field">
                                        <label class="ct-label" for="ctCampusTitle">Campus name <span class="req">*</span></label>
                                        <input type="text" class="ct-input" id="ctCampusTitle" name="title" maxlength="100" required value="<?= ct_e($ctCampusForm['title']) ?>" placeholder="London">
                                    </div>
                                    <div class="ct-field">
                                        <label class="ct-label" for="ctCampusAddress">Address <span class="req">*</span></label>
                                        <textarea class="ct-input ct-textarea" id="ctCampusAddress" name="address" rows="3" required placeholder="University of London, 15 Talbot Square, London W2 1TT, UK"><?= ct_e($ctCampusForm['address']) ?></textarea>
                                    </div>
                                    <div class="ct-field">
                                        <label class="ct-label" for="ctCampusPhone">Phone</label>
                                        <input type="tel" class="ct-input" id="ctCampusPhone" name="phone" maxlength="100" value="<?= ct_e($ctCampusForm['phone']) ?>" placeholder="+44 20 7862 8360">
                                    </div>
                                    <div class="ct-field">
                                        <label class="ct-label" for="ctCampusEmail">Email</label>
                                        <input type="text" class="ct-input" id="ctCampusEmail" name="email" maxlength="100" value="<?= ct_e($ctCampusForm['email']) ?>" placeholder="info@nexora.edu" inputmode="email" autocomplete="off">
                                    </div>

                                    <div class="ct-form-f">
                                        <button type="submit" class="ct-btn primary"><i class="fa-solid fa-floppy-disk"></i> <?= $ctEditCampus ? 'Save changes' : 'Add campus' ?></button>
                                        <?php if ($ctEditCampus): ?>
                                            <button type="button" class="ct-btn quiet danger" data-ct-delete="campus_delete" data-ct-id="<?= (int)$ctEditCampus['id'] ?>" data-ct-label="<?= ct_e($ctEditCampus['title']) ?>"><i class="fa-solid fa-trash"></i> Delete</button>
                                        <?php endif; ?>
                                    </div>
                                </form>
                            </div>
                            <?php endif; ?>
                        </section>

                        <!-- ===== 3. Headings in five languages ===== -->
                        <section class="ct-part" id="ct-headings" aria-labelledby="ctHeadTitle">
                            <?php if (!$ctHasHeadings): ?>
                                <div class="ct-flash err"><i class="fa-solid fa-database"></i> <span>The table contact_page_headings was not found in the database.</span></div>
                            <?php else: ?>
                            <form method="post" class="ct-box ct-headings">
                                <?= ct_csrf_field() ?>
                                <input type="hidden" name="action" value="headings">
                                <div class="ct-headings-h">
                                    <div>
                                        <h2 id="ctHeadTitle">Headings</h2>
                                        <p>The two headings on the contact page. Write every language.</p>
                                    </div>
                                    <button type="submit" class="ct-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save headings</button>
                                </div>
                                <div class="ct-table-wrap">
                                    <table class="ct-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Language</th>
                                                <?php foreach ($CT_HEADINGS as $key => $info): ?><th scope="col"><?= ct_e($info[0]) ?></th><?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($CT_LANGS as $l => $lname): ?>
                                                <tr>
                                                    <th scope="row"><?= ct_e($lname) ?></th>
                                                    <?php foreach ($CT_HEADINGS as $key => $info): ?>
                                                        <td>
                                                            <input type="text" class="ct-input" name="<?= $key . '_' . $l ?>" maxlength="255" required
                                                                value="<?= ct_e($ctHeadings[$key][$l]) ?>" aria-label="<?= ct_e($info[0] . ', ' . $lname) ?>"
                                                                placeholder="<?= ct_e($ctHeadings[$key]['en']) ?>">
                                                        </td>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </form>
                            <?php endif; ?>
                        </section>

                        <form method="post" id="ctDeleteOne">
                            <?= ct_csrf_field() ?>
                            <input type="hidden" name="action" value="">
                            <input type="hidden" name="id" value="">
                        </form>
                        <dialog class="ct-dialog" id="ctConfirm" aria-labelledby="ctConfirmTitle">
                            <h2 id="ctConfirmTitle">Delete this?</h2>
                            <p class="what" data-ct-what></p>
                            <p data-ct-why></p>
                            <div class="ct-dialog-f">
                                <button type="button" class="ct-btn quiet" data-ct-cancel>Cancel</button>
                                <button type="button" class="ct-btn danger" data-ct-ok><i class="fa-solid fa-trash"></i> Delete</button>
                            </div>
                        </dialog>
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
        /* Contact page admin: box type and preview, campus picture, delete dialog */
        (function () {
            'use strict';

            /* ---------- contact box: fields and preview follow the chosen type ---------- */
            const infoForm = document.querySelector('[data-ct-info-form]');
            if (infoForm) {
                let CONF = { labels: {}, icons: {} };
                try {
                    CONF = JSON.parse(
                        infoForm.querySelector('[data-ct-labels]').textContent,
                    );
                } catch (e) {}
                const icon = infoForm.querySelector('[data-ct-preview-icon]');
                const lines = infoForm.querySelector('[data-ct-preview-lines]');
                const type = () =>
                    (infoForm.querySelector('[data-ct-type]:checked') || {}).value ||
                    'address';
                function update() {
                    const t = type();
                    const labels = CONF.labels[t] || {};
                    infoForm.querySelectorAll('[data-ct-col]').forEach(f => {
                        const col = f.dataset.ctCol;
                        f.hidden = !labels[col];
                        if (labels[col]) {
                            f.querySelector('[data-ct-col-label]').textContent =
                                labels[col][0];
                            f.querySelector('input').placeholder = labels[col][1];
                        }
                    });
                    icon.className = 'fa-solid ' + (CONF.icons[t] || 'fa-location-dot');
                    lines.textContent = '';
                    Object.keys(labels).forEach(col => {
                        const input = infoForm.elements[col];
                        const p = document.createElement('p');
                        const v = input ? input.value.trim() : '';
                        p.textContent = v || labels[col][1];
                        if (!v) p.className = 'muted';
                        lines.appendChild(p);
                    });
                }
                infoForm.addEventListener('change', e => {
                    if (e.target.matches('[data-ct-type]')) update();
                });
                infoForm.addEventListener('input', update);
                update();
            }

            /* ---------- campus picture ---------- */
            const box = document.querySelector('[data-ct-file]');
            if (box) {
                const input = box.querySelector('[data-ct-input]');
                const undo = box.querySelector('[data-ct-undo]');
                const thumb = box.querySelector('[data-ct-thumb]');
                const name = box.querySelector('[data-ct-filename]');
                const pick = box.querySelector('[data-ct-pick-text]');
                const error = box.querySelector('[data-ct-error]');
                const current = box.dataset.current || '';
                const currentName = box.dataset.currentName || '';
                const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
                let url = '';
                function paint() {
                    const f = input.files && input.files[0];
                    if (url) {
                        URL.revokeObjectURL(url);
                        url = '';
                    }
                    if (f) url = URL.createObjectURL(f);
                    const src = f ? url : current;
                    thumb.textContent = '';
                    if (src) {
                        const img = document.createElement('img');
                        img.src = src;
                        img.alt = '';
                        thumb.appendChild(img);
                    } else {
                        const i = document.createElement('i');
                        i.className = 'fa-regular fa-image';
                        thumb.appendChild(i);
                    }
                    box.classList.toggle('is-new', !!f);
                    box.classList.toggle('has-file', !!src);
                    name.textContent = f
                        ? f.name
                        : currentName || 'The default campus picture is used';
                    pick.textContent =
                        f || current ? 'Replace picture' : 'Choose picture';
                    undo.hidden = !f;
                }
                const showError = msg => {
                    error.textContent = msg;
                    error.hidden = !msg;
                };
                input.addEventListener('change', () => {
                    const f = input.files && input.files[0];
                    showError('');
                    if (f && !TYPES.includes(f.type)) {
                        showError('Choose a JPG, PNG or WEBP picture.');
                        input.value = '';
                    } else if (f && f.size > 5 * 1024 * 1024) {
                        showError(
                            'This picture is larger than 5 MB. Choose a smaller one.',
                        );
                        input.value = '';
                    }
                    paint();
                });
                undo.addEventListener('click', () => {
                    input.value = '';
                    showError('');
                    paint();
                    input.focus();
                });
                paint();
            }

            /* ---------- delete dialog ---------- */
            const dialog = document.getElementById('ctConfirm');
            const form = document.getElementById('ctDeleteOne');
            if (!dialog || !form) return;
            const title = dialog.querySelector('h2');
            const what = dialog.querySelector('[data-ct-what]');
            const why = dialog.querySelector('[data-ct-why]');
            const ok = dialog.querySelector('[data-ct-ok]');
            const TEXT = {
                contact_delete: [
                    'Delete this box?',
                    'It is removed from the contact page.',
                ],
                campus_delete: [
                    'Delete this campus?',
                    'Its card is removed from the contact page together with its picture.',
                ],
            };
            let opener = null;
            document.querySelectorAll('[data-ct-delete]').forEach(btn =>
                btn.addEventListener('click', () => {
                    const t = TEXT[btn.dataset.ctDelete] || TEXT.contact_delete;
                    title.textContent = t[0];
                    why.textContent = t[1];
                    what.textContent = btn.dataset.ctLabel;
                    form.elements.action.value = btn.dataset.ctDelete;
                    form.elements.id.value = btn.dataset.ctId;
                    opener = btn;
                    if (typeof dialog.showModal === 'function') {
                        dialog.showModal();
                        dialog.querySelector('[data-ct-cancel]').focus();
                    } else if (window.confirm(t[0] + '\n' + btn.dataset.ctLabel)) {
                        form.submit();
                    }
                }),
            );
            ok.addEventListener('click', () => {
                ok.disabled = true;
                form.submit();
            });
            dialog
                .querySelector('[data-ct-cancel]')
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
</body>

</html>