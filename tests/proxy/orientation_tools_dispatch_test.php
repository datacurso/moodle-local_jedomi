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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\proxy;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * Tests that the chat loop dispatches the orientation tools for visitors and students and rejects the others.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 */
final class orientation_tools_dispatch_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Run the chat loop with the given tool calls followed by a final answer.
     *
     * @param string $role Chat role.
     * @param string[] $tools Names of the tools the model calls, without arguments.
     * @return array Array with the decoded SSE events and the fake client.
     */
    private function run_chat(string $role, array $tools): array {
        global $USER;
        $fake = new fake_ai_client();
        $calls = [];
        foreach ($tools as $i => $tool) {
            $calls[] = ['id' => 'call_' . $i, 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => '{}']];
        }
        $fake->enqueue_tool_calls($calls);
        $fake->enqueue_text('Final answer.');
        client::set_instance_for_testing($fake);

        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run([['role' => 'user', 'content' => 'hi']], $role, (int) $USER->id);
        } finally {
            ob_end_flush();
        }
        $events = [];
        foreach (explode("\n", $captured) as $line) {
            if (str_starts_with($line, 'data: ') && substr($line, 6) !== '[DONE]') {
                $events[] = json_decode(substr($line, 6), true);
            }
        }
        return [$events, $fake];
    }

    /**
     * Summaries of the tool results sent to the browser, by tool name.
     *
     * @param array $events Decoded SSE events.
     * @return string[]
     */
    private function summaries(array $events): array {
        $summaries = [];
        foreach ($events as $event) {
            if (is_array($event) && isset($event['_jedomi_tool_result'])) {
                $summaries[$event['_jedomi_tool_result']['tool']] = $event['_jedomi_tool_result']['summary'];
            }
        }
        return $summaries;
    }

    /**
     * Names of the tools offered to the AI in its first request.
     *
     * @param fake_ai_client $fake AI client double.
     * @return string[]
     */
    private function offered(fake_ai_client $fake): array {
        return array_map(static fn(array $tool): string => $tool['function']['name'], $fake->calls[0]['tools']);
    }

    /**
     * A visitor is offered the two tools and both run, with their summary line.
     */
    public function test_visitor_runs_the_catalogue_and_the_faq(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_course(['fullname' => 'Public Course']);
        $this->setUser(null);

        [$events, $fake] = $this->run_chat('visitor', ['course_catalogue', 'faq_search']);

        $offered = $this->offered($fake);
        $this->assertContains('course_catalogue', $offered);
        $this->assertContains('faq_search', $offered);
        $summaries = $this->summaries($events);
        $this->assertSame('1' . get_string('summary_courses_found', 'local_jedomi'), $summaries['course_catalogue']);
        $this->assertSame('0' . get_string('summary_faq_found', 'local_jedomi'), $summaries['faq_search']);
    }

    /**
     * A student runs both tools too.
     */
    public function test_student_runs_the_catalogue_and_the_faq(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_course(['fullname' => 'Public Course']);
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        [$events, $fake] = $this->run_chat('student', ['course_catalogue', 'faq_search']);

        $this->assertContains('course_catalogue', $this->offered($fake));
        $this->assertContains('faq_search', $this->offered($fake));
        $summaries = $this->summaries($events);
        $this->assertSame('1' . get_string('summary_courses_found', 'local_jedomi'), $summaries['course_catalogue']);
        $this->assertSame('0' . get_string('summary_faq_found', 'local_jedomi'), $summaries['faq_search']);
    }

    /**
     * Tools that are not part of the visitor whitelist are neither offered nor run, even if the model asks for them.
     */
    public function test_visitor_cannot_run_tools_that_are_not_offered(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $tools = ['my_grades', 'execute_sql', 'ws_execute', 'document_read'];

        [$events, $fake] = $this->run_chat('visitor', $tools);

        $this->assertEqualsCanonicalizing(['course_catalogue', 'faq_search'], $this->offered($fake));
        $results = array_values(array_filter($fake->calls[1]['messages'], static fn(array $m): bool => $m['role'] === 'tool'));
        $this->assertCount(count($tools), $results);
        foreach ($tools as $i => $tool) {
            $this->assertStringContainsString(
                json_encode(get_string('error_unknown_tool', 'local_jedomi', $tool), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $results[$i]['content']
            );
        }
        $summaries = $this->summaries($events);
        foreach ($tools as $tool) {
            $this->assertStringStartsWith(get_string('summary_error_prefix', 'local_jedomi'), $summaries[$tool]);
        }
    }
}
