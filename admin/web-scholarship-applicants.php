<?php

include("config.php");

/* Authentication */
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

/* Scholarship applicants */
mysqli_set_charset($conn, "utf8mb4");
require_once __DIR__ . '/enroll-lib.php'; 

/* CSRF token */
if (empty($_SESSION['sa_csrf'])) {
    $_SESSION['sa_csrf'] = bin2hex(random_bytes(16));
}
$saCsrf = $_SESSION['sa_csrf'];

/* Labels */
$saTypeLabel = ['student' => 'Nexora student', 'international' => 'International', 'other' => 'Other'];
$saStatuses  = ['new' => 'New', 'review' => 'In Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];

function sa_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saOk   = isset($_POST['csrf']) && hash_equals($saCsrf, (string)$_POST['csrf']);
    $saId   = (int)($_POST['id'] ?? 0);
    $saAct  = (string)($_POST['action'] ?? '');
    $saBack = 'web-scholarship-applicants.php';
    $saQs   = (string)($_POST['back'] ?? '');

    if ($saQs !== '' && preg_match('/^[A-Za-z0-9=&%_.\-+]*$/', $saQs)) {
        $saBack .= '?' . $saQs;
    }

    try {
        if (!$saOk || $saId <= 0) {
            $_SESSION['sa_flash'] = ['danger', 'Invalid request. Please try again.'];

        } elseif ($saAct === 'update') {

            /* ---------- update status / note ---------- */
            $saStatus = (string)($_POST['status'] ?? '');
            $saNote   = trim((string)($_POST['note'] ?? ''));

            if (function_exists('mb_substr')) {
                $saNote = mb_substr($saNote, 0, 2000, 'UTF-8');
            }

            if (!isset($saStatuses[$saStatus])) {
                $_SESSION['sa_flash'] = ['danger', 'Invalid status.'];
            } else {
                /* scholarship percentage */
                $saPctIn = (string)($_POST['approved_percent'] ?? '');
                $saPct   = null;

                if ($saStatus === 'approved') {
                    if (!in_array($saPctIn, ['10', '20', '25', '30', '40', '50', '60', '75', '100'], true)) {
                        $_SESSION['sa_flash'] = ['danger', 'Choose the scholarship percentage (10 to 100%) to approve.'];
                        header('Location: ' . $saBack);
                        exit();
                    }
                    $saPct = (int)$saPctIn;
                }

                $st = mysqli_prepare($conn, "UPDATE scholarship_applications SET status=?, note=?, approved_percent=? WHERE id=?");
                mysqli_stmt_bind_param($st, "ssii", $saStatus, $saNote, $saPct, $saId);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);

                $saMsg = 'Application #' . $saId . ' updated.';

                /* the new scholarship % goes straight into the student's semester fees */
                try {
                    en_ensure_schema($conn);
                    $saApp  = um_q($conn, "SELECT student_ref, email FROM scholarship_applications WHERE id=?", 'i', [$saId]);
                    $saUp   = 0;
                    $saKept = 0;

                    foreach ($saApp ? en_students_of_application($conn, $saApp[0]) : [] as $saStu) {
                        $r = en_apply_scholarship($conn, $saStu);
                        $saUp   += $r['updated'];
                        $saKept += $r['kept'];
                    }

                    if ($saUp) {
                        $saMsg .= ' Semester fees recalculated for ' . $saUp . ' semester(s) of this student.';
                    }

                    if ($saKept) {
                        $saMsg .= ' ' . $saKept . ' semester(s) already paid by the student were kept as they are.';
                    }
                } catch (Throwable $e) {
                    error_log('[web-scholarship-applicants] fees: ' . $e->getMessage());
                }

                $_SESSION['sa_flash'] = ['success', $saMsg];
            }

        } elseif ($saAct === 'delete') {

            /* ---------- delete application ---------- */
            $st = mysqli_prepare($conn, "DELETE FROM scholarship_applications WHERE id=?");
            mysqli_stmt_bind_param($st, "i", $saId);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);

            $_SESSION['sa_flash'] = ['success', 'Application #' . $saId . ' deleted.'];
        }
    } catch (Throwable $e) {
        error_log('[web-scholarship-applicants] ' . $e->getMessage());
        $_SESSION['sa_flash'] = ['danger', 'Something went wrong. Please try again.'];
    }

    header("Location: " . $saBack);
    exit();
}

$saFlash = $_SESSION['sa_flash'] ?? null;
unset($_SESSION['sa_flash']);

/* ---------- filters ---------- */
$saQ      = trim((string)($_GET['q'] ?? ''));
$saFilter = (string)($_GET['status'] ?? '');

if (!isset($saStatuses[$saFilter])) {
    $saFilter = '';
}

$saPage = max(1, (int)($_GET['page'] ?? 1));
$saPer  = 15;

$saWhere  = [];
$saParams = [];
$saTypes  = '';

if ($saFilter !== '') {
    $saWhere[]  = "status = ?";
    $saParams[] = $saFilter;
    $saTypes   .= 's';
}

if ($saQ !== '') {
    $saWhere[] = "(CONCAT(first_name,' ',last_name) LIKE ? OR email LIKE ? OR phone LIKE ? OR country LIKE ? OR citizenship LIKE ? OR college LIKE ? OR scholarship_type LIKE ? OR student_ref LIKE ? OR ref_no LIKE ?)";
    $like      = '%' . $saQ . '%';

    for ($i = 0; $i < 9; $i++) {
        $saParams[] = $like;
        $saTypes   .= 's';
    }
}

$saWhereSql = $saWhere ? ' WHERE ' . implode(' AND ', $saWhere) : '';

/* ---------- list data ---------- */
$saRows  = [];
$saTotal = 0;
$saCount = ['new' => 0, 'review' => 0, 'approved' => 0, 'rejected' => 0];
$saError = '';

try {
    /* counts per status */
    $res = mysqli_query($conn, "SELECT status, COUNT(*) c FROM scholarship_applications GROUP BY status");

    while ($res && ($r = mysqli_fetch_assoc($res))) {
        if (isset($saCount[$r['status']])) {
            $saCount[$r['status']] = (int)$r['c'];
        }
    }

    /* total rows for the current filter */
    $st = mysqli_prepare($conn, "SELECT COUNT(*) FROM scholarship_applications" . $saWhereSql);

    if ($saParams) {
        mysqli_stmt_bind_param($st, $saTypes, ...$saParams);
    }

    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $saTotal);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);

    /* pagination */
    $saPages = max(1, (int)ceil($saTotal / $saPer));

    if ($saPage > $saPages) {
        $saPage = $saPages;
    }

    $saOffset = ($saPage - 1) * $saPer;

    /* rows of the current page */
    $st = mysqli_prepare($conn, "SELECT * FROM scholarship_applications" . $saWhereSql . " ORDER BY applied_at DESC, id DESC LIMIT ? OFFSET ?");
    $p2 = array_merge($saParams, [$saPer, $saOffset]);
    mysqli_stmt_bind_param($st, $saTypes . 'ii', ...$p2);
    mysqli_stmt_execute($st);
    $rs = mysqli_stmt_get_result($st);

    while ($r = mysqli_fetch_assoc($rs)) {
        $saRows[] = $r;
    }

    mysqli_stmt_close($st);
} catch (Throwable $e) {
    error_log('[web-scholarship-applicants] ' . $e->getMessage());
    $saError = 'Could not load applications. Check that the table scholarship_applications exists.';
    $saPages = 1;
}

$saAllTotal = array_sum($saCount);

/* ---------- URL helper ---------- */
function sa_url($over = [])
{
    $q = array_merge([
        'q'      => $_GET['q'] ?? '',
        'status' => $_GET['status'] ?? '',
        'page'   => $_GET['page'] ?? 1
    ], $over);

    foreach ($q as $k => $v) {
        if ($v === '' || $v === null || ($k === 'page' && (int)$v <= 1)) {
            unset($q[$k]);
        }
    }

    return 'web-scholarship-applicants.php' . ($q ? '?' . http_build_query($q) : '');
}

$saBackQs = (string)($_SERVER['QUERY_STRING'] ?? '');
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Scholarship Applicants</title>

    <!-- Stylesheets and favicon -->
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">
    <style>
        .sa-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }

        .sa-head h3 {
            margin: 0;
            font-weight: 700;
        }

        .sa-head p {
            margin: 2px 0 0;
            color: #6c7293;
        }

        .sa-stats {
            display: grid;
            grid-template-columns: repeat(4,1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .sa-stat {
            display: block;
            background: #fff;
            border-radius: 10px;
            padding: 16px 18px;
            border-left: 4px solid #8b1538;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
            text-decoration: none !important;
            color: inherit;
        }

        .sa-stat small {
            display: block;
            color: #6c7293;
            text-transform: uppercase;
            letter-spacing: .04em;
            font-size: 11px;
            font-weight: 700;
        }

        .sa-stat b {
            font-size: 26px;
            color: #1f2430;
        }

        .sa-stat.active {
            box-shadow: 0 0 0 2px #8b1538;
        }

        .sa-stat.s-new {
            border-color: #2563eb;
        }

        .sa-stat.s-review {
            border-color: #f59e0b;
        }

        .sa-stat.s-approved {
            border-color: #16a34a;
        }

        .sa-stat.s-rejected {
            border-color: #dc2626;
        }

        .sa-card {
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
            padding: 20px;
        }

        .sa-filter {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .sa-filter input,
        .sa-filter select {
            height: 40px;
            border: 1px solid #dfe3ea;
            border-radius: 6px;
            padding: 0 12px;
            font-size: 14px;
        }

        .sa-filter input {
            flex: 1;
            min-width: 220px;
        }

        .sa-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 40px;
            padding: 0 16px;
            border: 0;
            border-radius: 6px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            background: #8b1538;
            color: #fff;
            text-decoration: none !important;
        }

        .sa-btn:hover {
            background: #5c0e25;
            color: #fff;
        }

        .sa-btn.ghost {
            background: #f1f3f7;
            color: #374151;
        }

        .sa-btn.sm {
            height: 32px;
            padding: 0 12px;
            font-size: 13px;
        }

        .sa-btn.danger {
            background: #fee2e2;
            color: #b91c1c;
        }

        .sa-table-wrap {
            overflow-x: auto;
        }

        .sa-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .sa-table th {
            text-align: left;
            padding: 11px 12px;
            background: #f8f9fc;
            color: #6c7293;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .04em;
            white-space: nowrap;
        }

        .sa-table td {
            padding: 12px;
            border-top: 1px solid #eef0f5;
            vertical-align: middle;
        }

        .sa-name b {
            display: block;
            color: #1f2430;
        }

        .sa-name span {
            color: #6c7293;
            font-size: 13px;
        }

        .sa-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .sa-badge.new {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .sa-badge.review {
            background: #fef3c7;
            color: #b45309;
        }

        .sa-badge.approved {
            background: #dcfce7;
            color: #15803d;
        }

        .sa-badge.rejected {
            background: #fee2e2;
            color: #b91c1c;
        }

        .sa-actions {
            display: flex;
            gap: 6px;
            white-space: nowrap;
        }

        .sa-actions form {
            margin: 0;
        }

        .sa-empty {
            text-align: center;
            padding: 40px 10px;
            color: #6c7293;
        }

        .sa-alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .sa-alert.success {
            background: #dcfce7;
            color: #166534;
        }

        .sa-alert.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .sa-pager {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 16px;
            color: #6c7293;
            font-size: 13px;
        }

        .sa-pager div {
            display: flex;
            gap: 6px;
        }

        .sa-pager a,
        .sa-pager span.cur {
            padding: 6px 12px;
            border-radius: 6px;
            background: #f1f3f7;
            color: #374151;
            text-decoration: none;
            font-weight: 600;
        }

        .sa-pager span.cur {
            background: #8b1538;
            color: #fff;
        }

        /* modal */
        .sa-modal {
            position: fixed;
            inset: 0;
            background: rgba(15,23,42,.55);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2000;
            padding: 16px;
        }

        .sa-modal.open {
            display: flex;
        }

        .sa-dialog {
            background: #fff;
            border-radius: 12px;
            width: 100%;
            max-width: 640px;
            max-height: 92vh;
            overflow: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,.3);
        }

        .sa-dialog header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 22px;
            border-bottom: 1px solid #eef0f5;
        }

        .sa-dialog header h4 {
            margin: 0;
            font-size: 18px;
        }

        .sa-x {
            border: 0;
            background: none;
            font-size: 22px;
            cursor: pointer;
            color: #6c7293;
            line-height: 1;
        }

        .sa-body {
            padding: 20px 22px;
        }

        .sa-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px 18px;
            margin-bottom: 18px;
        }

        .sa-grid div small {
            display: block;
            color: #6c7293;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .04em;
            font-weight: 700;
        }

        .sa-grid div span {
            font-size: 15px;
            color: #1f2430;
            word-break: break-word;
        }

        .sa-body label {
            display: block;
            font-weight: 700;
            font-size: 13px;
            margin: 12px 0 6px;
        }

        .sa-body select,
        .sa-body textarea {
            width: 100%;
            border: 1px solid #dfe3ea;
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 14px;
        }

        .sa-foot {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 18px;
        }

        .sa-type {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-style: normal;
            font-weight: 700;
            background: #f1f3f7;
            color: #374151;
        }

        .sa-type.international {
            background: #e0f2fe;
            color: #0369a1;
        }

        .sa-type.verified {
            background: #dcfce7;
            color: #15803d;
        }

        .sa-ref {
            font-family: ui-monospace,Menlo,Consolas,monospace;
            font-size: 12.5px;
            white-space: nowrap;
            color: #1f2430;
        }

        .sa-score {
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .sa-score.hi {
            background: #fee2e2;
            color: #b91c1c;
        }

        .sa-score.mid {
            background: #fef3c7;
            color: #b45309;
        }

        .sa-score.lo {
            background: #f1f3f7;
            color: #374151;
        }

        .sa-fin-title {
            margin: 4px 0 12px;
            padding-top: 14px;
            border-top: 1px solid #eef0f5;
            font-weight: 700;
            color: #8b1538;
        }

        @media (max-width:991px) {
            .sa-stats {
                grid-template-columns: repeat(2,1fr);
            }
        }

        @media (max-width:575px) {
            .sa-grid {
                grid-template-columns: 1fr;
            }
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
                    <div class="sa-head">
                        <div>
                            <h3>Scholarship Applications</h3>
                            <p>Applications submitted from the scholarship form. Review, approve or reject them here.</p>
                        </div>
                    </div>

                    <?php if ($saFlash): ?>
                        <div class="sa-alert <?= sa_e($saFlash[0]) ?>"><?= sa_e($saFlash[1]) ?></div>
                    <?php endif; ?>
                    <?php if ($saError): ?>
                        <div class="sa-alert danger"><?= sa_e($saError) ?></div>
                    <?php endif; ?>

                    <div class="sa-stats">
                        <?php foreach ($saStatuses as $k => $label): ?>
                            <a class="sa-stat s-<?= $k ?><?= $saFilter === $k ? ' active' : '' ?>" href="<?= sa_e(sa_url(['status' => $saFilter === $k ? '' : $k, 'page' => 1])) ?>">
                                <small><?= sa_e($label) ?></small>
                                <b><?= (int)$saCount[$k] ?></b>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="sa-card">
                        <form class="sa-filter" method="get" action="web-scholarship-applicants.php">
                            <input type="text" name="q" value="<?= sa_e($saQ) ?>" placeholder="Search name, email, reference no., phone, country...">
                            <select name="status">
                                <option value="">All status (<?= (int)$saAllTotal ?>)</option>
                                <?php foreach ($saStatuses as $k => $label): ?>
                                    <option value="<?= $k ?>"<?= $saFilter === $k ? ' selected' : '' ?>><?= sa_e($label) ?> (<?= (int)$saCount[$k] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <button class="sa-btn" type="submit">
                                <i class="fa-solid fa-magnifying-glass"></i> Search
                            </button>
                            <?php if ($saQ !== '' || $saFilter !== ''): ?>
                                <a class="sa-btn ghost" href="web-scholarship-applicants.php">Reset</a>
                            <?php endif; ?>
                        </form>

                        <div class="sa-table-wrap">
                            <table class="sa-table">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Applicant</th>
                                        <th>Scholarship</th>
                                        <th>Country</th>
                                        <th>GPA</th>
                                        <th>Need score</th>
                                        <th>Applied</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$saRows): ?>
                                        <tr>
                                            <td colspan="9" class="sa-empty">No applications found.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($saRows as $r):
                                        $full = trim($r['first_name'] . ' ' . $r['last_name']);
                                        $data = [
                                            'id'           => (int)$r['id'],
                                            'name'         => $full,
                                            'email'        => $r['email'],
                                            'phone'        => $r['phone'],
                                            'dob'          => $r['dob'],
                                            'gender'       => $r['gender'],
                                            'country'      => $r['country'],
                                            'citizenship'  => $r['citizenship'],
                                            'college'      => $r['college'],
                                            'gpa'          => $r['gpa'],
                                            'applied'      => $r['applied_at'],
                                            'ip'           => $r['ip_address'],
                                            'status'       => $r['status'],
                                            'note'         => (string)$r['note'],
                                            'type'         => $r['applicant_type'] ?? '',
                                            'ref'          => $r['student_ref'] ?? '',
                                            'scholarship'  => $r['scholarship_type'] ?? '',
                                            'currency'     => $r['currency'] ?? '',
                                            'income'       => $r['family_income'] ?? '',
                                            'source'       => $r['income_source'] ?? '',
                                            'members'      => $r['family_members'] ?? '',
                                            'dependents'   => $r['dependents'] ?? '',
                                            'expense'      => $r['monthly_expense'] ?? '',
                                            'assets'       => $r['assets'] ?? '',
                                            'loan'         => isset($r['has_loan']) ? ((int)$r['has_loan'] ? 'Yes' : 'No') : '',
                                            'loan_details' => $r['loan_details'] ?? '',
                                            'reason'       => $r['reason'] ?? '',
                                            'score'        => $r['need_score'] ?? '',
                                            'ref_no'       => $r['ref_no'] ?? '',
                                            'verified'     => !empty($r['email_verified']),
                                            'suggest'      => (isset($r['need_score']) && ($r['family_income'] ?? 0) > 0) ? en_suggest_percent($r['need_score']) : '',
                                            'percent'      => isset($r['approved_percent']) && $r['approved_percent'] !== null ? (string)(int)$r['approved_percent'] : '',
                                        ];
                                    ?>
                                        <tr>
                                            <td>
                                                <b class="sa-ref"><?= sa_e(($r['ref_no'] ?? '') ?: '#' . (int)$r['id']) ?></b>
                                            </td>
                                            <td class="sa-name"><b><?= sa_e($full) ?></b>
                                                <span><?= sa_e($r['email']) ?></span>
                                                <?php if (!empty($r['applicant_type'])): ?>
                                                    <em class="sa-type <?= sa_e($r['applicant_type']) ?>"><?= sa_e($saTypeLabel[$r['applicant_type']] ?? 'Other') ?></em>
                                                <?php endif; ?>
                                                <?php if (!empty($r['email_verified'])): ?>
                                                    <em class="sa-type verified"><i class="fa-solid fa-circle-check"></i> Email verified</em>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= sa_e(($r['scholarship_type'] ?? '') ?: '-') ?></td>
                                            <td><?= sa_e($r['country'] ?: '-') ?></td>
                                            <td><?= sa_e($r['gpa'] ?: '-') ?></td>
                                            <td>
                                                <?php if (isset($r['need_score']) && ($r['family_income'] ?? 0) > 0):
                                                    $ns = (int)$r['need_score'];
                                                ?>
                                                    <span class="sa-score <?= $ns >= 70 ? 'hi' : ($ns >= 40 ? 'mid' : 'lo') ?>"><?= $ns ?>/100</span>
                                                    <?php $sg = en_suggest_percent($ns); ?>
                                                    <br><small style="color:#5d6677"><?= $sg ? 'Suggested ' . $sg . '%' : 'Not eligible' ?></small>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td><?= sa_e(date('d M Y', strtotime($r['applied_at']))) ?></td>
                                            <td>
                                                <span class="sa-badge <?= sa_e($r['status']) ?>"><?= sa_e($saStatuses[$r['status']] ?? $r['status']) ?></span>
                                                <?php if ($r['status'] === 'approved' && !empty($r['approved_percent'])): ?>
                                                    <b><?= (int)$r['approved_percent'] ?>%</b>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="sa-actions">
                                                    <button type="button" class="sa-btn sm" data-sa-view="<?= sa_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)) ?>">
                                                        <i class="fa-solid fa-eye"></i> View
                                                    </button>
                                                    <form method="post" action="web-scholarship-applicants.php" onsubmit="return confirm('Delete this application permanently?');">
                                                        <input type="hidden" name="csrf" value="<?= sa_e($saCsrf) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                        <input type="hidden" name="back" value="<?= sa_e($saBackQs) ?>">
                                                        <button type="submit" class="sa-btn sm danger" title="Delete">
                                                            <i class="fa-solid fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="sa-pager">
                            <span>Showing <?= $saRows ? ($saOffset + 1) . '–' . ($saOffset + count($saRows)) : 0 ?> of <?= (int)$saTotal ?></span>
                            <?php if ($saPages > 1): ?>
                                <div>
                                    <?php if ($saPage > 1): ?>
                                        <a href="<?= sa_e(sa_url(['page' => $saPage - 1])) ?>">&laquo; Prev</a>
                                    <?php endif; ?>
                                    <span class="cur"><?= (int)$saPage ?> / <?= (int)$saPages ?></span>
                                    <?php if ($saPage < $saPages): ?>
                                        <a href="<?= sa_e(sa_url(['page' => $saPage + 1])) ?>">Next &raquo;</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- View / update modal -->
                    <div class="sa-modal" id="saModal" aria-hidden="true">
                        <div class="sa-dialog" role="dialog" aria-modal="true">
                            <header>
                                <h4>Application <span id="saTitle"></span></h4>
                                <button type="button" class="sa-x" data-sa-close aria-label="Close">&times;</button>
                            </header>
                            <div class="sa-body">
                                <div class="sa-grid">
                                    <div><small>Full name</small><span id="saName"></span></div>
                                    <div><small>Email</small><span id="saEmail"></span></div>
                                    <div><small>Phone</small><span id="saPhone"></span></div>
                                    <div><small>Date of birth</small><span id="saDob"></span></div>
                                    <div><small>Gender</small><span id="saGender"></span></div>
                                    <div><small>Country</small><span id="saCountry"></span></div>
                                    <div><small>Citizenship</small><span id="saCitizen"></span></div>
                                    <div><small>College</small><span id="saCollege"></span></div>
                                    <div><small>GPA</small><span id="saGpa"></span></div>
                                    <div><small>Applied at</small><span id="saApplied"></span></div>
                                    <div><small>Applicant type / ID</small><span id="saType"></span></div>
                                    <div><small>Scholarship</small><span id="saSch"></span></div>
                                </div>
                                <div id="saFin" style="display:none">
                                    <div class="sa-fin-title">Financial statement &middot; Need score 
                                        <b id="saScore"></b>
                                    </div>
                                    <div class="sa-grid">
                                        <div>
                                            <small>Family income / month</small>
                                            <span id="saIncome"></span>
                                        </div>
                                        <div>
                                            <small>Main income source</small>
                                            <span id="saSource"></span>
                                        </div>
                                        <div>
                                            <small>Family members / dependents</small>
                                            <span id="saMembers"></span>
                                        </div>
                                        <div>
                                            <small>Expense / month</small>
                                            <span id="saExpense"></span>
                                        </div>
                                        <div>
                                            <small>Loan</small><span id="saLoan"></span></div>
                                        <div>
                                            <small>Loan details</small>
                                            <span id="saLoanD"></span>
                                        </div>
                                        <div style="grid-column:1/-1">
                                            <small>Assets</small>
                                            <span id="saAssets"></span>
                                        </div>
                                        <div style="grid-column:1/-1">
                                            <small>Reason for scholarship</small>
                                            <span id="saReason" style="white-space:pre-line"></span>
                                        </div>
                                    </div>
                                </div>
                                <form method="post" action="web-scholarship-applicants.php">
                                    <input type="hidden" name="csrf" value="<?= sa_e($saCsrf) ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="id" id="saId" value="">
                                    <input type="hidden" name="back" value="<?= sa_e($saBackQs) ?>">
                                    <label for="saStatus">Status</label>
                                    <select name="status" id="saStatus">
                                        <?php foreach ($saStatuses as $k => $label): ?>
                                            <option value="<?= $k ?>"><?= sa_e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="saPctBox" style="display:none">
                                        <div id="saSuggest" style="display:none;background:#eef6f1;border:1px solid #c7e3d2;color:#1f7a4d;border-radius:8px;padding:8px 12px;margin:4px 0 10px;font-size:13px">
                                            Suggested by the need score: <b id="saSugPct"></b>
                                            <button type="button" id="saSugUse" style="border:0;background:none;color:#890c25;font-weight:700;cursor:pointer;padding:0 4px">Use this</button>
                                            <br><span style="color:#5d6677">Rule: <?= sa_e(en_suggest_rules()) ?>. The % is taken off the student's tuition when they enroll.</span>
                                        </div>
                                        <label for="saPct">Scholarship percentage</label>
                                        <select name="approved_percent" id="saPct">
                                            <option value="">Select</option>
                                            <?php foreach ([10, 20, 25, 30, 40, 50, 60, 75, 100] as $saP): ?>
                                                <option value="<?= $saP ?>"><?= $saP ?>%</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <label for="saNote">Admin note (internal)</label>
                                    <textarea name="note" id="saNote" rows="4" maxlength="2000" placeholder="Write a note about this application..."></textarea>
                                    <div class="sa-foot">
                                        <button type="button" class="sa-btn ghost" data-sa-close>Cancel</button>
                                        <button type="submit" class="sa-btn"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <script>
                        (function() {
                            var modal = document.getElementById('saModal');

                            function set(id, v) {
                                document.getElementById(id).textContent = (v === '' || v == null) ? '-' : v;
                            }

                            function open(d) {
                                document.getElementById('saTitle').textContent = d.ref_no ? d.ref_no : '#' + d.id;
                                set('saName', d.name);
                                set('saEmail', d.email);
                                set('saPhone', d.phone);
                                set('saDob', d.dob);
                                set('saGender', d.gender);
                                set('saCountry', d.country);
                                set('saCitizen', d.citizenship);
                                set('saCollege', d.college);
                                set('saGpa', d.gpa);
                                set('saApplied', d.applied);
                                var tl = {
                                    student: 'Nexora student',
                                    international: 'International',
                                    other: 'Other'
                                };
                                set('saType', (tl[d.type] || '') + (d.ref ? ' · ' + d.ref : '') + (d.verified ? ' · email verified' : ''));
                                set('saSch', d.scholarship);
                                var hasFin = d.income !== '' && d.income != null && parseFloat(d.income) > 0;
                                document.getElementById('saFin').style.display = hasFin ? 'block' : 'none';
                                if (hasFin) {
                                    set('saScore', d.score + '/100');
                                    set('saIncome', d.income + ' ' + d.currency);
                                    set('saSource', d.source);
                                    set('saMembers', d.members + ' / ' + d.dependents);
                                    set('saExpense', d.expense + ' ' + d.currency);
                                    set('saLoan', d.loan);
                                    set('saLoanD', d.loan_details);
                                    set('saAssets', d.assets);
                                    set('saReason', d.reason);
                                }
                                document.getElementById('saId').value = d.id;
                                document.getElementById('saStatus').value = d.status;
                                saSug = d.suggest === '' || d.suggest == null ? null : parseInt(d.suggest, 10);
                                document.getElementById('saSuggest').style.display = saSug !== null ? 'block' : 'none';
                                if (saSug !== null) {
                                    set('saSugPct', saSug ? saSug + '%' : 'not eligible (0%)');
                                    document.getElementById('saSugUse').style.display = saSug ? '' : 'none';
                                }
                                document.getElementById('saPct').value = d.percent || '';
                                document.getElementById('saPctBox').style.display = d.status === 'approved' ? 'block' : 'none';
                                document.getElementById('saNote').value = d.note || '';
                                modal.classList.add('open');
                                modal.setAttribute('aria-hidden', 'false');
                            }
                            var saSug = null;
                            document.getElementById('saStatus').addEventListener('change', function() {
                                document.getElementById('saPctBox').style.display = this.value === 'approved' ? 'block' : 'none';
                                var pct = document.getElementById('saPct');
                                if (this.value === 'approved' && !pct.value && saSug) pct.value = String(saSug);
                            });
                            document.getElementById('saSugUse').addEventListener('click', function() {
                                if (saSug) document.getElementById('saPct').value = String(saSug);
                            });

                            function close() {
                                modal.classList.remove('open');
                                modal.setAttribute('aria-hidden', 'true');
                            }
                            document.addEventListener('click', function(e) {
                                var v = e.target.closest('[data-sa-view]');
                                if (v) {
                                    try {
                                        open(JSON.parse(v.getAttribute('data-sa-view')));
                                    } catch (x) {}
                                    return;
                                }
                                if (e.target.closest('[data-sa-close]') || e.target === modal) close();
                            });
                            document.addEventListener('keydown', function(e) {
                                if (e.key === 'Escape') close();
                            });
                        })();
                    </script>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= Scripts ================= -->
    <script src="vendors/base/vendor.bundle.base.js"></script>
    <script src="vendors/chart.js/Chart.min.js"></script>
    <script src="js/jquery.cookie.js" type="text/javascript"></script>
    <script src="js/off-canvas.js"></script>
    <script src="js/hoverable-collapse.js"></script>
    <script src="js/template.js"></script>
    <script src="js/todolist.js"></script>
    <script src="js/dashboard.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>

    <!-- Sidebar submenu toggle -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function(link) {
                link.addEventListener("click", function(e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute("href");
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains("show");

                    document.querySelectorAll('#sidebar .submenu.show').forEach(function(menu) {
                        if (menu !== targetMenu) {
                            menu.classList.remove("show");
                        }
                    });

                    document.querySelectorAll('#sidebar .menu-toggle').forEach(function(item) {
                        if (item !== link) {
                            item.setAttribute("aria-expanded", "false");
                        }
                    });

                    if (isOpen) {
                        targetMenu.classList.remove("show");
                        this.setAttribute("aria-expanded", "false");
                    } else {
                        targetMenu.classList.add("show");
                        this.setAttribute("aria-expanded", "true");
                    }
                });
            });
        });
    </script>
</body>

</html>