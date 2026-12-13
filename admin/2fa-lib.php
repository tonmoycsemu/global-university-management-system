<?php

/* Name shown inside the authenticator app */
const NX_2FA_ISSUER = 'Nexora Admin';
/* false = register.php is closed for strangers */
const NX_ALLOW_PUBLIC_ADMIN_REGISTER = false;

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }


function nx_b32enc($bin)
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split((string)$bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $a[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    return $out;
}
function nx_b32dec($s)
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', (string)$s));
    $bits = '';
    foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function nx_totp_secret() { return nx_b32enc(random_bytes(20)); }          /* 32 characters */
function nx_totp_code($secret, $step)
{
    $key = nx_b32dec($secret);
    $hash = hash_hmac('sha1', pack('N*', 0) . pack('N*', $step), $key, true);
    $o = ord($hash[19]) & 0x0F;
    $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/* returns the matched time step (int) or false. A step <= $lastStep is refused, so one code works only once. */
function nx_totp_verify($secret, $code, $lastStep = 0, $now = null)
{
    $code = preg_replace('/\s+/', '', (string)$code);
    if (!preg_match('/^\d{6}$/', $code) || $secret === '' || $secret === null) return false;
    $cur = intdiv($now ?? time(), 30);
    for ($d = -1; $d <= 1; $d++) {
        $step = $cur + $d;
        if ($step > (int)$lastStep && hash_equals(nx_totp_code($secret, $step), $code)) return $step;
    }
    return false;
}
function nx_otpauth_uri($email, $secret)
{
    $label = rawurlencode(NX_2FA_ISSUER . ':' . $email);
    return 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . rawurlencode(NX_2FA_ISSUER) . '&algorithm=SHA1&digits=6&period=30';
}
function nx_qr_svg($text)
{
    $f = __DIR__ . '/../includes/exam/qr.php';
    if (!class_exists('NxQr') && is_file($f)) require_once $f;
    if (!class_exists('NxQr')) return '';
    $m = NxQr::matrix($text, 'M');
    $n = count($m);
    $q = 3;
    $d = '';
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if ($m[$y][$x]) $d .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
    $t = $n + 2 * $q;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $t . ' ' . $t . '" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="' . $t . '" height="' . $t . '" fill="#fff"/><path d="' . $d . '" fill="#1b1b1b"/></svg>';
}

/* ---------- backup codes (one use each, stored hashed) ---------- */
function nx_backup_normalize($c) { return strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string)$c)); }
function nx_backup_generate($n = 8)
{
    $plain = [];
    $hashed = [];
    for ($i = 0; $i < $n; $i++) {
        $raw = bin2hex(random_bytes(5));                              /* 10 hex characters */
        $plain[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        $hashed[] = password_hash($raw, PASSWORD_DEFAULT);
    }
    return [$plain, $hashed];
}
/* if $code is a valid unused backup code: returns the remaining hashes as JSON, else false */
function nx_backup_consume($json, $code)
{
    $c = nx_backup_normalize($code);
    if (strlen($c) !== 10) return false;
    $list = json_decode((string)$json, true);
    if (!is_array($list)) return false;
    foreach ($list as $i => $hash) {
        if (password_verify($c, $hash)) { unset($list[$i]); return json_encode(array_values($list)); }
    }
    return false;
}
function nx_backup_left($json) { $l = json_decode((string)$json, true); return is_array($l) ? count($l) : 0; }

/* ---------- csrf, ip ---------- */
function nx_csrf()
{
    if (empty($_SESSION['nx_csrf'])) $_SESSION['nx_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['nx_csrf'];
}
function nx_csrf_ok() { return isset($_POST['csrf'], $_SESSION['nx_csrf']) && hash_equals($_SESSION['nx_csrf'], (string)$_POST['csrf']); }
function nx_ip() { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/* ---------- database helpers (mysqli). The test preview may define its own versions first. ---------- */
if (!function_exists('nx_2fa_ensure_schema')) {
    function nx_2fa_ensure_schema($conn)
    {
        try {
            $r = mysqli_query($conn, "SHOW COLUMNS FROM `admins` LIKE 'totp_secret'");
            if ($r && mysqli_num_rows($r) === 0) {
                mysqli_query($conn, "ALTER TABLE `admins`
                    ADD COLUMN `totp_secret` VARCHAR(64) NULL AFTER `password`,
                    ADD COLUMN `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `totp_secret`,
                    ADD COLUMN `totp_backup` TEXT NULL AFTER `totp_enabled`,
                    ADD COLUMN `totp_last_step` BIGINT NOT NULL DEFAULT 0 AFTER `totp_backup`");
            }
            mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `admin_login_attempts` (
                `id` INT AUTO_INCREMENT PRIMARY KEY, `email` VARCHAR(100) NOT NULL DEFAULT '', `ip` VARCHAR(45) NOT NULL DEFAULT '',
                `kind` VARCHAR(10) NOT NULL DEFAULT 'password', `attempted_at` INT NOT NULL,
                KEY `k_email` (`email`, `kind`, `attempted_at`), KEY `k_ip` (`ip`, `kind`, `attempted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) { error_log('[admin 2fa] schema: ' . $e->getMessage()); }
    }
    function nx_admin_by_email($conn, $email)
    {
        $st = mysqli_prepare($conn, 'SELECT * FROM admins WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($st, 's', $email);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        return $row ?: null;
    }
    function nx_admin_by_id($conn, $id)
    {
        $st = mysqli_prepare($conn, 'SELECT * FROM admins WHERE id = ? LIMIT 1');
        $id = (int)$id;
        mysqli_stmt_bind_param($st, 'i', $id);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        return $row ?: null;
    }
    function nx_admin_count($conn)
    {
        try { $r = mysqli_query($conn, 'SELECT COUNT(*) FROM admins'); $row = $r ? mysqli_fetch_row($r) : [1]; return (int)$row[0]; }
        catch (Throwable $e) { return 1; }
    }
    function nx_admin_create($conn, $username, $email, $hash)
    {
        $st = mysqli_prepare($conn, 'INSERT INTO admins (username, email, password) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($st, 'sss', $username, $email, $hash);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
    /* $fields: column => value (int or string or null) */
    function nx_admin_set($conn, $id, array $fields)
    {
        $set = [];
        $types = '';
        $vals = [];
        foreach ($fields as $col => $v) {
            $set[] = '`' . str_replace('`', '', $col) . '` = ?';
            $types .= is_int($v) ? 'i' : 's';
            $vals[] = $v;
        }
        $types .= 'i';
        $vals[] = (int)$id;
        $st = mysqli_prepare($conn, 'UPDATE admins SET ' . implode(', ', $set) . ' WHERE id = ?');
        mysqli_stmt_bind_param($st, $types, ...$vals);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
    function nx_fail_count($conn, $email, $kind, $window = 900)
    {
        try {
            $ip = nx_ip();
            $since = time() - $window;
            mysqli_query($conn, 'DELETE FROM admin_login_attempts WHERE attempted_at < ' . (time() - 86400));
            $st = mysqli_prepare($conn, 'SELECT COUNT(*) FROM admin_login_attempts WHERE kind = ? AND attempted_at >= ? AND (email = ? OR ip = ?)');
            mysqli_stmt_bind_param($st, 'siss', $kind, $since, $email, $ip);
            mysqli_stmt_execute($st);
            mysqli_stmt_bind_result($st, $n);
            mysqli_stmt_fetch($st);
            mysqli_stmt_close($st);
            return (int)$n;
        } catch (Throwable $e) { return 0; }
    }
    function nx_fail_add($conn, $email, $kind)
    {
        try {
            $ip = nx_ip();
            $now = time();
            $st = mysqli_prepare($conn, 'INSERT INTO admin_login_attempts (email, ip, kind, attempted_at) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($st, 'sssi', $email, $ip, $kind, $now);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        } catch (Throwable $e) {}
    }
    function nx_fail_clear($conn, $email)
    {
        try {
            $st = mysqli_prepare($conn, 'DELETE FROM admin_login_attempts WHERE email = ?');
            mysqli_stmt_bind_param($st, 's', $email);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        } catch (Throwable $e) {}
    }
}

/* checks a 6-digit app code OR a backup code for this admin row.
   On success returns the column changes to save ([] is never returned), on failure null. */
function nx_check_second_factor($admin, $input)
{
    $input = trim((string)$input);
    $step = nx_totp_verify((string)$admin['totp_secret'], $input, (int)$admin['totp_last_step']);
    if ($step !== false) return ['totp_last_step' => (int)$step];
    $left = nx_backup_consume($admin['totp_backup'] ?? '', $input);
    if ($left !== false) return ['totp_backup' => $left];
    return null;
}
