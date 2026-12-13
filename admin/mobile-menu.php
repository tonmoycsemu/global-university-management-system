<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Check admin/config.php: MySQLi $conn missing.');
}

$conn->set_charset('utf8mb4');

function mme($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function mmgo($m) {
    header('Location: mobile-menu.php?msg=' . urlencode($m));
    exit;
}

function mmDescendantIds($items, $parentId) {
    $ids = [];
    foreach ($items as $item) {
        if ((int)($item['parent_id'] ?? 0) === (int)$parentId) {
            $childId = (int)$item['id'];
            $ids[] = $childId;
            $ids = array_merge($ids, mmDescendantIds($items, $childId));
        }
    }
    return $ids;
}

$codes = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'French',
    'es' => 'Spanish',
    'ru' => 'Russian'
];

$r = $conn->query("SELECT * FROM mobile_menu_settings WHERE id=1");
$settings = $r ? $r->fetch_assoc() : [];

if (!$settings) {
    $conn->query("INSERT IGNORE INTO mobile_menu_settings(id,status) VALUES(1,'Active')");
    $r = $conn->query("SELECT * FROM mobile_menu_settings WHERE id=1");
    $settings = $r ? $r->fetch_assoc() : [];
}

$error = '';

$itemsForValidation = [];
$menuResult = $conn->query("SELECT id, parent_id FROM mobile_menu_items");
while ($menuResult && $menuRow = $menuResult->fetch_assoc()) {
    $itemsForValidation[] = $menuRow;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    if ($action === 'settings') {

        $v = [
            'status' => (($_POST['status'] ?? '') === 'Active' ? 'Active' : 'Inactive'),
            'facebook_url' => trim($_POST['facebook_url'] ?? ''),
            'instagram_url' => trim($_POST['instagram_url'] ?? ''),
            'linkedin_url' => trim($_POST['linkedin_url'] ?? ''),
            'youtube_url' => trim($_POST['youtube_url'] ?? '')
        ];

        foreach ($codes as $c => $n) {
            foreach (['phone_text', 'location', 'follow_us'] as $f) {
                $v[$f . '_' . $c] = trim($_POST[$f . '_' . $c] ?? '');
            }
        }

        $cols = array_keys($v);
        $set = implode(',', array_map(fn($x) => "`$x`=?", $cols));
        $st = $conn->prepare("UPDATE mobile_menu_settings SET $set WHERE id=1");

        $types = str_repeat('s', count($v));
        $vals = array_values($v);
        $st->bind_param($types, ...$vals);

        if ($st->execute()) {
            mmgo('Settings saved.');
        } else {
            $error = 'Settings save failed: ' . $st->error;
        }
    }

    if ($action === 'item') {

        $id = (int)($_POST['id'] ?? 0);
        $parent = (int)($_POST['parent_id'] ?? 0);
        $parent = $parent ?: null;

        if ($id && $parent) {
            $blockedParents = array_merge([$id], mmDescendantIds($itemsForValidation, $id));
            if (in_array((int)$parent, $blockedParents, true)) {
                $error = 'Invalid parent: a menu item cannot be placed inside itself or one of its descendants.';
            }
        }

        $labels = [];

        foreach ($codes as $c => $n) {
            $labels[$c] = trim($_POST['label_' . $c] ?? '');
        }

        $url = trim($_POST['url'] ?? '#');
        $order = (int)($_POST['sort_order'] ?? 0);
        $status = (($_POST['item_status'] ?? '') === 'Active' ? 'Active' : 'Inactive');

        /* Bind type strings: nullable parent id, five language labels, URL, order and status. */

        if (!$error && $id) {

            $st = $conn->prepare("
                UPDATE mobile_menu_items
                SET parent_id=?,
                    label_en=?,
                    label_bn=?,
                    label_fr=?,
                    label_es=?,
                    label_ru=?,
                    url=?,
                    sort_order=?,
                    status=?
                WHERE id=?
            ");

            $st->bind_param(
                'issssssisi',
                $parent,
                $labels['en'],
                $labels['bn'],
                $labels['fr'],
                $labels['es'],
                $labels['ru'],
                $url,
                $order,
                $status,
                $id
            );

        } elseif (!$error) {

            $st = $conn->prepare("
                INSERT INTO mobile_menu_items(
                    parent_id,
                    label_en,
                    label_bn,
                    label_fr,
                    label_es,
                    label_ru,
                    url,
                    sort_order,
                    status
                )
                VALUES(?,?,?,?,?,?,?,?,?)
            ");

            $st->bind_param(
                'issssssis',
                $parent,
                $labels['en'],
                $labels['bn'],
                $labels['fr'],
                $labels['es'],
                $labels['ru'],
                $url,
                $order,
                $status
            );
        }

        if (!$error && isset($st) && $st->execute()) {
            mmgo('Menu item saved.');
        } elseif (!$error) {
            $error = 'Save failed: ' . ($st->error ?? $conn->error);
        }
    }

    if ($action === 'delete') {

        $id = (int)$_POST['id'];

        $deleteIds = array_merge([$id], mmDescendantIds($itemsForValidation, $id));
        $placeholders = implode(',', array_fill(0, count($deleteIds), '?'));
        $types = str_repeat('i', count($deleteIds));

        $st = $conn->prepare("DELETE FROM mobile_menu_items WHERE id IN ($placeholders)");
        $st->bind_param($types, ...$deleteIds);
        $st->execute();

        mmgo('Menu item and all nested descendants deleted.');
    }
}

$edit = null;

if (isset($_GET['edit'])) {

    $id = (int)$_GET['edit'];

    $st = $conn->prepare("SELECT * FROM mobile_menu_items WHERE id=?");
    $st->bind_param('i', $id);
    $st->execute();

    $edit = $st->get_result()->fetch_assoc();
}

$items = [];

$r = $conn->query("
    SELECT *
    FROM mobile_menu_items
    ORDER BY COALESCE(parent_id,0), sort_order, id
");

while ($r && $x = $r->fetch_assoc()) {
    $items[] = $x;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Mobile Menu &middot; Admin Panel</title>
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
          $mmActive = ($settings['status'] ?? 'Active') === 'Active';
          $isEdit   = !empty($edit);
          $editActive = $isEdit ? (($edit['status'] ?? 'Active') === 'Active') : true;

          /* Menu tree (display order only): parent -> children, with depth. */
          $mmChildren = [];
          foreach ($items as $it) {
              $mmChildren[(int)($it['parent_id'] ?? 0)][] = $it;
          }
          $mmRows = [];
          $mmSeen = [];
          $mmWalk = function ($pid, $depth) use (&$mmWalk, &$mmChildren, &$mmRows, &$mmSeen) {
              foreach ($mmChildren[$pid] ?? [] as $it) {
                  if (isset($mmSeen[(int)$it['id']])) continue;
                  $mmSeen[(int)$it['id']] = true;
                  $mmRows[] = [$it, $depth];
                  $mmWalk((int)$it['id'], $depth + 1);
              }
          };
          $mmWalk(0, 0);
          foreach ($items as $it) {            // items whose parent no longer exists
              if (!isset($mmSeen[(int)$it['id']])) {
                  $mmSeen[(int)$it['id']] = true;
                  $mmRows[] = [$it, 0];
                  $mmWalk((int)$it['id'], 1);
              }
          }
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if (isset($_GET['msg'])): ?>
                      <div class="bd-toast bd-toast-success" role="status">
                          <i class="fa-solid fa-circle-check"></i>
                          <span><?= mme($_GET['msg']) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
                  <?php if ($error): ?>
                      <div class="bd-toast bd-toast-error" role="alert">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          <span><?= mme($error) ?></span>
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
                          <strong>Mobile Menu</strong>
                      </nav>
                      <h1 class="bd-h1">Mobile Menu</h1>
                      <p class="bd-sub">Navigation, five-language labels, contact details and social links.</p>
                  </div>

                  <div class="bd-status">
                      <span class="bd-pill <?= $mmActive ? 'is-active' : 'is-inactive' ?>">
                          <span class="bd-dot"></span>
                          <?= $mmActive ? 'Active' : 'Inactive' ?>
                      </span>
                  </div>
              </header>

              <!-- ================= Settings & contact ================= -->
              <form method="post" id="mmSettingsForm">

                  <input type="hidden" name="action" value="settings">

                  <div class="bd-layout">

                      <section class="bd-card bd-tabgroup">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                              <div>
                                  <h2>Menu Settings &amp; Contact</h2>
                                  <p>Contact text shown in the mobile menu, in every language.</p>
                              </div>
                          </div>

                          <div class="bd-tabs" role="tablist" aria-label="Languages">
                              <?php foreach ($codes as $c => $n): ?>
                                  <button type="button" role="tab"
                                      class="bd-tab <?= $c === 'en' ? 'active' : '' ?>"
                                      data-lc="<?= $c ?>"
                                      aria-selected="<?= $c === 'en' ? 'true' : 'false' ?>">
                                      <span class="bd-tab-code"><?= strtoupper($c) ?></span>
                                      <?= mme($n) ?>
                                  </button>
                              <?php endforeach; ?>
                          </div>

                          <?php foreach ($codes as $c => $n): ?>
                              <section class="bdr-panel <?= $c === 'en' ? 'active' : '' ?>" data-pane="<?= $c ?>" role="tabpanel">
                                  <div class="bd-group">
                                      <h3 class="bd-group-title">Contact Display</h3>
                                      <div class="bd-grid">
                                          <div class="bd-field">
                                              <label for="phone_text_<?= $c ?>">Phone Display Text</label>
                                              <div class="bd-input-icon">
                                                  <i class="fa-solid fa-phone"></i>
                                                  <input type="text" id="phone_text_<?= $c ?>" name="phone_text_<?= $c ?>" value="<?= mme($settings['phone_text_' . $c] ?? '') ?>">
                                              </div>
                                          </div>
                                          <div class="bd-field">
                                              <label for="location_<?= $c ?>">Location</label>
                                              <div class="bd-input-icon">
                                                  <i class="fa-solid fa-location-dot"></i>
                                                  <input type="text" id="location_<?= $c ?>" name="location_<?= $c ?>" value="<?= mme($settings['location_' . $c] ?? '') ?>">
                                              </div>
                                          </div>
                                      </div>
                                  </div>
                                  <div class="bd-group">
                                      <h3 class="bd-group-title">Social Heading</h3>
                                      <div class="bd-field">
                                          <label for="follow_us_<?= $c ?>">Follow Us Heading</label>
                                          <input type="text" id="follow_us_<?= $c ?>" name="follow_us_<?= $c ?>" value="<?= mme($settings['follow_us_' . $c] ?? '') ?>">
                                      </div>
                                  </div>
                              </section>
                          <?php endforeach; ?>
                      </section>

                      <aside class="bd-aside">

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-green"><i class="fa-solid fa-eye"></i></span>
                                  <div>
                                      <h2>Visibility</h2>
                                      <p>Applied when you click Save Settings.</p>
                                  </div>
                              </div>
                              <label class="bd-toggle" for="mmStatus">
                                  <input type="checkbox" name="status" id="mmStatus" value="Active" <?= $mmActive ? 'checked' : '' ?>>
                                  <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                  <span class="bd-toggle-text">
                                      <strong id="mmStatusText" class="<?= $mmActive ? 'of-active' : 'of-inactive' ?>"><?= $mmActive ? 'Active' : 'Inactive' ?></strong>
                                      <small>Show the mobile menu on the website</small>
                                  </span>
                              </label>
                          </section>

                          <section class="bd-card">
                              <div class="bd-card-head">
                                  <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-share-nodes"></i></span>
                                  <div>
                                      <h2>Social Media</h2>
                                      <p>Same for every language.</p>
                                  </div>
                              </div>
                              <div class="bd-stack">
                                  <?php foreach (['facebook', 'instagram', 'linkedin', 'youtube'] as $s): ?>
                                      <div class="bd-field">
                                          <label for="<?= $s ?>_url"><?= ucfirst($s) ?> URL</label>
                                          <div class="bd-input-icon bd-social-<?= $s ?>">
                                              <i class="fa-brands fa-<?= $s ?>"></i>
                                              <input type="text" id="<?= $s ?>_url" name="<?= $s ?>_url" value="<?= mme($settings[$s . '_url'] ?? '') ?>" placeholder="https://">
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
                          <a href="mobile-menu.php" class="bd-btn bd-btn-ghost">
                              <i class="fa-solid fa-xmark"></i> Cancel
                          </a>
                          <button type="submit" class="bd-btn bd-btn-primary">
                              <i class="fa-solid fa-floppy-disk"></i> Save Settings
                          </button>
                      </div>
                  </div>
              </form>


              <!-- ================= Menu items ================= -->
              <div class="bd-layout bd-section-gap">

                  <!-- Items tree -->
                  <section class="bd-card">
                      <div class="bd-card-head">
                          <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-sitemap"></i></span>
                          <div>
                              <h2>Existing Menu Items</h2>
                              <p><?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?>, shown with their nesting.</p>
                          </div>
                          <a class="bd-btn bd-btn-primary bd-btn-sm bd-head-btn" href="mobile-menu.php#bdItemForm">
                              <i class="fa-solid fa-plus"></i> New Item
                          </a>
                      </div>

                      <div class="bd-table-wrap">
                          <table class="bd-table">
                              <thead>
                                  <tr>
                                      <th>ID</th>
                                      <th>English label</th>
                                      <th>Parent</th>
                                      <th>URL</th>
                                      <th>Order</th>
                                      <th>Status</th>
                                      <th class="bd-th-actions">Actions</th>
                                  </tr>
                              </thead>
                              <tbody>
                                  <?php foreach ($mmRows as [$it, $depth]): ?>
                                      <tr class="<?= $isEdit && (int)$edit['id'] === (int)$it['id'] ? 'is-editing' : '' ?>">
                                          <td>#<?= (int)$it['id'] ?></td>
                                          <td>
                                              <span class="bd-branch" style="padding-left:<?= (int)$depth * 22 ?>px">
                                                  <?php if ($depth > 0): ?><i class="fa-solid fa-turn-up fa-rotate-90 bd-branch-icon"></i><?php endif; ?>
                                                  <strong><?= mme($it['label_en']) ?></strong>
                                              </span>
                                          </td>
                                          <td><?= $it['parent_id'] ? '#' . (int)$it['parent_id'] : '<span class="bd-tag bd-tag-blue">Top Level</span>' ?></td>
                                          <td><span class="bd-url" title="<?= mme($it['url']) ?>"><?= mme($it['url']) ?></span></td>
                                          <td><?= (int)$it['sort_order'] ?></td>
                                          <td>
                                              <span class="bd-st <?= $it['status'] === 'Active' ? 'on' : 'off' ?>">
                                                  <i class="fa-solid fa-power-off"></i> <?= mme($it['status']) ?>
                                              </span>
                                          </td>
                                          <td class="bd-td-actions">
                                              <a class="bd-icon-btn" href="?edit=<?= (int)$it['id'] ?>#bdItemForm" title="Edit">
                                                  <i class="fa-solid fa-pen-to-square"></i>
                                              </a>
                                              <form method="post" class="bd-inline" onsubmit="return confirm('Delete item and all children?')">
                                                  <input type="hidden" name="action" value="delete">
                                                  <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                                                  <button class="bd-icon-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                              </form>
                                          </td>
                                      </tr>
                                  <?php endforeach; ?>

                                  <?php if (!$items): ?>
                                      <tr><td colspan="7" class="bd-empty">No menu items yet.</td></tr>
                                  <?php endif; ?>
                              </tbody>
                          </table>
                      </div>
                  </section>

                  <!-- Add / edit -->
                  <aside class="bd-aside">

                      <section class="bd-card bd-tabgroup" id="bdItemForm">
                          <div class="bd-card-head">
                              <span class="bd-icon <?= $isEdit ? 'bd-icon-violet' : 'bd-icon-green' ?>">
                                  <i class="fa-solid <?= $isEdit ? 'fa-pen-to-square' : 'fa-plus' ?>"></i>
                              </span>
                              <div>
                                  <h2><?= $isEdit ? 'Edit' : 'Add' ?> Menu Item</h2>
                                  <p><?= $isEdit ? 'Update the selected item.' : 'Create a menu or submenu item.' ?></p>
                              </div>
                          </div>

                          <form method="post" id="mmItemForm">

                              <input type="hidden" name="action" value="item">
                              <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">

                              <div class="bd-field">
                                  <label for="parent_id">Parent menu</label>
                                  <select name="parent_id" id="parent_id">
                                      <option value="0" <?= empty($edit['parent_id']) ? 'selected' : '' ?>>Top Level</option>
                                      <?php
                                          $blockedParents = [];
                                          if (!empty($edit['id'])) {
                                              $blockedParents = array_merge(
                                                  [(int)$edit['id']],
                                                  mmDescendantIds($items, (int)$edit['id'])
                                              );
                                          }

                                          // Render the full hierarchy with indentation.
                                          $renderParentOptions = function($parentId = 0, $depth = 0) use (&$renderParentOptions, $items, $blockedParents, $edit) {
                                              foreach ($items as $it) {
                                                  if ((int)($it['parent_id'] ?? 0) !== (int)$parentId) {
                                                      continue;
                                                  }

                                                  $itemId = (int)$it['id'];
                                                  if (in_array($itemId, $blockedParents, true)) {
                                                      continue;
                                                  }

                                                  $selected = ((int)($edit['parent_id'] ?? 0) === $itemId) ? 'selected' : '';
                                                  $prefix = str_repeat('— ', $depth);
                                                  echo '<option value="' . $itemId . '" ' . $selected . '>' .
                                                       mme($prefix . '#' . $itemId . ' — ' . $it['label_en']) .
                                                       '</option>';

                                                  $renderParentOptions($itemId, $depth + 1);
                                              }
                                          };
                                          $renderParentOptions();
                                      ?>
                                  </select>
                                  <small class="bd-help">Select any existing item as the parent to create a submenu or a deeper nested submenu.</small>
                              </div>

                              <div class="bd-tabs bd-tabs-sm" role="tablist" aria-label="Label languages">
                                  <?php foreach ($codes as $c => $n): ?>
                                      <button type="button" role="tab"
                                          class="bd-tab <?= $c === 'en' ? 'active' : '' ?>"
                                          data-lc="<?= $c ?>"
                                          aria-selected="<?= $c === 'en' ? 'true' : 'false' ?>">
                                          <?= strtoupper($c) ?>
                                      </button>
                                  <?php endforeach; ?>
                              </div>

                              <?php foreach ($codes as $c => $n): ?>
                                  <div class="bdr-panel <?= $c === 'en' ? 'active' : '' ?>" data-pane="<?= $c ?>">
                                      <div class="bd-field">
                                          <label for="label_<?= $c ?>">Menu label (<?= mme($n) ?>)</label>
                                          <input type="text" id="label_<?= $c ?>" name="label_<?= $c ?>" value="<?= mme($edit['label_' . $c] ?? '') ?>">
                                      </div>
                                  </div>
                              <?php endforeach; ?>

                              <div class="bd-stack bd-mt">
                                  <div class="bd-field">
                                      <label for="item_url">URL</label>
                                      <div class="bd-input-icon">
                                          <i class="fa-solid fa-link"></i>
                                          <input type="text" id="item_url" name="url" value="<?= mme($edit['url'] ?? 'javascript:void(0);') ?>">
                                      </div>
                                  </div>

                                  <div class="bd-field">
                                      <label for="sort_order">Sort order</label>
                                      <input type="number" id="sort_order" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>">
                                  </div>
                              </div>

                              <label class="bd-toggle bd-mt" for="itemStatus">
                                  <input type="checkbox" name="item_status" id="itemStatus" value="Active" <?= $editActive ? 'checked' : '' ?>>
                                  <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                  <span class="bd-toggle-text">
                                      <strong id="itemStatusText" class="<?= $editActive ? 'of-active' : 'of-inactive' ?>"><?= $editActive ? 'Active' : 'Inactive' ?></strong>
                                      <small>Show this item in the menu</small>
                                  </span>
                              </label>

                              <div class="bd-form-actions">
                                  <a class="bd-btn bd-btn-ghost" href="mobile-menu.php#bdItemForm">
                                      <i class="fa-solid fa-xmark"></i> Clear
                                  </a>
                                  <button type="submit" class="bd-btn bd-btn-primary">
                                      <i class="fa-solid fa-floppy-disk"></i> Save Menu Item
                                  </button>
                              </div>
                          </form>
                      </section>

                      <section class="bd-card bd-note-card">
                          <div class="bd-card-head">
                              <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-lightbulb"></i></span>
                              <div>
                                  <h2>How to create nested menus</h2>
                              </div>
                          </div>
                          <p class="bd-hint bd-hint-top">
                              Choose <strong>Top Level</strong> for a main menu item. Select <strong>Faculty</strong> as the parent to add
                              Faculty Members and Departments. Then select <strong>Departments</strong> as the parent to add
                              CSE, SWE, DS, EEE, BBA, Economics, English and Law. You can create further nested levels by
                              selecting an existing submenu as its parent.
                          </p>
                      </section>

                  </aside>
              </div>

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
            
        });
    });
    document.addEventListener('invalid', function (e) {
        var pane = e.target.closest ? e.target.closest('.bdr-panel') : null;
        if (pane) activate(pane.closest('.bd-tabgroup') || document, paneKey(pane));
    }, true);

    // ---- Status switches (text follows checkbox) ----
    [['mmStatus', 'mmStatusText'], ['itemStatus', 'itemStatusText']].forEach(function (p) {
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
    var mainForm = document.getElementById('mmSettingsForm');
    if (mainForm) mainForm.addEventListener('input', markDirty);

    // ---- Toasts ----
    document.querySelectorAll('.bd-toast').forEach(function (t) {
        function close() { t.classList.add('leaving'); setTimeout(function () { t.remove(); }, 300); }
        t.querySelector('.bd-toast-close').addEventListener('click', close);
        if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
    });

    // ---- Jump to the item editor when editing ----
    if (location.search.indexOf('edit=') !== -1) {
        var ed = document.getElementById('bdItemForm');
        if (ed) setTimeout(function () { ed.scrollIntoView({behavior: 'smooth', block: 'center'}); }, 150);
    }
});
</script>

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

  </body>

</html>