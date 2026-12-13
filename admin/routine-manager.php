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
$sems = um_semesters($conn);
$faculty = um_q($conn, "SELECT id, name FROM faculty_members WHERE status='active' ORDER BY name");
$facName = [];
foreach ($faculty as $f) {
    $facName[(int) $f['id']] = $f['name'];
}
$courses = um_q($conn, "SELECT department_id, course_code, name_en FROM department_courses ORDER BY department_id, course_code");
$edit = null;

function rm_clash($conn, $day, $start, $end, $semId, $room, $facId, $teacher, $ignoreId)
{
    $sql = "SELECT id, course_code, room, teacher_name, faculty_id FROM class_routine
             WHERE day_of_week=? AND start_time < ? AND end_time > ? AND id<>? AND ((semester_id <=> ?))";
    $rows = um_q($conn, $sql, 'sssii', [$day, $end, $start, $ignoreId, $semId]);
    foreach ($rows as $r) {
        if ($room !== '' && strcasecmp($r['room'], $room) === 0) {
            return "Room $room is already used by {$r['course_code']} at that time.";
        }
        if ($facId && (int) $r['faculty_id'] === $facId) {
            return "This teacher already teaches {$r['course_code']} at that time.";
        }
        if (!$facId && $teacher !== '' && strcasecmp($r['teacher_name'], $teacher) === 0) {
            return "$teacher already teaches {$r['course_code']} at that time.";
        }
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            $id = (int) ($_POST['id'] ?? 0);
            if ($act === 'save') {
                $dept = (string) ($_POST['department_id'] ?? '');
                $semId = (int) ($_POST['semester_id'] ?? 0);
                $code = trim((string) ($_POST['course_code'] ?? ''));
                $title = trim((string) ($_POST['course_title'] ?? ''));
                $facId = (int) ($_POST['faculty_id'] ?? 0);
                $tname = trim((string) ($_POST['teacher_name'] ?? ''));
                $day = (string) ($_POST['day_of_week'] ?? '');
                $start = (string) ($_POST['start_time'] ?? '');
                $end = (string) ($_POST['end_time'] ?? '');
                $room = trim((string) ($_POST['room'] ?? ''));

                if (!isset($depts[$dept])) {
                    um_flash('error', 'Choose a department.');
                } elseif ($semId && !isset($sems[$semId])) {
                    um_flash('error', 'Choose a valid semester.');
                } elseif ($code === '' || mb_strlen($code) > 100 || mb_strlen($title) > 255) {
                    um_flash('error', 'Enter the course code (and a title up to 255 characters).');
                } elseif ($facId && !isset($facName[$facId])) {
                    um_flash('error', 'Choose a valid teacher.');
                } elseif (!isset(UM_DAYS[$day])) {
                    um_flash('error', 'Choose a day.');
                } elseif (!um_valid_time($start) || !um_valid_time($end) || $end <= $start) {
                    um_flash('error', 'Enter a valid start and end time (the end must be after the start).');
                } elseif (mb_strlen($room) > 60 || mb_strlen($tname) > 255) {
                    um_flash('error', 'Room or teacher name is too long.');
                } else {
                    $semVal = $semId ?: null;
                    $facVal = $facId ?: null;
                    $teacher = $facId ? $facName[$facId] : $tname;
                    $trT = um_fill_course_tr($conn, um_tr_post('course_title', 255), $dept, $code); /* empty translations: taken from the department course */
                    $clash = rm_clash($conn, $day, $start, $end, $semVal, $room, $facId, $teacher, $id);
                    if ($clash !== '') {
                        um_flash('error', $clash);
                    } elseif ($id > 0) {
                        um_q(
                            $conn,
                            "UPDATE class_routine SET department_id=?, semester_id=?, course_code=?, course_title=?, faculty_id=?, teacher_name=?, day_of_week=?, start_time=?, end_time=?, room=?, course_title_bn=?, course_title_fr=?, course_title_es=?, course_title_ru=? WHERE id=?",
                            'sississsssssssi',
                            [$dept, $semVal, $code, $title, $facVal, $teacher, $day, $start, $end, $room, $trT['bn'], $trT['fr'], $trT['es'], $trT['ru'], $id]
                        );
                        um_flash('success', 'Class updated.');
                    } else {
                        um_q(
                            $conn,
                            "INSERT INTO class_routine (department_id, semester_id, course_code, course_title, faculty_id, teacher_name, day_of_week, start_time, end_time, room, course_title_bn, course_title_fr, course_title_es, course_title_ru) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                            'sississsssssss',
                            [$dept, $semVal, $code, $title, $facVal, $teacher, $day, $start, $end, $room, $trT['bn'], $trT['fr'], $trT['es'], $trT['ru']]
                        );
                        um_flash('success', 'Class added to the routine.');
                    }
                }
            } elseif ($act === 'delete' && $id > 0) {
                um_q($conn, "DELETE FROM class_routine WHERE id=?", 'i', [$id]);
                um_flash('success', 'Class removed.');
            }
        }
    } catch (Throwable $e) {
        error_log('[routine-manager] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect('routine-manager.php' . (isset($_POST['back']) && preg_match('/^[A-Za-z0-9=&_%.\-]*$/', (string) $_POST['back']) && $_POST['back'] !== '' ? '?' . $_POST['back'] : ''));
}

if (isset($_GET['edit'])) {
    $r = um_q($conn, "SELECT * FROM class_routine WHERE id=? LIMIT 1", 'i', [(int) $_GET['edit']]);
    $edit = $r[0] ?? null;
}

/* list with filters */
$fDept = (string) ($_GET['dept'] ?? '');
$fSem = (int) ($_GET['sem'] ?? 0);
$fFac = (int) ($_GET['teacher'] ?? 0);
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
if ($fFac) {
    $where[] = 'faculty_id=?';
    $types .= 'i';
    $params[] = $fFac;
}
$rows = um_q(
    $conn,
    "SELECT * FROM class_routine" . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(day_of_week,'Sat','Sun','Mon','Tue','Wed','Thu','Fri'), start_time, department_id",
    $types,
    $params
);
$back = http_build_query(array_filter(['dept' => $fDept, 'sem' => $fSem ?: '', 'teacher' => $fFac ?: '']));

$umTitle = 'Class routine & teacher schedule';
$umIcon = 'fa-table-list';
$umSub = 'Add classes with day, time, room and teacher. Clashes of room or teacher are blocked. Filter by teacher to see one teacher\'s schedule. Students see this on the public Academic Schedule page.';
include __DIR__ . '/partials/um-top.php';
$v = function ($k, $d = '') use ($edit) {
    return um_e($edit[$k] ?? $d);
};
?>
<div class="um-card">
  <h2><?= $edit ? 'Edit class' : 'Add a class' ?></h2>
  <form method="post" action="routine-manager.php">
    <?= um_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <input type="hidden" name="back" value="<?= um_e($back) ?>">
    <div class="um-grid">
      <div>
        <label for="rmDept">Department</label>
        <select id="rmDept" name="department_id" required>
          <option value="">Select</option>
          <?php foreach ($depts as $k => $l): ?>
            <option value="<?= um_e($k) ?>" <?= ($edit['department_id'] ?? $fDept) === $k ? 'selected' : '' ?>><?= um_e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="rmSem">Semester</label>
        <select id="rmSem" name="semester_id">
          <option value="0">- none -</option>
          <?php foreach ($sems as $s): ?>
            <option value="<?= (int) $s['id'] ?>" <?= (int) ($edit['semester_id'] ?? $fSem) === (int) $s['id'] ? 'selected' : '' ?>><?= um_e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="rmCode">Course code</label>
        <input id="rmCode" type="text" name="course_code" list="rmCourses" maxlength="100" value="<?= $v('course_code') ?>" required>
      </div>
      <div>
        <label for="rmTitle">Course title</label>
        <input id="rmTitle" type="text" name="course_title" maxlength="255" value="<?= $v('course_title') ?>">
      </div>
      <?= um_tr_inputs('course_title', 'Course title', 255, function ($k) use ($edit) {
          return $edit[$k] ?? '';
      }) ?>
      <div style="grid-column:1/-1;margin-top:-6px;color:#5d6677;font-size:13px">
        Course title in other languages: leave empty to use the translations of the course from the department curriculum. Teacher names are translated from the Faculty Members page.
      </div>
      <div>
        <label for="rmFac">Teacher</label>
        <select id="rmFac" name="faculty_id">
          <option value="0">- other / type below -</option>
          <?php foreach ($faculty as $f): ?>
            <option value="<?= (int) $f['id'] ?>" <?= (int) ($edit['faculty_id'] ?? $fFac) === (int) $f['id'] ? 'selected' : '' ?>><?= um_e($f['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="rmTeacher">Teacher name (if not in list)</label>
        <input id="rmTeacher" type="text" name="teacher_name" maxlength="255" value="<?= !empty($edit) && empty($edit['faculty_id']) ? $v('teacher_name') : '' ?>">
      </div>
      <div>
        <label for="rmDay">Day</label>
        <select id="rmDay" name="day_of_week" required>
          <option value="">Select</option>
          <?php foreach (UM_DAYS as $k => $l): ?>
            <option value="<?= $k ?>" <?= ($edit['day_of_week'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="rmStart">Start</label>
        <input id="rmStart" type="time" name="start_time" value="<?= um_e(substr($edit['start_time'] ?? '', 0, 5)) ?>" required>
      </div>
      <div>
        <label for="rmEnd">End</label>
        <input id="rmEnd" type="time" name="end_time" value="<?= um_e(substr($edit['end_time'] ?? '', 0, 5)) ?>" required>
      </div>
      <div>
        <label for="rmRoom">Room</label>
        <input id="rmRoom" type="text" name="room" maxlength="60" placeholder="Room 301" value="<?= $v('room') ?>">
      </div>
      <div class="um-actions">
        <button class="um-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        <?php if ($edit): ?>
          <a class="um-btn ghost" href="routine-manager.php<?= $back ? '?' . um_e($back) : '' ?>">Cancel</a>
        <?php endif; ?>
      </div>
    </div>
  </form>
  <datalist id="rmCourses">
    <?php foreach ($courses as $c): ?>
      <option value="<?= um_e($c['course_code']) ?>" data-dept="<?= um_e($c['department_id']) ?>" data-title="<?= um_e($c['name_en']) ?>"><?= um_e($c['name_en']) ?></option>
    <?php endforeach; ?>
  </datalist>
</div>

<form method="get" action="routine-manager.php" class="um-card">
  <div class="um-grid">
    <div>
      <label for="fDept">Department</label>
      <select id="fDept" name="dept">
        <option value="">All</option>
        <?php foreach ($depts as $k => $l): ?>
          <option value="<?= um_e($k) ?>" <?= $fDept === $k ? 'selected' : '' ?>><?= um_e($l) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="fSem">Semester</label>
      <select id="fSem" name="sem">
        <option value="0">All</option>
        <?php foreach ($sems as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= $fSem === (int) $s['id'] ? 'selected' : '' ?>><?= um_e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="fTeacher">Teacher</label>
      <select id="fTeacher" name="teacher">
        <option value="0">All</option>
        <?php foreach ($faculty as $f): ?>
          <option value="<?= (int) $f['id'] ?>" <?= $fFac === (int) $f['id'] ? 'selected' : '' ?>><?= um_e($f['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="um-actions">
      <button class="um-btn ghost" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
      <a class="um-btn ghost" href="routine-manager.php">Reset</a>
    </div>
  </div>
</form>

<div class="um-table-wrap">
  <table>
    <thead>
      <tr>
        <th>Day</th>
        <th>Time</th>
        <th>Course</th>
        <th>Department</th>
        <th>Teacher</th>
        <th>Room</th>
        <th>Semester</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr>
          <td colspan="8" class="empty">No classes found.</td>
        </tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><b><?= um_e(UM_DAYS[$r['day_of_week']] ?? $r['day_of_week']) ?></b></td>
          <td><?= um_e(um_time($r['start_time'])) ?> &ndash; <?= um_e(um_time($r['end_time'])) ?></td>
          <td>
            <b><?= um_e($r['course_code']) ?></b><br>
            <span style="color:#5d6677"><?= um_e($r['course_title']) ?></span>
          </td>
          <td><?= um_e($depts[$r['department_id']] ?? strtoupper($r['department_id'])) ?></td>
          <td><?= um_e($r['teacher_name'] ?: '-') ?></td>
          <td><?= um_e($r['room'] ?: '-') ?></td>
          <td><?= um_e($sems[(int) $r['semester_id']]['name'] ?? '-') ?></td>
          <td>
            <div class="um-actions">
              <a class="um-btn ghost sm" href="routine-manager.php?edit=<?= (int) $r['id'] ?><?= $back ? '&' . um_e($back) : '' ?>"><i class="fa-solid fa-pen"></i></a>
              <form method="post" action="routine-manager.php" onsubmit="return confirm('Remove this class?');">
                <?= um_csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="back" value="<?= um_e($back) ?>">
                <button class="um-btn danger sm" type="submit"><i class="fa-solid fa-trash"></i></button>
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
  var code = document.getElementById('rmCode');
  var title = document.getElementById('rmTitle');
  var dept = document.getElementById('rmDept');
  if (!code) return;

  code.addEventListener('change', function () {
    var opts = document.querySelectorAll('#rmCourses option');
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