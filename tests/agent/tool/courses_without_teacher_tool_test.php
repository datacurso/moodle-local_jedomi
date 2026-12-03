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

namespace local_jedomi\agent\tool;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once(__DIR__ . '/manager_report_test_helper.php');

/**
 * Tests for the courses_without_teacher tool: courses with nobody holding a teacher or editing teacher role.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\courses_without_teacher_tool
 * @covers     \local_jedomi\agent\tool\manager_report_tool
 */
final class courses_without_teacher_tool_test extends \advanced_testcase {
    use manager_report_test_helper;

    /**
     * Run the tool for a user.
     *
     * @param int $userid User the tool runs for.
     * @param array $args Arguments.
     * @return array Decoded result.
     */
    private function run_for(int $userid, array $args = []): array {
        return json_decode((new courses_without_teacher_tool($userid))->execute((object) $args), true);
    }

    /**
     * Courses with an editing teacher or a non-editing teacher are left out; a student does not count as a teacher;
     * a manager only gets the courses where they can see the participants.
     */
    public function test_manager_only_sees_courses_with_the_capability(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $empty = $gen->create_course(['fullname' => 'Nobody teaches', 'shortname' => 'NT']);
        $editing = $gen->create_course();
        $nonediting = $gen->create_course();
        $unseen = $gen->create_course();
        $gen->enrol_user($gen->create_user()->id, $empty->id, 'student');
        $gen->enrol_user($gen->create_user()->id, $editing->id, 'editingteacher');
        $gen->enrol_user($gen->create_user()->id, $nonediting->id, 'teacher');

        $manager = $this->scoped_manager(
            [(int) $empty->id, (int) $editing->id, (int) $nonediting->id],
            ['moodle/course:viewparticipants']
        );
        $result = $this->run_for($manager);

        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([['courseid' => (int) $empty->id, 'shortname' => 'NT', 'course' => 'Nobody teaches',
            'visible' => true]], $result['courses']);

        // The admin also gets the course this manager cannot see.
        $admin = $this->run_for((int) get_admin()->id);
        $this->assertSame([(int) $empty->id, (int) $unseen->id], array_column($admin['courses'], 'courseid'));
    }

    /**
     * Excluded courses, the site course and hidden courses the user cannot see never appear; the list is bounded.
     */
    public function test_excluded_hidden_and_limit(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $first = $gen->create_course();
        $second = $gen->create_course();
        $excluded = $gen->create_course();
        $hidden = $gen->create_course(['visible' => 0]);
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $excluded->id, 'local_jedomi');

        $admin = $this->run_for((int) get_admin()->id);
        $ids = array_column($admin['courses'], 'courseid');
        $this->assertNotContains((int) $excluded->id, $ids);
        $this->assertNotContains(SITEID, $ids);
        $this->assertSame([(int) $first->id, (int) $second->id, (int) $hidden->id], $ids);

        $manager = $this->scoped_manager(
            [(int) $first->id, (int) $hidden->id, (int) $excluded->id],
            ['moodle/course:viewparticipants']
        );
        $this->assertSame([(int) $first->id], array_column($this->run_for($manager)['courses'], 'courseid'));

        $limited = $this->run_for((int) get_admin()->id, ['limit' => 1]);
        $this->assertSame(3, $limited['total']);
        $this->assertCount(1, $limited['courses']);
    }

    /**
     * A teacher role held in a parent category counts for every course in it; a teacher role held in the course counts
     * only with an active enrolment, so a course whose only teacher has a suspended enrolment, or none, is listed.
     */
    public function test_inherited_teachers_count_and_course_teachers_need_an_active_enrolment(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $subcategory = $gen->create_category(['parent' => $category->id]);
        $inherited = $gen->create_course(['category' => $subcategory->id]);
        $suspended = $gen->create_course();
        $notenrolled = $gen->create_course();
        $active = $gen->create_course();
        $roleid = (int) array_key_first(get_archetype_roles('editingteacher'));

        role_assign($roleid, $gen->create_user()->id, \context_coursecat::instance($category->id)->id);
        $gen->enrol_user($gen->create_user()->id, $suspended->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        role_assign($roleid, $gen->create_user()->id, \context_course::instance($notenrolled->id)->id);
        $gen->enrol_user($gen->create_user()->id, $active->id, 'teacher');

        $ids = array_column($this->run_for((int) get_admin()->id)['courses'], 'courseid');
        $this->assertSame([(int) $suspended->id, (int) $notenrolled->id], $ids);
    }

    /**
     * The courses examined are capped: past the cap the result says it is truncated.
     */
    public function test_courses_are_capped(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $ids = [];
        foreach (range(1, 3) as $unused) {
            $ids[] = (int) $gen->create_course()->id;
        }

        $capped = manager_report_tool::courses_for((int) get_admin()->id, 'moodle/course:viewparticipants', 0, 2);
        $this->assertTrue($capped['truncated']);
        $this->assertSame(array_slice($ids, 0, 2), array_map('intval', array_keys($capped['courses'])));

        $all = manager_report_tool::courses_for((int) get_admin()->id, 'moodle/course:viewparticipants', 0, 3);
        $this->assertFalse($all['truncated']);
        $this->assertCount(3, $all['courses']);
    }
}
