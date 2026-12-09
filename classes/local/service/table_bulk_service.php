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
 * Allow or block every table of a component for the AI at once (the Tables tab).
 *
 * It builds on {@see table_settings_service::store_allowed()}: the tables of the component change and the rest of the choice
 * is kept.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_bulk_service {
    /**
     * Tables of a component that exist in the database.
     *
     * @param string $component Component name (moodle for core, unknown for the tables no install.xml defines).
     * @return string[] Table names without the prefix, sorted.
     */
    public static function tables_of(string $component): array {
        if ($component === '') {
            return [];
        }
        $tables = table_settings_service::all_tables();
        return array_values(array_filter(
            $tables,
            static fn(string $table): bool => table_components::component_of($table) === $component
        ));
    }

    /**
     * Allow or block every table of a component.
     *
     * @param string $component Component name; empty changes nothing.
     * @param bool $allowed True to allow them, false to block them.
     * @return int Number of tables of the component; 0 when there are none and nothing changed.
     */
    public static function set_allowed(string $component, bool $allowed): int {
        return self::set_allowed_names(self::tables_of($component), $allowed);
    }

    /**
     * Allow or block some tables, the selected rows of the tables report.
     *
     * @param string[] $names Table names without the prefix; the ones that are not tables of the database are ignored.
     * @param bool $allowed True to allow them, false to block them.
     * @return int Number of tables changed; 0 when there are none and nothing changed.
     */
    public static function set_allowed_names(array $names, bool $allowed): int {
        $tables = array_values(array_intersect(
            array_unique(array_map('strtolower', array_map('strval', $names))),
            table_settings_service::all_tables()
        ));
        if (empty($tables)) {
            return 0;
        }
        $current = table_access::filter_allowed(table_settings_service::all_tables());
        $kept = array_diff($current, $tables);
        if ($allowed) {
            $kept = array_merge($kept, $tables);
        }
        table_settings_service::store_allowed($kept);
        return count($tables);
    }
}
