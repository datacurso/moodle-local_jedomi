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
 * Builds the messages kept in the conversation history of the chat.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversation_history_service {
    /** @var int Most characters kept of the text a user message showed. */
    private const MAX_DISPLAY_LENGTH = 4000;

    /** @var int Most images counted in a user message. */
    private const MAX_IMAGES = 10;

    /** @var int Most characters of the id of an answer. */
    private const MAX_ID_LENGTH = 64;

    /**
     * Build a message of the history, with only the data the chat needs after a reload.
     *
     * @param string $role Who wrote it: user or assistant (already checked by the caller).
     * @param string $content Text of the message, as the model receives it.
     * @param string $display What the chat showed for a user message, when it differs from the content.
     * @param int $images How many images a user message had; the images themselves are not kept.
     * @param string $messageid Id of an answer, so its rating is kept after a reload.
     * @param int $time When the server received the message (unix time), shown in the downloaded conversation.
     * @return array The message: role, content, time and, when they apply, display, images and id.
     */
    public static function build_message(
        string $role,
        string $content,
        string $display,
        int $images,
        string $messageid,
        int $time
    ): array {
        $message = ['role' => $role, 'content' => $content, 'time' => $time];
        // What the chat showed for a user message (the question and the names of its files, not the text read from
        // them), so the conversation looks the same after a reload.
        $display = \core_text::substr($display, 0, self::MAX_DISPLAY_LENGTH);
        if ($role === 'user' && $display !== '' && $display !== $content) {
            $message['display'] = $display;
        }
        // The images of a user message are not kept (they would fill the session cache): only how many there were,
        // so the chat shows a note in their place after a reload.
        $images = min(self::MAX_IMAGES, max(0, $images));
        if ($role === 'user' && $images > 0) {
            $message['images'] = $images;
        }
        // Id of an answer, so its rating is kept (changed, not added again) after a reload.
        $messageid = \core_text::substr($messageid, 0, self::MAX_ID_LENGTH);
        if ($role === 'assistant' && $messageid !== '') {
            $message['id'] = $messageid;
        }
        return $message;
    }
}
