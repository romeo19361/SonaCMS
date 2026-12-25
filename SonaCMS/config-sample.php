<?php
// /SonaCMS/config-sample.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// ┌─────────────────────────────────────────────────────────────────────────┐
// │  SETUP: Rename this file to  config.php  and fill in your own values.    │
// │  SonaCMS reads config.php — this sample file is never used directly.     │
// │  Shipping a *sample* means an upgrade can never overwrite the real       │
// │  config.php you create here.                                             │
// └─────────────────────────────────────────────────────────────────────────┘
//
// This is the ONLY file you need to edit to get SonaCMS running.

return [

    // ── Site URL ─────────────────────────────────────────────────────────
    // Your site's canonical address, with NO trailing slash. Used for
    // canonical URLs, the sitemap, and social share images so search engines
    // always attribute your content to the correct domain.
    'site_url'            => 'https://www.example.com',

    // ── Timezone ─────────────────────────────────────────────────────────
    // Your site's local timezone, used for all dates (activity log, publish
    // dates, etc.). Use a PHP timezone identifier — e.g. 'Australia/Sydney',
    // 'Europe/London', 'America/New_York'. Full list:
    // https://www.php.net/manual/en/timezones.php
    // Defaults to 'UTC' if omitted or invalid.
    'timezone'            => 'Australia/Sydney',

    // ── Developer login ──────────────────────────────────────────────────
    // The login at /SonaCMS/ for whoever builds and looks after the site.
    // This account is the "Developer": it can do everything (including Embed
    // HTML blocks and creating Managers), and it can't be changed or removed
    // from inside the CMS, so it's always the way back in. Site owners get a
    // Manager account on the Users screen instead (3.8).
    'admin_username'      => 'admin',
    'admin_email'         => 'you@example.com',

    // The admin password is stored as a HASH, never as plain text. Generate
    // your own by running this on any machine with PHP (then delete the file):
    //
    //     <?php echo password_hash('your-chosen-password', PASSWORD_DEFAULT);
    //
    // Paste the resulting string (it starts with $2y$...) below.
    'admin_password_hash' => 'REPLACE_WITH_YOUR_PASSWORD_HASH',

    // ── Login security (3.7) ─────────────────────────────────────────────
    // Login attempts are always limited: 5 wrong passwords in 15 minutes
    // locks that account for 15 minutes (doubling for repeat lockouts). The
    // developer or a Manager can clear lockouts on the Users screen. If you're
    // locked out, delete assets/content/security/attempts.json on the server.
    //
    // Login codes by email: after the password, everyone enters a 6-digit code
    // emailed to them. Needs working email (see "Email sending" below).
    // BEFORE turning this on, log in and use "Send a test code to me" on the
    // Users screen. If codes ever stop arriving, set this back to false here.
    'two_factor'               => false,   // 'email' to turn on
    'two_factor_remember_days' => 30,      // "Trust this device" tick box lasts this long; 0 = don't offer it

    // Log out after this many hours with no activity (default 2).
    'session_idle_hours'       => 2,

    // Only if the site sits behind a proxy or load balancer that sets
    // X-Forwarded-For / X-Forwarded-Proto. Leave false otherwise: trusting
    // those headers on a normal host lets anyone fake their IP.
    // 'trusted_proxy'         => false,

    // ── Form email ───────────────────────────────────────────────────────
    // Where contact-form submissions are sent. Leave blank to use admin_email.
    'form_recipient'      => '',

    // ── Email sending ────────────────────────────────────────────────────
    // Leave 'smtp_host' as 'mail.example.com' (the default) to use PHP's
    // built-in mail() function. This works on some hosts but is often
    // unreliable (messages may be marked as spam or vanish silently).
    //
    // For dependable delivery, use an SMTP provider (e.g. SMTP2GO) and fill in
    // the values below. As soon as 'smtp_host' is set to anything other than
    // 'mail.example.com', SonaCMS automatically sends via SMTP instead.
    //
    // Example for SMTP2GO:
    //   'smtp_host' => 'mail.smtp2go.com',
    //   'smtp_port' => 587,
    'smtp_host'           => 'mail.example.com',
    'smtp_port'           => 587,
    'smtp_user'           => 'user@example.com',
    'smtp_pass'           => 'your-smtp-password',
    'smtp_from'           => 'noreply@example.com',   // From address for SMTP sends
    'smtp_from_name'      => 'Your Website',           // From name shown to recipients

    // ─── Form spam protection ────────────────────────────────────────────
    // When true, form submissions must carry a valid, freshly minted token.
    // This stops bots that POST straight to the handler without ever loading
    // the form (the spam the honeypot can't catch).
    //
    // On by default. Forms added with the editor's Form block get the token
    // automatically. If you have a hand-coded form that posts to
    // /inc/formHandler.php some other way, test it: if its submissions don't
    // arrive, set this to false (or add the token to that form).
    'form_protection' => true,

    // Optional: a dedicated signing key. If omitted, a stable key is derived
    // automatically from existing config (zero-touch) — most sites can leave
    // this out. Set it only to rotate the form key independently; use a long
    // random string.
    // 'form_secret' => 'change-me-to-a-long-random-string',

    // Optional: drop any form submission containing one of these terms
    // (case-insensitive, checked across every field). Useful against a spam
    // campaign with a stable give-away value. Keep terms distinctive to avoid
    // catching real messages.
    // 'form_blocklist' => ['robertrip'],

    // Optional: drop any form submission containing a link (http://, https://,
    // www., or HTML/forum link code), checked across every field. Email
    // addresses and phone numbers are still allowed. Contact-form spam nearly
    // always carries a link; genuine enquiries rarely need one.
    // 'form_block_links' => true,

    // Optional: who your editors contact for help. Shown on the login screen
    // and above the licence line at the foot of every admin screen as
    // "Need help? Tecky Care · 0491 067 363 · info@tecky.au". The phone is
    // tap-to-call, the email opens a new message. Any part can be left out;
    // with none set, nothing shows. Admin screens only, never the public site.
    // 'support' => [
    //     'name'  => 'Tecky Care',
    //     'phone' => '+61491067363',
    //     'email' => 'info@tecky.au',
    // ],

    // Optional features. Each is OFF unless switched on here, so sites that
    // don't need one never see it. Switching one off hides it everywhere but
    // keeps its data, so switching it back on restores everything.
    //   menus — restaurant/café/club menus: the Menus screen, the Menu block
    //           and the Menus (kitchen) login role.
    'features' => [
        'menus' => false,
    ],

    // Optional: currency for Menu block prices. The symbol is shown on the
    // page ($29); the code is used in the search-engine data. Default: $ / AUD.
    // 'menu_currency'      => '$',
    // 'menu_currency_code' => 'AUD',
];