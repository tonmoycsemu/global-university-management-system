<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/reset-lib.php';
require __DIR__ . '/auth-layout.php';
nx_2fa_ensure_schema($conn);
nx_reset_ensure_schema($conn);

if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";
$sent = false;
$testLink = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!nx_csrf_ok()) {
        $message = "Your session expired. Please try again.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } elseif (nx_fail_count($conn, $email, 'reset', 3600) >= NX_RESET_MAX_REQUESTS) {
        $message = "Too many requests. Please wait a while and try again.";
    } else {
        nx_fail_add($conn, $email, 'reset');
        $admin = nx_admin_by_email($conn, $email);
        if ($admin) {
            $token = nx_reset_create($conn, $admin['id']);
            if ($token) {
                $link = nx_reset_link($token);
                nx_reset_send($admin['email'], $admin['username'] ?? 'Admin', $link);
                if (NX_RESET_SHOW_LINK) $testLink = $link;
            }
        }
        /* same answer whether the email exists or not, so nobody can find out which emails are admins */
        $sent = true;
    }
}

nx_auth_start('Forgot Password', [
    'icon' => 'lock',
    'heading' => 'Reset your password',
    'intro' => 'Forgot your password? It happens. We will send a secure link to your email so you can choose a new one.',
    'steps' => ['Enter your email', 'Open the link we send', 'Choose a new password'],
    'active' => $sent ? 2 : 1,
    'done' => $sent ? 1 : 0,
    'note' => 'The link works for 30 minutes and only once. Two-step verification stays on after the reset.',
]);
?>

<img class="nx-logo" src="images/nexora-logo.png" alt="Nexora University" onerror="this.style.display='none'">
<h2>Forgot password?</h2>
<p class="sub">Enter the email of your administrator account.</p>
<?php if ($sent) { ?>
    <div class="nx-alert ok" role="alert">If this email belongs to an administrator, a reset link has been sent. Please check your inbox (and spam folder).</div>
    <?php if ($testLink !== '') { ?>
        <div class="nx-alert info" role="alert"><strong>Test mode:</strong> e-mail may not work on localhost, so here is the link:<br><a href="<?php echo h($testLink); ?>" style="word-break:break-all"><?php echo h($testLink); ?></a></div>
    <?php } ?>
<?php } elseif ($message !== '') { ?>
    <div class="nx-alert err" role="alert"><?php echo h($message); ?></div>
<?php } ?>
<?php if (!$sent) { ?>
    <form method="POST" action="" autocomplete="on">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <div class="nx-f">
            <label for="email">Email</label>
            <div class="in"><input type="email" id="email" name="email" placeholder="you@nexora.edu" autocomplete="username" required data-autofocus></div>
        </div>
        <button type="submit" class="nx-btn">Send reset link</button>
    </form>
<?php } ?>
<div class="nx-links"><a href="login.php">&larr; Back to login</a></div>
<?php nx_auth_end(); ?>
