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

// ================= OFFCANVAS SETTINGS PROCESSING =================
$ocLanguages = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'French',
    'es' => 'Spanish',
    'ru' => 'Russian'
];

$ocTextFields = [
    'offcanvas_description' => 'Off-canvas Description',
    'apply_now' => 'Apply Now Button',
    'phone_number_value' => 'Phone Number',
    'location_value' => 'Location',
    'follow_us' => 'Follow Us'
];

$ocSimpleFields = [
    'apply_url',
    'phone_url',
    'facebook_url',
    'instagram_url',
    'linkedin_url',
    'youtube_url'
];

$ocColumns = ['status', 'logo_path', 'banner_image'];
foreach ($ocTextFields as $base => $label) {
    foreach ($ocLanguages as $code => $languageName) {
        $ocColumns[] = $base . '_' . $code;
    }
}
$ocColumns = array_merge($ocColumns, $ocSimpleFields);

$ocMessage = '';
$ocError = '';

$ocExistingResult = mysqli_query($conn, "SELECT * FROM offcanvas_settings WHERE id=1 LIMIT 1");
$ocData = ($ocExistingResult && mysqli_num_rows($ocExistingResult) > 0)
    ? mysqli_fetch_assoc($ocExistingResult)
    : [];

$ocDefaults = [
    'status' => 'Active',
    'logo_path' => '',
    'banner_image' => '',
    'apply_url' => 'admission.php',
    'phone_url' => '',
    'facebook_url' => '',
    'instagram_url' => '',
    'linkedin_url' => '',
    'youtube_url' => ''
];
foreach ($ocTextFields as $base => $label) {
    foreach ($ocLanguages as $code => $languageName) {
        $ocDefaults[$base . '_' . $code] = '';
    }
}
foreach ($ocSimpleFields as $field) {
    if (!array_key_exists($field, $ocDefaults)) {
        $ocDefaults[$field] = '';
    }
}
$ocData = array_merge($ocDefaults, $ocData);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_offcanvas'])) {
    $ocData['status'] = (isset($_POST['status']) && $_POST['status'] === 'Active') ? 'Active' : 'Inactive';

    foreach ($ocTextFields as $base => $label) {
        foreach ($ocLanguages as $code => $languageName) {
            $column = $base . '_' . $code;
            $ocData[$column] = trim((string)($_POST[$column] ?? ''));
        }
    }

    foreach ($ocSimpleFields as $field) {
        $ocData[$field] = trim((string)($_POST[$field] ?? ''));
    }

    // Upload helper: files are stored in the project-root uploads directory.
    $uploadMap = [
        'logo_file' => ['column' => 'logo_path', 'folder' => 'logo'],
        'banner_file' => ['column' => 'banner_image', 'folder' => 'banner']
    ];

    foreach ($uploadMap as $inputName => $uploadInfo) {
        if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($_FILES[$inputName]['error'] !== UPLOAD_ERR_OK) {
            $ocError = 'Image upload failed. Please try again.';
            break;
        }

        if ($_FILES[$inputName]['size'] > 3 * 1024 * 1024) {
            $ocError = 'Each image must be 3 MB or smaller.';
            break;
        }

        $tmpPath = $_FILES[$inputName]['tmp_name'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        $allowedMime = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp'
        ];

        if (!isset($allowedMime[$mimeType])) {
            $ocError = 'Only PNG, JPG and WEBP images are allowed.';
            break;
        }

        $folder = $uploadInfo['folder'];
        $absoluteDir = __DIR__ . '/../uploads/offcanvas/' . $folder . '/';

        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
            $ocError = 'Could not create the image upload directory.';
            break;
        }

        $newFileName = 'offcanvas-' . $folder . '-' . bin2hex(random_bytes(8)) . '.' . $allowedMime[$mimeType];

        if (!move_uploaded_file($tmpPath, $absoluteDir . $newFileName)) {
            $ocError = 'Could not save the uploaded image.';
            break;
        }

        $oldPath = (string)($ocData[$uploadInfo['column']] ?? '');
        $ocData[$uploadInfo['column']] = 'uploads/offcanvas/' . $folder . '/' . $newFileName;

        // Remove previous image only when it belongs to this module's upload folder.
        if ($oldPath !== '' && strpos($oldPath, 'uploads/offcanvas/' . $folder . '/') === 0) {
            $oldAbsolute = __DIR__ . '/../' . $oldPath;
            if (is_file($oldAbsolute)) {
                @unlink($oldAbsolute);
            }
        }
    }

    if ($ocError === '') {
        $insertColumns = array_merge(['id'], $ocColumns);
        $insertValues = [1];
        foreach ($ocColumns as $column) {
            $insertValues[] = (string)($ocData[$column] ?? '');
        }

        $placeholders = implode(',', array_fill(0, count($insertColumns), '?'));
        $updates = [];
        foreach ($ocColumns as $column) {
            $updates[] = "`" . $column . "`=VALUES(`" . $column . "`)";
        }

        $sql = "INSERT INTO `offcanvas_settings` (`" . implode('`,`', $insertColumns) . "`)
                VALUES ($placeholders)
                ON DUPLICATE KEY UPDATE " . implode(',', $updates);

        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            $types = 'i' . str_repeat('s', count($ocColumns));
            $bindValues = [];
            $bindValues[] = &$types;
            foreach ($insertValues as $index => $value) {
                $bindValues[] = &$insertValues[$index];
            }
            call_user_func_array([$stmt, 'bind_param'], $bindValues);

            if (mysqli_stmt_execute($stmt)) {
                $ocMessage = 'Off-canvas settings updated successfully.';
            } else {
                $ocError = 'Database update failed: ' . mysqli_stmt_error($stmt);
            }
            mysqli_stmt_close($stmt);
        } else {
            $ocError = 'Could not prepare database query: ' . mysqli_error($conn);
        }
    }
}
// ================= END OFFCANVAS SETTINGS PROCESSING =================

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Off-Canvas Menu &middot; Admin Panel</title>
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
  --bd-bg: #ffffff;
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

/* ---- additions for footer / department pages ---- */
.bd-col {
  display: flex;
  flex-direction: column;
  gap: 24px;
  min-width: 0;
}

.bd-span-2 {
  grid-column: 1 / -1;
}

.bd-icon-amber {
  background: #fef3c7;
  color: #d97706;
}

.bd-field input[type=email],
.bd-field input[type=url],
.bd-field textarea {
  width: 100%;
  padding: 0 14px;
  border: 1px solid var(--bd-border-strong);
  border-radius: 10px;
  background: #fff;
  font-size: 14px;
  color: var(--bd-text);
  transition: border-color .15s, box-shadow .15s;
  outline: 0;
  font-family: inherit;
}

.bd-field input[type=email],
.bd-field input[type=url] {
  height: 42px;
}

.bd-field textarea {
  padding: 10px 14px;
  line-height: 1.5;
  resize: vertical;
  min-height: 64px;
}

.bd-field input[type=email]:hover,
.bd-field input[type=url]:hover,
.bd-field textarea:hover {
  border-color: #b9c1d4;
}

.bd-field input[type=email]:focus,
.bd-field input[type=url]:focus,
.bd-field textarea:focus {
  border-color: var(--bd-primary);
  box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
}

.bd-help {
  display: block;
  margin-top: 6px;
  font-size: 12px;
  color: var(--bd-muted);
  line-height: 1.45;
}

.bd-group-title i {
  margin-right: 6px;
  color: var(--bd-primary);
}

.bd-drop-dark.has-image {
  background: #0f172a;
}

.bd-drop-dark {
  min-height: 150px;
}

.bd-preview-logo {
  max-height: 130px;
  width: auto;
  max-width: 80%;
  object-fit: contain;
  padding: 22px 0;
}

.of-active {
  color: var(--bd-success);
}

.of-inactive {
  color: var(--bd-danger);
}

/* Form toggle */
.bd-toggle {
  display: flex;
  align-items: center;
  gap: 14px;
  cursor: pointer;
  margin: 0 0 4px;
  padding: 12px 14px;
  border: 1px solid var(--bd-border);
  border-radius: 12px;
  background: #fafbff;
}

.bd-toggle input {
  position: absolute;
  opacity: 0;
  width: 0;
  height: 0;
}

.bd-toggle-track {
  width: 44px;
  height: 26px;
  border-radius: 999px;
  background: #cbd2e1;
  position: relative;
  flex: none;
  transition: background .2s;
}

.bd-toggle-thumb {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
  transition: transform .2s;
}

.bd-toggle input:checked + .bd-toggle-track {
  background: var(--bd-success);
}

.bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
  transform: translateX(18px);
}

.bd-toggle input:focus-visible + .bd-toggle-track {
  outline: 3px solid rgba(22, 163, 74, .25);
  outline-offset: 2px;
}

.bd-toggle-text {
  display: flex;
  flex-direction: column;
  line-height: 1.3;
}

.bd-toggle-text strong {
  font-size: 14px;
}

.bd-toggle-text small {
  font-size: 12px;
  color: var(--bd-muted);
}

.bd-event-fields {
  margin-top: 18px;
  transition: opacity .2s;
}

.bd-event-fields.is-off {
  opacity: .45;
}

/* Department chips */
.bd-toolbar {
  display: flex;
  align-items: center;
  gap: 20px;
  flex-wrap: wrap;
  padding: 16px 20px;
  margin-bottom: 24px;
}

.bd-toolbar-label {
  display: flex;
  align-items: center;
  gap: 12px;
}

.bd-toolbar-label strong {
  display: block;
  font-size: 14px;
}

.bd-toolbar-label small {
  display: block;
  font-size: 12px;
  color: var(--bd-muted);
}

.bd-toolbar .bd-icon {
  width: 38px;
  height: 38px;
  font-size: 15px;
}

.bd-chips {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.bd-chip {
  padding: 8px 16px;
  border-radius: 999px;
  border: 1px solid var(--bd-border-strong);
  background: #fff;
  color: #334155;
  font-size: 13.5px;
  font-weight: 600;
  text-decoration: none;
  transition: all .15s;
}

.bd-chip:hover {
  border-color: var(--bd-primary);
  color: var(--bd-primary);
  text-decoration: none;
}

.bd-chip.active {
  background: var(--bd-primary);
  border-color: var(--bd-primary);
  color: #fff;
  box-shadow: 0 6px 16px -6px rgba(79, 70, 229, .6);
}

.bd-chip.active:hover {
  color: #fff;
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

/* ---- additions for home / notice footer pages ---- */
.bd-section-gap {
  margin-top: 24px;
}

.bd-muted {
  color: var(--bd-muted);
  font-weight: 500;
  font-size: 13px;
}

.bd-field select,
.bd-field input[type=number] {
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
  font-family: inherit;
}

.bd-field select {
  padding-right: 34px;
  appearance: none;
  -webkit-appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 14px center;
}

.bd-field select:hover,
.bd-field input[type=number]:hover {
  border-color: #b9c1d4;
}

.bd-field select:focus,
.bd-field input[type=number]:focus {
  border-color: var(--bd-primary);
  box-shadow: 0 0 0 4px rgba(79, 70, 229, .14);
}

/* Tables */
.bd-table-wrap {
  overflow-x: auto;
  border: 1px solid var(--bd-border);
  border-radius: 12px;
}

.bd-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13.5px;
  min-width: 560px;
}

.bd-table th {
  background: #f8fafc;
  color: var(--bd-muted);
  font-size: 11.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .06em;
  text-align: left;
  padding: 12px 14px;
  white-space: nowrap;
}

.bd-table td {
  padding: 12px 14px;
  border-top: 1px solid var(--bd-border);
  vertical-align: middle;
  color: var(--bd-text);
}

.bd-table tbody tr:hover td {
  background: #fafbff;
}

.bd-table tr.is-editing td {
  background: var(--bd-primary-soft);
}

.bd-th-actions,
.bd-td-actions {
  text-align: right;
  white-space: nowrap;
}

.bd-td-actions {
  display: table-cell;
}

.bd-td-actions > * {
  display: inline-block;
  vertical-align: middle;
  margin-left: 4px;
}

.bd-inline {
  display: inline;
  margin: 0;
}

.bd-empty {
  text-align: center;
  color: var(--bd-muted);
  padding: 30px 14px !important;
}

.bd-empty a {
  color: var(--bd-primary);
  font-weight: 600;
}

.bd-url {
  display: inline-block;
  max-width: 220px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  vertical-align: bottom;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 12.5px;
  color: #475569;
}

.bd-thumb {
  width: 64px;
  height: 46px;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid var(--bd-border);
  display: block;
}

.bd-tag {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.bd-tag-blue {
  background: #e0ecff;
  color: #1d4ed8;
}

.bd-tag-amber {
  background: #fef3c7;
  color: #b45309;
}

.bd-st {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 12px;
  border: 0;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: filter .15s;
  font-family: inherit;
}

.bd-st:hover {
  filter: brightness(.95);
}

.bd-st.on {
  background: #dcfce7;
  color: #15803d;
}

.bd-st.off {
  background: #f1f5f9;
  color: #64748b;
}

.bd-icon-btn {
  width: 34px;
  height: 34px;
  display: inline-grid;
  place-items: center;
  border-radius: 9px;
  border: 1px solid var(--bd-border-strong);
  background: #fff;
  color: #475569;
  cursor: pointer;
  text-decoration: none;
  transition: all .15s;
  padding: 0;
  font-size: 13px;
}

.bd-icon-btn:hover {
  background: var(--bd-primary-soft);
  border-color: var(--bd-primary);
  color: var(--bd-primary);
  text-decoration: none;
}

.bd-icon-btn.danger:hover {
  background: #fff1f2;
  border-color: #fecdd3;
  color: var(--bd-danger);
}

/* Card head with button, small buttons, misc */
.bd-card-head .bd-head-btn {
  margin-left: auto;
}

.bd-btn-sm {
  height: 36px;
  padding: 0 14px;
  font-size: 13px;
}

.bd-hint-top {
  margin: -4px 2px 16px;
}

.bd-hint a {
  color: var(--bd-primary);
  font-weight: 600;
}

.bd-inline-alert {
  display: flex;
  gap: 10px;
  align-items: center;
  padding: 12px 14px;
  margin-bottom: 14px;
  border-radius: 10px;
  background: #fff1f2;
  border: 1px solid #fecdd3;
  color: #be123c;
  font-size: 13.5px;
}

.bd-form-actions {
  display: flex;
  gap: 10px;
  justify-content: flex-end;
  margin-top: 20px;
  flex-wrap: wrap;
}

.bd-tabs-sm {
  margin: 18px 0 16px;
  padding: 3px;
}

.bd-tabs-sm .bd-tab {
  padding: 7px 12px;
  font-size: 12.5px;
  flex: 1;
}

/* Logo preview background switch */
.bd-seg {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 12px;
  font-size: 12px;
  color: var(--bd-muted);
}

.bd-seg button {
  border: 1px solid var(--bd-border-strong);
  background: #fff;
  color: #475569;
  border-radius: 8px;
  padding: 4px 12px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.bd-seg button.active {
  background: var(--bd-primary);
  border-color: var(--bd-primary);
  color: #fff;
}

.bd-drop-logo.has-image {
  background: #f1f5f9;
  min-height: 150px;
}

.bd-drop-logo.dark.has-image {
  background: #0f172a;
}

.bd-drop-logo {
  min-height: 150px;
}

/* ---- additions for canvas / mobile menu / admission pages ---- */
.bd-sticky {
  position: sticky;
  top: 84px;
}

@media (max-width: 1199px) {
  .bd-sticky {
    position: static;
  }
}

.bd-header-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.bd-header-actions .bd-switch-form {
  margin: 0;
}

.bd-actionbar-inline {
  margin: 4px 0 0;
  padding: 12px 16px;
  bottom: 12px;
  border: 1px solid var(--bd-border);
  border-radius: 14px;
  box-shadow: 0 8px 24px -12px rgba(15, 23, 42, .25);
}

@media (max-width: 767px) {
  .bd-actionbar-inline {
    margin: 4px 0 0;
    padding: 12px 14px;
  }
}

.bd-group-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}

.bd-group-head .bd-group-title {
  margin: 0;
}

.bd-group-head .bd-help {
  margin: 0;
}

.bd-group-flush {
  margin-top: 22px;
}

.bd-req {
  color: var(--bd-danger);
  font-weight: 700;
}

.bd-opt {
  color: #94a3b8;
  font-weight: 500;
  font-size: 12px;
}

.bd-badge {
  display: inline-block;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  padding: 1px 7px;
  line-height: 1.5;
}

.bd-badge-warn {
  background: #fde68a;
  color: #92400e;
}

.bd-badge-ok {
  background: #dcfce7;
  color: #166534;
}

.bd-badge-req {
  background: rgba(15, 23, 42, .07);
  color: var(--bd-danger);
}

.bd-tab.active .bd-badge-warn,
.bd-tab.active .bd-badge-ok {
  filter: none;
}

.bd-toast-list {
  margin: 6px 0 0 16px;
  padding: 0;
  font-size: 13px;
  font-weight: 400;
}

.bd-toast span ul {
  list-style: disc;
}

.bd-drop-soft.has-image {
  background: #f1f5f9;
  min-height: 120px;
}

.bd-note-card .bd-card-head {
  margin-bottom: 12px;
}

.bd-branch {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.bd-branch-icon {
  font-size: 10px;
  color: #94a3b8;
}

.bd-img-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  align-items: start;
}

@media (max-width: 767px) {
  .bd-img-row {
    grid-template-columns: 1fr;
  }
}

.ars-img-preview {
  width: 100%;
  height: 170px;
  border-radius: 12px;
  border: 1px dashed #bbc7d6;
  background: #3a3a3a center / cover no-repeat;
  position: relative;
  overflow: hidden;
}

.ars-img-preview span {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-weight: 600;
  font-size: 13px;
  text-align: center;
  padding: 10px;
}

[data-ars-pane][hidden],
[data-ars-prev][hidden] {
  display: none !important;
}

/* Live preview (mirrors the website sidebar) */
.ars-prev {
  font-family: inherit;
  margin-top: 6px;
}

.ars-prev-menu {
  border: 1px solid #e7e7e7;
  background: #fff;
  margin-bottom: 18px;
}

.ars-prev-menu h5 {
  font-size: 19px;
  font-weight: 600;
  margin: 0;
  padding: 14px 16px;
  border-bottom: 1px solid #ececec;
  font-family: Georgia, "Times New Roman", serif;
  color: #111;
}

.ars-prev-menu ul {
  margin: 0;
  padding: 0;
}

.ars-prev-menu li {
  list-style: none;
  border-bottom: 1px solid #f0f0f0;
  padding: 11px 16px;
  font-size: 14px;
  color: #1f2937;
  display: flex;
  gap: 10px;
  align-items: center;
}

.ars-prev-menu li:last-child {
  border-bottom: 0;
}

.ars-prev-info {
  background: #8b0c23;
  color: #fff;
  padding: 26px 20px;
  text-align: center;
  margin-bottom: 18px;
}

.ars-prev-info h5 {
  color: #fff;
  font-family: Georgia, "Times New Roman", serif;
  font-size: 20px;
  margin: 0 0 6px;
}

.ars-prev-info .ars-p-sub {
  font-family: Georgia, "Times New Roman", serif;
  font-size: 16px;
  margin: 0 0 18px;
}

.ars-prev-info .ars-p-contact h5 {
  font-size: 17px;
  margin-top: 4px;
}

.ars-prev-info .ars-p-contact a {
  display: block;
  color: #fff;
  font-size: 14px;
  text-decoration: none;
  margin: 2px 0;
  word-break: break-all;
}

.ars-prev-info .ars-p-social {
  margin-top: 18px;
}

.ars-prev-info .ars-p-icons {
  display: flex;
  justify-content: center;
  gap: 18px;
  font-size: 18px;
  flex-wrap: wrap;
}

.ars-prev-event {
  background: #333 center / cover no-repeat;
  color: #fff;
  padding: 14px;
}

.ars-prev-event-inner {
  border: 1px solid rgba(255, 255, 255, .18);
  padding: 22px 18px;
  text-align: center;
}

.ars-prev-event .ars-p-notice {
  font-weight: 600;
  font-size: 14px;
  margin: 0 0 14px;
  color: #fff;
}

.ars-prev-event h4 {
  color: #fff;
  font-family: Georgia, "Times New Roman", serif;
  font-size: 24px;
  line-height: 1.2;
  margin: 0 0 14px;
}

.ars-prev-event .ars-p-meta {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 6px 14px;
  font-size: 13px;
  margin-bottom: 16px;
}

.ars-prev-event .ars-p-btn {
  display: inline-block;
  background: #fff;
  color: #111;
  padding: 10px 18px;
  font-weight: 600;
  font-size: 14px;
}

.ars-prev-off {
  opacity: .45;
  filter: grayscale(.6);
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
          $ocE = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
          $ocActive = ($ocData['status'] === 'Active');
          $ocLabels = [
              'offcanvas_description' => 'Off-canvas Description',
              'apply_now'             => 'Apply Now Button Text',
              'phone_number_value'    => 'Phone Number Display Text',
              'location_value'        => 'Location',
              'follow_us'             => 'Follow Us Heading',
          ];
          $ocGroups = [
              'Panel Content'    => ['offcanvas_description'],
              'Button & Contact' => ['apply_now', 'phone_number_value', 'location_value'],
              'Social Heading'   => ['follow_us'],
          ];
          $ocLogoSrc   = !empty($ocData['logo_path']) ? '../' . $ocData['logo_path'] : '../assets/images/logo/logo__five.svg';
          $ocBannerSrc = !empty($ocData['banner_image']) ? '../' . $ocData['banner_image'] : '../assets/images/offcanvase.jpg';
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if ($ocMessage !== ''): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= $ocE($ocMessage) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if ($ocError !== ''): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= $ocE($ocError) ?></span>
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
                          <strong>Canvas &amp; Mobile</strong>
                      </nav>
                      <h1 class="bd-h1">Off-Canvas Menu</h1>
                      <p class="bd-sub">Manage the website off-canvas panel: images, contact details and five-language content.</p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $ocActive ? 'is-active' : 'is-inactive' ?>">
                          <span class="bd-dot"></span>
                          <?= $ocActive ? 'Active' : 'Inactive' ?>
                      </span>
                  </div>
              </header>

              <form method="post" enctype="multipart/form-data" id="offcanvasForm">

                  <div class="bd-layout">

                      <!-- ============ LEFT ============ -->
                      <div class="bd-col">

                          <section class="bd-card bd-tabgroup">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                                  <div>
                                      <h2>Five Language Content</h2>
                                      <p>EN / BN / FR / ES / RU</p>
                                  </div>
                              </div>

                              <div class="bd-tabs" id="ocLanguageTabs" role="tablist" aria-label="Languages">
                                  <?php foreach ($ocLanguages as $code => $languageName): ?>
                                      <button type="button" role="tab"
                                          class="bd-tab <?= $code === 'en' ? 'active' : '' ?>"
                                          data-lc="<?= $code ?>" data-oc-tab="<?= $code ?>"
                                          aria-selected="<?= $code === 'en' ? 'true' : 'false' ?>">
                                          <span class="bd-tab-code"><?= strtoupper($code) ?></span>
                                          <?= $ocE($languageName) ?>
                                      </button>
                                  <?php endforeach; ?>
                              </div>

                              <?php foreach ($ocLanguages as $code => $languageName): ?>
                                  <section class="bdr-panel <?= $code === 'en' ? 'active' : '' ?>" data-pane="<?= $code ?>" id="oc-lang-<?= $code ?>" role="tabpanel">
                                      <?php foreach ($ocGroups as $gName => $keys): ?>
                                          <div class="bd-group">
                                              <h3 class="bd-group-title"><?= $ocE($gName) ?></h3>
                                              <div class="bd-grid">
                                                  <?php foreach ($keys as $base):
                                                      $col = $base . '_' . $code; ?>
                                                      <div class="bd-field <?= in_array($base, ['offcanvas_description', 'follow_us'], true) ? 'bd-span-2' : '' ?>">
                                                          <label for="<?= $col ?>"><?= $ocE($ocLabels[$base]) ?></label>
                                                          <?php if ($base === 'offcanvas_description'): ?>
                                                              <textarea id="<?= $col ?>" name="<?= $col ?>" rows="4"><?= $ocE($ocData[$col] ?? '') ?></textarea>
                                                          <?php else: ?>
                                                              <input type="text" id="<?= $col ?>" name="<?= $col ?>" value="<?= $ocE($ocData[$col] ?? '') ?>">
                                                          <?php endif; ?>
                                                      </div>
                                                  <?php endforeach; ?>
                                              </div>
                                          </div>
                                      <?php endforeach; ?>
                                  </section>
                              <?php endforeach; ?>
                          </section>

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-link"></i></span>
                                  <div>
                                      <h2>Links &amp; Contact URLs</h2>
                                      <p>Where the Apply Now button and the phone number point to.</p>
                                  </div>
                              </div>
                              <div class="bd-grid">
                                  <div class="bd-field">
                                      <label for="apply_url">Apply Now URL</label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                          <input type="text" id="apply_url" name="apply_url" value="<?= $ocE($ocData['apply_url']) ?>" placeholder="admission.php">
                                      </div>
                                  </div>
                                  <div class="bd-field">
                                      <label for="phone_url">Phone URL</label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-phone"></i>
                                          <input type="text" id="phone_url" name="phone_url" value="<?= $ocE($ocData['phone_url']) ?>" placeholder="tel:+8801XXXXXXXXX">
                                      </div>
                                      <small class="bd-help">Example: tel:+8801XXXXXXXXX</small>
                                  </div>
                              </div>
                          </section>
                      </div>

                      <!-- ============ RIGHT ============ -->
                      <aside class="bd-aside">

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-toggle-on"></i></span>
                                  <div>
                                      <h2>Menu Status</h2>
                                      <p>Applied when you click Update.</p>
                                  </div>
                              </div>
                              <label class="bd-toggle" for="ocStatus">
                                  <input type="checkbox" id="ocStatus" name="status" value="Active" <?= $ocActive ? 'checked' : '' ?>>
                                  <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                  <span class="bd-toggle-text">
                                      <strong id="ocStatusLabel" class="<?= $ocActive ? 'of-active' : 'of-inactive' ?>"><?= $ocActive ? 'Active' : 'Inactive' ?></strong>
                                      <small>Turn off to hide the off-canvas panel on the website</small>
                                  </span>
                              </label>
                          </section>

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-image"></i></span>
                                  <div>
                                      <h2>Logo</h2>
                                      <p>PNG, JPG or WEBP &middot; max 3 MB</p>
                                  </div>
                              </div>
                              <label class="bd-drop bd-drop-soft has-image" id="ocLogoDrop" for="ocLogoFile">
                                  <input type="file" name="logo_file" id="ocLogoFile" accept="image/png,image/jpeg,image/webp" hidden>
                                  <img id="ocLogoPreview" class="bd-preview bd-preview-logo" alt="Logo preview" src="<?= $ocE($ocLogoSrc) ?>">
                                  <span class="bd-drop-change"><i class="fa-solid fa-arrow-up-from-bracket"></i> Change logo</span>
                              </label>
                              <p class="bd-filename" id="ocLogoFileName" hidden></p>
                          </section>

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-panorama"></i></span>
                                  <div>
                                      <h2>Banner</h2>
                                      <p>PNG, JPG or WEBP &middot; max 3 MB</p>
                                  </div>
                              </div>
                              <label class="bd-drop has-image" id="ocBannerDrop" for="ocBannerFile">
                                  <input type="file" name="banner_file" id="ocBannerFile" accept="image/png,image/jpeg,image/webp" hidden>
                                  <img id="ocBannerPreview" class="bd-preview" alt="Banner preview" src="<?= $ocE($ocBannerSrc) ?>">
                                  <span class="bd-drop-change"><i class="fa-solid fa-arrow-up-from-bracket"></i> Change banner</span>
                              </label>
                              <p class="bd-filename" id="ocBannerFileName" hidden></p>
                          </section>

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-share-nodes"></i></span>
                                  <div>
                                      <h2>Social Media</h2>
                                      <p>Profile links shown in the panel.</p>
                                  </div>
                              </div>
                              <div class="bd-stack">
                                  <?php foreach (['facebook_url' => ['Facebook', 'facebook'], 'instagram_url' => ['Instagram', 'instagram'], 'linkedin_url' => ['LinkedIn', 'linkedin'], 'youtube_url' => ['YouTube', 'youtube']] as $field => $info): ?>
                                      <div class="bd-field">
                                          <label for="<?= $field ?>"><?= $info[0] ?> URL</label>
                                          <div class="bd-input-icon bd-social-<?= $info[1] ?>">
                                              <i class="fa-brands fa-<?= $info[1] ?>"></i>
                                              <input type="url" id="<?= $field ?>" name="<?= $field ?>"
                                                  value="<?= $ocE($ocData[$field] ?? '') ?>" placeholder="https://">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>

                      </aside>
                  </div>

                  <div class="bd-actionbar">
                      <span class="bd-dirty" id="bdrDirty" hidden>
                          <i class="fa-solid fa-circle"></i> Unsaved changes
                      </span>
                      <div class="bd-actions">
                          <a href="canvas.php" class="bd-btn bd-btn-ghost" id="ocCancelButton">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" name="save_offcanvas" value="1" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i> Update Off-Canvas
                          </button>
                      </div>
                  </div>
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
    // ---- Language tabs (each .bd-tabgroup is independent) ----
    function paneKey(p) { return p.dataset.pane || (p.id || '').replace('pane-', ''); }
    function activate(scope, lc) {
        scope.querySelectorAll('.bd-tab[data-lc]').forEach(function (x) {
            var on = x.dataset.lc === lc;
            x.classList.toggle('active', on);
            x.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        scope.querySelectorAll('.bdr-panel').forEach(function (x) {
            x.classList.toggle('active', paneKey(x) === lc);
        });
        return lc;
    }
    document.querySelectorAll('.bd-tab[data-lc]').forEach(function (b) {
        b.addEventListener('click', function () {
            activate(b.closest('.bd-tabgroup') || document, b.dataset.lc);
            history.replaceState(null, '', '#oc-lang-' + b.dataset.lc);
        });
    });
    document.addEventListener('invalid', function (e) {
        var pane = e.target.closest ? e.target.closest('.bdr-panel') : null;
        if (pane) activate(pane.closest('.bd-tabgroup') || document, paneKey(pane));
    }, true);

    // ---- Status switches (text follows checkbox) ----
    [['ocStatus', 'ocStatusLabel']].forEach(function (p) {
        var c = document.getElementById(p[0]), t = document.getElementById(p[1]);
        if (!c || !t) return;
        c.addEventListener('change', function () {
            t.textContent = c.checked ? 'Active' : 'Inactive';
            t.className = c.checked ? 'of-active' : 'of-inactive';
        });
    });

    // ---- Dirty indicator ----
    var dirty = document.getElementById('bdrDirty');
    function markDirty() { if (dirty) dirty.hidden = false; }
    var mainForm = document.getElementById('offcanvasForm');
    if (mainForm) mainForm.addEventListener('input', markDirty);

    // ---- Image pickers + drag & drop ----
    function setupDrop(cfg) {
        var input = document.getElementById(cfg.input), preview = document.getElementById(cfg.preview),
            drop = document.getElementById(cfg.drop), nameEl = document.getElementById(cfg.name);
        if (!input || !preview || !drop) return;
        var ALLOWED = ['image/png', 'image/jpeg', 'image/webp'], MAX = 3 * 1024 * 1024;
        function show(file) {
            if (!file) return;
            if (ALLOWED.indexOf(file.type) === -1 || file.size > MAX) {
                alert('Choose a PNG, JPG or WEBP image up to 3 MB.');
                input.value = '';
                return;
            }
            preview.src = URL.createObjectURL(file);
            if (nameEl) {
                nameEl.hidden = false;
                nameEl.innerHTML = '<i class="fa-solid fa-paperclip"></i> ' + file.name.replace(/[<>&]/g, '') +
                    ' (' + (file.size / 1024).toFixed(0) + ' KB) &mdash; click save to apply';
            }
            markDirty();
        }
        input.addEventListener('change', function () { show(input.files[0]); });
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
            show(f);
        });
    }
    setupDrop({input: 'ocLogoFile', preview: 'ocLogoPreview', drop: 'ocLogoDrop', name: 'ocLogoFileName'});
    setupDrop({input: 'ocBannerFile', preview: 'ocBannerPreview', drop: 'ocBannerDrop', name: 'ocBannerFileName'});

    // ---- Toasts ----
    document.querySelectorAll('.bd-toast').forEach(function (t) {
        function close() { t.classList.add('leaving'); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });

    // ---- Open a language from the URL hash ----
    var req = location.hash.replace('#oc-lang-', '');
    if (['en', 'bn', 'fr', 'es', 'ru'].indexOf(req) !== -1) {
        var tabBtn = document.querySelector('.bd-tab[data-lc="' + req + '"]');
        if (tabBtn) activate(tabBtn.closest('.bd-tabgroup') || document, req);
    }
});
</script>

  </body>

</html>