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
 * Tests for the messages kept in the conversation history of the chat.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\conversation_history_service
 */
final class conversation_history_service_test extends \basic_testcase {
    /**
     * A message keeps its role, its text and the time the server received it, so a download shows each time.
     */
    public function test_message_has_role_content_and_time(): void {
        $message = conversation_history_service::build_message('user', 'Hello', '', 0, '', 1700000000);

        $this->assertSame(['role' => 'user', 'content' => 'Hello', 'time' => 1700000000], $message);
    }

    /**
     * The text shown for a user message and the number of its images are kept; the id only for an answer.
     */
    public function test_user_message_keeps_display_and_image_count(): void {
        $message = conversation_history_service::build_message('user', 'Question and file text', 'Question', 3, 'abc', 5);

        $this->assertSame('Question', $message['display']);
        $this->assertSame(3, $message['images']);
        $this->assertArrayNotHasKey('id', $message);
    }

    /**
     * The text shown is not kept when it is the same as the message, and the images are capped at ten.
     */
    public function test_display_equal_to_content_is_not_kept_and_images_are_capped(): void {
        $message = conversation_history_service::build_message('user', 'Same', 'Same', 99, '', 5);

        $this->assertArrayNotHasKey('display', $message);
        $this->assertSame(10, $message['images']);
    }

    /**
     * An answer keeps its id (cut to 64 characters) and never the display or the images.
     */
    public function test_assistant_message_keeps_only_its_id(): void {
        $message = conversation_history_service::build_message('assistant', 'Answer', 'Shown', 2, str_repeat('a', 80), 5);

        $this->assertSame(str_repeat('a', 64), $message['id']);
        $this->assertArrayNotHasKey('display', $message);
        $this->assertArrayNotHasKey('images', $message);
    }
}
