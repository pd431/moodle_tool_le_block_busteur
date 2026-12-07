// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Multi-select on the block list, with the usual Shift and Ctrl/Cmd behaviour (DECISIONS.md D15).
 *
 * - Checkbox click toggles that row and keeps the others; Shift+click sets every row from the last
 *   clicked one to this one the same way.
 * - Click elsewhere on a row selects only that row; Ctrl/Cmd+click toggles it; Shift+click selects the
 *   range from the last clicked row.
 * - Space toggles the focused row, Shift+Space extends from the last row, Up/Down move between rows,
 *   Shift+Up/Down extend the selection, Esc clears it.
 * - The header checkbox selects the page, then offers every row matching the filter.
 *
 * @module     tool_le_block_busteur/selection
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

const INTERACTIVE = 'a, button, input, label, select, textarea, [data-region="preview"] a';

/**
 * Set up the list.
 *
 * @param {string} formSelector the list's form
 * @param {number} total rows matching the filter, across pages
 */
export const init = (formSelector, total) => {
    const form = document.querySelector(formSelector);
    if (!form) {
        return;
    }
    const boxes = () => Array.from(form.querySelectorAll('[data-action="select-row"]'));
    const pageBox = form.querySelector('[data-action="select-page"]');
    const allMatching = form.querySelector('[data-region="allmatching"]');
    const allMatchingButton = form.querySelector('[data-action="select-all-matching"]');
    const count = form.querySelector('[data-region="count"]');
    let anchor = null;

    const setRow = (box, checked) => {
        box.checked = checked;
        box.closest('tr').classList.toggle('table-active', checked);
    };

    const setRange = (from, to, checked) => {
        const list = boxes();
        const [start, end] = from < to ? [from, to] : [to, from];
        for (let i = start; i <= end; i++) {
            setRow(list[i], checked);
        }
    };

    const update = async() => {
        const list = boxes();
        const selected = list.filter((box) => box.checked);
        list.forEach((box) => box.closest('tr').classList.toggle('table-active', box.checked));
        if (pageBox) {
            pageBox.checked = selected.length > 0 && selected.length === list.length;
            pageBox.indeterminate = selected.length > 0 && selected.length < list.length;
        }
        const pageAll = pageBox && pageBox.checked && total > list.length;
        allMatchingButton.classList.toggle('d-none', !pageAll || allMatching.value === '1');
        if (!pageAll) {
            allMatching.value = '0';
        }
        if (allMatching.value === '1') {
            count.textContent = await getString('selectedallmatching', 'tool_le_block_busteur', total);
        } else if (selected.length === 0) {
            count.textContent = await getString('selectednone', 'tool_le_block_busteur');
        } else {
            const sum = (key) => selected.reduce((n, box) => n + Number(box.closest('tr').dataset[key] || 0), 0);
            count.textContent = await getString('selectedsome', 'tool_le_block_busteur',
                {rows: selected.length, copies: sum('copies'), courses: sum('courses')});
        }
    };

    form.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-action="toggle-preview"]');
        if (toggle) {
            const preview = toggle.parentElement.querySelector('[data-region="preview"]');
            const collapsed = preview.classList.toggle('is-collapsed');
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            getString(collapsed ? 'showmore' : 'showless', 'tool_le_block_busteur').then((s) => {
                toggle.textContent = s;
                return s;
            }).catch(() => null);
            return;
        }
        if (e.target === allMatchingButton) {
            allMatching.value = '1';
            update();
            return;
        }
        if (e.target === pageBox) {
            boxes().forEach((box) => setRow(box, pageBox.checked));
            allMatching.value = '0';
            anchor = null;
            update();
            return;
        }
        const list = boxes();
        const box = e.target.closest('[data-action="select-row"]');
        if (box) {
            // The browser has already toggled it.
            const index = list.indexOf(box);
            if (e.shiftKey && anchor !== null) {
                setRange(anchor, index, box.checked);
            }
            anchor = index;
            allMatching.value = '0';
            update();
            return;
        }
        const row = e.target.closest('tr[data-region="row"]');
        if (!row || e.target.closest(INTERACTIVE)) {
            return;
        }
        const rowBox = row.querySelector('[data-action="select-row"]');
        const index = list.indexOf(rowBox);
        if (e.shiftKey && anchor !== null) {
            if (!(e.ctrlKey || e.metaKey)) {
                list.forEach((b) => setRow(b, false));
            }
            setRange(anchor, index, true);
        } else if (e.ctrlKey || e.metaKey) {
            setRow(rowBox, !rowBox.checked);
            anchor = index;
        } else {
            list.forEach((b) => setRow(b, b === rowBox));
            anchor = index;
        }
        allMatching.value = '0';
        update();
    });

    // Shift+click on a row shouldn't select the page's text.
    form.addEventListener('mousedown', (e) => {
        if (e.shiftKey && e.target.closest('tr[data-region="row"]')) {
            e.preventDefault();
        }
    });

    form.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            boxes().forEach((b) => setRow(b, false));
            allMatching.value = '0';
            anchor = null;
            update();
            return;
        }
        const box = e.target.closest('[data-action="select-row"]');
        if (!box) {
            return;
        }
        const list = boxes();
        const index = list.indexOf(box);
        if (e.key === ' ' && e.shiftKey && anchor !== null) {
            e.preventDefault();
            setRange(anchor, index, true);
            update();
        } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            const next = list[index + (e.key === 'ArrowDown' ? 1 : -1)];
            if (!next) {
                return;
            }
            e.preventDefault();
            next.focus();
            if (e.shiftKey) {
                if (anchor === null) {
                    anchor = index;
                    setRow(box, true);
                }
                setRow(next, true);
                update();
            }
        }
    });

    form.addEventListener('submit', (e) => {
        if (allMatching.value !== '1' && !boxes().some((b) => b.checked)) {
            e.preventDefault();
        }
    });

    update();
};
