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

/**
 * Allowing or blocking every table of a component at once (the Tables tab).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\table_bulk_service
 */
final class table_bulk_service_test extends \advanced_testcase {
    /**
     * Tables of the plugin in the database.
     *
     * @return string[]
     */
    private function jedomi_tables(): array {
        global $DB;
        $tables = array_keys($DB->get_tables(false));
        return array_values(array_filter($tables, static fn(string $t): bool => str_starts_with($t, 'local_jedomi_')));
    }

    /**
     * Blocking a component blocks all its tables and keeps the others.
     */
    public function test_block_the_whole_component(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        $count = table_bulk_service::set_allowed('local_jedomi', false);

        $this->assertSame(count(table_bulk_service::tables_of('local_jedomi')), $count);
        $this->assertGreaterThan(0, $count);
        foreach ($this->jedomi_tables() as $table) {
            if (in_array($table, table_bulk_service::tables_of('local_jedomi'), true)) {
                $this->assertFalse(table_access::is_allowed($table), $table);
            }
        }
        $this->assertTrue(table_access::is_allowed('course'));
    }

    /**
     * Allowing a component allows its tables again, also the ones that are blocked by default.
     */
    public function test_allow_the_whole_component(): void {
        $this->resetAfterTest();
        table_bulk_service::set_allowed('local_jedomi', false);

        table_bulk_service::set_allowed('local_jedomi', true);

        foreach (table_bulk_service::tables_of('local_jedomi') as $table) {
            $this->assertTrue(table_access::is_allowed($table), $table);
        }
    }

    /**
     * Allowing a default-blocked component is remembered as an explicit decision.
     */
    public function test_allowing_a_default_blocked_component_is_explicit(): void {
        global $DB;
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');
        if (!$DB->get_manager()->table_exists('local_datacurso_heatmap_daily')) {
            $this->markTestSkipped('local_datacurso_heatmap is not installed.');
        }

        table_bulk_service::set_allowed('local_datacurso_heatmap', true);

        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap_daily'));
        $this->assertTrue(table_access::is_allowed('course'));
    }

    /**
     * A component without tables and an empty name change nothing.
     */
    public function test_empty_or_unknown_component_changes_nothing(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        $this->assertSame(0, table_bulk_service::set_allowed('', false));
        $this->assertSame(0, table_bulk_service::set_allowed('local_nosuchplugin', false));
        $this->assertFalse(get_config('local_jedomi', 'blocked_tables'));
    }

    /**
     * Allowing or blocking a selection of tables changes only those tables.
     */
    public function test_set_allowed_names_changes_only_the_selected_tables(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        $blocked = table_bulk_service::set_allowed_names(['course', 'user', 'local_jedomi_agents'], false);

        $this->assertSame(3, $blocked);
        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertFalse(table_access::is_allowed('user'));
        $this->assertFalse(table_access::is_allowed('local_jedomi_agents'));
        $this->assertTrue(table_access::is_allowed('course_modules'));

        $allowed = table_bulk_service::set_allowed_names(['user'], true);

        $this->assertSame(1, $allowed);
        $this->assertTrue(table_access::is_allowed('user'));
        $this->assertFalse(table_access::is_allowed('course'), 'The other blocked tables stay blocked');
    }

    /**
     * Names that are not tables of the database are ignored, repeated names count once and the case does not matter.
     */
    public function test_set_allowed_names_ignores_unknown_and_repeated_names(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        $this->assertSame(1, table_bulk_service::set_allowed_names(['COURSE', 'course', 'no_such_table'], false));
        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertSame(0, table_bulk_service::set_allowed_names([], false));
        $this->assertSame(0, table_bulk_service::set_allowed_names(['no_such_table'], false));
    }

    /**
     * Allowing a default-blocked table in a selection is an explicit decision.
     */
    public function test_set_allowed_names_allows_a_default_blocked_table_on_purpose(): void {
        global $DB;
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');
        if (!$DB->get_manager()->table_exists('local_datacurso_heatmap_daily')) {
            $this->markTestSkipped('local_datacurso_heatmap is not installed.');
        }

        table_bulk_service::set_allowed_names(['local_datacurso_heatmap_daily'], true);

        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap_daily'));
        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_logs'));
    }
}
