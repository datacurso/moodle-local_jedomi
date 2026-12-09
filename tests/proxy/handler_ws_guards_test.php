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
use local_jedomi\fixtures\fake_plugin_tool;
use local_jedomi\fixtures\fake_tool_plugin;
use local_jedomi\local\plugin_tool_retry;
use local_jedomi\local\plugin_tools;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/ws/fake_data_ws.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/plugin_tools/fake_tool_plugin.php');

/**
 * 3447: the protections that every data tool gets in the web chat, whatever plugin it comes from: the size limit and the
 * retry of data still being prepared for the web services, and the check of the figures of the answer against the
 * data tools of the question (web services and plugin tools).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\ai\figure_check
 */
final class handler_ws_guards_test extends \advanced_testcase {
    /** @var string Web service function the fixture takes the place of (declared as reading). */
    private const FUNCTION = 'core_webservice_get_site_info';

    /** @var int[] Seconds asked to each wait. */
    private array $waits = [];

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        fake_data_ws::reset();
        fake_tool_plugin::reset();
        $this->waits = [];
        // The function runs the fixture: Moodle takes the type (read) from the declaration of the name.
        $DB->update_record('external_functions', (object) [
            'id' => $DB->get_field('external_functions', 'id', ['name' => self::FUNCTION], MUST_EXIST),
            'classname' => fake_data_ws::class,
            'methodname' => 'fake_execute',
            'classpath' => null,
        ]);
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'fake_toolplugin' => __DIR__ . '/../fixtures/plugin_tools/hooks.php',
        ]));
        plugin_tool_retry::set_sleeper_for_testing(function (int $seconds): void {
            $this->waits[] = $seconds;
        });
        $this->setAdminUser();
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        plugin_tool_retry::set_sleeper_for_testing(null);
        fake_data_ws::reset();
        fake_tool_plugin::reset();
        parent::tearDown();
    }

    /**
     * Answer of the scripted function as the model gets it from ws_execute.
     *
     * @return array Decoded {"result": "..."} or the error.
     */
    private function ws_execute(): array {
        $args = ['wsname' => self::FUNCTION, 'params' => '{}'];
        return json_decode(handler::run_tool('ws_execute', $args, 'admin'), true);
    }

    /**
     * Run the chat of the administrator and return the text streamed to the browser.
     *
     * @param fake_ai_client $fake AI client double with its answers queued.
     * @return string
     */
    private function ask(fake_ai_client $fake): string {
        client::set_instance_for_testing($fake);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run(
                [['role' => 'user', 'content' => 'Reach of the quiz?']],
                'admin',
                (int) get_admin()->id,
                null,
                \context_system::instance()
            );
        } finally {
            ob_end_flush();
        }
        $text = '';
        foreach (explode("\n", $captured) as $line) {
            if (str_starts_with($line, 'data: ') && substr($line, 6) !== '[DONE]') {
                $event = json_decode(substr($line, 6), true);
                $text .= $event['choices'][0]['delta']['content'] ?? '';
            }
        }
        return $text;
    }

    /**
     * A tool call of the model to the scripted web service.
     *
     * @return array
     */
    private function ws_call(): array {
        return ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'ws_execute',
            'arguments' => json_encode(['wsname' => self::FUNCTION, 'params' => '{}'])]];
    }

    /**
     * An answer within the limit is wrapped as before.
     */
    public function test_ws_execute_wraps_an_answer_within_the_limit(): void {
        fake_data_ws::$answers = [['payload' => 'ok']];

        $answer = $this->ws_execute();

        $this->assertSame('ok', json_decode($answer['result'], true)['payload']);
    }

    /**
     * An answer over the limit of the plugin tools never reaches the AI service: it gets the same controlled error.
     */
    public function test_ws_execute_refuses_an_answer_over_the_limit(): void {
        fake_data_ws::$answers = [['payload' => str_repeat('x', plugin_tools::MAX_RESULT_BYTES + 10)]];

        $answer = $this->ws_execute();

        $this->assertSame(['error' => 'tool_result_too_large', 'tool' => 'ws_execute'], $answer);
        $this->assertDebuggingCalled();
    }

    /**
     * A web service that answers meta.pending is asked again like a plugin tool, and the ready answer is given.
     */
    public function test_ws_execute_asks_again_while_the_data_is_being_prepared(): void {
        fake_data_ws::$answers = [['meta' => ['pending' => true], 'payload' => 'wait'], ['meta' => ['pending' => false],
            'payload' => 'ready']];

        $answer = $this->ws_execute();

        $this->assertSame('ready', json_decode($answer['result'], true)['payload']);
        $this->assertSame(2, fake_data_ws::$runs);
        $this->assertSame([plugin_tool_retry::WAIT_SECONDS], $this->waits);
    }

    /**
     * A web service that stays pending runs at most MAX_ATTEMPTS times and the last answer is given.
     */
    public function test_ws_execute_stops_asking_again_after_the_last_attempt(): void {
        fake_data_ws::$answers = [['meta' => ['pending' => true], 'payload' => 'wait']];

        $answer = $this->ws_execute();

        $this->assertTrue(json_decode($answer['result'], true)['meta']['pending']);
        $this->assertSame(plugin_tool_retry::MAX_ATTEMPTS, fake_data_ws::$runs);
    }

    /**
     * A function that changes data runs once even when it answers pending (it runs here once the user confirmed it).
     */
    public function test_a_write_function_is_never_run_again_when_it_answers_pending(): void {
        global $DB;
        $DB->update_record('external_functions', (object) [
            'id' => $DB->get_field('external_functions', 'id', ['name' => 'local_jedomi_save_feedback'], MUST_EXIST),
            'classname' => fake_data_ws::class,
            'methodname' => 'fake_execute',
            'classpath' => null,
        ]);
        fake_data_ws::$answers = [['meta' => ['pending' => true], 'payload' => 'wait']];

        handler::run_tool('ws_execute', ['wsname' => 'local_jedomi_save_feedback', 'params' => '{}'], 'admin');

        $this->assertSame(1, fake_data_ws::$runs);
        $this->assertSame([], $this->waits);
    }

    /**
     * A figure the web service of the question gave is shown as it is.
     */
    public function test_figures_from_a_web_service_answer_are_shown(): void {
        fake_data_ws::$answers = [['payload' => 'reach 55 %']];
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->ws_call()]);
        $fake->enqueue_text('The quiz reached 55%.');

        $text = $this->ask($fake);

        $this->assertSame('The quiz reached 55%.', $text);
        $this->assertCount(2, $fake->calls);
    }

    /**
     * A figure that no data tool of the question gave is asked again, and a second one is replaced by a message.
     */
    public function test_figures_no_web_service_gave_are_asked_again_and_then_replaced(): void {
        fake_data_ws::$answers = [['payload' => 'reach 55 %']];
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->ws_call()]);
        $fake->enqueue_text('The quiz reached 40%.');
        $fake->enqueue_text('The quiz reached 40%, really.');

        $text = $this->ask($fake);

        $this->assertStringNotContainsString('40%', $text);
        $this->assertStringContainsString(get_string('error_ungrounded_figures', 'local_jedomi'), $text);
        $retry = end($fake->calls[2]['messages']);
        $this->assertStringContainsString('no data tool gave', $retry['content']);
        $this->assertStringNotContainsStringIgnoringCase('heatmap', $retry['content']);
    }

    /**
     * The check applies to the answer of a plugin tool as well.
     */
    public function test_figures_are_checked_against_plugin_tools_too(): void {
        fake_tool_plugin::$tools = [new fake_plugin_tool('demo_report', answers: [json_encode(['reachpct' => 15])])];
        $call = ['id' => 'p1', 'type' => 'function', 'function' => ['name' => 'demo_report', 'arguments' => '{}']];
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$call]);
        $fake->enqueue_text('Reach of 15%.');
        $this->assertSame('Reach of 15%.', $this->ask($fake));

        $other = new fake_ai_client();
        $other->enqueue_tool_calls([$call]);
        $other->enqueue_text('Reach of 40%.');
        $other->enqueue_text('Reach of 40%, sure.');
        $text = $this->ask($other);

        $this->assertStringNotContainsString('40%', $text);
        $this->assertStringContainsString(get_string('error_ungrounded_figures', 'local_jedomi'), $text);
    }

    /**
     * An answer with figures and no data tool run in the question is not touched: the check follows the data tools.
     */
    public function test_figures_are_not_checked_when_no_data_tool_ran(): void {
        $fake = new fake_ai_client();
        $fake->enqueue_text('The site has 40% of users online.');

        $this->assertSame('The site has 40% of users online.', $this->ask($fake));
    }

    /**
     * When every data answer says nobody had activity, figures in the answer are asked again without them.
     */
    public function test_figures_are_asked_again_when_every_data_answer_has_no_activity(): void {
        fake_data_ws::$answers = [['meta' => ['nodata' => true], 'payload' => 'none']];
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([$this->ws_call()]);
        $fake->enqueue_text('There were 30% of students active.');
        $fake->enqueue_text('Nobody had activity in that period.');

        $text = $this->ask($fake);

        $this->assertSame('Nobody had activity in that period.', $text);
        $retry = end($fake->calls[2]['messages']);
        $this->assertStringContainsString('no student had any activity', $retry['content']);
        $this->assertStringNotContainsStringIgnoringCase('heatmap', $retry['content']);
    }
}
