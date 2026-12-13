<?php
/* Page frame for the new admin pages. Set $umTitle, $umSub, $umIcon before including. */
$umTitle = $umTitle ?? 'Admin';
$umSub   = $umSub ?? '';
$umIcon  = $umIcon ?? 'fa-folder';
$umFlash = um_flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title><?= um_e($umTitle) ?></title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
    .main-panel .content-wrapper{padding-left:14px !important;padding-right:14px !important}
    .um{--ink:#1c2230;--slate:#5d6677;--rule:#dde2ea;--paper:#fff;--maroon:#890c25;--ok:#1f7a4d;--bad:#b42318;--warn:#a15c07;
        max-width:1240px;margin:0 auto;color:var(--ink);font-size:14.5px}
    .um *,.um *::before,.um *::after{box-sizing:border-box}
    .um-head{padding:6px 2px 20px;border-bottom:1px solid var(--rule);margin-bottom:22px}
    .um-head h1{font-family:Georgia,"Times New Roman",serif;font-weight:400;font-size:32px;margin:0 0 8px}
    .um-head p{margin:0;color:var(--slate);max-width:70ch;line-height:1.55}
    .um-card{background:var(--paper);border:1px solid var(--rule);border-radius:10px;padding:20px;margin-bottom:22px}
    .um-card h2{font-size:17px;margin:0 0 14px;font-weight:700}
    .um-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;align-items:end}
    .um label{display:block;font-weight:600;font-size:13px;margin:0 0 5px;color:var(--ink)}
    .um input[type=text],.um input[type=number],.um input[type=date],.um input[type=time],.um input[type=email],.um input[type=password],.um select,.um textarea{
        width:100%;height:42px;border:1px solid var(--rule);border-radius:8px;padding:0 12px;background:#fff;font-size:14px;color:var(--ink)}
    .um textarea{height:auto;padding:10px 12px}
    .um :focus-visible{outline:2px solid var(--maroon);outline-offset:2px}
    .um-btn{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 18px;border-radius:8px;border:1px solid var(--maroon);
        background:var(--maroon);color:#fff;font-weight:700;font-size:14px;cursor:pointer;text-decoration:none;white-space:nowrap}
    .um-btn:hover{background:#6c0a1d;color:#fff;text-decoration:none}
    .um-btn.ghost{background:#fff;color:var(--ink);border-color:var(--rule)}
    .um-btn.ghost:hover{background:#f5f6f8;color:var(--ink)}
    .um-btn.danger{background:#fff;color:var(--bad);border-color:#f0c4c0}
    .um-btn.danger:hover{background:#fdf1f0;color:var(--bad)}
    .um-btn.sm{height:34px;padding:0 12px;font-size:13px}
    .um-table-wrap{overflow-x:auto;border:1px solid var(--rule);border-radius:10px;background:#fff}
    .um table{width:100%;border-collapse:collapse;min-width:640px}
    .um th{background:#f6f7f9;text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--slate);padding:11px 14px;border-bottom:1px solid var(--rule)}
    .um td{padding:11px 14px;border-bottom:1px solid #eef0f4;vertical-align:middle}
    .um tr:last-child td{border-bottom:0}
    .um .empty{padding:28px;text-align:center;color:var(--slate)}
    .um-flash{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:8px;margin-bottom:18px;font-weight:600}
    .um-flash.ok{background:#e9f7ef;color:var(--ok);border:1px solid #bfe5cf}
    .um-flash.err{background:#fdf1f0;color:var(--bad);border:1px solid #f3c9c5}
    .um-pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#eef0f4;color:var(--slate)}
    .um-pill.ok{background:#e9f7ef;color:var(--ok)} .um-pill.warn{background:#fdf3e1;color:var(--warn)} .um-pill.bad{background:#fdf1f0;color:var(--bad)}
    .um-actions{display:flex;gap:8px;flex-wrap:wrap}
    .um-actions form{margin:0}
    .um-note{color:var(--slate);font-size:13px;margin:6px 0 0}
  </style>
</head>
<body>
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
        <a class="navbar-brand brand-logo me-5" href="index.php"><img src="images/nexora-logo.png" class="me-2" alt="logo"/></a>
        <a class="navbar-brand brand-logo-mini" href="index.php"><img src="images/logo-mini.png" alt="logo"/></a>
      </div>
      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize"><span class="fa-solid fa-bars"></span></button>
        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item" style="color:#5d6677;font-size:13px;padding-right:12px"><?= um_e(um_admin_name()) ?> &middot; <?= um_e(RBAC_ROLES[rbac_role()] ?? '') ?></li>
        </ul>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas"><span class="fa-solid fa-bars"></span></button>
      </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
      <?php include __DIR__ . '/sidebar.php'; ?>
      <div class="main-panel">
        <div class="content-wrapper">
          <div class="um">
            <header class="um-head">
              <h1><i class="fa-solid <?= um_e($umIcon) ?>"></i> <?= um_e($umTitle) ?></h1>
              <?php if ($umSub !== ''): ?><p><?= um_e($umSub) ?></p><?php endif; ?>
            </header>
            <?php if ($umFlash): ?>
              <div class="um-flash <?= $umFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="status">
                <i class="fa-solid <?= $umFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= um_e($umFlash['text']) ?></span>
              </div>
            <?php endif; ?>
