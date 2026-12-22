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
use local_jedomi\local\service\privacy_notice_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * The web chat refuses to send anything to the AI before the privacy notice is accepted (JEDOMI404-SEC-015).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\local\service\privacy_notice_service
 */
final class handler_privacy_notice_test extends \advanced_testcase {
    /** @var fake_ai_client AI client double. */
    private fake_ai_client $fake;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->fake = new fake_ai_client();
        $this->fake->enqueue_text('An answer.');
        client::set_instance_for_testing($this->fake);
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Run a chat request as a user and return the decoded SSE events.
     *
     * @param int $userid User of the request.
     * @return array
     */
    private function chat_as(int $userid): array {
        $input = ['messages' => [['role' => 'user', 'content' => 'My health data.']], 'context' => []];
        // The handler flushes its output, so the buffer keeps it through a callback.
        $output = '';
        ob_start(static function (string $buffer) use (&$output): string {
            $output .= $buffer;
            return '';
        });
        try {
            handler::run_from_request($input, 'student', ['course_id' => 0], $userid);
        } finally {
            ob_end_flush();
        }
        $events = [];
        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, 'data: ')) {
                $raw = substr($line, 6);
                $events[] = $raw === '[DONE]' ? $raw : json_decode($raw, true);
            }
        }
        return $events;
    }

    /**
     * A user who did not accept the notice gets one privacy_notice_required error and the AI is never called.
     *
     * @return void
     */
    public function test_not_accepted_user_is_refused_before_any_ai_call(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $events = $this->chat_as((int) $user->id);

        $this->assertCount(1, $events);
        $this->assertSame('privacy_notice_required', $events[0]['error']['code']);
        $this->assertSame(get_string('privacy_notice_required', 'local_jedomi'), $events[0]['error']['message']);
        $this->assertSame([], $this->fake->calls, 'Nothing reaches the AI before the notice is accepted');
    }

    /**
     * After the user accepts the notice, the question reaches the AI.
     *
     * @return void
     */
    public function test_accepted_user_reaches_the_ai(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        privacy_notice_service::accept((int) $user->id);

        $events = $this->chat_as((int) $user->id);

        $this->assertCount(1, $this->fake->calls);
        $this->assertSame('[DONE]', end($events));
    }

    /**
     * A changed notice must be accepted again before the next question reaches the AI.
     *
     * @return void
     */
    public function test_changed_notice_is_refused_again(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        privacy_notice_service::accept((int) $user->id);
        set_config('privacy_policy_url', 'https://example.com/new-policy', 'local_jedomi');

        $events = $this->chat_as((int) $user->id);

        $this->assertSame('privacy_notice_required', $events[0]['error']['code']);
        $this->assertSame([], $this->fake->calls);
    }

    /**
     * A visitor who did not accept the notice in their session is refused too; after accepting, the question goes on.
     *
     * @return void
     */
    public function test_visitor_is_refused_until_the_session_accepts(): void {
        $this->setUser(null);

        $events = $this->chat_as(0);
        $this->assertSame('privacy_notice_required', $events[0]['error']['code']);
        $this->assertSame([], $this->fake->calls);

        privacy_notice_service::accept(0);
        $events = $this->chat_as(0);
        $this->assertNotSame('privacy_notice_required', $events[0]['error']['code'] ?? null);
    }

    /**
     * With the notice off, nothing is checked and the question reaches the AI.
     *
     * @return void
     */
    public function test_disabled_notice_is_not_checked(): void {
        set_config('privacy_notice_enabled', 0, 'local_jedomi');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->chat_as((int) $user->id);

        $this->assertCount(1, $this->fake->calls);
    }
}
