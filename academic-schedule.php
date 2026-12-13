<?php
require_once __DIR__ . '/um-student-frame.php';

$depts = um_departments($conn);
$sems  = um_semesters($conn);

$allowedNos = array_map(
    'intval',
    array_column(
        um_q($conn, "SELECT DISTINCT semester_no FROM student_results WHERE student_ref=? AND status='Published'", 'i', [(int) $umsfStudent['id']]),
        'semester_no'
    )
);

try {
    require_once __DIR__ . '/admin/enroll-lib.php';
    en_ensure_schema($conn);
    foreach (um_q($conn, "SELECT DISTINCT semester_no FROM course_enrollments WHERE student_ref=? AND status='confirmed'", 'i', [(int) $umsfStudent['id']]) as $ce) {
        $allowedNos[] = (int) $ce['semester_no'];
    }
} catch (Throwable $e) {
    error_log('[academic-schedule] enrollment: ' . $e->getMessage());
}

$allowedNos = array_values(array_unique($allowedNos));
if (!$allowedNos) {
    $allowedNos = [1];
}

$sems = array_filter($sems, function ($sm) use ($allowedNos) {
    return $sm['semester_no'] !== null && in_array((int) $sm['semester_no'], $allowedNos, true);
});

$fDept    = trim((string) ($umsfStudent['department_id'] ?? ''));
$deptName = $fDept !== '' ? nxr_dept_label($fDept, nxr_lang()) : '';
if ($fDept === '') {
    $fDept = '-none-'; 
}

uasort($sems, function ($a, $b) {
    return [(int) $a['semester_no'], (int) $a['id']] <=> [(int) $b['semester_no'], (int) $b['id']];
});

$fSem = (int) ($_GET['sem'] ?? 0);
if (!isset($sems[$fSem])) { 
    $fSem = 0;
    foreach ($sems as $sm) {
        if ($sm['status'] === 'active') {
            $fSem = (int) $sm['id'];
            break;
        }
    }
    if (!$fSem && $sems) {
        $fSem = (int) array_key_last($sems);
    }
}

/* Teacher list */
$faculty = $fDept !== ''
    ? um_q($conn, "SELECT id, name FROM faculty_members WHERE status='active' AND faculty_slug=? ORDER BY name", 's', ['faculty-' . $fDept])
    : um_q($conn, "SELECT id, name FROM faculty_members WHERE status='active' ORDER BY name");

$fFac = (int) ($_GET['teacher'] ?? 0);
if (!in_array($fFac, array_map('intval', array_column($faculty, 'id')), true)) {
    $fFac = 0;
}

/* Which teacher is responsible for which course in this department and semester */
$respons = [];
if ($fDept !== '' && $fSem) {
    $rw = "c.department_id=? AND fc.semester_id=?";
    $rt = 'si';
    $rp = [$fDept, $fSem];

    if ($fFac) {
        $rw .= " AND fc.faculty_id=?";
        $rt .= 'i';
        $rp[] = $fFac;
    }

    $respons = um_q(
        $conn,
        "SELECT c.id AS course_id, c.course_code, c.name_en, f.id AS fid, f.name AS teacher, f.designation
         FROM faculty_courses fc
         JOIN department_courses c ON c.id=fc.course_id
         JOIN faculty_members f ON f.id=fc.faculty_id
         WHERE $rw
         ORDER BY c.course_code",
        $rt,
        $rp
    );
}

$tab = (($_GET['tab'] ?? '') === 'exams') ? 'exams' : 'routine';

$where  = [];
$types  = '';
$params = [];

if ($fDept !== '') {
    $where[]  = 'department_id=?';
    $types   .= 's';
    $params[] = $fDept;
}
if ($fSem) {
    $where[]  = 'semester_id=?';
    $types   .= 'i';
    $params[] = $fSem;
}

$routine = [];
$exams   = [];

if (!$sems) {
    // No semesters available
} elseif ($tab === 'routine') {
    $w = $where;
    $t = $types;
    $p = $params;

    if ($fFac) {
        $w[]  = 'faculty_id=?';
        $t   .= 'i';
        $p[]  = $fFac;
    }

    $routine = um_q(
        $conn,
        "SELECT * FROM class_routine" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY FIELD(day_of_week,'Sat','Sun','Mon','Tue','Wed','Thu','Fri'), start_time",
        $t,
        $p
    );
} else {
    $exams = um_q(
        $conn,
        "SELECT * FROM exam_schedule" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY exam_date, start_time",
        $types,
        $params
    );
}

$byDay = [];
foreach ($routine as $r) {
    $byDay[$r['day_of_week']][] = $r;
}

umsf_top(nxr_t('sch_title', 'Routine & exams'), 'student-schedule');

$qs = function ($extra) use ($fDept, $fSem, $fFac) {
    return '?' . http_build_query(array_merge(['dept' => $fDept, 'sem' => $fSem, 'teacher' => $fFac ?: ''], $extra));
};
?>

<p class="sub"><?= um_e(nxr_t('sch_sub', 'Class routine, teacher schedule and exam dates. Your department is set from your account; choose a semester to see its schedule. You can see the semesters your results have been entered for.')) ?></p>

<?php if (!$sems): ?>
  <div class="card empty"><?= um_e(nxr_t('sch_no_sem', 'No semester has been added yet. Please check again later.')) ?></div>
<?php endif; ?>

<div style="display:flex;gap:8px;margin-bottom:16px">
  <a class="btn <?= $tab === 'routine' ? '' : 'ghost' ?>" href="academic-schedule.php<?= um_e($qs(['tab' => 'routine'])) ?>"><?= um_e(nxr_t('sch_tab_routine', 'Class routine')) ?></a>
  <a class="btn <?= $tab === 'exams' ? '' : 'ghost' ?>" href="academic-schedule.php<?= um_e($qs(['tab' => 'exams'])) ?>"><?= um_e(nxr_t('sch_tab_exams', 'Exam schedule')) ?></a>
</div>

<form method="get" action="academic-schedule.php" class="card">
  <input type="hidden" name="tab" value="<?= um_e($tab) ?>">
  <div class="grid" style="align-items:end">
    <div>
      <label for="asD"><?= um_e(nxr_t('lbl_department', 'Department')) ?></label>
      <input id="asD" type="text" readonly tabindex="-1" value="<?= um_e($deptName ?: nxr_t('not_set', 'Not set')) ?>" title="<?= um_e($deptName ?: nxr_t('not_set', 'Not set')) ?>"
        style="width:100%;box-sizing:border-box;background:#f6f7f9;font-weight:600;cursor:default;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
    </div>

    <div>
      <label for="asS"><?= um_e(nxr_t('lbl_semester', 'Semester')) ?></label>
      <select id="asS" name="sem" onchange="this.form.submit();">
        <?php if (!$sems): ?>
          <option value="0"><?= um_e(nxr_t('sch_no_sem_opt', 'No semester yet')) ?></option>
        <?php endif; ?>
        <?php foreach ($sems as $sm): ?>
          <option value="<?= (int) $sm['id'] ?>" <?= $fSem === (int) $sm['id'] ? 'selected' : '' ?>><?= um_e(nxr_sem_name($sm['name'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php if ($tab === 'routine'): ?>
      <div>
        <label for="asT"><?= um_e(nxr_t('sch_teacher', 'Teacher')) ?></label>
        <select id="asT" name="teacher" onchange="this.form.submit();">
          <option value="0"><?= um_e(nxr_t('sch_all_teachers', 'All teachers')) ?></option>
          <?php foreach ($faculty as $f): ?>
            <option value="<?= (int) $f['id'] ?>" <?= $fFac === (int) $f['id'] ? 'selected' : '' ?>><?= um_e(nxr_faculty((int) $f['id'], 'name', $f['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div>
      <button class="btn" type="submit"><?= um_e(nxr_t('sch_show', 'Show')) ?></button>
    </div>
  </div>
</form>

<?php if ($tab === 'routine'): ?>
  <?php if ($respons): ?>
    <h2 style="font-size:18px;margin:0 0 10px"><?= um_e(nxr_t('sch_courses_teachers', 'Courses and teachers')) ?></h2>
    <div class="wrap">
      <table>
        <thead>
          <tr>
            <th><?= um_e(nxr_t('th_course', 'Course')) ?></th>
            <th><?= um_e(nxr_t('sch_teacher', 'Teacher')) ?></th>
            <th><?= um_e(nxr_t('sch_designation', 'Designation')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($respons as $rs): ?>
            <tr>
              <td><b><?= um_e($rs['course_code']) ?></b> &mdash; <?= um_e(nxr_course_title_by_id((int) $rs['course_id'], $rs['name_en'])) ?></td>
              <td><?= um_e(nxr_faculty((int) $rs['fid'], 'name', $rs['teacher'])) ?></td>
              <td><?= um_e(nxr_faculty((int) $rs['fid'], 'designation', $rs['designation'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($byDay): ?>
    <h2 style="font-size:18px;margin:0 0 10px"><?= um_e(nxr_t('sch_weekly', 'Weekly class routine')) ?></h2>
  <?php endif; ?>

  <?php if (!$byDay): ?>
    <div class="card empty"><?= um_e(nxr_t('sch_no_classes', 'No classes found for this selection.')) ?></div>
  <?php endif; ?>

  <?php foreach (UM_DAYS as $k => $label): if (empty($byDay[$k])) continue; ?>
    <div class="wrap">
      <table>
        <thead>
          <tr>
            <th colspan="5" style="background:#fff;color:var(--ink);font-size:14px"><?= um_e(nxr_t('day_' . strtolower($k), $label)) ?></th>
          </tr>
          <tr>
            <th><?= um_e(nxr_t('th_time', 'Time')) ?></th>
            <th><?= um_e(nxr_t('th_course', 'Course')) ?></th>
            <th><?= um_e(nxr_t('sch_teacher', 'Teacher')) ?></th>
            <th><?= um_e(nxr_t('th_room', 'Room')) ?></th>
            <th><?= um_e(nxr_t('lbl_department', 'Department')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($byDay[$k] as $r): ?>
            <tr>
              <td><b><?= um_e(nxr_time($r['start_time'])) ?> &ndash; <?= um_e(nxr_time($r['end_time'])) ?></b></td>
              <td><b><?= um_e($r['course_code']) ?></b><br><span style="color:var(--slate)"><?= um_e(nxr_row_course_title($r)) ?></span></td>
              <td><?= um_e($r['teacher_name'] !== '' || $r['faculty_id'] ? nxr_faculty((int) $r['faculty_id'], 'name', $r['teacher_name']) : '-') ?></td>
              <td><?= um_e($r['room'] !== '' ? nxr_room($r['room']) : '-') ?></td>
              <td><?= um_e(nxr_dept_label($r['department_id'], nxr_lang())) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endforeach; ?>

<?php else: ?>
  <div class="wrap">
    <table>
      <thead>
        <tr>
          <th><?= um_e(nxr_t('th_date', 'Date')) ?></th>
          <th><?= um_e(nxr_t('th_time', 'Time')) ?></th>
          <th><?= um_e(nxr_t('th_course', 'Course')) ?></th>
          <th><?= um_e(nxr_t('th_type', 'Type')) ?></th>
          <th><?= um_e(nxr_t('th_room', 'Room')) ?></th>
          <th><?= um_e(nxr_t('th_notes', 'Notes')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$exams): ?>
          <tr>
            <td colspan="6" class="empty"><?= um_e(nxr_t('sch_no_exams', 'No exams scheduled for this selection.')) ?></td>
          </tr>
        <?php endif; ?>
        <?php foreach ($exams as $e):
          $exNote = trim((string) ($e['notes_' . nxr_lang()] ?? '')) !== '' ? $e['notes_' . nxr_lang()] : $e['notes']; ?>
          <tr>
            <td><b><?= um_e(nxr_date($e['exam_date'], true)) ?></b></td>
            <td><?= um_e(nxr_time($e['start_time'])) ?> &ndash; <?= um_e(nxr_time($e['end_time'])) ?></td>
            <td><b><?= um_e($e['course_code']) ?></b><br><span style="color:var(--slate)"><?= um_e(nxr_row_course_title($e)) ?></span></td>
            <td><span class="pill"><?= um_e(nxr_t('exam_' . strtolower($e['exam_type']), $e['exam_type'])) ?></span></td>
            <td><?= um_e($e['room'] !== '' ? nxr_room($e['room']) : '-') ?></td>
            <td><?= um_e($exNote ?: '-') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php umsf_bottom();