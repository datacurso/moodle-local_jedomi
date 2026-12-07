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

use local_jedomi\ai\ai_service;
use local_jedomi\ai\client;
use local_jedomi\ai\custom_api;
use local_jedomi\ai\fake_ai_client;
use local_jedomi\ai\fake_curl;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_curl.php');

/**
 * Tests for the end-to-end check run by cli/e2e_check.php.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\e2e_check
 */
final class e2e_check_test extends \advanced_testcase {
    /** @var string[] Lines written by the check. */
    private array $lines = [];

    /** @var array Tool calls received by the tool runner: [name, args]. */
    private array $toolruns = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->lines = [];
        $this->toolruns = [];
        set_config('ai_service', ai_service::CUSTOM, 'local_jedomi');
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-secret-never-printed', 'local_jedomi');
        set_config('custom_model', 'chat-model', 'local_jedomi');
    }

    #[\Override]
    protected function tearDown(): void {
        custom_api::set_curl_factory_for_testing(null);
        parent::tearDown();
    }

    /**
     * Build a check over the given AI client, collecting its output and tool runs.
     *
     * @param \local_jedomi\ai\client $client AI client.
     * @param string|null $toolresult Tool result to return; a list of tables when null.
     * @return e2e_check
     */
    private function make_check(\local_jedomi\ai\client $client, ?string $toolresult = null): e2e_check {
        $runner = function (string $name, array $args) use ($toolresult): string {
            $this->toolruns[] = [$name, $args];
            return $toolresult ?? json_encode(['tables' => [['name' => 'user']]]);
        };
        $writer = function (string $line): void {
            $this->lines[] = $line;
        };
        return new e2e_check($client, $runner, $writer);
    }

    /**
     * An answer of the model asking for the search_tables tool.
     *
     * @return array
     */
    private static function search_tables_call(): array {
        return [[
            'id' => 'call_e2e',
            'type' => 'function',
            'function' => ['name' => 'search_tables', 'arguments' => '{"query":"user"}'],
        ]];
    }

    /**
     * The output line of a step.
     *
     * @param string $step Step label.
     * @return string|null
     */
    private function line_for(string $step): ?string {
        foreach ($this->lines as $line) {
            if (str_contains($line, $step)) {
                return $line;
            }
        }
        return null;
    }

    /**
     * MDL-UNIT-084: a correct conversation completes every step.
     * I7: a conversation with one tool call and a final answer passes every step.
     */
    public function test_successful_conversation_passes_every_step(): void {
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls(self::search_tables_call());
        $fake->enqueue_text('The users are stored in the user table.');
        $admin = get_admin();

        $ok = $this->make_check($fake)->run((int) $admin->id);

        $this->assertTrue($ok);
        foreach (e2e_check::STEPS as $step) {
            $this->assertStringStartsWith('PASS', (string) $this->line_for($step), "Step '{$step}'");
        }
        $this->assertStringContainsString('chat-model', $this->line_for(e2e_check::STEP_MODEL));
        $this->assertSame([['search_tables', ['query' => 'user']]], $this->toolruns);
        $this->assertCount(2, $fake->calls);
        $this->assertSame((int) $admin->id, $fake->calls[0]['userid']);
        $this->assertSame('search_tables', $fake->calls[0]['tools'][0]['function']['name']);
        $second = $fake->calls[1]['messages'];
        $this->assertSame('call_e2e', end($second)['tool_call_id']);
        $this->assertSame('tool', end($second)['role']);
    }

    /**
     * Failures of the AI call and the layer each one is reported in.
     *
     * @return array
     */
    public static function failure_provider(): array {
        return [
            'network' => ['custom_error_unreachable', 7, 'unavailable', 'custom_error_unreachable', e2e_check::LAYER_NETWORK],
            'timeout' => [
                'custom_error_unreachable', CURLE_OPERATION_TIMEDOUT, 'timeout', 'custom_error_unreachable',
                e2e_check::LAYER_NETWORK,
            ],
            'address refused' => ['custom_error_url', 'blocked_host', 'unavailable', 'custom_error_url', e2e_check::LAYER_NETWORK],
            'service unavailable' => ['custom_error_http', 502, 'unavailable', 'custom_error_http HTTP 502', e2e_check::LAYER_AI_SERVICE],
            'key refused' => ['custom_error_http', 401, 'unavailable', 'custom_error_http HTTP 401', e2e_check::LAYER_AI_SERVICE],
            'rate limited' => ['custom_error_http', 429, 'rate_limited', 'custom_error_http HTTP 429', e2e_check::LAYER_AI_SERVICE],
            'invalid model' => ['custom_error_http', 400, 'generic', 'custom_error_http HTTP 400', e2e_check::LAYER_AI_SERVICE],
            'invalid answer' => ['ai_error_invalidanswer', null, 'generic', 'ai_error_invalidanswer', e2e_check::LAYER_AI_SERVICE],
            'model without tools' => [
                'ai_error_tools_unsupported', null, 'tools_unsupported', 'ai_error_tools_unsupported', e2e_check::LAYER_AI_SERVICE,
            ],
        ];
    }

    /**
     * MDL-UNIT-084: a failed request reports the code and the layer of the failure.
     * I7: a failed AI call reports its code, the service error and the layer that returned it.
     *
     * @dataProvider failure_provider
     * @param string $errorcode Error code.
     * @param mixed $a Exception parameter.
     * @param string $code Expected Jedomi error code.
     * @param string $source Expected error source in the output.
     * @param string $layer Expected layer.
     */
    public function test_failed_request_reports_code_and_layer(
        string $errorcode,
        $a,
        string $code,
        string $source,
        string $layer
    ): void {
        $fake = new fake_ai_client();
        $fake->enqueue_exception(new \moodle_exception($errorcode, 'local_jedomi', '', $a));

        $ok = $this->make_check($fake)->run((int) get_admin()->id);

        $this->assertFalse($ok);
        $this->assertStringStartsWith('PASS', (string) $this->line_for(e2e_check::STEP_ENABLED));
        $line = (string) $this->line_for(e2e_check::STEP_REQUEST);
        $this->assertStringStartsWith('FAIL', $line);
        $this->assertStringContainsString('code=' . $code, $line);
        $this->assertStringContainsString('local_jedomi/' . $source, $line);
        $this->assertStringContainsString('layer=' . $layer, $line);
        $this->assertNull($this->line_for(e2e_check::STEP_FINAL));
    }

    /**
     * M44-R4: no provider layer or billing layer exists, and the banner names the service and the model but not its
     * address.
     */
    public function test_no_provider_layers_and_the_banner_hides_the_address(): void {
        $this->assertFalse(defined(e2e_check::class . '::LAYER_PROVIDER'));
        $this->assertFalse(defined(e2e_check::class . '::LAYER_BILLING'));
        $this->assertFalse(defined(e2e_check::class . '::STEP_PROVIDER'));
        $fake = new fake_ai_client();
        $fake->enqueue_exception(new \moodle_exception('custom_error_http', 'local_jedomi', '', 500));

        $this->make_check($fake)->run((int) get_admin()->id);

        $banner = $this->lines[0];
        $this->assertStringContainsString('custom service', $banner);
        $this->assertStringContainsString('chat-model', $banner);
        $this->assertStringNotContainsString('api.example.com', $banner);
        $this->assertStringNotContainsString('region', $banner);
    }

    /**
     * MDL-UNIT-084: an answer without a tool call fails the tool step.
     * I7: an answer without the expected tool call fails the tool step and stops.
     */
    public function test_answer_without_tool_call_fails_the_tool_step(): void {
        $fake = new fake_ai_client();
        $fake->enqueue_text('I will not use any tool.');

        $ok = $this->make_check($fake)->run((int) get_admin()->id);

        $this->assertFalse($ok);
        $this->assertStringStartsWith('PASS', (string) $this->line_for(e2e_check::STEP_REQUEST));
        $line = (string) $this->line_for(e2e_check::STEP_TOOL);
        $this->assertStringStartsWith('FAIL', $line);
        $this->assertStringContainsString('layer=' . e2e_check::LAYER_AI_SERVICE, $line);
        $this->assertSame([], $this->toolruns);
        $this->assertCount(1, $fake->calls);
    }

    /**
     * MDL-UNIT-084: a tool error fails the tool step.
     * I7: a tool that returns an error fails the tool step and stops, without printing the error text.
     */
    public function test_tool_returning_an_error_fails_the_tool_step(): void {
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls(self::search_tables_call());
        $fake->enqueue_text('The users are stored in the user table.');

        $ok = $this->make_check($fake, json_encode(['error' => 'permission_denied']))->run((int) get_admin()->id);

        $this->assertFalse($ok);
        $line = (string) $this->line_for(e2e_check::STEP_TOOL);
        $this->assertStringStartsWith('FAIL', $line);
        $this->assertStringContainsString('code=tool_error', $line);
        $this->assertStringContainsString('layer=' . e2e_check::LAYER_JEDOMI, $line);
        $this->assertStringNotContainsString('permission_denied', $line);
        $this->assertNull($this->line_for(e2e_check::STEP_FINAL));
        $this->assertCount(1, $fake->calls);
    }

    /**
     * MDL-UNIT-084: the output never contains the key or the full answers.
     * I7: through the real client, the output has neither the key of the service nor the answer bodies.
     */
    public function test_output_never_contains_the_key_or_full_answers(): void {
        $longanswer = 'The table is user. ' . str_repeat('FULLBODY', 200);
        $curl = new fake_curl();
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
        custom_api::set_curl_factory_for_testing(fn(bool $bypass): \curl => $curl);
        $curl->enqueue(json_encode(['choices' => [[
            'message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => self::search_tables_call()],
            'finish_reason' => 'tool_calls',
        ]]]));
        $curl->enqueue(json_encode(['choices' => [[
            'message' => ['role' => 'assistant', 'content' => $longanswer],
            'finish_reason' => 'stop',
        ]]]));

        $ok = $this->make_check(new client())->run((int) get_admin()->id);

        $this->assertTrue($ok);
        $this->assertCount(2, $curl->calls);
        $output = implode("\n", $this->lines);
        $this->assertStringNotContainsString('sk-secret-never-printed', $output);
        $this->assertStringNotContainsString($longanswer, $output);
        $this->assertStringNotContainsString(str_repeat('FULLBODY', 20), $output);
    }

    /**
     * MDL-INT-004: with Jedomi disabled the command console and the end-to-end diagnostic say it is not enabled and call no AI.
     */
    public function test_console_and_diagnostic_respect_the_enabled_switch(): void {
        \local_jedomi\plugin_state::set_enabled(false);
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls(self::search_tables_call());
        $fake->enqueue_text('The users are stored in the user table.');

        $ok = $this->make_check($fake)->run((int) get_admin()->id);

        $this->assertFalse($ok);
        $this->assertSame([], $fake->calls, 'No AI call is made while Jedomi is disabled');
        $this->assertSame([], $this->toolruns);
        $line = (string) $this->line_for(e2e_check::STEP_ENABLED);
        $this->assertStringStartsWith('FAIL', $line, 'The first step fails');
        $this->assertStringContainsString('code=plugindisabled', $line);
        $this->assertStringContainsString(\local_jedomi_plugin_disabled_error()['message'], $line);
        $this->assertNull($this->line_for(e2e_check::STEP_REQUEST), 'The check stops at the first step');

        // Enabled again, the check works as usual.
        \local_jedomi\plugin_state::set_enabled(true);
        $this->lines = [];
        $this->assertTrue($this->make_check($fake)->run((int) get_admin()->id));
        $this->assertCount(2, $fake->calls);
    }
}
