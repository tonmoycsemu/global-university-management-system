<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/auth-layout.php';
nx_2fa_ensure_schema($conn);

$loggedIn = isset($_SESSION['admin_id']);
$open = NX_ALLOW_PUBLIC_ADMIN_REGISTER || $loggedIn || nx_admin_count($conn) === 0;

$message = "";
$ok = false;

if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!nx_csrf_ok()) {
        $message = "Your session expired. Please try again.";
    } elseif ($username === '' || $email === '' || $password === '' || $confirm === '') {
        $message = "All fields are required!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } elseif ($password !== $confirm) {
        $message = "Password and Confirm Password do not match!";
    } elseif (strlen($password) < 8) {
        $message = "Use at least 8 characters for the password.";
    } elseif (nx_admin_by_email($conn, $email)) {
        $message = "This email is already registered!";
    } elseif (nx_admin_create($conn, $username, $email, password_hash($password, PASSWORD_DEFAULT))) {
        $ok = true;
        $message = "Account created. They can sign in now and will be asked to set up two-step verification.";
    } else {
        $message = "Something went wrong!";
    }
}

nx_auth_start('Admin Register', [
    'icon' => 'user',
    'heading' => 'Add an administrator',
    'intro' => 'Create an account for a new member of the Nexora administration team.',
    'steps' => ['Create the account', 'Sign in', 'Turn on two-step verification'],
    'active' => 1,
    'note' => 'For safety, only a signed-in administrator can add new administrators.',
]);
?>
      <img class="nx-logo" src="images/nexora-logo.png" alt="Nexora University" onerror="this.style.display='none'">
<?php if (!$open) { ?>
      <h2>Registration is closed</h2>
      <p class="sub">New administrator accounts can only be created by an administrator who is already signed in. Please ask one of them to add you.</p>
      <a class="nx-btn" href="login.php">Go to login</a>
<?php } else { ?>
      <h2>Hello, Admin!</h2>
      <p class="sub">Let&rsquo;s get the account ready &mdash; just a few quick steps.</p>
      <?php if ($message !== '') { ?>
        <div class="nx-alert <?php echo $ok ? 'ok' : 'err'; ?>" role="alert"><?php echo h($message); ?></div>
      <?php } ?>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <div class="nx-f">
          <label for="username">Username</label>
          <div class="in">
            <input type="text" id="username" name="username" placeholder="Full name" required data-autofocus>
          </div>
        </div>
        <div class="nx-f">
          <label for="email">Email</label>
          <div class="in">
            <input type="email" id="email" name="email" placeholder="name@nexora.edu" required>
          </div>
        </div>
        <div class="nx-f">
          <label for="password">Password</label>
          <div class="in">
            <input type="password" id="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" required>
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
        <button type="submit" class="nx-btn">Create account</button>
      </form>
      <div class="nx-links">
        <?php echo $loggedIn ? '<a href="index.php">&larr; Back to dashboard</a>' : 'Already have an account? <a href="login.php">Login</a>'; ?>
      </div>
<?php } ?>
<?php nx_auth_end(); ?>