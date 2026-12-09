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

namespace local_jedomi\local;

/**
 * Tests for the course adherence level: how strictly Jedomi answers from the course content (3486).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\course_adherence
 */
final class course_adherence_test extends \advanced_testcase {
    /**
     * Without any saved value the site default is "course first".
     */
    public function test_site_default_is_course_first_when_nothing_is_saved(): void {
        $this->resetAfterTest();
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::site_default());
    }

    /**
     * The site default is the saved level; an invalid saved value falls back to "course first".
     */
    public function test_site_default_uses_the_saved_level_and_ignores_invalid_values(): void {
        $this->resetAfterTest();
        course_adherence::save_site_default(course_adherence::OPEN);
        $this->assertSame(course_adherence::OPEN, course_adherence::site_default());

        set_config('adherence_default', 'anything', 'local_jedomi');
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::site_default());
    }

    /**
     * A course without an override gets the site default; one with an override gets its own level.
     */
    public function test_course_level_is_the_override_or_the_site_default(): void {
        $this->resetAfterTest();
        $one = $this->getDataGenerator()->create_course();
        $two = $this->getDataGenerator()->create_course();
        course_adherence::save_site_default(course_adherence::OPEN);
        course_adherence::save_course_level((int) $one->id, course_adherence::COURSE_ONLY);

        $this->assertSame(course_adherence::COURSE_ONLY, course_adherence::for_course((int) $one->id));
        $this->assertSame(course_adherence::OPEN, course_adherence::for_course((int) $two->id));
        $this->assertSame(course_adherence::COURSE_ONLY, course_adherence::course_override((int) $one->id));
        $this->assertNull(course_adherence::course_override((int) $two->id));
    }

    /**
     * Saving the site default level for a course removes its override.
     */
    public function test_saving_an_empty_level_removes_the_override(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        course_adherence::save_course_level((int) $course->id, course_adherence::OPEN);
        course_adherence::save_course_level((int) $course->id, '');

        $this->assertNull(course_adherence::course_override((int) $course->id));
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::for_course((int) $course->id));
    }

    /**
     * A level that does not exist is refused and nothing is saved.
     */
    public function test_saving_an_invalid_level_is_refused(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->expectException(\invalid_parameter_exception::class);
        course_adherence::save_course_level((int) $course->id, 'strictest');
    }

    /**
     * Broken stored JSON, and invalid levels or ids inside it, are ignored.
     */
    public function test_invalid_stored_overrides_fall_back_to_the_site_default(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        set_config('adherence_course_levels', '{not json', 'local_jedomi');
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::for_course((int) $course->id));

        set_config('adherence_course_levels', json_encode([(string) $course->id => 'bogus', 'abc' => 'open']), 'local_jedomi');
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::for_course((int) $course->id));
        $this->assertNull(course_adherence::course_override((int) $course->id));
    }

    /**
     * The site (outside a course) has no level to apply.
     */
    public function test_outside_a_course_nobody_is_limited(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $this->assertNull(course_adherence::level_for_user(0, (int) $student->id));
        $this->assertNull(course_adherence::level_for_user(SITEID, (int) $student->id));
    }

    /**
     * Students are limited by the level of the course; editing teachers and managers are not.
     */
    public function test_only_users_who_cannot_edit_the_course_are_limited(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $nonediting = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_course::instance($course->id)->id);
        course_adherence::save_course_level((int) $course->id, course_adherence::COURSE_ONLY);

        $this->assertSame(course_adherence::COURSE_ONLY, course_adherence::level_for_user((int) $course->id, (int) $student->id));
        $this->assertSame(
            course_adherence::COURSE_ONLY,
            course_adherence::level_for_user((int) $course->id, (int) $nonediting->id)
        );
        $this->assertNull(course_adherence::level_for_user((int) $course->id, (int) $teacher->id));
        $this->assertNull(course_adherence::level_for_user((int) $course->id, (int) $manager->id));
        $this->assertNull(course_adherence::level_for_user((int) $course->id, (int) get_admin()->id));
    }

    /**
     * Each level sets the temperature of the AI call.
     */
    public function test_temperature_per_level(): void {
        $this->assertSame(0.2, course_adherence::temperature(course_adherence::COURSE_ONLY));
        $this->assertSame(0.4, course_adherence::temperature(course_adherence::COURSE_FIRST));
        $this->assertSame(0.7, course_adherence::temperature(course_adherence::OPEN));
    }

    /**
     * The instructions ask for the marker in the two limited levels, and add nothing for the open one.
     */
    public function test_instructions_ask_for_the_marker_only_when_the_level_limits(): void {
        $this->assertStringContainsString(course_adherence::MARKER, course_adherence::instructions(course_adherence::COURSE_ONLY));
        $this->assertStringContainsString(course_adherence::MARKER, course_adherence::instructions(course_adherence::COURSE_FIRST));
        $this->assertSame('', course_adherence::instructions(course_adherence::OPEN));
    }

    /**
     * "Course only": a marked answer is replaced by the standard message, never shown.
     */
    public function test_course_only_replaces_a_marked_answer(): void {
        $this->resetAfterTest();
        $answer = 'The capital of France is Paris. ' . course_adherence::MARKER;
        $result = course_adherence::apply($answer, course_adherence::COURSE_ONLY, true);

        $this->assertSame(get_string('adherence_not_in_course', 'local_jedomi'), $result);
        $this->assertStringNotContainsString('Paris', $result);
    }

    /**
     * "Course only": an answer from the course is kept, without notice.
     */
    public function test_course_only_keeps_an_answer_from_the_course(): void {
        $this->resetAfterTest();
        $this->assertSame(
            'Unit 2 covers fractions.',
            course_adherence::apply('Unit 2 covers fractions.', course_adherence::COURSE_ONLY, true)
        );
    }

    /**
     * "Course first": a marked answer is kept, without the marker and with the notice.
     */
    public function test_course_first_keeps_a_marked_answer_with_the_notice(): void {
        $this->resetAfterTest();
        $notice = get_string('adherence_notice_general', 'local_jedomi');
        $result = course_adherence::apply('Paris. ' . course_adherence::MARKER, course_adherence::COURSE_FIRST, true);

        $this->assertStringStartsWith('Paris.', $result);
        $this->assertStringEndsWith($notice, $result);
        $this->assertStringNotContainsString(course_adherence::MARKER, $result);
    }

    /**
     * "Course first": an answer that consulted no course material gets the notice even without the marker.
     */
    public function test_course_first_adds_the_notice_when_nothing_was_consulted(): void {
        $this->resetAfterTest();
        $notice = get_string('adherence_notice_general', 'local_jedomi');

        $this->assertStringEndsWith($notice, course_adherence::apply('Paris.', course_adherence::COURSE_FIRST, false));
        $this->assertSame('Unit 2.', course_adherence::apply('Unit 2.', course_adherence::COURSE_FIRST, true));
    }

    /**
     * "Open": no notice and no replacement; a marker the AI wrote anyway is removed.
     */
    public function test_open_adds_no_notice_and_strips_the_marker(): void {
        $this->resetAfterTest();
        $this->assertSame('Paris.', course_adherence::apply('Paris. ' . course_adherence::MARKER, course_adherence::OPEN, false));
    }

    /**
     * The marker is found with other spacing and case, and every copy is removed.
     */
    public function test_marker_is_detected_loosely_and_removed_everywhere(): void {
        $this->resetAfterTest();
        $answer = "[[ not_from_course ]] Paris.\n[[NOT_FROM_COURSE]]";
        $this->assertSame(
            get_string('adherence_not_in_course', 'local_jedomi'),
            course_adherence::apply($answer, course_adherence::COURSE_ONLY, true)
        );
        $this->assertSame('Paris.', trim(course_adherence::strip_marker($answer)));
    }

    /**
     * Only users who can update the course may configure its level.
     */
    public function test_only_who_can_update_the_course_can_configure_it(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $nonediting = $this->getDataGenerator()->create_and_enrol($course, 'teacher');

        $this->assertTrue(course_adherence::can_configure((int) $course->id, (int) $teacher->id));
        $this->assertTrue(course_adherence::can_configure((int) $course->id, (int) get_admin()->id));
        $this->assertFalse(course_adherence::can_configure((int) $course->id, (int) $student->id));
        $this->assertFalse(course_adherence::can_configure((int) $course->id, (int) $nonediting->id));
        $this->assertFalse(course_adherence::can_configure(SITEID, (int) $teacher->id));
    }

    /**
     * The Course availability tab saves the site default level; an invalid one is stored as the default level.
     */
    public function test_course_availability_tab_saves_the_site_default(): void {
        $this->resetAfterTest();
        \local_jedomi\local\service\admin_settings_service::save_course_settings('all', [], course_adherence::COURSE_ONLY);
        $this->assertSame(course_adherence::COURSE_ONLY, course_adherence::site_default());
        $this->assertSame(
            course_adherence::COURSE_ONLY,
            \local_jedomi\local\service\admin_settings_service::get_course_settings()['adherence_default']
        );

        \local_jedomi\local\service\admin_settings_service::save_course_settings('all', [], 'bogus');
        $this->assertSame(course_adherence::COURSE_FIRST, course_adherence::site_default());

        \local_jedomi\local\service\admin_settings_service::save_course_settings('all', [], course_adherence::OPEN);
        \local_jedomi\local\service\admin_settings_service::save_course_settings('all', []);
        $this->assertSame(course_adherence::OPEN, course_adherence::site_default(), 'Not sent: left as it is');
    }
}
