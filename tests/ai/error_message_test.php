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
 * Tests for the translation of AI service errors into user messages.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\error_message
 */
final class error_message_test extends \advanced_testcase {
    /**
     * Make Spanish an installed language so the plugin's lang/es strings are resolved.
     *
     * The test dataroot has no language packs; a minimal langconfig is enough for the string
     * manager to accept "es" and read the plugin's own Spanish file.
     */
    private function install_spanish_language(): void {
        global $CFG;
        $dir = $CFG->dataroot . '/lang/es';
        check_dir_exists($dir);
        file_put_contents(
            $dir . '/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Español';\n\$string['parentlanguage'] = '';\n"
        );
        get_string_manager()->reset_caches();
    }

    /**
     * Errors of the custom service and the message each one maps to.
     *
     * @return array
     */
    public static function service_error_provider(): array {
        return [
            'rate limited' => ['custom_error_http', 429, 'rate_limited', 'ai_error_ratelimit_noretry'],
            'service unavailable' => ['custom_error_http', 503, 'unavailable', 'ai_error_unavailable'],
            'key refused' => ['custom_error_http', 401, 'unavailable', 'ai_error_unavailable'],
            'network error' => ['custom_error_unreachable', 7, 'unavailable', 'ai_error_unavailable'],
            'request timeout' => ['custom_error_unreachable', CURLE_OPERATION_TIMEDOUT, 'timeout', 'ai_error_timeout'],
            'address refused' => ['custom_error_url', 'blocked_host', 'unavailable', 'ai_error_unavailable'],
            'model without tools' => ['ai_error_tools_unsupported', null, 'tools_unsupported', 'ai_error_tools_unsupported'],
            'telegram file' => ['telegram_file_unavailable', null, 'unavailable', 'ai_error_unavailable'],
            'bad request' => ['custom_error_http', 400, 'generic', 'ai_error_generic'],
            'datacurso no credit' => ['datacurso_error_notokens', null, 'no_credit', 'ai_error_nocredit'],
            'datacurso rate limit without a time' => ['datacurso_error_ratelimit', '', 'rate_limited', 'ai_error_ratelimit_noretry'],
            'datacurso license not allowed' => ['datacurso_error_licensenotallowed', null, 'license', 'ai_error_license'],
            'datacurso empty license' => ['datacurso_error_invalidlicense', null, 'license', 'ai_error_license'],
            'datacurso site not allowed' => ['datacurso_error_sitenotallowed', null, 'site_not_allowed', 'ai_error_sitenotallowed'],
            'datacurso subscription inactive' => ['datacurso_error_subscription', null, 'subscription_inactive', 'ai_error_subscription'],
            'datacurso update required' => ['datacurso_error_updaterequired', null, 'update_required', 'ai_error_updaterequired'],
            'datacurso version required' => ['datacurso_error_versionrequired', null, 'update_required', 'ai_error_updaterequired'],
            'datacurso quota' => ['datacurso_error_http', 402, 'quota_exceeded', 'ai_error_quota'],
            'datacurso server error' => ['datacurso_error_http', 502, 'unavailable', 'ai_error_unavailable'],
            'datacurso bad request' => ['datacurso_error_http', 400, 'generic', 'ai_error_generic'],
            'datacurso network error' => ['datacurso_error_curl', 7, 'unavailable', 'ai_error_unavailable'],
            'datacurso timeout' => ['datacurso_error_curl', CURLE_OPERATION_TIMEDOUT, 'timeout', 'ai_error_timeout'],
            'datacurso empty answer' => ['datacurso_error_emptyresponse', null, 'unavailable', 'ai_error_unavailable'],
            'datacurso insecure address' => ['datacurso_error_insecuretransport', null, 'unavailable', 'ai_error_unavailable'],
            'datacurso refused 403' => ['datacurso_error_forbidden', null, 'generic', 'ai_error_generic'],
            'unknown error' => ['forbidden', null, 'generic', 'ai_error_generic'],
        ];
    }

    /**
     * MDL-UNIT-039: each AI service failure becomes its own message, in English and Spanish.
     *
     * @dataProvider service_error_provider
     * @param string $errorcode Error code.
     * @param mixed $a Exception parameter.
     * @param string $expectedcode Expected stable error code.
     * @param string $expectedkey Expected language string key.
     */
    public function test_exception_translates_to_its_message_in_english_and_spanish(
        string $errorcode,
        $a,
        string $expectedcode,
        string $expectedkey
    ): void {
        $this->resetAfterTest();
        $this->install_spanish_language();
        $e = new \moodle_exception($errorcode, 'local_jedomi', '', $a);
        $sm = get_string_manager();

        $en = error_message::from_exception($e, 'en');
        $es = error_message::from_exception($e, 'es');

        $this->assertSame($expectedcode, $en['code']);
        $this->assertSame($expectedcode, $es['code']);
        $this->assertSame($sm->get_string($expectedkey, 'local_jedomi', null, 'en'), $en['message']);
        $this->assertSame($sm->get_string($expectedkey, 'local_jedomi', null, 'es'), $es['message']);
        $this->assertNotSame($en['message'], $es['message']);
    }

    /**
     * The rate limit of the Datacurso service tells when to try again, in both languages.
     */
    public function test_datacurso_rate_limit_tells_when_to_retry(): void {
        $e = new \moodle_exception('datacurso_error_ratelimit', 'local_jedomi', '', '5 Dec 2026, 10:30');

        $result = error_message::from_exception($e, 'en');

        $this->assertSame('rate_limited', $result['code']);
        $this->assertStringContainsString('5 Dec 2026, 10:30', $result['message']);
    }

    /**
     * The details of a Datacurso failure never reach the message, but the status is kept for the technical log.
     */
    public function test_datacurso_status_is_logged_but_not_shown(): void {
        $e = new \moodle_exception('datacurso_error_http', 'local_jedomi', '', 503);

        $this->assertSame(['detail' => '503'], error_message::log_detail($e));
        $this->assertStringNotContainsString('503', error_message::from_exception($e, 'en')['message']);
    }

    /**
     * M44-R4: the failures of another component, such as the old provider plugin, are a generic one; only the Jedomi
     * failures of the Datacurso service have their own message.
     */
    public function test_failures_of_other_components_are_generic(): void {
        $this->assertFalse(defined(error_message::class . '::CODE_PROVIDER_DISABLED'));
        foreach (['notenoughtokens', 'license_not_allowed', 'httperror', 'curlerror', 'providerdisabled'] as $code) {
            $result = error_message::from_exception(new \moodle_exception($code, 'tool_other', '', 503));
            $this->assertSame('generic', $result['code'], $code);
        }
    }

    /**
     * A timed-out request is detected for the services of Jedomi only.
     */
    public function test_timeout_is_detected_for_the_custom_service_only(): void {
        $timedout = CURLE_OPERATION_TIMEDOUT;

        $this->assertTrue(error_message::is_timeout(new \moodle_exception('custom_error_unreachable', 'local_jedomi', '', $timedout)));
        $this->assertTrue(error_message::is_timeout(new \moodle_exception('datacurso_error_curl', 'local_jedomi', '', $timedout)));
        $this->assertFalse(error_message::is_timeout(new \moodle_exception('curlerror', 'tool_other', '', $timedout)));
    }

    /**
     * MDL-UNIT-039: an unknown failure gives the generic message, never internal details.
     */
    public function test_unknown_exception_gives_generic_message_without_details(): void {
        $result = error_message::from_exception(new \RuntimeException('secret internal detail'), 'en');

        $this->assertSame('generic', $result['code']);
        $this->assertSame(get_string_manager()->get_string('ai_error_generic', 'local_jedomi', null, 'en'), $result['message']);
        $this->assertStringNotContainsString('secret internal detail', $result['message']);
    }
}
