// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT

/**
 * SonaColumnsTool — extends @calumk/editorjs-columns (MIT) to allow 2 to 5
 * columns. The original plugin only offers 2 or 3.
 *
 * The saved data is unchanged ({ cols: [ {blocks}, ... ] }), so pages made
 * with the original tool open as before, and the public site renders however
 * many columns there are.
 *
 * Load after the editorjs-columns bundle (which defines window.editorjsColumns).
 */
(function () {
    if (typeof window.editorjsColumns !== 'function') {
        return;
    }

    class SonaColumnsTool extends window.editorjsColumns {
        static get MAX_COLUMNS() {
            return 5;
        }

        renderSettings() {
            const items = [];
            for (let n = 2; n <= SonaColumnsTool.MAX_COLUMNS; n++) {
                items.push({
                    icon: String(n),
                    label: n + ' Columns',
                    isActive: this.editors.numberOfColumns === n,
                    closeOnActivate: true,
                    onActivate: () => { this._setColumns(n); }
                });
            }
            items.push({
                icon: 'R',
                label: 'Roll columns',
                onActivate: () => { this._rollCols(); }
            });
            return items;
        }

        async _setColumns(n) {
            const current = this.editors.numberOfColumns;
            if (n === current) {
                return;
            }

            if (n < current) {
                // Collect what's in the columns about to go, and ask first
                // if any of them have content.
                await this.save();
                const losing = this.data.cols.slice(n);
                const hasContent = losing.some(function (c) {
                    return c && Array.isArray(c.blocks) && c.blocks.length > 0;
                });
                if (hasContent) {
                    const which = n + 1 === current ? 'column ' + current : 'columns ' + (n + 1) + '–' + current;
                    if (!window.confirm('Going to ' + n + ' columns will delete ' + which + (n + 1 === current ? ' and its content' : ' and their content') + '. Continue?')) {
                        return;
                    }
                }
                // Remove the extra editors and their data BEFORE re-rendering,
                // because re-rendering saves every open editor first.
                this.editors.cols.splice(n).forEach(function (ed) {
                    try { ed.destroy(); } catch (e) { /* already gone */ }
                });
                this.data.cols.length = n;
            }

            this.editors.numberOfColumns = n;
            await this._rerender();
        }
    }

    window.SonaColumnsTool = SonaColumnsTool;
})();
