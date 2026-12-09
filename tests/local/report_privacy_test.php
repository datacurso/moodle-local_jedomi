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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * The chat opened from a report page that declared itself anonymous never hands out data of particular students
 * (restriction in code), and only reads what the component of that report offers.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\report_privacy
 */
final class report_privacy_test extends \advanced_testcase {
    /** @var string Component that opens the report in these tests (any installed plugin that declares web services). */
    private const COMPONENT = 'local_jedomi';

    #[\Override]
    protected function tearDown(): void {
        report_privacy::reset_declared_page_for_testing();
        parent::tearDown();
    }

    /**
     * The page declares itself as a report of its component; nothing is declared by default.
     */
    public function test_a_page_declares_the_component_of_its_report(): void {
        $this->assertSame('', report_privacy::declared_component());

        report_privacy::declare_page(self::COMPONENT);

        $this->assertSame(self::COMPONENT, report_privacy::declared_component());
        $this->assertSame([], report_privacy::declared_functions());
    }

    /**
     * Only the names that belong to the component and are read functions are kept; the rest is dropped.
     */
    public function test_declared_functions_keep_only_read_functions_of_the_component(): void {
        report_privacy::declare_page(self::COMPONENT, [
            'local_jedomi_validate_password', 'local_jedomi_save_feedback', 'core_user_get_users',
            'local_jedomi_no_such_function', 'local_jedomi_validate_password',
        ]);

        $this->assertSame(['local_jedomi_validate_password'], report_privacy::declared_functions());
    }

    /**
     * A name that is not an installed component is a coding error: the restriction is never silently dropped.
     */
    public function test_a_component_that_is_not_installed_cannot_be_declared(): void {
        $this->expectException(\coding_exception::class);
        report_privacy::declare_page('local_nosuchcomponent');
    }

    /**
     * The tools that read the database freely are not offered from the report; the web service tools are kept.
     */
    public function test_database_tools_are_not_offered_from_the_report(): void {
        $tools = array_map(
            static fn(string $name): array => ['type' => 'function', 'function' => ['name' => $name]],
            ['execute_sql', 'search_tables', 'describe_table', 'ws_search', 'ws_describe', 'ws_execute']
        );

        $names = array_column(array_column(report_privacy::filter_tools($tools), 'function'), 'name');

        $this->assertSame(['ws_search', 'ws_describe', 'ws_execute'], $names);
    }

    /**
     * In report mode the tools are an allow-list: the administration tools and the tools of any plugin are not offered.
     */
    public function test_only_web_service_tools_are_offered_from_the_report(): void {
        $tools = array_map(
            static fn(string $name): array => ['type' => 'function', 'function' => ['name' => $name]],
            ['admin_execute', 'admin_search', 'send_messages', 'otherplugin_list_users', 'document_read',
                'ws_search', 'ws_describe', 'ws_execute']
        );

        $names = array_column(array_column(report_privacy::filter_tools($tools), 'function'), 'name');

        $this->assertSame(['ws_search', 'ws_describe', 'ws_execute'], $names);
    }

    /**
     * Web service functions with data of users are refused from the report, also for the component that opened it,
     * unless they are the ones of that component.
     */
    public function test_web_services_with_data_of_users_are_refused_from_the_report(): void {
        foreach (
            ['core_enrol_get_enrolled_users', 'core_user_get_users', 'gradereport_user_get_grade_items',
            'mod_assign_get_participants', 'core_grades_get_grades', 'core_message_get_messages'] as $function
        ) {
            $refusal = report_privacy::refusal('ws_execute', ['wsname' => $function, 'params' => '{}'], self::COMPONENT);
            $this->assertSame('student_data_not_available_from_report', $refusal['error'], $function);
        }
        $this->assertNull(report_privacy::refusal('ws_execute', ['wsname' => 'core_group_get_course_groups', 'params' => '{}']));
        $this->assertNull(report_privacy::refusal('ws_execute', ['function' => 'core_course_get_contents']));
        $this->assertSame('student_data_not_available_from_report', report_privacy::refusal('execute_sql', ['sql' => 'x'])['error']);
        // The aliases of the model resolve to the same function.
        $this->assertNotNull(report_privacy::refusal('call_webservice', ['function' => 'core_user_get_users'], self::COMPONENT));
    }

    /**
     * The read functions of the component that opened the report run from it; its write functions, the functions of
     * other components and unknown functions do not.
     */
    public function test_only_the_listed_read_functions_of_the_component_are_allowed(): void {
        $read = ['wsname' => 'local_jedomi_validate_password', 'params' => '{}'];
        $other = ['wsname' => 'local_jedomi_get_site_config', 'params' => '{}'];
        $write = ['wsname' => 'local_jedomi_save_feedback', 'params' => '{}'];
        $unknown = ['wsname' => 'local_jedomi_no_such_function', 'params' => '{}'];
        $list = ['local_jedomi_validate_password', 'local_jedomi_save_feedback', 'local_jedomi_no_such_function'];

        $this->assertNull(report_privacy::refusal('ws_execute', $read, self::COMPONENT, $list));
        $this->assertNotNull(report_privacy::refusal('ws_execute', $other, self::COMPONENT, $list), 'Read, but not listed.');
        $this->assertNotNull(report_privacy::refusal('ws_execute', $write, self::COMPONENT, $list), 'Listed, but it writes.');
        $this->assertNotNull(report_privacy::refusal('ws_execute', $unknown, self::COMPONENT, $list));
        $this->assertNotNull(report_privacy::refusal('ws_execute', $read, 'mod_assign', $list), 'Another component.');
        $this->assertNotNull(report_privacy::refusal('ws_execute', $read, self::COMPONENT), 'Empty list: only the safe list.');
        $this->assertNotNull(report_privacy::refusal('ws_execute', $read, '', $list));
    }

    /**
     * A call to a tool that is not in the allow-list is refused too, whatever its name.
     */
    public function test_calls_to_tools_out_of_the_allow_list_are_refused_from_the_report(): void {
        foreach (['admin_execute', 'otherplugin_list_users', 'send_messages', 'document_read'] as $tool) {
            $refusal = report_privacy::refusal($tool, [], self::COMPONENT);
            $this->assertSame('student_data_not_available_from_report', $refusal['error'] ?? null, $tool);
        }
    }

    /**
     * The report is bound to the signed permissions: they carry the component, cannot lose the mark and a copy without
     * it is not the report.
     */
    public function test_signed_permissions_carry_the_report_mark_component_and_functions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $functions = ['local_jedomi_validate_password'];

        $spt = local_jedomi_generate_spt('admin', report_privacy::source_for(self::COMPONENT), $functions);

        $this->assertTrue(report_privacy::is_report_session($spt));
        $this->assertSame(self::COMPONENT, report_privacy::component($spt));
        $this->assertSame($functions, report_privacy::functions($spt));
        $widened = $spt;
        $widened['report_functions'][] = 'local_jedomi_get_site_config';
        try {
            \local_jedomi\proxy\spt_validator::validate($widened);
            $this->fail('A widened list must break the signature.');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->errorcode);
        }
        $this->assertSame('admin', \local_jedomi\proxy\spt_validator::validate($spt));
        $stripped = $spt;
        unset($stripped['source']);
        $this->expectException(\moodle_exception::class);
        \local_jedomi\proxy\spt_validator::validate($stripped);
    }

    /**
     * Permissions of any other page do not carry the mark, and a forged value is not the mark.
     */
    public function test_other_permissions_are_not_the_report_session(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertFalse(report_privacy::is_report_session(local_jedomi_generate_spt('admin')));
        $this->assertFalse(report_privacy::is_report_session(['source' => 'other']));
        $this->assertFalse(report_privacy::is_report_session(['source' => 'report:']));
        $this->assertFalse(report_privacy::is_report_session(['source' => 'report:Not A Component']));
        $this->assertFalse(report_privacy::is_report_session([]));
        $this->assertSame('', report_privacy::component(['source' => 'other']));
        $this->assertSame([], report_privacy::functions(['report_functions' => 'x']));
    }

    /**
     * The token that the report page gives the panel is bound to the user, the session and the component; nobody else
     * can make one.
     */
    public function test_report_token_is_bound_to_the_user_the_session_and_the_component(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $token = report_privacy::token((int) $user->id, self::COMPONENT);

        $this->assertTrue(report_privacy::token_is_valid($token, (int) $user->id, self::COMPONENT));
        $this->assertFalse(report_privacy::token_is_valid($token, (int) $other->id, self::COMPONENT));
        $this->assertFalse(report_privacy::token_is_valid($token, (int) $user->id, 'mod_assign'));
        $this->assertFalse(report_privacy::token_is_valid('', (int) $user->id, self::COMPONENT));
        $this->assertFalse(report_privacy::token_is_valid(strrev($token), (int) $user->id, self::COMPONENT));
    }

    /**
     * The token also covers the list of functions: a browser cannot add one to the list the page gave.
     */
    public function test_report_token_covers_the_list_of_functions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $list = ['local_jedomi_validate_password'];
        $token = report_privacy::token((int) $user->id, self::COMPONENT, $list);

        $this->assertTrue(report_privacy::token_is_valid($token, (int) $user->id, self::COMPONENT, $list));
        $this->assertTrue(report_privacy::token_is_valid($token, (int) $user->id, self::COMPONENT, array_reverse($list)));
        $this->assertFalse(report_privacy::token_is_valid($token, (int) $user->id, self::COMPONENT, []));
        $this->assertFalse(report_privacy::token_is_valid(
            $token,
            (int) $user->id,
            self::COMPONENT,
            array_merge($list, ['local_jedomi_get_site_config'])
        ));
    }

    /**
     * The component of a report session is the one the token was made for: a valid token gives it back, anything else
     * gives none, so a forged component never restricts differently nor opens other functions.
     */
    public function test_the_component_of_a_session_is_verified_with_its_token(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $token = report_privacy::token((int) $user->id, self::COMPONENT);

        $this->assertSame(self::COMPONENT, report_privacy::verified_component($token, self::COMPONENT, (int) $user->id));
        $this->assertSame('', report_privacy::verified_component($token, self::COMPONENT, (int) $user->id, ['x']));
        $this->assertSame('', report_privacy::verified_component($token, 'mod_assign', (int) $user->id));
        $this->assertSame('', report_privacy::verified_component('', self::COMPONENT, (int) $user->id));
        $this->assertSame('', report_privacy::verified_component($token, '', (int) $user->id));
    }
}
