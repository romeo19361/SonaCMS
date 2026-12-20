<?php
// /SonaCMS/app/menus.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// The Menus screen (3.3). Restaurant/café menus: sections and items with
// prices, dietary tags, photos, "available until" dates for specials and a
// sold-out switch. Built phone-first, because it's usually updated at the
// pass. Menus are placed on pages with the Menu block and render live.
//
// Who can do what:
//   - Menus (kitchen) logins: edit sections and items, upload photos, undo the
//     last save. This is the ONLY screen they can open (enforced in auth.php).
//   - Manager and editors: all of the above, plus create/delete menus, menu
//     settings (name, intro, footer, price labels) and the site's tag list.

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/auth.php';
require __DIR__ . '/paths.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/activity.php';
require_once __DIR__ . '/image-tools.php';

// Menus is an optional feature (config: 'features' => ['menus' => true]).
// Switched off: managers/editors go back to Pages; a kitchen login is logged out.
if (!sonaFeature('menus')) {
    header('Location: ' . (isMenusUser() ? 'logout.php' : 'admin.php'));
    exit;
}

$canManage = !isMenusUser();
$csrfOk = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    && hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token']);
$action = (string) ($_POST['action'] ?? '');

function menuE(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Photo upload (called by the screen's JavaScript; answers in JSON)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'photo') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$csrfOk) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Security check failed. Please reload the page.']);
        exit;
    }
    $f = $_FILES['photo'] ?? null;
    if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = is_array($f) ? ($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        $why = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'That photo is larger than the server allows.' : 'No photo was received. Please try again.';
        echo json_encode(['ok' => false, 'error' => $why]);
        exit;
    }
    [$ok, $result] = sonaStoreMenuPhoto($f['tmp_name'], (string) ($f['name'] ?? ''));
    echo json_encode($ok
        ? ['ok' => true, 'name' => $result, 'url' => menuPhotoUrl($result)]
        : ['ok' => false, 'error' => $result]);
    exit;
}

// ---------------------------------------------------------------------------
// Form actions
// ---------------------------------------------------------------------------
$error = null;
$message = null;
$draft = null;          // a posted menu kept on screen (e.g. after a save clash)
$draftVersion = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (string) ($_POST['id'] ?? '');

    if (!$csrfOk) {
        $error = 'Security check failed. Please try again.';

    } elseif ($action === 'create' && $canManage) {
        $name = sonaMenuText($_POST['name'] ?? '', 80);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '', '-');
        $slug = substr($slug, 0, 50) ?: 'menu';
        if ($name === '') {
            $error = 'Give the menu a name, e.g. "Dinner".';
        } elseif (getMenu($slug)) {
            $error = 'There is already a menu called that.';
        } elseif (!saveMenu($slug, ['name' => $name, 'priceLabels' => [''], 'sections' => []])) {
            $error = 'Could not save the menu. Check folder permissions.';
        } else {
            logActivity('created', 'Menu: ' . $name, ['type' => 'menu']);
            header('Location: menus.php?edit=' . urlencode($slug));
            exit;
        }

    } elseif ($action === 'delete' && $canManage) {
        $m = getMenu($id);
        if ($m && deleteMenu($id)) {
            logActivity('deleted', 'Menu: ' . $m['name'], ['type' => 'menu']);
            cleanupMenuPhotos();
            header('Location: menus.php?deleted=1');
            exit;
        }
        $error = 'Could not delete that menu.';

    } elseif ($action === 'undo') {
        $m = getMenu($id);
        if ($m && restoreMenuBackup($id)) {
            logActivity('restored', 'Menu: ' . $m['name'], ['type' => 'menu']);
            header('Location: menus.php?edit=' . urlencode($id) . '&undone=1');
            exit;
        }
        $error = 'Nothing to undo.';

    } elseif ($action === 'tags' && $canManage) {
        $codes = (array) ($_POST['tag_code'] ?? []);
        $labels = (array) ($_POST['tag_label'] ?? []);
        $tags = [];
        foreach ($codes as $i => $code) {
            $tags[] = ['code' => $code, 'label' => $labels[$i] ?? ''];
        }
        if (saveMenuSettings(['tags' => $tags])) {
            logActivity('updated', 'Menu tags', ['type' => 'menu']);
            header('Location: menus.php?tags=1&saved=1');
            exit;
        }
        $error = 'Could not save the tags. Check folder permissions.';

    } elseif ($action === 'save') {
        $existing = getMenu($id);
        $posted = json_decode((string) ($_POST['menu_json'] ?? ''), true);
        if (!$existing) {
            $error = 'That menu no longer exists.';
        } elseif (!is_array($posted)) {
            $error = 'The menu could not be read. Please try again.';
        } else {
            // Menu settings belong to the manager and editors; a kitchen
            // login's copy of them is ignored, whatever was posted.
            if (!$canManage) {
                foreach (['name', 'intro', 'footer', 'priceLabels'] as $k) {
                    $posted[$k] = $existing[$k];
                }
            }
            if (($_POST['version'] ?? '') !== menuFileVersion($id)) {
                // Someone saved this menu after this screen was opened. Keep
                // this person's changes on screen; a second Save replaces theirs.
                $draft = sonaMenuNormalise($posted);
                $draft['id'] = $id;
                $draftVersion = menuFileVersion($id);
                $who = $existing['updatedBy'] !== '' ? $existing['updatedBy'] : 'Someone';
                $when = $existing['updated'] !== '' ? date('g:ia', strtotime($existing['updated'])) : '';
                $error = $who . ' saved this menu' . ($when ? ' at ' . $when : '') . ' while you were editing. '
                    . 'Your changes are still on screen and have NOT been saved. Save again to replace theirs, '
                    . 'or reload the page to see theirs.';
            } elseif (saveMenu($id, $posted)) {
                logActivity('updated', 'Menu: ' . ($posted['name'] ?? $existing['name']), ['type' => 'menu']);
                cleanupMenuPhotos();
                header('Location: menus.php?edit=' . urlencode($id) . '&saved=1');
                exit;
            } else {
                $error = 'Could not save the menu. Check folder permissions.';
            }
        }

    } else {
        $error = 'That action is not available for this login.';
    }
}

if (isset($_GET['saved']))   $message = 'Saved. The changes are live on the site.';
if (isset($_GET['undone']))  $message = 'Last save undone.';
if (isset($_GET['deleted'])) $message = 'Menu deleted.';

// ---------------------------------------------------------------------------
// What to show
// ---------------------------------------------------------------------------
$editId = (string) ($_GET['edit'] ?? ($draft['id'] ?? ''));
$menu = $draft ?? ($editId !== '' ? getMenu($editId) : null);
if ($editId !== '' && !$menu && !$error) {
    $error = 'Menu not found.';
}
$showTags = $canManage && isset($_GET['tags']) && !$menu;
$settings = getMenuSettings();
$today = date('Y-m-d');
$csrf = menuE($_SESSION['csrf_token']);

/** Item editor — collapsed card; tap to open. Also used (empty) as the template for new items. */
function menuItemEditor(array $it, array $labels, array $tags, string $today): string
{
    $it += ['id' => '', 'name' => '', 'description' => '', 'extra' => '', 'prices' => [], 'tags' => [], 'until' => '', 'soldOut' => false, 'photo' => ''];
    $expired = $it['until'] !== '' && $it['until'] < $today;
    $h = '<details class="sona-mi' . ($expired ? ' is-expired' : '') . ($it['soldOut'] ? ' is-sold-out' : '') . '" data-id="' . menuE($it['id']) . '">';
    $h .= '<summary class="sona-mi__summary"><span class="sona-mi__title">' . ($it['name'] !== '' ? menuE($it['name']) : 'New item') . '</span>'
        . '<span class="sona-mi__flags"></span><span class="sona-mi__sum-price"></span></summary>';
    $h .= '<div class="sona-mi__fields">';
    $h .= '<label class="sona-label">Name<input class="sona-input" data-f="name" value="' . menuE($it['name']) . '" maxlength="120"></label>';
    $h .= '<div class="sona-mi__prices">';
    foreach ($labels as $i => $label) {
        $h .= '<label class="sona-label">' . ($label !== '' ? menuE($label) . ' price' : 'Price')
            . '<input class="sona-input" data-f="price" inputmode="decimal" maxlength="12" value="' . menuE($it['prices'][$i] ?? '') . '" placeholder="e.g. 29"></label>';
    }
    $h .= '</div>';
    $h .= '<label class="sona-label">Description<textarea class="sona-input" data-f="description" rows="2" maxlength="500">' . menuE($it['description']) . '</textarea></label>';
    $h .= '<label class="sona-label">Extra line <span class="sona-hint-inline">(optional, e.g. "Add chicken $6")</span><input class="sona-input" data-f="extra" maxlength="120" value="' . menuE($it['extra']) . '"></label>';

    $codes = array_column($tags, 'label', 'code');
    foreach ($it['tags'] as $t) {
        if (!isset($codes[$t])) {
            $codes[$t] = $t; // a tag since removed from the list stays tickable
        }
    }
    if ($codes) {
        $h .= '<div class="sona-mi__tags">';
        foreach ($codes as $code => $label) {
            $h .= '<label class="sona-chip"><input type="checkbox" data-f="tag" value="' . menuE((string) $code) . '"' . (in_array((string) $code, $it['tags'], true) ? ' checked' : '') . '> '
                . '<strong>' . menuE((string) $code) . '</strong> ' . menuE($label) . '</label>';
        }
        $h .= '</div>';
    }

    $h .= '<div class="sona-mi__row">';
    $h .= '<label class="sona-label">Available until <span class="sona-hint-inline">(optional)</span>'
        . '<input class="sona-input" type="date" data-f="until" value="' . menuE($it['until']) . '"></label>';
    $h .= '<label class="sona-chip sona-chip--sold"><input type="checkbox" data-f="soldOut"' . ($it['soldOut'] ? ' checked' : '') . '> Sold out</label>';
    $h .= '</div>';

    $url = $it['photo'] !== '' ? menuE(menuPhotoUrl($it['photo'])) : '';
    $h .= '<div class="sona-mi__photo">'
        . '<input type="hidden" data-f="photo" value="' . menuE($it['photo']) . '">'
        . '<img class="sona-mi__thumb" alt=""' . ($url ? ' src="' . $url . '"' : ' hidden') . '>'
        . '<label class="sona-btn sona-btn--ghost">' . ($url ? 'Change photo' : 'Add photo') . '<input type="file" accept="image/*" data-photo-input hidden></label>'
        . '<button type="button" class="sona-btn sona-btn--ghost" data-act="photo-remove"' . ($url ? '' : ' hidden') . '>Remove photo</button>'
        . '<span class="sona-mi__status" aria-live="polite"></span>'
        . '</div>';

    $h .= '<div class="sona-mi__actions">'
        . '<button type="button" class="sona-btn sona-btn--ghost" data-act="up" aria-label="Move item up">&uarr; Up</button>'
        . '<button type="button" class="sona-btn sona-btn--ghost" data-act="down" aria-label="Move item down">&darr; Down</button>'
        . '<button type="button" class="sona-btn sona-btn--danger" data-act="remove-item">Delete item</button>'
        . '</div>';
    $h .= '</div></details>';
    return $h;
}

/** Section editor — heading, note, optional section price, its items. */
function menuSectionEditor(array $s, array $labels, array $tags, string $today): string
{
    $s += ['id' => '', 'heading' => '', 'note' => '', 'prices' => [], 'items' => []];
    $h = '<details class="sona-ms" open data-id="' . menuE($s['id']) . '">';
    $h .= '<summary class="sona-ms__summary"><span class="sona-ms__title">' . ($s['heading'] !== '' ? menuE($s['heading']) : 'New section') . '</span>'
        . '<span class="sona-ms__count"></span></summary>';
    $h .= '<div class="sona-ms__fields">';
    // Heading, note and section price sit in their own fold so the items come
    // first on a phone. A new (unnamed) section opens it.
    $h .= '<details class="sona-ms__details"' . ($s['heading'] === '' ? ' open' : '') . '><summary>Section heading, note and price</summary>';
    $h .= '<label class="sona-label">Section heading<input class="sona-input" data-f="heading" maxlength="80" value="' . menuE($s['heading']) . '"></label>';
    $h .= '<label class="sona-label">Note under the heading <span class="sona-hint-inline">(optional)</span><textarea class="sona-input" data-f="note" rows="2" maxlength="400">' . menuE($s['note']) . '</textarea></label>';
    $h .= '<div class="sona-mi__prices">';
    foreach ($labels as $i => $label) {
        $h .= '<label class="sona-label">Section price' . ($label !== '' ? ' ' . menuE($label) : '')
            . '<input class="sona-input" data-f="sprice" inputmode="decimal" maxlength="12" value="' . menuE($s['prices'][$i] ?? '') . '"></label>';
    }
    $h .= '</div>';
    $h .= '<p class="sona-hint">Section price: only for sections where every item costs the same (e.g. kids meals).</p>';
    $h .= '</details>';
    $h .= '<div class="sona-ms__items">';
    foreach ($s['items'] as $it) {
        $h .= menuItemEditor($it, $labels, $tags, $today);
    }
    $h .= '</div>';
    $h .= '<button type="button" class="sona-btn sona-btn--add" data-act="add-item">+ Add item</button>';
    $h .= '<div class="sona-mi__actions">'
        . '<button type="button" class="sona-btn sona-btn--ghost" data-act="up" aria-label="Move section up">&uarr; Move section up</button>'
        . '<button type="button" class="sona-btn sona-btn--ghost" data-act="down" aria-label="Move section down">&darr; Move section down</button>'
        . '<button type="button" class="sona-btn sona-btn--danger" data-act="remove-section">Delete section</button>'
        . '</div>';
    $h .= '</div></details>';
    return $h;
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $menu ? menuE($menu['name']) . ' | ' : ''; ?>Menus | SonaCMS</title>
    <link rel="stylesheet" href="css/styles.css">
    <link rel="icon" href="images/favicon.ico" sizes="any">
</head>
<body class="sona-admin sona-menus">
<div class="sona-wrap">

    <div class="sona-top-bar">
        <div class="sona-top-bar__brand">
            <a href="menus.php" class="sona-brand-link"><img src="images/SonaCMS.svg" alt="SonaCMS" class="sona-brand-logo"></a>
            <h2><?php echo $menu ? menuE($menu['name']) : ($showTags ? 'Menu tags' : 'Menus'); ?></h2>
        </div>
        <div>
            <?php if ($menu || $showTags): ?><a href="menus.php">&larr; All menus</a><?php endif; ?>
            <?php if ($canManage): ?><a href="admin.php">Pages</a><?php endif; ?>
            <span class="sona-whoami"><?php echo menuE(currentUserName()) . ' (' . currentRoleLabel() . ')'; ?></span>
            <a href="logout.php">Log out</a>
        </div>
    </div>

    <?php if ($error): ?><p class="sona-error"><?php echo menuE($error); ?></p><?php endif; ?>
    <?php if ($message): ?><p class="sona-message"><?php echo menuE($message); ?></p><?php endif; ?>

<?php if ($menu): ?>
    <?php
    $labels = $menu['priceLabels'];
    $version = $draftVersion ?? menuFileVersion($menu['id']);
    ?>
    <?php if ($menu['updated'] !== ''): ?>
        <p class="sona-hint">Last saved <?php echo menuE(date('j M Y, g:ia', strtotime($menu['updated']))); ?><?php echo $menu['updatedBy'] !== '' ? ' by ' . menuE($menu['updatedBy']) : ''; ?>.</p>
    <?php endif; ?>

    <?php if (!$draft && menuHasBackup($menu['id'])): ?>
        <form method="POST" class="sona-undo" onsubmit="return confirm('Undo the last save of this menu?');">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="undo">
            <input type="hidden" name="id" value="<?php echo menuE($menu['id']); ?>">
            <button type="submit" class="sona-btn sona-btn--ghost">&#8630; Undo last save</button>
        </form>
    <?php endif; ?>

    <form method="POST" id="menu-form" class="sona-menu-form">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo menuE($menu['id']); ?>">
        <input type="hidden" name="version" value="<?php echo menuE($version); ?>">
        <input type="hidden" name="menu_json" id="menu_json" value="">

        <?php if ($canManage): ?>
        <details class="sona-ms sona-ms--settings">
            <summary class="sona-ms__summary"><span class="sona-ms__title">Menu settings</span></summary>
            <div class="sona-ms__fields">
                <label class="sona-label">Menu name<input class="sona-input" id="m_name" maxlength="80" value="<?php echo menuE($menu['name']); ?>"></label>
                <label class="sona-label">Intro <span class="sona-hint-inline">(optional, shown above the menu, e.g. opening hours)</span><textarea class="sona-input" id="m_intro" rows="2" maxlength="400"><?php echo menuE($menu['intro']); ?></textarea></label>
                <div class="sona-mi__prices">
                    <label class="sona-label">First price label<input class="sona-input" id="m_label1" maxlength="16" value="<?php echo menuE($labels[0] ?? ''); ?>" placeholder="blank, or e.g. M"></label>
                    <label class="sona-label">Second price label<input class="sona-input" id="m_label2" maxlength="16" value="<?php echo menuE($labels[1] ?? ''); ?>" placeholder="e.g. NM"></label>
                </div>
                <p class="sona-hint">Fill in the second label for two prices per item (e.g. M and NM for member and non-member). Save to update the price boxes.</p>
                <label class="sona-label">Footer <span class="sona-hint-inline">(optional, e.g. surcharges)</span><textarea class="sona-input" id="m_footer" rows="3" maxlength="1000"><?php echo menuE($menu['footer']); ?></textarea></label>
            </div>
        </details>
        <?php endif; ?>

        <div id="sections">
            <?php foreach ($menu['sections'] as $s) echo menuSectionEditor($s, $labels, $settings['tags'], $today); ?>
        </div>
        <button type="button" class="sona-btn sona-btn--add" id="add-section">+ Add section</button>

        <div class="sona-savebar">
            <span class="sona-savebar__state" id="save-state"></span>
            <button type="submit" class="sona-btn">Save menu</button>
        </div>
    </form>

    <template id="tpl-section"><?php echo menuSectionEditor([], $labels, $settings['tags'], $today); ?></template>
    <template id="tpl-item"><?php echo menuItemEditor([], $labels, $settings['tags'], $today); ?></template>

    <?php if ($canManage && !$draft): ?>
        <form method="POST" class="sona-menu-delete" onsubmit="return confirm(<?php echo menuE(json_encode('Delete the whole "' . $menu['name'] . '" menu? Pages showing it will show nothing in its place.')); ?>);">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?php echo menuE($menu['id']); ?>">
            <button type="submit" class="sona-btn sona-btn--danger">Delete this menu</button>
        </form>
    <?php endif; ?>

<?php elseif ($showTags): ?>
    <p class="sona-help">The dietary tags the kitchen can tick on each item. They show as small badges, with a key under the menu explaining the ones used.</p>
    <form method="POST" class="sona-tags-form">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
        <input type="hidden" name="action" value="tags">
        <table class="sona-table">
            <thead><tr><th>Code</th><th>Meaning</th></tr></thead>
            <tbody>
            <?php foreach (array_merge($settings['tags'], array_fill(0, 3, ['code' => '', 'label' => ''])) as $t): ?>
                <tr>
                    <td><input class="sona-input" name="tag_code[]" maxlength="6" value="<?php echo menuE($t['code']); ?>" placeholder="e.g. GF"></td>
                    <td><input class="sona-input" name="tag_label[]" maxlength="40" value="<?php echo menuE($t['label']); ?>" placeholder="e.g. Gluten free"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="sona-hint">Clear a code to remove that tag. Save adds three more empty rows.</p>
        <button type="submit" class="sona-btn">Save tags</button>
    </form>

<?php else: ?>
    <?php $menus = getAllMenus(); ?>
    <?php if (!$menus): ?>
        <p class="sona-help"><?php echo $canManage ? 'No menus yet. Create one below.' : 'No menus yet. Ask the site manager to create one.'; ?></p>
    <?php endif; ?>
    <ul class="sona-menu-list">
        <?php foreach ($menus as $m):
            $count = array_sum(array_map(fn($s) => count($s['items']), $m['sections'])); ?>
            <li>
                <a class="sona-menu-list__link" href="menus.php?edit=<?php echo urlencode($m['id']); ?>">
                    <strong><?php echo menuE($m['name']); ?></strong>
                    <span><?php echo count($m['sections']); ?> sections · <?php echo $count; ?> items<?php
                        echo $m['updated'] !== '' ? ' · saved ' . menuE(date('j M', strtotime($m['updated']))) : ''; ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($canManage): ?>
        <h3>New menu</h3>
        <form method="POST" class="sona-form-inline">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="create">
            <input class="sona-input" name="name" maxlength="80" placeholder="Menu name, e.g. Dinner" required>
            <button type="submit" class="sona-btn">Create menu</button>
        </form>
        <p class="sona-hint" style="margin-top:24px;"><a href="menus.php?tags=1">Edit the dietary tags</a> (<?php echo menuE(implode(', ', array_column($settings['tags'], 'code'))); ?>). To give kitchen staff a login that can only edit menus, add a user with the <strong>Menus</strong> role<?php echo isManager() ? ' under <a href="users-admin.php">Users</a>' : ' (ask the site manager)'; ?>.</p>
    <?php endif; ?>
<?php endif; ?>

</div>

<?php if ($menu): ?>
<script>
(function () {
    var form = document.getElementById('menu-form');
    var sectionsEl = document.getElementById('sections');
    var tplSection = document.getElementById('tpl-section');
    var tplItem = document.getElementById('tpl-item');
    var stateEl = document.getElementById('save-state');
    var csrf = <?php echo json_encode($_SESSION['csrf_token']); ?>;
    var labels = <?php echo json_encode(array_values($labels)); ?>;
    var currency = <?php echo json_encode(sonaMenuCurrency()[0]); ?>;
    var today = <?php echo json_encode($today); ?>;
    var dirty = <?php echo $draft ? 'true' : 'false'; ?>;
    var uploading = 0;

    function q(el, sel) { return el.querySelector(sel); }
    function qa(el, sel) { return Array.prototype.slice.call(el.querySelectorAll(sel)); }
    // Fields belonging to this card only (not to items nested inside a section).
    function own(card, sel) {
        return qa(card, sel).filter(function (f) { return f.closest('.sona-mi, .sona-ms') === card; });
    }
    function val(card, f) { var el = own(card, '[data-f="' + f + '"]')[0]; return el ? el.value.trim() : ''; }

    function fmt(p) {
        if (p === '') return '';
        if (/^\d+$/.test(p)) return currency + p;
        if (/^\d*\.\d{1,2}$/.test(p)) return currency + parseFloat(p).toFixed(2);
        return p;
    }

    function setDirty() {
        dirty = true;
        stateEl.textContent = uploading ? 'Uploading photo…' : 'Unsaved changes';
    }

    // Keep the collapsed summary line of an item / section up to date.
    function refreshItem(card) {
        var name = val(card, 'name');
        q(card, '.sona-mi__title').textContent = name || 'New item';
        var prices = own(card, '[data-f="price"]').map(function (el, i) {
            var p = fmt(el.value.trim().replace(/^\$\s*/, ''));
            return p ? ((labels[i] ? labels[i] + ' ' : '') + p) : '';
        }).filter(Boolean);
        q(card, '.sona-mi__sum-price').textContent = prices.join('  ');
        var until = val(card, 'until');
        var expired = until !== '' && until < today;
        var sold = own(card, '[data-f="soldOut"]')[0].checked;
        var photo = val(card, 'photo') !== '';
        card.classList.toggle('is-expired', expired);
        card.classList.toggle('is-sold-out', sold);
        var flags = [];
        if (sold) flags.push('<span class="sona-flag sona-flag--sold">Sold out</span>');
        if (expired) flags.push('<span class="sona-flag sona-flag--expired">Expired, hidden</span>');
        else if (until) flags.push('<span class="sona-flag">Until ' + until.split('-').reverse().slice(0, 2).join('/') + '</span>');
        if (photo) flags.push('<span class="sona-flag">Photo</span>');
        q(card, '.sona-mi__flags').innerHTML = flags.join('');
    }

    function refreshSection(sec) {
        var heading = val(sec, 'heading');
        q(sec, '.sona-ms__title').textContent = heading || 'New section';
        var n = qa(sec, '.sona-mi').length;
        q(sec, '.sona-ms__count').textContent = n === 1 ? '1 item' : n + ' items';
    }

    // Text boxes grow to fit what's in them (long descriptions on a phone).
    function grow(t) {
        if (!t.offsetParent) return;            // inside a closed item: done on open
        t.style.height = 'auto';
        t.style.height = (t.scrollHeight + 2) + 'px';
    }
    form.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA') grow(e.target); });
    form.addEventListener('toggle', function (e) {
        if (e.target.open) qa(e.target, 'textarea').forEach(grow);
    }, true);

    function refreshAll() {
        qa(sectionsEl, '.sona-mi').forEach(refreshItem);
        qa(sectionsEl, '.sona-ms').forEach(refreshSection);
    }

    function fromTemplate(tpl) {
        return tpl.content.firstElementChild.cloneNode(true);
    }

    // ---- Buttons (add / move / delete) via one delegated handler --------
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-act]');
        if (!btn) return;
        var act = btn.getAttribute('data-act');
        var item = btn.closest('.sona-mi');
        var sec = btn.closest('.sona-ms');

        if (act === 'add-item') {
            var it = fromTemplate(tplItem);
            q(sec, '.sona-ms__items').appendChild(it);
            it.open = true;
            refreshItem(it); refreshSection(sec); setDirty();
            own(it, '[data-f="name"]')[0].focus();
        } else if (act === 'up' || act === 'down') {
            var card = item || sec;
            var sib = act === 'up' ? card.previousElementSibling : card.nextElementSibling;
            if (sib) {
                card.parentNode.insertBefore(card, act === 'up' ? sib : sib.nextElementSibling);
                btn.focus();
                setDirty();
            }
        } else if (act === 'remove-item') {
            if (confirm('Delete "' + (val(item, 'name') || 'this item') + '"?')) {
                item.remove(); refreshSection(sec); setDirty();
            }
        } else if (act === 'remove-section') {
            var n = qa(sec, '.sona-mi').length;
            if (confirm('Delete the section "' + (val(sec, 'heading') || 'New section') + '"' + (n ? ' and its ' + n + ' items' : '') + '?')) {
                sec.remove(); setDirty();
            }
        } else if (act === 'photo-remove') {
            var box = btn.closest('.sona-mi__photo');
            q(box, '[data-f="photo"]').value = '';
            var img = q(box, '.sona-mi__thumb'); img.removeAttribute('src'); img.hidden = true;
            btn.hidden = true;
            q(box, 'label.sona-btn').firstChild.nodeValue = 'Add photo';
            refreshItem(item); setDirty();
        }
    });

    document.getElementById('add-section').addEventListener('click', function () {
        var sec = fromTemplate(tplSection);
        sectionsEl.appendChild(sec);
        refreshSection(sec); setDirty();
        own(sec, '[data-f="heading"]')[0].focus();
    });

    form.addEventListener('input', function (e) {
        var item = e.target.closest('.sona-mi');
        var sec = e.target.closest('.sona-ms');
        if (item) refreshItem(item);
        else if (sec && sec.parentNode === sectionsEl) refreshSection(sec);
        setDirty();
    });
    form.addEventListener('change', function (e) {
        if (e.target.matches('[data-photo-input]')) {
            uploadPhoto(e.target);
            return;
        }
        var item = e.target.closest('.sona-mi');
        if (item) refreshItem(item);
        setDirty();
    });

    // ---- Photos ----------------------------------------------------------
    // Shrink big phone photos in the browser first (fast on mobile data, and
    // under any server upload limit). The server re-processes it anyway.
    function shrink(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.HTMLCanvasElement) { resolve(file); return; }
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                var scale = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
                var c = document.createElement('canvas');
                c.width = Math.round(img.naturalWidth * scale);
                c.height = Math.round(img.naturalHeight * scale);
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob(function (b) { resolve(b && b.size < file.size ? b : file); }, 'image/jpeg', 0.85);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    function uploadPhoto(input) {
        var file = input.files && input.files[0];
        if (!file) return;
        var box = input.closest('.sona-mi__photo');
        var item = input.closest('.sona-mi');
        var status = q(box, '.sona-mi__status');
        status.textContent = 'Uploading…';
        uploading++; setDirty();
        shrink(file).then(function (blob) {
            var fd = new FormData();
            fd.append('action', 'photo');
            fd.append('csrf_token', csrf);
            fd.append('photo', blob, 'photo.jpg');
            return fetch('menus.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'Upload failed.');
            q(box, '[data-f="photo"]').value = data.name;
            var img = q(box, '.sona-mi__thumb'); img.src = data.url; img.hidden = false;
            q(box, '[data-act="photo-remove"]').hidden = false;
            q(box, 'label.sona-btn').firstChild.nodeValue = 'Change photo';
            status.textContent = 'Photo added. Remember to save.';
            refreshItem(item);
        }).catch(function (err) {
            status.textContent = (err && err.message && err.message.indexOf('JSON') === -1) ? err.message : 'Upload failed. Please try again.';
        }).finally(function () {
            uploading--; input.value = ''; setDirty();
        });
    }

    // ---- Save: gather everything into one JSON field ---------------------
    form.addEventListener('submit', function (e) {
        if (uploading) {
            e.preventDefault();
            alert('A photo is still uploading. Please wait a moment and save again.');
            return;
        }
        var menu = {
            name: (document.getElementById('m_name') || {}).value || '',
            intro: (document.getElementById('m_intro') || {}).value || '',
            footer: (document.getElementById('m_footer') || {}).value || '',
            priceLabels: [
                (document.getElementById('m_label1') || {}).value || '',
                (document.getElementById('m_label2') || {}).value || ''
            ],
            sections: qa(sectionsEl, ':scope > .sona-ms').map(function (sec) {
                return {
                    id: sec.getAttribute('data-id') || '',
                    heading: val(sec, 'heading'),
                    note: val(sec, 'note'),
                    prices: own(sec, '[data-f="sprice"]').map(function (el) { return el.value.trim(); }),
                    items: qa(sec, '.sona-mi').map(function (it) {
                        return {
                            id: it.getAttribute('data-id') || '',
                            name: val(it, 'name'),
                            description: val(it, 'description'),
                            extra: val(it, 'extra'),
                            prices: own(it, '[data-f="price"]').map(function (el) { return el.value.trim(); }),
                            tags: own(it, '[data-f="tag"]').filter(function (c) { return c.checked; }).map(function (c) { return c.value; }),
                            until: val(it, 'until'),
                            soldOut: own(it, '[data-f="soldOut"]')[0].checked,
                            photo: val(it, 'photo')
                        };
                    })
                };
            })
        };
        document.getElementById('menu_json').value = JSON.stringify(menu);
        dirty = false;
    });

    window.addEventListener('beforeunload', function (e) {
        if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });

    refreshAll();
    qa(form, 'textarea').forEach(grow);
    if (dirty) stateEl.textContent = 'Unsaved changes';
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

</body>
</html>
