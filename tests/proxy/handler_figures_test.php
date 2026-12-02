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
namespace local_jedomi\proxy;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * 3279: figures of an answer on the Heatmap tools come from a tool answer of the same question.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\ai\figure_check
 */
final class handler_figures_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\local_datacurso_heatmap\local\ai\jedomi_hook::class)) {
            $this->markTestSkipped('local_datacurso_heatmap with its Jedomi tools is not installed.');
        }
        $this->resetAfterTest();
    }

    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Run the chat of a teacher in a course with Heatmap and return the text streamed to the browser.
     *
     * @param fake_ai_client $fake AI client double with its answers queued.
     * @param int $courseid Course of the chat.
     * @param int $userid Teacher.
     * @return string
     */
    private function ask(fake_ai_client $fake, int $courseid, int $userid): string {
        client::set_instance_for_testing($fake);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run([['role' => 'user', 'content' => 'Reach of the Final quiz in Group B?']], 'teacher', $userid, null,
                \context_course::instance($courseid), $courseid);
        } finally {
            ob_end_flush();
        }
        $text = '';
        foreach (explode("\n", $captured) as $line) {
            if (str_starts_with($line, 'data: ') && substr($line, 6) !== '[DONE]') {
                $event = json_decode(substr($line, 6), true);
                $text .= $event['choices'][0]['delta']['content'] ?? '';
            }
        }
        return $text;
    }

    /**
     * A teacher in a course whose Heatmap AI analysis is on.
     *
     * @return array{0: int, 1: int} Course id and teacher id.
     */
    private function teacher_course(): array {
        set_config('aicourseenabled', 1, 'local_datacurso_heatmap');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        return [(int) $course->id, (int) $teacher->id];
    }

    /**
     * A figure given without any Heatmap tool call is asked again, and the answer that follows the tool is shown.
     */
    public function test_figures_without_a_tool_call_are_asked_again_with_the_tool(): void {
        [$courseid, $userid] = $this->teacher_course();
        $fake = new fake_ai_client();
        $fake->enqueue_text('Group B reached 40%, 8 students.');
        $fake->enqueue_tool_calls([['id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'heatmap_get_report_overview', 'arguments' => json_encode(['courseid' => $courseid])]]]);
        $fake->enqueue_text('There is no group with that name in this course.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertSame('There is no group with that name in this course.', $text);
        $this->assertCount(3, $fake->calls);
        $retry = end($fake->calls[1]['messages']);
        $this->assertStringContainsString('no heatmap_* tool gave', $retry['content']);
    }

    /**
     * Figures that still are not in a tool answer after the retry never reach the user.
     */
    public function test_figures_that_stay_ungrounded_are_replaced_by_a_message(): void {
        [$courseid, $userid] = $this->teacher_course();
        $fake = new fake_ai_client();
        $fake->enqueue_text('Group B reached 40%.');
        $fake->enqueue_text('Group B reached 40%, I am sure.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertStringNotContainsString('40%', $text);
        $this->assertStringContainsString(get_string('error_ungrounded_figures', 'local_jedomi'), $text);
    }

    /**
     * A figure that the tool of the question gave is shown as it is, with no retry.
     */
    public function test_figures_from_a_tool_answer_of_the_question_are_shown(): void {
        [$courseid, $userid] = $this->teacher_course();
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([['id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'heatmap_get_report_overview', 'arguments' => json_encode(['courseid' => $courseid])]]]);
        $fake->enqueue_text('Groups of fewer than 5 students are hidden.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertSame('Groups of fewer than 5 students are hidden.', $text);
        $this->assertCount(2, $fake->calls);
    }

    /**
     * A course with students and no activity at all (3383).
     *
     * @return array{0: int, 1: int} Course id and teacher id.
     */
    private function course_without_activity(): array {
        set_config('aicourseenabled', 1, 'local_datacurso_heatmap');
        set_config('mincohortsize', 5, 'local_datacurso_heatmap');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        for ($i = 0; $i < 14; $i++) {
            $this->getDataGenerator()->create_and_enrol($course, 'student');
        }
        $this->setUser($teacher);
        return [(int) $course->id, (int) $teacher->id];
    }

    /**
     * 3383: the tools say there was no activity and the model still gives a count: it is asked once to say so.
     */
    public function test_figures_for_a_period_without_activity_are_asked_again_without_figures(): void {
        [$courseid, $userid] = $this->course_without_activity();
        $args = json_encode(['courseid' => $courseid, 'from' => '2020-07-01', 'to' => '2020-07-31']);
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([['id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'heatmap_get_course_map', 'arguments' => $args]]]);
        $fake->enqueue_text('14 estudiantes participaron en el curso en julio.');
        $fake->enqueue_text('Nadie tuvo actividad en julio.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertSame('Nadie tuvo actividad en julio.', $text);
        $this->assertCount(3, $fake->calls);
        $retry = end($fake->calls[2]['messages']);
        $this->assertStringContainsString('no student had any activity', $retry['content']);
    }

    /**
     * 3383: when it insists on figures, the answer is replaced by a plain message.
     */
    public function test_figures_for_a_period_without_activity_that_stay_are_replaced(): void {
        [$courseid, $userid] = $this->course_without_activity();
        $args = json_encode(['courseid' => $courseid, 'from' => '2020-07-01', 'to' => '2020-07-31']);
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([['id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'heatmap_get_course_map', 'arguments' => $args]]]);
        $fake->enqueue_text('14 estudiantes participaron en el curso en julio.');
        $fake->enqueue_text('Participaron 14 estudiantes, seguro.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertStringNotContainsString('14', $text);
        $this->assertSame(get_string('error_no_activity', 'local_jedomi'), $text);
    }

    /**
     * 3383: an answer without figures about a period without activity is shown as it is.
     */
    public function test_an_answer_without_figures_for_a_period_without_activity_is_shown(): void {
        [$courseid, $userid] = $this->course_without_activity();
        $args = json_encode(['courseid' => $courseid, 'from' => '2020-07-01', 'to' => '2020-07-31']);
        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([['id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'heatmap_get_course_map', 'arguments' => $args]]]);
        $fake->enqueue_text('Ningún estudiante tuvo actividad en julio.');

        $text = $this->ask($fake, $courseid, $userid);

        $this->assertSame('Ningún estudiante tuvo actividad en julio.', $text);
        $this->assertCount(2, $fake->calls);
    }
}
