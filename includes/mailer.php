<?php
/*
 * mailer.php: one mail_send() for the whole website.
 * Used by includes/auth-helper.php (login / register / forgot password OTP and the admin decision emails).
 * It uses the same SMTP settings as the Nexora Portal: admin > Intl. Student Users > Settings > Email sending (SMTP)
 * (table portal_settings: smtp_host, smtp_port, smtp_secure, smtp_user, smtp_pass, mail_from)
 * and PHPMailer from vendor/ in the website root. Without SMTP settings it falls back to PHP mail().
 */

if (!function_exists('mail_settings')) {
    function mail_settings()
    {
        static $s = null;
        if ($s !== null) return $s;
        $s = [];
        global $conn;
        if (!$conn) return $s;
        try {
            $res = mysqli_query($conn, "SELECT setting_key, value FROM portal_settings WHERE setting_key IN ('smtp_host','smtp_port','smtp_secure','smtp_user','smtp_pass','mail_from')");
            while ($res && ($r = mysqli_fetch_assoc($res))) $s[$r['setting_key']] = trim((string)$r['value']);
        } catch (Throwable $e) {
            $s = [];
        }
        return $s;
    }
}

/* Send a plain-text email. Returns true when it was handed to the mail server. */
if (!function_exists('mail_send')) {
    function mail_send($to, $name, $subject, $body)
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
        $s = mail_settings();
        $from = ($s['mail_from'] ?? '') !== '' ? $s['mail_from'] : ($s['smtp_user'] ?? '');
        $fromName = 'Nexora University';

        /* SMTP through PHPMailer (e.g. Gmail with an App Password) */
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (($s['smtp_host'] ?? '') !== '' && is_file($autoload)) {
            require_once $autoload;
            try {
                $m = new \PHPMailer\PHPMailer\PHPMailer(true);
                $m->isSMTP();
                $m->Host = $s['smtp_host'];
                $m->Port = (int)(($s['smtp_port'] ?? '') ?: 587);
                $m->SMTPAuth = ($s['smtp_user'] ?? '') !== '';
                $m->Username = $s['smtp_user'] ?? '';
                $m->Password = str_replace(' ', '', $s['smtp_pass'] ?? '');
                $m->SMTPSecure = ($s['smtp_secure'] ?? '') === 'ssl'
                    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                    : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $m->CharSet = 'UTF-8';
                $m->Timeout = 15;
                $m->setFrom($from, $fromName);
                $m->addAddress($to, (string)$name);
                $m->Subject = (string)$subject;
                $m->Body = (string)$body;
                $m->send();
                return true;
            } catch (Throwable $e) {
                error_log('[mailer] SMTP error: ' . $e->getMessage());
                return false;
            }
        }

        /* Fallback: PHP mail() (works on most live hosting, not on XAMPP) */
        if (!function_exists('mail')) return false;
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $host = preg_replace('/^www\./', '', strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))));
            $from = 'no-reply@' . $host;
        }
        $headers = 'From: ' . $fromName . ' <' . $from . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode((string)$subject) . '?=', (string)$body, $headers);
        if (!$ok) error_log('[mailer] mail() failed for ' . $to . ' (no mail server; set SMTP in the admin)');
        return $ok;
    }
}