<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once __DIR__ . '/um-lib.php';
require_once __DIR__ . '/enroll-lib.php';
um_ensure_schema($conn);
en_ensure_schema($conn);

$sems = um_semesters($conn);
$METHODS = ['cash' => 'Cash', 'bank' => 'Bank transfer', 'card' => 'Card (POS)'];
$METHOD_LABELS = $METHODS + ['mobile' => 'Mobile banking', 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'credit' => 'Credit card', 'debit' => 'Debit card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket'];
$studentId = (int) ($_GET['student'] ?? $_POST['student'] ?? 0);

function sf_student($conn, $id)
{
    $r = um_q($conn, "SELECT id, student_id, full_name, department_id, program, level, batch, email FROM students WHERE id=? LIMIT 1", 'i', [$id]);
    return $r[0] ?? null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'student-fees.php' . ($studentId ? '?student=' . $studentId : '');
    try {
        $student = $studentId ? sf_student($conn, $studentId) : null;
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } elseif (!$student) {
            um_flash('error', 'Choose a student first.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            if ($act === 'add_fee') {
                $title  = trim((string) ($_POST['title'] ?? ''));
                $amount = round((float) ($_POST['amount'] ?? 0), 2);
                $due    = (string) ($_POST['due_date'] ?? '');
                $semId  = (int) ($_POST['semester_id'] ?? 0);
                if ($title === '' || mb_strlen($title) > 150) {
                    um_flash('error', 'Enter the fee title, for example "Tuition fee, Semester 3".');
                } elseif ($amount <= 0 || $amount > 9999999) {
                    um_flash('error', 'Enter a valid amount.');
                } elseif ($due !== '' && !um_valid_date($due)) {
                    um_flash('error', 'Enter a valid due date.');
                } elseif ($semId && !isset($sems[$semId])) {
                    um_flash('error', 'Choose a valid semester.');
                } else {
                    $trF = um_tr_post('title', 150);
                    um_q($conn, "INSERT INTO student_fees (student_ref, semester_id, title, amount, due_date, created_by, title_bn, title_fr, title_es, title_ru) VALUES (?,?,?,?,?,?,?,?,?,?)",
                         'iisdssssss', [$studentId, $semId ?: null, $title, $amount, $due === '' ? null : $due, um_admin_name(), $trF['bn'], $trF['fr'], $trF['es'], $trF['ru']]);
                    um_flash('success', 'Fee added.');
                }
            } elseif ($act === 'pay') {
                $feeId  = (int) ($_POST['fee_id'] ?? 0);
                $amount = round((float) ($_POST['amount'] ?? 0), 2);
                $method = (string) ($_POST['method'] ?? '');
                $note   = trim((string) ($_POST['note'] ?? ''));
                if (!isset($METHODS[$method]) || mb_strlen($note) > 255) {
                    um_flash('error', 'Choose a payment method.');
                } else {
                    mysqli_begin_transaction($conn);
                    try {
                        $fee = um_q($conn, "SELECT id, amount FROM student_fees WHERE id=? AND student_ref=? FOR UPDATE", 'ii', [$feeId, $studentId]);
                        if (!$fee) {
                            um_flash('error', 'Fee not found.');
                        } else {
                            $paid = (float) um_q($conn, "SELECT COALESCE(SUM(amount),0) s FROM fee_payments WHERE fee_id=?", 'i', [$feeId])[0]['s'];
                            $due  = round((float) $fee[0]['amount'] - $paid, 2);
                            if ($amount <= 0) {
                                um_flash('error', 'Enter a valid amount.');
                            } elseif ($amount > $due + 0.004) {
                                um_flash('error', 'The amount is more than the due amount (' . en_money($conn, $due) . ').');
                            } else {
                                $ref = 'RCP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                                um_q($conn, "INSERT INTO fee_payments (fee_id, student_ref, amount, method, txn_ref, received_by, note, paid_at) VALUES (?,?,?,?,?,?,?,NOW())",
                                     'iidssss', [$feeId, $studentId, $amount, $method, $ref, um_admin_name(), $note]);
                                $en = en_sync_fee($conn, $feeId);
                                um_flash('success', 'Payment recorded. Receipt ' . $ref . ($en && $en['status'] === 'confirmed' ? '. Course enrollment ' . $en['enroll_no'] . ' is now confirmed.' : ''));
                            }
                        }
                        mysqli_commit($conn);
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        throw $e;
                    }
                }
            } elseif ($act === 'delete_fee') {
                $delId = (int) ($_POST['fee_id'] ?? 0);
                if (um_q($conn, "SELECT id FROM student_fees WHERE id=? AND student_ref=?", 'ii', [$delId, $studentId])) {
                    en_fee_deleted($conn, $delId);
                    um_q($conn, "DELETE FROM student_fees WHERE id=? AND student_ref=?", 'ii', [$delId, $studentId]);
                }
                um_flash('success', 'Fee and its payments deleted (and the course enrollment of this fee, if any).');
            } elseif ($act === 'delete_payment') {
                $pm = um_q($conn, "SELECT fee_id FROM fee_payments WHERE id=? AND student_ref=?", 'ii', [(int) ($_POST['payment_id'] ?? 0), $studentId]);
                um_q($conn, "DELETE FROM fee_payments WHERE id=? AND student_ref=?", 'ii', [(int) ($_POST['payment_id'] ?? 0), $studentId]);
                if ($pm) en_sync_fee($conn, (int) $pm[0]['fee_id']);
                um_flash('success', 'Payment removed.');
            }
        }
    } catch (Throwable $e) {
        error_log('[student-fees] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect($back);
}

$q = trim((string) ($_GET['q'] ?? ''));
$student = $studentId ? sf_student($conn, $studentId) : null;
$found = [];
if (!$student && $q !== '') {
    $like = '%' . $q . '%';
    $found = um_q($conn, "SELECT id, student_id, full_name, department_id, batch FROM students WHERE student_id LIKE ? OR full_name LIKE ? OR email LIKE ? ORDER BY full_name LIMIT 30", 'sss', [$like, $like, $like]);
}

$depts = um_departments($conn);
$fees = $student ? um_student_fees($conn, $student['id']) : [];
$pays = $student ? um_q($conn, "SELECT p.*, f.title FROM fee_payments p JOIN student_fees f ON f.id = p.fee_id WHERE p.student_ref=? ORDER BY p.paid_at DESC, p.id DESC", 'i', [$student['id']]) : [];
$totBilled = $totPaid = 0;
foreach ($fees as $f) { $totBilled += (float) $f['amount']; $totPaid += (float) $f['paid']; }

$overview = [];
if (!$student) {
    $overview = um_q($conn,
        "SELECT s.id, s.student_id, s.full_name, s.department_id,
                SUM(f.amount) AS billed, COALESCE(SUM(pp.paid),0) AS paid
           FROM student_fees f JOIN students s ON s.id = f.student_ref
           LEFT JOIN (SELECT fee_id, SUM(amount) AS paid FROM fee_payments GROUP BY fee_id) pp ON pp.fee_id = f.id
          GROUP BY s.id, s.student_id, s.full_name, s.department_id
         HAVING SUM(f.amount) - COALESCE(SUM(pp.paid),0) > 0.004
          ORDER BY SUM(f.amount) - COALESCE(SUM(pp.paid),0) DESC LIMIT 25");
}

$umTitle = 'Student fees & payments';
$umIcon  = 'fa-money-bill-wave';
$umSub   = 'Add a fee for a student, record payments, and see paid and due amounts. Students see the same numbers (and can pay online) on their Fees page.';
include __DIR__ . '/partials/um-top.php';
?>
<form method="get" action="student-fees.php" class="um-card">
  <div class="um-grid">
    <div style="grid-column:span 2"><label for="sfQ">Find a student (ID, name or e-mail)</label><input id="sfQ" type="text" name="q" value="<?= um_e($q) ?>" placeholder="UG-2026-001" autofocus></div>
    <div class="um-actions"><button class="um-btn" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
      <?php if ($student || $q !== ''): ?><a class="um-btn ghost" href="student-fees.php">Clear</a><?php endif; ?></div>
  </div>
</form>

<?php if ($found): ?>
<div class="um-table-wrap" style="margin-bottom:22px"><table>
  <thead><tr><th>Student ID</th><th>Name</th><th>Department</th><th>Batch</th><th></th></tr></thead><tbody>
  <?php foreach ($found as $s): ?><tr>
    <td><b><?= um_e($s['student_id']) ?></b></td><td><?= um_e($s['full_name']) ?></td>
    <td><?= um_e($depts[$s['department_id']] ?? strtoupper($s['department_id'])) ?></td><td><?= um_e($s['batch']) ?></td>
    <td><a class="um-btn sm" href="student-fees.php?student=<?= (int) $s['id'] ?>">Open fees</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php elseif (!$student && $q !== ''): ?>
<div class="um-card empty">No student matches "<?= um_e($q) ?>".</div>
<?php endif; ?>

<?php if (!$student && $q === ''): ?>
  <h2 style="font-size:17px;margin:0 0 12px">Students with an unpaid balance</h2>
  <div class="um-table-wrap"><table>
    <thead><tr><th>Student</th><th>Department</th><th>Billed</th><th>Paid</th><th>Due</th><th></th></tr></thead><tbody>
    <?php if (!$overview): ?><tr><td colspan="6" class="empty">No unpaid fees. Search for a student above to add a fee.</td></tr><?php endif; ?>
    <?php foreach ($overview as $o): ?><tr>
      <td><b><?= um_e($o['full_name']) ?></b><br><span style="color:#5d6677"><?= um_e($o['student_id']) ?></span></td>
      <td><?= um_e($depts[$o['department_id']] ?? strtoupper($o['department_id'])) ?></td>
      <td><?= en_money($conn, $o['billed']) ?></td><td><?= en_money($conn, $o['paid']) ?></td>
      <td><b style="color:#b42318"><?= en_money($conn, $o['billed'] - $o['paid']) ?></b></td>
      <td><a class="um-btn ghost sm" href="student-fees.php?student=<?= (int) $o['id'] ?>">Open</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
<?php endif; ?>

<?php if ($student): ?>
<div class="um-card">
  <h2><?= um_e($student['full_name']) ?> <span class="um-pill"><?= um_e($student['student_id']) ?></span></h2>
  <div class="um-grid">
    <div><label>Department</label><?= um_e($depts[$student['department_id']] ?? strtoupper($student['department_id'])) ?></div>
    <div><label>Total billed</label><b><?= en_money($conn, $totBilled) ?></b></div>
    <div><label>Total paid</label><b style="color:#1f7a4d"><?= en_money($conn, $totPaid) ?></b></div>
    <div><label>Total due</label><b style="color:#b42318"><?= en_money($conn, $totBilled - $totPaid) ?></b></div>
  </div>
</div>

<div class="um-card">
  <h2>Add a fee</h2>
  <form method="post" action="student-fees.php?student=<?= (int) $student['id'] ?>">
    <?= um_csrf_field() ?><input type="hidden" name="action" value="add_fee"><input type="hidden" name="student" value="<?= (int) $student['id'] ?>">
    <div class="um-grid">
      <div style="grid-column:span 2"><label for="afTitle">Title</label><input id="afTitle" type="text" name="title" maxlength="150" placeholder="Tuition fee, Semester 3" required></div>
      <?= um_tr_inputs('title', 'Title', 150, function ($k) { return ''; }) ?>
      <div style="grid-column:1/-1;margin-top:-6px;color:#5d6677;font-size:13px">Title in other languages is optional; students who use another language see the English title when it is empty. Semester fees made by course enrollment are translated automatically.</div>
      <div><label for="afAmt">Amount</label><input id="afAmt" type="number" name="amount" min="0.01" max="9999999" step="0.01" required></div>
      <div><label for="afDue">Due date</label><input id="afDue" type="date" name="due_date"></div>
      <div><label for="afSem">Semester</label><select id="afSem" name="semester_id"><option value="0">- none -</option>
        <?php foreach ($sems as $s): ?><option value="<?= (int) $s['id'] ?>"><?= um_e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div><button class="um-btn" type="submit"><i class="fa-solid fa-plus"></i> Add fee</button></div>
    </div>
  </form>
</div>

<div class="um-table-wrap" style="margin-bottom:22px">
  <table>
    <thead><tr><th>Fee</th><th>Due date</th><th>Amount</th><th>Paid</th><th>Due</th><th>Status</th><th>Record payment</th></tr></thead>
    <tbody>
    <?php if (!$fees): ?><tr><td colspan="7" class="empty">No fees for this student yet.</td></tr><?php endif; ?>
    <?php foreach ($fees as $f):
        $due = round((float) $f['amount'] - (float) $f['paid'], 2); $st = um_fee_status((float) $f['amount'], (float) $f['paid']); ?>
      <tr>
        <td><b><?= um_e($f['title']) ?></b><br><span style="color:#5d6677"><?= um_e($f['invoice_no'] ?: ('#' . (int) $f['id'])) ?></span>
          <?php $fEn = en_by_fee($conn, $f['id']); if ($fEn): ?><br><a class="um-pill" href="course-enrollments.php?q=<?= um_e($fEn['enroll_no']) ?>" style="<?= $fEn['status'] === 'confirmed' ? 'background:#e9f7ef;color:#1f7a4d' : 'background:#fdf3e1;color:#a15c07' ?>">Enrollment <?= um_e($fEn['status']) ?></a><?php endif; ?></td>
        <td><?= $f['due_date'] ? um_e(date('d M Y', strtotime($f['due_date']))) : '-' ?></td>
        <td><?= en_money($conn, $f['amount']) ?></td><td><?= en_money($conn, $f['paid']) ?></td>
        <td><b><?= en_money($conn, max(0, $due)) ?></b></td>
        <td><span class="um-pill <?= $st === 'Paid' ? 'ok' : ($st === 'Partial' ? 'warn' : 'bad') ?>"><?= $st ?></span></td>
        <td>
          <?php if ($due > 0.004): ?>
          <form method="post" action="student-fees.php?student=<?= (int) $student['id'] ?>" class="um-actions">
            <?= um_csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="student" value="<?= (int) $student['id'] ?>"><input type="hidden" name="fee_id" value="<?= (int) $f['id'] ?>">
            <input type="number" name="amount" min="0.01" max="<?= um_e($due) ?>" step="0.01" value="<?= um_e($due) ?>" style="width:110px;height:34px" aria-label="Amount" required>
            <select name="method" style="width:auto;height:34px" aria-label="Method"><?php foreach ($METHODS as $k => $l): ?><option value="<?= $k ?>"><?= um_e($l) ?></option><?php endforeach; ?></select>
            <button class="um-btn sm" type="submit">Pay</button>
          </form>
          <?php endif; ?>
          <form method="post" action="student-fees.php?student=<?= (int) $student['id'] ?>" onsubmit="return confirm('Delete this fee and all its payments?');" style="margin-top:6px">
            <?= um_csrf_field() ?><input type="hidden" name="action" value="delete_fee"><input type="hidden" name="student" value="<?= (int) $student['id'] ?>"><input type="hidden" name="fee_id" value="<?= (int) $f['id'] ?>">
            <button class="um-btn danger sm" type="submit"><i class="fa-solid fa-trash"></i> Delete fee</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<h2 style="font-size:17px;margin:0 0 12px">Payment history</h2>
<div class="um-table-wrap">
  <table>
    <thead><tr><th>Date</th><th>Receipt</th><th>Fee</th><th>Method</th><th>Amount</th><th>Received by</th><th></th></tr></thead>
    <tbody>
    <?php if (!$pays): ?><tr><td colspan="7" class="empty">No payments yet.</td></tr><?php endif; ?>
    <?php foreach ($pays as $p): ?>
      <tr>
        <td><?= um_e(date('d M Y, g:i A', strtotime($p['paid_at']))) ?></td>
        <td><b><?= um_e($p['txn_ref']) ?></b></td><td><?= um_e($p['title']) ?></td>
        <td><?= um_e(($METHOD_LABELS[$p['method']] ?? ucfirst($p['method'])) . ($p['card_last4'] ? ' ••' . $p['card_last4'] : '')) ?></td>
        <td><b><?= en_money($conn, $p['amount']) ?></b></td><td><?= um_e($p['received_by']) ?></td>
        <td><form method="post" action="student-fees.php?student=<?= (int) $student['id'] ?>" onsubmit="return confirm('Remove this payment record?');">
          <?= um_csrf_field() ?><input type="hidden" name="action" value="delete_payment"><input type="hidden" name="student" value="<?= (int) $student['id'] ?>"><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
          <button class="um-btn danger sm" type="submit"><i class="fa-solid fa-trash"></i></button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php include __DIR__ . '/partials/um-bottom.php'; ?>
