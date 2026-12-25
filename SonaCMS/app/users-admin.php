<?php
// /SonaCMS/app/users-admin.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Manager-only screen to manage EDITOR accounts (stored in users.json).
// The site MANAGER account itself lives in config.php and is NOT editable here
// (it's the break-glass super-user). Editors added here can log in and edit
// pages, but cannot reach this screen or the activity log.

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/auth.php';        // enforces login; loads users.php + paths.php
require __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/activity.php';

// Manager and Developer only. Editors are bounced back to the dashboard.
// A Manager can add, reset and remove Editor and Menus logins, and reset
// their own password; only the Developer can create, change or remove
// Managers (3.8). All of this is checked here, not just hidden in the form.
requireManager();

$roleNames = sonaUserRoles();

$message = null;
$error   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check (same pattern as the other admin screens)
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Security check failed. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $email = trim($_POST['email'] ?? '');
            $name  = trim($_POST['name'] ?? '');
            $pass  = $_POST['password'] ?? '';
            $role  = sonaNormaliseRole($_POST['role'] ?? null);
            if ($role === SONA_ROLE_MENUS && !sonaFeature('menus')) {
                $role = SONA_ROLE_EDITOR; // Menus feature off: no Menus logins
            }
            // "Add" also updates an existing account with the same email, so
            // check the role it already has as well as the one requested.
            $existing = findEditorByEmail($email);
            $existingRole = $existing ? sonaNormaliseRole($existing['role'] ?? null) : null;
            if (!canManageRole($role) || ($existingRole !== null && !canManageRole($existingRole))) {
                $error = 'Only the developer can add or change Manager accounts.';
            } else {
                [$ok, $why] = saveEditor($email, $name, $pass, $role);
                if ($ok) {
                    logActivity('saved user ' . strtolower($email) . ' (' . $role . ')', 'users');
                    $message = $roleNames[$role] . ' saved.';
                } else {
                    $error = $why;
                }
            }
        } elseif ($action === 'reset') {
            // Reset an existing editor's password (name kept)
            $email = trim($_POST['email'] ?? '');
            $pass  = $_POST['password'] ?? '';
            $existing = findEditorByEmail($email);
            $isSelf = $existing && strtolower($existing['email']) === strtolower(currentUserEmail());
            if (!$existing) {
                $error = "No such user.";
            } elseif (!$isSelf && !canManageRole(sonaNormaliseRole($existing['role'] ?? null))) {
                $error = 'Only the developer can reset a Manager\'s password.';
            } else {
                [$ok, $why] = saveEditor($email, $existing['name'] ?? $email, $pass);
                if ($ok) {
                    sonaForgetDevices($email); // a new password also forgets trusted devices
                }
                $message = $ok ? "Password updated." : null;
                $error   = $ok ? null : $why;
            }
        } elseif ($action === 'delete') {
            $email = trim($_POST['email'] ?? '');
            $existing = findEditorByEmail($email);
            if (!$existing) {
                $error = "No such user.";
            } elseif (strtolower($existing['email']) === strtolower(currentUserEmail())) {
                $error = "You can't remove your own account.";
            } elseif (!canManageRole(sonaNormaliseRole($existing['role'] ?? null))) {
                $error = 'Only the developer can remove a Manager.';
            } elseif (removeEditor($email)) {
                sonaForgetDevices($email);
                logActivity('removed user ' . strtolower($email), 'users');
                $message = "User removed.";
            } else {
                $error = "Could not remove that user.";
            }
        } elseif ($action === 'clear_lockouts') {
            $n = sonaThrottleClearAll();
            logActivity('cleared login lockouts', 'login', ['count' => $n]);
            $message = $n === 0 ? 'No one was locked out. Failed-attempt counts have been reset.'
                : ($n === 1 ? 'Cleared 1 lockout.' : "Cleared {$n} lockouts.");
        } elseif ($action === 'forget_devices') {
            sonaForgetDevices(null);
            logActivity('forgot all trusted devices', 'login');
            $message = 'All trusted devices forgotten. Everyone will need a login code next time.';
        } elseif ($action === 'test_send') {
            $issued = sonaCodeIssue('test:' . currentUserEmail());
            if (isset($issued['wait'])) {
                $error = 'Please wait ' . sonaWaitText((int) $issued['wait']) . ' before sending another test code.';
            } else {
                [$sent, $why] = sonaSendLoginCode(currentUserEmail(), $issued['code'], true);
                if ($sent) {
                    $_SESSION['twofa_test_pending'] = true;
                    $message = 'Test code sent to ' . currentUserEmail() . '. Enter it below.';
                } else {
                    logActivity('test login code not sent: ' . $why, 'login');
                    $error = "The test email couldn't be sent. Check the email (SMTP) settings in config.php before turning on login codes.";
                }
            }
        } elseif ($action === 'test_verify') {
            $left = null;
            $r = sonaCodeCheck('test:' . currentUserEmail(), (string) ($_POST['code'] ?? ''), $left);
            if ($r === 'ok') {
                unset($_SESSION['twofa_test_pending']);
                sonaMarkTwoFactorTested();
                logActivity('tested login code email', 'login');
                $message = 'Email works. Login codes are safe to use on this site.';
            } elseif ($r === 'wrong') {
                $error = "That code isn't right. {$left} " . ($left === 1 ? 'try' : 'tries') . ' left.';
            } else {
                unset($_SESSION['twofa_test_pending']);
                $error = 'That test code has expired or had too many wrong tries. Send a new one.';
            }
        }
    }
}

$twofaOn     = sonaTwoFactorOn();
$twofaTested = sonaTwoFactorTested();
$testPending = !empty($_SESSION['twofa_test_pending']);
$editors = loadEditors();
$csrf = htmlspecialchars($_SESSION['csrf_token']);
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Users | SonaCMS</title>
    <link rel="stylesheet" href="css/styles.css">
    <link rel="icon" href="images/favicon.ico" sizes="any">
</head>
<body class="sona-admin">
<div class="sona-wrap sona-wrap--wide">

    <?php require_once __DIR__ . '/admin-bar.php'; sonaAdminBar('users', 'Users'); ?>

    <?php if ($message): ?>
        <p class="sona-message"><?php echo htmlspecialchars($message); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="sona-error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <p class="sona-help">
        <strong>Managers</strong> can do everything here except add or change other
        Managers, and can download backups. <strong>Editors</strong> edit pages and
        see the history of content changes. <strong>Menus</strong> logins (for kitchen
        staff, when the Menus feature is on) can only edit menus.
        <?php if (!isDeveloper()): ?>New Managers are added by your developer.<?php endif; ?>
    </p>

    <h3>Add a user</h3>
    <form method="POST" class="sona-form-inline">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
        <input class="sona-input" type="text"  name="name"     placeholder="Full name" required>
        <input class="sona-input" type="email" name="email"    placeholder="Email address" autocomplete="off" required>
        <input class="sona-input" type="password" name="password" placeholder="Password (min 8 chars)" autocomplete="new-password" required>
        <select class="sona-input" name="role" aria-label="Role">
            <?php foreach ($roleNames as $roleKey => $roleName):
                if ($roleKey === SONA_ROLE_MENUS && !sonaFeature('menus')) continue;
                if (!canManageRole($roleKey)) continue; ?>
                <option value="<?php echo htmlspecialchars($roleKey); ?>"<?php echo $roleKey === SONA_ROLE_EDITOR ? ' selected' : ''; ?>><?php echo htmlspecialchars($roleName); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="sona-btn">Add user</button>
    </form>

    <h3>Users</h3>
    <table class="sona-table">
        <thead>
        <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Role</th>
            <th>Added</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <tr class="sona-user-dev">
            <td><?php echo htmlspecialchars((string) (sonaConfig()['admin_username'] ?? 'Developer')); ?></td>
            <td><?php echo isDeveloper() ? htmlspecialchars((string) (sonaConfig()['admin_email'] ?? '')) : '&mdash;'; ?></td>
            <td>Developer</td>
            <td></td>
            <td class="sona-hint">Set in <code>config.php</code></td>
        </tr>
        <?php if (empty($editors)): ?>
            <tr><td colspan="5">No other users yet. Add one above.</td></tr>
        <?php else: ?>
            <?php foreach ($editors as $ed):
                $edRole = sonaNormaliseRole($ed['role'] ?? null);
                $edSelf = strtolower($ed['email'] ?? '') === strtolower(currentUserEmail());
                $canEdit = canManageRole($edRole); ?>
                <tr>
                    <td><?php echo htmlspecialchars($ed['name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($ed['email'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($roleNames[$edRole]); ?><?php echo $edSelf ? ' (you)' : ''; ?></td>
                    <td><?php echo htmlspecialchars(!empty($ed['created']) ? date('j M Y', strtotime($ed['created'])) : ''); ?></td>
                    <td class="sona-actions sona-users-actions">
                        <?php if (!$canEdit && !$edSelf): ?>
                            <span class="sona-hint">Changed by your developer</span>
                        <?php else: ?>
                        <!-- Reset password (inline) -->
                        <form method="POST" class="sona-inline-reset" onsubmit="return confirm('Set a new password for this user?');">
                            <input type="hidden" name="action" value="reset">
                            <input type="hidden" name="email" value="<?php echo htmlspecialchars($ed['email']); ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                            <input class="sona-input sona-input--sm" type="password" name="password" placeholder="New password" autocomplete="new-password" required>
                            <button type="submit" class="sona-btn">Reset</button>
                        </form>
                        <?php if ($canEdit && !$edSelf): ?>
                        <!-- Remove -->
                        <form method="POST" onsubmit="return confirm('Remove this user? They will no longer be able to log in. Their pages stay.');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="email" value="<?php echo htmlspecialchars($ed['email']); ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                            <button type="submit" class="sona-btn sona-btn--danger">Remove</button>
                        </form>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <h3>Login security</h3>
    <?php if ($twofaOn && !$twofaTested): ?>
        <p class="sona-error">
            <strong>Login codes are switched on, but email hasn't been tested on this site.</strong>
            If email isn't working, nobody can log in. Send yourself a test code below.
            If you're ever locked out, set <code>'two_factor' =&gt; false</code> in <code>config.php</code>.
        </p>
    <?php endif; ?>
    <ul class="sona-security-list">
        <li><strong>Login attempts are limited.</strong> 5 wrong passwords in 15 minutes locks that
            account for 15 minutes, doubling for repeat lockouts. Failed logins and lockouts show in
            the activity log.</li>
        <li><strong>Login codes by email:</strong>
            <?php if ($twofaOn): ?>
                <span class="sona-2fa-state sona-2fa-state--on">On</span>. After their password, everyone enters a 6-digit code sent to their email.
            <?php else: ?>
                <span class="sona-2fa-state">Off</span>. To turn on, add <code>'two_factor' =&gt; 'email'</code> to
                <code>config.php</code>, after sending yourself a test code below.
            <?php endif; ?>
            <?php if ($twofaTested): ?><span class="sona-security-ok">Email tested ✓</span><?php endif; ?>
        </li>
        <li><strong>Idle logout:</strong> after <?php echo htmlspecialchars(sonaWaitText(sonaIdleSeconds())); ?> of no activity
            (<code>'session_idle_hours'</code> in <code>config.php</code>).</li>
    </ul>

    <div class="sona-security-actions">
        <form method="POST" class="sona-form-inline">
            <input type="hidden" name="action" value="test_send">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <button type="submit" class="sona-btn">Send a test code to me</button>
        </form>
        <?php if ($testPending): ?>
            <form method="POST" class="sona-form-inline">
                <input type="hidden" name="action" value="test_verify">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                <input class="sona-input sona-input--sm" type="text" name="code" inputmode="numeric"
                       autocomplete="one-time-code" maxlength="7" placeholder="Test code" required>
                <button type="submit" class="sona-btn">Check code</button>
            </form>
        <?php endif; ?>
        <form method="POST" class="sona-form-inline" onsubmit="return confirm('Unlock everyone who is locked out after too many wrong passwords?');">
            <input type="hidden" name="action" value="clear_lockouts">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <button type="submit" class="sona-btn">Clear login lockouts</button>
        </form>
        <form method="POST" class="sona-form-inline" onsubmit="return confirm('Forget every trusted device? Everyone will need a login code next time.');">
            <input type="hidden" name="action" value="forget_devices">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <button type="submit" class="sona-btn">Forget all trusted devices</button>
        </form>
    </div>

</div>

<?php require __DIR__ . '/footer.php'; ?>

</body>
</html>