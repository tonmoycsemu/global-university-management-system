<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/auth-layout.php';

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

nx_auth_start('Admin Logout', [
    'icon' => 'out',
    'heading' => 'See you soon',
    'intro' => 'Your session has ended. Thank you for taking care of Nexora University.',
    'note' => 'Always sign out on shared computers.',
]);
?>
      <div class="nx-center">
        <img class="nx-logo" style="margin:0 auto 22px" src="images/nexora-logo.png" alt="Nexora University" onerror="this.style.display='none'">
        <h2>You have been logged out</h2>
        <p class="sub">Your session has ended successfully.</p>
        <div class="nx-row">
          <a href="login.php" class="nx-btn">Login again</a>
          <a href="../index.php" class="nx-btn ghost">Back to home</a>
        </div>
      </div>
<?php nx_auth_end(); ?>
