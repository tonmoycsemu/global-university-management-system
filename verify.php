<?php
/* Public check of an entrance exam certificate, acceptance letter or academic transcript (QR code on the PDF opens this page). */
require __DIR__ . '/admin/config.php';
require __DIR__ . '/includes/exam/lib.php';
require __DIR__ . '/includes/transcript-lib.php';
require_once __DIR__ . '/admin/enroll-lib.php';

$no = strtoupper(trim((string)($_GET['c'] ?? '')));
$doc = null;
$checked = $no !== '';
if ($checked && preg_match('/^NX[CA]-\d{4}-[0-9A-F]{8}$/', $no)) {
    $doc = ex_row(
        $conn,
        "SELECT d.*, a.program, a.score, a.result, a.started_at, u.full_name, p.intake, p.nationality
         FROM exam_documents d
         JOIN exam_attempts a ON a.id = d.attempt_id
         LEFT JOIN portal_users u ON u.passport = d.passport
         LEFT JOIN portal_applications p ON p.passport = d.passport
         WHERE d.doc_no = ?",
        's',
        [$no]
    );
}
/* Academic transcript: NXT-2026-1A2B3C4D */
$tr = null;
$trSnap = [];
$trOutdated = false;
if ($checked && preg_match('/^NXT-\d{4}-[0-9A-F]{8}$/', $no)) {
    try {
        $tr = tr_find($conn, $no);
        if ($tr) {
            $trSnap = json_decode((string)$tr['snapshot'], true) ?: [];
            $trOutdated = !(int)$tr['revoked'] && tr_is_outdated($conn, $tr);
        }
    } catch (Throwable $e) {
        error_log('[verify] ' . $e->getMessage());
    }
}
/* Course enrollment slip: NXE-2026-1A2B3C4D */
$enr = null;
$enrData = [];
if ($checked && preg_match('/^NXE-\d{4}-[0-9A-F]{8}$/', $no)) {
    try {
        en_ensure_schema($conn);
        $enr = um_q($conn, "SELECT * FROM course_enrollments WHERE enroll_no=? LIMIT 1", 's', [$no])[0] ?? null;
        if ($enr) $enrData = en_slip_data($conn, $enr);
    } catch (Throwable $e) {
        error_log('[verify] ' . $e->getMessage());
    }
}
/* Student financial statement: NXS-2026-1A2B3C4D */
$stm = null;
$stmSnap = [];
if ($checked && preg_match('/^NXS-\d{4}-[0-9A-F]{8}$/', $no)) {
    try {
        $stm = tr_find($conn, $no);
        if ($stm && $stm['kind'] !== 'statement') $stm = null;
        if ($stm) $stmSnap = json_decode((string)$stm['snapshot'], true) ?: [];
    } catch (Throwable $e) {
        error_log('[verify] ' . $e->getMessage());
    }
}
$valid = $doc && !(int)$doc['revoked'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Verify a document - Nexora University</title>
<link rel="shortcut icon" href="assets/images/fav.png">
<style>
:root{--navy:#0f1d3a;--gold:#c99b32;--bg:#f2f4f8;--line:#d9dee8;--muted:#5d6880;--ok:#1b8049;--ok-soft:#e3f4ea;--err:#c0392b;--err-soft:#fdecea}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--navy)}
.wrap{max-width:640px;margin:0 auto;padding:32px 16px 48px}
.logo{display:block;margin:0 auto 18px;height:84px}
.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:24px}
h1{font:600 22px/1.3 Georgia,serif;margin:0 0 4px;text-align:center}
.sub{color:var(--muted);text-align:center;margin:0 0 20px}
form{display:flex;gap:8px}
input{flex:1;padding:11px 12px;border:1px solid var(--line);border-radius:8px;font:inherit;text-transform:uppercase}
button{padding:11px 18px;border:0;border-radius:8px;background:var(--navy);color:#fff;font:inherit;font-weight:600;cursor:pointer}
.status{display:flex;gap:12px;align-items:center;margin:20px 0 6px;padding:14px;border-radius:10px;font-weight:600}
.status.ok{background:var(--ok-soft);color:var(--ok)} .status.bad{background:var(--err-soft);color:var(--err)}
.status svg{width:26px;height:26px;flex:none;fill:none;stroke:currentColor;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
dl{margin:14px 0 0;display:grid;grid-template-columns:170px 1fr;gap:8px 12px}
dt{color:var(--muted)} dd{margin:0;font-weight:600}
.note{color:var(--muted);font-size:13px;margin-top:18px}
@media(max-width:520px){dl{grid-template-columns:1fr}dd{margin-bottom:6px}}
</style>
</head>
<body>
<div class="wrap">
  <img class="logo" src="assets/images/exam/logo-cert.jpg" alt="Nexora University">
  <div class="card">
    <h1>Document verification</h1>
    <p class="sub">Entrance exam certificates, letters of acceptance, academic transcripts, enrollment slips and financial statements</p>
    <form method="get" action="verify.php">
      <input name="c" value="<?= exam_e($no) ?>" placeholder="e.g. NXT-2026-1A2B3C4D" aria-label="Document number" required maxlength="24">
      <button type="submit">Verify</button>
    </form>

    <?php if ($stm && !(int)$stm['revoked']): $sc = (string)($stmSnap['currency'] ?? '$'); $sm = function ($v) use ($sc) { return $sc . number_format((float)$v, 2); }; ?>
      <div class="status ok"><svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>This financial statement is genuine and was issued by Nexora University.</div>
      <dl>
        <dt>Document</dt><dd>Student Financial Statement</dd>
        <dt>Statement no.</dt><dd><?= exam_e($stm['doc_no']) ?></dd>
        <dt>Name</dt><dd><?= exam_e($stmSnap['name'] ?? '') ?></dd>
        <dt>Student ID</dt><dd><?= exam_e($stmSnap['student_id'] ?? '') ?></dd>
        <dt>Program</dt><dd><?= exam_e($stmSnap['program'] ?? '') ?></dd>
        <dt>Semesters</dt><dd><?= (int)($stmSnap['semesters'] ?? 0) ?> (<?= exam_e($stmSnap['credits'] ?? '0') ?> credits)</dd>
        <dt>Total payable</dt><dd><?= exam_e($sm($stmSnap['net'] ?? 0)) ?><?= !empty($stmSnap['scholarship']) ? ' (after ' . exam_e($sm($stmSnap['scholarship'])) . ' scholarship)' : '' ?></dd>
        <dt>Total paid</dt><dd><?= exam_e($sm($stmSnap['paid'] ?? 0)) ?></dd>
        <dt>Balance</dt><dd><?= (float)($stmSnap['balance'] ?? 0) > 0.004 ? exam_e($sm($stmSnap['balance'])) : '<span style="color:var(--ok)">All dues cleared</span>' ?></dd>
        <dt>Issued</dt><dd><?= exam_e(date('j F Y', strtotime($stm['issued_at']))) ?></dd>
      </dl>
      <p class="note">The figures above are the record on the day of issue. The semester-wise list is printed on the statement itself.</p>
    <?php elseif ($stm): ?>
      <div class="status bad"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>This statement has been withdrawn by the university.</div>
    <?php elseif ($enr && $enr['status'] === 'confirmed'): $eS = $enrData['student'] ?? []; ?>
      <div class="status ok"><svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>This enrollment is genuine and the semester fee is paid.</div>
      <dl>
        <dt>Document</dt><dd>Course Enrollment Slip</dd>
        <dt>Enrollment no.</dt><dd><?= exam_e($enr['enroll_no']) ?></dd>
        <dt>Name</dt><dd><?= exam_e($eS['full_name'] ?? '') ?></dd>
        <dt>Student ID</dt><dd><?= exam_e($eS['student_id'] ?? '') ?></dd>
        <dt>Semester</dt><dd><?= exam_e($enrData['semester']['name'] ?? ('Semester ' . $enr['semester_no'])) ?></dd>
        <dt>Courses</dt><dd><?= count($enrData['items'] ?? []) ?> courses, <?= exam_e(en_credit($enr['total_credits'])) ?> credits</dd>
        <dt>Semester fee</dt><dd><?= exam_e(en_money($conn, $enr['net_amount'])) ?> &middot; <span style="color:var(--ok)">PAID</span></dd>
        <dt>Confirmed</dt><dd><?= exam_e(date('j F Y', strtotime((string)$enr['confirmed_at']))) ?></dd>
      </dl>
      <p class="note">Compare the details above with the slip you were given. The course list is printed on the slip itself.</p>
    <?php elseif ($enr): ?>
      <div class="status bad"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>This enrollment is not confirmed: the semester fee has not been paid in full.</div>
    <?php elseif ($tr && !(int)$tr['revoked']): $trS = $trSnap['student'] ?? []; $trSum = $trSnap['summary'] ?? []; ?>
      <div class="status ok"><svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>This transcript is genuine and was issued by Nexora University.</div>
      <dl>
        <dt>Document</dt><dd>Official Academic Transcript</dd>
        <dt>Document no.</dt><dd><?= exam_e($tr['doc_no']) ?></dd>
        <dt>Name</dt><dd><?= exam_e($trS['name'] ?? '') ?></dd>
        <dt>Student ID</dt><dd><?= exam_e($trS['student_id'] ?? '') ?></dd>
        <dt>Program</dt><dd><?= exam_e($trS['program'] ?? '') ?></dd>
        <dt>Level</dt><dd><?= exam_e($trS['level'] ?? '') ?></dd>
        <dt>Semesters</dt><dd><?= (int)($trSum['completed'] ?? 0) ?> completed</dd>
        <dt>Credits earned</dt><dd><?= exam_e($trSum['credits'] ?? '') ?></dd>
        <dt>CGPA</dt><dd><?= exam_e($trSum['cgpa'] ?? '') ?> (<?= exam_e($trSum['letter'] ?? '') ?>)</dd>
        <dt>Issued</dt><dd><?= exam_e(date('j F Y', strtotime($tr['issued_at']))) ?></dd>
      </dl>
      <?php if ($trOutdated): ?>
        <p class="note"><b>Note:</b> newer results have been published since this transcript was issued. The details above are the record on the day of issue.</p>
      <?php endif; ?>
      <p class="note">Compare the details above with the paper or PDF you were given. Course-wise grades are printed on the transcript itself.</p>
    <?php elseif ($tr): ?>
      <div class="status bad"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>This transcript has been withdrawn by the university.</div>
    <?php elseif ($checked && $valid): ?>
      <div class="status ok"><svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>This document is genuine and valid.</div>
      <dl>
        <dt>Document</dt><dd><?= $doc['kind'] === 'acceptance' ? 'Letter of Acceptance' : 'Entrance Examination Certificate' ?></dd>
        <dt>Document no.</dt><dd><?= exam_e($doc['doc_no']) ?></dd>
        <dt>Name</dt><dd><?= exam_e($doc['full_name']) ?></dd>
        <dt>Passport no.</dt><dd><?= exam_e(exam_mask_passport($doc['passport'])) ?></dd>
        <?php if (!empty($doc['nationality'])): ?><dt>Nationality</dt><dd><?= exam_e($doc['nationality']) ?></dd><?php endif; ?>
        <dt>Program</dt><dd><?= exam_e($doc['program']) ?></dd>
        <?php if (!empty($doc['intake'])): ?><dt>Intake</dt><dd><?= exam_e($doc['intake']) ?></dd><?php endif; ?>
        <?php if ($doc['kind'] === 'certificate'): ?>
          <dt>Exam date</dt><dd><?= exam_e(date('j F Y', strtotime($doc['started_at']))) ?></dd>
          <dt>Score</dt><dd><?= exam_e(rtrim(rtrim(number_format((float)$doc['score'], 2), '0'), '.')) ?> / <?= (int)exam_cfg('total_marks', 50) ?></dd>
          <dt>Result</dt><dd><?= exam_e(exam_result_label($doc['result'])) ?></dd>
        <?php else: ?>
          <dt>Status</dt><dd>Admitted</dd>
        <?php endif; ?>
        <dt>Issued</dt><dd><?= exam_e(date('j F Y', strtotime($doc['issued_at']))) ?></dd>
      </dl>
      <p class="note">The passport number is partly hidden for privacy. Compare the details above with the paper or PDF you were given.</p>
    <?php elseif ($checked && $doc): ?>
      <div class="status bad"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>This document has been withdrawn by the university.</div>
    <?php elseif ($checked): ?>
      <div class="status bad"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>No document with this number was found.</div>
      <p class="note">Check the number on the document (it looks like NXC-2027-1A2B3C4D, NXA-2027-1A2B3C4D, NXT-2027-1A2B3C4D, NXE-2027-1A2B3C4D or NXS-2027-1A2B3C4D). For help, contact the admission office.</p>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
