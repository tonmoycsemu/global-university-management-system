<?php
include("config.php");

/* ---------- Authentication ---------- */
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

/* ---------- Cache control ---------- */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* ---------- Settings ---------- */
$bc_langs = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'es' => 'Español',
    'fr' => 'Français',
    'ru' => 'Русский',
];

$bc_fields = [
    'home'  => 'Home label',
    'label' => 'Breadcrumb label',
    'title' => 'Banner title',
];

$departments = [
    'cse'       => ['name' => 'Computer Science & Engineering', 'short' => 'CSE',  'page' => 'department-cse.php'],
    'swe'       => ['name' => 'Software Engineering',           'short' => 'SWE',  'page' => 'department-swe.php'],
    'ds'        => ['name' => 'Data Science',                   'short' => 'DS',   'page' => 'department-ds.php'],
    'eee'       => ['name' => 'Electrical & Electronic Eng.',   'short' => 'EEE',  'page' => 'department-eee.php'],
    'ba'        => ['name' => 'Business Administration',        'short' => 'BBA',  'page' => 'department-bba.php'],
    'economics' => ['name' => 'Economics',                      'short' => 'ECO',  'page' => 'department-economics.php'],
    'english'   => ['name' => 'English',                        'short' => 'ENG',  'page' => 'department-english.php'],
    'law'       => ['name' => 'Law & Justice',                  'short' => 'LAW',  'page' => 'department-law.php'],
];

$default_image = 'assets/images/banner/breadcrumb.jpg';
$upload_rel    = 'uploads/breadcrumb-banner/';
$upload_abs    = dirname(__DIR__) . '/' . $upload_rel;
$max_bytes     = 5 * 1024 * 1024;

/* ---------- CSRF token ---------- */
if (empty($_SESSION['bc_csrf'])) {
    $_SESSION['bc_csrf'] = bin2hex(random_bytes(16));
}

/* ---------- Helper functions ---------- */
function bc_h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function bc_img_url($path, $default)
{
    $path = trim((string)$path);

    if ($path === '') {
        $path = $default;
    }

    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    return '../' . ltrim($path, '/');
}

function bc_load_rows($conn, &$error)
{
    $rows = [];

    try {
        $res = mysqli_query($conn, "SELECT * FROM department_breadcrumbs");

        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $rows[$r['department_id']] = $r;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }

    return $rows;
}

/* delete an uploaded image if no department uses it any more */
function bc_cleanup_image($conn, $path, $upload_rel, $upload_abs)
{
    $path = (string)$path;

    if ($path === '' || strpos($path, $upload_rel) !== 0) {
        return;
    }

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM department_breadcrumbs WHERE banner_image=?");
    mysqli_stmt_bind_param($stmt, "s", $path);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $cnt);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);

    if ((int)$cnt === 0) {
        $file = $upload_abs . basename($path);

        if (is_file($file)) {
            @unlink($file);
        }
    }
}

function bc_flash($type, $msg)
{
    $_SESSION['bc_flash'] = ['type' => $type, 'msg' => $msg];
}

/* ---------- Save / reset ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dept   = $_POST['department_id'] ?? '';
    $action = $_POST['action'] ?? 'save';

    if (!hash_equals($_SESSION['bc_csrf'], (string)($_POST['csrf'] ?? ''))) {
        bc_flash('danger', 'Security token expired. Please try again.');
    } elseif (!isset($departments[$dept])) {
        bc_flash('danger', 'Unknown department.');
    } else {
        try {
            $err  = null;
            $rows = bc_load_rows($conn, $err);

            if ($err) {
                throw new Exception("Table 'department_breadcrumbs' not found. Import department_breadcrumbs.sql first.");
            }

            $old_image = $rows[$dept]['banner_image'] ?? '';

            if ($action === 'reset_image') {
                $stmt = mysqli_prepare($conn, "UPDATE department_breadcrumbs SET banner_image=? WHERE department_id=?");
                mysqli_stmt_bind_param($stmt, "ss", $default_image, $dept);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                bc_cleanup_image($conn, $old_image, $upload_rel, $upload_abs);
                bc_flash('success', $departments[$dept]['short'] . ' banner reset to the default image.');
            } else {
                /* texts */
                $cols = [];
                $vals = [];

                foreach ($bc_langs as $code => $_n) {
                    foreach ($bc_fields as $f => $_l) {
                        $cols[] = "crumb_{$f}_{$code}";
                        $vals[] = mb_substr(trim($_POST["{$f}_{$code}"] ?? ''), 0, 180);
                    }
                }

                if ($vals[0] === '' || $vals[1] === '' || $vals[2] === '') {
                    throw new Exception('English Home label, Breadcrumb label and Banner title are required.');
                }

                /* image */
                $new_image = $old_image !== '' ? $old_image : $default_image;
                $uploaded  = false;
                $f         = $_FILES['banner_image'] ?? null;

                if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
                    if ($f['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Image upload failed (error code ' . (int)$f['error'] . ').');
                    }

                    if ($f['size'] > $max_bytes) {
                        throw new Exception('Image is larger than 5 MB.');
                    }

                    $info = @getimagesize($f['tmp_name']);
                    $map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

                    if (!$info || !isset($map[$info['mime']])) {
                        throw new Exception('Only JPG, PNG or WEBP images are allowed.');
                    }

                    if (!is_dir($upload_abs) && !@mkdir($upload_abs, 0775, true)) {
                        throw new Exception('Could not create the upload folder.');
                    }

                    $fname = $dept . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $map[$info['mime']];

                    if (!move_uploaded_file($f['tmp_name'], $upload_abs . $fname)) {
                        throw new Exception('Could not save the uploaded image.');
                    }

                    $new_image = $upload_rel . $fname;
                    $uploaded  = true;
                }

                /* save */
                $all_cols = array_merge(['department_id', 'banner_image'], $cols);
                $all_vals = array_merge([$dept, $new_image], $vals);

                $sql = "INSERT INTO department_breadcrumbs (" . implode(',', $all_cols) . ") VALUES ("
                     . implode(',', array_fill(0, count($all_cols), '?'))
                     . ") ON DUPLICATE KEY UPDATE banner_image=VALUES(banner_image), "
                     . implode(',', array_map(function ($c) {
                           return "$c=VALUES($c)";
                       }, $cols));

                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param($stmt, str_repeat('s', count($all_vals)), ...$all_vals);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $msg = $departments[$dept]['short'] . ' banner saved.';

                if (!empty($_POST['apply_all'])) {
                    $stmt = mysqli_prepare($conn, "UPDATE department_breadcrumbs SET banner_image=?");
                    mysqli_stmt_bind_param($stmt, "s", $new_image);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);

                    foreach ($rows as $r) {
                        bc_cleanup_image($conn, $r['banner_image'], $upload_rel, $upload_abs);
                    }

                    $msg .= ' Image applied to all departments.';
                } elseif ($uploaded) {
                    bc_cleanup_image($conn, $old_image, $upload_rel, $upload_abs);
                }

                bc_flash('success', $msg);
            }
        } catch (Throwable $e) {
            bc_flash('danger', $e->getMessage());
        }
    }

    header("Location: department-breadcrumb-banner.php?dept=" . urlencode($dept));
    exit();
}

/* ---------- Page data ---------- */
$flash = $_SESSION['bc_flash'] ?? null;
unset($_SESSION['bc_flash']);

$table_error = null;
$rows        = bc_load_rows($conn, $table_error);

$current = $_GET['dept'] ?? 'cse';

if (!isset($departments[$current])) {
    $current = 'cse';
}

$cur_row        = $rows[$current] ?? [];
$cur_image      = $cur_row['banner_image'] ?? $default_image;
$cur_is_default = ($cur_image === '' || $cur_image === $default_image);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Department Banner</title>

    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        .bcx {
            --bcx-primary: #4f46e5;
            --bcx-primary-soft: #eef2ff;
            --bcx-ink: #0f172a;
            --bcx-muted: #64748b;
            --bcx-line: #e2e8f0;
            --bcx-bg: #f8fafc;
            --bcx-ok: #16a34a;
            --bcx-danger: #dc2626;
            color: var(--bcx-ink);
        }

        .bcx * { box-sizing: border-box; }

        /* Header */
        .bcx-hero {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: center;
            justify-content: space-between;
            padding: 26px 28px;
            margin-bottom: 22px;
            border-radius: 22px;
            color: #fff;
            background: linear-gradient(120deg, #312e81 0%, #4f46e5 55%, #7c3aed 100%);
            box-shadow: 0 18px 40px rgba(79, 70, 229, 0.25);
        }

        .bcx-hero h1 {
            font-size: 24px;
            font-weight: 800;
            margin: 0 0 4px;
            color: #fff;
        }

        .bcx-hero p {
            margin: 0;
            color: rgba(255, 255, 255, 0.8);
            font-size: 14px;
        }

        .bcx-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 0;
            border-radius: 12px;
            padding: 11px 18px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none !important;
            transition: 0.2s;
        }

        .bcx-btn-light {
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            backdrop-filter: blur(6px);
        }

        .bcx-btn-light:hover {
            background: rgba(255, 255, 255, 0.28);
            color: #fff;
        }

        .bcx-btn-primary {
            background: var(--bcx-primary);
            color: #fff;
            box-shadow: 0 10px 22px rgba(79, 70, 229, 0.3);
        }

        .bcx-btn-primary:hover {
            background: #4338ca;
            color: #fff;
            transform: translateY(-1px);
        }

        .bcx-btn-ghost {
            background: #fff;
            color: var(--bcx-ink);
            border: 1px solid var(--bcx-line);
        }

        .bcx-btn-ghost:hover {
            border-color: var(--bcx-danger);
            color: var(--bcx-danger);
        }

        /* Alerts */
        .bcx-alert {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            padding: 14px 18px;
            border-radius: 14px;
            margin-bottom: 18px;
            font-weight: 600;
            font-size: 14px;
            border: 1px solid;
        }

        .bcx-alert.success {
            background: #f0fdf4;
            color: #166534;
            border-color: #bbf7d0;
        }

        .bcx-alert.danger {
            background: #fef2f2;
            color: #991b1b;
            border-color: #fecaca;
        }

        /* Cards */
        .bcx-card {
            background: #fff;
            border-radius: 20px;
            padding: 24px;
            border: 1px solid var(--bcx-line);
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
            margin-bottom: 22px;
        }

        .bcx-card-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 4px;
            color: var(--bcx-ink);
        }

        .bcx-card-sub {
            color: var(--bcx-muted);
            font-size: 13px;
            margin: 0 0 18px;
        }

        /* Department picker */
        .bcx-depts {
            display: grid;
            gap: 12px;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
        }

        .bcx-dept {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 16px;
            background: #fff;
            border: 1.5px solid var(--bcx-line);
            text-decoration: none !important;
            color: var(--bcx-ink);
            transition: 0.2s;
        }

        .bcx-dept:hover {
            border-color: #a5b4fc;
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(79, 70, 229, 0.1);
            color: var(--bcx-ink);
        }

        .bcx-dept.active {
            border-color: var(--bcx-primary);
            background: var(--bcx-primary-soft);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
        }

        .bcx-dept-thumb {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            flex: 0 0 52px;
            background: #e2e8f0 center/cover no-repeat;
        }

        .bcx-dept-name {
            font-size: 13px;
            font-weight: 700;
            line-height: 1.25;
        }

        .bcx-dept-code {
            display: inline-block;
            margin-top: 4px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: var(--bcx-primary);
            background: #fff;
            border-radius: 999px;
            padding: 2px 8px;
            border: 1px solid #c7d2fe;
        }

        .bcx-dept.missing .bcx-dept-code {
            color: #b45309;
            border-color: #fde68a;
            background: #fffbeb;
        }

        /* Live preview */
        .bcx-preview {
            position: relative;
            min-height: 220px;
            border-radius: 18px;
            overflow: hidden;
            display: flex;
            align-items: center;
            padding: 34px 38px;
            color: #fff;
            background: #0f172a center/cover no-repeat;
        }

        .bcx-preview::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(15, 23, 42, 0.78), rgba(15, 23, 42, 0.25));
        }

        .bcx-preview-inner {
            position: relative;
            z-index: 1;
        }

        .bcx-crumbs {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 12px;
            color: rgba(255, 255, 255, 0.85);
        }

        .bcx-crumbs i {
            font-size: 10px;
            opacity: 0.7;
        }

        .bcx-crumbs b { color: #fff; }

        .bcx-preview h2 {
            font-size: 34px;
            font-weight: 800;
            margin: 0;
            color: #fff;
            line-height: 1.15;
        }

        .bcx-preview-tag {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 2;
            background: rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(6px);
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        /* Form layout */
        .bcx-grid {
            display: grid;
            gap: 24px;
            grid-template-columns: 340px 1fr;
        }

        @media (max-width: 991px) {
            .bcx-grid { grid-template-columns: 1fr; }
        }

        /* Upload */
        .bcx-drop {
            position: relative;
            display: block;
            cursor: pointer;
            text-align: center;
            border: 2px dashed #c7d2fe;
            border-radius: 18px;
            padding: 26px 16px;
            background: linear-gradient(180deg, #fafaff, #f1f4ff);
            transition: 0.2s;
        }

        .bcx-drop:hover,
        .bcx-drop.drag {
            border-color: var(--bcx-primary);
            background: var(--bcx-primary-soft);
        }

        .bcx-drop i {
            font-size: 34px;
            color: var(--bcx-primary);
            display: block;
            margin-bottom: 8px;
        }

        .bcx-drop strong {
            display: block;
            font-size: 14px;
        }

        .bcx-drop small { color: var(--bcx-muted); }

        .bcx-drop input {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }

        .bcx-file {
            margin-top: 12px;
            font-size: 13px;
            font-weight: 600;
            color: var(--bcx-ok);
            word-break: break-all;
        }

        .bcx-current {
            margin-top: 16px;
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid var(--bcx-line);
            aspect-ratio: 16 / 7;
            background: #e2e8f0 center/cover no-repeat;
        }

        .bcx-meta {
            margin-top: 10px;
            font-size: 12px;
            color: var(--bcx-muted);
            word-break: break-all;
        }

        .bcx-check {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--bcx-bg);
            border: 1px solid var(--bcx-line);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .bcx-check input {
            margin-top: 3px;
            accent-color: var(--bcx-primary);
        }

        .bcx-check small {
            display: block;
            color: var(--bcx-muted);
            font-weight: 500;
        }

        /* Language tabs */
        .bcx-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 4px;
            padding: 5px;
            background: #f1f5f9;
            border-radius: 14px;
            margin-bottom: 20px;
        }

        .bcx-tab {
            border: 0;
            background: transparent;
            border-radius: 10px;
            padding: 9px 16px;
            font-weight: 700;
            font-size: 13px;
            color: var(--bcx-muted);
            cursor: pointer;
            position: relative;
            transition: 0.2s;
        }

        .bcx-tab:hover { color: var(--bcx-ink); }

        .bcx-tab.active {
            background: #fff;
            color: var(--bcx-primary);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
        }

        .bcx-tab.filled::after {
            content: "";
            position: absolute;
            top: 6px;
            right: 6px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--bcx-ok);
        }

        .bcx-pane { display: none; }

        .bcx-pane.active {
            display: block;
            animation: bcxFade 0.25s ease;
        }

        @keyframes bcxFade {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: none;
            }
        }

        /* Form fields */
        .bcx-field { margin-bottom: 18px; }

        .bcx-field label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 7px;
            color: var(--bcx-ink);
        }

        .bcx-field label span { color: var(--bcx-danger); }

        .bcx-input {
            width: 100%;
            min-height: 48px;
            padding: 11px 15px;
            border: 1.5px solid var(--bcx-line);
            border-radius: 12px;
            font-size: 14px;
            color: var(--bcx-ink);
            background: #fff;
            transition: 0.2s;
        }

        .bcx-input:focus {
            outline: 0;
            border-color: var(--bcx-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.12);
        }

        .bcx-hint {
            font-size: 12px;
            color: var(--bcx-muted);
            margin-top: 6px;
        }

        /* Action bar */
        .bcx-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            padding-top: 18px;
            margin-top: 6px;
            border-top: 1px solid var(--bcx-line);
        }

        .bcx-actions form { margin: 0; }
    </style>
</head>

<body>
    <div class="container-scroller">

        <!-- Top navbar -->
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.html">
                    <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
                </a>

                <a class="navbar-brand brand-logo-mini" href="index.html">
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
                    <div class="bcx">

                        <!-- Hero -->
                        <div class="bcx-hero">
                            <div>
                                <h1><i class="fa-solid fa-images"></i> Department Banner</h1>
                                <p>Manage the breadcrumb banner image and text of every department page, in all 5 languages.</p>
                            </div>
                            <a class="bcx-btn bcx-btn-light" href="../<?= bc_h($departments[$current]['page']); ?>" target="_blank" rel="noopener">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i> View <?= bc_h($departments[$current]['short']); ?> page
                            </a>
                        </div>

                        <!-- Alerts -->
                        <?php if ($flash): ?>
                            <div class="bcx-alert <?= bc_h($flash['type']); ?>">
                                <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                                <span><?= bc_h($flash['msg']); ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($table_error): ?>
                            <div class="bcx-alert danger">
                                <i class="fa-solid fa-database"></i>
                                <span>Table <code>department_breadcrumbs</code> was not found. Import <b>department_breadcrumbs.sql</b> in phpMyAdmin first.</span>
                            </div>
                        <?php endif; ?>

                        <!-- Department picker -->
                        <div class="bcx-card">
                            <h3 class="bcx-card-title"><i class="fa-solid fa-building-columns"></i> Choose a department</h3>
                            <p class="bcx-card-sub">Pick the department whose banner you want to edit.</p>

                            <div class="bcx-depts">
                                <?php foreach ($departments as $id => $d):
                                    $img = bc_img_url($rows[$id]['banner_image'] ?? '', $default_image); ?>
                                    <a class="bcx-dept <?= $id === $current ? 'active' : ''; ?> <?= isset($rows[$id]) ? '' : 'missing'; ?>"
                                       href="department-breadcrumb-banner.php?dept=<?= bc_h($id); ?>">
                                        <span class="bcx-dept-thumb" style="background-image:url('<?= bc_h($img); ?>');"></span>
                                        <span>
                                            <span class="bcx-dept-name"><?= bc_h($d['name']); ?></span><br>
                                            <span class="bcx-dept-code"><?= bc_h($d['short']); ?><?= isset($rows[$id]) ? '' : ' · not set'; ?></span>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Live preview -->
                        <div class="bcx-card">
                            <h3 class="bcx-card-title"><i class="fa-solid fa-eye"></i> Live preview</h3>
                            <p class="bcx-card-sub">Updates instantly while you type. Nothing is saved until you press Save.</p>

                            <div class="bcx-preview" id="bcxPreview" style="background-image:url('<?= bc_h(bc_img_url($cur_image, $default_image)); ?>');">
                                <span class="bcx-preview-tag" id="bcxPreviewTag">EN</span>
                                <div class="bcx-preview-inner">
                                    <div class="bcx-crumbs">
                                        <span id="bcxPvHome">Home</span>
                                        <i class="fa-solid fa-chevron-right"></i>
                                        <b id="bcxPvLabel">Label</b>
                                    </div>
                                    <h2 id="bcxPvTitle">Banner title</h2>
                                </div>
                            </div>
                        </div>

                        <!-- Form -->
                        <form method="post" enctype="multipart/form-data" id="bcxForm" autocomplete="off">
                            <input type="hidden" name="csrf" value="<?= bc_h($_SESSION['bc_csrf']); ?>">
                            <input type="hidden" name="department_id" value="<?= bc_h($current); ?>">
                            <input type="hidden" name="action" value="save">

                            <div class="bcx-card">
                                <h3 class="bcx-card-title"><i class="fa-solid fa-pen-to-square"></i> Edit <?= bc_h($departments[$current]['name']); ?></h3>
                                <p class="bcx-card-sub">Image on the left, text for every language on the right.</p>

                                <div class="bcx-grid">

                                    <!-- Image -->
                                    <div>
                                        <label class="bcx-drop" id="bcxDrop">
                                            <i class="fa-solid fa-cloud-arrow-up"></i>
                                            <strong>Click or drop a new banner</strong>
                                            <small>JPG, PNG or WEBP · max 5 MB · wide image works best</small>
                                            <input type="file" name="banner_image" id="bcxFile" accept="image/jpeg,image/png,image/webp">
                                        </label>
                                        <div class="bcx-file" id="bcxFileName"></div>

                                        <div class="bcx-current" id="bcxCurrent" style="background-image:url('<?= bc_h(bc_img_url($cur_image, $default_image)); ?>');"></div>
                                        <div class="bcx-meta">
                                            <i class="fa-regular fa-image"></i>
                                            <?= $cur_is_default ? 'Using the default banner' : 'Current: ' . bc_h($cur_image); ?>
                                        </div>

                                        <label class="bcx-check">
                                            <input type="checkbox" name="apply_all" value="1">
                                            <span>Use this image for all departments
                                                <small>Only the image is copied, texts stay different.</small>
                                            </span>
                                        </label>
                                    </div>

                                    <!-- Texts -->
                                    <div>
                                        <div class="bcx-tabs" id="bcxTabs">
                                            <?php foreach ($bc_langs as $code => $label): ?>
                                                <button type="button" class="bcx-tab <?= $code === 'en' ? 'active' : ''; ?>" data-lang="<?= $code; ?>"><?= bc_h($label); ?></button>
                                            <?php endforeach; ?>
                                        </div>

                                        <?php foreach ($bc_langs as $code => $label): ?>
                                            <div class="bcx-pane <?= $code === 'en' ? 'active' : ''; ?>" data-pane="<?= $code; ?>">
                                                <?php foreach ($bc_fields as $f => $fl):
                                                    $name = $f . '_' . $code;
                                                    $val  = $cur_row['crumb_' . $f . '_' . $code] ?? '';
                                                    $req  = $code === 'en'; ?>
                                                    <div class="bcx-field">
                                                        <label for="<?= $name; ?>"><?= bc_h($fl); ?> (<?= strtoupper($code); ?>)<?= $req ? ' <span>*</span>' : ''; ?></label>
                                                        <input class="bcx-input" type="text" id="<?= $name; ?>" name="<?= $name; ?>"
                                                               maxlength="180" value="<?= bc_h($val); ?>" <?= $req ? 'required' : ''; ?>>
                                                        <?php if (!$req && $f === 'home'): ?>
                                                            <div class="bcx-hint">Leave empty to show the English text on this language.</div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="bcx-actions">
                                    <?php if (!$cur_is_default): ?>
                                        <button type="submit" form="bcxResetForm" class="bcx-btn bcx-btn-ghost"
                                                onclick="return confirm('Reset this department to the default banner image?');">
                                            <i class="fa-solid fa-rotate-left"></i> Reset image
                                        </button>
                                    <?php else: ?>
                                        <span></span>
                                    <?php endif; ?>
                                    <button type="submit" class="bcx-btn bcx-btn-primary">
                                        <i class="fa-solid fa-floppy-disk"></i> Save changes
                                    </button>
                                </div>
                            </div>
                        </form>

                        <!-- Reset form -->
                        <form method="post" id="bcxResetForm">
                            <input type="hidden" name="csrf" value="<?= bc_h($_SESSION['bc_csrf']); ?>">
                            <input type="hidden" name="department_id" value="<?= bc_h($current); ?>">
                            <input type="hidden" name="action" value="reset_image">
                        </form>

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
        /* sidebar */
        document.addEventListener("DOMContentLoaded", function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener("click", function (e) {
                    e.preventDefault();

                    const targetMenu = document.querySelector(this.getAttribute("href"));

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

            /* open the menu that holds this page */
            const here = document.querySelector('#sidebar .sub-menu a[href="department-breadcrumb-banner.php"]');

            if (here) {
                here.classList.add('active');

                const menu = here.closest('.submenu');

                if (menu) {
                    menu.classList.add('show');

                    const t = document.querySelector('#sidebar .menu-toggle[href="#' + menu.id + '"]');

                    if (t) {
                        t.setAttribute('aria-expanded', 'true');
                    }
                }
            }
        });

        /* banner editor */
        (function () {
            const tabs    = document.querySelectorAll('.bcx-tab');
            const panes   = document.querySelectorAll('.bcx-pane');
            const preview = document.getElementById('bcxPreview');
            const current = document.getElementById('bcxCurrent');
            const pvHome  = document.getElementById('bcxPvHome');
            const pvLabel = document.getElementById('bcxPvLabel');
            const pvTitle = document.getElementById('bcxPvTitle');
            const pvTag   = document.getElementById('bcxPreviewTag');
            const fileIn  = document.getElementById('bcxFile');
            const fileTxt = document.getElementById('bcxFileName');
            const drop    = document.getElementById('bcxDrop');
            let active = 'en';

            function field(name, code) {
                const el = document.querySelector('[name="' + name + '_' + code + '"]');
                return el ? el.value.trim() : '';
            }

            function pick(name, code) {
                return field(name, code) || field(name, 'en');
            }

            function refresh() {
                pvHome.textContent  = pick('home', active)  || 'Home';
                pvLabel.textContent = pick('label', active) || 'Label';
                pvTitle.textContent = pick('title', active) || 'Banner title';
                pvTag.textContent   = active.toUpperCase();

                tabs.forEach(function (t) {
                    const c = t.dataset.lang;
                    t.classList.toggle('filled', !!(field('home', c) && field('label', c) && field('title', c)));
                });
            }

            tabs.forEach(function (t) {
                t.addEventListener('click', function () {
                    active = t.dataset.lang;

                    tabs.forEach(function (x) {
                        x.classList.toggle('active', x === t);
                    });

                    panes.forEach(function (p) {
                        p.classList.toggle('active', p.dataset.pane === active);
                    });

                    refresh();
                });
            });

            document.querySelectorAll('.bcx-input').forEach(function (i) {
                i.addEventListener('input', refresh);
            });

            function showFile(file) {
                if (!file) {
                    return;
                }

                const okType = ['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) !== -1;

                if (!okType) {
                    alert('Only JPG, PNG or WEBP images are allowed.');
                    fileIn.value = '';
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    alert('Image is larger than 5 MB.');
                    fileIn.value = '';
                    return;
                }

                const url = URL.createObjectURL(file);
                preview.style.backgroundImage = "url('" + url + "')";
                current.style.backgroundImage = "url('" + url + "')";
                fileTxt.textContent = '✓ ' + file.name + ' (not saved yet)';
            }

            fileIn.addEventListener('change', function () {
                showFile(fileIn.files[0]);
            });

            ['dragenter', 'dragover'].forEach(function (ev) {
                drop.addEventListener(ev, function () {
                    drop.classList.add('drag');
                });
            });

            ['dragleave', 'drop'].forEach(function (ev) {
                drop.addEventListener(ev, function () {
                    drop.classList.remove('drag');
                });
            });

            refresh();
        })();
    </script>

</body>
</html>