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
 * The component each database table belongs to, read from the install.xml files.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\schema\table_components
 */
final class table_components_test extends \advanced_testcase {
    /**
     * Core tables belong to "moodle" or to their core subsystem, plugin tables to the plugin.
     */
    public function test_component_of_known_tables(): void {
        $this->assertSame('moodle', table_components::component_of('course'));
        $this->assertSame('moodle', table_components::component_of('user'));
        $this->assertSame('moodle', table_components::component_of('badge'));
        $this->assertSame('local_jedomi', table_components::component_of('local_jedomi_agents'));
        $this->assertSame('mod_forum', table_components::component_of('forum_posts'));
    }

    /**
     * A table that no install.xml defines is "unknown"; the name is compared in lowercase and without braces.
     */
    public function test_unknown_tables_and_normalised_names(): void {
        $this->assertSame(table_components::UNKNOWN, table_components::component_of('no_such_table_anywhere'));
        $this->assertSame('moodle', table_components::component_of('{COURSE}'));
    }

    /**
     * The tables of one component, as its install.xml defines them.
     */
    public function test_tables_of_a_component(): void {
        $tables = table_components::tables_of('local_jedomi');

        $this->assertContains('local_jedomi_agents', $tables);
        $this->assertNotContains('course', $tables);
        $this->assertSame([], table_components::tables_of('local_nosuchplugin'));
        $this->assertSame([], table_components::tables_of(''));
    }
}
