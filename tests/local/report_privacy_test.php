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

namespace local_jedomi\local;

/**
 * The chat opened from the Heatmap report never hands out data of particular students (restriction in code).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\report_privacy
 */
final class report_privacy_test extends \advanced_testcase {
    /**
     * The pages of the Heatmap report are recognised by their path, whatever their query string; other pages are not.
     */
    public function test_report_pages_are_recognised_by_their_path(): void {
        $this->assertTrue(report_privacy::is_report_page('/local/datacurso_heatmap/view.php'));
        $this->assertTrue(report_privacy::is_report_page('/local/datacurso_heatmap/institutional.php'));
        $this->assertTrue(report_privacy::is_report_page('/local/datacurso_heatmap/story.php'));
        $this->assertFalse(report_privacy::is_report_page('/course/view.php'));
        $this->assertFalse(report_privacy::is_report_page('/local/datacurso_heatmap_other/view.php'));
        $this->assertFalse(report_privacy::is_report_page(''));
    }

    /**
     * The address is read as the page path of the system message, so an absolute address with a query is recognised too.
     */
    public function test_absolute_address_with_query_is_recognised(): void {
        global $CFG;
        $this->assertTrue(report_privacy::is_report_page($CFG->wwwroot . '/local/datacurso_heatmap/view.php?courseid=2#x'));
    }

    /**
     * The tools that read the database freely are not offered from the report; the others are kept.
     */
    public function test_database_tools_are_not_offered_from_the_report(): void {
        $tools = array_map(
            static fn(string $name): array => ['type' => 'function', 'function' => ['name' => $name]],
            ['execute_sql', 'search_tables', 'describe_table', 'ws_search', 'ws_execute', 'heatmap_get_findings']
        );

        $names = array_column(array_column(report_privacy::filter_tools($tools), 'function'), 'name');

        $this->assertSame(['ws_search', 'ws_execute', 'heatmap_get_findings'], $names);
    }

    /**
     * Only web service functions that give no data of users are run from the report.
     */
    public function test_web_services_with_data_of_users_are_refused_from_the_report(): void {
        foreach (['core_enrol_get_enrolled_users', 'core_user_get_users', 'gradereport_user_get_grade_items',
            'mod_assign_get_participants', 'core_grades_get_grades', 'core_message_get_messages'] as $function) {
            $refusal = report_privacy::refusal('ws_execute', ['wsname' => $function, 'params' => '{}']);
            $this->assertSame('student_data_not_available_from_report', $refusal['error'], $function);
        }
        $this->assertNull(report_privacy::refusal('ws_execute', ['wsname' => 'core_group_get_course_groups', 'params' => '{}']));
        $this->assertNull(report_privacy::refusal('ws_execute', ['function' => 'core_course_get_contents']));
        $this->assertNull(report_privacy::refusal('heatmap_get_findings', []));
        $this->assertSame('student_data_not_available_from_report', report_privacy::refusal('execute_sql', ['sql' => 'x'])['error']);
        // The aliases of the model resolve to the same function.
        $this->assertNotNull(report_privacy::refusal('call_webservice', ['function' => 'core_user_get_users']));
    }
}
