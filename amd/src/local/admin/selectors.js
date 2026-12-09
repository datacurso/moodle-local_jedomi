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
 * Selectors used by the modules of the Jedomi settings tabs.
 *
 * @module     local_jedomi/local/admin/selectors
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Selector of a form field by name.
 *
 * @param {string} name Field name.
 * @returns {string}
 */
const field = (name) => `[name="${name}"]`;

export default {
    field,
    integrations: {
        card: '[data-region="local_jedomi/admin/integrations/telegram"]',
        toggle: '[data-action="local_jedomi/admin/integrations/toggle-telegram"]',
        status: '[data-region="local_jedomi/admin/integrations/status"]',
        collapseToggler: '[data-toggle="collapse"]',
        body: '[data-region="local_jedomi/admin/integrations/body"]',
        checkWebhook: '[data-action="local_jedomi/admin/integrations/check-webhook"]',
        webhookLive: '[data-region="local_jedomi/admin/integrations/webhook-live"]',
        dropPending: '[data-action="local_jedomi/admin/integrations/drop-pending"]',
        dropPendingResult: '[data-region="local_jedomi/admin/integrations/drop-pending-result"]',
        regenerateSecret: '[data-action="local_jedomi/admin/integrations/regenerate-secret"]',
        buttonLabel: '[data-region="local_jedomi/admin/integrations/button-label"]',
        buttonBusy: '[data-region="local_jedomi/admin/integrations/button-busy"]',
    },
    selection: {
        wrapper: '[data-region="local_jedomi/admin/selection-wrapper"]',
        form: '[data-form="local_jedomi/admin/selection"]',
        count: '[data-region="local_jedomi/admin/selection/count"]',
        submit: '[data-action="local_jedomi/admin/selection/submit"]',
        selected: '[name="selected"]',
        report: '[data-region="core_reportbuilder/report"]',
        checked: 'input[type="checkbox"][data-togglegroup="report-select-all"][data-toggle="slave"]:checked',
        checkbox: 'input[type="checkbox"][data-togglegroup="report-select-all"]',
    },
    profiler: {
        root: '[data-region="local_jedomi/admin/profiler"]',
        recent: '[data-region="local_jedomi/admin/profiler/recent"]',
        indicator: '[data-indicator]',
    },
    feedback: {
        root: '[data-region="local_jedomi/admin/feedback"]',
        report: '[data-region="local_jedomi/admin/feedback/report"]',
        indicator: '[data-indicator]',
    },
    agents: {
        root: '[data-region="local_jedomi/admin/agents"]',
        chart: (name) => `[data-region="local_jedomi/admin/agents/chart"][data-chart="${name}"]`,
        charts: '[data-region="local_jedomi/admin/agents/chart"]',
        chartEmpty: (name) => `[data-region="local_jedomi/admin/agents/chart-empty"][data-chart="${name}"]`,
        chartEmpties: '[data-region="local_jedomi/admin/agents/chart-empty"]',
        tile: (name) => `[data-region="local_jedomi/admin/agents/tile"][data-tile="${name}"]`,
        figure: (name) => `[data-region="local_jedomi/admin/agents/figure"][data-figure="${name}"]`,
        runChart: '[data-region="local_jedomi/admin/agents/run-chart"]',
        logNote: '[data-region="local_jedomi/admin/agents/log-note"]',
        panelEdit: '[data-action="local_jedomi/admin/agents/panel-edit"]',
        panelRun: '[data-action="local_jedomi/admin/agents/panel-run"]',
        panelClose: '[data-action="local_jedomi/admin/agents/panel-close"]',
        tableMessage: '[data-region="local_jedomi/admin/agents/table-message"]',
        report: '[data-region="core_reportbuilder/report"]',
        agentAction: '[data-agent-action]',
        createForm: '[data-form="local_jedomi/admin/agents/create"]',
        createAgent: '[data-action="local_jedomi/admin/agents/create-agent"]',
        formTemplate: '[data-region="local_jedomi/admin/agents/form-template"]',
        rowMenu: '.dropdown',
        rowMenuToggle: '[data-bs-toggle="dropdown"], [data-toggle="dropdown"]',
        formMessage: '[data-region="local_jedomi/admin/agents/form-message"]',
        editId: '[data-region="local_jedomi/admin/agents/edit-id"]',
        schedule: '[data-action="local_jedomi/admin/agents/schedule"]',
        customCron: '[data-region="local_jedomi/admin/agents/custom-cron"]',
        contextType: '[data-action="local_jedomi/admin/agents/context-type"]',
        contextIdWrap: '[data-region="local_jedomi/admin/agents/context-id-wrap"]',
        roleCheckboxes: 'input[type="checkbox"][name="role_filter[]"]',
        approvedWrites: '[data-region="local_jedomi/admin/agents/approved-writes"]',
        enabled: '[data-region="local_jedomi/admin/agents/enabled"]',
        preview: '[data-action="local_jedomi/admin/agents/preview"]',
        save: '[data-action="local_jedomi/admin/agents/save"]',
        cancel: '[data-action="local_jedomi/admin/agents/cancel"]',
        previewPanel: '[data-region="local_jedomi/admin/agents/preview-panel"]',
        previewSpinner: '[data-region="local_jedomi/admin/agents/preview-spinner"]',
        previewBody: '[data-region="local_jedomi/admin/agents/preview-body"]',
        clearCache: '[data-action="local_jedomi/admin/agents/clear-cache"]',
        purgeForm: '[data-form="local_jedomi/admin/agents/purge"]',
        purgeType: '[data-action="local_jedomi/admin/agents/purge-context"]',
        purgeIdWrap: '[data-region="local_jedomi/admin/agents/purge-id-wrap"]',
        purgeRoleWrap: '[data-region="local_jedomi/admin/agents/purge-role-wrap"]',
        purgeMessage: '[data-region="local_jedomi/admin/agents/purge-message"]',
    },
};
