// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * TableLayoutTune (3.6) — a Block Tune for the Table block that chooses how
 * the table behaves on phones:
 *
 *   stack  — (default) each row becomes a card, with the column headings
 *            shown beside each value. Best for data tables such as a
 *            privacy policy's "what we collect / why / how long".
 *   scroll — the table keeps its shape and swipes sideways. Best for
 *            comparison grids you read down a column.
 *
 * Desktop always shows a normal table. Stacking needs the heading row, so a
 * table without headings always scrolls on phones whatever is chosen here.
 *
 * Stored as block.tunes.tableLayout.mode = 'stack' | 'scroll'.
 */
class TableLayoutTune {
    static get isTune() {
        return true;
    }

    constructor({ data, api }) {
        this.api = api;
        this.modes = {
            stack:  { title: 'Phones: stack rows', icon: 'M4 4h12v4H4z M4 11h12v4H4z' },
            scroll: { title: 'Phones: scroll sideways', icon: 'M3 6h14v8H3z M8 6v8 M13 6v8' },
        };
        this.data = (data && this.modes[data.mode]) ? data : { mode: 'stack' };
        this.wrapper = null;
        this.blockContent = null;
    }

    _icon(mode) {
        const paths = this.modes[mode].icon.split(' M').map((d, i) =>
            '<path d="' + (i ? 'M' : '') + d + '" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" fill="none"/>'
        ).join('');
        return '<svg width="20" height="20" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg">' + paths + '</svg>';
    }

    render() {
        this.wrapper = document.createElement('div');

        Object.keys(this.modes).forEach((mode) => {
            const item = document.createElement('div');
            item.classList.add('ce-popover-item');
            item.innerHTML =
                '<div class="ce-popover-item__icon">' + this._icon(mode) + '</div>' +
                '<div class="ce-popover-item__title">' + this.modes[mode].title + '</div>';

            if (this.data.mode === mode) {
                item.classList.add('ce-popover-item--active');
            }

            item.addEventListener('click', () => {
                this.data.mode = mode;
                this.wrapper.querySelectorAll('.ce-popover-item').forEach((el) =>
                    el.classList.remove('ce-popover-item--active'));
                item.classList.add('ce-popover-item--active');
                this._applyToBlock();
                this.api.toolbar.close();
            });

            this.wrapper.appendChild(item);
        });

        return this.wrapper;
    }

    // Mark the block in the editor so the choice is visible after saving
    wrap(blockContent) {
        this.blockContent = blockContent;
        this._applyToBlock();
        return blockContent;
    }

    _applyToBlock() {
        if (!this.blockContent) return;
        this.blockContent.classList.remove('cms-table-tune--stack', 'cms-table-tune--scroll');
        this.blockContent.classList.add('cms-table-tune--' + this.data.mode);
        this.blockContent.dataset.phoneLayout = this.data.mode === 'scroll'
            ? 'Phones: scroll sideways' : 'Phones: stacked';
    }

    save() {
        return { mode: this.data.mode };
    }
}
