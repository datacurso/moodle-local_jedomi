<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\local\service;

/**
 * Conversation history of the panel, kept in the Moodle session cache (MODE_SESSION).
 *
 * Each user only reaches their own history: the key is the user id and the cache lives as long as the session, so an
 * administrator can never read the conversation of another user.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversation_history_service {
    /** @var int Most messages kept (20 exchanges), so the history does not grow forever. */
    public const MAX_MESSAGES = 40;

    /** @var int Most characters kept of what the chat showed for a question. */
    private const DISPLAY_LENGTH = 4000;

    /** @var int Most images noted for a question. */
    private const MAX_IMAGES = 10;

    /** @var int Most characters of the id of an answer. */
    private const ID_LENGTH = 64;

    /**
     * Messages of the history of a user.
     *
     * @param int $userid User.
     * @return array[] Messages with role and content, and display, images or id when they were given.
     */
    public static function get(int $userid): array {
        $history = self::cache()->get(self::key($userid));
        return is_array($history) ? array_values($history) : [];
    }

    /**
     * Add a message to the history of a user.
     *
     * @param int $userid User.
     * @param string $role user or assistant.
     * @param string $content Text sent to the AI.
     * @param string $display What the chat showed for a user message (the question and the names of its files, not the
     *     text read from them), so the conversation looks the same after a reload; empty for none.
     * @param int $images Images of a user message: only how many there were is kept, never the images.
     * @param string $messageid Id of an answer, so its rating is kept after a reload; empty for none.
     * @return int Messages in the history.
     */
    public static function append(
        int $userid,
        string $role,
        string $content,
        string $display = '',
        int $images = 0,
        string $messageid = ''
    ): int {
        $history = self::get($userid);
        if (count($history) >= self::MAX_MESSAGES) {
            // Keep the system prompt (if any) and the most recent messages.
            $system = array_filter($history, static fn(array $m): bool => ($m['role'] ?? '') === 'system');
            $rest = array_filter($history, static fn(array $m): bool => ($m['role'] ?? '') !== 'system');
            $history = array_merge(array_values($system), array_slice(array_values($rest), -(self::MAX_MESSAGES - 2)));
        }

        $message = ['role' => $role, 'content' => $content];
        $display = \core_text::substr($display, 0, self::DISPLAY_LENGTH);
        if ($role === 'user' && $display !== '' && $display !== $content) {
            $message['display'] = $display;
        }
        $images = min(self::MAX_IMAGES, max(0, $images));
        if ($role === 'user' && $images > 0) {
            $message['images'] = $images;
        }
        $messageid = \core_text::substr($messageid, 0, self::ID_LENGTH);
        if ($role === 'assistant' && $messageid !== '') {
            $message['id'] = $messageid;
        }
        $history[] = $message;
        self::cache()->set(self::key($userid), $history);
        return count($history);
    }

    /**
     * Remove the last user message and what follows it: the question was edited, or its answer was stopped before any
     * text or failed, so it does not come back after a reload.
     *
     * @param int $userid User.
     * @return int Messages in the history.
     */
    public static function undo_last(int $userid): int {
        $history = self::get($userid);
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if (($history[$i]['role'] ?? '') === 'user') {
                $history = array_slice($history, 0, $i);
                break;
            }
        }
        self::cache()->set(self::key($userid), $history);
        return count($history);
    }

    /**
     * Clear the history of a user ("New conversation" button).
     *
     * @param int $userid User.
     * @return void
     */
    public static function clear(int $userid): void {
        self::cache()->delete(self::key($userid));
    }

    /**
     * Session cache of the history.
     *
     * @return \cache_loader
     */
    private static function cache(): \cache_loader {
        return \cache::make('local_jedomi', 'conversation');
    }

    /**
     * Cache key of the history of a user.
     *
     * @param int $userid User.
     * @return string
     */
    private static function key(int $userid): string {
        return 'conv_' . $userid;
    }
}
