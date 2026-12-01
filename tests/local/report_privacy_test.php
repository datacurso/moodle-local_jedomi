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

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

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

    /**
     * J-3: the check reads the raw address: a site in a subdirectory, a relative path with that subdirectory and an
     * address that the page path cleaner would drop are all still the report.
     */
    public function test_report_is_recognised_on_a_site_in_a_subdirectory_and_in_raw_addresses(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->wwwroot = 'https://example.com/moodle';

        $this->assertTrue(report_privacy::is_report_page('/moodle/local/datacurso_heatmap/view.php?courseid=2'));
        $this->assertTrue(report_privacy::is_report_page('https://example.com/moodle/local/datacurso_heatmap/view.php'));
        $this->assertTrue(report_privacy::is_report_page('/x/../local/datacurso_heatmap/view.php'));
        $this->assertTrue(report_privacy::is_report_page('/LOCAL/Datacurso_Heatmap/view.php'));
        $this->assertTrue(report_privacy::is_report_page('/local/datacurso_heatmap/view.php%20x'));
        $this->assertFalse(report_privacy::is_report_page('/moodle/course/view.php'));
    }

    /**
     * J-2: in report mode only the Heatmap tools and the web service tools are offered; the administration tools and the
     * tool of an unknown plugin are not.
     */
    public function test_only_allowed_tools_are_offered_from_the_report(): void {
        $tools = array_map(
            static fn(string $name): array => ['type' => 'function', 'function' => ['name' => $name]],
            ['admin_execute', 'admin_search', 'send_messages', 'otherplugin_list_users', 'document_read',
                'ws_search', 'ws_describe', 'ws_execute', 'heatmap_get_findings']
        );

        $names = array_column(array_column(report_privacy::filter_tools($tools), 'function'), 'name');

        $this->assertSame(['ws_search', 'ws_describe', 'ws_execute', 'heatmap_get_findings'], $names);
    }

    /**
     * J-2: a call to a tool that is not in the allow-list is refused too, whatever its name.
     */
    public function test_calls_to_tools_out_of_the_allow_list_are_refused_from_the_report(): void {
        foreach (['admin_execute', 'otherplugin_list_users', 'send_messages', 'document_read'] as $tool) {
            $refusal = report_privacy::refusal($tool, []);
            $this->assertSame('student_data_not_available_from_report', $refusal['error'] ?? null, $tool);
        }
        $this->assertNull(report_privacy::refusal('heatmap_get_findings', []));
    }

    /**
     * J-1: the report is bound to the signed permissions; they cannot lose the mark and a copy without it is not it.
     */
    public function test_signed_permissions_carry_the_report_mark(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $spt = local_jedomi_generate_spt('admin', report_privacy::SOURCE);

        $this->assertTrue(report_privacy::is_report_session($spt));
        $this->assertSame('admin', \local_jedomi\proxy\spt_validator::validate($spt));
        $stripped = $spt;
        unset($stripped['source']);
        $this->expectException(\moodle_exception::class);
        \local_jedomi\proxy\spt_validator::validate($stripped);
    }

    /**
     * J-1: permissions of any other page do not carry the mark, and a forged value is not the mark.
     */
    public function test_other_permissions_are_not_the_report_session(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertFalse(report_privacy::is_report_session(local_jedomi_generate_spt('admin')));
        $this->assertFalse(report_privacy::is_report_session(['source' => 'other']));
        $this->assertFalse(report_privacy::is_report_session([]));
    }

    /**
     * J-1: the token that the report page gives the panel is bound to the user and the session; nobody else can make one.
     */
    public function test_report_token_is_bound_to_the_user_and_the_session(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $token = report_privacy::token((int) $user->id);

        $this->assertTrue(report_privacy::token_is_valid($token, (int) $user->id));
        $this->assertFalse(report_privacy::token_is_valid($token, (int) $other->id));
        $this->assertFalse(report_privacy::token_is_valid('', (int) $user->id));
        $this->assertFalse(report_privacy::token_is_valid(strrev($token), (int) $user->id));
    }
}
