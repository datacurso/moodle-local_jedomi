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

namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\system_report;
use local_jedomi\local\service\admin_settings_service;
use local_jedomi\reportbuilder\local\entities\ws_function;

/**
 * Web service functions system report of the APIs tab.
 *
 * Lists the functions of {external_functions} with the Report Builder framework, providing filters (component, type,
 * name, enabled), sorting and pagination. The role whose list is shown is the report parameter "role". Each row has a
 * checkbox, so the administrator can enable or disable the selected functions for that role.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ws_functions extends system_report {
    /**
     * Initialise the report: main table, entity, checkbox, columns and filters.
     */
    protected function initialise(): void {
        $role = admin_settings_service::normalise_ws_role($this->get_parameter('role', 'admin', PARAM_ALPHA));
        $entity = (new ws_function())->set_role($role);
        $alias = $entity->get_table_alias('external_functions');

        $this->set_main_table('external_functions', $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id, {$alias}.name");
        $this->set_default_per_page(25);

        $this->set_checkbox_toggleall(static fn(\stdClass $row): array => [$row->id, $row->name]);

        $this->add_columns_from_entities([
            'ws_function:name',
            'ws_function:description',
            'ws_function:component',
            'ws_function:type',
            'ws_function:enabled',
        ]);
        $this->add_filters_from_entities([
            'ws_function:component',
            'ws_function:type',
            'ws_function:name',
            'ws_function:enabled',
        ]);

        $this->set_initial_sort_column('ws_function:name', SORT_ASC);
    }

    /**
     * Validate access to view this report.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('moodle/site:config', $this->get_context());
    }

    /**
     * Get the visible name of the report.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('ws_report', 'local_jedomi');
    }
}
