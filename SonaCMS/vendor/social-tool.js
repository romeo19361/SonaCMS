// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * SocialTool — Editor.js Block Tool for a row of round social media icons
 * linking to a site's Facebook and Instagram pages.
 *
 * Fill in a URL for each network you want shown; empty ones are left out.
 * A block with no URLs at all is dropped on save. Icons are inline SVG,
 * with no icon font or external requests (they match sonaSocialIcon() in
 * functions.php).
 *
 * Register: tools: { social: SocialTool }
 *
 * Saved data:
 *   { "type": "social",
 *     "data": { "facebook": "https://www.facebook.com/…",
 *               "instagram": "https://www.instagram.com/…",
 *               "align": "center" } }
 *
 * "align" is "left", "center" (default) or "right".
 * To add a network later: add it to SONA_SOCIAL_NETWORKS here, and to
 * sonaSocialIcon() and the 'social' case in functions.php.
 */
const SONA_SOCIAL_NETWORKS = [
    {
        key: 'facebook',
        label: 'Facebook',
        placeholder: 'https://www.facebook.com/yourpage',
        icon: '<svg width="22" height="22" viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="#1877F2"/><path fill="#fff" d="M22 39.7V23h4.6l.7-5H22v-3c0-1.5.6-2.5 2.7-2.5h2.7V8.1c-.6-.1-2.2-.2-3.9-.2-4.4 0-6.6 2.6-6.6 7V18h-4.1v5H17v16.7z"/></svg>'
    },
    {
        key: 'instagram',
        label: 'Instagram',
        placeholder: 'https://www.instagram.com/yourname',
        icon: '<svg width="22" height="22" viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="#E1306C"/><rect x="11" y="11" width="18" height="18" rx="5.5" fill="none" stroke="#fff" stroke-width="2.4"/><circle cx="20" cy="20" r="4.4" fill="none" stroke="#fff" stroke-width="2.4"/><circle cx="25.4" cy="14.6" r="1.4" fill="#fff"/></svg>'
    }
];

class SocialTool {
    static get toolbox() {
        return {
            title: 'Social icons',
            icon: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="7" cy="12" r="4" fill="currentColor"/><circle cx="17" cy="12" r="4" fill="currentColor"/></svg>'
        };
    }

    static get isReadOnlySupported() {
        return true;
    }

    constructor({ data, api, readOnly }) {
        this.api = api;
        this.readOnly = !!readOnly;
        this.data = { align: (data && ['left', 'right'].includes(data.align)) ? data.align : 'center' };
        SONA_SOCIAL_NETWORKS.forEach(({ key }) => {
            this.data[key] = (data && typeof data[key] === 'string') ? data[key] : '';
        });
        this.wrapper = null;
    }

    render() {
        this.wrapper = document.createElement('div');
        this.wrapper.classList.add('cms-social-tool');

        // One row per network: icon + URL input
        SONA_SOCIAL_NETWORKS.forEach(({ key, label, placeholder, icon }) => {
            const row = document.createElement('label');
            row.classList.add('cms-social-tool__row');
            row.title = label;

            const iconEl = document.createElement('span');
            iconEl.classList.add('cms-social-tool__icon');
            iconEl.innerHTML = icon;

            const input = document.createElement('input');
            input.type = 'url';
            input.placeholder = placeholder;
            input.value = this.data[key];
            input.disabled = this.readOnly;
            input.setAttribute('aria-label', label + ' URL');
            input.classList.add('cms-social-tool__input');
            input.addEventListener('input', () => {
                this.data[key] = input.value;
            });

            row.appendChild(iconEl);
            row.appendChild(input);
            this.wrapper.appendChild(row);
        });

        // Alignment (left / centre / right)
        const alignWrap = document.createElement('div');
        alignWrap.classList.add('cms-social-tool__align');
        [['left', 'Left'], ['center', 'Centre'], ['right', 'Right']].forEach(([value, text]) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = text;
            btn.disabled = this.readOnly;
            btn.classList.add('cms-social-tool__align-btn');
            if (this.data.align === value) btn.classList.add('cms-social-tool__align-btn--active');
            btn.addEventListener('click', () => {
                this.data.align = value;
                alignWrap.querySelectorAll('.cms-social-tool__align-btn').forEach((b) => {
                    b.classList.remove('cms-social-tool__align-btn--active');
                });
                btn.classList.add('cms-social-tool__align-btn--active');
            });
            alignWrap.appendChild(btn);
        });
        this.wrapper.appendChild(alignWrap);

        return this.wrapper;
    }

    save() {
        const out = { align: this.data.align };
        SONA_SOCIAL_NETWORKS.forEach(({ key }) => {
            out[key] = (this.data[key] || '').trim();
        });
        return out;
    }

    // Drop the block if no network has a URL
    validate(savedData) {
        return SONA_SOCIAL_NETWORKS.some(({ key }) => savedData[key] !== '');
    }
}