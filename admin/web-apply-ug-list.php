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

$apLevel   = 'bachelor';                
$apPage    = 'web-apply-ug-list.php';
$apTitle   = "Apply UG's List";
$apHeading = 'Undergraduate (Bachelor) Applications';
$apCsvName = 'ug-applications';
$apPerPage = 25;

mysqli_set_charset($conn, 'utf8mb4');

$apDocLabels = [  
    'passport' => 'Passport Copy',
    'degree'   => 'Bachelor Degree Certificate',
    'hsc'      => 'HSC Certificate / Marksheet',
    'ssc'      => 'SSC Certificate / Marksheet',
    'fatherId' => "Father's ID Proof / NID",
    'motherId' => "Mother's ID Proof / NID",
    'ielts'    => 'IELTS Certificate',
    'lor'      => 'Letter of Recommendation (LOR)',
    'sop'      => 'Statement of Purpose (SOP)',
    'ref'      => 'Reference Document',
    'extra'    => 'Any Additional Document',
];
$apMasterOnlyDocs = ['degree', 'fatherId', 'motherId'];
$apMethodNames = [
    'visa' => 'Visa', 'mastercard' => 'Mastercard', 'credit' => 'Credit Card', 'debit' => 'Debit Card', 'wise' => 'Wise Card',
    'alipay' => 'Alipay', 'wechat' => 'WeChat Pay', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket',
];

if (!function_exists('ap_e')) {
    function ap_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Prepared SELECT; [] when the table is missing (nexora_portal.sql not imported yet). */
if (!function_exists('ap_rows')) {
    function ap_rows($conn, $sql, $types = '', $params = [])
    {
        global $apDbError;
        $rows = [];
        try {
            $st = mysqli_prepare($conn, $sql);
            if (!$st) {
                $apDbError = mysqli_error($conn);
                return [];
            }
            if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
            mysqli_stmt_close($st);
        } catch (Throwable $e) {
            $apDbError = $e->getMessage();
        }
        return $rows;
    }
}

if (!function_exists('ap_date')) {
    function ap_date($v, $time = true)
    {
        if (!$v || strpos((string)$v, '0000') === 0) return '';
        $t = strtotime((string)$v);
        return $t ? date($time ? 'd M Y, h:i A' : 'd M Y', $t) : '';
    }
}

if (!function_exists('ap_size')) {
    function ap_size($n)
    {
        $n = (int)$n;
        return $n >= 1048576 ? number_format($n / 1048576, 1) . ' MB' : max(1, (int)round($n / 1024)) . ' KB';
    }
}

/* CSV cell: a value starting with = + - @ would run as a formula in Excel, so it gets a leading apostrophe. */
if (!function_exists('ap_csv')) {
    function ap_csv($v)
    {
        $v = (string)($v ?? '');
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}

if (!function_exists('ap_slug')) {
    function ap_slug($s)
    {
        $s = preg_replace('/[^A-Za-z0-9]+/', '-', (string)$s);
        return trim((string)$s, '-') ?: 'file';
    }
}

function ap_amount($amount, $currency)
{
    $dec = in_array($currency, ['JPY', 'KRW', 'VND'], true) ? 0 : 2;
    return number_format((float)$amount, $dec) . ' ' . $currency;
}

/* ---------- Settings tab: shared editors (lists, document slots, settings, texts) ---------- */
$apsLangs = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

if (!function_exists('aps_exec')) {
    function aps_exec($conn, $sql, $types = '', $params = [])
    {
        $st = mysqli_prepare($conn, $sql);
        if (!$st) return false;
        if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
}

/* One token per admin session: a form sent from another website is refused. */
if (!function_exists('aps_token')) {
    function aps_token()
    {
        if (empty($_SESSION['aps_token'])) $_SESSION['aps_token'] = bin2hex(random_bytes(16));
        return $_SESSION['aps_token'];
    }
}

if (!function_exists('aps_token_ok')) {
    function aps_token_ok()
    {
        return !empty($_POST['aps_token']) && hash_equals(aps_token(), (string)$_POST['aps_token']);
    }
}

if (!function_exists('aps_done')) {
    function aps_done($page, $msg, $extra = [])
    {
        $_SESSION['aps_flash'] = $msg;
        header('Location: ' . $page . '?' . http_build_query(array_merge(['tab' => 'settings'], $extra)));
        exit();
    }
}

if (!function_exists('aps_settings')) {
    function aps_settings($conn)
    {
        $out = [];
        foreach (ap_rows($conn, 'SELECT setting_key, value FROM portal_settings') as $r) $out[$r['setting_key']] = (string)$r['value'];
        return $out;
    }
}

if (!function_exists('aps_set')) {
    function aps_set($conn, $key, $value)
    {
        aps_exec($conn, 'INSERT INTO portal_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ss', [$key, (string)$value]);
    }
}

/* ----- Lists (programs, intakes, nationalities, heard-about-us answers) ----- */
if (!function_exists('aps_save_options')) {
    function aps_save_options($conn, $kind, $level)
    {
        global $apsLangs;
        $rows = $_POST['opt'] ?? [];
        foreach ((is_array($rows) ? $rows : []) as $id => $r) {
            $id = (int)$id;
            if (!empty($r['delete'])) {
                aps_exec($conn, 'DELETE FROM portal_options WHERE id = ? AND kind = ? AND level = ?', 'iss', [$id, $kind, $level]);
                continue;
            }
            $en = trim((string)($r['en'] ?? ''));
            if ($en === '') continue;
            $v = [];
            foreach ($apsLangs as $code => $name) $v[$code] = mb_substr(trim((string)($r[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            aps_exec(
                $conn,
                'UPDATE portal_options SET value_en = ?, value_bn = ?, value_fr = ?, value_es = ?, value_ru = ?, sort_order = ?, status = ? WHERE id = ? AND kind = ? AND level = ?',
                'sssssisiss',
                [$v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], (int)($r['sort'] ?? 0), ($r['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active', $id, $kind, $level]
            );
        }
        $n = $_POST['new'] ?? [];
        if (is_array($n) && trim((string)($n['en'] ?? '')) !== '') {
            $v = [];
            foreach ($apsLangs as $code => $name) $v[$code] = mb_substr(trim((string)($n[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            aps_exec(
                $conn,
                'INSERT INTO portal_options (kind, level, value_en, value_bn, value_fr, value_es, value_ru, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'sssssssis',
                [$kind, $level, $v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], (int)($n['sort'] ?? 0), ($n['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active']
            );
        }
    }
}

if (!function_exists('aps_options_form')) {
    function aps_options_form($conn, $action, $kind, $level, $title, $help)
    {
        global $apsLangs, $apPage;
        $rows = ap_rows($conn, 'SELECT * FROM portal_options WHERE kind = ? AND level = ? ORDER BY sort_order, id', 'ss', [$kind, $level]);
        ob_start(); ?>
        <form class="ap-card" method="post" action="<?= ap_e($apPage) ?>?tab=settings">
          <input type="hidden" name="aps_token" value="<?= ap_e(aps_token()) ?>">
          <input type="hidden" name="aps_action" value="<?= ap_e($action) ?>">
          <h4><?= ap_e($title) ?></h4>
          <p class="ap-help"><?= ap_e($help) ?></p>
          <div class="ap-table-wrap">
            <table class="ap-table ap-edit">
              <thead><tr><th>Order</th><?php foreach ($apsLangs as $name): ?><th><?= ap_e($name) ?><?= $name === 'English' ? ' *' : '' ?></th><?php endforeach; ?><th>Status</th><th>Delete</th></tr></thead>
              <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                  <td><input class="ap-num" type="number" name="opt[<?= (int)$r['id'] ?>][sort]" value="<?= (int)$r['sort_order'] ?>"></td>
                  <?php foreach ($apsLangs as $code => $name): ?>
                  <td><input type="text" name="opt[<?= (int)$r['id'] ?>][<?= $code ?>]" value="<?= ap_e($r['value_' . $code]) ?>"<?= $code === 'en' ? ' required' : '' ?>></td>
                  <?php endforeach; ?>
                  <td><select name="opt[<?= (int)$r['id'] ?>][status]"><option<?= $r['status'] === 'Active' ? ' selected' : '' ?>>Active</option><option<?= $r['status'] === 'Inactive' ? ' selected' : '' ?>>Inactive</option></select></td>
                  <td class="ap-center"><input type="checkbox" name="opt[<?= (int)$r['id'] ?>][delete]" value="1" aria-label="Delete"></td>
                </tr>
                <?php endforeach; ?>
                <tr class="ap-new">
                  <td><input class="ap-num" type="number" name="new[sort]" value="<?= count($rows) + 1 ?>"></td>
                  <?php foreach ($apsLangs as $code => $name): ?>
                  <td><input type="text" name="new[<?= $code ?>]" placeholder="<?= $code === 'en' ? 'Add new...' : '' ?>"></td>
                  <?php endforeach; ?>
                  <td><select name="new[status]"><option>Active</option><option>Inactive</option></select></td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="ap-form-foot"><button class="ap-btn primary" type="submit">Save</button><span>The English text is what is saved with each application. Empty translations show the English text.</span></div>
        </form>
        <?php return ob_get_clean();
    }
}

/* ----- Document upload slots ----- */
if (!function_exists('aps_save_docs')) {
    function aps_save_docs($conn, $level)
    {
        global $apsLangs;
        foreach ((is_array($_POST['doc'] ?? null) ? $_POST['doc'] : []) as $id => $r) {
            $id = (int)$id;
            if (!empty($r['delete'])) {
                aps_exec($conn, 'DELETE FROM portal_doc_slots WHERE id = ? AND level = ?', 'is', [$id, $level]);
                continue;
            }
            $v = [];
            foreach ($apsLangs as $code => $name) $v[$code] = mb_substr(trim((string)($r[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            if ($v['en'] === '') continue;
            aps_exec(
                $conn,
                'UPDATE portal_doc_slots SET label_en = ?, label_bn = ?, label_fr = ?, label_es = ?, label_ru = ?, required = ?, sort_order = ?, status = ? WHERE id = ? AND level = ?',
                'sssssiisis',
                [$v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], !empty($r['required']) ? 1 : 0, (int)($r['sort'] ?? 0), ($r['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active', $id, $level]
            );
        }
        $n = $_POST['newdoc'] ?? [];
        $key = preg_replace('/[^A-Za-z]/', '', (string)($n['key'] ?? ''));
        if (is_array($n) && trim((string)($n['en'] ?? '')) !== '') {
            if (strlen($key) < 2 || strlen($key) > 20) return 'The short code of a new document must be 2 to 20 English letters, e.g. "transcript".';
            if (ap_rows($conn, 'SELECT id FROM portal_doc_slots WHERE doc_key = ?', 's', [$key])) return 'A document with the code "' . $key . '" already exists.';
            $v = [];
            foreach ($apsLangs as $code => $name) $v[$code] = mb_substr(trim((string)($n[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            aps_exec(
                $conn,
                'INSERT INTO portal_doc_slots (doc_key, level, required, label_en, label_bn, label_fr, label_es, label_ru, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'ssisssssis',
                [$key, $level, !empty($n['required']) ? 1 : 0, $v['en'], $v['bn'], $v['fr'], $v['es'], $v['ru'], (int)($n['sort'] ?? 0), ($n['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active']
            );
        }
        return '';
    }
}

if (!function_exists('aps_docs_form')) {
    function aps_docs_form($conn, $level, $title, $help)
    {
        global $apsLangs, $apPage;
        $rows = ap_rows($conn, 'SELECT * FROM portal_doc_slots WHERE level = ? ORDER BY sort_order, id', 's', [$level]);
        ob_start(); ?>
        <form class="ap-card" method="post" action="<?= ap_e($apPage) ?>?tab=settings">
          <input type="hidden" name="aps_token" value="<?= ap_e(aps_token()) ?>">
          <input type="hidden" name="aps_action" value="docs">
          <h4><?= ap_e($title) ?></h4>
          <p class="ap-help"><?= ap_e($help) ?></p>
          <div class="ap-table-wrap">
            <table class="ap-table ap-edit">
              <thead><tr><th>Order</th><th>Code</th><?php foreach ($apsLangs as $name): ?><th><?= ap_e($name) ?><?= $name === 'English' ? ' *' : '' ?></th><?php endforeach; ?><th>Required</th><th>Status</th><th>Delete</th></tr></thead>
              <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                  <td><input class="ap-num" type="number" name="doc[<?= (int)$r['id'] ?>][sort]" value="<?= (int)$r['sort_order'] ?>"></td>
                  <td class="ap-mono"><?= ap_e($r['doc_key']) ?></td>
                  <?php foreach ($apsLangs as $code => $name): ?>
                  <td><input type="text" name="doc[<?= (int)$r['id'] ?>][<?= $code ?>]" value="<?= ap_e($r['label_' . $code]) ?>"<?= $code === 'en' ? ' required' : '' ?>></td>
                  <?php endforeach; ?>
                  <td class="ap-center"><input type="checkbox" name="doc[<?= (int)$r['id'] ?>][required]" value="1"<?= $r['required'] ? ' checked' : '' ?> aria-label="Required"></td>
                  <td><select name="doc[<?= (int)$r['id'] ?>][status]"><option<?= $r['status'] === 'Active' ? ' selected' : '' ?>>Active</option><option<?= $r['status'] === 'Inactive' ? ' selected' : '' ?>>Inactive</option></select></td>
                  <td class="ap-center"><input type="checkbox" name="doc[<?= (int)$r['id'] ?>][delete]" value="1" aria-label="Delete"></td>
                </tr>
                <?php endforeach; ?>
                <tr class="ap-new">
                  <td><input class="ap-num" type="number" name="newdoc[sort]" value="<?= count($rows) + 1 ?>"></td>
                  <td><input type="text" name="newdoc[key]" placeholder="e.g. transcript" pattern="[A-Za-z]{2,20}" title="2 to 20 English letters"></td>
                  <?php foreach ($apsLangs as $code => $name): ?>
                  <td><input type="text" name="newdoc[<?= $code ?>]" placeholder="<?= $code === 'en' ? 'Add new...' : '' ?>"></td>
                  <?php endforeach; ?>
                  <td class="ap-center"><input type="checkbox" name="newdoc[required]" value="1" checked aria-label="Required"></td>
                  <td><select name="newdoc[status]"><option>Active</option><option>Inactive</option></select></td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="ap-form-foot"><button class="ap-btn primary" type="submit">Save</button><span>Deleting or switching off a slot hides it in the portal; files already uploaded stay in the application.</span></div>
        </form>
        <?php return ob_get_clean();
    }
}

/* ----- Settings tab page frame ----- */
if (!function_exists('aps_tabs')) {
    function aps_tabs($listLabel)
    {
        global $apPage;
        $on = ($_GET['tab'] ?? '') === 'settings';
        return '<nav class="ap-tabs"><a href="' . ap_e($apPage) . '"' . ($on ? '' : ' class="on"') . '>' . ap_e($listLabel) . '</a>'
            . '<a href="' . ap_e($apPage) . '?tab=settings"' . ($on ? ' class="on"' : '') . '>Settings</a></nav>';
    }
}

if (!function_exists('aps_flash')) {
    function aps_flash()
    {
        $m = $_SESSION['aps_flash'] ?? '';
        unset($_SESSION['aps_flash']);
        if ($m === '') return '';
        $bad = strpos($m, '!') === 0;
        return '<div class="ap-alert' . ($bad ? '' : ' ok') . '">' . ap_e(ltrim($m, '!')) . '</div>';
    }
}

/* Document slot names from the database (Settings tab); the list above is only used before the SQL is imported. */
$apSlotRows = ap_rows($conn, 'SELECT doc_key, level, label_en FROM portal_doc_slots ORDER BY sort_order, id');
if ($apSlotRows) {
    $apDocLabels = array_column($apSlotRows, 'label_en', 'doc_key');
    $apMasterOnlyDocs = array_column(array_filter($apSlotRows, function ($r) {
        return $r['level'] === 'master';
    }), 'doc_key');
}
$apDbError = '';   // a missing optional table above is not an error for the list

/* ---------- Settings tab: save (programs, intakes, document slots) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aps_action'])) {
    if (!aps_token_ok()) aps_done($apPage, '!The form had expired. Please try again.');
    $apsAction = (string)$_POST['aps_action'];
    if ($apsAction === 'programs') {
        aps_save_options($conn, 'program', $apLevel);
        aps_done($apPage, 'Programs saved.');
    }
    if ($apsAction === 'intakes' && $apLevel === 'bachelor') {
        aps_save_options($conn, 'intake', '');
        aps_done($apPage, 'Intakes saved.');
    }
    if ($apsAction === 'docs') {
        $apsErr = aps_save_docs($conn, $apLevel === 'master' ? 'master' : 'all');
        aps_done($apPage, $apsErr !== '' ? '!' . $apsErr : 'Document slots saved.');
    }
}

$apDocsRoot = realpath(__DIR__ . '/../uploads/portal-documents');

/* Full path of a stored document, only if it really sits inside uploads/portal-documents. */
function ap_doc_path($row)
{
    global $apDocsRoot;
    if (!$apDocsRoot || empty($row['file_path'])) return null;
    $p = realpath(__DIR__ . '/../' . $row['file_path']);
    return ($p && strpos($p, $apDocsRoot . DIRECTORY_SEPARATOR) === 0 && is_file($p)) ? $p : null;
}

function ap_application($conn, $id, $level)
{
    $rows = ap_rows(
        $conn,
        "SELECT a.*, u.created_at AS account_created, u.last_login_at, u.verified,
                p.amount AS pay_amount, p.currency AS pay_currency, p.method AS pay_method, p.gateway AS pay_gateway
         FROM portal_applications a
         LEFT JOIN portal_users u ON u.passport = a.passport
         LEFT JOIN portal_payments p ON p.passport = a.passport AND p.ref = a.payment_ref AND p.status = 'paid'
         WHERE a.id = ? AND a.adm_type = ? LIMIT 1",
        'is',
        [(int)$id, $level]
    );
    return $rows ? $rows[0] : null;
}

function ap_documents($conn, $passport)
{
    $out = [];
    foreach (ap_rows($conn, 'SELECT * FROM portal_documents WHERE passport = ? ORDER BY id', 's', [$passport]) as $d) {
        $out[$d['doc_key']] = $d;
    }
    return $out;
}

/* ---------- 1. One document: ?file=<application id>&doc=<slot>[&dl=1] ---------- */
if (isset($_GET['file'], $_GET['doc'])) {
    $apApp = ap_application($conn, $_GET['file'], $apLevel);
    $apDocKey = (string)$_GET['doc'];
    $apDoc = ($apApp && isset($apDocLabels[$apDocKey])) ? (ap_documents($conn, $apApp['passport'])[$apDocKey] ?? null) : null;
    $apPath = $apDoc ? ap_doc_path($apDoc) : null;
    if (!$apPath) {
        http_response_code(404);
        exit('File not found.');
    }
    $apExt = $apDoc['mime_type'] === 'application/pdf' ? 'pdf' : 'jpg';
    $apName = ap_slug($apApp['passport'] . ' ' . $apDocLabels[$apDocKey]) . '.' . $apExt;
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . ($apExt === 'pdf' ? 'application/pdf' : 'image/jpeg'));
    header('Content-Length: ' . filesize($apPath));
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . $apName . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($apPath);
    exit();
}

/* ---------- 2. All documents of one applicant as a ZIP: ?zip=<application id> ---------- */
if (isset($_GET['zip'])) {
    $apApp = ap_application($conn, $_GET['zip'], $apLevel);
    if (!$apApp) {
        http_response_code(404);
        exit('Application not found.');
    }
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('ZIP download needs the PHP zip extension. Download the files one by one, or ask your host to enable "zip".');
    }
    $apTmp = tempnam(sys_get_temp_dir(), 'nxdocs');
    $apZip = new ZipArchive();
    $apZip->open($apTmp, ZipArchive::OVERWRITE);
    $apN = 0;
    $apHave = ap_documents($conn, $apApp['passport']);
    foreach ($apDocLabels as $apKey => $apLabel) {
        $apDoc = $apHave[$apKey] ?? null;
        $apPath = $apDoc ? ap_doc_path($apDoc) : null;
        if (!$apPath) continue;
        $apN++;
        $apZip->addFile($apPath, sprintf('%02d-', $apN) . ap_slug($apLabel) . ($apDoc['mime_type'] === 'application/pdf' ? '.pdf' : '.jpg'));
    }
    $apZip->close();
    if ($apN === 0) {
        @unlink($apTmp);
        exit('This applicant has not uploaded any documents.');
    }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($apTmp));
    header('Content-Disposition: attachment; filename="' . ap_slug($apApp['passport'] . ' ' . $apApp['full_name']) . '-documents.zip"');
    readfile($apTmp);
    @unlink($apTmp);
    exit();
}

/* ---------- Filters (list and CSV use the same ones) ---------- */
$apQ       = trim((string)($_GET['q'] ?? ''));
$apPay     = in_array($_GET['pay'] ?? '', ['paid', 'unpaid'], true) ? $_GET['pay'] : '';
$apProgram = trim((string)($_GET['program'] ?? ''));
$apIntake  = trim((string)($_GET['intake'] ?? ''));
$apFrom    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$apTo      = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '';

$apWhere  = ['a.adm_type = ?'];
$apTypes  = 's';
$apParams = [$apLevel];
if ($apQ !== '') {
    $apLike = '%' . addcslashes($apQ, '%_\\') . '%';
    $apWhere[] = '(a.full_name LIKE ? OR a.passport LIKE ? OR a.email LIKE ? OR a.phone LIKE ? OR a.nationality LIKE ? OR a.program LIKE ? OR a.payment_ref LIKE ?)';
    $apTypes .= 'sssssss';
    array_push($apParams, $apLike, $apLike, $apLike, $apLike, $apLike, $apLike, $apLike);
}
if ($apPay === 'paid') $apWhere[] = 'a.payment_ref IS NOT NULL';
if ($apPay === 'unpaid') $apWhere[] = 'a.payment_ref IS NULL';
if ($apProgram !== '') {
    $apWhere[] = 'a.program = ?';
    $apTypes .= 's';
    $apParams[] = $apProgram;
}
if ($apIntake !== '') {
    $apWhere[] = 'a.intake = ?';
    $apTypes .= 's';
    $apParams[] = $apIntake;
}
if ($apFrom !== '') {
    $apWhere[] = 'a.submitted_at >= ?';
    $apTypes .= 's';
    $apParams[] = $apFrom . ' 00:00:00';
}
if ($apTo !== '') {
    $apWhere[] = 'a.submitted_at <= ?';
    $apTypes .= 's';
    $apParams[] = $apTo . ' 23:59:59';
}
$apWhereSql = implode(' AND ', $apWhere);
$apSelect = "SELECT a.*, p.amount AS pay_amount, p.currency AS pay_currency, p.method AS pay_method,
                    (SELECT COUNT(*) FROM portal_documents d WHERE d.passport = a.passport) AS doc_count
             FROM portal_applications a
             LEFT JOIN portal_payments p ON p.passport = a.passport AND p.ref = a.payment_ref AND p.status = 'paid'
             WHERE $apWhereSql";

/* ---------- 3. CSV export of the filtered list: ?export=csv ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $apRows = ap_rows($conn, $apSelect . ' ORDER BY a.submitted_at DESC, a.id DESC', $apTypes, $apParams);
    $apAllDocs = [];
    foreach (ap_rows($conn, 'SELECT d.passport, d.doc_key FROM portal_documents d JOIN portal_applications a ON a.passport = d.passport WHERE a.adm_type = ? ORDER BY d.id', 's', [$apLevel]) as $apD) {
        $apAllDocs[$apD['passport']][] = $apDocLabels[$apD['doc_key']] ?? $apD['doc_key'];
    }
    $apHead = ['Application ID', 'Submitted', 'Last Updated', 'Level', 'Program', 'Intake', 'Full Name', 'Passport No', 'Passport Expiry',
        'Email', 'Phone', 'Date of Birth', 'Gender', 'Nationality', "Father's Name", "Mother's Name"];
    if ($apLevel === 'master') {
        array_push($apHead, 'Bachelor University', 'Bachelor Degree / Major', 'Bachelor CGPA', 'Bachelor Passing Year');
    }
    array_push($apHead, 'HSC Institution', 'HSC GPA', 'HSC Passing Year', 'SSC Institution', 'SSC GPA', 'SSC Passing Year',
        'IELTS Band', 'IELTS Test Date', 'Heard About Us', 'Scholarship Interest', 'Housing Needed', 'Note',
        'Documents Uploaded', 'Document List', 'Fee Status', 'Payment Ref', 'Amount Paid', 'Currency', 'Payment Method', 'Paid At');

    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $apCsvName . '-' . date('Y-m-d') . '.csv"');
    $apOut = fopen('php://output', 'w');
    fwrite($apOut, "\xEF\xBB\xBF");   // BOM: Excel then reads Bangla and other non-English letters correctly
    fputcsv($apOut, $apHead);
    foreach ($apRows as $apR) {
        $apLine = [$apR['id'], $apR['submitted_at'], $apR['updated_at'], $apLevel === 'master' ? 'PG (Master)' : 'UG (Bachelor)',
            $apR['program'], $apR['intake'], $apR['full_name'], $apR['passport'], $apR['passport_expiry'],
            $apR['email'], $apR['phone'], $apR['dob'], $apR['gender'], $apR['nationality'], $apR['father_name'], $apR['mother_name']];
        if ($apLevel === 'master') {
            array_push($apLine, $apR['b_university'], $apR['b_subject'], $apR['b_cgpa'], $apR['b_year']);
        }
        array_push($apLine, $apR['hsc_institution'], $apR['hsc_gpa'], $apR['hsc_year'], $apR['ssc_institution'], $apR['ssc_gpa'], $apR['ssc_year'],
            $apR['ielts_score'], $apR['ielts_date'], $apR['heard_from'], $apR['scholarship_interest'] ? 'Yes' : 'No', $apR['housing_needed'] ? 'Yes' : 'No',
            $apR['note'], (int)$apR['doc_count'], implode('; ', $apAllDocs[$apR['passport']] ?? []),
            $apR['payment_ref'] ? 'Paid' : 'Unpaid', $apR['payment_ref'],
            $apR['payment_ref'] ? number_format((float)$apR['pay_amount'], 2, '.', '') : '', $apR['pay_currency'],
            $apMethodNames[$apR['pay_method']] ?? $apR['pay_method'], $apR['paid_at']);
        fputcsv($apOut, array_map('ap_csv', $apLine));
    }
    fclose($apOut);
    exit();
}

/* ---------- 4. One application: ?view=<application id> ---------- */
$apView = null;
$apViewDocs = [];
if (isset($_GET['view'])) {
    $apView = ap_application($conn, $_GET['view'], $apLevel);
    if ($apView) $apViewDocs = ap_documents($conn, $apView['passport']);
}

/* ---------- 5. List ---------- */
$apStats = ['total' => 0, 'paid' => 0, 'today' => 0];
$apRows = [];
$apTotal = 0;
$apPageNo = max(1, (int)($_GET['page'] ?? 1));
$apPrograms = [];
$apIntakes = [];
if (!$apView) {
    $apS = ap_rows(
        $conn,
        'SELECT COUNT(*) AS total, SUM(payment_ref IS NOT NULL) AS paid, SUM(DATE(submitted_at) = ?) AS today FROM portal_applications WHERE adm_type = ?',
        'ss',
        [date('Y-m-d'), $apLevel]   // "today" from PHP's clock, the same clock that wrote submitted_at
    );
    if ($apS) $apStats = ['total' => (int)$apS[0]['total'], 'paid' => (int)$apS[0]['paid'], 'today' => (int)$apS[0]['today']];
    $apC = ap_rows($conn, "SELECT COUNT(*) AS n FROM portal_applications a WHERE $apWhereSql", $apTypes, $apParams);
    $apTotal = $apC ? (int)$apC[0]['n'] : 0;
    $apPages = max(1, (int)ceil($apTotal / $apPerPage));
    $apPageNo = min($apPageNo, $apPages);
    $apRows = ap_rows(
        $conn,
        $apSelect . ' ORDER BY a.submitted_at DESC, a.id DESC LIMIT ? OFFSET ?',
        $apTypes . 'ii',
        array_merge($apParams, [$apPerPage, ($apPageNo - 1) * $apPerPage])
    );
    $apPrograms = array_column(ap_rows($conn, 'SELECT DISTINCT program FROM portal_applications WHERE adm_type = ? ORDER BY program', 's', [$apLevel]), 'program');
    $apIntakes = array_column(ap_rows($conn, 'SELECT DISTINCT intake FROM portal_applications WHERE adm_type = ? ORDER BY intake', 's', [$apLevel]), 'intake');
}

/* Link to this page with the current filters, changed by $set. */
function ap_url($set = [])
{
    global $apPage;
    $keep = array_intersect_key($_GET, array_flip(['q', 'pay', 'program', 'intake', 'from', 'to', 'page']));
    $q = array_filter(array_merge($keep, $set), function ($v) {
        return $v !== '' && $v !== null;
    });
    return $apPage . ($q ? '?' . http_build_query($q) : '');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Admin Panel</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">
  <style>
    .ap {
        --ap-accent: #4b49ac;
        --ap-ink: #1f2430;
        --ap-muted: #6b7280;
        --ap-line: #e4e7ee;
        --ap-soft: #f6f7fb;
        --ap-ok: #11845b;
        --ap-ok-bg: #e7f6ef;
        --ap-warn: #9a6200;
        --ap-warn-bg: #fff4dc;
        --ap-bad: #b42318;
        --ap-bad-bg: #fdecea;
        color: var(--ap-ink);
    }

    .ap * {
        box-sizing: border-box;
    }

    .ap-top {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 12px 20px;
        margin-bottom: 20px;
    }

    .ap-top h3 {
        margin: 0;
        font-size: 22px;
        font-weight: 600;
    }

    .ap-top p {
        margin: 4px 0 0;
        color: var(--ap-muted);
        font-size: 13px;
    }

    .ap-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .ap-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 14px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        background: #fff;
        color: var(--ap-ink);
        font-size: 13px;
        font-weight: 500;
        line-height: 1.3;
        text-decoration: none;
        cursor: pointer;
        white-space: nowrap;
    }

    .ap-btn:hover {
        border-color: var(--ap-accent);
        color: var(--ap-accent);
        text-decoration: none;
    }

    .ap-btn.primary {
        background: var(--ap-accent);
        border-color: var(--ap-accent);
        color: #fff;
    }

    .ap-btn.primary:hover {
        filter: brightness(1.1);
        color: #fff;
    }

    .ap-btn.sm {
        padding: 5px 10px;
        font-size: 12px;
    }

    .ap-btn[aria-disabled="true"] {
        opacity: .45;
        pointer-events: none;
    }

    .ap-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 14px;
        margin-bottom: 20px;
    }

    .ap-stat {
        background: #fff;
        border: 1px solid var(--ap-line);
        border-radius: 10px;
        padding: 16px 18px;
    }

    .ap-stat span {
        display: block;
        font-size: 12px;
        color: var(--ap-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .ap-stat b {
        display: block;
        margin-top: 6px;
        font-size: 24px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .ap-stat small {
        display: block;
        margin-top: 2px;
        font-size: 12px;
        color: var(--ap-muted);
    }

    .ap-card {
        background: #fff;
        border: 1px solid var(--ap-line);
        border-radius: 10px;
        margin-bottom: 20px;
    }

    .ap-card > h4 {
        margin: 0;
        padding: 14px 18px;
        border-bottom: 1px solid var(--ap-line);
        font-size: 15px;
        font-weight: 600;
    }

    .ap-filters {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: flex-end;
        padding: 16px 18px;
    }

    .ap-filters label {
        display: flex;
        flex-direction: column;
        gap: 4px;
        margin: 0;
        font-size: 12px;
        color: var(--ap-muted);
    }

    .ap-filters input,
    .ap-filters select {
        height: 36px;
        min-width: 150px;
        padding: 6px 10px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        background: #fff;
        color: var(--ap-ink);
        font-size: 13px;
    }

    .ap-filters .grow {
        flex: 1 1 220px;
    }

    .ap-filters .grow input {
        width: 100%;
    }

    .ap-table-wrap {
        overflow-x: auto;
    }

    .ap-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .ap-table th {
        text-align: left;
        font-weight: 600;
        font-size: 12px;
        color: var(--ap-muted);
        text-transform: uppercase;
        letter-spacing: .03em;
        padding: 10px 14px;
        background: var(--ap-soft);
        border-bottom: 1px solid var(--ap-line);
        white-space: nowrap;
    }

    .ap-table td {
        padding: 12px 14px;
        border-bottom: 1px solid var(--ap-line);
        vertical-align: top;
    }

    .ap-table tr:last-child td {
        border-bottom: 0;
    }

    .ap-table tbody tr:hover td {
        background: #fafbfe;
    }

    .ap-table .num {
        text-align: right;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .ap-table small {
        display: block;
        margin-top: 2px;
        color: var(--ap-muted);
        font-size: 12px;
    }

    .ap-table .nowrap {
        white-space: nowrap;
    }

    .ap-table td > a {
        color: inherit;
        text-decoration: none;
    }

    .ap-table td > a:hover {
        color: var(--ap-accent);
    }

    .ap-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12.5px;
    }

    .ap-badge {
        display: inline-block;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 600;
        white-space: nowrap;
        background: var(--ap-soft);
        color: var(--ap-muted);
    }

    .ap-badge.ok {
        background: var(--ap-ok-bg);
        color: var(--ap-ok);
    }

    .ap-badge.warn {
        background: var(--ap-warn-bg);
        color: var(--ap-warn);
    }

    .ap-badge.bad {
        background: var(--ap-bad-bg);
        color: var(--ap-bad);
    }

    .ap-badge.level {
        background: #eceafd;
        color: var(--ap-accent);
    }

    .ap-empty {
        padding: 40px 18px;
        text-align: center;
        color: var(--ap-muted);
    }

    .ap-alert {
        padding: 14px 18px;
        border-radius: 8px;
        margin-bottom: 20px;
        background: var(--ap-warn-bg);
        color: var(--ap-warn);
        border: 1px solid #f3dca8;
    }

    .ap-pager {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px 18px;
        border-top: 1px solid var(--ap-line);
        font-size: 13px;
        color: var(--ap-muted);
    }

    .ap-pager nav {
        display: flex;
        gap: 4px;
        flex-wrap: wrap;
    }

    .ap-pager a,
    .ap-pager span.cur {
        min-width: 32px;
        padding: 5px 9px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        text-align: center;
        color: var(--ap-ink);
        text-decoration: none;
    }

    .ap-pager span.cur {
        background: var(--ap-accent);
        border-color: var(--ap-accent);
        color: #fff;
    }

    .ap-pager a:hover {
        border-color: var(--ap-accent);
        color: var(--ap-accent);
    }

    .ap-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
        gap: 20px;
        align-items: start;
    }

    .ap-grid .ap-card {
        margin-bottom: 0;
    }

    .ap-dl {
        margin: 0;
        padding: 6px 18px 12px;
    }

    .ap-dl div {
        display: grid;
        grid-template-columns: 42% 58%;
        gap: 10px;
        padding: 8px 0;
        border-bottom: 1px dashed var(--ap-line);
        font-size: 13px;
    }

    .ap-dl div:last-child {
        border-bottom: 0;
    }

    .ap-dl dt {
        color: var(--ap-muted);
        font-weight: 400;
    }

    .ap-dl dd {
        margin: 0;
        word-break: break-word;
    }

    .ap-dl dd.empty {
        color: #b0b5c0;
    }

    .ap-docs {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
        gap: 14px;
        padding: 18px;
    }

    .ap-doc {
        border: 1px solid var(--ap-line);
        border-radius: 8px;
        padding: 14px;
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: #fff;
    }

    .ap-doc.missing {
        background: var(--ap-soft);
        border-style: dashed;
    }

    .ap-doc h5 {
        margin: 0;
        font-size: 13.5px;
        font-weight: 600;
        line-height: 1.35;
    }

    .ap-doc .meta {
        font-size: 12px;
        color: var(--ap-muted);
        word-break: break-all;
    }

    .ap-doc .meta b {
        color: var(--ap-ink);
        font-weight: 500;
    }

    .ap-doc .row-btns {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: auto;
    }

    .ap-head {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 14px;
        align-items: flex-start;
        margin-bottom: 20px;
    }

    .ap-head h3 {
        margin: 6px 0 4px;
        font-size: 22px;
        font-weight: 600;
    }

    .ap-head p {
        margin: 0;
        color: var(--ap-muted);
        font-size: 13px;
    }

    .ap-back {
        font-size: 13px;
        color: var(--ap-muted);
        text-decoration: none;
    }

    .ap-back:hover {
        color: var(--ap-accent);
    }

    .ap-viewer {
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(15, 18, 30, .62);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
    }

    .ap-viewer[hidden] {
        display: none;
    }

    .ap-viewer-card {
        width: min(1000px, 100%);
        height: min(88vh, 1100px);
        background: #fff;
        border-radius: 10px;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .ap-viewer-head {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 16px;
        border-bottom: 1px solid var(--ap-line);
    }

    .ap-viewer-head .t {
        flex: 1;
        min-width: 0;
    }

    .ap-viewer-head .t b {
        display: block;
        font-size: 14px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .ap-viewer-head .t small {
        color: var(--ap-muted);
        font-size: 12px;
    }

    .ap-viewer-body {
        flex: 1;
        background: #eef0f5;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: auto;
    }

    .ap-viewer-body iframe {
        width: 100%;
        height: 100%;
        border: 0;
        background: #fff;
    }

    .ap-viewer-body img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
    }

    .ap-tabs {
        display: flex;
        gap: 4px;
        margin-bottom: 20px;
        border-bottom: 1px solid var(--ap-line);
    }

    .ap-tabs a {
        padding: 10px 18px;
        color: var(--ap-muted);
        text-decoration: none;
        font-weight: 500;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
    }

    .ap-tabs a.on {
        color: var(--ap-accent);
        border-bottom-color: var(--ap-accent);
    }

    .ap-alert.ok {
        background: var(--ap-ok-bg);
        color: var(--ap-ok);
        border-color: #bfe6d3;
    }

    .ap-help {
        margin: 0;
        padding: 12px 18px 0;
        color: var(--ap-muted);
        font-size: 13px;
    }

    .ap-card > h4 + .ap-form-grid,
    .ap-card .ap-form-grid + h4 {
        margin-top: 0;
    }

    .ap-card .ap-form-grid + h4 {
        border-top: 1px solid var(--ap-line);
    }

    .ap-edit td {
        padding: 6px 8px;
        vertical-align: middle;
    }

    .ap-edit input[type=text],
    .ap-edit input[type=number],
    .ap-edit select {
        width: 100%;
        min-width: 120px;
        height: 34px;
        padding: 5px 8px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        font-size: 13px;
        background: #fff;
    }

    .ap-edit .ap-num {
        width: 64px;
        min-width: 64px;
    }

    .ap-edit .ap-new td {
        background: #fafbfe;
    }

    .ap-center {
        text-align: center;
    }

    .ap-form-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 14px;
        padding: 14px 18px;
        border-top: 1px solid var(--ap-line);
        font-size: 12px;
        color: var(--ap-muted);
    }

    .ap-form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 16px 20px;
        padding: 16px 18px;
    }

    .ap-form-grid > label,
    .ap-upload {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin: 0;
        font-size: 13px;
        font-weight: 500;
    }

    .ap-form-grid input[type=text],
    .ap-form-grid input[type=email],
    .ap-form-grid input[type=number],
    .ap-form-grid input[type=password] {
        height: 38px;
        padding: 6px 10px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        font-size: 13px;
        font-weight: 400;
    }

    .ap-form-grid small {
        color: var(--ap-muted);
        font-weight: 400;
        font-size: 12px;
    }

    .ap-checks {
        display: flex;
        flex-wrap: wrap;
        gap: 8px 18px;
        align-items: center;
        grid-column: 1 / -1;
        font-size: 13px;
    }

    .ap-checks small {
        flex-basis: 100%;
        color: var(--ap-muted);
        font-size: 12px;
    }

    .ap-check {
        display: inline-flex !important;
        flex-direction: row !important;
        align-items: center;
        gap: 6px;
        font-weight: 400 !important;
        margin: 0;
    }

    .ap-upload img {
        max-width: 220px;
        max-height: 90px;
        object-fit: contain;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        padding: 6px;
        background: var(--ap-soft);
    }

    .ap-subnav,
    .ap-groups {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 16px;
    }

    .ap-groups {
        padding: 14px 18px 0;
        margin: 0;
    }

    .ap-subnav a,
    .ap-groups a {
        padding: 6px 12px;
        border: 1px solid var(--ap-line);
        border-radius: 999px;
        font-size: 12.5px;
        color: var(--ap-ink);
        text-decoration: none;
        background: #fff;
    }

    .ap-groups a.on,
    .ap-subnav a:hover,
    .ap-groups a:hover {
        background: var(--ap-accent);
        border-color: var(--ap-accent);
        color: #fff;
    }

    .ap-texts {
        padding: 6px 18px 12px;
    }

    .ap-text {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 8px;
        padding: 12px 0;
        border-bottom: 1px dashed var(--ap-line);
    }

    .ap-text-key {
        grid-column: 1 / -1;
        color: var(--ap-muted);
    }

    .ap-text label {
        display: flex;
        flex-direction: column;
        gap: 3px;
        margin: 0;
        font-size: 11.5px;
        color: var(--ap-muted);
    }

    .ap-text textarea {
        width: 100%;
        padding: 6px 8px;
        border: 1px solid var(--ap-line);
        border-radius: 6px;
        font-size: 13px;
        color: var(--ap-ink);
        resize: vertical;
        min-height: 34px;
    }

    @media (max-width: 1100px) {
        .ap-text {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 600px) {
        .ap-dl div {
            grid-template-columns: 1fr;
            gap: 2px;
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
          <div class="ap">
            <?= aps_tabs($apTitle) ?>
            <?= aps_flash() ?>
            <?php if (($_GET['tab'] ?? '') === 'settings'): ?>
            <!-- Settings: what the portal offers for this level -->
            <?= aps_options_form($conn, 'programs', 'program', $apLevel, ($apLevel === 'master' ? 'PG (Master)' : 'UG (Bachelor)') . ' programs', 'The "Academic Program" list of the portal when a student chooses ' . ($apLevel === 'master' ? 'Graduate (Master)' : 'Undergraduate (Bachelor)') . '. Inactive programs are hidden.') ?>
            <?php if ($apLevel === 'bachelor'): ?>
            <?= aps_options_form($conn, 'intakes', 'intake', '', 'Intakes (UG and PG)', 'The "Intake" list of the portal, the same for UG and PG.') ?>
            <?php endif; ?>
            <?= aps_docs_form($conn, $apLevel === 'master' ? 'master' : 'all', $apLevel === 'master' ? 'Extra documents for PG' : 'Documents for every applicant (UG and PG)', $apLevel === 'master' ? 'Shown only to Graduate (Master) applicants, after the common documents (those are set in Apply UG\'s List, Settings).' : 'Upload slots every applicant sees. PG-only slots (Bachelor degree, parents\' ID) are set in Apply PG\'s List, Settings.') ?>
            <?php else: ?>
            <?php if (!empty($apDbError)): ?>
            <div class="ap-alert">The portal tables could not be read. Import <b>nexora_portal.sql</b> into the database, then reload this page.</div>
            <?php endif; ?>

            <?php if (isset($_GET['view']) && !$apView): ?>
            <div class="ap-alert">This application was not found. <a href="<?= ap_e($apPage) ?>">Back to the list</a></div>
            <?php endif; ?>

            <?php if ($apView): ?>
            <?php
                $apIsPaid = !empty($apView['payment_ref']);
                $apRow = function ($label, $value) {
                    $value = trim((string)($value ?? ''));
                    return '<div><dt>' . ap_e($label) . '</dt><dd' . ($value === '' ? ' class="empty">Not provided' : '>' . nl2br(ap_e($value), false)) . '</dd></div>';
                };
                $apSlots = [];
                foreach ($apDocLabels as $apKey => $apLabel) {
                    if ($apLevel !== 'master' && in_array($apKey, $apMasterOnlyDocs, true) && !isset($apViewDocs[$apKey])) continue;
                    $apSlots[$apKey] = $apLabel;
                }
                $apUploaded = 0;
                foreach ($apViewDocs as $apD) if (ap_doc_path($apD)) $apUploaded++;
            ?>
            <!-- One application -->
            <div class="ap-head">
              <div>
                <a class="ap-back" href="<?= ap_e($apPage) ?>">&larr; Back to <?= ap_e($apTitle) ?></a>
                <h3><?= ap_e($apView['full_name']) ?></h3>
                <p>
                  <span class="ap-badge level"><?= $apLevel === 'master' ? 'PG (Master)' : 'UG (Bachelor)' ?></span>
                  <?php if ($apIsPaid): ?>
                  <span class="ap-badge ok">Fee paid &middot; <?= ap_e($apView['payment_ref']) ?></span>
                  <?php else: ?>
                  <span class="ap-badge warn">Fee not paid</span>
                  <?php endif; ?>
                  &nbsp;Passport <span class="ap-mono"><?= ap_e($apView['passport']) ?></span> &middot; Submitted <?= ap_e(ap_date($apView['submitted_at'])) ?>
                </p>
              </div>
              <div class="ap-actions">
                <a class="ap-btn primary" href="<?= ap_e($apPage . '?zip=' . (int)$apView['id']) ?>"<?= $apUploaded ? '' : ' aria-disabled="true"' ?>>Download all documents (ZIP)</a>
                <a class="ap-btn" href="mailto:<?= ap_e($apView['email']) ?>">Email applicant</a>
              </div>
            </div>

            <div class="ap-card">
              <h4>Documents (<?= (int)$apUploaded ?> uploaded)</h4>
              <div class="ap-docs">
                <?php foreach ($apSlots as $apKey => $apLabel): ?>
                <?php $apD = $apViewDocs[$apKey] ?? null; $apOk = $apD && ap_doc_path($apD); ?>
                <div class="ap-doc<?= $apOk ? '' : ' missing' ?>">
                  <h5><?= ap_e($apLabel) ?></h5>
                  <?php if ($apOk): ?>
                  <?php $apLink = $apPage . '?file=' . (int)$apView['id'] . '&doc=' . rawurlencode($apKey); ?>
                  <div class="meta"><b><?= ap_e($apD['original_name']) ?></b><br><?= $apD['mime_type'] === 'application/pdf' ? 'PDF' : 'JPG' ?> &middot; <?= ap_e(ap_size($apD['file_size'])) ?> &middot; <?= ap_e(ap_date($apD['uploaded_at'])) ?></div>
                  <div class="row-btns">
                    <button type="button" class="ap-btn sm primary" data-view-doc="<?= ap_e($apLink) ?>" data-doc-title="<?= ap_e($apLabel . ': ' . $apD['original_name']) ?>" data-doc-type="<?= ap_e($apD['mime_type']) ?>">View</button>
                    <a class="ap-btn sm" href="<?= ap_e($apLink) ?>" target="_blank" rel="noopener">Open in new tab</a>
                    <a class="ap-btn sm" href="<?= ap_e($apLink . '&dl=1') ?>">Download</a>
                  </div>
                  <?php else: ?>
                  <div class="meta">Not uploaded</div>
                  <?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="ap-grid">
              <div class="ap-card">
                <h4>Program</h4>
                <dl class="ap-dl">
                  <?= $apRow('Admission type', $apLevel === 'master' ? 'Graduate (Master)' : 'Undergraduate (Bachelor)') ?>
                  <?= $apRow('Academic program', $apView['program']) ?>
                  <?= $apRow('Intake', $apView['intake']) ?>
                  <?= $apRow('Submitted', ap_date($apView['submitted_at'])) ?>
                  <?= $apRow('Last updated', ap_date($apView['updated_at'])) ?>
                </dl>
              </div>
              <div class="ap-card">
                <h4>Personal information</h4>
                <dl class="ap-dl">
                  <?= $apRow('Full name (as in passport)', $apView['full_name']) ?>
                  <?= $apRow('Date of birth', ap_date($apView['dob'], false)) ?>
                  <?= $apRow('Gender', $apView['gender']) ?>
                  <?= $apRow('Nationality', $apView['nationality']) ?>
                  <?= $apRow('Passport number', $apView['passport']) ?>
                  <?= $apRow('Passport expiry', ap_date($apView['passport_expiry'], false)) ?>
                  <?= $apRow('Email', $apView['email']) ?>
                  <?= $apRow('Phone', $apView['phone']) ?>
                </dl>
              </div>
              <div class="ap-card">
                <h4>Family information</h4>
                <dl class="ap-dl">
                  <?= $apRow("Father's name", $apView['father_name']) ?>
                  <?= $apRow("Mother's name", $apView['mother_name']) ?>
                </dl>
              </div>
              <div class="ap-card">
                <h4>Academic information</h4>
                <dl class="ap-dl">
                  <?php if ($apLevel === 'master'): ?>
                  <?= $apRow('Bachelor: university', $apView['b_university']) ?>
                  <?= $apRow('Bachelor: degree / major', $apView['b_subject']) ?>
                  <?= $apRow('Bachelor: CGPA (of 4.00)', $apView['b_cgpa']) ?>
                  <?= $apRow('Bachelor: passing year', $apView['b_year']) ?>
                  <?php endif; ?>
                  <?= $apRow('HSC: institution', $apView['hsc_institution']) ?>
                  <?= $apRow('HSC: GPA (of 5.00)', $apView['hsc_gpa']) ?>
                  <?= $apRow('HSC: passing year', $apView['hsc_year']) ?>
                  <?= $apRow('SSC: institution', $apView['ssc_institution']) ?>
                  <?= $apRow('SSC: GPA (of 5.00)', $apView['ssc_gpa']) ?>
                  <?= $apRow('SSC: passing year', $apView['ssc_year']) ?>
                  <?= $apRow('IELTS overall band', $apView['ielts_score']) ?>
                  <?= $apRow('IELTS test date', ap_date($apView['ielts_date'], false)) ?>
                </dl>
              </div>
              <div class="ap-card">
                <h4>Additional information</h4>
                <dl class="ap-dl">
                  <?= $apRow('Heard about us via', $apView['heard_from']) ?>
                  <?= $apRow('Scholarship interest', $apView['scholarship_interest'] ? 'Yes' : 'No') ?>
                  <?= $apRow('On-campus housing needed', $apView['housing_needed'] ? 'Yes' : 'No') ?>
                  <?= $apRow('Note to admission office', $apView['note']) ?>
                </dl>
              </div>
              <div class="ap-card">
                <h4>Application fee and account</h4>
                <dl class="ap-dl">
                  <?= $apRow('Fee status', $apIsPaid ? 'Paid' : 'Not paid') ?>
                  <?php if ($apIsPaid): ?>
                  <?= $apRow('Reference', $apView['payment_ref']) ?>
                  <?= $apRow('Amount', $apView['pay_currency'] ? ap_amount($apView['pay_amount'], $apView['pay_currency']) : '') ?>
                  <?= $apRow('Method', $apMethodNames[$apView['pay_method']] ?? $apView['pay_method']) ?>
                  <?= $apRow('Paid at', ap_date($apView['paid_at'])) ?>
                  <?php endif; ?>
                  <?= $apRow('Account created', ap_date($apView['account_created'])) ?>
                  <?= $apRow('Last login', ap_date($apView['last_login_at'])) ?>
                </dl>
              </div>
            </div>

            <!-- Document viewer -->
            <div class="ap-viewer" id="apViewer" hidden role="dialog" aria-modal="true" aria-labelledby="apViewerTitle">
              <div class="ap-viewer-card">
                <div class="ap-viewer-head">
                  <div class="t"><b id="apViewerTitle"></b><small id="apViewerMeta"></small></div>
                  <a class="ap-btn sm" id="apViewerOpen" href="#" target="_blank" rel="noopener">Open in new tab</a>
                  <a class="ap-btn sm" id="apViewerDl" href="#">Download</a>
                  <button type="button" class="ap-btn sm" id="apViewerClose">Close</button>
                </div>
                <div class="ap-viewer-body" id="apViewerBody"></div>
              </div>
            </div>

            <?php else: ?>
            <!-- List -->
            <div class="ap-top">
              <div>
                <h3><?= ap_e($apHeading) ?></h3>
                <p>International students who applied through the Nexora Portal. Open an application to see every detail and the uploaded documents.</p>
              </div>
              <div class="ap-actions">
                <a class="ap-btn primary" href="<?= ap_e(ap_url(['export' => 'csv', 'page' => null])) ?>">Download CSV (Excel)</a>
              </div>
            </div>

            <div class="ap-stats">
              <div class="ap-stat"><span>Applications</span><b><?= (int)$apStats['total'] ?></b><small>All time</small></div>
              <div class="ap-stat"><span>Fee paid</span><b><?= (int)$apStats['paid'] ?></b><small>Complete applications</small></div>
              <div class="ap-stat"><span>Fee not paid</span><b><?= max(0, $apStats['total'] - $apStats['paid']) ?></b><small>Submitted, waiting for payment</small></div>
              <div class="ap-stat"><span>Today</span><b><?= (int)$apStats['today'] ?></b><small>Submitted today</small></div>
            </div>

            <div class="ap-card">
              <form class="ap-filters" method="get" action="<?= ap_e($apPage) ?>">
                <label class="grow">Search
                  <input type="search" name="q" value="<?= ap_e($apQ) ?>" placeholder="Name, passport, email, phone, nationality, payment ref">
                </label>
                <label>Fee
                  <select name="pay">
                    <option value="">All</option>
                    <option value="paid"<?= $apPay === 'paid' ? ' selected' : '' ?>>Paid</option>
                    <option value="unpaid"<?= $apPay === 'unpaid' ? ' selected' : '' ?>>Not paid</option>
                  </select>
                </label>
                <label>Program
                  <select name="program">
                    <option value="">All programs</option>
                    <?php foreach ($apPrograms as $apP): ?>
                    <option value="<?= ap_e($apP) ?>"<?= $apProgram === $apP ? ' selected' : '' ?>><?= ap_e($apP) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label>Intake
                  <select name="intake">
                    <option value="">All</option>
                    <?php foreach ($apIntakes as $apI): ?>
                    <option value="<?= ap_e($apI) ?>"<?= $apIntake === $apI ? ' selected' : '' ?>><?= ap_e($apI) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label>From<input type="date" name="from" value="<?= ap_e($apFrom) ?>"></label>
                <label>To<input type="date" name="to" value="<?= ap_e($apTo) ?>"></label>
                <button class="ap-btn primary" type="submit">Filter</button>
                <?php if ($apQ !== '' || $apPay !== '' || $apProgram !== '' || $apIntake !== '' || $apFrom !== '' || $apTo !== ''): ?>
                <a class="ap-btn" href="<?= ap_e($apPage) ?>">Clear</a>
                <?php endif; ?>
              </form>
            </div>

            <div class="ap-card">
              <?php if (!$apRows): ?>
              <div class="ap-empty"><?= $apStats['total'] ? 'No application matches these filters.' : 'No application yet. They appear here as soon as a student submits one in the portal.' ?></div>
              <?php else: ?>
              <div class="ap-table-wrap">
                <table class="ap-table">
                  <thead>
                    <tr>
                      <th>#</th>
                      <th>Applicant</th>
                      <th>Passport</th>
                      <th>Nationality</th>
                      <th>Program</th>
                      <th>Documents</th>
                      <th>Fee</th>
                      <th>Submitted</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($apRows as $apI => $apR): ?>
                    <tr>
                      <td class="num"><?= ($apPageNo - 1) * $apPerPage + $apI + 1 ?></td>
                      <td><b><?= ap_e($apR['full_name']) ?></b><small><?= ap_e($apR['email']) ?><?= $apR['phone'] ? ' &middot; ' . ap_e($apR['phone']) : '' ?></small></td>
                      <td class="ap-mono nowrap"><?= ap_e($apR['passport']) ?></td>
                      <td><?= ap_e($apR['nationality']) ?></td>
                      <td><?= ap_e($apR['program']) ?><small><?= ap_e($apR['intake']) ?></small></td>
                      <td class="nowrap"><?= (int)$apR['doc_count'] ?> file<?= (int)$apR['doc_count'] === 1 ? '' : 's' ?></td>
                      <td class="nowrap">
                        <?php if ($apR['payment_ref']): ?>
                        <span class="ap-badge ok">Paid</span><small><?= ap_e(ap_amount($apR['pay_amount'], $apR['pay_currency'])) ?></small>
                        <?php else: ?>
                        <span class="ap-badge warn">Not paid</span>
                        <?php endif; ?>
                      </td>
                      <td class="nowrap"><?= ap_e(ap_date($apR['submitted_at'], false)) ?><small><?= ap_e(date('h:i A', strtotime($apR['submitted_at']))) ?></small></td>
                      <td class="nowrap">
                        <a class="ap-btn sm primary" href="<?= ap_e($apPage . '?view=' . (int)$apR['id']) ?>">View</a>
                        <a class="ap-btn sm" href="<?= ap_e($apPage . '?zip=' . (int)$apR['id']) ?>" title="Download all documents"<?= (int)$apR['doc_count'] ? '' : ' aria-disabled="true"' ?>>ZIP</a>
                      </td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php endif; ?>
              <?php if ($apTotal > 0): ?>
              <div class="ap-pager">
                <span>Showing <?= ($apPageNo - 1) * $apPerPage + 1 ?>&ndash;<?= min($apTotal, $apPageNo * $apPerPage) ?> of <?= (int)$apTotal ?></span>
                <?php if ($apPages > 1): ?>
                <nav aria-label="Pages">
                  <?php if ($apPageNo > 1): ?><a href="<?= ap_e(ap_url(['page' => $apPageNo - 1])) ?>">&lsaquo;</a><?php endif; ?>
                  <?php for ($apN = max(1, $apPageNo - 3); $apN <= min($apPages, $apPageNo + 3); $apN++): ?>
                  <?php if ($apN === $apPageNo): ?><span class="cur"><?= $apN ?></span><?php else: ?><a href="<?= ap_e(ap_url(['page' => $apN])) ?>"><?= $apN ?></a><?php endif; ?>
                  <?php endfor; ?>
                  <?php if ($apPageNo < $apPages): ?><a href="<?= ap_e(ap_url(['page' => $apPageNo + 1])) ?>">&rsaquo;</a><?php endif; ?>
                </nav>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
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
  <script src="js/bootstrap.bundle.min.js"></script>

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
  <script>
  /* Nexora portal admin lists: open the current menu group, and the document viewer */
  document.addEventListener("DOMContentLoaded", function () {
    var here = location.pathname.split("/").pop();
    var link = document.querySelector('#sidebar a.nav-link[href="' + here + '"]');
    if (link) {
      link.classList.add("active");
      var box = link.closest(".collapse");
      if (box) {
        box.classList.add("show");
        var toggle = document.querySelector('#sidebar .menu-toggle[href="#' + box.id + '"]');
        if (toggle) toggle.setAttribute("aria-expanded", "true");
      }
    }

    var viewer = document.getElementById("apViewer");
    if (!viewer) return;
    var body = document.getElementById("apViewerBody");
    function closeViewer() { viewer.hidden = true; body.innerHTML = ""; }
    document.querySelectorAll("[data-view-doc]").forEach(function (b) {
      b.addEventListener("click", function () {
        var url = b.getAttribute("data-view-doc");
        var title = b.getAttribute("data-doc-title");
        var pdf = b.getAttribute("data-doc-type") === "application/pdf";
        document.getElementById("apViewerTitle").textContent = title;
        document.getElementById("apViewerMeta").textContent = pdf ? "PDF" : "JPG";
        document.getElementById("apViewerOpen").href = url;
        document.getElementById("apViewerDl").href = url + "&dl=1";
        body.innerHTML = "";
        var el = document.createElement(pdf ? "iframe" : "img");
        el.src = url;
        if (pdf) { el.title = title; } else { el.alt = title; }
        body.appendChild(el);
        viewer.hidden = false;
        document.getElementById("apViewerClose").focus();
      });
    });
    document.getElementById("apViewerClose").addEventListener("click", closeViewer);
    viewer.addEventListener("click", function (e) { if (e.target === viewer) closeViewer(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && !viewer.hidden) closeViewer(); });
  });
  </script>
  </body>

</html>