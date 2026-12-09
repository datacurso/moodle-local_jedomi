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
 * Agents tab of the Jedomi settings: the summary that follows the agents report, row actions, the side panel with the details
 * of an agent or with its create/edit form, preview and purge.
 *
 * @module     local_jedomi/admin/agents
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {dispatchEvent} from 'core/event_dispatcher';
import {getString, getStrings} from 'core/str';
import ReportEvents from 'core_reportbuilder/local/events';
import Selectors from 'local_jedomi/local/admin/selectors';
import * as Repository from 'local_jedomi/local/admin/repository';
import * as Charts from 'local_jedomi/local/admin/charts';

/** @type {number} Milliseconds a success message stays visible. */
const MESSAGE_DELAY = 4000;

/** @type {string[]} Keys of the strings loaded once when the tab starts. */
const STRING_KEYS = [
    'agent_chart_no_data', 'agent_error_load', 'agent_create', 'agent_edit_title', 'agent_run_queued', 'agent_update_success',
    'agent_created_no_name', 'agent_error_update', 'agent_error_create', 'agent_preview_error', 'agent_preview_prompt_required',
    'agent_delete', 'agent_delete_confirm', 'agent_purge', 'agent_purge_confirm', 'agent_unnamed',
    'agent_preview_role_user', 'agent_preview_role_assistant', 'agent_preview_role_tool', 'agent_preview_role_system',
    'agent_runs_ok', 'agent_runs_failed', 'agent_executions_per_day',
];

/** @type {Object<string, string>} Loaded strings, by key. */
let strings = {};

/** @type {string} Class that shows a modal as a panel on the right of the page. */
const PANEL_CLASS = 'local_jedomi-side-panel';

/**
 * Escape text for places that take HTML, such as the modal title.
 *
 * @param {string} text Plain text.
 * @returns {string}
 */
const escapeText = (text) => {
    const holder = document.createElement('div');
    holder.textContent = text;
    return holder.innerHTML;
};

/**
 * Show a message in an alert region.
 *
 * @param {HTMLElement} element Alert region.
 * @param {string} type Bootstrap alert type: success, danger or warning.
 * @param {string} text Message.
 * @param {boolean} autohide Whether to hide it after a few seconds.
 */
const showMessage = (element, type, text, autohide = false) => {
    element.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-warning');
    element.classList.add('alert-' + type);
    element.textContent = text;
    if (autohide) {
        setTimeout(() => element.classList.add('d-none'), MESSAGE_DELAY);
    }
};

/**
 * Turn an object of counts into chart data.
 *
 * @param {Object<string, number>} counts Counts by key.
 * @param {Object<string, string>} labels Readable name of each key; a key without one is shown as it is.
 * @returns {Array<{label: string, count: number}>}
 */
const toPairs = (counts, labels = {}) => Object.keys(counts).map((key) => ({label: labels[key] || key, count: counts[key]}));

/**
 * Show a chart or, when it has no data, a message in its place.
 *
 * @param {HTMLElement} root Tab root.
 * @param {string} name Chart name: role, status or executions.
 * @param {boolean} hasdata Whether the chart has data.
 * @param {string} message Text shown instead of the chart.
 */
const toggleChart = (root, name, hasdata, message) => {
    const canvas = root.querySelector(Selectors.agents.chart(name));
    const empty = root.querySelector(Selectors.agents.chartEmpty(name));
    canvas.parentElement.classList.toggle('d-none', !hasdata);
    empty.classList.toggle('d-none', hasdata);
    empty.textContent = message;
    if (!hasdata) {
        Charts.clear(canvas);
    }
};

/**
 * Put the four figures of the summary in their tiles.
 *
 * @param {HTMLElement} root Tab root.
 * @param {Object} totals Totals of the agents that match the filters: agents, enabled, disabled and executions.
 */
const showTiles = (root, totals) => {
    ['agents', 'enabled', 'disabled', 'executions'].forEach((name) => {
        root.querySelector(Selectors.agents.tile(name)).textContent = totals && totals[name] !== undefined ? totals[name] : '-';
    });
};

/**
 * Load the statistics and draw the summary; it counts the agents that match the filters of the agents report.
 *
 * @param {HTMLElement} root Tab root.
 */
const loadStats = async(root) => {
    const pending = new Pending('local_jedomi/admin/agents:stats');
    const nodata = strings.agent_chart_no_data;
    try {
        const data = await Repository.getAgentStats();
        if (!data.ok) {
            throw new Error(data.error);
        }
        const charts = data.charts || {};
        showTiles(root, charts.totals);
        const roles = toPairs(charts.by_role || {}, charts.role_labels || {});
        toggleChart(root, 'role', roles.length > 0, nodata);
        if (roles.length > 0) {
            Charts.drawRoles(root.querySelector(Selectors.agents.chart('role')), roles);
        }
        const statuses = toPairs(charts.by_status || {}, charts.status_labels || {});
        const hasagents = statuses.some((item) => item.count > 0);
        toggleChart(root, 'status', hasagents, nodata);
        if (hasagents) {
            Charts.drawStatus(root.querySelector(Selectors.agents.chart('status')), statuses);
        }
        const executions = charts.executions_30d || [];
        const hasruns = executions.some((item) => item.count > 0);
        toggleChart(root, 'executions', hasruns, nodata);
        if (hasruns) {
            Charts.drawExecutions(root.querySelector(Selectors.agents.chart('executions')), executions,
                strings.agent_executions_per_day);
        }
    } catch (error) {
        showTiles(root, null);
        ['role', 'status', 'executions'].forEach((name) => toggleChart(root, name, false, strings.agent_error_load));
    }
    pending.resolve();
};

/**
 * Template context of an agent row.
 *
 * @param {Object} row Agent from the details action of agent_create.php.
 * @returns {Object}
 */
const rowContext = (row) => ({
    id: parseInt(row.id, 10),
    userid: parseInt(row.userid, 10) || 0,
    creator: row.user_fullname || '',
    name: row.name || '',
    schedule: row.schedule_cron || '',
    schedulelabel: row.schedule_label || row.schedule_cron || '',
    enabled: parseInt(row.enabled, 10) === 1,
    lastrun: parseInt(row.lastrun, 10) || 0,
    nextrun: parseInt(row.nextrun, 10) || 0,
    failcount: parseInt(row.failcount, 10) || 0,
    lasterror: row.lasterror || '',
    lastresult: row.lastresult || '',
    contexttype: row.context_type || '',
    contextid: parseInt(row.context_id, 10) || 0,
    contextlabel: row.context_label || row.context_type || '',
    prompt: row.prompt || '',
    prompthidden: row.prompthidden === true,
    canmanage: row.canmanage === true,
    approvedwrites: Array.isArray(row.approved_writes) ? row.approved_writes : [],
});

/**
 * Reload the agents report, keeping its page, and the charts.
 *
 * @param {HTMLElement} root Tab root.
 */
const refresh = (root) => {
    const report = root.querySelector(Selectors.agents.report);
    if (report) {
        // The tableReload listener of the tab reloads the charts too.
        dispatchEvent(ReportEvents.tableReload, {preservePagination: true}, report);
    } else {
        loadStats(root);
    }
};

/**
 * Show or hide the optional fields of the agent form.
 *
 * @param {HTMLElement} scope Element that holds the agent form (the side panel).
 */
const updateFormFields = (scope) => {
    const schedule = scope.querySelector(Selectors.agents.schedule).value;
    scope.querySelector(Selectors.agents.customCron).classList.toggle('d-none', schedule !== 'custom');
    const contexttype = scope.querySelector(Selectors.agents.contextType).value;
    scope.querySelector(Selectors.agents.contextIdWrap).classList.toggle('d-none', contexttype === 'site');
};

/**
 * Show or hide the optional fields of the purge form.
 *
 * @param {HTMLElement} root Tab root.
 */
const updatePurgeFields = (root) => {
    const purgetype = root.querySelector(Selectors.agents.purgeType).value;
    root.querySelector(Selectors.agents.purgeIdWrap).classList.toggle('d-none', purgetype === 'site' || purgetype === 'role');
    root.querySelector(Selectors.agents.purgeRoleWrap).classList.toggle('d-none', purgetype !== 'role');
};

/**
 * Load an agent into the agent form.
 *
 * @param {HTMLElement} scope Element that holds the agent form (the side panel).
 * @param {Object} agent Agent from the get action of agent_create.php.
 */
const fillForm = async(scope, agent) => {
    const form = scope.querySelector(Selectors.agents.createForm);
    form.querySelector(Selectors.field('name')).value = agent.name || '';
    form.querySelector(Selectors.field('prompt')).value = agent.prompt || '';
    // A schedule that is not one of the presets is shown as "Custom" with its expression.
    const schedule = form.querySelector(Selectors.field('schedule_cron'));
    const cron = (agent.schedule_cron || '').trim();
    const preset = Array.from(schedule.options).some((option) => option.value === cron && option.value !== 'custom');
    schedule.value = preset ? cron : 'custom';
    form.querySelector(Selectors.field('custom_cron')).value = preset ? '' : cron;
    form.querySelector(Selectors.agents.enabled).checked = parseInt(agent.enabled, 10) === 1;
    form.querySelector(Selectors.field('context_type')).value = agent.context_type || 'site';
    form.querySelector(Selectors.field('context_id')).value = agent.context_id || '';
    const roleids = (agent.role_ids || []).map((roleid) => parseInt(roleid, 10));
    form.querySelectorAll(Selectors.agents.roleCheckboxes).forEach((box) => {
        box.checked = roleids.includes(parseInt(box.value, 10));
    });
    // The writes the owner of the agent may approve, with those approved for the agent checked.
    const approved = agent.approved_writes || [];
    const {html, js} = await Templates.renderForPromise('local_jedomi/admin/agent_approved_writes', {
        approvablewrites: (agent.approvable_writes || []).map((name) => ({name, checked: approved.includes(name)})),
    });
    Templates.replaceNodeContents(scope.querySelector(Selectors.agents.approvedWrites), html, js);
    scope.querySelector(Selectors.agents.editId).value = agent.id;
};

/**
 * Open the side panel, empty, and keep it from being left without listeners.
 *
 * @param {HTMLElement} root Tab root.
 * @param {?HTMLElement} returnElement Element that gets the focus back when the panel closes.
 * @returns {Promise<Object>} The panel modal, not shown yet.
 */
const createPanel = async(root, returnElement) => {
    const modal = await Modal.create({
        title: '',
        body: '',
        removeOnClose: true,
        returnElement: returnElement || undefined,
    });
    modal.getRoot()[0].classList.add(PANEL_CLASS);
    registerPanelListeners(root, modal);
    return modal;
};

/**
 * Put the agent form in the side panel, empty to create an agent or filled to edit one.
 *
 * @param {HTMLElement} root Tab root.
 * @param {Object} modal Side panel modal.
 * @param {?Object} agent Agent to edit; null to create one.
 */
const showForm = async(root, modal, agent = null) => {
    const {html: footer} = await Templates.renderForPromise('local_jedomi/admin/agent_panel_footer', {});
    modal.setTitle(escapeText(agent ? strings.agent_edit_title : strings.agent_create));
    modal.setBody(root.querySelector(Selectors.agents.formTemplate).innerHTML);
    modal.setFooter(footer);
    const scope = modal.getRoot()[0];
    if (agent) {
        await fillForm(scope, agent);
    }
    updateFormFields(scope);
};

/**
 * Open the agent form in the side panel to create an agent.
 *
 * @param {HTMLElement} root Tab root.
 * @param {?HTMLElement} returnElement Element that gets the focus back when the panel closes.
 */
const createAgent = async(root, returnElement = null) => {
    const modal = await createPanel(root, returnElement);
    await showForm(root, modal);
    modal.show();
};

/**
 * Load an agent from the server.
 *
 * @param {HTMLElement} root Tab root.
 * @param {number|string} id Agent id.
 * @param {string} action Action of agent_create.php: get (to edit) or details.
 * @returns {Promise<?Object>} The agent; null when it could not be loaded, after telling the user.
 */
const loadAgent = async(root, id, action) => {
    try {
        const data = await Repository.agentAction({action, id});
        if (data.ok && data.agent) {
            return data.agent;
        }
        showMessage(root.querySelector(Selectors.agents.tableMessage), 'danger', data.error || strings.agent_error_load);
    } catch (error) {
        showMessage(root.querySelector(Selectors.agents.tableMessage), 'danger', error.message);
    }
    return null;
};

/**
 * Load an agent and open it in the side panel to edit it.
 *
 * @param {HTMLElement} root Tab root.
 * @param {number|string} id Agent id.
 * @param {?HTMLElement} returnElement Element that gets the focus back when the panel closes.
 * @param {?Object} modal Side panel that is already open (the details of the agent); null to open one.
 */
const editAgent = async(root, id, returnElement = null, modal = null) => {
    const pending = new Pending('local_jedomi/admin/agents:edit');
    const agent = await loadAgent(root, id, 'get');
    if (agent) {
        const panel = modal || await createPanel(root, returnElement);
        await showForm(root, panel, agent);
        if (!modal) {
            panel.show();
        }
    }
    pending.resolve();
};

/**
 * Put the figures of an agent from the log in its panel: the figures and the chart of its executions per day.
 *
 * @param {HTMLElement} scope Side panel of the agent.
 * @param {number|string} id Agent id.
 */
const loadAgentStats = async(scope, id) => {
    const pending = new Pending('local_jedomi/admin/agents:agentstats');
    try {
        const data = await Repository.getAgentStats(id);
        if (!data.ok) {
            throw new Error(data.error);
        }
        const stats = data.agent;
        if (!scope.isConnected) {
            pending.resolve();
            return;
        }
        const show = (name, value) => {
            scope.querySelector(Selectors.agents.figure(name)).textContent = value === null ? '-' : value;
        };
        show('executions', stats.executions_30d);
        show('errors', stats.failed_30d);
        scope.querySelector(Selectors.agents.logNote).classList.toggle('d-none', stats.log_enabled);
        Charts.drawRuns(scope.querySelector(Selectors.agents.runChart), stats.per_day, {
            success: strings.agent_runs_ok,
            failed: strings.agent_runs_failed,
        });
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};

/**
 * Show an agent in the side panel: its header, figures, chart of executions, last result and instruction.
 *
 * @param {HTMLElement} root Tab root.
 * @param {number|string} id Agent id.
 * @param {?HTMLElement} returnElement Element that gets the focus back when the panel closes.
 */
const showDetails = async(root, id, returnElement = null) => {
    const pending = new Pending('local_jedomi/admin/agents:details');
    const agent = await loadAgent(root, id, 'details');
    if (agent) {
        const row = rowContext(agent);
        const render = async(name) => (await Templates.renderForPromise('local_jedomi/admin/' + name, row)).html;
        const title = await render('agent_details_title');
        const body = await render('agent_details');
        const footer = await render('agent_details_footer');
        const modal = await createPanel(root, returnElement);
        modal.setTitle(title);
        modal.setBody(body);
        modal.setFooter(footer);
        modal.show();
        await loadAgentStats(modal.getRoot()[0], row.id);
    }
    pending.resolve();
};

/**
 * Run a row action (toggle, run or delete) and refresh the list.
 *
 * @param {HTMLElement} root Tab root.
 * @param {string} action Action name.
 * @param {number|string} id Agent id.
 */
const runAgentAction = async(root, action, id) => {
    const pending = new Pending('local_jedomi/admin/agents:action');
    const tablemessage = root.querySelector(Selectors.agents.tableMessage);
    try {
        const data = await Repository.agentAction({action, id});
        if (!data.ok) {
            showMessage(tablemessage, 'danger', data.error || strings.agent_error_load);
        } else {
            if (action === 'run') {
                showMessage(tablemessage, 'success', strings.agent_run_queued, true);
            } else if (data.notice) {
                // Approved writes that are no longer allowed were removed from the agent.
                showMessage(tablemessage, 'warning', data.notice);
            }
            refresh(root);
        }
    } catch (error) {
        showMessage(tablemessage, 'danger', error.message);
    }
    pending.resolve();
};

/**
 * Handle a click on an item of the row action menu.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLElement} item Menu item.
 */
const handleAgentAction = async(root, item) => {
    const action = item.dataset.agentAction;
    const id = item.dataset.agentId;
    if (!id) {
        return;
    }
    const menu = item.closest(Selectors.agents.rowMenu);
    const opener = menu ? menu.querySelector(Selectors.agents.rowMenuToggle) : item;
    if (action === 'details') {
        await showDetails(root, id, opener);
    } else if (action === 'edit') {
        await editAgent(root, id, opener);
    } else if (action === 'delete') {
        try {
            await Notification.deleteCancelPromise(strings.agent_delete, strings.agent_delete_confirm);
        } catch (error) {
            return;
        }
        await runAgentAction(root, action, id);
    } else {
        await runAgentAction(root, action, id);
    }
};

/**
 * Create or update the agent in the form, then close the panel and reload the report.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLElement} scope Side panel that holds the form.
 * @param {Object} modal Side panel modal.
 */
const saveAgent = async(root, scope, modal) => {
    const pending = new Pending('local_jedomi/admin/agents:save');
    const form = scope.querySelector(Selectors.agents.createForm);
    const message = scope.querySelector(Selectors.agents.formMessage);
    const editid = scope.querySelector(Selectors.agents.editId).value;
    const isupdate = editid !== '';
    const data = new FormData(form);
    data.set('action', isupdate ? 'update' : 'create');
    if (isupdate) {
        data.set('id', editid);
    }
    try {
        const result = await Repository.agentAction(data);
        if (result.error) {
            showMessage(message, 'danger', result.error || (isupdate ? strings.agent_error_update : strings.agent_error_create));
        } else {
            let text = strings.agent_update_success;
            if (!isupdate) {
                const name = (result.name || '').trim();
                text = name ? await getString('agent_created_with_name', 'local_jedomi', name) : strings.agent_created_no_name;
            }
            modal.hide();
            showMessage(root.querySelector(Selectors.agents.tableMessage), 'success', text, true);
            refresh(root);
        }
    } catch (error) {
        showMessage(message, 'danger', error.message);
    }
    pending.resolve();
};

/**
 * Text of a value that may be a string or a structure.
 *
 * @param {*} value Value to show.
 * @returns {string}
 */
const asText = (value) => (typeof value === 'string' ? value : JSON.stringify(value, null, 2));

/**
 * Template context of a preview result.
 *
 * @param {Object} data Answer of agent_preview.php.
 * @returns {Object}
 */
const previewContext = (data) => {
    if (!data.ok) {
        return {ok: false, error: data.error || strings.agent_preview_error};
    }
    const conversation = (data.conversation || []).map((message) => {
        const role = message.role || 'unknown';
        const content = message.content ? message.content.trim() : '';
        const toolcalls = (message.tool_calls || []).map((call) => ({
            name: (call.function && call.function.name) || call.name || 'tool',
            args: asText((call.function && call.function.arguments) || call.arguments || '{}'),
        }));
        const toolresults = (message.tool_results || []).map((result, index) => ({
            index: index + 1,
            text: asText(result).substring(0, 5000),
        }));
        return {
            rolelabel: strings['agent_preview_role_' + role] || role.charAt(0).toUpperCase() + role.slice(1),
            roleclass: ['user', 'assistant'].includes(role) ? role : 'other',
            round: (message.round || 0) + 1,
            hascontent: content !== '',
            content,
            hastoolcalls: toolcalls.length > 0,
            toolcalls,
            hastoolresults: toolresults.length > 0,
            toolresults,
        };
    });
    const profiler = (data.profiler || []).map((entry) => ({
        tool: entry.tool || '',
        duration: Number(entry.duration_ms || 0).toFixed(1),
        rows: parseInt(entry.row_count, 10) || 0,
        haserror: !!entry.error,
        error: entry.error || '',
        hasresultpreview: !!entry.result_preview,
        resultpreview: entry.result_preview || '',
        hasarguments: !!entry.arguments,
        arguments: entry.arguments ? asText(entry.arguments) : '',
    }));
    return {
        ok: true,
        cached: !!data.cached,
        cachedat: parseInt(data.cached_at, 10) || 0,
        hash: data.cache_hash || '',
        hasconversation: conversation.length > 0,
        conversation,
        hasprofiler: profiler.length > 0,
        profiler,
        hastotaltime: !!data.total_time_ms,
        totaltime: Number(data.total_time_ms || 0).toFixed(1),
        answer: data.answer || '',
    };
};

/**
 * Preview the prompt of the form against the AI service and show the result.
 *
 * @param {HTMLElement} scope Side panel that holds the form.
 */
const previewAgent = async(scope) => {
    const prompt = scope.querySelector(Selectors.agents.createForm).querySelector(Selectors.field('prompt'));
    if (!prompt.value.trim()) {
        showMessage(scope.querySelector(Selectors.agents.formMessage), 'warning', strings.agent_preview_prompt_required);
        return;
    }
    const button = scope.querySelector(Selectors.agents.preview);
    if (button && button.disabled) {
        return;
    }
    const pending = new Pending('local_jedomi/admin/agents:preview');
    const body = scope.querySelector(Selectors.agents.previewBody);
    const spinner = scope.querySelector(Selectors.agents.previewSpinner);
    const setBusy = (busy) => {
        if (button) {
            button.disabled = busy;
            button.setAttribute('aria-busy', busy ? 'true' : 'false');
        }
        body.setAttribute('aria-busy', busy ? 'true' : 'false');
        spinner.classList.toggle('d-none', !busy);
    };
    scope.querySelector(Selectors.agents.previewPanel).classList.remove('d-none');
    setBusy(true);
    body.textContent = '';
    let context;
    try {
        const form = scope.querySelector(Selectors.agents.createForm);
        context = previewContext(await Repository.previewAgent(
            prompt.value,
            form.querySelector(Selectors.field('context_type')).value,
            form.querySelector(Selectors.field('context_id')).value,
            scope.querySelector(Selectors.agents.editId).value
        ));
    } catch (error) {
        context = {ok: false, error: error.message};
    }
    try {
        const {html, js} = await Templates.renderForPromise('local_jedomi/admin/agent_preview', context);
        Templates.replaceNodeContents(body, html, js);
    } catch (error) {
        Notification.exception(error);
    } finally {
        setBusy(false);
        pending.resolve();
    }
};

/**
 * Delete the cached preview and preview again.
 *
 * @param {HTMLElement} scope Side panel that holds the form.
 * @param {string} hash Cache key of the prompt.
 */
const clearCacheAndPreview = async(scope, hash) => {
    try {
        const result = await Repository.clearPreviewCache(hash);
        if (result.ok) {
            await previewAgent(scope);
        }
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Delete agents by context or role after confirmation.
 *
 * @param {HTMLElement} root Tab root.
 * @param {HTMLFormElement} form Purge form.
 */
const purgeAgents = async(root, form) => {
    try {
        await Notification.deleteCancelPromise(strings.agent_purge, strings.agent_purge_confirm);
    } catch (error) {
        return;
    }
    const pending = new Pending('local_jedomi/admin/agents:purge');
    const message = root.querySelector(Selectors.agents.purgeMessage);
    try {
        const result = await Repository.purgeAgents(new FormData(form));
        if (!result.ok) {
            showMessage(message, 'danger', result.error || strings.agent_error_load);
        } else {
            showMessage(message, 'success', await getString('agent_purge_success', 'local_jedomi', result.deleted), true);
            form.reset();
            updatePurgeFields(root);
            refresh(root);
        }
    } catch (error) {
        showMessage(message, 'danger', error.message);
    }
    pending.resolve();
};

/**
 * Register the listeners of the side panel. The modal is outside the tab, so the tab listeners do not reach it; the
 * panel shows the agent form or the details of an agent, and these listeners serve both.
 *
 * @param {HTMLElement} root Tab root.
 * @param {Object} modal Side panel modal.
 */
const registerPanelListeners = (root, modal) => {
    const scope = modal.getRoot()[0];

    scope.addEventListener('click', async(e) => {
        const target = e.target;
        if (target.closest(Selectors.agents.save)) {
            scope.querySelector(Selectors.agents.createForm).requestSubmit();
        } else if (target.closest(Selectors.agents.preview)) {
            previewAgent(scope);
        } else if (target.closest(Selectors.agents.cancel) || target.closest(Selectors.agents.panelClose)) {
            modal.hide();
        } else if (target.closest(Selectors.agents.panelEdit)) {
            await editAgent(root, target.closest(Selectors.agents.panelEdit).dataset.agentId, null, modal);
        } else if (target.closest(Selectors.agents.panelRun)) {
            modal.hide();
            await runAgentAction(root, 'run', target.closest(Selectors.agents.panelRun).dataset.agentId);
        } else {
            const clearcache = target.closest(Selectors.agents.clearCache);
            if (clearcache) {
                clearCacheAndPreview(scope, clearcache.dataset.hash);
            }
        }
    });

    scope.addEventListener('change', (e) => {
        if (e.target.closest(Selectors.agents.schedule) || e.target.closest(Selectors.agents.contextType)) {
            updateFormFields(scope);
        }
    });

    scope.addEventListener('submit', (e) => {
        if (e.target.closest(Selectors.agents.createForm)) {
            e.preventDefault();
            saveAgent(root, scope, modal);
        }
    });
};

/**
 * Register the listeners of the tab.
 *
 * @param {HTMLElement} root Tab root.
 */
const registerEventListeners = (root) => {
    // The report reloads its table after its filters are applied or reset, and after the actions of the tab.
    root.addEventListener(ReportEvents.tableReload, () => loadStats(root));

    root.addEventListener('click', (e) => {
        const item = e.target.closest(Selectors.agents.agentAction);
        if (item) {
            e.preventDefault();
            handleAgentAction(root, item);
            return;
        }
        const create = e.target.closest(Selectors.agents.createAgent);
        if (create) {
            createAgent(root, create);
        }
    });

    root.addEventListener('change', (e) => {
        if (e.target.closest(Selectors.agents.purgeType)) {
            updatePurgeFields(root);
        }
    });

    root.addEventListener('submit', (e) => {
        const purgeform = e.target.closest(Selectors.agents.purgeForm);
        if (purgeform) {
            e.preventDefault();
            purgeAgents(root, purgeform);
        }
    });
};

/**
 * Open the agent given in the page URL (links from the Profiler tab) and drop it from the address bar.
 *
 * @param {HTMLElement} root Tab root.
 */
const openRequestedAgent = async(root) => {
    const id = parseInt(root.dataset.editAgentId, 10);
    if (!id) {
        return;
    }
    await editAgent(root, id);
    const params = new URLSearchParams(window.location.search);
    params.delete('edit_agent');
    window.history.replaceState(null, '', window.location.pathname + '?' + params.toString());
};

/**
 * Initialise the Agents tab.
 */
export const init = async() => {
    const root = document.querySelector(Selectors.agents.root);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    const values = await getStrings(STRING_KEYS.map((key) => ({key, component: 'local_jedomi'})));
    strings = Object.fromEntries(STRING_KEYS.map((key, i) => [key, values[i]]));
    registerEventListeners(root);
    updatePurgeFields(root);
    await loadStats(root);
    await openRequestedAgent(root);
};
