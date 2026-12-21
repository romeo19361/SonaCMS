<?php
// /SonaCMS/app/admin.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/auth.php';   // enforces login, starts session, provides csrf_token
require __DIR__ . '/paths.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/activity.php';

$message = null;

// Handle delete action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {

    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Security check failed. Please try again.";
    } else {
        $filename = $_POST['filename'] ?? '';
        if ($filename !== '' && deletePage($filename)) {
            if (function_exists('logActivity')) {
                logActivity('deleted', $filename, ['type' => 'page']);
            }
            $message = "Page deleted.";
        } else {
            $message = "Could not delete that page.";
        }
    }
}

// Flip a page between draft and published from the list (3.5): the status
// badge is a button. Only the status changes; the rest of the page is untouched.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    if (!isset($_POST['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        $message = "Security check failed. Please try again.";
    } else {
        $filename = basename((string) ($_POST['filename'] ?? ''));
        $page = $filename !== '' ? getPage($filename) : null;
        if ($page) {
            $nowPublished = ($page['status'] ?? '') !== 'published';
            $page['status'] = $nowPublished ? 'published' : 'draft';
            $title = ($page['title'] ?? '') !== '' ? $page['title'] : $filename;
            if (savePage($filename, $page)) {
                if (function_exists('logActivity')) {
                    logActivity($nowPublished ? 'published' : 'unpublished', $title, ['type' => 'page', 'slug' => $page['slug'] ?? '']);
                }
                $_SESSION['sona_flash'] = '"' . $title . '" is now ' . ($nowPublished ? 'published.' : 'a draft.');
                header('Location: admin.php#page-' . rawurlencode($filename));
                exit;
            }
            $message = "Could not save that page. Check folder permissions.";
        } else {
            $message = "Page not found.";
        }
    }
}
if ($message === null && isset($_SESSION['sona_flash'])) {
    $message = (string) $_SESSION['sona_flash'];
}
unset($_SESSION['sona_flash']);

$pages = getPageTree();

/**
 * Order the page list for the admin (3.4): a set page order wins; pages left
 * at the default order (99, e.g. most blog posts) sort newest first. Only the
 * admin list is affected; the site's navigation order is unchanged.
 */
function sortAdminPageTree(array $pages): array
{
    usort($pages, function (array $a, array $b): int {
        $byOrder = ((int) ($a['page_order'] ?? 99)) <=> ((int) ($b['page_order'] ?? 99));
        if ($byOrder !== 0) {
            return $byOrder;
        }
        $byDate = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
        return $byDate !== 0 ? $byDate : strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    });
    foreach ($pages as &$p) {
        if (!empty($p['children'])) {
            $p['children'] = sortAdminPageTree($p['children']);
        }
    }
    unset($p);
    return $pages;
}

/**
 * Plain, lower-case text of a page for the page-list search: title, slug,
 * description and the words inside its blocks. Capped so the list stays light.
 */
function adminPageSearchText(array $page): string
{
    $parts = [$page['title'] ?? '', $page['slug'] ?? '', $page['filename'] ?? '', $page['meta_description'] ?? '', $page['nav_label'] ?? ''];
    $content = json_decode((string) ($page['content'] ?? ''), true);
    $walk = function ($v) use (&$walk, &$parts) {
        if (is_string($v)) {
            $parts[] = $v;
        } elseif (is_array($v)) {
            foreach ($v as $k => $x) {
                if ($k === 'type' || $k === 'id' || $k === 'url' || $k === 'file' || $k === 'image') {
                    continue; // structure and addresses, not words
                }
                $walk($x);
            }
        }
    };
    if (is_array($content)) {
        $walk($content['blocks'] ?? []);
    }
    $text = html_entity_decode(strip_tags(implode(' ', $parts)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 'UTF-8');
    return mb_substr($text, 0, 4000, 'UTF-8');
}

$pages = sortAdminPageTree($pages);

/**
 * Recursively render table rows for a page tree, indenting by depth
 * so nested pages are visually distinguishable from top-level ones.
 * Parents get a toggle to show or hide their children (3.4).
 */
function renderPageRows(array $pages, int $depth = 0, string $parentKey = ''): void
{
    foreach ($pages as $page) {
        $indent = str_repeat('&mdash; ', $depth);
        $key = (string) $page['filename'];
        $kids = count($page['children'] ?? []);
        ?>
        <tr id="page-<?php echo htmlspecialchars(rawurlencode($key)); ?>" class="sona-page-row<?php echo $kids ? ' sona-page-row--parent' : ''; ?>"
            data-key="<?php echo htmlspecialchars($key); ?>"
            data-parent="<?php echo htmlspecialchars($parentKey); ?>"
            data-search="<?php echo htmlspecialchars(adminPageSearchText($page)); ?>">
            <td><?php echo $indent; ?><?php if ($kids): ?><button type="button" class="sona-tree-toggle" aria-expanded="false" aria-label="Show or hide the <?php echo $kids; ?> pages under <?php echo htmlspecialchars($page['title'] ?? 'this page'); ?>" title="Show or hide the pages under this one"><span class="sona-tree-toggle__icon" aria-hidden="true"></span><span class="sona-tree-count"><?php echo $kids; ?></span></button> <?php endif; ?><a class="sona-page-title" href="editor.php?file=<?php echo urlencode($key); ?>"><?php echo htmlspecialchars($page['title'] ?? '(untitled)'); ?></a></td>
            <td><?php echo htmlspecialchars($page['slug'] ?? ''); ?></td>
            <td>
                <?php $isPub = ($page['status'] ?? '') === 'published';
                $pageTitle = (string) ($page['title'] ?? $key); ?>
                <form method="POST" class="sona-status-form"
                      onsubmit="return confirm(<?php echo htmlspecialchars(json_encode($isPub ? 'Unpublish "' . $pageTitle . '"? It will be hidden from visitors and the menu.' : 'Publish "' . $pageTitle . '"? It will be visible to everyone.'), ENT_QUOTES); ?>);">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="filename" value="<?php echo htmlspecialchars($key); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <?php if ($isPub): ?>
                        <button type="submit" class="sona-status sona-status--published" title="Click to switch to draft"><span aria-hidden="true">&#10003;</span> Published</button>
                    <?php else: ?>
                        <button type="submit" class="sona-status sona-status--draft" title="Click to publish"><span aria-hidden="true">&#10005;</span> Draft</button>
                    <?php endif; ?>
                </form>
            </td>
            <td><?php echo htmlspecialchars($page['filename']); ?></td>
            <td class="sona-actions">
                <a class="sona-btn" href="editor.php?file=<?php echo urlencode($page['filename']); ?>">Edit</a>
                <form method="POST" onsubmit="return confirm('Delete this page? This cannot be undone.');">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="filename" value="<?php echo htmlspecialchars($page['filename']); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <button type="submit" class="sona-btn sona-btn--danger">Delete</button>
                </form>
            </td>
        </tr>
        <?php
        if (!empty($page['children'])) {
            renderPageRows($page['children'], $depth + 1, $key);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Admin | SonaCMS</title>
    <link rel="stylesheet" href="css/styles.css">
    <link rel="icon" href="images/favicon.ico" sizes="any">
</head>
<body class="sona-admin">
<div class="sona-wrap sona-wrap--wide">

    <?php require_once __DIR__ . '/admin-bar.php'; sonaAdminBar('pages', 'Pages'); ?>

    <?php if ($message): ?>
        <p class="sona-message"><?php echo htmlspecialchars($message); ?></p>
    <?php endif; ?>

    <div class="sona-page-search">
        <input type="search" id="page-search" class="sona-input" placeholder="Search pages: title, address or any text on the page" aria-label="Search pages" autocomplete="off">
        <span class="sona-page-search__count" id="page-search-count" aria-live="polite"></span>
    </div>

    <table class="sona-table" id="page-list">
        <thead>
        <tr>
            <th>Title</th>
            <th>Slug</th>
            <th>Status</th>
            <th>Filename</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if (empty($pages)): ?>
            <tr><td colspan="5">No pages yet. Click "New Page" to create one.</td></tr>
        <?php else: ?>
            <?php renderPageRows($pages); ?>
        <?php endif; ?>
        <tr id="page-search-none" hidden><td colspan="5">No pages match that search.</td></tr>
        </tbody>
    </table>

<script>
// Page list (3.4): children fold under their parent (remembered per browser)
// and the search box filters by title, address or page text as you type.
(function () {
    var table = document.getElementById('page-list');
    var input = document.getElementById('page-search');
    var countEl = document.getElementById('page-search-count');
    var none = document.getElementById('page-search-none');
    if (!table || !input) return;
    var rows = Array.prototype.slice.call(table.querySelectorAll('tr.sona-page-row'));
    var byKey = {};
    rows.forEach(function (r) { byKey[r.getAttribute('data-key')] = r; });

    var STORE = 'sonaPagesOpen';
    var open = {};
    try { (JSON.parse(localStorage.getItem(STORE) || '[]') || []).forEach(function (k) { open[k] = true; }); } catch (e) {}
    function remember() {
        try { localStorage.setItem(STORE, JSON.stringify(Object.keys(open))); } catch (e) {}
    }

    function parentOf(r) { var k = r.getAttribute('data-parent'); return k ? byKey[k] : null; }
    function ancestorsOpen(r) {
        for (var p = parentOf(r); p; p = parentOf(p)) {
            if (!open[p.getAttribute('data-key')]) return false;
        }
        return true;
    }
    function setToggle(r, isOpen) {
        var b = r.querySelector('.sona-tree-toggle');
        if (b) b.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    function showTree() {
        rows.forEach(function (r) {
            r.hidden = !ancestorsOpen(r);
            setToggle(r, !!open[r.getAttribute('data-key')]);
        });
        none.hidden = true;
        countEl.textContent = '';
    }

    function search(q) {
        var words = q.toLowerCase().split(/\s+/).filter(Boolean);
        var show = {};
        var hits = 0;
        rows.forEach(function (r) {
            var text = r.getAttribute('data-search') || '';
            if (words.every(function (w) { return text.indexOf(w) !== -1; })) {
                hits++;
                show[r.getAttribute('data-key')] = true;
                for (var p = parentOf(r); p; p = parentOf(p)) show[p.getAttribute('data-key')] = true;
            }
        });
        rows.forEach(function (r) {
            var k = r.getAttribute('data-key');
            r.hidden = !show[k];
            setToggle(r, !!show[k] && r.classList.contains('sona-page-row--parent'));
        });
        none.hidden = hits !== 0;
        countEl.textContent = hits === 1 ? '1 page' : hits + ' pages';
    }

    table.addEventListener('click', function (e) {
        var b = e.target.closest('.sona-tree-toggle');
        if (!b) return;
        var k = b.closest('tr').getAttribute('data-key');
        if (input.value.trim() !== '') { input.value = ''; }
        if (open[k]) { delete open[k]; } else { open[k] = true; }
        remember();
        showTree();
    });

    input.addEventListener('input', function () {
        var q = input.value.trim();
        if (q === '') { showTree(); } else { search(q); }
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { input.value = ''; showTree(); }
    });

    showTree();
})();
</script>

</div>

<?php require __DIR__ . '/footer.php'; ?>

</body>
</html>