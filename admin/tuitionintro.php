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

$TF_PAGE = 'tuitionintro.php';
$TF_LANGS = tf_langs();
$tfDbError = tf_check_tables($conn);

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
        case 'block_save':
            $title = tf_post_langs('title');
            $desc = tf_post_langs('description');
            if ($title['en'] === '' || $desc['en'] === '') {
                tf_flash('danger', 'English title and description are required.');
                tf_back($TF_PAGE, 'blocks');
            }
            $title = array_map(function ($v) { return mb_substr($v, 0, 255); }, $title);
            $data = tf_lang_cols('title', $title) + tf_lang_cols('description', $desc) + [
                'sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)),
                'status' => tf_status($_POST['status'] ?? 'Active'),
            ];
            $ok = $id > 0
                ? tf_update($conn, 'tuition_intro_blocks', $data, 'id = ?', 'i', [$id], ['sort_order'])
                : tf_insert($conn, 'tuition_intro_blocks', $data, ['sort_order']) !== false;
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Block saved.' : 'Could not save the block.');
            tf_back($TF_PAGE, 'blocks');

        case 'block_toggle':
            $ok = tf_exec($conn, "UPDATE tuition_intro_blocks SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ?", 'i', [$id]);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.');
            tf_back($TF_PAGE, 'blocks');

        case 'block_delete':
            $ok = tf_exec($conn, "DELETE FROM tuition_intro_blocks WHERE id = ?", 'i', [$id]);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Block deleted.' : 'Could not delete the block.');
            tf_back($TF_PAGE, 'blocks');

        case 'intro_reset':
            $ok = tf_reset_intro($conn);
            tf_flash($ok ? 'success' : 'danger', $ok ? 'Default intro blocks restored (5 languages).' : 'Could not restore the defaults.');
            tf_back($TF_PAGE);

        default:
            tf_flash('danger', 'Unknown action.');
            tf_back($TF_PAGE);
    }
}

$tfFlash = tf_take_flash();
$tfBlocks = $tfDbError === '' ? tf_rows($conn, "SELECT * FROM tuition_intro_blocks ORDER BY sort_order ASC, id ASC") : [];
$tfNextOrder = 1;
foreach ($tfBlocks as $b) $tfNextOrder = max($tfNextOrder, (int)$b['sort_order'] + 1);
$tfActiveCount = count(array_filter($tfBlocks, function ($b) { return $b['status'] === 'Active'; }));
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Tuition & Fees</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
    /* =========================
       Tuition & Fees - Intro blocks
    ========================== */
    .tfv1-card{
      border:0;
      border-radius:18px;
      background:#fff;
      box-shadow:0 10px 30px rgba(16,24,40,.06);
      overflow:hidden;
    }
    .tfv1-card .tfv1-body{ padding:28px; }
    @media (min-width: 992px){
      .tfv1-card .tfv1-body{ padding:34px 38px; }
    }

    .tfv1-title{
      font-weight:900;
      letter-spacing:-0.02em;
      margin:0;
    }
    .tfv1-sub{
      color:#6b7280;
      font-size:13px;
      margin-top:6px;
    }

    .tfv1-top-actions{ display:flex; gap:10px; flex-wrap:wrap; }
    .tfv1-top-actions form{ margin:0; }
    .tfv1-top-actions .btn{
      border-radius:999px !important;
      padding-left:18px;
      padding-right:18px;
      box-shadow:0 10px 20px rgba(0,0,0,.08);
    }

    .tfv1-hr{ border-top:1px solid #eef0f5; margin:18px 0 22px; }

    /* Filter row alignment */
    #tfv1Search, #tfv1StatusFilter{
      height:55px !important;
      border-radius:12px !important;
      font-size:16px !important;
      padding:0 16px !important;
      box-shadow:none !important;
      width:100%;
    }

    #tfv1BtnClear{
      height:55px !important;
      border-radius:12px !important;
      font-size:16px !important;
      display:flex;
      align-items:center;
      justify-content:center;
      gap:10px;
      width:100%;
    }
    #tfv1BtnClear i{ transition:transform .25s ease; }
    #tfv1BtnClear:hover i{ transform:rotate(-180deg); }

    .tfv1-filters{ display:grid; grid-template-columns:6fr 4fr 2fr; gap:16px; align-items:end; }
    @media (max-width: 992px){ .tfv1-filters{ grid-template-columns:1fr; } }
    .tfv1-filters label{ font-weight:600; margin-bottom:6px; display:block; }

    /* Table */
    .tfv1-table{
      border-radius:14px;
      overflow:hidden;
      border:1px solid #eef0f5;
      width:100%;
    }
    .tfv1-table thead th{
      font-weight:800;
      color:#111827;
      background:#f8fafc !important;
      border-bottom:1px solid #eef0f5 !important;
    }
    .tfv1-table tbody td{
      border-top:1px solid #eef0f5;
      vertical-align:middle;
    }
    .tfv1-table .tfv1-desc{ color:#6b7280; font-size:13px; margin-top:4px; white-space:normal; }

    .tfv1-badge{
      font-weight:800;
      font-size:12px;
      border-radius:999px;
      padding:7px 12px;
      display:inline-flex;
      align-items:center;
      gap:7px;
      border:0;
      cursor:pointer;
    }
    .tfv1-badge.active{ background:#dcfce7; color:#065f46; }
    .tfv1-badge.inactive{ background:#fee2e2; color:#991b1b; }
    .tfv1-table form{ margin:0; display:inline; }

    .tfv1-actions{ display:flex; gap:6px; }
    .tfv1-actions .btn{
      border-radius:10px !important;
      padding:8px 12px;
      min-width:40px;
      min-height:36px;
    }

    /* Frontend preview (same markup style as the website) */
    .tfv1-preview{
      border:1px solid #eef0f5;
      border-radius:18px;
      padding:22px;
      background:#fff;
    }
    .tfv1-preview h3.rts-section-title{
      margin:0 0 10px;
      font-weight:900;
      letter-spacing:-0.02em;
    }
    .tfv1-preview p.desc{
      color:#374151;
      line-height:1.7;
      margin:0 0 16px;
    }
    .tfv1-preview p.desc:last-child{ margin-bottom:0; }

    /* Modal form controls */
    .tf-modal .form-control,
    .tf-modal .form-select{
      border-radius:12px !important;
      padding:12px 14px;
      width:100%;
    }
    .tf-modal textarea.form-control{ min-height:150px; }
    .tf-modal .btn{
      border-radius:999px !important;
      padding-left:18px;
      padding-right:18px;
    }
    .tf-modal label{ font-weight:700; margin-bottom:6px; display:block; }
    .tfv1-grid3{ display:grid; grid-template-columns:repeat(3, 1fr); gap:16px; }
    @media (max-width: 768px){ .tfv1-grid3{ grid-template-columns:1fr; } }

    .tfv1-muted{ color:#6b7280; }

    /* Page position + side gap */
    .main-panel .content-wrapper{
      padding-top: 14px !important;
      padding-left: 14px !important;
      padding-right: 14px !important;
    }
    @media (max-width: 992px){
      .main-panel .content-wrapper{
        padding-top: 10px !important;
        padding-left: 10px !important;
        padding-right: 10px !important;
      }
    }
    .tfv1-card{ margin-top: 0 !important; width:100% !important; }
  </style>
<?= tf_ui_css() ?>
</head>

<body>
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

          <div class="card tfv1-card">
            <div class="tfv1-body">
              <div class="d-flex align-items-start justify-content-between flex-wrap gap-3" style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:16px;">
                <div>
                  <h2 class="tfv1-title">
                    <i class="fas fa-money-bill-wave me-2 text-success"></i> Tuition &amp; Fees — Intro
                  </h2>
                </div>

                <div class="tfv1-top-actions">
                  <button type="button" class="btn btn-primary btn-lg" data-tf-open="tfBlockModal" data-tf-title="Add Block"
                          data-tf-fill="<?= tf_attr_json(['sort_order' => $tfNextOrder, 'status' => 'Active']) ?>" <?= $tfDbError ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-plus me-2"></i>Add Block
                  </button>
                  <form method="post" onsubmit="return confirm('Reset to the default intro blocks? Your current blocks will be replaced.');">
                    <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                    <input type="hidden" name="action" value="intro_reset">
                    <button type="submit" class="btn btn-danger btn-lg" <?= $tfDbError ? 'disabled' : '' ?>>
                      <i class="fa-solid fa-rotate-left me-2"></i>Reset Default
                    </button>
                  </form>
                </div>
              </div>

              <div class="tfv1-hr"></div>

              <?= tf_flash_html($tfFlash) ?>
              <?php if ($tfDbError): ?>
                <div class="tf-db-error"><i class="fa-solid fa-database"></i> <?= tf_e($tfDbError) ?></div>
              <?php else: ?>

              <div class="tfv1-filters" id="blocks">
                <div>
                  <label for="tfv1Search">Search title / text</label>
                  <input type="text" class="form-control form-control-lg" id="tfv1Search" data-tf-filter="tfv1Table" placeholder="Search title / text (any language)...">
                </div>
                <div>
                  <label for="tfv1StatusFilter">Status</label>
                  <select class="form-select form-select-lg form-control" id="tfv1StatusFilter" data-tf-status="tfv1Table">
                    <option value="all">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
                </div>
                <div>
                  <button class="btn btn-light btn-lg border" id="tfv1BtnClear" type="button" data-tf-clear="tfv1Table">
                    <i class="fa-solid fa-rotate me-1"></i>Reset
                  </button>
                </div>
              </div>

              <div class="table-responsive mt-4" style="margin-top:22px;">
                <table class="table align-middle table-hover tfv1-table" id="tfv1Table" data-tf-list>
                  <thead>
                    <tr>
                      <th style="width:60px">#</th>
                      <th>Title</th>
                      <th style="width:90px">Order</th>
                      <th style="width:130px">Status</th>
                      <th style="width:130px">Updated</th>
                      <th style="width:150px">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!$tfBlocks): ?>
                      <tr class="tf-empty-row"><td colspan="6">No blocks yet. Click <b>Add Block</b>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($tfBlocks as $i => $b):
                      $search = [];
                      foreach ($TF_LANGS as $l => $n) { $search[] = $b['title_' . $l]; $search[] = $b['description_' . $l]; }
                      $fill = ['id' => (int)$b['id'], 'sort_order' => (int)$b['sort_order'], 'status' => $b['status'], 'updated_view' => tf_date($b['updated_at'])]
                          + tf_lang_cols('title', tf_row_langs($b, 'title')) + tf_lang_cols('description', tf_row_langs($b, 'description'));
                      $isActive = $b['status'] === 'Active';
                    ?>
                      <tr data-search="<?= tf_e(tf_lower(implode(' ', $search))) ?>" data-status="<?= $isActive ? 'active' : 'inactive' ?>">
                        <td><?= $i + 1 ?></td>
                        <td>
                          <div class="fw-bold" style="font-weight:800;"><?= tf_e($b['title_en']) ?></div>
                          <div class="tfv1-desc"><?= tf_e(mb_strimwidth((string)$b['description_en'], 0, 120, '…', 'UTF-8')) ?></div>
                          <?= tf_chips($b, ['title', 'description']) ?>
                        </td>
                        <td><?= (int)$b['sort_order'] ?></td>
                        <td>
                          <form method="post">
                            <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
                            <input type="hidden" name="action" value="block_toggle">
                            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                            <button type="submit" class="tfv1-badge <?= $isActive ? 'active' : 'inactive' ?>" title="Click to <?= $isActive ? 'hide' : 'show' ?> on the website">
                              <i class="fa-solid <?= $isActive ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i><?= $isActive ? 'Active' : 'Inactive' ?>
                            </button>
                          </form>
                        </td>
                        <td><?= tf_e(tf_date($b['updated_at'])) ?></td>
                        <td>
                          <div class="tfv1-actions">
                            <button type="button" class="btn btn-primary btn-sm" title="Edit" data-tf-open="tfBlockModal" data-tf-title="Edit Block" data-tf-fill="<?= tf_attr_json($fill) ?>">
                              <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <button type="button" class="btn btn-danger btn-sm" title="Delete" data-tf-open="tfDelModal"
                                    data-tf-fill="<?= tf_attr_json(['action' => 'block_delete', 'id' => (int)$b['id'], '__text' => $b['title_en']]) ?>">
                              <i class="fa-solid fa-trash"></i>
                            </button>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <tr class="tf-no-match tf-empty-row" style="display:none"><td colspan="6">No block matches the search.</td></tr>
                  </tbody>
                </table>
              </div>

              <div class="mt-4" style="margin-top:26px;">
                <h5 class="mb-3 fw-bold" style="font-weight:800;margin-bottom:14px;">
                  <i class="fas fa-eye me-2 text-primary"></i> Frontend Preview
                </h5>
                <div class="tf-lang-scope">
                  <?= tf_lang_tabs() ?>
                  <?php foreach ($TF_LANGS as $l => $lname): ?>
                    <div class="tfv1-preview" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                      <?php $shown = 0; foreach ($tfBlocks as $b): if ($b['status'] !== 'Active') continue; $shown++; ?>
                        <h3 class="rts-section-title"><?= tf_e(tf_t($b, 'title', $l)) ?></h3>
                        <p class="desc"><?= nl2br(tf_e(tf_t($b, 'description', $l)), false) ?></p>
                      <?php endforeach; ?>
                      <?php if (!$shown): ?>
                        <div class="tfv1-muted">No active block — this part is hidden on the website.
                          </div><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="small tfv1-muted mt-2" style="margin-top:8px;font-size:13px;">
                  <?= (int)$tfActiveCount ?> active block(s) shown on the website<?= count($tfBlocks) > $tfActiveCount ? ' · ' . (count($tfBlocks) - $tfActiveCount) . ' inactive (hidden)' : '' ?>.
                </div>
              </div>
              <?php endif; ?>
            </div>
          </div>

        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div>
  </div>

  <!-- ===== Modal: Add / Edit block ===== -->
  <div class="tf-backdrop" id="tfBlockModal" aria-hidden="true">
    <div class="tf-modal" role="dialog" aria-modal="true" aria-labelledby="tfBlockTitle">
      <form method="post" class="tf-lang-scope">
        <input type="hidden" name="csrf" value="<?= tf_e(tf_csrf()) ?>">
        <input type="hidden" name="action" value="block_save">
        <input type="hidden" name="id" value="">
        <div class="tf-modal-h">
          <div>
            <h3 id="tfBlockTitle" data-tf-modal-title="Add Block">Add Block</h3>
          </div>
          <button type="button" class="tf-x" data-tf-close aria-label="Close">&times;</button>
        </div>

        <div class="tf-modal-b">
          <?= tf_lang_tabs() ?>

          <div class="mb-3" style="margin-bottom:16px;">
            <label>Title <span class="tf-lang-name" data-tf-lang-name></span></label>
            <?= tf_lang_input('title', [], 'form-control form-control-lg', 255, 'About Tuition & Fees') ?>
          </div>

          <div class="mb-3" style="margin-bottom:16px;">
            <label>Description <span class="tf-lang-name" data-tf-lang-name></span></label>
            <?= tf_lang_textarea('description', [], 'form-control', 6, 'Write the paragraph...') ?>
          </div>

          <div class="tfv1-grid3">
            <div>
              <label>Order <span class="tf-req">*</span></label>
              <input type="number" class="form-control form-control-lg" name="sort_order" min="1" value="1" required>
            </div>
            <div>
              <label>Status <span class="tf-req">*</span></label>
              <select class="form-select form-select-lg form-control" name="status">
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
              </select>
            </div>
            <div>
              <label>Updated</label>
              <input type="text" class="form-control form-control-lg" name="updated_view" value="—" readonly>
            </div>
          </div>
        </div>

        <div class="tf-modal-f">
          <button type="button" class="btn btn-light btn-lg" data-tf-close>Cancel</button>
          <button type="submit" class="btn btn-primary btn-lg">
            <i class="fa-solid fa-floppy-disk me-2"></i>Save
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