<?php
/* Admin: issued transcripts (QR verification) - list, search, issue for a student, withdraw / restore, download. */
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/2fa-lib.php';                     // h(), nx_csrf(), nx_csrf_ok()
require_once __DIR__ . '/../includes/transcript-lib.php';
tr_ensure_schema($conn);

$adminName = (string)($_SESSION['admin_username'] ?? ('admin #' . (int)$_SESSION['admin_id']));

/* ---------- download ---------- */
if (isset($_GET['pdf'])) {
    $doc = ex_row($conn, 'SELECT * FROM student_documents WHERE id = ?', 'i', [(int)$_GET['pdf']]);
    if ($doc) tr_send_pdf($conn, $doc);
    http_response_code(404);
    exit('Document not found.');
}

/* ---------- actions (POST, then redirect so a refresh does not repeat them) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = ['err', 'Your session expired. Please try again.'];
    if (nx_csrf_ok()) {
        $act = (string)($_POST['action'] ?? '');
        try {
            if ($act === 'issue') {
                $code = trim((string)($_POST['student_code'] ?? ''));
                $s = $code !== '' ? nxr_student_by_code($code) : null;
                if (!$s) {
                    $flash = ['err', 'No student found with ID "' . $code . '".'];
                } else {
                    $doc = tr_issue($conn, $s, 'admin: ' . $adminName);
                    $flash = ['ok', 'Transcript ' . $doc['doc_no'] . ' is ready for ' . $s['full_name'] . '.', (int)$doc['id']];
                }
            } elseif ($act === 'revoke' || $act === 'restore') {
                $id = (int)($_POST['id'] ?? 0);
                if ($act === 'revoke') {
                    $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255, 'UTF-8');
                    ex_exec($conn, 'UPDATE student_documents SET revoked = 1, revoked_at = NOW(), revoke_reason = ? WHERE id = ?', 'si', [$reason !== '' ? $reason : null, $id]);
                    $flash = ['ok', 'The transcript was withdrawn. The verify page now shows it as not valid.'];
                } else {
                    ex_exec($conn, 'UPDATE student_documents SET revoked = 0, revoked_at = NULL, revoke_reason = NULL WHERE id = ?', 'i', [$id]);
                    $flash = ['ok', 'The transcript is valid again.'];
                }
            }
        } catch (Throwable $e) {
            error_log('[admin transcripts] ' . $e->getMessage());
            $flash = ['err', $e->getMessage() === 'No published results yet.' ? 'This student has no published result yet.' : 'Something went wrong. Please try again.'];
        }
    }
    $_SESSION['tr_admin_flash'] = $flash;
    $back = 'transcripts.php' . (isset($_GET['q']) || isset($_GET['st']) ? '?' . http_build_query(['q' => $_GET['q'] ?? '', 'st' => $_GET['st'] ?? '']) : '');
    header('Location: ' . $back);
    exit();
}

$flash = $_SESSION['tr_admin_flash'] ?? null;
unset($_SESSION['tr_admin_flash']);

/* ---------- list ---------- */
$q = trim((string)($_GET['q'] ?? ''));
$st = (string)($_GET['st'] ?? '');
$where = [];
$types = '';
$params = [];
if ($q !== '') {
    $where[] = '(d.doc_no LIKE ? OR d.student_code LIKE ? OR s.full_name LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
if ($st === 'valid') $where[] = 'd.revoked = 0';
if ($st === 'withdrawn') $where[] = 'd.revoked = 1';
$sql = 'SELECT d.*, s.full_name, s.department_id FROM student_documents d LEFT JOIN students s ON s.id = d.student_ref'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY d.id DESC LIMIT 300';
$rows = ex_rows($conn, $sql, $types, $params);
$stats = ex_row($conn, 'SELECT COUNT(*) AS total, COALESCE(SUM(revoked = 0), 0) AS valid, COALESCE(SUM(revoked = 1), 0) AS withdrawn, COALESCE(SUM(download_count), 0) AS downloads FROM student_documents');
$verifyBase = exam_site_url($conn) . 'verify.php?c=';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Transcripts &amp; QR</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
    .main-panel .content-wrapper{padding-left:14px !important;padding-right:14px !important}
    .tr{--ink:#1c2230;--slate:#5d6677;--rule:#dde2ea;--maroon:#890c25;--ok:#1b8049;--err:#b42318;color:var(--ink);font-family:Inter,"Segoe UI",system-ui,sans-serif}
    .tr h2{font-size:24px;font-weight:700;margin:0 0 4px}
    .tr .lead{color:var(--slate);margin:0 0 20px;font-size:14px}
    .tr-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
    .tr-stat{background:#fff;border:1px solid var(--rule);border-radius:14px;padding:16px 18px}
    .tr-stat small{display:block;color:var(--slate);font-size:12px;text-transform:uppercase;letter-spacing:.06em;font-weight:600}
    .tr-stat b{font-size:26px;line-height:1.2}
    .tr-card{background:#fff;border:1px solid var(--rule);border-radius:14px;padding:18px 20px;margin-bottom:18px}
    .tr-card h4{font-size:16px;font-weight:700;margin:0 0 12px}
    .tr-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .tr-row input,.tr-row select{height:40px;border:1px solid var(--rule);border-radius:10px;padding:0 12px;font-size:14px;min-width:220px}
    .tr-btn{height:40px;border:0;border-radius:10px;padding:0 16px;font-weight:600;font-size:14px;cursor:pointer;background:var(--maroon);color:#fff;display:inline-flex;align-items:center;gap:8px;text-decoration:none}
    .tr-btn:hover{color:#fff;opacity:.92}
    .tr-btn.ghost{background:#fff;color:var(--ink);border:1px solid var(--rule)}
    .tr-btn.sm{height:32px;padding:0 10px;font-size:13px}
    .tr-btn.warn{background:#fff;color:var(--err);border:1px solid #f0c5c0}
    .tr-alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px}
    .tr-alert.ok{background:#e9f6ee;color:var(--ok)} .tr-alert.err{background:#fdecee;color:var(--err)}
    .tr-table{width:100%;border-collapse:collapse;font-size:14px}
    .tr-table th{text-align:left;color:var(--slate);font-size:12px;text-transform:uppercase;letter-spacing:.05em;padding:10px;border-bottom:1px solid var(--rule)}
    .tr-table td{padding:10px;border-bottom:1px solid #eef1f5;vertical-align:middle}
    .tr-table code{font-size:13px;color:var(--maroon);background:#fbeef1;padding:2px 6px;border-radius:6px}
    .tr-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600}
    .tr-badge.ok{background:#e9f6ee;color:var(--ok)} .tr-badge.err{background:#fdecee;color:var(--err)}
    .tr-muted{color:var(--slate);font-size:12.5px}
    .tr-actions{display:flex;gap:6px;flex-wrap:wrap}
    .tr-actions form{display:inline-flex;gap:6px}
    .tr-actions input[name=reason]{height:32px;border:1px solid var(--rule);border-radius:8px;padding:0 8px;font-size:13px;width:150px}
    .tr-empty{padding:30px;text-align:center;color:var(--slate)}
    @media(max-width:900px){.tr-stats{grid-template-columns:repeat(2,1fr)}.tr-table{display:block;overflow-x:auto}}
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
          <span class="fa-solid fa-bars"></span>
        </button>
        <ul class="navbar-nav navbar-nav-right"></ul>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="fa-solid fa-bars"></span>
        </button>
      </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
      <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="tr">
            <h2><i class="fa-solid fa-qrcode"></i> Transcripts &amp; QR verification</h2>
            <p class="lead">Every transcript a student downloads gets its own number and QR code. Anyone can check it at
              <a href="../verify.php" target="_blank" rel="noopener">verify.php</a>. Withdraw a transcript to make the verify page show it as not valid.</p>

            <?php if ($flash): ?>
              <div class="tr-alert <?= h($flash[0]) ?>" role="alert">
                <?= h($flash[1]) ?>
                <?php if (!empty($flash[2])): ?> <a href="transcripts.php?pdf=<?= (int)$flash[2] ?>"><b>Download PDF</b></a><?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="tr-stats">
              <div class="tr-stat"><small>Issued</small><b><?= (int)$stats['total'] ?></b></div>
              <div class="tr-stat"><small>Valid</small><b style="color:#1b8049"><?= (int)$stats['valid'] ?></b></div>
              <div class="tr-stat"><small>Withdrawn</small><b style="color:#b42318"><?= (int)$stats['withdrawn'] ?></b></div>
              <div class="tr-stat"><small>Downloads</small><b><?= (int)$stats['downloads'] ?></b></div>
            </div>

            <div class="tr-card">
              <h4>Issue a transcript for a student</h4>
              <form method="post" class="tr-row">
                <input type="hidden" name="csrf" value="<?= h(nx_csrf()) ?>">
                <input type="hidden" name="action" value="issue">
                <input type="text" name="student_code" placeholder="Student ID, e.g. 221-15-1001" required maxlength="50">
                <button type="submit" class="tr-btn"><i class="fa-solid fa-file-circle-plus"></i> Issue transcript</button>
                <span class="tr-muted">If the results did not change since the last one, the same number is used again.</span>
              </form>
            </div>

            <div class="tr-card">
              <form method="get" class="tr-row" style="margin-bottom:12px">
                <input type="search" name="q" value="<?= h($q) ?>" placeholder="Document no., Student ID or name">
                <select name="st">
                  <option value="">All</option>
                  <option value="valid"<?= $st === 'valid' ? ' selected' : '' ?>>Valid</option>
                  <option value="withdrawn"<?= $st === 'withdrawn' ? ' selected' : '' ?>>Withdrawn</option>
                </select>
                <button type="submit" class="tr-btn ghost"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <?php if ($q !== '' || $st !== ''): ?><a class="tr-btn ghost" href="transcripts.php">Clear</a><?php endif; ?>
              </form>

              <?php if (!$rows): ?>
                <div class="tr-empty">No transcripts yet. They appear here when a student downloads one or you issue one above.</div>
              <?php else: ?>
              <table class="tr-table">
                <thead>
                  <tr><th>Document no.</th><th>Student</th><th>CGPA</th><th>Issued</th><th>Downloads</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): $snap = json_decode((string)$r['snapshot'], true) ?: []; ?>
                  <tr>
                    <td><code><?= h($r['doc_no']) ?></code></td>
                    <td><b><?= h($r['full_name'] ?? ($snap['student']['name'] ?? '')) ?></b><br><span class="tr-muted"><?= h($r['student_code']) ?></span></td>
                    <td><?= h($snap['summary']['cgpa'] ?? '-') ?> <span class="tr-muted">(<?= (int)($snap['summary']['completed'] ?? 0) ?> sem.)</span></td>
                    <td><?= h(date('j M Y, g:i A', strtotime($r['issued_at']))) ?><br><span class="tr-muted">by <?= h($r['issued_by']) ?></span></td>
                    <td><?= (int)$r['download_count'] ?></td>
                    <td>
                      <?php if ((int)$r['revoked']): ?>
                        <span class="tr-badge err">Withdrawn</span>
                        <?php if (!empty($r['revoke_reason'])): ?><br><span class="tr-muted"><?= h($r['revoke_reason']) ?></span><?php endif; ?>
                      <?php else: ?>
                        <span class="tr-badge ok">Valid</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div class="tr-actions">
                        <a class="tr-btn ghost sm" href="transcripts.php?pdf=<?= (int)$r['id'] ?>" title="Download PDF"><i class="fa-solid fa-download"></i></a>
                        <a class="tr-btn ghost sm" href="<?= h($verifyBase . rawurlencode($r['doc_no'])) ?>" target="_blank" rel="noopener" title="Open verify page"><i class="fa-solid fa-up-right-from-square"></i></a>
                        <form method="post">
                          <input type="hidden" name="csrf" value="<?= h(nx_csrf()) ?>">
                          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                          <?php if ((int)$r['revoked']): ?>
                            <input type="hidden" name="action" value="restore">
                            <button type="submit" class="tr-btn ghost sm">Restore</button>
                          <?php else: ?>
                            <input type="hidden" name="action" value="revoke">
                            <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255">
                            <button type="submit" class="tr-btn warn sm" onclick="return confirm('Withdraw <?= h($r['doc_no']) ?>? The verify page will show it as not valid.');">Withdraw</button>
                          <?php endif; ?>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              <?php endif; ?>
            </div>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/bootstrap.bundle.min.js"></script>
  <script>
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll('#sidebar .menu-toggle').forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();
        var target = document.querySelector(this.getAttribute("href"));
        if (!target) return;
        var open = target.classList.contains("show");
        document.querySelectorAll('#sidebar .submenu.show').forEach(function (m) { if (m !== target) m.classList.remove("show"); });
        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (i) { if (i !== link) i.setAttribute("aria-expanded", "false"); });
        target.classList.toggle("show", !open);
        this.setAttribute("aria-expanded", open ? "false" : "true");
      });
    });
  });
  </script>
</body>
</html>
