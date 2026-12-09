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
 * The Tables tab of the Jedomi settings: the database tables the AI may query, and saving the choice.
 *
 * The choice itself is stored by {@see table_access}; this service lists the tables with their component and applies the
 * changes of the administrator.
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
     * One page of the table list.
     *
     * @param string $search Text the table name must contain; empty for any.
     * @param string $component Component the table must belong to; empty for any.
     * @param int $page Page number, starting at 1; capped to the last page.
     * @param int $perpage Rows per page, between 10 and 200.
     * @return array{rows: array<int, array{name: string, component: string, checked: bool}>, total: int, pages: int,
     *     page: int, count_all: int}
     */
    public static function get_table(string $search, string $component, int $page, int $perpage): array {
        $perpage = max(10, min(200, $perpage));
        $all = self::all_tables();
        $filtered = self::filter($all, $search, $component);

        $total = count($filtered);
        $pages = max(1, (int) ceil($total / $perpage));
        $page = min(max(1, $page), $pages);

        $rows = [];
        foreach (array_slice($filtered, ($page - 1) * $perpage, $perpage) as $table) {
            $rows[] = [
                'name' => $table,
                'component' => table_components::component_of($table),
                'checked' => table_access::is_allowed($table),
            ];
        }
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page, 'count_all' => count($all)];
    }

    /**
     * Save the choice made on the tables that were shown; the tables decided on other pages or filters are kept.
     *
     * @param string[] $allowed Tables the AI may use, among the shown ones.
     * @param string[] $shown Tables the administrator saw when saving.
     * @return void
     */
    public static function save(array $allowed, array $shown): void {
        $all = self::all_tables();
        $shown = array_intersect(array_map('strtolower', $shown), $all);
        $allowed = array_intersect(array_map('strtolower', $allowed), $shown);
        self::store_allowed(array_merge(array_diff(table_access::filter_allowed($all), $shown), $allowed));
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

    /**
     * Tables that match a search and a component.
     *
     * @param string[] $tables Table names.
     * @param string $search Text the name must contain, in any case; empty for any.
     * @param string $component Component name; empty for any.
     * @return string[]
     */
    private static function filter(array $tables, string $search, string $component): array {
        $search = strtolower(trim($search));
        return array_values(array_filter(
            $tables,
            static fn(string $table): bool => ($search === '' || str_contains($table, $search))
                && ($component === '' || table_components::component_of($table) === $component)
        ));
    }
}
