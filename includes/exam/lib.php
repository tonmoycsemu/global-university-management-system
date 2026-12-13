<?php

require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/pdf.php';

if (!isset($conn)) require dirname(__DIR__, 2) . '/admin/config.php';
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') session_start();

$GLOBALS['EXAM_CFG'] = require __DIR__ . '/config.php';
date_default_timezone_set(exam_cfg('timezone', 'Asia/Dhaka'));
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
mysqli_set_charset($conn, 'utf8mb4');

/* ---------------------------------------------------------------- settings */
function exam_cfg($key, $default = null)
{
    $c = $GLOBALS['EXAM_CFG'];
    foreach (explode('.', $key) as $k) {
        if (!is_array($c) || !array_key_exists($k, $c)) return $default;
        $c = $c[$k];
    }
    return $c;
}

function exam_now() { return date('Y-m-d H:i:s'); }
function exam_e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function exam_ip() { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/* ---------------------------------------------------------------- database */
function ex_stmt($conn, $sql, $types = '', $params = [])
{
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    return $st;
}
function ex_exec($conn, $sql, $types = '', $params = [])
{
    $st = ex_stmt($conn, $sql, $types, $params);
    $n = mysqli_stmt_affected_rows($st);
    mysqli_stmt_close($st);
    return $n;
}
function ex_rows($conn, $sql, $types = '', $params = [])
{
    $st = ex_stmt($conn, $sql, $types, $params);
    $res = mysqli_stmt_get_result($st);
    $rows = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) $rows[] = $r;
    mysqli_stmt_close($st);
    return $rows;
}
function ex_row($conn, $sql, $types = '', $params = [])
{
    $r = ex_rows($conn, $sql, $types, $params);
    return $r ? $r[0] : null;
}

function exam_setting($conn, $key)
{
    try {
        $r = ex_row($conn, 'SELECT value FROM portal_settings WHERE setting_key = ?', 's', [$key]);
    } catch (Throwable $e) {
        return '';
    }
    return trim((string)($r['value'] ?? ''));
}
function exam_setting_save($conn, $key, $value)
{
    try {
        ex_exec($conn, 'INSERT INTO portal_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ss', [$key, $value]);
    } catch (Throwable $e) {}
}

/* ---------------------------------------------------------------- website address */
/* Root URL of the website with a trailing slash, e.g. http://localhost/nexora/ */
function exam_site_url($conn = null)
{
    $set = trim((string)exam_cfg('site_url', ''));
    if ($set !== '') return rtrim($set, '/') . '/';
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host = preg_match('/^[A-Za-z0-9.\-\[\]:]+$/', (string)$_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
        $dir = preg_replace('#/(portal|admin|cron)$#', '', rtrim($dir, '/'));
        $url = ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
        if ($conn) exam_setting_save($conn, 'exam_site_url', $url);   // remembered for the cron job
        return $url;
    }
    $saved = $conn ? exam_setting($conn, 'exam_site_url') : '';
    return $saved !== '' ? $saved : 'http://localhost/';
}

/* ---------------------------------------------------------------- private files */
function exam_private_dir($sub)
{
    $root = dirname(__DIR__, 2) . '/uploads/exam-private';
    if (!is_dir($root)) @mkdir($root, 0775, true);
    if (is_dir($root) && !is_file($root . '/.htaccess')) {
        @file_put_contents($root . '/.htaccess', "# Exam photos and PDFs: only through PHP pages\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        @file_put_contents($root . '/index.html', '');
    }
    $dir = $root . '/' . trim($sub, '/');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir;
}
function exam_abs_path($rel) { return dirname(__DIR__, 2) . '/' . ltrim((string)$rel, '/'); }
function exam_rel_path($abs) { return ltrim(str_replace('\\', '/', substr($abs, strlen(dirname(__DIR__, 2)))), '/'); }

/* data:image/jpeg;base64,... -> saved JPEG, returns relative path or null */
function exam_save_photo($passport, $dataUrl, $tag)
{
    if (!is_string($dataUrl) || !preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) return null;
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) > 600000 || substr($bin, 0, 3) !== "\xFF\xD8\xFF") return null;
    $dir = exam_private_dir('faces/' . preg_replace('/[^A-Z0-9]/', '', $passport));
    $file = $dir . '/' . $tag . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.jpg';
    if (@file_put_contents($file, $bin) === false) return null;
    return exam_rel_path($file);
}

/* ---------------------------------------------------------------- portal student */
/* The logged-in portal (passport) user, same rules as portal/api.php */
function exam_portal_user($conn)
{
    $pp = (string)($_SESSION['nx_passport'] ?? '');
    if ($pp === '' || (int)($_SESSION['nx_exp'] ?? 0) < time()) return null;
    $u = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ? AND verified = 1', 's', [$pp]);
    if (!$u || (int)$u['session_version'] !== (int)($_SESSION['nx_ver'] ?? -1)) return null;
    return $u;
}

function exam_group_for($program)
{
    $map = exam_cfg('program_groups', []);
    return $map[$program] ?? null;
}

/* sections of a group: [['key'=>'math','name'=>'Mathematics','count'=>10], ...] */
function exam_sections($group)
{
    $out = [];
    foreach (exam_cfg('groups.' . $group . '.sections', []) as $k => $n) {
        $out[] = ['key' => $k, 'name' => exam_cfg('section_names.' . $k, $k), 'count' => (int)$n];
    }
    return $out;
}

/* Application + payment status of an applicant */
function exam_applicant($conn, $passport)
{
    $a = ex_row($conn, 'SELECT * FROM portal_applications WHERE passport = ?', 's', [$passport]);
    $paid = ex_row($conn, "SELECT id FROM portal_payments WHERE passport = ? AND status = 'paid' LIMIT 1", 's', [$passport]);
    $group = ($a && $a['adm_type'] === 'bachelor') ? exam_group_for($a['program']) : null;
    return ['app' => $a, 'paid' => (bool)$paid, 'group' => $group];
}

/* ---------------------------------------------------------------- slots */
function exam_slot_time_label($start)
{
    $t = strtotime($start);
    return date('l, j F Y', $t) . ' at ' . date('g:i A', $t) . ' (' . exam_cfg('tz_label') . ')';
}

function exam_new_meet_link($start)
{
    return rtrim(exam_cfg('meet_base', 'https://meet.jit.si/'), '/') . '/NexoraEntranceExam-' . date('Ymd-Hi', strtotime($start)) . '-' . bin2hex(random_bytes(4));
}

/* Make slots for every date in [from, to] on the chosen weekdays at the given times. Returns how many were added. */
function exam_create_slots($conn, $from, $to, $times, $weekdays, $capacity)
{
    $added = 0;
    $d = strtotime($from . ' 00:00:00');
    $end = strtotime($to . ' 00:00:00');
    if (!$d || !$end || $end < $d || ($end - $d) > 370 * 86400) return 0;
    for (; $d <= $end; $d = strtotime('+1 day', $d)) {
        if (!in_array((int)date('w', $d), $weekdays, true)) continue;
        foreach ($times as $t) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) continue;
            $start = date('Y-m-d', $d) . ' ' . $t . ':00';
            if (strtotime($start) <= time()) continue;
            $added += ex_exec(
                $conn,
                "INSERT IGNORE INTO exam_slots (slot_start, capacity, booked, meet_link, status, created_at) VALUES (?, ?, 0, ?, 'Active', ?)",
                'siss',
                [$start, $capacity, exam_new_meet_link($start), exam_now()]
            );
        }
    }
    return $added;
}

/* the applicant's current booking joined with its slot (or null) */
function exam_booking($conn, $passport)
{
    return ex_row(
        $conn,
        "SELECT b.*, s.slot_start, s.meet_link, s.capacity FROM exam_bookings b JOIN exam_slots s ON s.id = b.slot_id
         WHERE b.passport = ? AND b.status IN ('booked','done')",
        's',
        [$passport]
    );
}

/* may the booking still be moved / cancelled? returns '' when yes, otherwise the reason */
function exam_change_block_reason($conn, $booking)
{
    if (!$booking) return '';
    if ($booking['status'] === 'done') return 'You have already taken the exam.';
    if (ex_row($conn, 'SELECT id FROM exam_attempts WHERE passport = ?', 's', [$booking['passport']])) return 'You have already started the exam.';
    $cut = (int)exam_cfg('reschedule_cutoff_hours', 24);
    if (strtotime($booking['slot_start']) - time() < $cut * 3600) return 'Changes are closed ' . $cut . ' hours before the exam.';
    if ((int)$booking['reschedules'] >= (int)exam_cfg('max_reschedules', 2)) return 'You have used all ' . (int)exam_cfg('max_reschedules', 2) . ' reschedules.';
    return '';
}

/*
 * Book a slot, or move the existing booking to it. The seat is taken with ONE update
 * (booked < capacity in the WHERE), so two students can never take the last seat at the same time.
 * Returns ['ok'=>true,'rescheduled'=>bool] or ['ok'=>false,'error'=>'...'].
 */
function exam_book($conn, $passport, $slotId)
{
    $slot = ex_row($conn, "SELECT * FROM exam_slots WHERE id = ? AND status = 'Active'", 'i', [$slotId]);
    if (!$slot) return ['ok' => false, 'error' => 'This slot is not available.'];
    /* a new date must be at least the cutoff away (demo mode: any future slot) */
    $minAhead = exam_cfg('demo_mode') ? 0 : (int)exam_cfg('reschedule_cutoff_hours', 24);
    $old = exam_booking($conn, $passport);
    if ($old) {
        if ((int)$old['slot_id'] === (int)$slotId) return ['ok' => false, 'error' => 'You are already booked in this slot.'];
        $why = exam_change_block_reason($conn, $old);
        if ($why !== '') return ['ok' => false, 'error' => $why];
    }
    if (strtotime($slot['slot_start']) <= time() || strtotime($slot['slot_start']) - time() < $minAhead * 3600) {
        return ['ok' => false, 'error' => 'Slots must be booked at least ' . $minAhead . ' hours in advance. Choose a later date.'];
    }

    mysqli_begin_transaction($conn);
    try {
        $took = ex_exec($conn, "UPDATE exam_slots SET booked = booked + 1 WHERE id = ? AND status = 'Active' AND booked < capacity", 'i', [$slotId]);
        if ($took !== 1) {
            mysqli_rollback($conn);
            return ['ok' => false, 'error' => 'This slot is full (maximum ' . (int)$slot['capacity'] . ' students). Please choose another date or time.', 'full' => true];
        }
        $now = exam_now();
        if ($old) {
            ex_exec($conn, 'UPDATE exam_slots SET booked = GREATEST(booked, 1) - 1 WHERE id = ?', 'i', [(int)$old['slot_id']]);
            ex_exec($conn, "UPDATE exam_bookings SET slot_id = ?, status = 'booked', reschedules = reschedules + 1, reminded_24h = 0, reminded_1h = 0, updated_at = ? WHERE id = ?", 'isi', [$slotId, $now, (int)$old['id']]);
        } else {
            ex_exec(
                $conn,
                "INSERT INTO exam_bookings (passport, slot_id, status, reschedules, booked_at, updated_at) VALUES (?, ?, 'booked', 0, ?, ?)
                 ON DUPLICATE KEY UPDATE slot_id = VALUES(slot_id), status = 'booked', reminded_24h = 0, reminded_1h = 0, updated_at = VALUES(updated_at)",
                'siss',
                [$passport, $slotId, $now, $now]
            );
        }
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
    return ['ok' => true, 'rescheduled' => (bool)$old];
}

function exam_cancel_booking($conn, $passport)
{
    $b = exam_booking($conn, $passport);
    if (!$b) return ['ok' => false, 'error' => 'You have no booking.'];
    $cut = (int)exam_cfg('reschedule_cutoff_hours', 24);
    if ($b['status'] === 'done' || ex_row($conn, 'SELECT id FROM exam_attempts WHERE passport = ?', 's', [$passport])) return ['ok' => false, 'error' => 'You have already taken the exam.'];
    if (strtotime($b['slot_start']) - time() < $cut * 3600) return ['ok' => false, 'error' => 'Changes are closed ' . $cut . ' hours before the exam.'];
    mysqli_begin_transaction($conn);
    ex_exec($conn, "UPDATE exam_bookings SET status = 'cancelled', updated_at = ? WHERE id = ?", 'si', [exam_now(), (int)$b['id']]);
    ex_exec($conn, 'UPDATE exam_slots SET booked = GREATEST(booked, 1) - 1 WHERE id = ?', 'i', [(int)$b['slot_id']]);
    mysqli_commit($conn);
    return ['ok' => true];
}

/* ---------------------------------------------------------------- face */
function exam_descriptor_ok($d)
{
    if (!is_array($d) || count($d) !== 128) return false;
    foreach ($d as $v) if (!is_int($v) && !is_float($v)) return false;
    return true;
}
function exam_face_distance($a, $b)
{
    $s = 0.0;
    for ($i = 0; $i < 128; $i++) {
        $x = (float)$a[$i] - (float)$b[$i];
        $s += $x * $x;
    }
    return sqrt($s);
}
function exam_face_of($conn, $passport)
{
    $f = ex_row($conn, 'SELECT * FROM exam_faces WHERE passport = ?', 's', [$passport]);
    if ($f) $f['vec'] = json_decode($f['descriptor'], true);
    return $f;
}
function exam_log_face($conn, $passport, $attemptId, $kind, $faces, $distance, $passed, $photo)
{
    ex_exec(
        $conn,
        'INSERT INTO exam_face_checks (passport, attempt_id, kind, faces, distance, passed, photo_path, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        'sisidiss',
        [$passport, $attemptId, $kind, $faces, $distance, $passed ? 1 : 0, $photo, exam_now()]
    );
}

/* ---------------------------------------------------------------- exam attempt */
/* time window in which the applicant may start; ['open'=>bool,'opens'=>ts,'closes'=>ts] */
function exam_window($booking)
{
    $start = strtotime($booking['slot_start']);
    $closes = $start + (int)exam_cfg('late_join_minutes', 15) * 60;
    if (exam_cfg('demo_mode')) return ['open' => true, 'opens' => $start, 'closes' => $closes, 'demo' => true];
    return ['open' => time() >= $start && time() <= $closes, 'opens' => $start, 'closes' => $closes, 'demo' => false];
}

/* random paper: [['key'=>'math','ids'=>[..]], ...] */
function exam_build_paper($conn, $group)
{
    $paper = [];
    foreach (exam_sections($group) as $s) {
        $rows = ex_rows(
            $conn,
            "SELECT id, passage FROM exam_questions WHERE section = ? AND status = 'Active' AND exam_group IN ('both', ?) ORDER BY RAND() LIMIT " . (int)$s['count'],
            'ss',
            [$s['key'], $group]
        );
        if (count($rows) < $s['count']) {
            return ['error' => 'The question bank has only ' . count($rows) . ' active ' . $s['name'] . ' questions; ' . $s['count'] . ' are needed. Please contact the admission office.'];
        }
        /* questions without a passage first (random order), then each reading passage with its questions together */
        $single = [];
        $byPassage = [];
        foreach ($rows as $r) {
            $pk = trim((string)$r['passage']);
            if ($pk === '') $single[] = (int)$r['id'];
            else $byPassage[md5($pk)][] = (int)$r['id'];
        }
        shuffle($single);
        $ids = $single;
        foreach ($byPassage as $group_ids) {
            shuffle($group_ids);
            $ids = array_merge($ids, $group_ids);
        }
        $paper[] = ['key' => $s['key'], 'ids' => $ids];
    }
    return ['paper' => $paper];
}

function exam_attempt($conn, $passport)
{
    $a = ex_row($conn, 'SELECT * FROM exam_attempts WHERE passport = ?', 's', [$passport]);
    if ($a) {
        $a['paper_arr'] = json_decode($a['paper'], true) ?: [];
        $a['answers_arr'] = json_decode((string)$a['answers'], true) ?: [];
    }
    return $a;
}

/* questions of the current section without the answers */
function exam_section_payload($conn, $attempt)
{
    $i = (int)$attempt['section_index'];
    $sec = $attempt['paper_arr'][$i] ?? null;
    if (!$sec) return null;
    $ids = $sec['ids'];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = ex_rows($conn, "SELECT id, passage, question, opt_a, opt_b, opt_c, opt_d FROM exam_questions WHERE id IN ($in)", str_repeat('i', count($ids)), $ids);
    $byId = [];
    foreach ($rows as $r) $byId[(int)$r['id']] = $r;
    $qs = [];
    $n = 0;
    foreach ($ids as $id) {
        if (!isset($byId[$id])) continue;
        $r = $byId[$id];
        $qs[] = [
            'id' => $id, 'no' => ++$n, 'passage' => $r['passage'], 'text' => $r['question'],
            'options' => ['a' => $r['opt_a'], 'b' => $r['opt_b'], 'c' => $r['opt_c'], 'd' => $r['opt_d']],
            'chosen' => $attempt['answers_arr'][(string)$id] ?? null,
        ];
    }
    $sections = [];
    foreach ($attempt['paper_arr'] as $k => $s) {
        $sections[] = ['key' => $s['key'], 'name' => exam_cfg('section_names.' . $s['key'], $s['key']), 'count' => count($s['ids']), 'state' => $k < $i ? 'done' : ($k === $i ? 'current' : 'next')];
    }
    return [
        'index' => $i, 'total' => count($attempt['paper_arr']), 'key' => $sec['key'], 'name' => exam_cfg('section_names.' . $sec['key'], $sec['key']),
        'questions' => $qs, 'sections' => $sections,
        'deadline' => date('c', strtotime($attempt['deadline_at'])), 'secondsLeft' => max(0, strtotime($attempt['deadline_at']) - time()),
        'violations' => (int)$attempt['violations'], 'maxViolations' => (int)exam_cfg('face.max_violations', 3),
    ];
}

function exam_result_for($score)
{
    if ($score >= (float)exam_cfg('eligible_min', 40)) return 'eligible';
    if ($score >= (float)exam_cfg('waiting_min', 35)) return 'waiting';
    return 'not_eligible';
}
function exam_result_label($r)
{
    return ['eligible' => 'Eligible to continue', 'waiting' => 'Waiting list', 'not_eligible' => 'Not eligible'][$r] ?? '';
}

/* mark, store the result, make the certificate and email it. Safe to call twice. */
function exam_finish($conn, $passport, $auto = false, $reason = '')
{
    $a = exam_attempt($conn, $passport);
    if (!$a) return null;
    if ($a['submitted_at']) return $a;

    $ids = [];
    foreach ($a['paper_arr'] as $s) $ids = array_merge($ids, $s['ids']);
    $key = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (ex_rows($conn, "SELECT id, answer FROM exam_questions WHERE id IN ($in)", str_repeat('i', count($ids)), $ids) as $r) $key[(int)$r['id']] = $r['answer'];
    }
    $total = 0;
    $per = [];
    foreach ($a['paper_arr'] as $s) {
        $ok = 0;
        foreach ($s['ids'] as $id) {
            if (isset($key[$id]) && ($a['answers_arr'][(string)$id] ?? '') === $key[$id]) $ok++;
        }
        $per[] = ['key' => $s['key'], 'name' => exam_cfg('section_names.' . $s['key'], $s['key']), 'correct' => $ok, 'of' => count($s['ids'])];
        $total += $ok;
    }
    $result = exam_result_for($total);
    $n = ex_exec(
        $conn,
        'UPDATE exam_attempts SET submitted_at = ?, score = ?, section_scores = ?, result = ?, auto_submitted = ? WHERE id = ? AND submitted_at IS NULL',
        'sdssii',
        [exam_now(), $total, json_encode($per), $result, $auto ? 1 : 0, (int)$a['id']]
    );
    if ($n !== 1) return exam_attempt($conn, $passport);   // another request finished it first
    if ($auto && $reason !== '') exam_event($conn, (int)$a['id'], $passport, 'auto_submit', $reason);
    ex_exec($conn, "UPDATE exam_bookings SET status = 'done', updated_at = ? WHERE passport = ?", 'ss', [exam_now(), $passport]);

    $a = exam_attempt($conn, $passport);
    try {
        $doc = exam_issue_document($conn, $a, 'certificate');
        exam_mail_result($conn, $a, $doc);
    } catch (Throwable $e) {
        error_log('[exam] certificate/mail failed: ' . $e->getMessage());
    }
    return $a;
}

function exam_event($conn, $attemptId, $passport, $event, $detail = '')
{
    ex_exec(
        $conn,
        'INSERT INTO exam_events (attempt_id, passport, event, detail, created_at) VALUES (?, ?, ?, ?, ?)',
        'issss',
        [$attemptId, $passport, substr($event, 0, 40), substr((string)$detail, 0, 255), exam_now()]
    );
}

/* finish attempts whose time is over (called by the API and the cron job) */
function exam_finish_expired($conn)
{
    $n = 0;
    foreach (ex_rows($conn, 'SELECT passport FROM exam_attempts WHERE submitted_at IS NULL AND deadline_at < ?', 's', [date('Y-m-d H:i:s', time() - 30)]) as $r) {
        exam_finish($conn, $r['passport'], true, 'Time over');
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------- documents (PDF) */
function exam_doc_no($kind)
{
    $p = $kind === 'acceptance' ? 'NXA' : 'NXC';
    return $p . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function exam_mask_passport($p)
{
    $p = (string)$p;
    return strlen($p) <= 4 ? $p : str_repeat('*', strlen($p) - 4) . substr($p, -4);
}

/* creates (or re-creates) the PDF and its exam_documents row; returns the row */
function exam_issue_document($conn, $attempt, $kind)
{
    $passport = $attempt['passport'];
    $app = ex_row($conn, 'SELECT * FROM portal_applications WHERE passport = ?', 's', [$passport]);
    $user = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$passport]);
    $old = ex_row($conn, 'SELECT * FROM exam_documents WHERE passport = ? AND kind = ?', 'ss', [$passport, $kind]);
    $docNo = $old ? $old['doc_no'] : exam_doc_no($kind);
    $issued = $old ? $old['issued_at'] : exam_now();

    $pdf = $kind === 'acceptance'
        ? exam_pdf_acceptance($conn, $attempt, $app, $user, $docNo, $issued)
        : exam_pdf_certificate($conn, $attempt, $app, $user, $docNo, $issued);
    $dir = exam_private_dir('documents/' . preg_replace('/[^A-Z0-9]/', '', $passport));
    $file = $dir . '/' . $docNo . '.pdf';
    file_put_contents($file, $pdf);
    $rel = exam_rel_path($file);

    if ($old) {
        ex_exec($conn, 'UPDATE exam_documents SET file_path = ?, attempt_id = ?, revoked = 0 WHERE id = ?', 'sii', [$rel, (int)$attempt['id'], (int)$old['id']]);
    } else {
        ex_exec(
            $conn,
            'INSERT INTO exam_documents (doc_no, kind, passport, attempt_id, file_path, issued_at) VALUES (?, ?, ?, ?, ?, ?)',
            'sssiss',
            [$docNo, $kind, $passport, (int)$attempt['id'], $rel, $issued]
        );
    }
    return ex_row($conn, 'SELECT * FROM exam_documents WHERE doc_no = ?', 's', [$docNo]);
}

function exam_verify_url($conn, $docNo) { return exam_site_url($conn) . 'verify.php?c=' . rawurlencode($docNo); }

/* shared frame: border, logo, title */
function exam_pdf_frame(NxPdf $p, $title, $subtitle)
{
    $p->addPage();
    $p->setDrawColor(15, 29, 58)->setLineWidth(1.2)->rect(8, 8, 194, 281);
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->rect(11, 11, 188, 275);
    $logo = dirname(__DIR__, 2) . '/assets/images/exam/logo-cert.jpg';
    if (is_file($logo)) $p->image($logo, 80, 16, 50);
    $p->setTextColor(15, 29, 58)->setFont('times', 'B', 21)->textCenter(58, $title);
    $p->setTextColor(120, 98, 40)->setFont('helvetica', '', 10.5)->textCenter(65, $subtitle);
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.5)->line(60, 69, 150, 69);
}

function exam_pdf_footer(NxPdf $p, $conn, $docNo, $issued)
{
    $url = exam_verify_url($conn, $docNo);
    $p->qr(NxQr::matrix($url, 'M'), 20, 236, 30);
    $p->setTextColor(60)->setFont('helvetica', '', 8)->text(20, 270, 'Scan to verify, or open:');
    $p->setFont('helvetica', '', 7.5)->text(20, 274, $url);
    $p->setFont('helvetica', 'B', 9)->setTextColor(15, 29, 58)->text(56, 244, 'Document No: ' . $docNo);
    $p->setFont('helvetica', '', 9)->setTextColor(60)->text(56, 250, 'Issued: ' . date('j F Y', strtotime($issued)));
    $sign = dirname(__DIR__, 2) . '/assets/images/exam/sign-cert.jpg';
    if (is_file($sign)) $p->image($sign, 146, 238, 40);
    $p->setDrawColor(120)->setLineWidth(0.3)->line(140, 254, 190, 254);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9.5)->textCenter(259, 'Controller of Admissions', 140, 50);
    $p->setTextColor(90)->setFont('helvetica', '', 8.5)->textCenter(264, 'Nexora University', 140, 50);
}

function exam_pdf_certificate($conn, $a, $app, $user, $docNo, $issued)
{
    $p = new NxPdf();
    $p->setTitle('Entrance Examination Result - ' . $docNo);
    exam_pdf_frame($p, 'Entrance Examination Certificate', 'Undergraduate Admission - ' . ($app['intake'] ?? ''));

    $p->setTextColor(50)->setFont('times', 'I', 12)->textCenter(82, 'This is to certify that');
    $p->setTextColor(15, 29, 58)->setFont('times', 'B', 20)->textCenter(93, $user['full_name'] ?? $app['full_name'] ?? '');
    $p->setTextColor(50)->setFont('times', '', 12);
    $y = $p->paragraph(30, 103, 150, 6.2, 'holder of passport no. ' . $a['passport'] . ', sat the online entrance examination of Nexora University for admission to', 'C');
    $p->setFont('times', 'B', 13)->setTextColor(15, 29, 58);
    $y = $p->paragraph(30, $y + 1, 150, 6.5, $a['program'], 'C');

    /* score box */
    $by = $y + 4;
    $p->setFillColor(244, 246, 251)->setDrawColor(211, 218, 230)->setLineWidth(0.3)->rect(30, $by, 150, 24, 'FD');
    $p->setTextColor(90)->setFont('helvetica', '', 9)->text(38, $by + 8, 'TOTAL SCORE');
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 20)->text(38, $by + 18, rtrim(rtrim(number_format((float)$a['score'], 2), '0'), '.') . ' / ' . (int)exam_cfg('total_marks', 50));
    $res = $a['result'];
    $col = $res === 'eligible' ? [27, 128, 73] : ($res === 'waiting' ? [176, 112, 0] : [192, 57, 43]);
    $p->setTextColor(90)->setFont('helvetica', '', 9)->text(112, $by + 8, 'RESULT');
    $p->setTextColor($col[0], $col[1], $col[2])->setFont('helvetica', 'B', 14)->text(112, $by + 18, exam_result_label($res));

    /* sections table */
    $ty = $by + 32;
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10)->text(30, $ty, 'Section');
    $p->textRight(180, $ty, 'Marks');
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.3)->line(30, $ty + 2, 180, $ty + 2);
    $p->setFont('helvetica', '', 10)->setTextColor(40);
    foreach (json_decode((string)$a['section_scores'], true) ?: [] as $s) {
        $ty += 7;
        $p->text(30, $ty, $s['name']);
        $p->textRight(180, $ty, $s['correct'] . ' / ' . $s['of']);
    }
    $ty += 9;
    $p->setTextColor(90)->setFont('helvetica', '', 8.5);
    $examDate = date('j F Y, g:i A', strtotime($a['started_at']));
    $p->paragraph(30, $ty, 150, 4.6, 'Exam taken on ' . $examDate . ' (' . exam_cfg('tz_label') . '). Pass rules: ' . (int)exam_cfg('eligible_min') . '-' . (int)exam_cfg('total_marks') . ' eligible to continue, '
        . (int)exam_cfg('waiting_min') . '-' . ((int)exam_cfg('eligible_min') - 1) . ' waiting list, below ' . (int)exam_cfg('waiting_min') . ' not eligible. This certificate is not an offer of admission; an acceptance letter is issued separately.');

    exam_pdf_footer($p, $conn, $docNo, $issued);
    return $p->output();
}

function exam_pdf_acceptance($conn, $a, $app, $user, $docNo, $issued)
{
    $p = new NxPdf();
    $p->setTitle('Letter of Acceptance - ' . $docNo);
    exam_pdf_frame($p, 'Letter of Acceptance', 'Office of Admissions - Nexora University');

    $name = $user['full_name'] ?? $app['full_name'] ?? '';
    $p->setTextColor(40)->setFont('times', '', 11.5);
    $p->text(25, 82, 'Date: ' . date('j F Y', strtotime($issued)));
    $p->text(25, 88, 'Reference: ' . $docNo);
    $y = 98;
    foreach ([$name, 'Passport No: ' . $a['passport'], 'Nationality: ' . ($app['nationality'] ?? ''), 'Email: ' . ($user['email'] ?? '')] as $l) {
        $p->text(25, $y, $l);
        $y += 5.6;
    }
    $y += 5;
    $p->setFont('times', 'B', 12)->setTextColor(15, 29, 58)->text(25, $y, 'Subject: Offer of admission to ' . $a['program']);
    $y += 9;
    $p->setFont('times', '', 11.5)->setTextColor(40);
    $first = trim(explode(' ', trim($name))[0] ?? '');
    $y = $p->paragraph(25, $y, 160, 5.8, 'Dear ' . ($first !== '' ? $first : 'Applicant') . ',');
    $y += 2;
    $y = $p->paragraph(25, $y, 160, 5.8, 'We are pleased to inform you that, on the basis of your application and your result in the Nexora University online entrance examination (score '
        . rtrim(rtrim(number_format((float)$a['score'], 2), '0'), '.') . ' out of ' . (int)exam_cfg('total_marks', 50) . '), you have been accepted for admission to the '
        . $a['program'] . ' program for the ' . ($app['intake'] ?? '') . ' intake.');
    $y += 2;
    $y = $p->paragraph(25, $y, 160, 5.8, 'This letter may be presented to the embassy or consulate as part of your student visa application. Its authenticity can be checked at any time by scanning the QR code below or by entering the reference number on our verification page.');
    $y += 2;
    $y = $p->paragraph(25, $y, 160, 5.8, 'Please complete your enrolment and tuition payment before the start of the semester. Further instructions on arrival, accommodation and orientation will be sent to your email address.');
    $y += 2;
    $p->paragraph(25, $y, 160, 5.8, 'Congratulations, and welcome to Nexora University.');

    exam_pdf_footer($p, $conn, $docNo, $issued);
    return $p->output();
}

/* ---------------------------------------------------------------- email */
/* Plain-text email with optional attachments [[path, filename], ...].
   Uses the SMTP settings of the portal (Admin > Intl. Student Users > Settings).
   Without SMTP the email is written to logs/mail-outbox.log (handy on localhost). */
function exam_mail($conn, $to, $name, $subject, $body, $attachments = [])
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $host = exam_setting($conn, 'smtp_host');
    $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if ($host !== '' && is_file($autoload)) {
        require_once $autoload;
        try {
            $user = exam_setting($conn, 'smtp_user');
            $from = exam_setting($conn, 'mail_from') !== '' ? exam_setting($conn, 'mail_from') : $user;
            $m = new \PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = $host;
            $m->Port = (int)(exam_setting($conn, 'smtp_port') ?: 587);
            $m->SMTPAuth = $user !== '';
            $m->Username = $user;
            $m->Password = str_replace(' ', '', exam_setting($conn, 'smtp_pass'));
            $m->SMTPSecure = exam_setting($conn, 'smtp_secure') === 'ssl' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $m->CharSet = 'UTF-8';
            $m->Timeout = 20;
            $m->setFrom($from, 'Nexora Admission');
            $m->addAddress($to, (string)$name);
            $m->Subject = $subject;
            $m->Body = $body;
            foreach ($attachments as $att) {
                if (is_file($att[0])) $m->addAttachment($att[0], $att[1], 'base64', 'application/pdf');
            }
            $m->send();
            return true;
        } catch (Throwable $e) {
            error_log('[exam] SMTP error: ' . $e->getMessage());
            return false;
        }
    }
    $log = dirname(__DIR__, 2) . '/logs';
    if (!is_dir($log)) @mkdir($log, 0775, true);
    $names = array_map(function ($a) { return $a[1]; }, $attachments);
    @file_put_contents($log . '/mail-outbox.log', "==== " . exam_now() . "\nTo: $name <$to>\nSubject: $subject\n"
        . ($names ? 'Attachments: ' . implode(', ', $names) . "\n" : '') . "\n$body\n\n", FILE_APPEND);
    return true;
}

function exam_mail_footer($conn)
{
    return "\n\nNexora University - Office of Admissions\n" . exam_site_url($conn) . "portal/";
}

function exam_mail_booking($conn, $passport, $rescheduled)
{
    $u = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$passport]);
    $b = exam_booking($conn, $passport);
    if (!$u || !$b) return false;
    $when = exam_slot_time_label($b['slot_start']);
    $body = "Dear {$u['full_name']},\n\n"
        . ($rescheduled ? "Your entrance exam has been RESCHEDULED.\n\n" : "Your online entrance exam is booked.\n\n")
        . "Date and time: $when\n"
        . "Duration: " . (int)exam_cfg('duration_minutes', 60) . " minutes, " . (int)exam_cfg('total_marks', 50) . " marks\n"
        . "Live invigilation (video) link: {$b['meet_link']}\n"
        . "Start the exam here: " . exam_site_url($conn) . "portal/exam.php\n\n"
        . "On the exam day:\n"
        . "1. Join the video link 10 minutes early with your camera on.\n"
        . "2. Open the exam page, verify your face and start. You can start up to " . (int)exam_cfg('late_join_minutes', 15) . " minutes after the slot time.\n"
        . "3. Sections open one after another; you cannot go back to a submitted section.\n"
        . "4. Stay in full screen. Leaving the tab, leaving full screen or another person on camera is recorded; after "
        . (int)exam_cfg('face.max_violations', 3) . " warnings the exam is submitted automatically.\n\n"
        . "You may change the date or time until " . (int)exam_cfg('reschedule_cutoff_hours', 24) . " hours before the exam (at most "
        . (int)exam_cfg('max_reschedules', 2) . " times)."
        . exam_mail_footer($conn);
    return exam_mail($conn, $u['email'], $u['full_name'], ($rescheduled ? 'Exam rescheduled: ' : 'Entrance exam booked: ') . date('j M Y, g:i A', strtotime($b['slot_start'])), $body);
}

function exam_mail_reminder($conn, $booking, $when)
{
    $u = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$booking['passport']]);
    if (!$u) return false;
    $body = "Dear {$u['full_name']},\n\nReminder: your Nexora University entrance exam starts $when.\n\n"
        . "Date and time: " . exam_slot_time_label($booking['slot_start']) . "\n"
        . "Live invigilation link: {$booking['meet_link']}\n"
        . "Exam page: " . exam_site_url($conn) . "portal/exam.php\n\n"
        . "Please use a laptop or desktop with a working webcam, good light on your face and a stable internet connection."
        . exam_mail_footer($conn);
    return exam_mail($conn, $u['email'], $u['full_name'], 'Reminder: entrance exam ' . $when, $body);
}

function exam_mail_result($conn, $a, $doc)
{
    $u = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$a['passport']]);
    if (!$u) return false;
    $score = rtrim(rtrim(number_format((float)$a['score'], 2), '0'), '.') . ' / ' . (int)exam_cfg('total_marks', 50);
    $msg = [
        'eligible' => "Congratulations! You are ELIGIBLE to continue to study at Nexora University. The admission office will send your letter of acceptance after the final review.",
        'waiting' => "You are on the WAITING LIST. If a seat becomes free, the admission office will contact you by email.",
        'not_eligible' => "Unfortunately your score is below the required " . (int)exam_cfg('waiting_min', 35) . " marks, so you are not eligible for this intake. You are welcome to apply again for a later intake.",
    ][$a['result']] ?? '';
    $lines = '';
    foreach (json_decode((string)$a['section_scores'], true) ?: [] as $s) $lines .= '  ' . $s['name'] . ': ' . $s['correct'] . ' / ' . $s['of'] . "\n";
    $body = "Dear {$u['full_name']},\n\nThank you for taking the Nexora University online entrance exam for {$a['program']}.\n\n"
        . "Your score: $score\n$lines\nResult: " . exam_result_label($a['result']) . "\n\n$msg\n\n"
        . "Your result certificate is attached (PDF). Certificate no: {$doc['doc_no']}\n"
        . "Anyone (for example an embassy) can check it at: " . exam_verify_url($conn, $doc['doc_no'])
        . exam_mail_footer($conn);
    $ok = exam_mail($conn, $u['email'], $u['full_name'], 'Your entrance exam result: ' . exam_result_label($a['result']), $body, [[exam_abs_path($doc['file_path']), 'Nexora-Exam-Certificate-' . $doc['doc_no'] . '.pdf']]);
    if ($ok) ex_exec($conn, 'UPDATE exam_documents SET emailed_at = ? WHERE id = ?', 'si', [exam_now(), (int)$doc['id']]);
    return $ok;
}

function exam_mail_acceptance($conn, $a, $doc)
{
    $u = ex_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$a['passport']]);
    if (!$u) return false;
    $body = "Dear {$u['full_name']},\n\nCongratulations! You have been accepted to {$a['program']} at Nexora University.\n\n"
        . "Your letter of acceptance is attached (PDF). Reference: {$doc['doc_no']}\n"
        . "You can use this letter for your student visa application. Its authenticity can be checked at: " . exam_verify_url($conn, $doc['doc_no'])
        . exam_mail_footer($conn);
    $ok = exam_mail($conn, $u['email'], $u['full_name'], 'Letter of acceptance - Nexora University', $body, [[exam_abs_path($doc['file_path']), 'Nexora-Acceptance-Letter-' . $doc['doc_no'] . '.pdf']]);
    if ($ok) ex_exec($conn, 'UPDATE exam_documents SET emailed_at = ? WHERE id = ?', 'si', [exam_now(), (int)$doc['id']]);
    return $ok;
}
