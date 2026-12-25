<?php
// /SonaCMS/app/activity.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Activity log (2.0). Records who changed what, and when — so the site manager
// has oversight of edits made by editors (and themselves).
//
// LAYER 1 by design: it logs the ACTOR, the ACTION, the TARGET (which page),
// and a TIMESTAMP. It deliberately does NOT diff content ("what exactly
// changed") — that's a much heavier feature with little payoff for the manager,
// who can just look at the page. Keep it simple.
//
// Storage: a flat JSON-lines file (one JSON object per line) under
// assets/content. Append-only, human-greppable, no database — consistent with
// the rest of SonaCMS. Reading is newest-first for display.

require_once __DIR__ . '/paths.php';

/** Absolute path to the activity log file. */
function activityLogPath(): string
{
    return CONTENT_DIR . '/activity.log';
}

/**
 * Append one entry to the activity log. Silent no-op on failure — logging must
 * never block or break an actual save.
 *
 * @param string $action e.g. 'created', 'updated', 'deleted'
 * @param string $target the page/thing affected (title or slug)
 * @param array  $extra  optional extra fields (e.g. ['type' => 'author'])
 */
function logActivity(string $action, string $target, array $extra = []): void
{
    $entry = array_merge([
        'time'   => date('c'),                       // ISO 8601
        'user'   => $_SESSION['user_name'] ?? ($_SESSION['user_email'] ?? 'unknown'),
        'email'  => $_SESSION['user_email'] ?? '',
        'role'   => $_SESSION['role'] ?? '',
        'action' => $action,
        'target' => $target,
    ], $extra);

    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        return;
    }
    // Append with a lock; suppress errors so a logging problem never surfaces
    // to the user mid-save.
    @file_put_contents(activityLogPath(), $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Is this a login/security or user-account entry? Those are for managers and
 * the developer only (3.8). Every login event from 3.7 uses target 'login';
 * user-account changes use target 'users'. Everything else is content.
 */
function sonaIsSecurityEntry(array $e): bool
{
    return in_array((string) ($e['target'] ?? ''), ['login', 'users'], true);
}

/**
 * Read recent activity entries, newest first.
 *
 * @param int    $limit max entries to return (default 200)
 * @param string $only  'all' (default), 'content' (no security entries) or
 *                      'security' (only security entries). Filtering happens
 *                      before the limit, so a flood of failed logins can't push
 *                      content history off an editor's screen.
 * @return array list of entry arrays
 */
function readActivity(int $limit = 200, string $only = 'all'): array
{
    $path = activityLogPath();
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    // Newest first
    $lines = array_reverse($lines);
    $out = [];
    foreach ($lines as $line) {
        $rec = json_decode($line, true);
        if (!is_array($rec)) {
            continue;
        }
        if ($only === 'content' && sonaIsSecurityEntry($rec)) {
            continue;
        }
        if ($only === 'security' && !sonaIsSecurityEntry($rec)) {
            continue;
        }
        $out[] = $rec;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}