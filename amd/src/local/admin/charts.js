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
 * Charts of the Agents tab, drawn with the Chart.js library of Moodle.
 *
 * @module     local_jedomi/local/admin/charts
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Chart from 'core/chartjs';

/** @type {number} Size in pixels of every text of a chart. */
const FONT_SIZE = 13;

/** @type {string[]} Colours of the slices of the role chart. */
const ROLE_COLORS = ['#7c3aed', '#0f6cbf', '#f59e0b', '#14b8a6', '#ec4899', '#84cc16', '#ef4444', '#6366f1'];

/** @type {string} Colour of an enabled agent. */
const ENABLED_COLOR = '#198754';

/** @type {string} Colour of a disabled agent. */
const DISABLED_COLOR = '#adb5bd';

/** @type {string} Colour of the successful runs. */
const SUCCESS_COLOR = '#7c3aed';

/** @type {string} Colour of the failed runs. */
const FAILED_COLOR = '#dc3545';

/** @type {{size: number}} Font of ticks, legends and tooltips. */
const font = {size: FONT_SIZE};

/**
 * Draw a chart on a canvas, replacing the one it had.
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 * @param {Object} config Chart.js configuration.
 * @returns {Chart}
 */
const draw = (canvas, config) => {
    const previous = Chart.getChart(canvas);
    if (previous) {
        previous.destroy();
    }
    return new Chart(canvas, config);
};

/**
 * Remove the chart of a canvas, if it has one.
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 */
export const clear = (canvas) => {
    const previous = Chart.getChart(canvas);
    if (previous) {
        previous.destroy();
    }
};

/**
 * Readable date of a day.
 *
 * @param {string} day Day as Y-m-d.
 * @param {boolean} full Whether to include the year.
 * @returns {string}
 */
const formatDay = (day, full = false) => {
    const date = new Date(day + 'T12:00:00');
    const options = full ? {day: 'numeric', month: 'long', year: 'numeric'} : {day: 'numeric', month: 'short'};
    return date.toLocaleDateString(document.documentElement.lang || undefined, options);
};

/**
 * Options shared by the charts that have a time axis of days.
 *
 * @param {Array<{day: string}>} days Days of the chart, in order.
 * @param {boolean} stacked Whether the bars are stacked.
 * @returns {Object}
 */
const dayOptions = (days, stacked) => ({
    responsive: true,
    maintainAspectRatio: false,
    scales: {
        x: {
            stacked,
            grid: {display: false},
            ticks: {
                font,
                autoSkip: true,
                maxTicksLimit: 10,
                maxRotation: 0,
                callback: (value) => formatDay(days[value].day),
            },
        },
        y: {stacked, beginAtZero: true, ticks: {font, precision: 0}},
    },
    plugins: {
        legend: {display: stacked, position: 'bottom', labels: {font}},
        tooltip: {
            titleFont: font,
            bodyFont: font,
            callbacks: {title: (items) => formatDay(days[items[0].dataIndex].day, true)},
        },
    },
});

/**
 * Doughnut of the agents by role, with its legend on the right showing "Role: N".
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 * @param {Array<{label: string, count: number}>} pairs Roles and their number of agents.
 */
export const drawRoles = (canvas, pairs) => {
    draw(canvas, {
        type: 'doughnut',
        data: {
            labels: pairs.map((pair) => pair.label),
            datasets: [{
                data: pairs.map((pair) => pair.count),
                backgroundColor: pairs.map((pair, index) => ROLE_COLORS[index % ROLE_COLORS.length]),
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        font,
                        generateLabels: (chart) => Chart.overrides.doughnut.plugins.legend.labels.generateLabels(chart)
                            .map((item) => ({...item, text: item.text + ': ' + chart.data.datasets[0].data[item.index]})),
                    },
                },
                tooltip: {titleFont: font, bodyFont: font},
            },
        },
    });
};

/**
 * Horizontal bars of the agents by status: enabled in green, disabled in grey.
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 * @param {Array<{label: string, count: number}>} pairs Statuses (enabled first) and their number of agents.
 */
export const drawStatus = (canvas, pairs) => {
    draw(canvas, {
        type: 'bar',
        data: {
            labels: pairs.map((pair) => pair.label),
            datasets: [{
                data: pairs.map((pair) => pair.count),
                backgroundColor: pairs.map((pair, index) => (index === 0 ? ENABLED_COLOR : DISABLED_COLOR)),
            }],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: {beginAtZero: true, ticks: {font, precision: 0}},
                y: {grid: {display: false}, ticks: {font}},
            },
            plugins: {legend: {display: false}, tooltip: {titleFont: font, bodyFont: font}},
        },
    });
};

/**
 * Bars of the executions per day.
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 * @param {Array<{day: string, count: number}>} days Days in order and their executions.
 * @param {string} label Name of the series, shown in the tooltip.
 */
export const drawExecutions = (canvas, days, label) => {
    draw(canvas, {
        type: 'bar',
        data: {
            labels: days.map((item) => item.day),
            datasets: [{label, data: days.map((item) => item.count), backgroundColor: SUCCESS_COLOR}],
        },
        options: dayOptions(days, false),
    });
};

/**
 * Stacked bars of the successful and failed executions of an agent per day.
 *
 * @param {HTMLCanvasElement} canvas Chart canvas.
 * @param {Array<{day: string, success: number, failed: number}>} days Days in order and their executions.
 * @param {{success: string, failed: string}} labels Names of the two series.
 */
export const drawRuns = (canvas, days, labels) => {
    draw(canvas, {
        type: 'bar',
        data: {
            labels: days.map((item) => item.day),
            datasets: [
                {label: labels.success, data: days.map((item) => item.success), backgroundColor: SUCCESS_COLOR},
                {label: labels.failed, data: days.map((item) => item.failed), backgroundColor: FAILED_COLOR},
            ],
        },
        options: dayOptions(days, true),
    });
};
