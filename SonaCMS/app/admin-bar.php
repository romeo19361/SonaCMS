<?php
// /SonaCMS/app/admin-bar.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// The admin bar shown at the top of every admin screen (3.5): logo and screen
// title, who's logged in and a Log out button on the right, then a row of
// section buttons with the current one highlighted. One bar everywhere, so
// any section is one click from any other.

if (!function_exists('sonaFeature')) {
    require_once __DIR__ . '/paths.php';
    require_once __DIR__ . '/functions.php';
}

/**
 * Print the admin bar.
 *
 * @param string $current Section key of this screen: pages, authors, menus,
 *                        files, users, activity, backup ('' for none).
 * @param string $title   Screen title shown beside the logo (plain text).
 * @param string $extra   Optional extra HTML for the section row (already
 *                        escaped), e.g. a "← All menus" link.
 */
function sonaAdminBar(string $current, string $title, string $extra = ''): void
{
    $kitchen = function_exists('isMenusUser') && isMenusUser();
    $home = $kitchen ? 'menus.php' : 'admin.php';

    $sections = [];
    if (!$kitchen) {
        $sections[] = ['pages', 'admin.php', 'Pages'];
        $sections[] = ['authors', 'authors.php', 'Authors'];
        if (sonaFeature('menus')) {
            $sections[] = ['menus', 'menus.php', 'Menus'];
        }
        $sections[] = ['files', 'files.php', 'Files'];
        // Everyone except kitchen logins sees Activity (3.8); editors see
        // content changes only.
        $sections[] = ['activity', 'activity-log.php', 'Activity'];
    }
    $managerSections = (!$kitchen && isManager()) ? [
        ['users', 'users-admin.php', 'Users'],
        ['backup', 'backup.php', 'Backup'],
    ] : [];

    $link = function (array $s) use ($current): string {
        [$key, $href, $label] = $s;
        $on = $key === $current;
        return '<a class="sona-nav-btn' . ($on ? ' is-current' : '') . '" href="' . $href . '"'
            . ($on ? ' aria-current="page"' : '') . '>' . htmlspecialchars($label) . '</a>';
    };
    ?>
    <div class="sona-top-bar">
        <div class="sona-top-bar__row">
            <div class="sona-top-bar__brand">
                <a href="<?php echo $home; ?>" class="sona-brand-link"><img src="images/SonaCMS.svg" alt="SonaCMS" class="sona-brand-logo"></a>
                <h2><?php echo htmlspecialchars($title); ?></h2>
            </div>
            <div class="sona-top-bar__account">
                <span class="sona-whoami"><?php echo htmlspecialchars(currentUserName()); ?> <span class="sona-whoami__role">· <?php echo htmlspecialchars(currentRoleLabel()); ?></span></span>
                <a class="sona-btn sona-btn--logout" href="logout.php">Log out</a>
            </div>
        </div>
        <?php if ($sections || $managerSections || $extra !== ''): ?>
        <nav class="sona-nav" aria-label="Admin sections">
            <?php if ($sections): ?>
                <div class="sona-nav__group"><?php echo implode('', array_map($link, $sections)); ?></div>
            <?php endif; ?>
            <?php if ($managerSections): ?>
                <div class="sona-nav__group sona-nav__group--manager"><?php echo implode('', array_map($link, $managerSections)); ?></div>
            <?php endif; ?>
            <?php if ($extra !== ''): ?>
                <div class="sona-nav__group sona-nav__extra"><?php echo $extra; ?></div>
            <?php endif; ?>
            <?php if (!$kitchen): ?>
                <a class="sona-btn sona-nav__new" href="editor.php">+ New Page</a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>
    </div>
    <script>
    // Keep-alive (3.7): while someone is using this screen, tell the server
    // every 5 minutes so the idle timeout doesn't log them out mid-edit.
    // No activity, no ping, so an unattended screen still times out.
    (function () {
        var active = false;
        ['keydown', 'pointerdown', 'scroll', 'input'].forEach(function (ev) {
            window.addEventListener(ev, function () { active = true; }, { passive: true, capture: true });
        });
        setInterval(function () {
            if (!active) return;
            active = false;
            fetch('ping.php', { credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
        }, 300000);
    })();
    </script>
    <?php
}
