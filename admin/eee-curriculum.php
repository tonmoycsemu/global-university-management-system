<?php
include("config.php");

// ---- Authentication guard ----
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// ---- Disable page caching ----
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// ---- Content language ----
$allowed_languages = ['en', 'bn', 'es', 'fr', 'ru'];
$cms_lang = $_GET['lang'] ?? 'en';
if (!in_array($cms_lang, $allowed_languages, true)) {
    $cms_lang = 'en';
}

// ---- Helpers ----
function eee_h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function eee_col($base, $lang) {
    $allowed = ['en', 'bn', 'es', 'fr', 'ru'];
    return in_array($lang, $allowed, true) ? $base . '_' . $lang : $base . '_en';
}

function eee_post_text($key) {
    return trim($_POST[$key] ?? '');
}

// ---- Form handling (POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $language = 'en';
    if (!in_array($language, $allowed_languages, true)) {
        $language = 'en';
    }

    if ($action === 'year_save') {
        $id = (int)($_POST['year_id'] ?? 0);
        $program = $_POST['program'] ?? 'bsc';
        if (!in_array($program, ['bsc', 'msc'], true)) {
            $program = 'bsc';
        }
        $year_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['year_key'] ?? '');
        $title = eee_post_text('year_title');
        $order = max(1, (int)($_POST['year_order'] ?? 1));
        if ($year_key === '') {
            $year_key = $program . '_y' . $order;
        }

        $column = eee_col('title', $language);
        if ($id > 0) {
            $sql = "UPDATE department_curriculum_years
                    SET $column=?, sort_order=?
                    WHERE id=? AND department_id='eee'";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "sii", $title, $order, $id);
        } else {
            $sql = "INSERT INTO department_curriculum_years
                        (department_id,program,year_key,$column,sort_order)
                    VALUES ('eee',?,?,?,?)
                    ON DUPLICATE KEY UPDATE
                        $column=VALUES($column),
                        sort_order=VALUES(sort_order)";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "sssi", $program, $year_key, $title, $order);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } elseif ($action === 'semester_save') {
        $id = (int)($_POST['semester_id'] ?? 0);
        $program = $_POST['program'] ?? 'bsc';
        if (!in_array($program, ['bsc', 'msc'], true)) {
            $program = 'bsc';
        }
        $semester_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['semester_key'] ?? '');
        $year_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['year_key'] ?? '');
        $name = eee_post_text('semester_name');
        $order = max(1, (int)($_POST['semester_order'] ?? 1));
        if ($semester_key === '') {
            $semester_key = $program . '_s' . $order;
        }

        $column = eee_col('name', $language);
        if ($id > 0) {
            $sql = "UPDATE department_curriculum_semesters
                    SET program=?, year_key=?, $column=?, sort_order=?
                    WHERE id=? AND department_id='eee'";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "sssii", $program, $year_key, $name, $order, $id);
        } else {
            $sql = "INSERT INTO department_curriculum_semesters
                        (department_id,program,year_key,semester_key,$column,sort_order)
                    VALUES ('eee',?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE
                        program=VALUES(program),
                        year_key=VALUES(year_key),
                        $column=VALUES($column),
                        sort_order=VALUES(sort_order)";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "ssssi", $program, $year_key, $semester_key, $name, $order);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } elseif ($action === 'course_save') {
        $row_id = (int)($_POST['row_id'] ?? 0);
        $semester_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['semester_key'] ?? '');
        $source = $_POST['course_source'] ?? 'existing';
        $course_id = (int)($_POST['course_id'] ?? 0);
        $course_code = trim($_POST['course_code'] ?? '');
        $course_name = eee_post_text('course_name');
        $credits = (float)($_POST['credits'] ?? 0);
        $sort_order = max(1, (int)($_POST['sort_order'] ?? 1));

        if ($source !== 'new' && $course_id > 0 && $course_name !== '') {
            $lang_col = eee_col('name', $language);
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE department_courses
                 SET $lang_col=?
                 WHERE id=? AND department_id='eee'"
            );
            mysqli_stmt_bind_param($stmt, "si", $course_name, $course_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        if ($source === 'new') {
            if ($course_code === '') {
                $course_code = 'EEE-' . time();
            }
            $lang_col = eee_col('name', $language);
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO department_courses
                    (department_id,course_code,$lang_col)
                 VALUES ('eee',?,?)
                 ON DUPLICATE KEY UPDATE
                    $lang_col=VALUES($lang_col)"
            );
            mysqli_stmt_bind_param($stmt, "ss", $course_code, $course_name);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare(
                $conn,
                "SELECT id
                 FROM department_courses
                 WHERE department_id='eee' AND course_code=?
                 LIMIT 1"
            );
            mysqli_stmt_bind_param($stmt, "s", $course_code);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $course_id = (int)(mysqli_fetch_assoc($res)['id'] ?? 0);
            mysqli_stmt_close($stmt);
        }

        if ($course_id > 0 && $semester_key !== '') {
            if ($row_id > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE department_semester_courses
                     SET course_id=?, credits=?, sort_order=?
                     WHERE id=? AND department_id='eee'"
                );
                mysqli_stmt_bind_param($stmt, "idii", $course_id, $credits, $sort_order, $row_id);
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO department_semester_courses
                        (department_id,semester_key,course_id,credits,sort_order)
                     VALUES ('eee',?,?,?,?)"
                );
                mysqli_stmt_bind_param($stmt, "sidi", $semester_key, $course_id, $credits, $sort_order);
            }
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    } elseif ($action === 'delete') {
        $type = $_POST['delete_type'] ?? '';
        $id = (int)($_POST['delete_id'] ?? 0);
        $key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['delete_key'] ?? '');

        if ($type === 'course_row' && $id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM department_semester_courses
                 WHERE id=? AND department_id='eee'"
            );
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } elseif ($type === 'semester' && $id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM department_semester_courses
                 WHERE semester_key=(
                    SELECT semester_key
                    FROM department_curriculum_semesters
                    WHERE id=? AND department_id='eee'
                 )"
            );
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM department_curriculum_semesters
                 WHERE id=? AND department_id='eee'"
            );
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } elseif ($type === 'year' && $id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT program, year_key
                 FROM department_curriculum_years
                 WHERE id=? AND department_id='eee'"
            );
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $yr = mysqli_fetch_assoc($res) ?: [];
            mysqli_stmt_close($stmt);

            if ($yr) {
                $program = $yr['program'];
                $year_key = $yr['year_key'];

                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT semester_key
                     FROM department_curriculum_semesters
                     WHERE department_id='eee' AND year_key=?"
                );
                mysqli_stmt_bind_param($stmt, "s", $year_key);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                $keys = [];
                while ($r = mysqli_fetch_assoc($res)) {
                    $keys[] = $r['semester_key'];
                }
                mysqli_stmt_close($stmt);

                foreach ($keys as $sk) {
                    $stmt = mysqli_prepare(
                        $conn,
                        "DELETE FROM department_semester_courses
                         WHERE department_id='eee' AND semester_key=?"
                    );
                    mysqli_stmt_bind_param($stmt, "s", $sk);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM department_curriculum_semesters
                     WHERE department_id='eee' AND year_key=?"
                );
                mysqli_stmt_bind_param($stmt, "s", $year_key);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM department_curriculum_years
                     WHERE id=? AND department_id='eee'"
                );
                mysqli_stmt_bind_param($stmt, "i", $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }

    header("Location: eee-curriculum.php?lang=" . urlencode($language));
    exit();
}

// ---- Page data ----
$years = [];
$res = mysqli_query(
    $conn,
    "SELECT *
     FROM department_curriculum_years
     WHERE department_id='eee'
     ORDER BY program, sort_order, id"
);
while ($r = mysqli_fetch_assoc($res)) {
    $years[] = $r;
}

$semesters = [];
$res = mysqli_query(
    $conn,
    "SELECT *
     FROM department_curriculum_semesters
     WHERE department_id='eee'
     ORDER BY program, sort_order, id"
);
while ($r = mysqli_fetch_assoc($res)) {
    $semesters[] = $r;
}

$courses = [];
$res = mysqli_query(
    $conn,
    "SELECT *
     FROM department_courses
     WHERE department_id='eee'
     ORDER BY id"
);
while ($r = mysqli_fetch_assoc($res)) {
    $courses[] = $r;
}

$course_rows = [];
$res = mysqli_query(
    $conn,
    "SELECT sc.*, c.course_code, c.name_en, c.name_bn, c.name_es, c.name_fr, c.name_ru
     FROM department_semester_courses sc
     JOIN department_courses c ON c.id=sc.course_id
     WHERE sc.department_id='eee'
     ORDER BY sc.semester_key, sc.sort_order, sc.id"
);
while ($r = mysqli_fetch_assoc($res)) {
    $course_rows[] = $r;
}

$sem_by_key = [];
foreach ($semesters as $s) {
    $sem_by_key[$s['semester_key']] = $s;
}

$rows_by_sem = [];
foreach ($course_rows as $r) {
    $rows_by_sem[$r['semester_key']][] = $r;
}

function eee_translated($row, $base, $lang) {
    $v = $row[$base . '_' . $lang] ?? '';
    if ($v === '') {
        $v = $row[$base . '_en'] ?? '';
    }
    return $v;
}
?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8"/>
        <meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport"/>
        <title>EEE Curriculum</title>
        <link href="vendors/ti-icons/css/themify-icons.css" rel="stylesheet"/>
        <link href="vendors/base/vendor.bundle.base.css" rel="stylesheet"/>
        <link href="css/style.css" rel="stylesheet"/>
        <link href="images/fav.png" rel="shortcut icon"/>
        <link href="assets/css/all.min.css" rel="stylesheet">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">
        <style>
            .cur {
                --grad-hero: linear-gradient(120deg, #5e0b27 0%, #8f1a40 55%, #b3264f 100%);
                --grad-accent: linear-gradient(135deg, #6b0f2b, #a31d49);
                --gold: #c9a46a;
                --serif: 'Cormorant Garamond', Georgia, serif;
                --c-primary: #8f1a40;
                --c-primary-2: #b3264f;
                --c-primary-soft: #fbeaf0;
                --c-ink: #2a1218;
                --c-text: #4a3a3f;
                --c-muted: #8a7a7f;
                --c-line: #eadfd8;
                --c-surface: #fff;
                --c-bg: #faf3ec;
                --c-ok: #8a6a2f;
                --c-ok-soft: #fbf3e3;
                --c-warn: #d97706;
                --c-danger: #e11d48;
                --c-danger-soft: #fff1f2;
                font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                color: var(--c-text);
            }

            .cur * {
                box-sizing: border-box;
            }

            .cur [hidden] {
                display: none !important;
            }

            .cur h1,
            .cur h2,
            .cur h3,
            .cur h4,
            .cur h5,
            .cur h6 {
                font-family: inherit;
                color: var(--c-ink);
                letter-spacing: -.01em;
            }

            /* Hero */
            .cur-hero {
                position: relative;
                overflow: hidden;
                border-radius: 22px;
                padding: 28px 30px;
                color: #fff;
                background: var(--grad-hero);
                box-shadow: 0 18px 40px -18px rgba(143, 26, 64, .55);
            }

            .cur-hero::before,
            .cur-hero::after {
                content: "";
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, .08);
            }

            .cur-hero::before {
                width: 280px;
                height: 280px;
                right: -60px;
                top: -110px;
            }

            .cur-hero::after {
                width: 180px;
                height: 180px;
                right: 150px;
                bottom: -110px;
            }

            .cur-hero > * {
                position: relative;
                z-index: 1;
            }

            .cur-hero .eyebrow {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                font-size: 12px;
                font-weight: 600;
                letter-spacing: .08em;
                text-transform: uppercase;
                background: rgba(255, 255, 255, .16);
                padding: 6px 12px;
                border-radius: 999px;
            }

            .cur-hero h2 {
                color: #fff;
                font-weight: 800;
                font-size: 28px;
                margin: 14px 0 6px;
            }

            .cur-hero p {
                margin: 0;
                color: rgba(255, 255, 255, .82);
                font-size: 14px;
                max-width: 620px;
            }

            .cur-flow {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                margin-top: 14px;
                font-size: 13px;
                font-weight: 600;
            }

            .cur-flow span {
                background: rgba(255, 255, 255, .15);
                padding: 4px 12px;
                border-radius: 999px;
            }

            .cur-flow i {
                opacity: .7;
                font-size: 11px;
            }

            /* Toolbar */
            .cur-toolbar {
                display: flex;
                flex-wrap: wrap;
                gap: 14px;
                align-items: center;
                justify-content: space-between;
                margin: 20px 0 6px;
                padding: 12px;
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 18px;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            }

            .cur-toolbar .group {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                align-items: center;
            }

            .cur-seg {
                display: inline-flex;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 14px;
                gap: 4px;
            }

            .cur-seg button {
                border: 0;
                background: transparent;
                padding: 9px 16px;
                border-radius: 11px;
                font-size: 13px;
                font-weight: 600;
                color: var(--c-muted);
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: .18s;
            }

            .cur-seg button small {
                font-weight: 600;
                opacity: .75;
            }

            .cur-seg button.active {
                background: var(--c-surface);
                color: var(--c-primary);
                box-shadow: 0 2px 8px rgba(143, 26, 64, .16);
            }

            .cur-langs {
                display: inline-flex;
                gap: 4px;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 14px;
            }

            .cur-langs a {
                padding: 8px 11px;
                border-radius: 10px;
                font-size: 12px;
                font-weight: 700;
                letter-spacing: .04em;
                color: var(--c-muted);
                text-decoration: none;
                transition: .18s;
            }

            .cur-langs a:hover {
                color: var(--c-primary);
            }

            .cur-langs a.active {
                background: var(--c-primary);
                color: #fff;
                box-shadow: 0 4px 10px rgba(143, 26, 64, .3);
            }

            .cur-search {
                position: relative;
            }

            .cur-search i {
                position: absolute;
                left: 13px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--c-muted);
                font-size: 13px;
            }

            .cur-search input {
                height: 42px;
                width: 230px;
                border: 1px solid var(--c-line);
                border-radius: 12px;
                padding: 0 14px 0 36px;
                font-size: 13px;
                background: var(--c-surface);
                color: var(--c-ink);
                outline: 0;
                transition: .18s;
            }

            .cur-search input:focus {
                border-color: var(--c-primary);
                box-shadow: 0 0 0 4px rgba(143, 26, 64, .12);
            }

            .cur-btn {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                height: 42px;
                padding: 0 16px;
                border-radius: 12px;
                border: 1px solid transparent;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                transition: .18s;
                white-space: nowrap;
            }

            .cur-btn.primary {
                background: var(--grad-accent);
                color: #fff;
                box-shadow: 0 8px 18px -8px rgba(143, 26, 64, .7);
            }

            .cur-btn.primary:hover {
                transform: translateY(-1px);
                box-shadow: 0 12px 22px -8px rgba(143, 26, 64, .75);
            }

            .cur-btn.soft {
                background: var(--c-primary-soft);
                color: var(--c-primary);
            }

            .cur-btn.soft:hover {
                background: #f5d9e3;
            }

            .cur-btn.ghost {
                background: var(--c-surface);
                border-color: var(--c-line);
                color: var(--c-text);
            }

            .cur-btn.ghost:hover {
                border-color: var(--c-primary);
                color: var(--c-primary);
            }

            .cur-btn.danger {
                background: var(--c-danger);
                color: #fff;
            }

            .cur-btn.danger:hover {
                background: #be123c;
            }

            .cur-btn.sm {
                height: 34px;
                padding: 0 12px;
                font-size: 12px;
                border-radius: 10px;
            }

            /* Stats */
            .cur-stats {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 14px;
                margin: 18px 0 22px;
            }

            .cur-stat {
                display: flex;
                align-items: center;
                gap: 14px;
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 18px;
                padding: 16px 18px;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            }

            .cur-stat .ic {
                width: 44px;
                height: 44px;
                border-radius: 14px;
                display: grid;
                place-items: center;
                font-size: 17px;
                flex: none;
            }

            .cur-stat .ic.a {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-stat .ic.b {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-stat .ic.c {
                background: #f3e8ee;
                color: #6b0f2b;
            }

            .cur-stat .ic.d {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-stat b {
                display: block;
                font-size: 22px;
                line-height: 1.1;
                color: var(--c-ink);
                font-weight: 800;
            }

            .cur-stat span {
                font-size: 12px;
                color: var(--c-muted);
                font-weight: 500;
            }

            .cur-section-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 8px;
                margin-bottom: 14px;
            }

            .cur-section-head h5 {
                margin: 0;
                font-size: 17px;
                font-weight: 800;
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .cur-section-head h5 i {
                width: 34px;
                height: 34px;
                border-radius: 11px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                display: grid;
                place-items: center;
                font-size: 14px;
            }

            .cur-section-head small {
                color: var(--c-muted);
                font-weight: 500;
            }

            /* Year accordion */
            .cur-year {
                background: var(--c-surface);
                border: 1px solid var(--c-line);
                border-radius: 20px;
                margin-bottom: 14px;
                overflow: hidden;
                box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
                transition: box-shadow .2s;
            }

            .cur-year:hover {
                box-shadow: 0 10px 26px -14px rgba(15, 23, 42, .18);
            }

            .cur-year .accordion-button {
                display: flex;
                align-items: center;
                gap: 14px;
                padding: 18px 20px;
                background: transparent;
                box-shadow: none;
                font-weight: 700;
                color: var(--c-ink);
                font-size: 15px;
            }

            .cur-year .accordion-button:not(.collapsed) {
                background: linear-gradient(90deg, #fdf3f6, #fff);
                color: var(--c-ink);
            }

            .cur-year .accordion-button:focus {
                box-shadow: none;
            }

            .cur-year .accordion-button::after {
                margin-left: 8px;
            }

            .cur-year .num {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--grad-accent);
                color: #fff;
                display: grid;
                place-items: center;
                font-weight: 800;
                font-size: 15px;
                flex: none;
            }

            .cur-year .ttl {
                flex: 1;
                min-width: 0;
            }

            .cur-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-left: auto;
                margin-right: 6px;
            }

            .cur-chip {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 10px;
                border-radius: 999px;
                font-size: 11.5px;
                font-weight: 600;
                background: var(--c-bg);
                color: var(--c-muted);
            }

            .cur-chip.cr {
                background: var(--c-ok-soft);
                color: var(--c-ok);
            }

            .cur-chip.pr {
                background: var(--c-primary-soft);
                color: var(--c-primary);
            }

            .cur-year .accordion-body {
                padding: 6px 20px 20px;
            }

            .cur-year-actions {
                display: flex;
                flex-wrap: wrap;
                justify-content: flex-end;
                gap: 8px;
                margin-bottom: 14px;
            }

            .cur-icon-btn {
                width: 34px;
                height: 34px;
                display: inline-grid;
                place-items: center;
                border-radius: 10px;
                border: 1px solid var(--c-line);
                background: var(--c-surface);
                color: var(--c-muted);
                font-size: 13px;
                cursor: pointer;
                transition: .16s;
            }

            .cur-icon-btn:hover {
                color: var(--c-primary);
                border-color: var(--c-primary);
                background: var(--c-primary-soft);
            }

            .cur-icon-btn.del:hover {
                color: var(--c-danger);
                border-color: var(--c-danger);
                background: var(--c-danger-soft);
            }

            /* Semester cards */
            .cur-sem-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 16px;
            }

            .cur-sem {
                border: 1px solid var(--c-line);
                border-radius: 16px;
                background: #fffdfb;
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }

            .cur-sem-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                flex-wrap: wrap;
                padding: 14px 16px;
                border-bottom: 1px solid var(--c-line);
                background: var(--c-surface);
            }

            .cur-sem-head h6 {
                margin: 0;
                font-size: 14.5px;
                font-weight: 800;
            }

            .cur-sem-head .meta {
                display: flex;
                gap: 6px;
                margin-top: 6px;
                flex-wrap: wrap;
            }

            .cur-sem-head .tools {
                display: flex;
                gap: 6px;
                align-items: center;
            }

            .cur-courses {
                width: 100%;
                border-collapse: collapse;
                margin: 0;
            }

            .cur-courses th {
                text-align: left;
                font-size: 10.5px;
                text-transform: uppercase;
                letter-spacing: .07em;
                color: var(--c-muted);
                font-weight: 700;
                padding: 10px 16px;
                background: #fbf6f2;
                border-bottom: 1px solid var(--c-line);
            }

            .cur-courses td {
                padding: 11px 16px;
                border-bottom: 1px solid #f1e8e2;
                vertical-align: middle;
                font-size: 13px;
            }

            .cur-courses tr:last-child td {
                border-bottom: 0;
            }

            .cur-courses tbody tr:hover td {
                background: #fdf6f8;
            }

            .cur-code {
                display: inline-block;
                padding: 3px 9px;
                border-radius: 8px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                font-weight: 700;
                font-size: 11.5px;
                white-space: nowrap;
            }

            .cur-cname {
                display: block;
                color: var(--c-ink);
                font-weight: 600;
                margin-top: 4px;
                line-height: 1.35;
            }

            .cur-cr {
                display: inline-grid;
                place-items: center;
                min-width: 34px;
                height: 26px;
                padding: 0 8px;
                border-radius: 8px;
                background: var(--c-ok-soft);
                color: var(--c-ok);
                font-weight: 700;
                font-size: 12px;
            }

            .cur-row-actions {
                display: flex;
                gap: 6px;
                justify-content: flex-end;
            }

            .cur-empty {
                padding: 26px 16px;
                text-align: center;
                color: var(--c-muted);
                font-size: 13px;
            }

            .cur-empty i {
                display: block;
                font-size: 22px;
                margin-bottom: 8px;
                opacity: .5;
            }

            .cur-noresult {
                padding: 40px 16px;
                text-align: center;
                color: var(--c-muted);
                background: var(--c-surface);
                border: 1px dashed var(--c-line);
                border-radius: 18px;
            }

            .cur-sem-foot {
                margin-top: auto;
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 10px 16px;
                background: #fbf6f2;
                border-top: 1px solid var(--c-line);
                font-size: 12px;
                color: var(--c-muted);
                font-weight: 600;
            }

            .cur-sem-foot b {
                color: var(--c-ink);
            }

            /* Modals */
            .cur-modal .modal-content {
                border: 0;
                border-radius: 22px;
                overflow: hidden;
                box-shadow: 0 30px 70px -20px rgba(15, 23, 42, .45);
                font-family: 'Inter', system-ui, sans-serif;
            }

            .cur-modal .modal-header {
                border: 0;
                padding: 22px 24px 6px;
                align-items: flex-start;
            }

            .cur-modal .modal-title {
                font-weight: 800;
                font-size: 18px;
                color: var(--c-ink);
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .cur-modal .modal-title i {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                display: grid;
                place-items: center;
                font-size: 15px;
            }

            .cur-modal .modal-body {
                padding: 14px 24px 6px;
            }

            .cur-modal .modal-footer {
                border: 0;
                padding: 14px 24px 22px;
                gap: 8px;
            }

            .cur-modal .form-label {
                font-size: 12px;
                font-weight: 700;
                color: var(--c-ink);
                margin-bottom: 6px;
            }

            .cur-modal .form-control,
            .cur-modal .form-select {
                height: 44px;
                border-radius: 12px;
                border: 1px solid var(--c-line);
                font-size: 14px;
                padding: 0 14px;
                background-color: #fffdfb;
                color: var(--c-ink);
            }

            .cur-modal .form-select {
                padding-right: 36px;
            }

            .cur-modal .form-control:focus,
            .cur-modal .form-select:focus {
                border-color: var(--c-primary);
                box-shadow: 0 0 0 4px rgba(143, 26, 64, .12);
                background-color: #fff;
            }

            .cur-modal .is-locked {
                pointer-events: none;
                background-color: #f4eeea;
                color: var(--c-muted);
            }

            .cur-modal .lang-tag {
                display: inline-block;
                margin-left: 6px;
                padding: 1px 7px;
                border-radius: 6px;
                background: var(--c-primary-soft);
                color: var(--c-primary);
                font-size: 10.5px;
                letter-spacing: .05em;
            }

            .cur-radio {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                padding: 4px;
                background: var(--c-bg);
                border-radius: 12px;
            }

            .cur-radio input {
                position: absolute;
                opacity: 0;
                pointer-events: none;
            }

            .cur-radio label {
                margin: 0;
                text-align: center;
                padding: 9px 10px;
                border-radius: 9px;
                font-size: 13px;
                font-weight: 600;
                color: var(--c-muted);
                cursor: pointer;
                transition: .16s;
            }

            .cur-radio input:checked + label {
                background: var(--c-surface);
                color: var(--c-primary);
                box-shadow: 0 2px 8px rgba(143, 26, 64, .16);
            }

            .cur-del-ic {
                width: 60px;
                height: 60px;
                border-radius: 50%;
                background: var(--c-danger-soft);
                color: var(--c-danger);
                display: grid;
                place-items: center;
                font-size: 24px;
                margin: 6px auto 14px;
            }

            @media (max-width: 1199px) {
                .cur-sem-grid {
                    grid-template-columns: 1fr;
                }

                .cur-stats {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 767px) {
                .cur-hero {
                    padding: 22px 20px;
                }

                .cur-hero h2 {
                    font-size: 22px;
                }

                .cur-search input {
                    width: 100%;
                }

                .cur-search {
                    flex: 1 1 100%;
                }

                .cur-chips {
                    display: none;
                }

                .cur-stats {
                    grid-template-columns: 1fr 1fr;
                }

                .cur-year .accordion-button {
                    padding: 14px;
                }
            }

            
            .content-wrapper {
                background: #fff !important;
            }

            .cur-hero {
                background:
                    repeating-linear-gradient(135deg, rgba(255, 255, 255, .045) 0 2px, transparent 2px 16px),
                    var(--grad-hero);
                border-radius: 26px;
                box-shadow: 0 22px 44px -20px rgba(107, 15, 43, .6);
            }

            .cur-hero h2 {
                font-family: var(--serif);
                font-size: 38px;
                font-weight: 700;
                letter-spacing: 0;
            }

            .cur-hero .eyebrow {
                letter-spacing: .18em;
                border: 1px solid rgba(255, 255, 255, .28);
            }

            .cur-section-head h5,
            .cur-modal .modal-title {
                font-family: var(--serif);
                font-size: 23px;
                font-weight: 700;
                letter-spacing: 0;
            }

            .cur-section-head h5 i,
            .cur-modal .modal-title i {
                background: #fbf3e3;
                color: #a9812f;
            }

            .cur-toolbar,
            .cur-stat,
            .cur-year {
                border-color: #eadfd8;
                background: #fff;
                box-shadow: 0 6px 18px -12px rgba(107, 15, 43, .18);
            }

            .cur-toolbar {
                border-radius: 22px;
            }

            .cur-seg {
                background: #f6ece4;
            }

            .cur-seg button.active {
                background: var(--grad-accent);
                color: #fff;
                box-shadow: 0 10px 20px -10px rgba(107, 15, 43, .7);
            }

            .cur-langs {
                background: #f6ece4;
            }

            .cur-btn.primary {
                border-bottom: 3px solid var(--gold);
                box-shadow: 0 12px 22px -12px rgba(107, 15, 43, .7);
            }

            .cur-btn.soft {
                background: #fbf3e3;
                color: #8a6a2f;
            }

            .cur-btn.soft:hover {
                background: #f5e8cc;
            }

            .cur-year .num {
                border-bottom: 3px solid var(--gold);
            }

            .cur-year .accordion-button:not(.collapsed) {
                background: linear-gradient(90deg, #fdf3f6, #fff);
            }

            .cur-code {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-chip.pr {
                background: #fbeaf0;
                color: #8f1a40;
            }

            .cur-sem {
                background: #fffdfb;
            }

            .cur-sem-foot b {
                font-family: var(--serif);
                font-size: 17px;
            }

            .cur-stat b {
                font-family: var(--serif);
                font-size: 28px;
                font-weight: 700;
            }

            .cur-courses th {
                background: #fbf6f2;
            }

            .cur-modal .modal-content {
                border-radius: 26px;
            }

            @media (max-width: 767px) {
                .cur-hero h2 {
                    font-size: 28px;
                }
            }

            .cur-stat b,
            .cur-sem-foot b,
            .cur-hero h2,
            .cur-section-head h5 {
                font-variant-numeric: lining-nums;
                font-feature-settings: "lnum" 1;
            }

            
            .cur-hero {
                color: var(--c-ink);
                border: 1px solid #f0dcd3;
                border-radius: 26px;
                background:
                    radial-gradient(
                        circle at 100% 0,
                        transparent 0 300px,
                        rgba(201, 164, 106, .38) 301px 303px,
                        transparent 304px 372px,
                        rgba(201, 164, 106, .30) 373px 375px,
                        transparent 376px
                    ),
                    linear-gradient(120deg, #f6dde0 0%, #fbeeea 42%, #fdf5ef 70%, #f4e2c9 100%);
                box-shadow: 0 22px 44px -28px rgba(107, 15, 43, .35);
            }

            .cur-hero::before {
                width: 230px;
                height: 230px;
                border-radius: 40px;
                right: -50px;
                bottom: -100px;
                top: auto;
                transform: rotate(32deg);
                background: linear-gradient(135deg, rgba(238, 200, 184, .6), rgba(238, 200, 184, .18));
            }

            .cur-hero::after {
                width: 96px;
                height: 250px;
                right: 190px;
                top: 24px;
                bottom: auto;
                border-radius: 0;
                background: radial-gradient(circle, rgba(143, 26, 64, .2) 0 3px, transparent 3.6px) 0 0/48px 50px;
            }

            .cur-hero h2 {
                color: var(--c-ink);
            }

            .cur-hero p {
                color: #6b5a60;
            }

            .cur-hero .eyebrow {
                background: rgba(255, 255, 255, .72);
                color: #8f1a40;
                border: 1px solid rgba(143, 26, 64, .2);
            }

            .cur-flow span {
                background: #fff;
                color: #8f1a40;
                border: 1px solid #eadfd8;
                box-shadow: 0 4px 10px -6px rgba(107, 15, 43, .25);
            }

            .cur-flow i {
                color: #8f1a40;
                opacity: .55;
            }

            @media (max-width: 767px) {
                .cur-hero::after {
                    display: none;
                }

                .cur-hero::before {
                    width: 170px;
                    height: 170px;
                    right: -60px;
                    bottom: -80px;
                }
            }
        </style>
    </head>
    <body>
        <div class="container-scroller">
            <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
                <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                    <a class="navbar-brand brand-logo me-5" href="index.php">
                        <img alt="logo" class="me-2" src="images/nexora-logo.png"/>
                    </a>
                    <a class="navbar-brand brand-logo-mini" href="index.php">
                        <img alt="logo" src="images/logo-mini.png"/>
                    </a>
                </div>
                <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                    <button class="navbar-toggler navbar-toggler align-self-center" data-toggle="minimize" type="button">
                        <span class="ti-view-list">
                        </span>
                    </button>
                    <ul class="navbar-nav navbar-nav-right">
                        <li class="nav-item nav-profile dropdown">
                            <div aria-labelledby="profileDropdown" class="dropdown-menu dropdown-menu-right navbar-dropdown">
                            </div>
                        </li>
                    </ul>
                    <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" data-toggle="offcanvas" type="button">
                        <span class="ti-view-list">
                        </span>
                    </button>
                </div>
            </nav>
            <div class="container-fluid page-body-wrapper">
                <!-- Sidebar -->
                <?php include __DIR__ . '/partials/sidebar.php'; ?>

                <div class="main-panel">
                    <div class="content-wrapper">
                        <!-- ===================== CURRICULUM MANAGER (BSc + MSc) START ===================== -->
                        <?php
                            // ---- View helpers & stats (read-only, derived from the arrays loaded above; no DB structure touched) ----
                            function eee_fmt_credits($v) {
                                return rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.');
                            }

                            $program_meta = [
                                'bsc' => ['label' => 'B.Sc in EEE', 'short' => 'B.Sc', 'credits' => 180, 'level' => 'UG', 'range' => 'Year 1–4 · Semester 1–12'],
                                'msc' => ['label' => 'M.Sc in EEE', 'short' => 'M.Sc', 'credits' => 60,  'level' => 'PG', 'range' => 'Year 1–2 · Semester 1–4'],
                            ];
                            $prog_stats = [
                                'bsc' => ['years' => 0, 'sems' => 0, 'courses' => 0, 'credits' => 0],
                                'msc' => ['years' => 0, 'sems' => 0, 'courses' => 0, 'credits' => 0],
                            ];
                            $year_stats = [];
                            foreach ($years as $y) {
                                if (isset($prog_stats[$y['program']])) {
                                    $prog_stats[$y['program']]['years']++;
                                }
                                $year_stats[$y['year_key']] = ['sems' => 0, 'courses' => 0, 'credits' => 0];
                            }
                            $sem_stats = [];
                            foreach ($semesters as $s) {
                                $list = $rows_by_sem[$s['semester_key']] ?? [];
                                $cnt  = count($list);
                                $crd  = array_sum(array_map(fn($r) => (float)$r['credits'], $list));
                                $sem_stats[$s['semester_key']] = ['count' => $cnt, 'credits' => $crd];
                                if (isset($prog_stats[$s['program']])) {
                                    $prog_stats[$s['program']]['sems']++;
                                    $prog_stats[$s['program']]['courses'] += $cnt;
                                    $prog_stats[$s['program']]['credits'] += $crd;
                                }
                                if (isset($year_stats[$s['year_key']])) {
                                    $year_stats[$s['year_key']]['sems']++;
                                    $year_stats[$s['year_key']]['courses'] += $cnt;
                                    $year_stats[$s['year_key']]['credits'] += $crd;
                                }
                            }
                        ?>
                        <div class="cur">
                            <!-- Hero -->
                            <div class="cur-hero">
                                <span class="eyebrow"><i class="fa-solid fa-graduation-cap"></i> Department of EEE</span>
                                <h2>Course Curriculum Manager</h2>
                                <p>Build and maintain the complete curriculum for B.Sc (12 semesters) and M.Sc (4 semesters) in every language, all from one place.</p>
                                <div class="cur-flow">
                                    <span>Year</span>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <span>Semester</span>
                                    <i class="fa-solid fa-chevron-right"></i>
                                    <span>Courses</span>
                                </div>
                            </div>

                            <!-- Toolbar -->
                            <div class="cur-toolbar">
                                <div class="group">
                                    <div class="cur-seg" id="programSeg" role="tablist">
                                        <button type="button" class="active" data-program="bsc"><i class="fa-solid fa-book-open"></i> B.Sc <small>· 180 cr · UG</small></button>
                                        <button type="button" data-program="msc"><i class="fa-solid fa-user-graduate"></i> M.Sc <small>· 60 cr · PG</small></button>
                                    </div>
                                    <div class="cur-langs" title="Content language">
                                        <?php foreach ($allowed_languages as $lc): ?>
                                            <a href="eee-curriculum.php?lang=<?= eee_h($lc) ?>" class="<?= $cms_lang === $lc ? 'active' : '' ?>"><?= strtoupper(eee_h($lc)) ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="cur-search">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <input type="search" id="courseSearch" placeholder="Search course code or name…" autocomplete="off">
                                    </div>
                                </div>
                                <div class="group">
                                    <button class="cur-btn primary" type="button" id="btnAddYear"><i class="fa-solid fa-plus"></i> Year</button>
                                    <button class="cur-btn soft" type="button" id="btnAddSemester"><i class="fa-solid fa-plus"></i> Semester</button>
                                    <button class="cur-btn ghost" type="button" id="btnAddCourse"><i class="fa-solid fa-plus"></i> Course</button>
                                </div>
                            </div>

                            <?php
                                foreach (['bsc', 'msc'] as $program):
                                    $pm = $program_meta[$program];
                                    $ps = $prog_stats[$program];
                            ?>
                                <div id="section<?= strtoupper($program) ?>" class="cms-program-section" data-program="<?= $program ?>"<?= $program === 'msc' ? ' hidden' : '' ?>>
                                    <div class="cur-stats">
                                        <div class="cur-stat">
                                            <div class="ic a"><i class="fa-solid fa-calendar-days"></i></div>
                                            <div>
                                                <b><?= (int)$ps['years'] ?></b>
                                                <span>Years</span>
                                            </div>
                                        </div>
                                        <div class="cur-stat">
                                            <div class="ic b"><i class="fa-solid fa-layer-group"></i></div>
                                            <div>
                                                <b><?= (int)$ps['sems'] ?></b>
                                                <span>Semesters</span>
                                            </div>
                                        </div>
                                        <div class="cur-stat">
                                            <div class="ic c"><i class="fa-solid fa-book"></i></div>
                                            <div>
                                                <b><?= (int)$ps['courses'] ?></b>
                                                <span>Courses</span>
                                            </div>
                                        </div>
                                        <div class="cur-stat">
                                            <div class="ic d"><i class="fa-solid fa-star"></i></div>
                                            <div>
                                                <b><?= eee_fmt_credits($ps['credits']) ?> <small style="font-size:13px;color:var(--c-muted);font-weight:600">/ <?= (int)$pm['credits'] ?></small></b>
                                                <span>Credits planned</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="cur-section-head">
                                        <h5><i class="fas fa-laptop-code"></i> <?= eee_h($pm['label']) ?> <span style="font-weight:500;color:var(--c-muted)">(Curriculum)</span></h5>
                                        <small><?= eee_h($pm['range']) ?></small>
                                    </div>

                                    <div class="accordion" id="accordion<?= strtoupper($program) ?>">
                                        <?php
                                            $program_years = array_values(array_filter($years, fn($y) => $y['program'] === $program));
                                            foreach ($program_years as $yi => $year):
                                                $ys = $year_stats[$year['year_key']];
                                        ?>
                                            <div class="accordion-item cur-year" data-program="<?= eee_h($program) ?>">
                                                <h2 class="accordion-header" id="<?= eee_h($year['year_key']) ?>Head">
                                                    <button class="accordion-button <?= $yi ? 'collapsed' : '' ?>" aria-controls="<?= eee_h($year['year_key']) ?>" aria-expanded="<?= $yi ? 'false' : 'true' ?>"
                                                        data-bs-target="#<?= eee_h($year['year_key']) ?>"
                                                        data-bs-toggle="collapse"
                                                        type="button">
                                                        <span class="num"><?= $yi + 1 ?></span>
                                                        <span class="ttl"><?= eee_h(eee_translated($year, 'title', $cms_lang)) ?></span>
                                                        <span class="cur-chips">
                                                            <span class="cur-chip"><i class="fa-solid fa-layer-group"></i> <?= (int)$ys['sems'] ?> sem</span>
                                                            <span class="cur-chip pr"><i class="fa-solid fa-book"></i> <?= (int)$ys['courses'] ?> <?= (int)$ys['courses'] === 1 ? 'course' : 'courses' ?></span>
                                                            <span class="cur-chip cr"><i class="fa-solid fa-star"></i> <?= eee_fmt_credits($ys['credits']) ?> cr</span>
                                                        </span>
                                                    </button>
                                                </h2>
                                                <div class="accordion-collapse collapse <?= $yi ? '' : 'show' ?>" data-bs-parent="#accordion<?= strtoupper($program) ?>" id="<?= eee_h($year['year_key']) ?>">
                                                    <div class="accordion-body">
                                                        <div class="cur-year-actions">
                                                            <button class="cur-btn soft sm openAddSemester" type="button"
                                                                data-program="<?= eee_h($program) ?>"
                                                                data-year-key="<?= eee_h($year['year_key']) ?>"><i class="fa-solid fa-plus"></i> Semester</button>
                                                            <button class="cur-icon-btn openEditYear" title="Edit year" type="button"
                                                                data-year-id="<?= (int)$year['id'] ?>" data-program="<?= eee_h($program) ?>" data-year-key="<?= eee_h($year['year_key']) ?>"
                                                                data-year-order="<?= (int)$year['sort_order'] ?>" data-year-title="<?= eee_h(eee_translated($year, 'title', $cms_lang)) ?>"><i class="fa-solid fa-pen-to-square"></i></button>
                                                            <button class="cur-icon-btn del btnDelete" title="Delete year" type="button"
                                                                data-delete-id="<?= (int)$year['id'] ?>"
                                                                data-delete-type="year"
                                                                data-delete-label="<?= eee_h(eee_translated($year, 'title', $cms_lang)) ?>"><i class="fa-solid fa-trash-can"></i></button>
                                                        </div>

                                                        <?php
                                                            $year_sems = array_values(array_filter($semesters, fn($s) => $s['year_key'] === $year['year_key']));
                                                        ?>
                                                        <?php if (!$year_sems): ?>
                                                            <div class="cur-empty"><i class="fa-regular fa-folder-open"></i>No semesters in this year yet.</div>
                                                        <?php endif; ?>
                                                        <div class="cur-sem-grid">
                                                            <?php
                                                                foreach ($year_sems as $semester):
                                                                    $ss = $sem_stats[$semester['semester_key']];
                                                            ?>
                                                                <div class="cur-sem" data-program="<?= eee_h($program) ?>">
                                                                    <div class="cur-sem-head">
                                                                        <div>
                                                                            <h6><?= eee_h(eee_translated($semester, 'name', $cms_lang)) ?></h6>
                                                                            <div class="meta">
                                                                                <span class="cur-chip pr"><?= (int)$ss['count'] ?> <?= (int)$ss['count'] === 1 ? 'course' : 'courses' ?></span>
                                                                                <span class="cur-chip cr"><?= eee_fmt_credits($ss['credits']) ?> credits</span>
                                                                            </div>
                                                                        </div>
                                                                        <div class="tools">
                                                                            <button class="cur-btn primary sm openAddCourse" type="button"
                                                                                data-program="<?= eee_h($program) ?>"
                                                                                data-semester-key="<?= eee_h($semester['semester_key']) ?>"
                                                                                data-next-order="<?= (int)$ss['count'] + 1 ?>"><i class="fa-solid fa-plus"></i> Course</button>
                                                                            <button class="cur-icon-btn openEditSemester" title="Edit semester" type="button"
                                                                                data-semester-id="<?= (int)$semester['id'] ?>" data-program="<?= eee_h($program) ?>" data-semester-key="<?= eee_h($semester['semester_key']) ?>"
                                                                                data-year-key="<?= eee_h($semester['year_key']) ?>" data-semester-name="<?= eee_h(eee_translated($semester, 'name', $cms_lang)) ?>"
                                                                                data-semester-order="<?= (int)$semester['sort_order'] ?>"><i class="fa-solid fa-pen-to-square"></i></button>
                                                                            <button class="cur-icon-btn del btnDelete" title="Delete semester" type="button"
                                                                                data-delete-id="<?= (int)$semester['id'] ?>"
                                                                                data-delete-type="semester"
                                                                                data-delete-label="<?= eee_h(eee_translated($semester, 'name', $cms_lang)) ?>"><i class="fa-solid fa-trash-can"></i></button>
                                                                        </div>
                                                                    </div>

                                                                    <div class="table-responsive">
                                                                        <table class="cur-courses">
                                                                            <thead>
                                                                                <tr>
                                                                                    <th>Course</th>
                                                                                    <th style="width:70px;text-align:center">Credits</th>
                                                                                    <th style="width:84px"></th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody id="tbody_<?= eee_h($semester['semester_key']) ?>">
                                                                                <?php
                                                                                    $sr = 1;
                                                                                    foreach (($rows_by_sem[$semester['semester_key']] ?? []) as $row):
                                                                                        $cname = eee_translated($row, 'name', $cms_lang);
                                                                                ?>
                                                                                    <tr data-search="<?= eee_h($row['course_code'] . ' ' . $cname) ?>">
                                                                                        <td>
                                                                                            <span class="cur-code"><?= eee_h($row['course_code']) ?></span>
                                                                                            <span class="cur-cname"><?= eee_h($cname) ?></span>
                                                                                        </td>
                                                                                        <td style="text-align:center"><span class="cur-cr"><?= eee_fmt_credits($row['credits']) ?></span></td>
                                                                                        <td>
                                                                                            <div class="cur-row-actions">
                                                                                                <button class="cur-icon-btn openEditCourseRow" title="Edit course" type="button"
                                                                                                    data-row-id="<?= (int)$row['id'] ?>" data-course-id="<?= (int)$row['course_id'] ?>" data-course-code="<?= eee_h($row['course_code']) ?>"
                                                                                                    data-course-name="<?= eee_h($cname) ?>" data-credits="<?= eee_h($row['credits']) ?>"
                                                                                                    data-sort-order="<?= $sr ?>" data-semester-key="<?= eee_h($semester['semester_key']) ?>"><i class="fa-solid fa-pen-to-square"></i></button>
                                                                                                <button class="cur-icon-btn del btnDelete" title="Remove course" type="button"
                                                                                                    data-delete-id="<?= (int)$row['id'] ?>"
                                                                                                    data-delete-type="course_row"
                                                                                                    data-delete-label="<?= eee_h($row['course_code'] . ': ' . $cname) ?>"><i class="fa-solid fa-trash-can"></i></button>
                                                                                            </div>
                                                                                        </td>
                                                                                    </tr>
                                                                                <?php $sr++; endforeach; ?>
                                                                                <?php if (empty($rows_by_sem[$semester['semester_key']])): ?>
                                                                                    <tr>
                                                                                        <td colspan="3"><div class="cur-empty"><i class="fa-regular fa-file-lines"></i>No courses found.</div></td>
                                                                                    </tr>
                                                                                <?php endif; ?>
                                                                            </tbody>
                                                                        </table>
                                                                    </div>
                                                                    <div class="cur-sem-foot">
                                                                        <span>Total credits</span>
                                                                        <b><?= eee_fmt_credits($ss['credits']) ?></b>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>

                                        <?php if (!$program_years): ?>
                                            <div class="cur-noresult"><i class="fa-regular fa-calendar-plus" style="font-size:26px;display:block;margin-bottom:10px;opacity:.5"></i>No years added for <?= eee_h($pm['short']) ?> yet. Click <b>+ Year</b> to start.</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="cur-noresult js-noresult" hidden><i class="fa-solid fa-magnifying-glass" style="font-size:24px;display:block;margin-bottom:10px;opacity:.5"></i>No courses match your search.</div>
                                </div>
                            <?php endforeach; ?>

                            <!-- Year Modal -->
                            <div aria-hidden="true" class="modal fade cur-modal" id="modalYear" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form class="modal-content" id="formYear" method="post">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-calendar-days"></i> <span id="modalYearTitle">Add / Edit Year</span></h5>
                                            <button class="btn-close" data-bs-dismiss="modal" type="button"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="action" value="year_save">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <input id="year_id" name="year_id" type="hidden" value="">
                                            <input id="year_key" name="year_key" type="hidden" value="">
                                            <div class="mb-3">
                                                <label class="form-label">Program</label>
                                                <select class="form-select" id="year_program" name="program">
                                                    <option value="bsc">B.Sc</option>
                                                    <option value="msc">M.Sc</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Year Title <span class="lang-tag"><?= strtoupper(eee_h($cms_lang)) ?></span></label>
                                                <input class="form-control" id="year_title" name="year_title" placeholder="Year One" type="text" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Order No</label>
                                                <input class="form-control" id="year_order" name="year_order" placeholder="1" type="number" min="1" required>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="cur-btn ghost" data-bs-dismiss="modal" type="button">Cancel</button>
                                            <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Semester Modal -->
                            <div aria-hidden="true" class="modal fade cur-modal" id="modalSemester" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form class="modal-content" id="formSemester" method="post">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-layer-group"></i> <span id="modalSemesterTitle">Add / Edit Semester</span></h5>
                                            <button class="btn-close" data-bs-dismiss="modal" type="button"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="action" value="semester_save">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <input id="semester_id" name="semester_id" type="hidden" value="">
                                            <input id="semester_key" name="semester_key" type="hidden" value="">
                                            <div class="row g-3">
                                                <div class="col-md-5">
                                                    <label class="form-label">Program</label>
                                                    <select class="form-select" id="semester_program" name="program">
                                                        <option value="bsc">B.Sc</option>
                                                        <option value="msc">M.Sc</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-7">
                                                    <label class="form-label">Year</label>
                                                    <select class="form-select" id="semester_year_key" name="year_key">
                                                        <?php foreach ($years as $y): ?>
                                                            <option value="<?= eee_h($y['year_key']) ?>" data-program="<?= eee_h($y['program']) ?>">
                                                                <?= eee_h(eee_translated($y, 'title', $cms_lang)) ?> (<?= strtoupper(eee_h($y['program'])) ?>)</option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Semester Name <span class="lang-tag"><?= strtoupper(eee_h($cms_lang)) ?></span></label>
                                                    <input class="form-control" id="semester_name" name="semester_name" placeholder="Semester 1 (Spring)" type="text" required>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Order No</label>
                                                    <input class="form-control" id="semester_order" name="semester_order" placeholder="1" type="number" min="1" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="cur-btn ghost" data-bs-dismiss="modal" type="button">Cancel</button>
                                            <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Course Row Modal -->
                            <div aria-hidden="true" class="modal fade cur-modal" id="modalCourseRow" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form class="modal-content" id="formCourseRow" method="post">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="fa-solid fa-book"></i> <span id="modalCourseTitle">Add / Edit Course</span></h5>
                                            <button class="btn-close" data-bs-dismiss="modal" type="button"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="action" value="course_save">
                                            <input type="hidden" name="language_code" value="<?= eee_h($cms_lang) ?>">
                                            <input id="row_id" name="row_id" type="hidden" value="">
                                            <div class="mb-3">
                                                <label class="form-label">Semester</label>
                                                <select class="form-select" id="activeSemesterKey" name="semester_key" required>
                                                    <option value="">Select semester…</option>
                                                    <?php foreach (['bsc', 'msc'] as $pg): ?>
                                                        <optgroup label="<?= eee_h($program_meta[$pg]['label']) ?>">
                                                            <?php
                                                                foreach ($semesters as $s):
                                                                    if ($s['program'] !== $pg) {
                                                                        continue;
                                                                    }
                                                            ?>
                                                                <option value="<?= eee_h($s['semester_key']) ?>"><?= eee_h(eee_translated($s, 'name', $cms_lang)) ?></option>
                                                            <?php endforeach; ?>
                                                        </optgroup>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Course Source</label>
                                                <div class="cur-radio">
                                                    <div><input checked id="srcExisting" name="course_source" type="radio" value="existing"><label for="srcExisting">Existing Course</label></div>
                                                    <div><input id="srcNew" name="course_source" type="radio" value="new"><label for="srcNew">New Course</label></div>
                                                </div>
                                            </div>
                                            <div class="mb-3" id="blockExisting">
                                                <label class="form-label">Select Course</label>
                                                <select class="form-select" id="existing_course_select" name="course_id">
                                                    <option value="">Select Course</option>
                                                    <?php foreach ($courses as $c): ?>
                                                        <option value="<?= (int)$c['id'] ?>" data-code="<?= eee_h($c['course_code']) ?>" data-name="<?= eee_h(eee_translated($c, 'name', $cms_lang)) ?>">
                                                            <?= eee_h($c['course_code'] . ': ' . eee_translated($c, 'name', $cms_lang)) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="mb-3" id="blockNew" style="display:none;">
                                                <label class="form-label">Course Code</label>
                                                <input class="form-control" id="new_course_code" name="course_code" placeholder="EEE 499" type="text">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Course Name <span class="lang-tag"><?= strtoupper(eee_h($cms_lang)) ?></span></label>
                                                <input class="form-control" id="course_name" name="course_name" placeholder="Course Name" type="text" required>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-6">
                                                    <label class="form-label">Credits</label>
                                                    <input class="form-control" id="course_credits" name="credits" placeholder="3" step="0.5" min="0" type="number" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label">Order No</label>
                                                    <input class="form-control" id="course_sort_order" name="sort_order" value="1" min="1" type="number" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="cur-btn ghost" data-bs-dismiss="modal" type="button">Cancel</button>
                                            <button class="cur-btn primary" type="submit"><i class="fa-solid fa-check"></i> Save</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Delete confirm modal -->
                            <div aria-hidden="true" class="modal fade cur-modal" id="modalDelete" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered modal-sm">
                                    <div class="modal-content text-center">
                                        <div class="modal-body pt-4">
                                            <div class="cur-del-ic"><i class="fa-solid fa-trash-can"></i></div>
                                            <h5 class="mb-2" style="font-weight:800">Delete this item?</h5>
                                            <p class="mb-1" id="delLabel" style="font-weight:600;color:var(--c-ink)"></p>
                                            <p class="mb-0" id="delWarn" style="font-size:13px;color:var(--c-muted)"></p>
                                        </div>
                                        <div class="modal-footer justify-content-center">
                                            <button class="cur-btn ghost" data-bs-dismiss="modal" type="button">Cancel</button>
                                            <button class="cur-btn danger" id="btnConfirmDelete" type="button"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- ===================== CURRICULUM MANAGER END ===================== -->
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
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const $ = (s, r) => (r || document).querySelector(s);
                const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
                const currentLang = <?= json_encode($cms_lang) ?>;
                $$('[name="language_code"]').forEach(el => el.value = currentLang);

                /* ---------- Program switch (B.Sc / M.Sc) ---------- */
                const sections = {
                    bsc: $("#sectionBSC"),
                    msc: $("#sectionMSC")
                };
                let program = "bsc";
                try {
                    if (localStorage.getItem("cse_cur_program") === "msc") program = "msc";
                } catch (e) {}

                function setProgram(p) {
                    program = p;
                    Object.keys(sections).forEach(k => {
                        if (sections[k]) sections[k].hidden = (k !== p);
                    });
                    $$("#programSeg button").forEach(b => b.classList.toggle("active", b.dataset.program === p));
                    try {
                        localStorage.setItem("cse_cur_program", p);
                    } catch (e) {}
                    applyFilter();
                }
                $$("#programSeg button").forEach(b => b.addEventListener("click", () => setProgram(b.dataset.program)));

                /* ---------- Live search ---------- */
                const search = $("#courseSearch");

                function applyFilter() {
                    const sec = sections[program];
                    if (!sec) return;
                    const q = (search.value || "").trim().toLowerCase();
                    let anyVisible = false;
                    $$(".cur-year", sec).forEach(year => {
                        let yearVisible = false;
                        $$(".cur-sem", year).forEach(card => {
                            let matches = 0;
                            $$("tbody tr[data-search]", card).forEach(tr => {
                                const hit = !q || tr.dataset.search.toLowerCase().includes(q);
                                tr.hidden = !hit;
                                if (hit) matches++;
                            });
                            card.hidden = !!q && matches === 0;
                            if (!card.hidden) yearVisible = true;
                        });
                        year.hidden = !!q && !yearVisible;
                        if (q && yearVisible) {
                            const body = $(".accordion-collapse", year);
                            const btn = $(".accordion-button", year);
                            if (body && !body.classList.contains("show")) {
                                body.classList.add("show");
                                btn.classList.remove("collapsed");
                                btn.setAttribute("aria-expanded", "true");
                            }
                        }
                        if (!year.hidden) anyVisible = true;
                    });
                    const nr = $(".js-noresult", sec);
                    if (nr) nr.hidden = !(q && !anyVisible);
                }
                search.addEventListener("input", applyFilter);

                /* ---------- Modals ---------- */
                const yearModal = new bootstrap.Modal($("#modalYear"));
                const semesterModal = new bootstrap.Modal($("#modalSemester"));
                const courseModal = new bootstrap.Modal($("#modalCourseRow"));
                const deleteModal = new bootstrap.Modal($("#modalDelete"));

                /* Year */
                function openYear(d) {
                    const f = $("#formYear");
                    f.reset();
                    f.year_id.value = d.id || "";
                    f.year_key.value = d.key || "";
                    f.program.value = d.program || program;
                    f.year_title.value = d.title || "";
                    f.year_order.value = d.order || ($$('.cur-year[data-program="' + (d.program || program) + '"]').length + 1);
                    $("#modalYearTitle").textContent = d.id ? "Edit Year" : "Add Year";
                    yearModal.show();
                }
                $("#btnAddYear").addEventListener("click", () => openYear({}));
                $$(".openEditYear").forEach(btn => btn.addEventListener("click", () => openYear({
                    id: btn.dataset.yearId,
                    key: btn.dataset.yearKey,
                    program: btn.dataset.program,
                    title: btn.dataset.yearTitle,
                    order: btn.dataset.yearOrder
                })));

                /* Semester */
                function filterYearOptions() {
                    const p = $("#semester_program").value,
                        sel = $("#semester_year_key");
                    let first = null;
                    Array.from(sel.options).forEach(o => {
                        const ok = o.dataset.program === p;
                        o.hidden = !ok;
                        o.disabled = !ok;
                        if (ok && !first) first = o;
                    });
                    if (sel.selectedOptions[0] && sel.selectedOptions[0].disabled && first) sel.value = first.value;
                }
                $("#semester_program").addEventListener("change", filterYearOptions);

                function openSemester(d) {
                    const f = $("#formSemester");
                    f.reset();
                    f.semester_id.value = d.id || "";
                    f.semester_key.value = d.key || "";
                    f.program.value = d.program || program;
                    filterYearOptions();
                    if (d.yearKey) f.year_key.value = d.yearKey;
                    f.semester_name.value = d.name || "";
                    f.semester_order.value = d.order || ($$('.cur-sem[data-program="' + f.program.value + '"]').length + 1);
                    $("#modalSemesterTitle").textContent = d.id ? "Edit Semester" : "Add Semester";
                    semesterModal.show();
                }
                $("#btnAddSemester").addEventListener("click", () => openSemester({}));
                $$(".openAddSemester").forEach(btn => btn.addEventListener("click", () => openSemester({
                    program: btn.dataset.program,
                    yearKey: btn.dataset.yearKey
                })));
                $$(".openEditSemester").forEach(btn => btn.addEventListener("click", () => openSemester({
                    id: btn.dataset.semesterId,
                    key: btn.dataset.semesterKey,
                    program: btn.dataset.program,
                    yearKey: btn.dataset.yearKey,
                    name: btn.dataset.semesterName,
                    order: btn.dataset.semesterOrder
                })));

                /* Course */
                function courseSource(mode) {
                    $("#blockExisting").style.display = mode === "new" ? "none" : "";
                    $("#blockNew").style.display = mode === "new" ? "" : "none";
                    $("#existing_course_select").required = (mode !== "new");
                    $(mode === "new" ? "#srcNew" : "#srcExisting").checked = true;
                }
                $("#srcExisting").addEventListener("change", () => courseSource("existing"));
                $("#srcNew").addEventListener("change", () => courseSource("new"));
                $("#existing_course_select").addEventListener("change", function () {
                    const o = this.selectedOptions[0];
                    if (o && o.value) $("#course_name").value = o.dataset.name || "";
                });

                function openCourse(d) {
                    const f = $("#formCourseRow");
                    f.reset();
                    f.language_code.value = currentLang;
                    f.row_id.value = d.rowId || "";
                    const sem = $("#activeSemesterKey");
                    sem.value = d.semesterKey || "";
                    sem.classList.toggle("is-locked", !!d.rowId);
                    sem.tabIndex = d.rowId ? -1 : 0; /* a row's semester can't be moved by the save logic */
                    $("#existing_course_select").value = d.courseId || "";
                    $("#course_name").value = d.name || "";
                    $("#course_credits").value = d.credits || "";
                    $("#course_sort_order").value = d.order || 1;
                    courseSource("existing");
                    $("#modalCourseTitle").textContent = d.rowId ? "Edit Course" : "Add Course";
                    courseModal.show();
                }
                $("#btnAddCourse").addEventListener("click", () => openCourse({}));
                $$(".openAddCourse").forEach(btn => btn.addEventListener("click", () => openCourse({
                    semesterKey: btn.dataset.semesterKey,
                    order: btn.dataset.nextOrder
                })));
                $$(".openEditCourseRow").forEach(btn => btn.addEventListener("click", () => openCourse({
                    rowId: btn.dataset.rowId,
                    semesterKey: btn.dataset.semesterKey,
                    courseId: btn.dataset.courseId,
                    name: btn.dataset.courseName,
                    credits: btn.dataset.credits,
                    order: btn.dataset.sortOrder
                })));

                /* Delete (same POST contract as before) */
                let pendingDelete = null;
                const warns = {
                    year: "This will also delete every semester and course row inside this year.",
                    semester: "This will also remove all course rows in this semester.",
                    course_row: "The course will be removed from this semester only."
                };
                $$(".btnDelete").forEach(btn => btn.addEventListener("click", () => {
                    pendingDelete = {
                        id: btn.dataset.deleteId,
                        type: btn.dataset.deleteType
                    };
                    $("#delLabel").textContent = btn.dataset.deleteLabel || "";
                    $("#delWarn").textContent = warns[pendingDelete.type] || "";
                    deleteModal.show();
                }));
                $("#btnConfirmDelete").addEventListener("click", () => {
                    if (!pendingDelete) return;
                    const form = document.createElement("form");
                    form.method = "POST";
                    form.action = "eee-curriculum.php";
                    const fields = {
                        action: "delete",
                        language_code: currentLang,
                        delete_id: pendingDelete.id,
                        delete_type: pendingDelete.type
                    };
                    Object.keys(fields).forEach(k => {
                        const i = document.createElement("input");
                        i.type = "hidden";
                        i.name = k;
                        i.value = fields[k];
                        form.appendChild(i);
                    });
                    document.body.appendChild(form);
                    form.submit();
                });

                setProgram(program);
            });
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
                            if (menu !== targetMenu) menu.classList.remove("show");
                        });
                        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
                            if (item !== link) item.setAttribute("aria-expanded", "false");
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