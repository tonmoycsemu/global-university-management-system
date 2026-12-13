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

/* ---------- activate / deactivate an account (POST + CSRF) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if (!adm_csrf_ok()) {
        adm_flash('error', 'Security token expired. Please try again.');
    } elseif ($act === 'activate' || $act === 'deactivate') {
        $new = $act === 'activate' ? 'active' : 'inactive';
        $st = mysqli_prepare($conn, "UPDATE student_accounts SET status=? WHERE id=?");
        mysqli_stmt_bind_param($st, "si", $new, $id);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        adm_flash('success', 'Account ' . ($new === 'active' ? 'activated' : 'deactivated') . '.');
    }
    header("Location: users-list.php");
    exit();
}

$flash = $_SESSION['adm_flash'] ?? null;
unset($_SESSION['adm_flash']);

$list = [];
$res = mysqli_query($conn, "SELECT a.*, r.requested_at AS req_at FROM student_accounts a LEFT JOIN student_registration_requests r ON r.id = a.request_id ORDER BY a.id DESC");
while ($res && ($x = mysqli_fetch_assoc($res))) $list[] = $x;

$total = count($list); $active = 0; $inactive = 0; $proved = 0; $legacy = 0;
foreach ($list as $a) {
    if ($a['status'] === 'active') $active++; else $inactive++;
    if ($a['email_verified_at'] && $a['approved_at']) $proved++;
    if (!$a['email_verified_at']) $legacy++;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Students with Accounts</title>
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
    <!-- Navbar -->
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
        <!-- Brand Logo -->
        <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
            <a class="navbar-brand brand-logo me-5" href="index.php">
                <img src="images/nexora-logo.png" class="me-2" alt="logo" />
            </a>
            <a class="navbar-brand brand-logo-mini" href="index.php">
                <img src="images/logo-mini.png" alt="logo" />
            </a>
        </div>

        <!-- Navbar Menu -->
        <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
            <!-- Sidebar Toggle -->
            <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                <span class="fa-solid fa-bars"></span>
            </button>

            <!-- Right Navbar -->
            <ul class="navbar-nav navbar-nav-right">
                <!-- Profile Dropdown -->
                <li class="nav-item nav-profile dropdown">
                    <div class="dropdown-menu dropdown-menu-right navbar-dropdown"
                         aria-labelledby="profileDropdown">
                    </div>
                </li>
            </ul>

            <!-- Mobile Menu Toggle -->
            <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center"
                    type="button"
                    data-toggle="offcanvas">
                <span class="fa-solid fa-bars"></span>
            </button>
        </div>
    </nav>
    <!-- End Navbar -->

    <!-- Page Body Wrapper -->
    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="ux">

            <div class="ux-hero">
              <div>
                <h1><i class="fa-solid fa-users"></i> Students with Accounts</h1>
                <p>Every student who successfully created an account, with the proof: email verification and university approval.</p>
              </div>
              <span class="tag"><i class="fa-solid fa-badge-check"></i> <?= $proved; ?> fully verified</span>
            </div>

            <?php if ($flash): ?>
              <div class="ux-alert <?= $flash['t'] === 'success' ? 'success' : 'error'; ?>">
                <i class="fa-solid <?= $flash['t'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                <span><?= ah($flash['m']); ?></span>
              </div>
            <?php endif; ?>

            <div class="ux-stats">
              <div class="ux-stat"><div class="ic ic-blue"><i class="fa-solid fa-users"></i></div><div><div class="num"><?= $total; ?></div><div class="lab">Total accounts</div></div></div>
              <div class="ux-stat"><div class="ic ic-green"><i class="fa-solid fa-user-check"></i></div><div><div class="num"><?= $active; ?></div><div class="lab">Active</div></div></div>
              <div class="ux-stat"><div class="ic ic-grey"><i class="fa-solid fa-user-slash"></i></div><div><div class="num"><?= $inactive; ?></div><div class="lab">Inactive</div></div></div>
              <div class="ux-stat"><div class="ic ic-amber"><i class="fa-solid fa-clock-rotate-left"></i></div><div><div class="num"><?= $legacy; ?></div><div class="lab">Created before OTP (no email proof)</div></div></div>
            </div>

            <div class="ux-card">
              <div class="ux-toolbar">
                <div class="ux-search"><i class="fa-solid fa-magnifying-glass"></i><input type="text" id="uxSearch" placeholder="Search name, student ID, email or phone"></div>
                <div class="ux-chips">
                  <button type="button" class="ux-chip active" data-filter="all">All</button>
                  <button type="button" class="ux-chip" data-filter="active">Active</button>
                  <button type="button" class="ux-chip" data-filter="inactive">Inactive</button>
                </div>
              </div>

              <div class="ux-table-wrap">
                <table class="ux-table">
                  <thead>
                    <tr><th>#</th><th>Student</th><th>Student ID</th><th>Phone</th><th>Proof</th><th>Created</th><th>Status</th><th style="text-align:right">Actions</th></tr>
                  </thead>
                  <tbody>
                  <?php foreach ($list as $i => $a):
                      $info = ['name' => $a['full_name'], 'sid' => $a['student_id'], 'email' => $a['email'], 'phone' => $a['phone'], 'status' => $a['status'],
                               'requested' => $a['req_at'] ? adm_dt($a['req_at']) : '', 'verified' => $a['email_verified_at'] ? adm_dt($a['email_verified_at']) : '',
                               'approved' => $a['approved_at'] ? adm_dt($a['approved_at']) : '', 'by' => $a['approved_by'] ?? '', 'created' => adm_dt($a['created_at']),
                               'last' => $a['last_login_at'] ? adm_dt($a['last_login_at']) : '', 'reqid' => (int)$a['request_id']];
                  ?>
                    <tr data-row data-status="<?= ah($a['status']); ?>" data-search="<?= ah(mb_strtolower($a['full_name'] . ' ' . $a['student_id'] . ' ' . $a['email'] . ' ' . $a['phone'])); ?>">
                      <td class="ux-muted"><?= $i + 1; ?></td>
                      <td><div class="ux-person"><div class="ux-av"><?= ah(adm_initials($a['full_name'])); ?></div><div><b><?= ah($a['full_name']); ?></b><small><?= ah($a['email']); ?></small></div></div></td>
                      <td><span class="ux-mono"><?= ah($a['student_id']); ?></span></td>
                      <td class="ux-muted"><?= ah($a['phone']); ?></td>
                      <td>
                        <div class="ux-proof">
                          <?php if ($a['email_verified_at']): ?><span class="ux-badge b-green"><i class="fa-solid fa-envelope-circle-check"></i> Email OTP</span><?php else: ?><span class="ux-badge b-grey"><i class="fa-solid fa-envelope"></i> No email proof</span><?php endif; ?>
                          <?php if ($a['approved_at']): ?><span class="ux-badge b-blue"><i class="fa-solid fa-stamp"></i> Approved</span><?php endif; ?>
                        </div>
                      </td>
                      <td class="ux-muted"><?= ah(adm_dt($a['created_at'])); ?></td>
                      <td><?php if ($a['status'] === 'active'): ?><span class="ux-badge b-green"><i class="fa-solid fa-circle-check"></i> Active</span><?php else: ?><span class="ux-badge b-grey"><i class="fa-solid fa-circle-pause"></i> Inactive</span><?php endif; ?></td>
                      <td>
                        <div class="ux-actions">
                          <button type="button" class="ux-ib ib-view" title="View proof" data-open data-info="<?= ah(json_encode($info, JSON_UNESCAPED_UNICODE)); ?>"><i class="fa-solid fa-file-shield"></i></button>
                          <form method="post" onsubmit="return confirm('<?= $a['status'] === 'active' ? 'Deactivate this account? The student will not be able to log in.' : 'Activate this account?'; ?>');">
                            <input type="hidden" name="csrf" value="<?= ah($_SESSION['adm_csrf']); ?>"><input type="hidden" name="id" value="<?= (int)$a['id']; ?>">
                            <input type="hidden" name="action" value="<?= $a['status'] === 'active' ? 'deactivate' : 'activate'; ?>">
                            <button class="ux-ib <?= $a['status'] === 'active' ? 'ib-warn' : 'ib-ok'; ?>" title="<?= $a['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>"><i class="fa-solid <?= $a['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check'; ?>"></i></button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
                <div class="ux-empty" id="uxEmpty" style="display:none"><i class="fa-regular fa-folder-open"></i>No students found.</div>
              </div>
              <div class="ux-count">Showing <span id="uxCount">0</span> students</div>
            </div>

            <dialog class="ux-dialog" id="uxDialog">
              <div class="ux-dhead"><h3 id="dName">Account proof</h3><button type="button" class="ux-dclose" data-close><i class="fa-solid fa-xmark"></i></button></div>
              <div class="ux-dbody">
                <div class="ux-kv">
                  <div><small>Student ID</small><span id="dSid"></span></div>
                  <div><small>Phone</small><span id="dPhone"></span></div>
                  <div style="grid-column:1/-1"><small>Email</small><span id="dEmail"></span></div>
                </div>
                <ul class="ux-tl" id="dTl"></ul>
                <div class="ux-note" id="dNote"></div>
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
    const here = document.querySelector('#sidebar a[href="users-list.php"]');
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
    document.getElementById('dPhone').textContent = d.phone;
    document.getElementById('dEmail').textContent = d.email;
    function li(ok, icon, title, sub) { return '<li class="' + (ok ? 'ok' : '') + '"><span class="dot"><i class="fa-solid ' + icon + '"></i></span><b>' + title + '</b><small>' + sub + '</small></li>'; }
    var h = li(!!d.requested, 'fa-paper-plane', 'Registration submitted', d.requested || 'Not recorded (old account)');
    h += li(!!d.verified, 'fa-envelope-circle-check', 'Email verified with OTP', d.verified || 'Not recorded (created before OTP was added)');
    h += li(!!d.approved, 'fa-stamp', 'Approved by ' + (d.by || 'the university'), d.approved || 'Not recorded');
    h += li(true, 'fa-user-check', 'Account created', d.created);
    h += li(!!d.last, 'fa-right-to-bracket', 'Last login', d.last || 'Has not logged in yet');
    document.getElementById('dTl').innerHTML = h;
    document.getElementById('dNote').innerHTML = '<i class="fa-solid fa-circle-info"></i> ' +
      (d.verified && d.approved ? 'This account was created legitimately: the student proved ownership of the email and the university approved the request' + (d.reqid ? ' (request #' + d.reqid + ')' : '') + '.'
                                : 'This account has an incomplete proof trail, usually because it was created before email OTP verification existed.');
  };

  </script>
  </body>

</html>
