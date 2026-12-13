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

$apPage    = 'web-payment-list.php';
$apPerPage = 25;

mysqli_set_charset($conn, 'utf8mb4');

$apMethodNames = [
    'visa' => 'Visa', 'mastercard' => 'Mastercard', 'credit' => 'Credit Card', 'debit' => 'Debit Card', 'wise' => 'Wise Card',
    'alipay' => 'Alipay', 'wechat' => 'WeChat Pay', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket',
    'upi' => 'UPI', 'paytm' => 'Paytm', 'phonepe' => 'PhonePe', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa', 'esewa' => 'eSewa',
    'khalti' => 'Khalti', 'paypay' => 'PayPay', 'kakaopay' => 'KakaoPay', 'naverpay' => 'Naver Pay', 'tng' => "Touch 'n Go eWallet",
    'grabpay' => 'GrabPay', 'paynow' => 'PayNow', 'gopay' => 'GoPay', 'ovo' => 'OVO', 'dana' => 'DANA', 'gcash' => 'GCash', 'maya' => 'Maya',
    'promptpay' => 'PromptPay', 'truemoney' => 'TrueMoney', 'momo' => 'MoMo', 'zalopay' => 'ZaloPay', 'stcpay' => 'STC Pay', 'ideal' => 'iDEAL', 'twint' => 'TWINT',
];
$apGatewayNames = ['stripe' => 'Stripe', 'sslcommerz' => 'SSLCommerz', 'demo' => 'Demo'];
$apLevelPages = ['bachelor' => 'web-apply-ug-list.php', 'master' => 'web-apply-pg-list.php'];

if (!function_exists('ap_e')) {
    function ap_e($v)
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* Prepared SELECT */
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
            if ($types !== '') {
                mysqli_stmt_bind_param($st, $types, ...$params);
            }
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $rows[] = $row;
            }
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
        if (!$v || strpos((string)$v, '0000') === 0) {
            return '';
        }
        $t = strtotime((string)$v);
        return $t ? date($time ? 'd M Y, h:i A' : 'd M Y', $t) : '';
    }
}

/* CSV cell */
if (!function_exists('ap_csv')) {
    function ap_csv($v)
    {
        $v = (string)($v ?? '');
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}

function ap_amount($amount, $currency)
{
    $dec = in_array($currency, ['JPY', 'KRW', 'VND'], true) ? 0 : 2;
    return number_format((float)$amount, $dec) . ' ' . $currency;
}

/* Settings tab */
$apsLangs = ['en' => 'English', 'bn' => 'Bangla', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian'];

if (!function_exists('aps_exec')) {
    function aps_exec($conn, $sql, $types = '', $params = [])
    {
        $st = mysqli_prepare($conn, $sql);
        if (!$st) {
            return false;
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($st, $types, ...$params);
        }
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
}

/* One token per admin session */
if (!function_exists('aps_token')) {
    function aps_token()
    {
        if (empty($_SESSION['aps_token'])) {
            $_SESSION['aps_token'] = bin2hex(random_bytes(16));
        }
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
        foreach (ap_rows($conn, 'SELECT setting_key, value FROM portal_settings') as $r) {
            $out[$r['setting_key']] = (string)$r['value'];
        }
        return $out;
    }
}

if (!function_exists('aps_set')) {
    function aps_set($conn, $key, $value)
    {
        aps_exec($conn, 'INSERT INTO portal_settings (setting_key, value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE value = VALUES(value)', 'ss', [$key, (string)$value]);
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
                aps_exec($conn, 'DELETE
                    FROM portal_options
                    WHERE id = ? AND kind = ? AND level = ?', 'iss', [$id, $kind, $level]);
                continue;
            }
            $en = trim((string)($r['en'] ?? ''));
            if ($en === '') {
                continue;
            }
            $v = [];
            foreach ($apsLangs as $code => $name) {
                $v[$code] = mb_substr(trim((string)($r[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            }
            aps_exec(
                $conn,
                'UPDATE portal_options
                    SET value_en = ?, value_bn = ?, value_fr = ?, value_es = ?, value_ru = ?, sort_order = ?, status = ?
                    WHERE id = ? AND kind = ? AND level = ?',
                'sssssisiss',
                [
                    $v['en'],
                    $v['bn'],
                    $v['fr'],
                    $v['es'],
                    $v['ru'],
                    (int)($r['sort'] ?? 0),
                    ($r['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active',
                    $id,
                    $kind,
                    $level
                ]
            );
        }
        $n = $_POST['new'] ?? [];
        if (is_array($n) && trim((string)($n['en'] ?? '')) !== '') {
            $v = [];
            foreach ($apsLangs as $code => $name) {
                $v[$code] = mb_substr(trim((string)($n[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            }
            aps_exec(
                $conn,
                'INSERT INTO portal_options (kind, level, value_en, value_bn, value_fr, value_es, value_ru, sort_order, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'sssssssis',
                [
                    $kind,
                    $level,
                    $v['en'],
                    $v['bn'],
                    $v['fr'],
                    $v['es'],
                    $v['ru'],
                    (int)($n['sort'] ?? 0),
                    ($n['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active'
                ]
            );
        }
    }
}

if (!function_exists('aps_options_form')) {
    function aps_options_form($conn, $action, $kind, $level, $title, $help)
    {
        global $apsLangs, $apPage;
        $rows = ap_rows($conn, 'SELECT *
            FROM portal_options
            WHERE kind = ? AND level = ?
            ORDER BY sort_order, id', 'ss', [$kind, $level]);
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
            foreach ($apsLangs as $code => $name) {
                $v[$code] = mb_substr(trim((string)($r[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            }
            if ($v['en'] === '') {
                continue;
            }
            aps_exec(
                $conn,
                'UPDATE portal_doc_slots
                    SET label_en = ?, label_bn = ?, label_fr = ?, label_es = ?, label_ru = ?, required = ?, sort_order = ?, status = ?
                    WHERE id = ? AND level = ?',
                'sssssiisis',
                [
                    $v['en'],
                    $v['bn'],
                    $v['fr'],
                    $v['es'],
                    $v['ru'],
                    !empty($r['required']) ? 1 : 0,
                    (int)($r['sort'] ?? 0),
                    ($r['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active',
                    $id,
                    $level
                ]
            );
        }
        $n = $_POST['newdoc'] ?? [];
        $key = preg_replace('/[^A-Za-z]/', '', (string)($n['key'] ?? ''));
        if (is_array($n) && trim((string)($n['en'] ?? '')) !== '') {
            if (strlen($key) < 2 || strlen($key) > 20) {
                return 'The short code of a new document must be 2 to 20 English letters, e.g. "transcript".';
            }
            if (ap_rows($conn, 'SELECT id FROM portal_doc_slots WHERE doc_key = ?', 's', [$key])) {
                return 'A document with the code "' . $key . '" already exists.';
            }
            $v = [];
            foreach ($apsLangs as $code => $name) {
                $v[$code] = mb_substr(trim((string)($n[$code] ?? '')), 0, $code === 'en' ? 150 : 190);
            }
            aps_exec(
                $conn,
                'INSERT INTO portal_doc_slots (doc_key, level, required, label_en, label_bn, label_fr, label_es, label_ru, sort_order, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'ssisssssis',
                [
                    $key,
                    $level,
                    !empty($n['required']) ? 1 : 0,
                    $v['en'],
                    $v['bn'],
                    $v['fr'],
                    $v['es'],
                    $v['ru'],
                    (int)($n['sort'] ?? 0),
                    ($n['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active'
                ]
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
        if ($m === '') {
            return '';
        }
        $bad = strpos($m, '!') === 0;
        return '<div class="ap-alert' . ($bad ? '' : ' ok') . '">' . ap_e(ltrim($m, '!')) . '</div>';
    }
}

/* ---------- Settings tab: fee, payment methods, gateway keys ---------- */
$apsSecretKeys = ['stripe_secret', 'stripe_webhook_secret', 'ssl_store_pass'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aps_action'] ?? '') === 'payment') {
    if (!aps_token_ok()) {
        aps_done($apPage, '!The form had expired. Please try again.');
    }
    $apsFee = (float)str_replace(',', '.', (string)($_POST['fee_usd'] ?? ''));
    if ($apsFee <= 0 || $apsFee > 10000) {
        aps_done($apPage, '!Enter an application fee between 1 and 10000 US$.');
    }
    aps_set($conn, 'fee_usd', rtrim(rtrim(number_format($apsFee, 2, '.', ''), '0'), '.'));
    $apsOn = array_intersect(array_keys($apMethodNames), (array)($_POST['methods'] ?? []));
    aps_set($conn, 'methods_off', implode(',', array_diff(array_keys($apMethodNames), $apsOn)));
    aps_set($conn, 'stripe_wallets', implode(',', array_intersect(['alipay', 'wechat'], (array)($_POST['wallets'] ?? []))));
    aps_set($conn, 'ssl_store_id', trim((string)($_POST['ssl_store_id'] ?? '')));
    aps_set($conn, 'ssl_sandbox', !empty($_POST['ssl_sandbox']) ? '1' : '0');
    aps_set($conn, 'payment_mode', ($_POST['payment_mode'] ?? '') === 'live' ? 'live' : 'demo');
    foreach ($apsSecretKeys as $apsK) {
        if (!empty($_POST['clear'][$apsK])) {
            aps_set($conn, $apsK, '');
        } elseif (trim((string)($_POST[$apsK] ?? '')) !== '') {
            aps_set($conn, $apsK, trim((string)$_POST[$apsK]));   // an empty box keeps the saved key
        }
    }
    aps_done($apPage, 'Payment settings saved.');
}
$apsPortalUrl = (((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'your-site')
    . rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/x.php'))), '/') . '/portal/');

/* ---------- Filters (list and CSV use the same ones) ---------- */
$apQ      = trim((string)($_GET['q'] ?? ''));
$apStatus = in_array($_GET['status'] ?? '', ['paid', 'pending', 'failed', 'all'], true) ? $_GET['status'] : 'paid';
$apLevel  = in_array($_GET['level'] ?? '', ['bachelor', 'master'], true) ? $_GET['level'] : '';
$apMethod = isset($apMethodNames[$_GET['method'] ?? '']) ? $_GET['method'] : '';
$apFrom   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '';
$apTo     = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '';

$apWhere  = [];
$apTypes  = '';
$apParams = [];
if ($apStatus !== 'all') {
    $apWhere[] = 'p.status = ?';
    $apTypes .= 's';
    $apParams[] = $apStatus;
}
if ($apQ !== '') {
    $apLike = '%' . addcslashes($apQ, '%_\\') . '%';
    $apWhere[] = '(p.ref LIKE ? OR p.gateway_ref LIKE ? OR p.passport LIKE ? OR a.full_name LIKE ? OR u.full_name LIKE ? OR a.email LIKE ? OR u.email LIKE ?)';
    $apTypes .= 'sssssss';
    array_push($apParams, $apLike, $apLike, $apLike, $apLike, $apLike, $apLike, $apLike);
}
if ($apLevel !== '') {
    $apWhere[] = 'a.adm_type = ?';
    $apTypes .= 's';
    $apParams[] = $apLevel;
}
if ($apMethod !== '') {
    $apWhere[] = 'p.method = ?';
    $apTypes .= 's';
    $apParams[] = $apMethod;
}
if ($apFrom !== '') {
    $apWhere[] = 'COALESCE(p.paid_at, p.created_at) >= ?';
    $apTypes .= 's';
    $apParams[] = $apFrom . ' 00:00:00';
}
if ($apTo !== '') {
    $apWhere[] = 'COALESCE(p.paid_at, p.created_at) <= ?';
    $apTypes .= 's';
    $apParams[] = $apTo . ' 23:59:59';
}
$apWhereSql = $apWhere ? implode(' AND ', $apWhere) : '1 = 1';
$apBaseSql = "FROM portal_payments p
            LEFT JOIN portal_applications a ON a.passport = p.passport
            LEFT JOIN portal_users u ON u.passport = p.passport
            WHERE $apWhereSql";
$apSelect = "SELECT p.*, COALESCE(a.full_name, u.full_name) AS applicant, COALESCE(a.email, u.email) AS email,
                    a.id AS app_id, a.adm_type, a.program, a.intake, a.nationality, a.phone
             $apBaseSql";
$apOrder = ' ORDER BY COALESCE(p.paid_at, p.created_at) DESC, p.id DESC';

/* ---------- CSV export of the filtered list: ?export=csv ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $apRows = ap_rows($conn, $apSelect . $apOrder, $apTypes, $apParams);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payments-' . ($apStatus === 'all' ? 'all' : $apStatus) . '-' . date('Y-m-d') . '.csv"');
    $apOut = fopen('php://output', 'w');
    fwrite($apOut, "\xEF\xBB\xBF");   // BOM: Excel then reads non-English letters correctly
    fputcsv($apOut, ['Payment ID', 'Reference', 'Status', 'Applicant', 'Email', 'Phone', 'Passport No', 'Level', 'Program', 'Intake', 'Nationality',
        'Amount', 'Currency', 'Fee (USD)', 'Method', 'Gateway', 'Gateway Ref', 'Started At', 'Paid At']);
    foreach ($apRows as $apR) {
        fputcsv($apOut, array_map('ap_csv', [
            $apR['id'], $apR['ref'], ucfirst($apR['status']), $apR['applicant'], $apR['email'], $apR['phone'], $apR['passport'],
            $apR['adm_type'] === 'master' ? 'PG (Master)' : ($apR['adm_type'] === 'bachelor' ? 'UG (Bachelor)' : ''),
            $apR['program'], $apR['intake'], $apR['nationality'],
            number_format((float)$apR['amount'], 2, '.', ''), $apR['currency'], number_format((float)$apR['fee_usd'], 2, '.', ''),
            $apMethodNames[$apR['method']] ?? $apR['method'], $apGatewayNames[$apR['gateway']] ?? $apR['gateway'], $apR['gateway_ref'],
            $apR['created_at'], $apR['paid_at'],
        ]));
    }
    fclose($apOut);
    exit();
}

/* ---------- List ---------- */
$apToday = date('Y-m-d');   // PHP's clock, the same clock that wrote paid_at
$apStats = ['paid' => 0, 'today' => 0, 'pending' => 0, 'ug' => 0, 'pg' => 0];
$apS = ap_rows(
    $conn,
    "SELECT SUM(p.status = 'paid') AS paid, SUM(p.status = 'paid' AND DATE(p.paid_at) = ?) AS today, SUM(p.status = 'pending') AS pending,
            SUM(p.status = 'paid' AND a.adm_type = 'bachelor') AS ug, SUM(p.status = 'paid' AND a.adm_type = 'master') AS pg
     FROM portal_payments p LEFT JOIN portal_applications a ON a.passport = p.passport",
    's',
    [$apToday]
);
if ($apS) {
    foreach ($apStats as $apK => $apV) {
        $apStats[$apK] = (int)$apS[0][$apK];
    }
}
$apTotals = ap_rows($conn, "SELECT currency, SUM(amount) AS total, COUNT(*) AS n
    FROM portal_payments
    WHERE status = 'paid'
    GROUP BY currency
    ORDER BY n DESC, currency");
$apUsdTotal = ap_rows($conn, "SELECT SUM(fee_usd) AS usd FROM portal_payments WHERE status = 'paid'");

$apC = ap_rows($conn, 'SELECT COUNT(*) AS n ' . $apBaseSql, $apTypes, $apParams);
$apTotal = $apC ? (int)$apC[0]['n'] : 0;
$apPages = max(1, (int)ceil($apTotal / $apPerPage));
$apPageNo = min(max(1, (int)($_GET['page'] ?? 1)), $apPages);
$apRows = ap_rows(
    $conn,
    $apSelect . $apOrder . ' LIMIT ? OFFSET ?',
    $apTypes . 'ii',
    array_merge($apParams, [$apPerPage, ($apPageNo - 1) * $apPerPage])
);
$apMethodsUsed = array_column(ap_rows($conn, 'SELECT DISTINCT method FROM portal_payments ORDER BY method'), 'method');

/* Link to this page with the current filters, changed by $set. */
function ap_url($set = [])
{
    global $apPage;
    $keep = array_intersect_key($_GET, array_flip(['q', 'status', 'level', 'method', 'from', 'to', 'page']));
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
<title>Payment List</title>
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
                    <?= aps_tabs('Payment List') ?>
                    <?= aps_flash() ?>

                    <?php if (($_GET['tab'] ?? '') === 'settings'): ?>
                        <?php
                        $apsS = aps_settings($conn);
                        $apsOff = array_filter(explode(',', $apsS['methods_off'] ?? ''));
                        $apsWallets = array_filter(explode(',', $apsS['stripe_wallets'] ?? ''));
                        ?>
                        <form class="ap-card" method="post" action="<?= ap_e($apPage) ?>?tab=settings" autocomplete="off">
                            <input type="hidden" name="aps_token" value="<?= ap_e(aps_token()) ?>">
                            <input type="hidden" name="aps_action" value="payment">

                            <h4>Payment mode</h4>
                            <div class="ap-form-grid">
                                <label>Mode
                                    <select name="payment_mode" style="height:38px;border:1px solid var(--ap-line);border-radius:6px;padding:0 10px">
                                        <option value="demo"<?= ($apsS['payment_mode'] ?? 'demo') !== 'live' ? ' selected' : '' ?>>Demo: own checkout page, no real money (presentations)</option>
                                        <option value="live"<?= ($apsS['payment_mode'] ?? '') === 'live' ? ' selected' : '' ?>>Live: Stripe / SSLCommerz with the keys below</option>
                                    </select>
                                    <small>Demo shows every ticked method and a checkout page; "Pay" marks the fee as paid. Gateway keys are not needed.</small>
                                </label>
                            </div>

                            <h4>Application fee</h4>
                            <div class="ap-form-grid">
                                <label>Fee in US$ *
                                    <input type="number" name="fee_usd" min="1" max="10000" step="0.01" value="<?= ap_e($apsS['fee_usd'] ?? '50') ?>" required>
                                    <small>Fixed in US dollars. The portal and the fee box on admission.php convert it to the student's currency with live rates.</small>
                                </label>
                            </div>

                            <h4>Payment methods shown in the portal</h4>
                            <div class="ap-form-grid">
                                <div class="ap-checks">
                                    <?php foreach ($apMethodNames as $apsId => $apsName): ?>
                                        <label class="ap-check">
                                            <input type="checkbox" name="methods[]" value="<?= ap_e($apsId) ?>"<?= in_array($apsId, $apsOff, true) ? '' : ' checked' ?>>
                                            <?= ap_e($apsName) ?>
                                        </label>
                                    <?php endforeach; ?>
                                    <small>A method appears only when it is ticked here and its gateway below has keys: cards, Alipay and WeChat Pay use Stripe; bKash, Nagad and Rocket use SSLCommerz. The other wallets work in Demo mode only.</small>
                                </div>
                            </div>

                            <h4>Stripe (cards, Alipay, WeChat Pay)</h4>
                            <div class="ap-form-grid">
                                <label>Secret key
                                    <input type="password" name="stripe_secret" placeholder="<?= ($apsS['stripe_secret'] ?? '') !== '' ? 'Saved: ' . ap_e(substr($apsS['stripe_secret'], 0, 8)) . '... (leave empty to keep)' : 'sk_test_... or sk_live_...' ?>">
                                    <?php if (($apsS['stripe_secret'] ?? '') !== ''): ?>
                                        <span class="ap-check"><input type="checkbox" name="clear[stripe_secret]" value="1"> Remove the saved key</span>
                                    <?php endif; ?>
                                </label>

                                <label>Webhook signing secret (optional)
                                    <input type="password" name="stripe_webhook_secret" placeholder="<?= ($apsS['stripe_webhook_secret'] ?? '') !== '' ? 'Saved (leave empty to keep)' : 'whsec_...' ?>">
                                    <small>Webhook URL for the Stripe dashboard: <span class="ap-mono"><?= ap_e($apsPortalUrl) ?>api.php?r=/payments/webhook</span></small>
                                    <?php if (($apsS['stripe_webhook_secret'] ?? '') !== ''): ?>
                                        <span class="ap-check"><input type="checkbox" name="clear[stripe_webhook_secret]" value="1"> Remove</span>
                                    <?php endif; ?>
                                </label>

                                <div class="ap-checks">
                                    <span>Wallets switched on in your Stripe account</span>
                                    <label class="ap-check"><input type="checkbox" name="wallets[]" value="alipay"<?= in_array('alipay', $apsWallets, true) ? ' checked' : '' ?>> Alipay</label>
                                    <label class="ap-check"><input type="checkbox" name="wallets[]" value="wechat"<?= in_array('wechat', $apsWallets, true) ? ' checked' : '' ?>> WeChat Pay</label>
                                </div>
                            </div>

                            <h4>SSLCommerz (bKash, Nagad, Rocket)</h4>
                            <div class="ap-form-grid">
                                <label>Store ID
                                    <input type="text" name="ssl_store_id" value="<?= ap_e($apsS['ssl_store_id'] ?? '') ?>">
                                </label>

                                <label>Store password
                                    <input type="password" name="ssl_store_pass" placeholder="<?= ($apsS['ssl_store_pass'] ?? '') !== '' ? 'Saved (leave empty to keep)' : '' ?>">
                                    <?php if (($apsS['ssl_store_pass'] ?? '') !== ''): ?>
                                        <span class="ap-check"><input type="checkbox" name="clear[ssl_store_pass]" value="1"> Remove</span>
                                    <?php endif; ?>
                                </label>

                                <label class="ap-check">
                                    <input type="checkbox" name="ssl_sandbox" value="1"<?= ($apsS['ssl_sandbox'] ?? '1') === '1' ? ' checked' : '' ?>>
                                    Test mode (SSLCommerz sandbox). Untick when going live.
                                </label>
                            </div>

                            <div class="ap-form-foot">
                                <button class="ap-btn primary" type="submit">Save</button>
                                <span>Keys are stored in the database and are never shown again in full.</span>
                            </div>
                        </form>
                    <?php else: ?>
                        <?php if (!empty($apDbError)): ?>
                            <div class="ap-alert">The portal tables could not be read. Import <b>nexora_portal.sql</b> into the database, then reload this page.</div>
                        <?php endif; ?>

                        <div class="ap-top">
                            <div>
                                <h3>Application Fee Payments</h3>
                                <p>International students who paid the application fee in the Nexora Portal, so their application is complete.</p>
                            </div>
                            <div class="ap-actions">
                                <a class="ap-btn primary" href="<?= ap_e(ap_url(['export' => 'csv', 'page' => null])) ?>">Download CSV (Excel)</a>
                            </div>
                        </div>

                        <div class="ap-stats">
                            <div class="ap-stat">
                                <span>Paid applications</span>
                                <b><?= (int)$apStats['paid'] ?></b>
                                <small>UG <?= (int)$apStats['ug'] ?> &middot; PG <?= (int)$apStats['pg'] ?></small>
                            </div>
                            <div class="ap-stat">
                                <span>Paid today</span>
                                <b><?= (int)$apStats['today'] ?></b>
                                <small><?= ap_e(date('d M Y')) ?></small>
                            </div>
                            <div class="ap-stat">
                                <span>Collected</span>
                                <?php if ($apTotals): ?>
                                    <b>US$ <?= number_format((float)($apUsdTotal[0]['usd'] ?? 0), 2) ?></b>
                                    <small><?php foreach ($apTotals as $apI => $apT): ?><?= $apI ? ' &middot; ' : '' ?><?= ap_e(ap_amount($apT['total'], $apT['currency'])) ?><?php endforeach; ?></small>
                                <?php else: ?>
                                    <b>0</b>
                                    <small>No payment yet</small>
                                <?php endif; ?>
                            </div>
                            <div class="ap-stat">
                                <span>Started, not paid</span>
                                <b><?= (int)$apStats['pending'] ?></b>
                                <small>Checkout opened but not finished</small>
                            </div>
                        </div>

                        <div class="ap-card">
                            <form class="ap-filters" method="get" action="<?= ap_e($apPage) ?>">
                                <label class="grow">Search
                                    <input type="search" name="q" value="<?= ap_e($apQ) ?>" placeholder="Reference, name, passport, email">
                                </label>
                                <label>Status
                                    <select name="status">
                                        <option value="paid"<?= $apStatus === 'paid' ? ' selected' : '' ?>>Paid</option>
                                        <option value="pending"<?= $apStatus === 'pending' ? ' selected' : '' ?>>Started, not paid</option>
                                        <option value="failed"<?= $apStatus === 'failed' ? ' selected' : '' ?>>Failed</option>
                                        <option value="all"<?= $apStatus === 'all' ? ' selected' : '' ?>>All</option>
                                    </select>
                                </label>
                                <label>Level
                                    <select name="level">
                                        <option value="">UG and PG</option>
                                        <option value="bachelor"<?= $apLevel === 'bachelor' ? ' selected' : '' ?>>UG (Bachelor)</option>
                                        <option value="master"<?= $apLevel === 'master' ? ' selected' : '' ?>>PG (Master)</option>
                                    </select>
                                </label>
                                <label>Method
                                    <select name="method">
                                        <option value="">All methods</option>
                                        <?php foreach ($apMethodsUsed as $apM): ?>
                                            <option value="<?= ap_e($apM) ?>"<?= $apMethod === $apM ? ' selected' : '' ?>><?= ap_e($apMethodNames[$apM] ?? $apM) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>From
                                    <input type="date" name="from" value="<?= ap_e($apFrom) ?>">
                                </label>
                                <label>To
                                    <input type="date" name="to" value="<?= ap_e($apTo) ?>">
                                </label>
                                <button class="ap-btn primary" type="submit">Filter</button>
                                <?php if ($apQ !== '' || $apStatus !== 'paid' || $apLevel !== '' || $apMethod !== '' || $apFrom !== '' || $apTo !== ''): ?>
                                    <a class="ap-btn" href="<?= ap_e($apPage) ?>">Clear</a>
                                <?php endif; ?>
                            </form>
                        </div>

                        <div class="ap-card">
                            <?php if (!$apRows): ?>
                                <div class="ap-empty"><?= $apStats['paid'] || $apStats['pending'] ? 'No payment matches these filters.' : 'No payment yet. A row appears here when a student pays the application fee in the portal.' ?></div>
                            <?php else: ?>
                                <div class="ap-table-wrap">
                                    <table class="ap-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Reference</th>
                                                <th>Applicant</th>
                                                <th>Passport</th>
                                                <th>Program</th>
                                                <th class="num">Amount</th>
                                                <th>Method</th>
                                                <th>Status</th>
                                                <th>Date</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($apRows as $apI => $apR): ?>
                                                <tr>
                                                    <td class="num"><?= ($apPageNo - 1) * $apPerPage + $apI + 1 ?></td>
                                                    <td class="nowrap">
                                                        <span class="ap-mono"><?= ap_e($apR['ref'] ?: '-') ?></span>
                                                        <small><?= ap_e($apGatewayNames[$apR['gateway']] ?? $apR['gateway']) ?></small>
                                                    </td>
                                                    <td>
                                                        <b><?= ap_e($apR['applicant'] ?: 'Unknown') ?></b>
                                                        <small><?= ap_e($apR['email']) ?></small>
                                                    </td>
                                                    <td class="ap-mono nowrap"><?= ap_e($apR['passport']) ?></td>
                                                    <td>
                                                        <?php if ($apR['adm_type']): ?>
                                                            <span class="ap-badge level"><?= $apR['adm_type'] === 'master' ? 'PG' : 'UG' ?></span>
                                                            <?= ap_e($apR['program']) ?>
                                                            <small><?= ap_e($apR['intake']) ?></small>
                                                        <?php else: ?>
                                                            <small>No application found</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="num">
                                                        <b><?= ap_e(ap_amount($apR['amount'], $apR['currency'])) ?></b>
                                                        <small>US$ <?= number_format((float)$apR['fee_usd'], 2) ?></small>
                                                    </td>
                                                    <td class="nowrap"><?= ap_e($apMethodNames[$apR['method']] ?? $apR['method']) ?></td>
                                                    <td>
                                                        <?php if ($apR['status'] === 'paid'): ?>
                                                            <span class="ap-badge ok">Paid</span>
                                                        <?php elseif ($apR['status'] === 'pending'): ?>
                                                            <span class="ap-badge warn">Not paid</span>
                                                        <?php else: ?>
                                                            <span class="ap-badge bad">Failed</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="nowrap">
                                                        <?= ap_e(ap_date($apR['paid_at'] ?: $apR['created_at'], false)) ?>
                                                        <small><?= ap_e(date('h:i A', strtotime($apR['paid_at'] ?: $apR['created_at']))) ?><?= $apR['paid_at'] ? '' : ' (started)' ?></small>
                                                    </td>
                                                    <td class="nowrap">
                                                        <?php if ($apR['app_id'] && isset($apLevelPages[$apR['adm_type']])): ?>
                                                            <a class="ap-btn sm" href="<?= ap_e($apLevelPages[$apR['adm_type']] . '?view=' . (int)$apR['app_id']) ?>">Application</a>
                                                        <?php endif; ?>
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
                                            <?php if ($apPageNo > 1): ?>
                                                <a href="<?= ap_e(ap_url(['page' => $apPageNo - 1])) ?>">&lsaquo;</a>
                                            <?php endif; ?>
                                            <?php for ($apN = max(1, $apPageNo - 3); $apN <= min($apPages, $apPageNo + 3); $apN++): ?>
                                                <?php if ($apN === $apPageNo): ?>
                                                    <span class="cur"><?= $apN ?></span>
                                                <?php else: ?>
                                                    <a href="<?= ap_e(ap_url(['page' => $apN])) ?>"><?= $apN ?></a>
                                                <?php endif; ?>
                                            <?php endfor; ?>
                                            <?php if ($apPageNo < $apPages): ?>
                                                <a href="<?= ap_e(ap_url(['page' => $apPageNo + 1])) ?>">&rsaquo;</a>
                                            <?php endif; ?>
                                        </nav>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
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

                if (!targetMenu) {
                    return;
                }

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
                if (toggle) {
                    toggle.setAttribute("aria-expanded", "true");
                }
            }
        }

        var viewer = document.getElementById("apViewer");
        if (!viewer) {
            return;
        }
        var body = document.getElementById("apViewerBody");
        function closeViewer() {
            viewer.hidden = true;
            body.innerHTML = "";
        }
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
                if (pdf) {
                    el.title = title;
                } else {
                    el.alt = title;
                }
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