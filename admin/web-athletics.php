<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

function athEsc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function athJson($value) {
    $decoded = json_decode((string)$value, true);
    return is_array($decoded) ? $decoded : [];
}
function athUpload($field, $oldPath = '') {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return $oldPath;
    }
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("Upload failed for " . $field);
    }
    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException("Each image must be 5 MB or smaller.");
    }
    $tmp = $_FILES[$field]['tmp_name'];
    $mime = mime_content_type($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException("Only JPG, PNG, WEBP and GIF images are allowed.");
    }
    $relativeDir = "uploads/athletics/";
    $absoluteDir = __DIR__ . "/../" . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true)) {
        throw new RuntimeException("Could not create uploads/athletics directory.");
    }
    $filename = uniqid("ath_", true) . "." . $allowed[$mime];
    if (!move_uploaded_file($tmp, $absoluteDir . $filename)) {
        throw new RuntimeException("Could not save uploaded image.");
    }
    return $relativeDir . $filename;
}
function athTranslations($input) {
    $languages = ['en', 'bn', 'fr', 'es', 'ru'];
    $result = [];
    foreach ($languages as $language) {
        $result[$language] = trim((string)($input[$language] ?? ''));
    }
    return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$success = '';
$error = '';
$allowedActions = ['save_settings','save_gallery','toggle_gallery','delete_gallery','save_card','toggle_card','delete_card'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if (!in_array($action, $allowedActions, true)) {
            throw new RuntimeException("Invalid action.");
        }

        if ($action === 'save_settings') {
            $currentResult = $conn->query("SELECT * FROM athletics_page_settings WHERE id=1");
            $current = $currentResult ? $currentResult->fetch_assoc() : [];
            $leftImage = athUpload('left_image', $current['left_image'] ?? 'assets/images/campus/10.jpg');
            $rightImage = athUpload('right_image', $current['right_image'] ?? 'assets/images/campus/11.jpg');

            $stmt = $conn->prepare("UPDATE athletics_page_settings SET left_image=?, left_description=?, right_heading=?, right_description=?, right_image=?, gallery_heading=?, wellness_heading=?, is_active=? WHERE id=1");
            if (!$stmt) throw new RuntimeException($conn->error);
            $leftDescription = athTranslations($_POST['left_description'] ?? []);
            $rightHeading = athTranslations($_POST['right_heading'] ?? []);
            $rightDescription = athTranslations($_POST['right_description'] ?? []);
            $galleryHeading = athTranslations($_POST['gallery_heading'] ?? []);
            $wellnessHeading = athTranslations($_POST['wellness_heading'] ?? []);
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $stmt->bind_param("sssssssi", $leftImage, $leftDescription, $rightHeading, $rightDescription, $rightImage, $galleryHeading, $wellnessHeading, $isActive);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            $success = "Athletics page settings updated successfully.";
        }

        if ($action === 'save_gallery') {
            $id = (int)($_POST['id'] ?? 0);
            $old = [];
            if ($id > 0) {
                $stmt = $conn->prepare("SELECT * FROM athletics_gallery WHERE id=?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $old = $stmt->get_result()->fetch_assoc() ?: [];
                $stmt->close();
            }
            $image = athUpload('gallery_image', $old['image_path'] ?? '');
            $popup = athUpload('gallery_popup', $old['popup_path'] ?? '');
            if (!$image) throw new RuntimeException("Please select a gallery thumbnail image.");
            if (!$popup) $popup = $image;
            $order = (int)($_POST['sort_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE athletics_gallery SET image_path=?, popup_path=?, sort_order=?, is_active=? WHERE id=?");
                $stmt->bind_param("ssiii", $image, $popup, $order, $active, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO athletics_gallery (image_path,popup_path,sort_order,is_active) VALUES (?,?,?,?)");
                $stmt->bind_param("ssii", $image, $popup, $order, $active);
            }
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            $success = "Gallery item saved successfully.";
        }

        if ($action === 'toggle_gallery' || $action === 'delete_gallery') {
            $id = (int)($_POST['id'] ?? 0);
            if ($action === 'toggle_gallery') {
                $stmt = $conn->prepare("UPDATE athletics_gallery SET is_active=IF(is_active=1,0,1) WHERE id=?");
            } else {
                $stmt = $conn->prepare("DELETE FROM athletics_gallery WHERE id=?");
            }
            $stmt->bind_param("i", $id);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            $success = $action === 'toggle_gallery' ? "Gallery status changed." : "Gallery item deleted.";
        }

        if ($action === 'save_card') {
            $id = (int)($_POST['id'] ?? 0);
            $old = [];
            if ($id > 0) {
                $stmt = $conn->prepare("SELECT * FROM athletics_cards WHERE id=?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $old = $stmt->get_result()->fetch_assoc() ?: [];
                $stmt->close();
            }
            $image = athUpload('card_image', $old['image_path'] ?? '');
            if (!$image) throw new RuntimeException("Please select a card image.");
            $title = athTranslations($_POST['title'] ?? []);
            $description = athTranslations($_POST['description'] ?? []);
            $order = (int)($_POST['sort_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE athletics_cards SET image_path=?, title_i18n=?, description_i18n=?, sort_order=?, is_active=? WHERE id=?");
                $stmt->bind_param("sssiii", $image, $title, $description, $order, $active, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO athletics_cards (image_path,title_i18n,description_i18n,sort_order,is_active) VALUES (?,?,?,?,?)");
                $stmt->bind_param("sssii", $image, $title, $description, $order, $active);
            }
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            $success = "Athletics card saved successfully.";
        }

        if ($action === 'toggle_card' || $action === 'delete_card') {
            $id = (int)($_POST['id'] ?? 0);
            if ($action === 'toggle_card') {
                $stmt = $conn->prepare("UPDATE athletics_cards SET is_active=IF(is_active=1,0,1) WHERE id=?");
            } else {
                $stmt = $conn->prepare("DELETE FROM athletics_cards WHERE id=?");
            }
            $stmt->bind_param("i", $id);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            $success = $action === 'toggle_card' ? "Card status changed." : "Card deleted.";
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$settingsResult = $conn->query("SELECT * FROM athletics_page_settings WHERE id=1");
$settings = $settingsResult ? ($settingsResult->fetch_assoc() ?: []) : [];
$galleryItems = [];
$galleryResult = $conn->query("SELECT * FROM athletics_gallery ORDER BY sort_order ASC, id ASC");
if ($galleryResult) while ($row = $galleryResult->fetch_assoc()) $galleryItems[] = $row;
$cardItems = [];
$cardResult = $conn->query("SELECT * FROM athletics_cards ORDER BY sort_order ASC, id ASC");
if ($cardResult) while ($row = $cardResult->fetch_assoc()) $cardItems[] = $row;

$editGallery = null;
if (isset($_GET['edit_gallery'])) {
    $id = (int)$_GET['edit_gallery'];
    $stmt = $conn->prepare("SELECT * FROM athletics_gallery WHERE id=?");
    $stmt->bind_param("i", $id); $stmt->execute();
    $editGallery = $stmt->get_result()->fetch_assoc(); $stmt->close();
}
$editCard = null;
if (isset($_GET['edit_card'])) {
    $id = (int)$_GET['edit_card'];
    $stmt = $conn->prepare("SELECT * FROM athletics_cards WHERE id=?");
    $stmt->bind_param("i", $id); $stmt->execute();
    $editCard = $stmt->get_result()->fetch_assoc(); $stmt->close();
}

$languages = ['en'=>'English','bn'=>'বাংলা','fr'=>'French','es'=>'Spanish','ru'=>'Russian'];
$leftDesc = athJson($settings['left_description'] ?? '');
$rightHeading = athJson($settings['right_heading'] ?? '');
$rightDesc = athJson($settings['right_description'] ?? '');
$galleryHeading = athJson($settings['gallery_heading'] ?? '');
$wellnessHeading = athJson($settings['wellness_heading'] ?? '');
$editGalleryActive = $editGallery['is_active'] ?? 1;
$editCardActive = $editCard['is_active'] ?? 1;
$editCardTitle = athJson($editCard['title_i18n'] ?? '');
$editCardDescription = athJson($editCard['description_i18n'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Athletics</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
    .ath-ui {
        --blue: #1d4fe0;
        --blue-d: #1741bd;
        --red: #ee3b3b;
        --ink: #0f172a;
        --muted: #64748b;
        --line: #e8ebf1;
        --soft: #f4f5f8;
        --green-bg: #dcf5e3;
        --green: #17803d;
        color: var(--ink);
    }

    .ath-ui * {
        box-sizing: border-box;
    }

    html {
        scroll-behavior: smooth;
    }

    .ath-ui .ui-card {
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 24px;
        padding: 34px 40px;
        margin-bottom: 28px;
        box-shadow: 0 8px 30px rgba(15, 23, 42, .05);
    }

    @media (max-width: 768px) {
        .ath-ui .ui-card {
            padding: 22px 18px;
            border-radius: 18px;
        }
    }

    .ath-ui .ui-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .ath-ui .ui-title {
        display: flex;
        align-items: center;
        gap: 18px;
        margin: 0;
        font-size: 42px;
        font-weight: 800;
        letter-spacing: -.5px;
        line-height: 1.1;
    }

    .ath-ui .ui-title i {
        font-size: 38px;
    }

    @media (max-width: 768px) {
        .ath-ui .ui-title {
            font-size: 28px;
        }

        .ath-ui .ui-title i {
            font-size: 26px;
        }
    }

    .ath-ui .ui-sub {
        color: var(--muted);
        margin: 6px 0 0;
        font-size: 15px;
    }

    .ath-ui .ui-divider {
        border: 0;
        border-top: 1px solid var(--line);
        margin: 26px 0 22px;
    }

    .ath-ui .ui-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }

    .ath-ui .ui-pill {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 11px 20px;
        border: 1px solid var(--line);
        background: #fff;
        border-radius: 999px;
        font-weight: 700;
        font-size: 16px;
        color: var(--ink);
    }

    .ath-ui .ui-pill .dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #16a34a;
    }

    .ath-ui .ui-pill .dot.grey {
        background: #9aa3b2;
    }

    .ath-ui .ui-pill .dot.blue {
        background: var(--blue);
    }

    .ath-ui .ui-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 14px 26px;
        border-radius: 999px;
        border: 1px solid transparent;
        font-weight: 800;
        font-size: 16px;
        cursor: pointer;
        text-decoration: none;
        line-height: 1;
        transition: .15s;
    }

    .ath-ui .ui-btn-primary {
        background: var(--blue);
        color: #fff;
        box-shadow: 0 8px 18px rgba(29, 79, 224, .28);
    }

    .ath-ui .ui-btn-primary:hover {
        background: var(--blue-d);
        color: #fff;
        text-decoration: none;
    }

    .ath-ui .ui-btn-light {
        background: #fff;
        border-color: var(--line);
        color: var(--ink);
    }

    .ath-ui .ui-btn-light:hover {
        background: var(--soft);
        color: var(--ink);
        text-decoration: none;
    }

    .ath-ui .ui-btn:disabled {
        opacity: .45;
        cursor: not-allowed;
    }

    .ath-ui .ui-icon-btn {
        width: 50px;
        height: 46px;
        border-radius: 12px;
        border: 0;
        color: #fff;
        font-size: 16px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .ath-ui .ui-icon-btn.blue {
        background: var(--blue);
    }

    .ath-ui .ui-icon-btn.blue:hover {
        background: var(--blue-d);
    }

    .ath-ui .ui-icon-btn.red {
        background: var(--red);
    }

    .ath-ui .ui-icon-btn.red:hover {
        background: #d42a2a;
    }

    .ath-ui .ui-sec-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
        margin-bottom: 22px;
    }

    .ath-ui .ui-sec-title {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0;
        font-size: 26px;
        font-weight: 800;
    }

    .ath-ui .ui-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 36px;
        height: 36px;
        padding: 0 8px;
        border-radius: 10px;
        background: #eaf0ff;
        color: var(--blue);
        font-size: 16px;
        font-weight: 800;
    }

    .ath-ui .ui-langs {
        display: inline-flex;
        gap: 6px;
        flex-wrap: wrap;
    }

    .ath-ui .ui-lang-badge {
        font-size: 12px;
        font-weight: 800;
        padding: 3px 10px;
        border-radius: 999px;
        letter-spacing: .3px;
    }

    .ath-ui .ui-lang-badge.on {
        background: var(--green-bg);
        color: var(--green);
    }

    .ath-ui .ui-lang-badge.off {
        background: #eceef2;
        color: #9aa3b2;
    }

    .ath-ui .ui-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        background: var(--soft);
        border-radius: 16px;
        padding: 6px;
        margin-bottom: 22px;
    }

    .ath-ui .ui-tab-btn {
        border: 0;
        background: transparent;
        padding: 11px 22px;
        border-radius: 12px;
        font-weight: 800;
        font-size: 17px;
        color: #374151;
        cursor: pointer;
    }

    .ath-ui .ui-tab-btn:hover {
        background: rgba(255, 255, 255, .6);
    }

    .ath-ui .ui-tab-btn.active {
        background: #fff;
        color: var(--ink);
        box-shadow: 0 2px 8px rgba(15, 23, 42, .1);
    }

    .ath-ui .req {
        color: #e11d48;
    }

    .ath-ui .ui-pane {
        display: none;
    }

    .ath-ui .ui-pane.active {
        display: block;
    }

    .ath-ui .ui-fields {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        gap: 20px 18px;
    }

    @media (max-width: 768px) {
        .ath-ui .ui-fields > div {
            grid-column: span 12 !important;
        }
    }

    .ath-ui .ui-label {
        display: block;
        font-weight: 800;
        font-size: 15px;
        margin-bottom: 8px;
    }

    .ath-ui .ui-label small {
        color: var(--muted);
        font-weight: 600;
    }

    .ath-ui .ui-input {
        width: 100%;
        padding: 15px 18px;
        border: 1px solid #dfe3ea;
        border-radius: 14px;
        font-size: 16px;
        color: var(--ink);
        background: #fff;
        outline: none;
        font-family: inherit;
        line-height: 1.5;
    }

    .ath-ui .ui-input:focus {
        border-color: var(--blue);
        box-shadow: 0 0 0 4px rgba(29, 79, 224, .12);
    }

    .ath-ui textarea.ui-input {
        resize: vertical;
    }

    .ath-ui select.ui-input {
        appearance: auto;
    }

    .ath-ui .ui-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 320px;
        gap: 30px;
        align-items: start;
    }

    @media (max-width: 992px) {
        .ath-ui .ui-grid {
            grid-template-columns: 1fr;
        }
    }

    .ath-ui .ui-side {
        border: 1px solid var(--line);
        border-radius: 18px;
        padding: 20px;
        background: #fbfbfd;
    }

    .ath-ui .ui-side h6 {
        font-weight: 800;
        font-size: 16px;
        margin: 0 0 14px;
    }

    .ath-ui .ui-preview {
        width: 100%;
        aspect-ratio: 16 / 10;
        object-fit: cover;
        border-radius: 12px;
        border: 1px solid var(--line);
        display: block;
        background: #eef0f4;
    }

    .ath-ui .ui-drop {
        display: block;
        margin-top: 16px;
        border: 2px dashed #c3cff0;
        background: #f6f8ff;
        border-radius: 16px;
        padding: 18px;
        cursor: pointer;
        transition: .15s;
    }

    .ath-ui .ui-drop:hover {
        background: #eef2ff;
        border-color: var(--blue);
    }

    .ath-ui .ui-drop .ico {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: #e3eaff;
        color: var(--blue);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        margin-bottom: 10px;
    }

    .ath-ui .ui-drop strong {
        display: block;
        font-size: 16px;
        word-break: break-all;
    }

    .ath-ui .ui-drop span.hint {
        display: block;
        color: var(--muted);
        font-size: 13px;
        margin-top: 3px;
    }

    .ath-ui .ui-drop input {
        display: none;
    }

    .ath-ui .ui-meta-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-top: 22px;
    }

    @media (max-width: 560px) {
        .ath-ui .ui-meta-row {
            grid-template-columns: 1fr;
        }
    }

    /* toolbar */
    .ath-ui .ui-toolbar {
        display: flex;
        gap: 14px;
        flex-wrap: wrap;
        align-items: center;
        margin-bottom: 18px;
    }

    .ath-ui .ui-search {
        position: relative;
        flex: 1;
        min-width: 240px;
        max-width: 460px;
    }

    .ath-ui .ui-search i {
        position: absolute;
        left: 18px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--muted);
    }

    .ath-ui .ui-search input {
        padding-left: 46px;
    }

    .ath-ui .ui-count {
        color: var(--muted);
        font-weight: 700;
        font-size: 14px;
        margin-left: auto;
    }

    /* table */
    .ath-ui .ui-table-wrap {
        border: 1px solid var(--line);
        border-radius: 16px;
        overflow: hidden;
        overflow-x: auto;
    }

    .ath-ui .ui-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 860px;
    }

    .ath-ui .ui-table th {
        background: #f6f7f9;
        text-align: left;
        padding: 18px 20px;
        font-size: 15px;
        font-weight: 800;
        border-bottom: 1px solid var(--line);
    }

    .ath-ui .ui-table td {
        padding: 16px 20px;
        border-bottom: 1px solid var(--line);
        vertical-align: middle;
        font-size: 15px;
    }

    .ath-ui .ui-table tr:last-child td {
        border-bottom: 0;
    }

    .ath-ui .t-thumb {
        width: 96px;
        height: 62px;
        border-radius: 10px;
        object-fit: cover;
        border: 1px solid var(--line);
        background: #eef0f4;
        display: block;
    }

    .ath-ui .t-noimg {
        width: 96px;
        height: 62px;
        border-radius: 10px;
        border: 1px dashed #cbd2de;
        color: #9aa3b2;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    .ath-ui .t-main {
        font-weight: 800;
        font-size: 16px;
        margin-bottom: 6px;
        line-height: 1.35;
    }

    .ath-ui .t-meta {
        color: var(--muted);
        font-size: 13.5px;
        margin-bottom: 8px;
        display: flex;
        flex-wrap: wrap;
        gap: 6px 16px;
    }

    .ath-ui .t-meta i {
        margin-right: 5px;
    }

    .ath-ui .t-actions {
        display: flex;
        gap: 8px;
    }

    .ath-ui .t-actions form,
    .ath-ui form.inline {
        margin: 0;
        display: inline;
    }

    .ath-ui .ui-status {
        border: 0;
        cursor: pointer;
        font-weight: 800;
        font-size: 14px;
        padding: 7px 16px;
        border-radius: 999px;
    }

    .ath-ui .ui-status.on {
        background: var(--green-bg);
        color: var(--green);
    }

    .ath-ui .ui-status.off {
        background: #eceef2;
        color: #6b7280;
    }

    .ath-ui .ui-empty {
        text-align: center;
        color: var(--muted);
        padding: 40px 10px !important;
    }

    /* pager */
    .ath-ui .ui-pager {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin-top: 18px;
        color: var(--muted);
        font-weight: 700;
        font-size: 14px;
    }

    .ath-ui .ui-pager .btns {
        display: flex;
        gap: 8px;
    }

    .ath-ui .ui-pager button {
        padding: 10px 18px;
        font-size: 14px;
    }

    .ath-ui .ui-alert {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 16px 22px;
        border-radius: 16px;
        margin-bottom: 24px;
        font-weight: 700;
    }

    .ath-ui .ui-alert.success {
        background: var(--green-bg);
        color: var(--green);
    }

    .ath-ui .ui-alert.danger {
        background: #fde4e4;
        color: #b42318;
    }

    .ath-ui .ui-alert button {
        background: none;
        border: 0;
        font-size: 22px;
        cursor: pointer;
        color: inherit;
        line-height: 1;
    }

    /* modal */
    dialog.ath-modal {
        border: 0;
        border-radius: 24px;
        padding: 0;
        width: min(1080px, 95vw);
        max-height: 92vh;
        box-shadow: 0 30px 80px rgba(15, 23, 42, .35);
        color: #0f172a;
    }

    dialog.ath-modal::backdrop {
        background: rgba(15, 23, 42, .5);
    }

    dialog.ath-modal * {
        box-sizing: border-box;
    }

    dialog.ath-modal .ui-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 22px 30px;
        border-bottom: 1px solid #e8ebf1;
    }

    dialog.ath-modal .ui-modal-head h5 {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
    }

    dialog.ath-modal .ui-x {
        background: #f4f5f8;
        border: 0;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        font-size: 22px;
        cursor: pointer;
        line-height: 1;
    }

    dialog.ath-modal .ui-modal-body {
        padding: 26px 30px;
        overflow-y: auto;
        max-height: calc(92vh - 170px);
    }

    dialog.ath-modal .ui-modal-foot {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        padding: 18px 30px;
        border-top: 1px solid #e8ebf1;
        background: #fafbfc;
    }

    /* ---- athletics extras ---- */
    .ath-ui .ui-card {
        scroll-margin-top: 110px;
    }

    .ath-ui .ui-table {
        min-width: 720px;
    }

    .ath-ui .ui-shown {
        background: var(--green-bg);
        color: var(--green);
        font-size: 13px;
        font-weight: 800;
        padding: 4px 12px;
        border-radius: 999px;
    }

    .ath-ui a.ui-icon-btn {
        color: #fff;
        text-decoration: none;
    }

    .ath-ui .t-sub {
        color: var(--muted);
        font-size: 13.5px;
        margin-bottom: 8px;
        max-width: 560px;
    }

    .ath-ui .ui-two {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    @media (max-width: 640px) {
        .ath-ui .ui-two {
            grid-template-columns: 1fr;
        }
    }

    .ath-ui .ui-imgbox + .ui-imgbox {
        margin-top: 22px;
        padding-top: 20px;
        border-top: 1px dashed var(--line);
    }

    .ath-ui .ui-imgbox h6 {
        font-weight: 800;
        font-size: 15px;
        margin: 0 0 12px;
    }

    .ath-ui .ui-form-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-top: 26px;
    }

    .ath-ui .ui-switch {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;
        font-weight: 800;
        font-size: 16px;
        margin: 0;
    }

    .ath-ui .ui-switch input {
        display: none;
    }

    .ath-ui .ui-switch .slider {
        width: 50px;
        height: 28px;
        border-radius: 999px;
        background: #cbd2de;
        position: relative;
        transition: .2s;
        flex: 0 0 50px;
    }

    .ath-ui .ui-switch .slider::after {
        content: "";
        position: absolute;
        top: 3px;
        left: 3px;
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: #fff;
        transition: .2s;
        box-shadow: 0 1px 3px rgba(0, 0, 0, .3);
    }

    .ath-ui .ui-switch input:checked + .slider {
        background: #16a34a;
    }

    .ath-ui .ui-switch input:checked + .slider::after {
        transform: translateX(22px);
    }

    dialog.ath-modal.sm {
        width: min(760px, 95vw);
    }

    dialog.ath-modal .ui-two {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    @media (max-width: 640px) {
        dialog.ath-modal .ui-two {
            grid-template-columns: 1fr;
        }
    }

    dialog.ath-modal .ui-switch {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;
        font-weight: 800;
        font-size: 16px;
        margin: 0;
    }

    dialog.ath-modal .ui-switch input {
        display: none;
    }

    dialog.ath-modal .ui-switch .slider {
        width: 50px;
        height: 28px;
        border-radius: 999px;
        background: #cbd2de;
        position: relative;
        transition: .2s;
        flex: 0 0 50px;
    }

    dialog.ath-modal .ui-switch .slider::after {
        content: "";
        position: absolute;
        top: 3px;
        left: 3px;
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: #fff;
        transition: .2s;
        box-shadow: 0 1px 3px rgba(0, 0, 0, .3);
    }

    dialog.ath-modal .ui-switch input:checked + .slider {
        background: #16a34a;
    }

    dialog.ath-modal .ui-switch input:checked + .slider::after {
        transform: translateX(22px);
    }

    dialog.ath-modal .ui-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 14px 26px;
        border-radius: 999px;
        border: 1px solid transparent;
        font-weight: 800;
        font-size: 16px;
        cursor: pointer;
        text-decoration: none;
        line-height: 1;
    }

    dialog.ath-modal .ui-btn-primary {
        background: #1d4fe0;
        color: #fff;
        box-shadow: 0 8px 18px rgba(29, 79, 224, .28);
    }

    dialog.ath-modal .ui-btn-light {
        background: #fff;
        border-color: #e8ebf1;
        color: #0f172a;
    }

    dialog.ath-modal .ui-label {
        display: block;
        font-weight: 800;
        font-size: 15px;
        margin-bottom: 8px;
    }

    dialog.ath-modal .ui-label small {
        color: #64748b;
        font-weight: 600;
    }

    dialog.ath-modal .ui-input {
        width: 100%;
        padding: 15px 18px;
        border: 1px solid #dfe3ea;
        border-radius: 14px;
        font-size: 16px;
        background: #fff;
        outline: none;
        font-family: inherit;
        line-height: 1.5;
    }

    dialog.ath-modal .ui-input:focus {
        border-color: #1d4fe0;
        box-shadow: 0 0 0 4px rgba(29, 79, 224, .12);
    }

    dialog.ath-modal textarea.ui-input {
        resize: vertical;
    }

    dialog.ath-modal .ui-fields {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        gap: 20px 18px;
    }

    dialog.ath-modal .ui-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        background: #f4f5f8;
        border-radius: 16px;
        padding: 6px;
        margin-bottom: 22px;
    }

    dialog.ath-modal .ui-tab-btn {
        border: 0;
        background: transparent;
        padding: 11px 22px;
        border-radius: 12px;
        font-weight: 800;
        font-size: 17px;
        color: #374151;
        cursor: pointer;
    }

    dialog.ath-modal .ui-tab-btn.active {
        background: #fff;
        color: #0f172a;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .1);
    }

    dialog.ath-modal .ui-pane {
        display: none;
    }

    dialog.ath-modal .ui-pane.active {
        display: block;
    }

    dialog.ath-modal .req {
        color: #e11d48;
    }

    dialog.ath-modal .ui-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 320px;
        gap: 30px;
        align-items: start;
    }

    @media (max-width: 992px) {
        dialog.ath-modal .ui-grid {
            grid-template-columns: 1fr;
        }
    }

    dialog.ath-modal .ui-side {
        border: 1px solid #e8ebf1;
        border-radius: 18px;
        padding: 20px;
        background: #fbfbfd;
    }

    dialog.ath-modal .ui-side h6,
    dialog.ath-modal .ui-imgbox h6 {
        font-weight: 800;
        font-size: 16px;
        margin: 0 0 14px;
    }

    dialog.ath-modal .ui-preview {
        width: 100%;
        aspect-ratio: 16 / 10;
        object-fit: cover;
        border-radius: 12px;
        border: 1px solid #e8ebf1;
        display: block;
        background: #eef0f4;
    }

    dialog.ath-modal .ui-drop {
        display: block;
        margin-top: 16px;
        border: 2px dashed #c3cff0;
        background: #f6f8ff;
        border-radius: 16px;
        padding: 18px;
        cursor: pointer;
    }

    dialog.ath-modal .ui-drop .ico {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: #e3eaff;
        color: #1d4fe0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        margin-bottom: 10px;
    }

    dialog.ath-modal .ui-drop strong {
        display: block;
        font-size: 16px;
        word-break: break-all;
    }

    dialog.ath-modal .ui-drop span.hint {
        display: block;
        color: #64748b;
        font-size: 13px;
        margin-top: 3px;
    }

    dialog.ath-modal .ui-drop input {
        display: none;
    }

    dialog.ath-modal .ui-meta-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-top: 22px;
        align-items: end;
    }

    @media (max-width: 560px) {
        dialog.ath-modal .ui-meta-row {
            grid-template-columns: 1fr;
        }
    }

    dialog.ath-modal .ui-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 22px 30px;
        border-bottom: 1px solid #e8ebf1;
    }

    dialog.ath-modal .ui-modal-head h5 {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
    }

    dialog.ath-modal a.ui-x {
        background: #f4f5f8;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        font-size: 22px;
        line-height: 40px;
        text-align: center;
        color: #0f172a;
        text-decoration: none;
        display: inline-block;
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
    <?php

    if (!function_exists('athBadges')) {
        function athBadges($arr) {
            $h = '<span class="ui-langs">';
            foreach (['bn', 'fr', 'es', 'ru'] as $c) {
                $on = trim((string)($arr[$c] ?? '')) !== '';
                $h .= '<span class="ui-lang-badge ' . ($on ? 'on' : 'off') . '">' . strtoupper($c) . '</span>';
            }
            return $h . '</span>';
        }
    }
    if (!function_exists('athLangTabs')) {
        function athLangTabs($uid, $fields, $nameFn, $valFn) {
            $tabLabels = ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
            $fullNames = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];
            $out = '<div class="ui-lang-scope"><div class="ui-tabs">';
            $i = 0;
            foreach ($tabLabels as $code => $label) {
                $out .= '<button type="button" class="ui-tab-btn' . ($i === 0 ? ' active' : '') . '" data-pane="' . $uid . '-' . $code . '">'
                      . athEsc($label) . ($code === 'en' ? ' <span class="req">*</span>' : '') . '</button>';
                $i++;
            }
            $out .= '</div>';
            $i = 0;
            foreach ($tabLabels as $code => $label) {
                $out .= '<div class="ui-pane' . ($i === 0 ? ' active' : '') . '" id="' . $uid . '-' . $code . '"><div class="ui-fields">';
                foreach ($fields as $f) {
                    $name = $nameFn($code, $f['key']);
                    $val  = $valFn($code, $f['key']);
                    $col  = $f['col'] ?? 12;
                    $out .= '<div style="grid-column: span ' . (int)$col . '"><label class="ui-label">' . athEsc($f['label'])
                          . ' <small>(' . $fullNames[$code] . ')</small></label>';
                    $ph = isset($f['placeholder']) ? ' placeholder="' . athEsc($f['placeholder']) . '"' : '';
                    if (($f['type'] ?? 'input') === 'textarea') {
                        $out .= '<textarea name="' . athEsc($name) . '" class="ui-input" rows="' . (int)($f['rows'] ?? 3) . '"' . $ph . '>' . athEsc($val) . '</textarea>';
                    } else {
                        $out .= '<input type="text" name="' . athEsc($name) . '" class="ui-input" value="' . athEsc($val) . '"' . $ph . '>';
                    }
                    $out .= '</div>';
                }
                $out .= '</div></div>';
                $i++;
            }
            return $out . '</div>';
        }
    }

    $mainFieldDefs = [
        ['key' => 'left_description',  'label' => 'Left Description',  'col' => 12, 'type' => 'textarea', 'rows' => 4],
        ['key' => 'right_heading',     'label' => 'Right Heading',     'col' => 12],
        ['key' => 'right_description', 'label' => 'Right Description', 'col' => 12, 'type' => 'textarea', 'rows' => 4],
        ['key' => 'gallery_heading',   'label' => 'Gallery Section Heading', 'col' => 6],
        ['key' => 'wellness_heading',  'label' => 'Recreation & Wellness Section Heading', 'col' => 6],
    ];
    $mainValues = [
        'left_description'  => $leftDesc,
        'right_heading'     => $rightHeading,
        'right_description' => $rightDesc,
        'gallery_heading'   => $galleryHeading,
        'wellness_heading'  => $wellnessHeading,
    ];
    $mainName = function ($code, $k) { return $k . '[' . $code . ']'; };
    $mainVal  = function ($code, $k) use ($mainValues) { return $mainValues[$k][$code] ?? ''; };

    $cardFieldDefs = [
        ['key' => 'title',       'label' => 'Title',       'col' => 12, 'placeholder' => 'Card title'],
        ['key' => 'description', 'label' => 'Description', 'col' => 12, 'type' => 'textarea', 'rows' => 5, 'placeholder' => 'Card description'],
    ];
    $cardValues = ['title' => $editCardTitle, 'description' => $editCardDescription];
    $cardVal = function ($code, $k) use ($cardValues) { return $cardValues[$k][$code] ?? ''; };

    $galleryOpen = ($editGallery || isset($_GET['add_gallery']));
    $cardOpen    = ($editCard || isset($_GET['add_card']));
?>
                        <div class="ath-ui">
                            <!-- ============ HEADER ============ -->
                            <div class="ui-card" style="padding-bottom:26px;">
                                <div class="ui-head">
                                    <div>
                                        <h1 class="ui-title">
                                            <i class="fa-solid fa-medal"></i> Athletics Page
                                        </h1>
                                        <p class="ui-sub">Athletics page er content, gallery ar card gulo 5 ti language e manage korun.</p>
                                    </div>
                                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                                        <a class="ui-btn ui-btn-light" href="web-athletics.php">
                                            <i class="fa-solid fa-rotate-right"></i> Refresh
                                        </a>
                                        <a class="ui-btn ui-btn-light" href="../athletics.php" target="_blank" rel="noopener">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i> View Page
                                        </a>
                                    </div>
                                </div>

                                <hr class="ui-divider">

                                <div class="ui-pills">
                                    <a class="ui-pill" href="#main-content">
                                        <span class="dot"></span>1. Main Content
                                    </a>
                                    <a class="ui-pill" href="#gallery">
                                        <span class="dot"></span>2. Gallery
                                    </a>
                                    <a class="ui-pill" href="#cards">
                                        <span class="dot"></span>3. Recreation &amp; Wellness Cards
                                    </a>
                                </div>
                            </div>

                            <?php if ($success): ?>
                                <div class="ui-alert success">
                                    <span><?= athEsc($success) ?></span>
                                    <button type="button" data-dismiss-alert aria-label="Close">&times;</button>
                                </div>
                            <?php endif; ?>

                            <?php if ($error): ?>
                                <div class="ui-alert danger">
                                    <span><?= athEsc($error) ?></span>
                                    <button type="button" data-dismiss-alert aria-label="Close">&times;</button>
                                </div>
                            <?php endif; ?>

                            <!-- ============ 1. MAIN CONTENT ============ -->
                            <div class="ui-card" id="main-content">
                                <div class="ui-sec-head">
                                    <h2 class="ui-sec-title">
                                        <span class="ui-num">1</span><i class="fa-solid fa-pen-to-square"></i> Main Athletics Content
                                        <span class="ui-shown"><?= !empty($settings['is_active']) ? 'Shown' : 'Hidden'; ?></span>
                                    </h2>
                                    <span class="ui-langs">
                                        <?php foreach (['bn', 'fr', 'es', 'ru'] as $c):
                                            $on = trim((string)($leftDesc[$c] ?? '')) !== '';
                                        ?>
                                            <span class="ui-lang-badge <?= $on ? 'on' : 'off'; ?>"><?= strtoupper($c); ?></span>
                                        <?php endforeach; ?>
                                    </span>
                                </div>

                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="save_settings">

                                    <div class="ui-grid">
                                        <div>
                                            <?= athLangTabs('main', $mainFieldDefs, $mainName, $mainVal); ?>
                                        </div>

                                        <div class="ui-side">
                                            <div class="ui-imgbox">
                                                <h6>Left image</h6>
                                                <img
                                                    id="leftPreview"
                                                    class="ui-preview"
                                                    src="../<?= athEsc($settings['left_image'] ?? 'assets/images/campus/10.jpg') ?>"
                                                    alt=""
                                                >
                                                <label class="ui-drop">
                                                    <span class="ico"><i class="fa-regular fa-image"></i></span>
                                                    <strong class="ui-file-name">Choose a new image</strong>
                                                    <span class="hint">JPG, PNG, WEBP, GIF · Max 5 MB · Leave empty to keep</span>
                                                    <input
                                                        type="file"
                                                        name="left_image"
                                                        class="image-preview-input ui-file"
                                                        accept="image/*"
                                                        data-preview="#leftPreview"
                                                    >
                                                </label>
                                            </div>

                                            <div class="ui-imgbox">
                                                <h6>Right image</h6>
                                                <img
                                                    id="rightPreview"
                                                    class="ui-preview"
                                                    src="../<?= athEsc($settings['right_image'] ?? 'assets/images/campus/11.jpg') ?>"
                                                    alt=""
                                                >
                                                <label class="ui-drop">
                                                    <span class="ico"><i class="fa-regular fa-image"></i></span>
                                                    <strong class="ui-file-name">Choose a new image</strong>
                                                    <span class="hint">JPG, PNG, WEBP, GIF · Max 5 MB · Leave empty to keep</span>
                                                    <input
                                                        type="file"
                                                        name="right_image"
                                                        class="image-preview-input ui-file"
                                                        accept="image/*"
                                                        data-preview="#rightPreview"
                                                    >
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ui-form-foot">
                                        <label class="ui-switch" for="settingsActive">
                                            <input
                                                type="checkbox"
                                                name="is_active"
                                                id="settingsActive"
                                                <?= !empty($settings['is_active']) ? 'checked' : '' ?>
                                            >
                                            <span class="slider"></span>
                                            <span>Main Athletics Content Active</span>
                                        </label>

                                        <button class="ui-btn ui-btn-primary" type="submit">
                                            <i class="fa-solid fa-floppy-disk"></i> Update Content
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- ============ 2. GALLERY ============ -->
                        <div class="ui-card" id="gallery">
                            <div class="ui-sec-head">
                                <h2 class="ui-sec-title">
                                    <span class="ui-num">2</span><i class="fa-solid fa-images"></i> Athletics Gallery
                                </h2>
                                <?php if ($editGallery): ?>
                                    <a class="ui-btn ui-btn-primary" href="?add_gallery=1">
                                        <i class="fa-solid fa-plus"></i> Add Gallery Item
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="ui-btn ui-btn-primary" data-open="m-gallery">
                                        <i class="fa-solid fa-plus"></i> Add Gallery Item
                                    </button>
                                <?php endif; ?>
                            </div>

                            <div class="ui-table-wrap">
                                <table class="ui-table">
                                    <thead>
                                        <tr>
                                            <th style="width:60px;">#</th>
                                            <th style="width:140px;">Thumbnail</th>
                                            <th style="width:140px;">Popup Image</th>
                                            <th style="width:90px;">Order</th>
                                            <th style="width:130px;">Status</th>
                                            <th style="width:150px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($galleryItems): ?>
                                            <?php foreach ($galleryItems as $i => $item): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td>
                                                        <img class="t-thumb" src="../<?= athEsc($item['image_path']) ?>" alt="">
                                                    </td>
                                                    <td>
                                                        <img class="t-thumb" src="../<?= athEsc($item['popup_path']) ?>" alt="">
                                                    </td>
                                                    <td><?= (int)$item['sort_order'] ?></td>
                                                    <td>
                                                        <form method="POST" class="inline" onsubmit="return confirm('Change this gallery item status?')">
                                                            <input type="hidden" name="action" value="toggle_gallery">
                                                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                            <button
                                                                type="submit"
                                                                class="ui-status <?= $item['is_active'] ? 'on' : 'off' ?>"
                                                                title="<?= $item['is_active'] ? 'Deactivate' : 'Activate' ?>"
                                                            >
                                                                <?= $item['is_active'] ? '● Active' : '○ Inactive' ?>
                                                            </button>
                                                        </form>
                                                    </td>
                                                    <td>
                                                        <div class="t-actions">
                                                            <a class="ui-icon-btn blue" href="?edit_gallery=<?= (int)$item['id'] ?>" title="Edit">
                                                                <i class="fa-solid fa-pen"></i>
                                                            </a>
                                                            <form method="POST" onsubmit="return confirm('Delete this gallery item permanently?')">
                                                                <input type="hidden" name="action" value="delete_gallery">
                                                                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                                <button type="submit" class="ui-icon-btn red" title="Delete">
                                                                    <i class="fa-solid fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="ui-empty">No gallery items found.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- gallery modal (add / edit) -->
                        <dialog class="ath-modal sm" id="m-gallery" <?= $galleryOpen ? 'data-auto-open="1"' : '' ?>>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="save_gallery">
                                <input type="hidden" name="id" value="<?= (int)($editGallery['id'] ?? 0) ?>">

                                <div class="ui-modal-head">
                                    <h5><?= $editGallery ? 'Edit Gallery Item' : 'Add Gallery Item' ?></h5>
                                    <?php if ($editGallery): ?>
                                        <a class="ui-x" href="web-athletics.php" aria-label="Close">&times;</a>
                                    <?php else: ?>
                                        <button type="button" class="ui-x" data-close>&times;</button>
                                    <?php endif; ?>
                                </div>

                                <div class="ui-modal-body">
                                    <div class="ui-two">
                                        <div class="ui-side">
                                            <h6>Gallery Thumbnail</h6>
                                            <img
                                                id="galleryPreview"
                                                class="ui-preview"
                                                src="<?= !empty($editGallery['image_path']) ? '../' . athEsc($editGallery['image_path']) : '' ?>"
                                                <?= empty($editGallery['image_path']) ? 'style="display:none"' : '' ?>
                                                alt=""
                                            >
                                            <label class="ui-drop">
                                                <span class="ico"><i class="fa-regular fa-image"></i></span>
                                                <strong class="ui-file-name">Choose an image</strong>
                                                <span class="hint">JPG, PNG, WEBP, GIF · Max 5 MB</span>
                                                <input
                                                    type="file"
                                                    name="gallery_image"
                                                    class="image-preview-input ui-file"
                                                    accept="image/*"
                                                    data-preview="#galleryPreview"
                                                >
                                            </label>
                                        </div>

                                        <div class="ui-side">
                                            <h6>Popup / Large Image <small style="color:#64748b;font-weight:600;">(optional)</small></h6>
                                            <img
                                                id="popupPreview"
                                                class="ui-preview"
                                                src="<?= !empty($editGallery['popup_path']) ? '../' . athEsc($editGallery['popup_path']) : '' ?>"
                                                <?= empty($editGallery['popup_path']) ? 'style="display:none"' : '' ?>
                                                alt=""
                                            >
                                            <label class="ui-drop">
                                                <span class="ico"><i class="fa-regular fa-image"></i></span>
                                                <strong class="ui-file-name">Choose an image</strong>
                                                <span class="hint">Khali rakhle thumbnail-i popup e dekhabe</span>
                                                <input
                                                    type="file"
                                                    name="gallery_popup"
                                                    class="image-preview-input ui-file"
                                                    accept="image/*"
                                                    data-preview="#popupPreview"
                                                >
                                            </label>
                                        </div>
                                    </div>

                                    <div class="ui-meta-row">
                                        <div>
                                            <label class="ui-label">Display Order</label>
                                            <input
                                                type="number"
                                                name="sort_order"
                                                class="ui-input"
                                                value="<?= athEsc($editGallery['sort_order'] ?? (count($galleryItems) + 1)) ?>"
                                            >
                                        </div>

                                        <div>
                                            <label class="ui-switch" for="galleryActive">
                                                <input
                                                    type="checkbox"
                                                    name="is_active"
                                                    id="galleryActive"
                                                    <?= !empty($editGallery) ? ($editGalleryActive ? 'checked' : '') : 'checked' ?>
                                                >
                                                <span class="slider"></span><span>Active</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="ui-modal-foot">
                                    <?php if ($editGallery): ?>
                                        <a class="ui-btn ui-btn-light" href="web-athletics.php">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="ui-btn ui-btn-light" data-close>
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </button>
                                    <?php endif; ?>

                                    <button type="submit" class="ui-btn ui-btn-primary">
                                        <i class="fa-solid fa-floppy-disk"></i> <?= $editGallery ? 'Update Gallery' : 'Save Gallery' ?>
                                    </button>
                                </div>
                            </form>
                        </dialog>

                        <!-- ============ 3. CARDS ============ -->
                        <div class="ui-card" id="cards">
                            <div class="ui-sec-head">
                                <h2 class="ui-sec-title">
                                    <span class="ui-num">3</span><i class="fa-solid fa-layer-group"></i> Athletics, Recreation &amp; Wellness Cards
                                </h2>
                                <?php if ($editCard): ?>
                                    <a class="ui-btn ui-btn-primary" href="?add_card=1">
                                        <i class="fa-solid fa-plus"></i> Add Card
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="ui-btn ui-btn-primary" data-open="m-card">
                                        <i class="fa-solid fa-plus"></i> Add Card
                                    </button>
                                <?php endif; ?>
                            </div>

                            <div class="ui-table-wrap">
                                <table class="ui-table">
                                    <thead>
                                        <tr>
                                            <th style="width:60px;">#</th>
                                            <th style="width:140px;">Image</th>
                                            <th>Title (English)</th>
                                            <th style="width:90px;">Order</th>
                                            <th style="width:130px;">Status</th>
                                            <th style="width:150px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($cardItems): ?>
                                            <?php foreach ($cardItems as $i => $item):
                                                $t = athJson($item['title_i18n']);
                                                $d = athJson($item['description_i18n'] ?? '');
                                            ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td>
                                                        <img class="t-thumb" src="../<?= athEsc($item['image_path']) ?>" alt="">
                                                    </td>
                                                    <td>
                                                        <div class="t-main"><?= athEsc($t['en'] ?? 'Untitled') ?></div>
                                                        <?php if (!empty($d['en'])): ?>
                                                            <div class="t-sub"><?= athEsc(mb_strimwidth($d['en'], 0, 110, '…', 'UTF-8')) ?></div>
                                                        <?php endif; ?>
                                                        <?= athBadges($t) ?>
                                                    </td>
                                                    <td><?= (int)$item['sort_order'] ?></td>
                                                    <td>
                                                        <form method="POST" class="inline" onsubmit="return confirm('Change this card status?')">
                                                            <input type="hidden" name="action" value="toggle_card">
                                                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                            <button
                                                                type="submit"
                                                                class="ui-status <?= $item['is_active'] ? 'on' : 'off' ?>"
                                                                title="<?= $item['is_active'] ? 'Deactivate' : 'Activate' ?>"
                                                            >
                                                                <?= $item['is_active'] ? '● Active' : '○ Inactive' ?>
                                                            </button>
                                                        </form>
                                                    </td>
                                                    <td>
                                                        <div class="t-actions">
                                                            <a class="ui-icon-btn blue" href="?edit_card=<?= (int)$item['id'] ?>" title="Edit">
                                                                <i class="fa-solid fa-pen"></i>
                                                            </a>
                                                            <form method="POST" onsubmit="return confirm('Delete this card permanently?')">
                                                                <input type="hidden" name="action" value="delete_card">
                                                                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                                <button type="submit" class="ui-icon-btn red" title="Delete">
                                                                    <i class="fa-solid fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="ui-empty">No cards found.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- card modal (add / edit) -->
                        <dialog class="ath-modal" id="m-card" <?= $cardOpen ? 'data-auto-open="1"' : '' ?>>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="save_card">
                                <input type="hidden" name="id" value="<?= (int)($editCard['id'] ?? 0) ?>">

                                <div class="ui-modal-head">
                                    <h5><?= $editCard ? 'Edit Card' : 'Add Card' ?></h5>
                                    <?php if ($editCard): ?>
                                        <a class="ui-x" href="web-athletics.php" aria-label="Close">&times;</a>
                                    <?php else: ?>
                                        <button type="button" class="ui-x" data-close>&times;</button>
                                    <?php endif; ?>
                                </div>

                                <div class="ui-modal-body">
                                    <div class="ui-grid">
                                        <div>
                                            <?= athLangTabs('card', $cardFieldDefs, $mainName, $cardVal); ?>
                                        </div>

                                        <div class="ui-side">
                                            <h6>Card image</h6>
                                            <img
                                                id="cardPreview"
                                                class="ui-preview"
                                                src="<?= !empty($editCard['image_path']) ? '../' . athEsc($editCard['image_path']) : '' ?>"
                                                <?= empty($editCard['image_path']) ? 'style="display:none"' : '' ?>
                                                alt=""
                                            >
                                            <label class="ui-drop">
                                                <span class="ico"><i class="fa-regular fa-image"></i></span>
                                                <strong class="ui-file-name">Choose an image</strong>
                                                <span class="hint">JPG, PNG, WEBP, GIF · Max 5 MB</span>
                                                <input
                                                    type="file"
                                                    name="card_image"
                                                    class="image-preview-input ui-file"
                                                    accept="image/*"
                                                    data-preview="#cardPreview"
                                                >
                                            </label>
                                        </div>
                                    </div>

                                    <div class="ui-meta-row">
                                        <div>
                                            <label class="ui-label">Display Order</label>
                                            <input
                                                type="number"
                                                name="sort_order"
                                                class="ui-input"
                                                value="<?= athEsc($editCard['sort_order'] ?? (count($cardItems) + 1)) ?>"
                                            >
                                        </div>

                                        <div>
                                            <label class="ui-switch" for="cardActive">
                                                <input
                                                    type="checkbox"
                                                    name="is_active"
                                                    id="cardActive"
                                                    <?= !empty($editCard) ? ($editCardActive ? 'checked' : '') : 'checked' ?>
                                                >
                                                <span class="slider"></span><span>Active</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="ui-modal-foot">
                                    <?php if ($editCard): ?>
                                        <a class="ui-btn ui-btn-light" href="web-athletics.php">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="ui-btn ui-btn-light" data-close>
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </button>
                                    <?php endif; ?>

                                    <button type="submit" class="ui-btn ui-btn-primary">
                                        <i class="fa-solid fa-floppy-disk"></i> <?= $editCard ? 'Update Card' : 'Save Card' ?>
                                    </button>
                                </div>
                            </form>
                        </dialog>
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
document.addEventListener('DOMContentLoaded', function () {
 document.querySelectorAll('.image-preview-input').forEach(function(input){
  input.addEventListener('change', function(){
   const target=document.querySelector(this.dataset.preview);
   if(!target) return;
   if(this.files && this.files[0]){
    target.src=URL.createObjectURL(this.files[0]);
    target.style.display='inline-block';
   }
  });
 });
 document.querySelectorAll('#sidebar .menu-toggle').forEach(function(link){
  link.addEventListener('click',function(e){
   e.preventDefault();
   const target=document.querySelector(this.getAttribute('href'));
   if(!target) return;
   const opening=!target.classList.contains('show');
   document.querySelectorAll('#sidebar .submenu.show').forEach(m=>{if(m!==target)m.classList.remove('show');});
   document.querySelectorAll('#sidebar .menu-toggle').forEach(a=>{if(a!==this)a.setAttribute('aria-expanded','false');});
   target.classList.toggle('show',opening);
   this.setAttribute('aria-expanded',opening?'true':'false');
  });
 });
});
</script>
<script>
          (function () {
            var root = document.querySelector('.ath-ui');
            if (!root) return;

            function activate(scope, paneId) {
              scope.querySelectorAll(':scope > .ui-tabs .ui-tab-btn').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-pane') === paneId);
              });
              scope.querySelectorAll(':scope > .ui-pane').forEach(function (p) {
                p.classList.toggle('active', p.id === paneId);
              });
            }

            document.addEventListener('click', function (e) {
              if (!e.target.closest) return;
              var t = e.target.closest('.ui-tab-btn');
              if (t && t.closest('.ui-lang-scope')) { activate(t.closest('.ui-lang-scope'), t.getAttribute('data-pane')); return; }

              var o = e.target.closest('[data-open]');
              if (o) { var d = document.getElementById(o.getAttribute('data-open')); if (d && d.showModal) d.showModal(); return; }

              var c = e.target.closest('[data-close]');
              if (c) { c.closest('dialog').close(); return; }

              if (e.target.tagName === 'DIALOG') { e.target.close(); return; }

              var a = e.target.closest('[data-dismiss-alert]');
              if (a) { a.closest('.ui-alert').remove(); }
            });

            // file name show (preview already handled by existing .image-preview-input script)
            document.addEventListener('change', function (e) {
              var f = e.target;
              if (!f.classList || !f.classList.contains('ui-file')) return;
              var file = f.files && f.files[0];
              var box = f.closest('.ui-drop');
              if (file && box) { box.querySelector('.ui-file-name').textContent = file.name; }
            });

            // edit mode / add mode: modal auto open
            document.querySelectorAll('dialog[data-auto-open]').forEach(function (d) {
              if (d.showModal && !d.open) d.showModal();
            });
          })();
          </script>
  </body>

</html>