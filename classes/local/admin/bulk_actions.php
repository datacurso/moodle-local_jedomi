<?php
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

namespace local_jedomi\local\admin;

use core\output\notification;
use local_jedomi\local\service\admin_settings_service;
use local_jedomi\local\service\table_bulk_service;
use local_jedomi\local\service\ws_bulk_service;
use local_jedomi\reportbuilder\local\systemreports\ws_functions;
use moodle_url;
use single_button;

/**
 * Bulk actions of the APIs and Tables tabs posted to the settings page.
 *
 * Two actions exist on each tab: "bulkselected" applies to the rows the administrator ticked in the report, and
 * "bulkcomponent" to every row of a component. Both need the session key and the permission to configure the site. Enabling
 * web service functions that change data, and allowing a whole component of tables, show a confirmation page first and
 * change nothing until the administrator confirms.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bulk_actions {
    /**
     * Handle a bulk action of the APIs tab, and end the request: the answer is a redirect or the confirmation page.
     *
     * @param moodle_url $pageurl URL of the APIs tab.
     * @return never
     */
    public static function apis(moodle_url $pageurl): never {
        global $OUTPUT;
        self::require_permission();
        // The role of the report filter is the one the administrator sees; the posted one is the fallback.
        $role = ws_functions::saved_role(\context_system::instance())
            ?? admin_settings_service::normalise_ws_role(required_param('api_role', PARAM_ALPHA));
        $enable = required_param('bulk_state', PARAM_ALPHA) === 'enable';
        $confirmed = (bool) optional_param('confirmed', 0, PARAM_BOOL);
        $back = new moodle_url($pageurl, ['role' => $role]);

        $bycomponent = required_param('action', PARAM_ALPHA) === 'bulkcomponent';
        $component = '';
        $selected = '';
        if ($bycomponent) {
            $component = required_param('bulk_component', PARAM_COMPONENT);
            $names = array_keys(ws_bulk_service::functions_of($component));
            $keep = ['bulk_component' => $component];
        } else {
            $ids = array_map('intval', self::list_param('selected'));
            $names = ws_bulk_service::names_of_ids($ids);
            $selected = implode(',', $ids);
            $keep = ['selected' => $selected];
        }

        $result = ws_bulk_service::apply_selection($role, $names, $enable, $confirmed);
        if ($result['count'] === 0) {
            redirect($back, get_string('ws_bulk_none', 'local_jedomi'), null, notification::NOTIFY_WARNING);
        }
        $rolelabel = get_string('api_role_' . $role, 'local_jedomi');
        if (!$result['applied']) {
            $intro = $bycomponent
                ? get_string('ws_bulk_confirm_intro', 'local_jedomi', ['component' => $component, 'role' => $rolelabel])
                : get_string('ws_selection_confirm_intro', 'local_jedomi', ['count' => $result['count'], 'role' => $rolelabel]);
            $body = $OUTPUT->render_from_template('local_jedomi/admin/ws_bulk_confirm', [
                'intro' => $intro,
                'writesintro' => get_string('ws_bulk_confirm_writes', 'local_jedomi', count($result['writes'])),
                'writes' => array_map(static fn(string $name): array => ['name' => $name], $result['writes']),
            ]);
            $title = get_string($bycomponent ? 'ws_bulk_confirm_title' : 'ws_selection_confirm_title', 'local_jedomi');
            $params = ['action' => $bycomponent ? 'bulkcomponent' : 'bulkselected', 'api_role' => $role, 'bulk_state' => 'enable'];
            $label = get_string($bycomponent ? 'ws_enable_all' : 'ws_enable_selected', 'local_jedomi');
            self::confirm_page($title, $body, $pageurl, $params + $keep, $back, $label);
        }

        if ($bycomponent) {
            $key = $enable ? 'ws_bulk_enabled' : 'ws_bulk_disabled';
            $message = get_string($key, 'local_jedomi', ['count' => $result['count'], 'component' => $component]);
        } else {
            $key = $enable ? 'ws_selection_enabled' : 'ws_selection_disabled';
            $message = get_string($key, 'local_jedomi', ['count' => $result['count'], 'role' => $rolelabel]);
        }
        redirect($back, $message, null, notification::NOTIFY_SUCCESS);
    }

    /**
     * Handle a bulk action of the Tables tab, and end the request: the answer is a redirect or the confirmation page.
     *
     * @param moodle_url $pageurl URL of the Tables tab.
     * @return never
     */
    public static function tables(moodle_url $pageurl): never {
        global $OUTPUT;
        self::require_permission();
        $allow = required_param('bulk_state', PARAM_ALPHA) === 'allow';
        $confirmed = (bool) optional_param('confirmed', 0, PARAM_BOOL);

        if (required_param('action', PARAM_ALPHA) === 'bulkcomponent') {
            $component = required_param('bulk_component', PARAM_COMPONENT);
            if ($allow && !$confirmed && !empty(table_bulk_service::tables_of($component))) {
                $body = $OUTPUT->render_from_template('local_jedomi/admin/table_bulk_confirm', [
                    'intro' => get_string('tables_bulk_confirm_intro', 'local_jedomi', ['component' => $component]),
                    'warning' => get_string('tables_bulk_confirm_warning', 'local_jedomi'),
                ]);
                $title = get_string('tables_bulk_confirm_title', 'local_jedomi');
                $params = ['action' => 'bulkcomponent', 'bulk_state' => 'allow', 'bulk_component' => $component];
                self::confirm_page($title, $body, $pageurl, $params, $pageurl, get_string('tables_allow_all', 'local_jedomi'));
            }
            $count = table_bulk_service::set_allowed($component, $allow);
            $key = $allow ? 'tables_bulk_allowed' : 'tables_bulk_blocked';
            $message = get_string($key, 'local_jedomi', ['count' => $count, 'component' => $component]);
        } else {
            $count = table_bulk_service::set_allowed_names(self::list_param('selected'), $allow);
            $key = $allow ? 'tables_selection_allowed' : 'tables_selection_blocked';
            $message = get_string($key, 'local_jedomi', $count);
        }
        if ($count === 0) {
            redirect($pageurl, get_string('tables_bulk_none', 'local_jedomi'), null, notification::NOTIFY_WARNING);
        }
        redirect($pageurl, $message, null, notification::NOTIFY_SUCCESS);
    }

    /**
     * Require the session key and the permission to configure the site.
     */
    private static function require_permission(): void {
        require_sesskey();
        require_capability('moodle/site:config', \context_system::instance());
    }

    /**
     * A comma separated list parameter, with every item cleaned as a name or an id (letters, digits, dash and underscore).
     *
     * @param string $name Parameter name.
     * @return string[] Non empty items.
     */
    private static function list_param(string $name): array {
        $items = array_map(
            static fn(string $item): string => clean_param(trim($item), PARAM_ALPHANUMEXT),
            explode(',', optional_param($name, '', PARAM_RAW))
        );
        return array_values(array_filter($items, static fn(string $item): bool => $item !== ''));
    }

    /**
     * Show a confirmation page and end the request.
     *
     * @param string $title Title of the page.
     * @param string $body HTML of the question.
     * @param moodle_url $pageurl URL the confirmation is posted to.
     * @param array $params Parameters posted when the administrator confirms; the confirmation flag is added.
     * @param moodle_url $cancel Where to go when the administrator cancels.
     * @param string $label Label of the button that confirms.
     * @return never
     */
    private static function confirm_page(
        string $title,
        string $body,
        moodle_url $pageurl,
        array $params,
        moodle_url $cancel,
        string $label
    ): never {
        global $OUTPUT, $PAGE;
        $PAGE->set_title($title);
        $url = new moodle_url($pageurl, $params + ['confirmed' => 1]);
        $continue = new single_button($url, $label, 'post', single_button::BUTTON_PRIMARY);
        echo $OUTPUT->header();
        echo $OUTPUT->heading($title);
        echo $OUTPUT->confirm($body, $continue, $cancel);
        echo $OUTPUT->footer();
        exit;
    }
}
