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
     * M44-R4: the error codes of a provider are gone: the constants and the classification of its exceptions, so any
     * failure of another component is a generic one.
     */
    public function test_provider_error_codes_are_gone(): void {
        foreach (['CODE_NO_CREDIT', 'CODE_LICENSE', 'CODE_QUOTA_EXCEEDED', 'CODE_PROVIDER_DISABLED'] as $constant) {
            $this->assertFalse(defined(error_message::class . '::' . $constant), $constant);
        }
        foreach (['notenoughtokens', 'license_not_allowed', 'httperror', 'curlerror', 'providerdisabled'] as $code) {
            $result = error_message::from_exception(new \moodle_exception($code, 'tool_other', '', 503));
            $this->assertSame('generic', $result['code'], $code);
        }
    }

    /**
     * A timed-out request is detected for the custom service only.
     */
    public function test_timeout_is_detected_for_the_custom_service_only(): void {
        $timedout = CURLE_OPERATION_TIMEDOUT;

        $this->assertTrue(error_message::is_timeout(new \moodle_exception('custom_error_unreachable', 'local_jedomi', '', $timedout)));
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
