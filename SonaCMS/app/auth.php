<?php
// /SonaCMS/app/auth.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

// User/role helpers available on every admin page (currentRole(), isManager(),
// requireManager(), etc). paths.php provides CONTENT_DIR used by users.php.
require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/security.php';

// Hardened session cookie (HttpOnly, SameSite=Lax, Secure on HTTPS) — 3.7.
sonaStartSession();

// Apply the site's configured timezone so all admin-side dates (activity log,
// edit markers, publish dates) use local time, not the server default. Done
// inline (not via functions.php) so auth.php stays lightweight and doesn't
// double-include functions.php, which admin pages require themselves.
$__cfg = sonaConfig();
$__tz  = $__cfg['timezone'] ?? 'UTC';
if (!is_string($__tz) || !in_array($__tz, timezone_identifiers_list(), true)) {
    $__tz = 'UTC';
}
date_default_timezone_set($__tz);

// Generate a CSRF token if it doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$__loggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
// Idle timeout (3.7): 'session_idle_hours' in config.php, default 2 hours.
$__timedOut = $__loggedIn && sonaSessionIdleExpired();

if (!$__loggedIn || $__timedOut) {
    // Redirect relative to the script's own location, not a hardcoded path,
    // so this works regardless of install directory.
    $loginPath = dirname(dirname($_SERVER['SCRIPT_NAME'])) . '/index.php' . ($__timedOut ? '?timeout=1' : '');
    header('Location: ' . $loginPath);
    exit;
}

// Menus (kitchen) logins may use the Menus screen and nothing else. Enforced
// HERE, centrally, because every admin screen and endpoint includes auth.php —
// hiding links is not the protection. A page request is sent to the Menus
// screen; anything else (uploads, saves, deletes) is refused outright.
if (currentRole() === SONA_ROLE_MENUS) {
    $__script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (!in_array($__script, ['menus.php', 'logout.php', 'ping.php'], true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            header('Location: ' . dirname($_SERVER['SCRIPT_NAME']) . '/menus.php');
        } else {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not allowed for this login.';
        }
        exit;
    }
}
