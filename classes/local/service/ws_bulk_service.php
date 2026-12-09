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
 * Enable or disable every web service function of a component for a role at once (the APIs tab).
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
