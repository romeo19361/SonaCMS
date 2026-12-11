// /js/track.js
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Google Analytics bridge for SonaCMS click labels.
//
// SonaCMS gives its links a plain-English data-track label, e.g.
// data-track="Book now Button Click". When the site runs Google Analytics 4
// (gtag.js), this sends each labelled click to GA as a "track_click" event:
//   link_label — the human label (register it as a custom dimension in GA
//                admin to see it in reports)
//   link_url   — where the link goes
//
// Without GA on the page it does nothing at all: no errors, no requests.
// One delegated listener covers every labelled link, including ones added
// later. To remove it, delete the <script src="/js/track.js"> line in index.php.

(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var el = e.target && e.target.closest ? e.target.closest('[data-track]') : null;
        if (!el) return;

        var label = el.getAttribute('data-track');
        if (!label || typeof window.gtag !== 'function') return;

        window.gtag('event', 'track_click', {
            link_label: label,
            link_url: el.href || ''
        });
    }, true); // capture phase: runs before the browser follows the link
})();