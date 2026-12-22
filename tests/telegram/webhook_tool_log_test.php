<?php
// This file is part of Moodle - https://moodle.org/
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

namespace local_jedomi\telegram;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_telegram_api_client.php');

/**
 * Tests for the technical log of the tool calls of the Telegram tool loop.
 *
 * The AI service (fake_ai_client) and the Telegram Bot API (fake_telegram_api_client) are the replaced boundaries.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\telegram\webhook_handler
 */
final class webhook_tool_log_test extends \advanced_testcase {
    /** @var string Chat of the linked administrator. */
    private const CHATID = '786000001';

    /** @var fake_ai_client AI double. */
    private fake_ai_client $ai;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('telegram_enabled', 1, 'local_jedomi');
        $this->ai = new fake_ai_client();
        client::set_instance_for_testing($this->ai);
        api_client::set_instance_for_testing(new fake_telegram_api_client());
        global $DB;
        $DB->insert_record('local_jedomi_telegram_links', (object) ['userid' => (int) get_admin()->id,
            'chatid' => self::CHATID, 'username' => 'linked', 'confirmed' => 1, 'timecreated' => time(),
            'lastproactivesent' => 0]);
        @unlink($this->log_path());
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        api_client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Path of the Jedomi log.
     *
     * @return string
     */
    private function log_path(): string {
        global $CFG;
        return $CFG->dataroot . '/local/jedomi/jedomi.log';
    }

    /**
     * Send a message to the bot, restoring the PHP time limit the AI loop raises.
     *
     * @param string $text Text.
     * @return void
     */
    private function say(string $text): void {
        $limit = (int) ini_get('max_execution_time');
        webhook_handler::handle(['message' => ['chat' => ['id' => self::CHATID, 'type' => 'private'], 'text' => $text]]);
        set_time_limit($limit);
    }

    /**
     * Tool call of the AI.
     *
     * @param string $id Call id.
     * @param string $name Tool name.
     * @param array $args Arguments.
     * @return array
     */
    private static function call(string $id, string $name, array $args): array {
        return ['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]];
    }

    /**
     * A tool that throws a PHP error (not only an exception) is logged with the class of the error, the tool and where
     * it was raised, never with its message; the AI still gets the error as the result of the call and answers.
     */
    public function test_a_tool_that_throws_an_error_is_logged_without_its_message(): void {
        // A table name that is not a string makes describe_table raise a TypeError.
        $this->ai->enqueue_tool_calls([self::call('call_1', 'describe_table', ['tablename' => ['PRIVATE-MARKER']])]);
        $this->ai->enqueue_text('Done.');

        $this->say('Describe the table');

        $log = (string) @file_get_contents($this->log_path());
        $this->assertStringContainsString('[GATELOOP] tool_exception', $log);
        $this->assertStringContainsString('tool=describe_table', $log);
        $this->assertStringContainsString('class=TypeError', $log);
        $this->assertMatchesRegularExpression('#where=local/jedomi/classes/\S+\.php:\d+#', $log);
        $this->assertMatchesRegularExpression(
            '#\[GATELOOP\] tool chat=\S+ iter=\d+ name=describe_table result=error code=exception\R#',
            $log
        );
        $this->assertStringNotContainsString('PRIVATE-MARKER', $log);
        $this->assertCount(2, $this->ai->calls, 'The AI gets the error and answers');
        $results = array_values(array_filter($this->ai->calls[1]['messages'], static fn(array $m): bool => $m['role'] === 'tool'));
        $this->assertStringContainsString('Error executing describe_table', (string) $results[0]['content']);
    }

    /**
     * Every tool call is logged with its name, how it ended and the web service it targets when that is a valid
     * identifier, never with its arguments, its result or the text of its error.
     */
    public function test_each_tool_call_is_logged_with_its_name_and_result_only(): void {
        $this->ai->enqueue_tool_calls([
            self::call('call_1', 'ws_describe', ['wsname' => 'core_course_get_courses', 'extra' => 'ARG-MARKER-ONE']),
            self::call('call_2', 'ws_describe', ['wsname' => 'ARG_MARKER_TWO']),
            self::call('call_3', 'not_offered_tool', ['note' => 'ARG-MARKER-THREE']),
        ]);
        $this->ai->enqueue_text('Done.');

        $this->say('Look it up');

        $log = (string) @file_get_contents($this->log_path());
        $this->assertMatchesRegularExpression(
            '#\[GATELOOP\] tool chat=\S+ iter=\d+ name=ws_describe result=ok target=core_course_get_courses\R#',
            $log
        );
        $this->assertMatchesRegularExpression('#\[GATELOOP\] tool chat=\S+ iter=\d+ name=ws_describe result=ok\R#', $log);
        $this->assertMatchesRegularExpression(
            '#\[GATELOOP\] tool chat=\S+ iter=\d+ name=not_offered_tool result=error code=permission_denied\R#',
            $log
        );
        foreach (['ARG-MARKER-ONE', 'ARG_MARKER_TWO', 'ARG-MARKER-THREE', self::CHATID] as $marker) {
            $this->assertStringNotContainsString($marker, $log);
        }
    }

    /**
     * JEDOMI404-SEC-016: an answer that looks like a tool call but cannot be read is reported with its length and the
     * class of the problem only, never with its text, which may hold personal data.
     */
    public function test_unparseable_tool_call_is_reported_without_its_text(): void {
        $this->ai->enqueue_text('TOOL_CALL: lookup PRIVATE-ANSWER-MARKER of the student');

        $this->say('Find the student');

        $messages = array_map(static fn($debug): string => (string) $debug->message, $this->getDebuggingMessages());
        $this->resetDebugging();
        $reported = array_values(array_filter($messages, static fn(string $m): bool => str_contains($m, 'unparseable')));
        $this->assertCount(1, $reported);
        $this->assertStringNotContainsString('PRIVATE-ANSWER-MARKER', $reported[0]);
        $this->assertStringContainsString('length=', $reported[0]);
    }

    /**
     * JEDOMI404-SEC-016: a fatal error of the webhook is logged with its type, file name and line only, never with its
     * message or the full path of the file.
     */
    public function test_fatal_error_is_logged_without_its_message_or_folder(): void {
        $line = webhook_handler::fatal_log_line(['type' => E_ERROR, 'message' => 'Allowed memory of PRIVATE-MARKER',
            'file' => '/var/www/html/local/jedomi/classes/telegram/webhook_handler.php', 'line' => 42]);

        $this->assertSame('FATAL: type=1 in webhook_handler.php:42', $line);
    }
}
