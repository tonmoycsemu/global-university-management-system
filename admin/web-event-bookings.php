<?php
include("config.php");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

$db = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) {
        $db = $$__v;
        break;
    }
}
if (!$db) {
    die('web-event-bookings.php: config.php theke mysqli connection pawa jayni (expected variable: $conn).');
}
$db->set_charset('utf8mb4');
require_once __DIR__ . '/event-archive-lib.php';
ev_archive_past_upcoming($db);   
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function bk_migrate($db) {
    $db->query("CREATE TABLE IF NOT EXISTS web_event_bookings (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        event_type VARCHAR(10) NOT NULL DEFAULT 'event',
        event_id INT UNSIGNED NOT NULL,
        code VARCHAR(24) NOT NULL DEFAULT '',
        name VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL,
        phone VARCHAR(30) NOT NULL,
        student_id VARCHAR(40) NOT NULL DEFAULT '',
        seats TINYINT UNSIGNED NOT NULL DEFAULT 1,
        lang VARCHAR(5) NOT NULL DEFAULT 'en',
        status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_type_event_status (event_type, event_id, status),
        KEY idx_email (email),
        KEY idx_ip_time (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if ($db->query("SHOW COLUMNS FROM web_event_bookings LIKE 'event_type'")->num_rows === 0) {
        $db->query("ALTER TABLE web_event_bookings ADD COLUMN event_type VARCHAR(10) NOT NULL DEFAULT 'event' AFTER id");
        $db->query("ALTER TABLE web_event_bookings ADD KEY idx_type_event_status (event_type, event_id, status)");
    }
    $fk = $db->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'web_event_bookings' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    while ($f = $fk->fetch_row()) {
        $db->query("ALTER TABLE web_event_bookings DROP FOREIGN KEY `" . $f[0] . "`");
    }
    foreach (['total_slots', 'booked_slots'] as $c) {
        if ($db->query("SHOW COLUMNS FROM web_upcoming_events LIKE '$c'")->num_rows === 0) {
            $db->query("ALTER TABLE web_upcoming_events ADD COLUMN $c INT NOT NULL DEFAULT 0");
        }
    }
}

if ($db->query("SHOW TABLES LIKE 'web_upcoming_events'")->num_rows === 0) {
    $db->query("CREATE TABLE web_upcoming_events (id INT UNSIGNED NOT NULL AUTO_INCREMENT, image VARCHAR(255) NOT NULL DEFAULT '', event_date DATE NOT NULL, event_time TIME NOT NULL,
        title_en VARCHAR(255) NOT NULL DEFAULT '', title_bn VARCHAR(255) NOT NULL DEFAULT '', title_fr VARCHAR(255) NOT NULL DEFAULT '', title_es VARCHAR(255) NOT NULL DEFAULT '', title_ru VARCHAR(255) NOT NULL DEFAULT '',
        location_en VARCHAR(255) NOT NULL DEFAULT '', location_bn VARCHAR(255) NOT NULL DEFAULT '', location_fr VARCHAR(255) NOT NULL DEFAULT '', location_es VARCHAR(255) NOT NULL DEFAULT '', location_ru VARCHAR(255) NOT NULL DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0, status TINYINT(1) NOT NULL DEFAULT 1, total_slots INT NOT NULL DEFAULT 0, booked_slots INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_status_sort (status, sort_order)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
bk_migrate($db);


function bk_sync($db, $type, $eventId) {
    if ($type === 'upcoming') {
        $st = $db->prepare("UPDATE web_upcoming_events SET booked_slots = COALESCE((SELECT SUM(seats) FROM web_event_bookings WHERE event_type = 'upcoming' AND event_id = ? AND status IN ('pending','confirmed')), 0) WHERE id = ?");
    } else {
        $st = $db->prepare("UPDATE web_event_details SET booked_slots = COALESCE((SELECT SUM(seats) FROM web_event_bookings WHERE event_type = 'event' AND event_id = ? AND status IN ('pending','confirmed')), 0) WHERE event_id = ?");
    }
    $st->bind_param('ii', $eventId, $eventId);
    $st->execute();
    $st->close();
}

if (empty($_SESSION['bk_csrf'])) {
    $_SESSION['bk_csrf'] = bin2hex(random_bytes(16));
}

/* ---- filters ---- */
$fEventRaw = (string)($_GET['event'] ?? '');
if (preg_match('/^\d+$/', $fEventRaw)) { // old links
    $fEventRaw = 'event:' . $fEventRaw;
}
$fType = '';
$fEventId = 0;
if (preg_match('/^(event|upcoming):(\d+)$/', $fEventRaw, $__m)) {
    $fType = $__m[1];
    $fEventId = (int)$__m[2];
} else {
    $fEventRaw = '';
}
$fStatus = $_GET['status'] ?? '';
if (!in_array($fStatus, ['pending', 'confirmed', 'cancelled'], true)) {
    $fStatus = '';
}
$fQ = trim((string)($_GET['q'] ?? ''));

$where = [];
$types = '';
$args = [];
if ($fEventId) {
    $where[] = 'b.event_type = ? AND b.event_id = ?';
    $types .= 'si';
    $args[] = $fType;
    $args[] = $fEventId;
}
if ($fStatus) {
    $where[] = 'b.status = ?';
    $types .= 's';
    $args[] = $fStatus;
}
if ($fQ !== '') {
    $where[] = '(b.name LIKE ? OR b.email LIKE ? OR b.phone LIKE ? OR b.code LIKE ? OR b.student_id LIKE ?)';
    $types .= 'sssss';
    $like = '%' . $fQ . '%';
    array_push($args, $like, $like, $like, $like, $like);
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

/* ---- actions (POST, then redirect back with the same filters) ---- */
$flash = null;
if (!empty($_SESSION['bk_flash'])) {
    $flash = $_SESSION['bk_flash'];
    unset($_SESSION['bk_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['bk_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired. Please reload the page.');
        }
        $act = $_POST['action'] ?? '';
        $bid = (int)($_POST['id'] ?? 0);
        $st = $db->prepare("SELECT event_id, event_type FROM web_event_bookings WHERE id = ?");
        $st->bind_param('i', $bid);
        $st->execute();
        $st->bind_result($evId, $evType);
        $found = $st->fetch();
        $st->close();
        if (!$found) {
            throw new RuntimeException('Booking not found.');
        }

        if ($act === 'status') {
            $ns = $_POST['status'] ?? '';
            if (!in_array($ns, ['pending', 'confirmed', 'cancelled'], true)) {
                throw new RuntimeException('Invalid status.');
            }
            $st = $db->prepare("UPDATE web_event_bookings SET status = ? WHERE id = ?");
            $st->bind_param('si', $ns, $bid);
            $st->execute();
            $st->close();
            bk_sync($db, $evType, $evId);
            $_SESSION['bk_flash'] = ['type' => 'success', 'text' => 'Booking marked as ' . $ns . '.'];
        } elseif ($act === 'delete') {
            $st = $db->prepare("DELETE FROM web_event_bookings WHERE id = ?");
            $st->bind_param('i', $bid);
            $st->execute();
            $st->close();
            bk_sync($db, $evType, $evId);
            $_SESSION['bk_flash'] = ['type' => 'success', 'text' => 'Booking deleted.'];
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        $_SESSION['bk_flash'] = ['type' => 'error', 'text' => $e->getMessage()];
    }
    header('Location: web-event-bookings.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit();
}

/* ---- rows ---- */
$sql = "SELECT b.*, COALESCE(e.title_en, u.title_en) AS event_title FROM web_event_bookings b LEFT JOIN web_events e ON b.event_type = 'event' AND e.id = b.event_id LEFT JOIN web_upcoming_events u ON b.event_type = 'upcoming' AND u.id = b.event_id $whereSql ORDER BY b.created_at DESC, b.id DESC";
$st = $db->prepare($sql);
if ($types) {
    $st->bind_param($types, ...$args);
}
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

/* ---- CSV export (same filters) ---- */
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="event-bookings-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Code', 'Type', 'Event', 'Name', 'Email', 'Phone', 'Student ID', 'Seats', 'Status', 'Language', 'Booked at']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['code'], $r['event_type'], $r['event_title'], $r['name'], $r['email'], $r['phone'], $r['student_id'], $r['seats'], $r['status'], $r['lang'], $r['created_at']]);
    }
    fclose($out);
    exit();
}

/* ---- stats + capacity ---- */
$stat = ['bookings' => 0, 'seats' => 0, 'pending' => 0, 'confirmed' => 0, 'cancelled' => 0];
$res = $db->query("SELECT status, COUNT(*) c, SUM(seats) s FROM web_event_bookings GROUP BY status");
while ($r = $res->fetch_assoc()) {
    $stat[$r['status']] = (int)$r['c'];
    $stat['bookings'] += (int)$r['c'];
    if ($r['status'] !== 'cancelled') {
        $stat['seats'] += (int)$r['s'];
    }
}
$events = [];
$res = $db->query("SELECT 'event' AS type, e.id, e.title_en, e.event_date, COALESCE(d.total_slots,0) AS total_slots,
        COALESCE((SELECT SUM(seats) FROM web_event_bookings b WHERE b.event_type = 'event' AND b.event_id = e.id AND b.status IN ('pending','confirmed')),0) AS booked
        FROM web_events e LEFT JOIN web_event_details d ON d.event_id = e.id
    UNION ALL
    SELECT 'upcoming' AS type, u.id, u.title_en, u.event_date, u.total_slots,
        COALESCE((SELECT SUM(seats) FROM web_event_bookings b WHERE b.event_type = 'upcoming' AND b.event_id = u.id AND b.status IN ('pending','confirmed')),0) AS booked
        FROM web_upcoming_events u
    ORDER BY event_date DESC, id DESC");
while ($r = $res->fetch_assoc()) {
    $r['key'] = $r['type'] . ':' . $r['id'];
    $events[] = $r;
}

$qs = function (array $over = []) use ($fEventRaw, $fStatus, $fQ) {
    $p = array_merge(['event' => $fEventRaw, 'status' => $fStatus, 'q' => $fQ], $over);
    return http_build_query(array_filter($p, function ($v) { return $v !== '' && $v !== null; }));
};
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Event Bookings &middot; Admin Panel</title>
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
            --bd-shadow:
                0 1px 2px rgba(15, 23, 42, 0.04), 0 8px 24px -12px rgba(15, 23, 42, 0.1);
        }
        .main-panel .content-wrapper.bd-wrapper {
            background: var(--bd-bg);
            font-family:
                "Inter",
                system-ui,
                -apple-system,
                "Segoe UI",
                Roboto,
                sans-serif;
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
            opacity: 0.6;
        }
        .bd-crumbs strong {
            color: var(--bd-text);
            font-weight: 600;
        }
        .bd-h1 {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.02em;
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
            opacity: 0.25;
            animation: bdPulse 1.8s infinite;
        }
        .bd-pill.is-inactive {
            color: var(--bd-danger);
        }
        @keyframes bdPulse {
            0% {
                transform: scale(0.6);
                opacity: 0.4;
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
            transition: background 0.2s;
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
            transition: background 0.2s;
        }
        .bd-switch-thumb {
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s;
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
            letter-spacing: -0.01em;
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
            transition: all 0.15s;
        }
        .bd-tab:hover {
            color: var(--bd-text);
        }
        .bd-tab-code {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 2px 6px;
            border-radius: 6px;
            background: rgba(15, 23, 42, 0.07);
        }
        .bd-tab.active {
            background: #fff;
            color: var(--bd-primary);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
        }
        .bd-tab.active .bd-tab-code {
            background: var(--bd-primary-soft);
            color: var(--bd-primary);
        }
        .bdr-panel {
            display: none;
            animation: bdFade 0.25s ease;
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
            letter-spacing: 0.08em;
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
        .bd-field input[type="text"] {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
            outline: 0;
        }
        .bd-field input[type="text"]:hover {
            border-color: #b9c1d4;
        }
        .bd-field input[type="text"]:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            transition: color 0.15s;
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
            transition: all 0.2s;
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
            background: rgba(15, 23, 42, 0.78);
            color: #fff;
            font-size: 12px;
            font-weight: 600;
            padding: 7px 12px;
            border-radius: 8px;
            backdrop-filter: blur(4px);
            opacity: 0;
            transform: translateY(4px);
            transition: all 0.2s;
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
            transition: all 0.15s;
            font-family: inherit;
        }
        .bd-btn-block {
            width: 100%;
            margin-top: 14px;
        }
        .bd-btn-primary {
            background: var(--bd-primary);
            color: #fff;
            box-shadow: 0 6px 16px -6px rgba(79, 70, 229, 0.6);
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
            background: rgba(255, 255, 255, 0.85);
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
            box-shadow: 0 12px 32px -8px rgba(15, 23, 42, 0.25);
            font-size: 14px;
            font-weight: 500;
            animation: bdSlide 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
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
            transition: all 0.3s;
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
            grid-column: 1/-1;
        }
        .bd-icon-amber {
            background: #fef3c7;
            color: #d97706;
        }
        .bd-field input[type="email"],
        .bd-field input[type="url"],
        .bd-field textarea {
            width: 100%;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
            outline: 0;
            font-family: inherit;
        }
        .bd-field input[type="email"],
        .bd-field input[type="url"] {
            height: 42px;
        }
        .bd-field textarea {
            padding: 10px 14px;
            line-height: 1.5;
            resize: vertical;
            min-height: 64px;
        }
        .bd-field input[type="email"]:hover,
        .bd-field input[type="url"]:hover,
        .bd-field textarea:hover {
            border-color: #b9c1d4;
        }
        .bd-field input[type="email"]:focus,
        .bd-field input[type="url"]:focus,
        .bd-field textarea:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            transition: background 0.2s;
        }
        .bd-toggle-thumb {
            position: absolute;
            top: 3px;
            left: 3px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.2s;
        }
        .bd-toggle input:checked + .bd-toggle-track {
            background: var(--bd-success);
        }
        .bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
            transform: translateX(18px);
        }
        .bd-toggle input:focus-visible + .bd-toggle-track {
            outline: 3px solid rgba(22, 163, 74, 0.25);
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
            transition: opacity 0.2s;
        }
        .bd-event-fields.is-off {
            opacity: 0.45;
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
            transition: all 0.15s;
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
            box-shadow: 0 6px 16px -6px rgba(79, 70, 229, 0.6);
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
        .bd-field input[type="number"] {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            color: var(--bd-text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s;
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
        .bd-field input[type="number"]:hover {
            border-color: #b9c1d4;
        }
        .bd-field select:focus,
        .bd-field input[type="number"]:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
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
            letter-spacing: 0.06em;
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
            transition: filter 0.15s;
            font-family: inherit;
        }
        .bd-st:hover {
            filter: brightness(0.95);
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
            transition: all 0.15s;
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
            box-shadow: 0 8px 24px -12px rgba(15, 23, 42, 0.25);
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
            background: rgba(15, 23, 42, 0.07);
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
            border: 1px solid rgba(255, 255, 255, 0.18);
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
            opacity: 0.45;
            filter: grayscale(0.6);
        }

        /* ---- additions for events pages ---- */
        .bd-icon-slate {
            background: #e2e8f0;
            color: #475569;
        }
        .bd-icon-red {
            background: #ffe4e6;
            color: #e11d48;
        }
        .bd-btn-danger {
            background: var(--bd-danger);
            color: #fff;
            box-shadow: 0 6px 16px -6px rgba(225, 29, 72, 0.6);
        }
        .bd-btn-danger:hover {
            background: #be123c;
            color: #fff;
        }
        .bd-nowrap {
            white-space: nowrap;
        }
        .bd-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .bd-stat {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #fff;
            border: 1px solid var(--bd-border);
            border-radius: var(--bd-radius);
            padding: 16px 20px;
            box-shadow: var(--bd-shadow);
        }
        .bd-stat strong {
            display: block;
            font-size: 26px;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }
        .bd-stat span:not(.bd-icon) {
            font-size: 12.5px;
            color: var(--bd-muted);
            font-weight: 500;
        }
        @media (max-width: 640px) {
            .bd-stats {
                grid-template-columns: 1fr;
            }
        }
        .bd-cell-title {
            font-weight: 700;
            line-height: 1.4;
            max-width: 460px;
        }
        .bd-cell-sub {
            color: var(--bd-muted);
            font-size: 12.5px;
            margin-top: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .bd-langs {
            display: flex;
            gap: 5px;
            margin-top: 8px;
            flex-wrap: wrap;
        }
        .bd-lang {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 6px;
            background: #dcfce7;
            color: #15803d;
        }
        .bd-lang.miss {
            background: #eef0f3;
            color: #94a3b8;
        }
        .bd-avatar {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid var(--bd-border);
            background: #f1f5f9;
            display: block;
        }
        .bd-empty-icon {
            display: block;
            font-size: 34px;
            color: #cbd5e1;
            margin-bottom: 10px;
        }
        .bd-fill {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #cbd5e1;
            margin-left: 2px;
        }
        .bd-tab.filled .bd-fill {
            background: #16a34a;
        }
        .bd-grid-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .bd-span-3 {
            grid-column: 1/-1;
        }
        @media (max-width: 767px) {
            .bd-grid-3 {
                grid-template-columns: 1fr;
            }
        }
        .bd-field textarea.bd-tall {
            min-height: 260px;
        }
        .bd-check {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 12px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .bd-check input {
            width: 17px;
            height: 17px;
        }

        /* Side picture box (events) */
        .bd-side {
            border: 1px solid var(--bd-border);
            border-radius: 14px;
            padding: 16px;
            align-self: start;
            background: #fafbff;
        }
        .bd-side h4 {
            margin: 0 0 12px;
            font-size: 14px;
            font-weight: 700;
        }
        .bd-pv {
            width: 100%;
            aspect-ratio: 3/2;
            border-radius: 10px;
            background: #eef1f7;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 30px;
            margin-bottom: 12px;
        }
        .bd-pv img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .bd-pv-wide {
            aspect-ratio: 16/5;
        }
        .bd-pv-square {
            aspect-ratio: 1/1;
            max-width: 200px;
            margin-left: auto;
            margin-right: auto;
        }
        .bd-banner-box {
            max-width: 520px;
        }

        /* Segmented radio (Show / Hide) */
        .bd-radio-seg {
            display: flex;
            gap: 4px;
            padding: 4px;
            background: #f1f3f9;
            border-radius: 10px;
            height: 42px;
        }
        .bd-radio-seg label {
            flex: 1;
            margin: 0;
            cursor: pointer;
        }
        .bd-radio-seg input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .bd-radio-seg span {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 100%;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--bd-muted);
            transition: all 0.15s;
        }
        .bd-radio-seg input:checked + span {
            background: #fff;
            color: var(--bd-primary);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
        }
        .bd-radio-seg input:focus-visible + span {
            outline: 2px solid var(--bd-primary);
        }

        /* Modals */
        .bd-modal {
            position: fixed;
            inset: 0;
            z-index: 2000;
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 5vh 16px;
            background: rgba(15, 23, 42, 0.55);
            overflow-y: auto;
        }
        .bd-modal.open {
            display: flex;
        }
        .bd-dialog {
            background: #fff;
            border-radius: 18px;
            width: 100%;
            max-width: 960px;
            box-shadow: 0 30px 80px rgba(15, 23, 42, 0.35);
            animation: bdIn 0.18s ease-out;
            font-family: "Inter", system-ui, sans-serif;
            color: var(--bd-text);
        }
        .bd-dialog.md {
            max-width: 720px;
        }
        .bd-dialog.sm {
            max-width: 440px;
        }
        @keyframes bdIn {
            from {
                opacity: 0;
                transform: translateY(10px) scale(0.985);
            }
            to {
                opacity: 1;
                transform: none;
            }
        }
        .bd-dialog * {
            box-sizing: border-box;
        }
        .bd-mh {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 26px;
            border-bottom: 1px solid var(--bd-border);
        }
        .bd-mh h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--bd-text);
        }
        .bd-mh .bd-icon {
            width: 38px;
            height: 38px;
            font-size: 15px;
        }
        .bd-x {
            border: 0;
            background: #f1f3f9;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 15px;
            color: #475569;
        }
        .bd-x:hover {
            background: #e2e6f0;
        }
        .bd-mb {
            padding: 24px 26px;
        }
        .bd-mf {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 16px 26px;
            border-top: 1px solid var(--bd-border);
            background: #fafbff;
            border-radius: 0 0 18px 18px;
        }
        .bd-modal-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 260px;
            gap: 24px;
        }
        .bd-modal-row {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-top: 6px;
            padding-top: 20px;
            border-top: 1px dashed var(--bd-border);
        }
        .bd-modal-row-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .bd-modal-text {
            margin: 0;
            line-height: 1.6;
            color: #334155;
        }
        @media (max-width: 860px) {
            .bd-modal-grid {
                grid-template-columns: 1fr;
            }
            .bd-modal-row {
                grid-template-columns: 1fr 1fr;
            }
            .bd-mh,
            .bd-mb,
            .bd-mf {
                padding-left: 18px;
                padding-right: 18px;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .bd-dialog {
                animation: none;
            }
        }

        /* Details page: picker, section nav, labels */
        .bd-picker-card {
            padding: 16px 20px;
            margin-bottom: 16px;
        }
        .bd-picker {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .bd-picker-main {
            flex: 1;
            min-width: 240px;
        }
        .bd-picker-main label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--bd-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin: 0 0 6px;
        }
        .bd-picker-main select {
            width: 100%;
            height: 42px;
            padding: 0 34px 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            background: #fff;
            font-size: 14px;
            font-weight: 600;
            color: var(--bd-text);
            outline: 0;
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
        }
        .bd-picker-main select:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }
        .bd-picker-meta {
            display: flex;
            gap: 16px;
            color: var(--bd-muted);
            font-size: 13px;
            font-weight: 600;
            flex-wrap: wrap;
        }
        .bd-picker-meta i {
            margin-right: 6px;
        }
        .bd-secnav {
            position: sticky;
            top: 70px;
            z-index: 30;
            display: flex;
            gap: 6px;
            padding: 6px;
            margin-bottom: 24px;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: saturate(180%) blur(10px);
            border: 1px solid var(--bd-border);
            border-radius: 14px;
            box-shadow: var(--bd-shadow);
            overflow-x: auto;
            scrollbar-width: none;
        }
        .bd-secnav::-webkit-scrollbar {
            display: none;
        }
        .bd-secnav a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.15s;
        }
        .bd-secnav a span {
            display: inline-grid;
            place-items: center;
            width: 20px;
            height: 20px;
            border-radius: 6px;
            background: #eef0f7;
            font-size: 11px;
            font-weight: 700;
        }
        .bd-secnav a:hover {
            background: #f1f3f9;
            color: var(--bd-text);
            text-decoration: none;
        }
        .bd-secnav a.active {
            background: var(--bd-primary-soft);
            color: var(--bd-primary);
        }
        .bd-secnav a.active span {
            background: var(--bd-primary);
            color: #fff;
        }
        .bd-section {
            display: block;
            margin-bottom: 24px;
            scroll-margin-top: 130px;
        }
        .bd-section > .bd-card {
            margin-bottom: 0;
        }
        .bd-card-head h2 .bd-tag {
            margin-left: 8px;
            vertical-align: middle;
            font-size: 11px;
        }
        .bd-card-head p a {
            color: var(--bd-primary);
            font-weight: 600;
        }
        .bd-label-row {
            display: grid;
            grid-template-columns: 220px minmax(0, 1fr);
            gap: 16px;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f0f2f7;
        }
        .bd-label-row:last-of-type {
            border-bottom: 0;
        }
        .bd-label-row b {
            font-size: 13.5px;
        }
        .bd-label-row small {
            display: block;
            color: var(--bd-muted);
            font-weight: 500;
            margin-top: 2px;
            word-break: break-word;
        }
        .bd-label-row input {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            font-size: 14px;
            outline: 0;
            font-family: inherit;
        }
        .bd-label-row input:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }
        @media (max-width: 767px) {
            .bd-label-row {
                grid-template-columns: 1fr;
            }
        }
        .bd-noevent {
            text-align: center;
            padding: 50px 20px;
        }
        .bd-noevent i {
            font-size: 42px;
            color: #cbd5e1;
            display: block;
            margin-bottom: 12px;
        }
        .bd-noevent p {
            color: var(--bd-muted);
            margin-bottom: 18px;
        }
        .bd-modal .bd-form-actions {
            margin-top: 0;
        }
        .bd-past {
            display: inline-block;
            padding: 1px 8px;
            border-radius: 999px;
            background: #fee2e2;
            color: #b91c1c;
            font-size: 11px;
            font-weight: 700;
        }
        .bd-first-gap {
            margin-top: 24px;
        }
        .bd-modal .bd-group-flush {
            margin-top: 8px;
            padding-top: 18px;
        }
    </style>
    <style>
        .bk-st {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            text-transform: capitalize;
        }
        .bk-st.pending {
            background: #fef3c7;
            color: #b45309;
        }
        .bk-st.confirmed {
            background: #dcfce7;
            color: #15803d;
        }
        .bk-st.cancelled {
            background: #ffe4e6;
            color: #be123c;
        }
        .bk-filters {
            display: grid;
            grid-template-columns: 2fr 1.2fr 2fr auto;
            gap: 14px;
            align-items: end;
        }
        .bk-filters .bd-field {
            margin: 0;
        }
        .bk-filters input[type="search"] {
            width: 100%;
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 10px;
            font-size: 14px;
            outline: 0;
        }
        .bk-filters input[type="search"]:focus {
            border-color: var(--bd-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.14);
        }
        .bk-filter-btns {
            display: flex;
            gap: 8px;
        }
        .bk-bar {
            height: 8px;
            border-radius: 999px;
            background: #eceffa;
            overflow: hidden;
            min-width: 110px;
        }
        .bk-bar span {
            display: block;
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #4f46e5, #7c3aed);
        }
        .bk-bar.full span {
            background: linear-gradient(90deg, #e11d48, #f97316);
        }
        .bk-row-actions {
            display: flex;
            gap: 6px;
            align-items: center;
        }
        .bk-status-select {
            height: 34px;
            border: 1px solid var(--bd-border-strong);
            border-radius: 9px;
            padding: 0 8px;
            font-size: 12.5px;
            background: #fff;
        }
        .bk-sub {
            display: block;
            font-size: 12px;
            color: var(--bd-muted);
        }
        .bk-type {
            display: inline-block;
            margin-left: 6px;
            padding: 2px 9px;
            border-radius: 999px;
            background: #e0e7ff;
            color: #4338ca;
            font-size: 11px;
            font-weight: 700;
            vertical-align: middle;
        }
        .bk-code {
            font-weight: 700;
            letter-spacing: 0.5px;
            color: var(--bd-primary);
        }
        .bd-stats.bk-five {
            grid-template-columns: repeat(5, minmax(0, 1fr));
        }
        @media (max-width: 1100px) {
            .bk-filters {
                grid-template-columns: 1fr 1fr;
            }
            .bd-stats.bk-five {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>

<body>
    <div class="container-scroller">
        <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
            <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                <a class="navbar-brand brand-logo me-5" href="index.php">
                    <img src="images/nexora-logo.png" class="me-2" alt="logo" />
                </a>
                <a class="navbar-brand brand-logo-mini" href="index.php">
                    <img src="images/logo-mini.png" alt="logo" />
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
                    <div class="bd-page">

                        <div class="bd-toasts" aria-live="polite">
                            <?php if ($flash): ?>
                                <div class="bd-toast <?= $flash['type'] === 'success' ? 'bd-toast-success' : 'bd-toast-error' ?>" role="status">
                                    <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                                    <span><?= h($flash['text']) ?></span>
                                    <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <header class="bd-header">
                            <div>
                                <nav class="bd-crumbs" aria-label="Breadcrumb">
                                    <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <strong>Event Bookings</strong>
                                </nav>
                                <h1 class="bd-h1">Event Bookings</h1>
                                <p class="bd-sub">Seats booked from the website (events and upcoming events). Pending and confirmed seats count towards the event&rsquo;s &ldquo;Booked Slot&rdquo;; cancelling a booking gives the seats back.</p>
                            </div>
                            <div class="bd-header-actions">
                                <a class="bd-btn bd-btn-ghost" href="?<?= h($qs(['export' => 1])) ?>"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
                            </div>
                        </header>

                        <div class="bd-stats bk-five">
                            <div class="bd-stat">
                                <span class="bd-icon bd-icon-blue">
                                    <i class="fa-solid fa-ticket"></i>
                                </span>
                                <div>
                                    <strong><?= (int)$stat['bookings'] ?></strong>
                                    <span>Total bookings</span>
                                </div>
                            </div>
                            <div class="bd-stat">
                                <span class="bd-icon bd-icon-violet">
                                    <i class="fa-solid fa-chair"></i>
                                </span>
                                <div>
                                    <strong><?= (int)$stat['seats'] ?></strong>
                                    <span>Seats reserved</span>
                                </div>
                            </div>
                            <div class="bd-stat">
                                <span class="bd-icon bd-icon-slate">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                </span>
                                <div>
                                    <strong><?= (int)$stat['pending'] ?></strong>
                                    <span>Pending</span>
                                </div>
                            </div>
                            <div class="bd-stat">
                                <span class="bd-icon bd-icon-green">
                                    <i class="fa-solid fa-circle-check"></i>
                                </span>
                                <div>
                                    <strong><?= (int)$stat['confirmed'] ?></strong>
                                    <span>Confirmed</span>
                                </div>
                            </div>
                            <div class="bd-stat">
                                <span class="bd-icon bd-icon-slate">
                                    <i class="fa-solid fa-ban"></i>
                                </span>
                                <div>
                                    <strong><?= (int)$stat['cancelled'] ?></strong>
                                    <span>Cancelled</span>
                                </div>
                            </div>
                        </div>

                        <section class="bd-card" style="margin-top:24px">
                            <div class="bd-card-head">
                                <span class="bd-icon bd-icon-blue"><i class="fa-solid fa-chart-simple"></i></span>
                                <h2>Seats by event</h2>
                            </div>
                            <div class="bd-table-wrap">
                                <table class="bd-table">
                                    <thead>
                                        <tr>
                                            <th>Event</th>
                                            <th>Date</th>
                                            <th>Booked</th>
                                            <th>Total slots</th>
                                            <th>Left</th>
                                            <th>Filled</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        foreach ($events as $e):
                                            $tot = (int)$e['total_slots'];
                                            $bk  = (int)$e['booked'];
                                            $pct = $tot > 0 ? min(100, round($bk / $tot * 100)) : 0;
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong><?= h(mb_strimwidth($e['title_en'], 0, 70, '…', 'UTF-8')) ?></strong>
                                                    <?php if ($e['type'] === 'upcoming'): ?>
                                                        <span class="bk-type">Upcoming</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="bd-nowrap"><?= h(date('M j, Y', strtotime($e['event_date']))) ?></td>
                                                <td><?= $bk ?></td>
                                                <td><?= $tot > 0 ? $tot : '<span class="bk-sub">Unlimited</span>' ?></td>
                                                <td><?= $tot > 0 ? max(0, $tot - $bk) : '&mdash;' ?></td>
                                                <td>
                                                    <?php if ($tot > 0): ?>
                                                        <div class="bk-bar <?= $pct >= 100 ? 'full' : '' ?>">
                                                            <span style="width:<?= $pct ?>%"></span>
                                                        </div>
                                                        <span class="bk-sub"><?= $pct ?>%</span>
                                                    <?php else: ?>
                                                        &mdash;
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <a class="bd-icon-btn" title="Show bookings of this event" href="?<?= h($qs(['event' => $e['key']])) ?>">
                                                        <i class="fa-solid fa-filter"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="bk-sub" style="margin-top:12px">
                                Total seats are set in <a href="web-event-details.php">Event Details Page</a> (events) and <a href="web-upcoming-events.php">Upcoming Events</a>. A total of 0 means unlimited seats.
                            </p>
                        </section>

                        <section class="bd-card" style="margin-top:24px">
                            <form method="get" class="bk-filters">
                                <div class="bd-field">
                                    <label>Event</label>
                                    <select name="event">
                                        <option value="">All events</option>
                                        <optgroup label="Events">
                                            <?php foreach ($events as $e): ?>
                                                <?php if ($e['type'] !== 'event') continue; ?>
                                                <option value="<?= h($e['key']) ?>" <?= $fEventRaw === $e['key'] ? 'selected' : '' ?>>
                                                    <?= h(mb_strimwidth($e['title_en'], 0, 60, '…', 'UTF-8')) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                        <optgroup label="Upcoming events">
                                            <?php foreach ($events as $e): ?>
                                                <?php if ($e['type'] !== 'upcoming') continue; ?>
                                                <option value="<?= h($e['key']) ?>" <?= $fEventRaw === $e['key'] ? 'selected' : '' ?>>
                                                    <?= h(mb_strimwidth($e['title_en'], 0, 60, '…', 'UTF-8')) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    </select>
                                </div>

                                <div class="bd-field">
                                    <label>Status</label>
                                    <select name="status">
                                        <option value="">All</option>
                                        <?php foreach (['pending', 'confirmed', 'cancelled'] as $s): ?>
                                            <option value="<?= $s ?>" <?= $fStatus === $s ? 'selected' : '' ?>>
                                                <?= ucfirst($s) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="bd-field">
                                    <label>Search</label>
                                    <input type="search" name="q" value="<?= h($fQ) ?>" placeholder="Name, email, phone, code or student ID">
                                </div>

                                <div class="bk-filter-btns">
                                    <button class="bd-btn bd-btn-primary bd-btn-sm" type="submit">
                                        <i class="fa-solid fa-magnifying-glass"></i> Filter
                                    </button>
                                    <a class="bd-btn bd-btn-ghost bd-btn-sm" href="web-event-bookings.php">Reset</a>
                                </div>
                            </form>
                        </section>

                        <section class="bd-card" style="margin-top:24px">
                            <div class="bd-card-head">
                                <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-list-check"></i></span>
                                <h2>Bookings (<?= count($rows) ?>)</h2>
                            </div>
                            <div class="bd-table-wrap">
                                <table class="bd-table">
                                    <thead>
                                        <tr>
                                            <th>Code</th>
                                            <th>Guest</th>
                                            <th>Event</th>
                                            <th>Seats</th>
                                            <th>Status</th>
                                            <th>Booked at</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$rows): ?>
                                            <tr>
                                                <td colspan="7" class="bd-empty">No bookings found.</td>
                                            </tr>
                                        <?php endif; ?>

                                        <?php foreach ($rows as $r): ?>
                                            <tr>
                                                <td class="bk-code bd-nowrap"><?= h($r['code']) ?></td>
                                                <td>
                                                    <strong><?= h($r['name']) ?></strong>
                                                    <span class="bk-sub"><?= h($r['email']) ?> &middot; <?= h($r['phone']) ?></span>
                                                    <?php if ($r['student_id'] !== ''): ?>
                                                        <span class="bk-sub">ID: <?= h($r['student_id']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?= h(mb_strimwidth((string)$r['event_title'], 0, 48, '…', 'UTF-8')) ?>
                                                    <?php if ($r['event_type'] === 'upcoming'): ?>
                                                        <span class="bk-type">Upcoming</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= (int)$r['seats'] ?></td>
                                                <td>
                                                    <span class="bk-st <?= h($r['status']) ?>"><?= h($r['status']) ?></span>
                                                </td>
                                                <td class="bd-nowrap">
                                                    <?= h(date('M j, Y', strtotime($r['created_at']))) ?>
                                                    <span class="bk-sub"><?= h(date('g:i a', strtotime($r['created_at']))) ?></span>
                                                </td>
                                                <td>
                                                    <div class="bk-row-actions">
                                                        <form method="post" style="margin:0">
                                                            <input type="hidden" name="csrf" value="<?= h($_SESSION['bk_csrf']) ?>">
                                                            <input type="hidden" name="action" value="status">
                                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                            <select name="status" class="bk-status-select" onchange="this.form.submit()">
                                                                <?php foreach (['pending', 'confirmed', 'cancelled'] as $s): ?>
                                                                    <option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>>
                                                                        <?= ucfirst($s) ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </form>

                                                        <form method="post" style="margin:0" onsubmit="return confirm('Delete this booking permanently?');">
                                                            <input type="hidden" name="csrf" value="<?= h($_SESSION['bk_csrf']) ?>">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                            <button type="submit" class="bd-icon-btn danger" title="Delete">
                                                                <i class="fa-solid fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>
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
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute('href');
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains('show');

                    document
                        .querySelectorAll('#sidebar .submenu.show')
                        .forEach(function (menu) {
                            if (menu !== targetMenu) {
                                menu.classList.remove('show');
                            }
                        });

                    document
                        .querySelectorAll('#sidebar .menu-toggle')
                        .forEach(function (item) {
                            if (item !== link) {
                                item.setAttribute('aria-expanded', 'false');
                            }
                        });

                    if (isOpen) {
                        targetMenu.classList.remove('show');
                        this.setAttribute('aria-expanded', 'false');
                    } else {
                        targetMenu.classList.add('show');
                        this.setAttribute('aria-expanded', 'true');
                    }
                });
            });
        });
    </script>
    <script>
        document.querySelectorAll('.bd-toast-close').forEach(function (b) {
            b.addEventListener('click', function () {
                b.closest('.bd-toast').remove();
            });
        });
        setTimeout(function () {
            document.querySelectorAll('.bd-toast').forEach(function (t) {
                t.classList.add('leaving');
                setTimeout(function () {
                    t.remove();
                }, 300);
            });
        }, 5000);
    </script>
</body>
</html>