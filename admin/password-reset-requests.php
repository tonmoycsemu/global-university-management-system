<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

require_once dirname(__DIR__) . '/includes/auth-helper.php';

if (empty($_SESSION['adm_csrf'])) {
    $_SESSION['adm_csrf'] = bin2hex(random_bytes(16));
}
function adm_csrf_ok() {
    return isset($_POST['csrf'], $_SESSION['adm_csrf']) && hash_equals($_SESSION['adm_csrf'], (string)$_POST['csrf']);
}
function adm_flash($type, $msg) { $_SESSION['adm_flash'] = ['t' => $type, 'm' => $msg]; }
function adm_dt($v) { return $v ? date('d M Y, h:i A', strtotime($v)) : '—'; }
function adm_initials($n) {
    $p = preg_split('/\s+/u', trim((string)$n));
    $s = mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : '');
    return mb_strtoupper($s);
}

$admin_name = 'admin';
$aid = (int)$_SESSION['admin_id'];
$st = mysqli_prepare($conn, "SELECT username FROM admins WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($st, "i", $aid);
mysqli_stmt_execute($st);
mysqli_stmt_bind_result($st, $u);
if (mysqli_stmt_fetch($st)) $admin_name = $u;
mysqli_stmt_close($st);

/* ---------- approve / reject / delete (POST + CSRF) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';

    if (!adm_csrf_ok()) {
        adm_flash('error', 'Security token expired. Please try again.');
    } else {
        try {
            $st = mysqli_prepare($conn, "SELECT r.*, a.full_name AS acc_name, a.id AS acc_id FROM student_password_reset_requests r LEFT JOIN student_accounts a ON a.student_id=r.student_id AND a.email=r.email AND a.status='active' WHERE r.id=? LIMIT 1");
            mysqli_stmt_bind_param($st, "i", $id);
            mysqli_stmt_execute($st);
            $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
            mysqli_stmt_close($st);

            if (!$r) {
                adm_flash('error', 'Request not found.');
            } elseif ($act === 'approve') {
                if ($r['status'] !== 'Pending' || !$r['email_verified_at']) {
                    adm_flash('error', 'This request is not eligible for approval.');
                } elseif (!$r['acc_id']) {
                    adm_flash('error', 'No active student account matches this request. Reject it instead.');
                } else {
                    mysqli_begin_transaction($conn);
                    $st = mysqli_prepare($conn, "UPDATE student_accounts SET password=? WHERE id=?");
                    mysqli_stmt_bind_param($st, "si", $r['new_password'], $r['acc_id']);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $st = mysqli_prepare($conn, "UPDATE student_password_reset_requests SET status='Resolved', reviewed_at=NOW(), reviewed_by=? WHERE id=? AND status='Pending'");
                    mysqli_stmt_bind_param($st, "si", $admin_name, $id);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    mysqli_commit($conn);
                    $sent = auth_send_decision($conn, 'pw_ok', $r['acc_name'], $r['email'], $r['lang'] ?: 'en');
                    adm_flash('success', 'New password approved for ' . $r['acc_name'] . '.' . ($sent ? ' A notification email was sent.' : ' (The notification email could not be sent.)'));
                }
            } elseif ($act === 'reject') {
                if ($r['status'] !== 'Pending') {
                    adm_flash('error', 'This request is no longer pending.');
                } else {
                    $st = mysqli_prepare($conn, "UPDATE student_password_reset_requests SET status='Rejected', reviewed_at=NOW(), reviewed_by=? WHERE id=?");
                    mysqli_stmt_bind_param($st, "si", $admin_name, $id);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $who = $r['acc_name'] ?: $r['student_id'];
                    $sent = $r['acc_name'] ? auth_send_decision($conn, 'pw_no', $r['acc_name'], $r['email'], $r['lang'] ?: 'en') : false;
                    adm_flash('success', 'Request from ' . $who . ' rejected. The password was not changed.' . ($sent ? ' A notification email was sent.' : ''));
                }
            } elseif ($act === 'delete') {
                $st = mysqli_prepare($conn, "DELETE FROM student_password_reset_requests WHERE id=? AND status<>'Pending'");
                mysqli_stmt_bind_param($st, "i", $id);
                mysqli_stmt_execute($st);
                $n = mysqli_stmt_affected_rows($st);
                mysqli_stmt_close($st);
                adm_flash($n ? 'success' : 'error', $n ? 'Request deleted.' : 'Pending requests cannot be deleted. Approve or reject them first.');
            }
        } catch (Throwable $e) {
            try { mysqli_rollback($conn); } catch (Throwable $e2) {}
            adm_flash('error', 'Something went wrong: ' . $e->getMessage());
        }
    }
    header("Location: password-reset-requests.php");
    exit();
}

$flash = $_SESSION['adm_flash'] ?? null;
unset($_SESSION['adm_flash']);

$stats = ['Pending' => 0, 'Resolved' => 0, 'Rejected' => 0];
$res = mysqli_query($conn, "SELECT status, COUNT(*) c FROM student_password_reset_requests GROUP BY status");
while ($res && ($x = mysqli_fetch_assoc($res))) $stats[$x['status']] = (int)$x['c'];
$total = array_sum($stats);

$list = [];
$res = mysqli_query($conn, "SELECT r.*, a.full_name AS acc_name, a.id AS acc_id FROM student_password_reset_requests r LEFT JOIN student_accounts a ON a.student_id=r.student_id AND a.email=r.email ORDER BY (r.status='Pending') DESC, r.id DESC");
while ($res && ($x = mysqli_fetch_assoc($res))) $list[] = $x;
$label = ['Pending' => 'Pending', 'Resolved' => 'Approved', 'Rejected' => 'Rejected'];
$badge = ['Pending' => 'b-amber', 'Resolved' => 'b-green', 'Rejected' => 'b-red'];
$icon  = ['Pending' => 'fa-clock', 'Resolved' => 'fa-circle-check', 'Rejected' => 'fa-circle-xmark'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Password Reset Requests</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
  .ux {
    --p: #4f46e5;
    --p-soft: #eef2ff;
    --ink: #0f172a;
    --muted: #64748b;
    --line: #e2e8f0;
    --bg: #f8fafc;
    color: var(--ink);
  }

  .ux * {
    box-sizing: border-box;
  }

  .ux-hero {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    padding: 26px 28px;
    margin-bottom: 22px;
    border-radius: 22px;
    color: #fff;
    background: linear-gradient(120deg, #312e81 0%, #4f46e5 55%, #7c3aed 100%);
    box-shadow: 0 18px 40px rgba(79, 70, 229, .25);
  }

  .ux-hero h1 {
    font-size: 24px;
    font-weight: 800;
    margin: 0 0 4px;
    color: #fff;
  }

  .ux-hero p {
    margin: 0;
    color: rgba(255, 255, 255, .8);
    font-size: 14px;
  }

  .ux-hero .tag {
    background: rgba(255, 255, 255, .16);
    border-radius: 999px;
    padding: 8px 16px;
    font-weight: 700;
    font-size: 13px;
  }

  .ux-stats {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    margin-bottom: 22px;
  }

  .ux-stat {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, .04);
  }

  .ux-stat .ic {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    font-size: 18px;
  }

  .ux-stat .num {
    font-size: 26px;
    font-weight: 800;
    line-height: 1;
  }

  .ux-stat .lab {
    font-size: 12.5px;
    color: var(--muted);
    font-weight: 600;
    margin-top: 4px;
  }

  .ic-amber {
    background: #fffbeb;
    color: #d97706;
  }

  .ic-green {
    background: #ecfdf5;
    color: #059669;
  }

  .ic-red {
    background: #fef2f2;
    color: #dc2626;
  }

  .ic-blue {
    background: var(--p-soft);
    color: var(--p);
  }

  .ic-grey {
    background: #f1f5f9;
    color: #475569;
  }

  .ux-alert {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 14px 18px;
    border-radius: 14px;
    margin-bottom: 18px;
    font-weight: 600;
    font-size: 14px;
    border: 1px solid;
  }

  .ux-alert.success {
    background: #f0fdf4;
    color: #166534;
    border-color: #bbf7d0;
  }

  .ux-alert.error {
    background: #fef2f2;
    color: #991b1b;
    border-color: #fecaca;
  }

  .ux-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 20px;
    padding: 22px;
    box-shadow: 0 10px 30px rgba(15, 23, 42, .05);
    margin-bottom: 22px;
  }

  .ux-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 18px;
  }

  .ux-search {
    position: relative;
    flex: 1 1 280px;
    max-width: 420px;
  }

  .ux-search i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
  }

  .ux-search input {
    width: 100%;
    height: 46px;
    border: 1.5px solid var(--line);
    border-radius: 12px;
    padding: 0 16px 0 42px;
    font-size: 14px;
  }

  .ux-search input:focus {
    outline: 0;
    border-color: var(--p);
    box-shadow: 0 0 0 4px rgba(79, 70, 229, .12);
  }

  .ux-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    background: #f1f5f9;
    padding: 5px;
    border-radius: 14px;
  }

  .ux-chip {
    border: 0;
    background: transparent;
    border-radius: 10px;
    padding: 8px 14px;
    font-weight: 700;
    font-size: 13px;
    color: var(--muted);
    cursor: pointer;
  }

  .ux-chip.active {
    background: #fff;
    color: var(--p);
    box-shadow: 0 4px 12px rgba(15, 23, 42, .08);
  }

  .ux-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--line);
    border-radius: 16px;
  }

  .ux-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 860px;
  }

  .ux-table th {
    background: #f8fafc;
    text-align: left;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .5px;
    color: var(--muted);
    font-weight: 800;
    padding: 14px 16px;
    border-bottom: 1px solid var(--line);
    white-space: nowrap;
  }

  .ux-table td {
    padding: 14px 16px;
    border-bottom: 1px solid #f1f5f9;
    font-size: 14px;
    vertical-align: middle;
  }

  .ux-table tr:last-child td {
    border-bottom: 0;
  }

  .ux-table tbody tr:hover {
    background: #fafbff;
  }

  .ux-person {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .ux-av {
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-weight: 800;
    font-size: 14px;
    color: var(--p);
    background: var(--p-soft);
  }

  .ux-person b {
    display: block;
    font-size: 14px;
  }

  .ux-person small {
    color: var(--muted);
    font-size: 12.5px;
  }

  .ux-mono {
    font-family: ui-monospace, Consolas, monospace;
    font-weight: 700;
    font-size: 13px;
  }

  .ux-muted {
    color: var(--muted);
    font-size: 13px;
  }

  .ux-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
  }

  .b-amber {
    background: #fffbeb;
    color: #b45309;
  }

  .b-green {
    background: #ecfdf5;
    color: #047857;
  }

  .b-red {
    background: #fef2f2;
    color: #b91c1c;
  }

  .b-grey {
    background: #f1f5f9;
    color: #475569;
  }

  .b-blue {
    background: var(--p-soft);
    color: #4338ca;
  }

  .ux-proof {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
  }

  .ux-actions {
    display: flex;
    gap: 6px;
    justify-content: flex-end;
  }

  .ux-actions form {
    margin: 0;
  }

  .ux-ib {
    width: 36px;
    height: 36px;
    border: 0;
    border-radius: 10px;
    display: grid;
    place-items: center;
    cursor: pointer;
    font-size: 14px;
    transition: .2s;
  }

  .ib-view {
    background: var(--p-soft);
    color: var(--p);
  }

  .ib-ok {
    background: #ecfdf5;
    color: #059669;
  }

  .ib-no {
    background: #fef2f2;
    color: #dc2626;
  }

  .ib-del {
    background: #f1f5f9;
    color: #475569;
  }

  .ib-warn {
    background: #fffbeb;
    color: #d97706;
  }

  .ux-ib:hover {
    transform: translateY(-2px);
    filter: brightness(.96);
  }

  .ux-empty {
    text-align: center;
    padding: 50px 10px;
    color: var(--muted);
  }

  .ux-empty i {
    font-size: 38px;
    display: block;
    margin-bottom: 10px;
    color: #cbd5e1;
  }

  .ux-count {
    margin-top: 14px;
    font-size: 13px;
    color: var(--muted);
  }

  dialog.ux-dialog {
    border: 0;
    border-radius: 22px;
    padding: 0;
    width: min(560px, 92vw);
    box-shadow: 0 30px 80px rgba(15, 23, 42, .35);
  }

  dialog.ux-dialog::backdrop {
    background: rgba(15, 23, 42, .55);
    backdrop-filter: blur(3px);
  }

  .ux-dhead {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 24px;
    background: linear-gradient(120deg, #312e81, #4f46e5);
    color: #fff;
  }

  .ux-dhead h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 800;
    color: #fff;
  }

  .ux-dclose {
    border: 0;
    background: rgba(255, 255, 255, .18);
    color: #fff;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    cursor: pointer;
  }

  .ux-dbody {
    padding: 22px 24px 26px;
  }

  .ux-kv {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 20px;
  }

  .ux-kv div {
    background: var(--bg);
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 10px 14px;
  }

  .ux-kv small {
    display: block;
    color: var(--muted);
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .4px;
  }

  .ux-kv span {
    font-weight: 700;
    font-size: 14px;
    word-break: break-all;
  }

  .ux-tl {
    list-style: none;
    margin: 0;
    padding: 0;
    position: relative;
  }

  .ux-tl li {
    position: relative;
    padding: 0 0 18px 44px;
  }

  .ux-tl li::before {
    content: "";
    position: absolute;
    left: 14px;
    top: 30px;
    bottom: 0;
    width: 2px;
    background: var(--line);
  }

  .ux-tl li:last-child {
    padding-bottom: 0;
  }

  .ux-tl li:last-child::before {
    display: none;
  }

  .ux-tl .dot {
    position: absolute;
    left: 0;
    top: 0;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 12px;
    background: #f1f5f9;
    color: #94a3b8;
  }

  .ux-tl li.ok .dot {
    background: #dcfce7;
    color: #16a34a;
  }

  .ux-tl b {
    display: block;
    font-size: 14px;
  }

  .ux-tl small {
    color: var(--muted);
    font-size: 12.5px;
  }

  .ux-note {
    margin-top: 18px;
    padding: 12px 14px;
    border-radius: 12px;
    background: var(--p-soft);
    color: #3730a3;
    font-size: 13px;
    line-height: 1.5;
  }
</style>
</head>
<body>
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">

        <a class="navbar-brand brand-logo me-5" href="index.php">
          <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
        </a>

        <a class="navbar-brand brand-logo-mini" href="index.php">
          <img src="images/logo-mini.png" alt="logo"/>
        </a>
      </div>

      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
          <span class="ti-view-list"></span>
        </button>


        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item nav-profile dropdown">
            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
            
            </div>
          </li>
        </ul>

        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="ti-view-list"></span>
        </button>
      </div>
    </nav>


    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>
        
      <div class="main-panel">
          <div class="content-wrapper">
            <div class="ux">

              <div class="ux-hero">
                <div>
                  <h1><i class="fa-solid fa-key"></i> Password Reset Requests</h1>
                  <p>Students reach this list only after proving their email with an OTP. The new password works only after you approve it.</p>
                </div>
                <span class="tag"><i class="fa-solid fa-shield-halved"></i> Email verified + admin approval</span>
              </div>

              <?php if ($flash): ?>
                <div class="ux-alert <?= $flash['t'] === 'success' ? 'success' : 'error'; ?>">
                  <i class="fa-solid <?= $flash['t'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                  <span><?= ah($flash['m']); ?></span>
                </div>
              <?php endif; ?>

              <div class="ux-stats">
                <div class="ux-stat">
                  <div class="ic ic-amber"><i class="fa-solid fa-clock"></i></div>
                  <div>
                    <div class="num"><?= $stats['Pending']; ?></div>
                    <div class="lab">Waiting for approval</div>
                  </div>
                </div>
                <div class="ux-stat">
                  <div class="ic ic-green"><i class="fa-solid fa-circle-check"></i></div>
                  <div>
                    <div class="num"><?= $stats['Resolved']; ?></div>
                    <div class="lab">Approved</div>
                  </div>
                </div>
                <div class="ux-stat">
                  <div class="ic ic-red"><i class="fa-solid fa-circle-xmark"></i></div>
                  <div>
                    <div class="num"><?= $stats['Rejected']; ?></div>
                    <div class="lab">Rejected</div>
                  </div>
                </div>
                <div class="ux-stat">
                  <div class="ic ic-blue"><i class="fa-solid fa-inbox"></i></div>
                  <div>
                    <div class="num"><?= $total; ?></div>
                    <div class="lab">All requests</div>
                  </div>
                </div>
              </div>

              <div class="ux-card">
                <div class="ux-toolbar">
                  <div class="ux-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="uxSearch" placeholder="Search name, student ID or email">
                  </div>
                  <div class="ux-chips">
                    <button type="button" class="ux-chip active" data-filter="Pending">Pending</button>
                    <button type="button" class="ux-chip" data-filter="Resolved">Approved</button>
                    <button type="button" class="ux-chip" data-filter="Rejected">Rejected</button>
                    <button type="button" class="ux-chip" data-filter="all">All</button>
                  </div>
                </div>

                <div class="ux-table-wrap">
                  <table class="ux-table">
                    <thead>
                      <tr>
                        <th>Student</th>
                        <th>Student ID</th>
                        <th>Requested</th>
                        <th>Email verified</th>
                        <th>Account</th>
                        <th>Status</th>
                        <th style="text-align:right">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($list as $r):
                        $nm = $r['acc_name'] ?: 'Unknown student';
                        $info = [
                          'name' => $nm,
                          'sid' => $r['student_id'],
                          'email' => $r['email'],
                          'status' => $label[$r['status']] ?? $r['status'],
                          'requested' => adm_dt($r['requested_at']),
                          'verified' => $r['email_verified_at'] ? adm_dt($r['email_verified_at']) : '',
                          'reviewed' => $r['reviewed_at'] ? adm_dt($r['reviewed_at']) : '',
                          'by' => $r['reviewed_by'] ?? '',
                          'match' => (bool)$r['acc_id'],
                          'lang' => strtoupper($r['lang'] ?? 'en')
                        ];
                      ?>
                        <tr data-row data-status="<?= ah($r['status']); ?>" data-search="<?= ah(mb_strtolower($nm . ' ' . $r['student_id'] . ' ' . $r['email'])); ?>">
                          <td>
                            <div class="ux-person">
                              <div class="ux-av"><?= ah(adm_initials($nm)); ?></div>
                              <div>
                                <b><?= ah($nm); ?></b>
                                <small><?= ah($r['email']); ?></small>
                              </div>
                            </div>
                          </td>
                          <td><span class="ux-mono"><?= ah($r['student_id']); ?></span></td>
                          <td class="ux-muted"><?= ah(adm_dt($r['requested_at'])); ?></td>
                          <td>
                            <?php if ($r['email_verified_at']): ?>
                              <span class="ux-badge b-green"><i class="fa-solid fa-envelope-circle-check"></i> Verified</span>
                            <?php else: ?>
                              <span class="ux-badge b-grey">Not recorded</span>
                            <?php endif; ?>
                          </td>
                          <td>
                            <?php if ($r['acc_id']): ?>
                              <span class="ux-badge b-blue"><i class="fa-solid fa-link"></i> Matches</span>
                            <?php else: ?>
                              <span class="ux-badge b-red"><i class="fa-solid fa-link-slash"></i> No match</span>
                            <?php endif; ?>
                          </td>
                          <td>
                            <span class="ux-badge <?= $badge[$r['status']] ?? 'b-grey'; ?>">
                              <i class="fa-solid <?= $icon[$r['status']] ?? 'fa-circle'; ?>"></i> <?= ah($label[$r['status']] ?? $r['status']); ?>
                            </span>
                          </td>
                          <td>
                            <div class="ux-actions">
                              <button type="button" class="ux-ib ib-view" title="Details" data-open data-info="<?= ah(json_encode($info, JSON_UNESCAPED_UNICODE)); ?>">
                                <i class="fa-solid fa-eye"></i>
                              </button>
                              <?php if ($r['status'] === 'Pending'): ?>
                                <form method="post" onsubmit="return confirm('Approve this new password? The student can log in with it immediately.');">
                                  <input type="hidden" name="csrf" value="<?= ah($_SESSION['adm_csrf']); ?>">
                                  <input type="hidden" name="id" value="<?= (int)$r['id']; ?>">
                                  <input type="hidden" name="action" value="approve">
                                  <button class="ux-ib ib-ok" title="Approve"><i class="fa-solid fa-check"></i></button>
                                </form>
                                <form method="post" onsubmit="return confirm('Reject this request? The current password stays unchanged.');">
                                  <input type="hidden" name="csrf" value="<?= ah($_SESSION['adm_csrf']); ?>">
                                  <input type="hidden" name="id" value="<?= (int)$r['id']; ?>">
                                  <input type="hidden" name="action" value="reject">
                                  <button class="ux-ib ib-no" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                              <?php else: ?>
                                <form method="post" onsubmit="return confirm('Delete this request?');">
                                  <input type="hidden" name="csrf" value="<?= ah($_SESSION['adm_csrf']); ?>">
                                  <input type="hidden" name="id" value="<?= (int)$r['id']; ?>">
                                  <input type="hidden" name="action" value="delete">
                                  <button class="ux-ib ib-del" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                </form>
                              <?php endif; ?>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                  <div class="ux-empty" id="uxEmpty" style="display:none"><i class="fa-regular fa-folder-open"></i>No requests found.</div>
                </div>
                <div class="ux-count">Showing <span id="uxCount">0</span> requests</div>
              </div>

              <dialog class="ux-dialog" id="uxDialog">
                <div class="ux-dhead">
                  <h3 id="dName">Request</h3>
                  <button type="button" class="ux-dclose" data-close><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="ux-dbody">
                  <div class="ux-kv">
                    <div><small>Student ID</small><span id="dSid"></span></div>
                    <div><small>Status</small><span id="dStatus"></span></div>
                    <div style="grid-column:1/-1"><small>Email</small><span id="dEmail"></span></div>
                  </div>
                  <ul class="ux-tl" id="dTl"></ul>
                  <div class="ux-note"><i class="fa-solid fa-circle-info"></i> The new password is stored hashed. Admins cannot see it. Approving replaces the student's current password with it.</div>
                </div>
              </dialog>

          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="vendors/chart.js/Chart.min.js"></script>
  <script src="js/jquery.cookie.js" type="text/javascript"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/todolist.js"></script>
  <script src="js/dashboard.js"></script>

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();
        const targetMenu = document.querySelector(this.getAttribute("href"));
        if (!targetMenu) return;
        const isOpen = targetMenu.classList.contains("show");
        document.querySelectorAll('#sidebar .submenu.show').forEach(function (m) { if (m !== targetMenu) m.classList.remove("show"); });
        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (i) { if (i !== link) i.setAttribute("aria-expanded", "false"); });
        if (isOpen) { targetMenu.classList.remove("show"); this.setAttribute("aria-expanded", "false"); }
        else { targetMenu.classList.add("show"); this.setAttribute("aria-expanded", "true"); }
      });
    });
    /* open the menu that holds this page */
    const here = document.querySelector('#sidebar a[href="password-reset-requests.php"]');
    if (here) {
      here.classList.add('active');
      const menu = here.closest('.submenu');
      if (menu) {
        menu.classList.add('show');
        const t = document.querySelector('#sidebar .menu-toggle[href="#' + menu.id + '"]');
        if (t) t.setAttribute('aria-expanded', 'true');
      }
    }
  });

  
  /* search + status chips + proof / detail dialog */
  (function () {
    const rows  = Array.from(document.querySelectorAll('[data-row]'));
    const input = document.getElementById('uxSearch');
    const chips = document.querySelectorAll('.ux-chip');
    const count = document.getElementById('uxCount');
    const empty = document.getElementById('uxEmpty');
    let status = chips.length ? chips[0].dataset.filter : 'all';

    function apply() {
      const q = (input ? input.value : '').trim().toLowerCase();
      let shown = 0;
      rows.forEach(function (r) {
        const ok = (status === 'all' || r.dataset.status === status) && (!q || r.dataset.search.indexOf(q) !== -1);
        r.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
      if (count) count.textContent = shown + ' / ' + rows.length;
      if (empty) empty.style.display = shown ? 'none' : '';
    }
    chips.forEach(function (c) {
      c.addEventListener('click', function () {
        chips.forEach(function (x) { x.classList.remove('active'); });
        c.classList.add('active'); status = c.dataset.filter; apply();
      });
    });
    if (input) input.addEventListener('input', apply);
    apply();

    const dlg = document.getElementById('uxDialog');
    document.querySelectorAll('[data-open]').forEach(function (b) {
      b.addEventListener('click', function () {
        const d = JSON.parse(b.dataset.info);
        if (window.uxFill) window.uxFill(d);
        if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
      });
    });
    document.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
    if (dlg) dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  })();

  window.uxFill = function (d) {
    document.getElementById('dName').textContent = d.name;
    document.getElementById('dSid').textContent = d.sid;
    document.getElementById('dStatus').textContent = d.status;
    document.getElementById('dEmail').textContent = d.email;
    function li(ok, icon, title, sub) { return '<li class="' + (ok ? 'ok' : '') + '"><span class="dot"><i class="fa-solid ' + icon + '"></i></span><b>' + title + '</b><small>' + sub + '</small></li>'; }
    var h = li(true, 'fa-key', 'New password requested', d.requested + ' · language ' + d.lang);
    h += li(!!d.verified, 'fa-envelope-circle-check', 'Email verified with OTP', d.verified || 'Not recorded');
    h += li(d.match, 'fa-link', d.match ? 'Matches an active student account' : 'No active account matches', d.match ? 'Student ID and email agree' : 'Reject this request');
    if (d.status === 'Approved') h += li(true, 'fa-user-check', 'Approved by ' + (d.by || 'admin'), d.reviewed || '—');
    else if (d.status === 'Rejected') h += li(false, 'fa-user-xmark', 'Rejected by ' + (d.by || 'admin'), d.reviewed || '—');
    else h += li(false, 'fa-hourglass-half', 'Waiting for university approval', 'Old password still active');
    document.getElementById('dTl').innerHTML = h;
  };

  </script>
  </body>

</html>