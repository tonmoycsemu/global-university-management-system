<?php
/*
 * Shared helpers for the student login / register / forgot-password system.
 *  - texts from DB (auth_texts) in 5 languages
 *  - CSRF + flash messages
 *  - password policy
 *  - e-mail OTP (stored hashed, expiry, cooldown, attempt limit, per-IP cap)
 *  - login brute-force limiter
 * Requires $conn (mysqli) from admin/config.php and a started session.
 */
require_once __DIR__ . '/mailer.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const AUTH_LANGS         = ['en', 'bn', 'es', 'fr', 'ru'];
const AUTH_OTP_MINUTES   = 10;
const AUTH_OTP_COOLDOWN  = 60;   // seconds between two codes for the same e-mail
const AUTH_OTP_ATTEMPTS  = 5;    // wrong codes allowed per OTP
const AUTH_OTP_IP_HOURLY = 10;   // codes one IP may request per hour
const AUTH_LOGIN_MAX     = 5;    // failed logins per e-mail ...
const AUTH_LOGIN_WINDOW  = 15;   // ... within this many minutes
const AUTH_LOGIN_IP_MAX  = 20;

/* ---------------------------------------------------------------- texts */
function auth_lang() {
    $l = $_SESSION['lang'] ?? 'en';
    return in_array($l, AUTH_LANGS, true) ? $l : 'en';
}

function auth_texts_all($conn) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        $res = mysqli_query($conn, "SELECT * FROM auth_texts");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            foreach (AUTH_LANGS as $l) {
                $cache[$r['page']][$r['text_key']][$l] = $r['text_' . $l];
            }
        }
    } catch (Throwable $e) { /* table missing -> keys are shown */ }
    return $cache;
}

/* text for $page.$key (falls back to "common", then to English). Raw, NOT escaped. */
function at($conn, $page, $key, $vars = [], $lang = null) {
    $all  = auth_texts_all($conn);
    $lang = ($lang && in_array($lang, AUTH_LANGS, true)) ? $lang : auth_lang();
    $row  = $all[$page][$key] ?? ($all['common'][$key] ?? null);
    if ($row === null) return $key;
    $s = trim((string)($row[$lang] ?? '')) !== '' ? $row[$lang] : ($row['en'] ?? $key);
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
    return $s;
}

function ah($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/* ---------------------------------------------------------------- csrf / flash / misc */
function auth_csrf() {
    if (empty($_SESSION['auth_csrf'])) $_SESSION['auth_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['auth_csrf'];
}
function auth_csrf_ok() {
    return isset($_POST['csrf'], $_SESSION['auth_csrf']) && hash_equals($_SESSION['auth_csrf'], (string)$_POST['csrf']);
}
function auth_csrf_field() { return '<input type="hidden" name="csrf" value="' . ah(auth_csrf()) . '">'; }

/* the flash keeps the KEY (not the text) so a language switch re-translates it */
function auth_flash($type, $page, $key, $vars = []) {
    $_SESSION['auth_flash'] = ['type' => $type, 'page' => $page, 'key' => $key, 'vars' => $vars];
}
function auth_flash_pop() {
    $f = $_SESSION['auth_flash'] ?? null;
    unset($_SESSION['auth_flash']);
    return $f;
}
function auth_ip() { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function auth_mask_email($email) {
    $p = explode('@', $email, 2);
    if (count($p) !== 2) return $email;
    $n = $p[0];
    return (strlen($n) <= 2 ? $n[0] . '*' : substr($n, 0, 2) . str_repeat('*', max(2, strlen($n) - 2))) . '@' . $p[1];
}

function auth_redirect($url) { header('Location: ' . $url); exit(); }

function auth_gc($conn) {
    if (random_int(1, 50) !== 1) return;
    try {
        mysqli_query($conn, "DELETE FROM auth_otps WHERE sent_at < (NOW() - INTERVAL 1 DAY)");
        mysqli_query($conn, "DELETE FROM auth_login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
    } catch (Throwable $e) {}
}

/* ---------------------------------------------------------------- password policy */
function auth_pw_checks($pw) {
    return [
        'len'   => strlen($pw) >= 8 && strlen($pw) <= 72,
        'upper' => (bool)preg_match('/\p{Lu}/u', $pw),
        'lower' => (bool)preg_match('/\p{Ll}/u', $pw),
        'num'   => (bool)preg_match('/\d/', $pw),
        'sym'   => (bool)preg_match('/[^\p{L}\d]/u', $pw),
    ];
}
function auth_pw_ok($pw, $email = '', $student_id = '') {
    if (in_array(false, auth_pw_checks($pw), true)) return false;
    $low = strtolower($pw);
    $common = ['password', 'qwerty', '12345678', 'iloveyou', 'admin123', 'welcome1', 'letmein', 'nexora'];
    foreach ($common as $c) if (strpos($low, $c) !== false) return false;
    $local = strtolower(explode('@', $email)[0] ?? '');
    if (strlen($local) >= 4 && strpos($low, $local) !== false) return false;
    if (strlen($student_id) >= 4 && strpos($low, strtolower($student_id)) !== false) return false;
    return true;
}

/* ---------------------------------------------------------------- OTP */
function auth_otp_cooldown_left($conn, $purpose, $email) {
    $cd = AUTH_OTP_COOLDOWN;
    $st = mysqli_prepare($conn, "SELECT GREATEST(0, ? - TIMESTAMPDIFF(SECOND, sent_at, NOW())) FROM auth_otps WHERE purpose=? AND email=? ORDER BY id DESC LIMIT 1");
    mysqli_stmt_bind_param($st, "iss", $cd, $purpose, $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $left);
    $has = mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    return $has ? (int)$left : 0;
}

/* returns 'ok' | 'wait' | 'too_many' | 'mail'  ($wait = seconds left when 'wait') */
function auth_otp_issue($conn, $purpose, $email, $name, $mailPage, &$wait = 0) {
    auth_gc($conn);
    $wait = auth_otp_cooldown_left($conn, $purpose, $email);
    if ($wait > 0) return 'wait';

    $ip = auth_ip();
    $st = mysqli_prepare($conn, "SELECT COUNT(*) FROM auth_otps WHERE ip=? AND sent_at > (NOW() - INTERVAL 1 HOUR)");
    mysqli_stmt_bind_param($st, "s", $ip);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $cnt);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    if ((int)$cnt >= AUTH_OTP_IP_HOURLY) return 'too_many';

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($code, PASSWORD_DEFAULT);

    $st = mysqli_prepare($conn, "UPDATE auth_otps SET used_at=NOW() WHERE purpose=? AND email=? AND used_at IS NULL");
    mysqli_stmt_bind_param($st, "ss", $purpose, $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);

    $mins = AUTH_OTP_MINUTES;
    $st = mysqli_prepare($conn, "INSERT INTO auth_otps (purpose,email,otp_hash,expires_at,ip) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL ? MINUTE),?)");
    mysqli_stmt_bind_param($st, "sssis", $purpose, $email, $hash, $mins, $ip);
    mysqli_stmt_execute($st);
    $id = mysqli_insert_id($conn);
    mysqli_stmt_close($st);

    $subject = at($conn, $mailPage, 'mail_subject');
    $body    = at($conn, $mailPage, 'mail_body', ['name' => $name, 'code' => $code, 'minutes' => $mins]);
    if (!mail_send($email, $name, $subject, $body)) {
        mysqli_query($conn, "DELETE FROM auth_otps WHERE id=" . (int)$id);
        return 'mail';
    }
    return 'ok';
}

/* returns ['ok'=>bool, 'error'=>'format|expired|locked|invalid', 'left'=>int] */
function auth_otp_verify($conn, $purpose, $email, $code) {
    $code = preg_replace('/\s+/', '', (string)$code);
    if (!preg_match('/^\d{6}$/', $code)) return ['ok' => false, 'error' => 'format'];

    $st = mysqli_prepare($conn, "SELECT id, otp_hash, attempts, (expires_at < NOW()) FROM auth_otps WHERE purpose=? AND email=? AND used_at IS NULL ORDER BY id DESC LIMIT 1");
    mysqli_stmt_bind_param($st, "ss", $purpose, $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $id, $hash, $attempts, $expired);
    $has = mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);

    if (!$has || $expired)               return ['ok' => false, 'error' => 'expired'];
    if ($attempts >= AUTH_OTP_ATTEMPTS)  return ['ok' => false, 'error' => 'locked'];

    if (password_verify($code, $hash)) {
        $st = mysqli_prepare($conn, "UPDATE auth_otps SET used_at=NOW() WHERE id=?");
        mysqli_stmt_bind_param($st, "i", $id);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return ['ok' => true];
    }
    $st = mysqli_prepare($conn, "UPDATE auth_otps SET attempts=attempts+1 WHERE id=?");
    mysqli_stmt_bind_param($st, "i", $id);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    $left = AUTH_OTP_ATTEMPTS - ($attempts + 1);
    return $left <= 0 ? ['ok' => false, 'error' => 'locked'] : ['ok' => false, 'error' => 'invalid', 'left' => $left];
}

/* ---------------------------------------------------------------- login limiter */
/* minutes left if locked, otherwise 0 */
function auth_login_locked($conn, $email) {
    $win = AUTH_LOGIN_WINDOW; $ip = auth_ip();
    $st = mysqli_prepare($conn, "SELECT COUNT(*), GREATEST(1, CEIL((? * 60 - TIMESTAMPDIFF(SECOND, MIN(attempted_at), NOW())) / 60)) FROM auth_login_attempts WHERE email=? AND attempted_at > (NOW() - INTERVAL ? MINUTE)");
    mysqli_stmt_bind_param($st, "isi", $win, $email, $win);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $c, $m);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    if ((int)$c >= AUTH_LOGIN_MAX) return max(1, (int)$m);

    $st = mysqli_prepare($conn, "SELECT COUNT(*) FROM auth_login_attempts WHERE ip=? AND attempted_at > (NOW() - INTERVAL ? MINUTE)");
    mysqli_stmt_bind_param($st, "si", $ip, $win);
    mysqli_stmt_execute($st);
    mysqli_stmt_bind_result($st, $c2);
    mysqli_stmt_fetch($st);
    mysqli_stmt_close($st);
    return ((int)$c2 >= AUTH_LOGIN_IP_MAX) ? $win : 0;
}
function auth_login_fail($conn, $email) {
    $ip = auth_ip();
    $st = mysqli_prepare($conn, "INSERT INTO auth_login_attempts (email, ip) VALUES (?,?)");
    mysqli_stmt_bind_param($st, "ss", $email, $ip);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}
function auth_login_clear($conn, $email) {
    $st = mysqli_prepare($conn, "DELETE FROM auth_login_attempts WHERE email=?");
    mysqli_stmt_bind_param($st, "s", $email);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}

/* ---------------------------------------------------------------- decision e-mail (used by admin pages) */
/* $kind: reg_ok | reg_no | pw_ok | pw_no */
function auth_send_decision($conn, $kind, $name, $email, $lang) {
    $subject = at($conn, 'mail', $kind . '_subject', [], $lang);
    $body    = at($conn, 'mail', $kind . '_body', ['name' => $name], $lang);
    return mail_send($email, $name, $subject, $body);
}

/* ---------------------------------------------------------------- small HTML pieces */
function auth_alert_html($conn, $flash) {
    if (!$flash) return '';
    $icons = ['error' => 'fa-circle-exclamation', 'success' => 'fa-circle-check', 'info' => 'fa-circle-info'];
    $type  = isset($icons[$flash['type']]) ? $flash['type'] : 'info';
    return '<div class="ax-alert ' . $type . '" role="alert"><i class="fa-solid ' . $icons[$type] . '"></i><span>'
         . ah(at($conn, $flash['page'], $flash['key'], $flash['vars'])) . '</span></div>';
}

/* $keys = text keys of the steps, $active = 1-based index of the current step */
function auth_steps_html($conn, $page, $keys, $active) {
    $html = '<ul class="ax-steps">';
    foreach ($keys as $i => $k) {
        $n = $i + 1;
        $cls = $n < $active ? 'done' : ($n === $active ? 'active' : '');
        $inner = $n < $active ? '<i class="fa-solid fa-check"></i>' : $n;
        $html .= '<li class="' . $cls . '"><span class="n">' . $inner . '</span><span>' . ah(at($conn, $page, $k)) . '</span></li>';
    }
    return $html . '</ul>';
}
