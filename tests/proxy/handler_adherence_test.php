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
use local_jedomi\local\course_adherence;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * The course adherence level is enforced by the web chat handler, not only asked for in the instructions (3486).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\local\course_adherence
 */
final class handler_adherence_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Ask a question in a course as a user and return the AI double and the text streamed to the browser.
     *
     * @param \stdClass $course Course of the request.
     * @param \stdClass $user User asking.
     * @param string $role Role presented with the request.
     * @param fake_ai_client $fake AI double with its answers queued.
     * @return string Text of the answer the browser got.
     */
    private function ask(\stdClass $course, \stdClass $user, string $role, fake_ai_client $fake): string {
        if (!class_exists(\aiprovider_datacurso\httpclient\ai_services_api::class)) {
            $this->markTestSkipped('aiprovider_datacurso is not installed.');
        }
        $this->setUser($user);
        client::set_instance_for_testing($fake);
        $input = [
            'messages' => [['role' => 'user', 'content' => 'What is the capital of France?']],
            'context' => ['location' => 'course', 'course_id' => (int) $course->id],
        ];
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run_from_request($input, $role, ['course_id' => (int) $course->id], (int) $user->id);
        } finally {
            ob_end_flush();
        }
        $text = '';
        foreach (explode("\n", $captured) as $line) {
            $event = str_starts_with($line, 'data: ') ? json_decode(substr($line, 6), true) : null;
            if (is_array($event) && isset($event['choices'])) {
                $text .= $event['choices'][0]['delta']['content'];
            }
        }
        return $text;
    }

    /**
     * Data of a course with a student and an editing teacher.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} Course, student, editing teacher.
     */
    private function course_with_users(): array {
        $course = $this->getDataGenerator()->create_course();
        return [
            $course,
            $this->getDataGenerator()->create_and_enrol($course, 'student'),
            $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
        ];
    }

    /**
     * Provider of the temperature each level sets for a student.
     *
     * @return array<string, array{0: string, 1: float}>
     */
    public static function level_temperature_provider(): array {
        return [
            'course only' => [course_adherence::COURSE_ONLY, 0.2],
            'course first' => [course_adherence::COURSE_FIRST, 0.4],
            'open' => [course_adherence::OPEN, 0.7],
        ];
    }

    /**
     * Each level sets the temperature of the AI call of a student.
     *
     * @dataProvider level_temperature_provider
     * @param string $level Level of the course.
     * @param float $temperature Expected temperature.
     */
    public function test_student_call_uses_the_temperature_of_the_level(string $level, float $temperature): void {
        $this->resetAfterTest();
        [$course, $student] = $this->course_with_users();
        course_adherence::save_course_level((int) $course->id, $level);
        $fake = new fake_ai_client();
        $fake->enqueue_text('Unit 2 covers fractions.');

        $this->ask($course, $student, 'student', $fake);

        $this->assertSame($temperature, $fake->calls[0]['temperature']);
    }

    /**
     * The instructions of the limited levels reach the AI in the system message; the open level adds none.
     */
    public function test_system_message_carries_the_instructions_of_the_level(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->course_with_users();
        $fake = new fake_ai_client();
        $fake->enqueue_text('ok');
        course_adherence::save_course_level((int) $course->id, course_adherence::COURSE_ONLY);
        $this->ask($course, $student, 'student', $fake);
        $this->assertStringContainsString(course_adherence::MARKER, $fake->calls[0]['messages'][0]['content']);

        $open = new fake_ai_client();
        $open->enqueue_text('ok');
        course_adherence::save_course_level((int) $course->id, course_adherence::OPEN);
        $this->ask($course, $student, 'student', $open);
        $this->assertStringNotContainsString(course_adherence::MARKER, $open->calls[0]['messages'][0]['content']);
    }

    /**
     * "Course only": an answer marked as not from the course is replaced by the standard message.
     */
    public function test_course_only_replaces_the_answer_not_from_the_course(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->course_with_users();
        course_adherence::save_course_level((int) $course->id, course_adherence::COURSE_ONLY);
        $fake = new fake_ai_client();
        $fake->enqueue_text('Paris. ' . course_adherence::MARKER);

        $text = $this->ask($course, $student, 'student', $fake);

        $this->assertSame(get_string('adherence_not_in_course', 'local_jedomi'), $text);
    }

    /**
     * "Course first": the answer not from the course is shown with the notice and without the marker.
     */
    public function test_course_first_shows_the_notice(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->course_with_users();
        $fake = new fake_ai_client();
        $fake->enqueue_text('Paris. ' . course_adherence::MARKER);

        $text = $this->ask($course, $student, 'student', $fake);

        $this->assertStringStartsWith('Paris.', $text);
        $this->assertStringEndsWith(get_string('adherence_notice_general', 'local_jedomi'), $text);
        $this->assertStringNotContainsString(course_adherence::MARKER, $text);
    }

    /**
     * "Course first": an answer after a tool consulted the course has no notice; one without any tool has it.
     */
    public function test_course_first_adds_the_notice_when_no_tool_was_used(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->course_with_users();
        $notice = get_string('adherence_notice_general', 'local_jedomi');

        $plain = new fake_ai_client();
        $plain->enqueue_text('Paris.');
        $this->assertStringEndsWith($notice, $this->ask($course, $student, 'student', $plain));

        $withtool = new fake_ai_client();
        $withtool->enqueue_tool_calls([
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'my_courses', 'arguments' => '{}']],
        ]);
        $withtool->enqueue_text('You are in one course.');
        $this->assertSame('You are in one course.', $this->ask($course, $student, 'student', $withtool));
    }

    /**
     * Editing teachers are not limited: no instructions, no temperature, no notice, no replacement.
     */
    public function test_editing_teacher_is_not_limited(): void {
        $this->resetAfterTest();
        [$course, , $teacher] = $this->course_with_users();
        course_adherence::save_course_level((int) $course->id, course_adherence::COURSE_ONLY);
        $fake = new fake_ai_client();
        $fake->enqueue_text('Paris.');

        $text = $this->ask($course, $teacher, 'teacher', $fake);

        $this->assertSame('Paris.', $text);
        $this->assertNull($fake->calls[0]['temperature']);
        $this->assertStringNotContainsString(course_adherence::MARKER, $fake->calls[0]['messages'][0]['content']);
    }

    /**
     * Outside a course nothing changes for a student.
     */
    public function test_outside_a_course_nothing_changes(): void {
        $this->resetAfterTest();
        if (!class_exists(\aiprovider_datacurso\httpclient\ai_services_api::class)) {
            $this->markTestSkipped('aiprovider_datacurso is not installed.');
        }
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $fake = new fake_ai_client();
        $fake->enqueue_text('Paris.');
        client::set_instance_for_testing($fake);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run_from_request(
                ['messages' => [['role' => 'user', 'content' => 'Capital of France?']], 'context' => []],
                'student',
                ['course_id' => 0],
                (int) $student->id
            );
        } finally {
            ob_end_flush();
        }

        $this->assertNull($fake->calls[0]['temperature']);
        $this->assertStringNotContainsString('Paris. ' . get_string('adherence_notice_general', 'local_jedomi'), $captured);
        $this->assertStringNotContainsString(course_adherence::MARKER, $fake->calls[0]['messages'][0]['content']);
    }
}
