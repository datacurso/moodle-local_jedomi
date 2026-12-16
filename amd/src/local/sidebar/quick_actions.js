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
 * Page context label and quick actions of the Jedomi sidebar, by the role of the user and the page.
 *
 * @module     local_jedomi/local/sidebar/quick_actions
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {setUserPreference} from 'core_user/repository';
import {sendMessage} from './composer';
import {g, renderInto} from './dom';
import Selectors from './selectors';
import {cfg} from './state';

// User preference with the folded state of the quick actions (1 folded, 0 open); declared in lib.php.
const COLLAPSED_PREFERENCE = 'local_jedomi_quick_actions_collapsed';

// Pages that belong to a course: the actions of the course only apply there. Any other page of the site (dashboard,
// administration, messages, calendar, profile, private files, site home) gets the actions of the site.
const COURSE_LOCATIONS = ['course', 'activity', 'grades'];

// Whether the quick actions of a course apply to the page: it is a page of a course and the server gave its id.
export const isCoursePage = (loc, cid) => cid > 0 && COURSE_LOCATIONS.includes(loc);

// Show the quick actions folded or open: the panel class, the container, the toggle label and aria-expanded.
const applyCollapsed = (panel, collapsed) => {
    const S = cfg.strings || {};
    panel.classList.toggle('jedomi-quick-collapsed', collapsed);
    const container = g('jedomi-quick-actions');
    if (container) {
        container.hidden = collapsed;
        layoutQuickActions(container);
    }
    const toggle = panel.querySelector(Selectors.actions.quickActionsToggle);
    if (toggle) {
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.textContent = collapsed ? (S.quick_actions_show || '') : (S.quick_actions_hide || '');
    }
};

// Whether the user asked to see every quick action instead of two rows; kept while the page is open.
let showAll = false;

// Top of the second row of buttons, or null while every button fits in one row.
const secondRowTop = (buttons) => {
    const first = buttons.find(b => !b.hidden);
    const next = first ? buttons.find(b => !b.hidden && b.offsetTop > first.offsetTop) : null;
    return next ? next.offsetTop : null;
};

/**
 * Keep the quick actions in two rows: the ones that do not fit are hidden behind a "+N more" button, which shows them all
 * and then becomes "Show less". Nothing is done while the actions are folded (they have no size then).
 *
 * @param {HTMLElement} container Container of the quick actions.
 */
export const layoutQuickActions = (container) => {
    const more = container.querySelector(Selectors.actions.quickActionsMore);
    if (!more || container.hidden) {
        return;
    }
    const S = cfg.strings || {};
    const buttons = Array.from(container.querySelectorAll('.jedomi-quick-btn'));
    buttons.forEach(b => {
        b.hidden = false;
    });
    more.hidden = true;
    const rowtwo = secondRowTop(buttons);
    const last = buttons[buttons.length - 1];
    if (!last || rowtwo === null || last.offsetTop <= rowtwo) {
        more.setAttribute('aria-expanded', 'false');
        return;
    }
    more.hidden = false;
    more.setAttribute('aria-expanded', showAll ? 'true' : 'false');
    if (showAll) {
        more.textContent = S.quick_actions_less || '';
        return;
    }
    let hidden = 0;
    const label = () => (S.quick_actions_more || '+{$a}').replace('{$a}', hidden);
    more.textContent = label();
    for (let i = buttons.length - 1; i > 0 && more.offsetTop > rowtwo; i--) {
        buttons[i].hidden = true;
        hidden++;
        more.textContent = label();
    }
};

// Show every quick action or only two rows again.
const toggleShowAll = (container) => {
    showAll = !showAll;
    layoutQuickActions(container);
    container.querySelector(Selectors.actions.quickActionsMore)?.focus();
};

// Lay the quick actions out again when the width of the panel changes, or when they are shown after being folded.
let observer = null;
const watchWidth = (container) => {
    if (observer || typeof ResizeObserver === 'undefined') {
        return;
    }
    let width = -1;
    observer = new ResizeObserver(() => {
        if (container.clientWidth !== width) {
            width = container.clientWidth;
            layoutQuickActions(container);
        }
    });
    observer.observe(container);
};

// Fold or open the quick actions, and remember the choice as a preference of the user.
export const toggleQuickActions = async() => {
    const panel = document.querySelector(Selectors.region('quick-panel'));
    if (!panel) {
        return;
    }
    const collapsed = !panel.classList.contains('jedomi-quick-collapsed');
    applyCollapsed(panel, collapsed);
    cfg.quick_actions_collapsed = collapsed;
    try {
        await setUserPreference(COLLAPSED_PREFERENCE, collapsed ? 1 : 0);
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Text of the location badge and the full text shown as its tooltip.
 *
 * Inside a course the badge says "About: <course short name> · <level>"; the level is only there for the users it limits
 * (the server sends it empty for teachers and managers). On the other pages it says the page.
 *
 * @param {Object} ctx Page context of the panel configuration.
 * @param {Object} S Strings of the panel configuration.
 * @param {string} pageLabel Label of the page, used outside a course.
 * @returns {{text: string, title: string}}
 */
const badgeTexts = (ctx, S, pageLabel) => {
    const about = (value) => (S.ctx_about || '{$a}').replace('{$a}', value);
    if (ctx.course_id > 0 && ctx.course_shortname) {
        const level = ctx.adherence_label || '';
        const title = (S.ctx_about_course_title || '{$a}').replace('{$a}', ctx.course_name || ctx.course_shortname) +
            (level ? ' ' + (S.ctx_about_level_title || '{$a}').replace('{$a}', level) : '');
        return {text: '\uD83D\uDCDA ' + about(ctx.course_shortname + (level ? ' \u00B7 ' + level : '')), title};
    }
    return {text: pageLabel ? about(pageLabel) : '', title: (S.ctx_about_page_title || '{$a}').replace('{$a}', pageLabel)};
};

// Show what Jedomi answers about (course and level, or the page) at the top of the panel.
export const updateContextLabel = () => {
    const ctx = cfg.context || {};
    const loc = ctx.location || 'unknown';
    const S = cfg.strings || {};
    const labels = {
        course:    ctx.course_name || S.ctx_course || '',
        activity:  ctx.activity_name || ctx.course_name || S.ctx_activity || '',
        grades:    S.ctx_grades || '',
        admin:     S.ctx_admin || '',
        dashboard: S.ctx_dashboard || '',
        messages:  S.ctx_messages || '',
        profile:   S.ctx_profile || '',
        calendar:  S.ctx_calendar || '',
        files:     S.ctx_files || '',
    };
    // Fallback: the page title (without the "| Moodle" suffix).
    const rawTitle = document.title.replace(/\s*[|\-]\s*Moodle.*$/i, '').trim();
    const pageTitle = rawTitle.length > 35 ? rawTitle.substring(0, 33) + '\u2026' : rawTitle;
    const {text, title} = badgeTexts(ctx, S, labels[loc] || pageTitle);
    const el = g('jedomi-context-label');
    const tip = g('jedomi-context-tip');
    if (el) {
        el.textContent = text;
        el.classList.toggle('jedomi-hidden', !text);
    }
    if (tip) {
        tip.textContent = title;
    }
};

// Quick actions of an administrator: in a course, in the administration or elsewhere.
const adminActions = ({S, loc, inCourse, courseName}) => {
    let actions = [];
    if (inCourse) {
        actions = [
            {icon: '🏆', label: S.qa_admin_top_student_label || '',
              msg: (S.qa_admin_top_student_msg || '').replace('{$a}', courseName)},
            {icon: '⚠️', label: S.qa_admin_at_risk_label || '',
              msg: (S.qa_admin_at_risk_msg || '').replace('{$a}', courseName)},
            {icon: '📊', label: S.qa_admin_performance_label || '',
              msg: (S.qa_admin_performance_msg || '').replace('{$a}', courseName)},
            {icon: '👻', label: S.qa_admin_inactive_label || '',
              msg: (S.qa_admin_inactive_msg || '').replace('{$a}', courseName)},
            {icon: '📝', label: S.qa_admin_missing_work_label || '',
              msg: (S.qa_admin_missing_work_msg || '').replace('{$a}', courseName)},
        ];
    } else if (loc === 'admin') {
        actions = [
            {icon: '👥', label: S.qa_admin_active_users_label || '',
              msg: S.qa_admin_active_users_msg || ''},
            {icon: '🔐', label: S.qa_admin_external_emails_label || '',
              msg: S.qa_admin_external_emails_msg || ''},
            {icon: '📋', label: S.qa_admin_empty_cohorts_label || '',
              msg: S.qa_admin_empty_cohorts_msg || ''},
            {icon: '⚠️', label: S.qa_admin_gdpr_pending_label || '',
              msg: S.qa_admin_gdpr_pending_msg || ''},
            {icon: '🔒', label: S.qa_admin_security_label || '',
              msg: S.qa_admin_security_msg || ''},
        ];
    } else {
        actions = [
            {icon: '📊', label: S.qa_admin_overview_label || '',
              msg: S.qa_admin_overview_msg || ''},
            {icon: '⚠️', label: S.qa_admin_alerts_label || '',
              msg: S.qa_admin_alerts_msg || ''},
            {icon: '🏆', label: S.qa_admin_top_courses_label || '',
              msg: S.qa_admin_top_courses_msg || ''},
            {icon: '💾', label: S.qa_admin_storage_label || '',
              msg: S.qa_admin_storage_msg || ''},
        ];
    }
    return actions;
};

// Quick actions of a manager: in a course or elsewhere.
const managerActions = ({S, inCourse, courseName}) => {
    let actions = [];
    if (inCourse) {
        actions = [
            {icon: 'chart', label: S.qa_manager_overview_label || '',
              msg: (S.qa_manager_overview_msg || '').replace('{$a}', courseName)},
            {icon: 'alert', label: S.qa_manager_at_risk_label || '',
              msg: (S.qa_manager_at_risk_msg || '').replace('{$a}', courseName)},
            {icon: 'users', label: S.qa_manager_enrolled_label || '',
              msg: (S.qa_manager_enrolled_msg || '').replace('{$a}', courseName)},
            {icon: 'ghost', label: S.qa_manager_inactive_label || '',
              msg: (S.qa_manager_inactive_msg || '').replace('{$a}', courseName)},
        ];
    } else {
        actions = [
            {icon: 'users', label: S.qa_manager_inactive_users_label || '',
              msg: S.qa_manager_inactive_users_msg || ''},
            {icon: 'chart', label: S.qa_manager_top_courses_label || '',
              msg: S.qa_manager_top_courses_msg || ''},
            {icon: 'alert', label: S.qa_manager_global_risk_label || '',
              msg: S.qa_manager_global_risk_msg || ''},
            {icon: 'task', label: S.qa_manager_no_teacher_label || '',
              msg: S.qa_manager_no_teacher_msg || ''},
        ];
    }
    return actions;
};

// Quick actions of a teacher: in a course (by their capabilities) or elsewhere.
const teacherActions = ({S, caps, inCourse, courseName}) => {
    let actions = [];
    if (inCourse) {
        actions = [
            {icon: 'chart', label: S.qa_teacher_performance_label || '',
              msg: (S.qa_teacher_performance_msg || '').replace('{$a}', courseName)},
            {icon: 'alert', label: S.qa_teacher_at_risk_label || '',
              msg: (S.qa_teacher_at_risk_msg || '').replace('{$a}', courseName)},
            {icon: 'ghost', label: S.qa_teacher_never_logged_label || '',
              msg: (S.qa_teacher_never_logged_msg || '').replace('{$a}', courseName)},
            {icon: 'task', label: S.qa_teacher_missing_work_label || '',
              msg: (S.qa_teacher_missing_work_msg || '').replace('{$a}', courseName)},
        ];
        if (caps.can_send_messages) {
            actions.push({icon: 'mic', label: S.qa_teacher_notify_group_label || '',
              msg: (S.qa_teacher_notify_group_msg || '').replace('{$a}', courseName)});
        }
        if (caps.can_view_all_grades) {
            actions.push({icon: 'star', label: S.qa_teacher_top_students_label || '',
              msg: (S.qa_teacher_top_students_msg || '').replace('{$a}', courseName)});
        }
    } else {
        actions = [
            {icon: 'chart', label: S.qa_teacher_my_courses_label || '',
              msg: S.qa_teacher_my_courses_msg || ''},
            {icon: 'alert', label: S.qa_teacher_my_alerts_label || '',
              msg: S.qa_teacher_my_alerts_msg || ''},
        ];
    }
    return actions;
};

// Quick actions of a student: in a course or elsewhere.
const studentActions = ({S, inCourse, courseName}) => {
    let actions = [];
    if (inCourse) {
        actions = [
            {icon: 'task', label: S.qa_student_my_tasks_label || '',
              msg: (S.qa_student_my_tasks_msg || '').replace('{$a}', courseName)},
            {icon: 'chart', label: S.qa_student_my_grade_label || '',
              msg: (S.qa_student_my_grade_msg || '').replace('{$a}', courseName)},
            {icon: 'task', label: S.qa_student_my_progress_label || '',
              msg: (S.qa_student_my_progress_msg || '').replace('{$a}', courseName)},
            {icon: 'help', label: S.qa_student_help_label || '',
              msg: (S.qa_student_help_msg || '').replace('{$a}', courseName)},
        ];
    } else {
        actions = [
            {icon: 'chart', label: S.qa_student_my_courses_label || '',
              msg: S.qa_student_my_courses_msg || ''},
            {icon: 'task', label: S.qa_student_my_grades_label || '',
              msg: S.qa_student_my_grades_msg || ''},
            {icon: 'task', label: S.qa_student_this_week_label || '',
              msg: S.qa_student_this_week_msg || ''},
        ];
    }
    return actions;
};

// Quick actions for the role of the user on the page.
const roleActions = (role, page) => {
    if (role === 'admin') {
        return adminActions(page);
    }
    if (role === 'manager') {
        return managerActions(page);
    }
    if (role === 'teacher') {
        return teacherActions(page);
    }
    return studentActions(page);
};

// Show the quick action buttons for the role of the user and the page; each one sends its question.
export const loadQuickActions = async() => {
    const container = g('jedomi-quick-actions');
    if (!container) {
        return;
    }

    const ctx = cfg.context || {};
    const S = cfg.strings || {}; // ← FIX: needed by all quick action labels
    const spt = cfg.spt || {};
    const role = cfg.user_role || ctx.user_role || 'student';
    const caps = spt.capabilities || {};
    // The location and the course come from the server, which reads them from the page; never from the address,
    // whose id is not a course on the pages of activities, profiles and others.
    const loc = ctx.location || 'unknown';
    const cid = parseInt(ctx.course_id, 10) || 0;
    // Use the course name when available, not the ID.
    const courseName = ctx.course_name
        ? `"${ctx.course_name}"`
        : (cid ? (S.qa_course_with_id || '').replace('{$a}', cid) : (S.qa_course_current || ''));

    // Inside a course: the course of the page, as the server gave it, and only on the pages of the course itself,
    // so no action of the course shows on a site page and no action of the site shows inside a course.
    const inCourse = isCoursePage(loc, cid);

    const actions = roleActions(role, {S, caps, loc, cid, courseName, inCourse});

    // Emoji icons of the actions → names of the icons in local_jedomi/local/sidebar/icon.
    const iconMap = {
        '📊': 'chart', '⚠️': 'alert', '👻': 'ghost', '📝': 'task',
        '🌙': 'moon', '👥': 'users', '🔐': 'shield', '📋': 'lock',
        '🏆': 'star', '❓': 'help', '💰': 'cpu', '✅': 'task',
        '📚': 'chart', '💬': 'mic', '🔒': 'shield', '📅': 'task',
    };
    const iconName = (icon) => iconMap[icon] || (/^[a-z]+$/.test(icon) ? icon : 'chart');
    // No actions for the page: no panel at all, instead of an empty title.
    const panel = container.closest(Selectors.region('quick-panel'));
    panel?.classList.toggle('jedomi-hidden', actions.length === 0);
    if (panel) {
        applyCollapsed(panel, !!cfg.quick_actions_collapsed);
    }
    await renderInto(container, 'local_jedomi/local/sidebar/quick_actions', {
        actions: actions.map(a => ({label: a.label, msg: a.msg, icon: {[iconName(a.icon)]: true}})),
    });

    container.querySelector(Selectors.actions.quickActionsMore)?.addEventListener('click', () => toggleShowAll(container));
    layoutQuickActions(container);
    watchWidth(container);

    container.querySelectorAll('.jedomi-quick-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = g('jedomi-input');
            if (input) {
                input.value = btn.dataset.msg;
                input.dispatchEvent(new Event('input'));
            }
            sendMessage();
        });
    });
};
