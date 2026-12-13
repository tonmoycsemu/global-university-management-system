<?php

include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

require_once __DIR__ . '/um-lib.php';
require_once __DIR__ . '/enroll-lib.php';

um_ensure_schema($conn);
en_ensure_schema($conn);

$sems  = um_semesters($conn);
$depts = um_departments($conn);

/* ------------------------------------------------------------------
 * POST handlers: backfill, cancel, sync
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'course-enrollments.php' . (
        ($_POST['back'] ?? '') !== '' && preg_match('/^[A-Za-z0-9=&%_.\-+]*$/', $_POST['back'])
            ? '?' . $_POST['back']
            : ''
    );

    try {
        if (($_POST['action'] ?? '') === 'backfill') {
            if (!um_csrf_ok()) {
                throw new RuntimeException('This page expired. Please try again.');
            }

            $who = trim((string) ($_POST['student_code'] ?? ''));
            $list = $who === '*'
                ? um_q($conn, "SELECT * FROM students WHERE id IN (SELECT DISTINCT student_ref FROM student_results WHERE status='Published') ORDER BY id")
                : um_q($conn, "SELECT * FROM students WHERE student_id=? LIMIT 1", 's', [$who]);

            if (!$list) {
                throw new RuntimeException('No student found with ID "' . $who . '".');
            }

            $n = 0;
            $mode = in_array($_POST['pay_mode'] ?? '', ['auto', 'paid', 'unpaid'], true) ? $_POST['pay_mode'] : 'auto';

            if (($_POST['do'] ?? '') === 'unpay') {
                foreach ($list as $st) {
                    $n += en_unpay_imported($conn, $st);
                }

                um_flash(
                    'success',
                    $n
                        ? $n . ' past semester(s) are now unpaid / due again (only the payments that "Create past records" had added were removed).'
                        : 'No reconstructed payments found for this student.'
                );
            } else {
                foreach ($list as $st) {
                    $n += en_backfill_student($conn, $st, um_admin_name(), $mode);
                }

                um_flash(
                    'success',
                    $n
                        ? $n . ' past semester record(s) created or updated from the published results.'
                        : 'Nothing to change: every published semester already has its enrollment record.'
                );
            }

            um_redirect('course-enrollments.php' . ($who !== '*' ? '?q=' . rawurlencode($who) : ''));
        }

        $en = en_get($conn, (int) ($_POST['id'] ?? 0));

        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } elseif (!$en) {
            um_flash('error', 'Enrollment not found.');
        } elseif (($_POST['action'] ?? '') === 'cancel') {
            en_cancel($conn, $en);
            um_flash('success', 'Enrollment ' . $en['enroll_no'] . ' and its unpaid semester fee were removed.');
        } elseif (($_POST['action'] ?? '') === 'sync') {
            $en = $en['fee_id'] ? en_sync_fee($conn, $en['fee_id']) : $en;
            um_flash('success', 'Status checked: ' . $en['status'] . '.');
        }
    } catch (RuntimeException $e) {
        um_flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('[course-enrollments] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }

    um_redirect($back);
}

/* financial statement of one student (all semesters) */
if (isset($_GET['statement'])) {
    $st = um_q($conn, "SELECT * FROM students WHERE id=?", 'i', [(int) $_GET['statement']]);

    if ($st) {
        require_once dirname(__DIR__) . '/result-api.php';

        try {
            en_send_statement($conn, $st[0], um_admin_name());
        } catch (RuntimeException $e) {
        }
    }

    um_flash('error', 'This student has no enrollment records yet.');
    um_redirect('course-enrollments.php');
}

/* slip download for the admin */
if (isset($_GET['slip'])) {
    $en = en_get($conn, (int) $_GET['slip']);

    if ($en && $en['status'] === 'confirmed') {
        require_once dirname(__DIR__) . '/result-api.php';
        en_send_slip($conn, $en);
    }

    um_flash('error', 'The slip is available for confirmed enrollments only.');
    um_redirect('course-enrollments.php');
}

/* ------------------------------------------------------------------
 * Filters and enrollment list
 * ------------------------------------------------------------------ */
$fSem = (int) ($_GET['sem'] ?? 0);
$fSt  = (string) ($_GET['status'] ?? '');
$q    = trim((string) ($_GET['q'] ?? ''));

$where  = [];
$types  = '';
$params = [];

if ($fSem) {
    $where[] = 'e.semester_id=?';
    $types .= 'i';
    $params[] = $fSem;
}

if (in_array($fSt, ['pending', 'confirmed'], true)) {
    $where[] = 'e.status=?';
    $types .= 's';
    $params[] = $fSt;
}

if ($q !== '') {
    $where[] = '(e.enroll_no LIKE ? OR s.student_id LIKE ? OR s.full_name LIKE ?)';
    $types .= 'sss';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$rows = um_q(
    $conn,
    "SELECT e.*,
            s.student_id AS sid_code,
            s.full_name,
            s.department_id,
            s.program,
            (SELECT COALESCE(SUM(p.amount),0) FROM fee_payments p WHERE p.fee_id=e.fee_id) AS paid,
            (SELECT COUNT(*) FROM course_enrollment_items i WHERE i.enrollment_id=e.id) AS n_courses
       FROM course_enrollments e
       JOIN students s ON s.id=e.student_ref"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY s.full_name, e.semester_no DESC, e.id DESC LIMIT 500",
    $types,
    $params
);

$tot = ['n' => 0, 'confirmed' => 0, 'pending' => 0, 'billed' => 0, 'paid' => 0, 'sch' => 0];

foreach ($rows as $r) {
    $tot['n']++;
    $tot[$r['status']] = ($tot[$r['status']] ?? 0) + 1;
    $tot['billed'] += (float) $r['net_amount'];
    $tot['paid']   += (float) $r['paid'];
    $tot['sch']    += (float) $r['scholarship_amount'];
}

$backQs = http_build_query(array_filter(['sem' => $fSem ?: '', 'status' => $fSt, 'q' => $q]));

/* ------------------------------------------------------------------
 * Page header
 * ------------------------------------------------------------------ */
$umTitle = 'Course enrollments';
$umIcon  = 'fa-book-open-reader';
$umSub   = 'Semester course enrollments made by students. The semester fee is built from the per-credit tuition rates minus the approved scholarship. An enrollment is confirmed automatically when its fee is fully paid; record cash or bank payments in Student Fees.';

include __DIR__ . '/partials/um-top.php';
?>

<!-- Past semester records -->
<form method="post" action="course-enrollments.php" class="um-card">
    <h2><i class="fa-solid fa-clock-rotate-left"></i> Past semester records</h2>
    <p class="um-note" style="margin:-6px 0 12px">For students whose results were entered before this module existed: creates the enrollment and the semester fee (per-credit rates and approved scholarship) for every published semester that has no record yet. "Paid" adds a cleared payment; "unpaid" leaves the semester due. Safe to run again, nothing is duplicated. "Make past records unpaid" removes only the payments added here, never real ones.</p>
    <?= um_csrf_field() ?>
    <input type="hidden" name="action" value="backfill">
    <div class="um-grid">
        <div>
            <label for="ceBf">Student ID (or * for every student with published results)</label>
            <input id="ceBf" type="text" name="student_code" placeholder="UG-2026-001" required>
        </div>
        <div>
            <label for="cePm">Payment of those semesters</label>
            <select id="cePm" name="pay_mode">
                <option value="auto">Automatic: Graduated = paid, others = unpaid (due)</option>
                <option value="unpaid">All unpaid (due)</option>
                <option value="paid">All paid (cleared)</option>
            </select>
        </div>
        <div class="um-actions">
            <button class="um-btn" type="submit" name="do" value="create"><i class="fa-solid fa-wand-magic-sparkles"></i> Create past records</button>
            <button class="um-btn ghost" type="submit" name="do" value="unpay" onclick="return confirm('Remove the payments that Create past records added for this student, so those semesters show as unpaid / due?');"><i class="fa-solid fa-rotate-left"></i> Make past records unpaid</button>
        </div>
    </div>
</form>

<!-- Filters -->
<form method="get" action="course-enrollments.php" class="um-card">
    <div class="um-grid">
        <div>
            <label for="ceQ">Search (enrollment no., student ID or name)</label>
            <input id="ceQ" type="text" name="q" value="<?= um_e($q) ?>" placeholder="NXE-2026-... or UG-2026-001">
        </div>
        <div>
            <label for="ceSem">Semester</label>
            <select id="ceSem" name="sem">
                <option value="0">All semesters</option>
                <?php foreach ($sems as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= $fSem === (int) $s['id'] ? 'selected' : '' ?>><?= um_e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="ceSt">Status</label>
            <select id="ceSt" name="status">
                <option value="">All</option>
                <option value="pending" <?= $fSt === 'pending' ? 'selected' : '' ?>>Unpaid / due</option>
                <option value="confirmed" <?= $fSt === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
            </select>
        </div>
        <div class="um-actions">
            <button class="um-btn" type="submit"><i class="fa-solid fa-filter"></i> Filter</button>
            <?php if ($backQs !== ''): ?>
                <a class="um-btn ghost" href="course-enrollments.php">Clear</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<!-- Totals -->
<div class="um-card">
    <div class="um-grid">
        <div>
            <label>Enrollments</label>
            <b style="font-size:20px"><?= (int) $tot['n'] ?></b>
        </div>
        <div>
            <label>Confirmed</label>
            <b style="font-size:20px;color:#1f7a4d"><?= (int) $tot['confirmed'] ?></b>
        </div>
        <div>
            <label>Unpaid / due</label>
            <b style="font-size:20px;color:#b42318"><?= (int) $tot['pending'] ?></b>
            <span style="color:#b42318">(<?= um_e(en_money($conn, max(0, $tot['billed'] - $tot['paid']))) ?>)</span>
        </div>
        <div>
            <label>Billed / collected</label>
            <b style="font-size:16px"><?= um_e(en_money($conn, $tot['billed'])) ?> / <span style="color:#1f7a4d"><?= um_e(en_money($conn, $tot['paid'])) ?></span></b>
        </div>
        <div>
            <label>Scholarships given</label>
            <b style="font-size:16px"><?= um_e(en_money($conn, $tot['sch'])) ?></b>
        </div>
    </div>
</div>

<!-- Enrollments table -->
<div class="um-table-wrap">
    <table>
        <thead>
            <tr>
                <th>Enrollment</th>
                <th>Student</th>
                <th>Semester</th>
                <th>Courses</th>
                <th>Fee</th>
                <th>Paid</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="8" class="empty">No enrollments found.</td></tr>
            <?php endif; ?>

            <?php foreach ($rows as $r): $due = max(0, (float) $r['net_amount'] - (float) $r['paid']); ?>
                <tr>
                    <td>
                        <b><?= um_e($r['enroll_no']) ?></b><br>
                        <span style="color:#5d6677;font-size:12.5px"><?= um_e(date('d M Y', strtotime($r['created_at']))) ?></span>
                    </td>
                    <td>
                        <b><?= um_e($r['full_name']) ?></b><br>
                        <span style="color:#5d6677"><?= um_e($r['sid_code']) ?> &middot; <?= um_e($depts[$r['department_id']] ?? strtoupper($r['department_id'])) ?></span>
                    </td>
                    <td><?= um_e($sems[(int) $r['semester_id']]['name'] ?? ('Semester ' . $r['semester_no'])) ?></td>
                    <td>
                        <?= (int) $r['n_courses'] ?> &middot; <?= um_e(en_credit($r['total_credits'])) ?> cr
                        <details style="margin-top:4px">
                            <summary style="cursor:pointer;color:#890c25;font-size:12.5px">List</summary>
                            <?php foreach (en_items($conn, $r['id']) as $c): ?>
                                <div style="font-size:12.5px"><?= um_e($c['course_code']) ?> (<?= um_e(en_credit($c['credits'])) ?>)</div>
                            <?php endforeach; ?>
                        </details>
                    </td>
                    <td>
                        <?= um_e(en_money($conn, $r['net_amount'])) ?>
                        <?php if ((int) $r['scholarship_pct'] > 0): ?>
                            <br><span class="um-pill ok"><?= (int) $r['scholarship_pct'] ?>% scholarship</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= um_e(en_money($conn, $r['paid'])) ?>
                        <?php if ($due > 0.004): ?>
                            <br><span style="color:#b42318;font-size:12.5px">due <?= um_e(en_money($conn, $due)) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['status'] === 'confirmed'): ?>
                            <span class="um-pill ok">Paid &middot; confirmed</span>
                        <?php elseif ((float) $r['paid'] > 0): ?>
                            <span class="um-pill warn">Partially paid</span>
                        <?php else: ?>
                            <span class="um-pill bad">Unpaid</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="um-actions">
                            <a class="um-btn ghost sm" href="student-fees.php?student=<?= (int) $r['student_ref'] ?>" title="Open fees"><i class="fa-solid fa-money-bill-wave"></i></a>
                            <a class="um-btn ghost sm" href="course-enrollments.php?statement=<?= (int) $r['student_ref'] ?>" title="Financial statement (all semesters)"><i class="fa-solid fa-file-invoice-dollar"></i></a>
                            <?php if ($r['status'] === 'confirmed'): ?>
                                <a class="um-btn ghost sm" href="course-enrollments.php?slip=<?= (int) $r['id'] ?>" title="Enrollment slip PDF"><i class="fa-solid fa-file-pdf"></i></a>
                            <?php elseif ((float) $r['paid'] <= 0): ?>
                                <form method="post" action="course-enrollments.php" onsubmit="return confirm('Remove this unpaid enrollment and its semester fee?');">
                                    <?= um_csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="back" value="<?= um_e($backQs) ?>">
                                    <button class="um-btn danger sm" type="submit" title="Cancel"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="um-note">Fee rates: Admin &rsaquo; Tuition Fees &rsaquo; Per-credit rate (in-state column). Scholarship %: Admin &rsaquo; Scholarship List (approve with a percentage).</p>

<?php include __DIR__ . '/partials/um-bottom.php'; ?>