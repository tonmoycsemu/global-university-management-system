<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once __DIR__ . '/um-lib.php';
um_ensure_schema($conn);

$depts = um_departments($conn);
$sems  = um_semesters($conn);
$courses = um_q($conn, "SELECT department_id, course_code, name_en
    FROM department_courses
    ORDER BY department_id, course_code");
$TYPES = ['Quiz', 'Midterm', 'Final', 'Viva', 'Other'];
$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            $id  = (int) ($_POST['id'] ?? 0);
            if ($act === 'save') {
                $dept  = (string) ($_POST['department_id'] ?? '');
                $semId = (int) ($_POST['semester_id'] ?? 0);
                $code  = trim((string) ($_POST['course_code'] ?? ''));
                $title = trim((string) ($_POST['course_title'] ?? ''));
                $type  = (string) ($_POST['exam_type'] ?? '');
                $date  = (string) ($_POST['exam_date'] ?? '');
                $start = (string) ($_POST['start_time'] ?? '');
                $end   = (string) ($_POST['end_time'] ?? '');
                $room  = trim((string) ($_POST['room'] ?? ''));
                $notes = trim((string) ($_POST['notes'] ?? ''));
                if (!isset($depts[$dept])) {
                    um_flash('error', 'Choose a department.');
                } elseif ($semId && !isset($sems[$semId])) {
                    um_flash('error', 'Choose a valid semester.');
                } elseif ($code === '' || mb_strlen($code) > 100 || mb_strlen($title) > 255) {
                    um_flash('error', 'Enter the course code (and a title up to 255 characters).');
                } elseif (!in_array($type, $TYPES, true)) {
                    um_flash('error', 'Choose the exam type.');
                } elseif (!um_valid_date($date)) {
                    um_flash('error', 'Enter a valid exam date.');
                } elseif (!um_valid_time($start) || !um_valid_time($end) || $end <= $start) {
                    um_flash('error', 'Enter a valid start and end time (the end must be after the start).');
                } elseif (mb_strlen($room) > 60 || mb_strlen($notes) > 255) {
                    um_flash('error', 'Room or notes are too long.');
                } else {
                    $semVal = $semId ?: null;
                    $trT = um_fill_course_tr($conn, um_tr_post('course_title', 255), $dept, $code);
                    /* empty translations: taken from the department course */
                    $trN = um_tr_post('notes', 255);
                    $clash = um_q($conn, "SELECT course_code
                        FROM exam_schedule
                        WHERE exam_date=? AND start_time < ? AND end_time > ? AND room<>'' AND room=? AND id<>?
                        LIMIT 1",
                        'ssssi', [$date, $end, $start, $room, $id]);
                    $same  = um_q($conn, "SELECT id
                        FROM exam_schedule
                        WHERE department_id=? AND ((semester_id <=> ?)) AND course_code=? AND exam_type=? AND id<>?
                        LIMIT 1",
                        'sissi', [$dept, $semVal, $code, $type, $id]);
                    if ($room !== '' && $clash) {
                        um_flash('error', "Room $room is already used by {$clash[0]['course_code']} at that time.");
                    } elseif ($same) {
                        um_flash('error', 'This course already has this exam type in the schedule. Edit that one instead.');
                    } elseif ($id > 0) {
                        um_q($conn, "UPDATE exam_schedule
                            SET department_id=?, semester_id=?, course_code=?, course_title=?, exam_type=?, exam_date=?, start_time=?, end_time=?, room=?, notes=?, course_title_bn=?, course_title_fr=?, course_title_es=?, course_title_ru=?, notes_bn=?, notes_fr=?, notes_es=?, notes_ru=?
                            WHERE id=?",
                            'sissssssssssssssssi', [$dept, $semVal, $code, $title, $type, $date, $start, $end, $room, $notes, $trT['bn'], $trT['fr'], $trT['es'], $trT['ru'], $trN['bn'], $trN['fr'], $trN['es'], $trN['ru'], $id]);
                        um_flash('success', 'Exam updated.');
                    } else {
                        um_q($conn, "INSERT INTO exam_schedule (department_id, semester_id, course_code, course_title, exam_type, exam_date, start_time, end_time, room, notes, course_title_bn, course_title_fr, course_title_es, course_title_ru, notes_bn, notes_fr, notes_es, notes_ru) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                            'sissssssssssssssss', [$dept, $semVal, $code, $title, $type, $date, $start, $end, $room, $notes, $trT['bn'], $trT['fr'], $trT['es'], $trT['ru'], $trN['bn'], $trN['fr'], $trN['es'], $trN['ru']]);
                        um_flash('success', 'Exam added to the schedule.');
                    }
                }
            } elseif ($act === 'delete' && $id > 0) {
                um_q($conn, "DELETE FROM exam_schedule WHERE id=?", 'i', [$id]);
                um_flash('success', 'Exam removed.');
            }
        }
    } catch (Throwable $e) {
        error_log('[exam-schedule] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect('exam-schedule.php');
}

if (isset($_GET['edit'])) {
    $r = um_q($conn, "SELECT * FROM exam_schedule WHERE id=? LIMIT 1", 'i', [(int) $_GET['edit']]);
    $edit = $r[0] ?? null;
}

$fDept = (string) ($_GET['dept'] ?? '');
$fSem  = (int) ($_GET['sem'] ?? 0);
$where = [];
$types = '';
$params = [];
if (isset($depts[$fDept])) {
    $where[] = 'department_id=?';
    $types .= 's';
    $params[] = $fDept;
} else {
    $fDept = '';
}
if ($fSem) {
    $where[] = 'semester_id=?';
    $types .= 'i';
    $params[] = $fSem;
}
$rows = um_q($conn, "SELECT * FROM exam_schedule" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY exam_date, start_time", $types, $params);

$umTitle = 'Exam schedule';
$umIcon  = 'fa-pen-to-square';
$umSub   = 'Date, time, room and course of every semester exam (quiz, midterm, final, viva). Students see it on the public Academic Schedule page.';
include __DIR__ . '/partials/um-top.php';
$v = function ($k, $d = '') use ($edit) {
    return um_e($edit[$k] ?? $d);
};
?>

<div class="um-card">
    <h2><?= $edit ? 'Edit exam' : 'Add an exam' ?></h2>
    <form method="post" action="exam-schedule.php">
        <?= um_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <div class="um-grid">
            <div>
                <label for="exDept">Department</label>
                <select id="exDept" name="department_id" required><option value="">Select</option>
                    <?php foreach ($depts as $k => $l): ?>
                        <option value="<?= um_e($k) ?>" <?= ($edit['department_id'] ?? $fDept) === $k ? 'selected' : '' ?>><?= um_e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="exSem">Semester</label>
                <select id="exSem" name="semester_id">
                    <option value="0">- none -</option>
                    <?php foreach ($sems as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= (int) ($edit['semester_id'] ?? $fSem) === (int) $s['id'] ? 'selected' : '' ?>><?= um_e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="exCode">Course code</label>
                <input id="exCode" type="text" name="course_code" list="exCourses" maxlength="100" value="<?= $v('course_code') ?>" required>
            </div>
            <div>
                <label for="exTitle">Course title</label>
                <input id="exTitle" type="text" name="course_title" maxlength="255" value="<?= $v('course_title') ?>">
            </div>
            <div>
                <label for="exType">Exam type</label>
                <select id="exType" name="exam_type">
                    <?php foreach ($TYPES as $t): ?>
                        <option <?= ($edit['exam_type'] ?? 'Final') === $t ? 'selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="exDate">Date</label>
                <input id="exDate" type="date" name="exam_date" value="<?= $v('exam_date') ?>" required>
            </div>
            <div>
                <label for="exStart">Start</label>
                <input id="exStart" type="time" name="start_time" value="<?= um_e(substr($edit['start_time'] ?? '', 0, 5)) ?>" required>
            </div>
            <div>
                <label for="exEnd">End</label>
                <input id="exEnd" type="time" name="end_time" value="<?= um_e(substr($edit['end_time'] ?? '', 0, 5)) ?>" required>
            </div>
            <div>
                <label for="exRoom">Room</label>
                <input id="exRoom" type="text" name="room" maxlength="60" value="<?= $v('room') ?>">
            </div>
            <div>
                <label for="exNotes">Notes</label>
                <input id="exNotes" type="text" name="notes" maxlength="255" placeholder="Bring your ID card" value="<?= $v('notes') ?>">
            </div>
            <?= um_tr_inputs('course_title', 'Course title', 255, function ($k) use ($edit) { return $edit[$k] ?? ''; }) ?>
            <?= um_tr_inputs('notes', 'Notes', 255, function ($k) use ($edit) { return $edit[$k] ?? ''; }) ?>
            <div style="grid-column:1/-1;margin-top:-6px;color:#5d6677;font-size:13px">Translations are optional. Empty course titles use the translations of the course from the department curriculum; empty notes are shown in English.</div>
            <div class="um-actions">
                <button class="um-btn" type="submit">
                    <i class="fa-solid fa-floppy-disk"></i> Save
                </button>
                <?php if ($edit): ?>
                    <a class="um-btn ghost" href="exam-schedule.php">Cancel</a>
                <?php endif; ?>
            </div>
        </div>
    </form>
    <datalist id="exCourses">
        <?php foreach ($courses as $c): ?>
            <option value="<?= um_e($c['course_code']) ?>" data-dept="<?= um_e($c['department_id']) ?>" data-title="<?= um_e($c['name_en']) ?>"><?= um_e($c['name_en']) ?></option>
        <?php endforeach; ?>
    </datalist>
</div>

<form method="get" action="exam-schedule.php" class="um-card">
    <div class="um-grid">
        <div>
            <label for="fDept">Department</label>
            <select id="fDept" name="dept">
                <option value="">All</option>
                <?php foreach ($depts as $k => $l): ?>
                    <option value="<?= um_e($k) ?>" <?= $fDept === $k ? 'selected' : '' ?>>
                        <?= um_e($l) ?></option>
                    <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="fSem">Semester</label>
            <select id="fSem" name="sem">
                <option value="0">All</option>
                <?php foreach ($sems as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= $fSem === (int) $s['id'] ? 'selected' : '' ?>>
                        <?= um_e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="um-actions">
            <button class="um-btn ghost" type="submit">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <a class="um-btn ghost" href="exam-schedule.php">Reset</a>
        </div>
    </div>
</form>

<div class="um-table-wrap">
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Time</th>
                <th>Course</th>
                <th>Type</th>
                <th>Department</th>
                <th>Room</th>
                <th>Semester</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?><tr><td colspan="8" class="empty">No exams found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td>
                    <b><?= um_e(date('D, d M Y', strtotime($r['exam_date']))) ?></b>
                </td>
                <td><?= um_e(um_time($r['start_time'])) ?> &ndash; <?= um_e(um_time($r['end_time'])) ?></td>
                <td>
                    <b><?= um_e($r['course_code']) ?></b><br>
                    <span style="color:#5d6677"><?= um_e($r['course_title']) ?></span>
                </td>
                <td>
                    <span class="um-pill"><?= um_e($r['exam_type']) ?></span>
                </td>
                <td><?= um_e($depts[$r['department_id']] ?? strtoupper($r['department_id'])) ?></td>
                <td><?= um_e($r['room'] ?: '-') ?></td>
                <td><?= um_e($sems[(int) $r['semester_id']]['name'] ?? '-') ?></td>
                <td>
                    <div class="um-actions">
                        <a class="um-btn ghost sm" href="exam-schedule.php?edit=<?= (int) $r['id'] ?>"><i class="fa-solid fa-pen"></i></a>
                        <form method="post" action="exam-schedule.php" onsubmit="return confirm('Remove this exam?');">
                            <?= um_csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button class="um-btn danger sm" type="submit">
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

<script>
    (function () {
        var code = document.getElementById('exCode'), title = document.getElementById('exTitle'), dept = document.getElementById('exDept');
        if (!code) return;
        code.addEventListener('change', function () {
            var opts = document.querySelectorAll('#exCourses option');
            for (var i = 0; i < opts.length; i++) {
                if (opts[i].value.toLowerCase() === code.value.trim().toLowerCase() && (!dept.value || opts[i].dataset.dept === dept.value)) {
                    if (!title.value) title.value = opts[i].dataset.title;
                    if (!dept.value) dept.value = opts[i].dataset.dept;
                    break;
                }
            }
        });
    })();
</script>

<?php include __DIR__ . '/partials/um-bottom.php'; ?>
