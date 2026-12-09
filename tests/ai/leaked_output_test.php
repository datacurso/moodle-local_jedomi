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

namespace local_jedomi\ai;

/**
 * Tests for the text of the model that must not reach the user: thinking blocks and tool calls written as text.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\leaked_output
 */
final class leaked_output_test extends \basic_testcase {
    /** @var string[] Tool names of the tests. */
    private const TOOLS = ['ws_search', 'ws_execute', 'execute_sql', 'heatmap_get_findings'];

    /**
     * Texts and what is left after removing the thinking.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function thinking_provider(): array {
        return [
            'no thinking' => ['There are 12 students.', 'There are 12 students.'],
            'think block' => ["<think>count them</think>\nThere are 12 students.", 'There are 12 students.'],
            'thinking tag' => ['<thinking>a</thinking>Done.', 'Done.'],
            'two blocks' => ['<think>a</think>One <think>b</think>two', 'One two'],
            'unclosed block hides the rest' => ['Result: 4 <think>I should check', 'Result: 4'],
            'only thinking' => ['<think>all</think>', ''],
            'upper case' => ['<THINK>x</THINK>Hi', 'Hi'],
        ];
    }

    /**
     * Thinking blocks are removed, whatever their tag case, and an unclosed one hides what follows it.
     *
     * @dataProvider thinking_provider
     * @param string $text Text of the model.
     * @param string $expected Visible text.
     */
    public function test_strip_thinking(string $text, string $expected): void {
        $this->assertSame($expected, leaked_output::strip_thinking($text));
    }

    /**
     * Texts and whether they are a tool call written as text.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function calls_provider(): array {
        return [
            'call' => ['ws_search(query="enrolled")', true],
            'call with nested brackets' => ['ws_execute(wsname="x", params={"a": [1, (2)]})', true],
            'call over several lines' => ["execute_sql(\n  sql=\"SELECT 1\"\n)", true],
            'call after a sentence' => ["Let me look.\nws_search(query=\"a\")", true],
            'call in a fence' => ["```\nheatmap_get_findings(courseid=2)\n```", true],
            'call tag' => ['<tool_call>{"name":"ws_search"}</tool_call>', true],
            'json call' => ['{"name":"ws_search","arguments":{"query":"a"}}', true],
            'json call with parameters' => ['{"tool":"ws_search","parameters":{"query":"a"}}', true],
            'json of an answer' => ['{"name":"Ana","arguments":3}', false],
            'json with an unknown tool' => ['{"name":"other","arguments":{}}', false],
            'plain answer' => ['There are 12 students enrolled.', false],
            'mention' => ['I used ws_search to find it.', false],
            'name with brackets inside a sentence' => ['Call ws_search(query) to find a function, then answer.', false],
            'call followed by text' => ["ws_search(query=\"a\")\nThere are 12 students.", false],
            'unknown function call' => ['print(1)', false],
            'empty' => ['', false],
        ];
    }

    /**
     * Only a whole answer that is a call counts: a sentence that mentions a tool is an answer.
     *
     * @dataProvider calls_provider
     * @param string $text Text of the model.
     * @param bool $expected Whether it is a tool call.
     */
    public function test_is_tool_call_text(string $text, bool $expected): void {
        $this->assertSame($expected, leaked_output::is_tool_call_text($text, self::TOOLS));
    }

    /**
     * The retry asks for the real call or a plain answer.
     */
    public function test_retry_message(): void {
        $message = leaked_output::retry_message();

        $this->assertSame('user', $message['role']);
        $this->assertStringContainsString('tool call written as text', $message['content']);
    }
}
