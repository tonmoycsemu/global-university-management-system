<?php

const NX_RESET_TTL = 1800;        
const NX_RESET_MAX_REQUESTS = 5; 
const NX_RESET_SHOW_LINK = false;
const NX_SITE_ADMIN_URL = '';

function nx_reset_ensure_schema($conn)
{
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `admin_password_resets` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `admin_id` INT NOT NULL,
            `token_hash` CHAR(64) NOT NULL,
            `expires_at` INT NOT NULL,
            `created_at` INT NOT NULL,
            `ip` VARCHAR(45) NOT NULL DEFAULT '',
            UNIQUE KEY `u_token` (`token_hash`),
            KEY `k_admin` (`admin_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        mysqli_query($conn, 'DELETE FROM admin_password_resets WHERE expires_at < ' . (time() - 86400));
    } catch (Throwable $e) { error_log('[admin reset] schema: ' . $e->getMessage()); }
}


function nx_reset_create($conn, $adminId)
{
    $adminId = (int)$adminId;
    mysqli_query($conn, 'DELETE FROM admin_password_resets WHERE admin_id = ' . $adminId);
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $exp = time() + NX_RESET_TTL;
    $now = time();
    $ip = nx_ip();
    $st = mysqli_prepare($conn, 'INSERT INTO admin_password_resets (admin_id, token_hash, expires_at, created_at, ip) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($st, 'isiis', $adminId, $hash, $exp, $now, $ip);
    $ok = mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return $ok ? $token : null;
}

function nx_reset_lookup($conn, $token)
{
    $token = (string)$token;
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $hash = hash('sha256', $token);
    $now = time();
    $st = mysqli_prepare($conn, 'SELECT * FROM admin_password_resets WHERE token_hash = ? AND expires_at > ? LIMIT 1');
    mysqli_stmt_bind_param($st, 'si', $hash, $now);
    mysqli_stmt_execute($st);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $row ?: null;
}


function nx_reset_finish($conn, $row, $newHash)
{
    $adminId = (int)$row['admin_id'];
    if (!nx_admin_set($conn, $adminId, ['password' => $newHash])) return false;
    mysqli_query($conn, 'DELETE FROM admin_password_resets WHERE admin_id = ' . $adminId);
    $admin = nx_admin_by_id($conn, $adminId);
    if ($admin) nx_fail_clear($conn, $admin['email']);   /* unlock the account */
    return true;
}

function nx_reset_link($token)
{
    if (NX_SITE_ADMIN_URL !== '') {
        $base = rtrim(NX_SITE_ADMIN_URL, '/');
    } else {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $base = ($https ? 'https://' : 'http://') . $host . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    }
    return $base . '/reset-password.php?token=' . $token;
}

function nx_reset_send($email, $name, $link)
{
    $subject = 'Reset your Nexora admin password';
    $body = "Hello " . $name . ",\r\n\r\n"
          . "We received a request to reset the password of your Nexora admin account.\r\n"
          . "Open this link to choose a new password (valid for " . (int)(NX_RESET_TTL / 60) . " minutes):\r\n\r\n"
          . $link . "\r\n\r\n"
          . "If you did not ask for this, ignore this e-mail; your password stays the same.\r\n\r\n"
          . "Nexora University - Administration";
    try {
        $mailer = __DIR__ . '/../includes/mailer.php';
        if (!function_exists('mail_send') && is_file($mailer)) require_once $mailer;
        if (function_exists('mail_send')) return (bool)mail_send($email, $name, $subject, $body);
        $headers = "Content-Type: text/plain; charset=UTF-8\r\nFrom: Nexora Admin <no-reply@nexora.edu>";
        return (bool)@mail($email, $subject, $body, $headers);
    } catch (Throwable $e) { error_log('[admin reset] mail: ' . $e->getMessage()); return false; }
}
