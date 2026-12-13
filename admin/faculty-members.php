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

/* ---------- Settings ---------- */
const FD_UPLOAD_FS = '../uploads/faculty-members/';   
const FD_UPLOAD_DB = 'uploads/faculty-members/';      
const FD_PAGE      = 'faculty-members.php';

$langs = [
    'en' => ['name' => 'English',  'short' => 'EN'],
    'bn' => ['name' => 'বাংলা',     'short' => 'বাং'],
    'fr' => ['name' => 'Français', 'short' => 'FR'],
    'es' => ['name' => 'Español',  'short' => 'ES'],
    'ru' => ['name' => 'Русский',  'short' => 'RU'],
];

if (empty($_SESSION['fd_csrf'])) {
    $_SESSION['fd_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['fd_csrf'];

/* ---------- Helpers ---------- */
function fd_h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function fd_flash($type, $msg) {
    $_SESSION['fd_flash'] = ['type' => $type, 'msg' => $msg];
}

function fd_back() {
    header("Location: " . FD_PAGE);
    exit();
}

function fd_delete_image($path) {
    if ($path && strpos($path, FD_UPLOAD_DB) === 0 && strpos($path, '..') === false) {
        $file = '../' . $path;
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

/* Returns [imagePath, errorMessage|null] */
function fd_save_image($file, $old = '') {
    if (!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [$old, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [$old, 'The image could not be uploaded. Try a smaller file.'];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return [$old, 'The image is larger than 5 MB.'];
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        return [$old, 'Use a JPG, PNG or WEBP image.'];
    }
    if (!is_dir(FD_UPLOAD_FS) && !mkdir(FD_UPLOAD_FS, 0755, true)) {
        return [$old, 'The upload folder could not be created.'];
    }
    $name = 'faculty_' . time() . '_' . random_int(1000, 9999) . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], FD_UPLOAD_FS . $name)) {
        return [$old, 'The image could not be saved.'];
    }
    fd_delete_image($old);
    return [FD_UPLOAD_DB . $name, null];
}

function fd_chips($row, $langs) {
    $out = '<span class="fd-langs">';
    foreach ($langs as $k => $l) {
        $on = trim((string)$row['title_' . $k]) !== '';
        $tip = $l['name'] . ($on ? ' title added' : ' title missing');
        $out .= '<span class="fd-lg' . ($on ? ' on' : '') . '" title="' . fd_h($tip) . '">' . fd_h($l['short']) . '</span>';
    }
    return $out . '</span>';
}

/* ---------- Actions (all POST + CSRF) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        fd_flash('error', 'Your session expired. Reload the page and try again.');
        fd_back();
    }

    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $t = [];
        foreach ($langs as $k => $l) {
            $t[$k] = mb_substr(trim($_POST['title_' . $k] ?? ''), 0, 255);
        }
        $details = mb_substr(trim($_POST['details_page'] ?? ''), 0, 255);
        $status  = (($_POST['status'] ?? '') === 'inactive') ? 'inactive' : 'active';
        $sort    = (int)($_POST['sort_order'] ?? 0);

        if ($t['en'] === '' || $details === '') {
            fd_flash('error', 'Add an English title and a details page link.');
            fd_back();
        }

        $title = $t['en']; 
        $imgError = null;

        if ($id > 0) {
            $stmt = mysqli_prepare($conn, "SELECT image FROM faculty_directory WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            $old = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$old) {
                fd_flash('error', 'That faculty no longer exists.');
                fd_back();
            }

            list($image, $imgError) = fd_save_image($_FILES['image'] ?? null, $old['image']);

            $stmt = mysqli_prepare($conn,
                "UPDATE faculty_directory SET title=?, title_en=?, title_bn=?, title_fr=?, title_es=?, title_ru=?,
                 details_page=?, image=?, status=?, sort_order=? WHERE id=?");
            mysqli_stmt_bind_param($stmt, 'sssssssssii',
                $title, $t['en'], $t['bn'], $t['fr'], $t['es'], $t['ru'], $details, $image, $status, $sort, $id);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $done = 'Faculty updated.';
        } else {
            list($image, $imgError) = fd_save_image($_FILES['image'] ?? null, '');

            $stmt = mysqli_prepare($conn,
                "INSERT INTO faculty_directory (title, title_en, title_bn, title_fr, title_es, title_ru, details_page, image, status, sort_order)
                 VALUES (?,?,?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($stmt, 'sssssssssi',
                $title, $t['en'], $t['bn'], $t['fr'], $t['es'], $t['ru'], $details, $image, $status, $sort);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $done = 'Faculty added.';
        }

        if (!$ok) {
            fd_flash('error', 'Could not save: ' . mysqli_error($conn));
        } elseif ($imgError) {
            fd_flash('warning', $done . ' The image was not changed: ' . $imgError);
        } else {
            fd_flash('success', $done);
        }
        fd_back();
    }

    if ($action === 'toggle' && $id > 0) {
        $stmt = mysqli_prepare($conn,
            "UPDATE faculty_directory
                SET status = IF(status='active','inactive','active')
                WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        fd_flash('success', 'Status changed.');
        fd_back();
    }

    if ($action === 'delete' && $id > 0) {
        $stmt = mysqli_prepare($conn, "SELECT image FROM faculty_directory WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $old = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM faculty_directory WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($old) {
            fd_delete_image($old['image']);
        }
        fd_flash('success', 'Faculty deleted.');
        fd_back();
    }

    fd_back();
}

/* ---------- Data for the page ---------- */
$rows = [];
$res = mysqli_query($conn, "SELECT * FROM faculty_directory ORDER BY sort_order ASC, id ASC");
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
}

$total = count($rows);
$activeCount = 0;
$missing = 0;
$nextSort = 1;
foreach ($rows as $r) {
    if ($r['status'] === 'active') {
        $activeCount++;
    }
    foreach ($langs as $k => $l) {
        if (trim((string)$r['title_' . $k]) === '') {
            $missing++;
            break;
        }
    }
    $nextSort = max($nextSort, (int)$r['sort_order'] + 1);
}
$inactiveCount = $total - $activeCount;

$flash = $_SESSION['fd_flash'] ?? null;
unset($_SESSION['fd_flash']);

$placeholder = 'data:image/svg+xml;utf8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 100"><rect width="160" height="100" fill="#e6eeeb"/>'
        . '<path d="M55 68l18-22 14 16 9-10 19 16z" fill="#b9cdc7"/><circle cx="62" cy="36" r="7" fill="#b9cdc7"/></svg>'
);
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Faculty Directory</title>
        <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
        <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
        <link rel="stylesheet" href="css/style.css">
        <link rel="shortcut icon" href="images/fav.png" />
        <link rel="stylesheet" href="assets/css/all.min.css">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;600;700&family=Noto+Sans+Bengali:wght@400;500;600&display=swap" rel="stylesheet">

        <style>
            .fd {
                --ink: #16302b;
                --muted: #66756f;
                --line: #e1e8e5;
                --surface: #ffffff;
                --wash: #f3f7f5;
                --accent: #0e7c66;
                --accent-strong: #0a5f4e;
                --accent-soft: #e0f1ec;
                --amber: #a15c07;
                --amber-soft: #fdf0dc;
                --danger: #b42318;
                --danger-soft: #fdeceb;
                font-family: "Noto Sans", "Noto Sans Bengali", system-ui, -apple-system, "Segoe UI", sans-serif;
                color: var(--ink);
            }

            .content-wrapper {
                background: #f3f7f5;
            }

            .fd *,
            .fd *::before,
            .fd *::after {
                box-sizing: border-box;
            }

            .fd :focus-visible,
            .fd-modal :focus-visible {
                outline: 3px solid rgba(14,124,102,.4);
                outline-offset: 2px;
            }

            /* header */
            .fd-head {
                display: flex;
                flex-wrap: wrap;
                gap: 14px;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 18px;
            }

            .fd-head h1 {
                font-size: 1.6rem;
                font-weight: 700;
                margin: 0;
                letter-spacing: -.01em;
            }

            .fd-head p {
                margin: 4px 0 0;
                color: var(--muted);
                font-size: .92rem;
            }

            .fd-btn {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                border: 0;
                border-radius: 10px;
                padding: 10px 18px;
                font-weight: 600;
                font-size: .92rem;
                cursor: pointer;
                transition: background .15s, box-shadow .15s;
            }

            .fd-btn-primary {
                background: var(--accent);
                color: #fff;
            }

            .fd-btn-primary:hover {
                background: var(--accent-strong);
            }

            .fd-btn-ghost {
                background: transparent;
                color: var(--ink);
                border: 1px solid var(--line);
            }

            .fd-btn-ghost:hover {
                background: var(--wash);
            }

            .fd-btn-danger {
                background: var(--danger);
                color: #fff;
            }

            .fd-btn-danger:hover {
                background: #8f1c12;
            }

            /* notice */
            .fd-note {
                display: flex;
                gap: 10px;
                align-items: center;
                background: var(--amber-soft);
                color: var(--amber);
                border-radius: 12px;
                padding: 11px 16px;
                margin-bottom: 16px;
                font-size: .9rem;
                font-weight: 500;
            }

            /* toolbar */
            .fd-bar {
                display: flex;
                flex-wrap: wrap;
                gap: 12px;
                align-items: center;
                margin-bottom: 14px;
            }

            .fd-search {
                position: relative;
                flex: 1 1 260px;
                max-width: 380px;
            }

            .fd-search i {
                position: absolute;
                left: 14px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--muted);
                font-size: .85rem;
            }

            .fd-search input {
                width: 100%;
                border: 1px solid var(--line);
                border-radius: 10px;
                background: var(--surface);
                padding: 10px 14px 10px 38px;
                font-size: .92rem;
                color: var(--ink);
            }

            .fd-search input:focus {
                border-color: var(--accent);
                outline: none;
                box-shadow: 0 0 0 3px rgba(14,124,102,.15);
            }

            .fd-seg {
                display: inline-flex;
                background: #e4ece9;
                border-radius: 10px;
                padding: 3px;
            }

            .fd-seg button {
                border: 0;
                background: transparent;
                color: var(--muted);
                font-weight: 600;
                font-size: .86rem;
                padding: 7px 14px;
                border-radius: 8px;
                cursor: pointer;
            }

            .fd-seg button .n {
                font-weight: 500;
                margin-left: 4px;
                opacity: .75;
            }

            .fd-seg button.is-on {
                background: var(--surface);
                color: var(--ink);
                box-shadow: 0 1px 3px rgba(22,48,43,.12);
            }

            .fd-bar .fd-views {
                margin-left: auto;
            }

            /* table view */
            .fd-panel {
                background: var(--surface);
                border: 1px solid var(--line);
                border-radius: 14px;
                overflow: hidden;
            }

            .fd-table {
                width: 100%;
                border-collapse: collapse;
            }

            .fd-table th {
                text-align: left;
                font-size: .8rem;
                font-weight: 600;
                color: var(--muted);
                padding: 12px 16px;
                background: var(--wash);
                border-bottom: 1px solid var(--line);
                white-space: nowrap;
            }

            .fd-table td {
                padding: 12px 16px;
                border-bottom: 1px solid var(--line);
                vertical-align: middle;
                font-size: .92rem;
            }

            .fd-table tbody tr:last-child td {
                border-bottom: 0;
            }

            .fd-table tbody tr:hover {
                background: #fafcfb;
            }

            .fd-who {
                display: flex;
                align-items: center;
                gap: 14px;
                min-width: 260px;
            }

            .fd-thumb {
                width: 76px;
                height: 48px;
                object-fit: cover;
                border-radius: 8px;
                background: #e6eeeb;
                flex: none;
            }

            .fd-name {
                font-weight: 600;
                line-height: 1.3;
            }

            .fd-sub {
                color: var(--muted);
                font-size: .84rem;
                margin-top: 2px;
            }

            .fd-code {
                font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                font-size: .82rem;
                background: var(--wash);
                border-radius: 6px;
                padding: 3px 8px;
                color: #35514a;
            }

            .fd-order {
                color: var(--muted);
                font-variant-numeric: tabular-nums;
            }

            /* language coverage chips */
            .fd-langs {
                display: inline-flex;
                gap: 4px;
            }

            .fd-lg {
                font-size: .72rem;
                font-weight: 600;
                min-width: 28px;
                text-align: center;
                padding: 3px 5px;
                border-radius: 6px;
                background: #eef1f0;
                color: #a3afab;
                text-decoration: line-through;
                text-decoration-color: transparent;
            }

            .fd-lg.on {
                background: var(--accent-soft);
                color: var(--accent-strong);
            }

            /* switch */
            .fd-switch {
                position: relative;
                display: inline-flex;
                align-items: center;
                gap: 9px;
                cursor: pointer;
                font-weight: 600;
                font-size: .86rem;
                color: var(--muted);
            }

            .fd-switch input {
                position: absolute;
                opacity: 0;
            }

            .fd-switch .track {
                width: 36px;
                height: 20px;
                border-radius: 20px;
                background: #c9d4d0;
                position: relative;
                transition: background .15s;
                flex: none;
            }

            .fd-switch .track::after {
                content: "";
                position: absolute;
                top: 2px;
                left: 2px;
                width: 16px;
                height: 16px;
                border-radius: 50%;
                background: #fff;
                transition: transform .15s;
                box-shadow: 0 1px 2px rgba(0,0,0,.25);
            }

            .fd-switch input:checked + .track {
                background: var(--accent);
            }

            .fd-switch input:checked + .track::after {
                transform: translateX(16px);
            }

            .fd-switch input:checked ~ .lbl {
                color: var(--accent-strong);
            }

            .fd-switch input:focus-visible + .track {
                outline: 3px solid rgba(14,124,102,.4);
                outline-offset: 2px;
            }

            .fd-acts {
                display: inline-flex;
                gap: 6px;
            }

            .fd-ico {
                width: 34px;
                height: 34px;
                border-radius: 9px;
                border: 1px solid var(--line);
                background: var(--surface);
                color: var(--ink);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                font-size: .85rem;
            }

            .fd-ico:hover {
                background: var(--accent-soft);
                border-color: transparent;
                color: var(--accent-strong);
            }

            .fd-ico.del:hover {
                background: var(--danger-soft);
                color: var(--danger);
            }

            /* grid view */
            .fd-grid {
                display: none;
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
                gap: 16px;
            }

            .fd-card {
                background: var(--surface);
                border: 1px solid var(--line);
                border-radius: 14px;
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }

            .fd-card img {
                width: 100%;
                aspect-ratio: 16 / 9;
                object-fit: cover;
                background: #e6eeeb;
                display: block;
            }

            .fd-card .body {
                padding: 14px 16px 10px;
                flex: 1;
            }

            .fd-card .foot {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 10px 16px 14px;
            }

            .fd-card.is-off img {
                filter: grayscale(.85);
                opacity: .7;
            }

            #fdViews[data-view="grid"] .fd-panel {
                display: none;
            }

            #fdViews[data-view="grid"] .fd-grid {
                display: grid;
            }

            .fd-empty {
                text-align: center;
                padding: 48px 16px;
                color: var(--muted);
            }

            .fd-empty i {
                font-size: 1.8rem;
                margin-bottom: 10px;
                color: #b9cdc7;
            }

            .fd-empty strong {
                display: block;
                color: var(--ink);
                margin-bottom: 4px;
            }

            @media (max-width: 767px) {
                .fd-table .col-hide {
                    display: none;
                }

                .fd-who {
                    min-width: 0;
                }

                .fd-bar .fd-views {
                    margin-left: 0;
                }
            }

            /* modal */
            .fd-modal .modal-content {
                border: 0;
                border-radius: 16px;
                font-family: "Noto Sans", "Noto Sans Bengali", system-ui, sans-serif;
                color: #16302b;
            }

            .fd-modal .modal-header {
                border-bottom: 1px solid #e1e8e5;
                padding: 18px 24px;
            }

            .fd-modal .modal-title {
                font-weight: 700;
                font-size: 1.15rem;
            }

            .fd-modal .modal-body {
                padding: 22px 24px;
            }

            .fd-modal .modal-footer {
                border-top: 1px solid #e1e8e5;
                padding: 14px 24px;
                gap: 8px;
            }

            .fd-modal label.fd-label {
                display: block;
                font-weight: 600;
                font-size: .88rem;
                margin-bottom: 6px;
            }

            .fd-modal .fd-input {
                width: 100%;
                border: 1px solid #d3ddd9;
                border-radius: 10px;
                padding: 10px 14px;
                font-size: .95rem;
                background: #fff;
                color: #16302b;
            }

            .fd-modal .fd-input:focus {
                border-color: #0e7c66;
                outline: none;
                box-shadow: 0 0 0 3px rgba(14,124,102,.15);
            }

            .fd-modal .fd-input.is-invalid {
                border-color: #b42318;
                box-shadow: 0 0 0 3px rgba(180,35,24,.12);
            }

            .fd-modal .help {
                color: #66756f;
                font-size: .82rem;
                margin-top: 5px;
            }

            .fd-drop {
                display: block;
                border: 2px dashed #c3d3ce;
                border-radius: 12px;
                padding: 8px;
                cursor: pointer;
                text-align: center;
                transition: border-color .15s, background .15s;
            }

            .fd-drop:hover,
            .fd-drop.is-over {
                border-color: #0e7c66;
                background: #f3f9f7;
            }

            .fd-drop img {
                width: 100%;
                aspect-ratio: 16 / 10;
                object-fit: cover;
                border-radius: 8px;
                background: #e6eeeb;
                display: block;
            }

            .fd-drop span {
                display: block;
                margin-top: 8px;
                font-size: .84rem;
                color: #66756f;
                font-weight: 500;
            }

            .fd-drop input {
                display: none;
            }

            .fd-tabs {
                display: flex;
                gap: 4px;
                border-bottom: 1px solid #e1e8e5;
                margin-bottom: 14px;
                flex-wrap: wrap;
            }

            .fd-tabs button {
                position: relative;
                border: 0;
                background: transparent;
                padding: 8px 12px;
                font-weight: 600;
                font-size: .88rem;
                color: #66756f;
                cursor: pointer;
                border-bottom: 2px solid transparent;
                margin-bottom: -1px;
            }

            .fd-tabs button.is-on {
                color: #0a5f4e;
                border-bottom-color: #0e7c66;
            }

            .fd-tabs button::after {
                content: "";
                display: inline-block;
                width: 7px;
                height: 7px;
                border-radius: 50%;
                background: #d3ddd9;
                margin-left: 7px;
                vertical-align: middle;
            }

            .fd-tabs button.filled::after {
                background: #0e7c66;
            }

            .fd-radio {
                display: inline-flex;
                background: #e4ece9;
                border-radius: 10px;
                padding: 3px;
            }

            .fd-radio label {
                margin: 0;
            }

            .fd-radio input {
                position: absolute;
                opacity: 0;
            }

            .fd-radio span {
                display: block;
                padding: 7px 16px;
                border-radius: 8px;
                font-weight: 600;
                font-size: .88rem;
                color: #66756f;
                cursor: pointer;
            }

            .fd-radio input:checked + span {
                background: #fff;
                color: #16302b;
                box-shadow: 0 1px 3px rgba(22,48,43,.12);
            }

            .fd-radio input:focus-visible + span {
                outline: 3px solid rgba(14,124,102,.4);
            }

            /* toast */
            .fd-toast {
                position: fixed;
                right: 22px;
                bottom: 22px;
                z-index: 2000;
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 12px 18px;
                border-radius: 12px;
                font-weight: 600;
                font-size: .92rem;
                box-shadow: 0 10px 30px rgba(22,48,43,.18);
                background: #16302b;
                color: #fff;
                max-width: 420px;
                animation: fdToast .25s ease-out;
            }

            .fd-toast.error {
                background: #b42318;
            }

            .fd-toast.warning {
                background: #a15c07;
            }

            @keyframes fdToast {
                from {
                    transform: translateY(12px);
                    opacity: 0;
                }

                to {
                    transform: none;
                    opacity: 1;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                .fd-toast {
                    animation: none;
                }

                .fd-switch .track,
                .fd-switch .track::after {
                    transition: none;
                }
            }

            html,
            body,
            .container-scroller,
            .container-fluid.page-body-wrapper,
            .page-body-wrapper,
            .main-panel,
            .content-wrapper {
                background: #ffffff !important;
                background-color: #ffffff !important;
                background-image: none !important;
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
                        <div class="fd" id="fdViews" data-view="table">

                            <div class="fd-head">
                                <div>
                                    <h1><i class="fa-solid fa-chalkboard-user menu-icon"></i> Faculty Members</h1>
                                </div>
                                <button type="button" class="fd-btn fd-btn-primary" id="fdAdd">
                                    <i class="fa-solid fa-plus"></i> Add faculty
                                </button>
                            </div>

                            <?php if ($missing > 0) { ?>
                            <div class="fd-note">
                                <i class="fa-solid fa-language"></i>
                                <?php echo $missing; ?> <?php echo $missing === 1 ? 'faculty is' : 'faculties are'; ?> missing at least one translation. Open a faculty and fill the language tabs without a green dot.
                            </div>
                            <?php } ?>

                            <div class="fd-bar">
                                <div class="fd-search">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <input type="search" id="fdSearch" placeholder="Search by title in any language" aria-label="Search faculties">
                                </div>

                                <div class="fd-seg" id="fdSeg" role="group" aria-label="Filter by status">
                                    <button type="button" class="is-on" data-filter="all">All<span class="n"><?php echo $total; ?></span></button>
                                    <button type="button" data-filter="active">Active<span class="n"><?php echo $activeCount; ?></span></button>
                                    <button type="button" data-filter="inactive">Inactive<span class="n"><?php echo $inactiveCount; ?></span></button>
                                </div>

                                <div class="fd-seg fd-views" role="group" aria-label="Change view">
                                    <button type="button" class="is-on" data-view="table" aria-label="Table view"><i class="fa-solid fa-table-list"></i></button>
                                    <button type="button" data-view="grid" aria-label="Card view"><i class="fa-solid fa-table-cells-large"></i></button>
                                </div>
                            </div>

                            <!-- TABLE VIEW -->
                            <div class="fd-panel">
                                <div style="overflow-x:auto">
                                    <table class="fd-table">
                                        <thead>
                                            <tr>
                                                <th>Faculty</th>
                                                <th class="col-hide">Languages</th>
                                                <th class="col-hide">Details page</th>
                                                <th class="col-hide">Order</th>
                                                <th>Status</th>
                                                <th class="col-hide">Updated</th>
                                                <th style="text-align:right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody id="fdTable">
                                            <?php foreach ($rows as $r) {
                                                    $img = $r['image'] !== '' ? '../' . $r['image'] : $placeholder;
                                                    $hay = mb_strtolower(implode(' ', [$r['title'], $r['title_en'], $r['title_bn'], $r['title_fr'], $r['title_es'], $r['title_ru'], $r['details_page']]));
                                                    $name = $r['title_en'] !== '' ? $r['title_en'] : $r['title'];
                                            ?>
                                            <tr data-fd-item data-status="<?php echo fd_h($r['status']); ?>" data-search="<?php echo fd_h($hay); ?>">
                                                <td>
                                                    <div class="fd-who">
                                                        <img class="fd-thumb" src="<?php echo fd_h($img); ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src=FD_PH">
                                                        <div>
                                                            <div class="fd-name"><?php echo fd_h($name); ?></div>
                                                            <?php if (trim($r['title_bn']) !== '') { ?><div class="fd-sub"><?php echo fd_h($r['title_bn']); ?></div><?php } ?>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="col-hide"><?php echo fd_chips($r, $langs); ?></td>
                                                <td class="col-hide"><span class="fd-code"><?php echo fd_h($r['details_page']); ?></span></td>
                                                <td class="col-hide fd-order"><?php echo (int)$r['sort_order']; ?></td>
                                                <td>
                                                    <label class="fd-switch">
                                                        <input type="checkbox" class="fd-toggle" data-id="<?php echo (int)$r['id']; ?>" <?php echo $r['status'] === 'active' ? 'checked' : ''; ?> aria-label="Active status for <?php echo fd_h($name); ?>">
                                                        <span class="track"></span>
                                                        <span class="lbl"><?php echo $r['status'] === 'active' ? 'Active' : 'Inactive'; ?></span>
                                                    </label>
                                                </td>
                                                <td class="col-hide fd-sub"><?php echo !empty($r['updated_at']) ? date('d M Y', strtotime($r['updated_at'])) : '-'; ?></td>
                                                <td style="text-align:right">
                                                    <span class="fd-acts">
                                                        <button type="button" class="fd-ico fd-edit" data-id="<?php echo (int)$r['id']; ?>" aria-label="Edit <?php echo fd_h($name); ?>" title="Edit"><i class="fa-solid fa-pen"></i></button>
                                                        <button type="button" class="fd-ico del fd-del" data-id="<?php echo (int)$r['id']; ?>" aria-label="Delete <?php echo fd_h($name); ?>" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- CARD VIEW -->
                            <div class="fd-grid" id="fdGrid">
                                <?php foreach ($rows as $r) {
                                        $img = $r['image'] !== '' ? '../' . $r['image'] : $placeholder;
                                        $hay = mb_strtolower(implode(' ', [$r['title'], $r['title_en'], $r['title_bn'], $r['title_fr'], $r['title_es'], $r['title_ru'], $r['details_page']]));
                                        $name = $r['title_en'] !== '' ? $r['title_en'] : $r['title'];
                                ?>
                                <article class="fd-card <?php echo $r['status'] === 'inactive' ? 'is-off' : ''; ?>" data-fd-item data-status="<?php echo fd_h($r['status']); ?>" data-search="<?php echo fd_h($hay); ?>">
                                    <img src="<?php echo fd_h($img); ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src=FD_PH">
                                    <div class="body">
                                        <div class="fd-name"><?php echo fd_h($name); ?></div>
                                        <?php if (trim($r['title_bn']) !== '') { ?><div class="fd-sub"><?php echo fd_h($r['title_bn']); ?></div><?php } ?>
                                        <div style="margin-top:10px"><?php echo fd_chips($r, $langs); ?></div>
                                    </div>
                                    <div class="foot">
                                        <label class="fd-switch">
                                            <input type="checkbox" class="fd-toggle" data-id="<?php echo (int)$r['id']; ?>" <?php echo $r['status'] === 'active' ? 'checked' : ''; ?> aria-label="Active status for <?php echo fd_h($name); ?>">
                                            <span class="track"></span>
                                            <span class="lbl"><?php echo $r['status'] === 'active' ? 'Active' : 'Inactive'; ?></span>
                                        </label>
                                        <span class="fd-acts">
                                            <button type="button" class="fd-ico fd-edit" data-id="<?php echo (int)$r['id']; ?>" aria-label="Edit <?php echo fd_h($name); ?>" title="Edit"><i class="fa-solid fa-pen"></i></button>
                                            <button type="button" class="fd-ico del fd-del" data-id="<?php echo (int)$r['id']; ?>" aria-label="Delete <?php echo fd_h($name); ?>" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                        </span>
                                    </div>
                                </article>
                                <?php } ?>
                            </div>

                            <div class="fd-panel fd-empty d-none" id="fdEmpty" style="margin-top:16px">
                                <i class="fa-solid fa-folder-open"></i>
                                <strong id="fdEmptyTitle">No faculties match</strong>
                                <span id="fdEmptyText">Clear the search or change the status filter.</span>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ADD / EDIT MODAL -->
        <div class="modal fade fd-modal" id="modalFaculty" tabindex="-1" aria-labelledby="fdModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <form class="modal-content" method="POST" enctype="multipart/form-data" id="fdForm" novalidate>
                    <input type="hidden" name="csrf" value="<?php echo fd_h($csrf); ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" id="fdId" value="0">

                    <div class="modal-header">
                        <h5 class="modal-title" id="fdModalTitle">Add faculty</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-4">

                            <div class="col-md-4">
                                <label class="fd-label" for="fdImage">Cover image</label>
                                <label class="fd-drop" id="fdDrop" for="fdImage">
                                    <img id="fdPreview" src="<?php echo fd_h($placeholder); ?>" alt="Image preview">
                                    <span id="fdImageHint">Drop an image or click to choose</span>
                                    <input type="file" id="fdImage" name="image" accept="image/jpeg,image/png,image/webp">
                                </label>
                                <div class="help">JPG, PNG or WEBP, up to 5 MB.</div>
                            </div>

                            <div class="col-md-8">
                                <label class="fd-label">Faculty title</label>
                                <div class="fd-tabs" id="fdTabs" role="tablist">
                                    <?php foreach ($langs as $k => $l) { ?>
                                    <button type="button" role="tab" data-lang="<?php echo $k; ?>" class="<?php echo $k === 'en' ? 'is-on' : ''; ?>"><?php echo fd_h($l['name']); ?></button>
                                    <?php } ?>
                                </div>
                                <?php
                                    $ph = ['en' => 'Faculty of Arts in English', 'bn' => 'কলা অনুষদ (ইংরেজি)', 'fr' => 'Faculté des Arts en Anglais', 'es' => 'Facultad de Artes en Inglés', 'ru' => 'Факультет искусств (английский язык)'];
                                    foreach ($langs as $k => $l) {
                                ?>
                                <input type="text" class="fd-input fd-title <?php echo $k !== 'en' ? 'd-none' : ''; ?>" data-lang="<?php echo $k; ?>" name="title_<?php echo $k; ?>" maxlength="255" placeholder="<?php echo fd_h($ph[$k]); ?>" lang="<?php echo $k; ?>" aria-label="Title in <?php echo fd_h($l['name']); ?>" autocomplete="off">
                                <?php } ?>
                                <div class="help" id="fdTitleHelp">English is required. Other languages fall back to English on the website if left empty.</div>

                                <div style="margin-top:18px">
                                    <label class="fd-label" for="fdDetails">Details page link</label>
                                    <input type="text" class="fd-input" id="fdDetails" name="details_page" maxlength="255" placeholder="faculty-english.php" required>
                                </div>

                                <div class="row g-3" style="margin-top:2px">
                                    <div class="col-sm-6">
                                        <label class="fd-label">Status</label>
                                        <div class="fd-radio">
                                            <label><input type="radio" name="status" value="active" checked><span>Active</span></label>
                                            <label><input type="radio" name="status" value="inactive"><span>Inactive</span></label>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="fd-label" for="fdSort">Display order</label>
                                        <input type="number" class="fd-input" id="fdSort" name="sort_order" value="<?php echo (int)$nextSort; ?>">
                                        <div class="help">Smaller numbers appear first.</div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="fd-btn fd-btn-ghost" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="fd-btn fd-btn-primary" id="fdSave">Save faculty</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- DELETE MODAL -->
        <div class="modal fade fd-modal" id="modalDelete" tabindex="-1" aria-labelledby="fdDelTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="fdDelTitle">Delete this faculty?</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p style="margin:0"><strong id="fdDelName"></strong> and its image will be removed permanently. This cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="fd-btn fd-btn-ghost" data-bs-dismiss="modal">Keep faculty</button>
                        <button type="button" class="fd-btn fd-btn-danger" id="fdDelConfirm">Delete faculty</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Shared form for toggle / delete -->
        <form method="POST" id="fdActionForm" class="d-none">
            <input type="hidden" name="csrf" value="<?php echo fd_h($csrf); ?>">
            <input type="hidden" name="action" id="fdActionName" value="">
            <input type="hidden" name="id" id="fdActionId" value="0">
        </form>

        <?php if ($flash) { ?>
        <div class="fd-toast <?php echo fd_h($flash['type']); ?>" id="fdToast" role="status">
            <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
            <span><?php echo fd_h($flash['msg']); ?></span>
        </div>
        <?php } ?>

        <script src="js/bootstrap.bundle.min.js"></script>

        <script src="vendors/base/vendor.bundle.base.js"></script>

        <script src="js/jquery.cookie.js" type="text/javascript"></script>

        <script src="js/off-canvas.js"></script>

        <script src="js/hoverable-collapse.js"></script>

        <script src="js/template.js"></script>

        <script>
            /* Sidebar submenus */
            document.addEventListener("DOMContentLoaded", function () {
                document.querySelectorAll('#sidebar .menu-toggle').forEach(function (link) {
                    link.addEventListener("click", function (e) {
                        e.preventDefault();
                        var target = document.querySelector(this.getAttribute("href"));
                        if (!target) return;
                        var isOpen = target.classList.contains("show");
                        document.querySelectorAll('#sidebar .submenu.show').forEach(function (m) {
                            if (m !== target) m.classList.remove("show");
                        });
                        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (i) {
                            if (i !== link) i.setAttribute("aria-expanded", "false");
                        });
                        target.classList.toggle("show", !isOpen);
                        this.setAttribute("aria-expanded", isOpen ? "false" : "true");
                    });
                });
            });
        </script>

        <script>
            const FD_PH   = <?php echo json_encode($placeholder); ?>;
            const FD_ROWS = <?php echo json_encode($rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
            const FD_NEXT = <?php echo (int)$nextSort; ?>;

            document.addEventListener("DOMContentLoaded", function () {
                const $  = (s, r) => (r || document).querySelector(s);
                const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
                const byId = {};
                FD_ROWS.forEach(r => {
                    byId[r.id] = r;
                });

                /* ----- search + status filter ----- */
                let status = 'all', q = '';
                function applyFilter() {
                    $$('[data-fd-item]').forEach(el => {
                        const ok = (status === 'all' || el.dataset.status === status) && (!q || el.dataset.search.includes(q));
                        el.classList.toggle('d-none', !ok);
                    });
                    const none = $$('#fdTable [data-fd-item]:not(.d-none)').length === 0;
                    $('#fdEmpty').classList.toggle('d-none', !none);
                    if (none) {
                        const empty = FD_ROWS.length === 0;
                        $('#fdEmptyTitle').textContent = empty ? 'No faculties yet' : 'No faculties match';
                        $('#fdEmptyText').textContent  = empty ? 'Use Add faculty to create the first one.' : 'Clear the search or change the status filter.';
                    }
                }
                $('#fdSearch').addEventListener('input', function () {
                    q = this.value.trim().toLowerCase();
                    applyFilter();
                });
                $$('#fdSeg button').forEach(b => b.addEventListener('click', function () {
                    $$('#fdSeg button').forEach(x => x.classList.remove('is-on'));
                    this.classList.add('is-on');
                    status = this.dataset.filter;
                    applyFilter();
                }));

                /* ----- table / card view ----- */
                const views = $('#fdViews');
                function setView(v) {
                    views.dataset.view = v;
                    $$('.fd-views button').forEach(b => b.classList.toggle('is-on', b.dataset.view === v));
                    try {
                        localStorage.setItem('fdView', v);
                    } catch (e) {}
                }
                $$('.fd-views button').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
                try {
                    const saved = localStorage.getItem('fdView');
                    if (saved === 'grid' || saved === 'table') setView(saved);
                } catch (e) {}
                applyFilter();

                /* ----- add / edit modal ----- */
                const modalEl = $('#modalFaculty'), modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                const titles = {};
                $$('.fd-title').forEach(i => {
                    titles[i.dataset.lang] = i;
                });
                const tabs = $$('#fdTabs button');
                const preview = $('#fdPreview'), fileIn = $('#fdImage'), hint = $('#fdImageHint');

                function setLang(l) {
                    tabs.forEach(t => t.classList.toggle('is-on', t.dataset.lang === l));
                    Object.keys(titles).forEach(k => titles[k].classList.toggle('d-none', k !== l));
                }
                function refreshDots() {
                    tabs.forEach(t => t.classList.toggle('filled', titles[t.dataset.lang].value.trim() !== ''));
                }
                tabs.forEach(t => t.addEventListener('click', () => {
                    setLang(t.dataset.lang);
                    titles[t.dataset.lang].focus();
                }));
                Object.values(titles).forEach(i => i.addEventListener('input', () => {
                    i.classList.remove('is-invalid');
                    refreshDots();
                }));

                function openForm(row) {
                    $('#fdForm').reset();
                    fileIn.value = '';
                    hint.textContent = 'Drop an image or click to choose';
                    Object.values(titles).forEach(i => i.classList.remove('is-invalid'));
                    $('#fdId').value = row ? row.id : 0;
                    $('#fdModalTitle').textContent = row ? 'Edit faculty' : 'Add faculty';
                    $('#fdSave').textContent = row ? 'Save changes' : 'Save faculty';
                    ['en', 'bn', 'fr', 'es', 'ru'].forEach(k => {
                        titles[k].value = row ? (row['title_' + k] || (k === 'en' ? row.title : '')) : '';
                    });
                    $('#fdDetails').value = row ? row.details_page : '';
                    $('#fdSort').value = row ? row.sort_order : FD_NEXT;
                    $$('input[name="status"]').forEach(r => {
                        r.checked = r.value === (row ? row.status : 'active');
                    });
                    preview.src = (row && row.image) ? '../' + row.image : FD_PH;
                    setLang('en');
                    refreshDots();
                    modal.show();
                }
                $('#fdAdd').addEventListener('click', () => openForm(null));
                $$('.fd-edit').forEach(b => b.addEventListener('click', () => openForm(byId[b.dataset.id])));
                modalEl.addEventListener('shown.bs.modal', () => titles.en.focus());

                $('#fdForm').addEventListener('submit', function (e) {
                    if (titles.en.value.trim() === '') {
                        e.preventDefault();
                        setLang('en');
                        titles.en.classList.add('is-invalid');
                        titles.en.focus();
                        return;
                    }
                    if (!$('#fdDetails').value.trim()) {
                        e.preventDefault();
                        $('#fdDetails').focus();
                        return;
                    }
                    $('#fdSave').disabled = true;
                });

                /* ----- image preview + drag and drop ----- */
                function showFile(file) {
                    if (!file) return;
                    hint.textContent = file.name;
                    const rd = new FileReader();
                    rd.onload = ev => {
                        preview.src = ev.target.result;
                    };
                    rd.readAsDataURL(file);
                }
                fileIn.addEventListener('change', () => showFile(fileIn.files[0]));
                const drop = $('#fdDrop');
                ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => {
                    e.preventDefault();
                    drop.classList.add('is-over');
                }));
                ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => {
                    e.preventDefault();
                    drop.classList.remove('is-over');
                }));
                drop.addEventListener('drop', e => {
                    if (e.dataTransfer.files.length) {
                        fileIn.files = e.dataTransfer.files;
                        showFile(fileIn.files[0]);
                    }
                });

                /* ----- status switch + delete ----- */
                const actForm = $('#fdActionForm');
                function runAction(name, id) {
                    $('#fdActionName').value = name;
                    $('#fdActionId').value = id;
                    actForm.submit();
                }
                $$('.fd-toggle').forEach(c => c.addEventListener('change', () => runAction('toggle', c.dataset.id)));

                const delEl = $('#modalDelete'), delModal = bootstrap.Modal.getOrCreateInstance(delEl);
                let delId = 0;
                $$('.fd-del').forEach(b => b.addEventListener('click', () => {
                    const r = byId[b.dataset.id];
                    delId = r.id;
                    $('#fdDelName').textContent = r.title_en || r.title;
                    delModal.show();
                }));
                $('#fdDelConfirm').addEventListener('click', () => {
                    if (delId) runAction('delete', delId);
                });

                /* ----- toast ----- */
                const toast = $('#fdToast');
                if (toast) setTimeout(() => {
                    toast.style.opacity = '0';
                    toast.style.transition = 'opacity .3s';
                    setTimeout(() => toast.remove(), 350);
                }, 4500);
            });
        </script>

    </body>

</html>
