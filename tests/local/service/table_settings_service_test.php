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
 * The Tables tab: the list of database tables and the components, and storing the choice of the administrator.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\table_settings_service
 */
final class table_settings_service_test extends \advanced_testcase {
    /**
     * Every table of the database is listed without the prefix, in lowercase and sorted.
     */
    public function test_all_tables_are_listed_without_the_prefix_and_sorted(): void {
        $tables = table_settings_service::all_tables();

        $this->assertContains('course', $tables);
        $this->assertContains('local_jedomi_agents', $tables);
        $this->assertSame(array_map('strtolower', $tables), $tables);
        $sorted = $tables;
        sort($sorted);
        $this->assertSame($sorted, $tables);
    }

    /**
     * The components that have tables are listed once and sorted, the ones of Moodle and the plugin among them.
     */
    public function test_components_with_tables(): void {
        $components = table_settings_service::get_components();

        $this->assertContains('moodle', $components);
        $this->assertContains('local_jedomi', $components);
        $sorted = $components;
        sort($sorted);
        $this->assertSame($sorted, $components);
        $this->assertSame(array_values(array_unique($components)), $components);
    }

    /**
     * Storing the list blocks every table that is not in it.
     */
    public function test_store_allowed_blocks_the_rest(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        table_settings_service::store_allowed(array_diff(table_settings_service::all_tables(), ['course']));

        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertTrue(table_access::is_allowed('user'));
    }

    /**
     * An administrator who allows a Heatmap table keeps it allowed; the other Heatmap tables stay blocked, and so does
     * one created later.
     */
    public function test_store_allowed_keeps_a_default_blocked_table_allowed_on_purpose(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');
        $all = table_settings_service::all_tables();
        $heatmap = array_filter($all, [table_access::class, 'is_default_blocked']);

        table_settings_service::store_allowed(array_diff($all, $heatmap, ['course']) + ['x' => 'local_datacurso_heatmap_daily']);

        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap_daily'));
        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_other_later'));
        $this->assertFalse(table_access::is_allowed('course'));
    }

    /**
     * Storing triggers the settings event, without the values.
     */
    public function test_store_allowed_triggers_the_event(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEvents();

        table_settings_service::store_allowed(['course']);

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_jedomi\event\settings_updated::class, $events[0]);
        $this->assertSame('tables', $events[0]->other['tab']);
    }
}
