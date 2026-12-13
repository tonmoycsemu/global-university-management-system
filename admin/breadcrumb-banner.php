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

/* Breadcrumb Banner Manager */
require_once __DIR__ . '/../includes/breadcrumb-banner.php';
bb_ensure_tables($conn);

$bbLangs = ['en' => 'English', 'bn' => 'বাংলা', 'es' => 'Español', 'fr' => 'Français', 'ru' => 'Русский'];

/* default pages */
$bbSeed = [
    ['about',               'About',                'about.php'],
    ['academic-overview',   'Academic Overview',    'academic-overview.php'],
    ['academic-area',       'Academic Areas',       'academic-area.php'],
    ['admission',           'Admission',            'admission.php'],
    ['intake',              'Admission Intake',     'intake.php'],
    ['scholarship',         'Scholarship',          'scholarship.php'],
    ['tuition-fee',         'Tuition & Fees',       'tuition-fee.php'],
    ['alumni',              'Alumni',               'alumni.php'],
    ['athletics',           'Athletics',            'athletics.php'],
    ['upcoming-events',     'Upcoming Events',      'upcoming-events.php'],
    ['faculty-members',     'Faculty Members',      'faculty-members.php'],
    ['contact',             'Contact',              'contact.php'],
    ['login',               'Student Login',        'login.php'],
    ['register',            'Register',             'register.php'],
    ['forgot-password',     'Forgot Password',      'forgot-password.php'],
    ['result-undergraduate','Undergraduate Result', 'result-undergraduate.php'],
    ['result-graduate',     'Graduate Result',      'result-graduate.php'],
    ['notice-details',      'Notice Details',       'notice-details.php'],
    ['student-results',     'Student Results',      'student-results.php'],
    ['student-profile',     'Student Profile',      'student-profile.php'],
    ['student-notice',      'Student Notice',       'student-notice.php'],
    ['student-fees',        'Student Fees',         'student-fees.php'],
    ['student-schedule',    'Student Routine & Exams', 'academic-schedule.php'],
    ['student-enrollment',  'Student Course Enrollment', 'course-enrollment.php'],
];
$stSeed = $conn->prepare("INSERT IGNORE INTO breadcrumb_banner_pages (page_key, page_label, file_name, sort_order) VALUES (?,?,?,?)");
foreach ($bbSeed as $i => $s) {
    $ord = $i + 1;
    $stSeed->bind_param('sssi', $s[0], $s[1], $s[2], $ord);
    $stSeed->execute();
}
$stSeed->close();

/* default texts for the "Upcoming Events" page (INSERT IGNORE: never overwrites what the admin saved) */
$bbUpTexts = [
    'en' => ['Upcoming Events',     'Upcoming Events'],
    'bn' => ['আসন্ন ইভেন্ট',        'আসন্ন ইভেন্ট'],
    'es' => ['Próximos eventos',    'Próximos eventos'],
    'fr' => ['Événements à venir',  'Événements à venir'],
    'ru' => ['Предстоящие события', 'Предстоящие события'],
];
$stUp = $conn->prepare("INSERT IGNORE INTO breadcrumb_banner_translations (page_key, language_code, crumb_text, title) VALUES ('upcoming-events',?,?,?)");
foreach ($bbUpTexts as $lc => $tx) {
    $stUp->bind_param('sss', $lc, $tx[0], $tx[1]);
    $stUp->execute();
}
$stUp->close();

/* flash + csrf */
if (empty($_SESSION['bb_csrf'])) $_SESSION['bb_csrf'] = bin2hex(random_bytes(16));
$bbFlash = $_SESSION['bb_flash'] ?? null;
unset($_SESSION['bb_flash']);

function bb_flash(string $type, string $msg): void
{
    $_SESSION['bb_flash'] = ['type' => $type, 'msg' => $msg];
}

$bbUploadDirFs  = realpath(__DIR__ . '/..') . '/uploads/breadcrumb-banner/';
$bbUploadDirUrl = 'uploads/breadcrumb-banner/';

function bb_delete_old_image(string $path, string $urlDir, string $fsDir): void
{
    if ($path !== '' && strpos($path, $urlDir) === 0) {
        $file = $fsDir . basename($path);
        if (is_file($file)) @unlink($file);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['bb_csrf'], $_POST['csrf'] ?? '')) {
        bb_flash('danger', 'Session expired. Please try again.');
        header('Location: breadcrumb-banner.php');
        exit();
    }

    /* ---- save one page (image + 5 languages) ---- */
    if ($action === 'save_page') {
        $key = trim($_POST['page_key'] ?? '');
        $st = $conn->prepare("SELECT image_path FROM breadcrumb_banner_pages WHERE page_key=? LIMIT 1");
        $st->bind_param('s', $key);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$row) {
            bb_flash('danger', 'Page not found.');
            header('Location: breadcrumb-banner.php');
            exit();
        }

        $imagePath = $row['image_path'];
        $err = '';

        if (!empty($_POST['remove_image'])) {
            bb_delete_old_image($imagePath, $bbUploadDirUrl, $bbUploadDirFs);
            $imagePath = '';
        }

        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['image'];
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $okExt = ['jpg', 'jpeg', 'png', 'webp'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $err = 'Image upload failed (error code ' . (int)$f['error'] . ').';
            } elseif (!in_array($ext, $okExt, true)) {
                $err = 'Only JPG, PNG or WEBP images are allowed.';
            } elseif ($f['size'] > 5 * 1024 * 1024) {
                $err = 'Image is too large (max 5 MB).';
            } else {
                $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : '';
                if ($mime !== '' && !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    $err = 'This file is not a valid image.';
                } else {
                    if (!is_dir($bbUploadDirFs)) @mkdir($bbUploadDirFs, 0775, true);
                    $name = preg_replace('/[^a-z0-9-]/', '', $key) . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
                    if (move_uploaded_file($f['tmp_name'], $bbUploadDirFs . $name)) {
                        bb_delete_old_image($imagePath, $bbUploadDirUrl, $bbUploadDirFs);
                        $imagePath = $bbUploadDirUrl . $name;
                    } else {
                        $err = 'Could not save the image. Check folder permission of uploads/breadcrumb-banner/.';
                    }
                }
            }
        }

        $st = $conn->prepare("UPDATE breadcrumb_banner_pages SET image_path=? WHERE page_key=?");
        $st->bind_param('ss', $imagePath, $key);
        $st->execute();
        $st->close();

        $st = $conn->prepare("INSERT INTO breadcrumb_banner_translations (page_key, language_code, crumb_text, title)
                              VALUES (?,?,?,?)
                              ON DUPLICATE KEY UPDATE crumb_text=VALUES(crumb_text), title=VALUES(title)");
        foreach (array_keys($bbLangs) as $lc) {
            $crumb = trim($_POST['crumb'][$lc] ?? '');
            $title = trim($_POST['title'][$lc] ?? '');
            $st->bind_param('ssss', $key, $lc, $crumb, $title);
            $st->execute();
        }
        $st->close();

        if ($err !== '') bb_flash('warning', 'Texts saved, but: ' . $err);
        else bb_flash('success', 'Banner saved successfully.');
        header('Location: breadcrumb-banner.php');
        exit();
    }

    /* ---- "Home" label for all pages ---- */
    if ($action === 'save_home') {
        $st = $conn->prepare("INSERT INTO breadcrumb_banner_translations (page_key, language_code, home_text)
                              VALUES ('__global',?,?)
                              ON DUPLICATE KEY UPDATE home_text=VALUES(home_text)");
        foreach (array_keys($bbLangs) as $lc) {
            $home = trim($_POST['home'][$lc] ?? '');
            $st->bind_param('ss', $lc, $home);
            $st->execute();
        }
        $st->close();
        bb_flash('success', 'Home label saved for all pages.');
        header('Location: breadcrumb-banner.php');
        exit();
    }

    /* ---- add a new page ---- */
    if ($action === 'add_page') {
        $key = strtolower(trim($_POST['page_key'] ?? ''));
        $label = trim($_POST['page_label'] ?? '');
        $file = trim($_POST['file_name'] ?? '');
        if (!preg_match('/^[a-z0-9-]{2,80}$/', $key) || $label === '') {
            bb_flash('danger', 'Page key must be 2-80 characters (a-z, 0-9, hyphen) and the label is required.');
        } else {
            $ord = (int)$conn->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM breadcrumb_banner_pages")->fetch_row()[0];
            $st = $conn->prepare("INSERT IGNORE INTO breadcrumb_banner_pages (page_key, page_label, file_name, sort_order) VALUES (?,?,?,?)");
            $st->bind_param('sssi', $key, $label, $file, $ord);
            $st->execute();
            $added = $st->affected_rows > 0;
            $st->close();
            bb_flash($added ? 'success' : 'warning', $added ? 'Page added.' : 'This page key already exists.');
        }
        header('Location: breadcrumb-banner.php');
        exit();
    }

    /* ---- delete a page ---- */
    if ($action === 'delete_page') {
        $key = trim($_POST['page_key'] ?? '');
        $st = $conn->prepare("SELECT image_path FROM breadcrumb_banner_pages WHERE page_key=? LIMIT 1");
        $st->bind_param('s', $key);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row) {
            bb_delete_old_image($row['image_path'], $bbUploadDirUrl, $bbUploadDirFs);
            $st = $conn->prepare("DELETE FROM breadcrumb_banner_translations WHERE page_key=?");
            $st->bind_param('s', $key);
            $st->execute();
            $st->close();
            $st = $conn->prepare("DELETE FROM breadcrumb_banner_pages WHERE page_key=?");
            $st->bind_param('s', $key);
            $st->execute();
            $st->close();
            bb_flash('success', 'Page removed.');
        }
        header('Location: breadcrumb-banner.php');
        exit();
    }
}

/* ---- data for the screen ---- */
$bbPages = [];
$res = $conn->query("SELECT * FROM breadcrumb_banner_pages ORDER BY sort_order, id");
while ($r = $res->fetch_assoc()) {
    $bbPages[$r['page_key']] = [
        'key'   => $r['page_key'],
        'label' => $r['page_label'],
        'file'  => $r['file_name'],
        'image' => $r['image_path'],
        't'     => [],
    ];
}
$bbHome = [];
$res = $conn->query("SELECT page_key, language_code, crumb_text, title, home_text FROM breadcrumb_banner_translations");
while ($r = $res->fetch_assoc()) {
    if ($r['page_key'] === '__global') {
        $bbHome[$r['language_code']] = $r['home_text'];
    } elseif (isset($bbPages[$r['page_key']])) {
        $bbPages[$r['page_key']]['t'][$r['language_code']] = ['crumb' => $r['crumb_text'], 'title' => $r['title']];
    }
}
$bbDefaultImage = '../' . BB_DEFAULT_IMAGE;
function bb_img_url(string $p, string $def): string
{
    return $p !== '' ? '../' . $p : $def;
}
$bbJson = [];
foreach ($bbPages as $k => $p) {
    $bbJson[$k] = [
        'label' => $p['label'],
        'file'  => $p['file'],
        'image' => $p['image'],
        'url'   => bb_img_url($p['image'], $bbDefaultImage),
        't'     => (object)$p['t'],
    ];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Breadcrumb Banner</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
  .bb-wrap,
  .bb-modal {
    --bb-primary: #4B49AC;
    --bb-primary-soft: #eceaff;
    --bb-ink: #1f2340;
    --bb-muted: #7a7f9a;
    --bb-line: #e8eaf3;
  }

  .bb-wrap {
    font-family: inherit;
  }

  .bb-hero {
    background: linear-gradient(135deg, #4B49AC 0%, #7978E9 100%);
    border-radius: 18px;
    padding: 26px 30px;
    color: #fff;
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 14px 34px rgba(75, 73, 172, .25);
  }

  .bb-hero h3 {
    margin: 0 0 4px;
    font-weight: 700;
    font-size: 22px;
    color: #fff;
  }

  .bb-hero p {
    margin: 0;
    opacity: .85;
    font-size: 14px;
  }

  .bb-hero .bb-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }

  .bb-btn {
    border: 0;
    border-radius: 12px;
    padding: 10px 18px;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: .2s;
  }

  .bb-btn-light {
    background: #fff;
    color: var(--bb-primary);
  }

  .bb-btn-light:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 18px rgba(0, 0, 0, .15);
  }

  .bb-btn-ghost {
    background: rgba(255, 255, 255, .16);
    color: #fff;
    border: 1px solid rgba(255, 255, 255, .35);
  }

  .bb-btn-ghost:hover {
    background: rgba(255, 255, 255, .26);
  }

  .bb-btn-primary {
    background: var(--bb-primary);
    color: #fff;
  }

  .bb-btn-primary:hover {
    background: #3d3b97;
  }

  .bb-btn-soft {
    background: var(--bb-primary-soft);
    color: var(--bb-primary);
  }

  .bb-btn-soft:hover {
    background: #dedbff;
  }

  .bb-btn-danger-soft {
    background: #ffe9ea;
    color: #d6293e;
  }

  .bb-btn-danger-soft:hover {
    background: #ffd7da;
  }

  .bb-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin: 22px 0 16px;
  }

  .bb-pills {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }

  .bb-pill {
    border: 1px solid var(--bb-line);
    background: #fff;
    color: var(--bb-muted);
    border-radius: 999px;
    padding: 7px 16px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
  }

  .bb-pill.active {
    background: var(--bb-primary);
    border-color: var(--bb-primary);
    color: #fff;
    box-shadow: 0 6px 14px rgba(75, 73, 172, .3);
  }

  .bb-search {
    position: relative;
  }

  .bb-search input {
    border: 1px solid var(--bb-line);
    border-radius: 12px;
    padding: 9px 14px 9px 38px;
    font-size: 14px;
    min-width: 240px;
    outline: none;
    background: #fff;
  }

  .bb-search input:focus {
    border-color: var(--bb-primary);
    box-shadow: 0 0 0 3px rgba(75, 73, 172, .12);
  }

  .bb-search i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--bb-muted);
    font-size: 13px;
  }

  .bb-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
    gap: 20px;
  }

  .bb-card {
    background: #fff;
    border: 1px solid var(--bb-line);
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 6px 20px rgba(31, 35, 64, .05);
    transition: .25s;
    display: flex;
    flex-direction: column;
  }

  .bb-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 16px 34px rgba(31, 35, 64, .12);
  }

  .bb-thumb {
    position: relative;
    height: 150px;
    background: #2b2f4a center/cover no-repeat;
  }

  .bb-thumb:before {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(15, 18, 40, .15), rgba(15, 18, 40, .72));
  }

  .bb-ov {
    position: absolute;
    left: 16px;
    right: 16px;
    bottom: 14px;
    color: #fff;
  }

  .bb-ov .bb-crumb {
    font-size: 12px;
    opacity: .85;
    margin-bottom: 4px;
  }

  .bb-ov .bb-crumb b {
    font-weight: 600;
  }

  .bb-ov .bb-title {
    font-size: 18px;
    font-weight: 700;
    line-height: 1.25;
    text-shadow: 0 2px 8px rgba(0, 0, 0, .35);
  }

  .bb-empty {
    opacity: .6;
    font-style: italic;
    font-weight: 500;
  }

  .bb-badge-def {
    position: absolute;
    top: 10px;
    left: 10px;
    z-index: 2;
    background: rgba(255, 255, 255, .9);
    color: #555;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
  }

  .bb-body {
    padding: 14px 16px 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    flex: 1;
  }

  .bb-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 8px;
  }

  .bb-name {
    font-weight: 700;
    color: var(--bb-ink);
    font-size: 15px;
    margin: 0;
  }

  .bb-file {
    font-size: 12px;
    color: var(--bb-muted);
    font-family: ui-monospace, Menlo, Consolas, monospace;
  }

  .bb-dots {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
  }

  .bb-dot {
    font-size: 11px;
    font-weight: 700;
    border-radius: 8px;
    padding: 3px 8px;
    background: #f1f2f8;
    color: #a0a5be;
  }

  .bb-dot.ok {
    background: #e3f7ec;
    color: #15955b;
  }

  .bb-dot.half {
    background: #fff4de;
    color: #c98300;
  }

  .bb-card-actions {
    display: flex;
    gap: 8px;
    margin-top: auto;
  }

  .bb-card-actions .bb-btn {
    flex: 1;
    justify-content: center;
    padding: 9px 12px;
    font-size: 13px;
  }

  .bb-alert {
    border-radius: 14px;
    padding: 12px 16px;
    margin-bottom: 16px;
    font-size: 14px;
    font-weight: 500;
    display: flex;
    gap: 10px;
    align-items: center;
  }

  .bb-alert.success {
    background: #e3f7ec;
    color: #0e7a49;
  }

  .bb-alert.warning {
    background: #fff4de;
    color: #9a6200;
  }

  .bb-alert.danger {
    background: #ffe9ea;
    color: #b4182b;
  }

  /* modal */
  .bb-modal .modal-content {
    border: 0;
    border-radius: 20px;
    overflow: hidden;
  }

  .bb-modal .modal-header {
    border: 0;
    padding: 18px 24px;
    background: #f7f8fd;
  }

  .bb-modal .modal-title {
    font-weight: 700;
    color: var(--bb-ink);
    font-size: 18px;
  }

  .bb-modal .modal-body {
    padding: 22px 24px;
  }

  .bb-modal .modal-footer {
    border: 0;
    padding: 14px 24px 20px;
    background: #fff;
  }

  .bb-live {
    position: relative;
    height: 170px;
    border-radius: 16px;
    overflow: hidden;
    background: #2b2f4a center/cover no-repeat;
    margin-bottom: 16px;
  }

  .bb-live:before {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(15, 18, 40, .2), rgba(15, 18, 40, .75));
  }

  .bb-live .bb-ov {
    left: 22px;
    bottom: 18px;
  }

  .bb-live .bb-ov .bb-title {
    font-size: 24px;
  }

  .bb-drop {
    border: 2px dashed #cfd2ea;
    border-radius: 14px;
    padding: 16px;
    text-align: center;
    background: #fafbff;
    cursor: pointer;
    transition: .2s;
    color: var(--bb-muted);
    font-size: 13px;
  }

  .bb-drop:hover,
  .bb-drop.drag {
    border-color: var(--bb-primary);
    background: var(--bb-primary-soft);
    color: var(--bb-primary);
  }

  .bb-drop i {
    font-size: 22px;
    display: block;
    margin-bottom: 6px;
    color: var(--bb-primary);
  }

  .bb-drop small {
    display: block;
    margin-top: 4px;
    opacity: .8;
  }

  .bb-tabs {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin: 18px 0 12px;
    border-bottom: 1px solid var(--bb-line);
    padding-bottom: 10px;
  }

  .bb-tab {
    border: 0;
    background: #f1f2f8;
    color: var(--bb-muted);
    border-radius: 10px;
    padding: 7px 14px;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    position: relative;
  }

  .bb-tab.active {
    background: var(--bb-primary);
    color: #fff;
  }

  .bb-tab .bb-tick {
    display: none;
    margin-left: 6px;
    font-size: 11px;
  }

  .bb-tab.filled .bb-tick {
    display: inline;
  }

  .bb-pane {
    display: none;
  }

  .bb-pane.active {
    display: block;
  }

  .bb-field label {
    font-weight: 600;
    font-size: 13px;
    color: var(--bb-ink);
    margin-bottom: 6px;
    display: block;
  }

  .bb-field input[type=text] {
    width: 100%;
    border: 1px solid var(--bb-line);
    border-radius: 12px;
    padding: 10px 14px;
    font-size: 14px;
    outline: none;
    transition: .15s;
  }

  .bb-field input[type=text]:focus {
    border-color: var(--bb-primary);
    box-shadow: 0 0 0 3px rgba(75, 73, 172, .12);
  }

  .bb-field {
    margin-bottom: 14px;
  }

  .bb-help {
    font-size: 12px;
    color: var(--bb-muted);
    margin-top: 4px;
  }

  .bb-check {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #d6293e;
    margin-top: 10px;
    cursor: pointer;
  }

  .bb-lang-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
  }

  @media (max-width: 640px) {
    .bb-lang-grid {
      grid-template-columns: 1fr;
    }

    .bb-search input {
      min-width: 0;
      width: 100%;
    }
  }
</style>
</head>
<body>
<div class="container-scroller">
    <!-- Navbar -->
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
        <!-- Brand Logo -->
        <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
            <a class="navbar-brand brand-logo me-5" href="index.php">
                <img src="images/nexora-logo.png" class="me-2" alt="logo" />
            </a>
            <a class="navbar-brand brand-logo-mini" href="index.php">
                <img src="images/logo-mini.png" alt="logo" />
            </a>
        </div>

        <!-- Navbar Menu -->
        <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
            <!-- Sidebar Toggle -->
            <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                <span class="fa-solid fa-bars"></span>
            </button>

            <!-- Right Navbar -->
            <ul class="navbar-nav navbar-nav-right">
                <!-- Profile Dropdown -->
                <li class="nav-item nav-profile dropdown">
                    <div class="dropdown-menu dropdown-menu-right navbar-dropdown"
                         aria-labelledby="profileDropdown">
                    </div>
                </li>
            </ul>

            <!-- Mobile Menu Toggle -->
            <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center"
                    type="button"
                    data-toggle="offcanvas">
                <span class="fa-solid fa-bars"></span>
            </button>
        </div>
    </nav>
    <!-- End Navbar -->

    <!-- Page Body Wrapper -->
    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
            <div class="bb-wrap">

              <?php if ($bbFlash): ?>
                <div class="bb-alert <?= bb_e($bbFlash['type']) ?>">
                  <i class="fa-solid <?= $bbFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                  <span><?= bb_e($bbFlash['msg']) ?></span>
                </div>
              <?php endif; ?>

              <div class="bb-hero">
                <div>
                  <h3><i class="fa-solid fa-panorama me-2"></i>Breadcrumb Banner Manager</h3>
                  <p>Change the banner image, breadcrumb text and page title of every inner page, in 5 languages, from one place.</p>
                </div>
                <div class="bb-actions">
                  <button type="button" class="bb-btn bb-btn-light" data-bs-toggle="modal" data-bs-target="#bbHomeModal"><i class="fa-solid fa-house"></i> Home Label</button>
                  <button type="button" class="bb-btn bb-btn-ghost" data-bs-toggle="modal" data-bs-target="#bbAddModal"><i class="fa-solid fa-plus"></i> Add Page</button>
                </div>
              </div>

              <div class="bb-toolbar">
                <div class="bb-pills" id="bbLangPills">
                  <?php foreach ($bbLangs as $lc => $ln): ?>
                    <button type="button" class="bb-pill <?= $lc === 'en' ? 'active' : '' ?>" data-lang="<?= bb_e($lc) ?>"><?= bb_e($ln) ?></button>
                  <?php endforeach; ?>
                </div>
                <div class="bb-search">
                  <i class="fa-solid fa-magnifying-glass"></i>
                  <input type="text" id="bbSearch" placeholder="Search page...">
                </div>
              </div>

              <div class="bb-grid" id="bbGrid">
                <?php foreach ($bbPages as $k => $p): ?>
                  <div class="bb-card" data-key="<?= bb_e($k) ?>" data-search="<?= bb_e(strtolower($p['label'] . ' ' . $p['file'] . ' ' . $k)) ?>">
                    <div class="bb-thumb" style="background-image:url('<?= bb_e(bb_img_url($p['image'], $bbDefaultImage)) ?>')">
                      <?php if ($p['image'] === ''): ?><span class="bb-badge-def">Default image</span><?php endif; ?>
                      <div class="bb-ov">
                        <div class="bb-crumb"><b class="js-home"></b> / <span class="js-crumb"></span></div>
                        <div class="bb-title js-title"></div>
                      </div>
                    </div>
                    <div class="bb-body">
                      <div class="bb-row">
                        <div>
                          <p class="bb-name"><?= bb_e($p['label']) ?></p>
                          <span class="bb-file"><?= bb_e($p['file'] !== '' ? $p['file'] : $k) ?></span>
                        </div>
                      </div>
                      <div class="bb-dots">
                        <?php foreach ($bbLangs as $lc => $ln):
                            $c = trim($p['t'][$lc]['crumb'] ?? '');
                            $t = trim($p['t'][$lc]['title'] ?? '');
                            $cls = ($c !== '' && $t !== '') ? 'ok' : (($c !== '' || $t !== '') ? 'half' : '');
                        ?>
                          <span class="bb-dot <?= $cls ?>" title="<?= bb_e($ln) ?>"><?= strtoupper($lc) ?></span>
                        <?php endforeach; ?>
                      </div>
                      <div class="bb-card-actions">
                        <button type="button" class="bb-btn bb-btn-primary js-edit" data-key="<?= bb_e($k) ?>"><i class="fa-solid fa-pen"></i> Edit</button>
                        <button type="button" class="bb-btn bb-btn-danger-soft js-delete" data-key="<?= bb_e($k) ?>" title="Remove this page"><i class="fa-solid fa-trash"></i></button>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>

              <?php if (!$bbPages): ?>
                <p class="text-muted mt-3">No pages yet. Click "Add Page".</p>
              <?php endif; ?>
            </div>

            <!-- EDIT MODAL -->
            <div class="modal fade bb-modal" id="bbEditModal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <form class="modal-content" method="post" enctype="multipart/form-data" id="bbEditForm">
                  <input type="hidden" name="action" value="save_page">
                  <input type="hidden" name="csrf" value="<?= bb_e($_SESSION['bb_csrf']) ?>">
                  <input type="hidden" name="page_key" id="bbEditKey">
                  <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-pen-to-square me-2"></i><span id="bbEditTitle">Edit Banner</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">

                    <div class="bb-live" id="bbLive">
                      <div class="bb-ov">
                        <div class="bb-crumb"><b id="bbLiveHome"></b> / <span id="bbLiveCrumb"></span></div>
                        <div class="bb-title" id="bbLiveTitle"></div>
                      </div>
                    </div>

                    <label class="bb-drop" id="bbDrop">
                      <i class="fa-solid fa-cloud-arrow-up"></i>
                      <span id="bbDropText">Click or drop a banner image here</span>
                      <small>JPG, PNG or WEBP, max 5 MB. Recommended size 1920 × 400.</small>
                      <input type="file" name="image" id="bbFile" accept=".jpg,.jpeg,.png,.webp,image/*" hidden>
                    </label>
                    <label class="bb-check" id="bbRemoveWrap" style="display:none">
                      <input type="checkbox" name="remove_image" value="1" id="bbRemove"> Remove current image (use default)
                    </label>

                    <div class="bb-tabs" id="bbTabs">
                      <?php foreach ($bbLangs as $lc => $ln): ?>
                        <button type="button" class="bb-tab <?= $lc === 'en' ? 'active' : '' ?>" data-lang="<?= bb_e($lc) ?>"><?= bb_e($ln) ?><i class="fa-solid fa-circle-check bb-tick"></i></button>
                      <?php endforeach; ?>
                    </div>

                    <?php foreach ($bbLangs as $lc => $ln): ?>
                      <div class="bb-pane <?= $lc === 'en' ? 'active' : '' ?>" data-lang="<?= bb_e($lc) ?>">
                        <div class="bb-lang-grid">
                          <div class="bb-field">
                            <label>Breadcrumb text (<?= bb_e($ln) ?>)</label>
                            <input type="text" name="crumb[<?= bb_e($lc) ?>]" maxlength="255" data-role="crumb" data-lang="<?= bb_e($lc) ?>" placeholder="e.g. About">
                            <div class="bb-help">The last item in "Home / ..."</div>
                          </div>
                          <div class="bb-field">
                            <label>Banner title (<?= bb_e($ln) ?>)</label>
                            <input type="text" name="title[<?= bb_e($lc) ?>]" maxlength="255" data-role="title" data-lang="<?= bb_e($lc) ?>" placeholder="e.g. About University">
                            <div class="bb-help">The big heading on the banner</div>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="bb-btn bb-btn-soft" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="bb-btn bb-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Banner</button>
                  </div>
                </form>
              </div>
            </div>

            <!-- HOME LABEL MODAL -->
            <div class="modal fade bb-modal" id="bbHomeModal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="post">
                  <input type="hidden" name="action" value="save_home">
                  <input type="hidden" name="csrf" value="<?= bb_e($_SESSION['bb_csrf']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-house me-2"></i>"Home" label (all pages)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <?php foreach ($bbLangs as $lc => $ln): ?>
                      <div class="bb-field">
                        <label><?= bb_e($ln) ?></label>
                        <input type="text" name="home[<?= bb_e($lc) ?>]" maxlength="100" value="<?= bb_e($bbHome[$lc] ?? '') ?>" placeholder="Home">
                      </div>
                    <?php endforeach; ?>
                    <div class="bb-help">This first breadcrumb word is shared by every banner page.</div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="bb-btn bb-btn-soft" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="bb-btn bb-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                  </div>
                </form>
              </div>
            </div>

            <!-- ADD PAGE MODAL -->
            <div class="modal fade bb-modal" id="bbAddModal" tabindex="-1" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="post">
                  <input type="hidden" name="action" value="add_page">
                  <input type="hidden" name="csrf" value="<?= bb_e($_SESSION['bb_csrf']) ?>">
                  <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-plus me-2"></i>Add Page</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                  </div>
                  <div class="modal-body">
                    <div class="bb-field">
                      <label>Page key</label>
                      <input type="text" name="page_key" maxlength="80" placeholder="e.g. library" required pattern="[a-z0-9-]{2,80}">
                      <div class="bb-help">Letters (a-z), numbers and hyphen only. Use the same key in the page: <code>bb_render($conn, 'library');</code></div>
                    </div>
                    <div class="bb-field">
                      <label>Name shown here</label>
                      <input type="text" name="page_label" maxlength="150" placeholder="e.g. Library" required>
                    </div>
                    <div class="bb-field">
                      <label>File name (optional)</label>
                      <input type="text" name="file_name" maxlength="150" placeholder="e.g. library.php">
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="bb-btn bb-btn-soft" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="bb-btn bb-btn-primary"><i class="fa-solid fa-plus"></i> Add</button>
                  </div>
                </form>
              </div>
            </div>

            <!-- DELETE FORM -->
            <form method="post" id="bbDeleteForm" style="display:none">
              <input type="hidden" name="action" value="delete_page">
              <input type="hidden" name="csrf" value="<?= bb_e($_SESSION['bb_csrf']) ?>">
              <input type="hidden" name="page_key" id="bbDeleteKey">
            </form>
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
  (function () {
    const PAGES = <?= json_encode($bbJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const HOME  = <?= json_encode((object)$bbHome, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const DEFAULT_IMG = <?= json_encode($bbDefaultImage) ?>;
    const LANGS = <?= json_encode(array_keys($bbLangs)) ?>;

    let gridLang = 'en';

    function tx(key, lang, col) {
      const p = PAGES[key]; if (!p) return '';
      const t = p.t[lang];
      return (t && t[col]) ? t[col] : '';
    }
    function fill(el, text, ph) {
      if (text) { el.textContent = text; el.classList.remove('bb-empty'); }
      else { el.textContent = ph; el.classList.add('bb-empty'); }
    }

    /* ---------- grid ---------- */
    function renderGrid() {
      document.querySelectorAll('#bbGrid .bb-card').forEach(card => {
        const key = card.dataset.key;
        fill(card.querySelector('.js-home'),  HOME[gridLang] || (HOME.en || ''), 'Home');
        fill(card.querySelector('.js-crumb'), tx(key, gridLang, 'crumb'), '— no text —');
        fill(card.querySelector('.js-title'), tx(key, gridLang, 'title'), '— no title —');
      });
    }
    document.querySelectorAll('#bbLangPills .bb-pill').forEach(b => {
      b.addEventListener('click', () => {
        document.querySelectorAll('#bbLangPills .bb-pill').forEach(x => x.classList.remove('active'));
        b.classList.add('active');
        gridLang = b.dataset.lang;
        renderGrid();
      });
    });
    document.getElementById('bbSearch').addEventListener('input', e => {
      const q = e.target.value.trim().toLowerCase();
      document.querySelectorAll('#bbGrid .bb-card').forEach(c => {
        c.style.display = (!q || c.dataset.search.includes(q)) ? '' : 'none';
      });
    });

    /* ---------- edit modal ---------- */
    const modalEl = document.getElementById('bbEditModal');
    const editModal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('bbEditForm');
    const live = document.getElementById('bbLive');
    const fileInput = document.getElementById('bbFile');
    const drop = document.getElementById('bbDrop');
    const dropText = document.getElementById('bbDropText');
    const removeWrap = document.getElementById('bbRemoveWrap');
    const removeChk = document.getElementById('bbRemove');
    let modalLang = 'en';
    let currentKey = null;
    let tmpUrl = null;

    function input(lang, role) { return form.querySelector('input[data-lang="' + lang + '"][data-role="' + role + '"]'); }

    function refreshTabs() {
      LANGS.forEach(l => {
        const filled = input(l, 'crumb').value.trim() && input(l, 'title').value.trim();
        form.querySelector('.bb-tab[data-lang="' + l + '"]').classList.toggle('filled', !!filled);
      });
    }
    function refreshLive() {
      fill(document.getElementById('bbLiveHome'),  HOME[modalLang] || (HOME.en || ''), 'Home');
      fill(document.getElementById('bbLiveCrumb'), input(modalLang, 'crumb').value.trim(), '— no text —');
      fill(document.getElementById('bbLiveTitle'), input(modalLang, 'title').value.trim(), '— no title —');
    }
    function setTab(lang) {
      modalLang = lang;
      form.querySelectorAll('.bb-tab').forEach(t => t.classList.toggle('active', t.dataset.lang === lang));
      form.querySelectorAll('.bb-pane').forEach(p => p.classList.toggle('active', p.dataset.lang === lang));
      refreshLive();
    }
    form.querySelectorAll('.bb-tab').forEach(t => t.addEventListener('click', () => setTab(t.dataset.lang)));
    form.querySelectorAll('input[data-role]').forEach(i => i.addEventListener('input', () => { refreshLive(); refreshTabs(); }));

    function setLiveImage(url) { live.style.backgroundImage = "url('" + url + "')"; }

    function openEdit(key) {
      const p = PAGES[key]; if (!p) return;
      currentKey = key;
      form.reset();
      document.getElementById('bbEditKey').value = key;
      document.getElementById('bbEditTitle').textContent = 'Edit Banner – ' + p.label;
      LANGS.forEach(l => {
        input(l, 'crumb').value = tx(key, l, 'crumb');
        input(l, 'title').value = tx(key, l, 'title');
      });
      if (tmpUrl) { URL.revokeObjectURL(tmpUrl); tmpUrl = null; }
      setLiveImage(p.url);
      dropText.textContent = p.image ? 'Click or drop to replace the image' : 'Click or drop a banner image here';
      removeWrap.style.display = p.image ? 'flex' : 'none';
      setTab('en');
      refreshTabs();
      editModal.show();
    }

    document.querySelectorAll('.js-edit').forEach(b => b.addEventListener('click', () => openEdit(b.dataset.key)));

    function showFile(file) {
      if (!file) return;
      if (tmpUrl) URL.revokeObjectURL(tmpUrl);
      tmpUrl = URL.createObjectURL(file);
      setLiveImage(tmpUrl);
      dropText.textContent = file.name;
      removeChk.checked = false;
    }
    fileInput.addEventListener('change', () => showFile(fileInput.files[0]));
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('drag'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('drag'); }));
    drop.addEventListener('drop', e => {
      if (e.dataTransfer.files.length) {
        fileInput.files = e.dataTransfer.files;
        showFile(fileInput.files[0]);
      }
    });
    removeChk.addEventListener('change', () => {
      if (removeChk.checked) { setLiveImage(DEFAULT_IMG); fileInput.value = ''; }
      else if (currentKey) setLiveImage(PAGES[currentKey].url);
    });

    /* ---------- delete ---------- */
    document.querySelectorAll('.js-delete').forEach(b => b.addEventListener('click', () => {
      const p = PAGES[b.dataset.key];
      if (confirm('Remove "' + (p ? p.label : b.dataset.key) + '" from the banner list?\nIts image and texts will be deleted.')) {
        document.getElementById('bbDeleteKey').value = b.dataset.key;
        document.getElementById('bbDeleteForm').submit();
      }
    }));

    renderGrid();
  })();
  </script>

</body>

</html>