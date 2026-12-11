// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * ButtonTool — custom Editor.js Block Tool for inserting a call-to-action
 * button with editable text, URL, a primary/secondary style, and
 * left/centre/right alignment.
 *
 * Written to replace the third-party editorjs-button (AnyButton) plugin,
 * whose blocks could not be removed once added. Because this is a standard
 * Block Tool, Editor.js's own block menu ("⋮⋮" → Delete) removes it cleanly.
 *
 * Usage: register in your EditorJS config, e.g.
 *   tools: { button: ButtonTool }
 *
 * Saved block data shape:
 *   { "type": "button", "data": { "text": "Click me", "url": "https://…",
 *                                 "style": "primary", "align": "left" } }
 *
 * "align" is "left" (default), "center" or "right". Buttons saved before
 * alignment existed have no "align" and load as "left", so nothing moves.
 * The frontend renderer turns "center"/"right" into a cms-align-* class on
 * the button's wrapper.
 */
class ButtonTool {
    static get toolbox() {
        return {
            title: 'Button',
            icon: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="8" width="18" height="8" rx="4" fill="currentColor"/></svg>'
        };
    }

    // Allow this block to be removed/converted like any other.
    static get isReadOnlySupported() {
        return true;
    }

    constructor({ data, api }) {
        this.api = api;
        this.data = {
            text: (data && data.text) ? data.text : '',
            url: (data && data.url) ? data.url : '',
            style: (data && data.style === 'secondary') ? 'secondary' : 'primary',
            align: (data && ['center', 'right'].includes(data.align)) ? data.align : 'left'
        };
        this.wrapper = null;
    }

    /**
     * Build a row of toggle buttons (one active at a time) bound to
     * this.data[key]. Reuses the existing style-button classes, so no
     * admin CSS changes are needed.
     */
    makeToggleGroup(key, options) {
        const wrap = document.createElement('div');
        wrap.classList.add('cms-button-tool__styles');

        options.forEach(({ value, label }) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = label;
            btn.classList.add('cms-button-tool__style-btn');
            if (this.data[key] === value) {
                btn.classList.add('cms-button-tool__style-btn--active');
            }
            btn.addEventListener('click', () => {
                this.data[key] = value;
                wrap.querySelectorAll('.cms-button-tool__style-btn').forEach((b) => {
                    b.classList.remove('cms-button-tool__style-btn--active');
                });
                btn.classList.add('cms-button-tool__style-btn--active');
            });
            wrap.appendChild(btn);
        });

        return wrap;
    }

    render() {
        this.wrapper = document.createElement('div');
        this.wrapper.classList.add('cms-button-tool');

        // Text input
        const textInput = document.createElement('input');
        textInput.type = 'text';
        textInput.placeholder = 'Button text';
        textInput.value = this.data.text;
        textInput.classList.add('cms-button-tool__input');
        textInput.addEventListener('input', () => {
            this.data.text = textInput.value;
        });

        // URL input
        const urlInput = document.createElement('input');
        urlInput.type = 'text';
        urlInput.placeholder = 'https://example.com';
        urlInput.value = this.data.url;
        urlInput.classList.add('cms-button-tool__input');
        urlInput.addEventListener('input', () => {
            this.data.url = urlInput.value;
        });

        // Style selector (primary / secondary)
        const styleWrap = this.makeToggleGroup('style', [
            { value: 'primary',   label: 'Primary' },
            { value: 'secondary', label: 'Secondary' }
        ]);

        // Alignment selector (left / centre / right)
        const alignWrap = this.makeToggleGroup('align', [
            { value: 'left',   label: 'Left' },
            { value: 'center', label: 'Centre' },
            { value: 'right',  label: 'Right' }
        ]);

        this.wrapper.appendChild(textInput);
        this.wrapper.appendChild(urlInput);
        this.wrapper.appendChild(styleWrap);
        this.wrapper.appendChild(alignWrap);

        return this.wrapper;
    }

    save() {
        return {
            text: this.data.text.trim(),
            url: this.data.url.trim(),
            style: this.data.style,
            align: this.data.align
        };
    }

    // Basic validation — an empty button (no text or no URL) is dropped on save
    validate(savedData) {
        return savedData.text !== '' && savedData.url !== '';
    }
}