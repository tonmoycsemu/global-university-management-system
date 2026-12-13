<?php

include("config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ================= constants ================= */
const CL_LANGS = ['en' => 'English', 'bn' => 'বাংলা', 'es' => 'Español', 'fr' => 'Français', 'ru' => 'Русский'];

const CL_PROGRAMS = [
    'bsc' => ['label' => 'B.Sc.',  'level' => 'UG'],
    'bba' => ['label' => 'BBA',    'level' => 'UG'],
    'bss' => ['label' => 'BSS',    'level' => 'UG'],
    'ba'  => ['label' => 'B.A.',   'level' => 'UG'],
    'llb' => ['label' => 'LL.B.',  'level' => 'UG'],
    'msc' => ['label' => 'M.Sc.',  'level' => 'PG'],
    'mba' => ['label' => 'MBA',    'level' => 'PG'],
    'mss' => ['label' => 'MSS',    'level' => 'PG'],
    'ma'  => ['label' => 'M.A.',   'level' => 'PG'],
    'llm' => ['label' => 'LL.M.',  'level' => 'PG'],
];

$clIsAjax = isset($_GET['ajax']) || $_SERVER['REQUEST_METHOD'] === 'POST';

/* ================= admin session check ================= */
if (!isset($_SESSION['admin_id'])) {
    if ($clIsAjax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please login again.']);
        exit();
    }

    header("Location: login.php");
    exit();
}

/* ---- find the mysqli connection created by config.php ---- */
$clDb = null;
foreach (['conn', 'con', 'db', 'mysqli', 'link', 'connection', 'dbh', 'mysql'] as $__v) {
    if (isset($$__v) && $$__v instanceof mysqli) {
        $clDb = $$__v;
        break;
    }
}

if (!$clDb) {
    die('courses-list.php: no mysqli connection variable found in config.php (expected $conn / $con / $db / $mysqli).');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$clDb->set_charset('utf8mb4');

if (empty($_SESSION['cl_csrf'])) {
    $_SESSION['cl_csrf'] = bin2hex(random_bytes(16));
}
$CL_CSRF = $_SESSION['cl_csrf'];

/* ================= helpers ================= */
function cl_json(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

function cl_q(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $st = $db->prepare($sql);

    if ($types !== '') {
        $st->bind_param($types, ...$params);
    }

    $st->execute();
    $res  = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $out  = ['rows' => $rows, 'id' => $st->insert_id, 'affected' => $st->affected_rows];
    $st->close();

    return $out;
}

function cl_next_order(mysqli $db, string $dept, string $semKey): int {
    $r = cl_q(
        $db,
        "SELECT COALESCE(MAX(sort_order),0)+1 AS n
           FROM department_semester_courses
          WHERE department_id=? AND semester_key=?",
        'ss',
        [$dept, $semKey]
    );

    return (int) ($r['rows'][0]['n'] ?? 1);
}

function cl_load(mysqli $db): array {
    $labels = [];
    foreach (cl_q($db, "SELECT department_id, crumb_label_en FROM department_breadcrumbs ORDER BY id")['rows'] as $r) {
        if (!isset($labels[$r['department_id']])) {
            $labels[$r['department_id']] = $r['crumb_label_en'];
        }
    }

    $semesters = cl_q(
        $db,
        "SELECT department_id, program, year_key, semester_key, name_en, sort_order
           FROM department_curriculum_semesters
          ORDER BY department_id, sort_order, id"
    )['rows'];

    $years = cl_q(
        $db,
        "SELECT department_id, program, year_key, title_en, sort_order
           FROM department_curriculum_years
          ORDER BY department_id, program, sort_order, id"
    )['rows'];

    $courses = cl_q(
        $db,
        "SELECT c.id, c.department_id, c.course_code,
                c.name_en, c.name_bn, c.name_es, c.name_fr, c.name_ru,
                m.id AS map_id, m.semester_key, m.credits, m.sort_order
           FROM department_courses c
           LEFT JOIN department_semester_courses m
                  ON m.id = (SELECT MIN(m2.id)
                               FROM department_semester_courses m2
                              WHERE m2.course_id = c.id
                                AND m2.department_id = c.department_id)
          ORDER BY c.department_id, m.sort_order, c.id"
    )['rows'];

    $deptIds = array_keys($labels);
    foreach (array_merge($semesters, $courses) as $r) {
        if (!in_array($r['department_id'], $deptIds, true)) {
            $deptIds[] = $r['department_id'];
        }
    }

    $departments = [];
    foreach ($deptIds as $d) {
        $departments[] = ['id' => $d, 'label' => $labels[$d] ?? strtoupper($d)];
    }

    foreach ($semesters as &$s) {
        $s['sort_order'] = (int) $s['sort_order'];
    }
    unset($s);

    foreach ($years as &$y) {
        $y['sort_order'] = (int) $y['sort_order'];
    }
    unset($y);

    foreach ($courses as &$c) {
        $c['id']         = (int) $c['id'];
        $c['map_id']     = $c['map_id'] === null ? null : (int) $c['map_id'];
        $c['credits']    = $c['credits'] === null ? 0 : (float) $c['credits'];
        $c['sort_order'] = $c['sort_order'] === null ? 0 : (int) $c['sort_order'];
    }
    unset($c);

    return ['departments' => $departments, 'semesters' => $semesters, 'years' => $years, 'courses' => $courses];
}

/* ================= AJAX request handler ================= */
function cl_handle(mysqli $db): void {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        cl_json(['ok' => true] + cl_load($db));
    }

    if (!hash_equals($_SESSION['cl_csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        throw new Exception('Security token expired. Please reload the page.');
    }

    switch ($_POST['action'] ?? '') {

        case 'save_course':
            $id      = (int) ($_POST['id'] ?? 0);
            $dept    = trim((string) ($_POST['department_id'] ?? ''));
            $semKey  = trim((string) ($_POST['semester_key'] ?? ''));
            $code    = trim((string) ($_POST['course_code'] ?? ''));
            $credits = round((float) str_replace(',', '.', (string) ($_POST['credits'] ?? '0')), 1);
            $names   = [];
            foreach (array_keys(CL_LANGS) as $l) {
                $names[$l] = trim((string) ($_POST['name_' . $l] ?? ''));
            }

            if ($code === '' || mb_strlen($code) > 100) {
                throw new Exception('Course code is required (max 100 characters).');
            }
            if ($names['en'] === '') {
                throw new Exception('English course name is required.');
            }
            if ($credits < 0 || $credits > 30) {
                throw new Exception('Credits must be between 0 and 30.');
            }

            $ok = cl_q(
                $db,
                "SELECT 1 AS x FROM department_curriculum_semesters WHERE department_id=? AND semester_key=?",
                'ss',
                [$dept, $semKey]
            )['rows'];
            if (!$ok) {
                throw new Exception('Please choose a valid department and semester.');
            }

            $dup = cl_q(
                $db,
                "SELECT id FROM department_courses WHERE department_id=? AND course_code=? AND id<>?",
                'ssi',
                [$dept, $code, $id]
            )['rows'];
            if ($dup) {
                throw new Exception('This course code already exists in this department.');
            }

            $n = function (string $l) use ($names) {
                return $names[$l] === '' ? null : $names[$l];
            };

            $db->begin_transaction();
            try {
                if ($id === 0) {
                    $id = cl_q(
                        $db,
                        "INSERT INTO department_courses
                            (department_id, course_code, name_en, name_bn, name_es, name_fr, name_ru)
                         VALUES (?,?,?,?,?,?,?)",
                        'sssssss',
                        [$dept, $code, $names['en'], $n('bn'), $n('es'), $n('fr'), $n('ru')]
                    )['id'];

                    cl_q(
                        $db,
                        "INSERT INTO department_semester_courses
                            (department_id, semester_key, course_id, credits, sort_order)
                         VALUES (?,?,?,?,?)",
                        'ssidi',
                        [$dept, $semKey, $id, $credits, cl_next_order($db, $dept, $semKey)]
                    );
                } else {
                    $exists = cl_q(
                        $db,
                        "SELECT id FROM department_courses WHERE id=? AND department_id=?",
                        'is',
                        [$id, $dept]
                    )['rows'];
                    if (!$exists) {
                        throw new Exception('Course not found.');
                    }

                    cl_q(
                        $db,
                        "UPDATE department_courses
                            SET course_code=?, name_en=?, name_bn=?, name_es=?, name_fr=?, name_ru=?
                          WHERE id=?",
                        'ssssssi',
                        [$code, $names['en'], $n('bn'), $n('es'), $n('fr'), $n('ru'), $id]
                    );

                    $map = cl_q(
                        $db,
                        "SELECT id, semester_key
                           FROM department_semester_courses
                          WHERE course_id=? AND department_id=?
                          ORDER BY id
                          LIMIT 1",
                        'is',
                        [$id, $dept]
                    )['rows'][0] ?? null;

                    if ($map) {
                        if ($map['semester_key'] !== $semKey) {
                            cl_q(
                                $db,
                                "UPDATE department_semester_courses
                                    SET semester_key=?, credits=?, sort_order=?
                                  WHERE id=?",
                                'sdii',
                                [$semKey, $credits, cl_next_order($db, $dept, $semKey), (int) $map['id']]
                            );
                        } else {
                            cl_q(
                                $db,
                                "UPDATE department_semester_courses SET credits=? WHERE id=?",
                                'di',
                                [$credits, (int) $map['id']]
                            );
                        }
                    } else {
                        cl_q(
                            $db,
                            "INSERT INTO department_semester_courses
                                (department_id, semester_key, course_id, credits, sort_order)
                             VALUES (?,?,?,?,?)",
                            'ssidi',
                            [$dept, $semKey, $id, $credits, cl_next_order($db, $dept, $semKey)]
                        );
                    }
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
            cl_json(['ok' => true, 'id' => $id]);

        case 'delete_course':
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Invalid course.');
            }

            $db->begin_transaction();
            try {
                cl_q($db, "DELETE FROM department_semester_courses WHERE course_id=?", 'i', [$id]);
                cl_q($db, "DELETE FROM department_courses WHERE id=?", 'i', [$id]);
                $db->commit();
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
            cl_json(['ok' => true]);

        case 'move_course':
            $id  = (int) ($_POST['id'] ?? 0);
            $dir = (($_POST['dir'] ?? '') === 'up') ? -1 : 1;

            $m = cl_q(
                $db,
                "SELECT id, department_id, semester_key
                   FROM department_semester_courses
                  WHERE course_id=?
                  ORDER BY id
                  LIMIT 1",
                'i',
                [$id]
            )['rows'][0] ?? null;
            if (!$m) {
                throw new Exception('This course is not assigned to a semester.');
            }

            $rows = cl_q(
                $db,
                "SELECT id
                   FROM department_semester_courses
                  WHERE department_id=? AND semester_key=?
                  ORDER BY sort_order, id",
                'ss',
                [$m['department_id'], $m['semester_key']]
            )['rows'];

            $ids = array_map(fn($r) => (int) $r['id'], $rows);
            $pos = array_search((int) $m['id'], $ids, true);
            $to  = $pos + $dir;

            if ($pos === false || $to < 0 || $to >= count($ids)) {
                cl_json(['ok' => true]);
            }

            $tmp       = $ids[$pos];
            $ids[$pos] = $ids[$to];
            $ids[$to]  = $tmp;

            foreach ($ids as $i => $mid) {
                cl_q($db, "UPDATE department_semester_courses SET sort_order=? WHERE id=?", 'ii', [$i + 1, $mid]);
            }
            cl_json(['ok' => true]);
    }

    throw new Exception('Unknown action.');
}

/* ================= dispatch AJAX requests ================= */
if ($clIsAjax) {
    try {
        cl_handle($clDb);
    } catch (Throwable $e) {
        cl_json(['ok' => false, 'error' => $e->getMessage()], 400);
    }
}

/* ================= page cache headers ================= */
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Courses</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        html,
        body {
            background: #fff !important;
        }

        .content-wrapper,
        .main-panel,
        .page-body-wrapper {
            background: #fff !important;
        }

        .cl,
        .cl-modal,
        .cl-toasts {
            --ink: #0f172a;
            --mut: #64748b;
            --line: #e6eaf2;
            --bg: #f4f6fb;
            --acc: #4f46e5;
            --acc2: #7c3aed;
            --ok: #16a34a;
            --bad: #dc2626;
        }

        .cl-modal *,
        .cl-toasts * {
            box-sizing: border-box;
        }

        .cl-modal h3,
        .cl-modal p {
            margin: 0;
        }

        .cl-modal button {
            font-family: inherit;
            cursor: pointer;
        }

        .cl {
            --ink: #0f172a;
            --mut: #64748b;
            --line: #e6eaf2;
            --bg: #f4f6fb;
            --acc: #4f46e5;
            --acc2: #7c3aed;
            --ok: #16a34a;
            --bad: #dc2626;
            font-family: Inter, "Segoe UI", system-ui, -apple-system, sans-serif;
            color: var(--ink);
            max-width: 1200px;
            margin: 0 auto;
        }

        .cl * {
            box-sizing: border-box;
        }

        .cl h1,
        .cl h2,
        .cl h3,
        .cl p {
            margin: 0;
        }

        .cl button {
            font-family: inherit;
            cursor: pointer;
        }

        /* hero */
        .cl-hero {
            background: linear-gradient(120deg, var(--acc) 0%, var(--acc2) 100%);
            color: #fff;
            border-radius: 20px;
            padding: 26px 28px;
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 14px 34px rgba(79, 70, 229, .28);
            position: relative;
            overflow: hidden;
        }

        .cl-hero::after {
            content: "";
            position: absolute;
            right: -60px;
            top: -80px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .1);
        }

        .cl-hero h1 {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.3px;
        }

        .cl-hero p {
            opacity: .88;
            font-size: 14px;
            margin-top: 6px;
            max-width: 520px;
            line-height: 1.5;
        }

        .cl-hero-actions {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            position: relative;
            z-index: 1;
        }

        .cl-seg {
            display: inline-flex;
            background: rgba(255, 255, 255, .18);
            padding: 4px;
            border-radius: 14px;
            backdrop-filter: blur(6px);
        }

        .cl-seg button {
            border: 0;
            background: transparent;
            color: #fff;
            font-weight: 700;
            font-size: 13.5px;
            padding: 10px 16px;
            border-radius: 11px;
            transition: .2s;
        }

        .cl-seg button i {
            margin-right: 6px;
        }

        .cl-seg button.active {
            background: #fff;
            color: var(--acc);
            box-shadow: 0 4px 12px rgba(0, 0, 0, .15);
        }

        /* stats */
        .cl-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin: 18px 0;
        }

        .cl-stat {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
        }

        .cl-stat .ic {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: grid;
            place-items: center;
            font-size: 18px;
            color: #fff;
            flex: none;
        }

        .cl-stat .ic.a {
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
        }

        .cl-stat .ic.b {
            background: linear-gradient(135deg, #0ea5e9, #06b6d4);
        }

        .cl-stat .ic.c {
            background: linear-gradient(135deg, #10b981, #22c55e);
        }

        .cl-stat b {
            display: block;
            font-size: 22px;
            font-weight: 800;
            line-height: 1.1;
        }

        .cl-stat span {
            font-size: 12.5px;
            color: var(--mut);
            font-weight: 600;
        }

        /* tabs */
        .cl-tabs {
            display: flex;
            gap: 6px;
            background: #fff;
            border: 1px solid var(--line);
            padding: 6px;
            border-radius: 16px;
            width: max-content;
            max-width: 100%;
            overflow-x: auto;
            margin-bottom: 18px;
        }

        .cl-tabs button {
            border: 0;
            background: transparent;
            color: var(--mut);
            font-weight: 700;
            font-size: 14px;
            padding: 10px 18px;
            border-radius: 11px;
            white-space: nowrap;
            transition: .2s;
        }

        .cl-tabs button i {
            margin-right: 7px;
        }

        .cl-tabs button:hover {
            color: var(--ink);
        }

        .cl-tabs button.active {
            background: #eef0ff;
            color: var(--acc);
        }

        /* cards */
        .cl-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, .05);
            overflow: hidden;
        }

        .cl-card-h {
            padding: 20px 24px 4px;
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: flex-start;
            flex-wrap: wrap;
        }

        .cl-card-h h3 {
            font-size: 18px;
            font-weight: 800;
        }

        .cl-card-h p {
            color: var(--mut);
            font-size: 13.5px;
            margin-top: 4px;
        }

        .cl-card-b {
            padding: 18px 24px 24px;
        }

        .cl-card-f {
            padding: 16px 24px;
            border-top: 1px solid var(--line);
            background: #fafbff;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .cl-grid2 {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 28px;
            padding: 18px 24px 24px;
        }

        /* buttons */
        .cl-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1px solid transparent;
            border-radius: 12px;
            padding: 10px 18px;
            font-weight: 700;
            font-size: 13.5px;
            transition: .2s;
            text-decoration: none !important;
        }

        .cl-btn-primary {
            background: linear-gradient(120deg, var(--acc), var(--acc2));
            color: #fff !important;
            box-shadow: 0 8px 18px rgba(79, 70, 229, .28);
        }

        .cl-btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 22px rgba(79, 70, 229, .34);
        }

        .cl-btn-primary[disabled] {
            opacity: .6;
            pointer-events: none;
        }

        .cl-btn-ghost {
            background: #fff;
            border-color: var(--line);
            color: var(--ink) !important;
        }

        .cl-btn-ghost:hover {
            background: #f4f6fb;
        }

        .cl-btn-light {
            background: rgba(255, 255, 255, .95);
            color: var(--acc) !important;
        }

        .cl-btn-light:hover {
            background: #fff;
            transform: translateY(-1px);
        }

        .cl-btn-danger {
            background: var(--bad);
            color: #fff !important;
        }

        .cl-ib {
            width: 36px;
            height: 36px;
            display: inline-grid;
            place-items: center;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--mut);
            transition: .2s;
        }

        .cl-ib:hover {
            color: var(--acc);
            border-color: #c7cbff;
            background: #f5f6ff;
        }

        .cl-ib.del:hover {
            color: var(--bad);
            border-color: #fecaca;
            background: #fff5f5;
        }

        /* forms */
        .cl-f {
            display: block;
            margin-bottom: 16px;
        }

        .cl-f > span {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 7px;
        }

        .cl-f b {
            color: var(--bad);
        }

        .cl-in {
            width: 100%;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            padding: 11px 14px;
            font-size: 14px;
            color: var(--ink);
            background: #fff;
            transition: .15s;
            font-family: inherit;
            line-height: 1.55;
        }

        .cl-in:focus {
            outline: none;
            border-color: var(--acc);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, .12);
        }

        textarea.cl-in {
            resize: vertical;
        }

        .cl-hint {
            display: block;
            font-size: 12px;
            color: var(--mut);
            margin-top: 6px;
        }

        .cl-lbl {
            font-size: 12.5px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 8px;
        }

        /* language tabs */
        .cl-lt {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 16px;
            padding-bottom: 14px;
            border-bottom: 1px dashed var(--line);
        }

        .cl-lt button {
            border: 1.5px solid var(--line);
            background: #fff;
            border-radius: 999px;
            padding: 7px 14px;
            font-size: 13px;
            font-weight: 700;
            color: var(--mut);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: .15s;
        }

        .cl-lt button:hover {
            border-color: #c7cbff;
            color: var(--acc);
        }

        .cl-lt button.active {
            background: var(--acc);
            border-color: var(--acc);
            color: #fff;
        }

        .cl-lt .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #cbd5e1;
        }

        .cl-lt button.filled .dot {
            background: var(--ok);
        }

        .cl-lt button.active .dot {
            box-shadow: 0 0 0 2px rgba(255, 255, 255, .5);
        }

        .cl-lp {
            display: none;
        }

        .cl-lp.active {
            display: block;
            animation: clFade .2s ease;
        }

        @keyframes clFade {
            from {
                opacity: 0;
                transform: translateY(4px);
            }

            to {
                opacity: 1;
                transform: none;
            }
        }

        /* image box */
        .cl-img {
            border: 2px dashed #d5d9ea;
            border-radius: 16px;
            padding: 12px;
            background: #fafbff;
            text-align: center;
        }

        .cl-img img,
        .cl-ph {
            width: 100%;
            height: 170px;
            object-fit: cover;
            border-radius: 11px;
            display: block;
            background: #eef0f7;
            margin-bottom: 12px;
        }

        .cl-ph {
            display: grid;
            place-items: center;
            color: #a3a9c2;
            font-size: 34px;
        }

        /* sections list */
        .cl-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 18px 24px 24px;
        }

        .cl-row {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 12px 14px;
            transition: .15s;
        }

        .cl-row:hover {
            border-color: #c7cbff;
            box-shadow: 0 6px 16px rgba(79, 70, 229, .08);
        }

        .cl-row.dragging,
        .cl-dc.dragging {
            opacity: .45;
        }

        .cl-grip {
            color: #b4bacf;
            cursor: grab;
            padding: 0 4px;
        }

        .cl-num {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: #eef0ff;
            color: var(--acc);
            font-weight: 800;
            font-size: 13px;
            display: grid;
            place-items: center;
            flex: none;
        }

        .cl-row-main {
            flex: 1;
            min-width: 0;
        }

        .cl-row-main strong {
            display: block;
            font-size: 14.5px;
        }

        .cl-row-main small {
            display: block;
            color: var(--mut);
            font-size: 12.5px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }

        .cl-chip {
            font-size: 11.5px;
            font-weight: 800;
            padding: 5px 10px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #047857;
            white-space: nowrap;
        }

        .cl-chip.warn {
            background: #fff7ed;
            color: #c2410c;
        }

        .cl-act {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        /* switch */
        .cl-sw {
            position: relative;
            width: 46px;
            height: 26px;
            flex: none;
            display: inline-block;
            margin: 0;
            vertical-align: middle;
        }

        .cl-sw input {
            opacity: 0;
            width: 0;
            height: 0;
            position: absolute;
        }

        .cl-sw i {
            position: absolute;
            inset: 0;
            background: #cbd5e1;
            border-radius: 999px;
            transition: .2s;
            cursor: pointer;
        }

        .cl-sw i::before {
            content: "";
            position: absolute;
            left: 3px;
            top: 3px;
            width: 20px;
            height: 20px;
            background: #fff;
            border-radius: 50%;
            transition: .2s;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
        }

        .cl-sw input:checked + i {
            background: var(--ok);
        }

        .cl-sw input:checked + i::before {
            transform: translateX(20px);
        }

        /* degree grid */
        .cl-dgrid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 18px;
            padding: 18px 24px 24px;
        }

        .cl-dc {
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: hidden;
            background: #fff;
            transition: .2s;
        }

        .cl-dc:hover {
            box-shadow: 0 12px 26px rgba(15, 23, 42, .1);
            transform: translateY(-2px);
        }

        .cl-dc .th {
            position: relative;
        }

        .cl-dc .th img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            display: block;
            background: #eef0f7;
        }

        .cl-dc .th .cl-chip {
            position: absolute;
            top: 10px;
            left: 10px;
            background: rgba(255, 255, 255, .95);
        }

        .cl-dc .th .cl-chip.off {
            background: #fee2e2;
            color: #b91c1c;
        }

        .cl-dc .bd {
            padding: 14px 16px;
        }

        .cl-dc .bd strong {
            display: block;
            font-size: 14.5px;
            min-height: 40px;
            line-height: 1.4;
        }

        .cl-dc .bd small {
            display: block;
            color: var(--mut);
            margin: 6px 0 12px;
            font-size: 12px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .cl-dc .ft {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .cl-empty {
            text-align: center;
            padding: 50px 20px;
            color: var(--mut);
        }

        .cl-empty i {
            font-size: 34px;
            color: #c7cbe0;
            display: block;
            margin-bottom: 12px;
        }

        /* modal */
        .cl-modal {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .55);
            backdrop-filter: blur(3px);
            z-index: 2000;
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 5vh 16px;
            overflow-y: auto;
        }

        .cl-modal.open {
            display: flex;
        }

        .cl-mbox {
            background: #fff;
            width: 100%;
            max-width: 760px;
            border-radius: 20px;
            box-shadow: 0 30px 70px rgba(0, 0, 0, .3);
            animation: clPop .22s ease;
            font-family: Inter, "Segoe UI", system-ui, sans-serif;
            color: #0f172a;
        }

        .cl-mbox.sm {
            max-width: 430px;
        }

        @keyframes clPop {
            from {
                opacity: 0;
                transform: translateY(14px) scale(.98);
            }

            to {
                opacity: 1;
                transform: none;
            }
        }

        .cl-mh {
            padding: 20px 24px;
            border-bottom: 1px solid #e6eaf2;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cl-mh h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
        }

        .cl-mb {
            padding: 22px 24px;
        }

        .cl-mf {
            padding: 16px 24px;
            border-top: 1px solid #e6eaf2;
            background: #fafbff;
            border-radius: 0 0 20px 20px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .cl-check {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
            font-size: 14px;
            line-height: 26px;
            height: 26px;
            margin-top: 8px;
        }

        /* toast */
        .cl-toasts {
            position: fixed;
            right: 20px;
            bottom: 20px;
            z-index: 3000;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .cl-toast {
            background: #0f172a;
            color: #fff;
            padding: 13px 18px;
            border-radius: 13px;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            gap: 10px;
            align-items: center;
            box-shadow: 0 14px 30px rgba(0, 0, 0, .25);
            opacity: 0;
            transform: translateY(10px);
            transition: .28s;
            max-width: 360px;
        }

        .cl-toast.show {
            opacity: 1;
            transform: none;
        }

        .cl-toast.ok i {
            color: #4ade80;
        }

        .cl-toast.err i {
            color: #f87171;
        }

        .cl-loading {
            text-align: center;
            padding: 60px;
            color: var(--mut);
            font-weight: 600;
        }

        @media (max-width: 860px) {
            .cl-stats {
                grid-template-columns: 1fr;
            }

            .cl-grid2 {
                grid-template-columns: 1fr;
            }

            .cl-row {
                flex-wrap: wrap;
            }

            .cl-row-main {
                flex-basis: 60%;
            }
        }

        /* ===== courses page additions ===== */
        .cl-stats {
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)) !important;
        }

        .cl-stat .ic.d {
            background: linear-gradient(135deg, #f59e0b, #f97316);
        }

        .cl-stat .ic.e {
            background: linear-gradient(135deg, #ec4899, #f43f5e);
        }

        .cl-stat b small {
            font-size: 13px;
            color: #94a3b8;
            font-weight: 700;
        }

        .cl-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            margin-bottom: 16px;
        }

        .cl-bar .cl-in {
            width: auto;
            min-width: 190px;
            padding-right: 34px;
        }

        .cl-bar select.cl-in {
            appearance: none;
            -webkit-appearance: none;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2364748b' stroke-width='2' fill='none' stroke-linecap='round'/%3E%3C/svg%3E") no-repeat right 14px center;
        }

        .cl select.cl-in:disabled {
            background-color: #f4f6fb;
            color: #94a3b8;
        }

        .cl-seg2 {
            display: inline-flex;
            background: #f1f3fb;
            padding: 4px;
            border-radius: 12px;
            gap: 2px;
            flex-wrap: wrap;
        }

        .cl-seg2 button {
            border: 0;
            background: transparent;
            padding: 8px 14px;
            border-radius: 9px;
            font-weight: 700;
            font-size: 13px;
            color: var(--mut);
        }

        .cl-seg2 button.active {
            background: #fff;
            color: var(--acc);
            box-shadow: 0 2px 8px rgba(15, 23, 42, .1);
        }

        .cl-search {
            position: relative;
            flex: 1;
            min-width: 230px;
        }

        .cl-search i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
        }

        .cl-bar .cl-search .cl-in {
            width: 100%;
            padding-left: 40px;
        }

        .cl-btn.sm {
            padding: 7px 13px;
            font-size: 12.5px;
            border-radius: 10px;
        }

        .cl-grow {
            flex: 1;
        }

        /* overview */
        .cl-dgrid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 18px;
        }

        .cl-dept {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 18px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, .05);
            overflow: hidden;
        }

        .cl-dept-h {
            padding: 16px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid var(--line);
            background: linear-gradient(120deg, #f5f6ff, #faf5ff);
        }

        .cl-dept-h .code {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--acc), var(--acc2));
            color: #fff;
            font-weight: 800;
            font-size: 12px;
            display: grid;
            place-items: center;
            text-transform: uppercase;
            flex: none;
        }

        .cl-dept-h strong {
            font-size: 15px;
            line-height: 1.3;
        }

        .cl-dept-h small {
            display: block;
            color: var(--mut);
            font-size: 12.5px;
            margin-top: 2px;
        }

        .cl-prow {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 20px;
            border-bottom: 1px solid var(--line);
        }

        .cl-prow:last-of-type {
            border-bottom: 0;
        }

        .cl-prow-main {
            flex: 1;
            min-width: 0;
        }

        .cl-prow-main strong {
            font-size: 14.5px;
        }

        .cl-prow-main small {
            display: block;
            color: var(--mut);
            font-size: 12.5px;
            margin-top: 2px;
        }

        .cl-lv {
            font-size: 11px;
            font-weight: 800;
            padding: 5px 9px;
            border-radius: 8px;
            letter-spacing: .4px;
        }

        .cl-lv.UG {
            background: #e0f2fe;
            color: #0369a1;
        }

        .cl-lv.PG {
            background: #fae8ff;
            color: #a21caf;
        }

        .cl-chip.alt {
            background: #eef0ff;
            color: #4338ca;
        }

        .cl-chip.warn {
            background: #fff7ed;
            color: #c2410c;
        }

        .cl-dept-f {
            padding: 12px 20px;
            background: #fafbff;
            border-top: 1px solid var(--line);
            text-align: right;
        }

        /* semester accordion */
        .cl-year {
            margin-top: 22px;
        }

        .cl-year-t {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 15px;
            margin-bottom: 10px;
        }

        .cl-year-t i {
            color: var(--acc);
        }

        .cl-year-t span {
            font-size: 12px;
            font-weight: 700;
            color: var(--mut);
        }

        .cl-sem {
            border: 1px solid var(--line);
            border-radius: 14px;
            background: #fff;
            margin-bottom: 12px;
            overflow: hidden;
        }

        .cl-sem-h {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            cursor: pointer;
            background: #fafbff;
            flex-wrap: wrap;
        }

        .cl-sem-h strong {
            font-size: 14.5px;
        }

        .cl-chev {
            color: var(--mut);
            transition: .2s;
            width: 14px;
        }

        .cl-chev.rot {
            transform: rotate(-90deg);
        }

        .cl-empty-sem {
            padding: 22px;
            text-align: center;
            color: var(--mut);
            font-size: 13.5px;
            border-top: 1px dashed var(--line);
        }

        /* tables */
        .cl-tw {
            overflow-x: auto;
        }

        .cl-t {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 640px;
        }

        .cl-t th {
            text-align: left;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: .5px;
            color: var(--mut);
            padding: 11px 14px;
            background: #fafbff;
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
            white-space: nowrap;
        }

        .cl-t td {
            padding: 11px 14px;
            border-bottom: 1px solid #eef1f7;
            font-size: 14px;
            vertical-align: middle;
        }

        .cl-t tr:last-child td {
            border-bottom: 0;
        }

        .cl-t tbody tr:hover td {
            background: #fafbff;
        }

        .cl-t .r {
            text-align: right;
            white-space: nowrap;
        }

        .cl-t .code {
            font-weight: 800;
            color: var(--acc);
            white-space: nowrap;
            font-size: 13px;
        }

        .cl-t .nm strong {
            display: block;
            font-weight: 700;
        }

        .cl-t .nm small {
            display: block;
            color: var(--mut);
            font-size: 12px;
            margin-top: 1px;
        }

        .cl-t .idx {
            color: #94a3b8;
            font-weight: 700;
            width: 36px;
        }

        .cl-ib:disabled {
            opacity: .35;
            pointer-events: none;
        }

        .cl-pager {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 20px;
            border-top: 1px solid var(--line);
            flex-wrap: wrap;
            font-size: 13px;
            color: var(--mut);
            font-weight: 600;
        }

        .cl-pager .cl-act button {
            min-width: 36px;
            height: 36px;
            padding: 0 10px;
            border: 1px solid var(--line);
            background: #fff;
            border-radius: 10px;
            font-weight: 700;
            color: var(--ink);
        }

        .cl-pager .cl-act button.active {
            background: var(--acc);
            color: #fff;
            border-color: var(--acc);
        }

        .cl-pager .cl-act button:disabled {
            opacity: .4;
        }

        /* modal form */
        .cl-g2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 16px;
        }

        .cl-g3 {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 0 16px;
        }

        .cl-mbox.wide {
            max-width: 820px;
        }

        .cl-sub {
            font-size: 12.5px;
            font-weight: 800;
            color: var(--acc);
            text-transform: uppercase;
            letter-spacing: .5px;
            margin: 6px 0 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .cl-sub::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--line);
        }

        @media (max-width: 860px) {
            .cl-g2,
            .cl-g3 {
                grid-template-columns: 1fr;
            }
        }

        .cl-mbox select.cl-in {
            appearance: none;
            -webkit-appearance: none;
            padding-right: 34px;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2364748b' stroke-width='2' fill='none' stroke-linecap='round'/%3E%3C/svg%3E") no-repeat right 14px center;
        }

        .cl-mbox select.cl-in:disabled {
            background-color: #f4f6fb;
            color: #94a3b8;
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
                    <div class="cl" id="clApp">

                        <div class="cl-hero">
                            <div>
                                <h1>Courses</h1>
                                <p>Manage every course by department, program and semester. Changes appear instantly on the department curriculum pages.</p>
                            </div>
                            <div class="cl-hero-actions">
                                <button type="button" class="cl-btn cl-btn-light" data-act="add"><i class="fa-solid fa-plus"></i>Add course</button>
                            </div>
                        </div>

                        <div class="cl-stats" id="clStats"></div>

                        <div class="cl-tabs" id="clTabs">
                            <button type="button" data-tab="overview" class="active"><i class="fa-solid fa-table-cells-large"></i>Overview</button>
                            <button type="button" data-tab="semester"><i class="fa-solid fa-calendar-days"></i>Semester-wise</button>
                            <button type="button" data-tab="courses"><i class="fa-solid fa-list-check"></i>All Courses</button>
                        </div>

                        <div id="clView">
                            <div class="cl-loading"><i class="fa-solid fa-circle-notch fa-spin"></i> Loading courses...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal -->
    <div class="cl-modal" id="clModal">
        <form class="cl-mbox" id="clModalBox" autocomplete="off">
            <div class="cl-mh">
                <h3 id="clMTitle"></h3>
                <button type="button" class="cl-ib" data-close="1"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="cl-mb" id="clMBody"></div>
            <div class="cl-mf">
                <button type="button" class="cl-btn cl-btn-ghost" data-close="1">Cancel</button>
                <button type="submit" class="cl-btn cl-btn-primary" id="clMSave">Save</button>
            </div>
        </form>
    </div>
    <div class="cl-toasts" id="clToasts"></div>

    <!-- Vendor scripts -->
    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="vendors/chart.js/Chart.min.js"></script>
    <script src="js/jquery.cookie.js" type="text/javascript"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/todolist.js"></script>
    <script src="js/dashboard.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>

    <!-- Sidebar submenu toggle -->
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

                    document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
                        if (menu !== targetMenu) {
                            menu.classList.remove('show');
                        }
                    });

                    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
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

    <!-- Courses page logic -->
    <script>
        (function () {
            const CSRF = <?= json_encode($CL_CSRF) ?>;
            const LANGS = <?= json_encode(CL_LANGS, JSON_UNESCAPED_UNICODE) ?>;
            const PROG = <?= json_encode(CL_PROGRAMS, JSON_UNESCAPED_UNICODE) ?>;
            const LK = Object.keys(LANGS);

            const $ = (s, r) => (r || document).querySelector(s);
            const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
            const esc = s =>
                String(s == null ? '' : s).replace(
                    /[&<>"']/g,
                    c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]
                );
            const fmt = n => String(Math.round((+n || 0) * 10) / 10);
            const pl = p => PROG[p] || { label: String(p || '').toUpperCase(), level: '' };

            let data = null,
                ix = null,
                tab = 'overview',
                page = 1,
                modalSave = null;
            const PER = 25;
            const F = { dept: '', program: '', level: '', sem: '', q: '' };
            const collapsed = {};

            /* ---------- api / toast / modal ---------- */
            async function api(action, fd) {
                fd.append('action', action);
                fd.append('csrf', CSRF);
                const r = await fetch('courses-list.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                let j;
                try {
                    j = await r.json();
                } catch (e) {
                    throw new Error('Server returned an invalid response.');
                }
                if (!j.ok) throw new Error(j.error || 'Request failed');
                return j;
            }
            async function load() {
                const r = await fetch('courses-list.php?ajax=data', { credentials: 'same-origin' });
                let j;
                try {
                    j = await r.json();
                } catch (e) {
                    j = { ok: false, error: 'Server returned an invalid response.' };
                }
                if (!j.ok) {
                    $('#clView').innerHTML =
                        '<div class="cl-empty"><i class="fa-solid fa-triangle-exclamation"></i>' + esc(j.error) + '</div>';
                    return;
                }
                data = j;
                build();
                render();
            }
            function toast(msg, type) {
                type = type || 'ok';
                const t = document.createElement('div');
                t.className = 'cl-toast ' + type;
                t.innerHTML =
                    '<i class="fa-solid ' +
                    (type === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation') +
                    '"></i><span>' +
                    esc(msg) +
                    '</span>';
                $('#clToasts').appendChild(t);
                setTimeout(() => t.classList.add('show'), 10);
                setTimeout(() => {
                    t.classList.remove('show');
                    setTimeout(() => t.remove(), 300);
                }, 3400);
            }
            const modal = $('#clModal'),
                mform = $('#clModalBox');
            function openModal(title, body, onSave, o) {
                o = o || {};
                $('#clMTitle').textContent = title;
                $('#clMBody').innerHTML = body;
                mform.classList.toggle('sm', !!o.small);
                mform.classList.toggle('wide', !!o.wide);
                const sb = $('#clMSave');
                sb.textContent = o.label || 'Save';
                sb.className = 'cl-btn ' + (o.danger ? 'cl-btn-danger' : 'cl-btn-primary');
                modalSave = onSave;
                modal.classList.add('open');
            }
            function closeModal() {
                modal.classList.remove('open');
                modalSave = null;
            }
            modal.addEventListener('mousedown', e => {
                if (e.target === modal) closeModal();
            });
            modal.addEventListener('click', e => {
                if (e.target.closest('[data-close]')) closeModal();
            });
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') closeModal();
            });
            mform.addEventListener('submit', async e => {
                e.preventDefault();
                if (!modalSave) return;
                const btn = $('#clMSave');
                btn.setAttribute('disabled', 1);
                try {
                    await modalSave(new FormData(mform));
                } catch (err) {
                    toast(err.message, 'err');
                }
                btn.removeAttribute('disabled');
            });
            function confirmBox(msg, fn) {
                openModal(
                    'Please confirm',
                    '<p style="margin:0;color:#475569;line-height:1.6">' + msg + '</p>',
                    async () => {
                        await fn();
                        closeModal();
                    },
                    { small: true, label: 'Delete', danger: true }
                );
            }

            /* ---------- derived data ---------- */
            function build() {
                ix = { dept: {}, deptIdx: {}, sem: {}, years: {}, progs: {} };
                data.departments.forEach((d, i) => {
                    ix.dept[d.id] = d.label;
                    ix.deptIdx[d.id] = i;
                    ix.progs[d.id] = [];
                });
                data.semesters.forEach(s => {
                    ix.sem[s.department_id + '|' + s.semester_key] = s;
                    const l = (ix.progs[s.department_id] = ix.progs[s.department_id] || []);
                    if (!l.includes(s.program)) l.push(s.program);
                });
                Object.keys(ix.progs).forEach(d =>
                    ix.progs[d].sort((a, b) => (pl(a).level === pl(b).level ? 0 : pl(a).level === 'UG' ? -1 : 1))
                );
                data.years.forEach(y => {
                    ix.years[y.department_id + '|' + y.program + '|' + y.year_key] = y;
                });
                data.courses.forEach(c => {
                    const s = ix.sem[c.department_id + '|' + c.semester_key];
                    c.sem = s || null;
                    c.program = s ? s.program : '';
                    c.level = s ? pl(s.program).level : '';
                    c.tcount = LK.filter(l => String(c['name_' + l] || '').trim() !== '').length;
                });
            }
            const semList = (dept, prog) =>
                data.semesters
                    .filter(s => s.department_id === dept && s.program === prog)
                    .sort((a, b) => a.sort_order - b.sort_order);
            const yearTitle = s =>
                (ix.years[s.department_id + '|' + s.program + '|' + s.year_key] || {}).title_en || s.year_key;
            function cmp(a, b) {
                const pa = ix.progs[a.department_id] ? ix.progs[a.department_id].indexOf(a.program) : 0;
                const pb = ix.progs[b.department_id] ? ix.progs[b.department_id].indexOf(b.program) : 0;
                return (
                    ix.deptIdx[a.department_id] - ix.deptIdx[b.department_id] ||
                    pa - pb ||
                    (a.sem ? a.sem.sort_order : 9999) - (b.sem ? b.sem.sort_order : 9999) ||
                    (+a.sort_order || 0) - (+b.sort_order || 0) ||
                    a.id - b.id
                );
            }
            const coursesOf = (dept, key) =>
                data.courses.filter(c => c.department_id === dept && c.semester_key === key).sort(cmp);
            const sumCr = list => list.reduce((a, c) => a + (+c.credits || 0), 0);

            /* ---------- render ---------- */
            function render() {
                renderStats();
                $$('#clTabs button').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
                if (tab === 'overview') renderOverview();
                else if (tab === 'semester') renderSemester();
                else renderCourses();
            }
            function renderStats() {
                const un = data.courses.filter(c => !c.sem).length;
                const tracks = Object.values(ix.progs).reduce((a, l) => a + l.length, 0);
                const card = (cls, icon, val, label) =>
                    '<div class="cl-stat"><div class="ic ' +
                    cls +
                    '"><i class="fa-solid ' +
                    icon +
                    '"></i></div><div><b>' +
                    val +
                    '</b><span>' +
                    label +
                    '</span></div></div>';
                $('#clStats').innerHTML =
                    card(
                        'a',
                        'fa-book',
                        data.courses.length + (un ? ' <small>(' + un + ' unassigned)</small>' : ''),
                        'Total courses'
                    ) +
                    card('b', 'fa-building-columns', data.departments.length, 'Departments') +
                    card('c', 'fa-graduation-cap', tracks, 'Programs (UG + PG)') +
                    card('d', 'fa-calendar-days', data.semesters.length, 'Semesters') +
                    card('e', 'fa-star', fmt(sumCr(data.courses)), 'Total credits');
            }

            function renderOverview() {
                const cards = data.departments
                    .map(d => {
                        const rows = (ix.progs[d.id] || [])
                            .map(p => {
                                const sems = semList(d.id, p),
                                    keys = new Set(sems.map(s => s.semester_key));
                                const cs = data.courses.filter(c => c.department_id === d.id && keys.has(c.semester_key));
                                const empty = sems.filter(s => !cs.some(c => c.semester_key === s.semester_key)).length;
                                return (
                                    '<div class="cl-prow"><span class="cl-lv ' +
                                    pl(p).level +
                                    '">' +
                                    pl(p).level +
                                    '</span>' +
                                    '<div class="cl-prow-main"><strong>' +
                                    esc(pl(p).label) +
                                    '</strong><small>' +
                                    sems.length +
                                    ' semesters &middot; ' +
                                    cs.length +
                                    ' courses &middot; ' +
                                    fmt(sumCr(cs)) +
                                    ' credits</small></div>' +
                                    (empty
                                        ? '<span class="cl-chip warn">' + empty + ' empty</span>'
                                        : '<span class="cl-chip">All filled</span>') +
                                    '<button type="button" class="cl-ib" data-act="open-sem" data-dept="' +
                                    esc(d.id) +
                                    '" data-program="' +
                                    esc(p) +
                                    '" title="View semesters"><i class="fa-solid fa-arrow-right"></i></button></div>'
                                );
                            })
                            .join('');
                        const total = data.courses.filter(c => c.department_id === d.id).length;
                        return (
                            '<div class="cl-dept"><div class="cl-dept-h"><div class="code">' +
                            esc(d.id.slice(0, 4)) +
                            '</div><div><strong>' +
                            esc(d.label) +
                            '</strong><small>' +
                            total +
                            ' courses in total</small></div></div>' +
                            (rows || '<div class="cl-empty-sem">No program structure found for this department.</div>') +
                            '<div class="cl-dept-f"><button type="button" class="cl-btn cl-btn-ghost sm" data-act="open-courses" data-dept="' +
                            esc(d.id) +
                            '"><i class="fa-solid fa-list"></i>All courses</button></div></div>'
                        );
                    })
                    .join('');
                $('#clView').innerHTML = '<div class="cl-dgrid">' + cards + '</div>';
            }

            function deptSelect(all) {
                return (
                    '<select class="cl-in" id="fDept">' +
                    (all ? '<option value="">All departments</option>' : '') +
                    data.departments
                        .map(
                            d =>
                                '<option value="' +
                                esc(d.id) +
                                '"' +
                                (F.dept === d.id ? ' selected' : '') +
                                '>' +
                                esc(d.label) +
                                '</option>'
                        )
                        .join('') +
                    '</select>'
                );
            }

            function renderSemester() {
                if (!F.dept) F.dept = data.departments[0].id;
                const pr = ix.progs[F.dept] || [];
                if (!pr.includes(F.program)) F.program = pr[0] || '';
                const sems = semList(F.dept, F.program);
                const cs = data.courses.filter(c => c.department_id === F.dept && c.program === F.program);
                const groups = [];
                sems.forEach(s => {
                    let g = groups.find(x => x.key === s.year_key);
                    if (!g) {
                        g = { key: s.year_key, title: yearTitle(s), items: [] };
                        groups.push(g);
                    }
                    g.items.push(s);
                });
                const bar =
                    '<div class="cl-bar">' +
                    deptSelect(false) +
                    '<div class="cl-seg2" id="progSeg">' +
                    pr
                        .map(
                            p =>
                                '<button type="button" data-act="prog" data-p="' +
                                esc(p) +
                                '" class="' +
                                (p === F.program ? 'active' : '') +
                                '">' +
                                esc(pl(p).label) +
                                ' <small>(' +
                                pl(p).level +
                                ')</small></button>'
                        )
                        .join('') +
                    '</div>' +
                    '<span class="cl-grow"></span>' +
                    '<button type="button" class="cl-btn cl-btn-ghost sm" data-act="expand"><i class="fa-solid fa-angles-down"></i>Expand all</button>' +
                    '<button type="button" class="cl-btn cl-btn-ghost sm" data-act="collapse"><i class="fa-solid fa-angles-up"></i>Collapse all</button></div>';
                const head =
                    '<div class="cl-card"><div class="cl-card-h"><div><h3>' +
                    esc(ix.dept[F.dept]) +
                    ' &middot; ' +
                    esc(pl(F.program).label) +
                    '</h3>' +
                    '<p>' +
                    sems.length +
                    ' semesters &middot; ' +
                    cs.length +
                    ' courses &middot; ' +
                    fmt(sumCr(cs)) +
                    ' credits</p></div></div><div class="cl-card-b" style="padding-top:0">' +
                    (groups.length
                        ? groups
                              .map(g => {
                                  const gc = cs.filter(c => g.items.some(s => s.semester_key === c.semester_key));
                                  return (
                                      '<div class="cl-year"><div class="cl-year-t"><i class="fa-regular fa-calendar"></i>' +
                                      esc(g.title) +
                                      '<span>' +
                                      gc.length +
                                      ' courses &middot; ' +
                                      fmt(sumCr(gc)) +
                                      ' credits</span></div>' +
                                      g.items.map(semCard).join('') +
                                      '</div>'
                                  );
                              })
                              .join('')
                        : '<div class="cl-empty"><i class="fa-regular fa-calendar-xmark"></i>No semesters defined for this program.</div>') +
                    '</div></div>';
                $('#clView').innerHTML = bar + head;
            }

            function semCard(s) {
                const cs = coursesOf(s.department_id, s.semester_key);
                const key = s.department_id + '|' + s.semester_key,
                    open = !collapsed[key];
                let h =
                    '<div class="cl-sem"><div class="cl-sem-h" data-act="toggle-sem" data-key="' +
                    esc(key) +
                    '"><i class="fa-solid fa-chevron-down cl-chev ' +
                    (open ? '' : 'rot') +
                    '"></i>' +
                    '<strong>' +
                    esc(s.name_en) +
                    '</strong><span class="cl-chip">' +
                    cs.length +
                    ' courses</span><span class="cl-chip alt">' +
                    fmt(sumCr(cs)) +
                    ' credits</span>' +
                    (cs.length ? '' : '<span class="cl-chip warn">Empty</span>') +
                    '<span class="cl-grow"></span>' +
                    '<button type="button" class="cl-btn cl-btn-ghost sm" data-act="add" data-dept="' +
                    esc(s.department_id) +
                    '" data-sem="' +
                    esc(s.semester_key) +
                    '"><i class="fa-solid fa-plus"></i>Add course</button></div>';
                if (open) {
                    if (!cs.length) {
                        h += '<div class="cl-empty-sem">No courses in this semester yet.</div>';
                    } else {
                        h +=
                            '<div class="cl-tw"><table class="cl-t"><thead><tr><th>#</th><th>Code</th><th>Course name</th><th class="r">Credits</th><th>Translations</th><th class="r">Actions</th></tr></thead><tbody>' +
                            cs
                                .map(
                                    (c, i) =>
                                        '<tr><td class="idx">' +
                                        (i + 1) +
                                        '</td><td class="code">' +
                                        esc(c.course_code) +
                                        '</td>' +
                                        nameCell(c) +
                                        '<td class="r"><strong>' +
                                        fmt(c.credits) +
                                        '</strong></td><td>' +
                                        tChip(c) +
                                        '</td><td class="r"><div class="cl-act" style="justify-content:flex-end">' +
                                        '<button type="button" class="cl-ib" data-act="move" data-dir="up" data-id="' +
                                        c.id +
                                        '"' +
                                        (i === 0 ? ' disabled' : '') +
                                        ' title="Move up"><i class="fa-solid fa-arrow-up"></i></button>' +
                                        '<button type="button" class="cl-ib" data-act="move" data-dir="down" data-id="' +
                                        c.id +
                                        '"' +
                                        (i === cs.length - 1 ? ' disabled' : '') +
                                        ' title="Move down"><i class="fa-solid fa-arrow-down"></i></button>' +
                                        rowBtns(c) +
                                        '</div></td></tr>'
                                )
                                .join('') +
                            '</tbody></table></div>';
                    }
                }
                return h + '</div>';
            }
            const nameCell = c =>
                '<td class="nm"><strong>' +
                esc(c.name_en) +
                '</strong>' +
                (c.name_bn ? '<small>' + esc(c.name_bn) + '</small>' : '') +
                '</td>';
            const tChip = c =>
                '<span class="cl-chip ' +
                (c.tcount < 5 ? 'warn' : '') +
                '"><i class="fa-solid fa-language"></i> ' +
                c.tcount +
                '/5</span>';
            const rowBtns = c =>
                '<button type="button" class="cl-ib" data-act="edit" data-id="' +
                c.id +
                '" title="Edit"><i class="fa-solid fa-pen"></i></button>' +
                '<button type="button" class="cl-ib del" data-act="del" data-id="' +
                c.id +
                '" title="Delete"><i class="fa-solid fa-trash"></i></button>';

            /* ----- all courses ----- */
            function filtered() {
                const q = F.q.trim().toLowerCase();
                return data.courses
                    .filter(c => {
                        if (F.dept && c.department_id !== F.dept) return false;
                        if (F.level && c.level !== F.level) return false;
                        if (F.program && c.program !== F.program) return false;
                        if (F.sem && c.semester_key !== F.sem) return false;
                        if (q) {
                            const hay = (c.course_code + ' ' + LK.map(l => c['name_' + l] || '').join(' ')).toLowerCase();
                            if (!hay.includes(q)) return false;
                        }
                        return true;
                    })
                    .sort(cmp);
            }
            function renderCourses() {
                const all = F.dept
                    ? ix.progs[F.dept] || []
                    : Array.from(new Set(Object.values(ix.progs).reduce((a, l) => a.concat(l), [])));
                const plist = all.filter(p => !F.level || pl(p).level === F.level);
                if (F.program && !plist.includes(F.program)) {
                    F.program = '';
                    F.sem = '';
                }
                const sems = F.dept && F.program ? semList(F.dept, F.program) : [];
                if (F.sem && !sems.some(s => s.semester_key === F.sem)) F.sem = '';
                $('#clView').innerHTML =
                    '<div class="cl-bar">' +
                    deptSelect(true) +
                    '<div class="cl-seg2" id="lvSeg">' +
                    [
                        ['', 'All'],
                        ['UG', 'Undergraduate'],
                        ['PG', 'Postgraduate']
                    ]
                        .map(
                            x =>
                                '<button type="button" data-act="lvl" data-v="' +
                                x[0] +
                                '" class="' +
                                (F.level === x[0] ? 'active' : '') +
                                '">' +
                                x[1] +
                                '</button>'
                        )
                        .join('') +
                    '</div>' +
                    '<select class="cl-in" id="fProg"><option value="">All programs</option>' +
                    plist
                        .map(
                            p =>
                                '<option value="' +
                                esc(p) +
                                '"' +
                                (F.program === p ? ' selected' : '') +
                                '>' +
                                esc(pl(p).label) +
                                ' (' +
                                pl(p).level +
                                ')</option>'
                        )
                        .join('') +
                    '</select>' +
                    '<select class="cl-in" id="fSem"' +
                    (sems.length ? '' : ' disabled') +
                    '><option value="">' +
                    (sems.length ? 'All semesters' : 'Pick dept + program') +
                    '</option>' +
                    sems
                        .map(
                            s =>
                                '<option value="' +
                                esc(s.semester_key) +
                                '"' +
                                (F.sem === s.semester_key ? ' selected' : '') +
                                '>' +
                                esc(yearTitle(s) + ' · ' + s.name_en) +
                                '</option>'
                        )
                        .join('') +
                    '</select>' +
                    '<div class="cl-search"><i class="fa-solid fa-magnifying-glass"></i><input class="cl-in" id="fQ" type="text" placeholder="Search code or course name (any language)" value="' +
                    esc(F.q) +
                    '"></div></div>' +
                    '<div id="clList"></div>';
                renderList();
            }
            function renderList() {
                const rows = filtered(),
                    pages = Math.max(1, Math.ceil(rows.length / PER));
                if (page > pages) page = pages;
                const slice = rows.slice((page - 1) * PER, page * PER);
                let h =
                    '<div class="cl-card"><div class="cl-card-h"><div><h3>' +
                    rows.length +
                    ' course' +
                    (rows.length === 1 ? '' : 's') +
                    '</h3><p>' +
                    fmt(sumCr(rows)) +
                    ' credits in the current filter</p></div></div>';
                if (!rows.length) {
                    h += '<div class="cl-empty"><i class="fa-regular fa-folder-open"></i>No courses match these filters.</div>';
                } else {
                    h +=
                        '<div class="cl-tw"><table class="cl-t" style="min-width:880px"><thead><tr><th>Code</th><th>Course name</th><th>Department</th><th>Program</th><th>Semester</th><th class="r">Credits</th><th>Translations</th><th class="r">Actions</th></tr></thead><tbody>' +
                        slice
                            .map(
                                c =>
                                    '<tr><td class="code">' +
                                    esc(c.course_code) +
                                    '</td>' +
                                    nameCell(c) +
                                    '<td>' +
                                    esc(ix.dept[c.department_id] || c.department_id) +
                                    '</td>' +
                                    '<td>' +
                                    (c.program
                                        ? '<span class="cl-lv ' + c.level + '">' + esc(pl(c.program).label) + '</span>'
                                        : '<span class="cl-chip warn">Unassigned</span>') +
                                    '</td>' +
                                    '<td>' +
                                    (c.sem ? esc(c.sem.name_en) : '&mdash;') +
                                    '</td><td class="r"><strong>' +
                                    fmt(c.credits) +
                                    '</strong></td><td>' +
                                    tChip(c) +
                                    '</td>' +
                                    '<td class="r"><div class="cl-act" style="justify-content:flex-end">' +
                                    rowBtns(c) +
                                    '</div></td></tr>'
                            )
                            .join('') +
                        '</tbody></table></div>';
                    let nums = '';
                    const from = Math.max(1, page - 2),
                        to = Math.min(pages, page + 2);
                    for (let p = from; p <= to; p++)
                        nums +=
                            '<button type="button" data-act="pg" data-p="' +
                            p +
                            '" class="' +
                            (p === page ? 'active' : '') +
                            '">' +
                            p +
                            '</button>';
                    h +=
                        '<div class="cl-pager"><span>Showing ' +
                        ((page - 1) * PER + 1) +
                        '&ndash;' +
                        Math.min(page * PER, rows.length) +
                        ' of ' +
                        rows.length +
                        '</span><div class="cl-act">' +
                        '<button type="button" data-act="pg" data-p="' +
                        (page - 1) +
                        '"' +
                        (page <= 1 ? ' disabled' : '') +
                        '><i class="fa-solid fa-chevron-left"></i></button>' +
                        nums +
                        '<button type="button" data-act="pg" data-p="' +
                        (page + 1) +
                        '"' +
                        (page >= pages ? ' disabled' : '') +
                        '><i class="fa-solid fa-chevron-right"></i></button></div></div>';
                }
                $('#clList').innerHTML = h + '</div>';
            }

            /* ---------- add / edit modal ---------- */
            function openCourse(id, pre) {
                pre = pre || {};
                const c = id ? data.courses.find(x => x.id == id) : null;
                const dept = c ? c.department_id : pre.dept || F.dept || data.departments[0].id;
                const preSem = !c && pre.sem ? ix.sem[dept + '|' + pre.sem] : null;
                const progs = ix.progs[dept] || [];
                const prog = c
                    ? c.program || progs[0]
                    : preSem
                      ? preSem.program
                      : tab === 'semester' && progs.includes(F.program)
                        ? F.program
                        : progs[0];
                const semKey = c ? c.semester_key : preSem ? preSem.semester_key : '';

                const body =
                    '<input type="hidden" name="id" value="' +
                    (c ? c.id : 0) +
                    '"><input type="hidden" name="department_id" id="mDeptVal" value="' +
                    esc(dept) +
                    '">' +
                    '<div class="cl-g3">' +
                    '<label class="cl-f"><span>Department</span><select class="cl-in" id="mDept"' +
                    (c ? ' disabled' : '') +
                    '>' +
                    data.departments
                        .map(
                            d =>
                                '<option value="' +
                                esc(d.id) +
                                '"' +
                                (d.id === dept ? ' selected' : '') +
                                '>' +
                                esc(d.label) +
                                '</option>'
                        )
                        .join('') +
                    '</select></label>' +
                    '<label class="cl-f"><span>Program</span><select class="cl-in" id="mProg"></select></label>' +
                    '<label class="cl-f"><span>Semester <b>*</b></span><select class="cl-in" name="semester_key" id="mSem"></select></label></div>' +
                    '<div class="cl-g3"><label class="cl-f"><span>Course code <b>*</b></span><input class="cl-in" name="course_code" value="' +
                    esc(c ? c.course_code : '') +
                    '" placeholder="e.g. CSE-101" maxlength="100"></label>' +
                    '<label class="cl-f"><span>Credits <b>*</b></span><input class="cl-in" type="number" step="0.5" min="0" max="30" name="credits" value="' +
                    (c ? fmt(c.credits) : '3') +
                    '"></label><div></div></div>' +
                    '<div class="cl-sub"><i class="fa-solid fa-language"></i>Course name in 5 languages</div><div class="cl-g2">' +
                    LK.map(
                        l =>
                            '<label class="cl-f"><span>' +
                            esc(LANGS[l]) +
                            (l === 'en' ? ' <b>*</b>' : '') +
                            '</span><input class="cl-in" name="name_' +
                            l +
                            '" value="' +
                            esc(c ? c['name_' + l] || '' : '') +
                            '"></label>'
                    ).join('') +
                    '</div>' +
                    (c
                        ? ''
                        : '<small class="cl-hint">The course is added at the end of the chosen semester. You can reorder it from the Semester-wise tab.</small>');

                openModal(
                    c ? 'Edit course' : 'Add course',
                    body,
                    async fd => {
                        await api('save_course', fd);
                        closeModal();
                        toast(c ? 'Course updated' : 'Course added');
                        await load();
                    },
                    { wide: true, label: c ? 'Save changes' : 'Add course' }
                );

                const fillProg = (d, sel) => {
                    const l = ix.progs[d] || [];
                    $('#mProg').innerHTML = l
                        .map(
                            p =>
                                '<option value="' +
                                esc(p) +
                                '"' +
                                (p === sel ? ' selected' : '') +
                                '>' +
                                esc(pl(p).label) +
                                ' (' +
                                pl(p).level +
                                ')</option>'
                        )
                        .join('');
                };
                const fillSem = (d, p, sel) => {
                    $('#mSem').innerHTML = semList(d, p)
                        .map(
                            s =>
                                '<option value="' +
                                esc(s.semester_key) +
                                '"' +
                                (s.semester_key === sel ? ' selected' : '') +
                                '>' +
                                esc(yearTitle(s) + ' · ' + s.name_en) +
                                '</option>'
                        )
                        .join('');
                };
                fillProg(dept, prog);
                fillSem(dept, prog, semKey);
                $('#mDept').addEventListener('change', e => {
                    $('#mDeptVal').value = e.target.value;
                    fillProg(e.target.value, '');
                    fillSem(e.target.value, $('#mProg').value, '');
                });
                $('#mProg').addEventListener('change', () => fillSem($('#mDeptVal').value, $('#mProg').value, ''));
            }

            /* ---------- events ---------- */
            document.addEventListener('click', async e => {
                const tb = e.target.closest('#clTabs button');
                if (tb) {
                    tab = tb.dataset.tab;
                    page = 1;
                    render();
                    return;
                }
                const a = e.target.closest('#clApp [data-act]');
                if (!a) return;
                const act = a.dataset.act,
                    d = a.dataset;
                if (act === 'add') openCourse(0, { dept: d.dept, sem: d.sem });
                else if (act === 'edit') openCourse(d.id);
                else if (act === 'del') {
                    const c = data.courses.find(x => x.id == d.id);
                    confirmBox(
                        'Delete <strong>' +
                            esc(c.course_code) +
                            ' &ndash; ' +
                            esc(c.name_en) +
                            '</strong>? It will disappear from the department curriculum page too. This cannot be undone.',
                        async () => {
                            const fd = new FormData();
                            fd.append('id', d.id);
                            await api('delete_course', fd);
                            toast('Course deleted');
                            await load();
                        }
                    );
                } else if (act === 'move') {
                    const fd = new FormData();
                    fd.append('id', d.id);
                    fd.append('dir', d.dir);
                    try {
                        await api('move_course', fd);
                        await load();
                    } catch (err) {
                        toast(err.message, 'err');
                    }
                } else if (act === 'toggle-sem') {
                    collapsed[d.key] = !collapsed[d.key];
                    renderSemester();
                } else if (act === 'expand' || act === 'collapse') {
                    semList(F.dept, F.program).forEach(s => {
                        collapsed[s.department_id + '|' + s.semester_key] = act === 'collapse';
                    });
                    renderSemester();
                } else if (act === 'prog') {
                    F.program = d.p;
                    renderSemester();
                } else if (act === 'open-sem') {
                    F.dept = d.dept;
                    F.program = d.program;
                    tab = 'semester';
                    render();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                } else if (act === 'open-courses') {
                    F.dept = d.dept;
                    F.program = '';
                    F.sem = '';
                    F.level = '';
                    F.q = '';
                    page = 1;
                    tab = 'courses';
                    render();
                } else if (act === 'lvl') {
                    F.level = d.v;
                    page = 1;
                    renderCourses();
                } else if (act === 'pg') {
                    if (!a.disabled) {
                        page = +d.p;
                        renderList();
                    }
                }
            });
            document.addEventListener('change', e => {
                const id = e.target.id;
                if (id === 'fDept') {
                    F.dept = e.target.value;
                    F.sem = '';
                    if (tab === 'semester') {
                        F.program = '';
                        renderSemester();
                    } else {
                        F.program = '';
                        page = 1;
                        renderCourses();
                    }
                } else if (id === 'fProg') {
                    F.program = e.target.value;
                    F.sem = '';
                    page = 1;
                    renderCourses();
                } else if (id === 'fSem') {
                    F.sem = e.target.value;
                    page = 1;
                    renderCourses();
                }
            });
            document.addEventListener('input', e => {
                if (e.target.id === 'fQ') {
                    F.q = e.target.value;
                    page = 1;
                    renderList();
                }
            });

            load();
        })();
    </script>

</body>

</html>