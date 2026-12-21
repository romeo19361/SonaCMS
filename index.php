<?php
// /public_html/index.php
//
// Frontend entry point — front controller for all public pages.
// Reads the URL path, maps it to a page slug, and renders the matching page.

error_reporting(E_ALL);
ini_set('display_errors', 0); // never show errors to visitors on the frontend

require __DIR__ . '/SonaCMS/app/paths.php';
require __DIR__ . '/SonaCMS/app/functions.php';
require __DIR__ . '/inc/nav.php';

$config = require __DIR__ . '/SonaCMS/config.php';

// Apply the site's configured timezone so frontend dates (publish dates, blog
// listings) use the site's local time, not the server default.
if (function_exists('applyTimezone')) {
    applyTimezone($config);
}

// Determine the current slug from the URL path.
// A request to the domain root (/) maps to "home".
// The path is taken up to any "?" and repeated slashes are collapsed, so odd
// URLs like "//about" resolve to /about instead of being misread by
// parse_url() as a host name (which served the homepage under any "//…" URL).
$requestPath = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$urlPath = trim(preg_replace('#/+#', '/', (string) $requestPath), '/');
$currentSlug = $urlPath === '' ? 'home' : $urlPath;
$currentPath = $urlPath === '' ? '/' : '/' . $urlPath;

// Page addresses are always lowercase, so send "/About" to "/about"
// permanently: one address per page for search engines, and no 404 for a
// capital typed by hand. Real files (images, PDFs) never reach index.php.
if ($urlPath !== strtolower($urlPath)) {
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: /' . strtolower($urlPath) . ($qs !== '' ? '?' . $qs : ''), true, 301);
    exit;
}

// The home page lives at "/" only: send /home there permanently, so search
// engines don't see the same page at two addresses.
if ($urlPath === 'home') {
    header('Location: /', true, 301);
    exit;
}

$page = getPageBySlug($currentSlug);

// If no matching published page found, 404
if (!$page) {
    http_response_code(404);
    require __DIR__ . '/inc/404.php';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php echo renderPageHead($page, $config, $currentPath); ?>
    <link rel="icon" href="/images/favicon.ico" sizes="any">
    <link rel="stylesheet" href="/css/styles.css">
    <link rel="stylesheet" href="/css/navigationA.css">
    <link rel="stylesheet" href="/css/forms.css">
    <link rel="stylesheet" href="/css/theme.css"><!-- this site's own look; loaded last so it wins -->
    <!-- Click labels → Google Analytics. Does nothing unless the site runs GA;
         see "Analytics and click tracking" in INSTALL.md. -->
    <script defer src="/js/track.js"></script>
</head>
<body>

<header class="site-header">
    <div class="site-wrap site-header__inner">
        <a class="site-logo" href="/">
            <img src="/images/SonaCMS.svg" alt="SonaCMS">
        </a>
        <?php echo navigationA(getPageTree(), 0, $currentPath); ?>
    </div>
</header>

<?php echo renderHero($page); ?>

<main class="site-main">
    <div class="site-wrap">

        <div class="cms-content">
            <?php
            // ── Page content ──────────────────────────────────────────────
            // Publish date shows only if the page opted in (renderPublishDate
            // returns nothing otherwise). Then the page's own editor content.
            echo renderPublishDate($page);
            echo renderContent($page['content'] ?? '');

            // ── Blog / news listings ──────────────────────────────────────
            // These use a "news" parent page whose published children are the
            // posts. Adjust the 'news' slug below if you filed your blog under
            // a different parent (e.g. 'blog' or 'my-blog'), and remove either
            // block if you don't need it.
            if ($currentSlug === 'home') {
                // Homepage: 3 latest posts, 3 across (no pagination)
                echo renderBlogList('news', 3, false, 3);
            } elseif ($currentSlug === 'news') {
                // News index page: 10 posts per page, 2 across, with pagination
                echo renderBlogList('news', 10, true, 2);
            }
            ?>
        </div>

    </div>
</main>

<footer class="site-footer">
    <div class="site-wrap">
        <?php require __DIR__ . '/inc/footer.php'; ?>
    </div>
</footer>

<!-- Lightbox overlay (used by image blocks set to "lightbox" mode). -->
<div id="cms-lightbox" class="cms-lightbox-overlay" aria-hidden="true">
    <span class="cms-lightbox-overlay__close" aria-label="Close">&times;</span>
    <button class="cms-lightbox-overlay__nav cms-lightbox-overlay__prev" aria-label="Previous">&#8249;</button>
    <figure class="cms-lightbox-overlay__figure">
        <img class="cms-lightbox-overlay__img" src="" alt="">
        <figcaption class="cms-lightbox-overlay__caption"></figcaption>
    </figure>
    <button class="cms-lightbox-overlay__nav cms-lightbox-overlay__next" aria-label="Next">&#8250;</button>
</div>
<script src="/js/lightbox.js"></script>

</body>
</html>