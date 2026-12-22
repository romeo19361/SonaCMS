<?php
// /public_html/SonaCMS/index.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

// Error handling as per constraints
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Absolute pathing for configuration
$config = require __DIR__ . '/config.php';

// User helpers (two-tier login: config manager + JSON editors). users.php
// requires paths.php itself (via require_once), so we don't include it
// separately here — doing so would redeclare its functions.
require __DIR__ . '/app/users.php';
require_once __DIR__ . '/app/functions.php'; // support line (3.6)

session_start();

// If already logged in, redirect to admin
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    // Kitchen (Menus) logins go straight to the only screen they can use.
    header('Location: ' . (($_SESSION['role'] ?? '') === SONA_ROLE_MENUS ? 'app/menus.php' : 'app/admin.php'));
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';

    // Verify against BOTH tiers: config manager first, then JSON editors.
    $identity = verifyLogin((string) $email, (string) $password);

    // A Menus (kitchen) login is only any use when the Menus feature is on.
    if ($identity !== null && $identity['role'] === SONA_ROLE_MENUS && empty($config['features']['menus'])) {
        $identity = null;
        $error = 'Menus is not turned on for this site.';
    } elseif ($identity === null) {
        $error = "Invalid email or password. Please try again.";
    }

    if ($identity !== null) {
        session_regenerate_id(true);
        $_SESSION['logged_in'] = true;
        $_SESSION['user_email'] = $identity['email'];
        $_SESSION['user_name']  = $identity['name'];
        $_SESSION['role']       = $identity['role'];   // 'manager' | 'editor' | 'menus'
        header('Location: ' . ($identity['role'] === SONA_ROLE_MENUS ? 'app/menus.php' : 'app/admin.php'));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | CMS</title>
    <link rel="stylesheet" href="app/css/styles.css">
</head>
<body class="sona-admin">
<div class="sona-wrap sona-wrap--narrow">

    <div class="sona-login-brand">
        <img src="app/images/SonaCMS.svg" alt="SonaCMS" class="sona-login-logo">
    </div>

    <?php if ($error): ?>
        <p class="sona-error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
        <input class="sona-input" type="email" name="email" placeholder="Email Address" autocomplete="username" required autofocus>
        <input class="sona-input" type="password" name="password" placeholder="Password" autocomplete="current-password" required>
        <button class="sona-btn sona-btn--block" type="submit">Login</button>
    </form>

    <?php echo sonaSupportLine(); ?>

</div>
</body>
</html>