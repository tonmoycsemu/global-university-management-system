<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
mysqli_set_charset($conn, "utf8mb4");

// Department event-card background image upload settings.
$departmentUploadDir = __DIR__ . '/../uploads/department-right-side/';
$departmentUploadWeb = 'uploads/department-right-side/';
if (!is_dir($departmentUploadDir)) {
    @mkdir($departmentUploadDir, 0775, true);
}

$departments = [
    'cse' => 'CSE',
    'swe' => 'SWE',
    'ds' => 'Data Science',
    'eee' => 'EEE',
    'ba' => 'BA',
    'economics' => 'Economics',
    'english' => 'English',
    'law' => 'LAW'
];
$languages = ['en'=>'English', 'bn'=>'বাংলা (Bengali)', 'fr'=>'Français (French)', 'es'=>'Español (Spanish)', 'ru'=>'Русский (Russian)'];

$selected = $_POST['department_id'] ?? $_GET['department'] ?? 'cse';
if (!array_key_exists($selected, $departments)) $selected = 'cse';
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_sidebar'])) {
    $fieldNames = [
        'admission_url','tuition_fee_url','scholarship_url','research_url','events_url',
        'contact_email','contact_phone','facebook_url','instagram_url','linkedin_url','pinterest_url','youtube_url',
        'event_time','event_date','event_button_url'
    ];
    foreach (['department_name','event_title','event_place','event_label'] as $base) {
        foreach (array_keys($languages) as $code) $fieldNames[] = $base . '_' . $code;
    }

    $values = [];
    foreach ($fieldNames as $field) $values[$field] = trim($_POST[$field] ?? '');

    // Event top text ("Upcoming New Event / Coming Soon") keeps line breaks; normalise Windows newlines.
    foreach (array_keys($languages) as $code) {
        $values['event_label_' . $code] = str_replace(["\r\n", "\r"], "\n", $values['event_label_' . $code]);
    }
    $event_enabled = isset($_POST['event_enabled']) ? '1' : '0';

    // Keep the existing image unless a new valid image is uploaded.
    $oldImage = '';
    $oldImageStmt = mysqli_prepare($conn, "SELECT event_image FROM department_right_sidebar WHERE department_id=? LIMIT 1");
    if ($oldImageStmt) {
        mysqli_stmt_bind_param($oldImageStmt, "s", $selected);
        mysqli_stmt_execute($oldImageStmt);
        $oldImageRow = mysqli_fetch_assoc(mysqli_stmt_get_result($oldImageStmt));
        $oldImage = $oldImageRow['event_image'] ?? '';
        mysqli_stmt_close($oldImageStmt);
    }
    $values['event_image'] = $oldImage;
    $newUploadedImage = '';

    if (isset($_FILES['event_image']) && $_FILES['event_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $imageFile = $_FILES['event_image'];

        if ($imageFile['error'] !== UPLOAD_ERR_OK) {
            $error = 'Image upload failed.';
        } elseif ($imageFile['size'] > 5242880) {
            $error = 'Image must be 5 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($imageFile['tmp_name']);
            $allowedImages = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedImages[$mime])) {
                $error = 'Only JPG, PNG and WEBP images are allowed.';
            } else {
                $imageName = 'department-' . $selected . '-sidebar-' .
                    date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' .
                    $allowedImages[$mime];

                if (move_uploaded_file($imageFile['tmp_name'], $departmentUploadDir . $imageName)) {
                    $newUploadedImage = $departmentUploadWeb . $imageName;
                    $values['event_image'] = $newUploadedImage;
                } else {
                    $error = 'Upload folder is not writable.';
                }
            }
        }
    }

    $columns = array_merge(
        ['department_id','event_enabled'],
        $fieldNames,
        ['event_image']
    );
    $params = array_merge([$selected, $event_enabled], array_values($values));
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $updates = [];
    foreach (array_slice($columns, 1) as $column) $updates[] = "`$column`=VALUES(`$column`)";
    $sql = "INSERT INTO department_right_sidebar (`" . implode('`,`', $columns) . "`) VALUES ($placeholders)
            ON DUPLICATE KEY UPDATE " . implode(',', $updates);

    $stmt = ($error === '') ? mysqli_prepare($conn, $sql) : false;
    if ($stmt) {
        $bind = [str_repeat('s', count($params))];
        foreach ($params as $key => $value) $bind[] = &$params[$key];
        call_user_func_array([$stmt, 'bind_param'], $bind);

        if (mysqli_stmt_execute($stmt)) {
            $notice = 'Department sidebar saved successfully.';

            // Remove the previous uploaded image only after the new settings save.
            if ($newUploadedImage && $oldImage && strpos($oldImage, $departmentUploadWeb) === 0) {
                $oldImagePath = __DIR__ . '/../' . $oldImage;
                if (is_file($oldImagePath)) @unlink($oldImagePath);
            }
        } else {
            $error = 'Save failed: ' . mysqli_stmt_error($stmt);
            if ($newUploadedImage && is_file(__DIR__ . '/../' . $newUploadedImage)) {
                @unlink(__DIR__ . '/../' . $newUploadedImage);
            }
        }
        mysqli_stmt_close($stmt);
    } elseif ($error === '') {
        $error = 'Database query could not be prepared: ' . mysqli_error($conn);
    }
}

$stmt = mysqli_prepare($conn, "SELECT * FROM department_right_sidebar WHERE department_id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $selected);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];
mysqli_stmt_close($stmt);

$defaults = [
    'department_name_en'=>$departments[$selected], 'department_name_bn'=>'', 'department_name_fr'=>'',
    'department_name_es'=>'', 'department_name_ru'=>'',
    'admission_url'=>'admission.php','tuition_fee_url'=>'tuition-fee.php','scholarship_url'=>'scholarship.php',
    'research_url'=>'research.php','events_url'=>'event.php','contact_email'=>'','contact_phone'=>'',
    'facebook_url'=>'','instagram_url'=>'','linkedin_url'=>'','pinterest_url'=>'','youtube_url'=>'',
    'event_enabled'=>1,'event_title_en'=>'','event_title_bn'=>'','event_title_fr'=>'','event_title_es'=>'','event_title_ru'=>'',
    'event_time'=>'','event_place_en'=>'','event_place_bn'=>'','event_place_fr'=>'','event_place_es'=>'','event_place_ru'=>'',
    'event_date'=>'','event_button_url'=>'upcoming-events.php','event_image'=>'',
    'event_label_en'=>'','event_label_bn'=>'','event_label_fr'=>'','event_label_es'=>'','event_label_ru'=>''
];
$data = array_merge($defaults, $data);
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

$translatedSections = [
    'department_name' => 'Department Name',
    'event_title' => 'Event Title',
    'event_place' => 'Event Place'
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Department Pages Right Sidebar &middot; Admin Panel</title>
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

            <!-- Main Panel -->
                      <div class="main-panel">
        <div class="content-wrapper bd-wrapper">
          <?php
          $enabled = (int) $data['event_enabled'] === 1;
          $hasImage = !empty($data['event_image']);
          $short = function ($label) { return explode(' (', $label)[0]; };
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if ($notice): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= e($notice); ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if ($error): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= e($error); ?></span>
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
                          <strong>Department Pages</strong>
                      </nav>
                      <h1 class="bd-h1">Department Pages Right Sidebar</h1>
                      <p class="bd-sub">Customize the sidebar shown on each department page.</p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $enabled ? 'is-active' : 'is-inactive' ?>" id="bdEventPill">
                          <span class="bd-dot"></span>
                          Event card: <span id="bdEventPillText"><?= $enabled ? 'Active' : 'Inactive' ?></span>
                      </span>
                  </div>
              </header>

              <!-- Department selector -->
              <section class="bd-card bd-toolbar">
                  <div class="bd-toolbar-label">
                      <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-graduation-cap"></i></span>
                      <div>
                          <strong>Department</strong>
                          <small>Choose which page to edit</small>
                      </div>
                  </div>
                  <nav class="bd-chips" aria-label="Departments">
                      <?php foreach ($departments as $slug => $name): ?>
                          <a class="bd-chip <?= $selected === $slug ? 'active' : ''; ?>"
                             href="?department=<?= e($slug); ?>"
                             <?= $selected === $slug ? 'aria-current="page"' : ''; ?>>
                              <?= e($name); ?>
                          </a>
                      <?php endforeach; ?>
                  </nav>
              </section>

              <form method="post" enctype="multipart/form-data" id="bdrForm">

                  <input type="hidden" name="department_id" value="<?= e($selected); ?>">

                  <div class="bd-layout">

                      <!-- ============ LEFT ============ -->
                      <div class="bd-col">

                          <!-- Translations -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                                  <div>
                                      <h2>Multilingual Content</h2>
                                      <p>The website shows the visitor's selected language automatically.</p>
                                  </div>
                              </div>

                              <div class="bd-tabs" role="tablist" aria-label="Languages">
                                  <?php foreach ($languages as $code => $label): ?>
                                      <button type="button" role="tab"
                                          class="bd-tab <?= $code === 'en' ? 'active' : ''; ?>"
                                          data-lc="<?= e($code); ?>"
                                          aria-selected="<?= $code === 'en' ? 'true' : 'false'; ?>"
                                          aria-controls="pane-<?= e($code); ?>">
                                          <span class="bd-tab-code"><?= strtoupper(e($code)); ?></span>
                                          <?= e($short($label)); ?>
                                      </button>
                                  <?php endforeach; ?>
                              </div>

                              <?php foreach ($languages as $code => $label): ?>
                                  <section class="bdr-panel <?= $code === 'en' ? 'active' : ''; ?>" id="pane-<?= e($code); ?>" role="tabpanel">

                                      <div class="bd-group">
                                          <h3 class="bd-group-title">Department</h3>
                                          <div class="bd-field">
                                              <label for="department_name_<?= e($code); ?>">Department Name</label>
                                              <input type="text" id="department_name_<?= e($code); ?>"
                                                  name="department_name_<?= e($code); ?>"
                                                  value="<?= e($data['department_name_' . $code]); ?>"
                                                  <?= $code === 'en' ? 'required' : ''; ?>>
                                          </div>
                                      </div>

                                      <div class="bd-group">
                                          <h3 class="bd-group-title">Upcoming Event Card Text</h3>
                                          <div class="bd-grid">
                                              <div class="bd-field bd-span-2">
                                                  <label for="event_label_<?= e($code); ?>">Event Top Text</label>
                                                  <textarea id="event_label_<?= e($code); ?>"
                                                      name="event_label_<?= e($code); ?>"
                                                      rows="2" maxlength="255"
                                                      placeholder="Upcoming New Event&#10;Coming Soon"><?= e($data['event_label_' . $code]); ?></textarea>
                                                  <small class="bd-help">Shown above the title. Press Enter for a new line. Leave empty to use the website's default translation.</small>
                                              </div>
                                              <div class="bd-field">
                                                  <label for="event_title_<?= e($code); ?>">Event Title</label>
                                                  <input type="text" id="event_title_<?= e($code); ?>"
                                                      name="event_title_<?= e($code); ?>"
                                                      value="<?= e($data['event_title_' . $code]); ?>">
                                              </div>
                                              <div class="bd-field">
                                                  <label for="event_place_<?= e($code); ?>">Event Place</label>
                                                  <input type="text" id="event_place_<?= e($code); ?>"
                                                      name="event_place_<?= e($code); ?>"
                                                      value="<?= e($data['event_place_' . $code]); ?>">
                                              </div>
                                          </div>
                                      </div>

                                  </section>
                              <?php endforeach; ?>
                          </section>

                          <!-- Program links -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-link"></i></span>
                                  <div>
                                      <h2>Program Information Links</h2>
                                      <p>Link labels come from your existing $lang translations. Set the destination URL here.</p>
                                  </div>
                              </div>

                              <div class="bd-grid">
                                  <?php foreach ([
                                      'admission_url'    => 'Admission URL',
                                      'tuition_fee_url'  => 'Tuition Fee URL',
                                      'scholarship_url'  => 'Scholarship URL',
                                      'research_url'     => 'Research URL',
                                      'events_url'       => 'All Events URL',
                                  ] as $key => $label): ?>
                                      <div class="bd-field">
                                          <label for="<?= $key; ?>"><?= $label; ?></label>
                                          <div class="bd-input-icon">
                                              <i class="fa-solid fa-link"></i>
                                              <input type="text" id="<?= $key; ?>" name="<?= $key; ?>" value="<?= e($data[$key]); ?>">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>
                      </div>

                      <!-- ============ RIGHT ============ -->
                      <aside class="bd-aside">

                          <!-- Event card -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-calendar-days"></i></span>
                                  <div>
                                      <h2>Upcoming Event Card</h2>
                                      <p>Background, date and button of the event card.</p>
                                  </div>
                              </div>

                              <label class="bd-toggle" for="event_enabled" aria-label="Toggle upcoming event card visibility">
                                  <input type="checkbox" name="event_enabled" id="event_enabled" value="1" <?= $enabled ? 'checked' : ''; ?>>
                                  <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                  <span class="bd-toggle-text">
                                      <strong id="eventSwitchStatus" class="<?= $enabled ? 'of-active' : 'of-inactive'; ?>"><?= $enabled ? 'Active' : 'Inactive'; ?></strong>
                                      <small>Show event card on this department page</small>
                                  </span>
                              </label>

                              <div class="bd-event-fields <?= $enabled ? '' : 'is-off'; ?>" id="bdEventFields">

                                  <label class="bd-drop <?= $hasImage ? 'has-image' : ''; ?>" id="bdrDrop" for="department_event_image">
                                      <input type="file" name="event_image" id="department_event_image"
                                          accept="image/jpeg,image/png,image/webp" hidden>

                                      <img id="department_event_image_preview" class="bd-preview"
                                          alt="Event card background preview"
                                          src="<?= $hasImage ? '../' . e($data['event_image']) : ''; ?>"
                                          style="<?= $hasImage ? '' : 'display:none'; ?>">

                                      <span class="bd-drop-empty" id="bdrDropEmpty" style="<?= $hasImage ? 'display:none' : ''; ?>">
                                          <i class="fa-solid fa-cloud-arrow-up"></i>
                                          <strong>Click to upload background</strong>
                                          <small>or drag &amp; drop &middot; JPG, PNG, WEBP &middot; max 5 MB</small>
                                      </span>

                                      <span class="bd-drop-change" id="bdrDropChange" style="<?= $hasImage ? '' : 'display:none'; ?>">
                                          <i class="fa-solid fa-arrow-up-from-bracket"></i> Change image
                                      </span>
                                  </label>
                                  <p class="bd-filename" id="bdrFileName" hidden></p>
                                  <p class="bd-hint">Select a new image to replace the current background. Without a new upload, the existing image stays.</p>

                                  <div class="bd-grid bd-mt">
                                      <div class="bd-field">
                                          <label for="event_date">Event Date</label>
                                          <div class="bd-input-icon">
                                              <i class="fa-regular fa-calendar"></i>
                                              <input type="text" id="event_date" name="event_date" value="<?= e($data['event_date']); ?>" placeholder="November 28, 2026">
                                          </div>
                                      </div>
                                      <div class="bd-field">
                                          <label for="event_time">Event Time</label>
                                          <div class="bd-input-icon">
                                              <i class="fa-regular fa-clock"></i>
                                              <input type="text" id="event_time" name="event_time" value="<?= e($data['event_time']); ?>" placeholder="10:30 am">
                                          </div>
                                      </div>
                                      <div class="bd-field bd-span-2">
                                          <label for="event_button_url">View Program Button URL</label>
                                          <div class="bd-input-icon">
                                              <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                              <input type="text" id="event_button_url" name="event_button_url" value="<?= e($data['event_button_url']); ?>">
                                          </div>
                                      </div>
                                  </div>
                              </div>
                          </section>

                          <!-- Contact -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-address-card"></i></span>
                                  <div>
                                      <h2>Department Contact</h2>
                                      <p>Contact details shown in the sidebar.</p>
                                  </div>
                              </div>
                              <div class="bd-stack">
                                  <div class="bd-field">
                                      <label for="contact_email">Email Address</label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-envelope"></i>
                                          <input type="email" id="contact_email" name="contact_email" value="<?= e($data['contact_email']); ?>">
                                      </div>
                                  </div>
                                  <div class="bd-field">
                                      <label for="contact_phone">Phone Number</label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-phone"></i>
                                          <input type="text" id="contact_phone" name="contact_phone" value="<?= e($data['contact_phone']); ?>">
                                      </div>
                                  </div>
                              </div>
                          </section>

                          <!-- Social -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-share-nodes"></i></span>
                                  <div>
                                      <h2>Social Media</h2>
                                      <p>Profile links for this department.</p>
                                  </div>
                              </div>
                              <div class="bd-stack">
                                  <?php foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'youtube' => 'YouTube'] as $social => $sl): ?>
                                      <div class="bd-field">
                                          <label for="<?= $social; ?>_url"><?= $sl; ?> URL</label>
                                          <div class="bd-input-icon bd-social-<?= $social; ?>">
                                              <i class="fa-brands fa-<?= $social; ?>"></i>
                                              <input type="url" id="<?= $social; ?>_url" name="<?= $social; ?>_url"
                                                  value="<?= e($data[$social . '_url']); ?>" placeholder="https://">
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
                          <a href="?department=<?= e($selected); ?>" class="bd-btn bd-btn-ghost">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" name="save_sidebar" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i>
                              Save <?= e($departments[$selected]); ?> Sidebar
                          </button>
                      </div>
                  </div>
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
    function activate(lc) {
        document.querySelectorAll('.bd-tab[data-lc]').forEach(function (x) {
            var on = x.dataset.lc === lc;
            x.classList.toggle('active', on);
            x.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        document.querySelectorAll('.bdr-panel').forEach(function (x) {
            x.classList.toggle('active', x.id === 'pane-' + lc);
        });
    }
    document.querySelectorAll('.bd-tab[data-lc]').forEach(function (b) {
        b.addEventListener('click', function () { activate(this.dataset.lc); });
    });

    var form  = document.getElementById('bdrForm');
    var dirty = document.getElementById('bdrDirty');
    window.bdIsDirty = false;
    function markDirty() { window.bdIsDirty = true; if (dirty) dirty.hidden = false; }
    if (form) {
        form.addEventListener('input', markDirty);
        form.addEventListener('submit', function () { window.bdIsDirty = false; });
        // Open the language tab that holds an invalid field
        form.addEventListener('invalid', function (e) {
            var pane = e.target.closest ? e.target.closest('.bdr-panel') : null;
            if (pane) activate(pane.id.replace('pane-', ''));
        }, true);
    }

    // Image picker + drag & drop
    var input   = document.getElementById('department_event_image');
    var preview = document.getElementById('department_event_image_preview');
    var drop    = document.getElementById('bdrDrop');
    var empty   = document.getElementById('bdrDropEmpty');
    var change  = document.getElementById('bdrDropChange');
    var nameEl  = document.getElementById('bdrFileName');
    var MAX = 5242880;

    function showFile(file) {
        if (!file) return;
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1 || file.size > MAX) {
            alert('Choose a JPG, PNG or WEBP image up to 5 MB.');
            input.value = '';
            return;
        }
        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';
        if (empty) empty.style.display = 'none';
        if (change) change.style.display = '';
        drop.classList.add('has-image');
        nameEl.hidden = false;
        nameEl.innerHTML = '<i class="fa-solid fa-paperclip"></i> ' + file.name.replace(/[<>&]/g, '') +
                           ' (' + (file.size / 1024).toFixed(0) + ' KB) &mdash; click save to apply';
        markDirty();
    }
    if (input && preview && drop) {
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
    }

    document.querySelectorAll('.bd-toast').forEach(function (t) {
        function close() { t.classList.add('leaving'); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });

    var ev = document.getElementById('event_enabled'), st = document.getElementById('eventSwitchStatus'),
        fields = document.getElementById('bdEventFields'), pill = document.getElementById('bdEventPill'),
        pillText = document.getElementById('bdEventPillText');
    function refreshEvent() {
        var on = ev.checked;
        st.textContent = on ? 'Active' : 'Inactive';
        st.className = on ? 'of-active' : 'of-inactive';
        if (fields) fields.classList.toggle('is-off', !on);
        if (pill) { pill.classList.toggle('is-active', on); pill.classList.toggle('is-inactive', !on); }
        if (pillText) pillText.textContent = on ? 'Active' : 'Inactive';
    }
    if (ev && st) { ev.addEventListener('change', refreshEvent); refreshEvent(); }

    
    document.querySelectorAll('.bd-chip').forEach(function (c) {
        c.addEventListener('click', function (e) {
            if (window.bdIsDirty && !c.classList.contains('active') &&
                !confirm('You have unsaved changes. Switch department anyway?')) e.preventDefault();
        });
    });
});
</script>

  </body>

</html>