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
 * Type and description of the web service functions of the site, read once and kept for the life of the object.
 *
 * The type (read or write) and the description are declared in the db/services.php of each component, so they are not in
 * the {external_functions} table: the web service report asks this catalog for the names of the write functions to filter
 * and sort by type, and for the description of each row.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ws_catalog {
    /** @var string[]|null Names of the functions that change data, sorted. */
    private ?array $writes = null;

    /** @var array<string, array<string, array{type: string, description: string}>> Declarations by component. */
    private array $declarations = [];

    /**
     * Names of the web service functions of the site that change data.
     *
     * @return string[] Sorted names.
     */
    public function write_names(): array {
        global $DB;
        if ($this->writes === null) {
            $functions = $DB->get_records_menu('external_functions', null, 'name', 'name, component');
            $writes = [];
            foreach ($functions as $name => $component) {
                $declared = $this->declared((string) $component)[$name]['type'] ?? '';
                if (admin_settings_service::ws_access((string) $name, (string) $declared) === 'Escritura') {
                    $writes[] = (string) $name;
                }
            }
            $this->writes = $writes;
        }
        return $this->writes;
    }

    /**
     * Description of a function, as its component declares it.
     *
     * @param string $name Function name.
     * @param string $component Component that declares it.
     * @return string Empty when the component declares none.
     */
    public function description(string $name, string $component): string {
        return $this->declared($component)[$name]['description'] ?? '';
    }

    /**
     * Declarations of a component, read once.
     *
     * @param string $component Component name (moodle for core).
     * @return array<string, array{type: string, description: string}>
     */
    private function declared(string $component): array {
        if (!isset($this->declarations[$component])) {
            $this->declarations[$component] = admin_settings_service::ws_declarations([$component]);
        }
        return $this->declarations[$component];
    }
}
