<?php

ob_start();
ini_set('display_errors', '0');
require __DIR__ . '/../admin/config.php';
require __DIR__ . '/../includes/exam/lib.php';

const EXAM_FACE_OK_SECONDS = 600; 
const EXAM_SERIOUS = ['tab_hidden', 'fullscreen_exit', 'no_face', 'multi_face', 'face_mismatch'];

class ExamErr extends Exception
{
    public $status;
    public $extra;
    public function __construct($status, $msg, $extra = [])
    {
        parent::__construct($msg);
        $this->status = $status;
        $this->extra = $extra;
    }
}
function ex_fail($status, $msg, $extra = []) { throw new ExamErr($status, $msg, $extra); }
function ex_out($data, $status = 200)
{
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function ex_json()
{
    $raw = file_get_contents('php://input', false, null, 0, 1500000);
    $d = json_decode($raw === '' || $raw === false ? '{}' : $raw, true);
    if (!is_array($d)) ex_fail(400, 'Bad request.');
    return $d;
}

/* everything about the applicant that the page needs */
function ex_state($conn, $u)
{
    $ap = exam_applicant($conn, $u['passport']);
    $app = $ap['app'];
    $out = [
        'user' => ['name' => $u['full_name'], 'passport' => $u['passport'], 'email' => $u['email']],
        'now' => date('c'), 'tzLabel' => exam_cfg('tz_label'), 'demoMode' => (bool)exam_cfg('demo_mode'),
        'rules' => [
            'duration' => (int)exam_cfg('duration_minutes'), 'total' => (int)exam_cfg('total_marks'),
            'eligibleMin' => (int)exam_cfg('eligible_min'), 'waitingMin' => (int)exam_cfg('waiting_min'),
            'capacity' => (int)exam_cfg('slot_capacity'), 'lateJoin' => (int)exam_cfg('late_join_minutes'),
            'cutoffHours' => (int)exam_cfg('reschedule_cutoff_hours'), 'maxReschedules' => (int)exam_cfg('max_reschedules'),
            'maxViolations' => (int)exam_cfg('face.max_violations'),
        ],
        'face' => ['required' => (bool)exam_cfg('face.required'), 'threshold' => (float)exam_cfg('face.match_threshold'),
            'checkMin' => (int)exam_cfg('face.check_min_sec'), 'checkMax' => (int)exam_cfg('face.check_max_sec'), 'enrolled' => false],
        'stage' => 'apply',
    ];
    if (!$app) { $out['message'] = 'Please complete your application in the portal first.'; return $out; }
    $out['application'] = ['type' => $app['adm_type'], 'program' => $app['program'], 'intake' => $app['intake']];
    if ($app['adm_type'] !== 'bachelor') { $out['stage'] = 'not_needed'; $out['message'] = 'Master applicants do not take the online entrance exam.'; return $out; }
    if (!$ap['group']) { $out['stage'] = 'not_needed'; $out['message'] = 'Your program has no online entrance exam.'; return $out; }
    $out['group'] = ['key' => $ap['group'], 'label' => exam_cfg('groups.' . $ap['group'] . '.label'), 'sections' => exam_sections($ap['group'])];
    if (!$ap['paid']) { $out['stage'] = 'pay'; $out['message'] = 'Please pay the application fee in the portal first.'; return $out; }

    $face = exam_face_of($conn, $u['passport']);
    $out['face']['enrolled'] = (bool)$face;

    $b = exam_booking($conn, $u['passport']);
    if ($b) {
        $why = exam_change_block_reason($conn, $b);
        $win = exam_window($b);
        $out['booking'] = [
            'slotId' => (int)$b['slot_id'], 'start' => date('c', strtotime($b['slot_start'])), 'label' => exam_slot_time_label($b['slot_start']),
            'meet' => $b['meet_link'], 'reschedulesLeft' => max(0, (int)exam_cfg('max_reschedules') - (int)$b['reschedules']),
            'canChange' => $why === '', 'changeBlock' => $why,
            'opensAt' => date('c', $win['opens']), 'closesAt' => date('c', $win['closes']), 'open' => $win['open'],
        ];
    }

    $a = exam_attempt($conn, $u['passport']);
    if ($a && !$a['submitted_at'] && strtotime($a['deadline_at']) < time() - 30) $a = exam_finish($conn, $u['passport'], true, 'Time over');
    if ($a && $a['submitted_at']) {
        $doc = ex_row($conn, "SELECT doc_no, emailed_at FROM exam_documents WHERE passport = ? AND kind = 'certificate' AND revoked = 0", 's', [$u['passport']]);
        $acc = ex_row($conn, "SELECT doc_no FROM exam_documents WHERE passport = ? AND kind = 'acceptance' AND revoked = 0", 's', [$u['passport']]);
        $out['stage'] = 'result';
        $out['result'] = [
            'score' => (float)$a['score'], 'result' => $a['result'], 'label' => exam_result_label($a['result']),
            'sections' => json_decode((string)$a['section_scores'], true) ?: [], 'submittedAt' => date('c', strtotime($a['submitted_at'])),
            'auto' => (bool)$a['auto_submitted'], 'certificate' => $doc['doc_no'] ?? null, 'emailed' => !empty($doc['emailed_at']),
            'acceptance' => $acc['doc_no'] ?? null,
        ];
        return $out;
    }
    if ($a) { $out['stage'] = 'exam'; return $out; }
    if (exam_cfg('face.required') && !$face) { $out['stage'] = 'enroll'; return $out; }
    $out['stage'] = $b ? 'lobby' : 'book';
    return $out;
}

function ex_need_ready($conn, $u)
{
    $ap = exam_applicant($conn, $u['passport']);
    if (!$ap['app'] || $ap['app']['adm_type'] !== 'bachelor' || !$ap['group']) ex_fail(403, 'You do not need to take the entrance exam.');
    if (!$ap['paid']) ex_fail(403, 'Please pay the application fee first.');
    return $ap;
}

/* the running attempt; finishes it when the time is over */
function ex_running($conn, $u)
{
    $a = exam_attempt($conn, $u['passport']);
    if (!$a) ex_fail(409, 'The exam has not been started.');
    if ($a['submitted_at']) ex_fail(409, 'Your exam is already submitted.', ['finished' => true]);
    if (strtotime($a['deadline_at']) < time() - 30) {
        exam_finish($conn, $u['passport'], true, 'Time over');
        ex_fail(409, 'Time is over. Your exam was submitted.', ['finished' => true]);
    }
    return $a;
}

function ex_save_answers($conn, $a, $answers)
{
    if (!is_array($answers)) return $a;
    $cur = $a['paper_arr'][(int)$a['section_index']]['ids'] ?? [];
    foreach ($answers as $qid => $choice) {
        if (!in_array((int)$qid, $cur, true)) continue;   // only questions of the open section
        if ($choice === null || $choice === '') { unset($a['answers_arr'][(string)(int)$qid]); continue; }
        if (in_array($choice, ['a', 'b', 'c', 'd'], true)) $a['answers_arr'][(string)(int)$qid] = $choice;
    }
    ex_exec($conn, 'UPDATE exam_attempts SET answers = ? WHERE id = ? AND submitted_at IS NULL', 'si', [json_encode($a['answers_arr']), (int)$a['id']]);
    return $a;
}

/* ------------------------------------------------------------------ routes */
$route = '/' . trim((string)($_GET['r'] ?? ''), '/');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    if ($method !== 'GET') {
        /* JSON only: another website cannot post here with the student's cookie */
        $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
        if (strpos($type, 'application/json') !== 0) ex_fail(400, 'Bad request.');
    }
    $u = exam_portal_user($conn);
    if (!$u) ex_fail(401, 'Please log in to the portal first.', ['login' => true]);
    exam_site_url($conn);

    switch ($method . ' ' . $route) {

        case 'GET /state':
            ex_out(ex_state($conn, $u));

        /* ---------- calendar ---------- */
        case 'GET /slots':
            ex_need_ready($conn, $u);
            $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
            $from = $month . '-01 00:00:00';
            $to = date('Y-m-d 00:00:00', strtotime($from . ' +1 month'));
            $minStart = date('Y-m-d H:i:s', time() + (exam_cfg('demo_mode') ? 60 : (int)exam_cfg('reschedule_cutoff_hours') * 3600));
            $mine = exam_booking($conn, $u['passport']);
            $days = [];
            foreach (ex_rows($conn, "SELECT id, slot_start, capacity, booked FROM exam_slots WHERE status = 'Active' AND slot_start >= ? AND slot_start < ? ORDER BY slot_start", 'ss', [$from, $to]) as $s) {
                $t = strtotime($s['slot_start']);
                $days[date('Y-m-d', $t)][] = [
                    'id' => (int)$s['id'], 'start' => date('c', $t), 'time' => date('g:i A', $t),
                    'left' => max(0, (int)$s['capacity'] - (int)$s['booked']), 'capacity' => (int)$s['capacity'],
                    'bookable' => $s['slot_start'] >= $minStart && (int)$s['booked'] < (int)$s['capacity'],
                    'mine' => $mine && (int)$mine['slot_id'] === (int)$s['id'],
                ];
            }
            /* first month that has free seats, so the calendar can jump there */
            $next = ex_row($conn, "SELECT slot_start FROM exam_slots WHERE status = 'Active' AND slot_start >= ? AND booked < capacity ORDER BY slot_start LIMIT 1", 's', [$minStart]);
            ex_out(['month' => $month, 'days' => $days, 'nextFree' => $next ? date('Y-m', strtotime($next['slot_start'])) : null]);

        case 'POST /book':
            ex_need_ready($conn, $u);
            if (exam_cfg('face.required') && !exam_face_of($conn, $u['passport'])) ex_fail(409, 'Please register your face first.');
            $d = ex_json();
            $r = exam_book($conn, $u['passport'], (int)($d['slotId'] ?? 0));
            if (!$r['ok']) ex_fail(409, $r['error'], ['full' => !empty($r['full'])]);
            /* booked within 24 h of the exam: the booking email is the reminder */
            $b = exam_booking($conn, $u['passport']);
            $left = strtotime($b['slot_start']) - time();
            if ($left <= 86400) ex_exec($conn, 'UPDATE exam_bookings SET reminded_24h = 1, reminded_1h = ? WHERE id = ?', 'ii', [$left <= 3600 ? 1 : 0, (int)$b['id']]);
            exam_mail_booking($conn, $u['passport'], $r['rescheduled']);
            ex_out(['ok' => true, 'rescheduled' => $r['rescheduled'], 'state' => ex_state($conn, $u)]);

        case 'POST /cancel':
            $r = exam_cancel_booking($conn, $u['passport']);
            if (!$r['ok']) ex_fail(409, $r['error']);
            ex_out(['ok' => true, 'state' => ex_state($conn, $u)]);

        /* ---------- face ---------- */
        case 'POST /face/enroll':
            ex_need_ready($conn, $u);
            if (exam_attempt($conn, $u['passport'])) ex_fail(409, 'The exam is already started; the face cannot be changed now.');
            $d = ex_json();
            if (!exam_descriptor_ok($d['descriptor'] ?? null) || empty($d['liveness'])) ex_fail(400, 'Face not captured. Please try again.');
            $photo = exam_save_photo($u['passport'], $d['photo'] ?? '', 'enroll');
            if (!$photo) ex_fail(400, 'The photo could not be saved. Please try again.');
            ex_exec(
                $conn,
                'INSERT INTO exam_faces (passport, descriptor, photo_path, enrolled_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE descriptor = VALUES(descriptor), photo_path = VALUES(photo_path), enrolled_at = VALUES(enrolled_at)',
                'ssss',
                [$u['passport'], json_encode(array_map('floatval', $d['descriptor'])), $photo, exam_now()]
            );
            exam_log_face($conn, $u['passport'], null, 'enroll', 1, null, true, $photo);
            ex_out(['ok' => true, 'state' => ex_state($conn, $u)]);

        case 'POST /face/verify':
            ex_need_ready($conn, $u);
            $d = ex_json();
            $face = exam_face_of($conn, $u['passport']);
            if (!$face) ex_fail(409, 'Please register your face first.');
            if (!exam_descriptor_ok($d['descriptor'] ?? null) || empty($d['liveness'])) ex_fail(400, 'Face not captured. Please try again.');
            $dist = exam_face_distance($face['vec'], $d['descriptor']);
            $ok = $dist <= (float)exam_cfg('face.match_threshold', 0.5);
            $photo = exam_save_photo($u['passport'], $d['photo'] ?? '', 'pre-exam');
            exam_log_face($conn, $u['passport'], null, 'pre_exam', 1, round($dist, 4), $ok, $photo);
            if (!$ok) {
                $fails = (int)($_SESSION['exam_face_fails'] ?? 0) + 1;
                $_SESSION['exam_face_fails'] = $fails;
                ex_fail(403, 'Your face does not match the registered face. Use good light, remove glasses or a mask, and look at the camera.', ['distance' => round($dist, 3), 'fails' => $fails]);
            }
            $_SESSION['exam_face_ok'] = time();
            $_SESSION['exam_face_fails'] = 0;
            ex_out(['ok' => true, 'distance' => round($dist, 3)]);

        /* ---------- exam ---------- */
        case 'POST /exam/start':
            $ap = ex_need_ready($conn, $u);
            $old = exam_attempt($conn, $u['passport']);
            if ($old) {
                if ($old['submitted_at']) ex_fail(409, 'You have already taken the exam.', ['finished' => true]);
                ex_out(['ok' => true, 'section' => exam_section_payload($conn, ex_running($conn, $u))]);   // reload / second tab: continue
            }
            $b = exam_booking($conn, $u['passport']);
            if (!$b || $b['status'] !== 'booked') ex_fail(409, 'Please book an exam slot first.');
            $win = exam_window($b);
            if (!$win['open']) {
                ex_fail(409, time() < $win['opens'] ? 'Your exam opens at ' . date('g:i A', $win['opens']) . ' (' . exam_cfg('tz_label') . ').' : 'The time to start this exam has passed. Please contact the admission office.');
            }
            if (exam_cfg('face.required') && time() - (int)($_SESSION['exam_face_ok'] ?? 0) > EXAM_FACE_OK_SECONDS) ex_fail(403, 'Please verify your face first.', ['face' => true]);
            $p = exam_build_paper($conn, $ap['group']);
            if (isset($p['error'])) ex_fail(503, $p['error']);
            $now = time();
            $deadline = $now + (int)exam_cfg('duration_minutes', 60) * 60;
            try {
                ex_exec(
                    $conn,
                    'INSERT INTO exam_attempts (passport, slot_id, exam_group, program, paper, answers, section_index, started_at, deadline_at, ip_address) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)',
                    'sisssssss',
                    [$u['passport'], (int)$b['slot_id'], $ap['group'], $ap['app']['program'], json_encode($p['paper']), '{}', date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $deadline), exam_ip()]
                );
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() !== 1062) throw $e;   // started in another tab at the same moment
            }
            unset($_SESSION['exam_face_ok']);
            $a = exam_attempt($conn, $u['passport']);
            exam_event($conn, (int)$a['id'], $u['passport'], 'start', 'IP ' . exam_ip());
            ex_out(['ok' => true, 'section' => exam_section_payload($conn, $a)]);

        case 'GET /exam/section':
            ex_out(['section' => exam_section_payload($conn, ex_running($conn, $u))]);

        case 'POST /exam/answer':
            /* autosave while answering */
            $a = ex_running($conn, $u);
            $d = ex_json();
            ex_save_answers($conn, $a, $d['answers'] ?? []);
            ex_out(['ok' => true, 'secondsLeft' => max(0, strtotime($a['deadline_at']) - time())]);

        case 'POST /exam/next':
            /* submit the open section and open the next one (no way back) */
            $a = ex_running($conn, $u);
            $d = ex_json();
            if ((int)($d['index'] ?? -1) !== (int)$a['section_index']) {
                ex_out(['ok' => true, 'section' => exam_section_payload($conn, $a)]);   // double click: just show the current one
            }
            $a = ex_save_answers($conn, $a, $d['answers'] ?? []);
            $next = (int)$a['section_index'] + 1;
            if ($next >= count($a['paper_arr'])) {
                exam_finish($conn, $u['passport']);
                ex_out(['ok' => true, 'finished' => true, 'state' => ex_state($conn, $u)]);
            }
            ex_exec($conn, 'UPDATE exam_attempts SET section_index = ? WHERE id = ? AND section_index = ?', 'iii', [$next, (int)$a['id'], $next - 1]);
            exam_event($conn, (int)$a['id'], $u['passport'], 'section_done', $a['paper_arr'][$next - 1]['key']);
            ex_out(['ok' => true, 'section' => exam_section_payload($conn, exam_attempt($conn, $u['passport']))]);

        case 'POST /exam/finish':
            /* time over on the screen, or the student finishes the last section */
            $a = exam_attempt($conn, $u['passport']);
            if (!$a) ex_fail(409, 'The exam has not been started.');
            $d = ex_json();
            if (!$a['submitted_at']) {
                ex_save_answers($conn, $a, $d['answers'] ?? []);
                exam_finish($conn, $u['passport'], !empty($d['auto']), !empty($d['auto']) ? 'Time over (browser)' : '');
            }
            ex_out(['ok' => true, 'finished' => true, 'state' => ex_state($conn, $u)]);

        case 'POST /exam/event':
            $a = ex_running($conn, $u);
            $d = ex_json();
            $ev = preg_replace('/[^a-z_]/', '', strtolower((string)($d['type'] ?? '')));
            if ($ev === '') ex_fail(400, 'Bad request.');
            exam_event($conn, (int)$a['id'], $u['passport'], $ev, (string)($d['detail'] ?? ''));
            $v = (int)$a['violations'];
            if (in_array($ev, EXAM_SERIOUS, true)) {
                ex_exec($conn, 'UPDATE exam_attempts SET violations = violations + 1 WHERE id = ?', 'i', [(int)$a['id']]);
                $v++;
            }
            $max = (int)exam_cfg('face.max_violations', 3);
            if ($max > 0 && $v >= $max) {
                exam_finish($conn, $u['passport'], true, 'Too many warnings (' . $v . ')');
                ex_out(['ok' => true, 'violations' => $v, 'finished' => true, 'state' => ex_state($conn, $u)]);
            }
            ex_out(['ok' => true, 'violations' => $v, 'max' => $max]);

        case 'POST /exam/face-check':
            /* the periodic check during the exam: number of faces + descriptor of the main face */
            $a = ex_running($conn, $u);
            $d = ex_json();
            $faces = max(0, min(9, (int)($d['faces'] ?? 0)));
            $dist = null;
            $face = exam_face_of($conn, $u['passport']);
            if ($faces >= 1 && $face && exam_descriptor_ok($d['descriptor'] ?? null)) $dist = round(exam_face_distance($face['vec'], $d['descriptor']), 4);
            $problem = $faces === 0 ? 'no_face' : ($faces > 1 ? 'multi_face' : (($dist !== null && $dist > (float)exam_cfg('face.match_threshold', 0.5) + 0.05) ? 'face_mismatch' : ''));
            $photo = $problem !== '' ? exam_save_photo($u['passport'], $d['photo'] ?? '', 'during') : null;
            exam_log_face($conn, $u['passport'], (int)$a['id'], 'during', $faces, $dist, $problem === '', $photo);
            $v = (int)$a['violations'];
            if ($problem !== '') {
                exam_event($conn, (int)$a['id'], $u['passport'], $problem, $dist !== null ? 'distance ' . $dist : 'faces ' . $faces);
                ex_exec($conn, 'UPDATE exam_attempts SET violations = violations + 1 WHERE id = ?', 'i', [(int)$a['id']]);
                $v++;
                $max = (int)exam_cfg('face.max_violations', 3);
                if ($max > 0 && $v >= $max) {
                    exam_finish($conn, $u['passport'], true, 'Too many warnings (' . $v . ')');
                    ex_out(['ok' => true, 'problem' => $problem, 'violations' => $v, 'finished' => true, 'state' => ex_state($conn, $u)]);
                }
            }
            ex_out(['ok' => true, 'problem' => $problem, 'violations' => $v]);

        /* ---------- documents ---------- */
        case 'GET /document':
            $kind = ($_GET['kind'] ?? '') === 'acceptance' ? 'acceptance' : 'certificate';
            $doc = ex_row($conn, 'SELECT * FROM exam_documents WHERE passport = ? AND kind = ? AND revoked = 0', 'ss', [$u['passport'], $kind]);
            $file = $doc ? exam_abs_path($doc['file_path']) : '';
            if (!$doc || !is_file($file)) ex_fail(404, 'Document not found.');
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="Nexora-' . ($kind === 'acceptance' ? 'Acceptance-Letter' : 'Exam-Certificate') . '-' . $doc['doc_no'] . '.pdf"');
            header('Content-Length: ' . filesize($file));
            header('Cache-Control: private, no-store');
            readfile($file);
            exit;

        default:
            ex_fail(404, 'Not found.');
    }
} catch (ExamErr $e) {
    ex_out(array_merge(['message' => $e->getMessage()], $e->extra), $e->status);
} catch (Throwable $e) {
    error_log('[exam api] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    ex_out(['message' => 'Something went wrong on our side. Please try again.'], 500);
}
