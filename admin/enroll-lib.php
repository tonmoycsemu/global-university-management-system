<?php
require_once __DIR__ . '/um-lib.php';

const EN_PREFIX = 'NXE';
/* academic statuses that cannot enroll */
const EN_BLOCKED_STATUS = ['graduated', 'suspended', 'expelled', 'dismissed', 'withdrawn', 'inactive', 'dropped'];

/* schema (runs once per request) */
function en_ensure_schema($conn)
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS course_enrollments (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            enroll_no VARCHAR(24) NOT NULL,
            student_ref INT(11) NOT NULL,
            semester_id INT(11) NOT NULL,
            semester_no TINYINT NOT NULL,
            fee_id INT(11) NULL DEFAULT NULL,
            total_credits DECIMAL(5,1) NOT NULL DEFAULT 0,
            gross_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            scholarship_pct TINYINT UNSIGNED NOT NULL DEFAULT 0,
            scholarship_ref VARCHAR(30) NOT NULL DEFAULT '',
            scholarship_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            net_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            currency VARCHAR(5) NOT NULL DEFAULT '\$',
            status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
            confirmed_at DATETIME NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ce_no (enroll_no),
            UNIQUE KEY uq_ce_student_sem (student_ref, semester_id),
            KEY idx_ce_fee (fee_id), KEY idx_ce_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS course_enrollment_items (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            enrollment_id INT(11) NOT NULL,
            course_id INT(11) NOT NULL,
            course_code VARCHAR(100) NOT NULL,
            course_title VARCHAR(255) NOT NULL DEFAULT '',
            credits DECIMAL(4,1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 1,
            KEY idx_cei_enr (enrollment_id),
            CONSTRAINT fk_cei_enr FOREIGN KEY (enrollment_id) REFERENCES course_enrollments(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS student_fee_items (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fee_id INT(11) NOT NULL,
            label VARCHAR(190) NOT NULL,
            qty DECIMAL(6,1) NULL DEFAULT NULL,
            rate DECIMAL(12,2) NULL DEFAULT NULL,
            amount DECIMAL(12,2) NOT NULL,
            kind ENUM('charge','discount') NOT NULL DEFAULT 'charge',
            sort_order INT NOT NULL DEFAULT 1,
            KEY idx_sfi_fee (fee_id),
            CONSTRAINT fk_sfi_fee FOREIGN KEY (fee_id) REFERENCES student_fees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        if (!um_col_exists($conn, 'student_fees', 'invoice_no')) {
            mysqli_query($conn, "ALTER TABLE student_fees ADD COLUMN invoice_no VARCHAR(24) NULL DEFAULT NULL AFTER id");
        }
    } catch (Throwable $e) {
        error_log('[en_ensure_schema] ' . $e->getMessage());
    }
}

/* Message in the student's language on the student site (nxr_tf comes from result-api.php), English everywhere else (admin, PDF). */
function en_t($key, $default, array $r = [])
{
    if (function_exists('nxr_tf')) return nxr_tf($key, $default, $r);
    foreach ($r as $k => $v) $default = str_replace('{' . $k . '}', (string) $v, $default);
    return $default;
}

/* money */
function en_currency($conn)
{
    static $c = null;
    if ($c !== null) return $c;
    $c = '$';
    try {
        $r = um_q($conn, "SELECT currency_symbol FROM tuition_page_settings WHERE id=1 LIMIT 1");
        if ($r && trim((string) $r[0]['currency_symbol']) !== '') $c = trim((string) $r[0]['currency_symbol']);
    } catch (Throwable $e) { }
    return $c;
}
function en_money($conn, $v)
{
    $v = (float) $v;
    return ($v < 0 ? '-' : '') . en_currency($conn) . number_format(abs($v), 2);
}
function en_credit($v) {
    $s = rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    return $s === '' ? '0' : $s;
}

/* need-based scholarship */

/* Suggested scholarship % from the need score (0-100) that the scholarship portal calculates. */
function en_suggest_percent($score)
{
    $s = (int) $score;
    if ($s >= 90) return 100;
    if ($s >= 80) return 75;
    if ($s >= 70) return 60;
    if ($s >= 60) return 50;
    if ($s >= 50) return 40;
    if ($s >= 40) return 30;
    if ($s >= 30) return 20;
    if ($s >= 15) return 10;
    return 0;
}
function en_suggest_rules() {
    return '90+ = 100%, 80-89 = 75%, 70-79 = 60%, 60-69 = 50%, 50-59 = 40%, 40-49 = 30%, 30-39 = 20%, 15-29 = 10%, below 15 = not eligible';
}

/* The student's approved scholarship (by Student ID or account e-mail), or null. */
function en_scholarship($conn, array $student)
{
    try {
        $r = um_q($conn, "SELECT ref_no, scholarship_type, approved_percent FROM scholarship_applications
                           WHERE status='approved' AND approved_percent IS NOT NULL AND approved_percent > 0
                             AND (student_ref=? OR (email<>'' AND email=?))
                           ORDER BY updated_at DESC, id DESC LIMIT 1", 'ss', [(string) $student['student_id'], (string) $student['email']]);
    } catch (Throwable $e) {
        return null;
    }
    if (!$r) return null;
    return ['percent' => min(100, (int) $r[0]['approved_percent']), 'ref' => (string) ($r[0]['ref_no'] ?? ''), 'type' => (string) $r[0]['scholarship_type']];
}

/* semester + courses */

/* the student may not enroll */
function en_blocked_reason(array $student)
{
    if (($student['status'] ?? 'active') !== 'active') return en_t('en_blocked_inactive', 'Your student record is inactive. Please contact the registrar office.');
    $as = strtolower(trim((string) ($student['academic_status'] ?? '')));
    if (in_array($as, EN_BLOCKED_STATUS, true)) return en_t('en_blocked_status', 'Your academic status is "{status}", so course enrollment is closed for you. Please contact the registrar office if this is wrong.',
        ['status' => function_exists('nxr_tv') ? nxr_tv((string) $student['academic_status']) : $student['academic_status']]);
    return '';
}

/* semester number after the last published result (1 for a new student) */
function en_next_no($conn, $studentRef)
{
    $r = um_q($conn, "SELECT MAX(semester_no) m
        FROM student_results
        WHERE student_ref=? AND status='Published'", 'i', [(int) $studentRef]);
    return (int) ($r[0]['m'] ?? 0) + 1;
}

/* the semester row the student can enroll in now, or null */
function en_open_semester($conn, $no)
{
    $r = um_q($conn, "SELECT *
        FROM semesters
        WHERE semester_no=? AND status IN ('active','upcoming')
        ORDER BY FIELD(status,'active','upcoming'), start_date, id
        LIMIT 1", 'i', [(int) $no]);
    return $r[0] ?? null;
}

/* curriculum courses of the student's program for semester $no */
function en_curriculum($conn, array $student, $no)
{
    $key = strtolower((string) $student['program']) . '_s' . (int) $no;
    return um_q($conn, "SELECT c.id AS course_id, c.course_code, c.name_en AS course_title, sc.credits
                          FROM department_semester_courses sc JOIN department_courses c ON c.id = sc.course_id
                         WHERE sc.department_id=? AND sc.semester_key=? ORDER BY sc.sort_order, sc.id", 'ss', [(string) $student['department_id'], $key]);
}

/* per-credit charges for this semester */
function en_rates($conn, array $semester)
{
    $summer = stripos((string) $semester['name'] . ' ' . (string) $semester['session_year'], 'summer') !== false;
    $tables = um_q($conn, "SELECT id, tab_label_en
        FROM tuition_tables
        WHERE type='credit' AND status='Active'
        ORDER BY sort_order, id");
    $pick = null;
    foreach ($tables as $t) {
        if ((stripos($t['tab_label_en'], 'summer') !== false) === $summer) {
            $pick = $t;
            break;
        }
    }
    if (!$pick && $tables) $pick = $tables[0];
    if (!$pick) return ['table' => '', 'lines' => []];
    $rows = um_q($conn, "SELECT label_en, in_state
        FROM tuition_rows
        WHERE table_id=? AND row_type='charge' AND in_state IS NOT NULL
        ORDER BY sort_order, id", 'i', [(int) $pick['id']]);
    $lines = [];
    foreach ($rows as $r) {
        $lbl = trim((string) $r['label_en']);
        $lbl = preg_replace('/\s*\(.*?\)\s*$/', '', $lbl);
        $lines[] = ['label' => $lbl, 'rate' => (float) $r['in_state']];
    }
    return ['table' => (string) $pick['tab_label_en'], 'lines' => $lines];
}

/* fee lines for $credits credits: charges, scholarship discount, totals */
function en_quote($conn, array $student, array $semester, $credits)
{
    $rates = en_rates($conn, $semester);
    $sch = en_scholarship($conn, $student);
    $lines = [];
    $gross = 0.0;
    $tuition = null;
    foreach ($rates['lines'] as $i => $l) {
        $amt = round($l['rate'] * $credits, 2);
        $gross += $amt;
        $label = preg_replace('/\s+per\s+credit\b/i', '', $l['label']);
        $lines[] = ['label' => $label, 'qty' => $credits, 'rate' => $l['rate'], 'amount' => $amt, 'kind' => 'charge'];
        if ($tuition === null && stripos($l['label'], 'tuition') !== false) $tuition = $amt;
    }
    if ($tuition === null && $lines) $tuition = $lines[0]['amount'];
    $disc = 0.0;
    if ($sch && $tuition) {
        $disc = round($tuition * $sch['percent'] / 100, 2);
        $lines[] = ['label' => 'Scholarship ' . $sch['percent'] . '% on tuition' . ($sch['ref'] !== '' ? ' (' . $sch['ref'] . ')' : ''), 'qty' => null, 'rate' => null, 'amount' => -$disc, 'kind' => 'discount'];
    }
    return [
        'table' => $rates['table'], 'lines' => $lines, 'rates' => $rates['lines'],
        'gross' => round($gross, 2), 'discount' => $disc, 'net' => round($gross - $disc, 2),
        'scholarship' => $sch, 'tuition_label' => $rates['lines'][0]['label'] ?? 'Tuition',
    ];
}

/* enrollment records */

function en_find($conn, $studentRef, $semesterId)
{
    $r = um_q($conn, "SELECT * FROM course_enrollments WHERE student_ref=? AND semester_id=? LIMIT 1", 'ii', [(int) $studentRef, (int) $semesterId]);
    return $r[0] ?? null;
}
function en_get($conn, $id)
{
    $r = um_q($conn, "SELECT * FROM course_enrollments WHERE id=? LIMIT 1", 'i', [(int) $id]);
    return $r[0] ?? null;
}
function en_by_fee($conn, $feeId)
{
    $r = um_q($conn, "SELECT * FROM course_enrollments WHERE fee_id=? LIMIT 1", 'i', [(int) $feeId]);
    return $r[0] ?? null;
}
function en_items($conn, $enrollId)
{
    return um_q($conn, "SELECT * FROM course_enrollment_items WHERE enrollment_id=? ORDER BY sort_order, id", 'i', [(int) $enrollId]);
}
function en_fee_items($conn, $feeId)
{
    return um_q($conn, "SELECT * FROM student_fee_items WHERE fee_id=? ORDER BY sort_order, id", 'i', [(int) $feeId]);
}
function en_paid($conn, $feeId)
{
    return round((float) um_q($conn, "SELECT COALESCE(SUM(amount),0) s FROM fee_payments WHERE fee_id=?", 'i', [(int) $feeId])[0]['s'], 2);
}
function en_new_no($conn)
{
    for ($i = 0; $i < 6; $i++) {
        $no = EN_PREFIX . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        if (!um_q($conn, "SELECT id FROM course_enrollments WHERE enroll_no=?", 's', [$no])) return $no;
    }
    throw new RuntimeException('Could not create an enrollment number.');
}

function en_save($conn, array $student, array $semester, array $courseIds, $by = 'student')
{
    $sid = (int) $student['id'];
    $no = (int) $semester['semester_no'];
    $all = [];
    foreach (en_curriculum($conn, $student, $no) as $c) $all[(int) $c['course_id']] = $c;
    $pick = [];
    foreach ($courseIds as $cid) {
        $cid = (int) $cid;
        if (isset($all[$cid])) $pick[$cid] = $all[$cid];
    }
    if (!$pick) throw new RuntimeException(en_t('en_err_choose', 'Choose at least one course.'));
    $credits = 0.0;
    foreach ($pick as $c) $credits += (float) $c['credits'];
    $q = en_quote($conn, $student, $semester, $credits);
    if (!$q['lines']) throw new RuntimeException(en_t('en_err_rates', 'The tuition rates are not set yet. Please contact the accounts office.'));

    mysqli_begin_transaction($conn);
    try {
        $en = um_q($conn, "SELECT * FROM course_enrollments WHERE student_ref=? AND semester_id=? FOR UPDATE", 'ii', [$sid, (int) $semester['id']]);
        $en = $en[0] ?? null;
        if ($en && $en['status'] === 'confirmed') throw new RuntimeException(en_t('en_err_confirmed', 'This enrollment is already confirmed and cannot be changed.'));
        if ($en && $en['fee_id'] && en_paid($conn, $en['fee_id']) > 0) throw new RuntimeException(en_t('en_err_paid', 'A payment has already been made for this enrollment, so the courses cannot be changed. Please contact the accounts office.'));

        $due = (string) ($semester['start_date'] ?? '');
        if ($due === '' || $due < date('Y-m-d', strtotime('+7 days'))) $due = date('Y-m-d', strtotime('+7 days'));
        $title = 'Semester fee - ' . $semester['name'];
        $feeId = $en && $en['fee_id'] && um_q($conn, "SELECT id FROM student_fees WHERE id=?", 'i', [(int) $en['fee_id']]) ? (int) $en['fee_id'] : 0;
        if ($feeId) {
            um_q($conn, "UPDATE student_fees SET title=?, amount=?, due_date=?, semester_id=? WHERE id=?", 'sdsii', [$title, $q['net'], $due, (int) $semester['id'], $feeId]);
            um_q($conn, "DELETE FROM student_fee_items WHERE fee_id=?", 'i', [$feeId]);
        } else {
            um_q($conn, "INSERT INTO student_fees (student_ref, semester_id, title, amount, due_date, created_by) VALUES (?,?,?,?,?,?)",
                'iisdss', [$sid, (int) $semester['id'], $title, $q['net'], $due, 'enrollment (' . $by . ')']);
            $feeId = (int) $GLOBALS['umLastId'];
            um_q($conn, "UPDATE student_fees SET invoice_no=? WHERE id=?", 'si', ['INV-' . date('Y') . '-' . str_pad((string) $feeId, 5, '0', STR_PAD_LEFT), $feeId]);
        }
        foreach ($q['lines'] as $i => $l) {
            um_q($conn, "INSERT INTO student_fee_items (fee_id, label, qty, rate, amount, kind, sort_order) VALUES (?,?,?,?,?,?,?)",
                'isdddsi', [$feeId, $l['label'], $l['qty'], $l['rate'], $l['amount'], $l['kind'], $i + 1]);
        }

        $sch = $q['scholarship'];
        $vals = [$credits, $q['gross'], $sch ? $sch['percent'] : 0, $sch ? $sch['ref'] : '', $q['discount'], $q['net'], en_currency($conn), $feeId];
        if ($en) {
            um_q($conn, "UPDATE course_enrollments
                SET total_credits=?, gross_amount=?, scholarship_pct=?, scholarship_ref=?, scholarship_amount=?, net_amount=?, currency=?, fee_id=?, status='pending', confirmed_at=NULL
                WHERE id=?",
                'ddisddsii', array_merge($vals, [(int) $en['id']]));
            $enId = (int) $en['id'];
            um_q($conn, "DELETE FROM course_enrollment_items WHERE enrollment_id=?", 'i', [$enId]);
        } else {
            um_q($conn, "INSERT INTO course_enrollments (total_credits, gross_amount, scholarship_pct, scholarship_ref, scholarship_amount, net_amount, currency, fee_id, enroll_no, student_ref, semester_id, semester_no)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)", 'ddisddsisiii', array_merge($vals, [en_new_no($conn), $sid, (int) $semester['id'], $no]));
            $enId = (int) $GLOBALS['umLastId'];
        }
        $i = 0;
        foreach ($pick as $c) {
            um_q($conn, "INSERT INTO course_enrollment_items (enrollment_id, course_id, course_code, course_title, credits, sort_order) VALUES (?,?,?,?,?,?)",
                'iissdi', [$enId, (int) $c['course_id'], $c['course_code'], $c['course_title'], (float) $c['credits'], ++$i]);
        }
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
    return en_get($conn, $enId);
}

/* Unpaid pending enrollment */
function en_refresh($conn, array $student, array $en)
{
    if ($en['status'] !== 'pending' || !$en['fee_id'] || en_paid($conn, $en['fee_id']) > 0) return $en;
    $sem = um_q($conn, "SELECT * FROM semesters WHERE id=?", 'i', [(int) $en['semester_id']]);
    if (!$sem) return $en;
    $q = en_quote($conn, $student, $sem[0], (float) $en['total_credits']);
    $pct = $q['scholarship'] ? $q['scholarship']['percent'] : 0;
    if (abs($q['net'] - (float) $en['net_amount']) < 0.005 && $pct === (int) $en['scholarship_pct']) return $en;
    try {
        return en_save($conn, $student, $sem[0], array_column(en_items($conn, $en['id']), 'course_id'), 'auto update');
    } catch (Throwable $e) {
        error_log('[en_refresh] ' . $e->getMessage());
        return $en;
    }
}

/* Call after any payment is added or removed */
function en_sync_fee($conn, $feeId)
{
    $en = en_by_fee($conn, $feeId);
    if (!$en || $en['status'] === 'cancelled') return $en;
    $fee = um_q($conn, "SELECT amount FROM student_fees WHERE id=?", 'i', [(int) $feeId]);
    if (!$fee) return $en;
    $full = en_paid($conn, $feeId) + 0.004 >= (float) $fee[0]['amount'];
    if ($full && $en['status'] !== 'confirmed') {
        um_q($conn, "UPDATE course_enrollments SET status='confirmed', confirmed_at=NOW() WHERE id=?", 'i', [(int) $en['id']]);
    } elseif (!$full && $en['status'] === 'confirmed') {
        um_q($conn, "UPDATE course_enrollments SET status='pending', confirmed_at=NULL WHERE id=?", 'i', [(int) $en['id']]);
    }
    return en_get($conn, $en['id']);
}

/* Removes an unpaid enrollment together with its fee. */
function en_cancel($conn, array $en)
{
    if ($en['status'] === 'confirmed') throw new RuntimeException('A confirmed enrollment cannot be cancelled here.');
    if ($en['fee_id'] && en_paid($conn, $en['fee_id']) > 0) throw new RuntimeException('A payment has been made for this enrollment. Please contact the accounts office.');
    mysqli_begin_transaction($conn);
    try {
        if ($en['fee_id']) um_q($conn, "DELETE FROM student_fees WHERE id=?", 'i', [(int) $en['fee_id']]);
        um_q($conn, "DELETE FROM course_enrollments WHERE id=?", 'i', [(int) $en['id']]);
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}

/* Admin deleted a semester fee: its enrollment goes with it. */
function en_fee_deleted($conn, $feeId)
{
    um_q($conn, "DELETE FROM course_enrollments WHERE fee_id=?", 'i', [(int) $feeId]);
}

/* scholarship change -> fees

/* Students that a scholarship application belongs to (by Student ID, else by e-mail). */
function en_students_of_application($conn, array $app)
{
    $ref = trim((string) ($app['student_ref'] ?? ''));
    $r = $ref !== '' ? um_q($conn, "SELECT * FROM students WHERE student_id=?", 's', [$ref]) : [];
    if (!$r && trim((string) ($app['email'] ?? '')) !== '') $r = um_q($conn, "SELECT * FROM students WHERE email=?", 's', [trim((string) $app['email'])]);
    return $r;
}

function en_apply_scholarship($conn, array $student)
{
    $out = ['updated' => 0, 'kept' => 0];
    $sch = en_scholarship($conn, $student);
    $pct = $sch ? (int) $sch['percent'] : 0;
    $ref = $sch ? $sch['ref'] : '';
    foreach (um_q($conn, "SELECT *
        FROM course_enrollments
        WHERE student_ref=? AND fee_id IS NOT NULL AND status<>'cancelled'", 'i', [(int) $student['id']]) as $en) {
        if ((int) $en['scholarship_pct'] === $pct && (string) $en['scholarship_ref'] === $ref) continue;
        $fee = um_q($conn, "SELECT * FROM student_fees WHERE id=?", 'i', [(int) $en['fee_id']]);
        if (!$fee) continue;
        $fee = $fee[0];
        $imported = strpos((string) $fee['created_by'], 'records import') === 0;
        $paid = en_paid($conn, $en['fee_id']);
        if ($en['status'] === 'confirmed' && !$imported) {
            $out['kept']++;
            continue;
        }

        $charges = um_q($conn, "SELECT *
            FROM student_fee_items
            WHERE fee_id=? AND kind='charge'
            ORDER BY sort_order, id", 'i', [(int) $en['fee_id']]);
        if (!$charges) continue;
        $gross = 0.0;
        $tuition = null;
        foreach ($charges as $c) {
            $gross += (float) $c['amount'];
            if ($tuition === null && stripos($c['label'], 'tuition') !== false) $tuition = (float) $c['amount'];
        }
        if ($tuition === null) $tuition = (float) $charges[0]['amount'];
        $disc = round($tuition * $pct / 100, 2);
        $net = round($gross - $disc, 2);

        mysqli_begin_transaction($conn);
        try {
            um_q($conn, "DELETE FROM student_fee_items WHERE fee_id=? AND kind='discount'", 'i', [(int) $en['fee_id']]);
            if ($disc > 0) {
                um_q($conn, "INSERT INTO student_fee_items (fee_id, label, qty, rate, amount, kind, sort_order) VALUES (?,?,NULL,NULL,?,'discount',?)",
                    'isdi', [(int) $en['fee_id'], 'Scholarship ' . $pct . '% on tuition' . ($ref !== '' ? ' (' . $ref . ')' : ''), -$disc, count($charges) + 1]);
            }
            um_q($conn, "UPDATE student_fees SET amount=? WHERE id=?", 'di', [$net, (int) $en['fee_id']]);
            um_q($conn, "UPDATE course_enrollments
                SET gross_amount=?, scholarship_pct=?, scholarship_ref=?, scholarship_amount=?, net_amount=?
                WHERE id=?",
                'disddi', [round($gross, 2), $pct, $ref, $disc, $net, (int) $en['id']]);
            if ($imported && $en['status'] === 'confirmed') {
                /* reconstructed payment follows the new amount */
                $pm = um_q($conn, "SELECT id, amount FROM fee_payments WHERE fee_id=? ORDER BY paid_at DESC, id DESC", 'i', [(int) $en['fee_id']]);
                if ($pm) {
                    $last = round((float) $pm[0]['amount'] + ($net - $paid), 2);
                    if ($last > 0) um_q($conn, "UPDATE fee_payments SET amount=? WHERE id=?", 'di', [$last, (int) $pm[0]['id']]);
                    else um_q($conn, "DELETE FROM fee_payments WHERE id=?", 'i', [(int) $pm[0]['id']]);
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
        en_sync_fee($conn, $en['fee_id']);
        $out['updated']++;
    }
    return $out;
}

/* past semesters (records from published results) */
function en_semester_for_no($conn, $no)
{
    $r = um_q($conn, "SELECT * FROM semesters WHERE semester_no=? ORDER BY id LIMIT 1", 'i', [(int) $no]);
    if ($r) return $r[0];
    $last = um_q($conn, "SELECT *
        FROM semesters
        WHERE semester_no IS NOT NULL AND semester_no < ?
        ORDER BY semester_no DESC, id DESC
        LIMIT 1", 'i', [(int) $no]);
    $seasons = ['Spring' => '-01-10', 'Summer' => '-05-10', 'Fall' => '-09-10'];
    $names = array_keys($seasons);
    $season = 'Spring';
    $year = (int) date('Y');
    if ($last && preg_match('/(Spring|Summer|Fall)\s+(\d{4})/i', (string) $last[0]['session_year'] . ' ' . (string) $last[0]['name'], $m)) {
        $i = array_search(ucfirst(strtolower($m[1])), $names, true) + ((int) $no - (int) $last[0]['semester_no']);
        $season = $names[$i % 3];
        $year = (int) $m[2] + intdiv($i, 3);
    }
    $start = $year . $seasons[$season];
    $end = date('Y-m-d', strtotime($start . ' +110 days'));
    um_q($conn, "INSERT INTO semesters (name, session_year, semester_no, start_date, end_date, status) VALUES (?,?,?,?,?,?)",
        'ssisss', ['Semester ' . (int) $no . ' - ' . $season . ' ' . $year, $season . ' ' . $year, (int) $no, $start, $end, $end < date('Y-m-d') ? 'completed' : 'upcoming']);
    return um_q($conn, "SELECT * FROM semesters WHERE id=?", 'i', [(int) $GLOBALS['umLastId']])[0];
}

function en_backfill_student($conn, array $student, $by = 'admin', $payMode = 'auto')
{
    $markPaid = $payMode === 'paid' || ($payMode === 'auto' && strtolower(trim((string) ($student['academic_status'] ?? ''))) === 'graduated');
    $sid = (int) $student['id'];
    $added = 0;
    $results = um_q($conn, "SELECT id, semester_no
        FROM student_results
        WHERE student_ref=? AND status='Published'
        ORDER BY semester_no", 'i', [$sid]);
    $codes = [];
    foreach (um_q($conn, "SELECT id, course_code FROM department_courses WHERE department_id=?", 's', [(string) $student['department_id']]) as $c) {
        $codes[strtoupper(trim($c['course_code']))] = (int) $c['id'];
    }
    foreach ($results as $res) {
        $sem = en_semester_for_no($conn, (int) $res['semester_no']);
        $have = en_find($conn, $sid, (int) $sem['id']);
        if ($have) {

            if ($markPaid && $have['fee_id'] && $have['status'] === 'pending' && en_paid($conn, $have['fee_id']) <= 0) {
                $hf = um_q($conn, "SELECT amount, created_by, due_date FROM student_fees WHERE id=?", 'i', [(int) $have['fee_id']]);
                if ($hf && strpos((string) $hf[0]['created_by'], 'records import') === 0 && (float) $hf[0]['amount'] > 0) {
                    $hw = date('Y-m-d 10:30:00', strtotime((string) ($hf[0]['due_date'] ?: date('Y-m-d')) . ' -7 days'));
                    um_q($conn, "INSERT INTO fee_payments (fee_id, student_ref, amount, method, txn_ref, received_by, note, paid_at) VALUES (?,?,?,?,?,?,?,?)",
                        'iidsssss', [(int) $have['fee_id'], $sid, (float) $hf[0]['amount'], 'bank', 'RCP-' . date('Ymd', strtotime($hw)) . '-' . strtoupper(bin2hex(random_bytes(3))), 'Accounts office', 'Semester fee paid at registration', $hw]);
                    en_sync_fee($conn, $have['fee_id']);
                    um_q($conn, "UPDATE course_enrollments SET confirmed_at=? WHERE id=?", 'si', [$hw, (int) $have['id']]);
                    $added++;
                }
            }
            continue;
        }
        $courses = um_q($conn, "SELECT course_code, course_title, credit
            FROM student_result_courses
            WHERE result_id=?
            ORDER BY sort_order, id", 'i', [(int) $res['id']]);
        if (!$courses) continue;
        $credits = 0.0;
        foreach ($courses as $c) $credits += (float) $c['credit'];
        $q = en_quote($conn, $student, $sem, $credits);
        if (!$q['lines']) throw new RuntimeException('The per-credit tuition rates are not set, so the fees cannot be calculated.');
        $start = (string) ($sem['start_date'] ?: date('Y-m-d'));
        $when = date('Y-m-d 10:30:00', strtotime($start . ' -7 days'));
        $sch = $q['scholarship'];

        mysqli_begin_transaction($conn);
        try {
            um_q($conn, "INSERT INTO student_fees (student_ref, semester_id, title, amount, due_date, created_by, created_at) VALUES (?,?,?,?,?,?,?)",
                'iisdsss', [$sid, (int) $sem['id'], 'Semester fee - ' . $sem['name'], $q['net'], $start, 'records import (' . $by . ')', $when]);
            $feeId = (int) $GLOBALS['umLastId'];
            um_q($conn, "UPDATE student_fees SET invoice_no=? WHERE id=?", 'si', ['INV-' . substr($start, 0, 4) . '-' . str_pad((string) $feeId, 5, '0', STR_PAD_LEFT), $feeId]);
            foreach ($q['lines'] as $i => $l) {
                um_q($conn, "INSERT INTO student_fee_items (fee_id, label, qty, rate, amount, kind, sort_order) VALUES (?,?,?,?,?,?,?)",
                    'isdddsi', [$feeId, $l['label'], $l['qty'], $l['rate'], $l['amount'], $l['kind'], $i + 1]);
            }
            $no = EN_PREFIX . '-' . substr($start, 0, 4) . '-' . strtoupper(bin2hex(random_bytes(4)));
            um_q($conn, "INSERT INTO course_enrollments (enroll_no, student_ref, semester_id, semester_no, fee_id, total_credits, gross_amount, scholarship_pct, scholarship_ref, scholarship_amount, net_amount, currency, status, confirmed_at, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                'siiiiddisddssss', [$no, $sid, (int) $sem['id'], (int) $res['semester_no'], $feeId, $credits, $q['gross'], $sch ? $sch['percent'] : 0, $sch ? $sch['ref'] : '', $q['discount'], $q['net'], en_currency($conn),
                    $markPaid ? 'confirmed' : 'pending', $markPaid ? $when : null, $when]);
            $enId = (int) $GLOBALS['umLastId'];
            foreach ($courses as $i => $c) {
                um_q($conn, "INSERT INTO course_enrollment_items (enrollment_id, course_id, course_code, course_title, credits, sort_order) VALUES (?,?,?,?,?,?)",
                    'iissdi', [$enId, $codes[strtoupper(trim($c['course_code']))] ?? 0, $c['course_code'], $c['course_title'], (float) $c['credit'], $i + 1]);
            }
            if ($markPaid && $q['net'] > 0) {
                $ref = 'RCP-' . date('Ymd', strtotime($when)) . '-' . strtoupper(bin2hex(random_bytes(3)));
                um_q($conn, "INSERT INTO fee_payments (fee_id, student_ref, amount, method, txn_ref, received_by, note, paid_at) VALUES (?,?,?,?,?,?,?,?)",
                    'iidsssss', [$feeId, $sid, $q['net'], 'bank', $ref, 'Accounts office', 'Semester fee paid at registration', $when]);
            }
            mysqli_commit($conn);
            $added++;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            throw $e;
        }
    }
    return $added;
}

function en_unpay_imported($conn, array $student)
{
    $n = 0;
    $fees = um_q($conn, "SELECT f.id FROM student_fees f JOIN course_enrollments e ON e.fee_id=f.id
                          WHERE e.student_ref=? AND f.created_by LIKE 'records import%'", 'i', [(int) $student['id']]);
    foreach ($fees as $f) {
        um_q($conn, "DELETE FROM fee_payments
            WHERE fee_id=? AND received_by='Accounts office' AND note='Semester fee paid at registration'", 'i', [(int) $f['id']]);
        $n += mysqli_affected_rows($conn) > 0 ? 1 : 0;
        en_sync_fee($conn, $f['id']);
    }
    return $n;
}

/* financial statement (all semesters) */
function en_statement_data($conn, array $student)
{
    $rows = um_q($conn, "SELECT e.*, s.name AS semester_name, s.session_year,
                                (SELECT COALESCE(SUM(p.amount),0) FROM fee_payments p WHERE p.fee_id=e.fee_id) AS paid,
                                (SELECT COUNT(*) FROM course_enrollment_items i WHERE i.enrollment_id=e.id) AS n_courses
                           FROM course_enrollments e LEFT JOIN semesters s ON s.id=e.semester_id
                          WHERE e.student_ref=? ORDER BY e.semester_no, e.id", 'i', [(int) $student['id']]);
    $t = ['semesters' => 0, 'confirmed' => 0, 'courses' => 0, 'credits' => 0.0, 'gross' => 0.0, 'scholarship' => 0.0, 'net' => 0.0, 'paid' => 0.0];
    foreach ($rows as $r) {
        $t['semesters']++;
        if ($r['status'] === 'confirmed') $t['confirmed']++;
        $t['courses'] += (int) $r['n_courses'];
        $t['credits'] += (float) $r['total_credits'];
        $t['gross'] += (float) $r['gross_amount'];
        $t['scholarship'] += (float) $r['scholarship_amount'];
        $t['net'] += (float) $r['net_amount'];
        $t['paid'] += (float) $r['paid'];
    }
    $t['balance'] = round(max(0, $t['net'] - $t['paid']), 2);
    $pays = um_q($conn, "SELECT p.*, e.semester_no
        FROM fee_payments p
        JOIN course_enrollments e ON e.fee_id=p.fee_id
        WHERE e.student_ref=?
        ORDER BY p.paid_at, p.id", 'i', [(int) $student['id']]);
    return ['rows' => $rows, 'totals' => $t, 'payments' => $pays];
}

function en_statement_issue($conn, array $student, $by = 'student')
{
    require_once dirname(__DIR__) . '/includes/transcript-lib.php';
    tr_ensure_schema($conn);
    $d = en_statement_data($conn, $student);
    if (!$d['rows']) throw new RuntimeException('No enrollment records yet.');
    $t = $d['totals'];
    $snap = [
        'name' => (string) $student['full_name'], 'student_id' => (string) $student['student_id'],
        'program' => function_exists('nxr_program_label') ? nxr_program_label((string) $student['department_id'], (string) $student['program'], 'en') : strtoupper((string) $student['program']),
        'semesters' => $t['semesters'], 'credits' => en_credit($t['credits']), 'currency' => en_currency($conn),
        'net' => round($t['net'], 2), 'scholarship' => round($t['scholarship'], 2), 'paid' => round($t['paid'], 2), 'balance' => $t['balance'],
        'list' => array_map(function ($r) {
            return [(int) $r['semester_no'], $r['enroll_no'], (float) $r['net_amount'], (float) $r['paid']];
        }, $d['rows']),
    ];
    $hash = hash('sha256', json_encode($snap));
    $same = um_q($conn, "SELECT *
        FROM student_documents
        WHERE student_ref=? AND kind='statement' AND data_hash=? AND revoked=0
        ORDER BY id DESC
        LIMIT 1", 'is', [(int) $student['id'], $hash]);
    if ($same) return $same[0];
    for ($i = 0; $i < 6; $i++) {
        $no = 'NXS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        if (!um_q($conn, "SELECT id FROM student_documents WHERE doc_no=?", 's', [$no])) break;
    }
    um_q($conn, "INSERT INTO student_documents (doc_no, kind, student_ref, student_code, snapshot, data_hash, issued_at, issued_by) VALUES (?,?,?,?,?,?,?,?)",
        'ssisssss', [$no, 'statement', (int) $student['id'], (string) $student['student_id'], json_encode($snap, JSON_UNESCAPED_UNICODE), $hash, date('Y-m-d H:i:s'), substr((string) $by, 0, 120)]);
    return um_q($conn, "SELECT * FROM student_documents WHERE doc_no=?", 's', [$no])[0];
}

function en_statement_page($p, $no, $page, $total)
{
    if ($page === 1) {
        exam_pdf_frame($p, 'Student Financial Statement', 'Office of Accounts & Finance - Nexora University');
    } else {
        $p->addPage();
        $p->setDrawColor(15, 29, 58)->setLineWidth(1.2)->rect(8, 8, 194, 281);
        $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->rect(11, 11, 188, 275);
        $p->setTextColor(15, 29, 58)->setFont('times', 'B', 12)->text(18, 22, 'Nexora University - Student Financial Statement');
        $p->setTextColor(100)->setFont('helvetica', '', 8)->textRight(192, 22, 'continued');
        $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->line(18, 25, 192, 25);
    }
    $p->setTextColor(120)->setFont('helvetica', '', 7.5)->textCenter(283, 'Statement No: ' . $no . '   |   Page ' . $page . ($total ? ' of ' . $total : ''));
    return $page === 1 ? 76 : 33;
}

function en_statement_pdf($conn, array $student, array $doc, $total = 0)
{
    require_once dirname(__DIR__) . '/includes/exam/lib.php';
    if (!$total) {
        $GLOBALS['en_st_pages'] = 0;
        en_statement_pdf($conn, $student, $doc, -1);
        return en_statement_pdf($conn, $student, $doc, (int) $GLOBALS['en_st_pages']);
    }
    if ($total < 0) $total = 0;
    $d = en_statement_data($conn, $student);
    $t = $d['totals'];
    $cur = en_currency($conn);
    $money = function ($v) use ($cur) {
        $v = (float) $v;
        return ($v < 0 ? '-' : '') . $cur . number_format(abs($v), 2);
    };
    $no = $doc['doc_no'];
    $p = new NxPdf();
    $p->setTitle('Student Financial Statement - ' . $no);
    $page = 1;
    $y = en_statement_page($p, $no, $page, $total);

    $dept = function_exists('nxr_dept_label') ? nxr_dept_label((string) $student['department_id'], 'en') : strtoupper((string) $student['department_id']);
    $prog = function_exists('nxr_program_label') ? nxr_program_label((string) $student['department_id'], (string) $student['program'], 'en') : strtoupper((string) $student['program']);
    $rows = [
        ['Student Name', $student['full_name'], 'Student ID', $student['student_id']],
        ['Department', $dept, 'Registration No.', ($student['reg_no'] ?? '') !== '' ? $student['reg_no'] : '-'],
        ['Program', $prog, 'Batch', ($student['batch'] ?? '') !== '' ? $student['batch'] : '-'],
        ['Academic Status', ($student['academic_status'] ?? '') ?: 'Active', 'Statement Date', date('j F Y', strtotime($doc['issued_at']))],
    ];
    $p->setFillColor(250, 251, 253)->setDrawColor(221, 226, 234)->setLineWidth(0.3)->rect(18, $y, 174, 30, 'FD');
    $ry = $y + 7;
    foreach ($rows as $r) {
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(22, $ry, $r[0]);
        $p->setTextColor(20);
        en_fit($p, 49, $ry, 58, $r[1], 'B', 9.5);
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(112, $ry, $r[2]);
        $p->setTextColor(20);
        en_fit($p, 140, $ry, 50, $r[3], 'B', 9.5);
        $ry += 6.6;
    }
    $y += 36;

    /* summary boxes */
    $boxes = [['SEMESTERS', (string) $t['semesters']], ['CREDITS', en_credit($t['credits'])], ['TOTAL FEES', $money($t['gross'])],
        ['SCHOLARSHIP', $money($t['scholarship'])], ['TOTAL PAID', $money($t['paid'])], ['BALANCE', $money($t['balance'])]];
    foreach ($boxes as $i => $b) {
        $bx = 18 + $i * 29.2;
        $p->setFillColor(252, 248, 240)->setDrawColor(221, 210, 180)->setLineWidth(0.3)->rect($bx, $y, 27.6, 16, 'FD');
        $p->setTextColor(110)->setFont('helvetica', '', 6.3)->textCenter($y + 5.5, $b[0], $bx, 27.6);
        $p->setTextColor($i === 5 && $t['balance'] > 0 ? 180 : ($i === 4 ? 31 : 122), $i === 5 && $t['balance'] > 0 ? 35 : ($i === 4 ? 122 : 16), $i === 5 && $t['balance'] > 0 ? 24 : ($i === 4 ? 77 : 38));
        en_fit($p, $bx + 1, $y + 12, 25.6, $b[1], 'B', 10.5, 7);
    }
    $y += 24;

    /* semester-wise table */
    $head = function ($y) use ($p) {
        $p->setFillColor(244, 246, 251)->setDrawColor(211, 218, 230)->setLineWidth(0.3)->rect(18, $y - 4.6, 174, 7, 'FD');
        $p->setTextColor(80)->setFont('helvetica', 'B', 7);
        $p->text(20, $y, 'SEMESTER');
        $p->text(62, $y, 'ENROLLMENT NO.');
        $p->textRight(108, $y, 'CREDITS');
        $p->textRight(130, $y, 'FEES');
        $p->textRight(152, $y, 'SCHOLARSHIP');
        $p->textRight(172, $y, 'PAID');
        $p->textRight(190, $y, 'BALANCE');
        return $y + 7;
    };
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10.5)->text(18, $y, 'Semester-wise fees and payments');
    $y = $head($y + 7);
    foreach ($d['rows'] as $r) {
        if ($y > 268) {
            $y = en_statement_page($p, $no, ++$page, $total);
            $y = $head($y + 4);
        }
        $bal = max(0, (float) $r['net_amount'] - (float) $r['paid']);
        $p->setTextColor(30);
        en_fit($p, 20, $y, 41, $r['semester_name'] ?: ('Semester ' . $r['semester_no']), '', 8.3, 6.5);
        en_fit($p, 62, $y, 32, $r['enroll_no'], '', 7.8, 6.5);
        $p->setFont('helvetica', '', 8.3)->textRight(108, $y, en_credit($r['total_credits']));
        $p->textRight(130, $y, $money($r['gross_amount']));
        $p->setTextColor(31, 122, 77)->textRight(152, $y, (float) $r['scholarship_amount'] > 0 ? '-' . $money($r['scholarship_amount']) . ' (' . (int) $r['scholarship_pct'] . '%)' : '-');
        $p->setTextColor(30)->textRight(172, $y, $money($r['paid']));
        $p->setTextColor($bal > 0.004 ? 180 : 30, $bal > 0.004 ? 35 : 30, $bal > 0.004 ? 24 : 30)->setFont('helvetica', 'B', 8.3)->textRight(190, $y, $money($bal));
        $p->setDrawColor(235, 238, 243)->setLineWidth(0.2)->line(18, $y + 2.2, 192, $y + 2.2);
        $y += 6.2;
    }
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.4)->line(18, $y - 3.4, 192, $y - 3.4);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 8.5)->text(20, $y + 1, 'Total');
    $p->textRight(108, $y + 1, en_credit($t['credits']));
    $p->textRight(130, $y + 1, $money($t['gross']));
    $p->textRight(152, $y + 1, $t['scholarship'] > 0 ? '-' . $money($t['scholarship']) : '-');
    $p->textRight(172, $y + 1, $money($t['paid']));
    $p->textRight(190, $y + 1, $money($t['balance']));
    $y += 12;

    /* payment register */
    if ($y > 250) {
        $y = en_statement_page($p, $no, ++$page, $total);
    }
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10.5)->text(18, $y, 'Payment register');
    $y += 6.5;
    $phead = function ($y) use ($p) {
        $p->setTextColor(100)->setFont('helvetica', 'B', 7);
        $p->text(20, $y, 'DATE');
        $p->text(52, $y, 'RECEIPT / REFERENCE');
        $p->text(100, $y, 'SEMESTER');
        $p->text(124, $y, 'METHOD');
        $p->textRight(190, $y, 'AMOUNT');
        $p->setDrawColor(201, 155, 50)->setLineWidth(0.3)->line(18, $y + 1.6, 192, $y + 1.6);
        return $y + 5.6;
    };
    $y = $phead($y);
    foreach ($d['payments'] as $pm) {
        if ($y > 272) {
            $y = en_statement_page($p, $no, ++$page, $total);
            $y = $phead($y);
        }
        $p->setTextColor(40)->setFont('helvetica', '', 8);
        $p->text(20, $y, date('d M Y', strtotime($pm['paid_at'])));
        en_fit($p, 52, $y, 46, $pm['txn_ref'], '', 8, 6.5);
        $p->setFont('helvetica', '', 8)->text(100, $y, 'Semester ' . (int) $pm['semester_no']);
        $p->text(124, $y, en_method_label($pm['method']) . ($pm['card_last4'] ? ' **' . $pm['card_last4'] : ''));
        $p->setFont('helvetica', 'B', 8)->textRight(190, $y, $money($pm['amount']));
        $y += 5;
    }
    if (!$d['payments']) {
        $p->setTextColor(120)->setFont('helvetica', '', 8)->text(20, $y, 'No payments recorded.');
        $y += 5;
    }

    /* clearance + verification */
    if ($y > 230) {
        $y = en_statement_page($p, $no, ++$page, $total);
    }
    $y = max($y + 6, 232);
    $clear = $t['balance'] <= 0.004;
    $p->setDrawColor($clear ? 31 : 180, $clear ? 122 : 35, $clear ? 77 : 24)->setLineWidth(0.8)->rect(142, $y - 14, 48, 10);
    $p->setTextColor($clear ? 31 : 180, $clear ? 122 : 35, $clear ? 77 : 24)->setFont('helvetica', 'B', 10)->textCenter($y - 7.4, $clear ? 'ALL DUES CLEARED' : 'BALANCE OUTSTANDING', 142, 48);
    $url = exam_verify_url($conn, $no);
    $p->qr(NxQr::matrix($url, 'M'), 20, $y - 14, 30);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9)->text(55, $y - 7, 'Statement No: ' . $no);
    $p->setTextColor(60)->setFont('helvetica', '', 8.5)->text(55, $y - 1.5, 'Issued: ' . date('j F Y', strtotime($doc['issued_at'])));
    $p->setFont('helvetica', '', 7.5)->text(55, $y + 4, 'Scan the QR code or open:');
    en_fit($p, 55, $y + 8, 80, $url, '', 7, 5.5);
    $p->setDrawColor(120)->setLineWidth(0.3)->line(142, $y + 12, 190, $y + 12);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9.5)->textCenter($y + 17, 'Accounts Officer', 142, 48);
    $p->setTextColor(90)->setFont('helvetica', '', 8.5)->textCenter($y + 21.5, 'Nexora University', 142, 48);

    $GLOBALS['en_st_pages'] = $page;
    return $p->output();
}

function en_send_statement($conn, array $student, $by = 'student')
{
    $doc = en_statement_issue($conn, $student, $by);
    $pdf = en_statement_pdf($conn, $student, $doc);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="financial-statement-' . $doc['doc_no'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

/* enrollment slip PDF */

/* everything the slip and the verify page show */
function en_slip_data($conn, array $en)
{
    $st = um_q($conn, "SELECT * FROM students WHERE id=?", 'i', [(int) $en['student_ref']]);
    $sem = um_q($conn, "SELECT * FROM semesters WHERE id=?", 'i', [(int) $en['semester_id']]);
    $fee = $en['fee_id'] ? um_q($conn, "SELECT * FROM student_fees WHERE id=?", 'i', [(int) $en['fee_id']]) : [];
    return [
        'student'  => $st[0] ?? [],
        'semester' => $sem[0] ?? [],
        'fee'      => $fee[0] ?? [],
        'items'    => en_items($conn, $en['id']),
        'lines'    => $en['fee_id'] ? en_fee_items($conn, $en['fee_id']) : [],
        'payments' => $en['fee_id'] ? um_q($conn, "SELECT * FROM fee_payments WHERE fee_id=? ORDER BY paid_at, id", 'i', [(int) $en['fee_id']]) : [],
        'paid'     => $en['fee_id'] ? en_paid($conn, $en['fee_id']) : 0,
    ];
}

function en_method_label($m)
{
    $l = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'credit' => 'Credit card', 'debit' => 'Debit card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket',
        'cash' => 'Cash', 'bank' => 'Bank transfer', 'card' => 'Card (POS)', 'mobile' => 'Mobile banking'];
    return $l[$m] ?? ucfirst((string) $m);
}

/* PDF bytes of a confirmed enrollment */
function en_slip_pdf($conn, array $en)
{
    require_once dirname(__DIR__) . '/includes/exam/lib.php';   // NxPdf, NxQr, exam_verify_url()
    $d = en_slip_data($conn, $en);
    $s = $d['student'];
    $cur = (string) ($en['currency'] ?: en_currency($conn));
    $money = function ($v) use ($cur) {
        $v = (float) $v;
        return ($v < 0 ? '-' : '') . $cur . number_format(abs($v), 2);
    };
    $deptName = function_exists('nxr_dept_label') ? nxr_dept_label((string) $s['department_id'], 'en') : (um_departments($conn)[$s['department_id']] ?? strtoupper((string) $s['department_id']));
    $progName = function_exists('nxr_program_label') ? nxr_program_label((string) $s['department_id'], (string) $s['program'], 'en') : strtoupper((string) $s['program']);
    $no = $en['enroll_no'];

    $p = new NxPdf();
    $p->setTitle('Course Enrollment Slip - ' . $no);
    exam_pdf_frame($p, 'Course Enrollment Slip', 'Office of the Registrar - Nexora University');
    $p->setTextColor(120)->setFont('helvetica', '', 7.5)->textCenter(283, 'Enrollment No: ' . $no . '   |   Computer-generated document, valid without a wet signature when verified by QR');

    /* PAID stamp */
    $p->setDrawColor(31, 122, 77)->setLineWidth(0.9)->rect(156, 16, 36, 14);
    $p->setTextColor(31, 122, 77)->setFont('helvetica', 'B', 17)->textCenter(25.6, 'PAID', 156, 36);
    $p->setFont('helvetica', '', 6.5)->textCenter(28.6, date('d M Y', strtotime((string) ($en['confirmed_at'] ?: 'now'))), 156, 36);

    /* student box */
    $y = 76;
    $rows = [
        ['Student Name', $s['full_name'] ?? '', 'Student ID', $s['student_id'] ?? ''],
        ['Department', $deptName, 'Registration No.', ($s['reg_no'] ?? '') !== '' ? $s['reg_no'] : '-'],
        ['Program', $progName, 'Batch', ($s['batch'] ?? '') !== '' ? $s['batch'] : '-'],
        ['Semester', ($d['semester']['name'] ?? ('Semester ' . $en['semester_no'])), 'Enrollment No.', $no],
    ];
    $p->setFillColor(250, 251, 253)->setDrawColor(221, 226, 234)->setLineWidth(0.3)->rect(18, $y, 174, 30, 'FD');
    $ry = $y + 7;
    foreach ($rows as $r) {
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(22, $ry, $r[0]);
        $p->setTextColor(20);
        en_fit($p, 49, $ry, 58, $r[1], 'B', 9.5);
        $p->setTextColor(100)->setFont('helvetica', '', 8)->text(112, $ry, $r[2]);
        $p->setTextColor(20);
        en_fit($p, 140, $ry, 50, $r[3], 'B', 9.5);
        $ry += 6.6;
    }
    $y += 37;

    /* courses */
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10.5)->text(18, $y, 'Enrolled courses');
    $y += 6;
    $p->setTextColor(100)->setFont('helvetica', 'B', 7.5);
    $p->textRight(25, $y, '#');
    $p->text(29, $y, 'COURSE CODE');
    $p->text(58, $y, 'COURSE TITLE');
    $p->textRight(190, $y, 'CREDITS');
    $p->setDrawColor(201, 155, 50)->setLineWidth(0.3)->line(18, $y + 1.8, 192, $y + 1.8);
    $y += 6.3;
    foreach ($d['items'] as $i => $c) {
        $p->setTextColor(30)->setFont('helvetica', '', 9);
        $p->textRight(25, $y, (string) ($i + 1));
        en_fit($p, 29, $y, 27, $c['course_code'], '', 9);
        en_fit($p, 58, $y, 112, $c['course_title'], '', 9);
        $p->setFont('helvetica', '', 9)->textRight(190, $y, en_credit($c['credits']));
        $y += 5.4;
    }
    $p->setDrawColor(221, 226, 234)->line(18, $y - 3.4, 192, $y - 3.4);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9)->text(58, $y + 1, 'Total credits');
    $p->textRight(190, $y + 1, en_credit($en['total_credits']));
    $y += 10;

    /* fee breakdown (left) + payments (right) */
    $top = $y;
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10.5)->text(18, $y, 'Semester fee');
    $y += 6;
    foreach ($d['lines'] as $l) {
        $lbl = $l['label'] . ($l['qty'] !== null && $l['rate'] !== null ? ' (' . en_credit($l['qty']) . ' x ' . $money($l['rate']) . ')' : '');
        $p->setTextColor($l['kind'] === 'discount' ? 31 : 40, $l['kind'] === 'discount' ? 122 : 40, $l['kind'] === 'discount' ? 77 : 40);
        en_fit($p, 18, $y, 66, $lbl, '', 8.5, 6.5);
        $p->setFont('helvetica', '', 8.5)->textRight(104, $y, $money($l['amount']));
        $y += 5;
    }
    $p->setDrawColor(201, 155, 50)->line(18, $y - 2.6, 104, $y - 2.6);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9.5)->text(18, $y + 1.5, 'Total payable');
    $p->textRight(104, $y + 1.5, $money($en['net_amount']));
    $p->setTextColor(31, 122, 77)->setFont('helvetica', 'B', 9)->text(18, $y + 7, 'Paid');
    $p->textRight(104, $y + 7, $money($d['paid']));
    $p->setTextColor(60)->setFont('helvetica', '', 9)->text(18, $y + 12.5, 'Balance due');
    $p->textRight(104, $y + 12.5, $money(max(0, (float) $en['net_amount'] - $d['paid'])));
    $leftEnd = $y + 14;

    $y = $top;
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 10.5)->text(114, $y, 'Payments');
    $y += 6;
    foreach ($d['payments'] as $pm) {
        $p->setTextColor(40)->setFont('helvetica', 'B', 8.3)->text(114, $y, $pm['txn_ref']);
        $p->setFont('helvetica', 'B', 8.3)->textRight(192, $y, $money($pm['amount']));
        $p->setTextColor(100)->setFont('helvetica', '', 7.3)->text(114, $y + 3.6, date('d M Y, g:i A', strtotime($pm['paid_at'])) . ' - ' . en_method_label($pm['method']) . ($pm['card_last4'] ? ' **' . $pm['card_last4'] : ''));
        $y += 9;
    }
    $y = max($leftEnd, $y) + 6;

    /* verification block at the bottom */
    $y = max($y, 226);
    $url = exam_verify_url($conn, $no);
    $p->qr(NxQr::matrix($url, 'M'), 20, $y, 30);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9)->text(55, $y + 7, 'Enrollment No: ' . $no);
    $p->setTextColor(60)->setFont('helvetica', '', 8.5)->text(55, $y + 12.5, 'Confirmed: ' . date('j F Y', strtotime((string) ($en['confirmed_at'] ?: 'now'))));
    $p->setFont('helvetica', '', 7.5)->text(55, $y + 18, 'Scan the QR code or open:');
    en_fit($p, 55, $y + 22, 80, $url, '', 7, 5.5);
    $sign = dirname(__DIR__) . '/assets/images/exam/sign-cert.jpg';
    if (is_file($sign)) $p->image($sign, 148, $y + 1, 38);
    $p->setDrawColor(120)->setLineWidth(0.3)->line(142, $y + 20, 190, $y + 20);
    $p->setTextColor(15, 29, 58)->setFont('helvetica', 'B', 9.5)->textCenter($y + 25, 'Registrar', 142, 48);
    $p->setTextColor(90)->setFont('helvetica', '', 8.5)->textCenter($y + 29.5, 'Nexora University', 142, 48);
    return $p->output();
}

/* writes text that fits in $w mm (smaller font, then "...") */
function en_fit($p, $x, $y, $w, $s, $style, $size, $min = 6.5)
{
    $s = (string) $s;
    for ($sz = $size; $sz >= $min; $sz -= 0.5) {
        $p->setFont('helvetica', $style, $sz);
        if ($p->width($s) <= $w) break;
    }
    if ($p->width($s) > $w) {
        while ($s !== '' && $p->width($s . '...') > $w) $s = mb_substr($s, 0, -1, 'UTF-8');
        $s = rtrim($s) . '...';
    }
    return $p->text($x, $y, $s);
}

function en_send_slip($conn, array $en)
{
    $pdf = en_slip_pdf($conn, $en);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="enrollment-slip-' . $en['enroll_no'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}
