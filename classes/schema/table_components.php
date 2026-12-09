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

namespace local_jedomi\schema;

/**
 * The component each database table belongs to, read from the db/install.xml files of core, its subsystems and the plugins.
 *
 * Core tables belong to "moodle" (lib/db/install.xml) or to their core subsystem (for example core_badges). A table that no
 * install.xml defines (created by an upgrade step, or left by a removed plugin) belongs to {@see self::UNKNOWN}.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_components {
    /** @var string Component of the tables that no install.xml defines. */
    public const UNKNOWN = 'unknown';

    /** @var array<string, string>|null Component by table name, built on first use. */
    private static ?array $map = null;

    /** @var array<string, string[]> Tables of a component, by component. */
    private static array $bycomponent = [];

    /**
     * Component of a table.
     *
     * @param string $table Table name without the database prefix, with or without braces.
     * @return string Component name, or {@see self::UNKNOWN}.
     */
    public static function component_of(string $table): string {
        $table = strtolower(trim($table, " \t\n\r{}"));
        return self::map()[$table] ?? self::UNKNOWN;
    }

    /**
     * Tables a component defines in its install.xml.
     *
     * @param string $component Component name (moodle for core).
     * @return string[] Table names without the database prefix; empty when the component has no install.xml.
     */
    public static function tables_of(string $component): array {
        if ($component === '') {
            return [];
        }
        if (!isset(self::$bycomponent[$component])) {
            $file = self::install_file($component);
            self::$bycomponent[$component] = [];
            if ($file !== '') {
                self::$bycomponent[$component] = self::parse($file);
            }
        }
        return self::$bycomponent[$component];
    }

    /**
     * Component of every table defined by an install.xml, built once per request.
     *
     * @return array<string, string>
     */
    private static function map(): array {
        if (self::$map !== null) {
            return self::$map;
        }
        self::$map = [];
        foreach (self::install_files() as $component => $file) {
            foreach (self::parse($file) as $table) {
                if (!isset(self::$map[$table])) {
                    self::$map[$table] = $component;
                }
            }
        }
        return self::$map;
    }

    /**
     * Path of the install.xml of a component.
     *
     * @param string $component Component name (moodle for core).
     * @return string Absolute path; empty when there is none.
     */
    private static function install_file(string $component): string {
        global $CFG;
        $dir = $CFG->libdir;
        if ($component !== 'moodle') {
            $dir = (string) \core_component::get_component_directory($component);
        }
        $file = $dir . '/db/install.xml';
        if ($dir === '' || !is_readable($file)) {
            return '';
        }
        return $file;
    }

    /**
     * The install.xml of core, its subsystems and every plugin.
     *
     * @return array<string, string> Absolute path by component name.
     */
    private static function install_files(): array {
        $components = ['moodle' => ''];
        foreach (array_keys(\core_component::get_core_subsystems()) as $name) {
            $components['core_' . $name] = '';
        }
        foreach (array_keys(\core_component::get_plugin_types()) as $type) {
            foreach (array_keys(\core_component::get_plugin_list($type)) as $name) {
                $components[$type . '_' . $name] = '';
            }
        }
        $files = [];
        foreach (array_keys($components) as $component) {
            $file = self::install_file($component);
            if ($file !== '') {
                $files[$component] = $file;
            }
        }
        return $files;
    }

    /**
     * Table names an install.xml defines.
     *
     * @param string $file Absolute path of the install.xml.
     * @return string[]
     */
    private static function parse(string $file): array {
        $xml = simplexml_load_file($file);
        if (!$xml) {
            return [];
        }
        $tables = [];
        foreach ($xml->TABLES->TABLE ?? [] as $table) {
            $name = strtolower((string) $table['NAME']);
            if ($name !== '') {
                $tables[] = $name;
            }
        }
        return $tables;
    }
}
