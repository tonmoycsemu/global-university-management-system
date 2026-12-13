<?php
include("config.php");
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
require_once __DIR__ . '/um-lib.php';
um_ensure_schema($conn);

$me = (int) $_SESSION['admin_id'];

function au_admin_count($conn)
{
    $r = um_q($conn, "SELECT COUNT(*) c FROM admins WHERE role='admin'");
    return (int) $r[0]['c'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!um_csrf_ok()) {
            um_flash('error', 'This page expired. Please try again.');
        } else {
            $act = (string) ($_POST['action'] ?? '');
            $id  = (int) ($_POST['id'] ?? 0);

            if ($act === 'create') {
                $username = trim((string) ($_POST['username'] ?? ''));
                $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
                $pass     = (string) ($_POST['password'] ?? '');
                $role     = (string) ($_POST['role'] ?? '');
                if ($username === '' || mb_strlen($username) > 100) {
                    um_flash('error', 'Enter a user name (up to 100 characters).');
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    um_flash('error', 'Enter a valid e-mail address.');
                } elseif (strlen($pass) < 8) {
                    um_flash('error', 'The password must be at least 8 characters.');
                } elseif (!isset(RBAC_ROLES[$role])) {
                    um_flash('error', 'Choose a role.');
                } elseif (um_q($conn, "SELECT id FROM admins WHERE email=? LIMIT 1", 's', [$email])) {
                    um_flash('error', 'This e-mail already has an account.');
                } else {
                    um_q($conn, "INSERT INTO admins (username, email, password, role) VALUES (?,?,?,?)", 'ssss',
                         [$username, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
                    um_flash('success', 'User created. They can log in now (they will be invited to set up 2-step verification).');
                }
            } elseif ($act === 'role') {
                $role = (string) ($_POST['role'] ?? '');
                $cur  = um_q($conn, "SELECT role FROM admins WHERE id=? LIMIT 1", 'i', [$id]);
                if (!$cur || !isset(RBAC_ROLES[$role])) {
                    um_flash('error', 'Invalid request.');
                } elseif ($id === $me && $role !== 'admin') {
                    um_flash('error', 'You cannot remove your own Administrator role.');
                } elseif ($cur[0]['role'] === 'admin' && $role !== 'admin' && au_admin_count($conn) <= 1) {
                    um_flash('error', 'At least one Administrator must remain.');
                } else {
                    um_q($conn, "UPDATE admins SET role=? WHERE id=?", 'si', [$role, $id]);
                    um_flash('success', 'Role updated.');
                }
            } elseif ($act === 'password') {
                $pass = (string) ($_POST['password'] ?? '');
                if (strlen($pass) < 8) {
                    um_flash('error', 'The new password must be at least 8 characters.');
                } elseif (!um_q($conn, "SELECT id FROM admins WHERE id=? LIMIT 1", 'i', [$id])) {
                    um_flash('error', 'User not found.');
                } else {
                    um_q($conn, "UPDATE admins SET password=? WHERE id=?", 'si', [password_hash($pass, PASSWORD_DEFAULT), $id]);
                    um_flash('success', 'Password changed.');
                }
            } elseif ($act === 'delete') {
                $cur = um_q($conn, "SELECT role FROM admins WHERE id=? LIMIT 1", 'i', [$id]);
                if (!$cur) {
                    um_flash('error', 'User not found.');
                } elseif ($id === $me) {
                    um_flash('error', 'You cannot delete your own account.');
                } elseif ($cur[0]['role'] === 'admin' && au_admin_count($conn) <= 1) {
                    um_flash('error', 'At least one Administrator must remain.');
                } else {
                    um_q($conn, "DELETE FROM admins WHERE id=?", 'i', [$id]);
                    um_flash('success', 'User deleted.');
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[admin-users] ' . $e->getMessage());
        um_flash('error', 'Something went wrong. Please try again.');
    }
    um_redirect('admin-users.php');
}

$users = um_q($conn, "SELECT id, username, email, role, totp_enabled, created_at FROM admins ORDER BY id");

$umTitle = 'Admin users & roles';
$umIcon  = 'fa-users-gear';
$umSub   = 'Give each staff member only the pages they need: Admission Officer, Finance Staff, Department Staff or Faculty / Teacher.';
include __DIR__ . '/partials/um-top.php';
?>
<div class="um-card">
  <h2>Add a user</h2>
  <form method="post" action="admin-users.php" autocomplete="off">
    <?= um_csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="um-grid">
      <div>
        <label for="auName">User name</label>
        <input id="auName" type="text" name="username" maxlength="100" required>
      </div>
      <div>
        <label for="auMail">E-mail</label>
        <input id="auMail" type="email" name="email" required>
      </div>
      <div>
        <label for="auPass">Password (min 8)</label>
        <input id="auPass" type="password" name="password" minlength="8" autocomplete="new-password" required>
      </div>
      <div>
        <label for="auRole">Role</label>
        <select id="auRole" name="role" required>
          <?php foreach (RBAC_ROLES as $k => $label): ?>
            <option value="<?= um_e($k) ?>"><?= um_e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <button type="submit" class="um-btn"><i class="fa-solid fa-user-plus"></i> Create user</button>
      </div>
    </div>
  </form>
</div>

<div class="um-table-wrap">
  <table>
    <thead>
      <tr>
        <th>User</th>
        <th>Role</th>
        <th>2-step</th>
        <th>Created</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td>
            <b><?= um_e($u['username']) ?></b><?= (int) $u['id'] === $me ? ' <span class="um-pill ok">you</span>' : '' ?><br>
            <span style="color:#5d6677"><?= um_e($u['email']) ?></span>
          </td>
          <td>
            <form method="post" action="admin-users.php" class="um-actions">
              <?= um_csrf_field() ?>
              <input type="hidden" name="action" value="role">
              <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <select name="role" style="height:34px;width:auto" aria-label="Role">
                <?php foreach (RBAC_ROLES as $k => $label): ?>
                  <option value="<?= um_e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= um_e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="um-btn ghost sm" type="submit">Save</button>
            </form>
          </td>
          <td><?= !empty($u['totp_enabled']) ? '<span class="um-pill ok">On</span>' : '<span class="um-pill">Off</span>' ?></td>
          <td><?= um_e(date('d M Y', strtotime($u['created_at']))) ?></td>
          <td>
            <div class="um-actions">
              <form method="post" action="admin-users.php" onsubmit="var p=prompt('New password (min 8 characters):'); if(!p||p.length<8){alert('Password not changed.');return false;} this.password.value=p; return true;">
                <?= um_csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <input type="hidden" name="password" value="">
                <button class="um-btn ghost sm" type="submit"><i class="fa-solid fa-key"></i> New password</button>
              </form>
              <?php if ((int) $u['id'] !== $me): ?>
                <form method="post" action="admin-users.php" onsubmit="return confirm('Delete this user?');">
                  <?= um_csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="um-btn danger sm" type="submit"><i class="fa-solid fa-trash"></i> Delete</button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<p class="um-note">Existing accounts keep the Administrator role. Administrators can open every page; the other roles only see the pages listed for them in the sidebar.</p>

<?php include __DIR__ . '/partials/um-bottom.php'; ?>