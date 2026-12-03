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
 * Tests for the inactive_users tool: enrolled users whose last access to the site is older than a number of days.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\inactive_users_tool
 * @covers     \local_jedomi\agent\tool\manager_report_tool
 */
final class inactive_users_tool_test extends \advanced_testcase {
    use manager_report_test_helper;

    /**
     * Run the tool for a user.
     *
     * @param int $userid User the tool runs for.
     * @param array $args Arguments.
     * @return array Decoded result.
     */
    private function run_for(int $userid, array $args = []): array {
        return json_decode((new inactive_users_tool($userid))->execute((object) $args), true);
    }

    /**
     * A manager who can see the participants of course A only gets the inactive users of course A; suspended users and
     * suspended enrolments are left out, and no email is returned.
     */
    public function test_manager_only_sees_courses_with_the_capability(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $a = $gen->create_course(['fullname' => 'Course A']);
        $b = $gen->create_course(['fullname' => 'Course B']);
        $old = time() - 60 * DAYSECS;

        $inactive = $gen->create_user(['lastaccess' => $old, 'firstname' => 'Ina', 'lastname' => 'Ctive']);
        $active = $gen->create_user(['lastaccess' => time()]);
        $suspended = $gen->create_user(['lastaccess' => 0, 'suspended' => 1]);
        $suspendedenrol = $gen->create_user(['lastaccess' => 0]);
        $otheruser = $gen->create_user(['lastaccess' => 0]);
        foreach ([$inactive, $active, $suspended] as $user) {
            $gen->enrol_user($user->id, $a->id, 'student');
        }
        $gen->enrol_user($suspendedenrol->id, $a->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $gen->enrol_user($otheruser->id, $b->id, 'student');

        $manager = $this->scoped_manager([(int) $a->id], ['moodle/course:viewparticipants']);
        $result = $this->run_for($manager);

        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame(30, $result['days']);
        $this->assertCount(1, $result['users']);
        $row = $result['users'][0];
        $this->assertSame(['userid', 'userfullname', 'courseid', 'course', 'last_access'], array_keys($row));
        $this->assertSame((int) $inactive->id, $row['userid']);
        $this->assertSame('Ina Ctive', $row['userfullname']);
        $this->assertSame((int) $a->id, $row['courseid']);
        $this->assertSame('Course A', $row['course']);
        $this->assertSame(date('c', $old), $row['last_access']);
        $this->assertStringNotContainsString('@', json_encode($result), 'No email address is returned');

        // Course B is out of reach for this manager even when asked for by id.
        $this->assertSame(0, $this->run_for($manager, ['courseid' => (int) $b->id])['total']);
    }

    /**
     * An administrator sees every course but never an excluded course; a user who never logged in shows "never".
     */
    public function test_excluded_courses_never_appear(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $a = $gen->create_course();
        $excluded = $gen->create_course();
        $never = $gen->create_user(['lastaccess' => 0]);
        $hidden = $gen->create_user(['lastaccess' => 0]);
        $gen->enrol_user($never->id, $a->id, 'student');
        $gen->enrol_user($hidden->id, $excluded->id, 'student');
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $excluded->id, 'local_jedomi');

        $result = $this->run_for((int) get_admin()->id);

        $this->assertSame([(int) $never->id], array_column($result['users'], 'userid'));
        $this->assertSame('never', $result['users'][0]['last_access']);
        $this->assertSame(0, $this->run_for((int) get_admin()->id, ['courseid' => (int) $excluded->id])['total']);
    }

    /**
     * The list is bounded by the limit while the total counts every match; the days and the limit are kept in range.
     */
    public function test_limit_and_days_are_bounded(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        foreach ([10, 20, 40] as $daysago) {
            $gen->enrol_user($gen->create_user(['lastaccess' => time() - $daysago * DAYSECS])->id, $course->id, 'student');
        }
        $admin = (int) get_admin()->id;

        $limited = $this->run_for($admin, ['days' => 5, 'limit' => 2]);
        $this->assertSame(3, $limited['total']);
        $this->assertCount(2, $limited['users']);

        $this->assertSame(1, $this->run_for($admin, ['days' => 30])['total']);
        $this->assertSame(365, $this->run_for($admin, ['days' => 9999])['days']);
        $this->assertSame(1, $this->run_for($admin, ['days' => 0])['days']);
        $this->assertSame(100, manager_report_tool::limit(500));
        $this->assertSame(1, manager_report_tool::limit(0));
        $this->assertSame(20, manager_report_tool::limit('x'));
    }

    /**
     * In a course with separate groups, a manager without moodle/site:accessallgroups only gets the members of their own
     * groups (all of them when they are in several, nobody when they are in none); with that capability they get everyone.
     */
    public function test_separate_groups_limit_the_users_to_the_groups_of_the_manager(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $ina = $gen->create_user(['lastaccess' => 0]);
        $inb = $gen->create_user(['lastaccess' => 0]);
        $nogroup = $gen->create_user(['lastaccess' => 0]);
        foreach ([$ina, $inb, $nogroup] as $user) {
            $gen->enrol_user($user->id, $course->id, 'student');
        }
        $gen->create_group_member(['userid' => $ina->id, 'groupid' => $groupa->id]);
        $gen->create_group_member(['userid' => $inb->id, 'groupid' => $groupb->id]);
        $capability = ['moodle/course:viewparticipants'];

        $managera = $this->scoped_manager([(int) $course->id], $capability);
        $this->join_groups($managera, $course, [$groupa]);
        $result = $this->run_for($managera);
        $this->assertSame([(int) $ina->id], array_column($result['users'], 'userid'));
        $this->assertSame(1, $result['total']);

        $managerab = $this->scoped_manager([(int) $course->id], $capability);
        $this->join_groups($managerab, $course, [$groupa, $groupb]);
        $this->assertSame([(int) $ina->id, (int) $inb->id], array_column($this->run_for($managerab)['users'], 'userid'));

        $outsider = $this->scoped_manager([(int) $course->id], $capability);
        $this->assertSame(0, $this->run_for($outsider)['total']);

        $allgroups = $this->scoped_manager([(int) $course->id], array_merge($capability, ['moodle/site:accessallgroups']));
        $this->assertSame(
            [(int) $ina->id, (int) $inb->id, (int) $nogroup->id],
            array_column($this->run_for($allgroups)['users'], 'userid')
        );
    }

    /**
     * A teacher (not a manager) is refused even when the tool is built for them directly.
     */
    public function test_teacher_is_refused(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $gen->create_course()->id, 'editingteacher');

        $this->assertSame('permission_denied', $this->run_for((int) $teacher->id)['error'] ?? null);
    }
}
