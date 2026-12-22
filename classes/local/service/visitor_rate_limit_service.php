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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../../lib.php');

/**
 * Usage limits of the anonymous visitors of the chat: per session, per address and per day for the whole site.
 *
 * Visitors cost credits and cannot be told apart by an account, so three limits apply before any AI call: the messages
 * of one session in the last hour (cache visitor_session, a session cache: it dies with the session), the messages of
 * one address in the last hour (cache visitor_ip, the address is only stored hashed), the messages of one address in
 * the current UTC day (three times its hourly limit, in the cache visitor_global with the hashed address) and the
 * messages of all the visitors in the current UTC day (cache visitor_global). The first time in a day the shared quota
 * runs out, the event visitor_quota_reached is logged. Each limit is a setting of the General tab; 0 turns it off.
 * A refused message still counts for the limits that were checked before the refusal. The counters of the shared
 * caches are read and written under the lock of their entry. Unlike the limit of the users, a failure of the cache
 * refuses the message: the point of these limits is to protect the credits from anonymous traffic.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visitor_rate_limit_service {
    /** @var int Messages per session and hour when nothing valid is saved. */
    public const DEFAULT_SESSION = 20;

    /** @var int Messages per address and hour when nothing valid is saved. */
    public const DEFAULT_IP = 40;

    /**
     * @var int Messages per address and UTC day, as a multiple of the hourly limit of the address (JEDOMI404-SEC-013): one
     *      address cannot use the whole daily budget of the site by spreading its messages over the hours.
     */
    public const IP_DAY_FACTOR = 3;

    /** @var int Messages per address and day when nothing valid is saved: IP_DAY_FACTOR times DEFAULT_IP. */
    public const DEFAULT_IP_DAY = self::IP_DAY_FACTOR * self::DEFAULT_IP;

    /** @var int Messages of all the visitors per day when nothing valid is saved. */
    public const DEFAULT_GLOBAL = 500;

    /** @var int Characters of a message of a visitor when nothing valid is saved. */
    public const DEFAULT_MAX_CHARS = 1000;

    /** @var int Highest number accepted for a limit. */
    public const CEILING = 100000;

    /** @var int Highest message length accepted. */
    public const MAX_CHARS_CEILING = 4000;

    /**
     * @var int Characters of the whole history a visitor sends, questions and answers together, as a multiple of the
     *      characters of a message (JEDOMI404-SEC-003): the browser sends the answers back, so they are bounded too.
     */
    public const VISITOR_HISTORY_FACTOR = 10;

    /** @var int Latest messages of a visitor kept for the AI (JEDOMI404-SEC-003). */
    public const VISITOR_MAX_MESSAGES = 12;

    /** @var int Window of the session and address limits, in seconds. */
    public const WINDOW_SECONDS = 3600;

    /** @var int Length of the day of the global limit, in seconds. */
    public const DAY_SECONDS = 86400;

    /** @var string[] Plugin settings, by limit. */
    public const SETTINGS = [
        'session' => 'visitor_limit_session',
        'ip' => 'visitor_limit_ip',
        'global' => 'visitor_limit_global',
        'chars' => 'visitor_max_chars',
    ];

    /**
     * Messages a session may send per hour (0: no limit).
     *
     * @return int
     */
    public static function session_limit(): int {
        return self::setting(self::SETTINGS['session'], self::DEFAULT_SESSION, self::CEILING);
    }

    /**
     * Messages an address may send per hour (0: no limit).
     *
     * @return int
     */
    public static function ip_limit(): int {
        return self::setting(self::SETTINGS['ip'], self::DEFAULT_IP, self::CEILING);
    }

    /**
     * Messages an address may send per UTC day: IP_DAY_FACTOR times its hourly limit (0: no limit).
     *
     * @return int
     */
    public static function ip_day_limit(): int {
        return min(self::CEILING, self::IP_DAY_FACTOR * self::ip_limit());
    }

    /**
     * Messages all the visitors may send per day (0: no limit).
     *
     * @return int
     */
    public static function global_limit(): int {
        return self::setting(self::SETTINGS['global'], self::DEFAULT_GLOBAL, self::CEILING);
    }

    /**
     * Characters a message of a visitor may have.
     *
     * @return int
     */
    public static function max_chars(): int {
        $max = self::setting(self::SETTINGS['chars'], self::DEFAULT_MAX_CHARS, self::MAX_CHARS_CEILING);
        return $max > 0 ? $max : self::DEFAULT_MAX_CHARS;
    }

    /**
     * Count a message of a visitor and return the refusal to answer when a limit is over.
     *
     * @param string $ip Address of the request (never stored as it is).
     * @param int|null $now Current time; null for time().
     * @return array|null Null when accepted; otherwise ['code' => 'visitor_rate_limited', 'seconds' => int,
     *     'message' => string], or the same code with seconds 0 when the counters cannot be used.
     */
    public static function refusal(string $ip, ?int $now = null): ?array {
        $now = $now ?? time();
        try {
            $wait = self::hit_window(\cache::make('local_jedomi', 'visitor_session'), 'messages', self::session_limit(), $now, false);
            $key = sha1('visitor-ip|' . $ip);
            if ($wait === 0) {
                $wait = self::hit_window(\cache::make('local_jedomi', 'visitor_ip'), $key, self::ip_limit(), $now, true);
            }
            $daily = \cache::make('local_jedomi', 'visitor_global');
            if ($wait === 0) {
                // The daily counter of the address lives with the daily counters, which last a day.
                $wait = self::hit_day($daily, 'ip' . $key, self::ip_day_limit(), $now);
            }
            if ($wait === 0) {
                $wait = self::hit_day($daily, '', self::global_limit(), $now);
                if ($wait > 0) {
                    self::log_quota_reached($daily, self::global_limit(), $now);
                }
            }
        } catch (\Throwable $e) {
            \local_jedomi_log('VISITOR_LIMIT_UNAVAILABLE', ['class' => get_class($e)]);
            return ['code' => 'visitor_rate_limited', 'seconds' => 0,
                'message' => get_string('chat_error_visitor_unavailable', 'local_jedomi')];
        }
        if ($wait === 0) {
            return null;
        }
        \local_jedomi_log('VISITOR_RATE_LIMITED', ['retry_after' => $wait]);
        return ['code' => 'visitor_rate_limited', 'seconds' => $wait,
            'message' => get_string('chat_error_visitor_rate_limited', 'local_jedomi', (int) ceil($wait / 60))];
    }

    /**
     * Refusal for a conversation with a message of a visitor longer than the maximum: the question and the history the
     * browser sends back are all checked, as any of them reaches the AI.
     *
     * @param array $messages Messages of the browser: role and content (text or list of parts).
     * @return array|null Null when every user message fits; otherwise ['code' => 'visitor_message_too_long', 'message' => string].
     */
    public static function too_long_refusal(array $messages): ?array {
        $max = self::max_chars();
        foreach ($messages as $message) {
            if (!is_array($message) || ($message['role'] ?? '') !== 'user') {
                continue;
            }
            if (\core_text::strlen(self::text_of($message)) > $max) {
                return ['code' => 'visitor_message_too_long',
                    'message' => get_string('chat_error_visitor_too_long', 'local_jedomi', $max)];
            }
        }
        return null;
    }

    /**
     * Refusal for a conversation whose messages, questions and answers together, are longer than VISITOR_HISTORY_FACTOR
     * times the maximum of a message (JEDOMI404-SEC-003): the browser sends the history back, so forged long answers
     * would otherwise reach the AI.
     *
     * @param array $messages Messages of the browser: role and content (text or list of parts).
     * @return array|null Null when the history fits; otherwise ['code' => 'visitor_message_too_long', 'message' => string].
     */
    public static function history_too_long_refusal(array $messages): ?array {
        $total = 0;
        foreach ($messages as $message) {
            $total += is_array($message) ? \core_text::strlen(self::text_of($message)) : 0;
        }
        if ($total <= self::max_chars() * self::VISITOR_HISTORY_FACTOR) {
            return null;
        }
        return ['code' => 'visitor_message_too_long',
            'message' => get_string('chat_error_visitor_history_too_long', 'local_jedomi')];
    }

    /**
     * Latest VISITOR_MAX_MESSAGES messages of a visitor (JEDOMI404-SEC-003).
     *
     * @param array $messages Messages of the browser, oldest first.
     * @return array
     */
    public static function latest_messages(array $messages): array {
        return array_slice($messages, -self::VISITOR_MAX_MESSAGES);
    }

    /**
     * Text of a message: its content, or the texts of its parts.
     *
     * @param array $message Message with a role and a content.
     * @return string
     */
    private static function text_of(array $message): string {
        $content = $message['content'] ?? '';
        if (is_string($content)) {
            return $content;
        }
        $text = '';
        if (is_array($content)) {
            foreach ($content as $part) {
                $text .= is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '';
            }
        }
        return $text;
    }

    /**
     * Count a message in a sliding window of timestamps.
     *
     * @param \cache $cache Cache with the timestamps.
     * @param string $key Entry.
     * @param int $limit Messages allowed in the window; 0 for no limit.
     * @param int $now Current time.
     * @param bool $lock Whether the entry is locked while it is changed (shared caches).
     * @return int 0 when accepted; otherwise the seconds to wait.
     */
    private static function hit_window(\cache $cache, string $key, int $limit, int $now, bool $lock): int {
        if ($limit === 0) {
            return 0;
        }
        if ($lock) {
            $cache->acquire_lock($key);
        }
        try {
            $times = $cache->get($key);
            $times = array_values(array_filter(
                is_array($times) ? $times : [],
                static fn($time): bool => is_int($time) && $time > $now - self::WINDOW_SECONDS && $time <= $now
            ));
            if (count($times) >= $limit) {
                sort($times);
                return max(1, $times[count($times) - $limit] + self::WINDOW_SECONDS - $now);
            }
            $times[] = $now;
            $cache->set($key, $times);
            return 0;
        } finally {
            if ($lock) {
                $cache->release_lock($key);
            }
        }
    }

    /**
     * Log, once per UTC day, that the shared quota of the visitors ran out (JEDOMI404-SEC-013): the event has no address
     * nor any other personal data.
     *
     * @param \cache $cache Cache with the daily counters, which also remembers that the event was logged.
     * @param int $limit Daily quota that ran out.
     * @param int $now Current time.
     * @return void
     */
    private static function log_quota_reached(\cache $cache, int $limit, int $now): void {
        $key = 'reached' . intdiv($now, self::DAY_SECONDS);
        $cache->acquire_lock($key);
        try {
            if ($cache->get($key)) {
                return;
            }
            $cache->set($key, 1);
        } finally {
            $cache->release_lock($key);
        }
        \local_jedomi\event\visitor_quota_reached::create([
            'context' => \context_system::instance(),
            'other' => ['limit' => $limit],
        ])->trigger();
    }

    /**
     * Count a message in a counter of the current UTC day.
     *
     * @param \cache $cache Cache with the counters.
     * @param string $prefix Prefix of the counter: empty for the whole site, or the hashed address.
     * @param int $limit Messages allowed per day; 0 for no limit.
     * @param int $now Current time.
     * @return int 0 when accepted; otherwise the seconds until the next UTC day.
     */
    private static function hit_day(\cache $cache, string $prefix, int $limit, int $now): int {
        if ($limit === 0) {
            return 0;
        }
        $key = $prefix . 'day' . intdiv($now, self::DAY_SECONDS);
        $cache->acquire_lock($key);
        try {
            $count = (int) $cache->get($key);
            if ($count >= $limit) {
                return max(1, (intdiv($now, self::DAY_SECONDS) + 1) * self::DAY_SECONDS - $now);
            }
            $cache->set($key, $count + 1);
            return 0;
        } finally {
            $cache->release_lock($key);
        }
    }

    /**
     * A whole number setting within 0 and a ceiling, or the default when nothing valid is saved.
     *
     * @param string $name Setting.
     * @param int $default Default.
     * @param int $ceiling Highest accepted value.
     * @return int
     */
    private static function setting(string $name, int $default, int $ceiling): int {
        $saved = trim((string) get_config('local_jedomi', $name));
        if (!preg_match('/^\d+$/', $saved)) {
            return $default;
        }
        return min($ceiling, (int) $saved);
    }
}
