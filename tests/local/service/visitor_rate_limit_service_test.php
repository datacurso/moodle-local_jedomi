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

namespace local_jedomi\local\service;

/**
 * Tests for the usage limits of the anonymous visitors.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\visitor_rate_limit_service
 */
final class visitor_rate_limit_service_test extends \advanced_testcase {
    /** @var int A fixed clock, in the middle of a UTC day. */
    private const NOW = 1790000000;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        foreach (['visitor_session', 'visitor_ip', 'visitor_global'] as $definition) {
            \cache::make('local_jedomi', $definition)->purge();
        }
    }

    /**
     * Without settings the limits are the agreed defaults.
     */
    public function test_defaults(): void {
        $this->assertSame(20, visitor_rate_limit_service::session_limit());
        $this->assertSame(40, visitor_rate_limit_service::ip_limit());
        $this->assertSame(500, visitor_rate_limit_service::global_limit());
        $this->assertSame(1000, visitor_rate_limit_service::max_chars());
    }

    /**
     * Saved settings are read, and an invalid one falls back to the default.
     */
    public function test_settings_are_read_with_a_fallback(): void {
        set_config('visitor_limit_session', '5', 'local_jedomi');
        set_config('visitor_limit_ip', 'abc', 'local_jedomi');
        set_config('visitor_limit_global', '0', 'local_jedomi');
        set_config('visitor_max_chars', '300', 'local_jedomi');
        $this->assertSame(5, visitor_rate_limit_service::session_limit());
        $this->assertSame(40, visitor_rate_limit_service::ip_limit());
        $this->assertSame(0, visitor_rate_limit_service::global_limit());
        $this->assertSame(300, visitor_rate_limit_service::max_chars());
    }

    /**
     * A session gets its messages per hour and then a friendly refusal that says when to come back.
     */
    public function test_session_limit(): void {
        set_config('visitor_limit_session', '3', 'local_jedomi');
        for ($i = 0; $i < 3; $i++) {
            $this->assertNull(visitor_rate_limit_service::refusal('10.0.0.' . $i, self::NOW + $i));
        }
        $refusal = visitor_rate_limit_service::refusal('10.0.0.9', self::NOW + 10);
        $this->assertSame('visitor_rate_limited', $refusal['code']);
        $this->assertGreaterThan(0, $refusal['seconds']);
        $this->assertNotSame('', $refusal['message']);
        // After the hour the oldest message left the window.
        $this->assertNull(visitor_rate_limit_service::refusal('10.0.0.9', self::NOW + 3601));
    }

    /**
     * The address has its own, larger limit, shared by every session behind it.
     */
    public function test_ip_limit(): void {
        set_config('visitor_limit_session', '0', 'local_jedomi');
        set_config('visitor_limit_ip', '2', 'local_jedomi');
        $this->assertNull(visitor_rate_limit_service::refusal('10.1.1.1', self::NOW));
        $this->assertNull(visitor_rate_limit_service::refusal('10.1.1.1', self::NOW + 1));
        $this->assertSame('visitor_rate_limited', visitor_rate_limit_service::refusal('10.1.1.1', self::NOW + 2)['code']);
        // Another address is not affected.
        $this->assertNull(visitor_rate_limit_service::refusal('10.1.1.2', self::NOW + 2));
    }

    /**
     * Every anonymous message counts toward the daily budget of the site, and it starts again the next UTC day.
     */
    public function test_global_daily_limit(): void {
        set_config('visitor_limit_session', '0', 'local_jedomi');
        set_config('visitor_limit_ip', '0', 'local_jedomi');
        set_config('visitor_limit_global', '2', 'local_jedomi');
        $this->assertNull(visitor_rate_limit_service::refusal('10.2.0.1', self::NOW));
        $this->assertNull(visitor_rate_limit_service::refusal('10.2.0.2', self::NOW));
        $refusal = visitor_rate_limit_service::refusal('10.2.0.3', self::NOW);
        $this->assertSame('visitor_rate_limited', $refusal['code']);
        $this->assertLessThanOrEqual(86400, $refusal['seconds']);
        $this->assertNull(visitor_rate_limit_service::refusal('10.2.0.3', self::NOW + 86400));
    }

    /**
     * A limit of 0 turns that limit off.
     */
    public function test_zero_turns_a_limit_off(): void {
        set_config('visitor_limit_session', '0', 'local_jedomi');
        set_config('visitor_limit_ip', '0', 'local_jedomi');
        set_config('visitor_limit_global', '0', 'local_jedomi');
        for ($i = 0; $i < 60; $i++) {
            $this->assertNull(visitor_rate_limit_service::refusal('10.3.0.1', self::NOW + $i));
        }
    }

    /**
     * A question longer than the maximum is refused; the history is checked too.
     */
    public function test_message_length(): void {
        set_config('visitor_max_chars', '10', 'local_jedomi');
        $ok = [['role' => 'user', 'content' => '0123456789'], ['role' => 'assistant', 'content' => str_repeat('a', 500)]];
        $this->assertNull(visitor_rate_limit_service::too_long_refusal($ok));
        $long = [['role' => 'user', 'content' => '0123456789x']];
        $this->assertSame('visitor_message_too_long', visitor_rate_limit_service::too_long_refusal($long)['code']);
        $parts = [['role' => 'user', 'content' => [['type' => 'text', 'text' => '0123456789x']]]];
        $this->assertSame('visitor_message_too_long', visitor_rate_limit_service::too_long_refusal($parts)['code']);
        $this->assertNull(visitor_rate_limit_service::too_long_refusal([['role' => 'user', 'content' => 'éééééééééé']]));
    }

    /**
     * JEDOMI404-SEC-003: the whole history a visitor sends, questions and answers, is bounded by a multiple of the
     * maximum length of a question.
     */
    public function test_history_length(): void {
        set_config('visitor_max_chars', '10', 'local_jedomi');
        $bound = 10 * visitor_rate_limit_service::VISITOR_HISTORY_FACTOR;
        $fits = [
            ['role' => 'assistant', 'content' => str_repeat('a', $bound - 10)],
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => '0123456789']]],
        ];
        $this->assertNull(visitor_rate_limit_service::history_too_long_refusal($fits));

        $over = [
            ['role' => 'assistant', 'content' => str_repeat('a', $bound - 9)],
            ['role' => 'user', 'content' => '0123456789'],
        ];
        $refusal = visitor_rate_limit_service::history_too_long_refusal($over);
        $this->assertSame('visitor_message_too_long', $refusal['code']);
        $this->assertSame(get_string('chat_error_visitor_history_too_long', 'local_jedomi'), $refusal['message']);
    }

    /**
     * JEDOMI404-SEC-003: only the latest messages of a visitor are kept.
     */
    public function test_latest_messages(): void {
        $messages = [];
        for ($i = 0; $i < 30; $i++) {
            $messages[] = ['role' => $i % 2 ? 'assistant' : 'user', 'content' => "m{$i}"];
        }

        $kept = visitor_rate_limit_service::latest_messages($messages);

        $this->assertCount(visitor_rate_limit_service::VISITOR_MAX_MESSAGES, $kept);
        $this->assertSame(array_slice($messages, -visitor_rate_limit_service::VISITOR_MAX_MESSAGES), $kept);
        $this->assertSame($messages[29], end($kept));
    }

    /**
     * JEDOMI404-SEC-013: one address also has a daily limit of three times its hourly limit, so it cannot use the whole
     * daily budget of the site by spreading its messages over the hours; another address is not affected.
     */
    public function test_ip_daily_limit(): void {
        set_config('visitor_limit_session', '0', 'local_jedomi');
        set_config('visitor_limit_ip', '2', 'local_jedomi');
        $this->assertSame(6, visitor_rate_limit_service::ip_day_limit());
        $start = intdiv(self::NOW, 86400) * 86400;
        for ($hour = 0; $hour < 3; $hour++) {
            for ($i = 0; $i < 2; $i++) {
                $this->assertNull(visitor_rate_limit_service::refusal('10.3.0.1', $start + $hour * 3601 + $i), "{$hour}/{$i}");
            }
        }

        $refusal = visitor_rate_limit_service::refusal('10.3.0.1', $start + 4 * 3601);

        $this->assertSame('visitor_rate_limited', $refusal['code']);
        $this->assertGreaterThan(3600, $refusal['seconds'], 'The address waits until the next UTC day');
        $this->assertNull(visitor_rate_limit_service::refusal('10.3.0.2', $start + 4 * 3601));
        $this->assertNull(visitor_rate_limit_service::refusal('10.3.0.1', $start + 86400));
    }

    /**
     * JEDOMI404-SEC-013: the first time in a day the shared quota of the visitors runs out, an event without personal data
     * is logged; the next refusals of that day log nothing more.
     */
    public function test_reaching_the_shared_quota_is_logged_once_a_day(): void {
        set_config('visitor_limit_session', '0', 'local_jedomi');
        set_config('visitor_limit_ip', '0', 'local_jedomi');
        set_config('visitor_limit_global', '1', 'local_jedomi');
        $sink = $this->redirectEvents();

        visitor_rate_limit_service::refusal('10.4.0.1', self::NOW);
        visitor_rate_limit_service::refusal('10.4.0.2', self::NOW + 1);
        visitor_rate_limit_service::refusal('10.4.0.3', self::NOW + 2);

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\visitor_quota_reached
        ));
        $this->assertCount(1, $events);
        $this->assertSame(\context_system::instance()->id, $events[0]->get_context()->id);
        $this->assertSame(1, $events[0]->other['limit']);
        $this->assertNull($events[0]->relateduserid);
        $this->assertStringNotContainsString('10.4.0', json_encode($events[0]->get_data()));

        visitor_rate_limit_service::refusal('10.4.0.4', self::NOW + 86400);
        visitor_rate_limit_service::refusal('10.4.0.5', self::NOW + 86401);
        $this->assertCount(2, array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\visitor_quota_reached
        ), 'Once again the next day');
    }
}
