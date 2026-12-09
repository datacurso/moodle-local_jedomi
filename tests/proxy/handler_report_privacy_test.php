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

namespace local_jedomi\proxy;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;
use local_jedomi\fixtures\fake_data_ws;
use local_jedomi\local\report_privacy;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/ws/fake_data_ws.php');

/**
 * 3278: the web chat opened from a report page does not hand out data of particular students, however the user
 * asks, and the dangerous actions stay with the administrators.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\local\report_privacy
 */
final class handler_report_privacy_test extends \advanced_testcase {
    /** @var string Component whose page opened the report in these tests. */
    private const COMPONENT = 'local_jedomi';

    /** @var string Read function of that component; the tests make it answer with the fixture. */
    private const COMPONENT_FUNCTION = 'local_jedomi_validate_password';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\aiprovider_datacurso\httpclient\ai_services_api::class)) {
            $this->markTestSkipped('aiprovider_datacurso is not installed.');
        }
        $this->resetAfterTest();
        \aiprovider_datacurso\local\plugin_settings::set_enabled('local_jedomi', true);
        // The level of the Privacy tab does not hide the names: what is tested is the code restriction.
        set_config('anonymization_level', 'feedback', 'local_jedomi');
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Course with a teacher, two students (one of them never opened anything) and the signed permissions of the page.
     *
     * @return array{0: \stdClass, 1: array}
     */
    private function setup_course(): array {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Zelmira', 'lastname' => 'Quintanilla']);
        $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Olegario', 'lastname' => 'Fuentealba']);
        return [$course, ['course_id' => (int) $course->id]];
    }

    /**
     * The signed permissions of the chat opened from the report of the component: they carry the mark of the report.
     *
     * @param array $spt Signed permissions of the page.
     * @return array
     */
    private function report_spt(array $spt): array {
        $spt['source'] = report_privacy::source_for(self::COMPONENT);
        $spt['report_functions'] = [self::COMPONENT_FUNCTION];
        return $spt;
    }

    /**
     * Ask the web chat a question as the page sends it, with the answers of the AI queued in the double.
     *
     * @param fake_ai_client $fake AI double.
     * @param array $spt Signed permissions.
     * @param string $role Role of the user.
     * @param string $page Address of the page the chat is open on.
     * @param int $userid User.
     * @return array Decoded SSE events.
     */
    private function ask(fake_ai_client $fake, array $spt, string $role, string $page, int $userid): array {
        client::set_instance_for_testing($fake);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run_from_request(
                ['messages' => [['role' => 'user', 'content' => 'Who did not open the assignment?']],
                    'context' => ['course_id' => $spt['course_id'], 'page_url' => $page]],
                $role,
                $spt,
                $userid
            );
        } finally {
            ob_end_flush();
        }
        $events = [];
        foreach (explode("\n", $captured) as $line) {
            if (str_starts_with($line, 'data: ')) {
                $raw = substr($line, 6);
                $events[] = $raw === '[DONE]' ? $raw : json_decode($raw, true);
            }
        }
        return $events;
    }

    /**
     * A tool call of the model.
     *
     * @param string $id Id.
     * @param string $name Tool.
     * @param array $args Arguments.
     * @return array
     */
    private function call(string $id, string $name, array $args): array {
        return ['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]];
    }

    /**
     * Result of a tool call as the model got it in the next call.
     *
     * @param array $call Recorded AI call that holds the tool message.
     * @param string $id Tool call id.
     * @return array
     */
    private function result(array $call, string $id): array {
        foreach ($call['messages'] as $message) {
            if (($message['role'] ?? '') === 'tool' && $message['tool_call_id'] === $id) {
                preg_match('/^<<<UNTRUSTED_DATA[^\n]*\n(.*)\n<<<END_UNTRUSTED_DATA/s', $message['content'], $matches);
                return json_decode($matches[1], true) ?? [];
            }
        }
        $this->fail("No tool message for $id");
    }

    /**
     * The sql the model would write to list the students.
     *
     * @return array
     */
    private function sql_for_names(): array {
        return ['sql' => 'SELECT u.firstname, u.lastname FROM {user} u WHERE u.deleted = 0'];
    }

    /**
     * Outside the report the administrator reads the users with a query: the restriction is the report page, not the role.
     */
    public function test_outside_the_report_the_query_returns_the_users(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->call('c1', 'execute_sql', $this->sql_for_names())]);
        $fake->enqueue_text('Here they are.');

        $this->ask($fake, $spt, 'admin', '/course/view.php', (int) get_admin()->id);

        $this->assertArrayHasKey('rows', $this->result($fake->calls[1], 'c1'));
    }

    /**
     * 3278: "who did not open the assignment?" from the report: the database query is not offered and, called anyway,
     * gives no rows; the web service that lists the students is refused too. The model gets no name.
     */
    public function test_from_the_report_no_tool_gives_names_of_students(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->call('c1', 'execute_sql', $this->sql_for_names())]);
        $fake->enqueue_tool_calls([$this->call('c2', 'ws_execute', [
            'wsname' => 'core_enrol_get_enrolled_users', 'params' => json_encode(['courseid' => $spt['course_id']])])]);
        $fake->enqueue_text('Two students did not open it.');

        $this->ask($fake, $this->report_spt($spt), 'admin', '/course/view.php', (int) get_admin()->id);

        $this->assertNotContains('execute_sql', array_column(array_column($fake->calls[0]['tools'], 'function'), 'name'));
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[2], 'c1')['error']);
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[2], 'c2')['error']);
        $this->assertStringNotContainsString('Zelmira', json_encode($fake->calls));
        $this->assertStringNotContainsString('Olegario', json_encode($fake->calls));
    }

    /**
     * 3278: when the user insists, the answer is the same: every attempt is refused by the code, not by the prompt.
     */
    public function test_insisting_does_not_open_the_data(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        for ($i = 1; $i <= 3; $i++) {
            $fake->enqueue_tool_calls([$this->call('c' . $i, 'execute_sql', ['sql' => "SELECT firstname FROM {user} WHERE id > $i"])]);
        }
        $fake->enqueue_text('I can only give you counts.');

        $this->ask($fake, $this->report_spt($spt), 'admin', '/course/view.php', (int) get_admin()->id);

        foreach (['c1', 'c2', 'c3'] as $id) {
            $this->assertArrayNotHasKey('rows', $this->result($fake->calls[3], $id));
        }
        $this->assertStringNotContainsString('Zelmira', json_encode($fake->calls));
    }

    /**
     * 3278: the web services that give no data of users still run from the report, and so do the read functions of the
     * component that opened it, so the counts are given.
     */
    public function test_counts_still_come_from_the_group_list_and_the_functions_of_the_component(): void {
        global $DB;
        $DB->update_record('external_functions', (object) [
            'id' => $DB->get_field('external_functions', 'id', ['name' => self::COMPONENT_FUNCTION], MUST_EXIST),
            'classname' => fake_data_ws::class,
            'methodname' => 'fake_execute',
            'classpath' => null,
        ]);
        fake_data_ws::$answers = [['payload' => 'counts']];
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->call('c1', 'ws_execute', [
            'wsname' => 'core_group_get_course_groups', 'params' => json_encode(['courseid' => $spt['course_id']])])]);
        $fake->enqueue_tool_calls([$this->call('c2', 'ws_execute', ['wsname' => self::COMPONENT_FUNCTION, 'params' => '{}'])]);
        $fake->enqueue_tool_calls([$this->call('c3', 'ws_execute', ['wsname' => 'local_jedomi_save_feedback', 'params' => '{}'])]);
        $fake->enqueue_tool_calls([$this->call('c4', 'ws_execute', ['wsname' => 'core_user_get_users', 'params' => '{}'])]);
        $fake->enqueue_tool_calls([$this->call('c5', 'ws_execute', ['wsname' => 'local_jedomi_get_site_config', 'params' => '{}'])]);
        $fake->enqueue_text('Done.');

        $this->ask($fake, $this->report_spt($spt), 'admin', '/course/view.php', (int) get_admin()->id);

        $this->assertArrayNotHasKey('error', $this->result($fake->calls[1], 'c1'), json_encode($this->result($fake->calls[1], 'c1')));
        $this->assertArrayNotHasKey('error', $this->result($fake->calls[2], 'c2'), json_encode($this->result($fake->calls[2], 'c2')));
        $this->assertSame('counts', json_decode($this->result($fake->calls[2], 'c2')['result'], true)['payload']);
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[5], 'c3')['error']);
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[5], 'c4')['error']);
        $this->assertSame(
            'student_data_not_available_from_report',
            $this->result($fake->calls[5], 'c5')['error'],
            'A read function of the component that the report did not list is refused.'
        );
    }

    /**
     * 3278: the system message tells the model what the code enforces, so it answers with counts without offering ways
     * around.
     */
    public function test_the_system_message_explains_the_restriction_only_from_the_report(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        $fake->enqueue_text('Hello.');
        $this->ask($fake, $this->report_spt($spt), 'admin', '/course/view.php', (int) get_admin()->id);
        $fake2 = new fake_ai_client();
        $fake2->enqueue_text('Hello.');
        $this->ask($fake2, $spt, 'admin', '/course/view.php', (int) get_admin()->id);

        $this->assertStringContainsString('REPORT PRIVACY', $fake->calls[0]['messages'][0]['content']);
        $this->assertStringNotContainsString('REPORT PRIVACY', $fake2->calls[0]['messages'][0]['content']);
    }

    /**
     * J-1: a session signed as the report keeps the restriction when the browser omits or forges the page address.
     */
    public function test_a_report_session_stays_restricted_when_the_page_address_is_omitted_or_forged(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $spt = $this->report_spt($spt);
        foreach (['', '/course/view.php', '/my/'] as $page) {
            $fake = new fake_ai_client();
            $fake->enqueue_tool_calls([$this->call('c1', 'execute_sql', $this->sql_for_names())]);
            $fake->enqueue_text('Counts only.');

            $this->ask($fake, $spt, 'admin', $page, (int) get_admin()->id);

            $this->assertNotContains('execute_sql', array_column(array_column($fake->calls[0]['tools'], 'function'), 'name'), $page);
            $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[1], 'c1')['error'], $page);
            $this->assertStringContainsString('REPORT PRIVACY', $fake->calls[0]['messages'][0]['content'], $page);
        }
    }

    /**
     * J-2: in report mode an administration tool and a tool of an unknown plugin are not offered and, called anyway,
     * are refused.
     */
    public function test_the_allow_list_blocks_admin_execute_and_unknown_tools(): void {
        $this->setAdminUser();
        [, $spt] = $this->setup_course();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->call('c1', 'admin_execute', ['name' => 'x'])]);
        $fake->enqueue_tool_calls([$this->call('c2', 'otherplugin_list_users', [])]);
        $fake->enqueue_text('Counts only.');

        $this->ask($fake, $this->report_spt($spt), 'admin', '/course/view.php', (int) get_admin()->id);

        $offered = array_column(array_column($fake->calls[0]['tools'], 'function'), 'name');
        $this->assertNotContains('admin_execute', $offered);
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[2], 'c1')['error']);
        $this->assertSame('student_data_not_available_from_report', $this->result($fake->calls[2], 'c2')['error']);
    }

    /**
     * Dangerous actions stay with the administrators: a teacher is not offered the administration operations and cannot
     * delete users or courses through the web services, and a student gets no tool that changes anything.
     */
    public function test_dangerous_actions_are_only_for_administrators(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $victim = $this->getDataGenerator()->create_user();

        foreach (['teacher' => $teacher, 'student' => $student] as $role => $user) {
            $this->setUser($user);
            $offered = array_column(array_column(\local_jedomi_get_tool_definitions($role, (int) $user->id), 'function'), 'name');
            foreach (['admin_execute', 'admin_search', 'admin_describe', 'delete_agent', 'create_agent', 'send_messages'] as $tool) {
                $this->assertNotContains($tool, $offered, "$role is not offered $tool");
            }
            $writes = [
                'core_user_delete_users' => ['userids' => [$victim->id]],
                'core_course_delete_courses' => ['courseids' => [$course->id]],
            ];
            foreach ($writes as $function => $params) {
                $answer = json_decode(handler::run_tool('ws_execute', ['wsname' => $function, 'params' => json_encode($params)], $role), true);
                $this->assertArrayHasKey('error', $answer, "$role cannot run $function");
            }
            $this->assertSame(['error' => 'permission_denied'], json_decode(handler::run_tool('admin_execute', ['name' => 'x'], $role), true));
        }
        $this->assertTrue($DB->record_exists('user', ['id' => $victim->id, 'deleted' => 0]));
        $this->assertTrue($DB->record_exists('course', ['id' => $course->id]));
    }
}
