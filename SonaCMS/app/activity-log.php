<?php
// /SonaCMS/app/activity-log.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Activity log: who changed what, and when.
//   Editors see content changes only. Managers and the developer also see
//   login/security and user-account events, with All / Content / Logins
//   filters (3.8). Menus (kitchen) logins never reach this screen (auth.php).

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/auth.php';        // enforces login; loads users.php + paths.php
require __DIR__ . '/functions.php';   // provides licenseFooterText() used by footer.php
require __DIR__ . '/activity.php';

$fullView = isManager();
$view = $fullView ? (string) ($_GET['view'] ?? 'all') : 'content';
if (!in_array($view, ['all', 'content', 'security'], true)) {
    $view = 'all';
}
$entries = readActivity(200, $view);

/** Human-friendly relative-ish date/time. */
function fmtActivityTime(string $iso): string
{
    $ts = strtotime($iso);
    if ($ts === false) return htmlspecialchars($iso);
    return date('j M Y, g:i a', $ts);
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Activity | SonaCMS</title>
    <link rel="stylesheet" href="css/styles.css">
    <link rel="icon" href="images/favicon.ico" sizes="any">
</head>
<body class="sona-admin">
<div class="sona-wrap sona-wrap--wide">

    <?php require_once __DIR__ . '/admin-bar.php'; sonaAdminBar('activity', 'Activity'); ?>

    <p class="sona-help">
        A record of changes made in the CMS &mdash; who did what, and when. Newest first.
        <?php if ($fullView): ?>Login events (sign-ins, failed logins, lockouts, codes) and user changes are only shown to managers.<?php endif; ?>
    </p>

    <?php if ($fullView): ?>
        <p class="sona-activity-filter">
            <?php foreach (['all' => 'All', 'content' => 'Content', 'security' => 'Logins &amp; users'] as $k => $label): ?>
                <a class="sona-nav-btn<?php echo $view === $k ? ' is-current' : ''; ?>" href="?view=<?php echo $k; ?>"<?php echo $view === $k ? ' aria-current="page"' : ''; ?>><?php echo $label; ?></a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>

    <table class="sona-table">
        <thead>
        <tr>
            <th>When</th>
            <th>Who</th>
            <th>Action</th>
            <th>Item</th>
        </tr>
        </thead>
        <tbody>
        <?php if (empty($entries)): ?>
            <tr><td colspan="4">No activity recorded yet.</td></tr>
        <?php else: ?>
            <?php foreach ($entries as $e): ?>
                <tr>
                    <td><?php echo fmtActivityTime($e['time'] ?? ''); ?></td>
                    <td>
                        <?php echo htmlspecialchars($e['user'] ?? 'unknown'); ?>
                        <?php if (!empty($e['role'])): ?>
                            <span class="sona-role-tag"><?php echo htmlspecialchars($e['role']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php
                        $action = $e['action'] ?? '';
                        $bad = $action === 'deleted' || str_starts_with($action, 'login failed')
                            || str_starts_with($action, 'login locked') || str_starts_with($action, 'login code wrong')
                            || str_starts_with($action, 'login code failed') || str_contains($action, 'not sent');
                        $cls = $bad ? 'sona-act--del'
                            : (($action === 'created' || str_starts_with($action, 'logged in')) ? 'sona-act--new' : 'sona-act--upd');
                        ?>
                        <span class="sona-act <?php echo $cls; ?>"><?php echo htmlspecialchars($action); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars($e['target'] ?? ''); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

</div>

<?php require __DIR__ . '/footer.php'; ?>

</body>
</html>