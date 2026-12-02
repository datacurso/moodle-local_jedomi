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

/**
 * 3280: the rules the system message gives the model so that questions that only read are answered at once.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\system_message
 */
final class system_message_reading_test extends \advanced_testcase {
    /**
     * 3280: the model answers a question that only reads at once, with the course and period of the page, instead of
     * asking what the user wants to do first.
     */
    public function test_questions_that_only_read_are_answered_without_asking_first(): void {
        $this->resetAfterTest();

        $content = system_message::build('teacher', [])['content'];

        $this->assertStringContainsString('Questions that only read data: call the tools and answer', $content);
        $this->assertStringContainsString('Never ask for permission or confirmation to read', $content);
        $this->assertStringContainsString('Never write a tool call or your reasoning in the answer', $content);
    }
}
