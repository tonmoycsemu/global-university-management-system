<?php

include("config.php");
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
header('Content-Type: text/html; charset=utf-8');
echo '<pre style="font:13px/1.5 monospace;white-space:pre-wrap">';

function st_line($ok, $text)
{
    echo ($ok ? '[OK]   ' : '[FAIL] ') . htmlspecialchars($text) . "\n";
}

/* 1. PHPMailer */
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
st_line(is_file($autoload), 'PHPMailer: ' . $autoload);
if (!is_file($autoload)) exit("\nPut the vendor/ folder in the website root (next to admin/ and portal/).");
require $autoload;

/* 2. PHP extension needed for Gmail (TLS) */
st_line(extension_loaded('openssl'), 'PHP openssl extension');
if (!extension_loaded('openssl')) echo "       Open php.ini (XAMPP: C:\\xampp\\php\\php.ini), remove the ; before extension=openssl, restart Apache.\n";

/* 3. Settings saved in the admin */
$s = [];
try {
    $res = mysqli_query($conn, 'SELECT setting_key, value FROM portal_settings');
    while ($row = mysqli_fetch_assoc($res)) $s[$row['setting_key']] = trim((string)$row['value']);
} catch (Throwable $e) {
    exit("[FAIL] portal_settings table not found: run nexora_portal.sql.");
}
$host = $s['smtp_host'] ?? '';
$user = $s['smtp_user'] ?? '';
$pass = str_replace(' ', '', $s['smtp_pass'] ?? '');
st_line($host !== '', 'SMTP host: ' . ($host !== '' ? $host : '(empty: save it in Intl. Student Users > Settings)'));
st_line($user !== '', 'SMTP username: ' . ($user !== '' ? $user : '(empty)'));
st_line(strlen($pass) === 16, 'App Password length: ' . strlen($pass) . ' (Gmail App Passwords have 16 letters)');
if ($host === '' || $user === '') exit("\nSave the SMTP settings first, then reload this page.");

$to = trim((string)($_GET['to'] ?? $user));
echo "\nSending a test email to " . htmlspecialchars($to) . " ...\n\n";

/* 4. Send, showing the whole SMTP conversation */
$m = new \PHPMailer\PHPMailer\PHPMailer(true);
try {
    $m->SMTPDebug = 2;
    $m->Debugoutput = function ($str) {
        echo htmlspecialchars(rtrim($str)) . "\n";
    };
    $m->isSMTP();
    $m->Host = $host;
    $m->Port = (int)(($s['smtp_port'] ?? '') ?: 587);
    $m->SMTPAuth = true;
    $m->Username = $user;
    $m->Password = $pass;
    $m->SMTPSecure = ($s['smtp_secure'] ?? '') === 'ssl' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $m->CharSet = 'UTF-8';
    $m->Timeout = 20;
    $m->setFrom(($s['mail_from'] ?? '') !== '' ? $s['mail_from'] : $user, 'Nexora Admission');
    $m->addAddress($to);
    $m->Subject = 'Nexora SMTP test';
    $m->Body = 'If you can read this, the portal can send verification codes.';
    $m->send();
    echo "\n[OK]   Sent. Check the inbox (and the spam folder) of " . htmlspecialchars($to) . "\n";
} catch (Throwable $e) {
    echo "\n[FAIL] " . htmlspecialchars($m->ErrorInfo ?: $e->getMessage()) . "\n";
}
echo '</pre>';
