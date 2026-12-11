// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * CardTool — a general-purpose card block for Editor.js.
 *
 * A picture, a title, a description and an optional button. Built generic:
 * accommodation listings, services, team members, products, events. Drop
 * several into a Columns block for a row of cards.
 *
 * When a link is set, the WHOLE card is clickable; the button is a visual cue
 * inside that one link (never a second link). Without a link the card is not
 * clickable and no button is shown.
 *
 * Colours: the title and button colours default to site-wide CSS variables
 * (--cms-card-title, --cms-card-button). Each card can optionally override
 * either one here; an empty value means "use the site default".
 *
 * Register: tools: { card: CardTool }
 *
 * Saved data:
 *   {
 *     "image": "/assets/images/uploads/ab12….jpg",
 *     "title": "Seaview Cottage",
 *     "text": "Two bedrooms, sleeps four…",
 *     "url": "https://…",
 *     "newTab": true,
 *     "buttonText": "Book now",
 *     "titleColor": "",        // "" = site default
 *     "buttonColor": "#0b6e4f"
 *   }
 */

const SONA_CARD_DEFAULT_TITLE = '#1d202b';
const SONA_CARD_DEFAULT_BUTTON = '#1d202b';

class CardTool {
    static get toolbox() {
        return {
            title: 'Card',
            icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="4" y="3" width="16" height="18" rx="2" stroke="currentColor" stroke-width="2"/><path d="M4 11h16" stroke="currentColor" stroke-width="2"/><path d="M8 15h8M8 18h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
        };
    }

    static get isReadOnlySupported() {
        return true;
    }

    constructor({ data }) {
        const hex = (v) => (typeof v === 'string' && /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(v)) ? v : '';
        this.data = {
            image: (data && typeof data.image === 'string') ? data.image : '',
            title: (data && data.title) ? data.title : '',
            text: (data && data.text) ? data.text : '',
            url: (data && data.url) ? data.url : '',
            newTab: (data && typeof data.newTab === 'boolean') ? data.newTab : false,
            buttonText: (data && data.buttonText) ? data.buttonText : '',
            titleColor: hex(data && data.titleColor),
            buttonColor: hex(data && data.buttonColor)
        };
        this.wrapper = null;
    }

    render() {
        this.wrapper = document.createElement('div');
        this.wrapper.classList.add('cms-card-tool');

        // ── Picture ──
        this.imageArea = document.createElement('div');
        this.imageArea.classList.add('cms-card-tool__image');
        this.wrapper.appendChild(this.imageArea);
        this._renderImage();

        // ── Title (styled with the title colour as a live preview) ──
        this.titleInput = document.createElement('input');
        this.titleInput.type = 'text';
        this.titleInput.classList.add('cms-card-tool__title');
        this.titleInput.placeholder = 'Title (e.g. Seaview Cottage)';
        this.titleInput.value = this.data.title;
        this.titleInput.addEventListener('input', () => { this.data.title = this.titleInput.value; });
        this.wrapper.appendChild(this.titleInput);

        // ── Description ──
        const text = document.createElement('textarea');
        text.classList.add('cms-card-tool__text');
        text.placeholder = 'Description';
        text.rows = 3;
        text.value = this.data.text;
        text.addEventListener('input', () => { this.data.text = text.value; });
        this.wrapper.appendChild(text);

        // ── Link (makes the whole card clickable) ──
        const url = document.createElement('input');
        url.type = 'text';
        url.classList.add('cms-card-tool__url');
        url.placeholder = 'Link (optional) — makes the whole card clickable, e.g. /stay or https://…';
        url.value = this.data.url;
        url.addEventListener('input', () => { this.data.url = url.value.trim(); this._toggleLinkOptions(); });
        this.wrapper.appendChild(url);

        // Everything below only matters once there's a link.
        this.linkOptions = document.createElement('div');
        this.linkOptions.classList.add('cms-card-tool__link-options');

        const newTabRow = document.createElement('label');
        newTabRow.classList.add('cms-card-tool__newtab');
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = this.data.newTab;
        cb.addEventListener('change', () => { this.data.newTab = cb.checked; });
        const cbText = document.createElement('span');
        cbText.textContent = 'Open link in a new tab';
        newTabRow.appendChild(cb);
        newTabRow.appendChild(cbText);
        this.linkOptions.appendChild(newTabRow);

        // Button text, styled as the button itself (live colour preview)
        this.buttonInput = document.createElement('input');
        this.buttonInput.type = 'text';
        this.buttonInput.classList.add('cms-card-tool__button');
        this.buttonInput.placeholder = 'Button text (optional), e.g. Book now';
        this.buttonInput.value = this.data.buttonText;
        this.buttonInput.addEventListener('input', () => { this.data.buttonText = this.buttonInput.value; });
        this.linkOptions.appendChild(this.buttonInput);

        this.wrapper.appendChild(this.linkOptions);

        // ── Colour overrides ──
        const colors = document.createElement('div');
        colors.classList.add('cms-card-tool__colors');
        colors.appendChild(this._colorControl('Title colour', 'titleColor', SONA_CARD_DEFAULT_TITLE));
        this.buttonColorControl = this._colorControl('Button colour', 'buttonColor', SONA_CARD_DEFAULT_BUTTON);
        colors.appendChild(this.buttonColorControl);
        this.wrapper.appendChild(colors);

        const hint = document.createElement('p');
        hint.classList.add('cms-card-tool__hint');
        hint.textContent = 'Leave a colour unticked to use the site’s default. Put cards in a Columns block to show them side by side.';
        this.wrapper.appendChild(hint);

        this._applyPreviewColours();
        this._toggleLinkOptions();

        return this.wrapper;
    }

    // ── Picture: upload, preview (4:3, as on the site), replace, remove ──
    _renderImage() {
        this.imageArea.innerHTML = '';

        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/*';
        fileInput.style.display = 'none';

        const pick = document.createElement('button');
        pick.type = 'button';
        pick.classList.add('cms-card-tool__pick');

        if (this.data.image) {
            const frame = document.createElement('div');
            frame.classList.add('cms-card-tool__frame');
            const img = document.createElement('img');
            // Show it site-relative, as the front end does, so a picture saved
            // under an old domain (e.g. staging) still previews after a move.
            img.src = this.data.image.replace(/^https?:\/\/[^/]+(?=\/)/i, '');
            img.alt = '';
            frame.appendChild(img);
            this.imageArea.appendChild(frame);

            const actions = document.createElement('div');
            actions.classList.add('cms-card-tool__image-actions');

            pick.textContent = 'Replace picture';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.classList.add('cms-card-tool__remove');
            remove.textContent = 'Remove picture';
            remove.addEventListener('click', () => {
                this.data.image = '';
                this._renderImage();
            });

            actions.appendChild(pick);
            actions.appendChild(remove);
            this.imageArea.appendChild(actions);
        } else {
            pick.textContent = 'Select a picture';
            this.imageArea.appendChild(pick);
        }

        pick.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
            const file = fileInput.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('image', file); // upload.php expects field name "image"

            const label = pick.textContent;
            pick.textContent = 'Uploading…';
            pick.disabled = true;

            fetch('upload.php', { method: 'POST', body: formData })
                .then((r) => r.json())
                .then((res) => {
                    if (res && res.success === 1 && res.file && res.file.url) {
                        this.data.image = res.file.url;
                        this._renderImage();
                    } else {
                        alert('Picture upload failed. Please try a different file.');
                        pick.textContent = label;
                        pick.disabled = false;
                    }
                })
                .catch(() => {
                    alert('Picture upload failed. Please try again.');
                    pick.textContent = label;
                    pick.disabled = false;
                });
        });
        this.imageArea.appendChild(fileInput);
    }

    // A colour override: a "custom" tickbox plus a picker. Unticked = "" =
    // use the site default (the CSS variable), so a site-wide colour change
    // still reaches every card that hasn't been given its own colour.
    _colorControl(label, key, fallback) {
        const wrap = document.createElement('div');
        wrap.classList.add('cms-card-tool__color');

        const toggle = document.createElement('label');
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = this.data[key] !== '';
        const span = document.createElement('span');
        span.textContent = label;
        toggle.appendChild(cb);
        toggle.appendChild(span);

        const picker = document.createElement('input');
        picker.type = 'color';
        picker.value = this.data[key] || fallback;
        picker.disabled = !cb.checked;

        cb.addEventListener('change', () => {
            picker.disabled = !cb.checked;
            this.data[key] = cb.checked ? picker.value : '';
            this._applyPreviewColours();
        });
        picker.addEventListener('input', () => {
            if (cb.checked) {
                this.data[key] = picker.value;
                this._applyPreviewColours();
            }
        });

        wrap.appendChild(toggle);
        wrap.appendChild(picker);
        return wrap;
    }

    _applyPreviewColours() {
        if (this.titleInput) {
            this.titleInput.style.color = this.data.titleColor || SONA_CARD_DEFAULT_TITLE;
        }
        if (this.buttonInput) {
            this.buttonInput.style.backgroundColor = this.data.buttonColor || SONA_CARD_DEFAULT_BUTTON;
        }
    }

    _toggleLinkOptions() {
        const linked = this.data.url !== '';
        if (this.linkOptions) {
            this.linkOptions.style.display = linked ? 'block' : 'none';
        }
        if (this.buttonColorControl) {
            this.buttonColorControl.style.display = linked ? 'flex' : 'none';
        }
    }

    save() {
        return {
            image: this.data.image,
            title: this.data.title.trim(),
            text: this.data.text.trim(),
            url: this.data.url.trim(),
            newTab: this.data.newTab,
            buttonText: this.data.buttonText.trim(),
            titleColor: this.data.titleColor,
            buttonColor: this.data.buttonColor
        };
    }
}
