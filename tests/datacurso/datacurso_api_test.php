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

namespace local_jedomi\datacurso;

use local_jedomi\ai\custom_endpoint;
use local_jedomi\ai\fake_curl;
use local_jedomi\local\secret_store;
use local_jedomi\plugin_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_curl.php');

/**
 * Tests for the Datacurso AI services client, with a transport double.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\datacurso\datacurso_api_base
 * @covers     \local_jedomi\datacurso\ai_services_api
 * @covers     \local_jedomi\datacurso\upgrade_required_response
 * @covers     \local_jedomi\datacurso\transport_policy
 * @covers     \local_jedomi\ai\provider_api
 */
final class datacurso_api_test extends \advanced_testcase {
    /** @var fake_curl Transport double. */
    private fake_curl $curl;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->curl = new fake_curl();
        datacurso_api_base::set_transport_for_testing(fn(): \curl => $this->curl);
        plugin_state::set_enabled(true);
        secret_store::set(license::SETTING, 'lic-secret-123');
        // The region of the license is known, so no request asks the shop for it.
        license_region::remember(false, license::fingerprint());
    }

    #[\Override]
    protected function tearDown(): void {
        datacurso_api_base::set_transport_for_testing(null);
        custom_endpoint::set_resolver_for_testing(null);
        parent::tearDown();
    }

    /**
     * The license key travels in the License-Key header, the user as a pseudonym, and the request goes to the host of the
     * region of the license.
     */
    public function test_request_sends_the_license_header_and_a_pseudonym_of_the_user(): void {
        global $CFG;
        $this->curl->enqueue('{"choices":[]}');

        $result = (new ai_services_api())->request('POST', '/jedomi/v1/chat/completions', ['userid' => 7, 'model' => 'm']);

        $this->assertSame(['choices' => []], $result);
        $call = $this->curl->calls[0];
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/chat/completions', $call['url']);
        $this->assertContains('License-Key: lic-secret-123', $call['options']['CURLOPT_HTTPHEADER']);
        $this->assertContains('Content-Type: application/json', $call['options']['CURLOPT_HTTPHEADER']);
        $body = $this->curl->last_body();
        $this->assertSame('m', $body['model']);
        $this->assertNotSame('7', $body['userid']);
        $this->assertTrue(outbound_privacy::is_pseudonym($body['userid']));
        $this->assertSame(outbound_privacy::pseudonymise_userid(7), $body['userid']);
        $this->assertSame($CFG->wwwroot, $body['site_url']);
        $this->assertSame(datacurso_api_base::get_site_uuid(), $body['site_id']);
        $this->assertArrayHasKey('lang', $body);
        $this->assertArrayHasKey('timezone', $body);
    }

    /**
     * A license of the European region goes to the European host.
     */
    public function test_european_license_uses_the_european_host(): void {
        license_region::remember(true, license::fingerprint());
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/jedomi/v1/chat/completions');

        $this->assertSame('https://eu.plugins-ai.datacurso.com/jedomi/v1/chat/completions', $this->curl->calls[0]['url']);
    }

    /**
     * The transport is strict: certificates verified, no redirect followed, and a total timeout.
     */
    public function test_transport_options_are_strict(): void {
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/x');

        $options = $this->curl->calls[0]['options'];
        $this->assertTrue($options['CURLOPT_SSL_VERIFYPEER']);
        $this->assertSame(2, $options['CURLOPT_SSL_VERIFYHOST']);
        $this->assertFalse($options['CURLOPT_FOLLOWLOCATION']);
        $this->assertSame(transport_policy::AI_SERVICES_TIMEOUT, $options['CURLOPT_TIMEOUT']);
    }

    /**
     * Only HTTPS is allowed: nothing is sent to an http address, unless config.php allows it for development.
     */
    public function test_only_https_is_allowed(): void {
        global $CFG;
        $api = new ai_services_api('lic-secret-123', 'http://plugins.example.com');

        try {
            $api->request('POST', '/x');
            $this->fail('An http address must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_insecuretransport', $e->errorcode);
            $this->assertSame('local_jedomi', $e->module);
        }
        $this->assertDebuggingCalled();
        $this->assertCount(0, $this->curl->calls);

        $CFG->local_jedomi_allow_insecure_transport = true;
        $this->curl->enqueue('{}');
        $api->request('POST', '/x');
        $this->assertSame('http://plugins.example.com/x', $this->curl->calls[0]['url']);
    }

    /**
     * Without a license key nothing is sent.
     */
    public function test_an_empty_license_key_sends_nothing(): void {
        $api = new ai_services_api('');

        try {
            $api->request('POST', '/x');
            $this->fail('A request without a license key must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_invalidlicense', $e->errorcode);
        }
        $this->assertCount(0, $this->curl->calls);
    }

    /**
     * While Jedomi is disabled nothing is sent.
     */
    public function test_a_disabled_plugin_sends_nothing(): void {
        plugin_state::set_enabled(false);

        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('A request while Jedomi is disabled must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_plugindisabled', $e->errorcode);
        }
        $this->assertCount(0, $this->curl->calls);
    }

    /**
     * Error answers of the service.
     *
     * @return array
     */
    public static function error_answer_provider(): array {
        return [
            'tokens' => [403, '{"detail":"tokens_not_sufficient"}', 'datacurso_error_notokens'],
            'license' => [403, '{"detail":"license_not_allowed"}', 'datacurso_error_licensenotallowed'],
            'site' => [403, '{"detail":"site_not_allowed"}', 'datacurso_error_sitenotallowed'],
            'subscription' => [403, '{"detail":"subscription_inactive"}', 'datacurso_error_subscription'],
            'unknown 403' => [403, '{"detail":"other"}', 'datacurso_error_forbidden'],
            'unreadable 403' => [403, 'nope', 'datacurso_error_forbidden'],
            'rate limit' => [403, '{"detail":"rate_limit_exceeded"}', 'datacurso_error_ratelimit'],
            'update without data' => [426, '{"detail":{"error_code":"OTHER"}}', 'datacurso_error_versionrequired'],
            'update unreadable' => [426, 'nope', 'datacurso_error_versionrequired'],
            'update required' => [
                426,
                '{"detail":{"error_code":"PLUGIN_UPDATE_REQUIRED","plugin":"local_jedomi","version":"1.0","minimum":"2.0"}}',
                'datacurso_error_updaterequired',
            ],
            'quota' => [402, '{"detail":"jedomi_quota_exceeded"}', 'datacurso_error_http'],
            'bad request' => [400, '{"detail":"x"}', 'datacurso_error_http'],
            'server error' => [500, '{"detail":"internal secret"}', 'datacurso_error_http'],
            'redirect' => [302, '{"a":1}', 'datacurso_error_http'],
        ];
    }

    /**
     * Each error answer of the server becomes its own exception, with the status when it is an HTTP error.
     *
     * @dataProvider error_answer_provider
     * @param int $status HTTP status.
     * @param string $body Body of the answer.
     * @param string $errorcode Expected error code.
     */
    public function test_error_answers_are_mapped(int $status, string $body, string $errorcode): void {
        $this->curl->enqueue($body, $status);

        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('The error answer must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            $this->assertSame('local_jedomi', $e->module);
            if ($errorcode === 'datacurso_error_http') {
                $this->assertSame($status, (int) $e->a);
            }
            $this->assertStringNotContainsString('internal secret', $e->getMessage());
        }
        // The detail of the refusal is for developers only (the rate limit answer has none).
        $this->resetDebugging();
    }

    /**
     * The 426 answer tells the plugin, the release and the minimum, cleaned.
     */
    public function test_update_required_carries_the_minimum_version(): void {
        $this->curl->enqueue(
            '{"detail":{"error_code":"PLUGIN_UPDATE_REQUIRED","plugin":"local_jedomi","version":"1.0","minimum":"<b>2.0</b>"}}',
            426
        );

        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('The 426 answer must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('local_jedomi', $e->a->plugin);
            $this->assertSame('1.0', $e->a->version);
            $this->assertSame('2.0', $e->a->minimum);
        }
        $this->assertDebuggingCalled();
    }

    /**
     * The rate limit answer tells when to try again.
     */
    public function test_rate_limit_tells_when_to_retry(): void {
        $this->curl->enqueue('{"detail":"rate_limit_exceeded","reset_at":' . (time() + 600) . '}', 403);

        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('The rate limit must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_ratelimit', $e->errorcode);
            $this->assertNotSame('', $e->a);
        }
    }

    /**
     * A transport error keeps only the cURL error number; an empty answer and a body that is not JSON are errors.
     */
    public function test_transport_errors_empty_answers_and_invalid_json(): void {
        $this->curl->enqueue('', 0, 'Could not resolve host: secret.example.com', 6);
        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('A transport error must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_curl', $e->errorcode);
            $this->assertSame(6, $e->a);
            $this->assertStringNotContainsString('secret.example.com', $e->getMessage());
        }

        $this->curl->enqueue('', 200);
        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('An empty answer must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_emptyresponse', $e->errorcode);
        }

        $this->curl->enqueue('not json', 200);
        try {
            (new ai_services_api())->request('POST', '/x');
            $this->fail('A body that is not JSON must raise an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_json', $e->errorcode);
        }
        $this->assertDebuggingCalledCount(3);
    }

    /**
     * A route that answers audio returns the body byte for byte.
     */
    public function test_request_raw_returns_the_body_unchanged(): void {
        $audio = "ID3\x00\x01\xff\xfe binary";
        $this->curl->enqueue($audio);

        $this->assertSame($audio, (new ai_services_api())->request_raw('POST', '/jedomi/v1/audio/speech', ['input' => 'hi']));
        $this->assertSame('hi', $this->curl->last_body()['input']);
    }

    /**
     * A file is sent as multipart with the license header and the pseudonymised user.
     */
    public function test_upload_sends_a_multipart_file(): void {
        $path = make_request_directory() . '/a.txt';
        file_put_contents($path, 'hello');
        $this->curl->enqueue('{"text":"hello"}');

        $result = (new ai_services_api())->upload_path('/jedomi/v1/files/extract', $path, 'a.txt', 'text/plain', ['x' => 'y']);

        $this->assertSame(['text' => 'hello'], $result);
        $call = $this->curl->calls[0];
        $this->assertContains('License-Key: lic-secret-123', $call['options']['CURLOPT_HTTPHEADER']);
        $this->assertNotContains('Content-Type: application/json', $call['options']['CURLOPT_HTTPHEADER']);
        $this->assertInstanceOf(\CURLFile::class, $call['params']['file']);
        $this->assertSame('y', $call['params']['x']);
        $this->assertTrue(outbound_privacy::is_pseudonym($call['params']['userid']));
    }

    /**
     * The region of a license the site has not resolved is asked of the shop, once, and kept.
     */
    public function test_the_region_is_resolved_from_the_shop_and_kept(): void {
        license_region::forget();
        $this->curl->enqueue('{"status":"success","saldo_actual":5,"is_for_eu":true}');
        $this->curl->enqueue('{"ok":1}');
        $this->curl->enqueue('{"ok":2}');

        (new ai_services_api())->request('POST', '/x');
        (new ai_services_api())->request('POST', '/x');

        $this->assertStringStartsWith('https://shop.datacurso.com/', $this->curl->calls[0]['url']);
        $this->assertContains('License-Key: lic-secret-123', $this->curl->calls[0]['options']['CURLOPT_HTTPHEADER']);
        $this->assertSame('https://eu.plugins-ai.datacurso.com/x', $this->curl->calls[1]['url']);
        $this->assertSame('https://eu.plugins-ai.datacurso.com/x', $this->curl->calls[2]['url']);
        $this->assertCount(3, $this->curl->calls, 'The shop is asked once');
    }

    /**
     * Without a known region and without the shop, the failure is raised instead of guessing a region.
     */
    public function test_an_unknown_region_with_the_shop_down_raises(): void {
        license_region::forget();
        $this->curl->enqueue('', 503);

        try {
            new ai_services_api();
            $this->fail('An unknown region must not be guessed');
        } catch (\moodle_exception $e) {
            $this->assertSame('datacurso_error_http', $e->errorcode);
        }
        $this->assertDebuggingCalled();
    }

    /**
     * A known region is kept while the shop is down, even after it is stale.
     */
    public function test_a_known_stale_region_is_kept_when_the_shop_is_down(): void {
        license_region::remember(true, license::fingerprint());
        set_config(license_region::CHECKED, (string) (time() - license_region::TTL - 10), 'local_jedomi');
        $this->curl->enqueue('', 503);
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/x');

        $this->assertSame('https://eu.plugins-ai.datacurso.com/x', $this->curl->calls[1]['url']);
        // The shop failure and the region kept, both for developers.
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * A new license makes the region be resolved again.
     */
    public function test_a_new_license_forgets_the_region(): void {
        secret_store::set(license::SETTING, 'another-key');
        $this->curl->enqueue('{"status":"success","is_for_eu":false}');
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/x');

        $this->assertStringStartsWith('https://shop.datacurso.com/', $this->curl->calls[0]['url']);
        $this->assertContains('License-Key: another-key', $this->curl->calls[0]['options']['CURLOPT_HTTPHEADER']);
    }

    /**
     * Use the transport double and record the ignoresecurity flag each transport is created with.
     *
     * @return \ArrayObject Flags, in creation order.
     */
    private function record_ignoresecurity(): \ArrayObject {
        $flags = new \ArrayObject();
        datacurso_api_base::set_transport_for_testing(function (bool $ignoresecurity = false) use ($flags): \curl {
            $flags[] = $ignoresecurity;
            return $this->curl;
        });
        // Names resolve without DNS: the Docker host to a private address, every other name to a public one.
        custom_endpoint::set_resolver_for_testing(
            fn(string $host): array => $host === 'host.docker.internal' ? ['172.17.0.1'] : ['203.0.113.10']
        );
        return $flags;
    }

    /**
     * Data for {@see test_a_local_development_url_skips_the_curl_security_pinned_to_its_address}.
     *
     * @return array
     */
    public static function local_development_url_provider(): array {
        return [
            'docker host name' => ['http://host.docker.internal:8002', 'host.docker.internal:8002:172.17.0.1'],
            'loopback address' => ['http://127.0.0.1:8002', '127.0.0.1:8002:127.0.0.1'],
        ];
    }

    /**
     * With plain HTTP allowed in config.php, a development URL on a local host skips the cURL security of the site (which
     * blocks private networks and ports other than 80 and 443), and the request is pinned to the address checked.
     *
     * @dataProvider local_development_url_provider
     * @param string $baseurl Development URL.
     * @param string $pin Expected CURLOPT_RESOLVE entry.
     */
    public function test_a_local_development_url_skips_the_curl_security_pinned_to_its_address(
        string $baseurl,
        string $pin
    ): void {
        global $CFG;
        $CFG->local_jedomi_allow_insecure_transport = true;
        set_config(ai_services_api::DEV_URL_SETTING, $baseurl, 'local_jedomi');
        $flags = $this->record_ignoresecurity();
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/jedomi/v1/chat/completions');

        $this->assertSame([true], $flags->getArrayCopy());
        $this->assertSame($baseurl . '/jedomi/v1/chat/completions', $this->curl->calls[0]['url']);
        $this->assertSame([$pin], $this->curl->calls[0]['options']['CURLOPT_RESOLVE']);
        $this->assertFalse($this->curl->calls[0]['options']['CURLOPT_FOLLOWLOCATION']);
    }

    /**
     * The client of the web chat (with its heartbeat) skips the cURL security of the site on a local development URL too.
     */
    public function test_the_chat_client_skips_the_curl_security_on_a_local_development_url(): void {
        global $CFG;
        $CFG->local_jedomi_allow_insecure_transport = true;
        set_config(ai_services_api::DEV_URL_SETTING, 'http://host.docker.internal:8002', 'local_jedomi');
        $flags = $this->record_ignoresecurity();
        $this->curl->enqueue('{}');

        (new \local_jedomi\ai\provider_api(60))->request('POST', '/jedomi/v1/chat/completions');

        $this->assertSame([true], $flags->getArrayCopy());
        $this->assertSame(['host.docker.internal:8002:172.17.0.1'], $this->curl->calls[0]['options']['CURLOPT_RESOLVE']);
    }

    /**
     * Data for {@see test_the_curl_security_is_kept_unless_a_local_url_is_allowed_by_config}.
     *
     * @return array
     */
    public static function curl_security_kept_provider(): array {
        return [
            'production URL, flag on' => [true, null],
            'local https URL, flag off' => [false, 'https://127.0.0.1:8002'],
            'public http URL, flag on' => [true, 'http://plugins.example.com:8002'],
        ];
    }

    /**
     * The cURL security of the site stays on for the production URL, without the config.php flag, and for a host that is
     * not local.
     *
     * @dataProvider curl_security_kept_provider
     * @param bool $allowinsecure Value of $CFG->local_jedomi_allow_insecure_transport.
     * @param string|null $devurl Development URL; null for production.
     */
    public function test_the_curl_security_is_kept_unless_a_local_url_is_allowed_by_config(
        bool $allowinsecure,
        ?string $devurl
    ): void {
        global $CFG;
        $CFG->local_jedomi_allow_insecure_transport = $allowinsecure;
        if ($devurl !== null) {
            set_config(ai_services_api::DEV_URL_SETTING, $devurl, 'local_jedomi');
        }
        $flags = $this->record_ignoresecurity();
        $this->curl->enqueue('{}');

        (new ai_services_api())->request('POST', '/x');

        $this->assertSame([false], $flags->getArrayCopy());
        $this->assertArrayNotHasKey('CURLOPT_RESOLVE', $this->curl->calls[0]['options']);
    }
}
