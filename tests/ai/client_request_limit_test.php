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

use aiprovider_datacurso\local\limit_settings;
use aiprovider_datacurso\local\request_limit_exceeded;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/testable_provider_api.php');

/**
 * Tests for the request limit of the Datacurso AI provider as Jedomi uses it: one question counts one.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\client
 * @covers     \local_jedomi\ai\error_message
 */
final class client_request_limit_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        if (
            !class_exists(\aiprovider_datacurso\httpclient\ai_services_api::class)
            || !method_exists(\aiprovider_datacurso\httpclient\ai_services_api::class, 'mark_follow_up_of_counted_flow')
        ) {
            $this->markTestSkipped('The provider with the request limit by question is not installed.');
        }
        \core\plugininfo\aiprovider::enable_plugin('datacurso', 1);
        $GLOBALS['CFG']->forced_plugin_settings['aiprovider_datacurso']['licensekey'] = 'test-license';
    }

    /**
     * Client over a transport that answers `$answers` times.
     *
     * @param int $answers Answers to queue.
     * @return array{0: client, 1: fake_curl}
     */
    private function client_with_answers(int $answers): array {
        $curl = new fake_curl();
        for ($i = 0; $i < $answers; $i++) {
            $curl->enqueue(json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]]]));
        }
        return [testable_provider_api::make_client($curl), $curl];
    }

    /**
     * The first round of a question is counted; the rounds that follow it cost nothing; the next question is refused
     * before anything is sent, with the time to try again.
     */
    public function test_a_question_with_several_rounds_counts_once(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        limit_settings::save_request_settings('local_jedomi', true, 1, 1, 'days');
        [$client, $curl] = $this->client_with_answers(4);
        $messages = [['role' => 'user', 'content' => 'Hi']];

        $client->complete($messages, (int) $user->id);
        $client->complete($messages, (int) $user->id, [], null, null, true);
        $client->complete($messages, (int) $user->id, [], null, null, true);
        $this->assertCount(3, $curl->calls, 'The three rounds of the first question are sent.');

        try {
            $client->complete($messages, (int) $user->id);
            $this->fail('The second question must be refused.');
        } catch (request_limit_exceeded $e) {
            $this->assertGreaterThan(time(), $e->resetat);
            $shown = error_message::from_exception($e);
            $this->assertSame('rate_limited', $shown['code']);
            $this->assertStringContainsString(
                userdate($e->resetat, get_string('strftimedatetime', 'langconfig')),
                $shown['message']
            );
            $this->assertSame($e->resetat, error_message::retry_time($e));
        }
        $this->assertCount(3, $curl->calls, 'The refused question sends nothing to the AI service.');
    }

    /**
     * A round marked as follow-up never opens a question for free: with nothing counted yet it counts as a start.
     */
    public function test_a_follow_up_without_a_counted_question_is_counted(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        limit_settings::save_request_settings('local_jedomi', true, 1, 1, 'days');
        [$client, $curl] = $this->client_with_answers(3);
        $messages = [['role' => 'user', 'content' => 'Hi']];

        $client->complete($messages, (int) $user->id, [], null, null, true);
        $client->complete($messages, (int) $user->id, [], null, null, true);
        $this->assertCount(2, $curl->calls);
        $this->assertSame(1, $this->counted_requests((int) $user->id));
    }

    /**
     * Without the mark, every round counts, so the mark is what makes a question cost one.
     */
    public function test_rounds_without_the_mark_each_count(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        limit_settings::save_request_settings('local_jedomi', true, 2, 1, 'days');
        [$client, $curl] = $this->client_with_answers(3);
        $messages = [['role' => 'user', 'content' => 'Hi']];

        $client->complete($messages, (int) $user->id);
        $client->complete($messages, (int) $user->id);
        $this->expectException(request_limit_exceeded::class);
        $client->complete($messages, (int) $user->id);
    }

    /**
     * Nothing configured: the documented default (100 questions a day) applies and nothing fails.
     */
    public function test_unconfigured_site_uses_the_default_without_errors(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        [$client, $curl] = $this->client_with_answers(2);
        $messages = [['role' => 'user', 'content' => 'Hi']];

        $client->complete($messages, (int) $user->id);
        $client->complete($messages, (int) $user->id);
        $this->assertCount(2, $curl->calls);
        $this->assertSame(2, $this->counted_requests((int) $user->id));
    }

    /**
     * An administrator who turned the limit off on purpose is not limited.
     */
    public function test_limit_turned_off_does_not_refuse(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        limit_settings::save_request_settings('local_jedomi', false, 1, 1, 'days');
        [$client, $curl] = $this->client_with_answers(3);
        $messages = [['role' => 'user', 'content' => 'Hi']];

        for ($i = 0; $i < 3; $i++) {
            $client->complete($messages, (int) $user->id);
        }
        $this->assertCount(3, $curl->calls);
    }

    /**
     * Failures that are not a refusal of the limit give no retry time.
     */
    public function test_retry_time_is_zero_for_other_failures(): void {
        $this->assertSame(0, error_message::retry_time(new \moodle_exception('httperror', 'aiprovider_datacurso', '', 503)));
        $this->assertSame(0, error_message::retry_time(new \moodle_exception('error_ratelimit_exceeded', 'aiprovider_datacurso')));
        $this->assertSame(0, error_message::retry_time(new \RuntimeException('x')));
    }

    /**
     * Requests the provider counted for a user in the Jedomi counter.
     *
     * @param int $userid User id.
     * @return int
     */
    private function counted_requests(int $userid): int {
        global $DB;
        return (int) $DB->get_field_sql(
            'SELECT COALESCE(SUM(requests), 0) FROM {' . \aiprovider_datacurso\local\request_limiter::TABLE . '} WHERE userid = ?',
            [$userid]
        );
    }
}
