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

/**
 * Enable or disable several web service functions for a role at once: the selected rows of the functions report, or every
 * function of a component (the APIs tab).
 *
 * It builds on {@see admin_settings_service::save_ws_allowlist()}: the functions of the component are the ones "shown", so
 * the rest of the list is kept and a role without a saved list is first expanded to the full list.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ws_bulk_service {
    /**
     * Functions of a component with their access type.
     *
     * @param string $component Component name (moodle for core).
     * @return array<string, bool> Function name => whether it changes data, ordered by name.
     */
    public static function functions_of(string $component): array {
        global $DB;
        if ($component === '') {
            return [];
        }
        $names = $DB->get_fieldset_select('external_functions', 'name', 'component = ? ORDER BY name', [$component]);
        if (empty($names)) {
            return [];
        }
        $declarations = admin_settings_service::ws_declarations([$component]);
        $functions = [];
        foreach ($names as $name) {
            $declared = (string) ($declarations[$name]['type'] ?? '');
            $functions[(string) $name] = admin_settings_service::ws_access((string) $name, $declared) === 'Escritura';
        }
        return $functions;
    }

    /**
     * Functions of a component that change data: the ones that are enabled too when the whole component is.
     *
     * @param string $component Component name.
     * @return string[]
     */
    public static function write_functions(string $component): array {
        return array_keys(array_filter(self::functions_of($component)));
    }

    /**
     * Names of the web service functions behind the ids the checkboxes of the report carry.
     *
     * @param int[] $ids Ids of {external_functions}; zero, negative, repeated and unknown ids are ignored.
     * @return string[] Function names, sorted.
     */
    public static function names_of_ids(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $names = $DB->get_fieldset_select('external_functions', 'name', "id $insql ORDER BY name", $params);
        return array_map('strval', $names);
    }

    /**
     * Enable or disable some functions for a role, asking for confirmation before enabling write functions.
     *
     * Names that are not web service functions are dropped. Enabling changes nothing until confirmed when the selection
     * has functions that change data: the answer lists them so they can be shown. Disabling never needs confirmation.
     *
     * @param string $role Role key; an unknown key is treated as "admin".
     * @param string[] $names Function names selected.
     * @param bool $enabled True to enable them, false to disable them.
     * @param bool $confirmed Whether the administrator already confirmed enabling the write functions of the selection.
     * @return array{applied: bool, count: int, writes: string[]} Whether the change was made, how many functions the
     *     selection has, and the ones of them that change data (listed only while enabling).
     */
    public static function apply_selection(string $role, array $names, bool $enabled, bool $confirmed): array {
        global $DB;
        $names = array_values(array_unique(array_map('strval', $names)));
        if (!empty($names)) {
            [$insql, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED);
            $names = array_map('strval', $DB->get_fieldset_select('external_functions', 'name', "name $insql", $params));
        }
        if (empty($names)) {
            return ['applied' => false, 'count' => 0, 'writes' => []];
        }
        $writes = [];
        if ($enabled) {
            $writes = self::write_functions_among($names);
        }
        if (!empty($writes) && !$confirmed) {
            return ['applied' => false, 'count' => count($names), 'writes' => $writes];
        }
        $selected = [];
        if ($enabled) {
            $selected = $names;
        }
        admin_settings_service::save_ws_allowlist($role, $selected, $names);
        return ['applied' => true, 'count' => count($names), 'writes' => $writes];
    }

    /**
     * The functions among some names that change data.
     *
     * @param string[] $names Function names.
     * @return string[] Sorted names.
     */
    public static function write_functions_among(array $names): array {
        $writes = array_intersect($names, (new ws_catalog())->write_names());
        sort($writes);
        return array_values($writes);
    }

    /**
     * Enable or disable every function of a component for a role.

     *
     * @param string $role Role key; an unknown key is treated as "admin".
     * @param string $component Component name; empty changes nothing.
     * @param bool $enabled True to enable them, false to disable them.
     * @return int Number of functions of the component; 0 when there are none and nothing changed.
     */
    public static function set_enabled(string $role, string $component, bool $enabled): int {
        $names = array_keys(self::functions_of($component));
        if (empty($names)) {
            return 0;
        }
        $selected = [];
        if ($enabled) {
            $selected = $names;
        }
        admin_settings_service::save_ws_allowlist($role, $selected, $names);
        return count($names);
    }
}
