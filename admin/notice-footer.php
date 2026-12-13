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

require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Database connection $conn missing in admin/config.php.');
}

mysqli_set_charset($conn, 'utf8mb4');

function of_e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}


// URL Fields
$fields = [
    'facebook_url',
    'instagram_url',
    'linkedin_url',
    'youtube_url',
    'campus_academic_overview_url',
    'campus_athletics_url',
    'campus_life_url',
    'campus_research_url',
    'campus_academic_areas_url',
    'quick_about_url',
    'quick_tuition_url',
    'quick_alumni_url',
    'quick_staff_url',
    'quick_events_url',
    'applying_url',
    'scholarship_url'
];


// Default Values
$defaults = [
    'status'                       => 'Active',
    'logo_path'                    => '',
    'facebook_url'                 => 'javascript:void(0);',
    'instagram_url'                => 'javascript:void(0);',
    'linkedin_url'                 => 'javascript:void(0);',
    'youtube_url'                  => 'javascript:void(0);',
    'campus_academic_overview_url' => 'academic-overview.php',
    'campus_athletics_url'         => 'athletics.php',
    'campus_life_url'              => 'campus-life.php',
    'campus_research_url'          => 'research.php',
    'campus_academic_areas_url'    => 'academic-area.php',
    'quick_about_url'              => 'about.php',
    'quick_tuition_url'            => 'tuition-fee.php',
    'quick_alumni_url'             => 'alumni.php',
    'quick_staff_url'              => 'staff.php',
    'quick_events_url'             => 'event.php',
    'applying_url'                 => 'admission.php',
    'scholarship_url'              => 'scholarship.php'
];


// Supported Languages
$languages = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'Français',
    'es' => 'Español',
    'ru' => 'Русский'
];


// Translation Text Fields
$textKeys = [
    'footer_description' => 'Footer Description',
    'our_campus'         => 'Our Campus',
    'academic_overview'  => 'Academic Overview',
    'athletics'          => 'Athletics',
    'campus_life'        => 'Campus Life',
    'research'           => 'Research',
    'academic_areas'     => 'Academic Areas',
    'quick_links'        => 'Quick Links',
    'about_university'   => 'About University',
    'tuition_fee'        => 'Tuition Fee',
    'alumni'              => 'Alumni',
    'staff'               => 'Staff',
    'all_events'          => 'All Events',
    'quick_button'        => 'Quick Button',
    'applying'            => 'Applying',
    'scholarship'         => 'Scholarship',
    'copyright'           => 'Copyright'
];


$msg = '';
$err = '';


// Handle POST Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Save Notice Footer Settings
    if (isset($_POST['save_others_footer'])) {

        $vals = [];

        foreach ($fields as $f) {
            $vals[$f] = trim((string)($_POST[$f] ?? $defaults[$f]));

            if ($vals[$f] === '') {
                $vals[$f] = $defaults[$f];
            }

            if (strlen($vals[$f]) > 500) {
                $err = 'URL maximum length is 500 characters.';
            }
        }

        $status = isset($_POST['footer_status']) ? 'Active' : 'Inactive';

        // Keep the currently saved logo unless a new image is uploaded.
        $currentLogo = '';
        $logoResult = mysqli_query($conn, "SELECT logo_path FROM notice_footer_settings WHERE id=1 LIMIT 1");
        if ($logoResult && mysqli_num_rows($logoResult) > 0) {
            $logoRow = mysqli_fetch_assoc($logoResult);
            $currentLogo = (string)($logoRow['logo_path'] ?? '');
        }
        $logoPath = $currentLogo;

        if (isset($_FILES['footer_logo']) && $_FILES['footer_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = $_FILES['footer_logo'];

            if ($upload['error'] !== UPLOAD_ERR_OK) {
                $err = 'Logo upload failed. Please choose the image again.';
            } elseif ($upload['size'] > 3 * 1024 * 1024) {
                $err = 'Logo image must be 3 MB or smaller.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($upload['tmp_name']);
                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                    'image/gif'  => 'gif'
                ];

                if (!isset($allowedTypes[$mime])) {
                    $err = 'Only JPG, PNG, WEBP or GIF images are allowed.';
                } else {
                    $uploadDir = dirname(__DIR__) . '/uploads/notice-footer/';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                        $err = 'Could not create the notice footer upload folder.';
                    } else {
                        $fileName = 'notice-footer-logo-' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mime];
                        $destination = $uploadDir . $fileName;

                        if (move_uploaded_file($upload['tmp_name'], $destination)) {
                            $logoPath = 'uploads/notice-footer/' . $fileName;
                        } else {
                            $err = 'Could not save the uploaded logo image.';
                        }
                    }
                }
            }
        }

        if (!$err) {

            $translationValues = [];

            foreach ($textKeys as $key => $label) {
                foreach ($languages as $code => $language) {
                    $translationValues[$key . '_' . $code] = trim(
                        (string)($_POST[$key . '_' . $code] ?? '')
                    );
                }
            }

            if (!$err) {

                $allColumns = array_merge(
                    ['status'],
                    $fields,
                    ['logo_path'],
                    array_keys($translationValues)
                );

                $placeholders = implode(
                    ',',
                    array_fill(0, count($allColumns), '?')
                );

                $updates = implode(
                    ',',
                    array_map(
                        fn($f) => "`$f`=VALUES(`$f`)",
                        $allColumns
                    )
                );

                $sql = "INSERT INTO notice_footer_settings (id,"
                    . implode(',', array_map(fn($f) => "`$f`", $allColumns))
                    . ") VALUES (1,$placeholders) ON DUPLICATE KEY UPDATE $updates";

                $st = mysqli_prepare($conn, $sql);

                if (!$st) {
                    $err = mysqli_error($conn);
                } else {

                    $args = [$status];

                    foreach ($fields as $f) {
                        $args[] = $vals[$f];
                    }

                    $args[] = $logoPath;

                    foreach ($translationValues as $v) {
                        $args[] = $v;
                    }

                    $types = str_repeat('s', count($args));
                    $bindArgs = [$st, $types];

                    foreach ($args as $k => &$value) {
                        $bindArgs[] = &$value;
                    }

                    unset($value);

                    call_user_func_array(
                        'mysqli_stmt_bind_param',
                        $bindArgs
                    );

                    if (mysqli_stmt_execute($st)) {
                        $msg = 'Notice Footer settings, logo and five-language content saved.';

                        if ($currentLogo !== '' && $logoPath !== $currentLogo
                            && strpos($currentLogo, 'uploads/notice-footer/') === 0) {
                            $oldLogoFile = dirname(__DIR__) . '/' . $currentLogo;
                            if (is_file($oldLogoFile)) {
                                @unlink($oldLogoFile);
                            }
                        }
                    } else {
                        $err = mysqli_stmt_error($st);
                    }

                    mysqli_stmt_close($st);
                }
            }
        }
    }


    // Toggle Footer Status
    if (isset($_POST['toggle_notice_footer'])) {

        $s = ($_POST['new_status'] ?? '') === 'Active'
            ? 'Active'
            : 'Inactive';

        $st = mysqli_prepare(
            $conn,
            'UPDATE notice_footer_settings SET status=? WHERE id=1'
        );

        mysqli_stmt_bind_param($st, 's', $s);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        $msg = 'Status updated.';
    }


    // Delete Footer Settings
    if (isset($_POST['delete_notice_footer'])) {

        if (mysqli_query($conn, 'DELETE FROM notice_footer_settings WHERE id=1')) {
            $msg = 'Settings deleted. Defaults will be used.';
        } else {
            $err = mysqli_error($conn);
        }
    }
}


// Fetch Saved Footer Settings
$r = mysqli_query(
    $conn,
    'SELECT * FROM notice_footer_settings WHERE id=1 LIMIT 1'
);

$data = ($r && mysqli_num_rows($r))
    ? array_merge($defaults, mysqli_fetch_assoc($r))
    : $defaults;

$saved = isset($data['id']);
$active = $data['status'] === 'Active';


// Footer URL Groups
$groups = [
    'Social Media Links' => [
        'facebook_url'  => 'Facebook URL',
        'instagram_url' => 'Instagram URL',
        'linkedin_url'  => 'LinkedIn URL',
        'youtube_url'   => 'YouTube URL'
    ],

    'Our Campus Links' => [
        'campus_academic_overview_url' => 'Academic Overview URL',
        'campus_athletics_url'         => 'Athletics URL',
        'campus_life_url'              => 'Campus Life URL',
        'campus_research_url'          => 'Research URL',
        'campus_academic_areas_url'    => 'Academic Areas URL'
    ],

    'Quick Links' => [
        'quick_about_url'  => 'About University URL',
        'quick_tuition_url' => 'Tuition Fee URL',
        'quick_alumni_url'  => 'Alumni URL',
        'quick_staff_url'   => 'Staff URL',
        'quick_events_url'  => 'All Events URL'
    ],

    'Quick Buttons' => [
        'applying_url'    => 'Applying Button URL',
        'scholarship_url' => 'Scholarship Button URL'
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Notice Footer &middot; Admin Panel</title>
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
  /* ===== Modern admin styling (scoped to .bd-*) ===== */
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
    background-repeat:no-repeat;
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
          $textGroups = [
              'General'       => ['footer_description', 'copyright'],
              'Our Campus'    => ['our_campus', 'academic_overview', 'athletics', 'campus_life', 'research', 'academic_areas'],
              'Quick Links'   => ['quick_links', 'about_university', 'tuition_fee', 'alumni', 'staff', 'all_events'],
              'Quick Buttons' => ['quick_button', 'applying', 'scholarship'],
          ];
          $wideKeys   = ['footer_description'];
          $groupIcons = [
              'Our Campus Links' => 'fa-building-columns',
              'Quick Links'      => 'fa-link',
              'Quick Buttons'    => 'fa-bolt',
          ];
          $hasLogo = !empty($data['logo_path']);
          $logoSrc = $hasLogo ? '../' . of_e($data['logo_path']) : '';
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if($msg): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= of_e($msg) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if($err): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= of_e($err) ?></span>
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
                          <strong>Notice Footer</strong>
                      </nav>
                      <h1 class="bd-h1">Notice Footer</h1>
                      <p class="bd-sub">
                          Configure the notice footer logo, text in five languages, navigation URLs and social links.
                          <?php if(!$saved): ?><br><em>Nothing saved yet &mdash; default values are shown.</em><?php endif; ?>
                      </p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $active ? 'is-active' : 'is-inactive' ?>">
                          <span class="bd-dot"></span>
                          <?= $active ? 'Active' : 'Inactive' ?>
                      </span>

                      <?php if($saved): ?>
                          <form method="post" class="bd-switch-form">
                              <input type="hidden" name="new_status" value="<?= $active ? 'Inactive' : 'Active' ?>">
                              <button type="submit" name="toggle_notice_footer" value="1"
                                      class="bd-switch <?= $active ? 'on' : '' ?>"
                                      role="switch" aria-checked="<?= $active ? 'true' : 'false' ?>"
                                      title="Instantly <?= $active ? 'deactivate' : 'activate' ?> the footer">
                                  <span class="bd-switch-track"><span class="bd-switch-thumb"></span></span>
                                  <span class="bd-switch-label"><?= $active ? 'Deactivate' : 'Activate' ?></span>
                              </button>
                          </form>
                      <?php endif; ?>
                  </div>
              </header>

              <form method="post" id="ofForm" enctype="multipart/form-data">

                  <div class="bd-layout">

                      <!-- ============ LEFT ============ -->
                      <div class="bd-col">

                          <!-- Translations -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                                  <div>
                                      <h2>Footer Text</h2>
                                      <p>Edit every footer label for each supported language.</p>
                                  </div>
                              </div>

                              <div class="bd-tabs" role="tablist" aria-label="Languages">
                                  <?php foreach($languages as $code => $language): ?>
                                      <button type="button" role="tab"
                                          class="bd-tab <?= $code==='en' ? 'active' : '' ?>"
                                          data-lc="<?= $code ?>"
                                          aria-selected="<?= $code==='en' ? 'true' : 'false' ?>"
                                          aria-controls="pane-<?= $code ?>">
                                          <span class="bd-tab-code"><?= strtoupper($code) ?></span>
                                          <?= of_e($language) ?>
                                      </button>
                                  <?php endforeach; ?>
                              </div>

                              <?php foreach($languages as $code => $language): ?>
                                  <section class="bdr-panel <?= $code==='en' ? 'active' : '' ?>" id="pane-<?= $code ?>" data-pane="<?= $code ?>" role="tabpanel">
                                      <?php foreach($textGroups as $groupName => $keys): ?>
                                          <div class="bd-group">
                                              <h3 class="bd-group-title"><?= of_e($groupName) ?></h3>
                                              <div class="bd-grid">
                                                  <?php foreach($keys as $key):
                                                      $col = $key . '_' . $code;
                                                      $val = $data[$col] ?? ($lang[$key] ?? '');
                                                  ?>
                                                      <div class="bd-field <?= in_array($key, $wideKeys, true) ? 'bd-span-2' : '' ?>">
                                                          <label for="<?= $col ?>"><?= of_e($textKeys[$key]) ?></label>
                                                          <textarea id="<?= $col ?>" name="<?= $col ?>"
                                                              rows="<?= in_array($key, $wideKeys, true) ? 3 : 2 ?>"><?= of_e($val) ?></textarea>
                                                      </div>
                                                  <?php endforeach; ?>
                                              </div>
                                          </div>
                                      <?php endforeach; ?>
                                  </section>
                              <?php endforeach; ?>
                          </section>

                          <!-- URLs -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-link"></i></span>
                                  <div>
                                      <h2>Link Destinations</h2>
                                      <p>Where each footer link and button points to. Empty fields use the default URL.</p>
                                  </div>
                              </div>

                              <?php foreach($groups as $heading => $items): ?>
                                  <?php if($heading === 'Social Media Links') continue; ?>
                                  <div class="bd-group">
                                      <h3 class="bd-group-title">
                                          <i class="fa-solid <?= $groupIcons[$heading] ?? 'fa-link' ?>"></i>
                                          <?= of_e($heading) ?>
                                      </h3>
                                      <div class="bd-grid">
                                          <?php foreach($items as $key => $label): ?>
                                              <div class="bd-field">
                                                  <label for="<?= of_e($key) ?>"><?= of_e($label) ?></label>
                                                  <div class="bd-input-icon">
                                                      <i class="fa-solid fa-link"></i>
                                                      <input type="text" id="<?= of_e($key) ?>" name="<?= of_e($key) ?>"
                                                          value="<?= of_e($data[$key]) ?>">
                                                  </div>
                                              </div>
                                          <?php endforeach; ?>
                                      </div>
                                  </div>
                              <?php endforeach; ?>
                          </section>
                      </div>

                      <!-- ============ RIGHT ============ -->
                      <aside class="bd-aside">

                          <!-- Visibility -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-eye"></i></span>
                                  <div>
                                      <h2>Visibility</h2>
                                      <p>Applied when you click Update.</p>
                                  </div>
                              </div>
                              <label class="bd-toggle" for="ofStatus">
                                  <input type="checkbox" name="footer_status" id="ofStatus" value="1" <?= $active ? 'checked' : '' ?>>
                                  <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                  <span class="bd-toggle-text">
                                      <strong id="ofStatusText" class="<?= $active ? 'of-active' : 'of-inactive' ?>"><?= $active ? 'Active' : 'Inactive' ?></strong>
                                      <small>Show the notice footer</small>
                                  </span>
                              </label>
                          </section>

                          <!-- Logo -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-image"></i></span>
                                  <div>
                                      <h2>Footer Logo</h2>
                                      <p>JPG, PNG, WEBP or GIF &middot; max 3 MB</p>
                                  </div>
                              </div>

                              <div class="bd-seg" role="group" aria-label="Preview background">
                                  <span>Preview on</span>
                                  <button type="button" class="active" data-bg="light">Light</button>
                                  <button type="button" data-bg="dark">Dark</button>
                              </div>

                              <label class="bd-drop bd-drop-logo <?= $hasLogo ? 'has-image' : '' ?>" id="bdrDrop" for="footer_logo">
                                  <input type="file" name="footer_logo" id="footer_logo"
                                      accept="image/jpeg,image/png,image/webp,image/gif" hidden>

                                  <img id="footerLogoPreview" class="bd-preview bd-preview-logo" alt="Footer logo preview"
                                      src="<?= $logoSrc ?>" style="<?= $hasLogo ? '' : 'display:none' ?>">

                                  <span class="bd-drop-empty" id="bdrDropEmpty" style="<?= $hasLogo ? 'display:none' : '' ?>">
                                      <i class="fa-solid fa-cloud-arrow-up"></i>
                                      <strong>Click to upload logo</strong>
                                      <small>or drag &amp; drop here</small>
                                  </span>

                                  <span class="bd-drop-change" id="bdrDropChange" style="<?= $hasLogo ? '' : 'display:none' ?>">
                                      <i class="fa-solid fa-arrow-up-from-bracket"></i> Change logo
                                  </span>
                              </label>
                              <p class="bd-filename" id="bdrFileName" hidden></p>
                              <p class="bd-hint">Leave empty to keep the current logo.</p>
                          </section>

                          <!-- Social -->
                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-share-nodes"></i></span>
                                  <div>
                                      <h2>Social Media</h2>
                                      <p>Profile links shown in the footer.</p>
                                  </div>
                              </div>
                              <div class="bd-stack">
                                  <?php foreach($groups['Social Media Links'] as $key => $label):
                                      $brand = str_replace('_url', '', $key); ?>
                                      <div class="bd-field">
                                          <label for="<?= of_e($key) ?>"><?= of_e($label) ?></label>
                                          <div class="bd-input-icon bd-social-<?= of_e($brand) ?>">
                                              <i class="fa-brands fa-<?= of_e($brand) ?>"></i>
                                              <input type="text" id="<?= of_e($key) ?>" name="<?= of_e($key) ?>"
                                                  value="<?= of_e($data[$key]) ?>">
                                          </div>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </section>

                          <?php if($saved): ?>
                          <!-- Danger zone -->
                          <section class="bd-card bd-danger-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-red"><i class="fa-solid fa-triangle-exclamation"></i></span>
                                  <div>
                                      <h2>Danger Zone</h2>
                                      <p>Deletes the saved settings. Defaults will be used.</p>
                                  </div>
                              </div>
                              <button type="submit" form="ofDeleteForm" name="delete_notice_footer" value="1"
                                  class="bd-btn bd-btn-danger-soft bd-btn-block bd-btn-flush"
                                  onclick="return confirm('Delete these settings?')">
                                  <i class="fa-solid fa-trash"></i> Delete Settings
                              </button>
                          </section>
                          <?php endif; ?>

                      </aside>
                  </div>

                  <!-- Sticky action bar -->
                  <div class="bd-actionbar">
                      <span class="bd-dirty" id="bdrDirty" hidden>
                          <i class="fa-solid fa-circle"></i> Unsaved changes
                      </span>
                      <div class="bd-actions">
                          <a href="notice-footer.php" class="bd-btn bd-btn-ghost" id="ofCancel">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" name="save_others_footer" value="1" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i> Update / Save
                          </button>
                      </div>
                  </div>
              </form>

              <form method="post" id="ofDeleteForm" style="display:none"></form>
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
    }
    document.querySelectorAll('.bd-tab[data-lc]').forEach(function (b) {
        b.addEventListener('click', function () {
            activate(b.closest('.bd-tabgroup') || document, b.dataset.lc);
        });
    });
    // Open the tab that holds an invalid field
    document.addEventListener('invalid', function (e) {
        var pane = e.target.closest ? e.target.closest('.bdr-panel') : null;
        if (pane) activate(pane.closest('.bd-tabgroup') || document, paneKey(pane));
    }, true);

    // ---- Status switches (text follows checkbox) ----
    [['ofStatus', 'ofStatusText'], ['linkStatus', 'linkStatusText']].forEach(function (p) {
        var c = document.getElementById(p[0]), t = document.getElementById(p[1]);
        if (!c || !t) return;
        c.addEventListener('change', function () {
            t.textContent = c.checked ? 'Active' : 'Inactive';
            t.className = c.checked ? 'of-active' : 'of-inactive';
        });
    });

    // ---- Dirty indicator ----
    var form  = document.getElementById('ofForm');
    var dirty = document.getElementById('bdrDirty');
    function markDirty() { if (dirty) dirty.hidden = false; }
    if (form) form.addEventListener('input', markDirty);

    // ---- Logo picker + drag & drop ----
    var input   = document.getElementById('footer_logo');
    var preview = document.getElementById('footerLogoPreview');
    var drop    = document.getElementById('bdrDrop');
    var empty   = document.getElementById('bdrDropEmpty');
    var change  = document.getElementById('bdrDropChange');
    var nameEl  = document.getElementById('bdrFileName');
    var ALLOWED = ['image/jpeg','image/png','image/webp','image/gif'];
    var MAX = 3145728;

    function showFile(file) {
        if (!file) return;
        if (ALLOWED.indexOf(file.type) === -1 || file.size > MAX) {
            alert('Choose a JPG, PNG, WEBP or GIF image up to 3 MB.');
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

    // ---- Logo preview background switch ----
    document.querySelectorAll('.bd-seg button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('.bd-seg button').forEach(function (x) { x.classList.toggle('active', x === b); });
            if (drop) drop.classList.toggle('dark', b.dataset.bg === 'dark');
        });
    });

    // ---- Toasts ----
    document.querySelectorAll('.bd-toast').forEach(function (t) {
        function close() { t.classList.add('leaving'); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });

    // ---- Jump to the link editor when editing ----
    if (location.search.indexOf('edit_link=') !== -1) {
        var ed = document.getElementById('bdLinkForm');
        if (ed) setTimeout(function () { ed.scrollIntoView({behavior: 'smooth', block: 'center'}); }, 150);
    }
});
</script>

  </body>

</html>