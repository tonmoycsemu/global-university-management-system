<?php
/* Admin > Entrance Exam: slots, bookings, question bank, results, acceptance letters. */
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
require_once __DIR__ . '/../includes/exam/lib.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

$exPage = 'exam-manager.php';
$exTab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? 'overview')) ?: 'overview';
$exSections = exam_cfg('section_names', []);
$exGroupsLbl = ['both' => 'Both groups', 'engineering' => 'Engineering only', 'general' => 'Law/Arts/Business only'];

function exm_e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
function exm_token()
{
    if (empty($_SESSION['exm_csrf'])) $_SESSION['exm_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['exm_csrf'];
}
function exm_field() {
    return '<input type="hidden" name="csrf" value="' . exm_e(exm_token()) . '">';
}
function exm_done($tab, $msg, $extra = '')
{
    $_SESSION['exm_flash'] = $msg;
    header('Location: exam-manager.php?tab=' . $tab . $extra);
    exit;
}
function exm_flash()
{
    $m = $_SESSION['exm_flash'] ?? '';
    unset($_SESSION['exm_flash']);
    if ($m === '') return '';
    $bad = strpos($m, '!') === 0;
    return '<div class="ap-alert' . ($bad ? '' : ' ok') . '">' . exm_e(ltrim($m, '!')) . '</div>';
}
function exm_score($s) {
    return $s === null ? '-' : rtrim(rtrim(number_format((float)$s, 2), '0'), '.');
}
function exm_result_badge($r)
{
    if (!$r) return '<span class="ap-badge">In progress</span>';
    $c = ['eligible' => 'ok', 'waiting' => 'warn', 'not_eligible' => 'bad'][$r] ?? '';
    return '<span class="ap-badge ' . $c . '">' . exm_e(exam_result_label($r)) . '</span>';
}
function exm_send_file($path, $type, $name)
{
    if (!$path || !is_file($path)) {
        http_response_code(404);
        exit('Not found');
    }
    header('Content-Type: ' . $type);
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

/* tables missing = SQL not imported */
$exReady = true;
try {
    mysqli_query($conn, 'SELECT 1 FROM exam_slots LIMIT 1');
} catch (Throwable $e) {
    $exReady = false;
}

/* ---------- files (photos, PDFs) ---------- */
if ($exReady && isset($_GET['photo'])) {
    $r = ex_row($conn, 'SELECT photo_path FROM exam_face_checks WHERE id = ?', 'i', [(int)$_GET['photo']]);
    exm_send_file($r ? exam_abs_path($r['photo_path']) : '', 'image/jpeg', 'face.jpg');
}
if ($exReady && isset($_GET['enrollphoto'])) {
    $r = ex_row($conn, 'SELECT photo_path FROM exam_faces WHERE passport = ?', 's', [(string)$_GET['enrollphoto']]);
    exm_send_file($r ? exam_abs_path($r['photo_path']) : '', 'image/jpeg', 'face.jpg');
}
if ($exReady && isset($_GET['doc'])) {
    $r = ex_row($conn, 'SELECT * FROM exam_documents WHERE doc_no = ?', 's', [(string)$_GET['doc']]);
    exm_send_file($r ? exam_abs_path($r['file_path']) : '', 'application/pdf', ($r['doc_no'] ?? 'document') . '.pdf');
}

/* ---------- actions ---------- */
if ($exReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = preg_replace('/[^a-z]/', '', (string)($_POST['back'] ?? $exTab)) ?: 'overview';
    if (!isset($_POST['csrf']) || !hash_equals(exm_token(), (string)$_POST['csrf'])) exm_done($back, '!The form had expired. Please try again.');
    $act = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($act) {
            case 'create_slots':
                $times = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string)($_POST['times'] ?? '')))));
                $times = array_map(function ($t) {
                    return preg_match('/^\d:\d\d$/', $t) ? '0' . $t : $t;
                }, $times);
                $wd = array_map('intval', (array)($_POST['weekdays'] ?? []));
                $cap = max(1, min(500, (int)($_POST['capacity'] ?? exam_cfg('slot_capacity', 50))));
                if (!$times || !$wd) exm_done('slots', '!Choose at least one weekday and one time (e.g. 10:00, 15:00).');
                $n = exam_create_slots($conn, (string)$_POST['from'], (string)$_POST['to'], $times, $wd, $cap);
                exm_done('slots', $n . ' new slot(s) created. Slots that already existed or are in the past were skipped.');

            case 'slot_status':
                ex_exec($conn, 'UPDATE exam_slots SET status = ? WHERE id = ?', 'si', [($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active', $id]);
                exm_done('slots', 'Slot updated.');

            case 'slot_capacity':
                $cap = max(1, min(500, (int)($_POST['capacity'] ?? 50)));
                $n = ex_exec($conn, 'UPDATE exam_slots SET capacity = ? WHERE id = ? AND booked <= ?', 'iii', [$cap, $id, $cap]);
                exm_done('slots', $n ? 'Capacity changed.' : '!Capacity cannot be lower than the seats already booked.');

            case 'slot_delete':
                $n = ex_exec($conn, 'DELETE FROM exam_slots WHERE id = ? AND booked = 0', 'i', [$id]);
                exm_done('slots', $n ? 'Slot deleted.' : '!Only slots without bookings can be deleted. Switch it off instead.');

            case 'booking_cancel':
                $b = ex_row($conn, "SELECT * FROM exam_bookings WHERE id = ? AND status = 'booked'", 'i', [$id]);
                if ($b) {
                    mysqli_begin_transaction($conn);
                    ex_exec($conn, "UPDATE exam_bookings SET status = 'cancelled', updated_at = ? WHERE id = ?", 'si', [exam_now(), $id]);
                    ex_exec($conn, 'UPDATE exam_slots SET booked = GREATEST(booked, 1) - 1 WHERE id = ?', 'i', [(int)$b['slot_id']]);
                    mysqli_commit($conn);
                }
                exm_done('bookings', 'Booking cancelled and the seat freed.');

            case 'q_save':
                $sec = (string)($_POST['section'] ?? '');
                $grp = (string)($_POST['exam_group'] ?? 'both');
                $ans = (string)($_POST['answer'] ?? '');
                $f = [];
                foreach (['question', 'opt_a', 'opt_b', 'opt_c', 'opt_d', 'passage'] as $k) $f[$k] = trim((string)($_POST[$k] ?? ''));
                if (!isset($exSections[$sec]) || !isset($exGroupsLbl[$grp]) || !in_array($ans, ['a', 'b', 'c', 'd'], true)
                        || $f['question'] === '' || $f['opt_a'] === '' || $f['opt_b'] === '' || $f['opt_c'] === '' || $f['opt_d'] === '') {
                    exm_done('questions', '!Fill in the question, all four options and the correct answer.', $id ? '&edit=' . $id : '');
                }
                $st = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                $passage = $f['passage'] === '' ? null : $f['passage'];
                if ($id) {
                    ex_exec($conn, 'UPDATE exam_questions
                    SET section=?, exam_group=?, passage=?, question=?, opt_a=?, opt_b=?, opt_c=?, opt_d=?, answer=?, status=?
                    WHERE id=?', 'ssssssssssi',
                        [$sec, $grp, $passage, $f['question'], $f['opt_a'], $f['opt_b'], $f['opt_c'], $f['opt_d'], $ans, $st, $id]);
                    exm_done('questions', 'Question saved.', '&section=' . $sec);
                }
                ex_exec($conn, 'INSERT INTO exam_questions (section, exam_group, passage, question, opt_a, opt_b, opt_c, opt_d, answer, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', 'sssssssssss',
                    [$sec, $grp, $passage, $f['question'], $f['opt_a'], $f['opt_b'], $f['opt_c'], $f['opt_d'], $ans, $st, exam_now()]);
                exm_done('questions', 'Question added.', '&section=' . $sec);

            case 'q_status':
                ex_exec($conn, 'UPDATE exam_questions SET status = ? WHERE id = ?', 'si', [($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active', $id]);
                exm_done('questions', 'Question updated.', '&section=' . preg_replace('/[^a-z]/', '', (string)($_POST['section'] ?? '')));

            case 'acceptance':
                $a = ex_row($conn, 'SELECT * FROM exam_attempts WHERE id = ? AND submitted_at IS NOT NULL', 'i', [$id]);
                if (!$a) exm_done('results', '!Exam not found or not finished.');
                $doc = exam_issue_document($conn, $a, 'acceptance');
                $ok = exam_mail_acceptance($conn, $a, $doc);
                exm_done('results', 'Letter of acceptance ' . $doc['doc_no'] . ' issued' . ($ok ? ' and emailed.' : ', but the email could not be sent (check SMTP settings).'), '&attempt=' . $id);

            case 'resend':
                $a = ex_row($conn, 'SELECT * FROM exam_attempts WHERE id = ? AND submitted_at IS NOT NULL', 'i', [$id]);
                if (!$a) exm_done('results', '!Exam not found or not finished.');
                $doc = exam_issue_document($conn, $a, 'certificate');
                $ok = exam_mail_result($conn, $a, $doc);
                exm_done('results', $ok ? 'Result email with certificate sent again.' : '!The email could not be sent (check SMTP settings).', '&attempt=' . $id);

            case 'revoke':
                $doc = ex_row($conn, 'SELECT * FROM exam_documents WHERE id = ?', 'i', [$id]);
                if ($doc) ex_exec($conn, 'UPDATE exam_documents SET revoked = 1 - revoked WHERE id = ?', 'i', [$id]);
                exm_done('results', $doc && !$doc['revoked'] ? 'Document withdrawn: the verification page now shows it as withdrawn.' : 'Document is valid again.', '&attempt=' . (int)($doc['attempt_id'] ?? 0));

            case 'retake':
                $a = ex_row($conn, 'SELECT * FROM exam_attempts WHERE id = ?', 'i', [$id]);
                if ($a) {
                    mysqli_begin_transaction($conn);
                    ex_exec($conn, 'DELETE FROM exam_documents WHERE attempt_id = ?', 'i', [$id]);
                    ex_exec($conn, 'DELETE FROM exam_attempts WHERE id = ?', 'i', [$id]);
                    $b = ex_row($conn, "SELECT * FROM exam_bookings WHERE passport = ? AND status IN ('booked','done')", 's', [$a['passport']]);
                    if ($b) {
                        ex_exec($conn, "UPDATE exam_bookings
                        SET status = 'cancelled', reschedules = 0, updated_at = ?
                        WHERE id = ?", 'si', [exam_now(), (int)$b['id']]);
                        ex_exec($conn, 'UPDATE exam_slots SET booked = GREATEST(booked, 1) - 1 WHERE id = ?', 'i', [(int)$b['slot_id']]);
                    }
                    mysqli_commit($conn);
                }
                exm_done('results', 'Exam reset. The applicant can book a new slot and take the exam again.');
        }
    } catch (Throwable $e) {
        error_log('[exam admin] ' . $e->getMessage());
        exm_done($back, '!Error: ' . $e->getMessage());
    }
    exm_done($back, '!Unknown action.');
}
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Entrance Exam - Admin Panel</title>
        <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
        <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
        <link rel="stylesheet" href="css/style.css">
        <link rel="shortcut icon" href="images/fav.png" />
        <link rel="stylesheet" href="assets/css/all.min.css">

        <style>
            /* =========================
       NEXORA PORTAL ADMIN LISTS
    ========================= */
            .ap {
                --ap-accent: #4b49ac;
                --ap-ink: #1f2430;
                --ap-muted: #6b7280;
                --ap-line: #e4e7ee;
                --ap-soft: #f6f7fb;
                --ap-ok: #11845b;
                --ap-ok-bg: #e7f6ef;
                --ap-warn: #9a6200;
                --ap-warn-bg: #fff4dc;
                --ap-bad: #b42318;
                --ap-bad-bg: #fdecea;
                color: var(--ap-ink);
            }

            .ap * {
                box-sizing: border-box;
            }

            .ap-top {
                display: flex;
                flex-wrap: wrap;
                align-items: flex-end;
                justify-content: space-between;
                gap: 12px 20px;
                margin-bottom: 20px;
            }

            .ap-top h3 {
                margin: 0;
                font-size: 22px;
                font-weight: 600;
            }

            .ap-top p {
                margin: 4px 0 0;
                color: var(--ap-muted);
                font-size: 13px;
            }

            .ap-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }

            .ap-btn {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                padding: 8px 14px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                background: #fff;
                color: var(--ap-ink);
                font-size: 13px;
                font-weight: 500;
                line-height: 1.3;
                text-decoration: none;
                cursor: pointer;
                white-space: nowrap;
            }

            .ap-btn:hover {
                border-color: var(--ap-accent);
                color: var(--ap-accent);
                text-decoration: none;
            }

            .ap-btn.primary {
                background: var(--ap-accent);
                border-color: var(--ap-accent);
                color: #fff;
            }

            .ap-btn.primary:hover {
                filter: brightness(1.1);
                color: #fff;
            }

            .ap-btn.sm {
                padding: 5px 10px;
                font-size: 12px;
            }

            .ap-btn[aria-disabled="true"] {
                opacity: .45;
                pointer-events: none;
            }

            .ap-stats {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
                gap: 14px;
                margin-bottom: 20px;
            }

            .ap-stat {
                background: #fff;
                border: 1px solid var(--ap-line);
                border-radius: 10px;
                padding: 16px 18px;
            }

            .ap-stat span {
                display: block;
                font-size: 12px;
                color: var(--ap-muted);
                text-transform: uppercase;
                letter-spacing: .04em;
            }

            .ap-stat b {
                display: block;
                margin-top: 6px;
                font-size: 24px;
                font-weight: 600;
                font-variant-numeric: tabular-nums;
            }

            .ap-stat small {
                display: block;
                margin-top: 2px;
                font-size: 12px;
                color: var(--ap-muted);
            }

            .ap-card {
                background: #fff;
                border: 1px solid var(--ap-line);
                border-radius: 10px;
                margin-bottom: 20px;
            }

            .ap-card > h4 {
                margin: 0;
                padding: 14px 18px;
                border-bottom: 1px solid var(--ap-line);
                font-size: 15px;
                font-weight: 600;
            }

            .ap-filters {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                align-items: flex-end;
                padding: 16px 18px;
            }

            .ap-filters label {
                display: flex;
                flex-direction: column;
                gap: 4px;
                margin: 0;
                font-size: 12px;
                color: var(--ap-muted);
            }

            .ap-filters input,
            .ap-filters select {
                height: 36px;
                min-width: 150px;
                padding: 6px 10px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                background: #fff;
                color: var(--ap-ink);
                font-size: 13px;
            }

            .ap-filters .grow {
                flex: 1 1 220px;
            }

            .ap-filters .grow input {
                width: 100%;
            }

            .ap-table-wrap {
                overflow-x: auto;
            }

            .ap-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13px;
            }

            .ap-table th {
                text-align: left;
                font-weight: 600;
                font-size: 12px;
                color: var(--ap-muted);
                text-transform: uppercase;
                letter-spacing: .03em;
                padding: 10px 14px;
                background: var(--ap-soft);
                border-bottom: 1px solid var(--ap-line);
                white-space: nowrap;
            }

            .ap-table td {
                padding: 12px 14px;
                border-bottom: 1px solid var(--ap-line);
                vertical-align: top;
            }

            .ap-table tr:last-child td {
                border-bottom: 0;
            }

            .ap-table tbody tr:hover td {
                background: #fafbfe;
            }

            .ap-table .num {
                text-align: right;
                font-variant-numeric: tabular-nums;
                white-space: nowrap;
            }

            .ap-table small {
                display: block;
                margin-top: 2px;
                color: var(--ap-muted);
                font-size: 12px;
            }

            .ap-table .nowrap {
                white-space: nowrap;
            }

            .ap-table td > a {
                color: inherit;
                text-decoration: none;
            }

            .ap-table td > a:hover {
                color: var(--ap-accent);
            }

            .ap-mono {
                font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
                font-size: 12.5px;
            }

            .ap-badge {
                display: inline-block;
                padding: 3px 9px;
                border-radius: 999px;
                font-size: 11.5px;
                font-weight: 600;
                white-space: nowrap;
                background: var(--ap-soft);
                color: var(--ap-muted);
            }

            .ap-badge.ok {
                background: var(--ap-ok-bg);
                color: var(--ap-ok);
            }

            .ap-badge.warn {
                background: var(--ap-warn-bg);
                color: var(--ap-warn);
            }

            .ap-badge.bad {
                background: var(--ap-bad-bg);
                color: var(--ap-bad);
            }

            .ap-badge.level {
                background: #eceafd;
                color: var(--ap-accent);
            }

            .ap-empty {
                padding: 40px 18px;
                text-align: center;
                color: var(--ap-muted);
            }

            .ap-alert {
                padding: 14px 18px;
                border-radius: 8px;
                margin-bottom: 20px;
                background: var(--ap-warn-bg);
                color: var(--ap-warn);
                border: 1px solid #f3dca8;
            }

            .ap-pager {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 12px 18px;
                border-top: 1px solid var(--ap-line);
                font-size: 13px;
                color: var(--ap-muted);
            }

            .ap-pager nav {
                display: flex;
                gap: 4px;
                flex-wrap: wrap;
            }

            .ap-pager a,
            .ap-pager span.cur {
                min-width: 32px;
                padding: 5px 9px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                text-align: center;
                color: var(--ap-ink);
                text-decoration: none;
            }

            .ap-pager span.cur {
                background: var(--ap-accent);
                border-color: var(--ap-accent);
                color: #fff;
            }

            .ap-pager a:hover {
                border-color: var(--ap-accent);
                color: var(--ap-accent);
            }

            .ap-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
                gap: 20px;
                align-items: start;
            }

            .ap-grid .ap-card {
                margin-bottom: 0;
            }

            .ap-dl {
                margin: 0;
                padding: 6px 18px 12px;
            }

            .ap-dl div {
                display: grid;
                grid-template-columns: 42% 58%;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed var(--ap-line);
                font-size: 13px;
            }

            .ap-dl div:last-child {
                border-bottom: 0;
            }

            .ap-dl dt {
                color: var(--ap-muted);
                font-weight: 400;
            }

            .ap-dl dd {
                margin: 0;
                word-break: break-word;
            }

            .ap-dl dd.empty {
                color: #b0b5c0;
            }

            .ap-docs {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
                gap: 14px;
                padding: 18px;
            }

            .ap-doc {
                border: 1px solid var(--ap-line);
                border-radius: 8px;
                padding: 14px;
                display: flex;
                flex-direction: column;
                gap: 10px;
                background: #fff;
            }

            .ap-doc.missing {
                background: var(--ap-soft);
                border-style: dashed;
            }

            .ap-doc h5 {
                margin: 0;
                font-size: 13.5px;
                font-weight: 600;
                line-height: 1.35;
            }

            .ap-doc .meta {
                font-size: 12px;
                color: var(--ap-muted);
                word-break: break-all;
            }

            .ap-doc .meta b {
                color: var(--ap-ink);
                font-weight: 500;
            }

            .ap-doc .row-btns {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-top: auto;
            }

            .ap-head {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                gap: 14px;
                align-items: flex-start;
                margin-bottom: 20px;
            }

            .ap-head h3 {
                margin: 6px 0 4px;
                font-size: 22px;
                font-weight: 600;
            }

            .ap-head p {
                margin: 0;
                color: var(--ap-muted);
                font-size: 13px;
            }

            .ap-back {
                font-size: 13px;
                color: var(--ap-muted);
                text-decoration: none;
            }

            .ap-back:hover {
                color: var(--ap-accent);
            }

            .ap-viewer {
                position: fixed;
                inset: 0;
                z-index: 2000;
                background: rgba(15, 18, 30, .62);
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 24px;
            }

            .ap-viewer[hidden] {
                display: none;
            }

            .ap-viewer-card {
                width: min(1000px, 100%);
                height: min(88vh, 1100px);
                background: #fff;
                border-radius: 10px;
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }

            .ap-viewer-head {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 12px 16px;
                border-bottom: 1px solid var(--ap-line);
            }

            .ap-viewer-head .t {
                flex: 1;
                min-width: 0;
            }

            .ap-viewer-head .t b {
                display: block;
                font-size: 14px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .ap-viewer-head .t small {
                color: var(--ap-muted);
                font-size: 12px;
            }

            .ap-viewer-body {
                flex: 1;
                background: #eef0f5;
                display: flex;
                align-items: center;
                justify-content: center;
                overflow: auto;
            }

            .ap-viewer-body iframe {
                width: 100%;
                height: 100%;
                border: 0;
                background: #fff;
            }

            .ap-viewer-body img {
                max-width: 100%;
                max-height: 100%;
                object-fit: contain;
            }

            .ap-tabs {
                display: flex;
                gap: 4px;
                margin-bottom: 20px;
                border-bottom: 1px solid var(--ap-line);
            }

            .ap-tabs a {
                padding: 10px 18px;
                color: var(--ap-muted);
                text-decoration: none;
                font-weight: 500;
                border-bottom: 2px solid transparent;
                margin-bottom: -1px;
            }

            .ap-tabs a.on {
                color: var(--ap-accent);
                border-bottom-color: var(--ap-accent);
            }

            .ap-alert.ok {
                background: var(--ap-ok-bg);
                color: var(--ap-ok);
                border-color: #bfe6d3;
            }

            .ap-help {
                margin: 0;
                padding: 12px 18px 0;
                color: var(--ap-muted);
                font-size: 13px;
            }

            .ap-card > h4 + .ap-form-grid,
            .ap-card .ap-form-grid + h4 {
                margin-top: 0;
            }

            .ap-card .ap-form-grid + h4 {
                border-top: 1px solid var(--ap-line);
            }

            .ap-edit td {
                padding: 6px 8px;
                vertical-align: middle;
            }

            .ap-edit input[type=text],
            .ap-edit input[type=number],
            .ap-edit select {
                width: 100%;
                min-width: 120px;
                height: 34px;
                padding: 5px 8px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                font-size: 13px;
                background: #fff;
            }

            .ap-edit .ap-num {
                width: 64px;
                min-width: 64px;
            }

            .ap-edit .ap-new td {
                background: #fafbfe;
            }

            .ap-center {
                text-align: center;
            }

            .ap-form-foot {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 14px;
                padding: 14px 18px;
                border-top: 1px solid var(--ap-line);
                font-size: 12px;
                color: var(--ap-muted);
            }

            .ap-form-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
                gap: 16px 20px;
                padding: 16px 18px;
            }

            .ap-form-grid > label,
            .ap-upload {
                display: flex;
                flex-direction: column;
                gap: 6px;
                margin: 0;
                font-size: 13px;
                font-weight: 500;
            }

            .ap-form-grid input[type=text],
            .ap-form-grid input[type=email],
            .ap-form-grid input[type=number],
            .ap-form-grid input[type=password] {
                height: 38px;
                padding: 6px 10px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                font-size: 13px;
                font-weight: 400;
            }

            .ap-form-grid small {
                color: var(--ap-muted);
                font-weight: 400;
                font-size: 12px;
            }

            .ap-checks {
                display: flex;
                flex-wrap: wrap;
                gap: 8px 18px;
                align-items: center;
                grid-column: 1 / -1;
                font-size: 13px;
            }

            .ap-checks small {
                flex-basis: 100%;
                color: var(--ap-muted);
                font-size: 12px;
            }

            .ap-check {
                display: inline-flex !important;
                flex-direction: row !important;
                align-items: center;
                gap: 6px;
                font-weight: 400 !important;
                margin: 0;
            }

            .ap-upload img {
                max-width: 220px;
                max-height: 90px;
                object-fit: contain;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                padding: 6px;
                background: var(--ap-soft);
            }

            .ap-subnav,
            .ap-groups {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-bottom: 16px;
            }

            .ap-groups {
                padding: 14px 18px 0;
                margin: 0;
            }

            .ap-subnav a,
            .ap-groups a {
                padding: 6px 12px;
                border: 1px solid var(--ap-line);
                border-radius: 999px;
                font-size: 12.5px;
                color: var(--ap-ink);
                text-decoration: none;
                background: #fff;
            }

            .ap-groups a.on,
            .ap-subnav a:hover,
            .ap-groups a:hover {
                background: var(--ap-accent);
                border-color: var(--ap-accent);
                color: #fff;
            }

            .ap-texts {
                padding: 6px 18px 12px;
            }

            .ap-text {
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 8px;
                padding: 12px 0;
                border-bottom: 1px dashed var(--ap-line);
            }

            .ap-text-key {
                grid-column: 1 / -1;
                color: var(--ap-muted);
            }

            .ap-text label {
                display: flex;
                flex-direction: column;
                gap: 3px;
                margin: 0;
                font-size: 11.5px;
                color: var(--ap-muted);
            }

            .ap-text textarea {
                width: 100%;
                padding: 6px 8px;
                border: 1px solid var(--ap-line);
                border-radius: 6px;
                font-size: 13px;
                color: var(--ap-ink);
                resize: vertical;
                min-height: 34px;
            }

            @media (max-width: 1100px) {
                .ap-text {
                    grid-template-columns: 1fr 1fr;
                }
            }

            @media (max-width: 600px) {
                .ap-dl div {
                    grid-template-columns: 1fr;
                    gap: 2px;
                }
            }

            .ap-filters select {
                height: 36px;
            }
        </style>

    </head>
    <body>
        <div class="container-scroller">
            <!-- Navbar -->
            <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
                <!-- Brand Logo -->
                <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                    <a class="navbar-brand brand-logo me-5" href="index.php">
                        <img src="images/nexora-logo.png" class="me-2" alt="logo" />
                    </a>
                    <a class="navbar-brand brand-logo-mini" href="index.php">
                        <img src="images/logo-mini.png" alt="logo" />
                    </a>
                </div>

                <!-- Navbar Menu -->
                <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                    <!-- Sidebar Toggle -->
                    <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                        <span class="fa-solid fa-bars"></span>
                    </button>

                    <!-- Right Navbar -->
                    <ul class="navbar-nav navbar-nav-right">
                        <!-- Profile Dropdown -->
                        <li class="nav-item nav-profile dropdown">
                            <div class="dropdown-menu dropdown-menu-right navbar-dropdown"
                                aria-labelledby="profileDropdown">
                            </div>
                        </li>
                    </ul>

                    <!-- Mobile Menu Toggle -->
                    <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center"
                        type="button"
                        data-toggle="offcanvas">
                        <span class="fa-solid fa-bars"></span>
                    </button>
                </div>
            </nav>
            <!-- End Navbar -->

            <!-- Page Body Wrapper -->
            <div class="container-fluid page-body-wrapper">
                <!-- Sidebar -->
                <?php include __DIR__ . '/partials/sidebar.php'; ?>

                <div class="main-panel">
                    <div class="content-wrapper">
                        <div class="ap">
                            <div class="ap-top">
                                <div>
                                    <h3>Entrance Exam</h3>
                                    <p>Online admission test for bachelor applicants: slots, bookings, questions and results.</p>
                                </div>
                                <div class="ap-actions">
                                    <a class="ap-btn" href="../portal/exam.php" target="_blank" rel="noopener">Student exam page</a>
                                    <a class="ap-btn" href="../verify.php" target="_blank" rel="noopener">Verification page</a>
                                </div>
                            </div>
                            <nav class="ap-tabs">
                                <?php foreach (['overview' => 'Overview', 'slots' => 'Slots', 'bookings' => 'Bookings', 'questions' => 'Questions', 'results' => 'Results'] as $k => $l): ?>
                                <a href="<?= $exPage ?>?tab=<?= $k ?>"<?= $exTab === $k ? ' class="on"' : '' ?>>
                                    <?= $l ?></a>
                                <?php endforeach; ?>
                            </nav>
                            <?= exm_flash() ?>

                            <?php if (!$exReady): ?>
                            <div class="ap-alert">The exam tables are missing. Import <b>database/entrance_exam.sql</b> into the database <b>university_management_system</b> (phpMyAdmin &gt; Import), then reload this page.</div>

                            <?php elseif ($exTab === 'overview'):
                                $exNow = exam_now();
                                
                                $st = ex_row($conn, "SELECT
                                    (SELECT COUNT(*) FROM exam_slots WHERE status='Active' AND slot_start > '$exNow') AS slots,
                                    (SELECT COALESCE(SUM(capacity - booked),0) FROM exam_slots WHERE status='Active' AND slot_start > '$exNow') AS seats,
                                    (SELECT COUNT(*) FROM exam_bookings WHERE status='booked') AS booked,
                                    (SELECT COUNT(*) FROM exam_attempts WHERE submitted_at IS NULL) AS running,
                                    (SELECT COUNT(*) FROM exam_attempts WHERE result='eligible') AS eligible,
                                    (SELECT COUNT(*) FROM exam_attempts WHERE result='waiting') AS waiting,
                                    (SELECT COUNT(*) FROM exam_attempts WHERE result='not_eligible') AS noel,
                                    (SELECT COUNT(*) FROM exam_questions WHERE status='Active') AS qs");
                                $next = ex_rows($conn, "SELECT *
                                    FROM exam_slots
                                    WHERE status='Active' AND slot_start > ? AND booked > 0
                                    ORDER BY slot_start
                                    LIMIT 8", 's', [$exNow]);
                            ?>
                            <div class="ap-stats">
                                <div class="ap-stat">
                                    <span>Upcoming slots</span><b>
                                    <?= (int)$st['slots'] ?></b>
                                    <small><?= (int)$st['seats'] ?> free seats</small>
                                </div>
                                <div class="ap-stat">
                                    <span>Booked (waiting to sit)</span><b>
                                    <?= (int)$st['booked'] ?></b>
                                    <small><?= (int)$st['running'] ?> taking the exam now</small>
                                </div>
                                <div class="ap-stat">
                                    <span>Eligible (40-50)</span>
                                    <b style="color:var(--ap-ok)"><?= (int)$st['eligible'] ?></b>
                                </div>
                                <div class="ap-stat">
                                    <span>Waiting list (35-39)</span>
                                    <b style="color:var(--ap-warn)"><?= (int)$st['waiting'] ?></b>
                                </div>
                                <div class="ap-stat">
                                    <span>Not eligible</span>
                                    <b style="color:var(--ap-bad)"><?= (int)$st['noel'] ?></b>
                                </div>
                                <div class="ap-stat">
                                    <span>Active questions</span><b><?= (int)$st['qs'] ?></b>
                                </div>
                            </div>
                            <?php if (exam_cfg('demo_mode')): ?><div class="ap-alert"><b>Demo mode is on</b> (includes/exam/config.php): students can start the exam at any time after booking. Turn it off on the real website.</div><?php endif; ?>
                            <div class="ap-card">
                                <h4>Next exams with bookings</h4>
                                <?php if (!$next): ?>
                                    <div class="ap-empty">No upcoming exam has bookings yet.</div>
                                <?php else: ?>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>Date and time</th>
                                                <th class="num">Booked</th>
                                                <th>Video link</th>
                                                <th>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($next as $s): ?>
                                            <tr>
                                                <td class="nowrap"><?= exm_e(date('D, j M Y g:i A', strtotime($s['slot_start']))) ?></td>
                                                <td class="num"><?= (int)$s['booked'] ?> / <?= (int)$s['capacity'] ?></td>
                                                <td>
                                                    <a href="<?= exm_e($s['meet_link']) ?>" target="_blank" rel="noopener"><?= exm_e($s['meet_link']) ?></a>
                                                </td>
                                                <td>
                                                    <a class="ap-btn sm" href="<?= $exPage ?>?tab=bookings&slot=<?= (int)$s['id'] ?>">Students</a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                            </div>
                            <div class="ap-card">
                                <h4>How it works</h4>
                                <p class="ap-help" style="padding-bottom:16px">1. Create slots (Slots tab). 2. A bachelor applicant who has paid registers the face, books a slot (max <?= (int)exam_cfg('slot_capacity') ?> per slot) and gets an email with the video link.
                                    3. Reminder emails go out 24 h and 1 h before (cron/exam-cron.php). 4. On the day the applicant verifies the face and takes the exam (<?= (int)exam_cfg('duration_minutes') ?> min, <?= (int)exam_cfg('total_marks') ?> marks).
                                    5. The score, the PDF certificate and the email are made automatically. 6. In Results you issue the letter of acceptance. Rules and times: includes/exam/config.php.</p>
                            </div>

                            <?php elseif ($exTab === 'slots'):
                                $showPast = !empty($_GET['past']);
                                $slots = ex_rows($conn, 'SELECT * FROM exam_slots WHERE slot_start ' . ($showPast ? '<' : '>=') . ' ? ORDER BY slot_start ' . ($showPast ? 'DESC' : 'ASC') . ' LIMIT 300', 's', [exam_now()]);
                            ?>
                            <form class="ap-card" method="post" action="<?= $exPage ?>?tab=slots"><?= exm_field() ?>
                            <input type="hidden" name="action" value="create_slots">
                                <h4>Create slots</h4>
                                <div class="ap-form-grid">
                                    <label>From date<input type="date" name="from" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required style="height:38px;padding:6px 10px;border:1px solid var(--ap-line);border-radius:6px">
                                    </label>
                                    
                                    <label>To date<input type="date" name="to" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" required style="height:38px;padding:6px 10px;border:1px solid var(--ap-line);border-radius:6px">
                                    </label>
                                    
                                    <label>Times (24 h, comma separated)<input type="text" name="times" value="10:00, 15:00" required>
                                        <small>Bangladesh time, e.g. 09:30, 14:00, 19:00</small>
                                    </label>
                                    
                                    <label>Seats per slot<input type="number" name="capacity" min="1" max="500" value="<?= (int)exam_cfg('slot_capacity', 50) ?>" required>
                                    </label>
                                    <div class="ap-checks">
                                        <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $i => $d): ?>
                                            <label class="ap-check">
                                                <input type="checkbox" name="weekdays[]" value="<?= $i ?>"<?= $i === 5 ? '' : ' checked' ?>> <?= $d ?>
                                            </label>
                                        <?php endforeach; ?>
                                        
                                        <small>One slot is made for every chosen weekday and time. Each slot gets its own free Jitsi video link.</small>
                                    </div>
                                </div>
                                <div class="ap-form-foot">
                                    <button class="ap-btn primary" type="submit">Create slots</button>
                                </div>
                            </form>
                            <div class="ap-card">
                                <h4>
                                    <?= $showPast ? 'Past slots' : 'Upcoming slots' ?> <a class="ap-btn sm" style="float:right" href="<?= $exPage ?>?tab=slots<?= $showPast ? '' : '&past=1' ?>"><?= $showPast ? 'Show upcoming' : 'Show past' ?></a>
                                </h4>
                                <?php if (!$slots): ?>
                                    <div class="ap-empty">No slots.</div>
                                <?php else: ?>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>Date and time</th>
                                                <th class="num">Booked</th>
                                                <th>Seats</th>
                                                <th>Status</th>
                                                <th>Video link</th>
                                                <th>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($slots as $s): ?>
                                            <tr>
                                                <td class="nowrap">
                                                    <b><?= exm_e(date('D, j M Y', strtotime($s['slot_start']))) ?></b>
                                                    <small><?= exm_e(date('g:i A', strtotime($s['slot_start']))) ?></small>
                                                </td>
                                                <td class="num">
                                                    <a href="<?= $exPage ?>?tab=bookings&slot=<?= (int)$s['id'] ?>"><?= (int)$s['booked'] ?> / <?= (int)$s['capacity'] ?></a>
                                                </td>
                                                <td>
                                                    <form method="post" action="<?= $exPage ?>?tab=slots" style="display:flex;gap:6px"><?= exm_field() ?>
                                                        <input type="hidden" name="action" value="slot_capacity">
                                                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                                        <input type="number" name="capacity" value="<?= (int)$s['capacity'] ?>" min="<?= max(1, (int)$s['booked']) ?>" max="500" style="width:70px;height:30px;border:1px solid var(--ap-line);border-radius:6px;padding:2px 6px">
                                                        <button class="ap-btn sm">Set</button>
                                                    </form>
                                                </td>
                                                <td>
                                                    <span class="ap-badge <?= $s['status'] === 'Active' ? 'ok' : '' ?>"><?= exm_e($s['status']) ?></span>
                                                </td>
                                                <td>
                                                    <a class="ap-mono" href="<?= exm_e($s['meet_link']) ?>" target="_blank" rel="noopener"><?= exm_e(substr($s['meet_link'], 0, 60)) ?></a>
                                                </td>
                                                <td class="nowrap">
                                                    <form method="post" action="<?= $exPage ?>?tab=slots" style="display:inline">
                                                        <?= exm_field() ?>
                                                        <input type="hidden" name="action" value="slot_status">
                                                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                                        <input type="hidden" name="status" value="<?= $s['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                        <button class="ap-btn sm"><?= $s['status'] === 'Active' ? 'Switch off' : 'Switch on' ?></button>
                                                    </form>
                                                    <?php if (!(int)$s['booked']): ?>
                                                        <form method="post" action="<?= $exPage ?>?tab=slots" style="display:inline" onsubmit="return confirm('Delete this slot?')"><?= exm_field() ?>
                                                            <input type="hidden" name="action" value="slot_delete">
                                                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                                            <button class="ap-btn sm">Delete</button>
                                                        </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php elseif ($exTab === 'bookings'):
                                $slotF = (int)($_GET['slot'] ?? 0);
                                $q = trim((string)($_GET['q'] ?? ''));
                                $sql = "SELECT b.*, s.slot_start, s.capacity, s.booked AS slot_booked, u.full_name, u.email, a.program FROM exam_bookings b JOIN exam_slots s ON s.id = b.slot_id
                                    LEFT JOIN portal_users u ON u.passport = b.passport LEFT JOIN portal_applications a ON a.passport = b.passport WHERE 1";
                                $types = '';
                                $par = [];
                                if ($slotF) {
                                    $sql .= ' AND b.slot_id = ?';
                                    $types .= 'i';
                                    $par[] = $slotF;
                                }
                                if ($q !== '') {
                                    $sql .= ' AND (b.passport LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
                                    $types .= 'sss';
                                    array_push($par, "%$q%", "%$q%", "%$q%");
                                }
                                $sql .= " ORDER BY b.status = 'booked' DESC, s.slot_start LIMIT 500";
                                $rows = ex_rows($conn, $sql, $types, $par);
                            ?>
                            <form class="ap-card ap-filters" method="get" action="<?= $exPage ?>">
                                <input type="hidden" name="tab" value="bookings">
                                <?php if ($slotF): ?>
                                    <input type="hidden" name="slot" value="<?= $slotF ?>">
                                <?php endif; ?>

                                <label class="grow">Search
                                    <input type="text" name="q" value="<?= exm_e($q) ?>" placeholder="Name, passport or email">
                                </label>

                                <button class="ap-btn primary">Search</button>

                                <?php if ($slotF || $q !== ''): ?>
                                    <a class="ap-btn" href="<?= $exPage ?>?tab=bookings">Show all</a>
                                <?php endif; ?>
                            </form>
                            <div class="ap-card">
                                <h4>Bookings (<?= count($rows) ?>)</h4>
                                <?php if (!$rows): ?>
                                    <div class="ap-empty">No bookings.</div>
                                <?php else: ?>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>Applicant</th>
                                                <th>Program</th>
                                                <th>Exam slot</th>
                                                <th>Status</th>
                                                <th class="num">Reschedules</th>
                                                <th>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($rows as $b): ?>
                                            <tr>
                                                <td>
                                                    <b><?= exm_e($b['full_name']) ?></b><small class="ap-mono"><?= exm_e($b['passport']) ?> &middot; <?= exm_e($b['email']) ?></small>
                                                </td>
                                                
                                                <td><?= exm_e($b['program']) ?></td>
                                                
                                                <td class="nowrap">
                                                    <?= exm_e(date('D, j M Y g:i A', strtotime($b['slot_start']))) ?>
                                                </td>
                                                
                                                <td>
                                                    <span class="ap-badge <?= $b['status'] === 'booked' ? 'level' : ($b['status'] === 'done' ? 'ok' : '') ?>">
                                                        <?= exm_e(ucfirst($b['status'])) ?></span>
                                                </td>
                                                
                                                <td class="num"><?= (int)$b['reschedules'] ?></td>
                                                
                                                <td>
                                                    <?php if ($b['status'] === 'booked'): ?>
                                                        <form method="post" action="<?= $exPage ?>?tab=bookings" onsubmit="return confirm('Cancel this booking and free the seat?')"><?= exm_field() ?>
                                                            <input type="hidden" name="action" value="booking_cancel">
                                                            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                                            <button class="ap-btn sm">Cancel</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                            </div>

                            <?php elseif ($exTab === 'questions'):
                                $secF = isset($exSections[$_GET['section'] ?? '']) ? $_GET['section'] : '';
                                $edit = isset($_GET['edit']) ? ex_row($conn, 'SELECT * FROM exam_questions WHERE id = ?', 'i', [(int)$_GET['edit']]) : null;
                                $counts = [];
                                foreach (ex_rows($conn, "SELECT section, exam_group, COUNT(*) n
                                    FROM exam_questions
                                    WHERE status='Active' GROUP BY section, exam_group") as $r) $counts[$r['section']][$r['exam_group']] = (int)$r['n'];
                                $qs = ex_rows($conn, 'SELECT * FROM exam_questions' . ($secF ? ' WHERE section = ?' : '') . ' ORDER BY section, status, id DESC LIMIT 500', $secF ? 's' : '', $secF ? [$secF] : []);
                                $need = [];
                                foreach (exam_cfg('groups') as $gk => $g) foreach ($g['sections'] as $sk => $n) $need[$sk][$gk] = $n;
                            ?>
                            <div class="ap-card"><h4>Question bank health</h4>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>Section</th>
                                                <th class="num">Engineering: active / needed</th>
                                                <th class="num">Law/Arts/Business: active / needed</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($exSections as $sk => $sn):
                                                $c = $counts[$sk] ?? [];
                                            ?>
                                            <tr>
                                                <td>
                                                    <a href="<?= $exPage ?>?tab=questions&section=<?= $sk ?>"><?= exm_e($sn) ?></a>
                                                </td>
                                                <?php foreach (['engineering', 'general'] as $gk):
                                                    $have = ($c['both'] ?? 0) + ($c[$gk] ?? 0);
                                                    $n = $need[$sk][$gk] ?? 0;
                                                ?>
                                                <td class="num">
                                                    <?php if ($n): ?>
                                                        <span class="ap-badge <?= $have >= $n * 2 ? 'ok' : ($have >= $n ? 'warn' : 'bad') ?>"><?= $have ?> / <?= $n ?></span>
                                                    <?php else: ?>-<?php endif; ?>
                                                </td>
                                                <?php endforeach; ?></tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="ap-help" style="padding-bottom:14px">Each exam picks random questions. Keep at least twice the needed number so students get different papers. Red = the exam cannot start.</p>
                            </div>

                            <form class="ap-card" method="post" action="<?= $exPage ?>?tab=questions" id="qform">
                                <?= exm_field() ?>

                                <input type="hidden" name="action" value="q_save">
                                <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">

                                <h4><?= $edit ? 'Edit question #' . (int)$edit['id'] : 'Add a question' ?></h4>

                                <div class="ap-form-grid">
                                    <label>Section
                                        <select name="section" style="height:38px;border:1px solid var(--ap-line);border-radius:6px">
                                            <?php foreach ($exSections as $k => $n): ?>
                                                <option value="<?= $k ?>"<?= ($edit['section'] ?? $secF) === $k ? ' selected' : '' ?>>
                                                    <?= exm_e($n) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label>For
                                        <select name="exam_group" style="height:38px;border:1px solid var(--ap-line);border-radius:6px">
                                            <?php foreach ($exGroupsLbl as $k => $n): ?>
                                                <option value="<?= $k ?>"<?= ($edit['exam_group'] ?? 'both') === $k ? ' selected' : '' ?>>
                                                    <?= exm_e($n) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label>Correct answer
                                        <select name="answer" style="height:38px;border:1px solid var(--ap-line);border-radius:6px">
                                            <?php foreach (['a', 'b', 'c', 'd'] as $k): ?>
                                                <option value="<?= $k ?>"<?= ($edit['answer'] ?? '') === $k ? ' selected' : '' ?>>
                                                    <?= strtoupper($k) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label>Status
                                        <select name="status" style="height:38px;border:1px solid var(--ap-line);border-radius:6px">
                                            <option>Active</option>
                                            <option<?= ($edit['status'] ?? '') === 'Inactive' ? ' selected' : '' ?>>Inactive</option>
                                        </select>
                                    </label>

                                    <label style="grid-column:1/-1">Question
                                        <textarea name="question" rows="2" required style="border:1px solid var(--ap-line);border-radius:6px;padding:8px"><?= exm_e($edit['question'] ?? '') ?></textarea>
                                    </label>

                                    <?php foreach (['a', 'b', 'c', 'd'] as $k): ?>
                                        <label>Option <?= strtoupper($k) ?>
                                            <input type="text" name="opt_<?= $k ?>" value="<?= exm_e($edit['opt_' . $k] ?? '') ?>" required maxlength="255">
                                        </label>
                                    <?php endforeach; ?>

                                    <label style="grid-column:1/-1">Reading passage (optional, English reading questions)
                                        <textarea name="passage" rows="3" style="border:1px solid var(--ap-line);border-radius:6px;padding:8px" placeholder="Questions with exactly the same passage are shown together under it."><?= exm_e($edit['passage'] ?? '') ?></textarea>
                                    </label>
                                </div>

                                <div class="ap-form-foot">
                                    <button class="ap-btn primary" type="submit"><?= $edit ? 'Save question' : 'Add question' ?></button>
                                    <?php if ($edit): ?>
                                        <a class="ap-btn" href="<?= $exPage ?>?tab=questions&section=<?= exm_e($edit['section']) ?>">Cancel</a>
                                    <?php endif; ?>
                                    <span>Changing a question does not change exams already taken.</span>
                                </div>
                            </form>

                            <div class="ap-card"><h4>Questions<?= $secF ? ': ' . exm_e($exSections[$secF]) : '' ?> (<?= count($qs) ?>)</h4>
                                <nav class="ap-groups"><a href="<?= $exPage ?>?tab=questions"<?= $secF ? '' : ' class="on"' ?>>All</a><?php foreach ($exSections as $k => $n): ?><a href="<?= $exPage ?>?tab=questions&section=<?= $k ?>"<?= $secF === $k ? ' class="on"' : '' ?>><?= exm_e($n) ?></a><?php endforeach; ?></nav>
                                <div class="ap-table-wrap" style="margin-top:12px">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Question</th>
                                                <th>Answer</th>
                                                <th>Section / for</th>
                                                <th>Status</th>
                                                <th>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($qs as $q): ?>
                                            <tr><td class="ap-mono"><?= (int)$q['id'] ?></td>
                                                <td><?= exm_e($q['question']) ?><?php if ($q['passage']): ?><small>With reading passage</small><?php endif; ?><small>A. <?= exm_e($q['opt_a']) ?> &middot; B. <?= exm_e($q['opt_b']) ?> &middot; C. <?= exm_e($q['opt_c']) ?> &middot; D. <?= exm_e($q['opt_d']) ?></small></td>
                                                <td><b><?= strtoupper(exm_e($q['answer'])) ?></b></td>
                                                <td class="nowrap"><?= exm_e($exSections[$q['section']] ?? $q['section']) ?><small><?= exm_e($exGroupsLbl[$q['exam_group']] ?? '') ?></small></td>
                                                <td><span class="ap-badge <?= $q['status'] === 'Active' ? 'ok' : '' ?>"><?= exm_e($q['status']) ?></span></td>
                                                <td class="nowrap"><a class="ap-btn sm" href="<?= $exPage ?>?tab=questions&edit=<?= (int)$q['id'] ?>#qform">Edit</a>
                                                    <form method="post" action="<?= $exPage ?>?tab=questions" style="display:inline"><?= exm_field() ?><input type="hidden" name="action" value="q_status"><input type="hidden" name="id" value="<?= (int)$q['id'] ?>"><input type="hidden" name="section" value="<?= exm_e($secF) ?>">
                                                        <input type="hidden" name="status" value="<?= $q['status'] === 'Active' ? 'Inactive' : 'Active' ?>"><button class="ap-btn sm"><?= $q['status'] === 'Active' ? 'Switch off' : 'Switch on' ?></button></form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?></tbody></table></div>
                            </div>

                            <?php elseif ($exTab === 'results' && isset($_GET['attempt'])):
                                $a = ex_row($conn, 'SELECT a.*, u.full_name, u.email, p.intake, p.nationality
                                    FROM exam_attempts a
                                    LEFT
                                    JOIN portal_users u ON u.passport = a.passport
                                    LEFT
                                    JOIN portal_applications p ON p.passport = a.passport
                                    WHERE a.id = ?', 'i', [(int)$_GET['attempt']]);
                                if (!$a):
                            ?><div class="ap-alert">Exam not found.</div><?php else:
                            $docs = ex_rows($conn, 'SELECT * FROM exam_documents WHERE attempt_id = ? ORDER BY kind', 'i', [(int)$a['id']]);
                            $events = ex_rows($conn, 'SELECT * FROM exam_events WHERE attempt_id = ? ORDER BY id', 'i', [(int)$a['id']]);
                            $checks = ex_rows($conn, "SELECT * FROM exam_face_checks WHERE passport = ? AND (attempt_id = ? OR kind = 'pre_exam') ORDER BY id DESC LIMIT 40", 'si', [$a['passport'], (int)$a['id']]);
                            $face = ex_row($conn, 'SELECT * FROM exam_faces WHERE passport = ?', 's', [$a['passport']]);
                            ?>
                            <div class="ap-head"><div><a class="ap-back" href="<?= $exPage ?>?tab=results">&larr; All results</a><h3><?= exm_e($a['full_name']) ?></h3>
                                    <p><span class="ap-mono"><?= exm_e($a['passport']) ?></span> &middot; <?= exm_e($a['email']) ?> &middot; <?= exm_e($a['program']) ?> &middot; <?= exm_e($a['intake']) ?></p>
                                </div>
                                <div class="ap-actions">
                                    <?php if ($a['submitted_at']): ?>
                                    <form method="post" action="<?= $exPage ?>?tab=results" onsubmit="return confirm('<?= $a['result'] === 'eligible' ? '' : 'This applicant is NOT in the eligible group. ' ?>Issue the letter of acceptance and email it to the applicant?')"><?= exm_field() ?><input type="hidden" name="action" value="acceptance"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="ap-btn primary">Issue letter of acceptance</button></form>
                                    <form method="post" action="<?= $exPage ?>?tab=results"><?= exm_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="ap-btn">Resend result email</button></form>
                                    <?php endif; ?>
                                    <form method="post" action="<?= $exPage ?>?tab=results" onsubmit="return confirm('Delete this exam so the applicant can take it again? The score and documents will be removed.')"><?= exm_field() ?><input type="hidden" name="action" value="retake"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="ap-btn">Allow retake</button></form>
                            </div></div>
                            <div class="ap-grid">
                                <div class="ap-card"><h4>Result</h4><dl class="ap-dl">
                                        <div><dt>Score</dt><dd><b style="font-size:18px"><?= exm_score($a['score']) ?></b> / <?= (int)exam_cfg('total_marks') ?></dd></div>
                                        <div><dt>Result</dt><dd><?= exm_result_badge($a['result']) ?></dd></div>
                                        <?php foreach (json_decode((string)$a['section_scores'], true) ?: [] as $s): ?><div><dt><?= exm_e($s['name']) ?></dt><dd><?= (int)$s['correct'] ?> / <?= (int)$s['of'] ?></dd></div><?php endforeach; ?>
                                        <div><dt>Started</dt><dd><?= exm_e($a['started_at']) ?></dd></div>
                                        <div><dt>Submitted</dt><dd><?= exm_e($a['submitted_at'] ?: '-') ?><?= $a['auto_submitted'] ? ' (automatic)' : '' ?></dd></div>
                                        <div><dt>Warnings</dt><dd><?= (int)$a['violations'] ?></dd></div>
                                        <div><dt>IP address</dt><dd class="ap-mono"><?= exm_e($a['ip_address']) ?></dd></div></dl></div>
                                <div class="ap-card"><h4>Documents</h4><dl class="ap-dl">
                                        <?php if (!$docs): ?><div><dt>None yet</dt><dd></dd></div><?php endif; ?>
                                        <?php foreach ($docs as $d): ?><div><dt><?= $d['kind'] === 'acceptance' ? 'Letter of acceptance' : 'Result certificate' ?><br><span class="ap-mono"><?= exm_e($d['doc_no']) ?></span></dt>
                                            <dd><?= $d['revoked'] ? '<span class="ap-badge bad">Withdrawn</span> ' : '' ?><a class="ap-btn sm" href="<?= $exPage ?>?doc=<?= exm_e($d['doc_no']) ?>" target="_blank">PDF</a>
                                                <form method="post" action="<?= $exPage ?>?tab=results" style="display:inline"><?= exm_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="ap-btn sm"><?= $d['revoked'] ? 'Make valid' : 'Withdraw' ?></button></form>
                                                <small style="display:block;color:var(--ap-muted)">Emailed: <?= exm_e($d['emailed_at'] ?: 'no') ?></small></dd></div><?php endforeach; ?></dl></div>
                            </div>
                            <div class="ap-card" style="margin-top:20px"><h4>Face checks</h4>
                                <div class="ap-docs">
                                    <?php if ($face && $face['photo_path']): ?><div class="ap-doc"><h5>Registered face</h5><img src="<?= $exPage ?>?enrollphoto=<?= exm_e($a['passport']) ?>" alt="" style="width:100%;border-radius:6px"><div class="meta"><?= exm_e($face['enrolled_at']) ?></div></div><?php endif; ?>
                                    <?php foreach ($checks as $c): ?><div class="ap-doc<?= $c['passed'] ? '' : ' missing' ?>"><h5><?= $c['kind'] === 'pre_exam' ? 'Before exam' : 'During exam' ?> <span class="ap-badge <?= $c['passed'] ? 'ok' : 'bad' ?>"><?= $c['passed'] ? 'OK' : 'Problem' ?></span></h5>
                                        <?php if ($c['photo_path']): ?><img src="<?= $exPage ?>?photo=<?= (int)$c['id'] ?>" alt="" style="width:100%;border-radius:6px"><?php endif; ?>
                                        <div class="meta"><?= exm_e($c['created_at']) ?> &middot; faces: <b><?= (int)$c['faces'] ?></b><?= $c['distance'] !== null ? ' &middot; distance: <b>' . exm_e($c['distance']) . '</b>' : '' ?></div></div><?php endforeach; ?>
                                    <?php if (!$checks && !($face && $face['photo_path'])): ?><div class="ap-empty">No face checks (face check was switched off or no photo was saved).</div><?php endif; ?>
                                </div>
                                <p class="ap-help" style="padding-bottom:14px">Distance: 0 = same face; above <?= exm_e(exam_cfg('face.match_threshold')) ?> = probably another person.</p>
                            </div>
                            <div class="ap-card"><h4>Activity log</h4>
                                <?php if (!$events): ?><div class="ap-empty">No events.</div><?php else: ?>
                                <div class="ap-table-wrap"><table class="ap-table"><thead><tr><th>Time</th><th>Event</th><th>Detail</th></tr></thead><tbody>
                                            <?php foreach ($events as $ev):
                                                $bad = in_array($ev['event'], ['tab_hidden', 'fullscreen_exit', 'no_face', 'multi_face', 'face_mismatch', 'auto_submit', 'camera_off'], true);
                                            ?>
                                            <tr>
                                                <td class="nowrap"><?= exm_e($ev['created_at']) ?></td>
                                                <td><span class="ap-badge <?= $bad ? 'bad' : '' ?>"><?= exm_e(str_replace('_', ' ', $ev['event'])) ?></span></td>
                                                <td><?= exm_e($ev['detail']) ?></td>
                                            </tr>
                                            <?php endforeach; ?></tbody></table></div><?php endif; ?></div>
                            <?php endif; ?>

                            <?php elseif ($exTab === 'results'):
                                $rf = in_array($_GET['result'] ?? '', ['eligible', 'waiting', 'not_eligible', 'running'], true) ? $_GET['result'] : '';
                                $q = trim((string)($_GET['q'] ?? ''));
                                $sql = "SELECT a.*, u.full_name, u.email, (SELECT COUNT(*) FROM exam_documents d WHERE d.attempt_id = a.id AND d.kind = 'acceptance' AND d.revoked = 0) AS accepted
            FROM exam_attempts a LEFT JOIN portal_users u ON u.passport = a.passport WHERE 1";
                                $types = '';
                                $par = [];
                                if ($rf === 'running') $sql .= ' AND a.submitted_at IS NULL';
                                elseif ($rf) {
                                    $sql .= ' AND a.result = ?';
                                    $types .= 's';
                                    $par[] = $rf;
                                }
                                if ($q !== '') {
                                    $sql .= ' AND (a.passport LIKE ? OR u.full_name LIKE ? OR a.program LIKE ?)';
                                    $types .= 'sss';
                                    array_push($par, "%$q%", "%$q%", "%$q%");
                                }
                                $sql .= ' ORDER BY a.submitted_at IS NULL DESC, a.score DESC, a.submitted_at ASC LIMIT 500';
                                $rows = ex_rows($conn, $sql, $types, $par);
                            ?>
                            <form class="ap-card ap-filters" method="get" action="<?= $exPage ?>"><input type="hidden" name="tab" value="results">
                                <label class="grow">Search<input type="text" name="q" value="<?= exm_e($q) ?>" placeholder="Name, passport or program"></label>
                                <label>Result<select name="result"><option value="">All</option><?php foreach (['eligible' => 'Eligible', 'waiting' => 'Waiting list', 'not_eligible' => 'Not eligible', 'running' => 'In progress'] as $k => $l): ?><option value="<?= $k ?>"<?= $rf === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
                                <button class="ap-btn primary">Filter</button></form>
                            <div class="ap-card"><h4>Results - ranked by score (<?= count($rows) ?>)</h4>
                                <?php if (!$rows): ?><div class="ap-empty">No exams yet.</div><?php else: ?>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th class="num">Rank</th>
                                                <th>Applicant</th>
                                                <th>Program</th>
                                                <th class="num">Score</th>
                                                <th>Result</th>
                                                <th class="num">Warnings</th>
                                                <th>Submitted</th>
                                                <th>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $rank = 0; foreach ($rows as $r): if ($r['submitted_at']) $rank++; ?>
                                            <tr><td class="num"><?= $r['submitted_at'] ? $rank : '-' ?></td>
                                                <td><a href="<?= $exPage ?>?tab=results&attempt=<?= (int)$r['id'] ?>"><b><?= exm_e($r['full_name']) ?></b></a><small class="ap-mono"><?= exm_e($r['passport']) ?></small></td>
                                                <td><?= exm_e($r['program']) ?></td>
                                                <td class="num"><b><?= exm_score($r['score']) ?></b> / <?= (int)exam_cfg('total_marks') ?></td>
                                                <td><?= exm_result_badge($r['result']) ?><?= $r['accepted'] ? ' <span class="ap-badge level">Accepted</span>' : '' ?></td>
                                                <td class="num"><?= (int)$r['violations'] ? '<span class="ap-badge bad">' . (int)$r['violations'] . '</span>' : '0' ?></td>
                                                <td class="nowrap"><?= exm_e($r['submitted_at'] ? date('j M Y g:i A', strtotime($r['submitted_at'])) : 'In progress') ?><?= $r['auto_submitted'] ? '<small>automatic</small>' : '' ?></td>
                                                <td><a class="ap-btn sm" href="<?= $exPage ?>?tab=results&attempt=<?= (int)$r['id'] ?>">Open</a></td></tr>
                                            <?php endforeach; ?></tbody></table></div><?php endif; ?>
                            </div>
                            <?php endif; ?>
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
            document.addEventListener("DOMContentLoaded", function () {
                var link = document.querySelector('#sidebar a.nav-link[href="exam-manager.php"]');
                if (!link) return;
                link.classList.add("active");
                var box = link.closest(".collapse");
                if (box) {
                    box.classList.add("show");
                    var t = document.querySelector('#sidebar .menu-toggle[href="#' + box.id + '"]');
                    if (t) t.setAttribute("aria-expanded", "true");
                }
            });
        </script>

    </body>
</html>
