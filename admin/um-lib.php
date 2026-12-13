<?php
/* Shared helpers for the new university-management admin pages. */

function um_e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function um_csrf()
{
    if (empty($_SESSION['um_csrf'])) $_SESSION['um_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['um_csrf'];
}
function um_csrf_field() { return '<input type="hidden" name="csrf" value="' . um_e(um_csrf()) . '">'; }
function um_csrf_ok()
{
    return !empty($_SESSION['um_csrf']) && isset($_POST['csrf']) && hash_equals($_SESSION['um_csrf'], (string) $_POST['csrf']);
}

function um_flash($type, $text) { $_SESSION['um_flash'] = ['type' => $type, 'text' => $text]; }
function um_flash_get()
{
    $f = $_SESSION['um_flash'] ?? null;
    unset($_SESSION['um_flash']);
    return $f;
}
function um_redirect($url) { header('Location: ' . $url); exit(); }

function um_admin_name()
{
    return (string) ($_SESSION['admin_username'] ?? ('admin #' . (int) ($_SESSION['admin_id'] ?? 0)));
}

/* one prepared query; returns rows (SELECT) or true (write). insert id in $umLastId */
function um_q($conn, $sql, $types = '', array $params = [])
{
    global $umLastId;
    $st = mysqli_prepare($conn, $sql);
    if (!$st) throw new RuntimeException('Query failed: ' . mysqli_error($conn));
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $umLastId = mysqli_stmt_insert_id($st);
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : true;
    mysqli_stmt_close($st);
    return $rows;
}

/* departments: [department_id => English label] */
function um_departments($conn)
{
    static $d = null;
    if ($d !== null) return $d;
    $d = [];
    try {
        $r = mysqli_query($conn, "SELECT department_id, crumb_label_en FROM department_breadcrumbs ORDER BY id");
        while ($r && ($row = mysqli_fetch_assoc($r))) {
            if (!isset($d[$row['department_id']])) $d[$row['department_id']] = trim($row['crumb_label_en']) !== '' ? $row['crumb_label_en'] : strtoupper($row['department_id']);
        }
    } catch (Throwable $e) { }
    if (!$d) {
        try {
            $r = mysqli_query($conn, "SELECT DISTINCT department_id FROM department_courses ORDER BY department_id");
            while ($r && ($row = mysqli_fetch_assoc($r))) $d[$row['department_id']] = strtoupper($row['department_id']);
        } catch (Throwable $e) { }
    }
    return $d;
}

/* Translation languages stored in extra columns (English stays in the original column). */
const UM_TR_LANGS = ['bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

/* <field>_bn/_fr/_es/_ru from the submitted form, trimmed and cut to $max characters. */
function um_tr_post($field, $max)
{
    $o = [];
    foreach (UM_TR_LANGS as $l => $n) $o[$l] = mb_substr(trim((string) ($_POST[$field . '_' . $l] ?? '')), 0, $max);
    return $o;
}

/* Course names of a department course in every language: ['bn' => ..., 'fr' => ..., ...] (empty array when the course is unknown). */
function um_course_tr($conn, $dept, $code)
{
    try {
        $r = um_q($conn, "SELECT name_bn, name_fr, name_es, name_ru FROM department_courses WHERE department_id=? AND course_code=? LIMIT 1", 'ss', [(string) $dept, (string) $code]);
    } catch (Throwable $e) { return []; }
    if (!$r) return [];
    $o = [];
    foreach (UM_TR_LANGS as $l => $n) $o[$l] = trim((string) ($r[0]['name_' . $l] ?? ''));
    return $o;
}

/* Fills empty translations with the ones of the department course. */
function um_fill_course_tr($conn, array $tr, $dept, $code)
{
    $auto = um_course_tr($conn, $dept, $code);
    foreach (UM_TR_LANGS as $l => $n) if (($tr[$l] ?? '') === '' && !empty($auto[$l])) $tr[$l] = mb_substr($auto[$l], 0, 255);
    return $tr;
}

/* Four inputs (Bangla, French, Spanish, Russian) for one translated field. $get(key) returns the current value. */
function um_tr_inputs($field, $label, $max, callable $get, $placeholder = '')
{
    $h = '';
    foreach (UM_TR_LANGS as $l => $n) {
        $id = 'tr_' . $field . '_' . $l;
        $h .= '<div><label for="' . um_e($id) . '">' . um_e($label . ' (' . $n . ')') . '</label>'
            . '<input id="' . um_e($id) . '" type="text" name="' . um_e($field . '_' . $l) . '" maxlength="' . (int) $max . '" placeholder="' . um_e($placeholder) . '" value="' . um_e($get($field . '_' . $l)) . '"></div>';
    }
    return $h;
}

function um_semesters($conn)
{
    $out = [];
    try {
        $r = mysqli_query($conn, "SELECT * FROM semesters ORDER BY (status='active') DESC, start_date DESC, id DESC");
        while ($r && ($row = mysqli_fetch_assoc($r))) $out[(int) $row['id']] = $row;
    } catch (Throwable $e) { }
    return $out;
}

const UM_DAYS = ['Sat' => 'Saturday', 'Sun' => 'Sunday', 'Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday'];

function um_time($t) { return $t ? date('g:i A', strtotime($t)) : ''; }
function um_money($v) { return number_format((float) $v, 2); }

/* marks (0-100) -> grade letter, same scale as the result page */
function um_grade_from_marks($m)
{
    $m = (float) $m;
    if ($m >= 80) return 'A+';
    if ($m >= 75) return 'A';
    if ($m >= 70) return 'A-';
    if ($m >= 65) return 'B+';
    if ($m >= 60) return 'B';
    if ($m >= 55) return 'B-';
    if ($m >= 50) return 'C+';
    if ($m >= 45) return 'C';
    if ($m >= 40) return 'D';
    return 'F';
}

function um_valid_date($s)
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $s);
    return $d && $d->format('Y-m-d') === $s;
}
function um_valid_time($s) { return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $s); }

/* fee status from totals */
function um_fee_status($amount, $paid)
{
    if ($paid + 0.004 >= $amount) return 'Paid';
    if ($paid > 0) return 'Partial';
    return 'Unpaid';
}

/* Fee list of one student with paid / due, newest first. */
function um_student_fees($conn, $studentRef)
{
    return um_q($conn,
        "SELECT f.*, COALESCE(SUM(p.amount),0) AS paid
           FROM student_fees f LEFT JOIN fee_payments p ON p.fee_id = f.id
          WHERE f.student_ref = ? GROUP BY f.id ORDER BY f.created_at DESC, f.id DESC", 'i', [(int) $studentRef]);
}
