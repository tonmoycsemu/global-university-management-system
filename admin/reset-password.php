<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/reset-lib.php';
require __DIR__ . '/auth-layout.php';
nx_2fa_ensure_schema($conn);
nx_reset_ensure_schema($conn);

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$row = nx_reset_lookup($conn, $token);

$message = "";
$done = false;

if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!nx_csrf_ok()) {
        $message = "Your session expired. Please try again.";
    } elseif ($password === '' || $confirm === '') {
        $message = "Both fields are required!";
    } elseif ($password !== $confirm) {
        $message = "Password and Confirm Password do not match!";
    } elseif (strlen($password) < 8) {
        $message = "Use at least 8 characters for the password.";
    } elseif (nx_reset_finish($conn, $row, password_hash($password, PASSWORD_DEFAULT))) {
        $done = true;
        unset($_SESSION['nx_pre']);
    } else {
        $message = "Something went wrong!";
    }
}

nx_auth_start('Set New Password', [
    'icon' => 'lock',
    'heading' => 'Choose a new password',
    'intro' => 'Pick a strong password that you do not use anywhere else.',
    'steps' => ['Enter your email', 'Open the link we send', 'Choose a new password'],
    'active' => $done ? 0 : 3,
    'done' => $done ? 3 : 2,
    'note' => 'After this, sign in as usual. Your authenticator app code will still be asked.',
]);
?>
      <img class="nx-logo" src="images/nexora-logo.png" alt="Nexora University" onerror="this.style.display='none'">
<?php if ($done) { ?>
      <h2>Password updated</h2>
      <p class="sub">Your password has been changed. You can sign in with the new one now.</p>
      <a class="nx-btn" href="login.php">Go to login</a>
<?php } elseif (!$row) { ?>
      <h2>Link not valid</h2>
      <p class="sub">This reset link is invalid, expired or already used. Please ask for a new one.</p>
      <a class="nx-btn" href="forgot-password.php">Get a new link</a>
<?php } else { ?>
      <h2>New password</h2>
      <p class="sub">Enter and confirm your new password.</p>
      <?php if ($message !== '') { ?>
        <div class="nx-alert err" role="alert"><?php echo h($message); ?></div>
      <?php } ?>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="token" value="<?php echo h($token); ?>">
        <div class="nx-f">
          <label for="password">New password</label>
          <div class="in">
            <input type="password" id="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" required data-autofocus>
            <?php echo nx_eye_button('password'); ?>
          </div>
        </div>
        <div class="nx-f">
          <label for="confirm_password">Confirm password</label>
          <div class="in">
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat the password" autocomplete="new-password" required>
            <?php echo nx_eye_button('confirm_password'); ?>
          </div>
        </div>
        <button type="submit" class="nx-btn">Update password</button>
      </form>
      <div class="nx-links"><a href="login.php">&larr; Back to login</a></div>
<?php } ?>
<?php nx_auth_end(); ?>