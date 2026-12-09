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

namespace local_jedomi\local\service;

use local_jedomi\schema\table_access;
use local_jedomi\schema\table_components;

/**
 * The Tables tab of the Jedomi settings: the database tables the AI may query, and storing the choice.
 *
 * The choice itself is stored by {@see table_access}; this service lists the tables and the components they belong to, and
 * stores the list the administrator chose (see {@see table_bulk_service}).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_settings_service {
    /**
     * Every table of the database, without the prefix.
     *
     * @return string[] Lowercase names, sorted.
     */
    public static function all_tables(): array {
        global $DB;
        $tables = array_map('strtolower', array_keys($DB->get_tables(false)));
        sort($tables);
        return $tables;
    }

    /**
     * Components that have tables in this site, for the component filter.
     *
     * @return string[] Component names, sorted.
     */
    public static function get_components(): array {
        $components = [];
        foreach (self::all_tables() as $table) {
            $components[table_components::component_of($table)] = true;
        }
        $names = array_keys($components);
        sort($names);
        return $names;
    }

    /**
     * Store the full list of tables the AI may use.
     *
     * @param string[] $allowed Tables of this site the AI may use.
     * @return void
     */
    public static function store_allowed(array $allowed): void {
        $all = self::all_tables();
        $allowed = array_values(array_unique($allowed));
        $overrides = array_values(array_filter($allowed, [table_access::class, 'is_default_blocked']));
        table_access::store(array_values(array_diff($all, $allowed)), $overrides);
        \local_jedomi\event\settings_updated::create_for_tab('tables')->trigger();
    }
}
