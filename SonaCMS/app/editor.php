<?php
// /SonaCMS/app/editor.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/auth.php';   // enforces login, starts session, provides csrf_token
require __DIR__ . '/paths.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/activity.php';
require __DIR__ . '/edit-markers.php';

$isNew = !isset($_GET['file']) && !isset($_POST['original_filename']);
$message = null;
$error = null;

// Default empty page
$page = [
    'filename' => '',
    'nav_label' => '',
    'show_in_nav' => true,
    'page_order' => 99,
    'title' => '',
    'slug' => '',
    'page_parent' => '',
    'content' => '',
    'meta_description' => '',
    'meta_keywords' => '',
    'og_image' => '',
    'hero_image' => '',
    'hero_title' => '',
    'hero_subtitle' => '',
    'date' => date('Y-m-d'),
    'show_date' => false,
    'pinned' => false,
    'noindex' => false,
    'status' => 'draft',
];

// Load existing page on GET
$editWarning = null;
if (isset($_GET['file'])) {
    $existing = getPage($_GET['file']);
    if ($existing) {
        $page = array_merge($page, $existing);
        $isNew = false;

        // Tier-2 concurrent-edit warning: if someone ELSE opened this page
        // recently, advise (but don't block). Then record our own marker so
        // the next person to arrive is warned about us.
        $other = otherEditorOn($page['filename']);
        if ($other !== null) {
            $editWarning = htmlspecialchars($other['user'])
                . ' opened this page ' . htmlspecialchars($other['ago'])
                . ' and may be editing it. If you both save, the last save wins.';
        }
        touchEditMarker($page['filename']);
    } else {
        $error = "Page not found.";
        $isNew = true;
    }
}

// All pages, used to populate the parent dropdown (excluding self, to prevent self-parenting)
$allPages = getAllPages();

// Handle save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Security check failed. Please try again.";
    } else {
        // Normalise the filename (on-disk identifier and URL parent ref) into a
        // clean slug: lowercase, spaces->hyphens, non-alphanumerics stripped.
        // original_filename is normalised the same way so rename-detection still
        // compares like-for-like.
        $filename = slugify($_POST['filename'] ?? '');
        $originalFilename = slugify($_POST['original_filename'] ?? '');

        $page['nav_label'] = trim($_POST['nav_label'] ?? '');
        $page['show_in_nav'] = isset($_POST['show_in_nav']);
        $page['page_order'] = max(0, (int)($_POST['page_order'] ?? 99));
        $page['title'] = trim($_POST['title'] ?? '');
        // Normalise the slug the same way — URLs are case-sensitive on most
        // (Linux) servers, so a consistent lowercase, hyphenated slug avoids
        // /About vs /about resolving differently (or 404s on the "wrong" case).
        $page['slug'] = slugify($_POST['slug'] ?? '');
        $page['page_parent'] = slugify($_POST['page_parent'] ?? '');
        $page['content'] = $_POST['content'] ?? '';

        // ── SECURITY: developer-only embed blocks ──────────────────────────────
        // The 'embed' block outputs raw HTML/JS and is restricted to the
        // developer (the config.php login) since 3.8 — Managers can't use it.
        // If the current user is NOT the developer, they must not be able to add,
        // change, or remove embed blocks — enforced HERE on the server, not just
        // by hiding the tool in the UI. We take the embed blocks from the
        // on-disk version of the page (the developer's saved state) and splice
        // them back over whatever the editor submitted, so their embeds are
        // preserved exactly and any editor-introduced embed is discarded.
        if (!isDeveloper()) {
            $submitted = json_decode($page['content'], true);
            if (is_array($submitted) && isset($submitted['blocks']) && is_array($submitted['blocks'])) {
                // Drop any embed blocks the editor may have introduced/edited.
                $submitted['blocks'] = array_values(array_filter(
                    $submitted['blocks'],
                    static function ($b) {
                        return !(is_array($b) && ($b['type'] ?? '') === 'embed');
                    }
                ));
                // Re-insert the manager's original embed blocks from disk (if the
                // page already existed), preserving their position by index.
                if ($originalFilename !== '') {
                    $onDisk = getPage($originalFilename);
                    $diskContent = is_array($onDisk) ? json_decode($onDisk['content'] ?? '', true) : null;
                    if (is_array($diskContent) && !empty($diskContent['blocks']) && is_array($diskContent['blocks'])) {
                        foreach ($diskContent['blocks'] as $i => $b) {
                            if (is_array($b) && ($b['type'] ?? '') === 'embed') {
                                // Insert at the same index it held on disk (clamped).
                                $pos = min($i, count($submitted['blocks']));
                                array_splice($submitted['blocks'], $pos, 0, [$b]);
                            }
                        }
                    }
                }
                $page['content'] = json_encode($submitted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        // ─────────────────────────────────────────────────────────────────────
        $page['meta_description'] = trim($_POST['meta_description'] ?? '');
        $page['meta_keywords'] = trim($_POST['meta_keywords'] ?? '');
        $page['og_image'] = trim($_POST['og_image'] ?? '');
        $page['hero_image'] = trim($_POST['hero_image'] ?? '');
        $page['hero_title'] = trim($_POST['hero_title'] ?? '');
        $page['hero_subtitle'] = trim($_POST['hero_subtitle'] ?? '');
        $page['date'] = trim($_POST['date'] ?? date('Y-m-d'));
        $page['show_date'] = isset($_POST['show_date']);
        $page['pinned'] = isset($_POST['pinned']);
        $page['noindex'] = isset($_POST['noindex']);
        $page['status'] = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $page['filename'] = $filename;

        if ($filename === '') {
            // Empty either because nothing was entered, or because everything
            // the user typed was stripped by slugify (e.g. "!!!" or non-ASCII).
            $rawFilename = trim($_POST['filename'] ?? '');
            $error = ($rawFilename === '')
                ? "Filename is required."
                : "Filename must contain at least one letter or number.";
        } elseif ($page['slug'] === '') {
            $rawSlug = trim($_POST['slug'] ?? '');
            $error = ($rawSlug === '')
                ? "Slug is required."
                : "Slug must contain at least one letter or number.";
        } elseif ($page['page_parent'] === $filename) {
            $error = "A page cannot be its own parent.";
        } else {
            // If renaming an existing file, remove the old one after a successful save
            $saveData = $page;
            if (savePage($filename, $saveData)) {
                if ($originalFilename !== '' && $originalFilename !== $filename) {
                    deletePage($originalFilename);
                }
                // Activity log: record who saved which page, and whether it was
                // a new page or an edit of an existing one.
                if (function_exists('logActivity')) {
                    $wasNew = ($originalFilename === '');
                    logActivity(
                        $wasNew ? 'created' : 'updated',
                        $page['title'] !== '' ? $page['title'] : $filename,
                        ['type' => 'page', 'slug' => $page['slug'] ?? '']
                    );
                }
                // Free the page for others: clear our edit marker (and any under
                // the old name if this was a rename).
                if (function_exists('clearEditMarker')) {
                    clearEditMarker($filename);
                    if ($originalFilename !== '' && $originalFilename !== $filename) {
                        clearEditMarker($originalFilename);
                    }
                }
                header('Location: admin.php');
                exit;
            } else {
                $error = "Could not save the page. Check folder permissions.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title><?php echo $isNew ? 'New Page' : 'Edit Page'; ?> | CMS</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body class="sona-admin">
<div class="sona-wrap">

    <?php require_once __DIR__ . '/admin-bar.php'; sonaAdminBar('pages', $isNew ? 'New Page' : 'Edit Page'); ?>

    <?php if ($error): ?>
        <p class="sona-error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <?php if (!empty($editWarning)): ?>
        <p class="sona-warning">⚠️ <?php echo $editWarning; ?></p>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="original_filename" value="<?php echo htmlspecialchars($page['filename']); ?>">

        <div class="sona-form-columns">

            <div class="sona-form-col">

                <label class="sona-label" for="filename">Filename</label>
                <input class="sona-input" type="text" id="filename" name="filename" value="<?php echo htmlspecialchars($page['filename']); ?>" required>
                <p class="sona-hint">No spaces or extension — e.g. "about-us". This is the actual file on disk, not the URL.</p>

                <label class="sona-label" for="nav_label">Navigation Label</label>
                <input class="sona-input" type="text" id="nav_label" name="nav_label" value="<?php echo htmlspecialchars($page['nav_label']); ?>">
                <p class="sona-hint">Short text shown in site navigation menus — can differ from the full page title below (e.g. "Coffee Sourcing" vs. a longer SEO title).</p>

                <label class="sona-label" for="slug">Slug</label>
                <input class="sona-input" type="text" id="slug" name="slug" value="<?php echo htmlspecialchars($page['slug']); ?>" required>
                <p class="sona-hint">Used to build the page URL, e.g. "about-us" or "blog/my-first-post".</p>

                <label class="sona-checkbox-row" for="show_in_nav">
                    <input type="checkbox" id="show_in_nav" name="show_in_nav" value="1" <?php echo !empty($page['show_in_nav']) ? 'checked' : ''; ?>>
                    Show in navigation
                </label>
                <p class="sona-hint">Uncheck to keep this page live and SEO-indexed, but hidden from menus (e.g. a checkout confirmation or legal page).</p>

                <label class="sona-label" for="page_parent">Parent Page</label>
                <select class="sona-select" id="page_parent" name="page_parent">
                    <option value="">— None (top level) —</option>
                    <?php foreach ($allPages as $candidate): ?>
                        <?php if ($candidate['filename'] === $page['filename']) continue; // can't be its own parent ?>
                        <option value="<?php echo htmlspecialchars($candidate['filename']); ?>" <?php echo $page['page_parent'] === $candidate['filename'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($candidate['title'] ?? $candidate['filename']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="sona-hint">Optional — nest this page under another, e.g. a blog post under a "Blog" parent page.</p>

                <label class="sona-label" for="page_order">Page Order</label>
                <input class="sona-input" type="number" id="page_order" name="page_order" min="0" max="999" value="<?php echo (int)($page['page_order'] ?? 99); ?>">
                <p class="sona-hint">Controls the order of this page in navigation menus. Lower numbers appear first. Default is 99.</p>

            </div>

            <div class="sona-form-col">

                <label class="sona-label" for="title">Title</label>
                <input class="sona-input" type="text" id="title" name="title" value="<?php echo htmlspecialchars($page['title']); ?>" required>

                <label class="sona-label" for="meta_description">Meta Description</label>
                <textarea class="sona-input sona-textarea" id="meta_description" name="meta_description" rows="4"><?php echo htmlspecialchars($page['meta_description']); ?></textarea>
                <p class="sona-hint">Aim for 150–160 characters — shown in search engine results below the page title.</p>

                <label class="sona-label" for="meta_keywords">Meta Keywords</label>
                <input class="sona-input" type="text" id="meta_keywords" name="meta_keywords" value="<?php echo htmlspecialchars($page['meta_keywords']); ?>">

                <label class="sona-label" for="og_image_file">Social Share Image</label>
                <div class="sona-og-uploader">
                    <input class="sona-input" type="file" id="og_image_file" accept="image/*">
                    <input type="hidden" id="og_image" name="og_image" value="<?php echo htmlspecialchars($page['og_image']); ?>">
                    <div class="sona-og-preview" id="og_image_preview">
                        <?php if (!empty($page['og_image'])): ?>
                            <img src="<?php echo htmlspecialchars($page['og_image']); ?>" alt="Social share preview">
                        <?php endif; ?>
                    </div>
                    <button type="button" class="sona-og-clear" id="og_image_clear"<?php echo empty($page['og_image']) ? ' style="display:none;"' : ''; ?>>Remove image</button>
                </div>
                <p class="sona-hint">Shown when the page is shared on X, Facebook, LinkedIn, etc. Best size is <strong>1200 × 630px</strong>. Keep key text and logos in the centre — some platforms crop the edges. Leave blank to share with no preview image.</p>

            </div>

        </div>

        <label class="sona-label" for="hero_image_file">Hero Image</label>
        <div class="sona-og-uploader">
            <input class="sona-input" type="file" id="hero_image_file" accept="image/*">
            <input type="hidden" id="hero_image" name="hero_image" value="<?php echo htmlspecialchars($page['hero_image']); ?>">
            <div class="sona-og-preview" id="hero_image_preview">
                <?php if (!empty($page['hero_image'])): ?>
                    <img src="<?php echo htmlspecialchars($page['hero_image']); ?>" alt="Hero image preview">
                <?php endif; ?>
            </div>
            <button type="button" class="sona-og-clear" id="hero_image_clear"<?php echo empty($page['hero_image']) ? ' style="display:none;"' : ''; ?>>Remove image</button>
        </div>
        <p class="sona-hint">Optional banner image shown at the top of the page, with the title and subtitle below overlaid on top. Recommended size depends on your frontend design — ask your developer. Leave blank for no hero banner.</p>

        <label class="sona-label" for="hero_title">Hero Title</label>
        <input class="sona-input" type="text" id="hero_title" name="hero_title" value="<?php echo htmlspecialchars($page['hero_title']); ?>">

        <label class="sona-label" for="hero_subtitle">Hero Subtitle</label>
        <input class="sona-input" type="text" id="hero_subtitle" name="hero_subtitle" value="<?php echo htmlspecialchars($page['hero_subtitle']); ?>">
        <p class="sona-hint">The title and subtitle overlay the hero image. Both are optional.</p>

        <label class="sona-label" for="content">Content</label>
        <div id="editorjs" class="sona-editorjs"></div>
        <input type="hidden" id="content" name="content" value="">
        <p class="sona-hint">Click to start writing. Use the "+" handle on the left of each block, or the toolbox icon, to add headers, lists, quotes, etc.</p>

        <label class="sona-label" for="date">Date</label>
        <input class="sona-input" type="date" id="date" name="date" value="<?php echo htmlspecialchars($page['date']); ?>">

        <label class="sona-checkbox-row" for="show_date">
            <input type="checkbox" id="show_date" name="show_date" value="1" <?php echo !empty($page['show_date']) ? 'checked' : ''; ?>>
            Show publish date on the page
        </label>
        <p class="sona-hint">Displays the date above the content — useful for blog posts and news. Off by default.</p>

        <label class="sona-checkbox-row" for="pinned">
            <input type="checkbox" id="pinned" name="pinned" value="1" <?php echo !empty($page['pinned']) ? 'checked' : ''; ?>>
            Pin to top of the blog page
        </label>
        <p class="sona-hint">Keeps this post at the top of its blog/news page, above the date-ordered posts. On the homepage feed, posts stay in date order. Only affects child pages of a blog parent; pinned posts are still ordered newest-first among themselves.</p>

        <label class="sona-checkbox-row" for="noindex">
            <input type="checkbox" id="noindex" name="noindex" value="1" <?php echo !empty($page['noindex']) ? 'checked' : ''; ?>>
            Hide from search engines
        </label>
        <p class="sona-hint">Leaves this page out of the sitemap and asks Google and others not to list it. Handy for test or private pages. The page still works for anyone with the link, and still shows in the menu if it's in the menu.</p>

        <label class="sona-label" for="status">Status</label>
        <select class="sona-select" id="status" name="status">
            <option value="draft" <?php echo $page['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
            <option value="published" <?php echo $page['status'] === 'published' ? 'selected' : ''; ?>>Published</option>
        </select>

        <button class="sona-btn sona-btn--block" type="submit">Save Page</button>
    </form>

</div>

<!-- Editor.js core + tools — pinned to specific versions (not @latest) to
     avoid silent breakage when independently-versioned packages drift out
     of sync with each other. -->
<script src="https://cdn.jsdelivr.net/npm/@editorjs/editorjs@2.31.6"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/header@2.8.9"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/list@2.0.9"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/paragraph@2.11.7"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/quote@2.7.6"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/underline@1.2.1"></script>
<script src="https://cdn.jsdelivr.net/npm/@editorjs/table@2.4.6"></script>
<script src="../vendor/image-tool.js"></script>
<script src="../vendor/gallery-tool.js"></script>
<script src="../vendor/download-tool.js"></script>
<script src="../vendor/section-tool.js"></script>
<script src="../vendor/map-tool.js"></script>
<script src="../vendor/facebook-tool.js"></script>
<script src="../vendor/tile-tool.js"></script>
<script src="../vendor/pricing-tool.js"></script>
<script src="../vendor/card-tool.js"></script>
<script src="../vendor/filelink-tool.js"></script>
<script src="../vendor/embed-tool.js"></script>
<script src="../vendor/pdf-tool.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@calumk/editorjs-columns@0.3.2"></script>
<script src="../vendor/columns-tool.js"></script>
<script src="../vendor/button-tool.js"></script>
<script src="../vendor/social-tool.js"></script>
<script src="../vendor/form-tool.js"></script>
<script src="../vendor/author-tool.js"></script>
<?php if (sonaFeature('menus')): ?><script src="../vendor/menu-tool.js"></script><?php endif; ?>
<script src="../vendor/alignment-tune.js"></script>
<script src="../vendor/table-layout-tune.js"></script>
<script src="../vendor/code-tool.js"></script>
<script src="../vendor/video-embed-tool.js"></script>
<script src="../vendor/emoji-inline-tool.js"></script>

<script>
    // List of available forms from /forms/, injected server-side.
    // The FormTool reads this to populate its dropdown.
    window.SONA_FORMS = <?php echo json_encode(getAvailableForms()); ?>;

    // List of available authors, injected server-side.
    // The AuthorTool reads this to populate its dropdown.
    window.SONA_AUTHORS = <?php
    echo json_encode(array_map(function ($a) {
        return ['filename' => $a['filename'], 'name' => $a['name'] ?? $a['filename']];
    }, getAllAuthors()));
    ?>;

    // List of menus (and their sections), injected server-side for the MenuTool.
    window.SONA_MENUS = <?php
    echo json_encode(!sonaFeature('menus') ? [] : array_map(function ($m) {
        return [
            'id'       => $m['id'],
            'name'     => $m['name'],
            'sections' => array_map(fn($s) => ['id' => $s['id'], 'heading' => $s['heading']], $m['sections']),
        ];
    }, getAllMenus()), JSON_HEX_TAG | JSON_HEX_AMP);
    ?>;
</script>

<script>
    // Whether the current user is the DEVELOPER (3.8; was the manager). Drives developer-only tools
    // (the Embed code block). Editors get false, so the block isn't registered
    // for them — and the server independently rejects embed changes from them.
    // Embed (raw HTML) tool: developer only (3.8). Name kept for existing JS.
    const IS_MANAGER = <?php echo isDeveloper() ? 'true' : 'false'; ?>;

    // Existing content from PHP. Older pages may have plain text/HTML saved
    // as a string (from before Editor.js was added) rather than block JSON —
    // detect and convert that case so nothing breaks on existing content.
    const rawContent = <?php echo json_encode($page['content']); ?>;
    let initialData = { blocks: [] };

    if (rawContent) {
        try {
            const parsed = JSON.parse(rawContent);
            if (parsed && Array.isArray(parsed.blocks)) {
                initialData = parsed;
            } else {
                throw new Error('Not block-format JSON');
            }
        } catch (e) {
            // Legacy plain text/HTML — wrap it as a single paragraph block
            initialData = {
                blocks: [
                    { type: 'paragraph', data: { text: rawContent } }
                ]
            };
        }
    }

    // Tools available INSIDE a column block.
    // Deliberately kept as a separate object — do NOT reference main_tools here
    // or you will create a circular reference and crash the editor.
    const column_tools = {
        alignment: { class: AlignmentTune },
        header: { class: Header, inlineToolbar: true, config: { levels: [1, 2, 3, 4], defaultLevel: 2 }, tunes: ['alignment'] },
        list: { class: EditorjsList, inlineToolbar: true },
        paragraph: { class: Paragraph, inlineToolbar: true, tunes: ['alignment'] },
        quote: { class: Quote, inlineToolbar: true },
        underline: Underline,
        image: { class: ImageTool },
        gallery: { class: GalleryTool },
        download: { class: DownloadTool },
        sectionStart: { class: SectionStartTool },
        sectionEnd: { class: SectionEndTool },
        map: { class: MapTool },
        facebook: { class: FacebookTool },
        tile: { class: TileTool },
        pricing: { class: PricingCardTool },
        card: { class: CardTool },
        filelink: { class: FileLinkTool },
        video: VideoEmbedTool,
        button: ButtonTool,
        social: SocialTool,
        form: FormTool,
        author: AuthorTool,
        <?php if (sonaFeature('menus')): ?>menu: MenuTool,<?php endif; ?>
        code: CodeTool,
        emoji: { class: EmojiInlineTool },
    };

    // Manager-only: the raw Embed code block. Registered ONLY when the current
    // user is the manager, so editors never see it in the toolbar. (The server
    // also rejects embed changes from editors — UI hiding isn't the security.)
    if (IS_MANAGER) {
        column_tools.embed = { class: EmbedCodeTool, config: { canEdit: true } };
    }

    // Inline PDF viewer — available to everyone (it just displays an uploaded
    // file via the browser's native viewer; no raw-code security concern).
    column_tools.pdf = { class: PdfTool };

    // Unsaved-changes guard (3.5): the admin bar now links to every section,
    // so warn before leaving a page with edits that haven't been saved.
    // Some blocks report a change while they first draw, so only count changes
    // once the editor has finished loading.
    window.sonaPageDirty = false;
    let sonaTrackChanges = false;
    const editor = new EditorJS({
        holder: 'editorjs',
        onChange: function () { if (sonaTrackChanges) window.sonaPageDirty = true; },
        data: initialData,
        tools: {
            alignment: { class: AlignmentTune },
            header: { class: Header, inlineToolbar: true, config: { levels: [1, 2, 3, 4], defaultLevel: 2 }, tunes: ['alignment'] },
            list: { class: EditorjsList, inlineToolbar: true },
            paragraph: { class: Paragraph, inlineToolbar: true, tunes: ['alignment'] },
            // Table (3.6): top level only, not inside Columns (too cramped).
            // The tune picks the phone layout: stacked cards or sideways scroll.
            tableLayout: { class: TableLayoutTune },
            table: { class: Table, inlineToolbar: true, config: { withHeadings: true, rows: 2, cols: 3 }, tunes: ['tableLayout'] },
            quote: { class: Quote, inlineToolbar: true },
            underline: Underline,
            image: { class: ImageTool },
            gallery: { class: GalleryTool },
            download: { class: DownloadTool },
            sectionStart: { class: SectionStartTool },
            sectionEnd: { class: SectionEndTool },
            map: { class: MapTool },
            facebook: { class: FacebookTool },
            tile: { class: TileTool },
            pricing: { class: PricingCardTool },
            card: { class: CardTool },
            filelink: { class: FileLinkTool },
            columns: {
                // SonaColumnsTool = the columns plugin extended to 2–5 columns
                class: window.SonaColumnsTool || editorjsColumns,
                config: {
                    EditorJsLibrary: EditorJS,
                    tools: column_tools
                }
            },
            video: VideoEmbedTool,
            button: ButtonTool,
            social: SocialTool,
            form: FormTool,
            author: AuthorTool,
            <?php if (sonaFeature('menus')): ?>menu: MenuTool,<?php endif; ?>
            code: CodeTool,
            emoji: { class: EmojiInlineTool },
            // Registered for everyone so an editor can RENDER a page that already
            // contains a manager's embed — but canEdit is false for editors, so
            // they get a read-only view and cannot alter it. The server also
            // rejects any embed change from a non-manager on save.
            embed: { class: EmbedCodeTool, config: { canEdit: IS_MANAGER } },
            pdf: { class: PdfTool }
        },
        placeholder: 'Start writing your page content here...'
    });

    // ── Social share (OG) image upload ──
    // Reuses the same upload.php endpoint as the Editor.js Image tool.
    // On file select, POST the file, store the returned URL in the hidden
    // og_image field, and show a preview.
    //
    // Reusable image uploader: wires a file input to upload.php, stores the
    // returned URL in a hidden field, shows a preview, and supports removal.
    // Used for both the Social Share image and the Hero image.
    function wireImageUploader(fileId, hiddenId, previewId, clearId, previewAlt) {
        const fileInput = document.getElementById(fileId);
        const hidden    = document.getElementById(hiddenId);
        const preview   = document.getElementById(previewId);
        const clearBtn  = document.getElementById(clearId);

        if (!fileInput) return;

        fileInput.addEventListener('change', function () {
            const file = fileInput.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('image', file); // upload.php expects field name "image"

            fileInput.disabled = true;

            fetch('upload.php', { method: 'POST', body: formData })
                .then((r) => r.json())
                .then((data) => {
                    if (data && data.success === 1 && data.file && data.file.url) {
                        hidden.value = data.file.url;
                        preview.innerHTML = '<img src="' + data.file.url + '" alt="' + previewAlt + '">';
                        clearBtn.style.display = '';
                    } else {
                        alert('Image upload failed. Please try a different file.');
                    }
                })
                .catch(() => alert('Image upload failed. Please try again.'))
                .finally(() => {
                    fileInput.disabled = false;
                    fileInput.value = ''; // reset so the same file can be re-picked
                });
        });

        clearBtn.addEventListener('click', function () {
            hidden.value = '';
            preview.innerHTML = '';
            clearBtn.style.display = 'none';
        });
    }

    wireImageUploader('og_image_file', 'og_image', 'og_image_preview', 'og_image_clear', 'Social share preview');
    wireImageUploader('hero_image_file', 'hero_image', 'hero_image_preview', 'hero_image_clear', 'Hero image preview');

    // Serialize Editor.js blocks into the hidden 'content' field before the
    // form submits. editor.save() is async, so we intercept submit, stop it,
    // wait for the save, then submit the form programmatically.
    editor.isReady.then(function () {
        setTimeout(function () { sonaTrackChanges = true; window.sonaPageDirty = false; }, 800);
    });
    document.querySelector('form').addEventListener('input', function () { if (sonaTrackChanges) window.sonaPageDirty = true; });
    window.addEventListener('beforeunload', function (e) {
        if (window.sonaPageDirty) { e.preventDefault(); e.returnValue = ''; }
    });

    document.querySelector('form').addEventListener('submit', function (event) {
        event.preventDefault();
        const form = event.target;
        window.sonaPageDirty = false;

        editor.save().then((outputData) => {
            document.getElementById('content').value = JSON.stringify(outputData);
            form.submit();
        }).catch((error) => {
            alert('Could not save editor content — please try again.');
            console.error('Editor.js save failed:', error);
        });
    });
</script>

<?php require __DIR__ . '/footer.php'; ?>

</body>
</html>