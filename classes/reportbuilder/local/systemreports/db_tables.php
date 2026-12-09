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

use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use local_jedomi\reportbuilder\local\entities\db_table;

/**
 * Database tables system report of the Tables tab.
 *
 * Lists the tables of the database with the Report Builder framework, providing filters (component, name, allowed),
 * sorting and pagination. Each row has a checkbox, so the administrator can allow or block the selected tables. The
 * list of tables is not a database table: see {@see db_table} for how it is given to the report.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class db_tables extends system_report {
    /**
     * Initialise the report: anchor table, entity, checkbox, columns and filters.
     */
    protected function initialise(): void {
        $entity = new db_table();
        $anchor = $entity->get_table_alias('config');
        $alias = $entity->get_tables_alias();

        // The one-row anchor: the version row exists in every Moodle site, and the derived table adds the rows.
        $this->set_main_table('config', $anchor);
        $param = database::generate_param_name();
        $this->add_base_condition_sql("{$anchor}.name = :{$param}", [$param => 'version']);
        $this->add_join($entity->get_tables_join());
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.name");
        $this->set_default_per_page(25);

        $this->set_checkbox_toggleall(static fn(\stdClass $row): array => [$row->name, $row->name]);

        $this->add_columns_from_entities(['db_table:name', 'db_table:component', 'db_table:allowed']);
        $this->add_filters_from_entities(['db_table:component', 'db_table:name', 'db_table:allowed']);

        $this->set_initial_sort_column('db_table:name', SORT_ASC);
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
        return get_string('tables_report', 'local_jedomi');
    }
}
