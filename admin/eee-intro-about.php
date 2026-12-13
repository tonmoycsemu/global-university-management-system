<?php
include("config.php");

// ---- Authentication guard ----
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// ---- Disable page caching ----
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// ---- Content language ----
$allowed_languages = ['en', 'bn', 'es', 'fr', 'ru'];
$cms_lang = $_GET['lang'] ?? 'en';
if (!in_array($cms_lang, $allowed_languages, true)) {
    $cms_lang = 'en';
}

// ---- Helpers ----
function eee_h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ---- Form handling (POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $language = $_GET['lang'] ?? 'en';
    if (!in_array($language, ['en', 'bn', 'es', 'fr', 'ru'], true)) {
        $language = 'en';
    }
    $cms_lang = $language;

    if ($action === 'intro_save') {
        $title = trim($_POST['intro_title'] ?? '');
        $description = trim($_POST['intro_description'] ?? '');
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $id = (int)($_POST['intro_id'] ?? 0);

        if ($title !== '' && $description !== '') {
            if ($id > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE department_intro_content
                     SET title=?, description=?, status=?
                     WHERE id=? AND department_id='eee' AND language_code=?"
                );
                mysqli_stmt_bind_param($stmt, "sssis", $title, $description, $status, $id, $language);
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO department_intro_content
                        (department_id, language_code, title, description, status)
                     VALUES ('eee',?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                        title=VALUES(title),
                        description=VALUES(description),
                        status=VALUES(status)"
                );
                mysqli_stmt_bind_param($stmt, "ssss", $language, $title, $description, $status);
            }
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    } elseif ($action === 'program_text_save') {
        $ug_heading = trim($_POST['ug_heading'] ?? '');
        $ug_credit_text = trim($_POST['ug_credit_text'] ?? '');
        $pg_heading = trim($_POST['pg_heading'] ?? '');
        $pg_credit_text = trim($_POST['pg_credit_text'] ?? '');
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE department_intro_content
             SET ug_heading=?, ug_credit_text=?, pg_heading=?, pg_credit_text=?
             WHERE department_id='eee' AND language_code=?"
        );
        mysqli_stmt_bind_param($stmt, "sssss", $ug_heading, $ug_credit_text, $pg_heading, $pg_credit_text, $language);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } elseif ($action === 'intro_delete') {
        $id = (int)($_POST['intro_id'] ?? 0);
        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM department_intro_content
             WHERE id=? AND department_id='eee' AND language_code=?"
        );
        mysqli_stmt_bind_param($stmt, "is", $id, $language);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } elseif ($action === 'about_save') {
        $title = trim($_POST['title'] ?? '');
        $p1 = trim($_POST['p1'] ?? '');
        $p2 = trim($_POST['p2'] ?? '');
        $p3 = trim($_POST['p3'] ?? '');
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $id = (int)($_POST['about_id'] ?? 0);
        $image = '';

        // Image upload
        if (!empty($_FILES['image_file']['name']) && is_uploaded_file($_FILES['image_file']['tmp_name'])) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed, true)) {
                $upload_dir = dirname(__DIR__) . '/uploads/banner/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $filename = 'dept-eee-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (move_uploaded_file($_FILES['image_file']['tmp_name'], $upload_dir . $filename)) {
                    $image = 'uploads/banner/' . $filename;
                }
            }
        }

        if ($title !== '' && $p1 !== '') {
            if ($id > 0) {

                // Delete old image when a new image is uploaded
                if ($image !== '') {
                    $old_stmt = mysqli_prepare(
                        $conn,
                        "SELECT image
                         FROM department_about_content
                         WHERE id=? AND department_id='eee' AND language_code=?"
                    );
                    mysqli_stmt_bind_param($old_stmt, "is", $id, $language);
                    mysqli_stmt_execute($old_stmt);
                    $old_result = mysqli_stmt_get_result($old_stmt);
                    $old_row = mysqli_fetch_assoc($old_result);
                    mysqli_stmt_close($old_stmt);

                    if (!empty($old_row['image'])) {
                        $old_file = dirname(__DIR__) . '/' . $old_row['image'];
                        if (file_exists($old_file)) {
                            unlink($old_file);
                        }
                    }

                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE department_about_content
                         SET title=?, p1=?, p2=?, p3=?, status=?, image=?
                         WHERE id=? AND department_id='eee' AND language_code=?"
                    );
                    mysqli_stmt_bind_param($stmt, "ssssssis", $title, $p1, $p2, $p3, $status, $image, $id, $language);
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE department_about_content
                         SET title=?, p1=?, p2=?, p3=?, status=?
                         WHERE id=? AND department_id='eee' AND language_code=?"
                    );
                    mysqli_stmt_bind_param($stmt, "sssssis", $title, $p1, $p2, $p3, $status, $id, $language);
                }
            } else {
                if ($image === '') {
                    $image = 'uploads/banner/dept-eee.jpg';
                }
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO department_about_content
                        (department_id, language_code, image, title, p1, p2, p3, status)
                     VALUES ('eee',?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                        image=VALUES(image),
                        title=VALUES(title),
                        p1=VALUES(p1),
                        p2=VALUES(p2),
                        p3=VALUES(p3),
                        status=VALUES(status)"
                );
                mysqli_stmt_bind_param($stmt, "sssssss", $language, $image, $title, $p1, $p2, $p3, $status);
            }
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    } elseif ($action === 'about_delete') {
        $id = (int)($_POST['about_id'] ?? 0);
        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM department_about_content
             WHERE id=? AND department_id='eee' AND language_code=?"
        );
        mysqli_stmt_bind_param($stmt, "is", $id, $language);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    header("Location: eee-intro-about.php?lang=" . urlencode($language));
    exit();
}

// ---- Page data ----

// Introduction entries
$intro_rows = [];
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, title, description, status, updated_at
     FROM department_intro_content
     WHERE department_id='eee' AND language_code=?
     ORDER BY id DESC"
);
mysqli_stmt_bind_param($stmt, "s", $cms_lang);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $intro_rows[] = $row;
}
mysqli_stmt_close($stmt);

// Curriculum heading & credit text
$ptext = null;
$stmt = mysqli_prepare(
    $conn,
    "SELECT ug_heading, ug_credit_text, pg_heading, pg_credit_text
     FROM department_intro_content
     WHERE department_id='eee' AND language_code=?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "s", $cms_lang);
mysqli_stmt_execute($stmt);
$ptext = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
mysqli_stmt_close($stmt);

// About-program entries
$about_rows = [];
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, image, title, p1, p2, p3, status, updated_at
     FROM department_about_content
     WHERE department_id='eee' AND language_code=?
     ORDER BY id DESC"
);
mysqli_stmt_bind_param($stmt, "s", $cms_lang);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $about_rows[] = $row;
}
mysqli_stmt_close($stmt);
?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8"/>
        <meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport"/>
        <title>EEE Intro-About</title>
        <link href="vendors/ti-icons/css/themify-icons.css" rel="stylesheet"/>
        <link href="vendors/base/vendor.bundle.base.css" rel="stylesheet"/>
        <link href="css/style.css" rel="stylesheet"/>
        <link href="images/fav.png" rel="shortcut icon"/>
        <link href="assets/css/all.min.css" rel="stylesheet">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">
        <style>
            .cur {
                --grad-hero: linear-gradient(120deg, #5e0b27 0%, #8f1a40 55%, #b3264f 100%);
                --grad-accent: linear-gradient(135deg, #6b0f2b, #a31d49);
                /* FLAT LOOK: set both lines above to a solid color, e.g. --grad-hero:#7a1535;--grad-accent:#8f1a40; */
                --gold: #c9a46a;
                --serif: 'Cormorant Garamond', Georgia, serif;
                --c-primary: #8f1a40;
                --c-primary-2: #b3264f;
                --c-primary-soft: #fbeaf0;
                --c-ink: #2a1218;
                --c-text: #4a3a3f;
                --c-muted: #8a7a7f;
                --c-line: #eadfd8;
                --c-surface: #fff;
                --c-bg: #faf3ec;
                --c-ok: #8a6a2f;
                --c-ok-soft: #fbf3e3;
                --c-warn: #d97706;
                --c-danger: #e11d48;
                --c-danger-soft: #fff1f2;
                font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                color: var(--c-text);
            }

            .cur * {
                box-sizing: border-box;
            }

            .cur [hidden] {
                display: none !important;
            }

            .cur h1,
            .cur h2,
            .cur h3,
            .cur h4,
            .cur h5,
            .cur h6 {
                font-family: inherit;
                color: var(--c-ink);
                letter-spacing: -.01em;
            }

            /* Hero */
            .cur-hero {
                position: relative;
                overflow: hidden;
                border-radius: 22px;
                padding: 28px 30px;
                color: #fff;
                background: var(--grad-hero);
                box-shadow: 0 18px 40px -18px rgba(143, 26, 64, .55);
            }

            .cur-hero::before,
            .cur-hero::after {
                content: "";
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, .08);
            }

            .cur-hero::before {
                width: 280px;
                height: 280px;
                right: -60px;
                top: -110px;
            }

            .cur-hero::after {
                width: 180px;
                height: 180px;
                right: 150px;
                bottom: -110px;
            }

            .cur-hero > * {
                position: relative;
                z-index: 1;
            }

            .cur-hero .eyebrow {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                font-size: 12px;
                font-weight: 600;
                letter-spacing: .08em;
                text-transform: uppercase;
                background: rgba(255, 255, 255, .16);
                padding: 6px 12px;
                border-radius: 999px;
            }

            .cur-hero h2 {
                color: #fff;
                font-weight: 800;
                font-size: 28px;
                margin: 14px 0 6px;
            }

            .cur-hero p {
                margin: 0;
                color: rgba(255, 255, 255, .82);
                font-size: 14px;
                max-width: 620px;
            }

            .cur-flow {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                margin-top: 14px;
                font-size: 13px;
                font-weight: 600;
            }

            .cur-flow span {
                background: rgba(255, 255, 255, .15);
                padding: 4px 12px;
                border-radius: 999px;
            }

            .cur-flow i {
                opacity: .7;
                font-size: 11px;
            }

            /* Toolbar */
            .cur-toolbar {
                display: flex;
                flex-wrap: wrap;
                gap: 14px;
                align-items: center;
                justify-content: space-between;
                margin: 20px 0 6px;
                padding: 12px;
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 18px;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            }

            .cur-toolbar .group {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                align-items: center;
            }

            .cur-seg {
                display: inline-flex;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 14px;
                gap: 4px;
            }

            .cur-seg button {
                border: 0;
                background: transparent;
                padding: 9px 16px;
                border-radius: 11px;
                font-size: 13px;
                font-weight: 600;
                color: var(--c-muted);
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: .18s;
            }

            .cur-seg button small {
                font-weight: 600;
                opacity: .75;
            }

            .cur-seg button.active {
                background: var(--c-surface);
                color: var(--c-primary);
                box-shadow: 0 2px 8px rgba(143, 26, 64, .16);
            }

            .cur-langs {
                display: inline-flex;
                gap: 4px;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 14px;
            }

            .cur-langs a {
                padding: 8px 11px;
                border-radius: 10px;
                font-size: 12px;
                font-weight: 700;
                letter-spacing: .04em;
                color: var(--c-muted);
                text-decoration: none;
                transition: .18s;
            }

            .cur-langs a:hover {
                color: var(--c-primary);
            }

            .cur-langs a.active {
                background: var(--c-primary);
                color: #fff;
                box-shadow: 0 4px 10px rgba(143, 26, 64, .3);
            }

            .cur-search {
                position: relative;
            }

            .cur-search i {
                position: absolute;
                left: 13px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--c-muted);
                font-size: 13px;
            }

            .cur-search input {
                height: 42px;
                width: 230px;
                border: 1px solid var(--c-line);
                border-radius: 12px;
                padding: 0 14px 0 36px;
                font-size: 13px;
                background: var(--c-surface);
                color: var(--c-ink);
                outline: 0;
                transition: .18s;
            }

            .cur-search input:focus {
                border-color: var(--c-primary);
                box-shadow: 0 0 0 4px rgba(143, 26, 64, .12);
            }

            .cur-btn {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                height: 42px;
                padding: 0 16px;
                border-radius: 12px;
                border: 1px solid transparent;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                transition: .18s;
                white-space: nowrap;
            }

            .cur-btn.primary {
                background: var(--grad-accent);
                color: #fff;
                box-shadow: 0 8px 18px -8px rgba(143, 26, 64, .7);
            }

            .cur-btn.primary:hover {
                transform: translateY(-1px);
                box-shadow: 0 12px 22px -8px rgba(143, 26, 64, .75);
            }

            .cur-btn.soft {
                background: var(--c-primary-soft);
                color: var(--c-primary);
            }

            .cur-btn.soft:hover {
                background: #f5d9e3;
            }

            .cur-btn.ghost {
                background: var(--c-surface);
                border-color: var(--c-line);
                color: var(--c-text);
            }

            .cur-btn.ghost:hover {
                border-color: var(--c-primary);
                color: var(--c-primary);
            }

            .cur-btn.danger {
                background: var(--c-danger);
                color: #fff;
            }

            .cur-btn.danger:hover {
                background: #be123c;
            }

            .cur-btn.sm {
                height: 34px;
                padding: 0 12px;
                font-size: 12px;
                border-radius: 10px;
            }

            /* Stats */
            .cur-stats {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 14px;
                margin: 18px 0 22px;
            }

            .cur-stat {
                display: flex;
                align-items: center;
                gap: 14px;
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 18px;
                padding: 16px 18px;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            }

            .cur-stat .ic {
                width: 44px;
                height: 44px;
                border-radius: 14px;
                display: grid;
                place-items: center;
                font-size: 17px;
                flex: none;
            }

            .cur-stat .ic.a {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-stat .ic.b {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-stat .ic.c {
                background: #f3e8ee;
                color: #6b0f2b;
            }

            .cur-stat .ic.d {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-stat b {
                display: block;
                font-size: 22px;
                line-height: 1.1;
                color: var(--c-ink);
                font-weight: 800;
            }

            .cur-stat span {
                font-size: 12px;
                color: var(--c-muted);
                font-weight: 500;
            }

            .cur-section-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 8px;
                margin-bottom: 14px;
            }

            .cur-section-head h5 {
                margin: 0;
                font-size: 17px;
                font-weight: 800;
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .cur-section-head h5 i {
                width: 34px;
                height: 34px;
                border-radius: 11px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                display: grid;
                place-items: center;
                font-size: 14px;
            }

            .cur-section-head small {
                color: var(--c-muted);
                font-weight: 500;
            }

            /* Year accordion */
            .cur-year {
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 20px;
                margin-bottom: 14px;
                overflow: hidden;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
                transition: box-shadow .2s;
            }

            .cur-year:hover {
                box-shadow: 0 10px 26px -14px rgba(15, 23, 42, .18);
            }

            .cur-year .accordion-button {
                display: flex;
                align-items: center;
                gap: 14px;
                padding: 18px 20px;
                background: transparent;
                box-shadow: none;
                font-weight: 700;
                color: var(--c-ink);
                font-size: 15px;
            }

            .cur-year .accordion-button:not(.collapsed) {
                background: linear-gradient(90deg, #fdf3f6, #fff);
                color: var(--c-ink);
            }

            .cur-year .accordion-button:focus {
                box-shadow: none;
            }

            .cur-year .accordion-button::after {
                margin-left: 8px;
            }

            .cur-year .num {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--grad-accent);
                color: #fff;
                display: grid;
                place-items: center;
                font-weight: 800;
                font-size: 15px;
                flex: none;
            }

            .cur-year .ttl {
                flex: 1;
                min-width: 0;
            }

            .cur-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-left: auto;
                margin-right: 6px;
            }

            .cur-chip {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 10px;
                border-radius: 999px;
                font-size: 11.5px;
                font-weight: 600;
                background: var(--c-bg);
                color: var(--c-muted);
            }

            .cur-chip.cr {
                background: var(--c-ok-soft);
                color: var(--c-ok);
            }

            .cur-chip.pr {
                background: var(--c-primary-soft);
                color: var(--c-primary);
            }

            .cur-year .accordion-body {
                padding: 6px 20px 20px;
            }

            .cur-year-actions {
                display: flex;
                flex-wrap: wrap;
                justify-content: flex-end;
                gap: 8px;
                margin-bottom: 14px;
            }

            .cur-icon-btn {
                width: 34px;
                height: 34px;
                display: inline-grid;
                place-items: center;
                border-radius: 10px;
                border: 1px solid var(--c-line);
                background: var(--c-surface);
                color: var(--c-muted);
                font-size: 13px;
                cursor: pointer;
                transition: .16s;
            }

            .cur-icon-btn:hover {
                color: var(--c-primary);
                border-color: var(--c-primary);
                background: var(--c-primary-soft);
            }

            .cur-icon-btn.del:hover {
                color: var(--c-danger);
                border-color: var(--c-danger);
                background: var(--c-danger-soft);
            }

            /* Semester cards */
            .cur-sem-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 16px;
            }

            .cur-sem {
                border: 1px solid var(--c-line);
                border-radius: 16px;
                background: #fffdfb;
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }

            .cur-sem-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                flex-wrap: wrap;
                padding: 14px 16px;
                border-bottom: 1px solid var(--c-line);
                background: var(--c-surface);
            }

            .cur-sem-head h6 {
                margin: 0;
                font-size: 14.5px;
                font-weight: 800;
            }

            .cur-sem-head .meta {
                display: flex;
                gap: 6px;
                margin-top: 6px;
                flex-wrap: wrap;
            }

            .cur-sem-head .tools {
                display: flex;
                gap: 6px;
                align-items: center;
            }

            .cur-courses {
                width: 100%;
                border-collapse: collapse;
                margin: 0;
            }

            .cur-courses th {
                text-align: left;
                font-size: 10.5px;
                text-transform: uppercase;
                letter-spacing: .07em;
                color: var(--c-muted);
                font-weight: 700;
                padding: 10px 16px;
                background: #fbf6f2;
                border-bottom: 1px solid var(--c-line);
            }

            .cur-courses td {
                padding: 11px 16px;
                border-bottom: 1px solid #f1e8e2;
                vertical-align: middle;
                font-size: 13px;
            }

            .cur-courses tr:last-child td {
                border-bottom: 0;
            }

            .cur-courses tbody tr:hover td {
                background: #fdf6f8;
            }

            .cur-code {
                display: inline-block;
                padding: 3px 9px;
                border-radius: 8px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                font-weight: 700;
                font-size: 11.5px;
                white-space: nowrap;
            }

            .cur-cname {
                display: block;
                color: var(--c-ink);
                font-weight: 600;
                margin-top: 4px;
                line-height: 1.35;
            }

            .cur-cr {
                display: inline-grid;
                place-items: center;
                min-width: 34px;
                height: 26px;
                padding: 0 8px;
                border-radius: 8px;
                background: var(--c-ok-soft);
                color: var(--c-ok);
                font-weight: 700;
                font-size: 12px;
            }

            .cur-row-actions {
                display: flex;
                gap: 6px;
                justify-content: flex-end;
            }

            .cur-empty {
                padding: 26px 16px;
                text-align: center;
                color: var(--c-muted);
                font-size: 13px;
            }

            .cur-empty i {
                display: block;
                font-size: 22px;
                margin-bottom: 8px;
                opacity: .5;
            }

            .cur-noresult {
                padding: 40px 16px;
                text-align: center;
                color: var(--c-muted);
                background: var(--c-surface);
                border: 1px dashed var(--c-line);
                border-radius: 18px;
            }

            .cur-sem-foot {
                margin-top: auto;
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 10px 16px;
                background: #fbf6f2;
                border-top: 1px solid var(--c-line);
                font-size: 12px;
                color: var(--c-muted);
                font-weight: 600;
            }

            .cur-sem-foot b {
                color: var(--c-ink);
            }

            /* Modals */
            .cur-modal .modal-content {
                border: 0;
                border-radius: 22px;
                overflow: hidden;
                box-shadow: 0 30px 70px -20px rgba(15, 23, 42, .45);
                font-family: 'Inter', system-ui, sans-serif;
            }

            .cur-modal .modal-header {
                border: 0;
                padding: 22px 24px 6px;
                align-items: flex-start;
            }

            .cur-modal .modal-title {
                font-weight: 800;
                font-size: 18px;
                color: var(--c-ink);
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .cur-modal .modal-title i {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                display: grid;
                place-items: center;
                font-size: 15px;
            }

            .cur-modal .modal-body {
                padding: 14px 24px 6px;
            }

            .cur-modal .modal-footer {
                border: 0;
                padding: 14px 24px 22px;
                gap: 8px;
            }

            .cur-modal .form-label {
                font-size: 12px;
                font-weight: 700;
                color: var(--c-ink);
                margin-bottom: 6px;
            }

            .cur-modal .form-control,
            .cur-modal .form-select {
                height: 44px;
                border-radius: 12px;
                border: 1px solid var(--c-line);
                font-size: 14px;
                padding: 0 14px;
                background-color: #fffdfb;
                color: var(--c-ink);
            }

            .cur-modal .form-select {
                padding-right: 36px;
            }

            .cur-modal .form-control:focus,
            .cur-modal .form-select:focus {
                border-color: var(--c-primary);
                box-shadow: 0 0 0 4px rgba(143, 26, 64, .12);
                background-color: #fff;
            }

            .cur-modal .is-locked {
                pointer-events: none;
                background-color: #f4eeea;
                color: var(--c-muted);
            }

            .cur-modal .lang-tag {
                display: inline-block;
                margin-left: 6px;
                padding: 1px 7px;
                border-radius: 6px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                font-size: 10.5px;
                letter-spacing: .05em;
            }

            .cur-radio {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 12px;
            }

            .cur-radio input {
                position: absolute;
                opacity: 0;
                pointer-events: none;
            }

            .cur-radio label {
                margin: 0;
                text-align: center;
                padding: 9px 10px;
                border-radius: 9px;
                font-size: 13px;
                font-weight: 600;
                color: var(--c-muted);
                cursor: pointer;
                transition: .16s;
            }

            .cur-radio input:checked + label {
                background: var(--c-surface);
                color: var(--c-primary);
                box-shadow: 0 2px 8px rgba(143, 26, 64, .16);
            }

            .cur-del-ic {
                width: 60px;
                height: 60px;
                border-radius: 50%;
                background: var(--c-danger-soft);
                color: var(--c-danger);
                display: grid;
                place-items: center;
                font-size: 24px;
                margin: 6px auto 14px;
            }

            @media (max-width: 1199px) {
                .cur-sem-grid {
                    grid-template-columns: 1fr;
                }

                .cur-stats {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 767px) {
                .cur-hero {
                    padding: 22px 20px;
                }

                .cur-hero h2 {
                    font-size: 22px;
                }

                .cur-search input {
                    width: 100%;
                }

                .cur-search {
                    flex: 1 1 100%;
                }

                .cur-chips {
                    display: none;
                }

                .cur-stats {
                    grid-template-columns: 1fr 1fr;
                }

                .cur-year .accordion-button {
                    padding: 14px;
                }
            }

        
            .content-wrapper {
                background: #fff !important;
            }

            .cur-hero {
                background:
                    repeating-linear-gradient(135deg, rgba(255, 255, 255, .045) 0 2px, transparent 2px 16px),
                    var(--grad-hero);
                border-radius: 26px;
                box-shadow: 0 22px 44px -20px rgba(107, 15, 43, .6);
            }

            .cur-hero h2 {
                font-family: var(--serif);
                font-size: 38px;
                font-weight: 700;
                letter-spacing: 0;
            }

            .cur-hero .eyebrow {
                letter-spacing: .18em;
                border: 1px solid rgba(255, 255, 255, .28);
            }

            .cur-section-head h5,
            .cur-modal .modal-title {
                font-family: var(--serif);
                font-size: 23px;
                font-weight: 700;
                letter-spacing: 0;
            }

            .cur-section-head h5 i,
            .cur-modal .modal-title i {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-toolbar,
            .cur-stat,
            .cur-year {
                border-color: #eadfd8;
                background: #fff;
                box-shadow: 0 6px 18px -12px rgba(107, 15, 43, .18);
            }

            .cur-toolbar {
                border-radius: 22px;
            }

            .cur-seg {
                background: #f6ece4;
            }

            .cur-seg button.active {
                background: var(--grad-accent);
                color: #fff;
                box-shadow: 0 10px 20px -10px rgba(107, 15, 43, .7);
            }

            .cur-langs {
                background: #f6ece4;
            }

            .cur-btn.primary {
                border-bottom: 3px solid var(--gold);
                box-shadow: 0 12px 22px -12px rgba(107, 15, 43, .7);
            }

            .cur-btn.soft {
                background: #fbf3e3;
                color: #8a6a2f;
            }

            .cur-btn.soft:hover {
                background: #f5e8cc;
            }

            .cur-year .num {
                border-bottom: 3px solid var(--gold);
            }

            .cur-year .accordion-button:not(.collapsed) {
                background: linear-gradient(90deg, #fdf3f6, #fff);
            }

            .cur-code {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-chip.pr {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-sem {
                background: #fffdfb;
            }

            .cur-sem-foot b {
                font-family: var(--serif);
                font-size: 17px;
            }

            .cur-stat b {
                font-family: var(--serif);
                font-size: 28px;
                font-weight: 700;
            }

            .cur-courses th {
                background: #fbf6f2;
            }

            .cur-modal .modal-content {
                border-radius: 26px;
            }

            @media (max-width: 767px) {
                .cur-hero h2 {
                    font-size: 28px;
                }
            }

        
            .cur-stat b,
            .cur-hero h2,
            .cur-sec-head .num {
                font-variant-numeric: lining-nums;
                font-feature-settings: "lnum" 1;
            }

            .cur .cur-seg a {
                border: 0;
                background: transparent;
                padding: 9px 16px;
                border-radius: 11px;
                font-size: 13px;
                font-weight: 600;
                color: var(--c-muted);
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: .18s;
                text-decoration: none;
            }

            .cur .cur-seg a span {
                display: inline-grid;
                place-items: center;
                width: 20px;
                height: 20px;
                border-radius: 7px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                font-size: 11px;
                font-weight: 800;
            }

            .cur .cur-seg a:hover {
                color: var(--c-primary);
            }

            .cur .cur-seg a.active {
                background: var(--grad-accent);
                color: #fff;
                box-shadow: 0 10px 20px -10px rgba(107, 15, 43, .7);
            }

            .cur .cur-seg a.active span {
                background: rgba(255, 255, 255, .22);
                color: #fff;
            }

            .cur .cur-langs button {
                border: 0;
                background: transparent;
                padding: 8px 11px;
                border-radius: 10px;
                font-size: 12px;
                font-weight: 700;
                letter-spacing: .04em;
                color: var(--c-muted);
                transition: .18s;
                cursor: pointer;
            }

            .cur .cur-langs button:hover {
                color: var(--c-primary);
            }

            .cur .cur-langs button.active {
                background: var(--c-primary);
                color: #fff;
                box-shadow: 0 4px 10px rgba(143, 26, 64, .3);
            }

            .cur-card {
                background: #fff;
                border: 1px solid #eadfd8;
                border-radius: 22px;
                margin-bottom: 18px;
                box-shadow: 0 6px 18px -12px rgba(107, 15, 43, .18);
                overflow: hidden;
                scroll-margin-top: 90px;
            }

            .cur-card-body {
                padding: 20px 22px 22px;
            }

            .cur-card-head {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 16px;
            }

            .cur-sec-head {
                display: flex;
                align-items: center;
                gap: 14px;
            }

            .cur-sec-head .num {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--grad-accent);
                color: #fff;
                display: grid;
                place-items: center;
                font-weight: 800;
                font-size: 15px;
                flex: none;
                border-bottom: 3px solid var(--gold);
            }

            .cur-sec-head h5 {
                margin: 0;
                font-family: var(--serif);
                font-size: 23px;
                font-weight: 700;
                letter-spacing: 0;
                color: var(--c-ink);
            }

            .cur-sec-head small {
                display: block;
                margin-top: 2px;
                color: var(--c-muted);
                font-weight: 500;
                font-size: 12.5px;
            }

            .cur .table-responsive {
                border: 1px solid var(--c-line);
                border-radius: 16px;
            }

            .cur-table {
                width: 100%;
                border-collapse: collapse;
                margin: 0;
            }

            .cur-table th {
                text-align: left;
                font-size: 10.5px;
                text-transform: uppercase;
                letter-spacing: .07em;
                color: var(--c-muted);
                font-weight: 700;
                padding: 11px 16px;
                background: #fbf6f2;
                border-bottom: 1px solid var(--c-line);
                white-space: nowrap;
            }

            .cur-table td {
                padding: 13px 16px;
                border-bottom: 1px solid #f1e8e2;
                vertical-align: middle;
                font-size: 13px;
                color: var(--c-text);
                background: transparent;
            }

            .cur-table td.cur-title {
                color: var(--c-ink);
                font-weight: 600;
            }

            .cur-table td.text-muted {
                color: var(--c-muted) !important;
            }

            .cur-table tbody tr:last-child td {
                border-bottom: 0;
            }

            .cur-table tbody tr:hover td {
                background: #fdf6f8;
            }

            .cur-table td.cur-act {
                white-space: nowrap;
                text-align: right;
            }

            .cur-table td.cur-act .cur-icon-btn + .cur-icon-btn {
                margin-left: 6px;
            }

            .cur-table td.cur-act .cur-row-actions {
                justify-content: flex-end;
            }

            .cur-thumb {
                display: block;
                width: 110px;
                height: 70px;
                object-fit: cover;
                border-radius: 10px;
                border: 1px solid var(--c-line);
            }

            .cur .cur-pill {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 11px;
                border-radius: 999px;
                font-size: 11.5px;
                font-weight: 700;
                line-height: 1.2;
            }

            .cur .cur-pill::before {
                content: "";
                width: 6px;
                height: 6px;
                border-radius: 50%;
                background: currentColor;
            }

            .cur .cur-pill.on {
                background: #e9f5ee;
                color: #2d7a4b;
            }

            .cur .cur-pill.off {
                background: #f3ecea;
                color: var(--c-muted);
            }

            .cur-modal textarea.form-control {
                height: auto;
                min-height: 0;
                padding: 12px 14px;
                line-height: 1.55;
            }

            .cur-modal input[type=file].form-control {
                padding: 9px 14px;
                line-height: 1.6;
            }

            .cur-modal .form-control:disabled {
                background-color: #f4eeea;
                color: var(--c-muted);
            }

            .cur-modal .cur-del-text {
                text-align: center;
                font-weight: 600;
                color: var(--c-ink);
                margin: 0;
            }

            @media (max-width: 767px) {
                .cur-card-body {
                    padding: 16px;
                }

                .cur-sec-head h5 {
                    font-size: 20px;
                }

                .cur .cur-seg {
                    flex-wrap: wrap;
                }
            }

        
            .cur-hero {
                color: var(--c-ink);
                border: 1px solid #f0dcd3;
                border-radius: 26px;
                background:
                    radial-gradient(
                        circle at 100% 0,
                        transparent 0 300px,
                        rgba(201, 164, 106, .38) 301px 303px,
                        transparent 304px 372px,
                        rgba(201, 164, 106, .30) 373px 375px,
                        transparent 376px
                    ),
                    linear-gradient(120deg, #f6dde0 0%, #fbeeea 42%, #fdf5ef 70%, #f4e2c9 100%);
                box-shadow: 0 22px 44px -28px rgba(107, 15, 43, .35);
            }

            .cur-hero::before {
                width: 230px;
                height: 230px;
                border-radius: 40px;
                right: -50px;
                bottom: -100px;
                top: auto;
                transform: rotate(32deg);
                background: linear-gradient(135deg, rgba(238, 200, 184, .6), rgba(238, 200, 184, .18));
            }

            .cur-hero::after {
                width: 96px;
                height: 250px;
                right: 190px;
                top: 24px;
                bottom: auto;
                border-radius: 0;
                background: radial-gradient(circle, rgba(143, 26, 64, .2) 0 3px, transparent 3.6px) 0 0/48px 50px;
            }

            .cur-hero h2 {
                color: var(--c-ink);
            }

            .cur-hero p {
                color: #6b5a60;
            }

            .cur-hero .eyebrow {
                background: rgba(255, 255, 255, .72);
                color: #8f1a40;
                border: 1px solid rgba(143, 26, 64, .2);
            }

            .cur-flow span {
                background: #fff;
                color: #8f1a40;
                border: 1px solid #eadfd8;
                box-shadow: 0 4px 10px -6px rgba(107, 15, 43, .25);
            }

            .cur-flow i {
                color: #8f1a40;
                opacity: .55;
            }

            @media (max-width: 767px) {
                .cur-hero::after {
                    display: none;
                }

                .cur-hero::before {
                    width: 170px;
                    height: 170px;
                    right: -60px;
                    bottom: -80px;
                }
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
                        <div class="cur">
                            <!-- Hero -->
                            <div class="cur-hero">
                                <span class="eyebrow"><i class="fa-solid fa-graduation-cap"></i> Department of EEE</span>
                                <h2>EEE Intro &amp; About</h2>
                                <p>Manage the Electrical &amp; Electronic Engineering department introduction and about-program content for every language.</p>
                                <div class="cur-flow">
                                    <span>Introduction</span>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <span>Curriculum text</span>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <span>About program</span>
                                </div>
                            </div>

                            <?php
                                $ad_active = count(array_filter(array_merge($intro_rows, $about_rows), function ($r) {
                                    return ($r['status'] ?? '') === 'active';
                                }));
                            ?>
                            <!-- Toolbar -->
                            <div class="cur-toolbar">
                                <div class="group">
                                    <nav class="cur-seg" id="adNav">
                                        <a href="#sec1" class="active"><span>1</span>Introduction</a>
                                        <a href="#sec2"><span>2</span>Curriculum Heading & Credit Text</a>
                                        <a href="#sec3"><span>3</span>About The Program</a>
                                    </nav>
                                </div>
                                <div class="group">
                                    <div class="cur-langs" title="Content language">
                                        <button type="button" class="<?= $cms_lang == 'en' ? 'active' : '' ?>" title="English" onclick="changeLanguage('en')">EN</button>
                                        <button type="button" class="<?= $cms_lang == 'bn' ? 'active' : '' ?>" title="বাংলা" onclick="changeLanguage('bn')">BN</button>
                                        <button type="button" class="<?= $cms_lang == 'es' ? 'active' : '' ?>" title="Español" onclick="changeLanguage('es')">ES</button>
                                        <button type="button" class="<?= $cms_lang == 'fr' ? 'active' : '' ?>" title="Français" onclick="changeLanguage('fr')">FR</button>
                                        <button type="button" class="<?= $cms_lang == 'ru' ? 'active' : '' ?>" title="Русский" onclick="changeLanguage('ru')">RU</button>
                                    </div>
                                </div>
                            </div>

                            <div class="cur-stats">
                                <div class="cur-stat">
                                    <div class="ic a"><i class="fa-solid fa-building-columns"></i></div>
                                    <div>
                                        <b><?= count($intro_rows) ?></b>
                                        <span>Intro entries</span>
                                    </div>
                                </div>
                                <div class="cur-stat">
                                    <div class="ic b"><i class="fa-solid fa-graduation-cap"></i></div>
                                    <div>
                                        <b><?= count($about_rows) ?></b>
                                        <span>About entries</span>
                                    </div>
                                </div>
                                <div class="cur-stat">
                                    <div class="ic c"><i class="fa-solid fa-circle-check"></i></div>
                                    <div>
                                        <b><?= $ad_active ?></b>
                                        <span>Active entries</span>
                                    </div>
                                </div>
                                <div class="cur-stat">
                                    <div class="ic d"><i class="fa-solid fa-language"></i></div>
                                    <div>
                                        <b>5</b>
                                        <span>Languages</span>
                                    </div>
                                </div>
                            </div>

                            <div class="cur-card" id="sec1">
                                <div class="cur-card-body">
                                    <div class="cur-card-head">
                                        <div class="cur-sec-head">
                                            <span class="num">1</span>
                                            <div>
                                                <h5>EEE Department Introduction</h5>
                                                <small>Add, edit or delete the introduction content.</small>
                                            </div>
                                        </div>

                                        <button class="cur-btn primary" type="button" data-bs-toggle="modal" data-bs-target="#introModalAdd"><i class="fa-solid fa-plus"></i> Add Intro</button>
                                    </div>

                                    <!-- Table -->
                                    <div class="table-responsive">
                                        <table class="cur-table">
                                            <thead>
                                                <tr>
                                                    <th style="width: 70px;">#</th>
                                                    <th>Title</th>
                                                    <th>Description (Preview)</th>
                                                    <th style="width: 110px;">Status</th>
                                                    <th style="width: 140px;">Updated</th>
                                                    <th style="width:120px;text-align:right">Action</th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                <?php if (!$intro_rows): ?>
                                                    <tr>
                                                        <td colspan="6"><div class="cur-empty"><i class="fa-regular fa-file-lines"></i>No introduction content found for this language.</div></td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($intro_rows as $index => $item): ?>
                                                        <tr data-id="<?= (int)$item['id'] ?>">
                                                            <td><?= $index + 1 ?></td>
                                                            <td class="cur-title"><?= eee_h($item['title']) ?></td>
                                                            <td class="text-muted"><?= eee_h(mb_strimwidth($item['description'], 0, 260, '...')) ?></td>
                                                            <td>
                                                                <?= $item['status'] === 'active' ? '<span class="badge cur-pill on">Active</span>' : '<span class="badge cur-pill off">Inactive</span>' ?>
                                                            </td>
                                                            <td><?= eee_h($item['updated_at']) ?></td>
                                                            <td class="cur-act">
                                                                <button class="cur-icon-btn intro-edit-btn" type="button" title="Edit"
                                                                    data-id="<?= (int)$item['id'] ?>"
                                                                    data-status="<?= eee_h($item['status']) ?>"
                                                                    data-title="<?= eee_h($item['title']) ?>"
                                                                    data-description="<?= eee_h($item['description']) ?>">
                                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                                </button>
                                                                <button class="cur-icon-btn del intro-delete-btn" type="button" title="Delete" data-id="<?= (int)$item['id'] ?>">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Add Modal -->
                            <div class="modal fade cur-modal" id="introModalAdd" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-plus"></i> <span>Add EEE Introduction</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="introAddForm">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <!-- fixed department -->
                                                <input type="hidden" name="department_id" value="eee" />

                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status" required>
                                                            <option value="active" selected>Active</option>
                                                            <option value="inactive">Inactive</option>
                                                        </select>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <label class="form-label">Updated At (demo)</label>
                                                        <input class="form-control" value="Auto (PHP later)" disabled />
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Title</label>
                                                        <input class="form-control" name="intro_title" placeholder="e.g. Introduction Department of EEE" required />
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Description</label>
                                                        <textarea class="form-control" name="intro_description" rows="5" placeholder="Write department introduction..." required></textarea>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- Edit Modal -->
                            <div class="modal fade cur-modal" id="introModalEdit" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-pen-to-square"></i> <span>Edit EEE Introduction</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="introEditForm">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <input type="hidden" name="intro_id" value="1" />
                                                <input type="hidden" name="department_id" value="eee" />

                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status" required>
                                                            <option value="active" selected>Active</option>
                                                            <option value="inactive">Inactive</option>
                                                        </select>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Title</label>
                                                        <input class="form-control" name="intro_title" value="Introduction Department of Electrical and Electronic &amp; Engineering" required />
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Description</label>
                                                        <textarea class="form-control" name="intro_description" rows="5" required>The program continues to attract students from diverse academic and professional backgrounds as they recognize how Electrical and Electronic Engineering provides a strong platform to explore computational thinking, software development, and engineering principles. Through this program, students examine the intellectual foundations of computer science, the evolution of modern computing technologies, and the practical application of engineering solutions that address real-world technological challenges.</textarea>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Update</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- Delete Modal -->
                            <div class="modal fade cur-modal" id="introModalDelete" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-trash-can"></i> <span>Delete EEE Introduction</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="introDeleteForm">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <input type="hidden" name="intro_id" value="1" />
                                                <input type="hidden" name="department_id" value="eee" />
                                                <div class="cur-del-ic"><i class="fa-solid fa-trash-can"></i></div>
                                                <p class="cur-del-text">Are you sure you want to delete this introduction?</p>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn danger" type="submit"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <!-- /EEE Department Introduction CRUD -->

                            <!-- EEE: Curriculum Heading & Credit Text -->
                            <div class="cur-card" id="sec2">
                                <div class="cur-card-body">
                                    <div class="cur-card-head">
                                        <div class="cur-sec-head">
                                            <span class="num">2</span>
                                            <div>
                                                <h5>Curriculum Heading &amp; Credit Text</h5>
                                                <small>B.Sc. (UG) and M.Sc. (PG) heading and credit line shown above the curriculum on the website</small>
                                            </div>
                                        </div>
                                        <?php if ($ptext): ?>
                                            <button class="cur-btn primary" type="button" data-bs-toggle="modal" data-bs-target="#programTextModal"><i class="fa-solid fa-pen-to-square"></i> Edit</button>
                                        <?php endif; ?>
                                    </div>

                                    <div class="table-responsive">
                                        <table class="cur-table">
                                            <thead>
                                                <tr>
                                                    <th style="width: 120px;">Program</th>
                                                    <th>Heading</th>
                                                    <th>Credit Text</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (!$ptext): ?>
                                                    <tr>
                                                        <td colspan="3"><div class="cur-empty"><i class="fa-regular fa-file-lines"></i>Add the Introduction for this language first, then edit the heading and credit text here.</div></td>
                                                    </tr>
                                                <?php else: ?>
                                                    <tr>
                                                        <td><span class="cur-chip pr">B.Sc. (UG)</span></td>
                                                        <td><?= eee_h($ptext['ug_heading']) ?></td>
                                                        <td class="text-muted"><?= eee_h($ptext['ug_credit_text']) ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="cur-chip cr">M.Sc. (PG)</span></td>
                                                        <td><?= eee_h($ptext['pg_heading']) ?></td>
                                                        <td class="text-muted"><?= eee_h($ptext['pg_credit_text']) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Curriculum Heading Edit Modal -->
                            <div class="modal fade cur-modal" id="programTextModal" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-heading"></i> <span>Edit Curriculum Heading &amp; Credit Text</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <form id="programTextForm">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <div class="row g-3">
                                                    <div class="col-12">
                                                        <label class="form-label">B.Sc. (UG) Heading</label>
                                                        <input class="form-control" name="ug_heading" value="<?= eee_h($ptext['ug_heading'] ?? '') ?>" />
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label">B.Sc. (UG) Credit Text</label>
                                                        <input class="form-control" name="ug_credit_text" value="<?= eee_h($ptext['ug_credit_text'] ?? '') ?>" />
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label">M.Sc. (PG) Heading</label>
                                                        <input class="form-control" name="pg_heading" value="<?= eee_h($ptext['pg_heading'] ?? '') ?>" />
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label">M.Sc. (PG) Credit Text</label>
                                                        <input class="form-control" name="pg_credit_text" value="<?= eee_h($ptext['pg_credit_text'] ?? '') ?>" />
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <!-- /Curriculum Heading & Credit Text -->

                            <!-- ========================EEE: About The Program CRUD (HTML Only) ========================= -->

                            <div class="cur-card" id="sec3">
                                <div class="cur-card-body">
                                    <div class="cur-card-head">
                                        <div class="cur-sec-head">
                                            <span class="num">3</span>
                                            <div>
                                                <h5>About The Program (EEE)</h5>
                                                <small>Program image, title and description.</small>
                                            </div>
                                        </div>

                                        <button class="cur-btn primary" type="button"
                                            data-bs-toggle="modal"
                                            data-bs-target="#aboutProgramAddModalEEE"><i class="fa-solid fa-plus"></i> Add About</button>
                                    </div>

                                    <div class="table-responsive about-table-scroll">
                                        <table class="cur-table">
                                            <thead>
                                                <tr>
                                                    <th style="width: 60px;">#</th>
                                                    <th style="width: 140px;">Image</th>
                                                    <th style="width: 260px;">Title</th>
                                                    <th>Description (Preview)</th>
                                                    <th style="width: 110px;">Status</th>
                                                    <th style="width: 140px;">Updated</th>
                                                    <th style="width:120px;text-align:right">Action</th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                <?php if (!$about_rows): ?>
                                                    <tr>
                                                        <td colspan="7"><div class="cur-empty"><i class="fa-regular fa-file-lines"></i>No about program content found for this language.</div></td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($about_rows as $index => $item): ?>
                                                        <tr data-id="<?= (int)$item['id'] ?>">
                                                            <td><?= $index + 1 ?></td>
                                                            <td>
                                                                <?php
                                                                    $img_path = $item['image'] ?? '';

                                                                    if (!empty($img_path)) {
                                                                        if (strpos($img_path, 'assets/') === 0 || strpos($img_path, 'uploads/') === 0) {
                                                                            $img_path = '../' . $img_path;
                                                                        }
                                                                ?>
                                                                    <img class="cur-thumb" src="<?= eee_h($img_path) ?>" alt="program">
                                                                <?php } ?>
                                                            </td>
                                                            <td class="cur-title"><?= eee_h($item['title']) ?></td>
                                                            <td class="text-muted" style="max-width:520px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= eee_h(mb_strimwidth(trim($item['p1'] . ' ' . $item['p2'] . ' ' . $item['p3']), 0, 180, '...')) ?>
                                                            </td>
                                                            <td>
                                                                <?= $item['status'] === 'active' ? '<span class="badge cur-pill on">Active</span>' : '<span class="badge cur-pill off">Inactive</span>' ?>
                                                            </td>
                                                            <td><?= eee_h($item['updated_at']) ?></td>
                                                            <td class="cur-act">
                                                                <div class="cur-row-actions">
                                                                    <button class="cur-icon-btn about-edit-btn" type="button" title="Edit"
                                                                        data-id="<?= (int)$item['id'] ?>"
                                                                        data-status="<?= eee_h($item['status']) ?>"
                                                                        data-title="<?= eee_h($item['title']) ?>"
                                                                        data-p1="<?= eee_h($item['p1']) ?>"
                                                                        data-p2="<?= eee_h($item['p2']) ?>"
                                                                        data-p3="<?= eee_h($item['p3']) ?>">
                                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                                    </button>
                                                                    <button class="cur-icon-btn del about-delete-btn" type="button" title="Delete" data-id="<?= (int)$item['id'] ?>">
                                                                        <i class="fa-solid fa-trash-can"></i>
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- =========================
                                 EEE: Add Modal
                                 ========================= -->
                            <div class="modal fade cur-modal" id="aboutProgramAddModalEEE" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-plus"></i> <span>Add About The Program (EEE)</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="aboutProgramAddFormEEE">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <input type="hidden" name="department_id" value="eee">

                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status" required>
                                                            <option value="active" selected>Active</option>
                                                            <option value="inactive">Inactive</option>
                                                        </select>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <label class="form-label">Program Image</label>
                                                        <input class="form-control" type="file" name="image_file" accept="image/*">
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Title</label>
                                                        <input class="form-control" name="title" value="About The Program" placeholder="e.g. About The Program" required>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 1</label>
                                                        <textarea class="form-control" name="p1" rows="3" placeholder="Write paragraph 1..." required></textarea>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 2</label>
                                                        <textarea class="form-control" name="p2" rows="3" placeholder="Write paragraph 2..."></textarea>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 3</label>
                                                        <textarea class="form-control" name="p3" rows="3" placeholder="Write paragraph 3..."></textarea>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- =========================
                                 EEE: Edit Modal
                                 ========================= -->
                            <div class="modal fade cur-modal" id="aboutProgramEditModalEEE" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-pen-to-square"></i> <span>Edit About The Program (EEE)</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="aboutProgramEditFormEEE">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <input type="hidden" name="about_id" value="1">
                                                <input type="hidden" name="department_id" value="eee">

                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status" required>
                                                            <option value="active" selected>Active</option>
                                                            <option value="inactive">Inactive</option>
                                                        </select>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <label class="form-label">Replace Image</label>
                                                        <input class="form-control" type="file" name="image_file" accept="image/*">
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Title</label>
                                                        <input class="form-control" name="title" value="About The Program" required>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 1</label>
                                                        <textarea class="form-control" name="p1" rows="3" required>The Department of Electrical and Electronic & Engineering (EEE), under the Faculty of Science & Engineering, was established with two core objectives. The first is to develop students’ analytical thinking, problem-solving ability, and technical competence in the field of computing and engineering. The second is to prepare graduates for successful professional careers and advanced technical roles in the rapidly evolving global technology sector.</textarea>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 2</label>
                                                        <textarea class="form-control" name="p2" rows="3" placeholder="Optional">The department recognizes that innovation, ethical responsibility, and creativity are essential elements of sustainable technological development and national progress. In today’s digital era, computer science and engineering play a vital role in driving economic growth, improving quality of life, and addressing real-world challenges through intelligent and efficient technological solutions.</textarea>
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Paragraph 3</label>
                                                        <textarea class="form-control" name="p3" rows="3" placeholder="Optional">As a pioneering private university in the country, Nexora is committed to providing quality education that blends strong theoretical foundations with practical skills. The Department of Electrical and Electronic & Engineering firmly believes that a balanced combination of technical excellence, ethical values, and continuous learning produces competent engineers, effective leaders, and responsible contributors to nation-building.</textarea>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Update</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <!-- =========================
                                 EEE: Delete Modal
                                 ========================= -->
                            <div class="modal fade cur-modal" id="aboutProgramDeleteModalEEE" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-trash-can"></i> <span>Delete About The Program (EEE)</span></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <form id="aboutProgramDeleteFormEEE">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <div class="modal-body">
                                                <input type="hidden" name="about_id" value="1">
                                                <input type="hidden" name="department_id" value="eee">
                                                <div class="cur-del-ic"><i class="fa-solid fa-trash-can"></i></div>
                                                <p class="cur-del-text">Are you sure you want to delete this content?</p>
                                            </div>

                                            <div class="modal-footer">
                                                <button class="cur-btn ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                                                <button class="cur-btn danger" type="submit"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div><!-- /.ad-page -->
                    </div>
                </div>
            </div>
        </div>
        <script src="js/bootstrap.bundle.min.js"></script>
        <script src="vendors/base/vendor.bundle.base.js"></script>
        <script src="vendors/chart.js/Chart.min.js"></script>
        <script src="js/jquery.cookie.js" type="text/javascript"></script>
        <script src="js/off-canvas.js"></script>
        <script src="js/hoverable-collapse.js"></script>
        <script src="js/template.js"></script>
        <script src="js/todolist.js"></script>
        <script src="js/dashboard.js"></script>

        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const lang = <?= json_encode($cms_lang) ?>;

                function setValue(form, name, value) {
                    const el = form.querySelector('[name="' + name + '"]');
                    if (el) el.value = value ?? "";
                }

                const introEditModal = new bootstrap.Modal(document.getElementById("introModalEdit"));
                const introDeleteModal = new bootstrap.Modal(document.getElementById("introModalDelete"));
                const aboutEditModal = new bootstrap.Modal(document.getElementById("aboutProgramEditModalEEE"));
                const aboutDeleteModal = new bootstrap.Modal(document.getElementById("aboutProgramDeleteModalEEE"));

                document.querySelectorAll(".intro-edit-btn").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const form = document.getElementById("introEditForm");
                        setValue(form, "intro_id", btn.dataset.id);
                        setValue(form, "status", btn.dataset.status);
                        setValue(form, "intro_title", btn.dataset.title);
                        setValue(form, "intro_description", btn.dataset.description);
                        setValue(form, "language_code", lang);
                        introEditModal.show();
                    });
                });

                document.querySelectorAll(".intro-delete-btn").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const form = document.getElementById("introDeleteForm");
                        setValue(form, "intro_id", btn.dataset.id);
                        setValue(form, "language_code", lang);
                        introDeleteModal.show();
                    });
                });

                document.querySelectorAll(".about-edit-btn").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const form = document.getElementById("aboutProgramEditFormEEE");
                        setValue(form, "about_id", btn.dataset.id);
                        setValue(form, "status", btn.dataset.status);
                        setValue(form, "title", btn.dataset.title);
                        setValue(form, "p1", btn.dataset.p1);
                        setValue(form, "p2", btn.dataset.p2);
                        setValue(form, "p3", btn.dataset.p3);
                        setValue(form, "language_code", lang);
                        const file = form.querySelector('[name="image_file"]');
                        if (file) file.value = "";
                        aboutEditModal.show();
                    });
                });

                document.querySelectorAll(".about-delete-btn").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const form = document.getElementById("aboutProgramDeleteFormEEE");
                        setValue(form, "about_id", btn.dataset.id);
                        setValue(form, "language_code", lang);
                        aboutDeleteModal.show();
                    });
                });

                const introAddForm = document.getElementById("introAddForm");
                if (introAddForm) introAddForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="intro_save">');
                const introEditForm = document.getElementById("introEditForm");
                if (introEditForm) introEditForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="intro_save">');
                const introDeleteForm = document.getElementById("introDeleteForm");
                if (introDeleteForm) introDeleteForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="intro_delete">');
                const programTextForm = document.getElementById("programTextForm");
                if (programTextForm) programTextForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="program_text_save">');
                const aboutAddForm = document.getElementById("aboutProgramAddFormEEE");
                if (aboutAddForm) {
                    aboutAddForm.enctype = "multipart/form-data";
                    aboutAddForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="about_save">');
                }
                const aboutEditForm = document.getElementById("aboutProgramEditFormEEE");
                if (aboutEditForm) {
                    aboutEditForm.enctype = "multipart/form-data";
                    aboutEditForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="about_save">');
                }
                const aboutDeleteForm = document.getElementById("aboutProgramDeleteFormEEE");
                if (aboutDeleteForm) aboutDeleteForm.insertAdjacentHTML("afterbegin", '<input type="hidden" name="action" value="about_delete">');

                // Turn existing demo buttons into real form submissions.
                document.querySelectorAll("#introAddForm .btn-primary, #introEditForm .btn-primary, #introDeleteForm .btn-danger, #aboutProgramAddFormEEE .btn-primary, #aboutProgramEditFormEEE .btn-primary, #aboutProgramDeleteFormEEE .btn-danger").forEach(btn => {
                    btn.type = "submit";
                });

                [introAddForm, introEditForm, introDeleteForm, programTextForm, aboutAddForm, aboutEditForm, aboutDeleteForm].forEach(form => {
                    if (!form) return;
                    form.method = "POST";
                    form.addEventListener("submit", () => {
                        const langInput = form.querySelector('[name="language_code"]');
                        if (langInput) langInput.value = lang;
                    });
                });

                // Status filtering remains client-side and does not alter the existing layout.
                function statusFilter(filterId, tableSelector) {
                    const filter = document.getElementById(filterId);
                    if (!filter) return;
                    filter.addEventListener("change", function () {
                        const value = this.value;
                        document.querySelectorAll(tableSelector + " tbody tr").forEach(row => {
                            if (!row.dataset.id) return;
                            const badge = row.querySelector(".badge");
                            const active = badge && badge.textContent.trim().toLowerCase() === "active" ? "active" : "inactive";
                            row.style.display = (!value || value === active) ? "" : "none";
                        });
                    });
                }
                statusFilter("introStatusFilter", ".card");
                statusFilter("aboutStatusFilterEEE", ".card");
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

        <script>
            function changeLanguage(lang) {

                window.location.href =
                    "eee-intro-about.php?lang=" + lang;

            }
        </script>
        <script>
            (function () {
                var l = document.querySelectorAll('#adNav a'),
                    s = [].map.call(l, function (a) {
                        return document.querySelector(a.getAttribute('href'))
                    });

                function f() {
                    var y = window.scrollY + 170,
                        c = 0;
                    s.forEach(function (e, i) {
                        if (e && e.offsetTop <= y) c = i
                    });
                    l.forEach(function (a, i) {
                        a.classList.toggle('active', i === c)
                    })
                }
                window.addEventListener('scroll', f, {
                    passive: true
                });
                f();
            })();
        </script>
    </body>
</html>