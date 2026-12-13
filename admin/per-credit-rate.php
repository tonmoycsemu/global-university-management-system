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

mysqli_set_charset($conn, "utf8mb4");
require_once __DIR__ . '/tuition-helpers.php';

$TF_PAGE = 'per-credit-rate.php';
$TF_TYPE = 'credit';
$TF_LANGS = tf_langs();
$tfDbError = tf_check_tables($conn);

/* Section text fields: base => [label, placeholder] (all required in English) */
$PCR_FIELDS = [
    'credit_title'       => ['Section title', 'Per-Credit Tuition (Undergraduate)'],
    'credit_col_in'      => ['In-State column header', 'In-State (per Credit)'],
    'credit_col_out'     => ['Out-of-State column header', 'Out-of-State (per Credit)'],
    'credit_total_label' => ['Total row label', 'Total per Credit'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($tfDbError !== '') {
        tf_flash('danger', $tfDbError);
        tf_back($TF_PAGE);
    }
    if (!tf_csrf_ok()) {
        tf_flash('danger', 'Your session expired. Please try again.');
        tf_back($TF_PAGE);
    }

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        /* ----- Section text ----- */
        case 'settings_save':
            $values = [];
            foreach ($PCR_FIELDS as $base => $f) {
                $values[$base] = tf_post_langs($base);
                if ($values[$base]['en'] === '') {
                    tf_flash('danger', 'English "' . $f[0] . '" is required.');
                    tf_back($TF_PAGE, 'section');
                }
            }
            $currency = trim((string)($_POST['currency_symbol'] ?? ''));
            $ok = tf_save_settings($conn, $TF_TYPE, $values, $currency === '' ? '$' : $currency, $_POST['credit_status'] ?? 'Active');
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Section text saved.' : 'Could not save the section text.');
            tf_back($TF_PAGE, 'section');

        /* ----- Terms ----- */
        case 'term_save':
            $tab = tf_post_langs('tab_label');
            $col = tf_post_langs('col_first');
            if ($tab['en'] === '' || $col['en'] === '') {
                tf_flash('danger', 'English term label and first column header are required.');
                tf_back($TF_PAGE, 'terms');
            }
            $charges = tf_post_rows('charge', $rowError);
            if ($rowError === '') $other = tf_post_rows('other', $rowError);
            if ($rowError === '' && !$charges) $rowError = 'Add at least one fee row to the term.';
            if ($rowError !== '') {
                tf_flash('danger', $rowError);
                tf_back($TF_PAGE, 'terms');
            }
            if ($id > 0 && !tf_rows($conn, "SELECT id FROM tuition_tables WHERE id = ? AND type = 'credit'", 'i', [$id])) {
                tf_flash('danger', 'This term no longer exists.');
                tf_back($TF_PAGE, 'terms');
            }
            $data = tf_lang_cols('tab_label', $tab) + tf_lang_cols('col_first', $col) + [
                'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                'status' => tf_status($_POST['status'] ?? 'Active'),
            ];
            if ($id > 0) {
                $ok = tf_update($conn, 'tuition_tables', $data, "id = ? AND type = 'credit'", 'i', [$id], ['sort_order']);
            } else {
                $id = tf_insert($conn, 'tuition_tables', ['type' => $TF_TYPE] + $data, ['sort_order']);
                $ok = $id !== false;
            }
            $ok = $ok
                && tf_exec($conn, "DELETE FROM tuition_rows WHERE table_id = ?", 'i', [$id])
                && tf_insert_rows($conn, $id, null, 'charge', $charges)
                && tf_insert_rows($conn, $id, null, 'other', $other);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Term saved.' : 'Could not save the term.');
            tf_back($TF_PAGE, $ok ? 'ds-credit-' . (int)$id : 'terms');

        case 'term_toggle':
            $ok = tf_exec($conn, "UPDATE tuition_tables SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ? AND type = 'credit'", 'i', [$id]);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Term status updated.' : 'Could not update the status.');
            tf_back($TF_PAGE, 'terms');

        case 'term_delete':
            $ok = tf_delete_table($conn, $id, $TF_TYPE);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Term deleted.' : 'Could not delete the term.');
            tf_back($TF_PAGE, 'terms');

        case 'credit_reset':
            $ok = tf_reset_type($conn, $TF_TYPE);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Per-Credit defaults restored (text, terms, rows in 5 languages).' : 'Could not restore the defaults.');
            tf_back($TF_PAGE);

        default:
            tf_flash('danger', 'Unknown action.');
            tf_back($TF_PAGE);
    }
}

$tfFlash = tf_take_flash();
$tfSet = $tfDbError === '' ? tf_settings($conn) : [];
$tfTerms = $tfDbError === '' ? tf_load_tables($conn, $TF_TYPE) : [];
$tfCur = trim((string)($tfSet['currency_symbol'] ?? '$'));
if ($tfCur === '') $tfCur = '$';

$tfNextOrder = 1;
foreach ($tfTerms as $t) $tfNextOrder = max($tfNextOrder, (int)$t['sort_order'] + 1);

/* Preview of one term in one language (same rows/columns as the website). */
function pcr_preview_table(array $t, array $set, $lang, $cur)
{
    $html = '<table class="rate-table"><thead><tr>'
        . '<th style="width:50%">' . tf_e(tf_t($t, 'col_first', $lang)) . '</th>'
        . '<th style="width:25%">' . tf_e(tf_t($set, 'credit_col_in', $lang)) . '</th>'
        . '<th style="width:25%">' . tf_e(tf_t($set, 'credit_col_out', $lang)) . '</th>'
        . '</tr></thead><tbody>';
    foreach ($t['charges'] as $r) {
        $html .= '<tr><td style="text-align:left">' . tf_e(tf_t($r, 'label', $lang)) . '</td><td>' . tf_e(tf_money($r['in_state'], $cur))
            . '</td><td>' . tf_e(tf_money($r['out_state'], $cur)) . '</td></tr>';
    }
    if ($t['charges']) {
        $html .= '<tr class="total-row"><td style="text-align:left">' . tf_e(tf_t($set, 'credit_total_label', $lang)) . '</td><td>'
            . tf_e(tf_money(tf_sum($t['charges'], 'in_state'), $cur)) . '</td><td>' . tf_e(tf_money(tf_sum($t['charges'], 'out_state'), $cur)) . '</td></tr>';
    }
    foreach ($t['other'] as $r) {
        $html .= '<tr class="fee-row"><td style="text-align:left">' . tf_e(tf_t($r, 'label', $lang)) . '</td><td>' . tf_e(tf_money($r['in_state'], $cur))
            . '</td><td>' . tf_e(tf_money($r['out_state'], $cur)) . '</td></tr>';
    }
    if (!$t['charges'] && !$t['other']) $html .= '<tr><td colspan="3" class="muted">No fee row yet.</td></tr>';
    return $html . '</tbody></table>';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Per Credit Rate</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
    :root{
      --bg:#f6f8fb;
      --card:#ffffff;
      --text:#0f172a;
      --muted:#64748b;
      --line:#e7edf5;
      --primary:#1d4ed8;
      --danger:#dc2626;
      --maroon2:#8b0c23;
      --shadow:0 14px 40px rgba(16,24,40,.08);
      --radius:18px;
      --radius2:14px;
    }
    *{box-sizing:border-box}
    body{
      margin:0;
      font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, "Apple Color Emoji","Segoe UI Emoji";
      color:var(--text);
      background:var(--bg);
    }
    .wrap{max-width:1240px;margin:28px auto;padding:0 18px;}
    .card{
      background:var(--card);
      border-radius:var(--radius);
      box-shadow:var(--shadow);
      border:1px solid rgba(231,237,245,.9);
      overflow:hidden;
    }
    .card-body{padding:26px}
    @media (min-width: 992px){ .card-body{padding:34px 38px} }
    .top{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;}
    h1{margin:0;font-size:44px;line-height:1.05;letter-spacing:-.03em;font-weight:900;}
    .sub{margin-top:8px;color:var(--muted);font-size:13px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
    .pill{display:inline-flex;align-items:center;gap:8px;padding:6px 10px;border-radius:999px;border:1px solid var(--line);background:#fff;}
    .pill code{font-size:12px;color:#b91c1c;font-weight:700}
    .actions{display:flex;gap:10px;flex-wrap:wrap}
    .btn{
      border:0;cursor:pointer;border-radius:999px;padding:14px 18px;font-weight:800;font-size:15px;
      display:inline-flex;align-items:center;gap:10px;box-shadow:0 12px 22px rgba(0,0,0,.10);user-select:none;
    }
    .btn svg{width:18px;height:18px}
    .btn-primary{background:var(--primary);color:#fff}
    .btn-danger{background:var(--danger);color:#fff}
    .btn-light{background:#fff;color:#0f172a;border:1px solid var(--line);box-shadow:none;}
    .hr{border-top:1px solid var(--line);margin:18px 0 22px}
    .grid{display:grid;grid-template-columns:1.3fr 1fr;gap:22px}
    @media (max-width: 980px){.grid{grid-template-columns:1fr}}
    label{font-weight:800}
    .help{color:var(--muted);font-size:13px;margin-top:6px}
    .row{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:end}
    .input, .select{
      width:100%;height:50px;border-radius:12px;border:1px solid #cfd8e3;padding:0 14px;font-size:16px;outline:none;background:#fff;
    }
    .select{padding-right:38px}
    .btn-square{height:50px;border-radius:12px;padding:0 16px;display:inline-flex;align-items:center;justify-content:center;gap:10px;}
    .btn-square .spin{transition:transform .25s ease}
    .btn-square:hover .spin{transform:rotate(-180deg)}
    .tabs{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-top:6px}
    .tabbtn{
      border-radius:0;height:46px;padding:0 22px;border:1px solid var(--maroon2);
      background:#fff;color:var(--maroon2);font-weight:900;cursor:pointer;transition:all .12s ease;user-select:none;
    }
    .tabbtn.active{background:var(--maroon2);color:#fff}
    .tip{display:flex;justify-content:flex-end}
    .tip .small{color:var(--muted);font-size:13px}
    .tip b{color:#111827}

    .tablewrap{margin-top:18px;border-radius:var(--radius2);overflow:hidden;border:1px solid var(--line);background:#fff;}
    table{width:100%;border-collapse:collapse}
    thead th{background:#f8fafc;padding:14px 14px;text-align:left;font-weight:900;border-bottom:1px solid var(--line);font-size:14px;white-space:nowrap;}
    tbody td{padding:14px 14px;border-top:1px solid var(--line);vertical-align:middle;}
    .muted{color:var(--muted);font-size:13px}
    .badge{display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border-radius:999px;font-weight:900;font-size:12px;white-space:nowrap;}
    .badge.active{background:#dcfce7;color:#065f46}
    .badge.inactive{background:#fee2e2;color:#991b1b}
    .btn-icon{border:0;width:42px;height:38px;border-radius:10px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;color:#fff;}
    .btn-icon svg{width:18px;height:18px}
    .btn-edit{background:#1d4ed8}
    .btn-del{background:#ef4444}

    .preview{margin-top:22px;border:1px solid var(--line);border-radius:var(--radius);padding:22px;background:#fff;}
    .prev-title{margin:0 0 6px;font-size:38px;font-weight:900;letter-spacing:-.03em}
    .prev-term{color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.08em;margin-bottom:16px}
    .preview-tabs{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 18px}
    .preview-tabs .tabbtn{height:44px}

    .rate-table{width:100%;border-collapse:collapse;table-layout:fixed;border:1px solid #e6e9ef;}
    .rate-table th{
      background:var(--maroon2);color:#fff;padding:14px 12px;text-transform:uppercase;font-weight:900;font-size:13px;letter-spacing:.02em;
      border-right:1px solid rgba(255,255,255,.18);
    }
    .rate-table td{padding:14px 12px;border-right:1px solid #eef2f7;border-top:1px solid #eef2f7;text-align:center;}
    .rate-table tr.total-row td{background:var(--maroon2);color:#fff;font-weight:900}
    .rate-table tr.fee-row td{background:#222;color:#fff;font-weight:900}

    .formgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    @media (max-width: 880px){.formgrid{grid-template-columns:1fr}}
    .field{display:flex;flex-direction:column;gap:8px}
    .section-title{margin:14px 0 10px;font-weight:900}
    .mini{font-size:12px;color:var(--muted);margin-top:6px}
    .lineitem{border:1px solid var(--line);border-radius:14px;padding:12px;margin-bottom:10px;background:#fff;}
    .linegrid{display:grid;grid-template-columns:1.35fr 1fr 1fr auto;gap:10px;align-items:end;}
    @media (max-width: 980px){.linegrid{grid-template-columns:1fr 1fr}.linegrid .span2{grid-column: span 2;}}
    .btn-mini{height:40px;border-radius:12px;padding:0 14px;border:1px solid var(--line);background:#fff;font-weight:900;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px;}
    .btn-mini.danger{border-color:#fecaca;color:#991b1b;background:#fff5f5}
    .btn-mini.primary{border-color:#bfdbfe;color:#1d4ed8;background:#eff6ff}
    .empty{padding:18px;border:1px dashed #cbd5e1;border-radius:14px;color:var(--muted);background:#fbfdff;}

    /* ===== Page-specific additions ===== */
    .box{border:1px solid var(--line);border-radius:var(--radius2);padding:18px;background:#fbfcfe}
    .box-h{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
    .box-h h3{margin:0;font-size:18px;font-weight:900}
    .tf-badge-btn{border:0;cursor:pointer}
    .table-actions{display:flex;gap:6px}
    .table-actions form{margin:0}
    .tabbtn.is-inactive{opacity:.55;border-style:dashed}
    .term-sub{color:var(--muted);font-size:12px;margin-top:3px}
    .tf-amounts small{color:var(--muted);font-weight:600}
    .preview .tf-lang-tabs{margin-bottom:18px}
    .rate-table td.muted{text-align:center}
    .actions form{margin:0}
    .tf-modal .input, .tf-modal .select{height:46px}

    .main-panel .content-wrapper{
      padding-left: 8px !important;
      padding-right: 8px !important;
    }
    .main-panel .content-wrapper .wrap{
      max-width: 100% !important;
      padding: 0 !important;
      margin-top: 0 !important;
    }
  </style>
<?= tf_ui_css() ?>
</head>

<body data-currency="<?= tf_e($tfCur) ?>">
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
        <a class="navbar-brand brand-logo me-5" href="index.php">
          <img src="images/nexora-logo.png" class="me-2" alt="logo" />
        </a>
        <a class="navbar-brand brand-logo-mini" href="index.php">
          <img src="images/logo-mini.png" alt="logo" />
        </a>
      </div>

      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
          <span class="fa-solid fa-bars"></span>
        </button>
        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item nav-profile dropdown">
            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
            </div>
          </li>
        </ul>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="fa-solid fa-bars"></span>
        </button>
      </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="wrap">
            <div class="card">
              <div class="card-body">
                <div class="top">
                  <div>
                    <h1><i class="fas fa-money-bill-wave me-2"></i> Per Credit Rate</h1>
                  </div>
                  <div class="actions">
                    <button class="btn btn-primary" type="button" data-tf-open="tfTermModal" data-tf-title="Add Term"
                            data-tf-fill="<?= tf_attr_json(['sort_order' => $tfNextOrder, 'status' => 'Active']) ?>" <?= $tfDbError ? 'disabled' : '' ?>>
                      <svg viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                      Add Term
                    </button>
                    <form method="post" onsubmit="return confirm('Reset Per-Credit to the default data? All terms and rows will be replaced.');">
                      <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                      <input type="hidden" name="action" value="credit_reset">
                      <button class="btn btn-danger" type="submit" <?= $tfDbError ? 'disabled' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none"><path d="M3 12a9 9 0 1 0 3-6.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M3 4v5h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        Reset Default
                      </button>
                    </form>
                  </div>
                </div>

                <div class="hr"></div>

                <?= tf_flash_html($tfFlash) ?>
                <?php if ($tfDbError): ?>
                  <div class="tf-db-error"><i class="fa-solid fa-database"></i> <?= tf_e($tfDbError) ?></div>
                <?php else: ?>

                <!-- ===== Section text ===== -->
                <form method="post" class="box tf-lang-scope" id="section">
                  <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                  <input type="hidden" name="action" value="settings_save">
                  <div class="box-h">
                    <h3><i class="fa-solid fa-heading"></i> Section text</h3>
                    <span class="muted">Updated: <?= tf_e(tf_date($tfSet['credit_updated_at'] ?? '')) ?> · <?= tf_chips($tfSet, array_keys($PCR_FIELDS)) ?></span>
                  </div>
                  <?= tf_lang_tabs() ?>
                  <div class="formgrid">
                    <?php foreach ($PCR_FIELDS as $base => $f): ?>
                      <div class="field">
                        <label><?= tf_e($f[0]) ?> <span class="tf-lang-name" data-tf-lang-name></span></label>
                        <?= tf_lang_input($base, tf_row_langs($tfSet, $base), 'input', 190, $f[1]) ?>
                      </div>
                    <?php endforeach; ?>
                    <div class="field">
                      <label>Currency symbol <span class="muted">(both tables)</span></label>
                      <input class="input" name="currency_symbol" maxlength="10" value="<?= tf_e($tfCur) ?>" placeholder="$">
                    </div>
                    <div class="field">
                      <label>Show this block on the website</label>
                      <select class="select" name="credit_status">
                        <option value="Active" <?= ($tfSet['credit_status'] ?? 'Active') === 'Active' ? 'selected' : '' ?>>Show (Active)</option>
                        <option value="Inactive" <?= ($tfSet['credit_status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Hide (Inactive)</option>
                      </select>
                    </div>
                  </div>
                  <div style="display:flex;justify-content:flex-end;margin-top:14px">
                    <button class="btn btn-primary" type="submit">
                      <svg viewBox="0 0 24 24" fill="none"><path d="M4 7a2 2 0 0 1 2-2h9l5 5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z" stroke="currentColor" stroke-width="2"/><path d="M8 5v6h8V5" stroke="currentColor" stroke-width="2"/></svg>
                      Save section text
                    </button>
                  </div>
                </form>

                <div style="height:22px"></div>

                <!-- ===== Terms ===== -->
                <div id="terms">
                  <div class="grid" style="grid-template-columns:1.3fr 1fr;">
                    <div>
                      <label>Search term / text</label>
                      <input class="input" id="pcrSearch" data-tf-filter="pcrTerms" placeholder="Search term / fee row / amount..."/>
                    </div>
                    <div>
                      <label>Status</label>
                      <div class="row" style="grid-template-columns:1fr auto;">
                        <select class="select" id="pcrStatus" data-tf-status="pcrTerms">
                          <option value="all">All Status</option>
                          <option value="active">Active</option>
                          <option value="inactive">Inactive</option>
                        </select>
                        <button class="btn btn-light btn-square" type="button" data-tf-clear="pcrTerms">
                          <svg class="spin" viewBox="0 0 24 24" fill="none"><path d="M3 12a9 9 0 1 0 3-6.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M3 4v5h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                          Reset
                        </button>
                      </div>
                    </div>
                  </div>

                  <div class="tablewrap">
                    <table aria-label="Per credit terms list" id="pcrTerms" data-tf-list>
                      <thead>
                        <tr>
                          <th style="width:60px">#</th>
                          <th>Term</th>
                          <th style="width:230px">Total (In / Out)</th>
                          <th style="width:80px">Order</th>
                          <th style="width:120px">Status</th>
                          <th style="width:120px">Updated</th>
                          <th style="width:130px">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php if (!$tfTerms): ?>
                          <tr class="tf-empty-row"><td colspan="7">No term yet. Click <b>Add Term</b>.</td></tr>
                        <?php endif; ?>
                        <?php $n = 0; foreach ($tfTerms as $t): $n++;
                          $search = [];
                          foreach ($TF_LANGS as $l => $ln) $search[] = $t['tab_label_' . $l];
                          foreach (array_merge($t['charges'], $t['other']) as $r) { $search[] = $r['label_en']; $search[] = $r['in_state']; $search[] = $r['out_state']; }
                          $fill = ['id' => (int)$t['id'], 'sort_order' => (int)$t['sort_order'], 'status' => $t['status'], 'updated_view' => tf_date($t['updated_at']),
                                   '__rows' => ['charge' => tf_rows_for_js($t['charges']), 'other' => tf_rows_for_js($t['other'])]]
                              + tf_lang_cols('tab_label', tf_row_langs($t, 'tab_label')) + tf_lang_cols('col_first', tf_row_langs($t, 'col_first'));
                          $isActive = $t['status'] === 'Active';
                        ?>
                          <tr data-search="<?= tf_e(tf_lower(implode(' ', $search))) ?>" data-status="<?= $isActive ? 'active' : 'inactive' ?>">
                            <td><?= $n ?></td>
                            <td>
                              <b><?= tf_e($t['tab_label_en']) ?></b>
                              <div class="term-sub"><?= tf_e($t['col_first_en']) ?> · <?= count($t['charges']) ?> fee row(s)<?= $t['other'] ? ' + ' . count($t['other']) . ' other' : '' ?></div>
                              <?= tf_chips($t, ['tab_label', 'col_first']) ?>
                            </td>
                            <td class="tf-amounts"><?= tf_e(tf_money(tf_sum($t['charges'], 'in_state'), $tfCur) ?: '—') ?> <small>/</small> <?= tf_e(tf_money(tf_sum($t['charges'], 'out_state'), $tfCur) ?: '—') ?></td>
                            <td><?= (int)$t['sort_order'] ?></td>
                            <td>
                              <form method="post" style="margin:0">
                                <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                                <input type="hidden" name="action" value="term_toggle">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <button type="submit" class="badge tf-badge-btn <?= $isActive ? 'active' : 'inactive' ?>" title="Click to show / hide">
                                  <?= $isActive ? '● Active' : '● Inactive' ?>
                                </button>
                              </form>
                            </td>
                            <td class="muted"><?= tf_e(tf_date($t['updated_at'])) ?></td>
                            <td>
                              <div class="table-actions">
                                <button class="btn-icon btn-edit" type="button" title="Edit term" data-tf-open="tfTermModal" data-tf-title="Edit Term" data-tf-fill="<?= tf_attr_json($fill) ?>">
                                  <svg viewBox="0 0 24 24" fill="none"><path d="M4 20h4l10.5-10.5a2.1 2.1 0 0 0-4-4L4 16v4Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                                </button>
                                <button class="btn-icon btn-del" type="button" title="Delete term" data-tf-open="tfDelModal"
                                        data-tf-fill="<?= tf_attr_json(['action' => 'term_delete', 'id' => (int)$t['id'], '__text' => $t['tab_label_en']]) ?>">
                                  <svg viewBox="0 0 24 24" fill="none"><path d="M6 7h12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M8 7l1 14h6l1-14" stroke="currentColor" stroke-width="2"/></svg>
                                </button>
                              </div>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                        <tr class="tf-no-match tf-empty-row" style="display:none"><td colspan="7">No term matches the search.</td></tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <!-- ===== Frontend preview ===== -->
                <h3 class="section-title" style="margin-top:26px">
                  <i class="fas fa-eye me-2"></i> Frontend Preview (Table)
                </h3>
                <div class="preview tf-lang-scope">
                  <?= tf_lang_tabs() ?>
                  <?php if (($tfSet['credit_status'] ?? 'Active') !== 'Active'): ?>
                    <div class="tf-alert tf-alert-danger" style="margin-bottom:14px">This block is hidden on the website (Section text → Show = Inactive).</div>
                  <?php endif; ?>
                  <?php foreach ($TF_LANGS as $l => $lname): ?>
                    <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                      <div class="prev-title"><?= tf_e(tf_t($tfSet, 'credit_title', $l)) ?></div>
                      <div class="preview-tabs" aria-label="Preview tabs">
                        <?php foreach ($tfTerms as $t): ?>
                          <button class="tabbtn<?= $t['status'] === 'Active' ? '' : ' is-inactive' ?>" type="button" data-tf-ds-scope="credit" data-tf-ds="<?= (int)$t['id'] ?>"><?= tf_e(tf_t($t, 'tab_label', $l)) ?></button>
                        <?php endforeach; ?>
                      </div>
                      <?php foreach ($tfTerms as $t): ?>
                        <div class="tablewrap" style="border-radius:0;border:0;overflow:visible;margin-top:0" data-ds-scope="credit" data-ds="<?= (int)$t['id'] ?>">
                          <?= pcr_preview_table($t, $tfSet, $l, $tfCur) ?>
                          <?php if ($t['status'] !== 'Active'): ?><div class="mini">This term is Inactive — hidden on the website.</div><?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                      <?php if (!$tfTerms): ?><div class="empty">No term yet.</div><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div>
  </div>

  <!-- ===== Modal: Add / Edit term ===== -->
  <div class="tf-backdrop" id="tfTermModal" aria-hidden="true">
    <div class="tf-modal" role="dialog" aria-modal="true" aria-labelledby="tfTermTitle">
      <form method="post" class="tf-lang-scope">
        <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
        <input type="hidden" name="action" value="term_save">
        <input type="hidden" name="id" value="">
        <div class="tf-modal-h">
          <div>
            <h3 id="tfTermTitle" data-tf-modal-title="Add Term">Add Term</h3>
          </div>
          <button type="button" class="tf-x" data-tf-close aria-label="Close">&times;</button>
        </div>
        <div class="tf-modal-b">
          <?= tf_lang_tabs() ?>
          <div class="formgrid">
            <div class="field">
              <label>Term label (tab) <span style="color:#dc2626">*</span> <span class="tf-lang-name" data-tf-lang-name></span></label>
              <?= tf_lang_input('tab_label', [], 'input', 190, 'Fall 2026 – Spring 2027') ?>
            </div>
            <div class="field">
              <label>First column header <span style="color:#dc2626">*</span> <span class="tf-lang-name" data-tf-lang-name></span></label>
              <?= tf_lang_input('col_first', [], 'input', 190, 'Undergraduate – Per-Credit Charges') ?>
            </div>
            <div class="field">
              <label>Order <span style="color:#dc2626">*</span></label>
              <input class="input" name="sort_order" type="number" min="1" value="1" required/>
            </div>
            <div class="field">
              <label>Status <span style="color:#dc2626">*</span></label>
              <select class="select" name="status">
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
              </select>
            </div>
          </div>

          <h4 class="section-title">Fee rows (per credit)</h4>
          
          <?= tf_rows_editor('charge', 'Add fee row', true, 3) ?>

          <h4 class="section-title">Other fees rows (below the Total · not added to it)</h4>
          
          <?= tf_rows_editor('other', 'Add other fee', false, 0) ?>

          <div class="formgrid" style="margin-top:14px">
            <div class="field">
              <label>Updated</label>
              <input class="input" name="updated_view" value="—" readonly/>
            </div>
          </div>
        </div>
        <div class="tf-modal-f">
          <button class="btn btn-light" type="button" data-tf-close>Cancel</button>
          <button class="btn btn-primary" type="submit">
            <svg viewBox="0 0 24 24" fill="none"><path d="M4 7a2 2 0 0 1 2-2h9l5 5v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z" stroke="currentColor" stroke-width="2"/><path d="M8 5v6h8V5" stroke="currentColor" stroke-width="2"/></svg>
            Save
          </button>
        </div>
      </form>
    </div>
  </div>

<?= tf_delete_modal() ?>

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="vendors/chart.js/Chart.min.js"></script>
  <script src="js/jquery.cookie.js" type="text/javascript"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/todolist.js"></script>
  <script src="js/dashboard.js"></script>

<?= tf_ui_js() ?>

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

    toggleLinks.forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();

        const targetSelector = this.getAttribute("href");
        const targetMenu = document.querySelector(targetSelector);

        if (!targetMenu) return;

        const isOpen = targetMenu.classList.contains("show");

        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
          if (menu !== targetMenu) {
            menu.classList.remove("show");
          }
        });

        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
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