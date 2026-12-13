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

/* INTAKE PAGE */
$db = $conn;

if (empty($_SESSION['csrf_intake'])) {
    $_SESSION['csrf_intake'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_intake'];

/* English */
$intakeLangs = ['bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

/* Page settings translatable */
$pageFields = [
    'meta_title'           => ['Browser Tab Title (SEO)', 'input'],
    'page_title'           => ['Page Title', 'input'],
    'image_alt'            => ['Image Alt Text', 'input'],
    'requirements_heading' => ['Requirements Section Heading', 'input'],
    'undergrad_heading'    => ['Undergraduate Sub Heading', 'input'],
    'graduate_heading'     => ['Graduate Sub Heading', 'input'],
    'deadlines_heading'    => ['Deadlines Section Heading', 'input'],
    'col_event'            => ['Table Column 1 (Event)', 'input'],
    'col_september'        => ['Table Column 2 (September)', 'input'],
    'col_january'          => ['Table Column 3 (January)', 'input'],
    'note_1'               => ['Note Paragraph 1', 'textarea'],
    'note_2'               => ['Note Paragraph 2', 'textarea'],
];

function intake_e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function intake_redirect($type, $msg, $anchor = '') {
    $_SESSION['intake_flash'] = ['type' => $type, 'msg' => $msg];
    header("Location: web-intake.php" . ($anchor ? "#" . $anchor : ""));
    exit();
}

function intake_post($key) {
    return trim((string)($_POST[$key] ?? ''));
}

/* Image upload: null = file den nai, false = error, string = saved path */
function intake_upload_image($file, &$error) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Image upload e problem hoyeche.";
        return false;
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        $error = "Image 5MB er cheye boro hobe na.";
        return false;
    }
    $info = @getimagesize($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$info || !isset($allowed[$info['mime']])) {
        $error = "Shudhu JPG, PNG ba WEBP image dewa jabe.";
        return false;
    }
    $dir = __DIR__ . '/../uploads/intake/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $error = "Upload folder toiri kora jachchhe na.";
        return false;
    }
    $name = 'intake-' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        $error = "Image save kora jayni.";
        return false;
    }
    return 'uploads/intake/' . $name;
}

/* ---------- UI helpers (language tabs, badges) ---------- */
function intake_badges($valFn) {
    global $intakeLangs;
    $h = '<span class="ui-langs">';
    foreach ($intakeLangs as $code => $n) {
        $on = trim((string)$valFn($code)) !== '';
        $h .= '<span class="ui-lang-badge ' . ($on ? 'on' : 'off') . '" title="' . intake_e($n) . ($on ? '' : ' (empty)') . '">' . strtoupper($code) . '</span>';
    }
    return $h . '</span>';
}


function intake_lang_tabs($uid, $fields, $nameFn, $valFn) {
    $tabLabels = ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
    $fullNames = ['en' => 'English', 'bn' => 'Bengali', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

    $out = '<div class="ui-lang-scope"><div class="ui-tabs">';
    $i = 0;
    foreach ($tabLabels as $code => $label) {
        $out .= '<button type="button" class="ui-tab-btn' . ($i === 0 ? ' active' : '') . '" data-pane="' . $uid . '-' . $code . '">'
              . intake_e($label) . ($code === 'en' ? ' <span class="req">*</span>' : '') . '</button>';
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
            $req  = ($code === 'en' && !empty($f['required'])) ? ' required' : '';
            $out .= '<div style="grid-column: span ' . (int)$col . '"><label class="ui-label">' . intake_e($f['label']);
            if ($req) {
                $out .= ' <span class="req">*</span>';
            }
            $out .= ' <small>(' . $fullNames[$code] . ')</small></label>';
            if (($f['type'] ?? 'input') === 'textarea') {
                $out .= '<textarea name="' . intake_e($name) . '" class="ui-input" rows="' . (int)($f['rows'] ?? 3) . '"' . $req . '>' . intake_e($val) . '</textarea>';
            } else {
                $out .= '<input type="text" name="' . intake_e($name) . '" class="ui-input" value="' . intake_e($val) . '"' . $req . '>';
            }
            $out .= '</div>';
        }
        $out .= '</div></div>';
        $i++;
    }
    return $out . '</div>';
}

/* ---------- POST handling ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        intake_redirect('danger', 'Invalid request. Page reload kore abar chesta korun.');
    }

    $action = $_POST['action'] ?? '';

    /* ---- Page settings (English + 4 translations) ---- */
    if ($action === 'save_page') {
        $error = '';
        $newImage = intake_upload_image($_FILES['image'] ?? null, $error);
        if ($newImage === false) {
            intake_redirect('danger', $error, 'page-settings');
        }
        if (intake_post('page_title') === '') {
            intake_redirect('danger', 'English Page Title khali rakha jabe na.', 'page-settings');
        }

        $cur = $db->query("SELECT image_path FROM intake_page WHERE id = 1")->fetch_assoc();
        $oldImage = $cur['image_path'] ?? '';
        $imagePath = $newImage ?: $oldImage;

        // English
        $set = [];
        $params = [];
        foreach ($pageFields as $f => $meta) {
            $set[] = "`$f` = ?";
            $params[] = intake_post($f);
        }
        $set[] = "`image_path` = ?";
        $params[] = $imagePath;
        $stmt = $db->prepare("UPDATE intake_page SET " . implode(', ', $set) . " WHERE id = 1");
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute();
        $stmt->close();

        // Translations
        $cols = '`' . implode('`,`', array_keys($pageFields)) . '`';
        $ph   = implode(',', array_fill(0, count($pageFields) + 1, '?'));
        $upd  = [];
        foreach ($pageFields as $f => $meta) {
            $upd[] = "`$f` = VALUES(`$f`)";
        }
        $sql  = "INSERT INTO intake_page_i18n (`lang`, $cols)
            VALUES ($ph)
            ON DUPLICATE KEY UPDATE " . implode(', ', $upd);

        foreach ($intakeLangs as $code => $langName) {
            $row = $_POST['t'][$code] ?? [];
            $params = [$code];
            foreach ($pageFields as $f => $meta) {
                $params[] = trim((string)($row[$f] ?? ''));
            }
            $stmt = $db->prepare($sql);
            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
            $stmt->execute();
            $stmt->close();
        }

        // Notun image upload hole purono uploaded image muche fela
        if ($newImage && $oldImage && strpos($oldImage, 'uploads/intake/') === 0) {
            $oldFile = __DIR__ . '/../' . $oldImage;
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        intake_redirect('success', 'Page settings (shob language) save hoyeche.', 'page-settings');
    }

    /* ---- Requirements ---- */
    if ($action === 'add_req') {
        $level = ($_POST['level'] ?? '') === 'graduate' ? 'graduate' : 'undergraduate';
        $text  = intake_post('requirement_text');
        if ($text === '') {
            intake_redirect('danger', 'English requirement text khali rakha jabe na.', 'req-' . $level);
        }

        $stmt = $db->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM intake_requirements WHERE level = ?");
        $stmt->bind_param("s", $level);
        $stmt->execute();
        $stmt->bind_result($next);
        $stmt->fetch();
        $stmt->close();

        $cols = ['level', 'requirement_text', 'sort_order'];
        $params = [$level, $text, $next];
        $types = 'ssi';
        foreach ($intakeLangs as $code => $langName) {
            $cols[] = "requirement_text_$code";
            $params[] = intake_post("requirement_text_$code");
            $types .= 's';
        }
        $sql = "INSERT INTO intake_requirements (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
        $stmt = $db->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Requirement add hoyeche.', 'req-' . $level);
    }

    if ($action === 'update_req') {
        $id    = (int)($_POST['id'] ?? 0);
        $text  = intake_post('requirement_text');
        $order = (int)($_POST['sort_order'] ?? 0);
        $level = ($_POST['level'] ?? '') === 'graduate' ? 'graduate' : 'undergraduate';
        if ($text === '') {
            intake_redirect('danger', 'English requirement text khali rakha jabe na.', 'req-' . $level);
        }

        $set = ["`requirement_text` = ?"];
        $params = [$text];
        $types = 's';
        foreach ($intakeLangs as $code => $langName) {
            $set[] = "`requirement_text_$code` = ?";
            $params[] = intake_post("requirement_text_$code");
            $types .= 's';
        }
        $set[] = "`sort_order` = ?";
        $params[] = $order;
        $params[] = $id;
        $types .= 'ii';
        $stmt = $db->prepare("UPDATE intake_requirements SET " . implode(', ', $set) . " WHERE id = ?");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Requirement update hoyeche.', 'req-' . $level);
    }

    if ($action === 'delete_req') {
        $id    = (int)($_POST['id'] ?? 0);
        $level = ($_POST['level'] ?? '') === 'graduate' ? 'graduate' : 'undergraduate';
        $stmt = $db->prepare("DELETE FROM intake_requirements WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Requirement delete hoyeche.', 'req-' . $level);
    }

    /* ---- Deadlines ---- */
    if ($action === 'add_deadline') {
        $event = intake_post('event_name');
        if ($event === '') {
            intake_redirect('danger', 'English event name khali rakha jabe na.', 'deadlines');
        }
        $next = (int)$db->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM intake_deadlines")->fetch_row()[0];

        $cols = ['event_name', 'september_intake', 'january_intake', 'sort_order'];
        $params = [$event, intake_post('september_intake'), intake_post('january_intake'), $next];
        $types = 'sssi';
        foreach ($intakeLangs as $code => $langName) {
            foreach (['event_name', 'september_intake', 'january_intake'] as $f) {
                $cols[] = "{$f}_{$code}";
                $params[] = intake_post("{$f}_{$code}");
                $types .= 's';
            }
        }
        $sql = "INSERT INTO intake_deadlines (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
        $stmt = $db->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Deadline row add hoyeche.', 'deadlines');
    }

    if ($action === 'update_deadline') {
        $id    = (int)($_POST['id'] ?? 0);
        $event = intake_post('event_name');
        $order = (int)($_POST['sort_order'] ?? 0);
        if ($event === '') {
            intake_redirect('danger', 'English event name khali rakha jabe na.', 'deadlines');
        }

        $set = ["`event_name` = ?", "`september_intake` = ?", "`january_intake` = ?"];
        $params = [$event, intake_post('september_intake'), intake_post('january_intake')];
        $types = 'sss';
        foreach ($intakeLangs as $code => $langName) {
            foreach (['event_name', 'september_intake', 'january_intake'] as $f) {
                $set[] = "`{$f}_{$code}` = ?";
                $params[] = intake_post("{$f}_{$code}");
                $types .= 's';
            }
        }
        $set[] = "`sort_order` = ?";
        $params[] = $order;
        $params[] = $id;
        $types .= 'ii';
        $stmt = $db->prepare("UPDATE intake_deadlines SET " . implode(', ', $set) . " WHERE id = ?");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Deadline row update hoyeche.', 'deadlines');
    }

    if ($action === 'delete_deadline') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("DELETE FROM intake_deadlines WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        intake_redirect('success', 'Deadline row delete hoyeche.', 'deadlines');
    }

    intake_redirect('danger', 'Unknown action.');
}

/* ---------- Data load ---------- */
$flash = $_SESSION['intake_flash'] ?? null;
unset($_SESSION['intake_flash']);

$page = $db->query("SELECT * FROM intake_page WHERE id = 1")->fetch_assoc();
if (!$page) {
    $db->query("INSERT INTO intake_page (id) VALUES (1)");
    $page = $db->query("SELECT * FROM intake_page WHERE id = 1")->fetch_assoc();
}

$pageI18n = [];
$res = $db->query("SELECT * FROM intake_page_i18n");
while ($r = $res->fetch_assoc()) {
    $pageI18n[$r['lang']] = $r;
}

$requirements = ['undergraduate' => [], 'graduate' => []];
$res = $db->query("SELECT * FROM intake_requirements ORDER BY sort_order ASC, id ASC");
while ($r = $res->fetch_assoc()) {
    $requirements[$r['level']][] = $r;
}

$deadlines = [];
$res = $db->query("SELECT * FROM intake_deadlines ORDER BY sort_order ASC, id ASC");
while ($r = $res->fetch_assoc()) {
    $deadlines[] = $r;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title>Intake</title>
<link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
<link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
<link rel="stylesheet" href="css/style.css">
<link rel="shortcut icon" href="images/fav.png" />
<link rel="stylesheet" href="assets/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">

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

                $pageFieldDefs = [
                    ['key' => 'page_title',           'label' => 'Page Title',                   'col' => 12, 'required' => true],
                    ['key' => 'meta_title',           'label' => 'Browser Tab Title (SEO)',      'col' => 12],
                    ['key' => 'requirements_heading', 'label' => 'Requirements Section Heading', 'col' => 12],
                    ['key' => 'undergrad_heading',    'label' => 'Undergraduate Sub Heading',    'col' => 6],
                    ['key' => 'graduate_heading',     'label' => 'Graduate Sub Heading',         'col' => 6],
                    ['key' => 'deadlines_heading',    'label' => 'Deadlines Section Heading',    'col' => 12],
                    ['key' => 'col_event',            'label' => 'Table Column 1',               'col' => 4],
                    ['key' => 'col_september',        'label' => 'Table Column 2',               'col' => 4],
                    ['key' => 'col_january',          'label' => 'Table Column 3',               'col' => 4],
                    ['key' => 'image_alt',            'label' => 'Image Alt Text',               'col' => 12],
                    ['key' => 'note_1',               'label' => 'Note Paragraph 1',             'col' => 12, 'type' => 'textarea', 'rows' => 3],
                    ['key' => 'note_2',               'label' => 'Note Paragraph 2',             'col' => 12, 'type' => 'textarea', 'rows' => 3],
                ];
                $pageName = function ($code, $k) { return $code === 'en' ? $k : "t[$code][$k]"; };
                $pageVal  = function ($code, $k) use ($page, $pageI18n) {
                    return $code === 'en' ? ($page[$k] ?? '') : ($pageI18n[$code][$k] ?? '');
                };

                $reqFieldDefs = [['key' => 'requirement_text', 'label' => 'Requirement', 'col' => 12, 'type' => 'textarea', 'rows' => 4, 'required' => true]];
                $reqName = function ($code, $k) { return $code === 'en' ? $k : "{$k}_{$code}"; };

                $dlFieldDefs = [
                    ['key' => 'event_name',       'label' => 'Event',             'col' => 12, 'required' => true],
                    ['key' => 'september_intake', 'label' => 'September Intake',  'col' => 6],
                    ['key' => 'january_intake',   'label' => 'January Intake',    'col' => 6],
                ];
                $dlName = function ($code, $k) { return $code === 'en' ? $k : "{$k}_{$code}"; };

                $reqSections = [
                    'undergraduate' => ['no' => 2, 'title' => 'Undergraduate Requirements', 'icon' => 'fa-user-graduate', 'short' => 'ug'],
                    'graduate'      => ['no' => 3, 'title' => 'Graduate Requirements',      'icon' => 'fa-building-columns', 'short' => 'gr'],
                ];
                ?>
                <style>
                    .intake-ui {
                        --blue: #8f1a40;
                        --blue-d: #6b0f2b;
                        --red: #ee3b3b;
                        --ink: #2a1218;
                        --muted: #8a7a7f;
                        --line: #eadfd8;
                        --soft: #f6ece4;
                        --green-bg: #dcf5e3;
                        --green: #17803d;
                        color: var(--ink);
                    }

                    .intake-ui * {
                        box-sizing: border-box;
                    }

                    html {
                        scroll-behavior: smooth;
                    }

                    .intake-ui .ui-card {
                        background: #fff;
                        border: 1px solid var(--line);
                        border-radius: 24px;
                        padding: 34px 40px;
                        margin-bottom: 28px;
                        box-shadow: 0 8px 30px rgba(107,15,43,.05);
                        scroll-margin-top: 110px;
                    }

                    @media (max-width:768px) {
                        .intake-ui .ui-card {
                            padding: 22px 18px;
                            border-radius: 18px;
                        }
                    }

                    /* header */
                    .ui-head {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 16px;
                        flex-wrap: wrap;
                    }

                    .ui-title {
                        display: flex;
                        align-items: center;
                        gap: 18px;
                        margin: 0;
                        font-size: 42px;
                        font-weight: 800;
                        letter-spacing: -.5px;
                        line-height: 1.1;
                    }

                    .ui-title i {
                        font-size: 38px;
                    }

                    @media (max-width:768px) {
                        .ui-title {
                            font-size: 28px;
                        }

                        .ui-title i {
                            font-size: 26px;
                        }
                    }

                    .ui-sub {
                        color: var(--muted);
                        margin: 6px 0 0;
                        font-size: 15px;
                    }

                    .ui-divider {
                        border: 0;
                        border-top: 1px solid var(--line);
                        margin: 26px 0 22px;
                    }

                    .ui-pills {
                        display: flex;
                        flex-wrap: wrap;
                        gap: 12px;
                    }

                    .ui-pill {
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
                        text-decoration: none;
                    }

                    .ui-pill:hover {
                        background: var(--soft);
                        color: var(--ink);
                        text-decoration: none;
                    }

                    .ui-pill .dot {
                        width: 9px;
                        height: 9px;
                        border-radius: 50%;
                        background: #16a34a;
                    }

                    /* buttons */
                    .ui-btn {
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

                    .ui-btn-primary {
                        background: var(--blue);
                        color: #fff;
                        box-shadow: 0 8px 18px rgba(143,26,64,.28);
                    }

                    .ui-btn-primary:hover {
                        background: var(--blue-d);
                        color: #fff;
                        text-decoration: none;
                    }

                    .ui-btn-light {
                        background: #fff;
                        border-color: var(--line);
                        color: var(--ink);
                    }

                    .ui-btn-light:hover {
                        background: var(--soft);
                        color: var(--ink);
                        text-decoration: none;
                    }

                    .ui-icon-btn {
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

                    .ui-icon-btn.blue {
                        background: var(--blue);
                    }

                    .ui-icon-btn.blue:hover {
                        background: var(--blue-d);
                    }

                    .ui-icon-btn.red {
                        background: var(--red);
                    }

                    .ui-icon-btn.red:hover {
                        background: #d42a2a;
                    }

                    /* section head */
                    .ui-sec-head {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 14px;
                        flex-wrap: wrap;
                        margin-bottom: 22px;
                    }

                    .ui-sec-title {
                        display: flex;
                        align-items: center;
                        gap: 12px;
                        margin: 0;
                        font-size: 26px;
                        font-weight: 800;
                    }

                    .ui-num {
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        width: 36px;
                        height: 36px;
                        border-radius: 10px;
                        background: #fbeaf0;
                        color: var(--blue);
                        font-size: 16px;
                        font-weight: 800;
                    }

                    .ui-shown {
                        background: var(--green-bg);
                        color: var(--green);
                        font-size: 13px;
                        font-weight: 800;
                        padding: 4px 12px;
                        border-radius: 999px;
                    }

                    .ui-langs {
                        display: inline-flex;
                        gap: 8px;
                        flex-wrap: wrap;
                    }

                    .ui-lang-badge {
                        font-size: 12px;
                        font-weight: 800;
                        padding: 3px 10px;
                        border-radius: 999px;
                        letter-spacing: .3px;
                    }

                    .ui-lang-badge.on {
                        background: var(--green-bg);
                        color: var(--green);
                    }

                    .ui-lang-badge.off {
                        background: #f3ece7;
                        color: #a89a9e;
                    }

                    .ui-note {
                        color: var(--muted);
                        margin: -10px 0 20px;
                        font-size: 15px;
                    }

                    /* tabs */
                    .ui-tabs {
                        display: flex;
                        flex-wrap: wrap;
                        gap: 6px;
                        background: var(--soft);
                        border-radius: 16px;
                        padding: 6px;
                        margin-bottom: 22px;
                    }

                    .ui-tab-btn {
                        border: 0;
                        background: transparent;
                        padding: 11px 22px;
                        border-radius: 12px;
                        font-weight: 800;
                        font-size: 17px;
                        color: #4a3a3f;
                        cursor: pointer;
                    }

                    .ui-tab-btn:hover {
                        background: rgba(255,255,255,.6);
                    }

                    .ui-tab-btn.active {
                        background: #fff;
                        color: var(--ink);
                        box-shadow: 0 2px 8px rgba(107,15,43,.1);
                    }

                    .ui-tab-btn .req,
                    .ui-label .req {
                        color: #e11d48;
                    }

                    .ui-pane {
                        display: none;
                    }

                    .ui-pane.active {
                        display: block;
                    }

                    /* fields */
                    .ui-fields {
                        display: grid;
                        grid-template-columns: repeat(12,minmax(0,1fr));
                        gap: 20px 18px;
                    }

                    @media (max-width:768px) {
                        .ui-fields > div {
                            grid-column: span 12 !important;
                        }
                    }

                    .ui-label {
                        display: block;
                        font-weight: 800;
                        font-size: 15px;
                        margin-bottom: 8px;
                    }

                    .ui-label small {
                        color: var(--muted);
                        font-weight: 600;
                    }

                    .ui-input {
                        width: 100%;
                        padding: 15px 18px;
                        border: 1px solid #e2d4cb;
                        border-radius: 14px;
                        font-size: 16px;
                        color: var(--ink);
                        background: #fff;
                        outline: none;
                        font-family: inherit;
                        line-height: 1.5;
                    }

                    .ui-input:focus {
                        border-color: var(--blue);
                        box-shadow: 0 0 0 4px rgba(143,26,64,.14);
                    }

                    textarea.ui-input {
                        resize: vertical;
                    }

                    .ui-grid {
                        display: grid;
                        grid-template-columns: minmax(0,1fr) 340px;
                        gap: 30px;
                        align-items: start;
                    }

                    @media (max-width:992px) {
                        .ui-grid {
                            grid-template-columns: 1fr;
                        }
                    }

                    .ui-side {
                        border: 1px solid var(--line);
                        border-radius: 18px;
                        padding: 20px;
                        background: #fffdfb;
                    }

                    .ui-side h6 {
                        font-weight: 800;
                        font-size: 16px;
                        margin: 0 0 14px;
                    }

                    .ui-preview {
                        width: 100%;
                        aspect-ratio: 16/10;
                        object-fit: cover;
                        border-radius: 12px;
                        border: 1px solid var(--line);
                        display: block;
                        background: #f1e8e2;
                    }

                    .ui-drop {
                        display: block;
                        margin-top: 16px;
                        border: 2px dashed #e6c9d3;
                        background: #fdf6f8;
                        border-radius: 16px;
                        padding: 20px;
                        cursor: pointer;
                        transition: .15s;
                    }

                    .ui-drop:hover {
                        background: #fbeaf0;
                        border-color: var(--blue);
                    }

                    .ui-drop .ico {
                        width: 42px;
                        height: 42px;
                        border-radius: 10px;
                        background: #fbeaf0;
                        color: var(--blue);
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        font-size: 18px;
                        margin-bottom: 10px;
                    }

                    .ui-drop strong {
                        display: block;
                        font-size: 16px;
                    }

                    .ui-drop span {
                        display: block;
                        color: var(--muted);
                        font-size: 13px;
                        margin-top: 3px;
                    }

                    .ui-drop input {
                        display: none;
                    }

                    .ui-foot {
                        display: flex;
                        justify-content: flex-end;
                        margin-top: 26px;
                    }

                    /* table */
                    .ui-table-wrap {
                        border: 1px solid var(--line);
                        border-radius: 16px;
                        overflow: hidden;
                        overflow-x: auto;
                    }

                    .ui-table {
                        width: 100%;
                        border-collapse: collapse;
                        min-width: 640px;
                    }

                    .ui-table th {
                        background: #fbf6f2;
                        text-align: left;
                        padding: 18px 20px;
                        font-size: 15px;
                        font-weight: 800;
                        border-bottom: 1px solid var(--line);
                    }

                    .ui-table td {
                        padding: 18px 20px;
                        border-bottom: 1px solid var(--line);
                        vertical-align: middle;
                        font-size: 15px;
                    }

                    .ui-table tr:last-child td {
                        border-bottom: 0;
                    }

                    .ui-table .t-main {
                        font-weight: 800;
                        font-size: 16px;
                        margin-bottom: 8px;
                    }

                    .ui-table .t-actions {
                        display: flex;
                        gap: 8px;
                    }

                    .ui-table .t-actions form {
                        margin: 0;
                    }

                    .ui-empty {
                        text-align: center;
                        color: var(--muted);
                        padding: 34px 10px !important;
                    }

                    /* alert */
                    .ui-alert {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 12px;
                        padding: 16px 22px;
                        border-radius: 16px;
                        margin-bottom: 24px;
                        font-weight: 700;
                    }

                    .ui-alert.success {
                        background: var(--green-bg);
                        color: var(--green);
                    }

                    .ui-alert.danger {
                        background: #fde4e4;
                        color: #b42318;
                    }

                    .ui-alert button {
                        background: none;
                        border: 0;
                        font-size: 22px;
                        cursor: pointer;
                        color: inherit;
                        line-height: 1;
                    }

                    /* modal */
                    dialog.ui-modal {
                        border: 0;
                        border-radius: 24px;
                        padding: 0;
                        width: min(940px,94vw);
                        max-height: 92vh;
                        box-shadow: 0 30px 80px rgba(107,15,43,.35);
                        color: var(--ink);
                    }

                    dialog.ui-modal::backdrop {
                        background: rgba(0,0,0,.5);
                    }

                    .ui-modal-head {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        padding: 22px 30px;
                        border-bottom: 1px solid var(--line);
                    }

                    .ui-modal-head h5 {
                        margin: 0;
                        font-size: 22px;
                        font-weight: 800;
                    }

                    .ui-x {
                        background: var(--soft);
                        border: 0;
                        width: 40px;
                        height: 40px;
                        border-radius: 50%;
                        font-size: 22px;
                        cursor: pointer;
                        line-height: 1;
                    }

                    .ui-modal-body {
                        padding: 26px 30px;
                        overflow-y: auto;
                        max-height: calc(92vh - 170px);
                    }

                    .ui-modal-foot {
                        display: flex;
                        justify-content: flex-end;
                        gap: 12px;
                        padding: 18px 30px;
                        border-top: 1px solid var(--line);
                        background: #fffdfb;
                    }

                    .ui-order {
                        max-width: 160px;
                    }

                    /* ===== Nexora theme: maroon + gold + cream (same tokens as the other admin pages) ===== */
                    .content-wrapper {
                        background: #fff !important
                    }

                    .intake-ui {
                        --gold: #c9a46a;
                        --serif: 'Cormorant Garamond',Georgia,serif;
                        --grad-accent: linear-gradient(135deg,#6b0f2b,#a31d49);
                        font-family: 'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
                    }

                    .intake-ui .ui-card {
                        border-radius: 22px;
                        padding: 28px 32px;
                        box-shadow: 0 6px 18px -12px rgba(107,15,43,.18);
                    }

                    /* hero = the first card (blush-cream gradient, gold rings, dots, rounded shape) */
                    .intake-ui > .ui-card:first-child {
                        position: relative;
                        overflow: hidden;
                        border: 1px solid #f0dcd3;
                        border-radius: 26px;
                        background: radial-gradient(circle at 100% 0,transparent 0 300px,rgba(201,164,106,.38) 301px 303px,transparent 304px 372px,rgba(201,164,106,.30) 373px 375px,transparent 376px),linear-gradient(120deg,#f6dde0 0%,#fbeeea 42%,#fdf5ef 70%,#f4e2c9 100%);
                        box-shadow: 0 22px 44px -28px rgba(107,15,43,.35);
                    }

                    .intake-ui > .ui-card:first-child::before {
                        content: "";
                        position: absolute;
                        pointer-events: none;
                        width: 230px;
                        height: 230px;
                        border-radius: 40px;
                        right: -50px;
                        bottom: -100px;
                        transform: rotate(32deg);
                        background: linear-gradient(135deg,rgba(238,200,184,.6),rgba(238,200,184,.18));
                    }

                    .intake-ui > .ui-card:first-child::after {
                        content: "";
                        position: absolute;
                        pointer-events: none;
                        width: 96px;
                        height: 250px;
                        right: 240px;
                        top: 24px;
                        background: radial-gradient(circle,rgba(143,26,64,.2) 0 3px,transparent 3.6px) 0 0/48px 50px;
                    }

                    .intake-ui > .ui-card:first-child > * {
                        position: relative;
                        z-index: 1;
                    }

                    .ui-title {
                        font-family: var(--serif);
                        font-size: 38px;
                        font-weight: 700;
                        letter-spacing: 0;
                        color: #2a1218;
                    }

                    .ui-title i {
                        width: 56px;
                        height: 56px;
                        border-radius: 16px;
                        display: grid;
                        place-items: center;
                        font-size: 23px;
                        color: #fff;
                        background: var(--grad-accent);
                        border-bottom: 3px solid var(--gold);
                        box-shadow: 0 12px 22px -12px rgba(107,15,43,.7);
                    }

                    .ui-sub {
                        color: #6b5a60;
                    }

                    .ui-divider {
                        border-top-color: rgba(143,26,64,.15);
                    }

                    .ui-pill {
                        font-size: 14px;
                        padding: 9px 16px;
                        border-color: #eadfd8;
                        color: #8f1a40;
                        box-shadow: 0 4px 10px -6px rgba(107,15,43,.25);
                    }

                    .ui-pill:hover {
                        background: #fbeaf0;
                        color: #6b0f2b;
                    }

                    .ui-pill .dot {
                        background: var(--gold);
                    }

                    /* buttons */
                    .ui-btn {
                        height: 44px;
                        padding: 0 20px;
                        border-radius: 12px;
                        font-size: 14px;
                        font-weight: 700;
                    }

                    .ui-btn-primary {
                        background: var(--grad-accent);
                        border-bottom: 3px solid var(--gold);
                        box-shadow: 0 12px 22px -12px rgba(107,15,43,.7);
                    }

                    .ui-btn-primary:hover {
                        background: var(--grad-accent);
                        filter: brightness(1.07);
                        color: #fff;
                    }

                    .ui-btn-light:hover {
                        background: #fbeaf0;
                        color: #6b0f2b;
                    }

                    .ui-icon-btn {
                        width: 36px;
                        height: 36px;
                        border-radius: 10px;
                        border: 1px solid var(--line);
                        font-size: 13px;
                        background: #fff;
                        color: var(--muted);
                        transition: .16s;
                    }

                    .ui-icon-btn.blue {
                        background: #fff;
                    }

                    .ui-icon-btn.red {
                        background: #fff;
                    }

                    .ui-icon-btn.blue:hover {
                        background: #fbeaf0;
                        border-color: #8f1a40;
                        color: #8f1a40;
                    }

                    .ui-icon-btn.red:hover {
                        background: #fff1f2;
                        border-color: #e11d48;
                        color: #e11d48;
                    }

                    /* section heads, tabs, fields */
                    .ui-sec-title {
                        font-family: var(--serif);
                        font-size: 26px;
                        font-weight: 700;
                        letter-spacing: 0;
                    }

                    .ui-sec-title > i {
                        color: #a9812f;
                        font-size: 20px;
                    }

                    .ui-num {
                        width: 38px;
                        height: 38px;
                        border-radius: 12px;
                        background: var(--grad-accent);
                        color: #fff;
                        border-bottom: 3px solid var(--gold);
                        font-variant-numeric: lining-nums;
                    }

                    .ui-tabs {
                        background: #f6ece4;
                        border-radius: 14px;
                    }

                    .ui-tab-btn {
                        font-size: 14px;
                        padding: 9px 18px;
                        border-radius: 11px;
                        font-weight: 700;
                        color: #8a7a7f;
                    }

                    .ui-tab-btn.active {
                        background: var(--grad-accent);
                        color: #fff;
                        box-shadow: 0 10px 20px -10px rgba(107,15,43,.7);
                    }

                    .ui-tab-btn.active .req {
                        color: #ffd9e2;
                    }

                    .ui-input {
                        padding: 12px 14px;
                        font-size: 14.5px;
                        border-radius: 12px;
                    }

                    .ui-side {
                        border-radius: 18px;
                    }

                    /* table */
                    .ui-table-wrap {
                        border-radius: 16px;
                    }

                    .ui-table th {
                        font-size: 11px;
                        text-transform: uppercase;
                        letter-spacing: .07em;
                        color: var(--muted);
                        padding: 12px 16px;
                    }

                    .ui-table td {
                        padding: 14px 16px;
                        font-size: 13.5px;
                    }

                    .ui-table tbody tr:hover td {
                        background: #fdf6f8;
                    }

                    .ui-table .t-main {
                        font-size: 15px;
                        color: var(--ink);
                    }

                    /* modal */
                    dialog.ui-modal {
                        border-radius: 26px;
                        box-shadow: 0 30px 70px -20px rgba(0,0,0,.4);
                    }

                    .ui-modal-head h5 {
                        font-family: var(--serif);
                        font-size: 24px;
                        font-weight: 700;
                        letter-spacing: 0;
                    }

                    .ui-modal-foot {
                        background: #fffdfb;
                    }

                    @media (max-width:768px) {
                        .ui-title {
                            font-size: 28px;
                        }

                        .ui-title i {
                            width: 44px;
                            height: 44px;
                            font-size: 19px;
                        }

                        .intake-ui > .ui-card:first-child::after {
                            display: none;
                        }

                        .intake-ui .ui-card {
                            padding: 20px 18px;
                        }
                    }
                </style>

                <div class="intake-ui">

                    <!-- ============ HEADER ============ -->
                    <div class="ui-card" style="padding-bottom:26px;">
                        <div class="ui-head">
                            <div>
                                <h1 class="ui-title"><i class="fa-solid fa-calendar-check"></i> Intake Page</h1>
                                <p class="ui-sub">September &amp; January intake page er shob content, 5 ti language e.</p>
                            </div>
                            <a class="ui-btn ui-btn-light" href="../intake.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View Page</a>
                        </div>
                        <hr class="ui-divider">
                        <div class="ui-pills">
                            <a class="ui-pill" href="#page-settings"><span class="dot"></span>1. Page Settings</a>
                            <a class="ui-pill" href="#req-undergraduate"><span class="dot"></span>2. Undergraduate</a>
                            <a class="ui-pill" href="#req-graduate"><span class="dot"></span>3. Graduate</a>
                            <a class="ui-pill" href="#deadlines"><span class="dot"></span>4. Deadlines</a>
                        </div>
                    </div>

                    <?php if ($flash): ?>
                        <div class="ui-alert <?= $flash['type'] === 'success' ? 'success' : 'danger'; ?>">
                            <span><?= intake_e($flash['msg']); ?></span>
                            <button type="button" data-dismiss-alert aria-label="Close">&times;</button>
                        </div>
                    <?php endif; ?>

                    <!-- ============ 1. PAGE SETTINGS ============ -->
                    <div class="ui-card" id="page-settings">
                        <div class="ui-sec-head">
                            <h2 class="ui-sec-title"><span class="ui-num">1</span><i class="fa-solid fa-file-lines"></i> Page Settings <span class="ui-shown">Live</span></h2>
                            <?= intake_badges(function ($c) use ($pageVal) { return $pageVal($c, 'page_title'); }); ?>
                        </div>

                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                            <input type="hidden" name="action" value="save_page">

                            <div class="ui-grid">
                                <div>
                                    <?= intake_lang_tabs('pg', $pageFieldDefs, $pageName, $pageVal); ?>
                                </div>

                                <div class="ui-side">
                                    <h6>Wide picture</h6>
                                    <?php if (!empty($page['image_path'])): ?>
                                        <img id="intakePreview" class="ui-preview" src="../<?= intake_e($page['image_path']); ?>" alt="Current image">
                                    <?php else: ?>
                                        <img id="intakePreview" class="ui-preview" alt="Preview" style="display:none;">
                                    <?php endif; ?>
                                    <label class="ui-drop">
                                        <span class="ico"><i class="fa-regular fa-image"></i></span>
                                        <strong id="intakeFileName">Choose a new image</strong>
                                        <span>Best size 1600 × 700</span>
                                        <span>JPG, PNG, WEBP · Max 5 MB · Leave empty to keep</span>
                                        <input type="file" name="image" id="intakeFile" accept=".jpg,.jpeg,.png,.webp">
                                    </label>
                                </div>
                            </div>

                            <div class="ui-foot">
                                <button type="submit" class="ui-btn ui-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Page Settings</button>
                            </div>
                        </form>
                    </div>

                    <!-- ============ 2 & 3. REQUIREMENTS ============ -->
                    <?php foreach ($reqSections as $levelKey => $sec): ?>
                        <div class="ui-card" id="req-<?= $levelKey; ?>">
                            <div class="ui-sec-head">
                                <h2 class="ui-sec-title"><span class="ui-num"><?= $sec['no']; ?></span><i class="fa-solid <?= $sec['icon']; ?>"></i> <?= $sec['title']; ?> <span class="ui-shown">Live</span></h2>
                                <button type="button" class="ui-btn ui-btn-primary" data-open="m-add-<?= $sec['short']; ?>"><i class="fa-solid fa-plus"></i> Add Requirement</button>
                            </div>
                            <p class="ui-note">Order number choto hole upore dekhabe. Pencil e click kore English + 4 language edit korun.</p>

                            <div class="ui-table-wrap">
                                <table class="ui-table">
                                    <thead>
                                        <tr><th style="width:60px;">#</th><th>Requirement</th><th style="width:90px;">Order</th><th style="width:150px;">Actions</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($requirements[$levelKey])): ?>
                                            <tr><td colspan="4" class="ui-empty">Ekhono kono requirement nai. "Add Requirement" e click korun.</td></tr>
                                        <?php endif; ?>
                                        <?php foreach ($requirements[$levelKey] as $i => $r): ?>
                                            <tr>
                                                <td><?= $i + 1; ?></td>
                                                <td>
                                                    <div class="t-main"><?= intake_e($r['requirement_text']); ?></div>
                                                    <?= intake_badges(function ($c) use ($r) { return $r["requirement_text_$c"] ?? ''; }); ?>
                                                </td>
                                                <td><?= (int)$r['sort_order']; ?></td>
                                                <td>
                                                    <div class="t-actions">
                                                        <button type="button" class="ui-icon-btn blue" data-open="m-req-<?= (int)$r['id']; ?>" title="Edit"><i class="fa-solid fa-pen"></i></button>
                                                        <form method="post" onsubmit="return confirm('Ei requirement ta delete korben?');">
                                                            <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                                            <input type="hidden" name="action" value="delete_req">
                                                            <input type="hidden" name="id" value="<?= (int)$r['id']; ?>">
                                                            <input type="hidden" name="level" value="<?= $levelKey; ?>">
                                                            <button type="submit" class="ui-icon-btn red" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- edit modals -->
                            <?php foreach ($requirements[$levelKey] as $r): ?>
                                <dialog class="ui-modal" id="m-req-<?= (int)$r['id']; ?>">
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                        <input type="hidden" name="action" value="update_req">
                                        <input type="hidden" name="id" value="<?= (int)$r['id']; ?>">
                                        <input type="hidden" name="level" value="<?= $levelKey; ?>">
                                        <div class="ui-modal-head"><h5>Edit Requirement</h5><button type="button" class="ui-x" data-close>&times;</button></div>
                                        <div class="ui-modal-body">
                                            <?= intake_lang_tabs('rq' . (int)$r['id'], $reqFieldDefs, $reqName, function ($c, $k) use ($r) { return $c === 'en' ? $r[$k] : ($r["{$k}_{$c}"] ?? ''); }); ?>
                                            <div style="margin-top:20px;">
                                                <label class="ui-label">Order</label>
                                                <input type="number" name="sort_order" class="ui-input ui-order" value="<?= (int)$r['sort_order']; ?>">
                                            </div>
                                        </div>
                                        <div class="ui-modal-foot">
                                            <button type="button" class="ui-btn ui-btn-light" data-close>Cancel</button>
                                            <button type="submit" class="ui-btn ui-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Requirement</button>
                                        </div>
                                    </form>
                                </dialog>
                            <?php endforeach; ?>

                            <!-- add modal -->
                            <dialog class="ui-modal" id="m-add-<?= $sec['short']; ?>">
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                    <input type="hidden" name="action" value="add_req">
                                    <input type="hidden" name="level" value="<?= $levelKey; ?>">
                                    <div class="ui-modal-head"><h5>Add Requirement</h5><button type="button" class="ui-x" data-close>&times;</button></div>
                                    <div class="ui-modal-body">
                                        <?= intake_lang_tabs('rqadd' . $sec['short'], $reqFieldDefs, $reqName, function ($c, $k) { return ''; }); ?>
                                    </div>
                                    <div class="ui-modal-foot">
                                        <button type="button" class="ui-btn ui-btn-light" data-close>Cancel</button>
                                        <button type="submit" class="ui-btn ui-btn-primary"><i class="fa-solid fa-plus"></i> Add Requirement</button>
                                    </div>
                                </form>
                            </dialog>
                        </div>
                    <?php endforeach; ?>

                    <!-- ============ 4. DEADLINES ============ -->
                    <div class="ui-card" id="deadlines">
                        <div class="ui-sec-head">
                            <h2 class="ui-sec-title"><span class="ui-num">4</span><i class="fa-solid fa-calendar-days"></i> Intake Deadlines <span class="ui-shown">Live</span></h2>
                            <button type="button" class="ui-btn ui-btn-primary" data-open="m-add-dl"><i class="fa-solid fa-plus"></i> Add Row</button>
                        </div>

                        <div class="ui-table-wrap">
                            <table class="ui-table">
                                <thead>
                                    <tr>
                                        <th style="width:60px;">#</th>
                                        <th><?= intake_e($page['col_event']); ?></th>
                                        <th><?= intake_e($page['col_september']); ?></th>
                                        <th><?= intake_e($page['col_january']); ?></th>
                                        <th style="width:90px;">Order</th>
                                        <th style="width:150px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($deadlines)): ?>
                                        <tr><td colspan="6" class="ui-empty">Ekhono kono row nai. "Add Row" e click korun.</td></tr>
                                    <?php endif; ?>
                                    <?php foreach ($deadlines as $i => $d): ?>
                                        <tr>
                                            <td><?= $i + 1; ?></td>
                                            <td>
                                                <div class="t-main"><?= intake_e($d['event_name']); ?></div>
                                                <?= intake_badges(function ($c) use ($d) { return $d["event_name_$c"] ?? ''; }); ?>
                                            </td>
                                            <td><?= intake_e($d['september_intake']); ?></td>
                                            <td><?= intake_e($d['january_intake']); ?></td>
                                            <td><?= (int)$d['sort_order']; ?></td>
                                            <td>
                                                <div class="t-actions">
                                                    <button type="button" class="ui-icon-btn blue" data-open="m-dl-<?= (int)$d['id']; ?>" title="Edit"><i class="fa-solid fa-pen"></i></button>
                                                    <form method="post" onsubmit="return confirm('Ei row ta delete korben?');">
                                                        <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                                        <input type="hidden" name="action" value="delete_deadline">
                                                        <input type="hidden" name="id" value="<?= (int)$d['id']; ?>">
                                                        <button type="submit" class="ui-icon-btn red" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php foreach ($deadlines as $d): ?>
                            <dialog class="ui-modal" id="m-dl-<?= (int)$d['id']; ?>">
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                    <input type="hidden" name="action" value="update_deadline">
                                    <input type="hidden" name="id" value="<?= (int)$d['id']; ?>">
                                    <div class="ui-modal-head"><h5>Edit Deadline Row</h5><button type="button" class="ui-x" data-close>&times;</button></div>
                                    <div class="ui-modal-body">
                                        <?= intake_lang_tabs('dl' . (int)$d['id'], $dlFieldDefs, $dlName, function ($c, $k) use ($d) { return $c === 'en' ? $d[$k] : ($d["{$k}_{$c}"] ?? ''); }); ?>
                                        <div style="margin-top:20px;">
                                            <label class="ui-label">Order</label>
                                            <input type="number" name="sort_order" class="ui-input ui-order" value="<?= (int)$d['sort_order']; ?>">
                                        </div>
                                    </div>
                                    <div class="ui-modal-foot">
                                        <button type="button" class="ui-btn ui-btn-light" data-close>Cancel</button>
                                        <button type="submit" class="ui-btn ui-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Row</button>
                                    </div>
                                </form>
                            </dialog>
                        <?php endforeach; ?>

                        <dialog class="ui-modal" id="m-add-dl">
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= intake_e($csrf); ?>">
                                <input type="hidden" name="action" value="add_deadline">
                                <div class="ui-modal-head"><h5>Add Deadline Row</h5><button type="button" class="ui-x" data-close>&times;</button></div>
                                <div class="ui-modal-body">
                                    <?= intake_lang_tabs('dladd', $dlFieldDefs, $dlName, function ($c, $k) { return ''; }); ?>
                                </div>
                                <div class="ui-modal-foot">
                                    <button type="button" class="ui-btn ui-btn-light" data-close>Cancel</button>
                                    <button type="submit" class="ui-btn ui-btn-primary"><i class="fa-solid fa-plus"></i> Add Row</button>
                                </div>
                            </form>
                        </dialog>
                    </div>

                </div><!-- /intake-ui -->

                <script>
                    (function () {
                        var root = document.querySelector('.intake-ui');
                        if (!root) {
                            return;
                        }

                        function activate(scope, paneId) {
                            scope.querySelectorAll(':scope > .ui-tabs .ui-tab-btn').forEach(function (b) {
                                b.classList.toggle('active', b.getAttribute('data-pane') === paneId);
                            });
                            scope.querySelectorAll(':scope > .ui-pane').forEach(function (p) {
                                p.classList.toggle('active', p.id === paneId);
                            });
                        }

                        root.addEventListener('click', function (e) {
                            var t = e.target.closest('.ui-tab-btn');
                            if (t) {
                                activate(t.closest('.ui-lang-scope'), t.getAttribute('data-pane'));
                                return;
                            }

                            var o = e.target.closest('[data-open]');
                            if (o) {
                                var d = document.getElementById(o.getAttribute('data-open'));
                                if (d && d.showModal) {
                                    d.showModal();
                                }
                                return;
                            }

                            var c = e.target.closest('[data-close]');
                            if (c) {
                                c.closest('dialog').close();
                                return;
                            }

                            if (e.target.tagName === 'DIALOG') {
                                e.target.close();
                                return;
                            }

                            var a = e.target.closest('[data-dismiss-alert]');
                            if (a) {
                                a.closest('.ui-alert').remove();
                            }
                        });

                        // required field English tab e hidden thakle oi tab e niye jabe
                        root.addEventListener('invalid', function (e) {
                            var pane = e.target.closest('.ui-pane');
                            if (pane && !pane.classList.contains('active')) {
                                activate(pane.parentNode, pane.parentNode.querySelector(':scope > .ui-pane').id);
                            }
                        }, true);

                        // image preview
                        var f = document.getElementById('intakeFile');
                        if (f) {
                            f.addEventListener('change', function () {
                                var file = f.files && f.files[0];
                                if (!file) {
                                    return;
                                }
                                document.getElementById('intakeFileName').textContent = file.name;
                                var img = document.getElementById('intakePreview');
                                img.src = URL.createObjectURL(file);
                                img.style.display = 'block';
                            });
                        }
                    })();
                </script>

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

                if (!targetMenu) {
                    return;
                }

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