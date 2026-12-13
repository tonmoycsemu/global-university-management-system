<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/auth-layout.php';
nx_2fa_ensure_schema($conn);

if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

const NX_DUMMY_HASH = '$2y$10$s8uLlfaeAvozYrUROtGH4OeJLp7NB8TQYvfP6qCMLOj7cRTNMGAau';   
const NX_MAX_FAILS = 5;            
const NX_FAIL_WINDOW = 900;        

function nx_login_done($conn, $admin)
{
    session_regenerate_id(true);
    unset($_SESSION['nx_pre']);
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_email'] = $admin['email'];
    nx_fail_clear($conn, $admin['email']);
    header('Location: ' . (empty($admin['totp_enabled']) ? 'security.php?first=1' : 'index.php'));
    exit();
}

$message = "";
$pre = $_SESSION['nx_pre'] ?? null;
if ($pre && (time() - (int)$pre['t']) > 300) { unset($_SESSION['nx_pre']); $pre = null; }   

if (isset($_GET['cancel'])) {
    unset($_SESSION['nx_pre']);
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!nx_csrf_ok()) {
        $message = "Your session expired. Please try again.";
    } elseif (($_POST['action'] ?? '') === 'password') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if ($email === '' || $password === '') {
            $message = "Email and Password are required!";
        } elseif (nx_fail_count($conn, $email, 'password', NX_FAIL_WINDOW) >= NX_MAX_FAILS) {
            $message = "Too many failed attempts. Please wait 15 minutes and try again.";
        } else {
            $admin = nx_admin_by_email($conn, $email);
            $ok = password_verify($password, $admin['password'] ?? NX_DUMMY_HASH) && $admin;
            if (!$ok) {
                nx_fail_add($conn, $email, 'password');
                $message = "Incorrect email or password.";
            } elseif (!empty($admin['totp_enabled']) && !empty($admin['totp_secret'])) {
                session_regenerate_id(true);
                $_SESSION['nx_pre'] = ['id' => (int)$admin['id'], 't' => time()];
                $pre = $_SESSION['nx_pre'];
            } else {
                nx_login_done($conn, $admin);
            }
        }
    } elseif (($_POST['action'] ?? '') === 'code' && $pre) {
        $admin = nx_admin_by_id($conn, $pre['id']);
        if (!$admin) {
            unset($_SESSION['nx_pre']);
            header("Location: login.php");
            exit();
        }
        if (nx_fail_count($conn, $admin['email'], 'totp', NX_FAIL_WINDOW) >= NX_MAX_FAILS) {
            unset($_SESSION['nx_pre']);
            $pre = null;
            $message = "Too many wrong codes. Please wait 15 minutes and sign in again.";
        } else {
            $change = nx_check_second_factor($admin, (string)($_POST['code'] ?? ''));
            if ($change === null) {
                nx_fail_add($conn, $admin['email'], 'totp');
                $message = "That code is not correct. Check the time on your phone and try again.";
            } else {
                nx_admin_set($conn, $admin['id'], $change);
                nx_login_done($conn, $admin);
            }
        }
    }
}

$stage2 = (bool)$pre;
nx_auth_start('Admin Login', [
    'icon' => 'shield',
    'heading' => 'Admin Console',
    'intro' => 'Manage the Nexora University website, admissions, entrance exams and results from one secure place.',
    'steps' => ['Sign in with email and password', 'Verify with your authenticator app', 'Open the dashboard'],
    'active' => $stage2 ? 2 : 1,
    'done' => $stage2 ? 1 : 0,
    'note' => 'Two-step verification protects every administrator account. Never share your codes with anyone.',
]);
?>
      <img class="nx-logo" src="images/nexora-logo.png" alt="Nexora University" onerror="this.style.display='none'">
<?php if (!$stage2) { ?>
      <h2>Glad to see you again</h2>
      <p class="sub">Sign in to manage your dashboard.</p>
      <?php if ($message !== '') { ?><div class="nx-alert err" role="alert"><?php echo h($message); ?></div><?php } ?>
      <form method="POST" action="" autocomplete="on">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="action" value="password">
        <div class="nx-f">
          <label for="email">Email</label>
          <div class="in"><input type="email" id="email" name="email" placeholder="you@nexora.edu" autocomplete="username" required data-autofocus></div>
        </div>
        <div class="nx-f">
          <label for="password">Password</label>
          <div class="in"><input type="password" id="password" name="password" placeholder="Your password" autocomplete="current-password" required><?php echo nx_eye_button('password'); ?></div>
        </div>
        <div class="nx-links" style="text-align:right;margin:-6px 0 16px"><a href="forgot-password.php">Forgot password?</a></div>
        <button type="submit" class="nx-btn">Log In</button>
      </form>
      <div class="nx-links">Don&rsquo;t have an account? <a href="register.php">Register</a></div>
<?php } else { ?>
      <h2>Two-step verification</h2>
      <p class="sub">Open your authenticator app and enter the 6-digit code for <strong>Nexora Admin</strong>. You can also use one of your backup codes.</p>
      <?php if ($message !== '') { ?><div class="nx-alert err" role="alert"><?php echo h($message); ?></div><?php } ?>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="action" value="code">
        <div class="nx-f">
          <label for="code">Authentication code</label>
          <div class="in"><input type="text" id="code" name="code" class="nx-code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" placeholder="000000" required data-autofocus></div>
        </div>
        <button type="submit" class="nx-btn">Verify and continue</button>
      </form>
      <div class="nx-links"><a href="login.php?cancel=1">&larr; Use a different account</a></div>
<?php } ?>
<?php nx_auth_end(); ?>
