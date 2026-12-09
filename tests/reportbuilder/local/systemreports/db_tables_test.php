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

namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\external\systemreports\retrieve;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\system_report_factory;
use local_jedomi\local\service\table_settings_service;

/**
 * Tests for the database tables system report of the Tables tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\reportbuilder\local\systemreports\db_tables
 * @covers     \local_jedomi\reportbuilder\local\entities\db_table
 */
final class db_tables_test extends \advanced_testcase {
    /**
     * Rows of the report as the table shows them.
     *
     * @param array $filters Filter values.
     * @param int $perpage Rows per page.
     * @param int $page Page, from 0.
     * @return array[] Each row: the checkbox, name, component and allowed state, without tags.
     */
    private function rows(array $filters = [], int $perpage = 1000, int $page = 0): array {
        $report = system_report_factory::create(db_tables::class, \context_system::instance());
        user_filter_manager::set($report->get_report_persistent()->get('id'), $filters);
        $context = ['contextid' => \context_system::instance()->id];
        $result = retrieve::execute(db_tables::class, $context, '', '', 0, [], $page, $perpage);
        return array_map(
            fn(array $row): array => array_map(fn($value): string => trim(strip_tags((string) $value)), $row['columns']),
            $result['data']['rows']
        );
    }

    /**
     * Every table of the database is a row, once, with its component and its state.
     *
     * The rows are compared as a set: the report sorts by name in SQL, with the collation of the database, which
     * orders underscores differently from PHP and between MySQL, MariaDB and PostgreSQL.
     */
    public function test_lists_every_table_with_its_component_and_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('blocked_tables', json_encode(['course_modules']), 'local_jedomi');

        $rows = $this->rows();
        $byname = array_column($rows, null, 0);

        $names = array_column($rows, 0);
        $this->assertCount(count(array_unique($names)), $names);
        $this->assertEqualsCanonicalizing(table_settings_service::all_tables(), $names);
        $this->assertSame('moodle', $byname['course'][1]);
        $this->assertSame('local_jedomi', $byname['local_jedomi_agents'][1]);
        $this->assertSame(get_string('tables_allowed', 'local_jedomi'), $byname['course'][2]);
        $this->assertSame(get_string('tables_blocked', 'local_jedomi'), $byname['course_modules'][2]);
    }

    /**
     * The component, name and state filters limit the rows.
     */
    public function test_filters_by_component_name_and_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('blocked_tables', json_encode(['local_jedomi_agents']), 'local_jedomi');

        $component = array_column($this->rows([
            'db_table:component_operator' => select::EQUAL_TO, 'db_table:component_value' => 'local_jedomi',
        ]), 0);
        $name = array_column($this->rows([
            'db_table:name_operator' => text::CONTAINS, 'db_table:name_value' => 'JEDOMI_agents',
        ]), 0);
        $blocked = array_column($this->rows([
            'db_table:allowed_operator' => select::EQUAL_TO, 'db_table:allowed_value' => 0,
        ]), 0);
        $allowed = array_column($this->rows([
            'db_table:allowed_operator' => select::EQUAL_TO, 'db_table:allowed_value' => 1,
            'db_table:component_operator' => select::EQUAL_TO, 'db_table:component_value' => 'local_jedomi',
        ]), 0);

        $this->assertContains('local_jedomi_agents', $component);
        $this->assertNotContains('course', $component);
        $this->assertSame(['local_jedomi_agents'], $name);
        $this->assertContains('local_jedomi_agents', $blocked);
        $this->assertNotContains('course', $blocked);
        $this->assertNotContains('local_jedomi_agents', $allowed);
        $this->assertContains('local_jedomi_query_log', $allowed);
    }

    /**
     * The report pages its rows: each page has its own tables.
     */
    public function test_pages_the_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $all = array_column($this->rows(), 0);

        $first = array_column($this->rows([], 10, 0), 0);
        $second = array_column($this->rows([], 10, 1), 0);

        $this->assertSame(array_slice($all, 0, 10), $first);
        $this->assertSame(array_slice($all, 10, 10), $second);
    }

    /**
     * A default-blocked component shows as blocked until it is allowed on purpose.
     */
    public function test_default_blocked_tables_show_as_blocked(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        if (!$DB->get_manager()->table_exists('local_datacurso_heatmap_daily')) {
            $this->markTestSkipped('local_datacurso_heatmap is not installed.');
        }

        $byname = array_column($this->rows(), null, 0);

        $this->assertSame(get_string('tables_blocked', 'local_jedomi'), $byname['local_datacurso_heatmap_daily'][2]);
    }

    /**
     * Each row has a checkbox whose value is the table name.
     */
    public function test_each_row_has_a_checkbox_with_the_table_name(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $report = system_report_factory::create(db_tables::class, \context_system::instance());

        $this->assertNotNull($report->get_checkbox_toggleall(true));
        $checkbox = $report->get_checkbox_toggleall(false, (object) ['name' => 'course']);
        $data = $checkbox->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame('course', $data->value);
        $this->assertSame('course', $data->label);
    }

    /**
     * Only the users who configure the site can view the report.
     */
    public function test_the_report_requires_the_site_configuration_permission(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->setUser($manager);

        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        system_report_factory::create(db_tables::class, \context_system::instance())->require_can_view();
    }
}
