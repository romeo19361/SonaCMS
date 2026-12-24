<?php
// /public_html/SonaCMS/index.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Login screen. Step 1: email + password. Step 2 (only when config.php has
// 'two_factor' => 'email'): a 6-digit code emailed to the user.
//
// Security (3.7): rate limiting with lockouts, a CSRF token on both forms,
// hardened session cookie, and every outcome written to the activity log.
// See app/security.php for the rules and how to recover from a lockout.

// Error handling as per constraints
error_reporting(E_ALL);
ini_set('display_errors', '0'); // never show PHP errors on the public login page (3.7)

// Absolute pathing for configuration
$config = require __DIR__ . '/config.php';

// User helpers (two-tier login: config manager + JSON editors). users.php
// requires paths.php itself (via require_once), so we don't include it
// separately here — doing so would redeclare its functions.
require __DIR__ . '/app/users.php';
require_once __DIR__ . '/app/functions.php'; // support line (3.6)
require_once __DIR__ . '/app/security.php';  // login security (3.7)
require_once __DIR__ . '/app/activity.php';

sonaStartSession();

// If already logged in, redirect to admin
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    // Kitchen (Menus) logins go straight to the only screen they can use.
    header('Location: ' . (($_SESSION['role'] ?? '') === SONA_ROLE_MENUS ? 'app/menus.php' : 'app/admin.php'));
    exit;
}

$error   = null;
$notice  = null;
$ip = sonaClientIp();

/** Write a login event to the activity log under the person it concerns. */
$logLogin = static function (string $action, string $email, string $role = '', string $name = ''): void {
    $email = substr($email, 0, 254);
    logActivity($action, 'login', [
        'user'  => $name !== '' ? $name : ($email !== '' ? $email : 'unknown'),
        'email' => $email,
        'role'  => $role,
    ]);
};

/** Finish the login: real session, clear failures, log it, go to the admin. */
$completeLogin = static function (array $identity, string $how = '') use ($logLogin): void {
    session_regenerate_id(true);
    unset($_SESSION['pending_2fa'], $_SESSION['login_csrf']);
    $_SESSION['logged_in']     = true;
    $_SESSION['user_email']    = $identity['email'];
    $_SESSION['user_name']     = $identity['name'];
    $_SESSION['role']          = $identity['role'];   // 'manager' | 'editor' | 'menus'
    $_SESSION['last_activity'] = time();
    sonaThrottleSuccess($identity['email']);
    $logLogin($how !== '' ? 'logged in (' . $how . ')' : 'logged in', $identity['email'], $identity['role'], $identity['name']);
    header('Location: ' . ($identity['role'] === SONA_ROLE_MENUS ? 'app/menus.php' : 'app/admin.php'));
    exit;
};

// Pending code step (password already accepted). Expires after 15 minutes.
$pending = $_SESSION['pending_2fa'] ?? null;
if ($pending && (time() - (int) ($pending['created'] ?? 0) > SONA_PENDING_TTL || !sonaTwoFactorOn())) {
    unset($_SESSION['pending_2fa']);
    $pending = null;
    $notice = 'Please log in again.';
}

if (isset($_GET['restart'])) {
    unset($_SESSION['pending_2fa']);
    $pending = null;
}
if (isset($_GET['timeout'])) {
    $notice = 'You were logged out after a period of no activity. Please log in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = (string) ($_POST['step'] ?? 'password');

    if (!sonaLoginCsrfValid()) {
        $error = 'Your session expired. Please try again.';

    } elseif ($step === 'password') {
        $email = strtolower(trim((string) filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL)));
        $password = (string) ($_POST['password'] ?? '');

        $wait = sonaThrottleWait($email, $ip);
        if ($wait > 0) {
            $error = 'Too many attempts. Please wait ' . sonaWaitText($wait) . ' and try again.';
        } else {
            // Verify against BOTH tiers: config manager first, then JSON editors.
            $identity = verifyLogin($email, $password);

            // A Menus (kitchen) login is only any use when the Menus feature is on.
            if ($identity !== null && $identity['role'] === SONA_ROLE_MENUS && empty($config['features']['menus'])) {
                $identity = null;
                $error = 'Menus is not turned on for this site.';
            } elseif ($identity === null) {
                $error = 'Invalid email or password. Please try again.';
                $locked = sonaThrottleFail($email, $ip);
                $logLogin('login failed', $email);
                if ($locked > 0) {
                    $logLogin('login locked (' . sonaWaitText($locked) . ')', $email);
                    $error = 'Too many attempts. Please wait ' . sonaWaitText($locked) . ' and try again.';
                }
            }

            if ($identity !== null) {
                if (!sonaTwoFactorOn()) {
                    $completeLogin($identity);
                }
                if (sonaIsTrustedDevice($identity['email'])) {
                    $completeLogin($identity, 'trusted device');
                }
                // Send a code and move to step 2.
                $issued = sonaCodeIssue($identity['email']);
                if (isset($issued['wait'])) {
                    // A code was sent very recently: reuse the step, don't send another.
                    $sent = [true, ''];
                    $notice = 'We recently emailed you a code. Use that one, or wait '
                        . sonaWaitText((int) $issued['wait']) . ' to ask for a new one.';
                } else {
                    $sent = sonaSendLoginCode($identity['email'], $issued['code']);
                }
                if ($sent[0]) {
                    session_regenerate_id(true);
                    $_SESSION['pending_2fa'] = [
                        'email'   => $identity['email'],
                        'name'    => $identity['name'],
                        'role'    => $identity['role'],
                        'created' => time(),
                    ];
                    $pending = $_SESSION['pending_2fa'];
                    if (!isset($issued['wait'])) {
                        $logLogin('login code sent', $identity['email'], $identity['role'], $identity['name']);
                    }
                } else {
                    $logLogin('login code not sent: ' . $sent[1], $identity['email'], $identity['role'], $identity['name']);
                    $error = "We couldn't send your login code, so you can't log in right now.";
                }
            }
        }

    } elseif ($step === 'code' && $pending) {
        $email = (string) $pending['email'];
        $wait  = sonaThrottleWait($email, $ip);
        if ($wait > 0) {
            unset($_SESSION['pending_2fa']);
            $pending = null;
            $error = 'Too many attempts. Please wait ' . sonaWaitText($wait) . ' and try again.';
        } else {
            $left = null;
            $result = sonaCodeCheck($email, (string) ($_POST['code'] ?? ''), $left);
            if ($result === 'ok') {
                $identity = ['email' => $email, 'name' => $pending['name'], 'role' => $pending['role']];
                if (!empty($_POST['trust']) && sonaTrustDays() > 0) {
                    sonaTrustDevice($email);
                }
                $completeLogin($identity, 'code');
            } elseif ($result === 'wrong') {
                $logLogin('login code wrong', $email, $pending['role'], $pending['name']);
                $error = "That code isn't right. " . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.';
            } else {
                // 'locked' (too many wrong codes) counts as one failed login.
                if ($result === 'locked') {
                    $locked = sonaThrottleFail($email, $ip);
                    $logLogin('login code failed (too many wrong codes)', $email, $pending['role'], $pending['name']);
                    if ($locked > 0) {
                        $logLogin('login locked (' . sonaWaitText($locked) . ')', $email, $pending['role'], $pending['name']);
                    }
                    $error = 'Too many wrong codes. Please log in again.';
                } else {
                    $error = 'That code has expired. Please log in again.';
                }
                unset($_SESSION['pending_2fa']);
                $pending = null;
            }
        }

    } elseif ($step === 'resend' && $pending) {
        $issued = sonaCodeIssue((string) $pending['email']);
        if (isset($issued['wait'])) {
            $error = 'Please wait ' . ((int) $issued['wait'] < 120 ? (int) $issued['wait'] . ' seconds' : sonaWaitText((int) $issued['wait']))
                . ' before asking for another code.';
        } else {
            $sent = sonaSendLoginCode((string) $pending['email'], $issued['code']);
            if ($sent[0]) {
                $logLogin('login code sent', $pending['email'], $pending['role'], $pending['name']);
                $notice = 'We sent you a new code. Only the newest code works.';
            } else {
                $logLogin('login code not sent: ' . $sent[1], $pending['email'], $pending['role'], $pending['name']);
                $error = "We couldn't send a new code.";
            }
        }
    } else {
        $error = 'Please log in again.';
    }
}

$csrf = htmlspecialchars(sonaLoginCsrf());
$self = htmlspecialchars($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Login | CMS</title>
    <link rel="stylesheet" href="app/css/styles.css">
</head>
<body class="sona-admin">
<div class="sona-wrap sona-wrap--narrow">

    <div class="sona-login-brand">
        <img src="app/images/SonaCMS.svg" alt="SonaCMS" class="sona-login-logo">
    </div>

    <?php if ($error): ?>
        <p class="sona-error" role="alert"><?php echo htmlspecialchars($error); ?></p>
    <?php elseif ($notice): ?>
        <p class="sona-message"><?php echo htmlspecialchars($notice); ?></p>
    <?php endif; ?>

    <?php if ($pending): ?>
        <form method="POST" action="<?php echo $self; ?>" class="sona-code-form">
            <input type="hidden" name="login_csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="step" value="code">
            <p class="sona-code-help">
                We emailed a 6-digit code to
                <strong><?php echo htmlspecialchars(sonaMaskEmail((string) $pending['email'])); ?></strong>.
                It expires in 10 minutes.
            </p>
            <label class="sona-code-label" for="sona-code">Login code</label>
            <input class="sona-input sona-code-input" id="sona-code" type="text" name="code"
                   inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code"
                   placeholder="000000" required autofocus>
            <?php if (sonaTrustDays() > 0): ?>
                <label class="sona-code-trust">
                    <input type="checkbox" name="trust" value="1">
                    <span>Trust this device for <?php echo sonaTrustDays(); ?> days
                        <span class="sona-code-trust__note">Don't tick on a shared computer.</span></span>
                </label>
            <?php endif; ?>
            <button class="sona-btn sona-btn--block" type="submit">Log in</button>
        </form>

        <div class="sona-code-links">
            <form method="POST" action="<?php echo $self; ?>">
                <input type="hidden" name="login_csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="step" value="resend">
                <button type="submit" class="sona-linkbtn">Send a new code</button>
            </form>
            <a class="sona-linkbtn" href="<?php echo $self; ?>?restart=1">Start again</a>
        </div>
    <?php else: ?>
        <form method="POST" action="<?php echo $self; ?>">
            <input type="hidden" name="login_csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="step" value="password">
            <input class="sona-input" type="email" name="email" placeholder="Email Address" autocomplete="username" required autofocus>
            <input class="sona-input" type="password" name="password" placeholder="Password" autocomplete="current-password" required>
            <button class="sona-btn sona-btn--block" type="submit">Login</button>
        </form>
    <?php endif; ?>

    <?php echo sonaSupportLine(); ?>

</div>
</body>
</html>
