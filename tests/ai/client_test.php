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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_curl.php');

/**
 * Tests for the Jedomi AI client over the custom service.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\client
 */
final class client_test extends \advanced_testcase {
    /** @var fake_curl Transport double of the custom service. */
    private fake_curl $curl;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
        $this->curl = new fake_curl();
        custom_api::set_curl_factory_for_testing(fn(bool $bypass): \curl => $this->curl);
        set_config('ai_service', ai_service::CUSTOM, 'local_jedomi');
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-test', 'local_jedomi');
        set_config('custom_model', 'chat-model', 'local_jedomi');
        set_config('custom_max_tokens', '2048', 'local_jedomi');
    }

    #[\Override]
    protected function tearDown(): void {
        custom_api::set_curl_factory_for_testing(null);
        parent::tearDown();
    }

    /**
     * Answer body in OpenAI chat completion format.
     *
     * @param array $message Assistant message.
     * @param string $finish Finish reason.
     * @return string
     */
    private function answer(array $message, string $finish = 'stop'): string {
        return json_encode(['choices' => [['message' => $message, 'finish_reason' => $finish]]]);
    }

    /**
     * The client takes an optional factory of the custom service and one of the Datacurso client, and nothing else.
     */
    public function test_client_takes_the_custom_and_the_datacurso_factories(): void {
        $constructor = new \ReflectionMethod(client::class, '__construct');
        $names = array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $constructor->getParameters());

        $this->assertSame(['customfactory', 'apifactory'], $names);
        $this->assertTrue($constructor->getParameters()[0]->allowsNull());
        $this->assertTrue($constructor->getParameters()[1]->allowsNull());
        $this->assertSame('/jedomi/v1/chat/completions', client::PATH);
    }

    /**
     * With the Datacurso service, the call goes through the Datacurso client to the Jedomi chat route, with the model of the
     * service and the user, and never to the custom service.
     */
    public function test_complete_uses_the_datacurso_service_when_chosen(): void {
        set_config('ai_service', ai_service::DATACURSO, 'local_jedomi');
        $api = new class (30) extends provider_api {
            /** @var array|null Request received. */
            public ?array $seen = null;

            public function __construct(int $timeout) {
                // No region lookup or license in the double.
            }

            #[\Override]
            public function request(string $method, string $path, array $body = []): ?array {
                $this->seen = [$method, $path, $body];
                return ['choices' => [['message' => ['role' => 'assistant', 'content' => 'from datacurso'], 'finish_reason' => 'stop']]];
            }
        };
        $built = [];
        $client = new client(
            function (): custom_api {
                $this->fail('The custom service must not be used');
            },
            function (int $timeout) use ($api, &$built): provider_api {
                $built[] = $timeout;
                return $api;
            }
        );

        $result = $client->complete([['role' => 'user', 'content' => 'Hi']], 9, [], 45);

        $this->assertSame('from datacurso', $result['content']);
        $this->assertSame([45], $built);
        [$method, $path, $body] = $api->seen;
        $this->assertSame('POST', $method);
        $this->assertSame('/jedomi/v1/chat/completions', $path);
        $this->assertSame(model_settings::DATACURSO_MODEL, $body['model']);
        $this->assertSame(9, $body['userid']);
        $this->assertFalse($body['stream']);
    }

    /**
     * ACL-S1: a factory given to the constructor builds the custom service client.
     */
    public function test_constructor_factory_builds_the_custom_client(): void {
        $built = 0;
        $client = new client(function () use (&$built): custom_api {
            $built++;
            return custom_api::from_settings();
        });
        $this->curl->enqueue($this->answer(['role' => 'assistant', 'content' => 'ok']));

        $client->complete([['role' => 'user', 'content' => 'x']], 2);

        $this->assertSame(1, $built);
    }

    /**
     * MDL-INT-005: every channel uses the configured chat model and maximum tokens.
     * M1: the request goes to the custom chat route with the configured model, stream off and max_tokens; the Moodle
     * user never leaves the site.
     */
    public function test_complete_sends_the_custom_model_and_tokens_without_the_user(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->curl->enqueue($this->answer(['role' => 'assistant', 'content' => 'Hello there']));

        $result = (new client())->complete([['role' => 'user', 'content' => 'Hi']], (int) $user->id, [], 30);

        $this->assertCount(1, $this->curl->calls);
        $this->assertSame('https://api.example.com/v1/chat/completions', $this->curl->calls[0]['url']);
        $body = $this->curl->last_body();
        $this->assertSame('chat-model', $body['model']);
        $this->assertFalse($body['stream']);
        $this->assertSame(2048, $body['max_tokens']);
        $this->assertSame([['role' => 'user', 'content' => 'Hi']], $body['messages']);
        $this->assertArrayNotHasKey('userid', $body);
        $this->assertArrayNotHasKey('tools', $body);
        $this->assertSame(30, $this->curl->calls[0]['options']['CURLOPT_TIMEOUT']);
        $this->assertSame('Hello there', $result['content']);
        $this->assertSame([], $result['tool_calls']);
    }

    /**
     * M1: tools are sent with automatic choice, and tool calls come back normalised with ids and string arguments.
     * MDL-CTR-002: an answer with tool calls is normalised to a list of calls with name and arguments.
     */
    public function test_complete_sends_tools_and_returns_normalised_tool_calls(): void {
        $tools = [['type' => 'function', 'function' => ['name' => 'search_tables', 'parameters' => ['type' => 'object']]]];
        $this->curl->enqueue($this->answer([
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [
                ['type' => 'function', 'function' => ['name' => 'search_tables', 'arguments' => ['query' => 'user']]],
            ],
        ], 'tool_calls'));

        $result = (new client())->complete([['role' => 'user', 'content' => 'x']], 2, $tools);

        $body = $this->curl->last_body();
        $this->assertSame($tools, $body['tools']);
        $this->assertSame('auto', $body['tool_choice']);
        $this->assertSame(client::DEFAULT_TIMEOUT, $this->curl->calls[0]['options']['CURLOPT_TIMEOUT']);
        $this->assertCount(1, $result['tool_calls']);
        $this->assertNotEmpty($result['tool_calls'][0]['id']);
        $this->assertSame('search_tables', $result['tool_calls'][0]['function']['name']);
        $this->assertSame('{"query":"user"}', $result['tool_calls'][0]['function']['arguments']);
        $this->assertSame('', $result['content']);
    }

    /**
     * M1: the temperature is sent only when given.
     */
    public function test_complete_sends_the_temperature_when_given(): void {
        $this->curl->enqueue($this->answer(['role' => 'assistant', 'content' => 'ok']));
        $this->curl->enqueue($this->answer(['role' => 'assistant', 'content' => 'ok']));

        (new client())->complete([['role' => 'user', 'content' => 'x']], 2, [], null, 0.2);
        (new client())->complete([['role' => 'user', 'content' => 'x']], 2);

        $this->assertSame(0.2, json_decode($this->curl->calls[0]['params'], true)['temperature']);
        $this->assertArrayNotHasKey('temperature', json_decode($this->curl->calls[1]['params'], true));
    }

    /**
     * M1: an error of the custom service surfaces as its exception so callers can translate it, without the key.
     * MDL-CTR-002: service errors are propagated with their type so they can be translated for the user.
     */
    public function test_complete_propagates_custom_service_errors(): void {
        $this->curl->enqueue('{"error":"x"}', 503);

        try {
            (new client())->complete([['role' => 'user', 'content' => 'x']], 2);
            $this->fail('Expected a custom service exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('custom_error_http', $e->errorcode);
            $this->assertSame('local_jedomi', $e->module);
            $this->assertSame(503, $e->a);
        }
    }

    /**
     * M1: an answer without choices is an error, not an empty reply.
     * MDL-CTR-002: an answer without choices is rejected as an invalid answer.
     */
    public function test_complete_rejects_answer_without_choices(): void {
        $this->curl->enqueue('{"object":"chat.completion"}');

        $this->expectException(\moodle_exception::class);
        (new client())->complete([['role' => 'user', 'content' => 'x']], 2);
    }

    /**
     * M1: the log of a call names the custom service and never carries the key.
     */
    public function test_complete_logs_the_custom_service(): void {
        global $CFG;
        @unlink($CFG->dataroot . '/local/jedomi/jedomi.log');
        $this->curl->enqueue($this->answer(['role' => 'assistant', 'content' => 'ok']));

        (new client())->complete([['role' => 'user', 'content' => 'x']], 2);

        $log = (string) file_get_contents($CFG->dataroot . '/local/jedomi/jedomi.log');
        $this->assertStringContainsString('"service":"custom"', $log);
        $this->assertStringNotContainsString('sk-test', $log);
    }
}
