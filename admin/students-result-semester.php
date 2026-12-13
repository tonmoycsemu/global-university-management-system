<?php
include("config.php");
require_once __DIR__ . '/um-lib.php';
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

/* ---------- find the mysqli connection ---------- */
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


/* Exam sessions offered in the dropdowns */
function nx_sessions(mysqli $db): array {
    $list = [];
    $y = (int)date('Y');
    for ($yr = $y - 6; $yr <= $y + 2; $yr++) {
        foreach (['Spring', 'Summer', 'Fall'] as $t) { $list[] = "$t $yr"; }
    }
    foreach (nx_q($db, "SELECT DISTINCT session_year FROM student_results")['rows'] as $r) {
        if (!in_array($r['session_year'], $list, true)) { $list[] = $r['session_year']; }
    }
    return $list;
}

/* GPA, credits and the cumulative CGPA */
function nx_results(mysqli $db, ?int $onlyId = null): array {
    $rows = nx_q($db, "SELECT r.id, r.student_ref, r.semester_no, r.session_year, r.status, r.published_at, r.updated_at,
                              s.student_id, s.full_name, s.reg_no, s.department_id, s.program, s.level, s.batch, s.image,
                              COALESCE(SUM(c.credit),0) AS credits,
                              COALESCE(SUM(c.credit * c.grade_point),0) AS points,
                              COALESCE(SUM(CASE WHEN c.grade NOT IN ('F','I') THEN c.credit ELSE 0 END),0) AS earned,
                              COUNT(c.id) AS course_count
                         FROM student_results r
                         JOIN students s ON s.id = r.student_ref
                    LEFT JOIN student_result_courses c ON c.result_id = r.id
                     GROUP BY r.id
                     ORDER BY r.updated_at DESC, r.id DESC")['rows'];
    $byStudent = [];
    foreach ($rows as $r) { $byStudent[$r['student_ref']][] = $r; }
    $out = [];
    foreach ($rows as $r) {
        if ($onlyId !== null && (int)$r['id'] !== $onlyId) { continue; }
        $cp = 0; $cc = 0; $pubP = 0; $pubC = 0;
        foreach ($byStudent[$r['student_ref']] as $o) {
            if ((int)$o['semester_no'] > (int)$r['semester_no']) { continue; }
            $cp += (float)$o['points']; $cc += (float)$o['credits'];
            if ($o['status'] === 'Published') { $pubP += (float)$o['points']; $pubC += (float)$o['credits']; }
        }
        $r['id'] = (int)$r['id']; $r['student_ref'] = (int)$r['student_ref']; $r['semester_no'] = (int)$r['semester_no'];
        $r['credits'] = (float)$r['credits']; $r['earned'] = (float)$r['earned']; $r['course_count'] = (int)$r['course_count'];
        $r['gpa']  = $r['credits'] > 0 ? round((float)$r['points'] / $r['credits'], 2) : 0;
        $r['cgpa'] = $cc > 0 ? round($cp / $cc, 2) : 0;
        $r['cgpa_published'] = $pubC > 0 ? round($pubP / $pubC, 2) : 0;
        unset($r['points']);
        $out[] = $r;
    }
    return $out;
}

function nx_students_min(mysqli $db): array {
    $rows = nx_q($db, "SELECT id, student_id, full_name, reg_no, department_id, program, level, batch, image, status
                         FROM students ORDER BY student_id")['rows'];
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; }
    unset($r);
    return $rows;
}

/* Course list of the semester */
function nx_curriculum(mysqli $db, string $dept, string $program, int $semNo): array {
    $sem = nx_q($db, "SELECT semester_key, name_en FROM department_curriculum_semesters
                       WHERE department_id=? AND program=? ORDER BY sort_order, id LIMIT 1 OFFSET " . max(0, $semNo - 1),
                'ss', [$dept, $program])['rows'][0] ?? null;
    if (!$sem) { return ['semester' => null, 'courses' => []]; }
    $courses = nx_q($db, "SELECT c.course_code AS code, c.name_en AS title, m.credits AS credit
                            FROM department_semester_courses m
                            JOIN department_courses c ON c.id = m.course_id
                           WHERE m.department_id=? AND m.semester_key=?
                        ORDER BY m.sort_order, m.id", 'ss', [$dept, $sem['semester_key']])['rows'];
    foreach ($courses as &$c) { $c['credit'] = (float)$c['credit']; }
    unset($c);
    return ['semester' => $sem['name_en'], 'courses' => $courses];
}

/* ---------- transcript artwork (logo, signature, seal) ---------- */
const NX_TR_DIR = 'uploads/transcript/';
const NX_TR_DEFAULTS = ['transcript_logo' => '', 'signature_image' => 'assets/images/transcript/signature-default.png',
                        'seal_image' => 'assets/images/transcript/seal-default.svg'];

function nx_tr_settings(mysqli $db): array {
    $a = ['transcript_logo' => '', 'signature_image' => '', 'seal_image' => '', 'show_seal' => '1'];
    foreach (nx_q($db, "SELECT setting_key, value FROM result_settings")['rows'] as $r) { $a[$r['setting_key']] = (string)$r['value']; }
    $root = dirname(__DIR__) . '/';
    $out = ['show_seal' => $a['show_seal'] !== '0'];
    foreach (NX_TR_DEFAULTS as $k => $def) {
        $custom = ($a[$k] !== '' && is_file($root . $a[$k])) ? $a[$k] : '';
        $out[$k] = ['custom' => $custom, 'path' => $custom !== '' ? $custom : $def];
    }
    return $out;
}

function nx_tr_store(string $field): string {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return ''; }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { throw new RuntimeException('Upload failed (code ' . $f['error'] . ').'); }
    if ($f['size'] > 2 * 1024 * 1024) { throw new RuntimeException('Each image must be 2 MB or smaller.'); }
    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) { throw new RuntimeException('Use a PNG, JPG or WEBP image (PNG with a transparent background looks best).'); }
    $dir = dirname(__DIR__) . '/' . NX_TR_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { throw new RuntimeException('Cannot create the uploads/transcript folder.'); }
    $name = $field . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) { throw new RuntimeException('Could not save the image.'); }
    return NX_TR_DIR . $name;
}

function nx_tr_remove(string $path): void {
    if ($path === '' || strpos($path, NX_TR_DIR) !== 0 || strpos($path, '..') !== false) { return; }
    $full = dirname(__DIR__) . '/' . $path;
    if (is_file($full)) { @unlink($full); }
}

if ($nxAjax) {
    try {
        $catalog = nx_catalog($NX_DB);
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $what = (string)($_GET['what'] ?? '');
            if ($what === 'texts') {
                $rows = nx_q($NX_DB, "SELECT text_key, grp, value_en, value_bn, value_fr, value_es, value_ru
                                        FROM student_portal_texts ORDER BY sort_order, text_key")['rows'];
                nx_json(['ok' => true, 'texts' => $rows]);
            }
            if ($what === 'settings') {
                nx_json(['ok' => true, 'settings' => nx_tr_settings($NX_DB)]);
            }
            if ($what === 'result') {
                $id  = (int)($_GET['id'] ?? 0);
                $res = nx_results($NX_DB, $id)[0] ?? null;
                if (!$res) { nx_json(['ok' => false, 'error' => 'Result not found.'], 404); }
                $res['courses'] = nx_q($NX_DB, "SELECT course_code AS code, course_title AS title, credit, grade, grade_point AS gp, marks
                                                  FROM student_result_courses WHERE result_id=? ORDER BY sort_order, id", 'i', [$id])['rows'];
                foreach ($res['courses'] as &$c) { $c['credit'] = (float)$c['credit']; $c['gp'] = (float)$c['gp']; $c['marks'] = $c['marks'] === null ? '' : (float)$c['marks']; }
                unset($c);
                nx_json(['ok' => true, 'result' => $res]);
            }
            if ($what === 'student') {
                $ref = (int)($_GET['student'] ?? 0);
                $sem = (int)($_GET['sem'] ?? 0);
                $skip = (int)($_GET['skip'] ?? 0);
                $stu = nx_q($NX_DB, "SELECT id, department_id, program FROM students WHERE id=?", 'i', [$ref])['rows'][0] ?? null;
                if (!$stu) { nx_json(['ok' => false, 'error' => 'Student not found.'], 404); }
                $taken = [];
                foreach (nx_q($NX_DB, "SELECT id, semester_no, status FROM student_results WHERE student_ref=?", 'i', [$ref])['rows'] as $t) {
                    $taken[] = ['id' => (int)$t['id'], 'semester_no' => (int)$t['semester_no'], 'status' => $t['status']];
                }
                $prev = nx_q($NX_DB, "SELECT COALESCE(SUM(c.credit),0) AS cr, COALESCE(SUM(c.credit*c.grade_point),0) AS pts
                                        FROM student_results r JOIN student_result_courses c ON c.result_id=r.id
                                       WHERE r.student_ref=? AND r.semester_no<? AND r.id<>?", 'iii', [$ref, $sem, $skip])['rows'][0];
                $cur = $sem > 0 ? nx_curriculum($NX_DB, $stu['department_id'], $stu['program'], $sem) : ['semester' => null, 'courses' => []];
                nx_json(['ok' => true, 'taken' => $taken, 'prev_credits' => (float)$prev['cr'], 'prev_points' => (float)$prev['pts'],
                         'curriculum' => $cur]);
            }
            nx_json(['ok' => true, 'results' => nx_results($NX_DB), 'students' => nx_students_min($NX_DB),
                     'sessions' => nx_sessions($NX_DB), 'grades' => NX_GRADES] + $catalog);
        }

        nx_check_csrf();
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'texts') {
            $items = json_decode((string)($_POST['items'] ?? '{}'), true);
            if (!is_array($items)) { nx_json(['ok' => false, 'error' => 'Nothing to save.'], 422); }
            $known = array_column(nx_q($NX_DB, "SELECT text_key FROM student_portal_texts")['rows'], 'text_key');
            $n = 0;
            foreach ($items as $key => $vals) {
                if (!in_array($key, $known, true) || !is_array($vals)) { continue; }
                $v = [];
                foreach (['en', 'bn', 'fr', 'es', 'ru'] as $l) { $v[$l] = mb_substr(trim((string)($vals[$l] ?? '')), 0, 2000); }
                if ($v['en'] === '') { nx_json(['ok' => false, 'error' => "English text is required ($key)."], 422); }
                nx_q($NX_DB, "UPDATE student_portal_texts SET value_en=?, value_bn=?, value_fr=?, value_es=?, value_ru=? WHERE text_key=?",
                     'ssssss', [$v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], $key]);
                $n++;
            }
            nx_json(['ok' => true, 'saved' => $n]);
        }

        if ($action === 'settings') {
            $cur = nx_tr_settings($NX_DB);
            $new = [];
            foreach (array_keys(NX_TR_DEFAULTS) as $k) {
                $old = $cur[$k]['custom'];
                $up  = nx_tr_store($k);
                if ($up !== '') { $new[$k] = $up; }
                elseif (($_POST['reset_' . $k] ?? '') === '1') { $new[$k] = ''; }
                else { continue; }
                if ($old !== '' && $old !== $new[$k]) { nx_tr_remove($old); }
            }
            $new['show_seal'] = ($_POST['show_seal'] ?? '1') === '0' ? '0' : '1';
            foreach ($new as $k => $v) {
                nx_q($NX_DB, "INSERT INTO result_settings (setting_key, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", 'ss', [$k, $v]);
            }
            nx_json(['ok' => true, 'settings' => nx_tr_settings($NX_DB)]);
        }

        if ($action === 'status') {
            $id = (int)($_POST['id'] ?? 0);
            $st = ($_POST['status'] ?? '') === 'Published' ? 'Published' : 'Draft';
            nx_q($NX_DB, "UPDATE student_results SET status=?, published_at=IF(?='Published', COALESCE(published_at, NOW()), NULL) WHERE id=?",
                 'ssi', [$st, $st, $id]);
            nx_json(['ok' => true, 'results' => nx_results($NX_DB)]);
        }

        if ($action === 'delete') {
            nx_q($NX_DB, "DELETE FROM student_results WHERE id=?", 'i', [(int)($_POST['id'] ?? 0)]);
            nx_json(['ok' => true, 'results' => nx_results($NX_DB)]);
        }

        if ($action === 'save') {
            $id      = (int)($_POST['id'] ?? 0);
            $ref     = (int)($_POST['student_ref'] ?? 0);
            $semNo   = (int)($_POST['semester_no'] ?? 0);
            $session = trim((string)($_POST['session_year'] ?? ''));
            $status  = ($_POST['status'] ?? '') === 'Published' ? 'Published' : 'Draft';
            $courses = json_decode((string)($_POST['courses'] ?? '[]'), true);

            $stu = nx_q($NX_DB, "SELECT id, department_id, program FROM students WHERE id=?", 'i', [$ref])['rows'][0] ?? null;
            if (!$stu) { nx_json(['ok' => false, 'error' => 'Please choose a student.'], 422); }
            $prog = nx_program_info($catalog, $stu['department_id'], $stu['program']);
            $max  = $prog ? $prog['semesters'] : 12;
            if ($semNo < 1 || $semNo > $max) { nx_json(['ok' => false, 'error' => "Semester must be between 1 and $max for this program."], 422); }
            if ($session === '' || mb_strlen($session) > 40) { nx_json(['ok' => false, 'error' => 'Please choose an exam session.'], 422); }
            if (!is_array($courses) || !$courses) { nx_json(['ok' => false, 'error' => 'Add at least one course.'], 422); }

            $clean = []; $codes = [];
            foreach ($courses as $i => $c) {
                $code  = trim((string)($c['code'] ?? ''));
                $title = trim((string)($c['title'] ?? ''));
                $cr    = (float)($c['credit'] ?? 0);
                $grade = (string)($c['grade'] ?? '');
                $marksIn = $c['marks'] ?? '';
                $marks = null;
                if ($marksIn !== '' && $marksIn !== null) {
                    if (!is_numeric($marksIn) || (float)$marksIn < 0 || (float)$marksIn > 100) { nx_json(['ok' => false, 'error' => "Row " . ($i + 1) . ": marks must be between 0 and 100."], 422); }
                    $marks = round((float)$marksIn, 2);
                    $grade = um_grade_from_marks($marks);   /* marks decide the grade */
                }
                $n = $i + 1;
                if ($code === '' || $title === '') { nx_json(['ok' => false, 'error' => "Row $n: course code and title are required."], 422); }
                if ($cr <= 0 || $cr > 12) { nx_json(['ok' => false, 'error' => "Row $n: credit must be between 0.5 and 12."], 422); }
                if (!array_key_exists($grade, NX_GRADES)) { nx_json(['ok' => false, 'error' => "Row $n ($code): please choose a grade."], 422); }
                $key = strtoupper($code);
                if (isset($codes[$key])) { nx_json(['ok' => false, 'error' => "Course $code is listed twice."], 422); }
                $codes[$key] = true;
                $clean[] = [mb_substr($code, 0, 60), mb_substr($title, 0, 255), $cr, $grade, NX_GRADES[$grade], $marks];
            }

            /* Enrollment check: the student must have a confirmed enrollment for this semester,
               and every course in the result must belong to that enrollment. */
            $enr = nx_q($NX_DB, "SELECT id FROM course_enrollments WHERE student_ref=? AND semester_no=? AND status='confirmed' LIMIT 1",
                        'ii', [$ref, $semNo])['rows'][0] ?? null;
            if (!$enr) { nx_json(['ok' => false, 'error' => "This student has no confirmed enrollment for semester $semNo. Enroll the student first, then enter the result."], 422); }
            $enrCodes = [];
            foreach (nx_q($NX_DB, "SELECT course_code FROM course_enrollment_items WHERE enrollment_id=?", 'i', [(int)$enr['id']])['rows'] as $r) {
                $enrCodes[strtoupper(trim($r['course_code']))] = true;
            }
            foreach ($clean as $c) {
                if (!isset($enrCodes[strtoupper(trim($c[0]))])) {
                    nx_json(['ok' => false, 'error' => "Course {$c[0]} is not in this student's semester $semNo enrollment."], 422);
                }
            }

            $dup = nx_q($NX_DB, "SELECT id FROM student_results WHERE student_ref=? AND semester_no=? AND id<>?", 'iii', [$ref, $semNo, $id])['rows'];
            if ($dup) { nx_json(['ok' => false, 'error' => "This student already has a result for semester $semNo. Edit that one instead."], 422); }

            $NX_DB->begin_transaction();
            try {
                if ($id) {
                    $ok = nx_q($NX_DB, "SELECT id FROM student_results WHERE id=?", 'i', [$id])['rows'];
                    if (!$ok) { throw new RuntimeException('Result not found.'); }
                    nx_q($NX_DB, "UPDATE student_results SET student_ref=?, semester_no=?, session_year=?, status=?,
                                   published_at=IF(?='Published', COALESCE(published_at, NOW()), NULL) WHERE id=?",
                         'iisssi', [$ref, $semNo, $session, $status, $status, $id]);
                    nx_q($NX_DB, "DELETE FROM student_result_courses WHERE result_id=?", 'i', [$id]);
                } else {
                    $id = nx_q($NX_DB, "INSERT INTO student_results (student_ref, semester_no, session_year, status, published_at)
                                         VALUES (?,?,?,?, IF(?='Published', NOW(), NULL))",
                               'iisss', [$ref, $semNo, $session, $status, $status])['id'];
                }
                foreach ($clean as $i => $c) {
                    $sort = $i + 1;
                    nx_q($NX_DB, "INSERT INTO student_result_courses (result_id, course_code, course_title, credit, grade, grade_point, sort_order, marks)
                                   VALUES (?,?,?,?,?,?,?,?)", 'issdsdid', [$id, $c[0], $c[1], $c[2], $c[3], $c[4], $sort, $c[5]]);
                }
                $NX_DB->commit();
            } catch (Throwable $e) {
                $NX_DB->rollback();
                throw $e;
            }
            nx_json(['ok' => true, 'id' => $id, 'results' => nx_results($NX_DB)]);
        }
        nx_json(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (mysqli_sql_exception $e) {
        error_log('[students-result-semester] ' . $e->getMessage());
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
  <title>Semester-wise Results</title>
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

  .nx-stucard {
    border: 1px solid var(--nx-line);
    border-radius: 14px;
    padding: 12px 14px;
    display: flex;
    gap: 12px;
    align-items: center;
    min-height: 70px;
    margin-top: 22px;
    background: #fbfcff;
  }

  .nx-stucard.empty {
    color: var(--nx-muted);
    justify-content: center;
  }

  .nx-course-table td {
    padding: 8px 10px;
  }

  .nx-course-table .nx-input,
  .nx-course-table .nx-select {
    height: 40px;
  }

  .nx-gp {
    font-weight: 800;
    text-align: center;
    background: #f1f4f9;
    border-radius: 10px;
    padding: 9px 0;
  }

  .nx-gp.f {
    background: #fee2e6;
    color: #b91c1c;
  }

  .nx-metrics {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
  }

  .nx-metric {
    border: 1px solid var(--nx-line);
    border-radius: 14px;
    padding: 14px 16px;
    background: linear-gradient(180deg, #fff, #fbfcff);
  }

  .nx-metric .k {
    font-size: 12px;
    color: var(--nx-muted);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
  }

  .nx-metric .v {
    font-size: 28px;
    font-weight: 800;
    color: var(--nx-brand);
    line-height: 1.15;
    margin-top: 4px;
  }

  .nx-gpa {
    font-weight: 800;
    font-size: 15px;
  }

  .nx-sem-taken {
    color: #94a3b8;
  }

  .nx-tr-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
  }

  @media (max-width: 767px) {
    .nx-metrics {
      grid-template-columns: 1fr 1fr;
    }
  }

  .nx-design-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
  }

  .nx-design {
    border: 1px solid var(--nx-line);
    border-radius: 16px;
    padding: 14px;
    background: #fbfcff;
  }

  .nx-design .t {
    font-weight: 800;
    margin-bottom: 10px;
  }

  .nx-design .t small {
    display: block;
    font-weight: 500;
    color: var(--nx-muted);
    font-size: 12px;
  }

  .nx-design .pv {
    height: 130px;
    border: 1px dashed #d5dae6;
    border-radius: 12px;
    background: #fff center/contain no-repeat;
    margin-bottom: 8px;
    background-origin: content-box;
    padding: 10px;
  }

  .nx-design .state {
    font-size: 12px;
    font-weight: 700;
    color: var(--nx-muted);
    margin-bottom: 10px;
  }

  .nx-design .state.custom {
    color: var(--nx-ok);
  }

  .nx-design .state.pending {
    color: var(--nx-warn);
  }

  .nx-sign-preview {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    border: 1px solid var(--nx-line);
    border-radius: 14px;
    padding: 18px;
    font-size: 13px;
    color: #4b5563;
  }

  .nx-sign-preview .sign {
    min-width: 280px;
    text-align: right;
  }

  .nx-sign-preview .art {
    position: relative;
    height: 112px;
  }

  .nx-sign-preview .seal {
    position: absolute;
    left: 0;
    bottom: 4px;
    width: 98px;
    height: 98px;
    object-fit: contain;
    opacity: .9;
    transform: rotate(-9deg);
  }

  .nx-sign-preview .sig {
    position: absolute;
    right: 0;
    bottom: 6px;
    max-width: 172px;
    max-height: 72px;
    object-fit: contain;
    mix-blend-mode: multiply;
  }

  .nx-sign-preview .line {
    border-top: 1px solid #111827;
    padding-top: 8px;
    font-weight: 800;
    color: #111827;
  }

  @media (max-width: 767px) {
    .nx-design-grid {
      grid-template-columns: 1fr;
    }

    .nx-sign-preview {
      flex-direction: column;
      align-items: stretch;
    }
  }

  .nx-tx-table td {
    padding: 8px;
    vertical-align: top;
  }

  .nx-tx-table textarea {
    width: 100%;
    min-height: 42px;
    border: 1px solid var(--nx-line);
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 13px;
    resize: vertical;
    background: #fbfcff;
  }

  .nx-tx-table textarea:focus {
    outline: none;
    border-color: #d65a70;
    background: #fff;
  }

  .nx-tx-table textarea.changed {
    border-color: var(--nx-warn);
    background: #fffbeb;
  }

  .nx-tx-key {
    font-family: ui-monospace, Consolas, monospace;
    font-size: 12px;
    color: #475569;
    word-break: break-all;
  }

  .nx-tx-grp {
    display: inline-block;
    margin-top: 4px;
    font-size: 11px;
    font-weight: 700;
    color: var(--nx-brand);
    background: var(--nx-soft);
    border-radius: 6px;
    padding: 1px 6px;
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
                <h2><i class="fa-solid fa-square-poll-vertical me-2"></i>Semester-wise Results</h2>
                <p>Only <b>Published</b> results appear on the website and in the student portal. Drafts stay hidden.</p>
              </div>
              <div class="d-flex gap-2 flex-wrap" style="position:relative;z-index:1">
                <button class="nx-btn nx-btn-white" id="btnTexts" style="background:rgba(255,255,255,.16);color:#fff;border-color:rgba(255,255,255,.4)"><i class="fa-solid fa-language"></i> Portal Texts</button>
                <button class="nx-btn nx-btn-white" id="btnDesign" style="background:rgba(255,255,255,.16);color:#fff;border-color:rgba(255,255,255,.4)"><i class="fa-solid fa-stamp"></i> Transcript Design</button>
                <button class="nx-btn nx-btn-white" id="btnAdd"><i class="fa-solid fa-plus"></i> Add Result</button>
              </div>
            </div>

            <div class="nx-stats">
              <div class="nx-stat"><div class="ic"><i class="fa-solid fa-file-lines"></i></div><div><div class="k">Results</div><div class="v" id="stTotal">0</div></div></div>
              <div class="nx-stat"><div class="ic g"><i class="fa-solid fa-globe"></i></div><div><div class="k">Published</div><div class="v" id="stPub">0</div></div></div>
              <div class="nx-stat"><div class="ic y"><i class="fa-solid fa-pen-ruler"></i></div><div><div class="k">Draft</div><div class="v" id="stDraft">0</div></div></div>
              <div class="nx-stat"><div class="ic b"><i class="fa-solid fa-user-graduate"></i></div><div><div class="k">Students</div><div class="v" id="stStu">0</div></div></div>
            </div>

            <div class="nx-card"><div class="nx-card-body">
              <div class="nx-filters six" style="grid-template-columns:2fr repeat(6,1fr)">
                <div class="nx-search"><i class="fa-solid fa-magnifying-glass"></i><input id="qSearch" class="nx-input" placeholder="Search student ID, name, reg no..."></div>
                <select id="qDept" class="nx-select"><option value="">All departments</option></select>
                <select id="qProgram" class="nx-select"><option value="">All programs</option></select>
                <select id="qLevel" class="nx-select"><option value="">All levels</option><option value="UG">Undergraduate</option><option value="PG">Postgraduate</option></select>
                <select id="qSem" class="nx-select"><option value="">All semesters</option></select>
                <select id="qSession" class="nx-select"><option value="">All sessions</option></select>
                <select id="qStatus" class="nx-select"><option value="">All status</option><option>Published</option><option>Draft</option></select>
              </div>

              <div class="nx-table-wrap">
                <table class="nx-table">
                  <thead><tr>
                    <th>#</th><th>Student</th><th>Program</th><th>Semester</th><th>Session</th><th>Courses</th>
                    <th>Credits</th><th>GPA</th><th>CGPA</th><th>Status</th><th style="text-align:right">Action</th>
                  </tr></thead>
                  <tbody id="tbBody"><tr><td colspan="11" class="nx-empty"><i class="fa-solid fa-spinner fa-spin"></i>Loading...</td></tr></tbody>
                </table>
              </div>
              <div class="nx-foot">
                <div id="tbCount">0 results</div>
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

  <!-- Add / Edit result -->
  <div class="nx-modal" id="mForm">
    <div class="nx-dialog lg">
      <div class="nx-dialog-h"><h5 id="fTitle">Add Result</h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b">
        <input type="hidden" id="fId">
        <div class="nx-section-t">1. Student</div>
        <div class="nx-grid">
          <div class="nx-f w6">
            <label class="req">Student</label>
            <input class="nx-input" id="fStudentPick" list="stuList" placeholder="Type Student ID or name...">
            <datalist id="stuList"></datalist>
            <div class="nx-help">Students are managed in <a href="students-list.php">Student List</a>.</div>
          </div>
          <div class="nx-f w6"><div id="fStudentCard" class="nx-stucard empty">No student selected.</div></div>
        </div>

        <div class="nx-section-t mt-4">2. Semester</div>
        <div class="nx-grid">
          <div class="nx-f"><label class="req">Semester</label><select class="nx-select" id="fSem" disabled><option value="">Choose a student first</option></select></div>
          <div class="nx-f"><label class="req">Exam session</label><select class="nx-select" id="fSession"></select></div>
          <div class="nx-f"><label class="req">Status</label>
            <select class="nx-select" id="fStatus"><option value="Draft">Draft (hidden from website)</option><option value="Published">Published (visible)</option></select></div>
        </div>

        <div class="nx-section-t mt-4">3. Courses &amp; grades</div>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
          <div class="nx-help m-0" id="fCurrNote">Pick a semester to load its courses from the curriculum.</div>
          <div class="d-flex gap-2">
            <button type="button" class="nx-btn nx-btn-light" id="btnLoadCurr" disabled><i class="fa-solid fa-book-open"></i> Load curriculum</button>
            <button type="button" class="nx-btn nx-btn-light" id="btnAddRow"><i class="fa-solid fa-plus"></i> Add row</button>
          </div>
        </div>
        <div class="nx-table-wrap">
          <table class="nx-table nx-course-table" style="min-width:820px">
            <thead><tr><th style="width:50px">#</th><th style="width:150px">Course code</th><th>Course title</th><th style="width:110px">Credit</th><th style="width:100px">Marks</th><th style="width:130px">Grade</th><th style="width:110px">Grade point</th><th style="width:60px"></th></tr></thead>
            <tbody id="courseBody"></tbody>
          </table>
        </div>

        <div class="nx-metrics mt-3">
          <div class="nx-metric"><div class="k">Credits</div><div class="v" id="mCredits">0</div></div>
          <div class="nx-metric"><div class="k">Semester GPA</div><div class="v" id="mGpa">0.00</div></div>
          <div class="nx-metric"><div class="k">CGPA (till this semester)</div><div class="v" id="mCgpa">0.00</div></div>
          <div class="nx-metric"><div class="k">Letter (CGPA)</div><div class="v" id="mLetter">-</div></div>
        </div>
        <div class="nx-help">Grade points follow the official scale (A+ 4.00 ... F 0.00). CGPA is credit-weighted across all semesters up to this one.</div>
        <div class="nx-alert" id="fAlert"></div>
      </div>
      <div class="nx-dialog-f">
        <button type="button" class="nx-btn nx-btn-light" data-close>Cancel</button>
        <button type="button" class="nx-btn nx-btn-light" id="btnSaveDraft"><i class="fa-regular fa-floppy-disk"></i> Save as Draft</button>
        <button type="button" class="nx-btn nx-btn-primary" id="btnSavePub"><i class="fa-solid fa-globe"></i> Save &amp; Publish</button>
      </div>
    </div>
  </div>

  <!-- View -->
  <div class="nx-modal" id="mView">
    <div class="nx-dialog lg">
      <div class="nx-dialog-h"><h5>Result Details</h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b" id="vBody"></div>
      <div class="nx-dialog-f">
        <button class="nx-btn nx-btn-light" id="vEdit"><i class="fa-regular fa-pen-to-square"></i> Edit</button>
        <button class="nx-btn nx-btn-primary" data-close>Close</button>
      </div>
    </div>
  </div>

  <!-- Delete -->
  <div class="nx-modal" id="mDel">
    <div class="nx-dialog sm">
      <div class="nx-dialog-h"><h5>Delete result?</h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b"><p class="mb-2"><b id="delName"></b></p><p class="mb-0" style="color:#9f1239">The semester result and all its course grades will be removed.</p></div>
      <div class="nx-dialog-f">
        <button class="nx-btn nx-btn-light" data-close>Cancel</button>
        <button class="nx-btn nx-btn-danger" id="btnDelete"><i class="fa-regular fa-trash-can"></i> Delete</button>
      </div>
    </div>
  </div>

  <!-- Transcript design -->
  <div class="nx-modal" id="mDesign">
    <div class="nx-dialog">
      <div class="nx-dialog-h"><h5>Transcript Design</h5><button class="nx-x" data-close>&times;</button></div>
      <form id="dForm">
        <div class="nx-dialog-b">
          <p class="nx-help mt-0 mb-3">These images appear on every transcript (student portal, undergraduate and graduate result pages, print and PDF). Leave a slot on its default if you do not upload anything.</p>
          <div class="nx-design-grid">
            <div class="nx-design" data-key="transcript_logo">
              <div class="t">Logo <small>above "Nexora University"</small></div>
              <div class="pv logo"></div>
              <div class="state"></div>
              <label class="nx-btn nx-btn-light w-100"><i class="fa-solid fa-upload"></i> Choose logo<input type="file" name="transcript_logo" accept="image/png,image/jpeg,image/webp" hidden></label>
              <button type="button" class="nx-btn nx-btn-light w-100 mt-2 reset"><i class="fa-solid fa-rotate-left"></i> Use default</button>
              <input type="hidden" name="reset_transcript_logo" value="0">
            </div>
            <div class="nx-design" data-key="signature_image">
              <div class="t">Signature <small>Controller of Examinations</small></div>
              <div class="pv sig"></div>
              <div class="state"></div>
              <label class="nx-btn nx-btn-light w-100"><i class="fa-solid fa-upload"></i> Choose signature<input type="file" name="signature_image" accept="image/png,image/jpeg,image/webp" hidden></label>
              <button type="button" class="nx-btn nx-btn-light w-100 mt-2 reset"><i class="fa-solid fa-rotate-left"></i> Use default</button>
              <input type="hidden" name="reset_signature_image" value="0">
            </div>
            <div class="nx-design" data-key="seal_image">
              <div class="t">Seal <small>official stamp</small></div>
              <div class="pv seal"></div>
              <div class="state"></div>
              <label class="nx-btn nx-btn-light w-100"><i class="fa-solid fa-upload"></i> Choose seal<input type="file" name="seal_image" accept="image/png,image/jpeg,image/webp" hidden></label>
              <button type="button" class="nx-btn nx-btn-light w-100 mt-2 reset"><i class="fa-solid fa-rotate-left"></i> Use default</button>
              <input type="hidden" name="reset_seal_image" value="0">
            </div>
          </div>
          <div class="d-flex align-items-center gap-2 mt-3">
            <label class="nx-switch"><input type="checkbox" id="dShowSeal" checked><span></span></label>
            <span style="font-weight:600">Show the seal on transcripts</span>
          </div>
          <div class="nx-section-t mt-4">Preview</div>
          <div class="nx-sign-preview">
            <div class="txt">This transcript contains the published academic performance of the student.</div>
            <div class="sign">
              <div class="art"><img class="seal" alt=""><img class="sig" alt=""></div>
              <div class="line">Controller of Examinations</div><span>Nexora University</span>
            </div>
          </div>
          <div class="nx-help">Tip: a PNG with a transparent background looks best for the signature and seal. Max 2 MB each.</div>
          <div class="nx-alert" id="dAlert"></div>
        </div>
        <div class="nx-dialog-f">
          <button type="button" class="nx-btn nx-btn-light" data-close>Cancel</button>
          <button type="submit" class="nx-btn nx-btn-primary" id="dSave"><i class="fa-regular fa-floppy-disk"></i> Save design</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Portal texts (5 languages) -->
  <div class="nx-modal" id="mTexts">
    <div class="nx-dialog lg">
      <div class="nx-dialog-h"><h5>Student Portal Texts <small style="font-weight:500;color:#64748b;font-size:13px">— My Results &amp; My Profile pages, 5 languages</small></h5><button class="nx-x" data-close>&times;</button></div>
      <div class="nx-dialog-b">
        <div class="mb-3" style="display:grid;grid-template-columns:240px minmax(0,1fr);gap:10px">
          <select class="nx-select" id="txGroup"></select>
          <div class="nx-search"><i class="fa-solid fa-magnifying-glass"></i><input class="nx-input" id="txSearch" placeholder="Search text in any language..."></div>
        </div>
        <div class="nx-table-wrap" style="max-height:58vh">
          <table class="nx-table nx-tx-table" style="min-width:1100px">
            <thead><tr><th style="width:170px">Key</th><th>English (en)</th><th>Bengali (bn)</th><th>French (fr)</th><th>Spanish (es)</th><th>Russian (ru)</th></tr></thead>
            <tbody id="txBody"></tbody>
          </table>
        </div>
        <div class="nx-help">English is required. An empty translation shows the English text. Words like {program} and {department} are placeholders — keep them.</div>
        <div class="nx-alert" id="txAlert"></div>
      </div>
      <div class="nx-dialog-f">
        <span class="me-auto nx-help m-0" id="txDirty"></span>
        <button type="button" class="nx-btn nx-btn-light" data-close>Close</button>
        <button type="button" class="nx-btn nx-btn-primary" id="txSave"><i class="fa-regular fa-floppy-disk"></i> Save texts</button>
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

  let S = { results: [], students: [], departments: [], programs: [], sessions: [], grades: {} };
  let page = 1, delId = 0, viewId = 0;
  let F = { student: null, prevCredits: 0, prevPoints: 0, taken: [], curriculum: null };
  const $ = id => document.getElementById(id);
  const fmt = n => (Number(n) || 0).toFixed(2);
  const crFmt = n => { const x = Number(n) || 0; return Number.isInteger(x) ? String(x) : x.toFixed(1); };

  const deptLabel = id => (S.departments.find(d => d.id === id) || {}).label || id;
  const progOf = (d, p) => S.programs.find(x => x.department_id === d && x.program === p);
  const progLabel = (d, p) => (progOf(d, p) || {}).label || p.toUpperCase();
  const semLabel = (lvl, n) => `${lvl}-${n}`;
  function letter(c){
    c = Number(c) || 0;
    if (c >= 4) return "A+"; if (c >= 3.75) return "A"; if (c >= 3.5) return "A-"; if (c >= 3.25) return "B+";
    if (c >= 3) return "B"; if (c >= 2.75) return "B-"; if (c >= 2.5) return "C+"; if (c >= 2.25) return "C";
    if (c >= 2) return "D"; return "F";
  }
  const avatar = s => s.image
    ? `<img class="nx-avatar" src="${NX.esc("../" + s.image)}" alt="">`
    : `<div class="nx-avatar">${NX.esc((s.full_name || "?").split(/\s+/).slice(0, 2).map(w => w[0]).join("").toUpperCase())}</div>`;

  function fillSelect(el, items, first, selected){
    el.innerHTML = (first !== null ? `<option value="">${first}</option>` : "") +
      items.map(i => `<option value="${NX.esc(i.v)}"${String(i.v) === String(selected) ? " selected" : ""}${i.dis ? " disabled" : ""}>${NX.esc(i.t)}</option>`).join("");
  }
  function fillFilters(){
    const d = $("qDept").value, p = $("qProgram").value, sm = $("qSem").value, ss = $("qSession").value;
    fillSelect($("qDept"), S.departments.map(x => ({v:x.id, t:x.label})), "All departments", d);
    fillSelect($("qProgram"), S.programs.filter(x => !$("qDept").value || x.department_id === $("qDept").value)
      .map(x => ({v:x.department_id + "|" + x.program, t:x.label})), "All programs", p);
    const sems = []; for (let i = 1; i <= 12; i++) sems.push({v:"UG-" + i, t:"UG-" + i}); for (let i = 1; i <= 4; i++) sems.push({v:"PG-" + i, t:"PG-" + i});
    fillSelect($("qSem"), sems, "All semesters", sm);
    const used = [...new Set(S.results.map(r => r.session_year))];
    fillSelect($("qSession"), used.map(x => ({v:x, t:x})), "All sessions", ss);
  }

  function filtered(){
    const q = NX.norm($("qSearch").value), d = $("qDept").value, p = $("qProgram").value, l = $("qLevel").value,
          sm = $("qSem").value, ss = $("qSession").value, st = $("qStatus").value;
    return S.results.filter(r =>
      (!q || [r.student_id, r.full_name, r.reg_no, r.batch].some(v => NX.norm(v).includes(q))) &&
      (!d || r.department_id === d) && (!p || (r.department_id + "|" + r.program) === p) && (!l || r.level === l) &&
      (!sm || semLabel(r.level, r.semester_no) === sm) && (!ss || r.session_year === ss) && (!st || r.status === st));
  }

  function render(){
    $("stTotal").textContent = S.results.length;
    $("stPub").textContent = S.results.filter(r => r.status === "Published").length;
    $("stDraft").textContent = S.results.filter(r => r.status === "Draft").length;
    $("stStu").textContent = new Set(S.results.map(r => r.student_ref)).size;

    const rows = filtered(), size = +$("pageSize").value;
    const pages = Math.max(1, Math.ceil(rows.length / size));
    page = Math.min(Math.max(page, 1), pages);
    const start = (page - 1) * size;
    $("tbBody").innerHTML = rows.slice(start, start + size).map((r, i) => `
      <tr>
        <td><b>${start + i + 1}</b></td>
        <td><div class="nx-person">${avatar(r)}<div><div class="n">${NX.esc(r.full_name)}</div><div class="s"><span class="nx-chip dark" style="padding:2px 8px">${NX.esc(r.student_id)}</span> ${NX.esc(r.batch)}</div></div></div></td>
        <td><div style="font-weight:600">${NX.esc(progLabel(r.department_id, r.program))}</div><span class="nx-chip ${r.level === "PG" ? "pg" : "ug"}" style="margin-top:4px">${r.level === "PG" ? "Postgraduate" : "Undergraduate"}</span></td>
        <td><span class="nx-chip">${semLabel(r.level, r.semester_no)}</span></td>
        <td>${NX.esc(r.session_year)}</td>
        <td>${r.course_count}</td>
        <td>${crFmt(r.credits)}</td>
        <td class="nx-gpa">${fmt(r.gpa)}</td>
        <td class="nx-gpa" style="color:#7a1026">${fmt(r.cgpa)}</td>
        <td><div class="d-flex align-items-center gap-2">
          <label class="nx-switch" title="Publish"><input type="checkbox" ${r.status === "Published" ? "checked" : ""} onchange="setStatus(${r.id}, this.checked)"><span></span></label>
          <span class="nx-chip ${r.status === "Published" ? "ok" : "warn"}"><span class="nx-dot"></span>${r.status}</span></div></td>
        <td><div class="nx-actions">
          <button class="nx-icon-btn" title="View" onclick="viewResult(${r.id})"><i class="fa-regular fa-eye"></i></button>
          <button class="nx-icon-btn" title="Edit" onclick="editResult(${r.id})"><i class="fa-regular fa-pen-to-square"></i></button>
          <button class="nx-icon-btn del" title="Delete" onclick="askDelete(${r.id})"><i class="fa-regular fa-trash-can"></i></button>
        </div></td>
      </tr>`).join("") || `<tr><td colspan="11"><div class="nx-empty"><i class="fa-regular fa-folder-open"></i>No results found.</div></td></tr>`;
    $("tbCount").textContent = `${rows.length} result${rows.length === 1 ? "" : "s"} • Page ${page} of ${pages}`;
    $("tbPrev").disabled = page <= 1; $("tbNext").disabled = page >= pages;
  }

  async function load(){
    try {
      const j = await NX.get(); S = j; fillFilters();
      const pre = new URLSearchParams(location.search).get("student");
      if (pre) $("qSearch").value = pre;
      render();
    } catch(e){ $("tbBody").innerHTML = `<tr><td colspan="11"><div class="nx-empty" style="color:#b91c1c"><i class="fa-solid fa-triangle-exclamation"></i>${NX.esc(e.message)}</div></td></tr>`; }
  }

  /* ---------------- form ---------------- */
  function gradeOptions(sel){
    return `<option value="">Select</option>` + Object.keys(S.grades).map(g => `<option${g === sel ? " selected" : ""}>${g}</option>`).join("");
  }
  function addRow(c){
    c = c || {};
    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td class="rn" style="font-weight:700"></td>
      <td><input class="nx-input c-code" maxlength="60" value="${NX.esc(c.code || "")}" placeholder="CSE-101"></td>
      <td><input class="nx-input c-title" maxlength="255" value="${NX.esc(c.title || "")}" placeholder="Course title"></td>
      <td><input class="nx-input c-credit" type="number" min="0.5" max="12" step="0.5" value="${c.credit ?? ""}" placeholder="3"></td>
      <td><input class="nx-input c-marks" type="number" min="0" max="100" step="0.01" value="${c.marks ?? ""}" placeholder="0-100"></td>
      <td><select class="nx-select c-grade">${gradeOptions(c.grade || "")}</select></td>
      <td><div class="nx-gp c-gp">-</div></td>
      <td><button type="button" class="nx-icon-btn del c-del" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>`;
    $("courseBody").appendChild(tr);
    renumber(); recalc();
  }
  function renumber(){ [...$("courseBody").rows].forEach((tr, i) => tr.querySelector(".rn").textContent = i + 1); }
  function readRows(){
    return [...$("courseBody").rows].map(tr => ({
      code: tr.querySelector(".c-code").value.trim(), title: tr.querySelector(".c-title").value.trim(),
      credit: parseFloat(tr.querySelector(".c-credit").value) || 0, grade: tr.querySelector(".c-grade").value,
      marks: tr.querySelector(".c-marks").value
    })).filter(c => c.code || c.title || c.grade);
  }
  function recalc(){
    let cr = 0, pts = 0;
    [...$("courseBody").rows].forEach(tr => {
      const g = tr.querySelector(".c-grade").value, box = tr.querySelector(".c-gp");
      const credit = parseFloat(tr.querySelector(".c-credit").value) || 0;
      if (g in S.grades) {
        box.textContent = fmt(S.grades[g]); box.classList.toggle("f", g === "F" || g === "I");
        cr += credit; pts += credit * S.grades[g];
      } else { box.textContent = "-"; box.classList.remove("f"); }
    });
    const gpa = cr ? pts / cr : 0;
    const tc = cr + F.prevCredits, cg = tc ? (pts + F.prevPoints) / tc : 0;
    $("mCredits").textContent = crFmt(cr); $("mGpa").textContent = fmt(gpa);
    $("mCgpa").textContent = fmt(cg); $("mLetter").textContent = tc ? letter(cg) : "-";
  }
  function gradeFromMarks(m){
    return m >= 80 ? "A+" : m >= 75 ? "A" : m >= 70 ? "A-" : m >= 65 ? "B+" : m >= 60 ? "B" : m >= 55 ? "B-" : m >= 50 ? "C+" : m >= 45 ? "C" : m >= 40 ? "D" : "F";
  }
  $("courseBody").addEventListener("input", e => {
    if (!e.target.classList.contains("c-marks")) return;
    const tr = e.target.closest("tr"), v = e.target.value;
    tr.querySelector(".c-grade").value = v === "" ? "" : gradeFromMarks(parseFloat(v));
    recalc();
  });
  $("courseBody").addEventListener("input", recalc);
  $("courseBody").addEventListener("change", recalc);
  $("courseBody").addEventListener("click", e => {
    const b = e.target.closest(".c-del"); if (!b) return;
    b.closest("tr").remove(); renumber(); recalc();
  });
  $("btnAddRow").addEventListener("click", () => addRow());

  function studentByPick(v){
    v = NX.norm(v); if (!v) return null;
    return S.students.find(s => NX.norm(`${s.student_id} — ${s.full_name}`) === v) || S.students.find(s => NX.norm(s.student_id) === v) || null;
  }
  function showStudentCard(s){
    const c = $("fStudentCard");
    if (!s) { c.className = "nx-stucard empty"; c.innerHTML = "No student selected."; return; }
    c.className = "nx-stucard";
    c.innerHTML = `${avatar(s)}<div><div style="font-weight:800">${NX.esc(s.full_name)} <span class="nx-chip dark" style="padding:2px 8px">${NX.esc(s.student_id)}</span></div>
      <div style="font-size:13px;color:#64748b">${NX.esc(progLabel(s.department_id, s.program))} • Batch ${NX.esc(s.batch || "-")}</div>
      <div style="font-size:12px;color:#64748b">Reg: ${NX.esc(s.reg_no || "-")} ${s.status !== "active" ? '• <b style="color:#b91c1c">Inactive</b>' : ""}</div></div>`;
  }
  async function refreshStudent(keepSem){
    const s = F.student, editId = +$("fId").value || 0;
    if (!s) { fillSelect($("fSem"), [], "Choose a student first", ""); $("fSem").disabled = true; $("btnLoadCurr").disabled = true; F.prevCredits = F.prevPoints = 0; recalc(); return; }
    const sem = +($("fSem").value || keepSem || 0);
    const j = await NX.get({what:"student", student:s.id, sem, skip:editId});
    F.taken = j.taken; F.prevCredits = j.prev_credits; F.prevPoints = j.prev_points; F.curriculum = j.curriculum;
    const p = progOf(s.department_id, s.program), max = p ? p.semesters : (s.level === "PG" ? 4 : 12);
    const opts = [];
    for (let i = 1; i <= max; i++) {
      const t = F.taken.find(x => x.semester_no === i && x.id !== editId);
      opts.push({v:i, t:`Semester ${semLabel(s.level, i)}${t ? " — already entered (" + t.status + ")" : ""}`, dis:!!t});
    }
    fillSelect($("fSem"), opts, "Select semester", sem || "");
    $("fSem").disabled = false;
    $("btnLoadCurr").disabled = !sem;
    const n = (F.curriculum && F.curriculum.courses || []).length;
    $("fCurrNote").textContent = sem ? (n ? `Curriculum: ${F.curriculum.semester} has ${n} course(s).` : "No courses are set for this semester in Courses. Add rows by hand.") : "Pick a semester to load its courses from the curriculum.";
    recalc();
  }
  function loadCurriculum(force){
    const list = (F.curriculum && F.curriculum.courses) || [];
    if (!list.length) { NX.toast("No curriculum courses for this semester.", true); return; }
    const hasData = readRows().length > 0;
    if (hasData && !force && !confirm("Replace the current course rows with the curriculum courses?")) return;
    $("courseBody").innerHTML = ""; list.forEach(c => addRow({code:c.code, title:c.title, credit:c.credit}));
  }
  $("btnLoadCurr").addEventListener("click", () => loadCurriculum(false));
  $("fStudentPick").addEventListener("change", async function(){
    const s = studentByPick(this.value);
    if (s && F.student && s.id === F.student.id) return;
    if (this.value && !s) NX.toast("Student not found. Choose from the list.", true);
    F.student = s; showStudentCard(s); $("fSem").value = "";
    try { await refreshStudent(); } catch(e){ NX.toast(e.message, true); }
  });
  $("fSem").addEventListener("change", async () => {
    try {
      await refreshStudent();
      if (!readRows().length && F.curriculum && F.curriculum.courses.length) loadCurriculum(true);
    } catch(e){ NX.toast(e.message, true); }
  });

  function resetForm(){
    $("fId").value = ""; $("fStudentPick").value = ""; $("fStudentPick").disabled = false; F = { student:null, prevCredits:0, prevPoints:0, taken:[], curriculum:null };
    showStudentCard(null); $("courseBody").innerHTML = ""; $("fAlert").className = "nx-alert";
    $("stuList").innerHTML = S.students.map(s => `<option value="${NX.esc(s.student_id + " — " + s.full_name)}">`).join("");
    fillSelect($("fSession"), S.sessions.map(x => ({v:x, t:x})), "Select session", "");
    $("fStatus").value = "Draft";
  }
  async function openAdd(){
    resetForm(); $("fTitle").textContent = "Add Result";
    await refreshStudent(); NX.open("mForm"); setTimeout(() => $("fStudentPick").focus(), 50);
  }
  async function openEdit(id){
    try {
      const j = await NX.get({what:"result", id}); const r = j.result;
      resetForm(); $("fTitle").textContent = "Edit Result"; $("fId").value = r.id;
      F.student = S.students.find(s => s.id === r.student_ref) || null;
      $("fStudentPick").value = F.student ? `${F.student.student_id} — ${F.student.full_name}` : "";
      $("fStudentPick").disabled = true; showStudentCard(F.student);
      if (!S.sessions.includes(r.session_year)) S.sessions.push(r.session_year);
      fillSelect($("fSession"), S.sessions.map(x => ({v:x, t:x})), "Select session", r.session_year);
      $("fStatus").value = r.status;
      await refreshStudent(r.semester_no);
      r.courses.forEach(c => addRow(c));
      NX.close("mView"); NX.open("mForm");
    } catch(e){ NX.toast(e.message, true); }
  }
  async function save(status){
    const al = $("fAlert"); al.className = "nx-alert";
    const err = m => { al.textContent = m; al.className = "nx-alert err"; };
    if (!F.student) return err("Please choose a student.");
    if (!$("fSem").value) return err("Please choose a semester.");
    if (!$("fSession").value) return err("Please choose an exam session.");
    const courses = readRows();
    if (!courses.length) return err("Add at least one course.");
    const bad = courses.findIndex(c => !c.code || !c.title || !(c.credit > 0) || !(c.grade in S.grades));
    if (bad > -1) return err(`Row ${bad + 1}: fill course code, title, credit and grade.`);
    $("fStatus").value = status;
    const btns = [$("btnSaveDraft"), $("btnSavePub")]; btns.forEach(b => b.disabled = true);
    try {
      const j = await NX.post({action:"save", id:$("fId").value || 0, student_ref:F.student.id, semester_no:$("fSem").value,
                               session_year:$("fSession").value, status, courses:JSON.stringify(courses)});
      S.results = j.results; fillFilters(); render(); NX.close("mForm");
      NX.toast(status === "Published" ? "Result saved and published." : "Result saved as draft.");
    } catch(e){ err(e.message); }
    finally { btns.forEach(b => b.disabled = false); }
  }
  $("btnSaveDraft").addEventListener("click", () => save("Draft"));
  $("btnSavePub").addEventListener("click", () => save("Published"));

  /* ---------------- view / status / delete ---------------- */
  window.viewResult = async id => {
    try {
      const r = (await NX.get({what:"result", id})).result; viewId = id;
      $("vBody").innerHTML = `
        <div class="nx-tr-head">
          <div class="nx-person">${avatar(r)}<div><div class="n" style="font-size:18px">${NX.esc(r.full_name)}</div>
            <div class="s">${NX.esc(r.student_id)} • Reg ${NX.esc(r.reg_no || "-")} • Batch ${NX.esc(r.batch || "-")}</div>
            <div class="s">${NX.esc(progLabel(r.department_id, r.program))} • ${NX.esc(deptLabel(r.department_id))}</div></div></div>
          <div class="d-flex gap-2 flex-wrap"><span class="nx-chip">Semester ${semLabel(r.level, r.semester_no)}</span><span class="nx-chip">${NX.esc(r.session_year)}</span>
            <span class="nx-chip ${r.status === "Published" ? "ok" : "warn"}"><span class="nx-dot"></span>${r.status}</span></div>
        </div>
        <div class="nx-table-wrap"><table class="nx-table" style="min-width:640px"><thead><tr><th>#</th><th>Code</th><th>Course title</th><th>Credit</th><th>Marks</th><th>Grade</th><th>Grade point</th></tr></thead>
        <tbody>${r.courses.map((c, i) => `<tr><td>${i + 1}</td><td><b>${NX.esc(c.code)}</b></td><td>${NX.esc(c.title)}</td><td>${crFmt(c.credit)}</td><td>${c.marks === "" || c.marks == null ? "-" : c.marks}</td><td><b>${NX.esc(c.grade)}</b></td><td>${fmt(c.gp)}</td></tr>`).join("")}</tbody></table></div>
        <div class="nx-metrics mt-3">
          <div class="nx-metric"><div class="k">Credits (earned)</div><div class="v">${crFmt(r.credits)} <small style="font-size:14px;color:#64748b">(${crFmt(r.earned)})</small></div></div>
          <div class="nx-metric"><div class="k">Semester GPA</div><div class="v">${fmt(r.gpa)}</div></div>
          <div class="nx-metric"><div class="k">CGPA (all entered)</div><div class="v">${fmt(r.cgpa)}</div></div>
          <div class="nx-metric"><div class="k">CGPA (published only)</div><div class="v">${fmt(r.cgpa_published)}</div></div>
        </div>`;
      NX.open("mView");
    } catch(e){ NX.toast(e.message, true); }
  };
  $("vEdit").addEventListener("click", () => openEdit(viewId));
  window.editResult = id => openEdit(id);
  window.setStatus = async (id, on) => {
    try { const j = await NX.post({action:"status", id, status: on ? "Published" : "Draft"}); S.results = j.results; render(); NX.toast(on ? "Published — visible on the website." : "Moved to draft — hidden from the website."); }
    catch(e){ NX.toast(e.message, true); render(); }
  };
  window.askDelete = id => {
    const r = S.results.find(x => x.id === id); if (!r) return;
    delId = id; $("delName").textContent = `${r.full_name} (${r.student_id}) • Semester ${semLabel(r.level, r.semester_no)} • ${r.session_year}`; NX.open("mDel");
  };
  $("btnDelete").addEventListener("click", async () => {
    try { const j = await NX.post({action:"delete", id:delId}); S.results = j.results; fillFilters(); render(); NX.close("mDel"); NX.toast("Result deleted."); }
    catch(e){ NX.toast(e.message, true); }
  });

  /* ---------------- transcript design ---------------- */
  let D = null;
  const DEF_LABEL = { transcript_logo: "Default: built-in crest", signature_image: "Default signature", seal_image: "Default seal" };
  const CREST = "data:image/svg+xml;utf8," + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><g fill="none" stroke="#7a1026" stroke-width="3"><circle cx="60" cy="60" r="42"/><path d="M30 60c0-16 13-29 30-29s30 13 30 29-13 29-30 29-30-13-30-29z"/></g><path d="M60 28l13 11v15c0 16-9 28-13 31-4-3-13-15-13-31V39l13-11z" fill="#7a1026"/><path d="M60 36v40" stroke="#fff" stroke-width="3"/><path d="M52 50h16" stroke="#fff" stroke-width="3"/></svg>');
  const dSrc = {};
  function drawDesign(){
    document.querySelectorAll(".nx-design").forEach(box => {
      const k = box.dataset.key, st = D[k], pend = dSrc[k];
      const reset = box.querySelector('input[name="reset_' + k + '"]').value === "1";
      let src, label, cls = "";
      if (pend) { src = pend; label = "New image selected (not saved yet)"; cls = "pending"; }
      else if (reset || !st.custom) { src = k === "transcript_logo" ? CREST : "../" + (k === "signature_image" ? "assets/images/transcript/signature-default.png" : "assets/images/transcript/seal-default.svg"); label = reset && st.custom ? "Will reset to default on save" : DEF_LABEL[k]; cls = reset && st.custom ? "pending" : ""; }
      else { src = "../" + st.path; label = "Custom image"; cls = "custom"; }
      box.querySelector(".pv").style.backgroundImage = `url("${src}")`;
      const s = box.querySelector(".state"); s.textContent = label; s.className = "state " + cls;
      box.querySelector(".reset").style.display = (st.custom && !reset) || pend ? "" : "none";
      if (k === "signature_image") document.querySelector(".nx-sign-preview .sig").src = src;
      if (k === "seal_image") document.querySelector(".nx-sign-preview .seal").src = src;
    });
    document.querySelector(".nx-sign-preview .seal").style.display = $("dShowSeal").checked ? "" : "none";
  }
  async function openDesign(){
    try {
      D = (await NX.get({what:"settings"})).settings;
      $("dForm").reset(); Object.keys(dSrc).forEach(k => delete dSrc[k]);
      document.querySelectorAll('#dForm input[name^="reset_"]').forEach(i => i.value = "0");
      $("dShowSeal").checked = D.show_seal; $("dAlert").className = "nx-alert";
      drawDesign(); NX.open("mDesign");
    } catch(e){ NX.toast(e.message, true); }
  }
  document.querySelectorAll(".nx-design").forEach(box => {
    const k = box.dataset.key, inp = box.querySelector('input[type="file"]');
    inp.addEventListener("change", () => {
      const f = inp.files[0]; if (!f) return;
      if (f.size > 2 * 1024 * 1024) { NX.toast("Each image must be 2 MB or smaller.", true); inp.value = ""; return; }
      const rd = new FileReader(); rd.onload = e => { dSrc[k] = e.target.result; box.querySelector('input[name="reset_' + k + '"]').value = "0"; drawDesign(); }; rd.readAsDataURL(f);
    });
    box.querySelector(".reset").addEventListener("click", () => {
      inp.value = ""; delete dSrc[k];
      box.querySelector('input[name="reset_' + k + '"]').value = D[k].custom ? "1" : "0"; drawDesign();
    });
  });
  $("dShowSeal").addEventListener("change", drawDesign);
  $("dForm").addEventListener("submit", async e => {
    e.preventDefault(); const b = $("dSave"); b.disabled = true;
    try {
      const fd = new FormData($("dForm")); fd.append("action", "settings"); fd.append("show_seal", $("dShowSeal").checked ? "1" : "0");
      D = (await NX.post(fd)).settings; NX.close("mDesign"); NX.toast("Transcript design saved.");
    } catch(err){ $("dAlert").textContent = err.message; $("dAlert").className = "nx-alert err"; }
    finally { b.disabled = false; }
  });
  $("btnDesign").addEventListener("click", openDesign);

  /* ---------------- portal texts ---------------- */
  const TX_LANGS = ["en","bn","fr","es","ru"];
  let TX = [], txDirty = {};
  function txRender(){
    const g = $("txGroup").value, q = NX.norm($("txSearch").value);
    const list = TX.filter(r => (!g || r.grp === g) && (!q || r.text_key.includes(q) || TX_LANGS.some(l => NX.norm(r["value_" + l]).includes(q))));
    $("txBody").innerHTML = list.map(r => `<tr data-key="${NX.esc(r.text_key)}">
        <td><div class="nx-tx-key">${NX.esc(r.text_key)}</div><span class="nx-tx-grp">${NX.esc(r.grp)}</span></td>
        ${TX_LANGS.map(l => { const v = txDirty[r.text_key] ? txDirty[r.text_key][l] : r["value_" + l];
          const ch = txDirty[r.text_key] && txDirty[r.text_key][l] !== r["value_" + l];
          return `<td><textarea data-lang="${l}" class="${ch ? "changed" : ""}" ${l === "bn" ? 'lang="bn"' : ""}>${NX.esc(v)}</textarea></td>`; }).join("")}
      </tr>`).join("") || `<tr><td colspan="6"><div class="nx-empty">No texts found.</div></td></tr>`;
    const n = Object.keys(txDirty).length;
    $("txDirty").textContent = n ? `${n} text(s) changed — not saved yet` : "";
  }
  $("txBody").addEventListener("input", e => {
    const ta = e.target.closest("textarea"); if (!ta) return;
    const key = ta.closest("tr").dataset.key, r = TX.find(x => x.text_key === key);
    if (!txDirty[key]) { txDirty[key] = {}; TX_LANGS.forEach(l => txDirty[key][l] = r["value_" + l]); }
    txDirty[key][ta.dataset.lang] = ta.value;
    ta.classList.toggle("changed", ta.value !== r["value_" + ta.dataset.lang]);
    if (TX_LANGS.every(l => txDirty[key][l] === r["value_" + l])) delete txDirty[key];
    const n = Object.keys(txDirty).length; $("txDirty").textContent = n ? `${n} text(s) changed — not saved yet` : "";
  });
  $("txGroup").addEventListener("change", txRender);
  $("txSearch").addEventListener("input", txRender);
  async function openTexts(){
    try {
      TX = (await NX.get({what:"texts"})).texts; txDirty = {}; $("txAlert").className = "nx-alert";
      const groups = [...new Set(TX.map(r => r.grp))];
      $("txGroup").innerHTML = `<option value="">All groups (${TX.length})</option>` + groups.map(g => `<option value="${NX.esc(g)}">${NX.esc(g)} (${TX.filter(r => r.grp === g).length})</option>`).join("");
      $("txSearch").value = ""; txRender(); NX.open("mTexts");
    } catch(e){ NX.toast(e.message, true); }
  }
  $("txSave").addEventListener("click", async () => {
    const n = Object.keys(txDirty).length; if (!n) { NX.toast("Nothing changed."); return; }
    const b = $("txSave"); b.disabled = true; $("txAlert").className = "nx-alert";
    try {
      await NX.post({action:"texts", items:JSON.stringify(txDirty)});
      Object.entries(txDirty).forEach(([k, v]) => { const r = TX.find(x => x.text_key === k); TX_LANGS.forEach(l => r["value_" + l] = v[l]); });
      txDirty = {}; txRender(); NX.toast(n + " text(s) saved.");
    } catch(e){ $("txAlert").textContent = e.message; $("txAlert").className = "nx-alert err"; }
    finally { b.disabled = false; }
  });
  $("btnTexts").addEventListener("click", openTexts);

  $("btnAdd").addEventListener("click", openAdd);
  $("qSearch").addEventListener("input", () => { page = 1; render(); });
  ["qProgram","qLevel","qSem","qSession","qStatus","pageSize"].forEach(id => $(id).addEventListener("change", () => { page = 1; render(); }));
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