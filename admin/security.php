<?php
include("config.php");
require __DIR__ . '/2fa-lib.php';
require __DIR__ . '/auth-layout.php';
nx_2fa_ensure_schema($conn);

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
$admin = nx_admin_by_id($conn, $_SESSION['admin_id']);
if (!$admin) {
    header("Location: logout.php");
    exit();
}

const NX_MAX_FAILS = 5;
$enabled = !empty($admin['totp_enabled']) && !empty($admin['totp_secret']);
$msg = '';
$kind = 'err';
$newCodes = null;

/* a code (app code or backup code) is needed for sensitive actions; returns the changes to save or null */
function nx_sensitive_ok($conn, $admin, &$msg)
{
    if (nx_fail_count($conn, $admin['email'], 'totp', 900) >= NX_MAX_FAILS) {
        $msg = "Too many wrong codes. Please wait 15 minutes.";
        return null;
    }
    $change = nx_check_second_factor($admin, (string)($_POST['code'] ?? ''));
    if ($change === null) {
        nx_fail_add($conn, $admin['email'], 'totp');
        $msg = "That code is not correct.";
    }
    return $change;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!nx_csrf_ok()) {
        $msg = "Your session expired. Please try again.";
    } elseif ($action === 'enable' && !$enabled) {
        $secret = $_SESSION['nx_setup_secret'] ?? '';
        if (nx_fail_count($conn, $admin['email'], 'totp', 900) >= NX_MAX_FAILS) {
            $msg = "Too many wrong codes. Please wait 15 minutes.";
        } else {
            $step = nx_totp_verify($secret, (string)($_POST['code'] ?? ''), 0);
            if ($step === false) {
                nx_fail_add($conn, $admin['email'], 'totp');
                $msg = "That code is not correct. Make sure the time on your phone is automatic, then try the next code.";
            } else {
                [$newCodes, $hashes] = nx_backup_generate(8);
                nx_admin_set($conn, $admin['id'], [
                    'totp_secret' => $secret,
                    'totp_enabled' => 1,
                    'totp_backup' => json_encode($hashes),
                    'totp_last_step' => (int)$step,
                ]);
                unset($_SESSION['nx_setup_secret']);
                nx_fail_clear($conn, $admin['email']);
                $admin = nx_admin_by_id($conn, $admin['id']);
                $enabled = true;
                $kind = 'ok';
                $msg = "Two-step verification is now ON.";
            }
        }
    } elseif ($action === 'restart' && !$enabled) {
        unset($_SESSION['nx_setup_secret']);
    } elseif ($action === 'regen' && $enabled) {
        $change = nx_sensitive_ok($conn, $admin, $msg);
        if ($change !== null) {
            nx_admin_set($conn, $admin['id'], $change);
            [$newCodes, $hashes] = nx_backup_generate(8);
            nx_admin_set($conn, $admin['id'], ['totp_backup' => json_encode($hashes)]);
            $admin = nx_admin_by_id($conn, $admin['id']);
            $kind = 'ok';
            $msg = "New backup codes created. The old ones no longer work.";
        }
    } elseif ($action === 'disable' && $enabled) {
        if (!password_verify((string)($_POST['password'] ?? ''), $admin['password'])) {
            $msg = "The password is not correct.";
        } else {
            $change = nx_sensitive_ok($conn, $admin, $msg);
            if ($change !== null) {
                nx_admin_set($conn, $admin['id'], [
                    'totp_secret' => null,
                    'totp_enabled' => 0,
                    'totp_backup' => null,
                    'totp_last_step' => 0,
                ]);
                $admin = nx_admin_by_id($conn, $admin['id']);
                $enabled = false;
                $kind = 'ok';
                $msg = "Two-step verification is OFF. You can turn it on again at any time.";
            }
        }
    }
}

$secret = '';
$qr = '';
if (!$enabled) {
    if (empty($_SESSION['nx_setup_secret'])) {
        $_SESSION['nx_setup_secret'] = nx_totp_secret();
    }
    $secret = $_SESSION['nx_setup_secret'];
    $qr = nx_qr_svg(nx_otpauth_uri($admin['email'], $secret));
}

$stepsDone = $newCodes ? 3 : ($enabled ? 4 : 1);
$stepsActive = $newCodes ? 4 : ($enabled ? 0 : 2);
nx_auth_start('Two-step verification', [
    'icon' => 'lock',
    'heading' => 'Account security',
    'intro' => 'Add a second lock to your administrator account. Even if someone learns your password, they cannot sign in without your phone.',
    'steps' => ['Install an authenticator app', 'Scan the QR code', 'Enter the 6-digit code', 'Save your backup codes'],
    'active' => $stepsActive,
    'done' => $stepsDone,
    'note' => 'Works with Google Authenticator, Microsoft Authenticator, Authy and 1Password.',
], true);
?>
      <h2>Two-step verification</h2>
      <p class="sub">Signed in as <strong><?php echo h($admin['email']); ?></strong></p>
      <?php if ($msg !== '') { ?>
        <div class="nx-alert <?php echo $kind; ?>" role="alert"><?php echo h($msg); ?></div>
      <?php } ?>

<?php if ($newCodes) { ?>
      <p class="nx-h3">Your backup codes</p>
      <p class="nx-small">Keep these somewhere safe (a password manager or a printout). Each code works <strong>once</strong> if you lose your phone. They will not be shown again.</p>
      <div class="nx-codes" id="codes">
        <?php foreach ($newCodes as $c) {
            echo '<code>' . h($c) . '</code>';
        } ?>
      </div>
      <div class="nx-row">
        <button type="button" class="nx-btn ghost sm" id="copy">Copy codes</button>
        <button type="button" class="nx-btn ghost sm" onclick="window.print()">Print</button>
        <a href="index.php" class="nx-btn sm">Done</a>
      </div>
      <script>
      document.getElementById('copy').addEventListener('click', function () {
        var t = Array.prototype.map.call(document.querySelectorAll('#codes code'), function (e) {
          return e.textContent;
        }).join('\n');
        if (navigator.clipboard) {
          navigator.clipboard.writeText(t).then(function () {
            document.getElementById('copy').textContent = 'Copied';
          });
        }
      });
      </script>

<?php } elseif ($enabled) { ?>
      <span class="nx-status on"><i></i> Two-step verification is ON</span>
      <p class="nx-small">Backup codes left: <strong><?php echo (int)nx_backup_left($admin['totp_backup']); ?></strong> of 8.</p>

      <div class="nx-sep"></div>
      <p class="nx-h3">Create new backup codes</p>
      <p class="nx-small">Old codes stop working. Enter a code from your app to confirm.</p>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="action" value="regen">
        <div class="nx-f">
          <div class="in">
            <input type="text" name="code" class="nx-code" inputmode="numeric" maxlength="12" placeholder="000000" required>
          </div>
        </div>
        <button type="submit" class="nx-btn ghost sm">Create new backup codes</button>
      </form>

      <div class="nx-sep"></div>
      <p class="nx-h3">Turn off two-step verification</p>
      <p class="nx-small">Your account will be protected by the password only. Enter your password and a code to confirm.</p>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="action" value="disable">
        <div class="nx-f">
          <div class="in">
            <input type="password" id="dpw" name="password" placeholder="Your password" autocomplete="current-password" required>
            <?php echo nx_eye_button('dpw'); ?>
          </div>
        </div>
        <div class="nx-f">
          <div class="in">
            <input type="text" name="code" class="nx-code" inputmode="numeric" maxlength="12" placeholder="000000" required>
          </div>
        </div>
        <button type="submit" class="nx-btn danger sm">Turn off</button>
      </form>
      <div class="nx-links"><a href="index.php">&larr; Back to dashboard</a></div>

<?php } else { ?>
      <span class="nx-status off"><i></i> Two-step verification is OFF</span>
      <?php if (!empty($_GET['first'])) { ?>
        <div class="nx-alert info">Protect your account: it takes one minute. You can also skip this for now.</div>
      <?php } ?>
      <p class="nx-h3">1. Install an authenticator app</p>
      <p class="nx-small">Google Authenticator, Microsoft Authenticator or Authy (free, on App Store / Google Play).</p>
      <p class="nx-h3">2. Scan this QR code</p>
      <div class="nx-qrbox">
        <div class="nx-qr"><?php echo $qr; ?></div>
        <div class="nx-qrtext">Open the app, tap <strong>+</strong> and scan the code. If you cannot scan, choose &ldquo;enter a setup key&rdquo; and type this key:
          <span class="nx-key"><?php echo h(trim(chunk_split($secret, 4, ' '))); ?></span>
        </div>
      </div>
      <p class="nx-h3">3. Enter the 6-digit code from the app</p>
      <form method="POST" action="" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
        <input type="hidden" name="action" value="enable">
        <div class="nx-f">
          <div class="in">
            <input type="text" name="code" class="nx-code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="000000" required data-autofocus>
          </div>
        </div>
        <button type="submit" class="nx-btn">Turn on two-step verification</button>
      </form>
      <div class="nx-links">
        <a href="index.php">Skip for now</a> &nbsp;&middot;&nbsp;
        <form method="POST" action="" style="display:inline">
          <input type="hidden" name="csrf" value="<?php echo h(nx_csrf()); ?>">
          <input type="hidden" name="action" value="restart">
          <button type="submit" style="border:0;background:none;padding:0;font:inherit;color:var(--nx-maroon);font-weight:600;cursor:pointer">New QR code</button>
        </form>
      </div>
<?php } ?>
<?php nx_auth_end(); ?>