<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

mysqli_set_charset($conn, 'utf8mb4');

function hf_admin_e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$hf_msg = '';
$hf_err = '';

// Upload location: nexora/uploads/home-footer/
$uploadDir = __DIR__ . '/../uploads/home-footer/';
$uploadWeb = 'uploads/home-footer/';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

function hf_upload($field, $old, $dir, $web, &$err) {

    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return $old;
    }

    $f = $_FILES[$field];

    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
        $err = 'Image upload failed or exceeds 5 MB.';
        return $old;
    }

    $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '';

    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg'
    ];

    if (!isset($map[$mime])) {
        $err = 'Only JPG, PNG, WEBP or SVG images are allowed.';
        return $old;
    }

    $name = 'footer_' . bin2hex(random_bytes(8)) . '.' . $map[$mime];

    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $err = 'Could not save uploaded image.';
        return $old;
    }

    return $web . $name;
}

$langs = [
    'en' => 'English',
    'bn' => 'বাংলা',
    'fr' => 'French',
    'es' => 'Spanish',
    'ru' => 'Russian'
];

$settingsQ = mysqli_query($conn, "SELECT * FROM home_footer_settings WHERE id=1 LIMIT 1");
$settings = $settingsQ ? mysqli_fetch_assoc($settingsQ) : null;

if (!$settings) {

    mysqli_query($conn, "INSERT IGNORE INTO home_footer_settings(id) VALUES(1)");

    $settingsQ = mysqli_query($conn, "SELECT * FROM home_footer_settings WHERE id=1");
    $settings = $settingsQ ? mysqli_fetch_assoc($settingsQ) : [];

}

/* ==============================
   UPDATE FOOTER SETTINGS
============================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {

    $logo = hf_upload(
        'logo_image',
        $settings['logo_path'] ?? 'assets/images/logo/logo__white.svg',
        $uploadDir,
        $uploadWeb,
        $hf_err
    );

    if (!$hf_err) {

        $fields = [
            'description',
            'location',
            'copyright',
            'campus_heading',
            'quick_heading',
            'recent_heading'
        ];

        $sets = [];
        $vals = [];
        $types = '';

        foreach ($fields as $f) {

            foreach (array_keys($langs) as $l) {

                $k = $f . '_' . $l;

                $sets[] = "$k=?";
                $vals[] = trim($_POST[$k] ?? '');
                $types .= 's';

            }

        }

        $sets[] = 'phone_value=?';
        $vals[] = trim($_POST['phone_value'] ?? '');
        $types .= 's';

        $sets[] = 'logo_path=?';
        $vals[] = $logo;
        $types .= 's';

        $sets[] = 'status=?';
        $vals[] = isset($_POST['status']) ? 'Active' : 'Inactive';
        $types .= 's';

        $sql = 'UPDATE home_footer_settings SET ' . implode(',', $sets) . ' WHERE id=1';

        $st = mysqli_prepare($conn, $sql);

        if ($st) {

            $bindArgs = [$st, $types];

            foreach ($vals as $k => &$v) {
                $bindArgs[] = &$v;
            }

            call_user_func_array('mysqli_stmt_bind_param', $bindArgs);

            unset($v);

            if (mysqli_stmt_execute($st)) {
                $hf_msg = 'Footer settings updated.';
            } else {
                $hf_err = mysqli_stmt_error($st);
            }

            mysqli_stmt_close($st);

        }

    }

}

/* ==============================
   SAVE FOOTER LINK
============================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_link'])) {

    $id = (int)($_POST['link_id'] ?? 0);

    $group = ($_POST['link_group'] ?? 'campus') === 'quick' ? 'quick' : 'campus';

    $url = trim($_POST['url'] ?? '');
    $order = (int)($_POST['sort_order'] ?? 1);

    $status = isset($_POST['status']) ? 'Active' : 'Inactive';

    $vals = [];

    foreach (array_keys($langs) as $l) {
        $vals[] = trim($_POST['label_' . $l] ?? '');
    }

    if ($vals[0] === '' || $url === '') {

        $hf_err = 'English link label and URL are required.';

    } else if ($id) {

        $sql = "UPDATE home_footer_links SET
                    link_group=?,
                    label_en=?,
                    label_bn=?,
                    label_fr=?,
                    label_es=?,
                    label_ru=?,
                    url=?,
                    sort_order=?,
                    status=?
                WHERE id=?";

        $st = mysqli_prepare($conn, $sql);

        mysqli_stmt_bind_param(
            $st,
            'sssssssisi',
            $group,
            $vals[0],
            $vals[1],
            $vals[2],
            $vals[3],
            $vals[4],
            $url,
            $order,
            $status,
            $id
        );

        if (mysqli_stmt_execute($st)) {
            $hf_msg = 'Footer link updated.';
        } else {
            $hf_err = mysqli_stmt_error($st);
        }

        mysqli_stmt_close($st);

    } else {

        $sql = "INSERT INTO home_footer_links(
                    link_group,
                    label_en,
                    label_bn,
                    label_fr,
                    label_es,
                    label_ru,
                    url,
                    sort_order,
                    status
                ) VALUES(?,?,?,?,?,?,?,?,?)";

        $st = mysqli_prepare($conn, $sql);

        mysqli_stmt_bind_param(
            $st,
            'sssssssis',
            $group,
            $vals[0],
            $vals[1],
            $vals[2],
            $vals[3],
            $vals[4],
            $url,
            $order,
            $status
        );

        if (mysqli_stmt_execute($st)) {
            $hf_msg = 'Footer link added.';
        } else {
            $hf_err = mysqli_stmt_error($st);
        }

        mysqli_stmt_close($st);

    }

}

/* ==============================
   DELETE FOOTER LINK
============================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_link'])) {

    $id = (int)$_POST['link_id'];

    mysqli_query($conn, "DELETE FROM home_footer_links WHERE id=$id");

    $hf_msg = 'Link deleted.';

}

/* ==============================
   TOGGLE FOOTER LINK STATUS
============================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_link'])) {

    $id = (int)$_POST['link_id'];

    $s = $_POST['new_status'] === 'Active' ? 'Active' : 'Inactive';

    $st = mysqli_prepare(
        $conn,
        "UPDATE home_footer_links SET status=? WHERE id=?"
    );

    mysqli_stmt_bind_param($st, 'si', $s, $id);

    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);

    $hf_msg = 'Link status updated.';

}

/* ==============================
   FETCH FOOTER SETTINGS
============================== */

$settingsQ = mysqli_query(
    $conn,
    "SELECT * FROM home_footer_settings WHERE id=1"
);

$settings = $settingsQ ? mysqli_fetch_assoc($settingsQ) : [];

/* ==============================
   FETCH FOOTER LINKS
============================== */

$links = [];

$q = mysqli_query(
    $conn,
    "SELECT * FROM home_footer_links ORDER BY link_group,sort_order,id"
);

if ($q) {

    while ($r = mysqli_fetch_assoc($q)) {
        $links[] = $r;
    }

}

/* ==============================
   RECENT POSTS (read only)
   The footer shows the 2 newest active posts of the Blog page
   (blog_page_posts), same order as blog.php. A title that repeats
   is shown only once. Posts are managed in web-blog.php, so nothing
   is saved from here. The old home_footer_recent_posts table is left
   as it is.
============================== */

$posts = [];
$postsError = '';

try {

    $q = mysqli_query(
        $conn,
        "SELECT id, title_en, image, published_at
         FROM blog_page_posts
         WHERE status='Active'
         ORDER BY published_at DESC, id ASC
         LIMIT 50"
    );

    $seenTitles = [];

    while ($q && ($r = mysqli_fetch_assoc($q))) {

        $titleKey = trim((string)$r['title_en']);
        $titleKey = function_exists('mb_strtolower') ? mb_strtolower($titleKey, 'UTF-8') : strtolower($titleKey);

        if ($titleKey === '' || isset($seenTitles[$titleKey])) {
            continue;
        }

        $seenTitles[$titleKey] = true;
        $posts[] = $r;

        if (count($posts) >= 2) {
            break;
        }

    }

} catch (Throwable $e) {

    $postsError = 'The Blog page table (blog_page_posts) was not found. Import blog_page.sql first.';

}

/* ==============================
   FETCH EDIT FOOTER LINK
============================== */

$editLink = null;

if (isset($_GET['edit_link'])) {

    $id = (int)$_GET['edit_link'];

    $q = mysqli_query(
        $conn,
        "SELECT * FROM home_footer_links WHERE id=$id"
    );

    $editLink = $q ? mysqli_fetch_assoc($q) : null;

}
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Homepage Footer &middot; Admin Panel</title>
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
                --bd-shadow: 0 1px 2px rgba(15,23,42,.04),0 8px 24px -12px rgba(15,23,42,.10);
            }

            .main-panel .content-wrapper.bd-wrapper {
                background: var(--bd-bg);
                font-family: 'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
                color: var(--bd-text);
                padding: 28px 32px 0;
            }

            .bd-page {
                max-width: 1280px;
                margin: 0 auto
            }

            .bd-page * {
                box-sizing: border-box
            }

            /* Header */
            .bd-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-end;
                gap: 20px;
                flex-wrap: wrap;
                margin-bottom: 24px
            }

            .bd-crumbs {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 12.5px;
                color: var(--bd-muted);
                margin-bottom: 10px;
                flex-wrap: wrap
            }

            .bd-crumbs a {
                color: var(--bd-muted);
                text-decoration: none
            }

            .bd-crumbs a:hover {
                color: var(--bd-primary)
            }

            .bd-crumbs .fa-chevron-right {
                font-size: 9px;
                opacity: .6
            }

            .bd-crumbs strong {
                color: var(--bd-text);
                font-weight: 600
            }

            .bd-h1 {
                font-size: 28px;
                font-weight: 700;
                letter-spacing: -.02em;
                margin: 0 0 4px;
                color: var(--bd-text)
            }

            .bd-sub {
                margin: 0;
                color: var(--bd-muted);
                font-size: 14px
            }

            .bd-status {
                display: flex;
                align-items: center;
                gap: 12px;
                background: var(--bd-surface);
                border: 1px solid var(--bd-border);
                padding: 8px 8px 8px 14px;
                border-radius: 999px;
                box-shadow: var(--bd-shadow)
            }

            .bd-pill {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                font-size: 13px;
                font-weight: 600
            }

            .bd-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: currentColor;
                position: relative
            }

            .bd-pill.is-active {
                color: var(--bd-success)
            }

            .bd-pill.is-active .bd-dot::after {
                content: "";
                position: absolute;
                inset: -4px;
                border-radius: 50%;
                background: currentColor;
                opacity: .25;
                animation: bdPulse 1.8s infinite
            }

            .bd-pill.is-inactive {
                color: var(--bd-danger)
            }

            @keyframes bdPulse {
                0% {
                    transform: scale(.6);
                    opacity: .4
                }

                100% {
                    transform: scale(1.6);
                    opacity: 0
                }
            }

            .bd-switch-form {
                margin: 0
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
                transition: background .2s
            }

            .bd-switch:hover {
                background: #e7eaf4
            }

            .bd-switch-track {
                width: 34px;
                height: 20px;
                border-radius: 999px;
                background: #cbd2e1;
                position: relative;
                transition: background .2s
            }

            .bd-switch-thumb {
                position: absolute;
                top: 2px;
                left: 2px;
                width: 16px;
                height: 16px;
                border-radius: 50%;
                background: #fff;
                box-shadow: 0 1px 3px rgba(0,0,0,.25);
                transition: transform .2s
            }

            .bd-switch.on .bd-switch-track {
                background: var(--bd-success)
            }

            .bd-switch.on .bd-switch-thumb {
                transform: translateX(14px)
            }

            /* Layout */
            .bd-layout {
                display: grid;
                grid-template-columns: minmax(0,1fr) 380px;
                gap: 24px;
                align-items: start
            }

            .bd-aside {
                display: flex;
                flex-direction: column;
                gap: 24px
            }

            @media(max-width:1199px) {
                .bd-layout {
                    grid-template-columns: 1fr
                }
            }

            /* Cards */
            .bd-card {
                background: var(--bd-surface);
                border: 1px solid var(--bd-border);
                border-radius: var(--bd-radius);
                padding: 24px;
                box-shadow: var(--bd-shadow)
            }

            .bd-card-head {
                display: flex;
                align-items: center;
                gap: 14px;
                margin-bottom: 20px
            }

            .bd-card-head h2 {
                font-size: 16px;
                font-weight: 700;
                margin: 0;
                color: var(--bd-text);
                letter-spacing: -.01em
            }

            .bd-card-head p {
                margin: 2px 0 0;
                font-size: 12.5px;
                color: var(--bd-muted)
            }

            .bd-icon {
                width: 42px;
                height: 42px;
                border-radius: 12px;
                display: grid;
                place-items: center;
                font-size: 17px;
                flex: none
            }

            .bd-icon-blue {
                background: #e0ecff;
                color: #2563eb
            }

            .bd-icon-violet {
                background: #efe9ff;
                color: #7c3aed
            }

            .bd-icon-green {
                background: #dcf7e6;
                color: #16a34a
            }

            .bd-icon-pink {
                background: #ffe4ee;
                color: #e11d48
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
                scrollbar-width: none
            }

            .bd-tabs::-webkit-scrollbar {
                display: none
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
                transition: all .15s
            }

            .bd-tab:hover {
                color: var(--bd-text)
            }

            .bd-tab-code {
                font-size: 10px;
                font-weight: 700;
                letter-spacing: .05em;
                padding: 2px 6px;
                border-radius: 6px;
                background: rgba(15,23,42,.07)
            }

            .bd-tab.active {
                background: #fff;
                color: var(--bd-primary);
                box-shadow: 0 1px 3px rgba(15,23,42,.12)
            }

            .bd-tab.active .bd-tab-code {
                background: var(--bd-primary-soft);
                color: var(--bd-primary)
            }

            .bdr-panel {
                display: none;
                animation: bdFade .25s ease
            }

            .bdr-panel.active {
                display: block
            }

            @keyframes bdFade {
                from {
                    opacity: 0;
                    transform: translateY(4px)
                }

                to {
                    opacity: 1;
                    transform: none
                }
            }

            /* Field groups */
            .bd-group + .bd-group {
                margin-top: 26px;
                padding-top: 24px;
                border-top: 1px dashed var(--bd-border)
            }

            .bd-group-title {
                font-size: 11.5px;
                text-transform: uppercase;
                letter-spacing: .08em;
                color: var(--bd-muted);
                font-weight: 700;
                margin: 0 0 14px
            }

            .bd-grid {
                display: grid;
                grid-template-columns: repeat(2,minmax(0,1fr));
                gap: 16px 18px
            }

            .bd-stack {
                display: flex;
                flex-direction: column;
                gap: 16px
            }

            @media(max-width:767px) {
                .bd-grid {
                    grid-template-columns: 1fr
                }

                .main-panel .content-wrapper.bd-wrapper {
                    padding: 20px 14px 0
                }

                .bd-card {
                    padding: 18px
                }
            }

            /* Inputs */
            .bd-field label {
                display: block;
                font-size: 12.5px;
                font-weight: 600;
                color: #334155;
                margin-bottom: 6px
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
                transition: border-color .15s,box-shadow .15s;
                outline: 0
            }

            .bd-field input[type=text]:hover {
                border-color: #b9c1d4
            }

            .bd-field input[type=text]:focus {
                border-color: var(--bd-primary);
                box-shadow: 0 0 0 4px rgba(79,70,229,.14)
            }

            .bd-input-icon {
                position: relative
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
                transition: color .15s
            }

            .bd-input-icon input {
                padding-left: 40px !important
            }

            .bd-input-icon:focus-within > i {
                color: var(--bd-primary)
            }

            .bd-social-facebook:focus-within > i {
                color: #1877f2
            }

            .bd-social-instagram:focus-within > i {
                color: #e4405f
            }

            .bd-social-linkedin:focus-within > i {
                color: #0a66c2
            }

            .bd-social-pinterest:focus-within > i {
                color: #e60023
            }

            .bd-social-youtube:focus-within > i {
                color: #ff0000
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
                text-align: center
            }

            .bd-drop:hover,
            .bd-drop.drag {
                border-color: var(--bd-primary);
                background: var(--bd-primary-soft)
            }

            .bd-drop-empty {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 4px;
                color: var(--bd-muted);
                padding: 24px
            }

            .bd-drop-empty i {
                font-size: 30px;
                color: var(--bd-primary);
                margin-bottom: 8px
            }

            .bd-drop-empty strong {
                color: var(--bd-text);
                font-size: 14px
            }

            .bd-drop-empty small {
                font-size: 12px
            }

            .bd-drop.has-image {
                border-style: solid;
                border-color: var(--bd-border);
                background: #0f172a;
                min-height: 0
            }

            .bd-preview {
                display: block;
                width: 100%;
                max-height: 260px;
                object-fit: cover
            }

            .bd-drop-change {
                position: absolute;
                right: 10px;
                bottom: 10px;
                background: rgba(15,23,42,.78);
                color: #fff;
                font-size: 12px;
                font-weight: 600;
                padding: 7px 12px;
                border-radius: 8px;
                backdrop-filter: blur(4px);
                opacity: 0;
                transform: translateY(4px);
                transition: all .2s
            }

            .bd-drop.has-image:hover .bd-drop-change {
                opacity: 1;
                transform: none
            }

            .bd-filename {
                margin: 10px 2px 0;
                font-size: 12px;
                color: var(--bd-muted);
                word-break: break-all
            }

            .bd-filename i {
                color: var(--bd-success);
                margin-right: 6px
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
                font-family: inherit
            }

            .bd-btn-block {
                width: 100%;
                margin-top: 14px
            }

            .bd-btn-primary {
                background: var(--bd-primary);
                color: #fff;
                box-shadow: 0 6px 16px -6px rgba(79,70,229,.6)
            }

            .bd-btn-primary:hover {
                background: var(--bd-primary-600);
                color: #fff;
                transform: translateY(-1px)
            }

            .bd-btn-ghost {
                background: #fff;
                color: #334155;
                border-color: var(--bd-border-strong)
            }

            .bd-btn-ghost:hover {
                background: #f1f3f9;
                color: #0f172a
            }

            .bd-btn-danger-soft {
                background: #fff1f2;
                color: var(--bd-danger);
                border-color: #fecdd3
            }

            .bd-btn-danger-soft:hover {
                background: var(--bd-danger);
                color: #fff;
                border-color: var(--bd-danger)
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
                background: rgba(255,255,255,.85);
                backdrop-filter: saturate(180%) blur(12px);
                border-top: 1px solid var(--bd-border)
            }

            .bd-actions {
                display: flex;
                gap: 10px;
                margin-left: auto
            }

            .bd-dirty {
                font-size: 13px;
                font-weight: 600;
                color: #b45309;
                display: inline-flex;
                align-items: center;
                gap: 8px
            }

            .bd-dirty i {
                font-size: 8px;
                color: #f59e0b
            }

            @media(max-width:767px) {
                .bd-actionbar {
                    margin: 24px -14px 0;
                    padding: 12px 14px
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
                max-width: calc(100vw - 32px)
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
                box-shadow: 0 12px 32px -8px rgba(15,23,42,.25);
                font-size: 14px;
                font-weight: 500;
                animation: bdSlide .35s cubic-bezier(.2,.8,.2,1)
            }

            .bd-toast > i:first-child {
                font-size: 18px
            }

            .bd-toast-success {
                border-left: 4px solid var(--bd-success)
            }

            .bd-toast-success > i:first-child {
                color: var(--bd-success)
            }

            .bd-toast-error {
                border-left: 4px solid var(--bd-danger)
            }

            .bd-toast-error > i:first-child {
                color: var(--bd-danger)
            }

            .bd-toast span {
                flex: 1
            }

            .bd-toast-close {
                border: 0;
                background: transparent;
                font-size: 20px;
                line-height: 1;
                color: var(--bd-muted);
                cursor: pointer;
                padding: 0 2px
            }

            .bd-toast.leaving {
                opacity: 0;
                transform: translateX(20px);
                transition: all .3s
            }

            @keyframes bdSlide {
                from {
                    opacity: 0;
                    transform: translateX(30px)
                }

                to {
                    opacity: 1;
                    transform: none
                }
            }

            /* ---- additions for footer / department pages ---- */
            .bd-col {
                display: flex;
                flex-direction: column;
                gap: 24px;
                min-width: 0
            }

            .bd-span-2 {
                grid-column: 1/-1
            }

            .bd-icon-amber {
                background: #fef3c7;
                color: #d97706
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
                transition: border-color .15s,box-shadow .15s;
                outline: 0;
                font-family: inherit
            }

            .bd-field input[type=email],
            .bd-field input[type=url] {
                height: 42px
            }

            .bd-field textarea {
                padding: 10px 14px;
                line-height: 1.5;
                resize: vertical;
                min-height: 64px
            }

            .bd-field input[type=email]:hover,
            .bd-field input[type=url]:hover,
            .bd-field textarea:hover {
                border-color: #b9c1d4
            }

            .bd-field input[type=email]:focus,
            .bd-field input[type=url]:focus,
            .bd-field textarea:focus {
                border-color: var(--bd-primary);
                box-shadow: 0 0 0 4px rgba(79,70,229,.14)
            }

            .bd-help {
                display: block;
                margin-top: 6px;
                font-size: 12px;
                color: var(--bd-muted);
                line-height: 1.45
            }

            .bd-group-title i {
                margin-right: 6px;
                color: var(--bd-primary)
            }

            .bd-drop-dark.has-image {
                background: #0f172a
            }

            .bd-drop-dark {
                min-height: 150px
            }

            .bd-preview-logo {
                max-height: 130px;
                width: auto;
                max-width: 80%;
                object-fit: contain;
                padding: 22px 0
            }

            .of-active {
                color: var(--bd-success)
            }

            .of-inactive {
                color: var(--bd-danger)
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
                background: #fafbff
            }

            .bd-toggle input {
                position: absolute;
                opacity: 0;
                width: 0;
                height: 0
            }

            .bd-toggle-track {
                width: 44px;
                height: 26px;
                border-radius: 999px;
                background: #cbd2e1;
                position: relative;
                flex: none;
                transition: background .2s
            }

            .bd-toggle-thumb {
                position: absolute;
                top: 3px;
                left: 3px;
                width: 20px;
                height: 20px;
                border-radius: 50%;
                background: #fff;
                box-shadow: 0 1px 3px rgba(0,0,0,.25);
                transition: transform .2s
            }

            .bd-toggle input:checked + .bd-toggle-track {
                background: var(--bd-success)
            }

            .bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
                transform: translateX(18px)
            }

            .bd-toggle input:focus-visible + .bd-toggle-track {
                outline: 3px solid rgba(22,163,74,.25);
                outline-offset: 2px
            }

            .bd-toggle-text {
                display: flex;
                flex-direction: column;
                line-height: 1.3
            }

            .bd-toggle-text strong {
                font-size: 14px
            }

            .bd-toggle-text small {
                font-size: 12px;
                color: var(--bd-muted)
            }

            .bd-event-fields {
                margin-top: 18px;
                transition: opacity .2s
            }

            .bd-event-fields.is-off {
                opacity: .45
            }

            /* Department chips */
            .bd-toolbar {
                display: flex;
                align-items: center;
                gap: 20px;
                flex-wrap: wrap;
                padding: 16px 20px;
                margin-bottom: 24px
            }

            .bd-toolbar-label {
                display: flex;
                align-items: center;
                gap: 12px
            }

            .bd-toolbar-label strong {
                display: block;
                font-size: 14px
            }

            .bd-toolbar-label small {
                display: block;
                font-size: 12px;
                color: var(--bd-muted)
            }

            .bd-toolbar .bd-icon {
                width: 38px;
                height: 38px;
                font-size: 15px
            }

            .bd-chips {
                display: flex;
                gap: 8px;
                flex-wrap: wrap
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
                transition: all .15s
            }

            .bd-chip:hover {
                border-color: var(--bd-primary);
                color: var(--bd-primary);
                text-decoration: none
            }

            .bd-chip.active {
                background: var(--bd-primary);
                border-color: var(--bd-primary);
                color: #fff;
                box-shadow: 0 6px 16px -6px rgba(79,70,229,.6)
            }

            .bd-chip.active:hover {
                color: #fff
            }

            /* page-specific additions */
            .bd-icon-red {
                background: #ffe4e6;
                color: #e11d48
            }

            .bd-hint {
                margin: 12px 2px 0;
                font-size: 12px;
                color: var(--bd-muted);
                line-height: 1.5
            }

            .bd-mt {
                margin-top: 18px
            }

            .bd-danger-card {
                border-color: #fecdd3
            }

            .bd-danger-card .bd-card-head {
                margin-bottom: 16px
            }

            .bd-btn-flush {
                margin-top: 0
            }

            /* ---- additions for home / notice footer pages ---- */
            .bd-section-gap {
                margin-top: 24px
            }

            .bd-muted {
                color: var(--bd-muted);
                font-weight: 500;
                font-size: 13px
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
                transition: border-color .15s,box-shadow .15s;
                outline: 0;
                font-family: inherit
            }

            .bd-field select {
                padding-right: 34px;
                appearance: none;
                -webkit-appearance: none;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
                background-repeat: no-repeat;
                background-position: right 14px center
            }

            .bd-field select:hover,
            .bd-field input[type=number]:hover {
                border-color: #b9c1d4
            }

            .bd-field select:focus,
            .bd-field input[type=number]:focus {
                border-color: var(--bd-primary);
                box-shadow: 0 0 0 4px rgba(79,70,229,.14)
            }

            /* Tables */
            .bd-table-wrap {
                overflow-x: auto;
                border: 1px solid var(--bd-border);
                border-radius: 12px
            }

            .bd-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13.5px;
                min-width: 560px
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
                white-space: nowrap
            }

            .bd-table td {
                padding: 12px 14px;
                border-top: 1px solid var(--bd-border);
                vertical-align: middle;
                color: var(--bd-text)
            }

            .bd-table tbody tr:hover td {
                background: #fafbff
            }

            .bd-table tr.is-editing td {
                background: var(--bd-primary-soft)
            }

            .bd-th-actions,
            .bd-td-actions {
                text-align: right;
                white-space: nowrap
            }

            .bd-td-actions {
                display: table-cell
            }

            .bd-td-actions > * {
                display: inline-block;
                vertical-align: middle;
                margin-left: 4px
            }

            .bd-inline {
                display: inline;
                margin: 0
            }

            .bd-empty {
                text-align: center;
                color: var(--bd-muted);
                padding: 30px 14px !important
            }

            .bd-empty a {
                color: var(--bd-primary);
                font-weight: 600
            }

            .bd-url {
                display: inline-block;
                max-width: 220px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                vertical-align: bottom;
                font-family: ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
                font-size: 12.5px;
                color: #475569
            }

            .bd-thumb {
                width: 64px;
                height: 46px;
                object-fit: cover;
                border-radius: 8px;
                border: 1px solid var(--bd-border);
                display: block
            }

            .bd-tag {
                display: inline-block;
                padding: 3px 10px;
                border-radius: 999px;
                font-size: 12px;
                font-weight: 600;
                white-space: nowrap
            }

            .bd-tag-blue {
                background: #e0ecff;
                color: #1d4ed8
            }

            .bd-tag-amber {
                background: #fef3c7;
                color: #b45309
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
                font-family: inherit
            }

            .bd-st:hover {
                filter: brightness(.95)
            }

            .bd-st.on {
                background: #dcfce7;
                color: #15803d
            }

            .bd-st.off {
                background: #f1f5f9;
                color: #64748b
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
                font-size: 13px
            }

            .bd-icon-btn:hover {
                background: var(--bd-primary-soft);
                border-color: var(--bd-primary);
                color: var(--bd-primary);
                text-decoration: none
            }

            .bd-icon-btn.danger:hover {
                background: #fff1f2;
                border-color: #fecdd3;
                color: var(--bd-danger)
            }

            /* Card head with button, small buttons, misc */
            .bd-card-head .bd-head-btn {
                margin-left: auto
            }

            .bd-btn-sm {
                height: 36px;
                padding: 0 14px;
                font-size: 13px
            }

            .bd-hint-top {
                margin: -4px 2px 16px
            }

            .bd-hint a {
                color: var(--bd-primary);
                font-weight: 600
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
                font-size: 13.5px
            }

            .bd-form-actions {
                display: flex;
                gap: 10px;
                justify-content: flex-end;
                margin-top: 20px;
                flex-wrap: wrap
            }

            .bd-tabs-sm {
                margin: 18px 0 16px;
                padding: 3px
            }

            .bd-tabs-sm .bd-tab {
                padding: 7px 12px;
                font-size: 12.5px;
                flex: 1
            }

            /* Logo preview background switch */
            .bd-seg {
                display: flex;
                align-items: center;
                gap: 6px;
                margin-bottom: 12px;
                font-size: 12px;
                color: var(--bd-muted)
            }

            .bd-seg button {
                border: 1px solid var(--bd-border-strong);
                background: #fff;
                color: #475569;
                border-radius: 8px;
                padding: 4px 12px;
                font-size: 12px;
                font-weight: 600;
                cursor: pointer
            }

            .bd-seg button.active {
                background: var(--bd-primary);
                border-color: var(--bd-primary);
                color: #fff
            }

            .bd-drop-logo.has-image {
                background: #f1f5f9;
                min-height: 150px
            }

            .bd-drop-logo.dark.has-image {
                background: #0f172a
            }

            .bd-drop-logo {
                min-height: 150px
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
                            $hfActive  = ($settings['status'] ?? 'Active') === 'Active';
                            $hfLogo    = $settings['logo_path'] ?? 'assets/images/logo/logo__white.svg';
                            $groupName = ['campus' => 'Our Campus', 'quick' => 'Quick Links'];
                            $isEdit    = !empty($editLink);
                            $editActive = $isEdit ? (($editLink['status'] ?? 'Active') === 'Active') : true;
                        ?>

                        <div class="bd-page">

                            <!-- Toasts -->
                            <div class="bd-toasts" aria-live="polite">
                                <?php if ($hf_msg): ?>
                                <div class="bd-toast bd-toast-success" role="status">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span><?= hf_admin_e($hf_msg) ?></span>
                                    <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                                </div>
                                <?php endif; ?>
                                <?php if ($hf_err): ?>
                                <div class="bd-toast bd-toast-error" role="alert">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    <span><?= hf_admin_e($hf_err) ?></span>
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
                                        <strong>Home Footer</strong>
                                    </nav>
                                    <h1 class="bd-h1">Homepage Footer</h1>
                                    <p class="bd-sub">Manage the footer shown on the homepage in English, বাংলা, French, Spanish and Russian.</p>
                                </div>

                                <div class="bd-status">
                                    <span class="bd-pill <?= $hfActive ? 'is-active' : 'is-inactive' ?>">
                                        <span class="bd-dot"></span>
                                        <?= $hfActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </header>

                            <!-- ================= Footer settings ================= -->
                            <form method="post" enctype="multipart/form-data" id="hfForm">

                                <div class="bd-layout">

                                    <!-- Left: translations -->
                                    <section class="bd-card bd-tabgroup">
                                        <div class="bd-card-head">
                                            <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-language"></i></span>
                                            <div>
                                                <h2>Footer Text</h2>
                                                <p>Description, address, copyright and section headings.</p>
                                            </div>
                                        </div>

                                        <div class="bd-tabs" role="tablist" aria-label="Languages">
                                            <?php foreach ($langs as $l => $name): ?>
                                            <button type="button" role="tab"
                                                class="bd-tab <?= $l === 'en' ? 'active' : '' ?>"
                                                data-lc="<?= $l ?>"
                                                aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                                                <span class="bd-tab-code"><?= strtoupper($l) ?></span>
                                                <?= $name ?>
                                            </button>
                                            <?php endforeach; ?>
                                        </div>

                                        <?php
                                            $hfGroups = [
                                                'General' => [
                                                    'description' => 'Footer Description',
                                                    'location'    => 'Location / Address',
                                                    'copyright'   => 'Copyright Text',
                                                ],
                                                'Section Headings' => [
                                                    'campus_heading' => 'Our Campus Heading',
                                                    'quick_heading'  => 'Quick Links Heading',
                                                    'recent_heading' => 'Recent Posts Heading',
                                                ],
                                            ];
                                        ?>

                                        <?php foreach ($langs as $l => $name): ?>
                                        <section class="bdr-panel <?= $l === 'en' ? 'active' : '' ?>" data-pane="<?= $l ?>" role="tabpanel">
                                            <?php foreach ($hfGroups as $gName => $gFields): ?>
                                            <div class="bd-group">
                                                <h3 class="bd-group-title"><?= $gName ?></h3>
                                                <div class="bd-grid">
                                                    <?php foreach ($gFields as $f => $label): ?>
                                                    <div class="bd-field <?= $f === 'description' ? 'bd-span-2' : '' ?>">
                                                        <label for="<?= $f . '_' . $l ?>"><?= $label ?></label>
                                                        <?php if ($f === 'description'): ?>
                                                        <textarea id="<?= $f . '_' . $l ?>" name="<?= $f . '_' . $l ?>" rows="3"><?= hf_admin_e($settings[$f . '_' . $l] ?? '') ?></textarea>
                                                        <?php else: ?>
                                                        <input type="text" id="<?= $f . '_' . $l ?>" name="<?= $f . '_' . $l ?>"
                                                            value="<?= hf_admin_e($settings[$f . '_' . $l] ?? '') ?>">
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </section>
                                        <?php endforeach; ?>
                                    </section>

                                    <!-- Right: aside -->
                                    <aside class="bd-aside">

                                        <section class="bd-card">
                                            <div class="bd-card-head">
                                                <span class="bd-icon bd-icon-green"><i class="fa-solid fa-eye"></i></span>
                                                <div>
                                                    <h2>Visibility</h2>
                                                    <p>Applied when you click Update Footer.</p>
                                                </div>
                                            </div>
                                            <label class="bd-toggle" for="hfStatus">
                                                <input type="checkbox" name="status" id="hfStatus" value="1" <?= $hfActive ? 'checked' : '' ?>>
                                                <span class="bd-toggle-track"><span class="bd-toggle-thumb"></span></span>
                                                <span class="bd-toggle-text">
                                                    <strong id="hfStatusText" class="<?= $hfActive ? 'of-active' : 'of-inactive' ?>"><?= $hfActive ? 'Active' : 'Inactive' ?></strong>
                                                    <small>Show this footer on the homepage</small>
                                                </span>
                                            </label>
                                        </section>

                                        <section class="bd-card">
                                            <div class="bd-card-head">
                                                <span class="bd-icon bd-icon-violet">
                                                    <i class="fa-solid fa-image"></i>
                                                </span>
                                                <div>
                                                    <h2>Footer Logo</h2>
                                                    <p>JPG, PNG, WEBP or SVG &middot; max 5 MB</p>
                                                </div>
                                            </div>

                                            <label class="bd-drop bd-drop-dark has-image" id="bdrDrop" for="hfLogoInput">
                                                <input type="file" name="logo_image" id="hfLogoInput"
                                                    accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden>
                                                <img id="hfLogoPreview" class="bd-preview bd-preview-logo" alt="Logo preview"
                                                    src="../<?= hf_admin_e($hfLogo) ?>">
                                                <span class="bd-drop-change" id="bdrDropChange">
                                                    <i class="fa-solid fa-arrow-up-from-bracket"></i> Change logo
                                                </span>
                                            </label>
                                            <p class="bd-filename" id="bdrFileName" hidden></p>
                                            <p class="bd-hint">Shown on a dark background, like the website footer.</p>
                                        </section>

                                        <section class="bd-card">
                                            <div class="bd-card-head">
                                                <span class="bd-icon bd-icon-green">
                                                    <i class="fa-solid fa-phone"></i>
                                                </span>
                                                <div>
                                                    <h2>Contact</h2>
                                                    <p>Phone number shown in the footer.</p>
                                                </div>
                                            </div>
                                            <div class="bd-field">
                                                <label for="phone_value">Phone Number</label>
                                                <div class="bd-input-icon">
                                                    <i class="fa-solid fa-phone"></i>
                                                    <input type="text" id="phone_value" name="phone_value"
                                                        value="<?= hf_admin_e($settings['phone_value'] ?? '') ?>" placeholder="+880...">
                                                </div>
                                            </div>
                                        </section>

                                    </aside>
                                </div>

                                <div class="bd-actionbar">
                                    <span class="bd-dirty" id="bdrDirty" hidden>
                                        <i class="fa-solid fa-circle"></i> Unsaved changes
                                    </span>
                                    <div class="bd-actions">
                                        <a href="index-footer.php" class="bd-btn bd-btn-ghost">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </a>
                                        <button type="submit" name="save_settings" class="bd-btn bd-btn-primary">
                                            <i class="fa-solid fa-floppy-disk"></i> Update Footer
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <!-- ================= Footer links ================= -->
                            <div class="bd-layout bd-section-gap">

                                <!-- Links table -->
                                <section class="bd-card">
                                    <div class="bd-card-head">
                                        <span class="bd-icon bd-icon-amber">
                                            <i class="fa-solid fa-link"></i>
                                        </span>
                                        <div>
                                            <h2>Footer Links</h2>
                                            <p><?= count($links) ?> link<?= count($links) === 1 ? '' : 's' ?> in the Our Campus and Quick Links groups.</p>
                                        </div>
                                    </div>

                                    <div class="bd-table-wrap">
                                        <table class="bd-table">
                                            <thead>
                                                <tr>
                                                    <th>Group</th>
                                                    <th>Label (English)</th>
                                                    <th>URL</th>
                                                    <th>Order</th>
                                                    <th>Status</th>
                                                    <th class="bd-th-actions">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($links as $r): ?>
                                                <tr class="<?= $isEdit && (int)$editLink['id'] === (int)$r['id'] ? 'is-editing' : '' ?>">
                                                    <td>
                                                        <span class="bd-tag <?= $r['link_group'] === 'quick' ? 'bd-tag-amber' : 'bd-tag-blue' ?>">
                                                            <?= hf_admin_e($groupName[$r['link_group']] ?? $r['link_group']) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <strong><?= hf_admin_e($r['label_en']) ?></strong>
                                                    </td>
                                                    <td>
                                                        <span class="bd-url" title="<?= hf_admin_e($r['url']) ?>"><?= hf_admin_e($r['url']) ?></span>
                                                    </td>
                                                    <td><?= $r['sort_order'] ?></td>
                                                    <td>
                                                        <form method="post" class="bd-inline">
                                                            <input type="hidden" name="link_id" value="<?= $r['id'] ?>">
                                                            <input type="hidden" name="new_status" value="<?= $r['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                            <button class="bd-st <?= $r['status'] === 'Active' ? 'on' : 'off' ?>" name="toggle_link"
                                                                title="Click to <?= $r['status'] === 'Active' ? 'deactivate' : 'activate' ?>">
                                                                <i class="fa-solid fa-power-off"></i>
                                                                <?= hf_admin_e($r['status']) ?>
                                                            </button>
                                                        </form>
                                                    </td>
                                                    <td class="bd-td-actions">
                                                        <a class="bd-icon-btn" href="?edit_link=<?= $r['id'] ?>#bdLinkForm" title="Edit">
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </a>
                                                        <form method="post" class="bd-inline" onsubmit="return confirm('Delete this link?')">
                                                            <input type="hidden" name="link_id" value="<?= $r['id'] ?>">
                                                            <button class="bd-icon-btn danger" name="delete_link" title="Delete">
                                                                <i class="fa-solid fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>

                                                <?php if (!$links): ?>
                                                <tr>
                                                    <td colspan="6" class="bd-empty">No footer links added.</td>
                                                </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>

                                <!-- Add / edit link -->
                                <aside class="bd-aside">
                                    <section class="bd-card bd-tabgroup" id="bdLinkForm">
                                        <div class="bd-card-head">
                                            <span class="bd-icon <?= $isEdit ? 'bd-icon-violet' : 'bd-icon-green' ?>">
                                                <i class="fa-solid <?= $isEdit ? 'fa-pen-to-square' : 'fa-plus' ?>"></i>
                                            </span>
                                            <div>
                                                <h2><?= $isEdit ? 'Edit Footer Link' : 'Add Footer Link' ?></h2>
                                                <p><?= $isEdit ? 'Update the selected link.' : 'Create a new link for the footer.' ?></p>
                                            </div>
                                        </div>

                                        <form method="post" id="hfLinkForm">

                                            <input type="hidden" name="link_id" value="<?= hf_admin_e($editLink['id'] ?? '') ?>">

                                            <div class="bd-stack">
                                                <div class="bd-field">
                                                    <label for="link_group">Link Group</label>
                                                    <select name="link_group" id="link_group">
                                                        <option value="campus" <?= ($editLink['link_group'] ?? 'campus') === 'campus' ? 'selected' : '' ?>>Our Campus</option>
                                                        <option value="quick" <?= ($editLink['link_group'] ?? '') === 'quick' ? 'selected' : '' ?>>Quick Links</option>
                                                    </select>
                                                </div>

                                                <div class="bd-field">
                                                    <label for="link_url">URL</label>
                                                    <div class="bd-input-icon">
                                                        <i class="fa-solid fa-link"></i>
                                                        <input type="text" name="url" id="link_url" required
                                                            value="<?= hf_admin_e($editLink['url'] ?? '') ?>" placeholder="about.php">
                                                    </div>
                                                </div>

                                                <div class="bd-field">
                                                    <label for="sort_order">Sort Order</label>
                                                    <input type="number" name="sort_order" id="sort_order"
                                                        value="<?= hf_admin_e($editLink['sort_order'] ?? 1) ?>">
                                                </div>
                                            </div>

                                            <div class="bd-tabs bd-tabs-sm" role="tablist" aria-label="Label languages">
                                                <?php foreach ($langs as $l => $name): ?>
                                                <button type="button" role="tab"
                                                    class="bd-tab <?= $l === 'en' ? 'active' : '' ?>"
                                                    data-lc="<?= $l ?>"
                                                    aria-selected="<?= $l === 'en' ? 'true' : 'false' ?>">
                                                    <?= strtoupper($l) ?>
                                                </button>
                                                <?php endforeach; ?>
                                            </div>

                                            <?php foreach ($langs as $l => $name): ?>
                                            <div class="bdr-panel <?= $l === 'en' ? 'active' : '' ?>" data-pane="<?= $l ?>">
                                                <div class="bd-field">
                                                    <label for="label_<?= $l ?>">Link Label (<?= $name ?>)</label>
                                                    <input type="text" id="label_<?= $l ?>" name="label_<?= $l ?>"
                                                        value="<?= hf_admin_e($editLink['label_' . $l] ?? '') ?>"
                                                        <?= $l === 'en' ? 'required' : '' ?>>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>

                                            <label class="bd-toggle bd-mt" for="linkStatus">
                                                <input type="checkbox" name="status" id="linkStatus" <?= $editActive ? 'checked' : '' ?>>
                                                <span class="bd-toggle-track">
                                                    <span class="bd-toggle-thumb"></span>
                                                </span>
                                                <span class="bd-toggle-text">
                                                    <strong id="linkStatusText" class="<?= $editActive ? 'of-active' : 'of-inactive' ?>"><?= $editActive ? 'Active' : 'Inactive' ?></strong>
                                                    <small>Show this link in the footer</small>
                                                </span>
                                            </label>

                                            <div class="bd-form-actions">
                                                <a href="index-footer.php#bdLinkForm" class="bd-btn bd-btn-ghost">
                                                    <i class="fa-solid fa-xmark"></i> Cancel
                                                </a>
                                                <button type="submit" name="save_link" class="bd-btn bd-btn-primary">
                                                    <i class="fa-solid <?= $isEdit ? 'fa-floppy-disk' : 'fa-plus' ?>"></i>
                                                    <?= $isEdit ? 'Update Link' : 'Add Link' ?>
                                                </button>
                                            </div>
                                        </form>
                                    </section>
                                </aside>
                            </div>

                            <!-- ================= Recent posts ================= -->
                            <section class="bd-card bd-section-gap">
                                <div class="bd-card-head">
                                    <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-newspaper"></i></span>
                                    <div>
                                        <h2>Recent Posts <small class="bd-muted">(from the Blog page)</small></h2>
                                        <p>The 2 newest active blog posts appear in the footer automatically.</p>
                                    </div>
                                    <a class="bd-btn bd-btn-primary bd-btn-sm bd-head-btn" href="web-blog.php">
                                        <i class="fa-solid fa-plus"></i> Add / Edit Blog Posts
                                    </a>
                                </div>

                                <p class="bd-hint bd-hint-top">
                                    Each post opens its own article. Add a post or change its date, image or status in
                                    <a href="web-blog.php">Blog Page</a> and the footer changes with it.
                                    The &ldquo;Recent Posts Heading&rdquo; above is still set here.
                                </p>

                                <?php if ($postsError): ?>
                                <div class="bd-inline-alert">
                                    <i class="fa-solid fa-triangle-exclamation"></i> 
                                    <?= hf_admin_e($postsError) ?>
                                </div>
                                <?php endif; ?>

                                <div class="bd-table-wrap">
                                    <table class="bd-table">
                                        <thead>
                                            <tr>
                                                <th>Image</th>
                                                <th>Title</th>
                                                <th>Date</th>
                                                <th>Post ID</th>
                                                <th class="bd-th-actions">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($posts as $r): ?>
                                            <tr>
                                                <td>
                                                    <img class="bd-thumb"
                                                        src="../<?= hf_admin_e($r['image'] !== '' ? $r['image'] : 'assets/images/blog/01.jpg') ?>" alt="">
                                                </td>
                                                <td><strong><?= hf_admin_e($r['title_en']) ?></strong></td>
                                                <td><?= hf_admin_e(date('Y-m-d', strtotime($r['published_at']))) ?></td>
                                                <td>#<?= (int)$r['id'] ?></td>
                                                <td class="bd-td-actions">
                                                    <a class="bd-icon-btn" href="../blog-details.php?id=<?= (int)$r['id'] ?>"
                                                        target="_blank" rel="noopener" title="View on website">
                                                        <i class="fa-solid fa-eye"></i>
                                                    </a>
                                                    <a class="bd-icon-btn" href="web-blog-details.php?edit=<?= (int)$r['id'] ?>#bdp-editor" title="Edit article">
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>

                                            <?php if (!$posts): ?>
                                            <tr>
                                                <td colspan="5" class="bd-empty">
                                                    No active posts on the Blog page yet.
                                                    <a href="web-blog.php">Add a post</a> and it will show in the footer.
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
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
                function paneKey(p) {
                    return p.dataset.pane || (p.id || '').replace('pane-', '');
                }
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
                [['hfStatus', 'hfStatusText'], ['linkStatus', 'linkStatusText']].forEach(function (p) {
                    var c = document.getElementById(p[0]), t = document.getElementById(p[1]);
                    if (!c || !t) return;
                    c.addEventListener('change', function () {
                        t.textContent = c.checked ? 'Active' : 'Inactive';
                        t.className = c.checked ? 'of-active' : 'of-inactive';
                    });
                });

                // ---- Dirty indicator ----
                var form  = document.getElementById('hfForm');
                var dirty = document.getElementById('bdrDirty');
                function markDirty() {
                    if (dirty) dirty.hidden = false;
                }
                if (form) form.addEventListener('input', markDirty);

                // ---- Logo picker + drag & drop ----
                var input   = document.getElementById('hfLogoInput');
                var preview = document.getElementById('hfLogoPreview');
                var drop    = document.getElementById('bdrDrop');
                var empty   = document.getElementById('bdrDropEmpty');
                var change  = document.getElementById('bdrDropChange');
                var nameEl  = document.getElementById('bdrFileName');
                var ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'];
                var MAX = 5242880;

                function showFile(file) {
                    if (!file) return;
                    if (ALLOWED.indexOf(file.type) === -1 || file.size > MAX) {
                        alert('Choose a JPG, PNG, WEBP or SVG image up to 5 MB.');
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
                    input.addEventListener('change', function () {
                        showFile(input.files[0]);
                    });
                    ['dragenter', 'dragover'].forEach(function (ev) {
                        drop.addEventListener(ev, function (e) {
                            e.preventDefault();
                            drop.classList.add('drag');
                        });
                    });
                    ['dragleave', 'drop'].forEach(function (ev) {
                        drop.addEventListener(ev, function (e) {
                            e.preventDefault();
                            drop.classList.remove('drag');
                        });
                    });
                    drop.addEventListener('drop', function (e) {
                        var f = e.dataTransfer.files[0];
                        if (!f) return;
                        try {
                            var dt = new DataTransfer();
                            dt.items.add(f);
                            input.files = dt.files;
                        } catch (err) {}
                        showFile(f);
                    });
                }

                // ---- Logo preview background switch ----
                document.querySelectorAll('.bd-seg button').forEach(function (b) {
                    b.addEventListener('click', function () {
                        document.querySelectorAll('.bd-seg button').forEach(function (x) {
                            x.classList.toggle('active', x === b);
                        });
                        if (drop) drop.classList.toggle('dark', b.dataset.bg === 'dark');
                    });
                });

                // ---- Toasts ----
                document.querySelectorAll('.bd-toast').forEach(function (t) {
                    function close() {
                        t.classList.add('leaving');
                        setTimeout(function () {
                            t.remove();
                        }, 300);
                    }
                    t.querySelector('.bd-toast-close').addEventListener('click', close);
                    if (t.classList.contains('bd-toast-success')) setTimeout(close, 4500);
                });

                // ---- Jump to the link editor when editing ----
                if (location.search.indexOf('edit_link=') !== -1) {
                    var ed = document.getElementById('bdLinkForm');
                    if (ed) setTimeout(function () {
                        ed.scrollIntoView({
                            behavior: 'smooth', block: 'center'
                        });
                    }, 150);
                }
            });
        </script>

    </body>

</html>
