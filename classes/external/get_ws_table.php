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

namespace local_jedomi\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_jedomi\local\service\admin_settings_service;
use local_jedomi\output\admin\apis_tab;

/**
 * One page of the web service table of the APIs tab (local_jedomi_get_ws_table).
 *
 * Called by the local_jedomi/admin/apis module through core/ajax when the filters, the type pills or the page change.
 * The rows are rendered in the browser with the local_jedomi/admin/ws_table template.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_ws_table extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'role' => new external_value(PARAM_ALPHA, 'Role whose allowed web services are shown', VALUE_DEFAULT, 'admin'),
            'search' => new external_value(PARAM_TEXT, 'Text the function name must contain', VALUE_DEFAULT, ''),
            'component' => new external_value(PARAM_COMPONENT, 'Component the function must belong to', VALUE_DEFAULT, ''),
            'type' => new external_value(PARAM_ALPHA, 'all, Lectura (read) or Escritura (write)', VALUE_DEFAULT, 'all'),
            'page' => new external_value(PARAM_INT, 'Page number, starting at 1', VALUE_DEFAULT, 1),
            'perpage' => new external_value(PARAM_INT, 'Rows per page, between 10 and 200', VALUE_DEFAULT, 25),
        ]);
    }

    /**
     * Return one page of the table with its pagination and the type counts.
     *
     * @param string $role Role key.
     * @param string $search Text the function name must contain.
     * @param string $component Component the function must belong to.
     * @param string $type Type filter.
     * @param int $page Page number.
     * @param int $perpage Rows per page.
     * @return array
     */
    public static function execute(
        string $role = 'admin',
        string $search = '',
        string $component = '',
        string $type = 'all',
        int $page = 1,
        int $perpage = 25
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'role' => $role,
            'search' => $search,
            'component' => $component,
            'type' => $type,
            'page' => $page,
            'perpage' => $perpage,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $role = admin_settings_service::normalise_ws_role($params['role']);
        $table = admin_settings_service::get_ws_table(
            $role,
            $params['search'],
            $params['component'],
            $params['type'],
            $params['page'],
            $params['perpage']
        );

        return [
            'role' => $role,
            'rows' => $table['rows'],
            'hasrows' => !empty($table['rows']),
            'pagination' => apis_tab::export_pagination($table['page'], $table['pages'], $table['total']),
            'counts' => ['all' => $table['count_all'], 'read' => $table['count_read'], 'write' => $table['count_write']],
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'role' => new external_value(PARAM_ALPHA, 'Role shown'),
            'rows' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Web service function'),
                'description' => new external_value(PARAM_TEXT, 'Description of the function'),
                'component' => new external_value(PARAM_COMPONENT, 'Component of the function'),
                'iswrite' => new external_value(PARAM_BOOL, 'Whether the function writes'),
                'checked' => new external_value(PARAM_BOOL, 'Whether the role may run the function'),
            ]), 'Rows of the page'),
            'hasrows' => new external_value(PARAM_BOOL, 'Whether the page has rows'),
            'pagination' => new external_single_structure([
                'page' => new external_value(PARAM_INT, 'Current page'),
                'pages' => new external_value(PARAM_INT, 'Number of pages'),
                'total' => new external_value(PARAM_INT, 'Number of functions that match the filters'),
                'pagelinks' => new external_multiple_structure(new external_single_structure([
                    'page' => new external_value(PARAM_INT, 'Page number'),
                    'active' => new external_value(PARAM_BOOL, 'Whether it is the current page'),
                ])),
            ]),
            'counts' => new external_single_structure([
                'all' => new external_value(PARAM_INT, 'Functions of every type'),
                'read' => new external_value(PARAM_INT, 'Read functions'),
                'write' => new external_value(PARAM_INT, 'Write functions'),
            ]),
        ]);
    }
}
