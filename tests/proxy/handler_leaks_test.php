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
 * What never reaches the user of the web chat (3280): confirmation cards for questions that only read, tool calls
 * the model wrote as text, and the thinking text of the model.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\ai\leaked_output
 */
final class handler_leaks_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Run the web chat loop for the administrator and decode what it sent to the browser.
     *
     * @param fake_ai_client $fake AI client double with its answers queued.
     * @return array Decoded SSE events.
     */
    private function ask(fake_ai_client $fake): array {
        client::set_instance_for_testing($fake);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run([['role' => 'user', 'content' => 'How many students are enrolled?']], 'admin', (int) get_admin()->id);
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
     * Text streamed to the browser.
     *
     * @param array $events Decoded SSE events.
     * @return string
     */
    private function streamed_text(array $events): string {
        $chunks = array_filter($events, static fn($e) => is_array($e) && isset($e['choices']));
        return implode('', array_map(static fn($e) => $e['choices'][0]['delta']['content'], $chunks));
    }

    /**
     * Tools that only read run at once, without a confirmation card, in a question that only reads.
     *
     * @return array<string, array{0: string, 1: array}>
     */
    public static function reading_tool_provider(): array {
        return [
            'database query' => ['execute_sql', ['sql' => 'SELECT COUNT(1) AS total FROM {user}']],
            'web service that reads' => ['ws_execute', ['wsname' => 'core_course_get_courses_by_field', 'params' => '{}']],
            'web service search' => ['ws_search', ['query' => 'enrolled users']],
            'site overview' => ['site_overview', []],
            'own courses' => ['my_courses', []],
        ];
    }

    /**
     * 3280: a question that only reads never waits for a confirmation: the tool runs and the model gets its result.
     *
     * @dataProvider reading_tool_provider
     * @param string $tool Tool the model calls.
     * @param array $args Its arguments.
     */
    public function test_reading_tools_run_without_a_confirmation_card(string $tool, array $args): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([
            ['id' => 'c1', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode($args)]],
        ]);
        $fake->enqueue_text('Answer with the data.');

        $events = $this->ask($fake);
        // The web service index reads every plugin of the site: another plugin can report debugging while it is built.
        $this->resetDebugging();

        $pending = array_filter($events, static fn($e) => is_array($e) && isset($e['_jedomi_pending_action']));
        $this->assertSame([], $pending);
        $this->assertSame(0, $DB->count_records(\local_jedomi\local\service\pending_action_service::TABLE));
        $this->assertCount(2, $fake->calls);
        $this->assertSame('Answer with the data.', $this->streamed_text($events));
    }

    /**
     * Calls the model writes as text, in the shapes the pilot and other models showed.
     *
     * @return array<string, array{0: string}>
     */
    public static function text_tool_call_provider(): array {
        return [
            'function call' => ['ws_search(query="enrolled students in a course")'],
            'function call with json' => ['ws_search({"query": "enrolled students"})'],
            'call in a code block' => ["```python\nws_search(query=\"enrolled students\")\n```"],
            'tool call tag' => ['<tool_call>{"name": "ws_search", "arguments": {"query": "enrolled"}}</tool_call>'],
            'json object' => ['{"name": "ws_execute", "arguments": {"wsname": "core_enrol_get_enrolled_users"}}'],
            'call after a sentence' => ["I will search now.\n\nws_search(query=\"enrolled students\")"],
        ];
    }

    /**
     * 3280: a tool call written as text is never shown to the user: the model is asked once to make the real call.
     *
     * @dataProvider text_tool_call_provider
     * @param string $text What the model wrote.
     */
    public function test_tool_call_written_as_text_is_not_shown_and_the_model_is_asked_again(string $text): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_text($text);
        $fake->enqueue_text('There are 12 students.');

        $events = $this->ask($fake);

        $this->assertCount(2, $fake->calls);
        $this->assertSame('There are 12 students.', $this->streamed_text($events));
        $this->assertStringNotContainsString('ws_search', $this->streamed_text($events));
        $retry = end($fake->calls[1]['messages']);
        $this->assertSame(\local_jedomi\ai\leaked_output::retry_message(), $retry);
    }

    /**
     * 3280: when the model writes the call as text again, the user gets a clear message, not the text.
     */
    public function test_tool_call_written_as_text_twice_shows_a_clear_message(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_text('ws_search(query="enrolled")');
        $fake->enqueue_text('ws_search(query="enrolled")');

        $events = $this->ask($fake);

        $this->assertCount(2, $fake->calls);
        $this->assertSame('', $this->streamed_text($events));
        $this->assertSame(
            ['code' => 'tool_call_as_text', 'message' => get_string('error_tool_call_as_text', 'local_jedomi')],
            end($events)['error']
        );
    }

    /**
     * An answer that talks about a tool, or shows a function name, is still an answer.
     */
    public function test_an_answer_that_mentions_a_function_is_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $text = 'I used ws_search and then core_enrol_get_enrolled_users(): there are 12 students, 2 teachers excluded.';
        $fake->enqueue_text($text);

        $events = $this->ask($fake);

        $this->assertCount(1, $fake->calls);
        $this->assertSame($text, $this->streamed_text($events));
    }

    /**
     * 3280: the thinking text between think tags is removed from the answer.
     */
    public function test_think_blocks_are_removed_from_the_answer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_text("<think>The user wants a count. I should call ws_search first.</think>\nThere are 12 students.");

        $events = $this->ask($fake);

        $this->assertSame('There are 12 students.', $this->streamed_text($events));
    }

    /**
     * 3280: an answer with thinking text and no content is not shown: the model is asked again once, and the thinking
     * text never reaches the browser.
     */
    public function test_reasoning_without_an_answer_is_never_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_empty('stop', 'We need to count the students, so first call ws_search to find the function.');
        $fake->enqueue_text('There are 12 students.');

        $events = $this->ask($fake);

        $this->assertCount(2, $fake->calls);
        $this->assertSame('There are 12 students.', $this->streamed_text($events));
        $this->assertStringNotContainsString('We need to count', json_encode($events));
    }

    /**
     * 3280: thinking text twice in a row, with no content, shows the clear empty answer message and not the thinking.
     */
    public function test_reasoning_twice_without_an_answer_shows_the_empty_answer_message(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_ai_client();
        $fake->enqueue_empty('stop', 'Thinking in English about the tools.');
        $fake->enqueue_empty('stop', 'Thinking in English about the tools.');

        $events = $this->ask($fake);

        $this->assertSame('', $this->streamed_text($events));
        $this->assertSame('empty_answer', end($events)['error']['code']);
        $this->assertStringNotContainsString('Thinking in English', json_encode($events));
    }
}
