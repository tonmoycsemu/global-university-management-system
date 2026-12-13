<?php

/* ---------- Fixed rules ---------- */
const NX_OTP_SECONDS     = 600;          // a code lives 10 minutes
const NX_OTP_TRIES       = 5;
const NX_RESEND_SECONDS  = 30;
const NX_SESSION_SECONDS = 43200;        // 12 hours
const NX_MAX_UPLOAD      = 5242880;      // 5 MB
const NX_ZERO_DECIMAL    = ['JPY', 'KRW', 'VND'];

/* Payment methods and who processes them. cur = the only currency that wallet can pay in. */
const NX_METHODS = [
    'visa'       => ['p' => 'stripe', 'type' => 'card'],
    'mastercard' => ['p' => 'stripe', 'type' => 'card'],
    'credit'     => ['p' => 'stripe', 'type' => 'card'],
    'debit'      => ['p' => 'stripe', 'type' => 'card'],
    'wise'       => ['p' => 'stripe', 'type' => 'card'],
    'alipay'     => ['p' => 'stripe', 'type' => 'alipay', 'cur' => 'CNY', 'flag' => 'alipay'],
    'wechat'     => ['p' => 'stripe', 'type' => 'wechat_pay', 'cur' => 'CNY', 'flag' => 'wechat'],
    'bkash'      => ['p' => 'sslcommerz', 'cur' => 'BDT'],
    'nagad'      => ['p' => 'sslcommerz', 'cur' => 'BDT'],
    'rocket'     => ['p' => 'sslcommerz', 'cur' => 'BDT'],
    /* Wallets of other countries: shown in Demo mode; for Live they need their own gateway (p = demo means none yet) */
    'upi' => ['p' => 'demo', 'cur' => 'INR'], 'paytm' => ['p' => 'demo', 'cur' => 'INR'], 'phonepe' => ['p' => 'demo', 'cur' => 'INR'],
    'jazzcash' => ['p' => 'demo', 'cur' => 'PKR'], 'easypaisa' => ['p' => 'demo', 'cur' => 'PKR'],
    'esewa' => ['p' => 'demo', 'cur' => 'NPR'], 'khalti' => ['p' => 'demo', 'cur' => 'NPR'],
    'paypay' => ['p' => 'demo', 'cur' => 'JPY'], 'kakaopay' => ['p' => 'demo', 'cur' => 'KRW'], 'naverpay' => ['p' => 'demo', 'cur' => 'KRW'],
    'tng' => ['p' => 'demo', 'cur' => 'MYR'], 'grabpay' => ['p' => 'demo'], 'paynow' => ['p' => 'demo', 'cur' => 'SGD'],
    'gopay' => ['p' => 'demo', 'cur' => 'IDR'], 'ovo' => ['p' => 'demo', 'cur' => 'IDR'], 'dana' => ['p' => 'demo', 'cur' => 'IDR'],
    'gcash' => ['p' => 'demo', 'cur' => 'PHP'], 'maya' => ['p' => 'demo', 'cur' => 'PHP'],
    'promptpay' => ['p' => 'demo', 'cur' => 'THB'], 'truemoney' => ['p' => 'demo', 'cur' => 'THB'],
    'momo' => ['p' => 'demo', 'cur' => 'VND'], 'zalopay' => ['p' => 'demo', 'cur' => 'VND'],
    'stcpay' => ['p' => 'demo', 'cur' => 'SAR'], 'ideal' => ['p' => 'demo', 'cur' => 'EUR'], 'twint' => ['p' => 'demo', 'cur' => 'CHF'],
];

/* Application fields: JSON key from the portal => [column, max length, text key of the label, required, Master only, kind] */
const NX_FIELDS = [
    'program'     => ['program', 150, 'academic_program', 1, 0, 'text'],
    'intake'      => ['intake', 40, 'intake', 1, 0, 'text'],
    'dob'         => ['dob', 10, 'dob', 1, 0, 'date'],
    'gender'      => ['gender', 20, 'gender', 1, 0, 'text'],
    'nationality' => ['nationality', 60, 'nationality', 1, 0, 'text'],
    'fatherName'  => ['father_name', 150, 'father_name', 1, 0, 'text'],
    'motherName'  => ['mother_name', 150, 'mother_name', 1, 0, 'text'],
    'bUni'        => ['b_university', 190, 'lbl_b_uni', 1, 1, 'text'],
    'bSubject'    => ['b_subject', 150, 'lbl_b_subject', 1, 1, 'text'],
    'bCgpa'       => ['b_cgpa', 10, 'lbl_b_cgpa', 1, 1, 'text'],
    'bYear'       => ['b_year', 10, 'lbl_b_year', 1, 1, 'text'],
    'hscInst'     => ['hsc_institution', 190, 'lbl_hsc_inst', 1, 0, 'text'],
    'hscGpa'      => ['hsc_gpa', 10, 'lbl_hsc_gpa', 1, 0, 'text'],
    'hscYear'     => ['hsc_year', 10, 'lbl_hsc_year', 1, 0, 'text'],
    'sscInst'     => ['ssc_institution', 190, 'lbl_ssc_inst', 1, 0, 'text'],
    'sscGpa'      => ['ssc_gpa', 10, 'lbl_ssc_gpa', 1, 0, 'text'],
    'sscYear'     => ['ssc_year', 10, 'lbl_ssc_year', 1, 0, 'text'],
    'ieltsScore'  => ['ielts_score', 10, 'ielts_band', 1, 0, 'text'],
    'ieltsDate'   => ['ielts_date', 10, 'lbl_ielts_date', 1, 0, 'date'],
    'heard'       => ['heard_from', 60, 'lbl_heard', 0, 0, 'text'],
    'phone'       => ['phone', 50, 'phone_label', 0, 0, 'text'],
    'note'        => ['note', 3000, 'lbl_note', 0, 0, 'text'],
    'scholar'     => ['scholarship_interest', 1, 'lbl_scholar', 0, 0, 'bool'],
    'housing'     => ['housing_needed', 1, 'lbl_housing', 0, 0, 'bool'],
];

/* ---------- Route ---------- */
ob_start();   // anything printed by config.php is dropped, so answers stay clean JSON
ini_set('display_errors', '0');

$nxRoute = isset($_GET['r']) ? (string)$_GET['r'] : (string)($_SERVER['PATH_INFO'] ?? '');
$nxQ = strpos($nxRoute, '?');
if ($nxQ !== false) {
    parse_str(substr($nxRoute, $nxQ + 1), $nxExtra);
    $_GET = array_merge($_GET, $nxExtra);
    $nxRoute = substr($nxRoute, 0, $nxQ);
}
$nxRoute  = '/' . trim($nxRoute, '/');
$nxMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/* Payment gateways call these from their own site, without the student's cookie.
   No session cookie may be sent back, or it would replace the student's (and the admin's) login. */
if ($nxRoute === '/payments/ssl/return' || $nxRoute === '/payments/webhook') {
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
}

/* ---------- Output and errors ---------- */
class NxError extends Exception
{
    public $status;
    public $codeName;
    public $extra;

    public function __construct($status, $codeName, $message, $extra = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->codeName = $codeName;
        $this->extra = $extra;
    }
}

function nx_fail($status, $code, $message, $extra = [])
{
    throw new NxError($status, $code, $message, $extra);
}

function nx_clean_output()
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
}

function nx_out($status, $data)
{
    nx_clean_output();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Answers that need neither the database nor a session. */
if ($nxRoute === '/health') {
    nx_out(200, ['ok' => true]);
}
if ($nxRoute === '/rates') {
    define('NX_RATES_LIB', true);
    require_once __DIR__ . '/rates.php';
    nx_out(200, nx_rates_data());
}

/* ---------- Database and session ---------- */
require __DIR__ . '/../admin/config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
mysqli_set_charset($conn, 'utf8mb4');

/* Texts in the visitor's language (empty translation -> English) and the admin settings. */
$nxLang = strtolower((string)($_SESSION['lang'] ?? 'en'));
if (!in_array($nxLang, ['en', 'bn', 'fr', 'es', 'ru'], true)) $nxLang = 'en';
$NXT = [];
$NXS = [];
try {
    $res = mysqli_query($conn, 'SELECT * FROM portal_texts');
    while ($row = mysqli_fetch_assoc($res)) {
        $v = trim((string)($row['value_' . $nxLang] ?? ''));
        $NXT[$row['text_key']] = $v !== '' ? $v : (string)$row['value_en'];
    }
    $res = mysqli_query($conn, 'SELECT setting_key, value FROM portal_settings');
    while ($row = mysqli_fetch_assoc($res)) $NXS[$row['setting_key']] = trim((string)$row['value']);
} catch (Throwable $e) {
    error_log('[Nexora portal] portal_texts / portal_settings missing: import nexora_portal.sql');
}

/* Text by key with {placeholders} filled in. */
function nx_t($key, $vars = [], $fallback = '')
{
    global $NXT;
    $s = $NXT[$key] ?? ($fallback !== '' ? $fallback : $key);
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
    return $s;
}

/* Admin setting; an environment variable of the same purpose can fill an empty one. */
function nx_setting($key, $env = '')
{
    global $NXS;
    $v = (string)($NXS[$key] ?? '');
    if ($v === '' && $env !== '') {
        $e = getenv($env);
        if ($e !== false) $v = (string)$e;
    }
    return $v;
}

/* Active document slots: key => [label in English, required, Master (PG) only]. */
function nx_doc_slots($conn)
{
    $out = [];
    foreach (nx_rows($conn, "SELECT * FROM portal_doc_slots WHERE status = 'Active' ORDER BY sort_order, id") as $r) {
        $label = trim((string)($r['label_' . $GLOBALS['nxLang']] ?? '')) ?: $r['label_en'];
        $out[$r['doc_key']] = [$label, (int)$r['required'], $r['level'] === 'master' ? 1 : 0];
    }
    return $out;
}

/* English values of the active options of one list (what the application stores). */
function nx_option_values($conn, $kind, $level = '')
{
    return array_column(nx_rows(
        $conn,
        "SELECT value_en FROM portal_options WHERE kind = ? AND level = ? AND status = 'Active'",
        'ss',
        [$kind, $level]
    ), 'value_en');
}

/* ---------- Helpers ---------- */
function nx_len($s)
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function nx_cut($s, $max)
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function nx_now()
{
    return date('Y-m-d H:i:s');
}

function nx_ip()
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function nx_stmt($conn, $sql, $types = '', $params = [])
{
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($st, $types, ...$params);
    }
    mysqli_stmt_execute($st);
    return $st;
}

function nx_exec($conn, $sql, $types = '', $params = [])
{
    $st = nx_stmt($conn, $sql, $types, $params);
    $n = mysqli_stmt_affected_rows($st);
    mysqli_stmt_close($st);
    return $n;
}

function nx_rows($conn, $sql, $types = '', $params = [])
{
    $st = nx_stmt($conn, $sql, $types, $params);
    $res = mysqli_stmt_get_result($st);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $rows[] = $row;
    }
    mysqli_stmt_close($st);
    return $rows;
}

function nx_row($conn, $sql, $types = '', $params = [])
{
    $rows = nx_rows($conn, $sql, $types, $params);
    return $rows ? $rows[0] : null;
}

function nx_json()
{
    $raw = file_get_contents('php://input', false, null, 0, 200000);
    $d = json_decode($raw === '' || $raw === false ? '{}' : $raw, true);
    if (!is_array($d)) nx_fail(400, 'BAD_JSON', nx_t('srv_bad_request'));
    return $d;
}

function nx_email_ok($e)
{
    return strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false;
}

function nx_date_ok($d)
{
    if (!is_string($d) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function nx_pw_problem($p)
{
    $p = (string)$p;
    return (strlen($p) < 8 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p))
        ? 'Use at least 8 characters with letters and numbers.' : '';
}

/* Request counter per visitor address and action over 10 minutes (slows down password and code guessing). */
function nx_rate_guard($conn, $action, $max)
{
    $now = time();
    nx_exec($conn, 'DELETE FROM portal_throttle WHERE hit_at < ?', 'i', [$now - 600]);
    $row = nx_row($conn, 'SELECT COUNT(*) AS n FROM portal_throttle WHERE ip = ? AND action = ?', 'ss', [nx_ip(), $action]);
    nx_exec($conn, 'INSERT INTO portal_throttle (ip, action, hit_at) VALUES (?, ?, ?)', 'ssi', [nx_ip(), $action, $now]);
    if (((int)($row['n'] ?? 0)) + 1 > $max) nx_fail(429, 'RATE', nx_t('srv_rate'));
}

/* Test site on this computer (XAMPP, MAMP...): there is usually no mail server there. */
function nx_is_local()
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    $localHost = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || preg_match('/\.(test|local|localhost)$/', $host);
    return in_array($ip, ['127.0.0.1', '::1'], true) && $localHost;
}

function nx_send_mail($to, $subject, $text)
{
    /* SMTP (e.g. Gmail with an App Password) when it is set in the admin and PHPMailer is in vendor/ */
    $smtpHost = nx_setting('smtp_host');
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if ($smtpHost !== '' && is_file($autoload)) {
        require_once $autoload;
        $user = nx_setting('smtp_user');
        $from = nx_setting('mail_from') !== '' ? nx_setting('mail_from') : $user;
        try {
            $m = new \PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = $smtpHost;
            $m->Port = (int)(nx_setting('smtp_port') ?: 587);
            $m->SMTPAuth = $user !== '';
            $m->Username = $user;
            $m->Password = str_replace(' ', '', nx_setting('smtp_pass'));
            $m->SMTPSecure = nx_setting('smtp_secure') === 'ssl' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $m->CharSet = 'UTF-8';
            $m->Timeout = 15;
            $m->setFrom($from, 'Nexora Admission');
            $m->addAddress($to);
            $m->Subject = $subject;
            $m->Body = $text;
            $m->send();
            return true;
        } catch (Throwable $e) {
            error_log('[Nexora portal] SMTP error: ' . $e->getMessage());
            return false;
        }
    }
    if (!function_exists('mail')) return false;
    $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $from = nx_setting('mail_from', 'NX_MAIL_FROM');
    if ($from === '') $from = 'no-reply@' . preg_replace('/^www\./', '', $host);
    if (!nx_email_ok($from)) $from = 'no-reply@localhost';
    $headers = "From: Nexora Admission <" . $from . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers, '-f' . $from);
}

function nx_issue_otp($conn, $email, $purpose)
{
    $old = nx_row($conn, 'SELECT sent_at FROM portal_otps WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
    if ($old && time() - (int)$old['sent_at'] < NX_RESEND_SECONDS) {
        nx_fail(400, 'OTP_COOLDOWN', nx_t('srv_otp_cooldown'));
    }
    $code = (string)random_int(100000, 999999);
    nx_exec(
        $conn,
        'REPLACE INTO portal_otps (email, purpose, code_hash, expires_at, tries, sent_at) VALUES (?, ?, ?, ?, 0, ?)',
        'sssii',
        [$email, $purpose, hash('sha256', $code), time() + NX_OTP_SECONDS, time()]
    );
    $subject = nx_t($purpose === 'reset' ? 'mail_reset_subject' : 'mail_verify_subject');
    $text = str_replace("\n", "\r\n", nx_t('mail_body', ['code' => $code]));
    if (nx_send_mail($email, $subject, $text)) return;
    if (nx_is_local()) {
        error_log('[Nexora portal] Email not sent (no mail server on this computer). ' . $purpose . ' code for ' . $email . ': ' . $code);
        return;
    }
    nx_exec($conn, 'DELETE FROM portal_otps WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
    nx_fail(503, 'MAIL_FAILED', nx_t('srv_mail_failed'));
}

function nx_check_otp($conn, $email, $purpose, $code)
{
    $o = nx_row($conn, 'SELECT * FROM portal_otps WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
    if (!$o || time() > (int)$o['expires_at']) {
        nx_exec($conn, 'DELETE FROM portal_otps WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
        nx_fail(400, 'OTP_EXPIRED', nx_t('srv_otp_expired'));
    }
    if ((int)$o['tries'] >= NX_OTP_TRIES) nx_fail(400, 'OTP_LOCKED', nx_t('srv_otp_locked'));
    if (!hash_equals((string)$o['code_hash'], hash('sha256', trim((string)$code)))) {
        nx_exec($conn, 'UPDATE portal_otps SET tries = tries + 1 WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
        $left = max(0, NX_OTP_TRIES - (int)$o['tries'] - 1);
        nx_fail(400, 'OTP_INVALID', nx_t('srv_otp_invalid', ['n' => $left]));
    }
    nx_exec($conn, 'DELETE FROM portal_otps WHERE email = ? AND purpose = ?', 'ss', [$email, $purpose]);
}

/* ---------- Session (the site's PHP session; only nx_* keys belong to the portal) ---------- */
function nx_start_session($user)
{
    session_regenerate_id(true);
    $_SESSION['nx_passport'] = $user['passport'];
    $_SESSION['nx_ver'] = (int)$user['session_version'];
    $_SESSION['nx_exp'] = time() + NX_SESSION_SECONDS;
}

function nx_end_session()
{
    unset($_SESSION['nx_passport'], $_SESSION['nx_ver'], $_SESSION['nx_exp']);
    session_regenerate_id(true);
}

function nx_user($conn)
{
    $pp = (string)($_SESSION['nx_passport'] ?? '');
    if ($pp === '' || (int)($_SESSION['nx_exp'] ?? 0) < time()) return null;
    $u = nx_row($conn, 'SELECT * FROM portal_users WHERE passport = ? AND verified = 1', 's', [$pp]);
    if (!$u || (int)$u['session_version'] !== (int)($_SESSION['nx_ver'] ?? -1)) return null;
    return $u;
}

function nx_need_user($conn)
{
    $u = nx_user($conn);
    if (!$u) nx_fail(401, 'AUTH', nx_t('srv_login'));
    return $u;
}

function nx_paid_payment($conn, $passport)
{
    return nx_row(
        $conn,
        "SELECT * FROM portal_payments WHERE passport = ? AND status = 'paid' ORDER BY paid_at DESC, id DESC LIMIT 1",
        's',
        [$passport]
    );
}

function nx_payment_out($p)
{
    return [
        'paid' => true, 'ref' => $p['ref'], 'amount' => (float)$p['amount'], 'currency' => $p['currency'],
        'method' => $p['method'], 'paidAt' => $p['paid_at'] ? date('c', strtotime($p['paid_at'])) : null,
    ];
}

function nx_public_user($conn, $u)
{
    $out = ['passport' => $u['passport'], 'name' => $u['full_name'], 'expiry' => $u['passport_expiry'], 'email' => $u['email']];
    $p = nx_paid_payment($conn, $u['passport']);
    if ($p) $out['payment'] = nx_payment_out($p);
    return $out;
}

/* ---------- Documents on disk ---------- */
function nx_docs_root()
{
    $dir = dirname(__DIR__) . '/uploads/portal-documents';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "# Applicant documents: served only through portal/api.php and the admin pages\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

function nx_doc_file($row)
{
    $path = dirname(__DIR__) . '/' . $row['file_path'];
    return is_file($path) ? $path : null;
}

/* ---------- Payments ---------- */
function nx_enabled_methods()
{
    $stripeOn = nx_setting('stripe_secret', 'STRIPE_SECRET_KEY') !== '';
    $sslOn = nx_setting('ssl_store_id', 'SSLCOMMERZ_STORE_ID') !== '' && nx_setting('ssl_store_pass', 'SSLCOMMERZ_STORE_PASS') !== '';
    $flags = array_map('trim', explode(',', nx_setting('stripe_wallets', 'STRIPE_WALLETS')));
    $off = array_map('trim', explode(',', nx_setting('methods_off')));   // switched off in the admin
    if (nx_setting('payment_mode') === 'demo') {   // demo checkout: every ticked method, no gateway keys needed
        return array_values(array_diff(array_keys(NX_METHODS), $off));
    }
    $on = [];
    foreach (NX_METHODS as $id => $m) {
        if (in_array($id, $off, true)) continue;
        if ($m['p'] === 'stripe' ? ($stripeOn && (empty($m['flag']) || in_array($m['flag'], $flags, true))) : ($m['p'] === 'sslcommerz' && $sslOn)) $on[] = $id;
    }
    return $on;
}

function nx_fee_for($currency)
{
    if (!defined('NX_RATES_LIB')) define('NX_RATES_LIB', true);
    require_once __DIR__ . '/rates.php';
    $r = nx_rates_data((float)nx_setting('fee_usd') ?: 50);
    $c = strtoupper((string)$currency);
    $rate = $r['rates'][$c] ?? null;
    if (!$rate) nx_fail(400, 'BAD_CURRENCY', nx_t('srv_bad_currency'));
    $d = in_array($c, NX_ZERO_DECIMAL, true) ? 0 : 2;
    $minor = (int)round($r['fee'] * $rate * pow(10, $d));
    return ['currency' => $c, 'minor' => $minor, 'amount' => $minor / pow(10, $d), 'usd' => (float)$r['fee']];
}

function nx_portal_url()
{
    $set = (string)(getenv('BASE_URL') ?: '');
    if ($set !== '') return rtrim($set, '/') . '/';
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-\[\]:]+$/', $host)) $host = 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/portal/api.php'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

function nx_http($method, $url, $fields = null, $auth = null)
{
    if (!function_exists('curl_init')) nx_fail(503, 'PAYMENT_ERROR', 'The server cannot reach the payment gateway (PHP cURL is missing).');
    $ch = curl_init($url);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CUSTOMREQUEST => $method];
    if ($auth !== null) $opt[CURLOPT_USERPWD] = $auth;
    if ($fields !== null) $opt[CURLOPT_POSTFIELDS] = http_build_query($fields);
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string)$body, true);
    return [$code, is_array($j) ? $j : []];
}

function nx_stripe($method, $endpoint, $params = null)
{
    $key = nx_setting('stripe_secret', 'STRIPE_SECRET_KEY');
    if ($key === '') nx_fail(503, 'PAYMENT_NOT_CONFIGURED', nx_t('srv_payment_setup'));
    [$code, $j] = nx_http($method, 'https://api.stripe.com/v1' . $endpoint, $params, $key . ':');
    if ($code < 200 || $code >= 300 || !$j) {
        nx_fail(502, 'PAYMENT_ERROR', $j['error']['message'] ?? nx_t('srv_payment_error'));
    }
    return $j;
}

function nx_ssl_base()
{
    return nx_setting('ssl_sandbox', 'SSLCOMMERZ_SANDBOX') === '1'
        ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
}

function nx_mark_paid($conn, $paymentId, $passport, $ref, $amount, $currency)
{
    $now = nx_now();
    nx_exec(
        $conn,
        "UPDATE portal_payments SET status = 'paid', ref = ?, amount = ?, currency = ?, paid_at = ? WHERE id = ?",
        'sdssi',
        [$ref, $amount, $currency, $now, $paymentId]
    );
    nx_exec(
        $conn,
        'UPDATE portal_applications SET payment_ref = ?, paid_at = ? WHERE passport = ? AND payment_ref IS NULL',
        'sss',
        [$ref, $now, $passport]
    );
}

/* Stripe Checkout session -> paid payment row (called by verify and by the webhook; safe to call twice). */
function nx_record_stripe($conn, $s)
{
    $id = (string)$s['id'];
    $cur = strtoupper((string)$s['currency']);
    $amount = ((float)$s['amount_total']) / (in_array($cur, NX_ZERO_DECIMAL, true) ? 1 : 100);
    $passport = (string)($s['client_reference_id'] ?? '');
    $method = (string)($s['metadata']['method'] ?? 'card');
    $ref = 'NXR-' . strtoupper(substr($id, -8));
    $row = nx_row($conn, 'SELECT * FROM portal_payments WHERE gateway_ref = ?', 's', [$id]);
    if ($row && $row['status'] === 'paid') return $row;
    if (!$row) {
        nx_exec(
            $conn,
            "INSERT INTO portal_payments (gateway, gateway_ref, passport, method, currency, amount, fee_usd, status, created_at)
             VALUES ('stripe', ?, ?, ?, ?, ?, ?, 'pending', ?)",
            'ssssdds',
            [$id, $passport, $method, $cur, $amount, (float)($s['metadata']['usd'] ?? 0), nx_now()]
        );
        $row = nx_row($conn, 'SELECT * FROM portal_payments WHERE gateway_ref = ?', 's', [$id]);
    }
    nx_mark_paid($conn, (int)$row['id'], $passport, $ref, $amount, $cur);
    return nx_row($conn, 'SELECT * FROM portal_payments WHERE id = ?', 'i', [(int)$row['id']]);
}

/* ---------- Routes ---------- */
try {
    /* Changes must come from the portal page itself: a JSON body or the upload header both need the
       browser's same-site permission, so another website cannot submit or delete on a student's behalf. */
    if ($nxMethod !== 'GET' && $nxRoute !== '/payments/ssl/return' && $nxRoute !== '/payments/webhook') {
        $nxType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
        if (strpos($nxType, 'application/json') !== 0 && !isset($_SERVER['HTTP_X_FILENAME'])) {
            nx_fail(400, 'BAD_REQUEST', nx_t('srv_bad_request'));
        }
    }

    $doc = null;
    if (preg_match('#^/documents/([A-Za-z]{2,20})(/delete)?$#', $nxRoute, $dm)) {
        $doc = $dm[1];
        if (!empty($dm[2])) {
            $nxKey = 'DELETE /documents/:id';
        } else {
            $nxKey = ($nxMethod === 'POST' ? 'PUT' : $nxMethod) . ' /documents/:id';
        }
    } else {
        $nxKey = $nxMethod . ' ' . $nxRoute;
    }

    switch ($nxKey) {

        /* ----- account ----- */
        case 'POST /auth/register':
            nx_rate_guard($conn, 'register', 20);
            $d = nx_json();
            $pp = strtoupper(trim((string)($d['passport'] ?? '')));
            $email = strtolower(trim((string)($d['email'] ?? '')));
            $name = trim(preg_replace('/\s+/', ' ', (string)($d['name'] ?? '')));
            $expiry = (string)($d['expiry'] ?? '');
            if (nx_len($name) < 2 || nx_len($name) > 150 || !preg_match('/^[A-Z0-9]{6,12}$/', $pp) || !nx_email_ok($email) || !nx_date_ok($expiry)) {
                nx_fail(400, 'VALIDATION', nx_t('srv_check_details'));
            }
            if ($expiry <= date('Y-m-d')) nx_fail(400, 'VALIDATION', nx_t('err_expired'));
            if (nx_pw_problem($d['password'] ?? '')) nx_fail(400, 'VALIDATION', nx_t('srv_pw_rule'));
            $ex = nx_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$pp]);
            if ($ex && (int)$ex['verified'] === 1) {
                nx_fail(400, 'PASSPORT_EXISTS', nx_t('srv_passport_exists'));
            }
            if (nx_row($conn, 'SELECT id FROM portal_users WHERE email = ? AND verified = 1 AND passport <> ?', 'ss', [$email, $pp])) {
                nx_fail(400, 'EMAIL_EXISTS', nx_t('srv_email_exists'));
            }
            /* An unfinished sign-up with the same email under another passport number is dropped. */
            nx_exec($conn, 'DELETE FROM portal_users WHERE email = ? AND verified = 0 AND passport <> ?', 'ss', [$email, $pp]);
            $hash = password_hash((string)$d['password'], PASSWORD_DEFAULT);
            if ($ex) {
                nx_exec(
                    $conn,
                    'UPDATE portal_users SET full_name = ?, email = ?, passport_expiry = ?, password_hash = ?, created_at = ? WHERE passport = ?',
                    'ssssss',
                    [$name, $email, $expiry, $hash, nx_now(), $pp]
                );
            } else {
                nx_exec(
                    $conn,
                    'INSERT INTO portal_users (passport, full_name, email, passport_expiry, password_hash, verified, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)',
                    'ssssss',
                    [$pp, $name, $email, $expiry, $hash, nx_now()]
                );
            }
            nx_issue_otp($conn, $email, 'verify');
            nx_out(200, ['email' => $email]);

        case 'POST /auth/verify-email':
            nx_rate_guard($conn, 'verify', 40);
            $d = nx_json();
            $email = strtolower(trim((string)($d['email'] ?? '')));
            nx_check_otp($conn, $email, 'verify', $d['otp'] ?? '');
            $u = nx_row($conn, 'SELECT * FROM portal_users WHERE email = ? ORDER BY verified ASC, id DESC LIMIT 1', 's', [$email]);
            if (!$u) nx_fail(400, 'NOT_FOUND', nx_t('srv_not_found_account'));
            nx_exec(
                $conn,
                'UPDATE portal_users SET verified = 1, verified_at = COALESCE(verified_at, ?), last_login_at = ? WHERE id = ?',
                'ssi',
                [nx_now(), nx_now(), (int)$u['id']]
            );
            $u['verified'] = 1;
            nx_start_session($u);
            nx_out(200, ['user' => nx_public_user($conn, $u)]);

        case 'POST /auth/resend-otp':
            nx_rate_guard($conn, 'resend', 20);
            $d = nx_json();
            $email = strtolower(trim((string)($d['email'] ?? '')));
            $purpose = ($d['purpose'] ?? '') === 'reset' ? 'reset' : 'verify';
            $u = nx_row($conn, 'SELECT * FROM portal_users WHERE email = ? AND verified = ? LIMIT 1', 'si', [$email, $purpose === 'reset' ? 1 : 0]);
            if ($u) nx_issue_otp($conn, $email, $purpose);
            nx_out(200, ['ok' => true]);

        case 'POST /auth/login':
            nx_rate_guard($conn, 'login', 30);
            $d = nx_json();
            $pp = strtoupper(trim((string)($d['passport'] ?? '')));
            $pw = (string)($d['password'] ?? '');
            $u = $pp !== '' ? nx_row($conn, 'SELECT * FROM portal_users WHERE passport = ?', 's', [$pp]) : null;
            /* a missing account takes as long as a wrong password, so passport numbers cannot be probed */
            $ok = password_verify($pw, $u ? (string)$u['password_hash'] : '$2y$10$Vyc6Z2iUk0l8.6I4eoLg6elwnNIcrghEUV1yTH8xyBEfFb0jzJcfG');
            if (!$u || !$ok) nx_fail(400, 'BAD_LOGIN', nx_t('srv_bad_login'));
            if ((int)$u['verified'] !== 1) {
                try {
                    nx_issue_otp($conn, $u['email'], 'verify');
                } catch (NxError $ignored) {
                }
                nx_fail(400, 'UNVERIFIED', nx_t('srv_unverified'), ['email' => $u['email']]);
            }
            if (password_needs_rehash((string)$u['password_hash'], PASSWORD_DEFAULT)) {
                nx_exec($conn, 'UPDATE portal_users SET password_hash = ? WHERE id = ?', 'si', [password_hash($pw, PASSWORD_DEFAULT), (int)$u['id']]);
            }
            nx_exec($conn, 'UPDATE portal_users SET last_login_at = ? WHERE id = ?', 'si', [nx_now(), (int)$u['id']]);
            nx_start_session($u);
            nx_out(200, ['user' => nx_public_user($conn, $u)]);

        case 'GET /auth/me':
            $u = nx_need_user($conn);
            nx_out(200, ['user' => nx_public_user($conn, $u)]);

        case 'POST /auth/logout':
            nx_end_session();
            nx_out(200, ['ok' => true]);

        case 'POST /auth/forgot-password':
            nx_rate_guard($conn, 'forgot', 15);
            $d = nx_json();
            $email = strtolower(trim((string)($d['email'] ?? '')));
            $u = nx_email_ok($email) ? nx_row($conn, 'SELECT id FROM portal_users WHERE email = ? AND verified = 1', 's', [$email]) : null;
            if ($u) nx_issue_otp($conn, $email, 'reset');
            nx_out(200, ['ok' => true]);   // same answer whether or not the email exists

        case 'POST /auth/reset-password':
            nx_rate_guard($conn, 'reset', 30);
            $d = nx_json();
            $email = strtolower(trim((string)($d['email'] ?? '')));
            if (nx_pw_problem($d['password'] ?? '')) nx_fail(400, 'VALIDATION', nx_t('srv_pw_rule'));   // checked first, so a weak password does not use up the code
            nx_check_otp($conn, $email, 'reset', $d['otp'] ?? '');
            $u = nx_row($conn, 'SELECT * FROM portal_users WHERE email = ? AND verified = 1', 's', [$email]);
            if (!$u) nx_fail(400, 'OTP_EXPIRED', nx_t('srv_otp_expired'));
            /* session_version + 1 logs the account out on every other device */
            nx_exec(
                $conn,
                'UPDATE portal_users SET password_hash = ?, password_changed_at = ?, session_version = session_version + 1 WHERE id = ?',
                'ssi',
                [password_hash((string)$d['password'], PASSWORD_DEFAULT), nx_now(), (int)$u['id']]
            );
            nx_out(200, ['ok' => true]);

        /* ----- application ----- */
        case 'POST /application':
            $u = nx_need_user($conn);
            if (nx_paid_payment($conn, $u['passport'])) {
                nx_fail(409, 'ALREADY_PAID', nx_t('srv_already_paid'));
            }
            $d = nx_json();
            $type = (string)($d['admType'] ?? '');
            if ($type !== 'bachelor' && $type !== 'master') nx_fail(400, 'VALIDATION', nx_t('srv_choose_type'));
            $master = $type === 'master';
            $vals = [];
            $missing = [];
            foreach (NX_FIELDS as $key => $f) {
                [$col, $max, $label, $req, $masterOnly, $kind] = $f;
                if ($masterOnly && !$master) {
                    $vals[$col] = $kind === 'bool' ? 0 : null;
                    continue;
                }
                if ($kind === 'bool') {
                    $vals[$col] = !empty($d[$key]) ? 1 : 0;
                    continue;
                }
                $v = trim((string)(is_scalar($d[$key] ?? null) ? $d[$key] : ''));
                if ($kind === 'date' && $v !== '' && !nx_date_ok($v)) $v = '';
                if ($v === '' && $req) $missing[] = nx_t($label);
                if (nx_len($v) > $max) nx_fail(400, 'VALIDATION', nx_t('srv_too_long', ['field' => nx_t($label), 'max' => $max]));
                $vals[$col] = $v === '' ? null : $v;
            }
            $bad = [];
            $checks = [['program', 'program', $type], ['intake', 'intake', ''], ['nationality', 'nationality', ''], ['heard_from', 'heard', '']];
            foreach ($checks as [$col, $kind, $lvl]) {
                if ($vals[$col] !== null && !in_array($vals[$col], nx_option_values($conn, $kind, $lvl), true)) $bad[] = nx_t(NX_FIELDS[$kind === 'heard' ? 'heard' : $col][2]);
            }
            if ($vals['gender'] !== null && !in_array($vals['gender'], ['Female', 'Male', 'Other'], true)) $bad[] = nx_t('gender');
            if ($bad) nx_fail(400, 'VALIDATION', nx_t('srv_choose_valid', ['fields' => implode(', ', $bad)]));
            if ($missing) nx_fail(400, 'VALIDATION', nx_t('srv_complete', ['fields' => implode(', ', $missing)]));

            $have = array_column(nx_rows($conn, 'SELECT doc_key FROM portal_documents WHERE passport = ?', 's', [$u['passport']]), 'doc_key');
            $docsMissing = [];
            foreach (nx_doc_slots($conn) as $k => $info) {
                if ($info[1] && (!$info[2] || $master) && !in_array($k, $have, true)) $docsMissing[] = $info[0];
            }
            if ($docsMissing) nx_fail(400, 'DOCS_MISSING', nx_t('srv_docs_missing', ['docs' => implode(', ', $docsMissing)]));

            /* Name, passport number and expiry always come from the verified account. */
            $cols = array_merge(
                ['passport' => $u['passport'], 'adm_type' => $type, 'full_name' => $u['full_name'], 'passport_expiry' => $u['passport_expiry'], 'email' => $u['email']],
                $vals,
                ['ip_address' => nx_ip(), 'updated_at' => nx_now()]
            );
            $names = array_keys($cols);
            $sql = 'INSERT INTO portal_applications (' . implode(', ', $names) . ', submitted_at) VALUES ('
                . implode(', ', array_fill(0, count($names), '?')) . ', ?) ON DUPLICATE KEY UPDATE '
                . implode(', ', array_map(function ($c) {
                    return $c . ' = VALUES(' . $c . ')';
                }, array_diff($names, ['passport'])));
            $params = array_values($cols);
            $params[] = nx_now();
            $types = '';
            foreach ($params as $p) {
                $types .= is_int($p) ? 'i' : 's';
            }
            nx_exec($conn, $sql, $types, $params);
            nx_out(200, ['ok' => true]);

        /* ----- documents ----- */
        case 'GET /documents':
            $u = nx_need_user($conn);
            $docs = [];
            foreach (nx_rows($conn, 'SELECT * FROM portal_documents WHERE passport = ? ORDER BY id', 's', [$u['passport']]) as $r) {
                if (nx_doc_file($r)) {
                    $docs[] = ['id' => $r['doc_key'], 'name' => $r['original_name'], 'size' => (int)$r['file_size'], 'type' => $r['mime_type']];
                }
            }
            nx_out(200, ['docs' => $docs]);

        case 'PUT /documents/:id':
            $u = nx_need_user($conn);
            if (!isset(nx_doc_slots($conn)[$doc])) nx_fail(400, 'BAD_DOC', nx_t('srv_bad_doc'));
            if (nx_paid_payment($conn, $u['passport'])) nx_fail(409, 'LOCKED', nx_t('srv_locked'));
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > NX_MAX_UPLOAD) nx_fail(413, 'TOO_LARGE', nx_t('srv_too_large'));
            $buf = (string)file_get_contents('php://input', false, null, 0, NX_MAX_UPLOAD + 1);
            if (strlen($buf) > NX_MAX_UPLOAD) nx_fail(413, 'TOO_LARGE', nx_t('srv_too_large'));
            if ($buf === '') nx_fail(400, 'BAD_FILE', nx_t('srv_empty_file'));
            $isPdf = substr($buf, 0, 4) === '%PDF';
            $isJpg = substr($buf, 0, 3) === "\xFF\xD8\xFF";
            if (!$isPdf && !$isJpg) nx_fail(400, 'BAD_FILE', nx_t('err_type'));
            $dir = nx_docs_root() . '/' . $u['passport'];
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $file = $doc . '-' . bin2hex(random_bytes(4)) . ($isPdf ? '.pdf' : '.jpg');
            if (!is_dir($dir) || @file_put_contents($dir . '/' . $file, $buf) === false) {
                nx_fail(500, 'UPLOAD', nx_t('srv_not_saved'));
            }
            $name = rawurldecode((string)($_SERVER['HTTP_X_FILENAME'] ?? $doc));
            $name = nx_cut(trim(str_replace(["\r", "\n", '"', '\\', '/'], '', $name)), 150);
            if ($name === '') $name = $doc . ($isPdf ? '.pdf' : '.jpg');
            $rel = 'uploads/portal-documents/' . $u['passport'] . '/' . $file;
            $old = nx_row($conn, 'SELECT * FROM portal_documents WHERE passport = ? AND doc_key = ?', 'ss', [$u['passport'], $doc]);
            $mime = $isPdf ? 'application/pdf' : 'image/jpeg';
            if ($old) {
                nx_exec(
                    $conn,
                    'UPDATE portal_documents SET original_name = ?, mime_type = ?, file_size = ?, file_path = ?, uploaded_at = ? WHERE id = ?',
                    'ssissi',
                    [$name, $mime, strlen($buf), $rel, nx_now(), (int)$old['id']]
                );
                $oldPath = nx_doc_file($old);
                if ($oldPath) @unlink($oldPath);
            } else {
                nx_exec(
                    $conn,
                    'INSERT INTO portal_documents (passport, doc_key, original_name, mime_type, file_size, file_path, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    'ssssiss',
                    [$u['passport'], $doc, $name, $mime, strlen($buf), $rel, nx_now()]
                );
            }
            nx_out(200, ['ok' => true]);

        case 'GET /documents/:id':
            /* Only the owner can open a file, so no student can guess another student's link. */
            $u = nx_need_user($conn);
            $r = nx_row($conn, 'SELECT * FROM portal_documents WHERE passport = ? AND doc_key = ?', 'ss', [$u['passport'], (string)$doc]);
            $path = $r ? nx_doc_file($r) : null;
            if (!$path) nx_fail(404, 'NOT_FOUND', nx_t('srv_file_not_found'));
            nx_clean_output();
            header('Content-Type: ' . $r['mime_type']);
            header('Content-Length: ' . filesize($path));
            header('Content-Disposition: inline; filename="' . $r['doc_key'] . ($r['mime_type'] === 'application/pdf' ? '.pdf' : '.jpg') . '"');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;

        case 'DELETE /documents/:id':
            $u = nx_need_user($conn);
            if (nx_paid_payment($conn, $u['passport'])) nx_fail(409, 'LOCKED', nx_t('srv_locked'));
            $r = nx_row($conn, 'SELECT * FROM portal_documents WHERE passport = ? AND doc_key = ?', 'ss', [$u['passport'], (string)$doc]);
            if ($r) {
                $path = nx_doc_file($r);
                if ($path) @unlink($path);
                nx_exec($conn, 'DELETE FROM portal_documents WHERE id = ?', 'i', [(int)$r['id']]);
            }
            nx_out(200, ['ok' => true]);

        /* ----- payments ----- */
        case 'GET /payments/methods':
            nx_need_user($conn);
            nx_out(200, ['enabled' => nx_enabled_methods()]);

        case 'POST /payments/checkout':
            $u = nx_need_user($conn);
            $d = nx_json();
            $methodId = (string)($d['method'] ?? '');
            $m = NX_METHODS[$methodId] ?? null;
            if (!$m || !in_array($methodId, nx_enabled_methods(), true)) nx_fail(400, 'METHOD_OFF', nx_t('srv_method_off'));
            if (!nx_row($conn, 'SELECT id FROM portal_applications WHERE passport = ?', 's', [$u['passport']])) {
                nx_fail(400, 'NO_APPLICATION', nx_t('srv_no_application'));
            }
            if (nx_paid_payment($conn, $u['passport'])) nx_fail(409, 'ALREADY_PAID', nx_t('srv_fee_paid'));
            $f = nx_fee_for($d['currency'] ?? '');   // the amount is computed here, never taken from the browser
            if (!empty($m['cur']) && $m['cur'] !== $f['currency']) nx_fail(400, 'BAD_CURRENCY', nx_t('srv_wallet_currency', ['cur' => $m['cur']]));
            $portal = nx_portal_url();

            /* Demo mode (presentations): our own checkout page, no money is taken. */
            if (nx_setting('payment_mode') === 'demo') {
                $tran = 'DEMO' . time() . random_int(1000, 9999);
                nx_exec(
                    $conn,
                    "INSERT INTO portal_payments (gateway, gateway_ref, passport, method, currency, amount, fee_usd, status, created_at)
                     VALUES ('demo', ?, ?, ?, ?, ?, ?, 'pending', ?)",
                    'ssssdds',
                    [$tran, $u['passport'], $methodId, $f['currency'], $f['amount'], $f['usd'], nx_now()]
                );
                nx_out(200, ['url' => $portal . 'checkout.php?t=' . $tran]);
            }

            if ($m['p'] === 'stripe') {
                $p = [
                    'mode' => 'payment', 'payment_method_types[0]' => $m['type'], 'client_reference_id' => $u['passport'], 'customer_email' => $u['email'],
                    'success_url' => $portal . '?session_id={CHECKOUT_SESSION_ID}', 'cancel_url' => $portal . '#payment',
                    'line_items[0][quantity]' => '1', 'line_items[0][price_data][currency]' => strtolower($f['currency']),
                    'line_items[0][price_data][unit_amount]' => (string)$f['minor'],
                    'line_items[0][price_data][product_data][name]' => 'Nexora application fee (USD ' . $f['usd'] . ' equivalent)',
                    'metadata[method]' => $methodId, 'metadata[usd]' => (string)$f['usd'],
                ];
                if ($m['type'] === 'wechat_pay') $p['payment_method_options[wechat_pay][client]'] = 'web';
                $s = nx_stripe('POST', '/checkout/sessions', $p);
                nx_exec(
                    $conn,
                    "INSERT INTO portal_payments (gateway, gateway_ref, passport, method, currency, amount, fee_usd, status, created_at)
                     VALUES ('stripe', ?, ?, ?, ?, ?, ?, 'pending', ?)",
                    'ssssdds',
                    [(string)$s['id'], $u['passport'], $methodId, $f['currency'], $f['amount'], $f['usd'], nx_now()]
                );
                nx_out(200, ['url' => $s['url']]);
            }

            /* SSLCommerz hosted page (bKash, Nagad, Rocket). Written from the provider's public documentation: test in sandbox first. */
            $tran = 'NXR' . time() . random_int(1000, 9999);
            $ret = $portal . 'api.php?r=/payments/ssl/return';
            [$code, $j] = nx_http('POST', nx_ssl_base() . '/gwprocess/v4/api.php', [
                'store_id' => nx_setting('ssl_store_id', 'SSLCOMMERZ_STORE_ID'), 'store_passwd' => nx_setting('ssl_store_pass', 'SSLCOMMERZ_STORE_PASS'),
                'total_amount' => number_format($f['amount'], 2, '.', ''), 'currency' => $f['currency'], 'tran_id' => $tran,
                'success_url' => $ret, 'fail_url' => $ret, 'cancel_url' => $ret,
                'cus_name' => $u['full_name'], 'cus_email' => $u['email'], 'cus_add1' => 'N/A', 'cus_city' => 'N/A', 'cus_country' => 'Bangladesh', 'cus_phone' => 'N/A',
                'shipping_method' => 'NO', 'product_name' => 'Application fee', 'product_category' => 'Education', 'product_profile' => 'non-physical-goods',
                'value_a' => $u['passport'], 'value_b' => $methodId,
            ]);
            if (empty($j['GatewayPageURL'])) nx_fail(502, 'PAYMENT_ERROR', $j['failedreason'] ?? nx_t('srv_payment_error'));
            nx_exec(
                $conn,
                "INSERT INTO portal_payments (gateway, gateway_ref, passport, method, currency, amount, fee_usd, status, created_at)
                 VALUES ('sslcommerz', ?, ?, ?, ?, ?, ?, 'pending', ?)",
                'ssssdds',
                [$tran, $u['passport'], $methodId, $f['currency'], $f['amount'], $f['usd'], nx_now()]
            );
            nx_out(200, ['url' => $j['GatewayPageURL']]);

        case 'GET /payments/demo':
            /* What the demo checkout page shows */
            $u = nx_need_user($conn);
            $t = preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['t'] ?? ''));
            $p = nx_row($conn, "SELECT * FROM portal_payments WHERE gateway = 'demo' AND gateway_ref = ? AND passport = ?", 'ss', [$t, $u['passport']]);
            if (!$p) nx_fail(404, 'NOT_FOUND', nx_t('srv_payment_error'));
            $a = nx_row($conn, 'SELECT program FROM portal_applications WHERE passport = ?', 's', [$u['passport']]);
            nx_out(200, ['ref' => $t, 'status' => $p['status'], 'amount' => (float)$p['amount'], 'currency' => $p['currency'], 'method' => $p['method'],
                'name' => $u['full_name'], 'email' => $u['email'], 'program' => $a['program'] ?? '', 'usd' => (float)$p['fee_usd']]);

        case 'POST /payments/demo':
            /* Demo checkout "Pay": marks the payment as paid */
            $u = nx_need_user($conn);
            $d = nx_json();
            $t = preg_replace('/[^A-Za-z0-9]/', '', (string)($d['t'] ?? ''));
            $p = nx_row($conn, "SELECT * FROM portal_payments WHERE gateway = 'demo' AND gateway_ref = ? AND passport = ?", 'ss', [$t, $u['passport']]);
            if (!$p || nx_setting('payment_mode') !== 'demo') nx_fail(400, 'PAYMENT_ERROR', nx_t('srv_payment_error'));
            if (($d['cancel'] ?? false) === true) {
                nx_exec($conn, "UPDATE portal_payments SET status = 'failed' WHERE id = ? AND status = 'pending'", 'i', [(int)$p['id']]);
                nx_out(200, ['ok' => true, 'back' => nx_portal_url() . '#payment']);
            }
            if ($p['status'] !== 'paid' && !nx_paid_payment($conn, $u['passport'])) {
                nx_mark_paid($conn, (int)$p['id'], $p['passport'], 'NXR-' . strtoupper(substr($t, -8)), (float)$p['amount'], $p['currency']);
            }
            nx_out(200, ['ok' => true, 'back' => nx_portal_url() . '?session_id=demo_' . $t]);

        case 'POST /payments/ssl/return':
            /* SSLCommerz sends the student's browser back here (success, fail or cancel). */
            $tran = preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['tran_id'] ?? ''));
            $rec = $tran !== '' ? nx_row($conn, "SELECT * FROM portal_payments WHERE gateway = 'sslcommerz' AND gateway_ref = ?", 's', [$tran]) : null;
            $back = function ($ok) use ($tran) {
                nx_clean_output();
                header('Location: ' . nx_portal_url() . ($ok ? '?session_id=ssl_' . $tran : '#payment'), true, 303);
                exit;
            };
            if (!$rec || $rec['status'] === 'paid') $back((bool)$rec);
            $status = (string)($_POST['status'] ?? '');
            $valId = (string)($_POST['val_id'] ?? '');
            if (!in_array($status, ['VALID', 'VALIDATED'], true) || $valId === '') $back(false);
            [$code, $v] = nx_http('GET', nx_ssl_base() . '/validator/api/validationserverAPI.php?' . http_build_query([
                'val_id' => $valId, 'store_id' => nx_setting('ssl_store_id', 'SSLCOMMERZ_STORE_ID'),
                'store_passwd' => nx_setting('ssl_store_pass', 'SSLCOMMERZ_STORE_PASS'), 'format' => 'json',
            ]));
            $amt = round((float)($v['currency_amount'] ?? $v['amount'] ?? -1), 2);
            $cur = strtoupper((string)($v['currency_type'] ?? $v['currency'] ?? $rec['currency']));
            /* never trust the browser's word: the gateway's own answer must match what was asked */
            if (!in_array((string)($v['status'] ?? ''), ['VALID', 'VALIDATED'], true) || (string)($v['tran_id'] ?? '') !== $tran
                || $amt !== round((float)$rec['amount'], 2) || $cur !== $rec['currency']) {
                nx_exec($conn, "UPDATE portal_payments SET status = 'failed' WHERE id = ? AND status = 'pending'", 'i', [(int)$rec['id']]);
                $back(false);
            }
            nx_mark_paid($conn, (int)$rec['id'], $rec['passport'], 'NXR-' . strtoupper(substr($tran, -8)), (float)$rec['amount'], $rec['currency']);
            $back(true);

        case 'GET /payments/verify':
            $u = nx_need_user($conn);
            $sid = (string)($_GET['session_id'] ?? '');
            if (preg_match('/^(ssl|demo)_([A-Za-z0-9]+)$/', $sid, $sm)) {
                $p = nx_row($conn, 'SELECT * FROM portal_payments WHERE gateway = ? AND gateway_ref = ?', 'ss', [$sm[1] === 'ssl' ? 'sslcommerz' : 'demo', $sm[2]]);
                if (!$p || $p['passport'] !== $u['passport'] || $p['status'] !== 'paid') nx_out(200, ['paid' => false]);
                nx_out(200, nx_payment_out($p));
            }
            if (!preg_match('/^cs_[A-Za-z0-9_]+$/', $sid)) nx_fail(400, 'BAD_SESSION', 'Invalid payment session.');
            $s = nx_stripe('GET', '/checkout/sessions/' . $sid);
            if (($s['client_reference_id'] ?? '') !== $u['passport']) nx_fail(403, 'FORBIDDEN', 'This payment belongs to another account.');
            if (($s['payment_status'] ?? '') !== 'paid') nx_out(200, ['paid' => false]);
            nx_out(200, nx_payment_out(nx_record_stripe($conn, $s)));

        case 'POST /payments/webhook':
            /* Set this URL in the Stripe dashboard: it records the payment even if the student closes the tab. */
            $raw = (string)file_get_contents('php://input', false, null, 0, 1000000);
            $secret = nx_setting('stripe_webhook_secret', 'STRIPE_WEBHOOK_SECRET');
            if ($secret === '') nx_fail(503, 'NOT_CONFIGURED', 'Webhook secret not set.');
            $sig = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
            $t = preg_match('/t=(\d+)/', $sig, $tm) ? $tm[1] : '';
            $v1 = preg_match('/v1=([a-f0-9]+)/', $sig, $vm) ? $vm[1] : '';
            $want = hash_hmac('sha256', $t . '.' . $raw, $secret);
            if ($t === '' || $v1 === '' || abs(time() - (int)$t) > 300 || !hash_equals($want, $v1)) nx_fail(400, 'BAD_SIGNATURE', 'Bad signature.');
            $ev = json_decode($raw, true);
            if (($ev['type'] ?? '') === 'checkout.session.completed' && (($ev['data']['object']['payment_status'] ?? '') === 'paid')) {
                nx_record_stripe($conn, $ev['data']['object']);
            }
            nx_out(200, ['received' => true]);

        default:
            nx_fail(404, 'NOT_FOUND', 'Not found.');
    }
} catch (NxError $e) {
    nx_out($e->status, array_merge(['code' => $e->codeName, 'message' => $e->getMessage()], $e->extra));
} catch (Throwable $e) {
    error_log('[Nexora portal] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    nx_out(500, ['code' => 'SERVER', 'message' => nx_t('srv_server', [], 'Something went wrong on our side. Try again.')]);
}