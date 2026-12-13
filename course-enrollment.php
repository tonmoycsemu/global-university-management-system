<?php

require_once __DIR__ . '/um-student-frame.php';
require_once __DIR__ . '/admin/enroll-lib.php';
en_ensure_schema($conn);

$stu = $umsfStudent;
$sid = (int) $stu['id'];
$blocked = en_blocked_reason($stu);
$nextNo = en_next_no($conn, $sid);
$sem = en_open_semester($conn, $nextNo);
$courses = ($sem && !$blocked) ? en_curriculum($conn, $stu, $nextNo) : [];
$en = $sem ? en_find($conn, $sid, (int) $sem['id']) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $act = (string) ($_POST['action'] ?? '');
        if (!um_csrf_ok()) {
            um_flash('error', nxr_t('err_expired', 'This page expired. Please try again.'));
        } elseif ($blocked || !$sem) {
            um_flash('error', $blocked ?: nxr_t('en_flash_closed', 'Enrollment is not open for your next semester yet.'));
        } elseif ($act === 'save') {
            $ids = array_map('intval', (array) ($_POST['courses'] ?? []));
            $en = en_save($conn, $stu, $sem, $ids, 'student');
            um_flash('success', nxr_tf('en_flash_saved', 'Courses saved. Pay the semester fee of {amount} to confirm your enrollment.', ['amount' => en_money($conn, $en['net_amount'])]));
        } elseif ($act === 'cancel' && $en) {
            en_cancel($conn, $en);
            um_flash('success', nxr_t('en_flash_cancelled', 'Your enrollment request was cancelled.'));
        }
    } catch (RuntimeException $e) {
        um_flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('[course-enrollment] ' . $e->getMessage());
        um_flash('error', nxr_t('err_generic', 'Something went wrong. Please try again.'));
    }
    um_redirect('course-enrollment.php');
}

try { en_apply_scholarship($conn, $stu); } catch (Throwable $e) { error_log('[course-enrollment] scholarship: ' . $e->getMessage()); }
if ($en) $en = en_refresh($conn, $stu, en_get($conn, $en['id']) ?: $en);
$editing = !$en || (isset($_GET['edit']) && $en['status'] === 'pending' && en_paid($conn, $en['fee_id']) <= 0);
$quote = ($sem && !$blocked) ? en_quote($conn, $stu, $sem, 1) : null;   /* per-credit numbers for the live total */
$chosen = $en ? array_map('intval', array_column(en_items($conn, $en['id']), 'course_id')) : array_map('intval', array_column($courses, 'course_id'));
$paid = $en && $en['fee_id'] ? en_paid($conn, $en['fee_id']) : 0;
$lines = $en && $en['fee_id'] ? en_fee_items($conn, $en['fee_id']) : [];
$history = um_q($conn, "SELECT e.*, s.name AS semester_name FROM course_enrollments e LEFT JOIN semesters s ON s.id=e.semester_id
                         WHERE e.student_ref=? ORDER BY e.semester_no DESC, e.id DESC", 'i', [$sid]);
$sch = en_scholarship($conn, $stu);
$cur = en_currency($conn);

umsf_top(nxr_t('en_title', 'Course enrollment'), 'student-enrollment');
?>
<style>
.um-s .en-steps {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  margin: 0 0 20px;
  padding: 0;
  list-style: none;
}

.um-s .en-steps li {
  flex: 1;
  min-width: 170px;
  display: flex;
  gap: 10px;
  align-items: center;
  background: #fff;
  border: 1px solid var(--rule);
  border-radius: 12px;
  padding: 12px 14px;
  font-weight: 600;
  color: var(--slate);
}

.um-s .en-steps b {
  display: inline-flex;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  align-items: center;
  justify-content: center;
  background: #eef0f4;
  color: var(--slate);
  flex: none;
}

.um-s .en-steps li.done {
  color: var(--ok);
}

.um-s .en-steps li.done b {
  background: var(--ok);
  color: #fff;
}

.um-s .en-steps li.now {
  color: var(--maroon);
  border-color: var(--maroon);
}

.um-s .en-steps li.now b {
  background: var(--maroon);
  color: #fff;
}

.um-s .en-head {
  display: flex;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;
  align-items: center;
}

.um-s .en-head h2 {
  font-size: 20px;
  margin: 0;
}

.um-s .en-cb {
  width: 18px;
  height: 18px;
  accent-color: var(--maroon);
}

.um-s .en-total {
  position: sticky;
  bottom: 12px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  background: #1c2230;
  color: #fff;
  border-radius: 14px;
  padding: 16px 20px;
  margin: 0 0 20px;
}

.um-s .en-total .k {
  color: #c9cfdb;
}

.um-s .en-total .v {
  color: #fff;
  font-size: 22px;
}

.um-s .en-lines td {
  padding: 8px 14px;
}

.um-s .en-lines .disc td {
  color: var(--ok);
}

.um-s .en-lines .tot td {
  font-weight: 800;
  border-top: 2px solid var(--rule);
}

.um-s .en-note {
  background: #f3f6fb;
  border: 1px solid var(--rule);
  border-radius: 12px;
  padding: 12px 16px;
  color: var(--slate);
  margin: 0 0 20px;
  font-size: 14px;
}

.um-s .en-ok {
  background: #e9f7ef;
  border-color: #bfe5cf;
  color: var(--ok);
}

.um-s .en-row {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}
</style>

<p class="sub"><?= um_e(nxr_t('en_sub', 'Choose your courses for the next semester and pay the semester fee. Your enrollment is confirmed as soon as the fee is paid in full, and you can then download your Enrollment Slip with a QR code.')) ?></p>

<?php if ($blocked): ?>
  <div class="card empty"><?= um_e($blocked) ?></div>
<?php elseif (!$sem): ?>
  <div class="card empty"><?= um_e(nxr_tf('en_not_open', 'Enrollment for Semester {n} is not open yet. It opens when the registrar adds the semester. Please check again later.', ['n' => (int) $nextNo])) ?></div>
<?php else:
  $step = !$en ? 1 : ($en['status'] === 'confirmed' ? 3 : 2); ?>
  <ol class="en-steps">
    <li class="<?= $step > 1 ? 'done' : 'now' ?>">
      <b><?= $step > 1 ? '&#10003;' : '1' ?></b> <?= um_e(nxr_t('en_step1', 'Choose courses')) ?>
    </li>
    <li class="<?= $step > 2 ? 'done' : ($step === 2 ? 'now' : '') ?>">
      <b><?= $step > 2 ? '&#10003;' : '2' ?></b> <?= um_e(nxr_t('en_step2', 'Pay semester fee')) ?>
    </li>
    <li class="<?= $step === 3 ? 'done' : '' ?>">
      <b><?= $step === 3 ? '&#10003;' : '3' ?></b> <?= um_e(nxr_t('en_step3', 'Enrollment confirmed')) ?>
    </li>
  </ol>

  <?php if ($sch): ?>
    <div class="en-note en-ok">
      <i class="fa-solid fa-award"></i> <?= nxr_tf('en_sch_applied', 'Your <b>{type}</b>{ref} is approved: <b>{pct}% off tuition</b> is applied to your semester fee automatically.', ['type' => um_e($sch['type'] ?: nxr_t('en_sch_word', 'scholarship')), 'ref' => $sch['ref'] !== '' ? ' (' . um_e($sch['ref']) . ')' : '', 'pct' => (int) $sch['percent']]) ?>
    </div>
  <?php else: ?>
    <div class="en-note">
      <i class="fa-solid fa-circle-info"></i> <?= nxr_t('en_sch_none', 'Need financial support? Apply on the <a href="scholarship-portal.php">scholarship portal</a>. An approved need-based scholarship is taken off your tuition automatically.') ?>
    </div>
  <?php endif; ?>

  <?php if ($editing): ?>
    <?php if (!$courses): ?>
      <div class="card empty"><?= um_e(nxr_tf('en_no_courses', 'The course list of Semester {n} for your program has not been added yet. Please contact your department.', ['n' => (int) $nextNo])) ?></div>
    <?php else: ?>
      <form method="post" action="course-enrollment.php" id="enForm">
        <?= um_csrf_field() ?>
        <input type="hidden" name="action" value="save">

        <div class="card en-head" style="margin-bottom:14px">
          <div>
            <div class="k"><?= um_e(nxr_t('en_enrolling_for', 'Enrolling for')) ?></div>
            <h2><?= um_e(nxr_sem_name($sem['name'])) ?></h2>
            <span style="color:var(--slate)">
              <?= $sem['start_date'] ? um_e(nxr_tf('en_classes_start', 'Classes start {date}', ['date' => nxr_date($sem['start_date'])])) : '' ?><?= $quote['table'] !== '' ? ' &middot; ' . um_e(nxr_tf('en_rates', 'Rates: {table}', ['table' => nxr_rate_table($quote['table'])])) : '' ?>
            </span>
          </div>
          <span class="pill <?= $sem['status'] === 'active' ? 'ok' : 'warn' ?>"><?= um_e(nxr_t('sem_status_' . $sem['status'], ucfirst($sem['status']))) ?></span>
        </div>

        <div class="wrap">
          <table>
            <thead>
              <tr>
                <th style="width:44px">
                  <input type="checkbox" class="en-cb" id="enAll" aria-label="<?= um_e(nxr_t('en_select_all', 'Select all')) ?>" checked>
                </th>
                <th><?= um_e(nxr_t('th_course_code', 'Course code')) ?></th>
                <th><?= um_e(nxr_t('th_course_title', 'Course title')) ?></th>
                <th style="text-align:right"><?= um_e(nxr_t('th_credits', 'Credits')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($courses as $c): ?>
                <tr>
                  <td>
                    <input type="checkbox" class="en-cb en-c" name="courses[]" value="<?= (int) $c['course_id'] ?>" data-cr="<?= um_e($c['credits']) ?>" <?= in_array((int) $c['course_id'], $chosen, true) ? 'checked' : '' ?> aria-label="<?= um_e($c['course_code']) ?>">
                  </td>
                  <td><b><?= um_e($c['course_code']) ?></b></td>
                  <td><?= um_e(nxr_course_title_by_id((int) $c['course_id'], $c['course_title'])) ?></td>
                  <td style="text-align:right"><?= um_e(en_credit($c['credits'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="en-total">
          <div class="en-row" style="gap:28px">
            <div>
              <div class="k"><?= um_e(nxr_t('th_credits', 'Credits')) ?></div>
              <div class="v" id="enCr">0</div>
            </div>
            <div>
              <div class="k"><?= um_e(nxr_t('en_k_fees', 'Fees')) ?></div>
              <div class="v" id="enGross"><?= um_e($cur) ?>0.00</div>
            </div>
            <?php if ($sch): ?>
              <div>
                <div class="k"><?= um_e(nxr_tf('en_k_scholarship', 'Scholarship {pct}%', ['pct' => (int) $sch['percent']])) ?></div>
                <div class="v" id="enDisc" style="color:#7ee2a8">-<?= um_e($cur) ?>0.00</div>
              </div>
            <?php endif; ?>
            <div>
              <div class="k"><?= um_e(nxr_t('en_k_you_pay', 'You pay')) ?></div>
              <div class="v" id="enNet"><?= um_e($cur) ?>0.00</div>
            </div>
          </div>
          <div class="en-row">
            <?php if ($en): ?>
              <a class="btn ghost" href="course-enrollment.php"><?= um_e(nxr_t('btn_back', 'Back')) ?></a>
            <?php endif; ?>
            <button class="btn" type="submit" id="enSave" style="background:#fff;color:var(--ink);border-color:#fff">
              <i class="fa-solid fa-check"></i> <?= um_e($en ? nxr_t('en_save_changes', 'Save changes') : nxr_t('en_continue_pay', 'Continue to payment')) ?>
            </button>
          </div>
        </div>
      </form>

      <script>
        (function () {
          var rates = <?= json_encode(array_column($quote['rates'], 'rate')) ?>,
              tuition = <?= json_encode((float) ($quote['rates'][0]['rate'] ?? 0)) ?>,
              pct = <?= (int) ($sch['percent'] ?? 0) ?>,
              cur = <?= json_encode($cur) ?>;
          var boxes = [].slice.call(document.querySelectorAll('.en-c')),
              all = document.getElementById('enAll');

          function m(v) {
            return cur + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          }

          function calc() {
            var cr = 0;
            boxes.forEach(function (b) {
              if (b.checked) cr += parseFloat(b.dataset.cr);
            });

            var gross = 0;
            rates.forEach(function (r) {
              gross += Math.round(r * cr * 100) / 100;
            });

            var disc = Math.round(tuition * cr * pct) / 100;
            document.getElementById('enCr').textContent = cr % 1 ? cr.toFixed(1) : cr;
            document.getElementById('enGross').textContent = m(gross);

            var d = document.getElementById('enDisc');
            if (d) d.textContent = '-' + m(disc);

            document.getElementById('enNet').textContent = m(gross - disc);
            document.getElementById('enSave').disabled = cr === 0;
            all.checked = boxes.every(function (b) {
              return b.checked;
            });
          }

          boxes.forEach(function (b) {
            b.addEventListener('change', calc);
          });

          all.addEventListener('change', function () {
            boxes.forEach(function (b) {
              b.checked = all.checked;
            });
            calc();
          });

          document.getElementById('enForm').addEventListener('submit', function () {
            document.getElementById('enSave').disabled = true;
          });

          calc();
        })();
      </script>
    <?php endif; ?>

  <?php else: /* saved: show the enrollment */
    $due = max(0, round((float) $en['net_amount'] - $paid, 2)); ?>
    <div class="card en-head">
      <div>
        <div class="k"><?= um_e(nxr_t('en_enrollment', 'Enrollment')) ?> <?= um_e($en['enroll_no']) ?></div>
        <h2><?= um_e(nxr_sem_name($sem['name'])) ?></h2>
        <span style="color:var(--slate)"><?= um_e(nxr_tf('en_courses_credits', '{n} courses · {cr} credits', ['n' => count($items = en_items($conn, $en['id'])), 'cr' => en_credit($en['total_credits'])])) ?></span>
      </div>
      <?php if ($en['status'] === 'confirmed'): ?>
        <span class="pill ok" style="font-size:14px;padding:6px 14px">
          <i class="fa-solid fa-circle-check"></i> <?= um_e($en['confirmed_at'] ? nxr_tf('en_confirmed_on', 'Confirmed on {date}', ['date' => nxr_date($en['confirmed_at'])]) : nxr_t('en_confirmed', 'Confirmed')) ?>
        </span>
      <?php else: ?>
        <span class="pill warn" style="font-size:14px;padding:6px 14px">
          <i class="fa-solid fa-hourglass-half"></i> <?= um_e(nxr_t('en_waiting', 'Waiting for payment')) ?>
        </span>
      <?php endif; ?>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));align-items:start">
      <div class="wrap">
        <table style="min-width:0">
          <thead>
            <tr>
              <th><?= um_e(nxr_t('th_course', 'Course')) ?></th>
              <th style="text-align:right"><?= um_e(nxr_t('th_credits', 'Credits')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $c): ?>
              <tr>
                <td><b><?= um_e($c['course_code']) ?></b> &mdash; <?= um_e(nxr_course_title_by_id((int) $c['course_id'], $c['course_title'])) ?></td>
                <td style="text-align:right"><?= um_e(en_credit($c['credits'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="wrap">
        <table class="en-lines" style="min-width:0">
          <thead>
            <tr>
              <th><?= um_e(nxr_t('en_th_sem_fee', 'Semester fee')) ?></th>
              <th style="text-align:right"><?= um_e(nxr_t('th_amount', 'Amount')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($lines as $l): ?>
              <tr class="<?= $l['kind'] === 'discount' ? 'disc' : '' ?>">
                <td>
                  <?= um_e(nxr_fee_label($l['label'])) ?>
                  <?php if ($l['qty'] !== null && $l['rate'] !== null): ?>
                    <br><small style="color:var(--slate)"><?= um_e(nxr_tf('en_cr_x_rate', '{cr} credits × {rate}', ['cr' => en_credit($l['qty']), 'rate' => en_money($conn, $l['rate'])])) ?></small>
                  <?php endif; ?>
                </td>
                <td style="text-align:right"><?= um_e(en_money($conn, $l['amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr class="tot">
              <td><?= um_e(nxr_t('en_total_payable', 'Total payable')) ?></td>
              <td style="text-align:right"><?= um_e(en_money($conn, $en['net_amount'])) ?></td>
            </tr>
            <tr>
              <td style="color:var(--ok)"><?= um_e(nxr_t('en_paid', 'Paid')) ?></td>
              <td style="text-align:right;color:var(--ok)"><?= um_e(en_money($conn, $paid)) ?></td>
            </tr>
            <tr>
              <td><b><?= um_e(nxr_t('en_balance_due', 'Balance due')) ?></b></td>
              <td style="text-align:right;color:<?= $due > 0 ? 'var(--bad)' : 'var(--ok)' ?>"><b><?= um_e(en_money($conn, $due)) ?></b></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="en-row" style="margin-bottom:24px">
      <?php if ($en['status'] === 'confirmed'): ?>
        <a class="btn" href="enrollment-slip.php?id=<?= (int) $en['id'] ?>">
          <i class="fa-solid fa-file-pdf"></i> <?= um_e(nxr_t('en_btn_slip', 'Download Enrollment Slip (PDF)')) ?>
        </a>
        <a class="btn ghost" href="student-fees.php">
          <i class="fa-solid fa-receipt"></i> <?= um_e(nxr_t('en_btn_fees', 'Fees & payments')) ?>
        </a>
      <?php else: ?>
        <a class="btn" href="student-fees.php?pay=<?= (int) $en['fee_id'] ?>">
          <i class="fa-solid fa-lock"></i> <?= um_e(nxr_tf('en_btn_pay_amount', 'Pay {amount} now', ['amount' => en_money($conn, $due)])) ?>
        </a>
        <?php if ($paid <= 0): ?>
          <a class="btn ghost" href="course-enrollment.php?edit=1">
            <i class="fa-solid fa-pen"></i> <?= um_e(nxr_t('en_btn_change', 'Change courses')) ?>
          </a>
          <form method="post" action="course-enrollment.php" onsubmit="return confirm(<?= um_e(json_encode(nxr_t('en_cancel_confirm', 'Cancel this enrollment request? The semester fee will be removed too.'), JSON_UNESCAPED_UNICODE)) ?>);" style="margin:0">
            <?= um_csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button class="btn ghost" type="submit">
              <i class="fa-solid fa-xmark"></i> <?= um_e(nxr_t('en_btn_cancel_req', 'Cancel request')) ?>
            </button>
          </form>
        <?php else: ?>
          <span style="align-self:center;color:var(--slate)"><?= um_e(nxr_t('en_part_paid', 'Part of the fee is paid. Pay the balance to confirm your enrollment.')) ?></span>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($history):
  $tot = ['cr' => 0, 'gross' => 0, 'sch' => 0, 'net' => 0, 'paid' => 0, 'n' => 0];
  $paidBy = [];
  foreach ($history as $h) {
    $paidBy[$h['id']] = $h['fee_id'] ? en_paid($conn, $h['fee_id']) : 0;
    $tot['cr']    += (float) $h['total_credits'];
    $tot['gross'] += (float) $h['gross_amount'];
    $tot['sch']   += (float) $h['scholarship_amount'];
    $tot['net']   += (float) $h['net_amount'];
    $tot['paid']  += $paidBy[$h['id']];
    $tot['n']     += (int) um_q($conn, "SELECT COUNT(*) c FROM course_enrollment_items WHERE enrollment_id=?", 'i', [(int) $h['id']])[0]['c'];
  }
  usort($history, function ($a, $b) {
    return (int) $a['semester_no'] <=> (int) $b['semester_no'];
  }); ?>

  <div class="en-head" style="margin:6px 0 12px">
    <h2 style="font-size:20px;margin:0"><?= um_e(nxr_t('en_history', 'Enrollment & fee history')) ?></h2>
    <a class="btn" href="financial-statement.php">
      <i class="fa-solid fa-file-invoice-dollar"></i> <?= um_e(nxr_t('en_btn_statement', 'Download financial statement (PDF)')) ?>
    </a>
  </div>

  <div class="card">
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_semesters', 'Semesters')) ?></div>
        <div class="v"><?= count($history) ?></div>
      </div>
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_courses_credits', 'Courses / credits')) ?></div>
        <div class="v"><?= (int) $tot['n'] ?> / <?= um_e(en_credit($tot['cr'])) ?></div>
      </div>
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_total_fees', 'Total fees')) ?></div>
        <div class="v"><?= um_e(en_money($conn, $tot['gross'])) ?></div>
      </div>
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_scholarship_plain', 'Scholarship')) ?></div>
        <div class="v" style="color:var(--ok)"><?= um_e(en_money($conn, $tot['sch'])) ?></div>
      </div>
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_paid', 'Paid')) ?></div>
        <div class="v" style="color:var(--ok)"><?= um_e(en_money($conn, $tot['paid'])) ?></div>
      </div>
      <div>
        <div class="k"><?= um_e(nxr_t('en_k_balance', 'Balance')) ?></div>
        <div class="v" style="color:<?= $tot['net'] - $tot['paid'] > 0.004 ? 'var(--bad)' : 'var(--ok)' ?>"><?= um_e(en_money($conn, max(0, $tot['net'] - $tot['paid']))) ?></div>
      </div>
    </div>
  </div>

  <div class="wrap">
    <table>
      <thead>
        <tr>
          <th><?= um_e(nxr_t('lbl_semester', 'Semester')) ?></th>
          <th><?= um_e(nxr_t('en_th_enroll_no', 'Enrollment no.')) ?></th>
          <th><?= um_e(nxr_t('en_th_courses', 'Courses')) ?></th>
          <th style="text-align:right"><?= um_e(nxr_t('en_th_fees', 'Fees')) ?></th>
          <th style="text-align:right"><?= um_e(nxr_t('en_th_scholarship', 'Scholarship')) ?></th>
          <th style="text-align:right"><?= um_e(nxr_t('en_th_paid', 'Paid')) ?></th>
          <th><?= um_e(nxr_t('th_status', 'Status')) ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($history as $h):
          $hi = en_items($conn, $h['id']); ?>
          <tr>
            <td><b><?= um_e($h['semester_name'] ? nxr_sem_name($h['semester_name']) : nxr_t('sem_word', 'Semester') . ' ' . $h['semester_no']) ?></b></td>
            <td><?= um_e($h['enroll_no']) ?></td>
            <td>
              <?= count($hi) ?> &middot; <?= um_e(en_credit($h['total_credits'])) ?> <?= um_e(nxr_t('en_cr_short', 'cr')) ?>
              <details>
                <summary style="cursor:pointer;color:var(--maroon);font-size:13px"><?= um_e(nxr_t('en_show', 'Show')) ?></summary>
                <?php foreach ($hi as $c): ?>
                  <div style="font-size:13px"><?= um_e($c['course_code']) ?> &mdash; <?= um_e(nxr_course_title_by_id((int) $c['course_id'], $c['course_title'])) ?> (<?= um_e(en_credit($c['credits'])) ?>)</div>
                <?php endforeach; ?>
              </details>
            </td>
            <td style="text-align:right"><?= um_e(en_money($conn, $h['gross_amount'])) ?></td>
            <td style="text-align:right;color:var(--ok)"><?= (float) $h['scholarship_amount'] > 0 ? '-' . um_e(en_money($conn, $h['scholarship_amount'])) . ' <small>(' . (int) $h['scholarship_pct'] . '%)</small>' : '-' ?></td>
            <td style="text-align:right"><b><?= um_e(en_money($conn, $paidBy[$h['id']])) ?></b></td>
            <td>
              <?php if ($h['status'] === 'confirmed'): ?>
                <span class="pill ok"><?= um_e(nxr_t('en_pill_paid_conf', 'Paid & confirmed')) ?></span>
              <?php elseif ($paidBy[$h['id']] > 0): ?>
                <span class="pill warn"><?= um_e(nxr_t('en_pill_partial', 'Partially paid')) ?></span><br><small style="color:var(--bad)"><?= um_e(nxr_tf('en_due', 'due {amount}', ['amount' => en_money($conn, (float) $h['net_amount'] - $paidBy[$h['id']])])) ?></small>
              <?php else: ?>
                <span class="pill bad"><?= um_e(nxr_t('en_pill_unpaid', 'Unpaid')) ?></span><br><small style="color:var(--bad)"><?= um_e(nxr_tf('en_due', 'due {amount}', ['amount' => en_money($conn, $h['net_amount'])])) ?></small>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($h['status'] === 'confirmed'): ?>
                <a class="btn sm ghost" href="enrollment-slip.php?id=<?= (int) $h['id'] ?>"><i class="fa-solid fa-file-pdf"></i> <?= um_e(nxr_t('en_btn_slip_short', 'Slip')) ?></a>
              <?php elseif ($h['fee_id']): ?>
                <a class="btn sm" href="student-fees.php?pay=<?= (int) $h['fee_id'] ?>"><?= um_e(nxr_t('en_btn_pay_short', 'Pay')) ?></a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <tr style="background:#f6f7f9">
          <td colspan="2"><b><?= um_e(nxr_t('total_word', 'Total')) ?></b></td>
          <td><b><?= (int) $tot['n'] ?> &middot; <?= um_e(en_credit($tot['cr'])) ?> <?= um_e(nxr_t('en_cr_short', 'cr')) ?></b></td>
          <td style="text-align:right"><b><?= um_e(en_money($conn, $tot['gross'])) ?></b></td>
          <td style="text-align:right;color:var(--ok)"><b><?= $tot['sch'] > 0 ? '-' . um_e(en_money($conn, $tot['sch'])) : '-' ?></b></td>
          <td style="text-align:right"><b><?= um_e(en_money($conn, $tot['paid'])) ?></b></td>
          <td colspan="2"></td>
        </tr>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php umsf_bottom();
