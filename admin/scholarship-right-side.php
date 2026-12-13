<?php

include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

$table = 'scholarship_right_side_settings';

$uploadDir = __DIR__ . '/../uploads/scholarship-right-side/';
$uploadWeb = 'uploads/scholarship-right-side/';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

function srs_h($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$langs = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'Français',
    'es' => 'Español',
    'ru' => 'Русский'
];

$fields = [
    'program_heading' => 'Program Information',
    'admission_label' => 'Admission',
    'tuition_label' => 'Tuition Fee',
    'scholarship_label' => 'Scholarship',
    'research_label' => 'Research',
    'event_label' => 'Event',
    'contact_heading' => 'Financial Aid & Scholarships',
    'university_name' => 'University Name',
    'contact_label' => 'Contact',
    'social_heading' => 'Social Info',
    'event_accepting' => 'Application Notice',
    'event_title' => 'Event Title',
    'event_time' => 'Event Time',
    'event_place' => 'Event Place',
    'event_date' => 'Event Date',
    'event_button' => 'Button Text'
];

$shared = [
    'contact_email',
    'contact_phone',
    'email_url',
    'phone_url',
    'facebook_url',
    'instagram_url',
    'linkedin_url',
    'pinterest_url',
    'youtube_url',
    'event_url'
];

$defaults = [
    'status' => 'Active',
    'contact_email' => 'nexora@info.com',
    'contact_phone' => '664-254-251',
    'email_url' => 'mailto:nexora@info.com',
    'phone_url' => 'tel:664254251',
    'event_url' => 'intake.php',
    'event_image' => ''
];

$english = [
    'program_heading' => 'Program Information',
    'admission_label' => 'Admission',
    'tuition_label' => 'Tuition Fee',
    'scholarship_label' => 'Scholarship',
    'research_label' => 'Research',
    'event_label' => 'Event',
    'contact_heading' => 'Financial Aid & Scholarships',
    'university_name' => 'Nexora University',
    'contact_label' => 'Contact:',
    'social_heading' => 'Social Info:',
    'event_accepting' => 'Now Accepting Applications',
    'event_title' => 'September & January Intake',
    'event_time' => '10:30 am',
    'event_place' => 'Yarra Park, UK',
    'event_date' => 'November 28, 2026',
    'event_button' => 'View Details'
];

foreach ($fields as $k => $v) {
    $defaults[$k . '_en'] = $english[$k];
}

$defaults += [
    'facebook_url' => '',
    'instagram_url' => '',
    'linkedin_url' => '',
    'pinterest_url' => '',
    'youtube_url' => ''
];

$q = $conn->query("SELECT * FROM `$table` WHERE id=1 LIMIT 1");

$data = ($q && $q->num_rows) ? $q->fetch_assoc() : $defaults;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? 'save';

    if ($action === 'toggle') {

        $st = (($data['status'] ?? 'Active') === 'Active') ? 'Inactive' : 'Active';

        $p = $conn->prepare("
            INSERT INTO `$table`(id, status)
            VALUES(1, ?)
            ON DUPLICATE KEY UPDATE status=VALUES(status)
        ");

        $p->bind_param('s', $st);
        $p->execute();

        header('Location: scholarship-right-side.php?saved=status');
        exit;
    }

    if ($action === 'delete') {

        $old = $data['event_image'] ?? '';

        $conn->query("DELETE FROM `$table` WHERE id=1");

        if (
            $old &&
            strpos($old, $uploadWeb) === 0 &&
            is_file(__DIR__ . '/../' . $old)
        ) {
            @unlink(__DIR__ . '/../' . $old);
        }

        header('Location: scholarship-right-side.php?saved=deleted');
        exit;
    }

    $v = [];

    foreach ($shared as $k) {
        $v[$k] = trim($_POST[$k] ?? '');
    }

    foreach ($langs as $lc => $name) {
        foreach ($fields as $k => $label) {
            $v[$k . '_' . $lc] = trim($_POST[$k . '_' . $lc] ?? '');
        }
    }

    $v['event_image'] = $data['event_image'] ?? '';

    if (
        isset($_FILES['event_image']) &&
        $_FILES['event_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $f = $_FILES['event_image'];

        if ($f['error'] !== UPLOAD_ERR_OK) {

            $errors[] = 'Image upload failed.';

        } elseif ($f['size'] > 5242880) {

            $errors[] = 'Image must be 5 MB or smaller.';

        } else {

            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = $fi->file($f['tmp_name']);

            $ok = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($ok[$mime])) {

                $errors[] = 'Only JPG, PNG and WEBP are allowed.';

            } else {

                $name = 'scholarship-sidebar-' .
                    date('YmdHis') . '-' .
                    bin2hex(random_bytes(4)) . '.' .
                    $ok[$mime];

                if (move_uploaded_file($f['tmp_name'], $uploadDir . $name)) {

                    $v['event_image'] = $uploadWeb . $name;

                    $old = $data['event_image'] ?? '';

                    if (
                        $old &&
                        strpos($old, $uploadWeb) === 0 &&
                        is_file(__DIR__ . '/../' . $old)
                    ) {
                        @unlink(__DIR__ . '/../' . $old);
                    }

                } else {

                    $errors[] = 'Upload folder is not writable.';

                }
            }
        }
    }

    if (!$errors) {

        $cols = array_keys($v);

        $quoted = array_map(fn($x) => "`$x`", $cols);

        $updates = [];

        foreach ($cols as $c) {
            if ($c !== 'status') {
                $updates[] = "`$c`=VALUES(`$c`)";
            }
        }

        $sql = "
            INSERT INTO `$table` (`id`, " . implode(',', $quoted) . ")
            VALUES (1, " . implode(',', array_fill(0, count($cols), '?')) . ")
            ON DUPLICATE KEY UPDATE " . implode(',', $updates);

        $st = $conn->prepare($sql);

        $types = str_repeat('s', count($v));

        $args = [$types];

        foreach ($v as $key => $val) {
            $args[] = $v[$key];
        }

        $refs = [];

        foreach ($args as $i => &$a) {
            $refs[$i] = &$a;
        }

        call_user_func_array([$st, 'bind_param'], $refs);

        if ($st->execute()) {

            header('Location: scholarship-right-side.php?saved=1');
            exit;

        } else {

            $errors[] = $st->error;

        }
    }

    $data = array_merge($data, $v);
}

$notice = ($_GET['saved'] ?? '') === '1'
    ? 'Settings saved successfully.'
    : (
        (($_GET['saved'] ?? '') === 'status')
            ? 'Status updated.'
            : (
                (($_GET['saved'] ?? '') === 'deleted')
                    ? 'Settings deleted.'
                    : ''
            )
    );

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Scholarship Right Side &middot; Admin Panel</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <?php
  $favFile = __DIR__ . '/images/fav.png';
  $favUrl  = 'images/fav.png' . (is_file($favFile) ? '?v=' . filemtime($favFile) : '');
  ?>
  <link rel="icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="shortcut icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="apple-touch-icon" href="<?= $favUrl ?>">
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

/* page-specific additions */
.bd-icon-red {
  background: #ffe4e6;
  color: #e11d48;
}

.bd-hint {
  margin: 12px 2px 0;
  font-size: 12px;
  color: var(--bd-muted);
  line-height: 1.5;
}

.bd-mt {
  margin-top: 18px;
}

.bd-danger-card {
  border-color: #fecdd3;
}

.bd-danger-card .bd-card-head {
  margin-bottom: 16px;
}

.bd-btn-flush {
  margin-top: 0;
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
              'Menu Labels' => ['program_heading','admission_label','tuition_label','scholarship_label','research_label','event_label'],
              'Contact & Branding' => ['contact_heading','university_name','contact_label','social_heading'],
              'Intake Banner' => ['event_accepting','event_title','event_time','event_place','event_date','event_button'],
          ];
          $isActive = ($data['status'] ?? 'Active') === 'Active';
          $hasImage = !empty($data['event_image']);
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if($notice): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= srs_h($notice) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php foreach($errors as $e): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= srs_h($e) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endforeach; ?>
              </div>

              <!-- Page header -->
              <header class="bd-header">
                  <div>
                      <nav class="bd-crumbs" aria-label="Breadcrumb">
                          <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                          <i class="fa-solid fa-chevron-right"></i>
                          <span>Footer &amp; Right Side</span>
                          <i class="fa-solid fa-chevron-right"></i>
                          <strong>Scholarship</strong>
                      </nav>
                      <h1 class="bd-h1">Scholarship Right Side</h1>
                      <p class="bd-sub">Manage sidebar navigation, contact details and the intake banner.</p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                          <span class="bd-dot"></span>
                          <?= srs_h($data['status'] ?? 'Active') ?>
                      </span>

                      <form method="post" class="bd-switch-form">
                          <input type="hidden" name="action" value="toggle">
                          <button type="submit" class="bd-switch <?= $isActive ? 'on' : '' ?>"
                                  role="switch" aria-checked="<?= $isActive ? 'true' : 'false' ?>"
                                  title="<?= $isActive ? 'Click to deactivate' : 'Click to activate' ?>">
                              <span class="bd-switch-track"><span class="bd-switch-thumb"></span></span>
                              <span class="bd-switch-label"><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                          </button>
                      </form>
                  </div>
              </header>

              <form method="post" enctype="multipart/form-data" id="bdrForm">
                  <input type="hidden" name="action" value="save">

                  <div class="bd-layout">

                      <!-- ============ LEFT: Translations ============ -->
                      <section class="bd-card bd-main">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                              <div>
                                  <h2>Content Translation</h2>
                                  <p>Five languages. Empty translations fall back to English on the website.</p>
                              </div>
                          </div>

                          <div class="bd-tabs" role="tablist" aria-label="Languages">
                              <?php foreach($langs as $lc=>$nm): ?>
                                  <button type="button" role="tab"
                                      class="bd-tab srs-tab <?= $lc==='en'?'active':'' ?>"
                                      data-lc="<?= $lc ?>"
                                      aria-selected="<?= $lc==='en'?'true':'false' ?>"
                                      aria-controls="pane-<?= $lc ?>">
                                      <span class="bd-tab-code"><?= strtoupper($lc) ?></span>
                                      <?= $nm ?>
                                  </button>
                              <?php endforeach; ?>
                          </div>

                          <?php foreach($langs as $lc=>$nm): ?>
                              <section class="bdr-panel srs-pane <?= $lc==='en'?'active':'' ?>" id="pane-<?= $lc ?>" role="tabpanel">
                                  <?php foreach($fieldGroups as $groupName => $keys): ?>
                                      <div class="bd-group">
                                          <h3 class="bd-group-title"><?= $groupName ?></h3>
                                          <div class="bd-grid">
                                              <?php foreach($keys as $key): ?>
                                                  <div class="bd-field">
                                                      <label for="<?= $key.'_'.$lc ?>"><?= srs_h($fields[$key]) ?></label>
                                                      <input type="text"
                                                          id="<?= $key.'_'.$lc ?>"
                                                          name="<?= $key.'_'.$lc ?>"
                                                          <?php if($lc!=='en'): ?>placeholder="<?= srs_h($data[$key.'_en'] ?? '') ?>"<?php endif; ?>
                                                          value="<?= srs_h($data[$key.'_'.$lc] ?? '') ?>">
                                                  </div>
                                              <?php endforeach; ?>
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </section>
                          <?php endforeach; ?>
                      </section>

                      <!-- ============ RIGHT: Aside ============ -->
                      <aside class="bd-aside">

                          <!-- Image -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-image"></i></span>
                                  <div>
                                      <h2>Intake / Event Image</h2>
                                      <p>JPG, PNG or WEBP &middot; max 5 MB</p>
                                  </div>
                              </div>

                              <label class="bd-drop <?= $hasImage ? 'has-image' : '' ?>" id="bdrDrop" for="srs-image">
                                  <input type="file" name="event_image" id="srs-image"
                                      accept="image/jpeg,image/png,image/webp" hidden>

                                  <img id="srs-preview" class="bd-preview" alt="Image preview"
                                      src="<?= $hasImage ? '../'.srs_h($data['event_image']) : '' ?>"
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
                              <p class="bd-hint">Choose a file to preview it before saving. If no new image is selected, the existing image stays unchanged.</p>

                              <div class="bd-field bd-mt">
                                  <label for="event_url">Event button URL</label>
                                  <div class="bd-input-icon">
                                      <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                      <input type="text" id="event_url" name="event_url"
                                          value="<?= srs_h($data['event_url'] ?? '') ?>">
                                  </div>
                              </div>
                          </section>

                          <!-- Contact -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-address-book"></i></span>
                                  <div>
                                      <h2>Contact Details</h2>
                                      <p>Shown in the sidebar contact block.</p>
                                  </div>
                              </div>

                              <div class="bd-stack">
                                  <?php foreach([
                                      'contact_email' => ['Email address', 'fa-envelope'],
                                      'contact_phone' => ['Phone display', 'fa-phone'],
                                      'email_url'     => ['Email href', 'fa-link'],
                                      'phone_url'     => ['Phone href', 'fa-link'],
                                  ] as $key=>[$label,$icon]): ?>
                                      <div class="bd-field">
                                          <label for="<?= $key ?>"><?= $label ?></label>
                                          <div class="bd-input-icon">
                                              <i class="fa-solid <?= $icon ?>"></i>
                                              <input type="text" id="<?= $key ?>" name="<?= $key ?>"
                                                  value="<?= srs_h($data[$key] ?? '') ?>">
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
                                      <h2>Social Links</h2>
                                      <p>Profile links for the sidebar.</p>
                                  </div>
                              </div>

                              <div class="bd-stack">
                                  <?php foreach(['facebook'=>'Facebook','instagram'=>'Instagram','linkedin'=>'LinkedIn','pinterest'=>'Pinterest','youtube'=>'YouTube'] as $social=>$sl): ?>
                                      <div class="bd-field">
                                          <label for="<?= $social ?>_url"><?= $sl ?> URL</label>
                                          <div class="bd-input-icon bd-social-<?= $social ?>">
                                              <i class="fa-brands fa-<?= $social ?>"></i>
                                              <input type="text" id="<?= $social ?>_url" name="<?= $social ?>_url"
                                                  placeholder="https://"
                                                  value="<?= srs_h($data[$social.'_url'] ?? '') ?>">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>

                          <!-- Danger zone -->
                          <section class="bd-card bd-danger-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-red"><i class="fa-solid fa-triangle-exclamation"></i></span>
                                  <div>
                                      <h2>Danger Zone</h2>
                                      <p>Deletes all saved sidebar settings and the image.</p>
                                  </div>
                              </div>
                              <button type="submit" form="srsDeleteForm" class="bd-btn bd-btn-danger-soft bd-btn-block bd-btn-flush"
                                  onclick="return confirm('Delete all saved sidebar settings and its image?')">
                                  <i class="fa-solid fa-trash"></i> Delete Settings
                              </button>
                          </section>

                      </aside>
                  </div>

                  <!-- Sticky action bar -->
                  <div class="bd-actionbar">
                      <span class="bd-dirty" id="bdrDirty" hidden>
                          <i class="fa-solid fa-circle"></i> Unsaved changes
                      </span>
                      <div class="bd-actions">
                          <a href="scholarship-right-side.php" class="bd-btn bd-btn-ghost">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i> Update Settings
                          </button>
                      </div>
                  </div>
              </form>

              <form method="post" id="srsDeleteForm" style="display:none">
                  <input type="hidden" name="action" value="delete">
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
document.addEventListener('DOMContentLoaded', function () {
    // Language tabs
    document.querySelectorAll('.srs-tab').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('.srs-tab').forEach(function (x) { x.classList.remove('active'); x.setAttribute('aria-selected', 'false'); });
            document.querySelectorAll('.srs-pane').forEach(function (x) { x.classList.remove('active'); });
            this.classList.add('active');
            this.setAttribute('aria-selected', 'true');
            document.getElementById('pane-' + this.dataset.lc).classList.add('active');
        });
    });

    var input   = document.getElementById('srs-image');
    var preview = document.getElementById('srs-preview');
    var drop    = document.getElementById('bdrDrop');
    var empty   = document.getElementById('bdrDropEmpty');
    var change  = document.getElementById('bdrDropChange');
    var nameEl  = document.getElementById('bdrFileName');
    var dirty   = document.getElementById('bdrDirty');
    var form    = document.getElementById('bdrForm');

    function markDirty() { if (dirty) dirty.hidden = false; }

    function showFile(file) {
        if (!file) return;
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1 || file.size > 5242880) {
            alert('Choose JPG, PNG or WEBP up to 5 MB.');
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

    input.addEventListener('change', function () { showFile(input.files[0]); });

    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag'); });
    });
    drop.addEventListener('drop', function (e) {
        var f = e.dataTransfer.files[0];
        if (!f) return;
        try { var dt = new DataTransfer(); dt.items.add(f); input.files = dt.files; } catch (err) {}
        showFile(f);
    });

    form.addEventListener('input', markDirty);

    // Toasts
    document.querySelectorAll('.bd-toast').forEach(function (t) {
        function close() { t.classList.add('leaving'); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });
});
</script>

  </body>

</html>