<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not found. Please confirm config.php provides a mysqli connection in $conn.");
}
$conn->set_charset("utf8mb4");
function bdrs_e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$languageFields = [
    'program_information',
    'admission',
    'tuition_fee',
    'scholarship',
    'research',
    'all_events',
    'blog_news',
    'nexora_university',
    'contact',
    'social_info',
    'latest_blog_news',
    'research_insights',
    'updated_weekly',
    'campus_name',
    'latest_articles',
    'read_blog',
];
$languageCodes = ['en','bn','fr','es','ru'];
$defaults = [
    'program_information'=>'Program Information',
    'admission'=>'Admission',
    'tuition_fee'=>'Tuition Fee',
    'scholarship'=>'Scholarship',
    'research'=>'Research',
    'all_events'=>'Event',
    'blog_news'=>'Blog & News',
    'nexora_university'=>'Nexora University',
    'contact'=>'Contact:',
    'social_info'=>'Social Info:',
    'latest_blog_news'=>'Latest Blog News',
    'research_insights'=>'Research Insights',
    'updated_weekly'=>'Updated Weekly',
    'campus_name'=>'Nexora University',
    'latest_articles'=>'Latest Articles',
    'read_blog'=>'Read Blog',
];

$conn->query("INSERT IGNORE INTO blog_details_right_side_settings (id,status) VALUES (1,'Active')");
$currentResult = $conn->query("SELECT * FROM blog_details_right_side_settings WHERE id=1 LIMIT 1");
$settings = $currentResult ? ($currentResult->fetch_assoc() ?: []) : [];
$notice = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'status') {
        $newStatus = (($_POST['status'] ?? '') === 'Active') ? 'Active' : 'Inactive';
        $stmt = $conn->prepare("UPDATE blog_details_right_side_settings SET status=? WHERE id=1");
        $stmt->bind_param("s", $newStatus); $stmt->execute(); $stmt->close();
        header("Location: blog-details-right-side.php?saved=status"); exit();
    }
    if ($action === 'delete_image') {
        $old = $settings['image_path'] ?? '';
        if ($old !== '') {
            $disk = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $old);
            if (is_file($disk)) @unlink($disk);
        }
        $conn->query("UPDATE blog_details_right_side_settings SET image_path=NULL WHERE id=1");
        header("Location: blog-details-right-side.php?saved=image_deleted"); exit();
    }
    if ($action === 'delete') {
        $old = $settings['image_path'] ?? '';
        if ($old !== '') {
            $disk = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $old);
            if (is_file($disk)) @unlink($disk);
        }
        $conn->query("UPDATE blog_details_right_side_settings SET status='Inactive', image_path=NULL WHERE id=1");
        header("Location: blog-details-right-side.php?saved=deleted"); exit();
    }
    if ($action === 'save') {
        $values = [];
        foreach ($languageFields as $field) {
            foreach ($languageCodes as $lc) $values[$field.'_'.$lc] = trim($_POST[$field.'_'.$lc] ?? '');
        }
        $values['contact_email'] = trim($_POST['contact_email'] ?? '');
        $values['contact_phone'] = trim($_POST['contact_phone'] ?? '');
        $values['email_url'] = trim($_POST['email_url'] ?? '');
        $values['phone_url'] = trim($_POST['phone_url'] ?? '');
        foreach (['facebook','instagram','linkedin','pinterest','youtube'] as $social) $values[$social.'_url'] = trim($_POST[$social.'_url'] ?? '');
        $values['button_url'] = trim($_POST['button_url'] ?? 'blog.php');

        $imagePath = $settings['image_path'] ?? null;
        if (isset($_FILES['sidebar_image']) && $_FILES['sidebar_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['sidebar_image']['error'] !== UPLOAD_ERR_OK) {
                $error = "Image upload failed. Please choose the image again.";
            } else {
                $tmp = $_FILES['sidebar_image']['tmp_name'];
                $size = (int)$_FILES['sidebar_image']['size'];
                $mime = mime_content_type($tmp);
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                if (!isset($allowed[$mime]) || $size > 5*1024*1024) {
                    $error = "Only JPG, PNG or WEBP images up to 5 MB are allowed.";
                } else {
                    $uploadDir = dirname(__DIR__) . '/uploads/blog-details-right-side';
                    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
                    if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                        $error = "Upload directory is not writable: uploads/blog-details-right-side";
                    } else {
                        $fileName = 'blog-sidebar-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
                        if (move_uploaded_file($tmp, $uploadDir . '/' . $fileName)) {
                            if ($imagePath) {
                                $oldDisk = dirname(__DIR__) . '/' . $imagePath;
                                if (is_file($oldDisk)) @unlink($oldDisk);
                            }
                            $imagePath = 'uploads/blog-details-right-side/' . $fileName;
                        } else $error = "Could not save the uploaded image.";
                    }
                }
            }
        }

        if ($error === '') {
            $columns = ['contact_email','contact_phone','email_url','phone_url','facebook_url','instagram_url','linkedin_url','pinterest_url','youtube_url','button_url','image_path'];
            foreach ($languageFields as $field) foreach ($languageCodes as $lc) $columns[] = $field.'_'.$lc;
            $params = [];
            foreach ($columns as $column) $params[] = ($column === 'image_path' ? $imagePath : ($values[$column] ?? ''));
            $set = implode(',', array_map(fn($c) => "`$c`=?", $columns));
            $stmt = $conn->prepare("UPDATE blog_details_right_side_settings SET $set WHERE id=1");
            $types = str_repeat('s', count($params));
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) { $stmt->close(); header("Location: blog-details-right-side.php?saved=1"); exit(); }
            $error = "Could not update settings: " . $stmt->error; $stmt->close();
        }
    }
    $currentResult = $conn->query("SELECT * FROM blog_details_right_side_settings WHERE id=1 LIMIT 1");
    $settings = $currentResult ? ($currentResult->fetch_assoc() ?: $settings) : $settings;
}
if (isset($_GET['saved'])) {
    $notice = match($_GET['saved']) {
        '1' => 'Settings updated successfully.',
        'status' => 'Status updated successfully.',
        'image_deleted' => 'Sidebar image removed.',
        'deleted' => 'Settings deactivated and image removed.',
        default => ''
    };
}
function bdrs_field($settings, $field, $lc, $defaults) {
    $v = trim((string)($settings[$field.'_'.$lc] ?? ''));
    if ($v === '') $v = $defaults[$field] ?? '';
    return bdrs_e($v);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Blog Details Right Side &middot; Admin Panel</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

<style>
:root {
  --bd-bg: #f4f6fb;
  --bd-surface: #fff;
  --bd-border: #e6e9f2;
  --bd-border-strong: #d4d9e6;
  --bd-text: #0f172a;
  --bd-muted: #64748b;
  --bd-primary: #4f46e5;
  --bd-primary-600: #4338ca;
  --bd-primary-soft: #eef0ff;
  --bd-success: #16a34a;
  --bd-danger: #e11d48;
  --bd-radius: 16px;
  --bd-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 8px 24px -12px rgba(15, 23, 42, .10);
}

.main-panel .content-wrapper.bd-wrapper {
  background: var(--bd-bg);
  font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  color: var(--bd-text);
  padding: 28px 32px 0;
}

.bd-page {
  max-width: 1280px;
  margin: 0 auto;
}

.bd-page * {
  box-sizing: border-box;
}

/* Header */
.bd-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  gap: 20px;
  flex-wrap: wrap;
  margin-bottom: 24px;
}

.bd-crumbs {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--bd-muted);
  margin-bottom: 10px;
  flex-wrap: wrap;
}

.bd-crumbs a {
  color: var(--bd-muted);
  text-decoration: none;
}

.bd-crumbs a:hover {
  color: var(--bd-primary);
}

.bd-crumbs .fa-chevron-right {
  font-size: 9px;
  opacity: .6;
}

.bd-crumbs strong {
  color: var(--bd-text);
  font-weight: 600;
}

.bd-h1 {
  font-size: 28px;
  font-weight: 700;
  letter-spacing: -.02em;
  margin: 0 0 4px;
  color: var(--bd-text);
}

.bd-sub {
  margin: 0;
  color: var(--bd-muted);
  font-size: 14px;
}

.bd-status {
  display: flex;
  align-items: center;
  gap: 12px;
  background: var(--bd-surface);
  border: 1px solid var(--bd-border);
  padding: 8px 8px 8px 14px;
  border-radius: 999px;
  box-shadow: var(--bd-shadow);
}

.bd-pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  font-weight: 600;
}

.bd-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentColor;
  position: relative;
}

.bd-pill.is-active {
  color: var(--bd-success);
}

.bd-pill.is-active .bd-dot::after {
  content: "";
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  background: currentColor;
  opacity: .25;
  animation: bdPulse 1.8s infinite;
}

.bd-pill.is-inactive {
  color: var(--bd-danger);
}

@keyframes bdPulse {
  0% {
    transform: scale(.6);
    opacity: .4;
  }

  100% {
    transform: scale(1.6);
    opacity: 0;
  }
}

.bd-switch-form {
  margin: 0;
}

.bd-switch {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  border: 0;
  background: #f1f3f9;
  color: var(--bd-text);
  padding: 6px 14px 6px 8px;
  border-radius: 999px;
  cursor: pointer;
  font-size: 13px;
  font-weight: 600;
  transition: background .2s;
}

.bd-switch:hover {
  background: #e7eaf4;
}

.bd-switch-track {
  width: 34px;
  height: 20px;
  border-radius: 999px;
  background: #cbd2e1;
  position: relative;
  transition: background .2s;
}

.bd-switch-thumb {
  position: absolute;
  top: 2px;
  left: 2px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
  transition: transform .2s;
}

.bd-switch.on .bd-switch-track {
  background: var(--bd-success);
}

.bd-switch.on .bd-switch-thumb {
  transform: translateX(14px);
}

/* Layout */
.bd-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 380px;
  gap: 24px;
  align-items: start;
}

.bd-aside {
  display: flex;
  flex-direction: column;
  gap: 24px;
}

@media (max-width: 1199px) {
  .bd-layout {
    grid-template-columns: 1fr;
  }
}

/* Cards */
.bd-card {
  background: var(--bd-surface);
  border: 1px solid var(--bd-border);
  border-radius: var(--bd-radius);
  padding: 24px;
  box-shadow: var(--bd-shadow);
}

.bd-card-head {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 20px;
}

.bd-card-head h2 {
  font-size: 16px;
  font-weight: 700;
  margin: 0;
  color: var(--bd-text);
  letter-spacing: -.01em;
}

.bd-card-head p {
  margin: 2px 0 0;
  font-size: 12.5px;
  color: var(--bd-muted);
}

.bd-icon {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  font-size: 17px;
  flex: none;
}

.bd-icon-blue {
  background: #e0ecff;
  color: #2563eb;
}

.bd-icon-violet {
  background: #efe9ff;
  color: #7c3aed;
}

.bd-icon-green {
  background: #dcf7e6;
  color: #16a34a;
}

.bd-icon-pink {
  background: #ffe4ee;
  color: #e11d48;
}

/* Tabs */
.bd-tabs {
  display: flex;
  gap: 4px;
  padding: 4px;
  background: #f1f3f9;
  border-radius: 12px;
  margin-bottom: 24px;
  overflow-x: auto;
  scrollbar-width: none;
}

.bd-tabs::-webkit-scrollbar {
  display: none;
}

.bd-tab {
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  border: 0;
  background: transparent;
  padding: 9px 16px;
  border-radius: 9px;
  font-size: 13.5px;
  font-weight: 600;
  color: var(--bd-muted);
  cursor: pointer;
  white-space: nowrap;
  transition: all .15s;
}

.bd-tab:hover {
  color: var(--bd-text);
}

.bd-tab-code {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: .05em;
  padding: 2px 6px;
  border-radius: 6px;
  background: rgba(15, 23, 42, .07);
}

.bd-tab.active {
  background: #fff;
  color: var(--bd-primary);
  box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
}

.bd-tab.active .bd-tab-code {
  background: var(--bd-primary-soft);
  color: var(--bd-primary);
}

.bdr-panel {
  display: none;
  animation: bdFade .25s ease;
}

.bdr-panel.active {
  display: block;
}

@keyframes bdFade {
  from {
    opacity: 0;
    transform: translateY(4px);
  }

  to {
    opacity: 1;
    transform: none;
  }
}

/* Field groups */
.bd-group + .bd-group {
  margin-top: 26px;
  padding-top: 24px;
  border-top: 1px dashed var(--bd-border);
}

.bd-group-title {
  font-size: 11.5px;
  text-transform: uppercase;
  letter-spacing: .08em;
  color: var(--bd-muted);
  font-weight: 700;
  margin: 0 0 14px;
}

.bd-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px 18px;
}

.bd-stack {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

@media (max-width: 767px) {
  .bd-grid {
    grid-template-columns: 1fr;
  }

  .main-panel .content-wrapper.bd-wrapper {
    padding: 20px 14px 0;
  }

  .bd-card {
    padding: 18px;
  }
}

/* Inputs */
.bd-field label {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: #334155;
  margin-bottom: 6px;
}

.bd-field input[type=text] {
  width: 100%;
  height: 42px;
  padding: 0 14px;
  border: 1px solid var(--bd-border-strong);
  border-radius: 10px;
  background: #fff;
  font-size: 14px;
  color: var(--bd-text);
  transition: border-color .15s, box-shadow .15s;
  outline: 0;
}

.bd-field input[type=text]:hover {
  border-color: #b9c1d4;
}

.bd-field input[type=text]:focus {
  border-color: var(--bd-primary);
  box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
}

.bd-input-icon {
  position: relative;
}

.bd-input-icon > i {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: #94a3b8;
  font-size: 14px;
  width: 16px;
  text-align: center;
  pointer-events: none;
  transition: color .15s;
}

.bd-input-icon input {
  padding-left: 40px !important;
}

.bd-input-icon:focus-within > i {
  color: var(--bd-primary);
}

.bd-social-facebook:focus-within > i {
  color: #1877f2;
}

.bd-social-instagram:focus-within > i {
  color: #e4405f;
}

.bd-social-linkedin:focus-within > i {
  color: #0a66c2;
}

.bd-social-pinterest:focus-within > i {
  color: #e60023;
}

.bd-social-youtube:focus-within > i {
  color: #ff0000;
}

/* Dropzone */
.bd-drop {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  position: relative;
  overflow: hidden;
  min-height: 190px;
  border: 2px dashed var(--bd-border-strong);
  border-radius: 14px;
  background: #fafbff;
  cursor: pointer;
  margin: 0;
  transition: all .2s;
  text-align: center;
}

.bd-drop:hover,
.bd-drop.drag {
  border-color: var(--bd-primary);
  background: var(--bd-primary-soft);
}

.bd-drop-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  color: var(--bd-muted);
  padding: 24px;
}

.bd-drop-empty i {
  font-size: 30px;
  color: var(--bd-primary);
  margin-bottom: 8px;
}

.bd-drop-empty strong {
  color: var(--bd-text);
  font-size: 14px;
}

.bd-drop-empty small {
  font-size: 12px;
}

.bd-drop.has-image {
  border-style: solid;
  border-color: var(--bd-border);
  background: #0f172a;
  min-height: 0;
}

.bd-preview {
  display: block;
  width: 100%;
  max-height: 260px;
  object-fit: cover;
}

.bd-drop-change {
  position: absolute;
  right: 10px;
  bottom: 10px;
  background: rgba(15, 23, 42, .78);
  color: #fff;
  font-size: 12px;
  font-weight: 600;
  padding: 7px 12px;
  border-radius: 8px;
  backdrop-filter: blur(4px);
  opacity: 0;
  transform: translateY(4px);
  transition: all .2s;
}

.bd-drop.has-image:hover .bd-drop-change {
  opacity: 1;
  transform: none;
}

.bd-filename {
  margin: 10px 2px 0;
  font-size: 12px;
  color: var(--bd-muted);
  word-break: break-all;
}

.bd-filename i {
  color: var(--bd-success);
  margin-right: 6px;
}

/* Buttons */
.bd-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 42px;
  padding: 0 20px;
  border: 1px solid transparent;
  border-radius: 10px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  transition: all .15s;
  font-family: inherit;
}

.bd-btn-block {
  width: 100%;
  margin-top: 14px;
}

.bd-btn-primary {
  background: var(--bd-primary);
  color: #fff;
  box-shadow: 0 6px 16px -6px rgba(79, 70, 229, .6);
}

.bd-btn-primary:hover {
  background: var(--bd-primary-600);
  color: #fff;
  transform: translateY(-1px);
}

.bd-btn-ghost {
  background: #fff;
  color: #334155;
  border-color: var(--bd-border-strong);
}

.bd-btn-ghost:hover {
  background: #f1f3f9;
  color: #0f172a;
}

.bd-btn-danger-soft {
  background: #fff1f2;
  color: var(--bd-danger);
  border-color: #fecdd3;
}

.bd-btn-danger-soft:hover {
  background: var(--bd-danger);
  color: #fff;
  border-color: var(--bd-danger);
}

/* Sticky action bar */
.bd-actionbar {
  position: sticky;
  bottom: 0;
  z-index: 20;
  margin: 28px -32px 0;
  padding: 14px 32px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  background: rgba(255, 255, 255, .85);
  backdrop-filter: saturate(180%) blur(12px);
  border-top: 1px solid var(--bd-border);
}

.bd-actions {
  display: flex;
  gap: 10px;
  margin-left: auto;
}

.bd-dirty {
  font-size: 13px;
  font-weight: 600;
  color: #b45309;
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.bd-dirty i {
  font-size: 8px;
  color: #f59e0b;
}

@media (max-width: 767px) {
  .bd-actionbar {
    margin: 24px -14px 0;
    padding: 12px 14px;
  }
}

/* Toasts */
.bd-toasts {
  position: fixed;
  top: 84px;
  right: 24px;
  z-index: 1100;
  display: flex;
  flex-direction: column;
  gap: 10px;
  max-width: calc(100vw - 32px);
}

.bd-toast {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 280px;
  max-width: 420px;
  padding: 14px 16px;
  border-radius: 12px;
  background: #fff;
  border: 1px solid var(--bd-border);
  box-shadow: 0 12px 32px -8px rgba(15, 23, 42, .25);
  font-size: 14px;
  font-weight: 500;
  animation: bdSlide .35s cubic-bezier(.2, .8, .2, 1);
}

.bd-toast > i:first-child {
  font-size: 18px;
}

.bd-toast-success {
  border-left: 4px solid var(--bd-success);
}

.bd-toast-success > i:first-child {
  color: var(--bd-success);
}

.bd-toast-error {
  border-left: 4px solid var(--bd-danger);
}

.bd-toast-error > i:first-child {
  color: var(--bd-danger);
}

.bd-toast span {
  flex: 1;
}

.bd-toast-close {
  border: 0;
  background: transparent;
  font-size: 20px;
  line-height: 1;
  color: var(--bd-muted);
  cursor: pointer;
  padding: 0 2px;
}

.bd-toast.leaving {
  opacity: 0;
  transform: translateX(20px);
  transition: all .3s;
}

@keyframes bdSlide {
  from {
    opacity: 0;
    transform: translateX(30px);
  }

  to {
    opacity: 1;
    transform: none;
  }
}

.main-panel,
.main-panel .content-wrapper.bd-wrapper {
  background: #ffffff;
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
        <div class="content-wrapper bd-wrapper">
          <?php
          $fieldGroups = [
              'Menu Labels' => [
                  'program_information' => 'Program Information',
                  'admission'           => 'Admission',
                  'tuition_fee'         => 'Tuition Fee',
                  'scholarship'         => 'Scholarship',
                  'research'            => 'Research',
                  'all_events'          => 'All Events',
                  'blog_news'           => 'Blog News',
              ],
              'Branding' => [
                  'nexora_university'   => 'Nexora Name',
                  'campus_name'         => 'Campus Name',
              ],
              'Section Headings' => [
                  'contact'             => 'Contact Heading',
                  'social_info'         => 'Social Info',
                  'latest_blog_news'    => 'Latest Blog News',
                  'research_insights'   => 'Research Insights',
                  'updated_weekly'      => 'Updated Weekly',
                  'latest_articles'     => 'Latest Articles',
                  'read_blog'           => 'Read Blog',
              ],
          ];

          $languages = [
              'en' => 'English',
              'bn' => 'বাংলা',
              'fr' => 'French',
              'es' => 'Spanish',
              'ru' => 'Russian'
          ];

          $isActive = ($settings['status'] ?? 'Inactive') === 'Active';
          $hasImage = !empty($settings['image_path']);
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if($notice): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= bdrs_e($notice) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if($error): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= bdrs_e($error) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
              </div>

              <!-- Page header -->
              <header class="bd-header">
                  <div>
                      <nav class="bd-crumbs" aria-label="Breadcrumb">
                          <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                          <i class="fa-solid fa-chevron-right"></i>
                          <span>Footer &amp; Right Side</span>
                          <i class="fa-solid fa-chevron-right"></i>
                          <strong>Blog Details</strong>
                      </nav>
                      <h1 class="bd-h1">Blog Details Right Side</h1>
                      <p class="bd-sub">Manage the sidebar content shown on blog detail pages.</p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                          <span class="bd-dot"></span>
                          <?= bdrs_e($settings['status'] ?? 'Inactive') ?>
                      </span>

                      <form method="post" class="bd-switch-form">
                          <input type="hidden" name="action" value="status">
                          <input type="hidden" name="status" value="<?= $isActive ? 'Inactive' : 'Active' ?>">
                          <button type="submit" class="bd-switch <?= $isActive ? 'on' : '' ?>"
                                  role="switch" aria-checked="<?= $isActive ? 'true' : 'false' ?>"
                                  title="<?= $isActive ? 'Click to deactivate' : 'Click to activate' ?>">
                              <span class="bd-switch-track"><span class="bd-switch-thumb"></span></span>
                              <span class="bd-switch-label"><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                          </button>
                      </form>
                  </div>
              </header>

              <form method="POST" enctype="multipart/form-data" id="bdrForm">
                  <input type="hidden" name="action" value="save">

                  <div class="bd-layout">

                      <!-- ============ LEFT: Translations ============ -->
                      <section class="bd-card bd-main">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                              <div>
                                  <h2>Sidebar Translation</h2>
                                  <p>Edit every label for each supported language.</p>
                              </div>
                          </div>

                          <div class="bd-tabs" role="tablist" aria-label="Languages">
                              <?php foreach($languages as $lc=>$name): ?>
                                  <button type="button" role="tab"
                                      class="bd-tab <?= $lc==='en'?'active':'' ?>"
                                      aria-selected="<?= $lc==='en'?'true':'false' ?>"
                                      aria-controls="bdr-<?= $lc ?>"
                                      onclick="bdrTab('<?= $lc ?>',this)">
                                      <span class="bd-tab-code"><?= strtoupper($lc) ?></span>
                                      <?= $name ?>
                                  </button>
                              <?php endforeach; ?>
                          </div>

                          <?php foreach($languages as $lc=>$name): ?>
                              <div class="bdr-panel <?= $lc==='en'?'active':'' ?>" id="bdr-<?= $lc ?>" role="tabpanel">
                                  <?php foreach($fieldGroups as $groupName => $fields): ?>
                                      <div class="bd-group">
                                          <h3 class="bd-group-title"><?= $groupName ?></h3>
                                          <div class="bd-grid">
                                              <?php foreach($fields as $field=>$label): ?>
                                                  <div class="bd-field">
                                                      <label for="<?= $field ?>_<?= $lc ?>"><?= $label ?></label>
                                                      <input type="text"
                                                          id="<?= $field ?>_<?= $lc ?>"
                                                          name="<?= $field ?>_<?= $lc ?>"
                                                          value="<?= bdrs_field($settings,$field,$lc,$defaults) ?>">
                                                  </div>
                                              <?php endforeach; ?>
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          <?php endforeach; ?>
                      </section>

                      <!-- ============ RIGHT: Aside ============ -->
                      <aside class="bd-aside">

                          <!-- Image -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-image"></i></span>
                                  <div>
                                      <h2>Banner Image</h2>
                                      <p>JPG, PNG or WEBP &middot; max 5 MB</p>
                                  </div>
                              </div>

                              <label class="bd-drop <?= $hasImage ? 'has-image' : '' ?>" id="bdrDrop" for="bdrImage">
                                  <input type="file" name="sidebar_image" id="bdrImage"
                                      accept="image/jpeg,image/png,image/webp" hidden>

                                  <img id="bdrPreview" class="bd-preview"
                                      alt="Sidebar banner preview"
                                      src="<?= $hasImage ? '../'.bdrs_e($settings['image_path']) : '' ?>"
                                      style="<?= $hasImage ? '' : 'display:none' ?>">

                                  <span class="bd-drop-empty" id="bdrDropEmpty" style="<?= $hasImage ? 'display:none' : '' ?>">
                                      <i class="fa-solid fa-cloud-arrow-up"></i>
                                      <strong>Click to upload</strong>
                                      <small>or drag &amp; drop here</small>
                                  </span>

                                  <span class="bd-drop-change" id="bdrDropChange" style="<?= $hasImage ? '' : 'display:none' ?>">
                                      <i class="fa-solid fa-arrow-up-from-bracket"></i> Change image
                                  </span>
                              </label>

                              <p class="bd-filename" id="bdrFileName" hidden></p>

                              <?php if($hasImage): ?>
                                  <button type="submit" form="bdrDeleteImage" class="bd-btn bd-btn-danger-soft bd-btn-block"
                                      onclick="return confirm('Remove image?')">
                                      <i class="fa-solid fa-trash"></i> Remove Image
                                  </button>
                              <?php endif; ?>
                          </section>

                          <!-- Contact -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-address-card"></i></span>
                                  <div>
                                      <h2>Contact Information</h2>
                                      <p>Details shown in the sidebar.</p>
                                  </div>
                              </div>

                              <div class="bd-stack">
                                  <?php foreach([
                                      'contact_email' => ['Contact Email', 'fa-envelope'],
                                      'contact_phone' => ['Contact Phone', 'fa-phone'],
                                      'email_url'     => ['Email URL', 'fa-link'],
                                      'phone_url'     => ['Phone URL', 'fa-link'],
                                      'button_url'    => ['Read Blog URL', 'fa-arrow-up-right-from-square'],
                                  ] as $key=>[$label,$icon]): ?>
                                      <div class="bd-field">
                                          <label for="<?= $key ?>"><?= $label ?></label>
                                          <div class="bd-input-icon">
                                              <i class="fa-solid <?= $icon ?>"></i>
                                              <input type="text" id="<?= $key ?>" name="<?= $key ?>"
                                                  value="<?= bdrs_e($settings[$key] ?? '') ?>">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>

                          <!-- Social -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-share-nodes"></i></span>
                                  <div>
                                      <h2>Social Media</h2>
                                      <p>Profile links for the sidebar.</p>
                                  </div>
                              </div>

                              <div class="bd-stack">
                                  <?php foreach(['facebook','instagram','linkedin','pinterest','youtube'] as $social): ?>
                                      <div class="bd-field">
                                          <label for="<?= $social ?>_url"><?= ucfirst($social) ?></label>
                                          <div class="bd-input-icon bd-social-<?= $social ?>">
                                              <i class="fa-brands fa-<?= $social ?>"></i>
                                              <input type="text" id="<?= $social ?>_url" name="<?= $social ?>_url"
                                                  placeholder="https://"
                                                  value="<?= bdrs_e($settings[$social.'_url'] ?? '') ?>">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>

                      </aside>
                  </div>

                  <!-- Sticky action bar -->
                  <div class="bd-actionbar">
                      <span class="bd-dirty" id="bdrDirty" hidden>
                          <i class="fa-solid fa-circle"></i> Unsaved changes
                      </span>
                      <div class="bd-actions">
                          <a href="blog-details-right-side.php" class="bd-btn bd-btn-ghost">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i> Update Settings
                          </button>
                      </div>
                  </div>
              </form>

              <form method="POST" id="bdrDeleteImage" style="display:none">
                  <input type="hidden" name="action" value="delete_image">
              </form>
          </div>

        </div>
      </div>
    </div><!-- /page-body-wrapper -->
  </div><!-- /container-scroller -->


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
function bdrTab(lang, btn) {
    document.querySelectorAll('.bdr-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.bd-tab').forEach(b => { b.classList.remove('active'); b.setAttribute('aria-selected','false'); });
    document.getElementById('bdr-' + lang).classList.add('active');
    btn.classList.add('active');
    btn.setAttribute('aria-selected','true');
}

(function () {
    const input   = document.getElementById('bdrImage');
    const preview = document.getElementById('bdrPreview');
    const drop    = document.getElementById('bdrDrop');
    const empty   = document.getElementById('bdrDropEmpty');
    const change  = document.getElementById('bdrDropChange');
    const nameEl  = document.getElementById('bdrFileName');
    const dirty   = document.getElementById('bdrDirty');
    const form    = document.getElementById('bdrForm');

    const markDirty = () => { if (dirty) dirty.hidden = false; };

    function showFile(file) {
        if (!file) return;
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 5242880) {
            alert('Select JPG, PNG or WEBP image (maximum 5MB).');
            input.value = '';
            return;
        }
        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';
        empty.style.display = 'none';
        change.style.display = '';
        drop.classList.add('has-image');
        nameEl.hidden = false;
        nameEl.innerHTML = '<i class="fa-solid fa-paperclip"></i>' + file.name.replace(/[<>&]/g, '') +
                           ' (' + (file.size / 1024).toFixed(0) + ' KB) &mdash; click Update Settings to save';
        markDirty();
    }

    input.addEventListener('change', () => showFile(input.files[0]));

    ['dragenter','dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('drag'); }));
    ['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('drag'); }));
    drop.addEventListener('drop', e => {
        const f = e.dataTransfer.files[0];
        if (!f) return;
        try {
            const dt = new DataTransfer();
            dt.items.add(f);
            input.files = dt.files;
        } catch (err) { /* older browsers: fall back to click-to-upload */ }
        showFile(f);
    });

    // Unsaved-changes indicator
    form.addEventListener('input', markDirty);

    // Toasts: close button + auto dismiss
    document.querySelectorAll('.bd-toast').forEach(t => {
        const close = () => { t.classList.add('leaving'); setTimeout(() => t.remove(), 300); };
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });
})();
</script>

  </body>

</html>