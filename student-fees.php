<?php
require_once __DIR__ . '/um-student-frame.php';
require_once __DIR__ . '/admin/enroll-lib.php';
en_ensure_schema($conn);

$CARDS   = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'credit' => nxr_t('m_credit', 'Credit card'), 'debit' => nxr_t('m_debit', 'Debit card')];
$BANK_NAME = 'Nexora University Bank';
$sid = (int) $umsfStudent['id'];

/* DEMO payment: nothing is charged. The card number and CVV are never stored (only the last 4 digits),
   the bank account number only by its last 4 digits. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'student-fees.php';
    try {
        $token = (string) ($_POST['pay_token'] ?? '');
        $tokOk = $token !== '' && isset($_SESSION['sf_pay_tokens'][$token]);
        if ($tokOk) unset($_SESSION['sf_pay_tokens'][$token]);     /* one form = one payment (no double charge on double click / refresh) */
        if (!um_csrf_ok() || !$tokOk) {
            um_flash('error', nxr_t('pay_err_used', 'This payment form was already used or has expired. Please check your payment history before trying again.'));
        } else {
            $feeId  = (int) ($_POST['fee_id'] ?? 0);
            $amount = round((float) ($_POST['amount'] ?? 0), 2);
            $mode   = (string) ($_POST['mode'] ?? 'card');
            $err = ''; $method = ''; $last4 = '';
            $note = 'Online payment (card)';
            if ($mode === 'bank') {
                $method  = 'bank';
                $acc     = preg_replace('/\D+/', '', (string) ($_POST['bank_account'] ?? ''));
                $accName = trim((string) ($_POST['bank_holder'] ?? ''));
                if (strlen($acc) < 8 || strlen($acc) > 20) $err = nxr_t('pay_err_bank_acc', 'Enter a valid bank account number (8 to 20 digits).');
                elseif ($accName === '' || mb_strlen($accName) > 80) $err = nxr_t('pay_err_holder', 'Enter the account holder name.');
                $last4 = substr($acc, -4);
                $note  = 'Online payment via ' . $BANK_NAME;
            } else {
                $method = (string) ($_POST['method'] ?? '');
                $number = preg_replace('/\D+/', '', (string) ($_POST['card_number'] ?? ''));
                $name   = trim((string) ($_POST['card_name'] ?? ''));
                $exp    = trim((string) ($_POST['card_exp'] ?? ''));
                $cvv    = preg_replace('/\D+/', '', (string) ($_POST['card_cvv'] ?? ''));
                $expOk  = false;
                if (preg_match('/^(0[1-9]|1[0-2])\s*\/\s*(\d{2})$/', $exp, $m)) {
                    $expOk = ((int) ('20' . $m[2]) * 12 + (int) $m[1]) >= ((int) date('Y') * 12 + (int) date('n'));
                }
                if (!isset($CARDS[$method])) $err = nxr_t('pay_err_card_type', 'Choose a card type.');
                elseif (strlen($number) < 13 || strlen($number) > 19) $err = nxr_t('pay_err_card_no', 'Enter a valid card number (13 to 19 digits).');
                elseif ($name === '' || mb_strlen($name) > 80) $err = nxr_t('pay_err_card_name', 'Enter the name on the card.');
                elseif (!$expOk) $err = nxr_t('pay_err_expiry', 'Enter a valid expiry date (MM/YY) that is not in the past.');
                elseif (strlen($cvv) < 3 || strlen($cvv) > 4) $err = nxr_t('pay_err_cvv', 'Enter the 3 or 4 digit security code.');
                $last4 = substr($number, -4);
            }
            if ($err !== '') {
                um_flash('error', $err);
                $back = 'student-fees.php?pay=' . $feeId;
            } else {
                mysqli_begin_transaction($conn);
                try {
                    $fee = um_q($conn, "SELECT id, amount FROM student_fees WHERE id=? AND student_ref=? FOR UPDATE", 'ii', [$feeId, $sid]);
                    if (!$fee) {
                        um_flash('error', nxr_t('pay_err_not_found', 'Fee not found.'));
                    } else {
                        $due = round((float) $fee[0]['amount'] - en_paid($conn, $feeId), 2);
                        if ($amount <= 0 || $amount > $due + 0.004) {
                            um_flash('error', nxr_tf('pay_err_amount', 'Enter an amount between 0.01 and the due amount ({due}).', ['due' => en_money($conn, $due)]));
                            $back = 'student-fees.php?pay=' . $feeId;
                        } else {
                            $ref = 'TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                            um_q($conn, "INSERT INTO fee_payments (fee_id, student_ref, amount, method, card_last4, txn_ref, received_by, note, paid_at) VALUES (?,?,?,?,?,?,?,?,NOW())",
                                 'iidsssss', [$feeId, $sid, $amount, $method, $last4, $ref, 'student (online)', $note]);
                            $msg = nxr_tf('pay_ok', 'Payment successful. Reference {ref}.', ['ref' => $ref]);
                            $en = en_sync_fee($conn, $feeId);
                            if ($en && $en['status'] === 'confirmed') {
                                $msg .= ' ' . nxr_t('pay_ok_enrolled', 'Your enrollment is confirmed. You can now download your Enrollment Slip.');
                                $back = 'course-enrollment.php';
                            }
                            um_flash('success', $msg);
                        }
                    }
                    mysqli_commit($conn);
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    throw $e;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[student-fees] ' . $e->getMessage());
        um_flash('error', nxr_t('err_generic', 'Something went wrong. Please try again.'));
    }
    um_redirect($back);
}

/* one-time token for the payment form */
$payToken = bin2hex(random_bytes(16));
$_SESSION['sf_pay_tokens'] = array_slice(($_SESSION['sf_pay_tokens'] ?? []) + [$payToken => time()], -10, null, true);

/* keep unpaid semester fees in step with the current scholarship % and tuition rates */
try {
    en_apply_scholarship($conn, $umsfStudent);
    foreach (um_q($conn, "SELECT * FROM course_enrollments WHERE student_ref=? AND status='pending'", 'i', [$sid]) as $pe) en_refresh($conn, $umsfStudent, $pe);
} catch (Throwable $e) {
    error_log('[student-fees] refresh: ' . $e->getMessage());
}
$fees = um_student_fees($conn, $sid);
$pays = um_q($conn, "SELECT p.*, f.title, f.invoice_no FROM fee_payments p JOIN student_fees f ON f.id=p.fee_id WHERE p.student_ref=? ORDER BY p.paid_at DESC, p.id DESC", 'i', [$sid]);
$sems = um_semesters($conn);
$feeById = [];
foreach ($fees as $f0) $feeById[(int) $f0['id']] = $f0;
$enByFee = [];
foreach (um_q($conn, "SELECT * FROM course_enrollments WHERE student_ref=?", 'i', [$sid]) as $e) if ($e['fee_id']) $enByFee[(int) $e['fee_id']] = $e;
$billed = $paid = 0; $nextDue = null; $overdue = 0;
foreach ($fees as $f) {
    $billed += (float) $f['amount']; $paid += (float) $f['paid'];
    $d = (float) $f['amount'] - (float) $f['paid'];
    if ($d > 0.004 && $f['due_date']) {
        if ($f['due_date'] < date('Y-m-d')) $overdue += $d;
        elseif ($nextDue === null || $f['due_date'] < $nextDue['due_date']) $nextDue = $f;
    }
}
$dueTotal = max(0, $billed - $paid);
$pct = $billed > 0 ? min(100, round($paid / $billed * 100)) : 0;
$openPay = (int) ($_GET['pay'] ?? 0);

umsf_top(nxr_t('fees_title', 'My fees & payments'), 'student-fees');
?>
<style>
.um-s .sf-bar{height:8px;border-radius:99px;background:#eef0f4;overflow:hidden;margin-top:14px}
.um-s .sf-bar span{display:block;height:100%;background:var(--ok);border-radius:99px}
.um-s .sf-alert{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:12px;margin:0 0 18px;font-weight:600;background:#fdf1f0;color:var(--bad);border:1px solid #f4c7c2}
.um-s .sf-cta{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#fff;border:1px dashed var(--rule);border-radius:14px;padding:14px 18px;margin:0 0 20px}
.um-s .sf-det td{background:#fafbfc;padding:0 14px 14px}
.um-s .sf-det table{min-width:0;border:1px solid var(--rule);border-radius:10px;background:#fff}
.um-s .sf-det td td{background:#fff;padding:8px 12px}
.um-s .sf-link{background:none;border:0;padding:0;color:var(--maroon);font-weight:600;cursor:pointer;font-size:13px}
.sf-modal{position:fixed;inset:0;background:rgba(15,20,32,.55);display:none;align-items:center;justify-content:center;padding:16px;z-index:9999}
.sf-modal.open{display:flex}
.sf-modal .card{width:100%;max-width:560px;max-height:92vh;overflow:auto;margin:0 !important}
.um-s .sf-tabs{display:flex;gap:8px;margin:0 0 14px}
.um-s .sf-tabs button{flex:1;height:42px;border-radius:10px;border:1px solid var(--rule);background:#fff;font-weight:700;cursor:pointer;color:var(--ink)}
.um-s .sf-tabs button.on{border-color:var(--maroon);color:var(--maroon);background:#fbf1f3}
.um-s [hidden]{display:none !important}
.um-s .sf-sum{display:flex;justify-content:space-between;background:#f6f7f9;border-radius:10px;padding:10px 14px;margin:0 0 14px;font-weight:600}
</style>
<p class="sub"><?= um_e(nxr_t('fees_sub', 'Your semester fees and other charges, what you have paid and what is still due.')) ?></p>

<?php if ($overdue > 0.004): ?><div class="sf-alert"><i class="fa-solid fa-triangle-exclamation"></i> <?= um_e(nxr_tf('fees_overdue', 'You have {amount} overdue. Please pay as soon as possible.', ['amount' => en_money($conn, $overdue)])) ?></div><?php endif; ?>

<div class="card"><div class="grid">
  <div><div class="k"><?= um_e(nxr_t('fees_k_billed', 'Total billed')) ?></div><div class="v"><?= um_e(en_money($conn, $billed)) ?></div></div>
  <div><div class="k"><?= um_e(nxr_t('fees_k_paid', 'Paid')) ?></div><div class="v" style="color:var(--ok)"><?= um_e(en_money($conn, $paid)) ?></div></div>
  <div><div class="k"><?= um_e(nxr_t('fees_k_due', 'Due')) ?></div><div class="v" style="color:<?= $dueTotal > 0.004 ? 'var(--bad)' : 'var(--ok)' ?>"><?= um_e(en_money($conn, $dueTotal)) ?></div></div>
  <div><div class="k"><?= um_e(nxr_t('fees_k_next_due', 'Next due date')) ?></div><div class="v" style="font-size:18px"><?= $nextDue ? um_e(nxr_date($nextDue['due_date'])) : '-' ?></div></div>
</div>
<?php if ($billed > 0): ?><div class="sf-bar" title="<?= um_e(nxr_tf('fees_pct_paid', '{pct}% paid', ['pct' => $pct])) ?>"><span style="width:<?= $pct ?>%"></span></div><small style="color:var(--slate)"><?= um_e(nxr_tf('fees_pct_paid', '{pct}% paid', ['pct' => $pct])) ?></small><?php endif; ?>
</div>

<div class="sf-cta">
  <span><i class="fa-solid fa-book-open-reader" style="color:var(--maroon)"></i> <?= um_e(nxr_t('fees_cta', 'Semester fees are created when you enroll in your courses.')) ?></span>
  <span style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn sm" href="course-enrollment.php"><?= um_e(nxr_t('fees_btn_enroll', 'Course enrollment')) ?></a>
  <?php if ($enByFee): ?><a class="btn sm ghost" href="financial-statement.php"><i class="fa-solid fa-file-invoice-dollar"></i> <?= um_e(nxr_t('fees_btn_statement', 'Financial statement')) ?></a><?php endif; ?></span>
</div>

<div class="wrap"><table>
  <thead><tr><th><?= um_e(nxr_t('fees_th_invoice', 'Invoice')) ?></th><th><?= um_e(nxr_t('fees_th_due_date', 'Due date')) ?></th><th><?= um_e(nxr_t('th_amount', 'Amount')) ?></th><th><?= um_e(nxr_t('fees_th_paid', 'Paid')) ?></th><th><?= um_e(nxr_t('fees_th_due', 'Due')) ?></th><th><?= um_e(nxr_t('th_status', 'Status')) ?></th><th></th></tr></thead><tbody>
  <?php if (!$fees): ?><tr><td colspan="7" class="empty"><?= um_e(nxr_t('fees_none', 'No fees yet. Enroll in your next semester\'s courses to get your semester fee.')) ?></td></tr><?php endif; ?>
  <?php foreach ($fees as $f):
      $fid = (int) $f['id'];
      $due = round((float) $f['amount'] - (float) $f['paid'], 2); $st = um_fee_status((float) $f['amount'], (float) $f['paid']);
      $late = $due > 0.004 && $f['due_date'] && $f['due_date'] < date('Y-m-d');
      $items = en_fee_items($conn, $fid); $en = $enByFee[$fid] ?? null; ?>
  <tr>
    <td><b><?= um_e(nxr_fee_title($f)) ?></b><br><span style="color:var(--slate);font-size:13px"><?= um_e($f['invoice_no'] ?: ('#' . $fid)) ?><?= $f['semester_id'] && isset($sems[(int) $f['semester_id']]) && stripos($f['title'], $sems[(int) $f['semester_id']]['name']) === false ? ' &middot; ' . um_e(nxr_sem_name($sems[(int) $f['semester_id']]['name'])) : '' ?></span>
      <?php if ($en): ?><br><span class="pill <?= $en['status'] === 'confirmed' ? 'ok' : 'warn' ?>" style="margin-top:4px"><?= um_e($en['status'] === 'confirmed' ? nxr_t('fees_enr_confirmed', 'Enrollment confirmed') : nxr_t('fees_enr_pending', 'Enrollment pending')) ?></span><?php endif; ?>
      <?php if ($items): ?><br><button type="button" class="sf-link" data-toggle="sfd<?= $fid ?>"><?= um_e(nxr_t('fees_show_breakdown', 'Show breakdown')) ?> <i class="fa-solid fa-chevron-down"></i></button><?php endif; ?></td>
    <td><?= $f['due_date'] ? um_e(nxr_date($f['due_date'])) : '-' ?><?= $late ? ' <span class="pill bad">' . um_e(nxr_t('fees_overdue_pill', 'overdue')) . '</span>' : '' ?></td>
    <td><?= um_e(en_money($conn, $f['amount'])) ?></td><td><?= um_e(en_money($conn, $f['paid'])) ?></td><td><b><?= um_e(en_money($conn, max(0, $due))) ?></b></td>
    <td><span class="pill <?= $st === 'Paid' ? 'ok' : ($st === 'Partial' ? 'warn' : 'bad') ?>"><?= um_e(nxr_t('st_' . strtolower($st), $st)) ?></span></td>
    <td><?php if ($due > 0.004): ?><button class="btn sm" type="button" data-pay="<?= $fid ?>" data-title="<?= um_e(nxr_fee_title($f)) ?>" data-due="<?= um_e(number_format($due, 2, '.', '')) ?>"><?= um_e(nxr_t('fees_pay_now', 'Pay now')) ?></button>
        <?php elseif ($en && $en['status'] === 'confirmed'): ?><a class="btn sm ghost" href="enrollment-slip.php?id=<?= (int) $en['id'] ?>"><i class="fa-solid fa-file-pdf"></i> <?= um_e(nxr_t('fees_slip', 'Slip')) ?></a><?php endif; ?></td>
  </tr>
  <?php if ($items): ?>
  <tr class="sf-det" id="sfd<?= $fid ?>" hidden><td colspan="7"><table>
    <?php foreach ($items as $it): ?><tr><td><?= um_e(nxr_fee_label($it['label'])) ?><?php if ($it['qty'] !== null && $it['rate'] !== null): ?> <small style="color:var(--slate)">(<?= um_e(nxr_tf('fees_credits_x_rate', '{cr} credits × {rate}', ['cr' => en_credit($it['qty']), 'rate' => en_money($conn, $it['rate'])])) ?>)</small><?php endif; ?></td>
      <td style="text-align:right;<?= $it['kind'] === 'discount' ? 'color:var(--ok)' : '' ?>"><?= um_e(en_money($conn, $it['amount'])) ?></td></tr><?php endforeach; ?>
    <tr><td><b><?= um_e(nxr_t('total_word', 'Total')) ?></b></td><td style="text-align:right"><b><?= um_e(en_money($conn, $f['amount'])) ?></b></td></tr>
  </table></td></tr>
  <?php endif; ?>
  <?php endforeach; ?></tbody></table></div>

<h2 style="font-size:18px;margin:0 0 10px"><?= um_e(nxr_t('fees_history', 'Payment history')) ?></h2>
<div class="wrap"><table>
  <thead><tr><th><?= um_e(nxr_t('th_date', 'Date')) ?></th><th><?= um_e(nxr_t('fees_th_ref', 'Reference')) ?></th><th><?= um_e(nxr_t('fees_th_invoice', 'Invoice')) ?></th><th><?= um_e(nxr_t('fees_th_method', 'Method')) ?></th><th><?= um_e(nxr_t('th_amount', 'Amount')) ?></th></tr></thead><tbody>
  <?php if (!$pays): ?><tr><td colspan="5" class="empty"><?= um_e(nxr_t('fees_no_payments', 'No payments yet.')) ?></td></tr><?php endif; ?>
  <?php foreach ($pays as $p): ?><tr>
    <td><?= um_e(nxr_datetime($p['paid_at'])) ?></td><td><b><?= um_e($p['txn_ref']) ?></b></td>
    <td><?= um_e(nxr_fee_title($feeById[(int) $p['fee_id']] ?? $p)) ?><?= $p['invoice_no'] ? '<br><span style="color:var(--slate);font-size:13px">' . um_e($p['invoice_no']) . '</span>' : '' ?></td>
    <td><?= um_e(nxr_method($p['method']) . ($p['card_last4'] ? ' ••' . $p['card_last4'] : '')) ?></td><td><b><?= um_e(en_money($conn, $p['amount'])) ?></b></td></tr>
  <?php endforeach; ?></tbody></table></div>

<div class="sf-modal" id="payModal" role="dialog" aria-modal="true" aria-labelledby="payTitleH">
  <div class="card">
    <h2 id="payTitleH" style="margin:0 0 4px;font-size:19px"><?= um_e(nxr_t('pay_title', 'Pay:')) ?> <span id="payTitle"></span></h2>
    <p class="sub" style="margin-bottom:14px;font-size:13px"><i class="fa-solid fa-circle-info"></i> <?= um_e(nxr_t('pay_note', 'Card numbers, CVV and bank account numbers are never saved, only the last 4 digits for the receipt.')) ?></p>
    <form method="post" action="student-fees.php" autocomplete="off" id="payForm">
      <?= um_csrf_field() ?><input type="hidden" name="pay_token" value="<?= um_e($payToken) ?>"><input type="hidden" name="fee_id" id="payFee"><input type="hidden" name="mode" id="payMode" value="card">
      <div class="sf-sum"><span><?= um_e(nxr_t('pay_balance_due', 'Balance due')) ?></span><span id="payDueTxt"></span></div>
      <div style="margin-bottom:14px"><label for="payAmt"><?= um_e(nxr_t('pay_amount', 'Amount to pay')) ?></label><input id="payAmt" name="amount" type="number" step="0.01" min="0.01" required>
        <small style="color:var(--slate)"><?= um_e(nxr_t('pay_amount_hint', 'Your enrollment is confirmed when the full balance is paid.')) ?></small></div>
      <div class="sf-tabs"><button type="button" class="on" data-mode="card"><i class="fa-solid fa-credit-card"></i> <?= um_e(nxr_t('pay_tab_card', 'Card')) ?></button><button type="button" data-mode="bank"><i class="fa-solid fa-building-columns"></i> <?= um_e($BANK_NAME) ?></button></div>
      <div class="grid" data-pane="card">
        <div><label for="payMethod"><?= um_e(nxr_t('pay_card_type', 'Card type')) ?></label><select id="payMethod" name="method"><?php foreach ($CARDS as $k => $l): ?><option value="<?= $k ?>"><?= um_e($l) ?></option><?php endforeach; ?></select></div>
        <div><label for="payNum"><?= um_e(nxr_t('pay_card_number', 'Card number')) ?></label><input id="payNum" name="card_number" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242" required></div>
        <div><label for="payName"><?= um_e(nxr_t('pay_name_on_card', 'Name on card')) ?></label><input id="payName" name="card_name" maxlength="80" required></div>
        <div><label for="payExp"><?= um_e(nxr_t('pay_expiry', 'Expiry (MM/YY)')) ?></label><input id="payExp" name="card_exp" maxlength="5" placeholder="08/29" required></div>
        <div><label for="payCvv"><?= um_e(nxr_t('pay_cvv', 'CVV')) ?></label><input id="payCvv" name="card_cvv" inputmode="numeric" maxlength="4" type="password" autocomplete="off" required></div>
      </div>
      <div class="grid" data-pane="bank" hidden>
        <div style="grid-column:1/-1"><label><?= um_e(nxr_t('pay_bank', 'Bank')) ?></label><input value="<?= um_e($BANK_NAME) ?>" readonly></div>
        <div><label for="payAcc"><?= um_e(nxr_t('pay_acc_no', 'Account number')) ?></label><input id="payAcc" name="bank_account" inputmode="numeric" maxlength="24" placeholder="1234567890123"></div>
        <div><label for="payHolder"><?= um_e(nxr_t('pay_acc_holder', 'Account holder name')) ?></label><input id="payHolder" name="bank_holder" maxlength="80"></div>
      </div>
      <p style="margin:18px 0 0;display:flex;gap:10px;flex-wrap:wrap"><button class="btn" type="submit" id="payGo"><i class="fa-solid fa-lock"></i> <?= um_e(nxr_t('fees_pay_now', 'Pay now')) ?></button>
        <button class="btn ghost" type="button" id="payCancel"><?= um_e(nxr_t('btn_cancel', 'Cancel')) ?></button></p>
    </form>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('payModal'), cur = <?= json_encode(en_currency($conn)) ?>;
  function money(v) { return cur + parseFloat(v).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
  function open(b) {
    document.getElementById('payFee').value = b.dataset.pay;
    document.getElementById('payTitle').textContent = b.dataset.title;
    document.getElementById('payDueTxt').textContent = money(b.dataset.due);
    var a = document.getElementById('payAmt'); a.value = b.dataset.due; a.max = b.dataset.due;
    modal.classList.add('open'); document.body.style.overflow = 'hidden';
    setTimeout(function () { a.focus(); }, 50);
  }
  function close() { modal.classList.remove('open'); document.body.style.overflow = ''; }
  document.querySelectorAll('[data-pay]').forEach(function (b) { b.addEventListener('click', function () { open(b); }); });
  document.getElementById('payCancel').addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  document.querySelectorAll('.sf-tabs button').forEach(function (t) {
    t.addEventListener('click', function () {
      var m = t.dataset.mode; document.getElementById('payMode').value = m;
      document.querySelectorAll('.sf-tabs button').forEach(function (x) { x.classList.toggle('on', x === t); });
      document.querySelectorAll('[data-pane]').forEach(function (p) {
        var on = p.dataset.pane === m; p.hidden = !on;
        p.querySelectorAll('input').forEach(function (i) { i.required = on && i.name !== ''; });
      });
    });
  });
  document.getElementById('payNum').addEventListener('input', function () { this.value = this.value.replace(/[^\d]/g, '').slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 '); });
  document.getElementById('payExp').addEventListener('input', function () { var v = this.value.replace(/\D/g, '').slice(0, 4); this.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v; });
  document.getElementById('payForm').addEventListener('submit', function () { var g = document.getElementById('payGo'); g.disabled = true; g.innerHTML = <?= json_encode(nxr_t('pay_processing', 'Processing...'), JSON_UNESCAPED_UNICODE) ?>; });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { var r = document.getElementById(b.dataset.toggle); r.hidden = !r.hidden; b.firstChild.textContent = (r.hidden ? <?= json_encode(nxr_t('fees_show_breakdown', 'Show breakdown'), JSON_UNESCAPED_UNICODE) ?> : <?= json_encode(nxr_t('fees_hide_breakdown', 'Hide breakdown'), JSON_UNESCAPED_UNICODE) ?>) + ' '; });
  });
  var auto = document.querySelector('[data-pay="<?= $openPay ?>"]');
  if (auto) open(auto);
})();
</script>
<?php umsf_bottom();
