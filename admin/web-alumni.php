<?php
require_once __DIR__ . '/config.php';

// ========================================
// ALUMNI ADMIN BACKEND
// ========================================

$notice = '';
$error = '';

if (!function_exists('alumni_h')) {
    function alumni_h($value) {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// CSRF TOKEN
if (empty($_SESSION['alumni_csrf'])) {
    $_SESSION['alumni_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['alumni_csrf'];

$allowedLanguages = ['en', 'bn', 'fr', 'es', 'ru'];

$sectionKeys = [
    'banner',
    'story_left',
    'story_left_bottom',
    'story_right'
];

// ========================================
// IMAGE UPLOAD FUNCTION
// ========================================

function alumni_upload_image($file, $required = false) {

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new Exception('Please select an image.');
        }
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Image upload failed.');
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        throw new Exception('Image size must be below 2MB.');
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mime])) {
        throw new Exception('Only JPG, PNG and WEBP images are allowed.');
    }

    if (!getimagesize($file['tmp_name'])) {
        throw new Exception('Invalid image file.');
    }

    $uploadDir = dirname(__DIR__) . '/uploads/alumni/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'alumni_' . bin2hex(random_bytes(12))
              . '.' . $allowedTypes[$mime];

    if (!move_uploaded_file(
        $file['tmp_name'],
        $uploadDir . $filename
    )) {
        throw new Exception('Unable to save uploaded image.');
    }

    // Relative path stored in database
    return 'uploads/alumni/' . $filename;
}


// ========================================
// PROCESS ADMIN FORMS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        // CSRF VALIDATION
        if (
            !isset($_POST['csrf']) ||
            !hash_equals($csrf, $_POST['csrf'])
        ) {
            throw new Exception('Invalid security token. Refresh the page.');
        }

        $action = $_POST['action'] ?? '';

        // =================================
        // SAVE / UPDATE ALUMNI SECTIONS
        // =================================

        if ($action === 'save_sections') {

            $conn->begin_transaction();

            try {

                foreach ($sectionKeys as $key) {

                    // Get existing section
                    $stmt = $conn->prepare("
                        SELECT id, image_path
                        FROM alumni_sections
                        WHERE section_key = ?
                        LIMIT 1
                    ");

                    $stmt->bind_param('s', $key);
                    $stmt->execute();

                    $existing = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    $imagePath = $existing['image_path'] ?? '';

                    // Upload new image if selected
                    $uploadedImage = alumni_upload_image(
                        $_FILES['image_' . $key] ?? null,
                        false
                    );

                    if ($uploadedImage !== null) {
                        $imagePath = $uploadedImage;
                    }

                    $sortOrder = (int)(
                        $_POST['sort'][$key] ?? 0
                    );

                    $isActive = isset($_POST['active'][$key]) ? 1 : 0;

                    // Update existing section
                    if ($existing) {

                        $sectionId = (int)$existing['id'];

                        $stmt = $conn->prepare("
                            UPDATE alumni_sections
                            SET image_path = ?,
                                is_active = ?,
                                sort_order = ?
                            WHERE id = ?
                        ");

                        $stmt->bind_param(
                            'siii',
                            $imagePath,
                            $isActive,
                            $sortOrder,
                            $sectionId
                        );

                        $stmt->execute();
                        $stmt->close();

                    } else {

                        // Insert missing section
                        $stmt = $conn->prepare("
                            INSERT INTO alumni_sections
                            (section_key, image_path, is_active, sort_order)
                            VALUES (?, ?, ?, ?)
                        ");

                        $stmt->bind_param(
                            'ssii',
                            $key,
                            $imagePath,
                            $isActive,
                            $sortOrder
                        );

                        $stmt->execute();

                        $sectionId = $conn->insert_id;

                        $stmt->close();
                    }

                    // Save five language translations
                    foreach ($allowedLanguages as $lang) {

                        $title = trim(
                            $_POST['title'][$key][$lang] ?? ''
                        );

                        $description = trim(
                            $_POST['description'][$key][$lang] ?? ''
                        );

                        // Check existing translation
                        $stmt = $conn->prepare("
                            SELECT id
                            FROM alumni_translations
                            WHERE section_id = ?
                            AND lang_code = ?
                            LIMIT 1
                        ");

                        $stmt->bind_param(
                            'is',
                            $sectionId,
                            $lang
                        );

                        $stmt->execute();

                        $translation = $stmt->get_result()->fetch_assoc();

                        $stmt->close();

                        if ($translation) {

                            // Update translation
                            $translationId = (int)$translation['id'];

                            $stmt = $conn->prepare("
                                UPDATE alumni_translations
                                SET title = ?, description = ?
                                WHERE id = ?
                            ");

                            $stmt->bind_param(
                                'ssi',
                                $title,
                                $description,
                                $translationId
                            );

                        } else {

                            // Insert translation
                            $stmt = $conn->prepare("
                                INSERT INTO alumni_translations
                                (section_id, lang_code, title, description)
                                VALUES (?, ?, ?, ?)
                            ");

                            $stmt->bind_param(
                                'isss',
                                $sectionId,
                                $lang,
                                $title,
                                $description
                            );
                        }

                        $stmt->execute();
                        $stmt->close();
                    }
                }

                $conn->commit();

                $notice = 'Alumni sections updated successfully!';

            } catch (Throwable $e) {

                $conn->rollback();
                throw $e;
            }
        }


        // =================================
        // SAVE REUNION GALLERY HEADING TRANSLATIONS
        // =================================

        elseif ($action === 'save_gallery_heading') {

            foreach ($allowedLanguages as $lang) {
                $heading = trim($_POST['gallery_heading'][$lang] ?? '');
                $stmt = $conn->prepare("
                    INSERT INTO alumni_gallery_heading_translations (lang_code, heading)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE heading = VALUES(heading)
                ");
                $stmt->bind_param('ss', $lang, $heading);
                $stmt->execute();
                $stmt->close();
            }

            $notice = 'Reunion Gallery headings updated successfully!';
        }


        // =================================
        // ADD GALLERY IMAGE
        // =================================

        elseif ($action === 'add_gallery') {

            $imagePath = alumni_upload_image(
                $_FILES['gallery_image'] ?? null,
                true
            );

            $captions = $_POST['gallery_caption'] ?? [];
            $caption = trim($captions['en'] ?? '');

            $sortOrder = (int)(
                $_POST['gallery_sort'] ?? 0
            );

            $isActive = 1;

            $stmt = $conn->prepare("
                INSERT INTO alumni_gallery
                (image_path, caption, is_active, sort_order)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->bind_param(
                'ssii',
                $imagePath,
                $caption,
                $isActive,
                $sortOrder
            );

            $stmt->execute();
            $galleryId = (int)$conn->insert_id;
            $stmt->close();

            foreach ($allowedLanguages as $lang) {
                $translatedCaption = trim($captions[$lang] ?? '');
                $translationStmt = $conn->prepare("
                    INSERT INTO alumni_gallery_translations (gallery_id, lang_code, caption)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE caption = VALUES(caption)
                ");
                $translationStmt->bind_param('iss', $galleryId, $lang, $translatedCaption);
                $translationStmt->execute();
                $translationStmt->close();
            }

            $notice = 'Gallery image added successfully!';
        }


        // =================================
        // UPDATE GALLERY CAPTION / ORDER
        // =================================

        elseif ($action === 'gallery_update') {

            $id = (int)($_POST['id'] ?? 0);
            $captions = $_POST['gallery_caption'] ?? [];
            $caption = trim($captions['en'] ?? '');
            $sortOrder = (int)($_POST['gallery_sort'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid gallery ID.');
            }

            // Replace the gallery image only when a new file is selected.
            $uploadedImage = alumni_upload_image(
                $_FILES['gallery_image'] ?? null,
                false
            );

            if ($uploadedImage !== null) {
                $stmt = $conn->prepare("
                    UPDATE alumni_gallery
                    SET image_path = ?, caption = ?, sort_order = ?
                    WHERE id = ?
                ");
                $stmt->bind_param('ssii', $uploadedImage, $caption, $sortOrder, $id);
            } else {
                $stmt = $conn->prepare("
                    UPDATE alumni_gallery
                    SET caption = ?, sort_order = ?
                    WHERE id = ?
                ");
                $stmt->bind_param('sii', $caption, $sortOrder, $id);
            }

            $stmt->execute();
            $stmt->close();

            foreach ($allowedLanguages as $lang) {
                $translatedCaption = trim($captions[$lang] ?? '');
                $translationStmt = $conn->prepare("
                    INSERT INTO alumni_gallery_translations (gallery_id, lang_code, caption)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE caption = VALUES(caption)
                ");
                $translationStmt->bind_param('iss', $id, $lang, $translatedCaption);
                $translationStmt->execute();
                $translationStmt->close();
            }

            $notice = $uploadedImage !== null
                ? 'Gallery image and details updated successfully!'
                : 'Gallery details updated successfully!';
        }


        // =================================
        // GALLERY ACTIVE / INACTIVE
        // =================================

        elseif ($action === 'gallery_toggle') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid gallery ID.');
            }

            $stmt = $conn->prepare("
                UPDATE alumni_gallery
                SET is_active = IF(is_active = 1, 0, 1)
                WHERE id = ?
            ");

            $stmt->bind_param('i', $id);
            $stmt->execute();

            $stmt->close();

            $notice = 'Gallery status updated successfully!';
        }


        // =================================
        // DELETE GALLERY IMAGE
        // =================================

        elseif ($action === 'gallery_delete') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid gallery ID.');
            }

            $stmt = $conn->prepare("
                DELETE FROM alumni_gallery
                WHERE id = ?
            ");

            $stmt->bind_param('i', $id);
            $stmt->execute();

            $stmt->close();

            $notice = 'Gallery image deleted successfully!';
        }

        else {
            throw new Exception('Invalid form action.');
        }

    } catch (Throwable $e) {

        $error = $e->getMessage();
    }
}


// ========================================
// FETCH ALUMNI SECTIONS
// ========================================

$sectionData = [];

$sectionQuery = $conn->query("
    SELECT id, section_key, image_path, is_active, sort_order
    FROM alumni_sections
    ORDER BY sort_order, id
");

if ($sectionQuery) {

    while ($section = $sectionQuery->fetch_assoc()) {

        $sectionId = (int)$section['id'];

        $sectionData[$section['section_key']] = [
            'id' => $sectionId,
            'image_path' => $section['image_path'],
            'is_active' => $section['is_active'],
            'sort_order' => $section['sort_order'],
            'translations' => []
        ];

        $stmt = $conn->prepare("
            SELECT lang_code, title, description
            FROM alumni_translations
            WHERE section_id = ?
        ");

        $stmt->bind_param('i', $sectionId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($translation = $result->fetch_assoc()) {

            $sectionData[$section['section_key']]
                ['translations'][$translation['lang_code']] = [
                    'title' => $translation['title'],
                    'description' => $translation['description']
                ];
        }

        $stmt->close();
    }
}


// ========================================
// FETCH GALLERY
// ========================================

$galleryRows = $conn->query("
    SELECT id, image_path, caption, is_active, sort_order
    FROM alumni_gallery
    ORDER BY sort_order, id DESC
");

$galleryItems = [];
if ($galleryRows) {
    while ($galleryItem = $galleryRows->fetch_assoc()) {
        $galleryItem['translations'] = [];
        $translationQuery = $conn->prepare("
            SELECT lang_code, caption
            FROM alumni_gallery_translations
            WHERE gallery_id = ?
        ");
        if ($translationQuery) {
            $galleryId = (int)$galleryItem['id'];
            $translationQuery->bind_param('i', $galleryId);
            $translationQuery->execute();
            $translationResult = $translationQuery->get_result();
            while ($translation = $translationResult->fetch_assoc()) {
                $galleryItem['translations'][$translation['lang_code']] = $translation['caption'];
            }
            $translationQuery->close();
        }
        $galleryItems[] = $galleryItem;
    }
} else {
    $error = 'Unable to load gallery. Details: ' . $conn->error;
}

$galleryHeadings = array_fill_keys($allowedLanguages, 'Reunion Gallery');
$headingResult = $conn->query("SELECT lang_code, heading FROM alumni_gallery_heading_translations");
if ($headingResult) {
    while ($headingRow = $headingResult->fetch_assoc()) {
        $galleryHeadings[$headingRow['lang_code']] = $headingRow['heading'];
    }
}

?>



<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Admin Panel</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">


<style>
.alumni-admin {
    --ink: #141c33;
    --muted: #66738a;
    --line: #e3e8f1;
    --soft: #f5f7fb;
    --paper: #fff;
    --brand: #1d4ed8;
    --brand-soft: #e8eefd;
    --ok: #0f8a4b;
    --ok-soft: #e2f5ea;
    --off: #b8323f;
    --off-soft: #fdeceb;
    color: var(--ink);
}

.alumni-admin .al-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.alumni-admin .al-head h1 {
    font-size: 24px;
    font-weight: 700;
    margin: 0;
    letter-spacing: -.01em;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alumni-admin .al-head h1 i {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: var(--brand-soft);
    color: var(--brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
}

.alumni-admin .al-head p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 14px;
}

.alumni-admin .al-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid var(--line);
    background: var(--paper);
    color: var(--ink);
    font-weight: 600;
    font-size: 14px;
    padding: 10px 16px;
    border-radius: 10px;
    text-decoration: none;
    cursor: pointer;
    transition: background .15s, border-color .15s;
}

.alumni-admin .al-btn:hover {
    background: var(--soft);
    text-decoration: none;
    color: var(--ink);
}

.alumni-admin .al-btn.primary {
    background: var(--brand);
    border-color: var(--brand);
    color: #fff;
    box-shadow: 0 6px 16px rgba(29, 78, 216, .22);
}

.alumni-admin .al-btn.primary:hover {
    background: #1a43b8;
    color: #fff;
}

.alumni-admin .al-btn.ok {
    background: var(--ok);
    border-color: var(--ok);
    color: #fff;
}

.alumni-admin .al-btn.ok:hover {
    background: #0c7340;
    color: #fff;
}

.alumni-admin .al-btn:focus-visible,
.alumni-admin .al-tab:focus-visible,
.alumni-admin .al-jump a:focus-visible {
    outline: 3px solid rgba(29, 78, 216, .35);
    outline-offset: 2px;
}

/* messages */
.alumni-admin .al-msg {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 12px 16px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 16px;
}

.alumni-admin .al-msg.ok {
    background: var(--ok-soft);
    color: #0b6b3a;
}

.alumni-admin .al-msg.err {
    background: var(--off-soft);
    color: var(--off);
}

/* jump nav */
.alumni-admin .al-jump {
    position: sticky;
    top: 64px;
    z-index: 5;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    padding: 10px 12px;
    margin-bottom: 18px;
    background: rgba(255, 255, 255, .94);
    backdrop-filter: blur(6px);
    border: 1px solid var(--line);
    border-radius: 14px;
}

.alumni-admin .al-jump a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 999px;
    background: var(--soft);
    color: var(--ink);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

.alumni-admin .al-jump a:hover {
    background: var(--brand-soft);
    color: var(--brand);
    text-decoration: none;
}

.alumni-admin .al-jump a i {
    color: var(--muted);
    font-size: 12px;
}

/* cards */
.alumni-admin .al-card {
    background: var(--paper);
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 24px;
    margin-bottom: 20px;
    scroll-margin-top: 130px;
}

.alumni-admin .al-card-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.alumni-admin .al-card-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.alumni-admin .al-ico {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--brand-soft);
    color: var(--brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.alumni-admin .al-card-title h2 {
    font-size: 18px;
    font-weight: 700;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.alumni-admin .al-sub {
    color: var(--muted);
    font-size: 13px;
    margin: 4px 0 0;
}

.alumni-admin .al-langs {
    display: flex;
    gap: 4px;
    align-items: center;
}

.alumni-admin .al-lang-chip {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 6px;
    background: var(--soft);
    color: #9aa5b8;
}

.alumni-admin .al-lang-chip.on {
    background: var(--ok-soft);
    color: var(--ok);
}

/* status pill (kept: .status-pill / .off, updated by existing JS) */
.alumni-admin .status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    padding: 4px 11px;
    font-size: 12px;
    font-weight: 700;
    background: var(--ok-soft);
    color: var(--ok);
}

.alumni-admin .status-pill.off {
    background: var(--off-soft);
    color: var(--off);
}

/* layout inside a section */
.alumni-admin .al-body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 300px;
    gap: 24px;
}

.alumni-admin .al-body.single {
    grid-template-columns: minmax(0, 1fr);
}

@media (max-width: 991px) {
    .alumni-admin .al-body {
        grid-template-columns: minmax(0, 1fr);
    }
}

/* language tabs */
.alumni-admin .al-tabs {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    padding: 5px;
    background: var(--soft);
    border-radius: 12px;
    margin-bottom: 16px;
}

.alumni-admin .al-tab {
    border: 0;
    background: transparent;
    padding: 9px 16px;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 600;
    color: var(--muted);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.alumni-admin .al-tab:hover {
    color: var(--ink);
}

.alumni-admin .al-tab.is-active {
    background: var(--paper);
    color: var(--ink);
    box-shadow: 0 1px 4px rgba(20, 28, 51, .12);
}

.alumni-admin .al-tab .al-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #cdd5e2;
}

.alumni-admin .al-tab .al-dot.on {
    background: var(--ok);
}

.alumni-admin .al-pane {
    display: none;
}

.alumni-admin .al-pane.is-active {
    display: block;
}

/* fields */
.alumni-admin .al-field {
    margin-bottom: 16px;
}

.alumni-admin .al-field:last-child {
    margin-bottom: 0;
}

.alumni-admin .al-field label,
.alumni-admin .al-label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--ink);
    margin: 0 0 7px;
}

.alumni-admin .form-control {
    width: 100%;
    min-height: 46px;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 10px 14px !important;
    font-size: 14px;
    color: var(--ink);
    background: #fff;
    text-align: left !important;
    direction: ltr;
    box-shadow: none;
}

.alumni-admin textarea.form-control {
    min-height: 130px;
    line-height: 1.7;
    padding-top: 12px !important;
    resize: vertical;
}

.alumni-admin .form-control:focus {
    border-color: var(--brand);
    box-shadow: 0 0 0 3px rgba(29, 78, 216, .12);
    outline: 0;
}

.alumni-admin .muted,
.alumni-admin .al-hint {
    color: var(--muted);
    font-size: 12px;
}

/* image card */
.alumni-admin .al-media {
    background: var(--soft);
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 14px;
    align-self: start;
}

.alumni-admin .upload-preview {
    width: 100%;
    max-width: none;
    height: 170px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--line);
    background: #fff;
    margin: 0 0 12px;
    display: block;
}

.alumni-admin .al-media input[type=file] {
    padding: 10px !important;
    border: 1.5px dashed #b9c4d8;
    background: #fff;
    font-size: 13px;
    min-height: 0;
}

.alumni-admin .al-media input[type=file]::file-selector-button {
    margin-right: 10px;
    border: 0;
    background: var(--brand-soft);
    color: var(--brand);
    font-weight: 700;
    padding: 7px 12px;
    border-radius: 8px;
    cursor: pointer;
}

.alumni-admin .al-saved {
    display: block;
    color: var(--ok);
    font-size: 12px;
    font-weight: 600;
    margin-top: 8px;
}

/* section footer: status + order */
.alumni-admin .al-foot {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
    margin-top: 20px;
    padding-top: 18px;
    border-top: 1px dashed var(--line);
}

.alumni-admin .al-foot .al-order {
    width: 140px;
}

.alumni-admin .al-toggle {
    display: flex;
    align-items: center;
    gap: 12px;
}

.alumni-admin .switch {
    position: relative;
    display: inline-block;
    width: 46px;
    height: 26px;
    margin: 0;
    flex-shrink: 0;
}

.alumni-admin .switch input {
    opacity: 0;
    width: 0;
    height: 0;
    position: absolute;
}

.alumni-admin .slider-round {
    position: absolute;
    inset: 0;
    cursor: pointer;
    background: #c8d0de;
    border-radius: 30px;
    transition: .2s;
}

.alumni-admin .slider-round:before {
    content: "";
    position: absolute;
    width: 20px;
    height: 20px;
    left: 3px;
    top: 3px;
    background: #fff;
    border-radius: 50%;
    transition: .2s;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
}

.alumni-admin .switch input:checked + .slider-round {
    background: var(--ok);
}

.alumni-admin .switch input:checked + .slider-round:before {
    transform: translateX(20px);
}

.alumni-admin .switch input:focus-visible + .slider-round {
    outline: 3px solid rgba(29, 78, 216, .35);
    outline-offset: 2px;
}

.alumni-admin .status-text {
    font-size: 14px;
    font-weight: 600;
    color: var(--ink);
}

.alumni-admin .al-note {
    background: var(--brand-soft);
    color: #1b3fa6;
    border-radius: 12px;
    padding: 12px 16px;
    font-size: 13px;
    margin-bottom: 16px;
}

/* sticky save bar */
.alumni-admin .savebar {
    position: sticky;
    bottom: 14px;
    z-index: 6;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    background: var(--paper);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 12px 16px;
    box-shadow: 0 10px 30px rgba(20, 28, 51, .12);
    margin-bottom: 28px;
}

.alumni-admin .savebar span {
    font-size: 13px;
    color: var(--muted);
}

/* gallery */
.alumni-admin .al-grid2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 18px;
}

.alumni-admin .al-grid2 .al-field {
    margin: 0;
}

@media (max-width: 767px) {
    .alumni-admin .al-grid2 {
        grid-template-columns: minmax(0, 1fr);
    }
}

.alumni-admin .al-block {
    padding: 20px 0;
    border-top: 1px solid var(--line);
}

.alumni-admin .al-block:first-of-type {
    border-top: 0;
    padding-top: 4px;
}

.alumni-admin .al-block h3 {
    font-size: 15px;
    font-weight: 700;
    margin: 0 0 14px;
}

.alumni-admin .al-gitem {
    display: grid;
    grid-template-columns: 150px minmax(0, 1fr) auto;
    gap: 20px;
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 14px;
    margin-bottom: 14px;
    background: #fff;
}

@media (max-width: 991px) {
    .alumni-admin .al-gitem {
        grid-template-columns: minmax(0, 1fr);
    }
}

.alumni-admin .gallery-thumb {
    width: 150px;
    height: 110px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--line);
}

.alumni-admin .al-gside {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
}

.alumni-admin .al-gside .al-actions {
    display: flex;
    gap: 8px;
}

.alumni-admin .al-gside form {
    margin: 0;
}

.alumni-admin .btn-icon {
    width: 38px;
    height: 38px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    border: 1px solid var(--line);
    background: #fff;
    cursor: pointer;
    color: #a8660a;
}

.alumni-admin .btn-icon:hover {
    background: #fff6e5;
}

.alumni-admin .btn-icon.danger {
    color: var(--off);
    border-color: #f3c9cd;
}

.alumni-admin .btn-icon.danger:hover {
    background: var(--off-soft);
}

.alumni-admin .al-empty {
    text-align: center;
    color: var(--muted);
    padding: 28px;
    border: 1.5px dashed var(--line);
    border-radius: 14px;
}

.alumni-admin .al-gform .al-btn {
    margin-top: 14px;
    padding: 8px 14px;
    font-size: 13px;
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
        <div class="content-wrapper alumni-admin">

            <!-- Page Header -->
            <div class="al-head">
                <div>
                    <h1><i class="fa-solid fa-user-graduate"></i> Alumni Page</h1>
                    <p>Edit the reunion banner, student stories and gallery in five languages.</p>
                </div>
                <a href="../alumni.php" target="_blank" class="al-btn">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    View page
                </a>
            </div>

            <!-- Success Message -->
            <?php if($notice): ?>
                <div class="al-msg ok">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= alumni_h($notice) ?>
                </div>
            <?php endif; ?>

            <!-- Error Message -->
            <?php if($error): ?>
                <div class="al-msg err">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <?= alumni_h($error) ?>
                </div>
            <?php endif; ?>

            <!-- Jump navigation -->
            <nav class="al-jump" aria-label="Page sections">
                <a href="#sec-banner"><i class="fa-solid fa-image"></i> Reunion banner</a>
                <a href="#sec-story_left"><i class="fa-solid fa-book-open"></i> Story intro</a>
                <a href="#sec-story_left_bottom"><i class="fa-solid fa-align-left"></i> Story text</a>
                <a href="#sec-story_right"><i class="fa-solid fa-id-card"></i> Story card</a>
                <a href="#sec-gallery"><i class="fa-solid fa-images"></i> Gallery</a>
            </nav>

            <!-- Alumni Sections Management -->
            <form method="post" enctype="multipart/form-data">

                <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                <input type="hidden" name="action" value="save_sections">

                <?php
                    $labels = [
                        'banner'           => 'Reunion Banner',
                        'story_left'       => 'Student Stories – Left Image & Intro',
                        'story_left_bottom'=> 'Student Stories – Left Content Below Image',
                        'story_right'      => 'Student Stories – Right Card'
                    ];

                    $icons = [
                        'banner'            => 'fa-image',
                        'story_left'        => 'fa-book-open',
                        'story_left_bottom' => 'fa-align-left',
                        'story_right'       => 'fa-id-card'
                    ];

                    $langNames = [
                        'en' => 'English',
                        'bn' => 'বাংলা',
                        'fr' => 'Français',
                        'es' => 'Español',
                        'ru' => 'Русский'
                    ];

                    foreach ($labels as $key => $label):
                        $d = $sectionData[$key] ?? [
                            'image_path' => '',
                            'is_active' => 1,
                            'sort_order' => 0,
                            'translations' => []
                        ];
                        $hasImage = ($key !== 'story_left_bottom');
                ?>

                <section class="al-card" id="sec-<?= $key ?>">
                    <!-- Section Header -->
                    <div class="al-card-top">
                        <div class="al-card-title">
                            <span class="al-ico"><i class="fa-solid <?= $icons[$key] ?>"></i></span>
                            <div>
                                <h2>
                                    <?= alumni_h($label) ?>
                                    <span class="status-pill <?= !empty($d['is_active']) ? '' : 'off' ?>"
                                        id="status_<?= $key ?>">
                                        <?= !empty($d['is_active']) ? '● Active' : '● Inactive' ?>
                                    </span>
                                </h2>
                                <p class="al-sub">
                                    <?php if ($key === 'story_left_bottom'): ?>
                                        Title and description shown below the left student-story image.
                                    <?php else: ?>
                                        Text and image for this section.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>

                        <div class="al-langs" title="Languages with a title filled in">
                            <?php foreach ($langNames as $lc => $ln):
                                if ($lc === 'en') continue;
                                $filled = trim((string)($d['translations'][$lc]['title'] ?? '')) !== '';
                            ?>
                                <span class="al-lang-chip <?= $filled ? 'on' : '' ?>"><?= strtoupper($lc) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if ($key === 'story_left_bottom'): ?>
                        <div class="al-note">
                            This is a separate text-only block. Its content is different from the text above the left image, and no image is needed.
                        </div>
                    <?php endif; ?>

                    <div class="al-body <?= $hasImage ? '' : 'single' ?>">

                        <!-- Language-wise Content -->
                        <div>
                            <div class="al-tabs" role="tablist">
                                <?php foreach ($langNames as $lc => $ln):
                                    $filled = trim((string)($d['translations'][$lc]['title'] ?? '')) !== '';
                                ?>
                                    <button type="button" role="tab"
                                        class="al-tab <?= $lc === 'en' ? 'is-active' : '' ?>"
                                        data-lang="<?= $lc ?>">
                                        <?= $ln ?>
                                        <span class="al-dot <?= $filled ? 'on' : '' ?>"></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <?php foreach ($langNames as $lc => $ln):
                                $tr = $d['translations'][$lc] ?? [
                                    'title' => '',
                                    'description' => ''
                                ];
                            ?>
                                <div class="al-pane <?= $lc === 'en' ? 'is-active' : '' ?>" data-lang="<?= $lc ?>">
                                    <!-- Title -->
                                    <div class="al-field">
                                        <label>Title <span class="muted">(<?= $ln ?>)</span></label>
                                        <input class="form-control" name="title[<?= $key ?>][<?= $lc ?>]"
                                            value="<?= alumni_h($tr['title']) ?>" placeholder="<?= $ln ?> title">
                                    </div>

                                    <!-- Description -->
                                    <div class="al-field">
                                        <label>Description <span class="muted">(<?= $ln ?>)</span></label>
                                        <textarea class="form-control" name="description[<?= $key ?>][<?= $lc ?>]" placeholder="<?= $ln ?> description"><?= alumni_h($tr['description']) ?></textarea>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Section Image (not needed for the text-only bottom block) -->
                        <?php if ($hasImage): ?>
                        <div class="al-media">
                            <span class="al-label">Section image</span>

                            <?php if (!empty($d['image_path'])): ?>
                                <img
                                    class="upload-preview"
                                    id="preview_<?= $key ?>"
                                    src="../<?= alumni_h($d['image_path']) ?>"
                                    alt="Alumni Preview"
                                    style="display:block;"
                                >
                            <?php else: ?>
                                <img
                                    class="upload-preview"
                                    id="preview_<?= $key ?>"
                                    src=""
                                    alt="Preview"
                                    style="display:none;"
                                >
                            <?php endif; ?>

                            <input
                                class="form-control image-input"
                                type="file"
                                name="image_<?= $key ?>"
                                accept="image/jpeg,image/png,image/webp"
                                data-preview="preview_<?= $key ?>"
                            >

                            <small class="al-hint d-block mt-2">
                                JPG, PNG or WEBP, up to 2 MB. Leave empty to keep the current image.
                            </small>

                            <?php if (!empty($d['image_path'])): ?>
                                <span class="al-saved">
                                    <i class="fa-solid fa-circle-check"></i> Image uploaded
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Section Settings -->
                    <div class="al-foot">
                        <div class="al-toggle">
                            <label class="switch mb-0">
                                <input
                                    type="checkbox"
                                    class="section-status-toggle"
                                    data-key="<?= $key ?>"
                                    name="active[<?= $key ?>]"
                                    value="1"
                                    <?= !empty($d['is_active']) ? 'checked' : '' ?>
                                >
                                <span class="slider-round"></span>
                            </label>
                            <div>
                                <span class="status-text" id="status_text_<?= $key ?>"><?= !empty($d['is_active']) ? 'Active' : 'Inactive' ?></span>
                                <div class="al-hint">Show this section on the website</div>
                            </div>
                        </div>

                        <div class="al-order">
                            <label class="al-label">Sort order</label>
                            <input
                                class="form-control"
                                type="number"
                                name="sort[<?= $key ?>]"
                                value="<?= (int)$d['sort_order'] ?>"
                            >
                        </div>
                    </div>
                </section>
                <?php endforeach; ?>

                <!-- Save Sections -->
                <div class="savebar">
                    <span>Saves the banner and all three story sections together.</span>
                    <div>
                        <button class="al-btn" type="reset">
                            <i class="fa-solid fa-rotate-left"></i>
                            Discard changes
                        </button>

                        <button class="al-btn primary" type="submit">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save all sections
                        </button>
                    </div>
                </div>
            </form>


            <!-- Reunion Gallery Management -->
            <section class="al-card" id="sec-gallery">
                <div class="al-card-top">
                    <div class="al-card-title">
                        <span class="al-ico"><i class="fa-solid fa-images"></i></span>
                        <div>
                            <h2>Reunion Gallery</h2>
                            <p class="al-sub">Heading and image captions in English, Bengali, French, Spanish and Russian.</p>
                        </div>
                    </div>
                </div>

                <!-- Gallery heading translations -->
                <div class="al-block">
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                        <input type="hidden" name="action" value="save_gallery_heading">
                        <h3>Gallery heading</h3>
                        <div class="al-grid2">
                            <?php
                            $languageNames = ['en'=>'English', 'bn'=>'বাংলা', 'fr'=>'Français', 'es'=>'Español', 'ru'=>'Русский'];
                            foreach ($allowedLanguages as $lang):
                            ?>
                            <div class="al-field">
                                <label><?= alumni_h($languageNames[$lang]) ?></label>
                                <input class="form-control" name="gallery_heading[<?= alumni_h($lang) ?>]" value="<?= alumni_h($galleryHeadings[$lang] ?? 'Reunion Gallery') ?>" required>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="al-btn primary mt-3" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save headings</button>
                    </form>
                </div>

                <div class="al-block">
                    <h3>Add a gallery image</h3>
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                        <input type="hidden" name="action" value="add_gallery">
                        <div class="al-grid2 mb-3">
                            <div class="al-field">
                                <label>Image</label>
                                <input type="file" class="form-control" name="gallery_image" accept="image/png,image/jpeg,image/webp" required>
                            </div>
                            <div class="al-field">
                                <label>Display order</label>
                                <input class="form-control" type="number" name="gallery_sort" value="0">
                            </div>
                        </div>
                        <div class="al-grid2">
                            <?php foreach ($allowedLanguages as $lang): ?>
                            <div class="al-field">
                                <label><?= alumni_h($languageNames[$lang]) ?> caption</label>
                                <input class="form-control" name="gallery_caption[<?= alumni_h($lang) ?>]" placeholder="<?= $lang === 'en' ? 'Reunion moment' : 'Caption in ' . alumni_h($languageNames[$lang]) ?>">
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="al-btn ok mt-3" type="submit"><i class="fa-solid fa-plus"></i> Add image</button>
                    </form>
                </div>

                <div class="al-block">
                    <h3>Gallery images</h3>
                    <?php if (!empty($galleryItems)): ?>
                        <?php foreach ($galleryItems as $g): ?>
                        <div class="al-gitem">
                            <div>
                                <img
                                    class="gallery-thumb"
                                    id="gallery_preview_<?= (int)$g['id'] ?>"
                                    src="../<?= alumni_h($g['image_path']) ?>"
                                    alt=""
                                >
                            </div>

                            <form method="post" enctype="multipart/form-data" class="al-gform">
                                <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                <input type="hidden" name="action" value="gallery_update">
                                <div class="al-grid2">
                                    <?php foreach ($allowedLanguages as $lang): ?>
                                    <div class="al-field">
                                        <label><?= alumni_h($languageNames[$lang]) ?></label>
                                        <input class="form-control" type="text" name="gallery_caption[<?= alumni_h($lang) ?>]" value="<?= alumni_h($g['translations'][$lang] ?? ($lang === 'en' ? $g['caption'] : '')) ?>" placeholder="Caption">
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="al-field">
                                        <label>Order</label>
                                        <input class="form-control" type="number" name="gallery_sort" value="<?= (int)$g['sort_order'] ?>">
                                    </div>
                                </div>
                                <div class="al-field mt-3">
                                    <label>Replace image <span class="muted">(optional)</span></label>
                                    <input
                                        class="form-control gallery-image-input"
                                        type="file"
                                        name="gallery_image"
                                        accept="image/jpeg,image/png,image/webp"
                                        data-preview="gallery_preview_<?= (int)$g['id'] ?>"
                                    >
                                    <small class="al-hint">JPG, PNG or WEBP, up to 2 MB. Leave empty to keep the current image.</small>
                                </div>
                                <button class="al-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save image &amp; captions</button>
                            </form>

                            <div class="al-gside">
                                <span class="status-pill <?= $g['is_active'] ? '' : 'off' ?>"><?= $g['is_active'] ? '● Active' : '● Inactive' ?></span>
                                <div class="al-actions">
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                        <input type="hidden" name="action" value="gallery_toggle">
                                        <button class="btn-icon" title="Activate / Deactivate"><i class="fa-solid fa-power-off"></i></button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Delete this gallery image?')">
                                        <input type="hidden" name="csrf" value="<?= alumni_h($csrf) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                                        <input type="hidden" name="action" value="gallery_delete">
                                        <button class="btn-icon danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="al-empty">No gallery images yet. Add the first one above.</div>
                    <?php endif; ?>
                </div>
            </section>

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
  
document.querySelectorAll('.image-input').forEach(function(input) {

    input.addEventListener('change', function() {

        const file = this.files[0];
        const preview = document.getElementById(
            this.dataset.preview
        );

        if (!file || !preview) return;

        if (file.size > 2 * 1024 * 1024) {
            alert('Maximum image size is 2MB.');
            this.value = '';
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            alert('Only JPG, PNG and WEBP allowed.');
            this.value = '';
            return;
        }

        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';

    });

});

</script>

<script>
document.querySelectorAll('.gallery-image-input').forEach(function(input) {
    input.addEventListener('change', function() {
        const file = this.files[0];
        const preview = document.getElementById(this.dataset.preview);

        if (!file || !preview) return;

        if (file.size > 2 * 1024 * 1024) {
            alert('Maximum image size is 2MB.');
            this.value = '';
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            alert('Only JPG, PNG and WEBP allowed.');
            this.value = '';
            return;
        }

        preview.src = URL.createObjectURL(file);
    });
});
</script>

<script>
  
document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.section-status-toggle')
        .forEach(function(toggle) {

            function updateStatus() {

                const key = toggle.dataset.key;

                const badge = document.getElementById('status_' + key);
                const text = document.getElementById('status_text_' + key);

                if (toggle.checked) {

                    badge.textContent = '● Active';
                    badge.classList.remove('off');

                    text.textContent = 'Active';

                } else {

                    badge.textContent = '● Inactive';
                    badge.classList.add('off');

                    text.textContent = 'Inactive';
                }
            }

            toggle.addEventListener('change', updateStatus);

        });

});

</script>

  <script>
// Language tabs: only switch which pane is visible. All inputs stay in the form, so saving is unchanged.
document.querySelectorAll('.al-tabs').forEach(function (tabs) {
    var body = tabs.parentElement;
    tabs.querySelectorAll('.al-tab').forEach(function (tab) {
        tab.addEventListener('click', function () {
            tabs.querySelectorAll('.al-tab').forEach(function (t) { t.classList.remove('is-active'); });
            body.querySelectorAll('.al-pane').forEach(function (p) { p.classList.remove('is-active'); });
            tab.classList.add('is-active');
            var pane = body.querySelector('.al-pane[data-lang="' + tab.dataset.lang + '"]');
            if (pane) pane.classList.add('is-active');
        });
    });
});
// Keep the language dots in sync while typing
document.querySelectorAll('.al-pane input[name^="title["]').forEach(function (input) {
    input.addEventListener('input', function () {
        var pane = input.closest('.al-pane');
        var body = pane.parentElement;
        var dot = body.querySelector('.al-tab[data-lang="' + pane.dataset.lang + '"] .al-dot');
        if (dot) dot.classList.toggle('on', input.value.trim() !== '');
    });
});
</script>

  </body>

</html>