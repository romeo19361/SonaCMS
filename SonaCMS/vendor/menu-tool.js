// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * MenuTool — custom Editor.js Block Tool for placing a restaurant/café menu
 * (kept on the Menus screen) into a page.
 *
 * Like the Author block, it only stores WHICH menu to show (and optionally
 * one section of it). The menu itself is rendered server-side at page view,
 * so the kitchen's edits appear without anyone re-saving the page.
 *
 * The dropdowns are populated from a global the page sets:
 *   window.SONA_MENUS = [{ id: 'dinner', name: 'Dinner',
 *                          sections: [{ id: 'a1b2c3d4', heading: 'Starters' }, ...] }, ...];
 * (editor.php injects this via getAllMenus().)
 *
 * Saved block data shape:
 *   { "type": "menu", "data": { "menuId": "dinner", "sectionId": "" } }
 *   sectionId "" = the whole menu.
 */
class MenuTool {
    static get toolbox() {
        return {
            title: 'Menu',
            icon: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M7 3v8a2 2 0 0 0 2 2v8M5 3v5M9 3v5M17 21V3c-2 1-3 4-3 7s1 4 3 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
        };
    }

    static get isReadOnlySupported() {
        return true;
    }

    constructor({ data, readOnly }) {
        this.data = {
            menuId: (data && data.menuId) ? data.menuId : '',
            sectionId: (data && data.sectionId) ? data.sectionId : ''
        };
        this.readOnly = !!readOnly;
        this.wrapper = null;
    }

    render() {
        this.wrapper = document.createElement('div');
        this.wrapper.classList.add('cms-author-tool', 'cms-menu-tool');

        const menus = Array.isArray(window.SONA_MENUS) ? window.SONA_MENUS : [];

        if (menus.length === 0) {
            const notice = document.createElement('p');
            notice.classList.add('cms-author-tool__notice');
            notice.textContent = 'No menus found. Create one under Menus first.';
            this.wrapper.appendChild(notice);
            return this.wrapper;
        }

        const label = document.createElement('label');
        label.classList.add('cms-author-tool__label');
        label.textContent = 'Insert menu:';

        const select = document.createElement('select');
        select.classList.add('cms-author-tool__select');
        select.disabled = this.readOnly;
        this._option(select, '', '— Choose a menu —', this.data.menuId === '');
        menus.forEach((m) => this._option(select, m.id, m.name || m.id, m.id === this.data.menuId));

        const sLabel = document.createElement('label');
        sLabel.classList.add('cms-author-tool__label');
        sLabel.textContent = 'Show:';

        this._sectionSelect = document.createElement('select');
        this._sectionSelect.classList.add('cms-author-tool__select');
        this._sectionSelect.disabled = this.readOnly;

        select.addEventListener('change', () => {
            this.data.menuId = select.value;
            this.data.sectionId = '';
            this._fillSections(menus);
            this._renderPreview(menus);
        });
        this._sectionSelect.addEventListener('change', () => {
            this.data.sectionId = this._sectionSelect.value;
            this._renderPreview(menus);
        });

        this.wrapper.appendChild(label);
        this.wrapper.appendChild(select);
        this.wrapper.appendChild(sLabel);
        this.wrapper.appendChild(this._sectionSelect);

        this._previewEl = document.createElement('div');
        this._previewEl.classList.add('cms-author-tool__preview');
        this.wrapper.appendChild(this._previewEl);

        this._fillSections(menus);
        this._renderPreview(menus);
        return this.wrapper;
    }

    _option(select, value, text, selected) {
        const opt = document.createElement('option');
        opt.value = value;
        opt.textContent = text;
        opt.selected = !!selected;
        select.appendChild(opt);
    }

    _fillSections(menus) {
        const sel = this._sectionSelect;
        sel.innerHTML = '';
        this._option(sel, '', 'The whole menu', this.data.sectionId === '');
        const menu = menus.find((m) => m.id === this.data.menuId);
        (menu && Array.isArray(menu.sections) ? menu.sections : []).forEach((s) => {
            this._option(sel, s.id, 'Only "' + (s.heading || 'Untitled') + '"', s.id === this.data.sectionId);
        });
        sel.disabled = this.readOnly || !menu;
    }

    _renderPreview(menus) {
        if (!this._previewEl) return;
        const menu = menus.find((m) => m.id === this.data.menuId);
        if (!this.data.menuId) {
            this._previewEl.textContent = '';
            return;
        }
        const name = menu ? (menu.name || menu.id) : this.data.menuId;
        let what = 'The "' + name + '" menu';
        if (this.data.sectionId && menu) {
            const s = (menu.sections || []).find((x) => x.id === this.data.sectionId);
            what = 'The "' + (s ? s.heading : 'chosen') + '" section of the "' + name + '" menu';
        }
        this._previewEl.textContent = what + ' will appear here on the published page, always up to date.';
    }

    save() {
        return { menuId: this.data.menuId, sectionId: this.data.sectionId };
    }

    validate(savedData) {
        return savedData.menuId !== '';
    }
}
