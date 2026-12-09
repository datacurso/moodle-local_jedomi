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
 * The Tables tab: the list of database tables the AI may query, and saving it.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\table_settings_service
 */
final class table_settings_service_test extends \advanced_testcase {
    /**
     * Names of the rows of a page.
     *
     * @param array $table Result of get_table().
     * @return string[]
     */
    private function names(array $table): array {
        return array_column($table['rows'], 'name');
    }

    /**
     * The table lists the tables without the prefix, with their component and whether the AI may query them.
     */
    public function test_get_table_lists_tables_with_component_and_state(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        $table = table_settings_service::get_table('', 'moodle', 1, 200);
        $rows = array_column($table['rows'], null, 'name');

        $this->assertArrayHasKey('course', $rows);
        $this->assertSame('moodle', $rows['course']['component']);
        $this->assertTrue($rows['course']['checked']);
        $this->assertArrayNotHasKey('local_jedomi_agents', $rows);
        $this->assertGreaterThan($table['total'] - 1, $table['count_all']);
    }

    /**
     * Heatmap tables show as blocked by default; "unknown" lists the tables no install.xml defines.
     */
    public function test_default_state_and_unknown_component(): void {
        global $DB;
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');
        if (!$DB->get_manager()->table_exists('local_datacurso_heatmap_daily')) {
            $this->markTestSkipped('local_datacurso_heatmap is not installed.');
        }

        $rows = array_column(table_settings_service::get_table('', 'local_datacurso_heatmap', 1, 200)['rows'], null, 'name');

        $this->assertNotEmpty($rows);
        $this->assertSame([false], array_values(array_unique(array_column($rows, 'checked'))));
        $this->assertIsArray(table_settings_service::get_table('', 'unknown', 1, 200)['rows']);
    }

    /**
     * The name search ignores the case and the page is capped to the last one.
     */
    public function test_search_and_pagination(): void {
        $found = table_settings_service::get_table('LOCAL_JEDOMI_', '', 1, 10);

        $this->assertNotEmpty($found['rows']);
        foreach ($this->names($found) as $name) {
            $this->assertStringContainsString('local_jedomi_', $name);
        }
        $last = table_settings_service::get_table('', '', 9999, 10);
        $this->assertSame($last['pages'], $last['page']);
        $this->assertLessThanOrEqual(10, count($last['rows']));
        $this->assertSame(10, count(table_settings_service::get_table('', '', 1, 3)['rows']));
    }

    /**
     * The components offered by the filter are the ones that have tables in this site, sorted.
     */
    public function test_components_with_tables(): void {
        $components = table_settings_service::get_components();

        $this->assertContains('moodle', $components);
        $this->assertContains('local_jedomi', $components);
        $sorted = $components;
        sort($sorted);
        $this->assertSame($sorted, $components);
    }

    /**
     * Saving blocks the tables that were shown and not checked, and keeps what was decided on other pages.
     */
    public function test_save_changes_only_the_shown_tables(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        table_settings_service::save(['user'], ['course', 'user']);

        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertTrue(table_access::is_allowed('user'));
        $this->assertTrue(table_access::is_allowed('grade_items'));

        table_settings_service::save(['course'], ['course', 'user']);

        $this->assertTrue(table_access::is_allowed('course'));
        $this->assertFalse(table_access::is_allowed('user'));
    }

    /**
     * An administrator who allows a Heatmap table keeps it allowed; the other Heatmap tables stay blocked, and so does
     * one created later.
     */
    public function test_save_allows_a_default_blocked_table_explicitly(): void {
        $this->resetAfterTest();
        unset_config('blocked_tables', 'local_jedomi');

        table_settings_service::save(['local_datacurso_heatmap_daily'], ['local_datacurso_heatmap_daily', 'course']);

        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap_daily'));
        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_other_later'));
    }

    /**
     * Names that are not tables of this site are ignored, and saving triggers the settings event without values.
     */
    public function test_save_ignores_unknown_names_and_triggers_the_event(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEvents();

        table_settings_service::save(['no_such_table', 'course'], ['course', 'no_such_table']);

        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_jedomi\event\settings_updated::class, $events[0]);
        $this->assertSame('tables', $events[0]->other['tab']);
        $this->assertNotContains('no_such_table', json_decode(get_config('local_jedomi', 'blocked_tables'), true));
    }
}
