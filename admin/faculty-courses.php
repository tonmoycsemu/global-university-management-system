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
$faculty = um_q($conn, "SELECT id, name, designation FROM faculty_members WHERE status='active' ORDER BY name");
$facIds = [];
foreach ($faculty as $f) $facIds[(int) $f['id']] = true;
$courses = um_q($conn, "SELECT id, department_id, course_code, name_en
    FROM department_courses
    ORDER BY department_id, course_code");
$courseIds = [];
foreach ($courses as $c) $courseIds[(int) $c['id']] = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            if ($act === 'assign') {
                $fid = (int) ($_POST['faculty_id'] ?? 0);
                $cid = (int) ($_POST['course_id'] ?? 0);
                $sid = (int) ($_POST['semester_id'] ?? 0);
                if (!isset($facIds[$fid]) || !isset($courseIds[$cid])) {
                    um_flash('error', 'Choose a teacher and a course.');
                } elseif ($sid && !isset($sems[$sid])) {
                    um_flash('error', 'Choose a valid semester.');
                } elseif (um_q($conn, "SELECT id FROM faculty_courses WHERE faculty_id=? AND course_id=? LIMIT 1", 'ii', [$fid, $cid])) {
                    um_flash('error', 'This teacher is already assigned to this course.');
                } else {
                    um_q($conn, "INSERT INTO faculty_courses (faculty_id, course_id, semester_id) VALUES (?,?,?)", 'iii', [$fid, $cid, $sid ?: null]);
                    um_flash('success', 'Teacher assigned to the course.');
                }
            } elseif ($act === 'remove') {
                um_q($conn, "DELETE FROM faculty_courses WHERE id=?", 'i', [(int) ($_POST['id'] ?? 0)]);
                um_flash('success', 'Assignment removed.');
            }
        }
    } catch (Throwable $e) {
        error_log('[faculty-courses] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect('faculty-courses.php');
}

$rows = um_q($conn,
    "SELECT fc.id, fc.semester_id, f.name, f.designation, c.course_code, c.name_en, c.department_id
       FROM faculty_courses fc
       JOIN faculty_members f ON f.id = fc.faculty_id
       JOIN department_courses c ON c.id = fc.course_id
      ORDER BY f.name, c.course_code");

$umTitle = 'Faculty ↔ course assignment';
$umIcon  = 'fa-link';
$umSub   = 'Assign teachers to the courses they teach. The class routine can then pick the same teachers.';
include __DIR__ . '/partials/um-top.php';
?>

<div class="um-card">
    <h2>Assign a teacher to a course</h2>
    <form method="post" action="faculty-courses.php">
        <?= um_csrf_field() ?><input type="hidden" name="action" value="assign">
        <div class="um-grid">
            <div>
                <label for="fcF">Teacher</label>
                <select id="fcF" name="faculty_id" required>
                    <option value="">Select</option>
                    <?php foreach ($faculty as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"><?= um_e($f['name']) ?><?= $f['designation'] ? ' - ' . um_e($f['designation']) : '' ?></option>
                            <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="fcC">Course</label>
                <select id="fcC" name="course_id" required>
                    <option value="">Select</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>">
                            <?= um_e(strtoupper($c['department_id'])) ?> &middot; <?= um_e($c['course_code']) ?> &mdash; <?= um_e($c['name_en']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="fcS">Semester (optional)</label>
                <select id="fcS" name="semester_id">
                    <option value="0">- none -</option>
                    <?php foreach ($sems as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= um_e($s['name']) ?></option>
                        <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button class="um-btn" type="submit">
                    <i class="fa-solid fa-link"></i> Assign
                </button>
            </div>
        </div>
    </form>
</div>

<div class="um-table-wrap">
    <table>
        <thead>
            <tr>
                <th>Teacher</th>
                <th>Course</th>
                <th>Department</th>
                <th>Semester</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="5" class="empty">No assignments yet.</td>
                </tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td>
                    <b><?= um_e($r['name']) ?></b><br>
                    <span style="color:#5d6677"><?= um_e($r['designation']) ?></span>
                </td>
                
                <td><b><?= um_e($r['course_code']) ?></b> &mdash; <?= um_e($r['name_en']) ?></td>
                
                <td><?= um_e($depts[$r['department_id']] ?? strtoupper($r['department_id'])) ?></td>
                
                <td>
                    <?= um_e($sems[(int) $r['semester_id']]['name'] ?? '-') ?></td>
                <td>
                    <form method="post" action="faculty-courses.php" onsubmit="return confirm('Remove this assignment?');">
                        <?= um_csrf_field() ?>
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button class="um-btn danger sm" type="submit">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php include __DIR__ . '/partials/um-bottom.php'; ?>
