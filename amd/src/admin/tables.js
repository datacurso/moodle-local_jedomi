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
 * Tables tab of the Jedomi settings: filters and pagination of the table list, loaded through AJAX, and the buttons that
 * allow or block every table of the filtered component.
 *
 * @module     local_jedomi/admin/tables
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import Selectors from 'local_jedomi/local/admin/selectors';
import * as Repository from 'local_jedomi/local/admin/repository';

/** @type {number} Milliseconds to wait after typing before searching. */
const SEARCH_DELAY = 350;

/** @type {Map<string, boolean>} Unsaved marks by table name, kept while the page or the filter changes. */
const changes = new Map();

/**
 * Remember the marks of some row checkboxes until the choice is saved.
 *
 * @param {HTMLInputElement[]} boxes Row checkboxes.
 */
const rememberMarks = (boxes) => {
    boxes.forEach((box) => changes.set(box.value, box.checked));
};

/**
 * Show the unsaved marks on the rows of the table.
 *
 * @param {HTMLElement} root Tab root.
 */
const restoreMarks = (root) => {
    root.querySelectorAll(Selectors.tables.check).forEach((box) => {
        if (changes.has(box.value)) {
            box.checked = changes.get(box.value);
        }
    });
};

/**
 * Add to the form the unsaved marks of the tables that are not on the visible page, so saving keeps them.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLFormElement} form Form that saves the choice.
 */
const appendHiddenMarks = (root, form) => {
    const visible = new Set([...root.querySelectorAll(Selectors.tables.check)].map((box) => box.value));
    const addField = (name, value) => {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = name;
        field.value = value;
        form.appendChild(field);
    };
    changes.forEach((checked, name) => {
        if (visible.has(name)) {
            return;
        }
        addField('tb_shown[]', name);
        if (checked) {
            addField('tb_allowed[]', name);
        }
    });
};

/**
 * Current state of the table, read from the page.
 *
 * @param {HTMLElement} root Tab root.
 * @returns {Object} page, search, component and perpage.
 */
const getState = (root) => {
    const page = root.querySelector(Selectors.tables.activePage);
    return {
        page: parseInt(page ? page.dataset.page : '1', 10),
        search: root.querySelector(Selectors.tables.search).value,
        component: root.querySelector(Selectors.tables.component).value,
        perpage: parseInt(root.querySelector(Selectors.tables.perpage).value, 10),
    };
};

/**
 * Keep the filters in the address bar, so a reload shows the same table.
 *
 * @param {Object} state Table state.
 */
const replaceUrl = (state) => {
    const params = new URLSearchParams({
        tab: 'tables',
        'tb_search': state.search,
        'tb_component': state.component,
        'tb_page': state.page,
        'tb_perpage': state.perpage,
    });
    window.history.replaceState(null, '', window.location.pathname + '?' + params.toString());
};

/**
 * Point the Allow all and Block all buttons at the filtered component: they need one.
 *
 * @param {HTMLElement} root Tab root.
 * @param {string} component Component chosen in the filter; empty for none.
 */
const syncBulk = (root, component) => {
    root.querySelector(Selectors.tables.bulkComponent).value = component;
    root.querySelectorAll(Selectors.tables.bulkAction).forEach((button) => {
        button.disabled = component === '';
    });
    root.querySelector(Selectors.tables.bulkHint).classList.toggle('d-none', component !== '');
};

/**
 * Load the table list for a state and replace the rows and the pagination.
 *
 * @param {HTMLElement} root Tab root.
 * @param {Object} state Table state.
 */
const reload = async(root, state) => {
    const pending = new Pending('local_jedomi/admin/tables:reload');
    const tbody = root.querySelector(Selectors.tables.rows);
    tbody.classList.add('local_jedomi-admin-loading');
    try {
        const data = await Repository.getTableList(state);
        if (data.error) {
            throw new Error(data.error);
        }
        const table = await Templates.renderForPromise('local_jedomi/admin/table_list', {
            rows: data.rows,
            hasrows: data.hasrows,
        });
        Templates.replaceNodeContents(root.querySelector(Selectors.tables.tableWrap), table.html, table.js);
        restoreMarks(root);
        const pagination = await Templates.renderForPromise('local_jedomi/admin/table_pagination', data.pagination);
        Templates.replaceNodeContents(root.querySelector(Selectors.tables.pagination), pagination.html, pagination.js);
        root.querySelector(Selectors.tables.checkAll).checked = false;
        syncBulk(root, data.component);
        replaceUrl({...state, page: data.pagination.page});
    } catch (error) {
        Notification.exception(error);
    }
    tbody.classList.remove('local_jedomi-admin-loading');
    pending.resolve();
};

/**
 * Ask for confirmation before every table of a component is allowed.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLElement} button The Allow all button.
 * @param {HTMLFormElement} form Form that posts the action.
 */
const confirmAllowAll = async(root, button, form) => {
    const component = root.querySelector(Selectors.tables.bulkComponent).value;
    const body = await Templates.renderForPromise('local_jedomi/admin/table_bulk_confirm', {
        intro: await getString('tables_bulk_confirm_intro', 'local_jedomi', {component}),
        warning: await getString('tables_bulk_confirm_warning', 'local_jedomi'),
    });
    Notification.saveCancel(
        await getString('tables_bulk_confirm_title', 'local_jedomi'),
        body.html,
        await getString('tables_allow_all', 'local_jedomi'),
        () => form.requestSubmit(button)
    );
};

/**
 * Allow or block every table of the filtered component: allowing waits for the confirmation, blocking does not.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLElement} button The button pressed.
 */
const handleBulk = (root, button) => {
    const form = root.querySelector(Selectors.tables.bulkForm);
    if (button.matches(Selectors.tables.allowAll)) {
        confirmAllowAll(root, button, form);
        return;
    }
    form.requestSubmit(button);
};

/**
 * Register the listeners of the tab.
 *
 * @param {HTMLElement} root Tab root.
 */
const registerEventListeners = (root) => {
    let searchtimer = null;

    root.addEventListener('input', (e) => {
        if (!e.target.closest(Selectors.tables.search)) {
            return;
        }
        clearTimeout(searchtimer);
        searchtimer = setTimeout(() => reload(root, {...getState(root), page: 1}), SEARCH_DELAY);
    });

    root.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.closest(Selectors.tables.search)) {
            e.preventDefault();
        }
    });

    root.addEventListener('change', (e) => {
        if (e.target.closest(Selectors.tables.filter)) {
            reload(root, {...getState(root), page: 1});
            return;
        }
        const checkall = e.target.closest(Selectors.tables.checkAll);
        if (checkall) {
            const boxes = [...root.querySelectorAll(Selectors.tables.check)];
            boxes.forEach((box) => {
                box.checked = checkall.checked;
            });
            rememberMarks(boxes);
            return;
        }
        const box = e.target.closest(Selectors.tables.check);
        if (box) {
            rememberMarks([box]);
        }
    });

    root.addEventListener('submit', (e) => {
        const form = e.target.closest(Selectors.tables.saveForm);
        if (form) {
            appendHiddenMarks(root, form);
        }
    });

    root.addEventListener('click', (e) => {
        const bulk = e.target.closest(Selectors.tables.bulkAction);
        if (bulk) {
            e.preventDefault();
            handleBulk(root, bulk);
            return;
        }
        const link = e.target.closest(Selectors.tables.pageLink);
        if (link) {
            e.preventDefault();
            reload(root, {...getState(root), page: parseInt(link.dataset.page, 10) || 1});
        }
    });
};

/**
 * Initialise the Tables tab.
 */
export const init = () => {
    const root = document.querySelector(Selectors.tables.root);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    registerEventListeners(root);
};
