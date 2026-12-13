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

$conn = $conn ?? ($con ?? ($mysqli ?? null));
if (!$conn instanceof mysqli) {
    die('Database connection failed.');
}
mysqli_set_charset($conn, "utf8mb4");

/* Research page content */
$RC_PAGE = 'web-research.php';
$RC_UPLOAD_DIR = dirname(__DIR__) . '/uploads/research/';
$RC_UPLOAD_WEB = 'uploads/research/';
$RC_LANGS = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

/* Parts of the page */
$RC_SECTIONS = [
    'hero' => ['Hero', 'The banner at the top of the page: a picture, a title and a short text.', ['title', 'body', 'image']],
    'stat' => ['Statistics', 'The row of numbers under the banner. Each item is one number with its label.', ['metric', 'title']],
    'enterprise' => ['Research enterprise', 'Picture cards with a title and text. The part heading is written on the first card.', ['extra', 'title', 'body', 'image']],
    'area_intro' => ['Research area introduction', 'The large picture and opening text of the research area.', ['title', 'body', 'image']],
    'area_card' => ['Research area cards', 'Small cards with an icon, a picture, a title and text.', ['title', 'body', 'icon', 'image']],
    'area_text' => ['Research area text', 'Paragraphs with a bold heading.', ['title', 'body']],
];

/* Every field */
$RC_FIELDS = [
    'title' => ['Title', '', 'text'],
    'body' => ['Text', '', 'textarea'],
    'extra' => ['Part heading', 'Shown as the heading of this part of the page. Usually only the first item has one.', 'text'],
    'metric' => ['Number', 'The big number, for example "15 Institutes".', 'text'],
    'image' => ['Picture', 'JPG, PNG, WEBP or GIF, up to 5 MB.', 'file'],
    'icon' => ['Icon', 'JPG, PNG, WEBP or GIF, up to 5 MB. A small square picture works best.', 'file'],
    'link' => ['Link', 'Only needed when this item should open another page, for example research-details.php.', 'link'],
];
$RC_LABELS = [
    'stat' => ['title' => 'Label under the number'],
    'area_text' => ['title' => 'Heading'],
];
$RC_TEXT_FIELDS = ['title', 'body', 'extra', 'metric'];
$RC_COLUMNS = ['title' => 'title_i18n', 'body' => 'body_i18n', 'extra' => 'extra_i18n', 'metric' => 'metric_i18n'];

/* ---------- Helpers ---------- */
function rc_e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function rc_csrf()
{
    if (empty($_SESSION['rc_csrf'])) {
        $_SESSION['rc_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['rc_csrf'];
}

function rc_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . rc_e(rc_csrf()) . '">';
}

function rc_flash($type, $text)
{
    $_SESSION['rc_flash'] = ['type' => $type, 'text' => $text];
}

function rc_back($query = '', $anchor = '')
{
    global $RC_PAGE;
    header('Location: ' . $RC_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function rc_json($json)
{
    $data = json_decode((string)$json, true);
    return is_array($data) ? $data : [];
}

function rc_label($section, $field)
{
    global $RC_FIELDS, $RC_LABELS;
    return $RC_LABELS[$section][$field] ?? $RC_FIELDS[$field][0];
}

/* Paths are stored relative to the website root; the admin lives one folder deeper. */
function rc_src($path)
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

function rc_cut($text, $max)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if (!function_exists('mb_strlen')) {
        return strlen($text) > $max ? substr($text, 0, $max) . '...' : $text;
    }
    return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…' : $text;
}

function rc_rows($conn, $sql, $types = '', array $params = [])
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

function rc_exec($conn, $sql, $types = '', array $params = [])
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

/* Typed text is kept when the server says no, so nothing has to be written twice. */
function rc_fail_keep($text, $query)
{
    global $RC_TEXT_FIELDS, $RC_LANGS;
    $old = [
        'section' => (string)($_POST['section'] ?? ''),
        'sort_order' => (string)($_POST['sort_order'] ?? ''),
        'link_url' => (string)($_POST['link_url'] ?? ''),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
    foreach ($RC_TEXT_FIELDS as $f) {
        foreach (array_keys($RC_LANGS) as $l) {
            $old[$f][$l] = (string)($_POST[$f][$l] ?? '');
        }
    }
    $_SESSION['rc_old'] = $old;
    rc_flash('danger', $text);
    rc_back($query, 'rc-editor');
}

/* Saves one uploaded picture. */
function rc_upload($input, &$error)
{
    global $RC_UPLOAD_DIR, $RC_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$input]) || $_FILES[$input]['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $f = $_FILES[$input];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE) {
        $error = 'The file is larger than the server allows (upload_max_filesize = ' . ini_get('upload_max_filesize') . ' in php.ini).';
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

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) {
        $error = 'Only JPG, PNG, WEBP or GIF pictures can be used.';
        return '';
    }

    if (!is_dir($RC_UPLOAD_DIR)) {
        @mkdir($RC_UPLOAD_DIR, 0755, true);
    }
    if (!is_dir($RC_UPLOAD_DIR) || !is_writable($RC_UPLOAD_DIR)) {
        $error = 'The folder ' . $RC_UPLOAD_WEB . ' cannot be written to.';
        return '';
    }
    $name = 'research_' . bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], $RC_UPLOAD_DIR . $name)) {
        $error = 'The picture could not be saved on the server.';
        return '';
    }
    return $RC_UPLOAD_WEB . $name;
}

/* Removes an uploaded picture when no item uses it any more */
function rc_delete_upload($conn, $path)
{
    global $RC_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $RC_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) {
        return;
    }
    if (rc_rows($conn, "SELECT id
        FROM research_content
        WHERE image_path = ? OR icon_path = ?
        LIMIT 1", 'ss', [$path, $path])) {
        return;
    }
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) {
        @unlink($disk);
    }
}

/* Items of one part in page order. */
function rc_part_rows($conn, $section)
{
    return rc_rows($conn, "SELECT id, sort_order
        FROM research_content
        WHERE section = ?
        ORDER BY sort_order ASC, id DESC", 's', [$section]);
}

/* ---------- Database check ---------- */
$rcDbError = '';
if (!@mysqli_query($conn, "SELECT section, title_i18n, body_i18n, extra_i18n, metric_i18n, link_url, image_path, icon_path, sort_order, is_active
    FROM research_content
    LIMIT 1")) {
    $rcDbError = 'The table research_content was not found in the database.';
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($rcDbError !== '') {
        rc_flash('danger', $rcDbError);
        rc_back();
    }
    /* PHP drops the whole form when the upload is bigger than post_max_size. */
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        rc_flash('danger', 'The pictures are larger than the server allows (' . ini_get('post_max_size') . ' in total). Choose smaller pictures.');
        rc_back();
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(rc_csrf(), $_POST['csrf'])) {
        rc_flash('danger', 'Your session expired. Please try again.');
        rc_back();
    }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- add / edit one item ----- */
        case 'save':
            $editQuery = $id > 0 ? 'edit=' . $id : 'new=' . rawurlencode((string)($_POST['section'] ?? ''));
            $section = (string)($_POST['section'] ?? '');
            if (!isset($RC_SECTIONS[$section])) {
                rc_fail_keep('Choose the part of the page this item belongs to.', $editQuery);
            }

            $old = [];
            if ($id > 0) {
                $old = rc_rows($conn, "SELECT image_path, icon_path FROM research_content WHERE id = ?", 'i', [$id])[0] ?? null;
                if (!$old) {
                    rc_flash('danger', 'This item was deleted in the meantime.');
                    rc_back();
                }
            }

            $text = [];
            foreach ($RC_TEXT_FIELDS as $f) {
                foreach (array_keys($RC_LANGS) as $l) {
                    $v = str_replace("\r\n", "\n", trim((string)($_POST[$f][$l] ?? '')));
                    $text[$f][$l] = $f === 'body' ? $v : preg_replace('/\s+/u', ' ', $v);
                }
            }
            if ($text['title']['en'] === '') {
                rc_fail_keep('Write the English ' . strtolower(rc_label($section, 'title')) . '. It is shown when a translation is empty.', $editQuery);
            }
            if (in_array('metric', $RC_SECTIONS[$section][2], true) && $text['metric']['en'] === '') {
                rc_fail_keep('Write the English number.', $editQuery);
            }

            $link = trim((string)($_POST['link_url'] ?? ''));
            if ($link !== '' && (preg_match('/^\s*(javascript|data|vbscript):/i', $link) || strlen($link) > 500)) {
                rc_fail_keep('The link must be a page address such as research-details.php or https://...', $editQuery);
            }

            $sortRaw = trim((string)($_POST['sort_order'] ?? ''));
            if ($sortRaw === '' || !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
                $r = rc_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n
                    FROM research_content
                    WHERE section = ?", 's', [$section]);
                $sort = (int)($r[0]['n'] ?? 1);
            } else {
                $sort = (int)$sortRaw;
            }

            /* pictures: a new upload, "remove", or keep the old one */
            $files = ['image_path' => 'research_image', 'icon_path' => 'research_icon'];
            $paths = [];
            $uploaded = [];
            foreach ($files as $col => $input) {
                $new = rc_upload($input, $upErr);
                if ($upErr !== '') {
                    foreach ($uploaded as $u) {
                        rc_delete_upload($conn, $u);
                    }
                    rc_fail_keep(($col === 'image_path' ? 'Picture' : 'Icon') . ': ' . $upErr . ' Your text is kept; choose the pictures again.', $editQuery);
                }
                if ($new !== '') {
                    $uploaded[] = $new;
                    $paths[$col] = $new;
                } elseif (!empty($_POST['remove_' . $input])) {
                    $paths[$col] = '';
                } else {
                    $paths[$col] = (string)($old[$col] ?? '');
                }
            }

            $json = [];
            foreach ($RC_COLUMNS as $f => $col) {
                $json[$col] = json_encode($text[$f], JSON_UNESCAPED_UNICODE);
            }
            $active = isset($_POST['is_active']) ? 1 : 0;

            if ($id > 0) {
                $ok = rc_exec(
                    $conn,
                    "UPDATE research_content
                    SET
                        section = ?,
                        sort_order = ?,
                        link_url = ?,
                        image_path = ?,
                        icon_path = ?,
                        title_i18n = ?,
                        body_i18n = ?,
                        extra_i18n = ?,
                        metric_i18n = ?,
                        is_active = ?
                    WHERE id = ?",
                    'sisssssssii',
                    [
                        $section,
                        $sort,
                        $link,
                        $paths['image_path'],
                        $paths['icon_path'],
                        $json['title_i18n'],
                        $json['body_i18n'],
                        $json['extra_i18n'],
                        $json['metric_i18n'],
                        $active,
                        $id
                    ]
                );
                $newId = $id;
            } else {
                $ok = rc_exec(
                    $conn,
                    "INSERT INTO research_content (
                        section,
                        sort_order,
                        link_url,
                        image_path,
                        icon_path,
                        title_i18n,
                        body_i18n,
                        extra_i18n,
                        metric_i18n,
                        is_active
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    'sisssssssi',
                    [
                        $section,
                        $sort,
                        $link,
                        $paths['image_path'],
                        $paths['icon_path'],
                        $json['title_i18n'],
                        $json['body_i18n'],
                        $json['extra_i18n'],
                        $json['metric_i18n'],
                        $active
                    ]
                );
                $newId = $ok ? (int)mysqli_insert_id($conn) : 0;
            }
            if (!$ok) {
                foreach ($uploaded as $u) {
                    rc_delete_upload($conn, $u);
                }
                rc_fail_keep('The item could not be saved. Try again.', $editQuery);
            }
            foreach ($files as $col => $input) {
                if ((string)($old[$col] ?? '') !== $paths[$col]) {
                    rc_delete_upload($conn, $old[$col] ?? '');
                }
            }
            rc_flash('success', ($id > 0 ? 'Saved: ' : 'Added: ') . $text['title']['en'] . ($active ? '' : ' (hidden on the website)'));
            rc_back('', 'part-' . $section);

        /* ----- show / hide on the website ----- */
        case 'toggle':
            $row = rc_rows($conn, "SELECT section, is_active, title_i18n
                FROM research_content
                WHERE id = ?", 'i', [$id])[0] ?? null;
            if (!$row) {
                rc_flash('danger', 'This item was deleted in the meantime.');
                rc_back();
            }
            $ok = rc_exec($conn, "UPDATE research_content SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?", 'i', [$id]);
            $title = rc_json($row['title_i18n'])['en'] ?? 'Item';
            rc_flash($ok ? 'success' : 'danger', $ok ? ($title . ((int)$row['is_active'] === 1 ? ' is now hidden on the website.' : ' is now shown on the website.')) : 'The item could not be changed. Try again.');
            rc_back('', 'part-' . $row['section']);

        /* ----- move one place up or down inside its part ----- */
        case 'move':
            $row = rc_rows($conn, "SELECT section FROM research_content WHERE id = ?", 'i', [$id])[0] ?? null;
            if (!$row) {
                rc_flash('danger', 'This item was deleted in the meantime.');
                rc_back();
            }
            $ids = array_map('intval', array_column(rc_part_rows($conn, $row['section']), 'id'));
            $pos = array_search($id, $ids, true);
            $to = ($_POST['dir'] ?? '') === 'up' ? $pos - 1 : $pos + 1;
            if ($pos !== false && $to >= 0 && $to < count($ids)) {
                [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
                foreach ($ids as $i => $rid) {
                    rc_exec($conn, "UPDATE research_content SET sort_order = ? WHERE id = ?", 'ii', [$i + 1, $rid]);
                }
            }
            rc_back('', 'item-' . $id);

        /* ----- delete one item ----- */
        case 'delete':
            $row = rc_rows($conn, "SELECT section, image_path, icon_path, title_i18n
                FROM research_content
                WHERE id = ?", 'i', [$id])[0] ?? null;
            $ok = $row && rc_exec($conn, "DELETE FROM research_content WHERE id = ?", 'i', [$id]);
            if ($ok) {
                rc_delete_upload($conn, $row['image_path']);
                rc_delete_upload($conn, $row['icon_path']);
            }
            rc_flash($ok ? 'success' : 'danger', $ok ? 'Deleted: ' . (rc_json($row['title_i18n'])['en'] ?? 'item') : 'The item could not be deleted. It may already be gone.');
            rc_back('', $row ? 'part-' . $row['section'] : '');

        default:
            rc_flash('danger', 'Unknown action.');
            rc_back();
    }
}

/* ---------- Load ---------- */
$rcFlash = $_SESSION['rc_flash'] ?? null;
unset($_SESSION['rc_flash']);

$rcParts = array_fill_keys(array_keys($RC_SECTIONS), []);
$rcEdit = null;
$rcMode = 'list';
if ($rcDbError === '') {
    $res = mysqli_query($conn, "SELECT *
        FROM research_content
        ORDER BY FIELD(section, 'hero', 'stat', 'enterprise', 'area_intro', 'area_card', 'area_text'),
        sort_order ASC, id DESC");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        if (isset($rcParts[$row['section']])) {
            $rcParts[$row['section']][] = $row;
        }
    }

    if (isset($_GET['edit'])) {
        $rcEdit = rc_rows($conn, "SELECT * FROM research_content WHERE id = ?", 'i', [(int)$_GET['edit']])[0] ?? null;
        if ($rcEdit) {
            $rcMode = 'edit';
        } else {
            $rcFlash = ['type' => 'danger', 'text' => 'This item was not found. It may have been deleted.'];
        }
    } elseif (isset($_GET['new'])) {
        $rcMode = 'new';
    }
}

/* Values for the editor */
$rcForm = null;
if ($rcMode !== 'list') {
    $newSection = (string)($_GET['new'] ?? '');
    $rcForm = [
        'id' => $rcEdit ? (int)$rcEdit['id'] : 0,
        'section' => $rcEdit ? (string)$rcEdit['section'] : (isset($RC_SECTIONS[$newSection]) ? $newSection : 'hero'),
        'sort_order' => $rcEdit ? (string)(int)$rcEdit['sort_order'] : '',
        'link_url' => $rcEdit ? (string)$rcEdit['link_url'] : '',
        'is_active' => $rcEdit ? (int)$rcEdit['is_active'] : 1,
        'image_path' => $rcEdit ? trim((string)$rcEdit['image_path']) : '',
        'icon_path' => $rcEdit ? trim((string)$rcEdit['icon_path']) : '',
    ];
    foreach ($RC_COLUMNS as $f => $col) {
        $data = $rcEdit ? rc_json($rcEdit[$col]) : [];
        foreach (array_keys($RC_LANGS) as $l) {
            $rcForm[$f][$l] = (string)($data[$l] ?? '');
        }
    }
    if ($rcMode === 'new') {
        $r = rc_rows($conn, "SELECT COALESCE(MAX(sort_order), 0) + 1 AS n
            FROM research_content
            WHERE section = ?", 's', [$rcForm['section']]);
        $rcForm['sort_order'] = (string)(int)($r[0]['n'] ?? 1);
    }

    
    $old = $_SESSION['rc_old'] ?? null;
    unset($_SESSION['rc_old']);
    if ($old) {
        if (isset($RC_SECTIONS[$old['section']])) {
            $rcForm['section'] = $old['section'];
        }
        $rcForm['sort_order'] = $old['sort_order'];
        $rcForm['link_url'] = $old['link_url'];
        $rcForm['is_active'] = (int)$old['is_active'];
        foreach ($RC_TEXT_FIELDS as $f) {
            foreach (array_keys($RC_LANGS) as $l) {
                $rcForm[$f][$l] = (string)($old[$f][$l] ?? '');
            }
        }
    }
}

/* Next order number of every part */
$rcNextOrder = [];
foreach ($rcParts as $key => $rows) {
    $max = 0;
    foreach ($rows as $r) {
        $max = max($max, (int)$r['sort_order']);
    }
    $rcNextOrder[$key] = $max + 1;
}
$rcTotal = array_sum(array_map('count', $rcParts));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Research Page</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        /* ===== Research page admin (rc-*): same look as the notice, subscriber and review pages ===== */
        .main-panel .content-wrapper {
            padding-left: 14px !important;
            padding-right: 14px !important
        }

        .rc {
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
            --serif: Georgia,"Times New Roman",Times,serif;
            max-width: 1240px;
            margin: 0 auto;
            color: var(--ink);
            font-size: 14.5px
        }

        .rc *,
        .rc *::before,
        .rc *::after {
            box-sizing: border-box
        }

        .rc :focus-visible {
            outline: 2px solid var(--maroon);
            outline-offset: 2px
        }

        .rc [hidden] {
            display: none !important
        }

        /* page header */
        .rc-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            flex-wrap: wrap;
            padding: 6px 2px 22px;
            border-bottom: 1px solid var(--rule);
            margin-bottom: 22px
        }

        .rc-head h1 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 34px;
            line-height: 1.15;
            margin: 0 0 8px;
            letter-spacing: -.01em
        }

        .rc-head p {
            margin: 0;
            color: var(--slate);
            max-width: 64ch;
            line-height: 1.55
        }

        .rc-head-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap
        }

        /* buttons */
        .rc-btn {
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
            transition: background-color .15s ease,border-color .15s ease,color .15s ease
        }

        .rc-btn:hover {
            text-decoration: none
        }

        .rc-btn.primary {
            background: var(--maroon);
            color: #fff
        }

        .rc-btn.primary:hover {
            background: var(--maroon-ink);
            color: #fff
        }

        .rc-btn.ghost {
            background: var(--paper);
            color: var(--ink);
            border-color: var(--rule)
        }

        .rc-btn.ghost:hover {
            border-color: #b9c1cd;
            color: var(--ink)
        }

        .rc-btn.quiet {
            color: var(--slate);
            padding: 0 12px
        }

        .rc-btn.quiet:hover {
            color: var(--ink);
            background: var(--board)
        }

        .rc-btn.danger {
            background: var(--danger);
            color: #fff
        }

        .rc-btn.danger:hover {
            background: #912018
        }

        .rc-btn.small {
            height: 36px;
            padding: 0 12px;
            font-size: 13.5px
        }

        .rc-icon {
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
            text-decoration: none
        }

        .rc-icon:hover {
            color: var(--ink);
            border-color: #b9c1cd;
            text-decoration: none
        }

        .rc-icon:disabled {
            opacity: .35;
            cursor: default
        }

        .rc-icon.off {
            color: var(--warn);
            border-color: #f0d9b5;
            background: #fdf8ef
        }

        .rc-icon.del:hover {
            color: var(--danger);
            border-color: #f1b6b0
        }

        /* messages */
        .rc-flash {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            border-radius: 8px;
            padding: 12px 14px;
            margin: 0 0 20px;
            font-weight: 600;
            border: 1px solid
        }

        .rc-flash.ok {
            background: #f0f8f3;
            border-color: #b7dfc6;
            color: #17573a
        }

        .rc-flash.err {
            background: #fdf3f2;
            border-color: #f3c3bd;
            color: #912018
        }

        .rc-flash button {
            margin-left: auto;
            border: 0;
            background: transparent;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            color: inherit
        }

        /* the page, part by part: a numbered spine down the left */
        .rc-outline {
            list-style: none;
            margin: 0;
            padding: 0;
            counter-reset: none
        }

        .rc-part {
            position: relative;
            padding: 0 0 26px 58px;
            scroll-margin-top: 90px
        }

        .rc-part::before {
            content: "";
            position: absolute;
            left: 19px;
            top: 40px;
            bottom: 0;
            width: 2px;
            background: var(--rule)
        }

        .rc-part:last-child::before {
            display: none
        }

        .rc-part-h {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin: 0 0 12px
        }

        .rc-part-n {
            position: absolute;
            left: 0;
            top: 0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--paper);
            border: 2px solid var(--maroon);
            color: var(--maroon);
            font-family: var(--serif);
            font-size: 19px;
            display: flex;
            align-items: center;
            justify-content: center
        }

        .rc-part-t {
            flex: 1;
            min-width: 0;
            padding-top: 2px
        }

        .rc-part-t h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 23px;
            line-height: 1.25;
            margin: 0 0 3px
        }

        .rc-part-t h2 span {
            font-family: system-ui,-apple-system,"Segoe UI",sans-serif;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--slate);
            margin-left: 8px;
            vertical-align: 3px
        }

        .rc-part-t p {
            margin: 0;
            color: var(--slate);
            font-size: 13.5px;
            line-height: 1.5
        }

        .rc-none {
            margin: 0;
            padding: 16px 18px;
            border: 1px dashed #cdd3dc;
            border-radius: 10px;
            color: var(--slate);
            font-size: 13.5px;
            background: #fbfcfd
        }

        .rc-items {
            list-style: none;
            margin: 0;
            padding: 0;
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            overflow: hidden
        }

        .rc-item {
            display: grid;
            grid-template-columns: 84px minmax(0,1fr) auto;
            gap: 16px;
            align-items: center;
            padding: 14px 16px;
            border-top: 1px solid #edf0f4;
            scroll-margin-top: 90px
        }

        .rc-item:first-child {
            border-top: 0
        }

        .rc-item:target {
            background: #fbf6f7
        }

        .rc-item.is-off .rc-thumb,
        .rc-item.is-off .rc-item-title,
        .rc-item.is-off .rc-item-text {
            opacity: .55
        }

        .rc-thumb {
            position: relative;
            width: 84px;
            height: 62px;
            border-radius: 8px;
            background: var(--board);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            color: #98a1b0;
            font-size: 20px
        }

        .rc-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block
        }

        .rc-thumb img.badge-icon {
            position: absolute;
            right: 4px;
            bottom: 4px;
            width: 24px;
            height: 24px;
            object-fit: contain;
            background: #fff;
            border-radius: 6px;
            padding: 2px;
            box-shadow: 0 1px 3px rgba(0,0,0,.18)
        }

        .rc-thumb.metric {
            background: #f8e9ec;
            color: var(--maroon);
            font-family: var(--serif);
            font-size: 15px;
            line-height: 1.15;
            text-align: center;
            padding: 6px
        }

        .rc-thumb.metric span {
            overflow-wrap: break-word;
            min-width: 0
        }

        .rc-item.is-plain {
            grid-template-columns: minmax(0,1fr) auto
        }

        .rc-kicker {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--maroon);
            margin-bottom: 2px
        }

        .rc-item-title {
            font-family: var(--serif);
            font-size: 17px;
            line-height: 1.35;
            color: var(--ink);
            text-decoration: none
        }

        .rc-item-title:hover {
            color: var(--maroon);
            text-decoration: underline
        }

        .rc-item-text {
            margin: 4px 0 0;
            color: var(--slate);
            font-size: 13.5px;
            line-height: 1.5
        }

        .rc-item-meta {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 8px;
            font-size: 12.5px;
            color: var(--slate)
        }

        .rc-pips {
            display: inline-flex;
            gap: 3px
        }

        .rc-pip {
            font-size: 10.5px;
            font-weight: 700;
            line-height: 16px;
            padding: 0 5px;
            border-radius: 4px;
            border: 1px solid var(--rule);
            color: #98a1b0;
            background: #fff
        }

        .rc-pip.ok {
            background: #e8f4ed;
            border-color: #bfe0cc;
            color: var(--ok)
        }

        .rc-hidden-tag {
            color: var(--warn);
            font-weight: 700
        }

        .rc-link-tag {
            overflow-wrap: anywhere
        }

        .rc-item-actions {
            display: flex;
            gap: 6px;
            align-items: center
        }

        .rc-item-actions form {
            display: inline-flex;
            gap: 4px;
            margin: 0
        }

        .rc-move {
            padding-right: 6px;
            margin-right: 2px !important;
            border-right: 1px solid var(--rule)
        }

        /* editor */
        .rc-editor {
            scroll-margin-top: 80px
        }

        .rc-toolbar {
            position: sticky;
            top: 70px;
            z-index: 20;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            background: #fff;
            border: 1px solid var(--rule);
            border-radius: 12px;
            padding: 10px 12px 10px 18px;
            margin: 0 0 16px;
            box-shadow: 0 6px 18px rgba(28,34,48,.06)
        }

        .rc-toolbar h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 21px;
            margin: 0
        }

        .rc-toolbar h2 small {
            font-family: system-ui,-apple-system,"Segoe UI",sans-serif;
            font-size: 13px;
            font-weight: 700;
            color: var(--maroon);
            margin-left: 8px
        }

        .rc-toolbar-r {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap
        }

        .rc-lang {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 2px;
            padding: 3px;
            background: var(--board);
            border-radius: 10px;
            margin-right: 6px
        }

        .rc-seg {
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
            font-size: 13.5px
        }

        .rc-seg:hover {
            color: var(--ink)
        }

        .rc-seg.active {
            background: #fff;
            color: var(--ink);
            box-shadow: 0 1px 2px rgba(28,34,48,.12)
        }

        .rc-seg .dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            border: 1.5px solid #b6bdc9;
            display: inline-block
        }

        .rc-seg .dot.ok {
            background: var(--ok);
            border-color: var(--ok)
        }

        .rc-seg .dot.miss {
            border-color: var(--warn)
        }

        .rc-seg .req,
        .rc .req {
            color: var(--danger)
        }

        .rc-work {
            display: grid;
            grid-template-columns: minmax(0,1fr) 360px;
            gap: 20px;
            align-items: start
        }

        .rc-card {
            background: var(--paper);
            border: 1px solid var(--rule);
            border-radius: 12px;
            padding: 20px 22px
        }

        .rc-card + .rc-card {
            margin-top: 16px
        }

        .rc-card h3 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 19px;
            margin: 0 0 14px
        }

        .rc-note {
            margin: 0 0 18px;
            padding: 10px 12px;
            border-radius: 8px;
            background: var(--board);
            color: var(--slate);
            font-size: 13px
        }

        .rc-field {
            margin: 0 0 18px
        }

        .rc .rc-field label,
        .rc-label {
            display: block;
            font-weight: 700;
            font-size: 13px;
            margin: 0 0 6px;
            color: var(--ink)
        }

        .rc-input,
        .rc-textarea {
            width: 100%;
            border: 1px solid #cdd3dc;
            border-radius: 8px;
            background: #fff;
            color: var(--ink);
            font-size: 14.5px
        }

        .rc-input {
            height: 42px;
            padding: 0 12px
        }

        select.rc-input {
            padding-right: 8px
        }

        .rc-textarea {
            min-height: 150px;
            padding: 10px 12px;
            line-height: 1.65;
            resize: vertical
        }

        .rc-input:focus,
        .rc-textarea:focus {
            outline: none;
            border-color: var(--maroon);
            box-shadow: 0 0 0 3px rgba(137,12,37,.10)
        }

        .rc-input::placeholder,
        .rc-textarea::placeholder {
            color: #a7afbb
        }

        .rc-help {
            margin: 6px 0 0;
            color: var(--slate);
            font-size: 12.5px;
            line-height: 1.5
        }

        .rc-grid-2 {
            display: grid;
            grid-template-columns: 110px minmax(0,1fr);
            gap: 14px
        }

        .rc-grid-2 .rc-field {
            margin-bottom: 0
        }

        .rc-more {
            margin-top: 6px;
            border-top: 1px solid var(--rule);
            padding-top: 12px
        }

        .rc-more summary {
            cursor: pointer;
            font-weight: 700;
            font-size: 13.5px;
            color: var(--slate);
            list-style-position: inside
        }

        .rc-more summary span {
            font-weight: 500;
            color: #98a1b0;
            margin-left: 6px
        }

        .rc-more[open] summary {
            margin-bottom: 14px
        }

        /* visible switch */
        .rc .rc-switch {
            display: inline-flex !important;
            align-items: center;
            gap: 10px;
            height: 42px;
            margin: 0 !important;
            cursor: pointer;
            font-weight: 700
        }

        .rc-switch input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px
        }

        .rc-switch .track {
            width: 42px;
            height: 24px;
            border-radius: 999px;
            background: #c5ccd6;
            position: relative;
            transition: background-color .15s ease;
            flex: none
        }

        .rc-switch .track::after {
            content: "";
            position: absolute;
            top: 3px;
            left: 3px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(0,0,0,.2);
            transition: transform .15s ease
        }

        .rc-switch input:checked + .track {
            background: var(--ok)
        }

        .rc-switch input:checked + .track::after {
            transform: translateX(18px)
        }

        .rc-switch input:focus-visible + .track {
            outline: 2px solid var(--maroon);
            outline-offset: 2px
        }

        .rc-switch input:checked ~ span:last-child {
            color: var(--ok)
        }

        .rc-switch input:not(:checked) ~ span:last-child {
            color: var(--warn)
        }

        /* picture slots */
        .rc-file {
            display: grid;
            grid-template-columns: 76px minmax(0,1fr);
            gap: 14px;
            align-items: start;
            padding: 12px;
            border: 1px solid var(--rule);
            border-radius: 10px;
            margin: 0 0 12px
        }

        .rc-file.is-new {
            border-color: #9cc9b3;
            background: #f6fbf8
        }

        .rc-file.is-removed {
            border-style: dashed
        }

        .rc-file-thumb {
            width: 76px;
            height: 76px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            color: #98a1b0;
            font-size: 22px;
            border: 1px dashed #c6cdd8;
            background-color: #fff;
            background-image: linear-gradient(45deg,#f1f3f6 25%,transparent 25%,transparent 75%,#f1f3f6 75%),linear-gradient(45deg,#f1f3f6 25%,transparent 25%,transparent 75%,#f1f3f6 75%);
            background-size: 14px 14px;
            background-position: 0 0,7px 7px
        }

        .rc-file.has-file .rc-file-thumb {
            border-style: solid;
            border-color: var(--rule)
        }

        .rc-file-thumb img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            display: block
        }

        .rc-file.is-removed .rc-file-thumb {
            opacity: .45
        }

        .rc-file-top {
            display: flex;
            flex-direction: column;
            gap: 2px
        }

        .rc .rc-file-label {
            margin: 0 !important
        }

        .rc-file-name {
            color: var(--slate);
            font-size: 12.5px;
            overflow-wrap: anywhere
        }

        .rc-file.is-new .rc-file-name {
            color: var(--ok);
            font-weight: 600
        }

        .rc-file.is-removed .rc-file-name {
            color: var(--danger)
        }

        .rc-file-error {
            margin: 6px 0 0;
            color: var(--danger);
            font-size: 12.5px;
            font-weight: 600
        }

        .rc-file-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 10px
        }

        .rc-file-pick {
            position: relative
        }

        .rc-file-pick input[type=file] {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            font-size: 0
        }

        .rc-file-pick:focus-within {
            outline: 2px solid var(--maroon);
            outline-offset: 2px
        }

        .rc .rc-file-remove {
            display: inline-flex !important;
            align-items: center;
            gap: 6px;
            margin: 0 0 0 4px !important;
            font-size: 13px !important;
            color: var(--slate) !important;
            cursor: pointer
        }

        .rc-file-remove input {
            width: 16px;
            height: 16px;
            margin: 0;
            accent-color: var(--danger)
        }

        .rc-file-remove:has(input:disabled) {
            opacity: .45
        }

        /* delete dialog */
        .rc-dialog {
            border: 0;
            border-radius: 12px;
            padding: 24px;
            width: min(470px,calc(100% - 32px));
            box-shadow: 0 24px 60px rgba(18,22,32,.25);
            color: var(--ink)
        }

        .rc-dialog::backdrop {
            background: rgba(18,22,32,.42)
        }

        .rc-dialog h2 {
            font-family: var(--serif);
            font-weight: 400;
            font-size: 22px;
            margin: 0 0 8px
        }

        .rc-dialog p {
            color: var(--slate);
            margin: 0 0 6px;
            line-height: 1.55
        }

        .rc-dialog .what {
            font-family: var(--serif);
            font-size: 17px;
            color: var(--ink);
            margin: 10px 0 14px
        }

        .rc-dialog-f {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 20px
        }

        @media (max-width:1100px) {
            .rc-work {
                grid-template-columns: 1fr
            }
        }

        @media (max-width:760px) {
            .rc-toolbar {
                position: static
            }

            .rc-part {
                padding-left: 0
            }

            .rc-part::before {
                display: none
            }

            .rc-part-n {
                position: static;
                flex: none;
                width: 34px;
                height: 34px;
                font-size: 16px
            }

            .rc-part-h {
                flex-wrap: wrap
            }

            .rc-item {
                grid-template-columns: 64px minmax(0,1fr);
                gap: 12px
            }

            .rc-thumb {
                width: 64px;
                height: 52px
            }

            .rc-item.is-stat {
                grid-template-columns: 84px minmax(0,1fr)
            }

            .rc-item.is-stat .rc-thumb {
                width: 84px;
                height: 58px;
                font-size: 14px
            }

            .rc-item.is-plain {
                grid-template-columns: minmax(0,1fr)
            }

            .rc-item-actions {
                grid-column: 1 / -1;
                justify-content: flex-end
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
                    <div class="rc">

                        <header class="rc-head">
                            <div>
                                <h1><i class="fa-brands fa-researchgate"></i> Research page</h1>
                                <p>Everything on the research page, in the order visitors see it. Each part holds its own items, and every text has five languages.</p>
                            </div>
                            <?php if (!$rcDbError && $rcMode === 'list'): ?>
                                <div class="rc-head-actions">
                                    <a class="rc-btn primary" href="<?= rc_e($RC_PAGE) ?>?new=hero#rc-editor"><i class="fa-solid fa-plus"></i> Add item</a>
                                </div>
                            <?php endif; ?>
                        </header>

                        <?php if ($rcFlash): ?>
                            <div class="rc-flash <?= $rcFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                                <i class="fa-solid <?= $rcFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                                <span><?= rc_e($rcFlash['text']) ?></span>
                                <button type="button" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                            </div>
                        <?php endif; ?>

                        <?php if ($rcDbError): ?>
                            <div class="rc-flash err"><i class="fa-solid fa-database"></i> <span><?= rc_e($rcDbError) ?></span></div>

                        <?php elseif ($rcMode === 'list'): ?>

                        <!-- ===== The page, part by part ===== -->
                        <ol class="rc-outline">
                            <?php $n = 0; foreach ($RC_SECTIONS as $key => $sec): $n++; $rows = $rcParts[$key]; ?>
                                <li class="rc-part" id="part-<?= $key ?>">
                                    <div class="rc-part-h">
                                        <span class="rc-part-n" aria-hidden="true"><?= $n ?></span>
                                        <div class="rc-part-t">
                                            <h2><?= rc_e($sec[0]) ?> <span><?= count($rows) === 1 ? '1 item' : count($rows) . ' items' ?></span></h2>
                                            <p><?= rc_e($sec[1]) ?></p>
                                        </div>
                                        <a class="rc-btn ghost small" href="<?= rc_e($RC_PAGE) ?>?new=<?= $key ?>#rc-editor"><i class="fa-solid fa-plus"></i> Add</a>
                                    </div>

                                    <?php if (!$rows): ?>
                                        <p class="rc-none">Nothing here yet, so this part is not shown on the website.</p>
                                    <?php else: ?>
                                        <ul class="rc-items">
                                            <?php foreach ($rows as $i => $row):
                                                $t = [];
                                                foreach ($RC_COLUMNS as $f => $col) {
                                                    $t[$f] = rc_json($row[$col]);
                                                }
                                                $title = trim((string)($t['title']['en'] ?? ''));
                                                $active = (int)$row['is_active'] === 1;
                                                $img = trim((string)$row['image_path']);
                                                $icon = trim((string)$row['icon_path']);
                                                $used = array_values(array_intersect($sec[2], $RC_TEXT_FIELDS));
                                            ?>
                                                <?php $plain = $key !== 'stat' && !array_intersect(['image', 'icon'], $sec[2]) && trim((string)$row['image_path']) === '' && trim((string)$row['icon_path']) === ''; ?>
                                                <li class="rc-item<?= $active ? '' : ' is-off' ?><?= $key === 'stat' ? ' is-stat' : '' ?><?= $plain ? ' is-plain' : '' ?>" id="item-<?= (int)$row['id'] ?>">
                                                    <?php if (!$plain): ?>
                                                    <div class="rc-thumb<?= $key === 'stat' ? ' metric' : '' ?>">
                                                        <?php if ($key === 'stat'): ?>
                                                            <span><?= rc_e(($t['metric']['en'] ?? '') !== '' ? $t['metric']['en'] : '—') ?></span>
                                                        <?php elseif ($img !== '' || $icon !== ''): ?>
                                                            <img src="<?= rc_e(rc_src($img !== '' ? $img : $icon)) ?>" alt="" loading="lazy">
                                                            <?php if ($img !== '' && $icon !== ''): ?><img class="badge-icon" src="<?= rc_e(rc_src($icon)) ?>" alt="" loading="lazy"><?php endif; ?>
                                                        <?php else: ?>
                                                            <i class="fa-regular fa-image" aria-hidden="true"></i>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php endif; ?>
                                                    <div class="rc-item-main">
                                                        <?php if (trim((string)($t['extra']['en'] ?? '')) !== ''): ?>
                                                            <span class="rc-kicker">Part heading: <?= rc_e($t['extra']['en']) ?></span>
                                                        <?php endif; ?>
                                                        <a class="rc-item-title" href="<?= rc_e($RC_PAGE) ?>?edit=<?= (int)$row['id'] ?>#rc-editor"><?= rc_e($title !== '' ? $title : 'Untitled') ?></a>
                                                        <?php if (trim((string)($t['body']['en'] ?? '')) !== ''): ?>
                                                            <p class="rc-item-text"><?= rc_e(rc_cut($t['body']['en'], 150)) ?></p>
                                                        <?php endif; ?>
                                                        <div class="rc-item-meta">
                                                            <span class="rc-pips" title="Languages with every text filled in">
                                                                <?php foreach ($RC_LANGS as $l => $lname):
                                                                    $done = true;
                                                                    foreach ($used as $f) {
                                                                        if (trim((string)($t[$f]['en'] ?? '')) !== '' && trim((string)($t[$f][$l] ?? '')) === '') {
                                                                            $done = false;
                                                                        }
                                                                    }
                                                                ?>
                                                                    <span class="rc-pip<?= $done ? ' ok' : '' ?>" title="<?= rc_e($lname . ($done ? ': complete' : ': English is shown')) ?>"><?= strtoupper($l) ?></span>
                                                                <?php endforeach; ?>
                                                            </span>
                                                            <?php if (!$active): ?><span class="rc-hidden-tag"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Hidden on the website</span><?php endif; ?>
                                                            <?php if (trim((string)$row['link_url']) !== ''): ?><span class="rc-link-tag"><i class="fa-solid fa-link" aria-hidden="true"></i> <?= rc_e($row['link_url']) ?></span><?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="rc-item-actions">
                                                        <form method="post" class="rc-move">
                                                            <?= rc_csrf_field() ?>
                                                            <input type="hidden" name="action" value="move">
                                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                            <button type="submit" name="dir" value="up" class="rc-icon" title="Move up" aria-label="Move up"<?= $i === 0 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-up"></i></button>
                                                            <button type="submit" name="dir" value="down" class="rc-icon" title="Move down" aria-label="Move down"<?= $i === count($rows) - 1 ? ' disabled' : '' ?>><i class="fa-solid fa-arrow-down"></i></button>
                                                        </form>
                                                        <form method="post">
                                                            <?= rc_csrf_field() ?>
                                                            <input type="hidden" name="action" value="toggle">
                                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                            <button type="submit" class="rc-icon<?= $active ? '' : ' off' ?>" title="<?= $active ? 'Hide on the website' : 'Show on the website' ?>" aria-label="<?= $active ? 'Hide on the website' : 'Show on the website' ?>"><i class="fa-regular <?= $active ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
                                                        </form>
                                                        <a class="rc-icon" href="<?= rc_e($RC_PAGE) ?>?edit=<?= (int)$row['id'] ?>#rc-editor" title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></a>
                                                        <button type="button" class="rc-icon del" title="Delete" aria-label="Delete" data-rc-delete="<?= (int)$row['id'] ?>" data-rc-title="<?= rc_e($title !== '' ? $title : 'Untitled') ?>"><i class="fa-solid fa-trash"></i></button>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>

                        <form method="post" id="rcDeleteOne">
                            <?= rc_csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="">
                        </form>
                        <dialog class="rc-dialog" id="rcConfirm" aria-labelledby="rcConfirmTitle">
                            <h2 id="rcConfirmTitle">Delete this item?</h2>
                            <p class="what" data-rc-what></p>
                            <p>It is removed from the research page in all five languages, together with its pictures. To take it off the page for a while, hide it instead.</p>
                            <div class="rc-dialog-f">
                                <button type="button" class="rc-btn quiet" data-rc-cancel>Cancel</button>
                                <button type="button" class="rc-btn danger" data-rc-ok><i class="fa-solid fa-trash"></i> Delete</button>
                            </div>
                        </dialog>

                        <?php else: ?>

                        <!-- ===== Editor ===== -->
                        <?php
                            $sec = $RC_SECTIONS[$rcForm['section']];
                            $usedText = array_values(array_intersect($sec[2], $RC_TEXT_FIELDS));
                            $unusedText = array_values(array_diff($RC_TEXT_FIELDS, $sec[2]));
                            $usedSide = array_values(array_intersect($sec[2], ['icon', 'image']));
                            $unusedSide = array_values(array_diff(['icon', 'image', 'link'], $sec[2]));
                            $fileInfo = ['image' => ['research_image', 'image_path'], 'icon' => ['research_icon', 'icon_path']];

                            $textField = function ($f, $l) use ($rcForm, $RC_FIELDS, $RC_LANGS) {
                                $kind = $RC_FIELDS[$f][2];
                                $name = $f . '[' . $l . ']';
                                $id = 'rc-' . $f . '-' . $l;
                                $val = $rcForm[$f][$l];
                                $ph = $l === 'en' ? '' : ($rcForm[$f]['en'] !== '' ? $rcForm[$f]['en'] : '');
                                $html = '<div class="rc-field" data-field="' . $f . '">';
                                $html .= '<label for="' . $id . '"><span data-rc-label="' . $f . '">' . rc_e(rc_label($rcForm['section'], $f)) . '</span>'
                                    . ($l === 'en' && $f === 'title' ? ' <span class="req">*</span>' : '') . '</label>';
                                if ($kind === 'textarea') {
                                    $html .= '<textarea class="rc-textarea" id="' . $id . '" name="' . $name . '" rows="5" data-rc-text="' . $f . '" data-lang="' . $l . '"'
                                        . ($ph !== '' ? ' placeholder="' . rc_e(rc_cut($ph, 160)) . '"' : '') . '>' . rc_e($val) . '</textarea>';
                                } else {
                                    $html .= '<input type="text" class="rc-input" id="' . $id . '" name="' . $name . '" value="' . rc_e($val) . '" maxlength="1000" data-rc-text="' . $f . '" data-lang="' . $l . '"'
                                        . ($ph !== '' ? ' placeholder="' . rc_e($ph) . '"' : '') . ($l === 'en' && $f === 'title' ? ' required' : '') . '>';
                                }
                                if ($RC_FIELDS[$f][1] !== '' && $l === 'en') {
                                    $html .= '<p class="rc-help">' . rc_e($RC_FIELDS[$f][1]) . '</p>';
                                }
                                return $html . '</div>';
                            };

                            $sideField = function ($f) use ($rcForm, $RC_FIELDS, $fileInfo) {
                                if ($f === 'link') {
                                    return '<div class="rc-field" data-field="link"><label for="rcLink">Link</label>'
                                        . '<input type="text" class="rc-input" id="rcLink" name="link_url" maxlength="500" placeholder="research-details.php" value="' . rc_e($rcForm['link_url']) . '">'
                                        . '<p class="rc-help">' . rc_e($RC_FIELDS['link'][1]) . '</p></div>';
                                }
                                [$input, $col] = $fileInfo[$f];
                                $cur = $rcForm[$col];
                                $html = '<div class="rc-file' . ($cur !== '' ? ' has-file' : '') . '" data-field="' . $f . '" data-rc-file data-current="' . rc_e(rc_src($cur)) . '" data-current-name="' . rc_e($cur !== '' ? basename($cur) : '') . '">';
                                $html .= '<div class="rc-file-thumb" data-rc-thumb aria-hidden="true">' . ($cur !== '' ? '<img src="' . rc_e(rc_src($cur)) . '" alt="">' : '<i class="fa-regular fa-image"></i>') . '</div>';
                                $html .= '<div class="rc-file-body"><div class="rc-file-top"><label class="rc-file-label" for="rc-file-' . $f . '">' . rc_e($RC_FIELDS[$f][0]) . '</label>'
                                    . '<span class="rc-file-name" data-rc-name>' . ($cur !== '' ? rc_e(basename($cur)) : 'No picture') . '</span></div>';
                                $html .= '<p class="rc-help">' . rc_e($RC_FIELDS[$f][1]) . '</p><p class="rc-file-error" data-rc-error role="alert" hidden></p>';
                                $html .= '<div class="rc-file-actions"><span class="rc-btn ghost small rc-file-pick"><input type="file" id="rc-file-' . $f . '" name="' . $input . '" accept="image/jpeg,image/png,image/webp,image/gif" data-rc-input>'
                                    . '<i class="fa-solid fa-arrow-up-from-bracket"></i> <span data-rc-pick-text>' . ($cur !== '' ? 'Replace' : 'Choose picture') . '</span></span>'
                                    . '<button type="button" class="rc-btn quiet small" data-rc-undo hidden>Cancel</button>';
                                if ($cur !== '') {
                                    $html .= '<label class="rc-file-remove"><input type="checkbox" name="remove_' . $input . '" value="1" data-rc-remove> Remove</label>';
                                }
                                return $html . '</div></div></div>';
                            };
                        ?>
                        <form method="post" enctype="multipart/form-data" class="rc-editor" id="rc-editor" data-rc-editor data-lang="en" novalidate>
                            <?= rc_csrf_field() ?>
                            <input type="hidden" name="action" value="save">
                            <input type="hidden" name="id" value="<?= (int)$rcForm['id'] ?>">

                            <div class="rc-toolbar">
                                <h2><?= $rcMode === 'edit' ? 'Edit item' : 'New item' ?> <small data-rc-part-name><?= rc_e($sec[0]) ?></small></h2>
                                <div class="rc-toolbar-r">
                                    <div class="rc-lang" role="tablist" aria-label="Language">
                                        <?php foreach ($RC_LANGS as $l => $lname): ?>
                                            <button type="button" role="tab" class="rc-seg<?= $l === 'en' ? ' active' : '' ?>" data-rc-lang="<?= $l ?>" aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                                                <i class="dot" aria-hidden="true"></i><?= rc_e($lname) ?><?= $l === 'en' ? ' <span class="req">*</span>' : '' ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <a class="rc-btn quiet" href="<?= rc_e($RC_PAGE) ?>#part-<?= rc_e($rcForm['section']) ?>">Cancel</a>
                                    <button type="submit" class="rc-btn primary"><i class="fa-solid fa-floppy-disk"></i> <?= $rcMode === 'edit' ? 'Save changes' : 'Add item' ?></button>
                                </div>
                            </div>

                            <div class="rc-work">
                                <div class="rc-card rc-main">
                                    <p class="rc-note">English is required. A language left empty shows the English text on the website.</p>
                                    <?php foreach ($RC_LANGS as $l => $lname): ?>
                                        <div class="rc-pane" data-rc-pane="<?= $l ?>"<?= $l === 'en' ? '' : ' hidden' ?>>
                                            <div data-rc-used>
                                                <?php foreach ($usedText as $f) echo $textField($f, $l); ?>
                                            </div>
                                            <details class="rc-more" data-rc-more<?= $unusedText ? '' : ' hidden' ?>>
                                                <summary>Other fields <span>this part of the page does not normally show them</span></summary>
                                                <div data-rc-unused>
                                                    <?php foreach ($unusedText as $f) echo $textField($f, $l); ?>
                                                </div>
                                            </details>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <aside class="rc-side">
                                    <div class="rc-card">
                                        <h3>Place on the page</h3>
                                        <div class="rc-field">
                                            <label for="rcSection">Part of the page</label>
                                            <select class="rc-input" id="rcSection" name="section" data-rc-section>
                                                <?php $n = 0; foreach ($RC_SECTIONS as $key => $s): $n++; ?>
                                                    <option value="<?= $key ?>"<?= $rcForm['section'] === $key ? ' selected' : '' ?>><?= $n ?>. <?= rc_e($s[0]) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="rc-help" data-rc-part-hint><?= rc_e($sec[1]) ?></p>
                                        </div>
                                        <div class="rc-grid-2">
                                            <div class="rc-field">
                                                <label for="rcOrder">Order</label>
                                                <input type="number" class="rc-input" id="rcOrder" name="sort_order" value="<?= rc_e($rcForm['sort_order']) ?>" step="1" data-rc-order>
                                            </div>
                                            <div class="rc-field">
                                                <span class="rc-label">On the website</span>
                                                <label class="rc-switch">
                                                    <input type="checkbox" name="is_active" value="1"<?= $rcForm['is_active'] ? ' checked' : '' ?> data-rc-active>
                                                    <span class="track" aria-hidden="true"></span>
                                                    <span data-rc-active-text><?= $rcForm['is_active'] ? 'Shown' : 'Hidden' ?></span>
                                                </label>
                                            </div>
                                        </div>
                                        <p class="rc-help">Lower numbers come first inside the part.</p>
                                    </div>

                                    <div class="rc-card">
                                        <h3>Pictures</h3>
                                        <div data-rc-used-side>
                                            <?php foreach ($usedSide as $f) echo $sideField($f); ?>
                                        </div>
                                        <p class="rc-help" data-rc-no-pictures<?= $usedSide ? ' hidden' : '' ?>>This part of the page has no pictures.</p>
                                        <details class="rc-more" data-rc-more-side>
                                            <summary>Other fields <span>pictures or a link this part does not normally show</span></summary>
                                            <div data-rc-unused-side>
                                                <?php foreach ($unusedSide as $f) echo $sideField($f); ?>
                                            </div>
                                        </details>
                                    </div>
                                </aside>
                            </div>
                        </form>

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

                    if (!targetMenu) {
                        return;
                    }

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

    <?php if (!$rcDbError): ?>
    <script>
        /* Research page admin: delete dialog (list), languages, parts, pictures (editor) */
        (function () {
            "use strict";

            /* ---------- list: delete dialog ---------- */
            const dialog = document.getElementById("rcConfirm");
            if (dialog) {
                const what = dialog.querySelector("[data-rc-what]");
                const ok = dialog.querySelector("[data-rc-ok]");
                const form = document.getElementById("rcDeleteOne");
                let opener = null;
                document.querySelectorAll("[data-rc-delete]").forEach(btn => btn.addEventListener("click", () => {
                    what.textContent = btn.dataset.rcTitle;
                    form.elements.id.value = btn.dataset.rcDelete;
                    opener = btn;
                    if (typeof dialog.showModal === "function") {
                        dialog.showModal();
                        dialog.querySelector("[data-rc-cancel]").focus();
                    } else if (window.confirm("Delete " + btn.dataset.rcTitle + "?")) {
                        form.submit();
                    }
                }));
                ok.addEventListener("click", () => { ok.disabled = true; form.submit(); });
                dialog.querySelector("[data-rc-cancel]").addEventListener("click", () => dialog.close());
                dialog.addEventListener("click", e => { if (e.target === dialog) dialog.close(); });
                dialog.addEventListener("close", () => { ok.disabled = false; if (opener) opener.focus(); });
            }

            /* ---------- editor ---------- */
            const editor = document.querySelector("[data-rc-editor]");
            if (!editor) {
                return;
            }
            const CONFIG = <?= json_encode([
                'sections' => array_map(function ($s) { return ['name' => $s[0], 'hint' => $s[1], 'fields' => $s[2]]; }, $RC_SECTIONS),
                'labels' => array_map(function ($f) { return $f[0]; }, $RC_FIELDS),
                'renamed' => $RC_LABELS,
                'nextOrder' => $rcNextOrder,
                'isNew' => $rcMode === 'new',
                'textFields' => $RC_TEXT_FIELDS,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            const sectionSel = editor.querySelector("[data-rc-section]");
            const orderInput = editor.querySelector("[data-rc-order]");
            let orderTouched = !CONFIG.isNew;
            if (orderInput) {
                orderInput.addEventListener("input", () => { orderTouched = true; });
            }

            const fieldsOf = key => (CONFIG.sections[key] || { fields: [] }).fields;
            const value = (f, l) => { const el = editor.elements[f + "[" + l + "]"]; return el ? el.value.trim() : ""; };

            /* languages */
            function setLang(lang) {
                editor.dataset.lang = lang;
                editor.querySelectorAll("[data-rc-lang]").forEach(b => {
                    const on = b.dataset.rcLang === lang;
                    b.classList.toggle("active", on);
                    b.setAttribute("aria-selected", on ? "true" : "false");
                });
                editor.querySelectorAll("[data-rc-pane]").forEach(p => { p.hidden = p.dataset.rcPane !== lang; });
            }
            editor.querySelectorAll("[data-rc-lang]").forEach(b => b.addEventListener("click", () => setLang(b.dataset.rcLang)));

            /* Dot per language: green = every text of this part is written, amber = something is missing (English is shown). */
            function dots() {
                const used = fieldsOf(sectionSel.value).filter(f => CONFIG.textFields.includes(f));
                editor.querySelectorAll("[data-rc-lang]").forEach(b => {
                    const l = b.dataset.rcLang;
                    let done = true;
                    used.forEach(f => {
                        if (l === "en") {
                            if (f === "title" && !value(f, "en")) {
                                done = false;
                            }
                        } else if (value(f, "en") && !value(f, l)) {
                            done = false;
                        }
                    });
                    const dot = b.querySelector(".dot");
                    dot.classList.toggle("ok", done);
                    dot.classList.toggle("miss", !done);
                });
            }
            editor.addEventListener("input", e => { if (e.target.matches("[data-rc-text]")) dots(); });

            /* parts: show the fields the chosen part uses, in its order; the rest go to "Other fields" */
            function arrange() {
                const key = sectionSel.value;
                const sec = CONFIG.sections[key];
                const fields = fieldsOf(key);
                const renamed = CONFIG.renamed[key] || {};
                editor.querySelectorAll("[data-rc-pane]").forEach(pane => {
                    const used = pane.querySelector("[data-rc-used]");
                    const unused = pane.querySelector("[data-rc-unused]");
                    const all = Array.from(pane.querySelectorAll(".rc-field[data-field]"));
                    fields.forEach(f => { const el = all.find(x => x.dataset.field === f); if (el) used.appendChild(el); });
                    all.filter(x => !fields.includes(x.dataset.field)).forEach(el => unused.appendChild(el));
                    const more = pane.querySelector("[data-rc-more]");
                    more.hidden = unused.children.length === 0;
                    if (Array.from(unused.querySelectorAll("[data-rc-text]")).some(i => i.value.trim() !== "")) {
                        more.open = true;
                    }
                });
                editor.querySelectorAll("[data-rc-label]").forEach(s => { s.textContent = renamed[s.dataset.rcLabel] || CONFIG.labels[s.dataset.rcLabel]; });

                const sideUsed = editor.querySelector("[data-rc-used-side]");
                const sideUnused = editor.querySelector("[data-rc-unused-side]");
                const sideAll = Array.from(editor.querySelectorAll("[data-rc-used-side] > [data-field], [data-rc-unused-side] > [data-field]"));
                fields.forEach(f => { const el = sideAll.find(x => x.dataset.field === f); if (el) sideUsed.appendChild(el); });
                sideAll.filter(x => !fields.includes(x.dataset.field)).forEach(el => sideUnused.appendChild(el));
                editor.querySelector("[data-rc-no-pictures]").hidden = sideUsed.children.length > 0;
                const sideMore = editor.querySelector("[data-rc-more-side]");
                if (sideUnused.querySelector(".rc-file.has-file") || (editor.elements.link_url && editor.elements.link_url.value.trim())) {
                    sideMore.open = true;
                }

                editor.querySelector("[data-rc-part-name]").textContent = sec.name;
                editor.querySelector("[data-rc-part-hint]").textContent = sec.hint;
                if (!orderTouched && orderInput) {
                    orderInput.value = CONFIG.nextOrder[key] || 1;
                }
                dots();
            }
            sectionSel.addEventListener("change", arrange);
            arrange();

            /* switch */
            const active = editor.querySelector("[data-rc-active]");
            const activeText = editor.querySelector("[data-rc-active-text]");
            if (active) {
                active.addEventListener("change", () => { activeText.textContent = active.checked ? "Shown" : "Hidden"; });
            }

            /* pictures */
            const TYPES = ["image/jpeg", "image/png", "image/webp", "image/gif"];
            editor.querySelectorAll("[data-rc-file]").forEach(box => {
                const input = box.querySelector("[data-rc-input]");
                const remove = box.querySelector("[data-rc-remove]");
                const undo = box.querySelector("[data-rc-undo]");
                const thumb = box.querySelector("[data-rc-thumb]");
                const name = box.querySelector("[data-rc-name]");
                const pick = box.querySelector("[data-rc-pick-text]");
                const error = box.querySelector("[data-rc-error]");
                const current = box.dataset.current || "";
                const currentName = box.dataset.currentName || "";
                let url = "";
                const showError = msg => { error.textContent = msg; error.hidden = !msg; };
                function paint() {
                    const f = input.files && input.files[0];
                    if (url) {
                        URL.revokeObjectURL(url);
                        url = "";
                    }
                    let src = "", label = "No picture", state = "";
                    if (f) {
                        url = URL.createObjectURL(f);
                        src = url;
                        label = f.name;
                        state = "new";
                    } else if (current && !(remove && remove.checked)) {
                        src = current;
                        label = currentName;
                    } else if (current) {
                        label = currentName + " will be removed";
                        state = "removed";
                    }
                    box.classList.toggle("is-new", state === "new");
                    box.classList.toggle("is-removed", state === "removed");
                    box.classList.toggle("has-file", src !== "");
                    name.textContent = label;
                    thumb.textContent = "";
                    if (src) {
                        const img = document.createElement("img");
                        img.src = src;
                        img.alt = "";
                        thumb.appendChild(img);
                    } else {
                        const i = document.createElement("i");
                        i.className = "fa-regular fa-image";
                        thumb.appendChild(i);
                    }
                    undo.hidden = !f;
                    pick.textContent = f || current ? "Replace" : "Choose picture";
                    if (remove) {
                        if (f) {
                            remove.checked = false;
                        }
                        remove.disabled = !!f;
                    }
                }
                input.addEventListener("change", () => {
                    const f = input.files && input.files[0];
                    showError("");
                    if (f && !TYPES.includes(f.type)) {
                        showError("Choose a JPG, PNG, WEBP or GIF picture.");
                        input.value = "";
                    } else if (f && f.size > 5 * 1024 * 1024) {
                        showError("This picture is larger than 5 MB. Choose a smaller one.");
                        input.value = "";
                    }
                    paint();
                });
                if (remove) {
                    remove.addEventListener("change", paint);
                }
                undo.addEventListener("click", () => { input.value = ""; showError(""); paint(); input.focus(); });
                paint();
            });

            /* English first: the website falls back to it */
            editor.addEventListener("submit", e => {
                const need = ["title"].concat(fieldsOf(sectionSel.value).includes("metric") ? ["metric"] : []);
                for (const f of need) {
                    const el = editor.elements[f + "[en]"];
                    if (el && !el.value.trim()) {
                        e.preventDefault();
                        setLang("en");
                        const box = el.closest("details");
                        if (box) {
                            box.open = true;
                        }
                        el.focus();
                        el.setCustomValidity("Write the English text first.");
                        el.reportValidity();
                        el.addEventListener("input", () => el.setCustomValidity(""), { once: true });
                        return;
                    }
                }
            });
        })();
    </script>
    <?php endif; ?>
</body>

</html>