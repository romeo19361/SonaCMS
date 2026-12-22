<?php
// /SonaCMS/app/functions.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Core helper functions for reading and writing page content.
// Relies on constants defined in paths.php — require that first.
//
// SELF-GUARDING: the whole file is wrapped so it can be included more than once
// per request (e.g. by a page directly and transitively via another include)
// without a "cannot redeclare" fatal. Same robustness pattern as paths.php.
if (!defined('SONA_FUNCTIONS_LOADED')) {
    define('SONA_FUNCTIONS_LOADED', true);

    /**
     * Return an array of all pages in the content directory.
     * Each entry includes the filename (without .json) plus the decoded JSON fields.
     *
     * @return array
     */
    function getAllPages(): array
    {
        $pages = [];

        if (!is_dir(PAGES_DIR)) {
            return $pages;
        }

        $files = glob(PAGES_DIR . '/*.json');

        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);

            if (!is_array($data)) {
                // Skip malformed JSON rather than letting it break the whole listing
                continue;
            }

            $data['filename'] = basename($file, '.json');
            $pages[] = $data;
        }

        return $pages;
    }

    /**
     * Return a single page's data by filename (without .json extension).
     *
     * @param string $filename
     * @return array|null
     */
    function getPage(string $filename): ?array
    {
        $path = PAGES_DIR . '/' . basename($filename) . '.json';

        if (!file_exists($path)) {
            return null;
        }

        $data = json_decode(file_get_contents($path), true);

        if (!is_array($data)) {
            return null;
        }

        $data['filename'] = basename($filename);
        return $data;
    }

    /**
     * Save a page's data to disk as JSON.
     *
     * @param string $filename Filename without extension, e.g. "about-us"
     * @param array $data Page fields (title, slug, content, meta_description, date, status)
     * @return bool
     */
    function savePage(string $filename, array $data): bool
    {
        if (!is_dir(PAGES_DIR)) {
            mkdir(PAGES_DIR, 0755, true);
        }

        // filename is metadata for listing only — don't persist it inside the JSON body
        unset($data['filename']);

        $path = PAGES_DIR . '/' . basename($filename) . '.json';

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return false;
        }

        return file_put_contents($path, $json) !== false;
    }

    /**
     * Build a nested tree of pages based on each page's 'page_parent' field.
     * 'page_parent' holds the filename (without extension) of the parent page,
     * or an empty string/missing for top-level pages.
     *
     * Each page in the returned tree gets a 'children' key containing its
     * direct child pages (recursively nested the same way).
     *
     * Orphaned pages (page_parent set to a filename that doesn't exist, or a
     * circular reference) fall back to top-level rather than being dropped,
     * so content never silently disappears from the admin listing.
     *
     * @param array $pages Flat array as returned by getAllPages()
     * @param string $parentFilename The parent to build children for (empty = top-level)
     * @param array $ancestry Filenames already visited on this branch, to guard against cycles
     * @return array
     */
    function buildPageTree(array $pages, string $parentFilename = '', array $ancestry = []): array
    {
        $tree = [];

        foreach ($pages as $page) {
            $pageParent = $page['page_parent'] ?? '';
            $filename = $page['filename'] ?? '';

            if ($pageParent !== $parentFilename) {
                continue;
            }

            // Guard against circular parent references (A -> B -> A)
            if (in_array($filename, $ancestry, true)) {
                continue;
            }

            $page['children'] = buildPageTree($pages, $filename, array_merge($ancestry, [$filename]));
            $tree[] = $page;
        }

        // Sort siblings by page_order (ascending), defaulting to 99 if not set
        usort($tree, function (array $a, array $b): int {
            $orderA = isset($a['page_order']) ? (int)$a['page_order'] : 99;
            $orderB = isset($b['page_order']) ? (int)$b['page_order'] : 99;
            return $orderA <=> $orderB;
        });

        return $tree;
    }

    /**
     * Return all pages as a nested tree, ready for hierarchical display.
     * Pages whose page_parent points at a non-existent filename are treated
     * as top-level, so nothing gets lost due to a stale/broken reference.
     *
     * @return array
     */
    function getPageTree(): array
    {
        $pages = getAllPages();

        $validFilenames = array_column($pages, 'filename');

        foreach ($pages as &$page) {
            $parent = $page['page_parent'] ?? '';
            if ($parent !== '' && !in_array($parent, $validFilenames, true)) {
                // Parent no longer exists — treat as top-level instead of hiding it
                $page['page_parent'] = '';
            }
        }
        unset($page);

        return buildPageTree($pages);
    }

    /**
     * Delete a page's JSON file by filename (without extension).
     *
     * @param string $filename
     * @return bool
     */
    function deletePage(string $filename): bool
    {
        $path = PAGES_DIR . '/' . basename($filename) . '.json';

        if (!file_exists($path)) {
            return false;
        }

        return unlink($path);
    }

    /**
     * Normalise a string into a clean URL slug / filename.
     *
     * Rules:
     *   - lowercased
     *   - leading/trailing whitespace trimmed
     *   - spaces (and runs of whitespace) become single hyphens
     *   - anything that isn't a letter, number or hyphen is stripped
     *   - runs of hyphens collapse to one; leading/trailing hyphens removed
     *
     * Examples: "About Us" -> "about-us", "My Page!!" -> "my-page",
     *           "  Café  Menu  " -> "caf-menu" (non-ASCII stripped).
     *
     * @param string $str  The raw input (e.g. a slug or filename field).
     * @return string      The normalised slug (may be '' if nothing usable).
     */
    function slugify(string $str): string
    {
        $str = strtolower(trim($str));
        // Convert any run of whitespace to a single hyphen
        $str = preg_replace('/\s+/', '-', $str);
        // Strip anything that isn't a-z, 0-9 or hyphen
        $str = preg_replace('/[^a-z0-9-]/', '', $str);
        // Collapse multiple hyphens into one
        $str = preg_replace('/-+/', '-', $str);
        // Trim stray hyphens from the ends
        return trim($str, '-');
    }

    /**
     * Return a page matching a full hierarchical URL path, e.g. "blog/my-post".
     * Walks all pages, builds each one's full URL via parent chain, and compares.
     *
     * @param string $path         URL path, with or without leading slash.
     * @param bool   $publishedOnly  Exclude drafts (default true for frontend).
     * @return array|null
     */
    function getPageByPath(string $path, bool $publishedOnly = true): ?array
    {
        $path = trim($path, '/');
        if ($path === '') $path = 'home';

        $pages = getAllPages();

        $byFilename = [];
        foreach ($pages as $p) {
            $byFilename[$p['filename']] = $p;
        }

        foreach ($pages as $page) {
            if ($publishedOnly && ($page['status'] ?? '') !== 'published') {
                continue;
            }

            $parts   = [];
            $current = $page;
            $visited = [];

            while ($current) {
                $fn = $current['filename'] ?? '';
                if (isset($visited[$fn])) break;
                $visited[$fn] = true;
                array_unshift($parts, $current['slug'] ?? '');
                $parentFn = $current['page_parent'] ?? '';
                $current  = ($parentFn !== '' && isset($byFilename[$parentFn]))
                    ? $byFilename[$parentFn]
                    : null;
            }

            $builtPath = implode('/', array_filter($parts));

            if ($builtPath === $path) {
                return $page;
            }
        }

        // Fall back to bare slug match for flat/legacy slugs
        foreach ($pages as $page) {
            if ($publishedOnly && ($page['status'] ?? '') !== 'published') {
                continue;
            }
            if (($page['slug'] ?? '') === $path) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Find and return a single page by its slug field.
     * Returns null if no page with that slug exists or is published.
     *
     * @param string $slug
     * @param bool $publishedOnly  If true, draft pages are excluded (default for frontend)
     * @return array|null
     */
    function getPageBySlug(string $slug, bool $publishedOnly = true): ?array
    {
        return getPageByPath($slug, $publishedOnly);
    }

    /**
     * Returns the inline SVG for a social network icon (matches social-tool.js).
     * Unknown keys return an empty string. Colours are the networks' own.
     */
    function sonaSocialIcon(string $key): string
    {
        static $icons = [
            'facebook'  => '<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><circle cx="20" cy="20" r="20" fill="#1877F2"/><path fill="#fff" d="M22 39.7V23h4.6l.7-5H22v-3c0-1.5.6-2.5 2.7-2.5h2.7V8.1c-.6-.1-2.2-.2-3.9-.2-4.4 0-6.6 2.6-6.6 7V18h-4.1v5H17v16.7z"/></svg>',
            'instagram' => '<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><circle cx="20" cy="20" r="20" fill="#E1306C"/><rect x="11" y="11" width="18" height="18" rx="5.5" fill="none" stroke="#fff" stroke-width="2.4"/><circle cx="20" cy="20" r="4.4" fill="none" stroke="#fff" stroke-width="2.4"/><circle cx="25.4" cy="14.6" r="1.4" fill="#fff"/></svg>',
        ];
        return $icons[$key] ?? '';
    }

    /**
     * Returns an inline SVG for a curated tile icon (matches tile-tool.js).
     * Unknown keys fall back to 'star'. Colour is inherited via currentColor.
     */
    function sonaTileIcon(string $key): string
    {
        static $icons = [
            'flag'      => '<path d="M6 3v18M6 4h11l-2 4 2 4H6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
            'ball'      => '<circle cx="12" cy="10" r="7" stroke="currentColor" stroke-width="2" fill="none"/><path d="M9 20h6M12 17v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
            'dining'    => '<path d="M6 3v8a2 2 0 004 0V3M8 11v10M16 3c-1.5 0-2 2-2 4s.5 3 2 3 2-1 2-3-.5-4-2-4zM16 14v7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
            'trophy'    => '<path d="M8 4h8v5a4 4 0 01-8 0V4zM8 6H5v2a3 3 0 003 3M16 6h3v2a3 3 0 01-3 3M10 15h4M9 20h6M12 15v5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
            'card'      => '<rect x="3" y="6" width="18" height="12" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="8" cy="11" r="1.5" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M13 10h5M13 13h5M6 15h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
            'calendar'  => '<rect x="4" y="5" width="16" height="15" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><path d="M4 9h16M9 3v4M15 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
            'clock'     => '<circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="2" fill="none"/><path d="M12 8v4l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
            'phone'     => '<path d="M5 4h4l2 5-3 2a11 11 0 005 5l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"/>',
            'email'     => '<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2" fill="none"/><path d="M4 7l8 6 8-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
            'location'  => '<path d="M12 21s-6-5.686-6-10a6 6 0 1112 0c0 4.314-6 10-6 10z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"/><circle cx="12" cy="11" r="2" stroke="currentColor" stroke-width="2" fill="none"/>',
            'people'    => '<circle cx="9" cy="8" r="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M3 20a6 6 0 0112 0M16 6a3 3 0 010 6M18 20a6 6 0 00-3-5.2" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/>',
            'handshake' => '<path d="M3 12l4-4 5 3 2-2 4 4M12 11l-2 2M20 8l-4 4-2-1M8 20l-4-4M4 8v8M20 8v8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
            'star'      => '<path d="M12 3l2.7 5.5 6 .9-4.3 4.2 1 6-5.4-2.8-5.4 2.8 1-6L3.3 9.4l6-.9z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"/>',
            'info'      => '<circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" fill="none"/><path d="M12 11v5M12 8h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
            'camera'    => '<path d="M3 8a2 2 0 012-2h2l1.5-2h7L18 6h1a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V8z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"/><circle cx="12" cy="12.5" r="3.5" stroke="currentColor" stroke-width="2" fill="none"/>',
            'cart'      => '<path d="M3 4h2l2.5 12h10l2-8H6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/><circle cx="9" cy="20" r="1.4" fill="currentColor"/><circle cx="17" cy="20" r="1.4" fill="currentColor"/>',
            'gift'      => '<rect x="4" y="9" width="16" height="11" rx="1" stroke="currentColor" stroke-width="2" fill="none"/><path d="M4 13h16M12 9v11M12 9C10 9 8 8 8 6s2-2 4 3c2-5 4-4 4-2s-2 2-4 2z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" fill="none"/>',
            'music'     => '<path d="M9 18V5l10-2v13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/><circle cx="6" cy="18" r="3" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="16" cy="16" r="3" stroke="currentColor" stroke-width="2" fill="none"/>',
            'parking'   => '<rect x="4" y="4" width="16" height="16" rx="3" stroke="currentColor" stroke-width="2" fill="none"/><path d="M9 17V8h4a3 3 0 010 6H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
            'home'      => '<path d="M4 11l8-7 8 7M6 10v9h12v-9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>',
        ];
        $inner = $icons[$key] ?? $icons['star'];
        return '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg>';
    }

    /**
     * Build a data-track="…" attribute for an outgoing link: a plain-English
     * label ("Book now Button Click") that analytics can read — Tecky Stats,
     * the GA bridge in /js/track.js, or anything else. Inert when unused.
     *
     * The label is cleaned (tags stripped, entities decoded, whitespace
     * collapsed), capped at 100 characters (GA4's limit for a parameter value)
     * and escaped once for the attribute.
     *
     * @param string $name  The visible name (button text, title, file name…). May be ''.
     * @param string $kind  What kind of link it is, e.g. "Button Click".
     * @return string        ' data-track="…"' (with a leading space).
     */
    function sonaTrackAttr(string $name, string $kind): string
    {
        $name = html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        // Trim the NAME, never the kind, so "… Button Click" always survives.
        $room = 100 - strlen($kind) - 1;
        if (function_exists('mb_strlen') && mb_strlen($name, 'UTF-8') > $room) {
            $name = rtrim(mb_substr($name, 0, $room, 'UTF-8'));
        } elseif (!function_exists('mb_strlen') && strlen($name) > $room) {
            $name = rtrim(substr($name, 0, $room));
        }
        $label = trim($name . ' ' . $kind);
        return ' data-track="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Add data-track labels to the links inside a text block's HTML
     * (paragraphs, headings, list items, quotes), labelled from the link
     * text: "{text} Link Click", or "{text} File Click" for the
     * link-to-file tool (class cms-filelink). Done at render time, so links
     * in pages saved before this feature get labels without a re-save.
     * A link that already carries data-track is left exactly as it is.
     */
    function sonaTrackInlineLinks(string $html): string
    {
        if (stripos($html, '<a') === false) {
            return $html;
        }
        return preg_replace_callback(
            '~<a\b([^>]*)>(.*?)</a>~is',
            function ($m) {
                if (stripos($m[1], 'data-track') !== false) {
                    return $m[0];
                }
                $kind = preg_match('~class\s*=\s*["\'][^"\']*\bcms-filelink\b~i', $m[1])
                    ? 'File Click' : 'Link Click';
                return '<a' . $m[1] . sonaTrackAttr($m[2], $kind) . '>' . $m[2] . '</a>';
            },
            $html
        );
    }

    /**
     * Render Editor.js block JSON as HTML for frontend output.
     * Handles all block types used in editor.php.
     * Returns a safe HTML string ready to echo directly into a page.
     *
     * @param string $json  The raw JSON string stored in the 'content' field
     * @return string
     */
    function renderContent(string|array $json): string
    {
        // The editor stores content as a JSON *string*. Accept an already-decoded
        // array too (e.g. a hand-written page file), rather than fatally erroring.
        if (is_array($json)) {
            $json = json_encode($json);
        }

        if (empty($json)) {
            return '';
        }

        $data = json_decode($json, true);

        if (!isset($data['blocks']) || !is_array($data['blocks'])) {
            // Legacy plain-text content stored before Editor.js was added
            return '<p>' . nl2br(htmlspecialchars($json)) . '</p>';
        }

        $html = '';

        // Tracks whether we're currently inside an open coloured section, so a
        // "Section End" (or the end of the page) knows to close the wrapping <div>.
        $sectionOpen = false;

        foreach ($data['blocks'] as $block) {
            $type = $block['type'] ?? '';
            $d    = $block['data'] ?? [];

            // Read the alignment block-tune, if present. Stored as
            // block.tunes.alignment.alignment = 'left'|'center'|'right'|'justify'.
            $alignment = $block['tunes']['alignment']['alignment'] ?? '';
            $alignClass = in_array($alignment, ['left', 'center', 'right', 'justify'], true)
                ? ' class="cms-align-' . $alignment . '"'
                : '';

            switch ($type) {

                case 'sectionStart':
                    // Close any already-open section first (author nested/forgot an end)
                    if ($sectionOpen) {
                        $html .= '</div></div>';
                        $sectionOpen = false;
                    }
                    $preset = $d['preset'] ?? '';
                    $hex    = $d['hex'] ?? '';

                    $classAttr = ' class="cms-section';
                    if ($preset !== '' && preg_match('/^[a-z]+$/', $preset)) {
                        $classAttr .= ' cms-section--' . $preset;
                    }
                    $classAttr .= '"';

                    // Hex escape hatch — only accept a valid #rgb/#rrggbb value
                    $styleAttr = '';
                    if ($hex !== '' && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex)) {
                        $styleAttr = ' style="background-color: ' . htmlspecialchars($hex, ENT_QUOTES) . ';"';
                    }

                    // Outer full-width band; inner keeps content aligned to site width
                    $html .= '<div' . $classAttr . $styleAttr . '><div class="cms-section__inner">';
                    $sectionOpen = true;
                    break;

                case 'sectionEnd':
                    if ($sectionOpen) {
                        $html .= '</div></div>';
                        $sectionOpen = false;
                    }
                    break;

                case 'paragraph':
                    $html .= '<p' . $alignClass . '>' . sonaTrackInlineLinks($d['text'] ?? '') . '</p>';
                    break;

                case 'header':
                    $level = (int) ($d['level'] ?? 2);
                    $level = max(1, min(6, $level)); // clamp 1-6
                    // Editor.js already HTML-encodes its text and may include
                    // inline formatting tags (<b>, <i>, <a>). Output as-is rather
                    // than re-escaping, which would double-encode entities (& -> &amp;).
                    $html .= "<h{$level}{$alignClass}>" . sonaTrackInlineLinks($d['text'] ?? '') . "</h{$level}>";
                    break;

                case 'list':
                    $style = ($d['style'] ?? 'unordered') === 'ordered' ? 'ol' : 'ul';
                    $html .= "<{$style}>";
                    foreach ($d['items'] ?? [] as $item) {
                        // Items may be plain strings or nested objects depending on list version
                        $text = is_array($item) ? ($item['content'] ?? '') : $item;
                        $html .= '<li>' . sonaTrackInlineLinks((string) $text) . '</li>';
                    }
                    $html .= "</{$style}>";
                    break;

                case 'table':
                    // Table block (3.6), from @editorjs/table. Rows are arrays of
                    // cell HTML (Editor.js-encoded, may hold <b>/<i>/<a>), handled
                    // exactly like paragraph text.
                    $rows = array_values(array_filter(
                        (array) ($d['content'] ?? []),
                        'is_array'
                    ));
                    if (!$rows) {
                        break;
                    }
                    $withHeadings = !empty($d['withHeadings']) && count($rows) > 1;
                    // Phones: 'stack' turns each row into a card labelled with the
                    // headings; 'scroll' swipes sideways. Stacking needs headings,
                    // so a table without them always scrolls.
                    $mode = ($block['tunes']['tableLayout']['mode'] ?? 'stack') === 'scroll' ? 'scroll' : 'stack';
                    if (!$withHeadings) {
                        $mode = 'scroll';
                    }
                    $labels = [];
                    $html .= '<div class="cms-table cms-table--' . $mode . '"><table>';
                    if ($withHeadings) {
                        $head = array_shift($rows);
                        $html .= '<thead><tr>';
                        foreach ($head as $cell) {
                            $cell = (string) $cell;
                            $labels[] = htmlspecialchars(
                                trim(html_entity_decode(strip_tags($cell), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                                ENT_QUOTES, 'UTF-8'
                            );
                            $html .= '<th scope="col">' . sonaTrackInlineLinks($cell) . '</th>';
                        }
                        $html .= '</tr></thead>';
                    }
                    $html .= '<tbody>';
                    foreach ($rows as $row) {
                        $html .= '<tr>';
                        foreach (array_values($row) as $i => $cell) {
                            $label = $labels[$i] ?? '';
                            $html .= '<td' . ($label !== '' ? ' data-label="' . $label . '"' : '') . '>'
                                . sonaTrackInlineLinks((string) $cell) . '</td>';
                        }
                        $html .= '</tr>';
                    }
                    $html .= '</tbody></table></div>';
                    break;

                case 'quote':
                    $caption = $d['caption'] ?? '';
                    $html .= '<blockquote>';
                    $html .= '<p>' . sonaTrackInlineLinks($d['text'] ?? '') . '</p>';
                    if ($caption !== '') {
                        $html .= '<cite>' . sonaTrackInlineLinks($caption) . '</cite>';
                    }
                    $html .= '</blockquote>';
                    break;

                case 'image':
                    $url        = htmlspecialchars($d['file']['url'] ?? '');
                    $caption    = $d['caption'] ?? ''; // Editor.js-encoded; raw for figcaption
                    $captionAlt = htmlspecialchars(strip_tags($caption)); // safe for alt attribute
                    $mode       = $d['mode'] ?? 'none';
                    $linkUrl    = htmlspecialchars($d['linkUrl'] ?? '', ENT_QUOTES);
                    if ($url !== '') {
                        $imgTag = '<img src="' . $url . '" alt="' . $captionAlt . '" style="max-width:100%;">';

                        // Wrap the image according to its mode:
                        //  - link:     clickable anchor to the given URL (new tab)
                        //  - lightbox: anchor flagged for the frontend lightbox script
                        //  - none:     plain image
                        if ($mode === 'link' && $linkUrl !== '') {
                            // Open in a new tab only if the author chose to. rel="noopener"
                            // is a security must whenever target="_blank" is used.
                            $newTab = !isset($d['newTab']) || $d['newTab'] === true;
                            $attrs = $newTab ? ' target="_blank" rel="noopener"' : '';
                            $imgName = $caption !== '' ? $caption : basename(parse_url($d['file']['url'] ?? '', PHP_URL_PATH) ?: '');
                            $inner = '<a href="' . $linkUrl . '"' . $attrs . sonaTrackAttr($imgName, 'Image Click') . '>' . $imgTag . '</a>';
                        } elseif ($mode === 'lightbox') {
                            $capAttr = $captionAlt !== '' ? ' data-caption="' . $captionAlt . '"' : '';
                            $inner = '<a href="' . $url . '" class="cms-lightbox" data-lightbox="1"' . $capAttr . '>' . $imgTag . '</a>';
                        } else {
                            $inner = $imgTag;
                        }

                        // Alignment and size now live in the image block's own data
                        // (not the shared tune), so the editor can preview them live.
                        $figClasses = ['cms-figure'];
                        $imgAlign = $d['align'] ?? 'left';
                        if (in_array($imgAlign, ['left', 'center', 'right'], true)) {
                            $figClasses[] = 'cms-align-' . $imgAlign;
                        }
                        // Size: small / medium / large / xlarge. Legacy 'full' maps
                        // to 'xlarge' (both full width) so older saves still render.
                        $size = $d['size'] ?? 'xlarge';
                        if ($size === 'full') {
                            $size = 'xlarge';
                        }
                        if (in_array($size, ['small', 'medium', 'large', 'xlarge'], true)) {
                            $figClasses[] = 'cms-figure--' . $size;
                        }
                        $figClass = ' class="' . implode(' ', $figClasses) . '"';
                        $html .= '<figure' . $figClass . '>' . $inner;
                        if ($caption !== '') {
                            $html .= '<figcaption>' . $caption . '</figcaption>';
                        }
                        $html .= '</figure>';
                    }
                    break;

                case 'gallery':
                    $images = (isset($d['images']) && is_array($d['images'])) ? $d['images'] : [];
                    if (!empty($images)) {
                        // Unique ID groups this gallery's images so the lightbox knows
                        // which images to navigate between. Static counter = one ID per
                        // gallery block on the page.
                        static $galleryCounter = 0;
                        $galleryCounter++;
                        $gid = 'g' . $galleryCounter;

                        $html .= '<div class="cms-block cms-block--gallery"><div class="cms-gallery">';
                        $i = 0;
                        foreach ($images as $image) {
                            $imgUrl = htmlspecialchars($image['url'] ?? '', ENT_QUOTES);
                            if ($imgUrl === '') continue;
                            $cap    = htmlspecialchars(strip_tags($image['caption'] ?? ''), ENT_QUOTES);
                            $capAttr = $cap !== '' ? ' data-caption="' . $cap . '"' : '';

                            $html .= '<a class="cms-gallery__item cms-lightbox" href="' . $imgUrl . '"'
                                . ' data-gallery="' . $gid . '" data-index="' . $i . '"' . $capAttr . '>'
                                . '<img src="' . $imgUrl . '" alt="' . $cap . '" loading="lazy">'
                                . '</a>';
                            $i++;
                        }
                        $html .= '</div></div>';
                    }
                    break;

                case 'download':
                    $fileUrl = htmlspecialchars($d['url'] ?? '', ENT_QUOTES);
                    if ($fileUrl !== '') {
                        $fileName = htmlspecialchars($d['name'] ?? 'Download');
                        $label    = trim($d['label'] ?? '');
                        $linkText = htmlspecialchars($label !== '' ? $label : ($d['name'] ?? 'Download'));

                        // Human-readable size
                        $size = (int)($d['size'] ?? 0);
                        $sizeStr = '';
                        if ($size > 0) {
                            $kb = $size / 1024;
                            $sizeStr = $kb < 1024
                                ? round($kb) . ' KB'
                                : round($kb / 1024, 1) . ' MB';
                        }

                        // File extension for a small type hint
                        $ext = strtoupper(pathinfo($d['name'] ?? '', PATHINFO_EXTENSION));

                        $meta = trim($ext . ($ext && $sizeStr ? ', ' : '') . $sizeStr);
                        $metaHtml = $meta !== '' ? ' <span class="cms-download__meta">(' . htmlspecialchars($meta) . ')</span>' : '';

                        $html .= '<div class="cms-block cms-block--download">'
                            . '<a class="cms-download" href="' . $fileUrl . '" download' . sonaTrackAttr($d['name'] ?? '', 'Download') . '>'
                            . '<span class="cms-download__icon" aria-hidden="true">&#8681;</span>'
                            . '<span class="cms-download__text">' . $linkText . $metaHtml . '</span>'
                            . '</a></div>';
                    }
                    break;

                case 'video':
                    $embedUrl = htmlspecialchars($d['embedUrl'] ?? '');
                    if ($embedUrl !== '') {
                        $html .= '<div style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;max-width:100%;">';
                        $html .= '<iframe src="' . $embedUrl . '" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0;" allowfullscreen allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture"></iframe>';
                        $html .= '</div>';
                    }
                    break;

                case 'map':
                    // Only TRUE Google Maps embed URLs (…/maps/embed?…) render —
                    // those are the only ones Google permits inside an iframe. A
                    // share/place link would just show "refused to connect", so we
                    // don't emit it at all. We build the iframe ourselves; the
                    // author only supplies a URL (the security boundary).
                    $rawMap = trim($d['url'] ?? '');
                    $mapSrc = '';
                    if ($rawMap !== '') {
                        if (preg_match('/src=["\']([^"\']+)["\']/i', $rawMap, $mm)) {
                            $rawMap = $mm[1]; // extract src from a pasted <iframe>
                        }
                        $parts = parse_url($rawMap);
                        $mHost = strtolower($parts['host'] ?? '');
                        $mPath = $parts['path'] ?? '';
                        $schemeOk = isset($parts['scheme']) && in_array(strtolower($parts['scheme']), ['http', 'https'], true);
                        $hostOk = in_array($mHost, ['www.google.com', 'google.com', 'maps.google.com'], true)
                            || (substr($mHost, -11) === '.google.com');
                        if ($schemeOk && $hostOk && strpos($mPath, '/maps/embed') !== false) {
                            $mapSrc = $rawMap;
                        }
                    }
                    if ($mapSrc !== '') {
                        $safeSrc = htmlspecialchars($mapSrc, ENT_QUOTES);
                        $html .= '<div class="cms-map">'
                            . '<iframe src="' . $safeSrc . '" width="100%" height="400" '
                            . 'style="border:0;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" '
                            . 'allowfullscreen></iframe></div>';
                    }
                    break;

                case 'facebook':
                    // Validate it's a facebook.com page URL, then emit the official
                    // Page Plugin markup. The Facebook SDK loader is added once (see
                    // note below). We build the markup — the author only gave a URL.
                    $fbUrl = trim($d['url'] ?? '');
                    $fbHost = strtolower(parse_url($fbUrl, PHP_URL_HOST) ?? '');
                    $fbOk = in_array($fbHost, ['www.facebook.com', 'facebook.com', 'm.facebook.com', 'fb.com', 'fb.me'], true)
                        || (substr($fbHost, -13) === '.facebook.com');
                    if ($fbUrl !== '' && $fbOk) {
                        $fbHeight = (int)($d['height'] ?? 500);
                        if ($fbHeight < 150 || $fbHeight > 1200) { $fbHeight = 500; }
                        $safeUrl = htmlspecialchars($fbUrl, ENT_QUOTES);
                        // The SDK root div is required once per page; the plugin div
                        // renders the feed. A guard flag ensures the SDK loads once.
                        if (!defined('SONA_FB_SDK_EMITTED')) {
                            define('SONA_FB_SDK_EMITTED', true);
                            $html .= '<div id="fb-root"></div>'
                                . '<script async defer crossorigin="anonymous" '
                                . 'src="https://connect.facebook.net/en_US/sdk.js#xfbml=1&version=v19.0"></script>';
                        }
                        $html .= '<div class="cms-facebook">'
                            . '<div class="fb-page" '
                            . 'data-href="' . $safeUrl . '" '
                            . 'data-tabs="timeline" '
                            . 'data-height="' . $fbHeight . '" '
                            . 'data-small-header="false" '
                            . 'data-adapt-container-width="true" '
                            . 'data-hide-cover="false" '
                            . 'data-show-facepile="true">'
                            . '</div></div>';
                    }
                    break;

                case 'tile':
                    $tHeading = trim($d['heading'] ?? '');
                    $tText    = trim($d['text'] ?? '');
                    $tIcon    = $d['icon'] ?? 'flag';
                    // Validate colours — only accept #rgb / #rrggbb, else fall back
                    $circleColor = (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $d['circleColor'] ?? ''))
                        ? $d['circleColor'] : '#5a5f5c';
                    $accentColor = (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $d['accentColor'] ?? ''))
                        ? $d['accentColor'] : '#ffd200';

                    // Optional link — the whole tile becomes clickable. Only allow
                    // safe schemes / relative paths (blocks javascript: etc.).
                    $tUrl = trim($d['url'] ?? '');
                    $tUrlOk = false;
                    if ($tUrl !== '') {
                        if (preg_match('#^/[^/]#', $tUrl) || $tUrl === '/') {
                            $tUrlOk = true; // site-relative path
                        } elseif (preg_match('#^https?://#i', $tUrl) || preg_match('#^mailto:#i', $tUrl) || preg_match('#^tel:#i', $tUrl)) {
                            $tUrlOk = true; // explicit safe scheme
                        }
                    }

                    $tag = $tUrlOk ? 'a' : 'div';
                    $attr = ' class="cms-tile' . ($tUrlOk ? ' cms-tile--link' : '') . '"';
                    if ($tUrlOk) {
                        $attr .= ' href="' . htmlspecialchars($tUrl, ENT_QUOTES) . '"';
                        if (!empty($d['newTab'])) {
                            $attr .= ' target="_blank" rel="noopener"';
                        }
                    }

                    $html .= '<' . $tag . $attr . '>';
                    $html .= '<div class="cms-tile__circle" style="background-color:' . htmlspecialchars($circleColor, ENT_QUOTES) . ';">'
                        . sonaTileIcon($tIcon) . '</div>';
                    if ($tHeading !== '') {
                        $html .= '<h3 class="cms-tile__heading">' . htmlspecialchars($tHeading) . '</h3>';
                    }
                    if ($tText !== '') {
                        $html .= '<p class="cms-tile__text">' . htmlspecialchars($tText) . '</p>';
                    }
                    $html .= '<div class="cms-tile__accent" style="background-color:' . htmlspecialchars($accentColor, ENT_QUOTES) . ';"></div>';
                    $html .= '</' . $tag . '>';
                    break;

                case 'card':
                    // General-purpose card: picture, title, description, button.
                    // With a link, the WHOLE card is the link and the button is
                    // a visual cue inside it (a <span>, never a second link).
                    // A card with no title isn't output at all.
                    $cTitle = trim((string) ($d['title'] ?? ''));
                    if ($cTitle === '') {
                        break;
                    }
                    $cText = trim((string) ($d['text'] ?? ''));
                    $cBtn  = trim((string) ($d['buttonText'] ?? ''));

                    // Picture — domain-independent (strip any stored scheme+host
                    // to a site-relative path), and only relative or http(s).
                    $cImg = trim((string) ($d['image'] ?? ''));
                    if ($cImg !== '' && preg_match('#^https?://[^/]+(/.*)$#i', $cImg, $cim)) {
                        $cImg = $cim[1];
                    }
                    if ($cImg !== '' && !preg_match('#^/#', $cImg) && !preg_match('#^https?://#i', $cImg)) {
                        $cImg = '';
                    }

                    // Link — same rules as tiles: site-relative path or a safe
                    // scheme only (blocks javascript: etc.).
                    $cUrl = trim((string) ($d['url'] ?? ''));
                    $cUrlOk = $cUrl !== '' && (
                            preg_match('#^/[^/]#', $cUrl) || $cUrl === '/'
                            || preg_match('#^https?://#i', $cUrl)
                            || preg_match('#^mailto:#i', $cUrl)
                            || preg_match('#^tel:#i', $cUrl)
                        );

                    // Per-card colour overrides set the CSS variables inline;
                    // without them the site-wide defaults in the stylesheet apply.
                    $cVars = '';
                    foreach (['titleColor' => '--cms-card-title', 'buttonColor' => '--cms-card-button'] as $key => $var) {
                        $hex = $d[$key] ?? '';
                        if (is_string($hex) && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex)) {
                            $cVars .= $var . ':' . $hex . ';';
                        }
                    }

                    $cTag  = $cUrlOk ? 'a' : 'div';
                    $cAttr = ' class="cms-card' . ($cUrlOk ? ' cms-card--link' : '') . '"';
                    if ($cUrlOk) {
                        $cAttr .= ' href="' . htmlspecialchars($cUrl, ENT_QUOTES) . '"';
                        if (!empty($d['newTab'])) {
                            $cAttr .= ' target="_blank" rel="noopener"';
                        }
                        $cAttr .= sonaTrackAttr($cTitle, 'Card Click');
                    }
                    if ($cVars !== '') {
                        $cAttr .= ' style="' . htmlspecialchars($cVars, ENT_QUOTES) . '"';
                    }

                    $html .= '<' . $cTag . $cAttr . '>';
                    if ($cImg !== '') {
                        $html .= '<div class="cms-card__image"><img src="' . htmlspecialchars($cImg, ENT_QUOTES)
                            . '" alt="' . htmlspecialchars($cTitle, ENT_QUOTES) . '" loading="lazy"></div>';
                    }
                    $html .= '<div class="cms-card__body">';
                    $html .= '<h3 class="cms-card__title">' . htmlspecialchars($cTitle) . '</h3>';
                    if ($cText !== '') {
                        $html .= '<p class="cms-card__text">' . nl2br(htmlspecialchars($cText)) . '</p>';
                    }
                    if ($cUrlOk && $cBtn !== '') {
                        $html .= '<span class="cms-card__button">' . htmlspecialchars($cBtn) . '</span>';
                    }
                    $html .= '</div>';
                    $html .= '</' . $cTag . '>';
                    break;

                case 'pricing':
                    $pPlan   = trim($d['plan'] ?? '');
                    $pRibbon = trim($d['ribbon'] ?? '');
                    $pCur    = trim($d['currency'] ?? '');
                    $pAmt    = trim($d['amount'] ?? '');
                    $pPer    = trim($d['period'] ?? '');
                    $pFeatures = is_array($d['features'] ?? null) ? $d['features'] : [];
                    $pBtnText = trim($d['buttonText'] ?? '');
                    $pBtnUrl  = trim($d['buttonUrl'] ?? '');

                    // Validate colours
                    $hdrColor = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $d['headerColor'] ?? '') ? $d['headerColor'] : '#1BA7DE';
                    $ribColor = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $d['ribbonColor'] ?? '') ? $d['ribbonColor'] : '#1d232b';
                    $accColor = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $d['accentColor'] ?? '') ? $d['accentColor'] : '#ffd200';

                    // Validate button URL (relative path or safe scheme)
                    $pBtnOk = false;
                    if ($pBtnUrl !== '') {
                        if (preg_match('#^/[^/]#', $pBtnUrl) || $pBtnUrl === '/'
                            || preg_match('#^https?://#i', $pBtnUrl) || preg_match('#^mailto:#i', $pBtnUrl) || preg_match('#^tel:#i', $pBtnUrl)) {
                            $pBtnOk = true;
                        }
                    }

                    $html .= '<div class="cms-pricing">';

                    // Corner ribbon
                    if ($pRibbon !== '') {
                        $html .= '<div class="cms-pricing__ribbon" style="background-color:' . htmlspecialchars($ribColor, ENT_QUOTES) . ';">'
                            . '<span>' . htmlspecialchars($pRibbon) . '</span></div>';
                    }

                    // Header bar
                    $html .= '<div class="cms-pricing__header" style="background-color:' . htmlspecialchars($hdrColor, ENT_QUOTES) . ';">'
                        . htmlspecialchars($pPlan) . '</div>';

                    $html .= '<div class="cms-pricing__body">';

                    // Price
                    if ($pAmt !== '' || $pCur !== '') {
                        $html .= '<div class="cms-pricing__price">'
                            . '<span class="cms-pricing__cur">' . htmlspecialchars($pCur) . '</span>'
                            . '<span class="cms-pricing__amt">' . htmlspecialchars($pAmt) . '</span>'
                            . '</div>';
                        if ($pPer !== '') {
                            $html .= '<div class="cms-pricing__period">' . htmlspecialchars($pPer) . '</div>';
                        }
                    }

                    // Features
                    if (!empty($pFeatures)) {
                        $html .= '<ul class="cms-pricing__features">';
                        foreach ($pFeatures as $feat) {
                            $feat = trim((string) $feat);
                            if ($feat === '') continue;
                            $html .= '<li class="cms-pricing__feature">'
                                . '<span class="cms-pricing__check" aria-hidden="true">'
                                . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M8 12.5l2.5 2.5L16 9.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                                . '</span>'
                                . '<span class="cms-pricing__feature-text">' . htmlspecialchars($feat) . '</span>'
                                . '</li>';
                        }
                        $html .= '</ul>';
                    }

                    // Button
                    if ($pBtnText !== '' && $pBtnOk) {
                        $target = !empty($d['newTab']) ? ' target="_blank" rel="noopener"' : '';
                        $html .= '<a class="cms-pricing__button" href="' . htmlspecialchars($pBtnUrl, ENT_QUOTES) . '"' . $target . sonaTrackAttr($pPlan, 'Pricing Click') . '>'
                            . htmlspecialchars($pBtnText) . '</a>';
                    }

                    $html .= '</div>'; // body
                    $html .= '<div class="cms-pricing__accent" style="background-color:' . htmlspecialchars($accColor, ENT_QUOTES) . ';"></div>';
                    $html .= '</div>'; // pricing
                    break;

                case 'pdf':
                    // Inline PDF viewer. We output the browser's native PDF embed via
                    // <object>; the browser supplies the viewer chrome (zoom, pages,
                    // download). The inner content is the FALLBACK shown when inline
                    // embedding isn't supported — notably on many mobile browsers — so
                    // it degrades to a clean "open the PDF" link, not a blank frame.
                    $pdfUrl = trim($d['url'] ?? '');
                    // Domain-independent: strip any stored scheme+host to a relative
                    // path (handles legacy/staging URLs), same as og_image/blog images.
                    if ($pdfUrl !== '' && preg_match('#^https?://[^/]+(/.*)$#i', $pdfUrl, $pm)) {
                        $pdfUrl = $pm[1];
                    }
                    // Allow only relative paths or http(s) — never javascript: etc.
                    $pdfOk = $pdfUrl !== '' && (preg_match('#^/#', $pdfUrl) || preg_match('#^https?://#i', $pdfUrl));
                    if ($pdfOk) {
                        $pdfSafe = htmlspecialchars($pdfUrl, ENT_QUOTES);
                        $pdfName = htmlspecialchars($d['name'] ?? 'PDF');
                        $pdfH    = (int)($d['height'] ?? 600);
                        if ($pdfH < 200)  { $pdfH = 200; }
                        if ($pdfH > 2000) { $pdfH = 2000; }
                        $html .= '<div class="cms-pdf">'
                            . '<object class="cms-pdf__object" data="' . $pdfSafe . '" '
                            . 'type="application/pdf" style="width:100%;height:' . $pdfH . 'px;">'
                            . '<div class="cms-pdf__fallback">'
                            . '<p>This PDF can&rsquo;t be shown inline on your device.</p>'
                            . '<a class="cms-pdf__link" href="' . $pdfSafe . '" target="_blank" rel="noopener"' . sonaTrackAttr($d['name'] ?? '', 'PDF Open') . '>'
                            . 'Open ' . $pdfName . ' &rarr;</a>'
                            . '</div>'
                            . '</object></div>';
                    }
                    break;

                case 'embed':
                    // Raw third-party embed code. This block can ONLY be created or
                    // changed by the manager (enforced in editor.php on save), who is
                    // the trusted site owner/host — so the HTML is output as-is, which
                    // is the whole purpose (widgets need their own markup/script).
                    $embedHtml = $d['html'] ?? '';
                    if (is_string($embedHtml) && $embedHtml !== '') {
                        $html .= '<div class="cms-embed">' . $embedHtml . '</div>';
                    }
                    break;

                case 'button':
                    $text  = htmlspecialchars($d['text'] ?? '');
                    $url   = htmlspecialchars($d['url'] ?? '#');
                    $style = (($d['style'] ?? 'primary') === 'secondary') ? 'secondary' : 'primary';
                    $align = in_array($d['align'] ?? '', ['center', 'right'], true) ? ' cms-align-' . $d['align'] : '';
                    if ($text !== '') {
                        $html .= '<div class="cms-block cms-block--button' . $align . '">'
                            . '<a href="' . $url . '" class="cms-button cms-button--' . $style . '"' . sonaTrackAttr($d['text'] ?? '', 'Button Click') . '>'
                            . $text . '</a></div>';
                    }
                    break;

                case 'social':
                    // Round Facebook / Instagram icons (SocialTool). Only http(s)
                    // URLs are output; empty or invalid ones are skipped.
                    $networks = ['facebook' => 'Facebook', 'instagram' => 'Instagram'];
                    $links = '';
                    foreach ($networks as $key => $label) {
                        $sUrl = trim((string) ($d[$key] ?? ''));
                        if ($sUrl === '' || !preg_match('#^https?://#i', $sUrl)) {
                            continue;
                        }
                        $links .= '<a href="' . htmlspecialchars($sUrl, ENT_QUOTES) . '"'
                            . ' class="cms-social__link cms-social__link--' . $key . '"'
                            . ' target="_blank" rel="noopener noreferrer"'
                            . ' aria-label="' . $label . ' (opens in a new tab)"' . sonaTrackAttr($label, 'Social Click') . '>'
                            . sonaSocialIcon($key) . '</a>';
                    }
                    if ($links !== '') {
                        $socialAlign = $d['align'] ?? 'center';
                        if (!in_array($socialAlign, ['left', 'center', 'right'], true)) {
                            $socialAlign = 'center';
                        }
                        $html .= '<div class="cms-block cms-block--social cms-social--' . $socialAlign . '">'
                            . $links . '</div>';
                    }
                    break;

                case 'form':
                    $formId = $d['formId'] ?? '';
                    if ($formId !== '') {
                        $formHtml = renderForm($formId);
                        if ($formHtml !== '') {
                            $html .= '<div class="cms-block cms-block--form">' . $formHtml . '</div>';
                        }
                    }
                    break;

                case 'code':
                    $code = $d['code'] ?? '';
                    $lang = $d['language'] ?? '';
                    if (trim($code) !== '') {
                        // Code is plain text — always escape it fully. Unlike
                        // Editor.js rich-text fields, code must never be treated
                        // as HTML, or a snippet containing tags would break the page.
                        $langClass = $lang !== ''
                            ? ' class="language-' . htmlspecialchars($lang, ENT_QUOTES) . '"'
                            : '';
                        $html .= '<div class="cms-block cms-block--code">'
                            . '<pre><code' . $langClass . '>'
                            . htmlspecialchars($code, ENT_QUOTES)
                            . '</code></pre></div>';
                    }
                    break;

                case 'author':
                    $authorId = $d['authorId'] ?? '';
                    if ($authorId !== '') {
                        $a = getAuthor($authorId);
                        if ($a) {
                            $aName = htmlspecialchars($a['name'] ?? '');
                            $aTitle = htmlspecialchars($a['title'] ?? '');
                            $aDesc = htmlspecialchars($a['description'] ?? '');
                            $aUrl = htmlspecialchars($a['url'] ?? '');
                            $aPic = htmlspecialchars($a['pic'] ?? '');

                            $html .= '<div class="cms-block cms-block--author">';
                            $html .= '<div class="cms-author-tile">';
                            if ($aPic !== '') {
                                $html .= '<div class="cms-author-tile__pic"><img src="' . $aPic . '" alt="' . $aName . '"></div>';
                            }
                            $html .= '<div class="cms-author-tile__body">';
                            // Name — linked if a URL is provided
                            if ($aUrl !== '') {
                                $html .= '<a class="cms-author-tile__name" href="' . $aUrl . '" rel="noopener"' . sonaTrackAttr($a['name'] ?? '', 'Author Click') . '>' . $aName . '</a>';
                            } else {
                                $html .= '<span class="cms-author-tile__name">' . $aName . '</span>';
                            }
                            if ($aTitle !== '') {
                                $html .= '<p class="cms-author-tile__title">' . $aTitle . '</p>';
                            }
                            if ($aDesc !== '') {
                                $html .= '<p class="cms-author-tile__desc">' . $aDesc . '</p>';
                            }
                            $html .= '</div>'; // body
                            $html .= '</div>'; // tile
                            $html .= '</div>'; // block
                        }
                    }
                    break;

                case 'menu':
                    // Menus are read live at page view (like authors), so the
                    // kitchen's edits show without anyone re-saving the page.
                    // Nothing at all when the Menus feature is switched off.
                    $menuId = (string) ($d['menuId'] ?? '');
                    $menuHtml = ($menuId !== '' && sonaFeature('menus')) ? renderMenu($menuId, (string) ($d['sectionId'] ?? '')) : '';
                    if ($menuHtml !== '') {
                        $html .= '<div class="cms-block cms-block--menu">' . $menuHtml . '</div>';
                    }
                    break;

                case 'columns':
                    // Recursively render each column's blocks
                    // 4 and 5 columns get a class so they lay out evenly; 2 and
                    // 3 keep their original markup.
                    $colCount = count($d['cols'] ?? []);
                    $html .= '<div class="cms-columns' . ($colCount >= 4 ? ' cms-columns--' . min($colCount, 5) : '') . '">';
                    foreach ($d['cols'] ?? [] as $col) {
                        $html .= '<div class="cms-column">';
                        $colContent = json_encode(['blocks' => $col['blocks'] ?? []]);
                        $html .= renderContent($colContent);
                        $html .= '</div>';
                    }
                    $html .= '</div>';
                    break;

                default:
                    // Unknown block type — skip silently
                    break;
            }

            // One newline between top-level blocks, so the rendered page source is
            // readable (one block per line) rather than a single long line. This is
            // between blocks only — never inside a block's content, so whitespace-
            // sensitive elements like <pre>/<code> are unaffected.
            $html .= "\n";
        }

        // If the author opened a section but never added a "Section End",
        // close it here so the page HTML stays valid.
        if ($sectionOpen) {
            $html .= '</div></div>';
        }

        return $html;
    }

    /**
     * Return a list of available form identifiers by scanning FORMS_DIR.
     * Each entry is the filename without the .php extension, e.g. "contact"
     * for /forms/contact.php. Used to populate the form-picker dropdown in
     * the editor and to validate form references on render.
     *
     * @return array  List of form identifiers (strings).
     */
    function getAvailableForms(): array
    {
        if (!is_dir(FORMS_DIR)) {
            return [];
        }

        $forms = [];
        foreach (glob(FORMS_DIR . '/*.php') as $file) {
            $forms[] = basename($file, '.php');
        }
        sort($forms);
        return $forms;
    }

    /**
     * Render a form by identifier, if it exists in FORMS_DIR.
     * Includes the form's PHP file and returns its output as a string.
     * Returns an empty string if the form doesn't exist — never exposes a path
     * or error to the visitor.
     *
     * The identifier is sanitised with basename() to prevent directory traversal.
     *
     * @param string $formId  e.g. "contact"
     * @return string
     */
    function renderForm(string $formId): string
    {
        $formId = basename($formId); // strip any path traversal attempt
        $path = FORMS_DIR . '/' . $formId . '.php';

        if ($formId === '' || !file_exists($path)) {
            return '';
        }

        ob_start();
        include $path;
        $html = ob_get_clean();

        // Form Guard (2.6.1): inject the signed spam-protection token directly
        // into the rendered form, server-side. Because the token is printed into
        // the HTML before it reaches the browser, there is NO JavaScript and NO
        // network fetch — nothing to race — so fast, autofilled, or mobile
        // submissions are never dropped. Any form that posts to the handler is
        // covered automatically; form templates need no changes. Replaces the
        // earlier JS token-minting route (inc/form-token.php + inc/form-guard.js).
        if (stripos($html, 'formHandler.php') !== false) {
            $guard   = SITE_ROOT . '/inc/form-guard.php';
            $cfgPath = SONACMS_DIR . '/config.php';
            if (is_file($guard) && is_file($cfgPath)) {
                require_once $guard;
                $cfg = require $cfgPath;
                if (is_array($cfg) && function_exists('sona_form_token_field')) {
                    $field = sona_form_token_field($cfg);
                    // Insert right after the opening <form> tag. Callback form
                    // avoids any backreference interpretation of the token.
                    $html = preg_replace_callback(
                        '/<form\b[^>]*>/i',
                        function ($m) use ($field) {
                            return $m[0] . "\n" . $field;
                        },
                        $html,
                        1
                    );
                }
            }
        }

        return $html;
    }

    /**
     * Apply the site's timezone from config so all date()/time formatting across
     * the app (activity log, publish dates, etc.) uses the site's local time
     * rather than the server's default. SonaCMS ships worldwide, so the timezone
     * is a per-install config value, not hardcoded.
     *
     * Falls back to 'UTC' if not set or invalid — safe and unambiguous, so older
     * installs (or a config that omits it) still get sane, consistent times.
     *
     * Call once, early, wherever config is loaded (frontend and admin entry points).
     *
     * @param array $config The config array (from config.php).
     */
    function applyTimezone(array $config): void
    {
        $tz = $config['timezone'] ?? 'UTC';
        // Validate against PHP's known zones; fall back to UTC if unrecognised.
        if (!is_string($tz) || !in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'UTC';
        }
        date_default_timezone_set($tz);
    }

    /**
     * Return the "Powered by SonaCMS" credit line as an HTML string.
     *
     * Since 3.0 SonaCMS is MIT-licensed free software, so this is a plain
     * credit, not a licensing notice — showing it is entirely optional.
     *
     * The name is kept from earlier versions on purpose: developer-owned
     * footers in /inc/ call licenseFooterText(), and renaming it would break
     * those sites on upgrade. The old 'licensed' / 'licensee_name' config keys
     * are ignored if still present.
     *
     * @param array $config The config array (accepted for compatibility; unused).
     * @return string
     */
    function licenseFooterText(array $config = []): string
    {
        return 'Powered by <a href="https://www.sonacms.com" rel="noopener">SonaCMS</a>'
            . ' &mdash; free and open source under the MIT License.';
    }

    /**
     * Support line for admin screens (3.6), e.g.
     *   Need help? Tecky Care · 0491 067 363 · info@tecky.au
     * Set in config.php:
     *   'support' => ['name' => 'Tecky Care', 'phone' => '+61491067363', 'email' => 'info@tecky.au'],
     * Every part is optional; with none set this returns '' and nothing shows.
     * The phone dials the number as written and is displayed in local format
     * for Australian numbers (+61491067363 shows as 0491 067 363).
     */
    function sonaSupportLine(): string
    {
        $support = sonaSiteConfig()['support'] ?? [];
        if (!is_array($support)) {
            return '';
        }
        $name  = trim((string) ($support['name'] ?? ''));
        $phone = trim((string) ($support['phone'] ?? ''));
        $email = trim((string) ($support['email'] ?? ''));

        $parts = [];
        if ($name !== '') {
            $parts[] = '<strong>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</strong>';
        }
        if ($phone !== '') {
            $dial = preg_replace('/[^\d+]/', '', $phone);
            $show = $phone;
            if (preg_match('/^\+61(\d)(\d{4})(\d{4})$/', $dial, $m)) {
                // Mobiles (04) as 0491 067 363; landlines as (02) 6568 1234
                $show = $m[1] === '4'
                    ? '0' . $m[1] . substr($m[2], 0, 2) . ' ' . substr($m[2], 2) . substr($m[3], 0, 1) . ' ' . substr($m[3], 1)
                    : '(0' . $m[1] . ') ' . $m[2] . ' ' . $m[3];
            }
            $parts[] = '<a href="tel:' . htmlspecialchars($dial, ENT_QUOTES, 'UTF-8') . '">'
                . htmlspecialchars($show, ENT_QUOTES, 'UTF-8') . '</a>';
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $e = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
            $parts[] = '<a href="mailto:' . $e . '">' . $e . '</a>';
        }
        if (!$parts) {
            return '';
        }
        return '<p class="sona-support"><span class="sona-support__ask">Need help?</span> '
            . implode(' <span class="sona-support__sep" aria-hidden="true">&middot;</span> ', $parts)
            . '</p>';
    }

    /**
     * Return an array of all authors in the authors directory.
     * Each entry includes the filename (without .json) plus the decoded fields.
     *
     * @return array
     */
    function getAllAuthors(): array
    {
        $authors = [];

        if (!is_dir(AUTHORS_DIR)) {
            return $authors;
        }

        foreach (glob(AUTHORS_DIR . '/*.json') as $file) {
            $data = json_decode(file_get_contents($file), true);
            if (!is_array($data)) {
                continue; // skip malformed JSON rather than break the listing
            }
            $data['filename'] = basename($file, '.json');
            $authors[] = $data;
        }

        return $authors;
    }

    /**
     * Return a single author's data by filename (without .json extension).
     *
     * @param string $filename
     * @return array|null
     */
    function getAuthor(string $filename): ?array
    {
        $path = AUTHORS_DIR . '/' . basename($filename) . '.json';

        if (!file_exists($path)) {
            return null;
        }

        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data)) {
            return null;
        }

        $data['filename'] = basename($filename);
        return $data;
    }

    /**
     * Save an author's data to disk as JSON.
     *
     * @param string $filename Filename without extension.
     * @param array  $data     Author fields.
     * @return bool
     */
    function saveAuthor(string $filename, array $data): bool
    {
        if (!is_dir(AUTHORS_DIR)) {
            mkdir(AUTHORS_DIR, 0755, true);
        }

        unset($data['filename']); // don't persist the filename inside the JSON body

        $path = AUTHORS_DIR . '/' . basename($filename) . '.json';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return false;
        }

        return file_put_contents($path, $json) !== false;
    }

    /**
     * Delete an author's JSON file by filename (without extension).
     *
     * @param string $filename
     * @return bool
     */
    function deleteAuthor(string $filename): bool
    {
        $path = AUTHORS_DIR . '/' . basename($filename) . '.json';

        if (!file_exists($path)) {
            return false;
        }

        return unlink($path);
    }

    // =====================================================================
    // MENUS (3.3) — restaurant/café menus, stored like authors: one JSON
    // file per menu in MENUS_DIR, edited on the Menus screen, shown on a page
    // with the Menu block and rendered live (edits show without a page save).
    // =====================================================================

    /** Default dietary tags for a new site. Editable on the Menus screen. */
    function sonaMenuDefaultTags(): array
    {
        return [
            ['code' => 'GF', 'label' => 'Gluten free'],
            ['code' => 'V',  'label' => 'Vegetarian'],
            ['code' => 'VG', 'label' => 'Vegan'],
            ['code' => 'DF', 'label' => 'Dairy free'],
        ];
    }

    /** The site config array, loaded once (works on the public site and in the admin). */
    function sonaSiteConfig(): array
    {
        static $cfg = null;
        if ($cfg === null) {
            $cfg = [];
            if (function_exists('sonaConfig')) {
                $cfg = sonaConfig();
            } elseif (is_file(SONACMS_DIR . '/config.php')) {
                $loaded = require SONACMS_DIR . '/config.php';
                $cfg = is_array($loaded) ? $loaded : [];
            }
        }
        return $cfg;
    }

    /**
     * Is an optional feature switched on for this site? Optional features are
     * OFF unless config.php turns them on:
     *     'features' => ['menus' => true],
     * Switching one off hides it everywhere but leaves its data on disk, so
     * switching it back on restores everything.
     */
    function sonaFeature(string $name): bool
    {
        $features = sonaSiteConfig()['features'] ?? [];
        return is_array($features) && !empty($features[$name]);
    }

    /** Currency symbol and ISO code for menu prices (config: menu_currency, menu_currency_code). */
    function sonaMenuCurrency(): array
    {
        static $cur = null;
        if ($cur === null) {
            $cfg = sonaSiteConfig();
            $sym  = is_string($cfg['menu_currency'] ?? null) ? $cfg['menu_currency'] : '$';
            $code = is_string($cfg['menu_currency_code'] ?? null) ? strtoupper($cfg['menu_currency_code']) : 'AUD';
            $cur = [$sym, preg_match('/^[A-Z]{3}$/', $code) ? $code : 'AUD'];
        }
        return $cur;
    }

    /** Valid menu id (also its filename): lowercase letters, numbers, hyphens. */
    function sonaMenuIdValid(string $id): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{0,49}$/', $id);
    }

    /** Short random id for a section or item, so links to a section survive renames. */
    function sonaMenuNewId(): string
    {
        return bin2hex(random_bytes(4));
    }

    /** Site-wide menu settings (the tag list). Stored in MENUS_DIR/_settings.json. */
    function getMenuSettings(): array
    {
        $tags = sonaMenuDefaultTags();
        $path = MENUS_DIR . '/_settings.json';
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            if (is_array($data) && isset($data['tags']) && is_array($data['tags'])) {
                $tags = sonaMenuCleanTags($data['tags']);
            }
        }
        return ['tags' => $tags];
    }

    /** Clean a posted/stored tag list: short code + label, no duplicates. */
    function sonaMenuCleanTags(array $tags): array
    {
        $out = [];
        $seen = [];
        foreach ($tags as $t) {
            if (!is_array($t)) {
                continue;
            }
            $code = sonaMenuText($t['code'] ?? '', 6);
            $label = sonaMenuText($t['label'] ?? '', 40);
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $out[] = ['code' => $code, 'label' => $label !== '' ? $label : $code];
            if (count($out) >= 20) {
                break;
            }
        }
        return $out;
    }

    function saveMenuSettings(array $settings): bool
    {
        if (!is_dir(MENUS_DIR) && !@mkdir(MENUS_DIR, 0755, true)) {
            return false;
        }
        $json = json_encode(['tags' => sonaMenuCleanTags($settings['tags'] ?? [])], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $json !== false && file_put_contents(MENUS_DIR . '/_settings.json', $json, LOCK_EX) !== false;
    }

    /** Plain text, single line, trimmed and capped. Stored as typed; always escaped on output. */
    function sonaMenuText(mixed $v, int $max): string
    {
        $v = is_scalar($v) ? (string) $v : '';
        // No strip_tags(): menu text is plain text, escaped on output. Stripping
        // would eat "Kids < 12 eat free" from the "<" onwards.
        $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
        return mb_substr($v, 0, $max, 'UTF-8');
    }

    /** Plain text that may keep line breaks (intro, footer, notes, descriptions). */
    function sonaMenuMultiline(mixed $v, int $max): string
    {
        $v = is_scalar($v) ? (string) $v : '';
        $v = str_replace(["\r\n", "\r"], "\n", $v);
        $lines = array_map(fn($l) => trim(preg_replace('/[ \t]+/u', ' ', $l) ?? ''), explode("\n", $v));
        $v = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '');
        return mb_substr($v, 0, $max, 'UTF-8');
    }

    /** A list of prices, one per price column. Each is a short string ("29", "12.50", "MP"). */
    function sonaMenuCleanPrices(mixed $prices, int $columns): array
    {
        $prices = is_array($prices) ? array_values($prices) : [];
        $out = [];
        for ($i = 0; $i < $columns; $i++) {
            $p = sonaMenuText($prices[$i] ?? '', 12);
            $p = ltrim($p, '$ ');
            $out[] = $p;
        }
        return $out;
    }

    /**
     * Normalise a whole menu (from disk or a form post) into the one shape
     * the renderer and the Menus screen rely on. Unknown keys are dropped.
     */
    function sonaMenuNormalise(array $m): array
    {
        $labels = [];
        foreach (array_slice(is_array($m['priceLabels'] ?? null) ? $m['priceLabels'] : [], 0, 2) as $l) {
            $labels[] = sonaMenuText($l, 16);
        }
        // Two columns only if a second label exists; otherwise one unlabelled
        // (or labelled) price column.
        if (count($labels) === 2 && $labels[1] === '') {
            array_pop($labels);
        }
        if ($labels === []) {
            $labels = [''];
        }
        $cols = count($labels);

        $sections = [];
        foreach (is_array($m['sections'] ?? null) ? $m['sections'] : [] as $s) {
            if (!is_array($s)) {
                continue;
            }
            $items = [];
            foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $name = sonaMenuText($it['name'] ?? '', 120);
                if ($name === '') {
                    continue; // a blank row is just an unused form line
                }
                $until = (string) ($it['until'] ?? '');
                $photo = (string) ($it['photo'] ?? '');
                $tags = [];
                foreach (is_array($it['tags'] ?? null) ? $it['tags'] : [] as $t) {
                    $t = sonaMenuText($t, 6);
                    if ($t !== '' && !in_array($t, $tags, true)) {
                        $tags[] = $t;
                    }
                }
                $items[] = [
                    'id'          => preg_match('/^[a-z0-9]{1,16}$/', (string) ($it['id'] ?? '')) ? $it['id'] : sonaMenuNewId(),
                    'name'        => $name,
                    'description' => sonaMenuMultiline($it['description'] ?? '', 500),
                    'extra'       => sonaMenuText($it['extra'] ?? '', 120),
                    'prices'      => sonaMenuCleanPrices($it['prices'] ?? [], $cols),
                    'tags'        => $tags,
                    'until'       => preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) ? $until : '',
                    'soldOut'     => !empty($it['soldOut']),
                    'photo'       => preg_match('/^[a-f0-9]{64}\.jpg$/', $photo) ? $photo : '',
                ];
            }
            $heading = sonaMenuText($s['heading'] ?? '', 80);
            if ($heading === '' && $items === []) {
                continue;
            }
            $sections[] = [
                'id'      => preg_match('/^[a-z0-9]{1,16}$/', (string) ($s['id'] ?? '')) ? $s['id'] : sonaMenuNewId(),
                'heading' => $heading,
                'note'    => sonaMenuMultiline($s['note'] ?? '', 400),
                'prices'  => sonaMenuCleanPrices($s['prices'] ?? [], $cols),
                'items'   => $items,
            ];
        }

        return [
            'name'        => sonaMenuText($m['name'] ?? '', 80),
            'intro'       => sonaMenuMultiline($m['intro'] ?? '', 400),
            'footer'      => sonaMenuMultiline($m['footer'] ?? '', 1000),
            'priceLabels' => $labels,
            'sections'    => $sections,
            'updated'     => (string) ($m['updated'] ?? ''),
            'updatedBy'   => sonaMenuText($m['updatedBy'] ?? '', 80),
        ];
    }

    /** One menu by id, normalised, or null. */
    function getMenu(string $id): ?array
    {
        if (!sonaMenuIdValid($id)) {
            return null;
        }
        $path = MENUS_DIR . '/' . $id . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return null;
        }
        $menu = sonaMenuNormalise($data);
        $menu['id'] = $id;
        if ($menu['name'] === '') {
            $menu['name'] = $id;
        }
        return $menu;
    }

    /** All menus, sorted by name. */
    function getAllMenus(): array
    {
        $menus = [];
        if (!is_dir(MENUS_DIR)) {
            return $menus;
        }
        foreach (glob(MENUS_DIR . '/*.json') ?: [] as $file) {
            $id = basename($file, '.json');
            if (!sonaMenuIdValid($id)) {
                continue; // skips _settings.json
            }
            $m = getMenu($id);
            if ($m) {
                $menus[] = $m;
            }
        }
        usort($menus, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $menus;
    }

    /** Fingerprint of a menu file as it is on disk now, to catch two people saving at once. */
    function menuFileVersion(string $id): string
    {
        $path = MENUS_DIR . '/' . $id . '.json';
        return (sonaMenuIdValid($id) && is_file($path)) ? md5_file($path) : '';
    }

    /**
     * Save a menu. The previous version is kept as {id}.json.bak so one bad
     * save can be undone from the Menus screen.
     */
    function saveMenu(string $id, array $menu): bool
    {
        if (!sonaMenuIdValid($id)) {
            return false;
        }
        if (!is_dir(MENUS_DIR) && !@mkdir(MENUS_DIR, 0755, true)) {
            return false;
        }
        $menu = sonaMenuNormalise($menu);
        $menu['updated'] = date('c');
        $menu['updatedBy'] = function_exists('currentUserName') ? currentUserName() : '';
        $json = json_encode($menu, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }
        $path = MENUS_DIR . '/' . $id . '.json';
        if (is_file($path)) {
            @copy($path, $path . '.bak');
        }
        return file_put_contents($path, $json, LOCK_EX) !== false;
    }

    /** True if an undo copy exists for this menu. */
    function menuHasBackup(string $id): bool
    {
        return sonaMenuIdValid($id) && is_file(MENUS_DIR . '/' . $id . '.json.bak');
    }

    /** Undo the last save: swap the menu with its .bak (so undo can itself be undone). */
    function restoreMenuBackup(string $id): bool
    {
        if (!menuHasBackup($id)) {
            return false;
        }
        $path = MENUS_DIR . '/' . $id . '.json';
        $bak = $path . '.bak';
        $tmp = $path . '.swap';
        if (is_file($path) && !@rename($path, $tmp)) {
            return false;
        }
        if (!@rename($bak, $path)) {
            if (is_file($tmp)) {
                @rename($tmp, $path);
            }
            return false;
        }
        if (is_file($tmp)) {
            @rename($tmp, $bak);
        }
        return true;
    }

    /** Delete a menu and its undo copy. */
    function deleteMenu(string $id): bool
    {
        if (!sonaMenuIdValid($id)) {
            return false;
        }
        $path = MENUS_DIR . '/' . $id . '.json';
        if (!is_file($path)) {
            return false;
        }
        @unlink($path . '.bak');
        return unlink($path);
    }

    /**
     * Delete menu photos nothing uses any more. Safe because only menus point
     * into MENU_IMAGES_DIR. Photos referenced by an undo copy are kept, and
     * anything uploaded in the last day is kept too (it may belong to a menu
     * someone is still editing).
     */
    function cleanupMenuPhotos(): int
    {
        if (!is_dir(MENU_IMAGES_DIR) || !is_dir(MENUS_DIR)) {
            return 0;
        }
        $used = [];
        foreach (array_merge(glob(MENUS_DIR . '/*.json') ?: [], glob(MENUS_DIR . '/*.json.bak') ?: []) as $file) {
            if (preg_match_all('/[a-f0-9]{64}\.jpg/', (string) file_get_contents($file), $m)) {
                foreach ($m[0] as $name) {
                    $used[$name] = true;
                }
            }
        }
        $removed = 0;
        foreach (glob(MENU_IMAGES_DIR . '/*.jpg') ?: [] as $file) {
            $name = basename($file);
            if (!preg_match('/^[a-f0-9]{64}\.jpg$/', $name) || isset($used[$name])) {
                continue;
            }
            if (filemtime($file) > time() - 86400) {
                continue;
            }
            if (@unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /** Public URL of a menu photo filename. */
    function menuPhotoUrl(string $name): string
    {
        return siteWebRoot() . '/assets/images/menus/' . rawurlencode($name);
    }

    /** "29" → "$29", "12.5" → "$12.50"; anything else (e.g. "MP") shown as typed. */
    function sonaMenuFormatPrice(string $p): string
    {
        if ($p === '') {
            return '';
        }
        [$sym] = sonaMenuCurrency();
        if (preg_match('/^\d+$/', $p)) {
            return $sym . $p;
        }
        if (preg_match('/^\d*\.\d{1,2}$/', $p)) {
            return $sym . number_format((float) $p, 2, '.', '');
        }
        return $p;
    }

    /** Is an item still on the menu today? (The "Available until" date is inclusive.) */
    function sonaMenuItemCurrent(array $item, string $today): bool
    {
        return $item['until'] === '' || $item['until'] >= $today;
    }

    /** HTML for a row of prices, with labels when there are two columns. */
    function sonaMenuPricesHtml(array $prices, array $labels): string
    {
        $parts = [];
        foreach ($prices as $i => $p) {
            $fmt = sonaMenuFormatPrice($p);
            if ($fmt === '') {
                continue;
            }
            $label = $labels[$i] ?? '';
            $parts[] = '<span class="cms-menu__price">'
                . ($label !== '' ? '<span class="cms-menu__price-label">' . htmlspecialchars($label) . '</span> ' : '')
                . htmlspecialchars($fmt) . '</span>';
        }
        return $parts ? '<span class="cms-menu__prices">' . implode(' ', $parts) . '</span>' : '';
    }

    /** Escape text and keep its line breaks. */
    function sonaMenuNl2br(string $s): string
    {
        return nl2br(htmlspecialchars($s), false);
    }

    /**
     * Render a menu (or one section of it) as HTML. Items past their
     * "Available until" date are left out; sections left empty by that are
     * left out too. Includes the tag key and schema.org Menu data for search.
     *
     * @param string $id        Menu id
     * @param string $sectionId '' for the whole menu, or one section's id
     */
    function renderMenu(string $id, string $sectionId = ''): string
    {
        $menu = getMenu($id);
        if (!$menu) {
            return '';
        }
        $today = date('Y-m-d');
        $labels = $menu['priceLabels'];
        $tagLabels = [];
        foreach (getMenuSettings()['tags'] as $t) {
            $tagLabels[$t['code']] = $t['label'];
        }

        $usedTags = [];
        $sectionsHtml = [];
        $ld = [];

        foreach ($menu['sections'] as $s) {
            if ($sectionId !== '' && $s['id'] !== $sectionId) {
                continue;
            }
            $items = array_values(array_filter($s['items'], fn($it) => sonaMenuItemCurrent($it, $today)));
            // A section whose only items have expired disappears (e.g. Specials
            // between weeks) — unless it has its own note or price to show.
            if ($items === [] && $s['note'] === '' && implode('', $s['prices']) === '') {
                continue;
            }

            $h = '<section class="cms-menu__section">';
            $sectionPrices = sonaMenuPricesHtml($s['prices'], $labels);
            if ($s['heading'] !== '' || $sectionPrices !== '') {
                $h .= '<div class="cms-menu__section-head">';
                if ($s['heading'] !== '') {
                    $h .= '<h3 class="cms-menu__heading">' . htmlspecialchars($s['heading']) . '</h3>';
                }
                $h .= $sectionPrices . '</div>';
            }
            if ($s['note'] !== '') {
                $h .= '<p class="cms-menu__note">' . sonaMenuNl2br($s['note']) . '</p>';
            }

            $ldItems = [];
            if ($items) {
                $h .= '<ul class="cms-menu__items">';
                foreach ($items as $it) {
                    $cls = 'cms-menu__item' . ($it['photo'] !== '' ? ' cms-menu__item--photo' : '') . ($it['soldOut'] ? ' is-sold-out' : '');
                    $h .= '<li class="' . $cls . '">';
                    if ($it['photo'] !== '') {
                        $url = htmlspecialchars(menuPhotoUrl($it['photo']));
                        $alt = htmlspecialchars($it['name']);
                        $h .= '<a class="cms-menu__photo cms-lightbox" href="' . $url . '" data-caption="' . $alt . '">'
                            . '<img src="' . $url . '" alt="' . $alt . '" loading="lazy" width="80" height="80"></a>';
                    }
                    $h .= '<div class="cms-menu__body"><div class="cms-menu__row">';
                    $h .= '<span class="cms-menu__name">' . htmlspecialchars($it['name']);
                    if ($it['tags']) {
                        $h .= ' <span class="cms-menu__tags">';
                        foreach ($it['tags'] as $t) {
                            $usedTags[$t] = true;
                            $title = isset($tagLabels[$t]) ? ' title="' . htmlspecialchars($tagLabels[$t]) . '"' : '';
                            $h .= '<abbr class="cms-menu__tag"' . $title . '>' . htmlspecialchars($t) . '</abbr>';
                        }
                        $h .= '</span>';
                    }
                    $h .= '</span>';
                    $h .= sonaMenuPricesHtml($it['prices'], $labels);
                    $h .= '</div>';
                    if ($it['description'] !== '') {
                        $h .= '<p class="cms-menu__desc">' . sonaMenuNl2br($it['description']) . '</p>';
                    }
                    if ($it['extra'] !== '') {
                        $h .= '<p class="cms-menu__extra">' . htmlspecialchars($it['extra']) . '</p>';
                    }
                    if ($it['soldOut']) {
                        $h .= '<p class="cms-menu__sold-out">Sold out</p>';
                    }
                    $h .= '</div></li>';

                    if (!$it['soldOut']) {
                        $ldItems[] = sonaMenuItemLd($it, $s['prices'], $labels);
                    }
                }
                $h .= '</ul>';
            }
            $h .= '</section>';
            $sectionsHtml[] = $h;

            if ($ldItems) {
                $ld[] = ['@type' => 'MenuSection', 'name' => $s['heading'], 'hasMenuItem' => $ldItems];
            }
        }

        if ($sectionsHtml === []) {
            return '';
        }

        $whole = $sectionId === '';
        $cls = 'cms-menu' . (count($sectionsHtml) > 1 ? ' cms-menu--columns' : '');
        $html = '<div class="' . $cls . '">';
        // Shown only when printed: the menu's name as a title.
        $html .= '<p class="cms-menu__print-title">' . htmlspecialchars($menu['name']) . '</p>';
        if ($whole && $menu['intro'] !== '') {
            $html .= '<p class="cms-menu__intro">' . sonaMenuNl2br($menu['intro']) . '</p>';
        }
        $html .= '<div class="cms-menu__sections">' . implode('', $sectionsHtml) . '</div>';

        // Key: only the tags actually shown, in the site's tag-list order.
        $key = [];
        foreach ($tagLabels as $code => $label) {
            if (isset($usedTags[$code])) {
                $key[] = '<span class="cms-menu__key-item"><abbr class="cms-menu__tag">' . htmlspecialchars($code) . '</abbr> ' . htmlspecialchars($label) . '</span>';
            }
        }
        if ($key) {
            $html .= '<p class="cms-menu__key">' . implode(' ', $key) . '</p>';
        }
        if ($whole && $menu['footer'] !== '') {
            $html .= '<p class="cms-menu__footer">' . sonaMenuNl2br($menu['footer']) . '</p>';
        }

        // Print / Save as PDF (3.3). The print carries a "last updated" line so
        // whoever sets the printed menus (e.g. the club's designer) knows how
        // fresh the copy is; the script adds "printed {today}" at print time.
        $updated = $menu['updated'] !== '' ? date('j M Y', strtotime($menu['updated'])) : '';
        $metaText = $updated !== '' ? 'Menu last updated ' . $updated : 'Menu';
        $html .= '<p class="cms-menu__print-meta" data-text="' . htmlspecialchars($metaText) . '">' . htmlspecialchars($metaText) . '</p>';
        $html .= '<p class="cms-menu__print"><button type="button" class="cms-menu__print-btn" data-menu-print>Print / Save as PDF</button></p>';
        $html .= '</div>';
        $html .= sonaMenuPrintScript();

        if ($ld) {
            $doc = ['@context' => 'https://schema.org', '@type' => 'Menu', 'name' => $menu['name'], 'hasMenuSection' => $ld];
            $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
            if ($json !== false) {
                $html .= '<script type="application/ld+json">' . $json . '</script>';
            }
        }
        return $html;
    }

    /**
     * The small script behind "Print / Save as PDF", output once per page.
     * It prints ONLY the chosen menu, whatever the theme: everything around it
     * is tagged cms-print-hide (display:none in print) and untagged afterwards.
     */
    function sonaMenuPrintScript(): string
    {
        static $done = false;
        if ($done) {
            return '';
        }
        $done = true;
        return <<<'JS'
<script>
(function () {
    function stamp() {
        var d = new Date().toLocaleDateString(document.documentElement.lang || undefined, { day: 'numeric', month: 'short', year: 'numeric' });
        document.querySelectorAll('.cms-menu__print-meta').forEach(function (p) {
            p.textContent = p.getAttribute('data-text') + ' \u00b7 printed ' + d;
        });
    }
    function clear() {
        document.querySelectorAll('.cms-print-hide').forEach(function (el) { el.classList.remove('cms-print-hide'); });
    }
    window.addEventListener('beforeprint', stamp);
    window.addEventListener('afterprint', clear);
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-menu-print]');
        if (!btn) return;
        var menu = btn.closest('.cms-menu');
        clear();
        for (var el = menu; el && el !== document.body; el = el.parentElement) {
            Array.prototype.forEach.call(el.parentElement ? el.parentElement.children : [], function (sib) {
                if (sib !== el && !/^(SCRIPT|STYLE|LINK)$/.test(sib.tagName)) sib.classList.add('cms-print-hide');
            });
        }
        stamp();
        window.print();
    });
})();
</script>
JS;
    }

    /** schema.org MenuItem for one item (search-engine data, not shown on the page). */
    function sonaMenuItemLd(array $it, array $sectionPrices, array $labels): array
    {
        [, $code] = sonaMenuCurrency();
        $ld = ['@type' => 'MenuItem', 'name' => $it['name']];
        if ($it['description'] !== '') {
            $ld['description'] = $it['description'];
        }
        $prices = implode('', $it['prices']) !== '' ? $it['prices'] : $sectionPrices;
        $offers = [];
        foreach ($prices as $i => $p) {
            if (preg_match('/^\d*\.?\d+$/', $p)) {
                $offer = ['@type' => 'Offer', 'price' => $p, 'priceCurrency' => $code];
                if (($labels[$i] ?? '') !== '') {
                    $offer['name'] = $labels[$i];
                }
                $offers[] = $offer;
            }
        }
        if ($offers) {
            $ld['offers'] = count($offers) === 1 ? $offers[0] : $offers;
        }
        $diets = ['GF' => 'GlutenFreeDiet', 'V' => 'VegetarianDiet', 'VG' => 'VeganDiet'];
        $suitable = [];
        foreach ($it['tags'] as $t) {
            if (isset($diets[$t])) {
                $suitable[] = 'https://schema.org/' . $diets[$t];
            }
        }
        if ($suitable) {
            $ld['suitableForDiet'] = count($suitable) === 1 ? $suitable[0] : $suitable;
        }
        if ($it['photo'] !== '') {
            $ld['image'] = menuPhotoUrl($it['photo']);
        }
        return $ld;
    }

    /**
     * Render the contents of the page <head> — title, meta description/keywords,
     * canonical URL, and Open Graph / Twitter image tags.
     *
     * Kept as a function (rather than inline in index.php) because it's logic-heavy
     * SEO markup that shouldn't need editing per-site — every SonaCMS install gets
     * correct tags for free. Stylesheet/icon <link>s stay in the template, since
     * those are things a developer may want to change.
     *
     * @param array  $page         The current page data.
     * @param array  $config       The site config (for site_url).
     * @param string $currentPath  The request path (e.g. "/about"), for canonical.
     * @return string HTML for inside <head>.
     */
    function renderPageHead(array $page, array $config, string $currentPath): string
    {
        $out = '';

        $title = htmlspecialchars($page['title'] ?? '');
        $out .= '<title>' . $title . '</title>' . "\n";

        // "Hide from search engines" (editor tick box): ask crawlers not to list it.
        if (!empty($page['noindex'])) {
            $out .= '    <meta name="robots" content="noindex">' . "\n";
        }

        if (!empty($page['meta_description'])) {
            $out .= '    <meta name="description" content="'
                . htmlspecialchars($page['meta_description']) . '">' . "\n";
        }

        if (!empty($page['meta_keywords'])) {
            $out .= '    <meta name="keywords" content="'
                . htmlspecialchars($page['meta_keywords']) . '">' . "\n";
        }

        // Canonical base — from configured site_url, NOT the request host, so the
        // real domain gets attribution even if another domain points at this server.
        $canonicalBase = !empty($config['site_url'])
            ? rtrim($config['site_url'], '/')
            : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                . '://' . ($_SERVER['HTTP_HOST'] ?? ''));

        // OG / Twitter image — only when the page has one; absolute URL required.
        if (!empty($page['og_image'])) {
            // og:image must be an absolute URL for social scrapers. Store paths
            // relative and build the absolute URL from site_url at render time, so
            // moving domains (staging -> live) needs only a config change.
            // Defensive: if an og_image was stored with a full domain (legacy data),
            // strip the scheme+host back to a site-relative path first, so it still
            // resolves to the CURRENT domain rather than a stale one.
            $ogPath = $page['og_image'];
            if (preg_match('#^https?://[^/]+(/.*)$#i', $ogPath, $ogm)) {
                $ogPath = $ogm[1]; // keep only the path portion
            }
            $ogImageUrl = htmlspecialchars($canonicalBase . $ogPath);
            $out .= '    <meta property="og:image" content="' . $ogImageUrl . '">' . "\n";
            $out .= '    <meta property="og:image:width" content="1200">' . "\n";
            $out .= '    <meta property="og:image:height" content="630">' . "\n";
            $out .= '    <meta name="twitter:card" content="summary_large_image">' . "\n";
            $out .= '    <meta name="twitter:image" content="' . $ogImageUrl . '">' . "\n";
        }

        $out .= '    <link rel="canonical" href="'
            . htmlspecialchars($canonicalBase . $currentPath, ENT_QUOTES) . '">' . "\n";

        // Feature stylesheets load only where they're used (3.4): Menus styles
        // live in /css/menus.css and come in only on pages showing a menu.
        if (sonaFeature('menus') && sonaPageHasBlock($page, 'menu')) {
            $out .= '    <link rel="stylesheet" href="/css/menus.css">' . "\n";
        }

        return $out;
    }

    /** Does a page contain a block of this type (including inside Columns)? */
    function sonaPageHasBlock(array $page, string $type): bool
    {
        $content = json_decode((string) ($page['content'] ?? ''), true);
        $find = function (array $blocks) use (&$find, $type): bool {
            foreach ($blocks as $b) {
                if (!is_array($b)) {
                    continue;
                }
                if (($b['type'] ?? '') === $type) {
                    return true;
                }
                foreach ((array) ($b['data']['cols'] ?? []) as $col) {
                    if (is_array($col) && $find((array) ($col['blocks'] ?? []))) {
                        return true;
                    }
                }
            }
            return false;
        };
        return is_array($content) && $find((array) ($content['blocks'] ?? []));
    }

    /**
     * Render the hero banner for a page, or an empty string if no hero image is set.
     * The title and subtitle overlay the image. Deliberately minimal markup so
     * designers can restyle freely via .site-hero in the frontend CSS.
     *
     * @param array $page The current page data.
     * @return string
     */
    function renderHero(array $page): string
    {
        if (empty($page['hero_image'])) {
            return '';
        }

        $img = htmlspecialchars($page['hero_image'], ENT_QUOTES);

        $out  = '<section class="site-hero" style="background-image: url(\'' . $img . '\');">' . "\n";
        $out .= '    <div class="site-hero__overlay">' . "\n";

        if (!empty($page['hero_title'])) {
            $out .= '        <h1 class="site-hero__title">'
                . htmlspecialchars($page['hero_title']) . '</h1>' . "\n";
        }
        if (!empty($page['hero_subtitle'])) {
            $out .= '        <p class="site-hero__subtitle">'
                . htmlspecialchars($page['hero_subtitle']) . '</p>' . "\n";
        }

        $out .= '    </div>' . "\n";
        $out .= '</section>' . "\n";

        return $out;
    }

    /**
     * Render a page's publish date in long format (e.g. "19 July 2026"), wrapped in
     * a <time> element with a machine-readable datetime attribute for SEO.
     *
     * Returns an empty string unless the page has "show_date" enabled and a valid
     * date — so the developer can safely call this anywhere in their template and
     * it simply outputs nothing when the author hasn't opted in.
     *
     * @param array $page The current page data.
     * @return string
     */
    function renderPublishDate(array $page): string
    {
        if (empty($page['show_date']) || empty($page['date'])) {
            return '';
        }

        $ts = strtotime($page['date']);
        if ($ts === false) {
            return '';
        }

        $iso  = date('Y-m-d', $ts);
        $long = date('j F Y', $ts); // e.g. 19 July 2026

        return '<p class="page-date"><time datetime="' . htmlspecialchars($iso, ENT_QUOTES) . '">'
            . htmlspecialchars($long) . '</time></p>';
    }

    /**
     * renderBlogList — outputs a chronological list of "blog" posts.
     *
     * A blog is simply a normal parent page (e.g. slug "blog", "news", "my-blog")
     * whose published child pages are the posts. This lists those children,
     * newest first by their `date` field, as linked cards showing the social
     * image, title, date, and meta description (as an excerpt).
     *
     * Reuses fields the author already fills in (og_image, meta_description, date)
     * so posts need no extra "blog-specific" data entry.
     *
     * Usage:
     *   renderBlogList('news')            // all posts, no pagination
     *   renderBlogList('news', 3)         // 3 latest, no pagination (e.g. homepage)
     *   renderBlogList('news', 10, true)  // 10 per page, with ?page=N controls
     *
     * Pinned posts: on the blog's OWN page (e.g. /news) pinned posts sit at the
     * top. Anywhere else — such as a "latest 3" feed on the homepage — the list
     * is plain newest-first, so a pinned post appears in its normal date
     * position instead of hogging the feed. This is detected automatically;
     * pass $pinnedFirst = true or false to force it either way.
     *
     * @param string    $parentSlug  The slug of the blog/news parent page.
     * @param int|null  $limit       Max posts to show (per page if paginating). Null = all.
     * @param bool      $paginate    Whether to show ?page=N pagination controls.
     * @param int       $columns     Cards across (1–4).
     * @param bool|null $pinnedFirst Pinned posts first? Null = automatic (only on
     *                               the blog's own page).
     * @return string
     */
    function renderBlogList(string $parentSlug, ?int $limit = null, bool $paginate = false, int $columns = 1, ?bool $pinnedFirst = null): string
    {
        $allPages = getAllPages();

        // Find the parent page by slug
        $parent = null;
        foreach ($allPages as $p) {
            if (($p['slug'] ?? '') === $parentSlug) {
                $parent = $p;
                break;
            }
        }
        if (!$parent) {
            return '<p class="cms-bloglist__empty">No posts found.</p>';
        }

        // Collect published children of that parent
        $parentFilename = $parent['filename'] ?? '';
        $posts = [];
        foreach ($allPages as $p) {
            if (($p['page_parent'] ?? '') === $parentFilename
                && ($p['status'] ?? '') === 'published') {
                $posts[] = $p;
            }
        }

        if (empty($posts)) {
            return '<p class="cms-bloglist__empty">No posts yet.</p>';
        }

        // Pinned posts only lead the list on the blog's own page (e.g. /news).
        // Automatic unless the caller forces it: compare the current request
        // path with the parent page's URL. Ends-with matching keeps it working
        // when the site is installed in a subfolder.
        if ($pinnedFirst === null) {
            $parentUrl = function_exists('buildPageUrl')
                ? buildPageUrl($parent, $allPages)
                : '/' . $parentSlug;
            $parentUrl = rtrim($parentUrl, '/');
            $request   = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
            $pinnedFirst = $parentUrl !== ''
                && ($request === $parentUrl || substr($request, -strlen($parentUrl)) === $parentUrl);
        }

        // Sort order: newest-first by date (fall back to 0 for missing/invalid
        // dates). When $pinnedFirst is on, pinned posts (the editor checkbox)
        // float above the rest, each group still newest-first.
        usort($posts, function ($a, $b) use ($pinnedFirst) {
            if ($pinnedFirst) {
                $pa = !empty($a['pinned']) ? 1 : 0;
                $pb = !empty($b['pinned']) ? 1 : 0;
                if ($pa !== $pb) {
                    return $pb <=> $pa; // pinned (1) sorts before unpinned (0)
                }
            }
            $da = !empty($a['date']) ? strtotime($a['date']) : 0;
            $db = !empty($b['date']) ? strtotime($b['date']) : 0;
            return $db <=> $da;
        });

        $totalPosts = count($posts);
        $totalPages = 1;
        $currentPage = 1;

        if ($paginate && $limit && $limit > 0) {
            $totalPages = (int) ceil($totalPosts / $limit);
            $currentPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
            $currentPage = min($currentPage, $totalPages);
            $offset = ($currentPage - 1) * $limit;
            $posts = array_slice($posts, $offset, $limit);
        } elseif ($limit && $limit > 0) {
            // Non-paginated limit (e.g. homepage "latest 3")
            $posts = array_slice($posts, 0, $limit);
        }

        // Build the cards
        // Clamp columns to a sensible range and add a modifier class the CSS uses
        // to lay the cards out in a responsive grid.
        $cols = max(1, min(4, $columns));
        $html = '<div class="cms-bloglist cms-bloglist--cols-' . $cols . '">';
        foreach ($posts as $post) {
            $url   = htmlspecialchars(buildPageUrl($post, $allPages), ENT_QUOTES);
            $title = htmlspecialchars($post['title'] ?? 'Untitled');
            $image = $post['og_image'] ?? '';
            // Make domain-independent: strip any stored scheme+host to a relative
            // path so the image resolves on the current domain (handles legacy data
            // saved with a full staging URL).
            if ($image !== '' && preg_match('#^https?://[^/]+(/.*)$#i', $image, $bim)) {
                $image = $bim[1];
            }
            $desc  = trim($post['meta_description'] ?? '');

            $dateHtml = '';
            if (!empty($post['date']) && strtotime($post['date']) !== false) {
                $ts = strtotime($post['date']);
                $dateHtml = '<time class="cms-bloglist__date" datetime="' . date('Y-m-d', $ts) . '">'
                    . date('j F Y', $ts) . '</time>';
            }

            $html .= '<a class="cms-bloglist__card" href="' . $url . '"' . sonaTrackAttr($post['title'] ?? '', 'Blog Click') . '>';

            if ($image !== '') {
                $html .= '<div class="cms-bloglist__image">'
                    . '<img src="' . htmlspecialchars($image, ENT_QUOTES) . '" alt="' . $title . '" loading="lazy">'
                    . '</div>';
            }

            $html .= '<div class="cms-bloglist__body">';
            $html .= '<h3 class="cms-bloglist__title">' . $title . '</h3>';
            $html .= $dateHtml;
            if ($desc !== '') {
                $html .= '<p class="cms-bloglist__excerpt">' . htmlspecialchars($desc) . '</p>';
            }
            $html .= '</div>'; // body
            $html .= '</a>';   // card
        }
        $html .= '</div>'; // bloglist

        // Pagination controls
        if ($paginate && $totalPages > 1) {
            // Preserve the current path, vary only the page query
            $path = strtok($_SERVER['REQUEST_URI'], '?');
            $html .= '<nav class="cms-bloglist__pagination">';
            if ($currentPage > 1) {
                $html .= '<a class="cms-bloglist__pagelink" href="' . htmlspecialchars($path . '?page=' . ($currentPage - 1), ENT_QUOTES) . '">&larr; Newer</a>';
            }
            $html .= '<span class="cms-bloglist__pageinfo">Page ' . $currentPage . ' of ' . $totalPages . '</span>';
            if ($currentPage < $totalPages) {
                $html .= '<a class="cms-bloglist__pagelink" href="' . htmlspecialchars($path . '?page=' . ($currentPage + 1), ENT_QUOTES) . '">Older &rarr;</a>';
            }
            $html .= '</nav>';
        }

        return $html;
    }

} // end SONA_FUNCTIONS_LOADED guard