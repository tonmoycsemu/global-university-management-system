<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once __DIR__ . '/um-lib.php';
um_ensure_schema($conn);

$STAT = ['upcoming' => 'Upcoming', 'active' => 'Active', 'completed' => 'Completed'];
$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            $id  = (int) ($_POST['id'] ?? 0);
            if ($act === 'save') {
                $name   = trim((string) ($_POST['name'] ?? ''));
                $sess   = trim((string) ($_POST['session_year'] ?? ''));
                $no     = (string) ($_POST['semester_no'] ?? '');
                $start  = (string) ($_POST['start_date'] ?? '');
                $end    = (string) ($_POST['end_date'] ?? '');
                $status = (string) ($_POST['status'] ?? '');
                $noVal  = $no === '' ? null : (int) $no;
                if ($name === '' || mb_strlen($name) > 100) {
                    um_flash('error', 'Enter a semester name, for example "Spring 2027".');
                } elseif (mb_strlen($sess) > 40) {
                    um_flash('error', 'The session is too long.');
                } elseif ($noVal !== null && ($noVal < 1 || $noVal > 12)) {
                    um_flash('error', 'Semester number must be between 1 and 12.');
                } elseif (($start !== '' && !um_valid_date($start)) || ($end !== '' && !um_valid_date($end))) {
                    um_flash('error', 'Enter valid dates.');
                } elseif ($start !== '' && $end !== '' && $end < $start) {
                    um_flash('error', 'The end date cannot be before the start date.');
                } elseif (!isset($STAT[$status])) {
                    um_flash('error', 'Choose a status.');
                } else {
                    $s = $start === '' ? null : $start;
                    $e = $end === '' ? null : $end;
                    if ($id > 0) {
                        um_q($conn, "UPDATE semesters SET name=?, session_year=?, semester_no=?, start_date=?, end_date=?, status=? WHERE id=?",
                             'ssisssi', [$name, $sess, $noVal, $s, $e, $status, $id]);
                        um_flash('success', 'Semester updated.');
                    } else {
                        um_q($conn, "INSERT INTO semesters (name, session_year, semester_no, start_date, end_date, status) VALUES (?,?,?,?,?,?)",
                             'ssisss', [$name, $sess, $noVal, $s, $e, $status]);
                        um_flash('success', 'Semester created.');
                    }
                }
            } elseif ($act === 'delete' && $id > 0) {
                um_q($conn, "UPDATE class_routine SET semester_id=NULL WHERE semester_id=?", 'i', [$id]);
                um_q($conn, "UPDATE exam_schedule SET semester_id=NULL WHERE semester_id=?", 'i', [$id]);
                um_q($conn, "UPDATE student_fees SET semester_id=NULL WHERE semester_id=?", 'i', [$id]);
                um_q($conn, "UPDATE faculty_courses SET semester_id=NULL WHERE semester_id=?", 'i', [$id]);
                um_q($conn, "DELETE FROM semesters WHERE id=?", 'i', [$id]);
                um_flash('success', 'Semester deleted. Routines and exams that used it are kept without a semester.');
            }
        }
    } catch (Throwable $e) {
        error_log('[semesters] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect('semesters.php');
}

if (isset($_GET['edit'])) {
    $r = um_q($conn, "SELECT * FROM semesters WHERE id=? LIMIT 1", 'i', [(int) $_GET['edit']]);
    $edit = $r[0] ?? null;
}

$rows = um_q($conn,
    "SELECT s.*,
            (SELECT COUNT(*) FROM class_routine r WHERE r.semester_id = s.id) AS routines,
            (SELECT COUNT(*) FROM exam_schedule e WHERE e.semester_id = s.id) AS exams,
            (SELECT COUNT(*) FROM student_results sr WHERE sr.semester_no = s.semester_no AND sr.session_year = s.session_year AND sr.status='Published') AS results
       FROM semesters s ORDER BY (s.status='active') DESC, s.start_date DESC, s.id DESC");

$umTitle = 'Semesters';
$umIcon  = 'fa-calendar-days';
$umSub   = 'Create semesters and set their status. Routines, exams and fees are attached to a semester. "Results" counts published results with the same semester number and session.';
include __DIR__ . '/partials/um-top.php';
$v = function ($k, $d = '') use ($edit) { return um_e($edit[$k] ?? $d); };
?>
<div class="um-card">
  <h2><?= $edit ? 'Edit semester' : 'New semester' ?></h2>
  <form method="post" action="semesters.php">
    <?= um_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="um-grid">
      <div>
        <label for="smName">Name</label>
        <input id="smName" type="text" name="name" maxlength="100" placeholder="Spring 2027" value="<?= $v('name') ?>" required>
      </div>
      <div>
        <label for="smSess">Session</label>
        <input id="smSess" type="text" name="session_year" maxlength="40" placeholder="2027" value="<?= $v('session_year') ?>">
      </div>
      <div>
        <label for="smNo">Semester no. (optional)</label>
        <input id="smNo" type="number" name="semester_no" min="1" max="12" value="<?= $v('semester_no') ?>">
      </div>
      <div>
        <label for="smStart">Start date</label>
        <input id="smStart" type="date" name="start_date" value="<?= $v('start_date') ?>">
      </div>
      <div>
        <label for="smEnd">End date</label>
        <input id="smEnd" type="date" name="end_date" value="<?= $v('end_date') ?>">
      </div>
      <div>
        <label for="smStatus">Status</label>
        <select id="smStatus" name="status">
          <?php foreach ($STAT as $k => $l): ?>
            <option value="<?= $k ?>" <?= ($edit['status'] ?? 'upcoming') === $k ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="um-actions">
        <button class="um-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        <?php if ($edit): ?>
          <a class="um-btn ghost" href="semesters.php">Cancel</a>
        <?php endif; ?>
      </div>
    </div>
  </form>
</div>

<div class="um-table-wrap">
  <table>
    <thead>
      <tr>
        <th>Semester</th>
        <th>Dates</th>
        <th>Status</th>
        <th>Routines</th>
        <th>Exams</th>
        <th>Results</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr>
          <td colspan="7" class="empty">No semesters yet. Create the first one above.</td>
        </tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <b><?= um_e($r['name']) ?></b><br>
            <span style="color:#5d6677">
              <?= um_e($r['session_year']) ?><?= $r['semester_no'] ? ' &middot; Semester ' . (int) $r['semester_no'] : '' ?>
            </span>
          </td>
          <td>
            <?= $r['start_date'] ? um_e(date('d M Y', strtotime($r['start_date']))) : '-' ?> &rarr;
            <?= $r['end_date'] ? um_e(date('d M Y', strtotime($r['end_date']))) : '-' ?>
          </td>
          <td>
            <span class="um-pill <?= $r['status'] === 'active' ? 'ok' : ($r['status'] === 'upcoming' ? 'warn' : '') ?>">
              <?= um_e($STAT[$r['status']]) ?>
            </span>
          </td>
          <td><?= (int) $r['routines'] ?></td>
          <td><?= (int) $r['exams'] ?></td>
          <td><?= (int) $r['results'] ?></td>
          <td>
            <div class="um-actions">
              <a class="um-btn ghost sm" href="semesters.php?edit=<?= (int) $r['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
              <form method="post" action="semesters.php" onsubmit="return confirm('Delete this semester?');">
                <?= um_csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="um-btn danger sm" type="submit"><i class="fa-solid fa-trash"></i></button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/partials/um-bottom.php'; ?>
