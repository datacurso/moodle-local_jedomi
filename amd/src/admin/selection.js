// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Bulk selection of the APIs and Tables tabs: the rows ticked in the report go to the form that acts on them.
 *
 * Every time a checkbox of the report changes, or the report reloads its rows (page, filters, sorting), the values of the
 * ticked rows are written in the hidden field of the form, the counter is updated and the buttons are enabled while any
 * row is ticked. The form is posted as it is: the page checks the session key and the permission, and asks for
 * confirmation when needed.
 *
 * @module     local_jedomi/admin/selection
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as tableEvents from 'core_table/local/dynamic/events';
import {getString} from 'core/str';
import Selectors from 'local_jedomi/local/admin/selectors';

/**
 * Copy the ticked rows of the report to the form.
 *
 * @param {HTMLElement} wrapper Element that holds the form and the report.
 */
const update = async(wrapper) => {
    const form = wrapper.querySelector(Selectors.selection.form);
    const report = wrapper.querySelector(Selectors.selection.report);
    if (!form || !report) {
        return;
    }
    const values = [...report.querySelectorAll(Selectors.selection.checked)].map((box) => box.value);
    form.querySelector(Selectors.selection.selected).value = values.join(',');
    form.querySelectorAll(Selectors.selection.submit).forEach((button) => {
        button.disabled = values.length === 0;
    });
    form.querySelector(Selectors.selection.count).textContent =
        await getString('selection_count', 'local_jedomi', values.length);
};

/**
 * Initialise the selection of the tab.
 */
export const init = () => {
    const wrapper = document.querySelector(Selectors.selection.wrapper);
    if (!wrapper || wrapper.dataset.initialised) {
        return;
    }
    wrapper.dataset.initialised = '1';

    update(wrapper);

    // Ticking a row or the master checkbox (select all / none).
    wrapper.addEventListener('change', (e) => {
        if (e.target.matches(Selectors.selection.checkbox)) {
            update(wrapper);
        }
    });

    // The report replaces its rows when the page, the filters or the sorting change.
    document.addEventListener(tableEvents.tableContentRefreshed, (e) => {
        if (wrapper.contains(e.target)) {
            update(wrapper);
        }
    });
};
