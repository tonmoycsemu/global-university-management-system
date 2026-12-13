<?php
include("config.php");
if (session_status() === PHP_SESSION_NONE) { session_start(); }

$nxAjax = isset($_GET['ajax']) || $_SERVER['REQUEST_METHOD'] === 'POST';
if (!isset($_SESSION['admin_id'])) {
    if ($nxAjax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please login again.']);
        exit();
    }
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/* ---------- find the mysqli connection created by config.php ---------- */
$NX_DB = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link', 'connection', 'dbh', 'mysql'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) { $NX_DB = $$__v; break; }
}
if (!$NX_DB) { die('No mysqli connection variable found in config.php.'); }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$NX_DB->set_charset('utf8mb4');

if (empty($_SESSION['nx_res_csrf'])) { $_SESSION['nx_res_csrf'] = bin2hex(random_bytes(16)); }
$NX_CSRF = $_SESSION['nx_res_csrf'];

const NX_PROGRAMS = [
    'bsc' => ['label' => 'B.Sc.', 'level' => 'UG'],
    'bba' => ['label' => 'BBA',   'level' => 'UG'],
    'bss' => ['label' => 'BSS',   'level' => 'UG'],
    'ba'  => ['label' => 'B.A.',  'level' => 'UG'],
    'llb' => ['label' => 'LL.B.', 'level' => 'UG'],
    'msc' => ['label' => 'M.Sc.', 'level' => 'PG'],
    'mba' => ['label' => 'MBA',   'level' => 'PG'],
    'mss' => ['label' => 'MSS',   'level' => 'PG'],
    'ma'  => ['label' => 'M.A.',  'level' => 'PG'],
    'llm' => ['label' => 'LL.M.', 'level' => 'PG'],
];
const NX_GRADES = ['A+' => 4.00, 'A' => 3.75, 'A-' => 3.50, 'B+' => 3.25, 'B' => 3.00, 'B-' => 2.75,
                   'C+' => 2.50, 'C' => 2.25, 'D' => 2.00, 'F' => 0.00, 'I' => 0.00];

function nx_json(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

function nx_q(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $st = $db->prepare($sql);
    if ($types !== '') { $st->bind_param($types, ...$params); }
    $st->execute();
    $res  = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $out  = ['rows' => $rows, 'id' => $st->insert_id, 'affected' => $st->affected_rows];
    $st->close();
    return $out;
}

/* Departments (from department_breadcrumbs) and their programs (from the curriculum). */
function nx_catalog(mysqli $db): array {
    $labels = [];
    foreach (nx_q($db, "SELECT department_id, crumb_label_en FROM department_breadcrumbs ORDER BY id")['rows'] as $r) {
        if (!isset($labels[$r['department_id']])) { $labels[$r['department_id']] = $r['crumb_label_en']; }
    }
    $programs = [];
    foreach (nx_q($db, "SELECT department_id, program, COUNT(*) AS sems FROM department_curriculum_semesters
                         GROUP BY department_id, program ORDER BY department_id, program")['rows'] as $r) {
        $p = NX_PROGRAMS[$r['program']] ?? ['label' => strtoupper($r['program']), 'level' => 'UG'];
        $d = $r['department_id'];
        if (!isset($labels[$d])) { $labels[$d] = strtoupper($d); }
        $programs[] = [
            'department_id' => $d,
            'program'       => $r['program'],
            'level'         => $p['level'],
            'semesters'     => (int)$r['sems'],
            'label'         => $p['label'] . ' in ' . $labels[$d],
        ];
    }
    $departments = [];
    foreach ($labels as $id => $label) { $departments[] = ['id' => $id, 'label' => $label]; }
    return ['departments' => $departments, 'programs' => $programs];
}

function nx_program_info(array $catalog, string $dept, string $program): ?array {
    foreach ($catalog['programs'] as $p) {
        if ($p['department_id'] === $dept && $p['program'] === $program) { return $p; }
    }
    return null;
}

function nx_check_csrf(): void {
    if (!hash_equals($_SESSION['nx_res_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        nx_json(['ok' => false, 'error' => 'Security token expired. Reload the page.'], 419);
    }
}


const NX_IMG_DIR = 'uploads/students/';   /* relative to the website root */

function nx_site_root(): string { return dirname(__DIR__) . '/'; }

function nx_remove_image(string $path): void {
    if ($path === '' || strpos($path, NX_IMG_DIR) !== 0 || strpos($path, '..') !== false) { return; }
    $full = nx_site_root() . $path;
    if (is_file($full)) { @unlink($full); }
}

/* Save an uploaded photo. Returns the stored path, '' when no file was sent, or throws. */
function nx_store_image(): string {
    if (empty($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return ''; }
    $f = $_FILES['image'];
    if ($f['error'] !== UPLOAD_ERR_OK) { throw new RuntimeException('Image upload failed (code ' . $f['error'] . ').'); }
    if ($f['size'] > 3 * 1024 * 1024) { throw new RuntimeException('Image must be 3 MB or smaller.'); }
    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($map[$info[2]])) { throw new RuntimeException('Only JPG, PNG, WEBP or GIF images are allowed.'); }
    $dir = nx_site_root() . NX_IMG_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { throw new RuntimeException('Cannot create the uploads/students folder.'); }
    $name = 'stu_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { throw new RuntimeException('Could not save the image.'); }
    return NX_IMG_DIR . $name;
}

function nx_students(mysqli $db): array {
    $rows = nx_q($db, "SELECT s.*, (SELECT COUNT(*) FROM student_results r WHERE r.student_ref = s.id) AS result_count
                         FROM students s ORDER BY s.id DESC")['rows'];
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['result_count'] = (int)$r['result_count']; }
    unset($r);
    return $rows;
}

if ($nxAjax) {
    try {
        $catalog = nx_catalog($NX_DB);
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            nx_json(['ok' => true, 'students' => nx_students($NX_DB)] + $catalog);
        }
        nx_check_csrf();
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $st = ($_POST['status'] ?? '') === 'active' ? 'active' : 'inactive';
            nx_q($NX_DB, "UPDATE students SET status=? WHERE id=?", 'si', [$st, $id]);
            nx_json(['ok' => true, 'students' => nx_students($NX_DB)]);
        }

        if ($action === 'delete') {
            $id  = (int)($_POST['id'] ?? 0);
            $old = nx_q($NX_DB, "SELECT image FROM students WHERE id=?", 'i', [$id])['rows'][0] ?? null;
            if ($old) {
                nx_q($NX_DB, "DELETE FROM students WHERE id=?", 'i', [$id]);
                nx_remove_image((string)$old['image']);
            }
            nx_json(['ok' => true, 'students' => nx_students($NX_DB)]);
        }

        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $f = [];
            foreach (['student_id', 'reg_no', 'full_name', 'dob', 'gender', 'department_id', 'program', 'batch',
                      'phone', 'email', 'address', 'academic_status', 'status'] as $k) {
                $f[$k] = trim((string)($_POST[$k] ?? ''));
            }
            $err = '';
            if ($f['full_name'] === '' || $f['student_id'] === '') { $err = 'Student name and Student ID are required.'; }
            elseif (!preg_match('/^[A-Za-z0-9\-\/_.]{3,50}$/', $f['student_id'])) { $err = 'Student ID may only contain letters, numbers and - / _ .'; }
            elseif ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) { $err = 'Please enter a valid email address.'; }
            elseif ($f['dob'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['dob'])) { $err = 'Date of birth is not valid.'; }
            $prog = nx_program_info($catalog, $f['department_id'], $f['program']);
            if (!$err && !$prog) { $err = 'Please choose a department and a program of that department.'; }
            if (!$err) {
                $dup = nx_q($NX_DB, "SELECT id FROM students WHERE student_id=? AND id<>?", 'si', [$f['student_id'], $id])['rows'];
                if ($dup) { $err = 'This Student ID already exists.'; }
            }
            if (!$err && $f['email'] !== '') {
                $dup = nx_q($NX_DB, "SELECT id FROM students WHERE email=? AND id<>?", 'si', [$f['email'], $id])['rows'];
                if ($dup) { $err = 'This email is already used by another student.'; }
            }
            if (!$err && $id) {
                $old = nx_q($NX_DB, "SELECT program, department_id FROM students WHERE id=?", 'i', [$id])['rows'][0] ?? null;
                if (!$old) { $err = 'Student not found.'; }
                elseif (($old['program'] !== $f['program'] || $old['department_id'] !== $f['department_id'])
                        && nx_q($NX_DB, "SELECT 1 FROM student_results WHERE student_ref=? LIMIT 1", 'i', [$id])['rows']) {
                    $err = 'This student already has results. Delete the results first to change department or program.';
                }
            }
            if ($err) { nx_json(['ok' => false, 'error' => $err], 422); }

            $f['status'] = $f['status'] === 'inactive' ? 'inactive' : 'active';
            if ($f['academic_status'] === '') { $f['academic_status'] = 'Active'; }
            $dob   = $f['dob'] === '' ? null : $f['dob'];
            $level = $prog['level'];
            $image = nx_store_image();

            if ($id) {
                $oldImg = (string)(nx_q($NX_DB, "SELECT image FROM students WHERE id=?", 'i', [$id])['rows'][0]['image'] ?? '');
                $keep = $image !== '' ? $image : (($_POST['remove_image'] ?? '') === '1' ? '' : $oldImg);
                nx_q($NX_DB, "UPDATE students SET student_id=?, reg_no=?, full_name=?, dob=?, gender=?, department_id=?, program=?, level=?,
                               batch=?, phone=?, email=?, address=?, image=?, academic_status=?, status=? WHERE id=?",
                     'sssssssssssssssi', [$f['student_id'], $f['reg_no'], $f['full_name'], $dob, $f['gender'], $f['department_id'],
                     $f['program'], $level, $f['batch'], $f['phone'], $f['email'], $f['address'], $keep, $f['academic_status'], $f['status'], $id]);
                if ($keep !== $oldImg) { nx_remove_image($oldImg); }
            } else {
                nx_q($NX_DB, "INSERT INTO students (student_id, reg_no, full_name, dob, gender, department_id, program, level, batch, phone,
                               email, address, image, academic_status, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                     'sssssssssssssss', [$f['student_id'], $f['reg_no'], $f['full_name'], $dob, $f['gender'], $f['department_id'],
                     $f['program'], $level, $f['batch'], $f['phone'], $f['email'], $f['address'], $image, $f['academic_status'], $f['status']]);
            }
            nx_json(['ok' => true, 'students' => nx_students($NX_DB)]);
        }
        nx_json(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (mysqli_sql_exception $e) {
        error_log('[students-list] ' . $e->getMessage());
        nx_json(['ok' => false, 'error' => 'Database error. Did you run nexora_results.sql?'], 500);
    } catch (RuntimeException $e) {
        nx_json(['ok' => false, 'error' => $e->getMessage()], 422);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Students List</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
  :root {
    --nx-bg: #f3f5fb;
    --nx-card: #ffffff;
    --nx-line: #e7eaf3;
    --nx-text: #0f172a;
    --nx-muted: #64748b;
    --nx-brand: #7a1026;
    --nx-brand-2: #b10f2e;
    --nx-soft: #fdf2f4;
    --nx-ok: #0f9d58;
    --nx-warn: #d97706;
    --nx-radius: 16px;
  }

  .content-wrapper {
    background: #ffffff !important;
  }

  .nx-page {
    font-family: Inter, "Segoe UI", system-ui, sans-serif;
    color: var(--nx-text);
    padding: 8px 4px 40px;
  }

  .nx-hero {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    background: linear-gradient(120deg, #7a1026 0%, #b10f2e 55%, #e0485f 100%);
    color: #fff;
    border-radius: 22px;
    padding: 26px 28px;
    margin-bottom: 22px;
    box-shadow: 0 18px 40px rgba(122, 16, 38, .22);
    position: relative;
    overflow: hidden;
  }

  .nx-hero:after {
    content: "";
    position: absolute;
    right: -60px;
    top: -60px;
    width: 220px;
    height: 220px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .08);
  }

  .nx-hero h2 {
    margin: 0;
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -.01em;
  }

  .nx-hero p {
    margin: 6px 0 0;
    opacity: .85;
    font-size: 14px;
  }

  .nx-hero .nx-btn {
    position: relative;
    z-index: 1;
  }

  .nx-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
  }

  .nx-stat {
    background: var(--nx-card);
    border: 1px solid var(--nx-line);
    border-radius: var(--nx-radius);
    padding: 16px 18px;
    display: flex;
    align-items: center;
    gap: 14px;
  }

  .nx-stat .ic {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    font-size: 18px;
    background: var(--nx-soft);
    color: var(--nx-brand);
    flex: 0 0 auto;
  }

  .nx-stat .ic.g {
    background: #e8f7ef;
    color: var(--nx-ok);
  }

  .nx-stat .ic.y {
    background: #fff4e0;
    color: var(--nx-warn);
  }

  .nx-stat .ic.b {
    background: #e9f0ff;
    color: #2f5bd3;
  }

  .nx-stat .k {
    font-size: 12px;
    color: var(--nx-muted);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .06em;
  }

  .nx-stat .v {
    font-size: 24px;
    font-weight: 800;
    line-height: 1.1;
  }

  .nx-card {
    background: var(--nx-card);
    border: 1px solid var(--nx-line);
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(15, 23, 42, .05);
  }

  .nx-card-body {
    padding: 20px;
  }

  .nx-filters {
    display: grid;
    grid-template-columns: 2fr repeat(4, 1fr);
    gap: 10px;
    margin-bottom: 16px;
  }

  .nx-filters.six {
    grid-template-columns: 2fr repeat(5, 1fr);
  }

  .nx-filters > * {
    min-width: 0;
  }

  .nx-page *,
  .nx-modal * {
    box-sizing: border-box;
  }

  .nx-input,
  .nx-select {
    width: 100%;
    height: 44px;
    border: 1px solid var(--nx-line);
    border-radius: 12px;
    padding: 0 14px;
    font-size: 14px;
    background: #fbfcff;
    color: var(--nx-text);
    outline: none;
    transition: border .15s, box-shadow .15s;
  }

  textarea.nx-input {
    height: auto;
    padding: 10px 14px;
  }

  .nx-input:focus,
  .nx-select:focus {
    border-color: #d65a70;
    box-shadow: 0 0 0 4px rgba(177, 15, 46, .09);
    background: #fff;
  }

  .nx-search {
    position: relative;
  }

  .nx-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--nx-muted);
  }

  .nx-search .nx-input {
    padding-left: 38px;
  }

  .nx-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 42px;
    padding: 0 18px;
    border-radius: 12px;
    border: 1px solid transparent;
    font-weight: 700;
    font-size: 14px;
    cursor: pointer;
    transition: transform .1s, box-shadow .15s, background .15s;
    white-space: nowrap;
  }

  .nx-btn:active {
    transform: translateY(1px);
  }

  .nx-btn-primary {
    background: var(--nx-brand-2);
    color: #fff;
  }

  .nx-btn-primary:hover {
    background: var(--nx-brand);
    color: #fff;
  }

  .nx-btn-white {
    background: #fff;
    color: var(--nx-brand);
  }

  .nx-btn-white:hover {
    background: #fff5f7;
  }

  .nx-btn-light {
    background: #f1f4f9;
    color: var(--nx-text);
    border-color: var(--nx-line);
  }

  .nx-btn-light:hover {
    background: #e8ecf4;
  }

  .nx-btn-ok {
    background: #e8f7ef;
    color: var(--nx-ok);
    border-color: #c9ecd9;
  }

  .nx-btn-danger {
    background: #dc2643;
    color: #fff;
  }

  .nx-btn[disabled] {
    opacity: .5;
    cursor: not-allowed;
  }

  .nx-table-wrap {
    overflow: auto;
    border: 1px solid var(--nx-line);
    border-radius: 14px;
  }

  .nx-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 14px;
    min-width: 980px;
  }

  .nx-table th {
    background: #f8f9fd;
    color: var(--nx-muted);
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .06em;
    font-weight: 800;
    padding: 13px 14px;
    text-align: left;
    white-space: nowrap;
    border-bottom: 1px solid var(--nx-line);
    position: sticky;
    top: 0;
  }

  .nx-table td {
    padding: 12px 14px;
    border-bottom: 1px solid #f0f2f8;
    vertical-align: middle;
  }

  .nx-table tbody tr:hover {
    background: #fcfcff;
  }

  .nx-table tbody tr:last-child td {
    border-bottom: 0;
  }

  .nx-person {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 220px;
  }

  .nx-avatar {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    object-fit: cover;
    background: #f1f4f9;
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    font-weight: 800;
    color: var(--nx-brand);
    border: 1px solid var(--nx-line);
  }

  .nx-person .n {
    font-weight: 700;
  }

  .nx-person .s {
    font-size: 12px;
    color: var(--nx-muted);
  }

  .nx-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    background: #f1f4f9;
    color: #334155;
    white-space: nowrap;
  }

  .nx-chip.dark {
    background: #111827;
    color: #fff;
  }

  .nx-chip.ug {
    background: #e9f0ff;
    color: #2f5bd3;
  }

  .nx-chip.pg {
    background: #f3e8ff;
    color: #7c3aed;
  }

  .nx-chip.ok {
    background: #e8f7ef;
    color: var(--nx-ok);
  }

  .nx-chip.off {
    background: #f1f4f9;
    color: #64748b;
  }

  .nx-chip.warn {
    background: #fff4e0;
    color: var(--nx-warn);
  }

  .nx-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
  }

  .nx-actions {
    display: flex;
    gap: 6px;
    justify-content: flex-end;
  }

  .nx-icon-btn {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    border: 1px solid var(--nx-line);
    background: #fff;
    color: #475569;
    cursor: pointer;
    transition: all .15s;
  }

  .nx-icon-btn:hover {
    background: var(--nx-soft);
    color: var(--nx-brand);
    border-color: #f3c9d1;
  }

  .nx-icon-btn.del:hover {
    background: #fee2e6;
    color: #dc2643;
  }

  .nx-switch {
    position: relative;
    width: 42px;
    height: 24px;
    display: inline-block;
    flex: 0 0 auto;
  }

  .nx-switch input {
    opacity: 0;
    width: 0;
    height: 0;
  }

  .nx-switch span {
    position: absolute;
    inset: 0;
    background: #cbd5e1;
    border-radius: 999px;
    transition: .2s;
    cursor: pointer;
  }

  .nx-switch span:before {
    content: "";
    position: absolute;
    width: 18px;
    height: 18px;
    left: 3px;
    top: 3px;
    background: #fff;
    border-radius: 50%;
    transition: .2s;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
  }

  .nx-switch input:checked + span {
    background: var(--nx-ok);
  }

  .nx-switch input:checked + span:before {
    transform: translateX(18px);
  }

  .nx-foot {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 14px;
    flex-wrap: wrap;
    color: var(--nx-muted);
    font-size: 14px;
  }

  .nx-empty {
    text-align: center;
    padding: 50px 20px;
    color: var(--nx-muted);
  }

  .nx-empty i {
    font-size: 34px;
    color: #cbd5e1;
    display: block;
    margin-bottom: 10px;
  }

  /* drawer modal */
  .nx-modal {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, .45);
    backdrop-filter: blur(3px);
    z-index: 2000;
    display: none;
    align-items: flex-start;
    justify-content: center;
    padding: 30px 14px;
    overflow: auto;
  }

  .nx-modal.show {
    display: flex;
  }

  .nx-dialog {
    background: #fff;
    border-radius: 22px;
    width: 100%;
    max-width: 980px;
    box-shadow: 0 30px 80px rgba(15, 23, 42, .3);
    animation: nxIn .18s ease-out;
  }

  .nx-dialog.sm {
    max-width: 460px;
  }

  .nx-dialog.lg {
    max-width: 1180px;
  }

  @keyframes nxIn {
    from {
      transform: translateY(12px);
      opacity: 0;
    }
    to {
      transform: none;
      opacity: 1;
    }
  }

  .nx-dialog-h {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 22px;
    border-bottom: 1px solid var(--nx-line);
  }

  .nx-dialog-h h5 {
    margin: 0;
    font-weight: 800;
    font-size: 18px;
  }

  .nx-dialog-b {
    padding: 22px;
  }

  .nx-dialog-f {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 16px 22px;
    border-top: 1px solid var(--nx-line);
    background: #fafbfe;
    border-radius: 0 0 22px 22px;
  }

  .nx-x {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    border: 0;
    background: #f1f4f9;
    cursor: pointer;
    font-size: 16px;
  }

  .nx-grid {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 14px;
  }

  .nx-f {
    grid-column: span 4;
  }

  .nx-f.w6 {
    grid-column: span 6;
  }

  .nx-f.w8 {
    grid-column: span 8;
  }

  .nx-f.w12 {
    grid-column: span 12;
  }

  .nx-f.w3 {
    grid-column: span 3;
  }

  .nx-f label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 6px;
    color: #334155;
  }

  .nx-f label.req:after {
    content: " *";
    color: #dc2643;
  }

  .nx-help {
    font-size: 12px;
    color: var(--nx-muted);
    margin-top: 5px;
  }

  .nx-alert {
    border-radius: 12px;
    padding: 12px 14px;
    font-size: 14px;
    font-weight: 600;
    margin-top: 14px;
    display: none;
  }

  .nx-alert.err {
    background: #fee2e6;
    color: #9f1239;
    display: block;
  }

  .nx-alert.ok {
    background: #e8f7ef;
    color: #166534;
    display: block;
  }

  .nx-toast {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 3000;
    background: #111827;
    color: #fff;
    padding: 12px 18px;
    border-radius: 12px;
    font-weight: 600;
    box-shadow: 0 12px 30px rgba(0, 0, 0, .25);
    transform: translateY(20px);
    opacity: 0;
    transition: .25s;
    pointer-events: none;
  }

  .nx-toast.show {
    transform: none;
    opacity: 1;
  }

  .nx-toast.err {
    background: #b91c1c;
  }

  .nx-section-t {
    font-size: 13px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .08em;
    color: var(--nx-brand);
    margin: 4px 0 12px;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  .nx-section-t:after {
    content: "";
    flex: 1;
    height: 1px;
    background: var(--nx-line);
  }

  @media (max-width: 1199px) {
    .nx-filters,
    .nx-filters.six {
      grid-template-columns: 1fr 1fr 1fr;
    }

    .nx-stats {
      grid-template-columns: 1fr 1fr;
    }
  }

  @media (max-width: 767px) {
    .nx-filters,
    .nx-filters.six {
      grid-template-columns: 1fr;
    }

    .nx-f,
    .nx-f.w6,
    .nx-f.w8,
    .nx-f.w3 {
      grid-column: span 12;
    }

    .nx-stats {
      grid-template-columns: 1fr;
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
          <div class="nx-page">

            <div class="nx-hero">
              <div>
                <h2><i class="fa-solid fa-user-graduate me-2"></i>Students</h2>
                <p>Personal details added here show on the student's profile page in the student portal.</p>
              </div>
              <button class="nx-btn nx-btn-white" id="btnAdd"><i class="fa-solid fa-plus"></i> Add Student</button>
            </div>

            <div class="nx-stats">
              <div class="nx-stat"><div class="ic"><i class="fa-solid fa-users"></i></div><div><div class="k">Total</div><div class="v" id="stTotal">0</div></div></div>
              <div class="nx-stat"><div class="ic g"><i class="fa-solid fa-circle-check"></i></div><div><div class="k">Active</div><div class="v" id="stActive">0</div></div></div>
              <div class="nx-stat"><div class="ic b"><i class="fa-solid fa-graduation-cap"></i></div><div><div class="k">Undergraduate</div><div class="v" id="stUg">0</div></div></div>
              <div class="nx-stat"><div class="ic y"><i class="fa-solid fa-award"></i></div><div><div class="k">Postgraduate</div><div class="v" id="stPg">0</div></div></div>
            </div>

            <div class="nx-card"><div class="nx-card-body">
              <div class="nx-filters six">
                <div class="nx-search"><i class="fa-solid fa-magnifying-glass"></i><input id="qSearch" class="nx-input" placeholder="Search name, ID, reg no, email, phone..."></div>
                <select id="qDept" class="nx-select"><option value="">All departments</option></select>
                <select id="qProgram" class="nx-select"><option value="">All programs</option></select>
                <select id="qLevel" class="nx-select"><option value="">All levels</option><option value="UG">Undergraduate</option><option value="PG">Postgraduate</option></select>
                <select id="qGender" class="nx-select"><option value="">All genders</option><option>Male</option><option>Female</option><option>Other</option></select>
                <select id="qStatus" class="nx-select"><option value="">All status</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
              </div>

              <div class="nx-table-wrap">
                <table class="nx-table">
                  <thead><tr>
                    <th>#</th><th>Student</th><th>Student ID</th><th>Department / Program</th><th>Level</th><th>Batch</th>
                    <th>Contact</th><th>Results</th><th>Status</th><th style="text-align:right">Action</th>
                  </tr></thead>
                  <tbody id="tbBody"><tr><td colspan="10" class="nx-empty"><i class="fa-solid fa-spinner fa-spin"></i>Loading...</td></tr></tbody>
                </table>
              </div>
              <div class="nx-foot">
                <div id="tbCount">0 students</div>
                <div class="d-flex gap-2">
                  <select id="pageSize" class="nx-select" style="width:auto;height:42px"><option>10</option><option>25</option><option>50</option></select>
                  <button class="nx-btn nx-btn-light" id="tbPrev"><i class="fa-solid fa-chevron-left"></i></button>
                  <button class="nx-btn nx-btn-light" id="tbNext"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
              </div>
            </div></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Add / Edit -->
  <div class="nx-modal" id="mForm">
    <div class="nx-dialog">
      <div class="nx-dialog-h"><h5 id="fTitle">Add Student</h5><button class="nx-x" data-close>&times;</button></div>
      <form id="stForm" autocomplete="off">
        <div class="nx-dialog-b">
          <input type="hidden" name="id" id="fId">
          <div class="d-flex gap-4 flex-wrap align-items-start">
            <div style="width:170px;text-align:center">
              <div id="fPreview" class="nx-avatar" style="width:150px;height:150px;border-radius:24px;margin:0 auto 10px;font-size:40px"><i class="fa-regular fa-user"></i></div>
              <label class="nx-btn nx-btn-light" style="width:100%">
                <i class="fa-solid fa-upload"></i> Choose photo
                <input type="file" name="image" id="fImage" accept="image/png,image/jpeg,image/webp,image/gif" hidden>
              </label>
              <button type="button" class="nx-btn nx-btn-light mt-2" id="btnRemoveImg" style="width:100%;display:none"><i class="fa-regular fa-trash-can"></i> Remove</button>
              <input type="hidden" name="remove_image" id="fRemoveImg" value="0">
              <div class="nx-help">JPG, PNG or WEBP, up to 3 MB</div>
            </div>
            <div style="flex:1;min-width:280px">
              <div class="nx-section-t">Identity</div>
              <div class="nx-grid">
                <div class="nx-f w8"><label class="req">Full name</label><input class="nx-input" name="full_name" required maxlength="150" placeholder="e.g. Tonmoy Singha"></div>
                <div class="nx-f"><label class="req">Student ID</label><input class="nx-input" name="student_id" required maxlength="50" placeholder="e.g. UG-2026-001"></div>
                <div class="nx-f"><label class="req">Registration No.</label><input class="nx-input" name="reg_no" required maxlength="60" placeholder="e.g. REG-2026-001"></div>
                <div class="nx-f"><label class="req">Date of birth</label><input class="nx-input" type="date" name="dob" required></div>
                <div class="nx-f"><label class="req">Gender</label><select class="nx-select" name="gender" required><option value="">Select</option><option>Male</option><option>Female</option><option>Other</option></select></div>
              </div>
              <div class="nx-section-t mt-3">Academic</div>
              <div class="nx-grid">
                <div class="nx-f w6"><label class="req">Department</label><select class="nx-select" name="department_id" id="fDept" required></select></div>
                <div class="nx-f w6"><label class="req">Program</label><select class="nx-select" name="program" id="fProgram" required></select><div class="nx-help" id="fLevelHelp">Level is set from the program.</div></div>
                <div class="nx-f"><label class="req">Batch</label><input class="nx-input" name="batch" required maxlength="60" placeholder="e.g. Spring 2023"></div>
                <div class="nx-f"><label>Academic status</label><select class="nx-select" name="academic_status"><option>Active</option><option>Graduated</option><option>On Leave</option><option>Suspended</option></select></div>
                <div class="nx-f"><label>Account status</label><select class="nx-select" name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
              </div>
              <div class="nx-section-t mt-3">Contact</div>
              <div class="nx-grid">
                <div class="nx-f"><label class="req">Phone</label><input class="nx-input" name="phone" required maxlength="40" placeholder="+1 555 123 4567"></div>
                <div class="nx-f w8"><label class="req">Email</label><input class="nx-input" type="email" name="email" required maxlength="150" placeholder="name@example.com"></div>
                <div class="nx-f w12"><label class="req">Address</label><input class="nx-input" name="address" required maxlength="255" placeholder="Street, city, country"></div>
              </div>
            </div>
          </div>
          <div class="nx-alert" id="fAlert"></div>
        </div>
        <div class="nx-dialog-f">
          <button type="button" class="nx-btn nx-btn-light" data-close>Cancel</button>
          <button type="submit" class="nx-btn nx-btn-primary" id="btnSave"><i class="fa-regular fa-floppy-disk"></i> Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- View -->
  <div class="nx-modal" id="mView">
    <div class="nx-dialog">
      <div class="nx-dialog-h"><h5>Student Details</h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b" id="vBody"></div>
      <div class="nx-dialog-f">
        <a class="nx-btn nx-btn-light" id="vResults" href="students-result-semester.php"><i class="fa-solid fa-square-poll-vertical"></i> Results</a>
        <button class="nx-btn nx-btn-primary" data-close>Close</button>
      </div>
    </div>
  </div>

  <!-- Delete -->
  <div class="nx-modal" id="mDel">
    <div class="nx-dialog sm">
      <div class="nx-dialog-h"><h5>Delete student?</h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b">
        <p class="mb-2"><b id="delName"></b></p>
        <p class="mb-0" style="color:#9f1239">All semester results of this student will also be deleted. This cannot be undone.</p>
      </div>
      <div class="nx-dialog-f">
        <button class="nx-btn nx-btn-light" data-close>Cancel</button>
        <button class="nx-btn nx-btn-danger" id="btnDelete"><i class="fa-regular fa-trash-can"></i> Delete</button>
      </div>
    </div>
  </div>

  <div class="nx-toast" id="toast"></div>

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script>
  const NX_CSRF = <?php echo json_encode($NX_CSRF); ?>;
  const NX = window.NX = {
    esc(v){ return (v ?? "").toString().replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[c])); },
    norm(v){ return (v ?? "").toString().toLowerCase().trim(); },
    toast(msg, err){
      const t = document.getElementById("toast");
      t.textContent = msg; t.className = "nx-toast show" + (err ? " err" : "");
      clearTimeout(t._h); t._h = setTimeout(() => t.className = "nx-toast", 2600);
    },
    open(id){ document.getElementById(id).classList.add("show"); document.body.style.overflow = "hidden"; },
    close(id){ document.getElementById(id).classList.remove("show"); if(!document.querySelector(".nx-modal.show")) document.body.style.overflow = ""; },
    async get(params){
      const r = await fetch(location.pathname + "?ajax=1&" + new URLSearchParams(params || {}), {credentials:"same-origin", cache:"no-store"});
      return NX.read(r);
    },
    async post(data){
      const fd = data instanceof FormData ? data : (() => { const f = new FormData(); Object.entries(data).forEach(([k,v]) => f.append(k, v)); return f; })();
      fd.append("csrf", NX_CSRF);
      const r = await fetch(location.pathname, {method:"POST", body:fd, credentials:"same-origin"});
      return NX.read(r);
    },
    async read(r){
      let j = null;
      try { j = await r.json(); } catch(e) { throw new Error("Server error (" + r.status + "). Check the PHP error log."); }
      if (r.status === 401) { location.href = "login.php"; }
      if (!j.ok) throw new Error(j.error || "Request failed.");
      return j;
    }
  };
  document.addEventListener("click", e => {
    const c = e.target.closest("[data-close]");
    if (c) { const m = c.closest(".nx-modal"); if (m) NX.close(m.id); }
    else if (e.target.classList && e.target.classList.contains("nx-modal")) NX.close(e.target.id);
  });
  document.addEventListener("keydown", e => { if (e.key === "Escape") document.querySelectorAll(".nx-modal.show").forEach(m => NX.close(m.id)); });

  let S = { students: [], departments: [], programs: [] };
  let page = 1;
  let delId = 0;
  const $ = id => document.getElementById(id);

  const deptLabel = id => (S.departments.find(d => d.id === id) || {}).label || id;
  const progOf = (d, p) => S.programs.find(x => x.department_id === d && x.program === p);
  const progLabel = (d, p) => (progOf(d, p) || {}).label || p.toUpperCase();
  const imgUrl = p => p ? "../" + p : "";
  const initials = n => NX.esc((n || "?").split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join("").toUpperCase());
  const avatar = (s, size) => s.image
    ? `<img class="nx-avatar" src="${NX.esc(imgUrl(s.image))}" alt="" ${size ? `style="width:${size}px;height:${size}px;border-radius:22px"` : ""}>`
    : `<div class="nx-avatar" ${size ? `style="width:${size}px;height:${size}px;border-radius:22px;font-size:${size/3}px"` : ""}>${initials(s.full_name)}</div>`;

  function fillSelect(el, items, first, selected){
    el.innerHTML = (first ? `<option value="">${first}</option>` : "") +
      items.map(i => `<option value="${NX.esc(i.v)}"${i.v === selected ? " selected" : ""}>${NX.esc(i.t)}</option>`).join("");
  }
  function fillFilters(){
    const d = $("qDept").value, p = $("qProgram").value;
    fillSelect($("qDept"), S.departments.map(x => ({v:x.id, t:x.label})), "All departments", d);
    const progs = S.programs.filter(x => !$("qDept").value || x.department_id === $("qDept").value);
    fillSelect($("qProgram"), progs.map(x => ({v:x.department_id + "|" + x.program, t:x.label})), "All programs", p);
  }

  function filtered(){
    const q = NX.norm($("qSearch").value), d = $("qDept").value, p = $("qProgram").value,
          l = $("qLevel").value, g = $("qGender").value, st = $("qStatus").value;
    return S.students.filter(s =>
      (!q || [s.full_name, s.student_id, s.reg_no, s.email, s.phone, s.batch].some(v => NX.norm(v).includes(q))) &&
      (!d || s.department_id === d) && (!p || (s.department_id + "|" + s.program) === p) &&
      (!l || s.level === l) && (!g || s.gender === g) && (!st || s.status === st));
  }

  function render(){
    const all = S.students;
    $("stTotal").textContent = all.length;
    $("stActive").textContent = all.filter(s => s.status === "active").length;
    $("stUg").textContent = all.filter(s => s.level === "UG").length;
    $("stPg").textContent = all.filter(s => s.level === "PG").length;

    const rows = filtered(), size = +$("pageSize").value;
    const pages = Math.max(1, Math.ceil(rows.length / size));
    page = Math.min(Math.max(page, 1), pages);
    const start = (page - 1) * size, list = rows.slice(start, start + size);

    $("tbBody").innerHTML = list.length ? list.map((s, i) => `
      <tr>
        <td><b>${start + i + 1}</b></td>
        <td><div class="nx-person">${avatar(s)}<div><div class="n">${NX.esc(s.full_name)}</div><div class="s">${NX.esc(s.reg_no || "-")}</div></div></div></td>
        <td><span class="nx-chip dark">${NX.esc(s.student_id)}</span></td>
        <td><div style="font-weight:600">${NX.esc(deptLabel(s.department_id))}</div><div class="s" style="font-size:12px;color:#64748b">${NX.esc(progLabel(s.department_id, s.program))}</div></td>
        <td><span class="nx-chip ${s.level === "PG" ? "pg" : "ug"}">${s.level === "PG" ? "Postgraduate" : "Undergraduate"}</span></td>
        <td>${NX.esc(s.batch)}</td>
        <td><div>${NX.esc(s.email)}</div><div style="font-size:12px;color:#64748b">${NX.esc(s.phone)}</div></td>
        <td><span class="nx-chip">${s.result_count} sem</span></td>
        <td><div class="d-flex align-items-center gap-2">
          <label class="nx-switch"><input type="checkbox" ${s.status === "active" ? "checked" : ""} onchange="toggleStatus(${s.id}, this.checked)"><span></span></label>
          <span class="nx-chip ${s.status === "active" ? "ok" : "off"}"><span class="nx-dot"></span>${s.status === "active" ? "Active" : "Inactive"}</span>
        </div></td>
        <td><div class="nx-actions">
          <button class="nx-icon-btn" title="View" onclick="viewStudent(${s.id})"><i class="fa-regular fa-eye"></i></button>
          <button class="nx-icon-btn" title="Edit" onclick="editStudent(${s.id})"><i class="fa-regular fa-pen-to-square"></i></button>
          <button class="nx-icon-btn del" title="Delete" onclick="askDelete(${s.id})"><i class="fa-regular fa-trash-can"></i></button>
        </div></td>
      </tr>`).join("")
      : `<tr><td colspan="10"><div class="nx-empty"><i class="fa-regular fa-folder-open"></i>No students found.</div></td></tr>`;
    $("tbCount").textContent = `${rows.length} student${rows.length === 1 ? "" : "s"} • Page ${page} of ${pages}`;
    $("tbPrev").disabled = page <= 1; $("tbNext").disabled = page >= pages;
  }

  async function load(){
    try { const j = await NX.get(); S = j; fillFilters(); render(); }
    catch(e){ $("tbBody").innerHTML = `<tr><td colspan="10"><div class="nx-empty" style="color:#b91c1c"><i class="fa-solid fa-triangle-exclamation"></i>${NX.esc(e.message)}</div></td></tr>`; }
  }

  /* ---- form ---- */
  const form = $("stForm");
  function fillFormPrograms(selected){
    const d = $("fDept").value;
    const list = S.programs.filter(p => p.department_id === d);
    fillSelect($("fProgram"), list.map(p => ({v:p.program, t:`${p.label} (${p.level}, ${p.semesters} semesters)`})), d ? "Select program" : "Select department first", selected);
  }
  function setPreview(src, s){
    $("fPreview").outerHTML = src
      ? `<img id="fPreview" class="nx-avatar" src="${NX.esc(src)}" style="width:150px;height:150px;border-radius:24px;margin:0 auto 10px">`
      : `<div id="fPreview" class="nx-avatar" style="width:150px;height:150px;border-radius:24px;margin:0 auto 10px;font-size:40px">${s ? initials(s) : '<i class="fa-regular fa-user"></i>'}</div>`;
    $("btnRemoveImg").style.display = src ? "" : "none";
  }
  function openForm(s){
    form.reset(); $("fAlert").className = "nx-alert"; $("fRemoveImg").value = "0";
    $("fId").value = s ? s.id : "";
    $("fTitle").textContent = s ? "Edit Student" : "Add Student";
    $("btnSave").innerHTML = `<i class="fa-regular fa-floppy-disk"></i> ${s ? "Update" : "Save"}`;
    fillSelect($("fDept"), S.departments.map(d => ({v:d.id, t:d.label})), "Select department", s ? s.department_id : "");
    fillFormPrograms(s ? s.program : "");
    if (s) {
      ["full_name","student_id","reg_no","dob","gender","batch","academic_status","status","phone","email","address"]
        .forEach(k => { if (form.elements[k]) form.elements[k].value = s[k] ?? ""; });
    }
    setPreview(s && s.image ? imgUrl(s.image) : "", s ? s.full_name : "");
    NX.open("mForm");
  }
  $("fDept").addEventListener("change", () => fillFormPrograms(""));
  $("fImage").addEventListener("change", function(){
    const f = this.files[0]; if (!f) return;
    if (f.size > 3 * 1024 * 1024) { NX.toast("Image must be 3 MB or smaller.", true); this.value = ""; return; }
    const rd = new FileReader(); rd.onload = e => { setPreview(e.target.result); $("fRemoveImg").value = "0"; }; rd.readAsDataURL(f);
  });
  $("btnRemoveImg").addEventListener("click", () => { $("fImage").value = ""; $("fRemoveImg").value = "1"; setPreview("", form.elements.full_name.value); });

  form.addEventListener("submit", async e => {
    e.preventDefault();
    const btn = $("btnSave"); btn.disabled = true;
    try {
      const fd = new FormData(form); fd.append("action", "save");
      const j = await NX.post(fd);
      S.students = j.students; render(); NX.close("mForm");
      NX.toast($("fId").value ? "Student updated." : "Student added.");
    } catch(err){ $("fAlert").textContent = err.message; $("fAlert").className = "nx-alert err"; }
    finally { btn.disabled = false; }
  });

  window.editStudent = id => openForm(S.students.find(s => s.id === id));
  window.viewStudent = id => {
    const s = S.students.find(x => x.id === id); if (!s) return;
    const item = (k, v) => `<div class="nx-f"><div style="border:1px solid #e7eaf3;border-radius:14px;padding:12px 14px;height:100%"><div style="font-size:12px;color:#64748b;font-weight:700;text-transform:uppercase;letter-spacing:.05em">${k}</div><div style="font-weight:700;margin-top:4px;word-break:break-word">${NX.esc(v || "-")}</div></div></div>`;
    $("vBody").innerHTML = `
      <div class="d-flex gap-4 flex-wrap align-items-center mb-4">${avatar(s, 110)}
        <div><h4 style="margin:0;font-weight:800">${NX.esc(s.full_name)}</h4>
        <div style="color:#64748b;margin-top:4px">${NX.esc(progLabel(s.department_id, s.program))}</div>
        <div class="d-flex gap-2 mt-2"><span class="nx-chip dark">${NX.esc(s.student_id)}</span>
        <span class="nx-chip ${s.level === "PG" ? "pg" : "ug"}">${s.level === "PG" ? "Postgraduate" : "Undergraduate"}</span>
        <span class="nx-chip ${s.status === "active" ? "ok" : "off"}">${s.status === "active" ? "Active" : "Inactive"}</span></div></div></div>
      <div class="nx-grid">
        ${item("Registration No.", s.reg_no)}${item("Date of birth", s.dob)}${item("Gender", s.gender)}
        ${item("Department", deptLabel(s.department_id))}${item("Batch", s.batch)}${item("Academic status", s.academic_status)}
        ${item("Phone", s.phone)}${item("Email", s.email)}${item("Results entered", s.result_count + " semester(s)")}
      </div>
      <div class="mt-3" style="border:1px solid #e7eaf3;border-radius:14px;padding:12px 14px"><div style="font-size:12px;color:#64748b;font-weight:700;text-transform:uppercase">Address</div><div style="font-weight:700;margin-top:4px">${NX.esc(s.address || "-")}</div></div>`;
    $("vResults").href = "students-result-semester.php?student=" + encodeURIComponent(s.student_id);
    NX.open("mView");
  };
  window.askDelete = id => {
    const s = S.students.find(x => x.id === id); if (!s) return;
    delId = id; $("delName").textContent = `${s.full_name} (${s.student_id})`; NX.open("mDel");
  };
  $("btnDelete").addEventListener("click", async () => {
    try { const j = await NX.post({action:"delete", id:delId}); S.students = j.students; render(); NX.close("mDel"); NX.toast("Student deleted."); }
    catch(e){ NX.toast(e.message, true); }
  });
  window.toggleStatus = async (id, on) => {
    try { const j = await NX.post({action:"toggle", id, status: on ? "active" : "inactive"}); S.students = j.students; render(); NX.toast(on ? "Activated." : "Deactivated."); }
    catch(e){ NX.toast(e.message, true); render(); }
  };

  $("btnAdd").addEventListener("click", () => openForm(null));
  ["qSearch"].forEach(id => $(id).addEventListener("input", () => { page = 1; render(); }));
  ["qProgram","qLevel","qGender","qStatus","pageSize"].forEach(id => $(id).addEventListener("change", () => { page = 1; render(); }));
  $("qDept").addEventListener("change", () => { page = 1; fillFilters(); render(); });
  $("tbPrev").addEventListener("click", () => { page--; render(); });
  $("tbNext").addEventListener("click", () => { page++; render(); });
  load();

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

</body>
</html>
