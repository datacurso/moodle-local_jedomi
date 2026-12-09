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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * Questions about the Heatmap report in the web chat: its data comes only from the Heatmap tools, and the chat opened
 * from the report never hands out data of particular students.
 *
 * Skipped when Heatmap or its Jedomi tools are not installed.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 */
final class handler_heatmap_report_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\local_datacurso_heatmap\local\ai\jedomi_hook::class)) {
            $this->markTestSkipped('local_datacurso_heatmap with its Jedomi tools is not installed.');
        }
        $this->resetAfterTest();
        set_config('aicourseenabled', 1, 'local_datacurso_heatmap');
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Run a function and return what it echoed.
     *
     * @param callable $fn Code to run.
     * @return string
     */
    private function capture(callable $fn): string {
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            $fn();
        } finally {
            ob_end_flush();
        }
        return $captured;
    }

    /**
     * Decode the SSE data lines of a captured stream.
     *
     * @param string $output Captured output.
     * @return array
     */
    private function events(string $output): array {
        $events = [];
        foreach (explode("\n", $output) as $line) {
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
     * @param string $id Call id.
     * @param string $name Tool name.
     * @param array $args Arguments.
     * @return array
     */
    private function call(string $id, string $name, array $args): array {
        return ['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]];
    }

    /**
     * Names of the tools offered in a recorded AI call.
     *
     * @param array $call Recorded call.
     * @return string[]
     */
    private function offered(array $call): array {
        return array_column(array_column($call['tools'], 'function'), 'name');
    }

    /**
     * Content of the tool message answering a call, without the untrusted data wrapper.
     *
     * @param array $call Recorded call whose messages hold the tool answer.
     * @param string $id Id of the tool call.
     * @return array Decoded result.
     */
    private function tool_answer(array $call, string $id): array {
        foreach ($call['messages'] as $message) {
            if (($message['role'] ?? '') === 'tool' && $message['tool_call_id'] === $id) {
                $this->assertSame(1, preg_match('/^<<<UNTRUSTED_DATA[^\n]*\n(.*)\n<<<END_UNTRUSTED_DATA/s', $message['content'], $m));
                return json_decode($m[1], true) ?? [];
            }
        }
        $this->fail("No tool answer for $id");
    }

    /**
     * A teacher of a course with a student, and the course context.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass, 3: \context_course}
     */
    private function course_with_teacher(): array {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Zelmira', 'lastname' => 'Quintanilla']);
        $this->setUser($teacher);
        return [$course, $teacher, $student, \context_course::instance($course->id)];
    }

    /**
     * 3277: a question about the report is answered with the Heatmap functions. Looking for the report tables finds
     * none, the Heatmap tools are still offered and the one the model calls runs without confirmation.
     */
    public function test_report_question_is_answered_with_the_heatmap_tools_not_with_its_tables(): void {
        global $DB;
        [$course, $teacher, , $context] = $this->course_with_teacher();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->call('c1', 'search_tables', ['query' => 'heatmap page visit active time'])]);
        $fake->enqueue_tool_calls([$this->call('c2', 'heatmap_get_findings', ['courseid' => (int) $course->id])]);
        $fake->enqueue_text('Done.');
        client::set_instance_for_testing($fake);

        $events = $this->events($this->capture(fn() => handler::run(
            [['role' => 'user', 'content' => 'Which activities should I review first?']],
            'teacher',
            (int) $teacher->id,
            null,
            $context,
            (int) $course->id
        )));

        $this->assertContains('heatmap_get_findings', $this->offered($fake->calls[0]));
        $found = $this->tool_answer($fake->calls[1], 'c1');
        foreach ($found['tables'] ?? [] as $table) {
            $this->assertStringNotContainsString('heatmap', $table['name']);
        }
        $this->assertCount(3, $fake->calls);
        $tools = array_column(array_filter($events, static fn($e) => is_array($e) && isset($e['_jedomi_tool_result'])), '_jedomi_tool_result');
        $this->assertSame(['search_tables', 'heatmap_get_findings'], array_column($tools, 'tool'));
        $this->assertSame(0, $DB->count_records(\local_jedomi\local\service\pending_action_service::TABLE));
    }
}
