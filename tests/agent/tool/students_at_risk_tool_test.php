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
require_once($CFG->libdir . '/gradelib.php');
require_once(__DIR__ . '/manager_report_test_helper.php');

/**
 * Tests for the students_at_risk tool: students with a low course total or no recent access to the course.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\students_at_risk_tool
 * @covers     \local_jedomi\agent\tool\manager_report_tool
 */
final class students_at_risk_tool_test extends \advanced_testcase {
    use manager_report_test_helper;

    /**
     * Run the tool for a user.
     *
     * @param int $userid User the tool runs for.
     * @param array $args Arguments.
     * @return array Decoded result.
     */
    private function run_for(int $userid, array $args = []): array {
        return json_decode((new students_at_risk_tool($userid))->execute((object) $args), true);
    }

    /**
     * Enrol a student (the enrolment started 60 days ago), give them a grade out of 100 in the only grade item of the
     * course and, optionally, a recent access to the course.
     *
     * @param \stdClass $course Course.
     * @param \grade_item $item Grade item of the course.
     * @param float|null $grade Grade, or null for no grade.
     * @param bool $recent Whether the student accessed the course today.
     * @param array $record Fields of the user.
     * @return int User id.
     */
    private function student(\stdClass $course, \grade_item $item, ?float $grade, bool $recent, array $record = []): int {
        global $DB;
        $gen = $this->getDataGenerator();
        $user = $gen->create_user($record);
        $gen->enrol_user($user->id, $course->id, 'student', 'manual', time() - 60 * DAYSECS);
        if ($grade !== null) {
            $item->update_final_grade($user->id, $grade, 'test');
        }
        if ($recent) {
            $DB->insert_record('user_lastaccess', ['userid' => $user->id, 'courseid' => $course->id, 'timeaccess' => time()]);
        }
        return (int) $user->id;
    }

    /**
     * A grade item out of 100 in a course.
     *
     * @param \stdClass $course Course.
     * @return \grade_item
     */
    private function item(\stdClass $course): \grade_item {
        $record = $this->getDataGenerator()->create_grade_item(['courseid' => $course->id, 'grademax' => 100]);
        return \grade_item::fetch(['id' => $record->id]);
    }

    /**
     * Low course totals and inactivity are reported with their reasons, only in the courses where the manager can view
     * every grade; teachers are not students, and no email is returned.
     */
    public function test_manager_only_sees_courses_with_the_capability(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Algebra']);
        $other = $gen->create_course();
        $item = $this->item($course);
        $otheritem = $this->item($other);

        $low = $this->student($course, $item, 30, true, ['firstname' => 'Low', 'lastname' => 'Grade']);
        $this->student($course, $item, 80, true);
        $inactive = $this->student($course, $item, 90, false);
        $lowinactive = $this->student($course, $item, 10, false);
        $this->student($other, $otheritem, 5, false);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        grade_regrade_final_grades($course->id);
        grade_regrade_final_grades($other->id);

        $manager = $this->scoped_manager([(int) $course->id], ['moodle/grade:viewall']);
        $result = $this->run_for($manager);

        $this->assertSame(50.0, (float) $result['threshold']);
        $this->assertSame(30, $result['days']);
        $this->assertSame(3, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([['courseid' => (int) $course->id, 'course' => 'Algebra', 'at_risk' => 3]], $result['courses']);
        $byuser = array_column($result['students'], null, 'userid');
        $this->assertSame([$low, $inactive, $lowinactive], array_keys($byuser));
        $this->assertSame(
            ['userid', 'userfullname', 'courseid', 'course', 'grade_percent', 'last_course_access', 'reasons'],
            array_keys($byuser[$low])
        );
        $this->assertSame('Low Grade', $byuser[$low]['userfullname']);
        $this->assertSame(30.0, (float) $byuser[$low]['grade_percent']);
        $this->assertSame(['low_grade'], $byuser[$low]['reasons']);
        $this->assertSame(['inactive'], $byuser[$inactive]['reasons']);
        $this->assertSame('never', $byuser[$inactive]['last_course_access']);
        $this->assertSame(['low_grade', 'inactive'], $byuser[$lowinactive]['reasons']);
        $this->assertStringNotContainsString('@', json_encode($result), 'No email address is returned');
    }

    /**
     * In a course with separate groups, a manager without moodle/site:accessallgroups only gets the students of their
     * own groups (nobody when they are in none); with that capability they get every student.
     */
    public function test_separate_groups_limit_the_students_to_the_groups_of_the_manager(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $item = $this->item($course);
        $ina = $this->student($course, $item, 10, true);
        $inb = $this->student($course, $item, 10, true);
        $nogroup = $this->student($course, $item, 10, true);
        $gen->create_group_member(['userid' => $ina, 'groupid' => $groupa->id]);
        $gen->create_group_member(['userid' => $inb, 'groupid' => $groupb->id]);
        grade_regrade_final_grades($course->id);
        $capability = ['moodle/grade:viewall', 'moodle/grade:viewhidden'];

        $managera = $this->scoped_manager([(int) $course->id], $capability);
        $this->join_groups($managera, $course, [$groupa]);
        $result = $this->run_for($managera);
        $this->assertSame([$ina], array_column($result['students'], 'userid'));
        $this->assertSame(1, $result['total']);

        $managerab = $this->scoped_manager([(int) $course->id], $capability);
        $this->join_groups($managerab, $course, [$groupa, $groupb]);
        $this->assertSame([$ina, $inb], array_column($this->run_for($managerab)['students'], 'userid'));

        $outsider = $this->scoped_manager([(int) $course->id], $capability);
        $this->assertSame(0, $this->run_for($outsider)['total']);

        $allgroups = $this->scoped_manager([(int) $course->id], array_merge($capability, ['moodle/site:accessallgroups']));
        $this->assertSame([$ina, $inb, $nogroup], array_column($this->run_for($allgroups)['students'], 'userid'));
    }

    /**
     * A course total hidden from the manager (the whole course total, or the grade of one student) is only used when
     * they hold moodle/grade:viewhidden; without it the student gets no percentage and no low_grade reason, while
     * inactivity still applies.
     */
    public function test_hidden_course_totals_need_viewhidden(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $hiddentotal = $gen->create_course();
        $hiddengrade = $gen->create_course();
        $item = $this->item($hiddentotal);
        $otheritem = $this->item($hiddengrade);
        $low = $this->student($hiddentotal, $item, 10, true);
        $lowinactive = $this->student($hiddentotal, $item, 10, false);
        $hiddenlow = $this->student($hiddengrade, $otheritem, 10, true);
        $visiblelow = $this->student($hiddengrade, $otheritem, 20, true);
        grade_regrade_final_grades($hiddentotal->id);
        grade_regrade_final_grades($hiddengrade->id);
        \grade_item::fetch_course_item($hiddentotal->id)->set_hidden(1);
        $grade = \grade_grade::fetch(['itemid' => \grade_item::fetch_course_item($hiddengrade->id)->id, 'userid' => $hiddenlow]);
        $grade->set_hidden(1);
        $courseids = [(int) $hiddentotal->id, (int) $hiddengrade->id];

        $viewall = $this->run_for($this->scoped_manager($courseids, ['moodle/grade:viewall']));
        $byuser = array_column($viewall['students'], null, 'userid');
        $this->assertSame([$lowinactive, $visiblelow], array_keys($byuser));
        $this->assertNull($byuser[$lowinactive]['grade_percent']);
        $this->assertSame(['inactive'], $byuser[$lowinactive]['reasons']);
        $this->assertSame(['low_grade'], $byuser[$visiblelow]['reasons']);

        $viewhidden = $this->run_for($this->scoped_manager($courseids, ['moodle/grade:viewall', 'moodle/grade:viewhidden']));
        $byuser = array_column($viewhidden['students'], null, 'userid');
        $this->assertSame([$low, $lowinactive, $hiddenlow, $visiblelow], array_keys($byuser));
        $this->assertSame(10.0, (float) $byuser[$low]['grade_percent']);
        $this->assertSame(['low_grade', 'inactive'], $byuser[$lowinactive]['reasons']);
        $this->assertSame(['low_grade'], $byuser[$hiddenlow]['reasons']);
    }

    /**
     * A course whose gradebook cannot be read is skipped and listed in courses_failed, logged without the message of the
     * error, and the other courses are still reported.
     */
    public function test_a_failing_course_is_skipped_and_the_others_are_reported(): void {
        global $CFG;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $broken = $gen->create_course();
        $course = $gen->create_course();
        $this->student($broken, $this->item($broken), 10, true);
        $low = $this->student($course, $this->item($course), 10, true);
        grade_regrade_final_grades($broken->id);
        grade_regrade_final_grades($course->id);

        $tool = new class ((int) get_admin()->id, (int) $broken->id) extends students_at_risk_tool {
            /** @var int Course whose gradebook read fails. */
            private int $failing;

            /**
             * Tool whose gradebook read fails in one course.
             *
             * @param int $userid User the tool runs for.
             * @param int $failing Course whose gradebook read fails.
             */
            public function __construct(int $userid, int $failing) {
                parent::__construct($userid);
                $this->failing = $failing;
            }

            #[\Override]
            protected function course_percents(int $courseid, array $userids, bool $viewhidden): array {
                if ($courseid === $this->failing) {
                    throw new \RuntimeException('Secret gradebook detail');
                }
                return parent::course_percents($courseid, $userids, $viewhidden);
            }
        };
        $result = json_decode($tool->execute((object) []), true);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame([(int) $broken->id], $result['courses_failed']);
        $this->assertSame([$low], array_column($result['students'], 'userid'));
        $this->assertSame([(int) $course->id], array_column($result['courses'], 'courseid'));
        $this->assertSame(1, $result['courses_read']);
        $this->assertFalse($result['stopped_early']);
        $log = (string) file_get_contents($CFG->dataroot . '/local/jedomi/jedomi.log');
        $this->assertStringContainsString('MANAGER_REPORT_COURSE_FAILED', $log);
        $this->assertStringContainsString('RuntimeException', $log);
        $this->assertStringNotContainsString('Secret gradebook detail', $log);
    }

    /**
     * Past the time budget the report stops between two courses, says it stopped early and is truncated, and returns
     * what it read; enrolled students are read with their last access to the course only.
     */
    public function test_the_time_budget_stops_between_courses(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $students = [];
        foreach (range(1, 3) as $unused) {
            $course = $gen->create_course();
            $students[] = $this->student($course, $this->item($course), 10, true);
            grade_regrade_final_grades($course->id);
        }

        // Each reading of the clock moves it 15 seconds: the third course starts 30 seconds in, past the budget.
        $tool = new class ((int) get_admin()->id) extends students_at_risk_tool {
            /** @var float Fake time, in seconds. */
            private float $clock = 0;

            #[\Override]
            protected function now(): float {
                $this->clock += 15;
                return $this->clock;
            }
        };
        $result = json_decode($tool->execute((object) []), true);

        $this->assertSame(20, manager_report_tool::TIME_BUDGET);
        $this->assertTrue($result['stopped_early']);
        $this->assertTrue($result['truncated']);
        $this->assertSame(2, $result['courses_read']);
        $this->assertSame([], $result['courses_failed']);
        $this->assertSame(array_slice($students, 0, 2), array_column($result['students'], 'userid'));

        $full = $this->run_for((int) get_admin()->id);
        $this->assertFalse($full['stopped_early']);
        $this->assertFalse($full['truncated']);
        $this->assertSame($students, array_column($full['students'], 'userid'));
    }

    /**
     * A student whose enrolment started within the last days (its start date, or its creation when it has none) is
     * not inactive yet; a low course total still puts them at risk.
     */
    public function test_new_enrolments_are_not_inactive(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $item = $this->item($course);
        $old = $this->student($course, $item, null, false);
        $starting = $gen->create_user();
        $gen->enrol_user($starting->id, $course->id, 'student', 'manual', time() - 2 * DAYSECS);
        $created = $gen->create_user();
        $gen->enrol_user($created->id, $course->id, 'student');
        $createdold = $gen->create_user();
        $gen->enrol_user($createdold->id, $course->id, 'student');
        $DB->set_field('user_enrolments', 'timecreated', time() - 60 * DAYSECS, ['userid' => $createdold->id]);
        $newlow = $gen->create_user();
        $gen->enrol_user($newlow->id, $course->id, 'student', 'manual', time() - DAYSECS);
        $item->update_final_grade($newlow->id, 10, 'test');
        grade_regrade_final_grades($course->id);

        $result = $this->run_for((int) get_admin()->id, ['days' => 7]);

        $byuser = array_column($result['students'], null, 'userid');
        $this->assertSame([$old, (int) $createdold->id, (int) $newlow->id], array_keys($byuser));
        $this->assertSame(['inactive'], $byuser[$old]['reasons']);
        $this->assertSame(['low_grade'], $byuser[(int) $newlow->id]['reasons']);
    }

    /**
     * A course whose grades wait for a regrade is listed in courses_pending_regrade, and the report does not regrade it.
     */
    public function test_courses_pending_regrade_are_listed_and_not_regraded(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $pending = $gen->create_course();
        $current = $gen->create_course();
        $this->student($pending, $this->item($pending), 10, true);
        $this->student($current, $this->item($current), 10, true);
        grade_regrade_final_grades($current->id);
        $this->assertNotEmpty(grade_needs_regrade_final_grades($pending->id));

        $result = $this->run_for((int) get_admin()->id);

        $this->assertSame([(int) $pending->id], $result['courses_pending_regrade']);
        $this->assertNotEmpty(grade_needs_regrade_final_grades($pending->id), 'The report never regrades');
    }

    /**
     * A course total exactly at the threshold is not low (strictly below only); suspended and deleted users and
     * suspended enrolments are never students at risk.
     */
    public function test_threshold_is_strict_and_inactive_accounts_are_left_out(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $item = $this->item($course);
        $this->student($course, $item, 50, true);
        $below = $this->student($course, $item, 49.99, true);
        $this->student($course, $item, 10, false, ['suspended' => 1]);
        $deleted = $this->student($course, $item, 10, false);
        $suspendedenrol = $gen->create_user();
        $gen->enrol_user($suspendedenrol->id, $course->id, 'student', 'manual', time() - 60 * DAYSECS, 0, ENROL_USER_SUSPENDED);
        grade_regrade_final_grades($course->id);
        $DB->set_field('user', 'deleted', 1, ['id' => $deleted]);

        $result = $this->run_for((int) get_admin()->id, ['threshold' => 50]);

        $this->assertSame([$below], array_column($result['students'], 'userid'));
        $this->assertSame(['low_grade'], $result['students'][0]['reasons']);
        $this->assertSame(1, $result['total']);
    }

    /**
     * A course total without a usable range (maximum not above minimum) gives no percentage, so only inactivity counts.
     */
    public function test_course_total_without_range_only_counts_inactivity(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $item = $this->item($course);
        $this->student($course, $item, 10, true);
        $inactive = $this->student($course, $item, 10, false);
        grade_regrade_final_grades($course->id);
        $courseitem = \grade_item::fetch_course_item($course->id);
        $DB->update_record('grade_items', (object) ['id' => $courseitem->id, 'grademax' => 0, 'grademin' => 0]);

        $result = $this->run_for((int) get_admin()->id);

        $this->assertSame([$inactive], array_column($result['students'], 'userid'));
        $this->assertNull($result['students'][0]['grade_percent']);
        $this->assertSame(['inactive'], $result['students'][0]['reasons']);
    }

    /**
     * The days are kept within 1 and 365, and anything that is not a number gives 30.
     */
    public function test_days_are_clamped(): void {
        $this->resetAfterTest();
        $admin = (int) get_admin()->id;

        $this->assertSame(1, $this->run_for($admin, ['days' => 0])['days']);
        $this->assertSame(1, $this->run_for($admin, ['days' => -5])['days']);
        $this->assertSame(365, $this->run_for($admin, ['days' => 9999])['days']);
        $this->assertSame(30, $this->run_for($admin, ['days' => 'x'])['days']);
        $this->assertSame(0.0, (float) $this->run_for($admin, ['threshold' => -1])['threshold']);
    }

    /**
     * The threshold, the days and the limit change the result; an excluded course never appears.
     */
    public function test_threshold_limit_and_exclusion(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $excluded = $gen->create_course();
        $item = $this->item($course);
        $this->student($course, $item, 30, true);
        $this->student($course, $item, 60, true);
        $this->student($excluded, $this->item($excluded), 1, false);
        grade_regrade_final_grades($course->id);
        grade_regrade_final_grades($excluded->id);
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $excluded->id, 'local_jedomi');
        $admin = (int) get_admin()->id;

        $this->assertSame([(int) $course->id], array_column($this->run_for($admin)['courses'], 'courseid'));
        $this->assertSame(1, $this->run_for($admin)['total']);
        $this->assertSame(2, $this->run_for($admin, ['threshold' => 70])['total']);
        $limited = $this->run_for($admin, ['threshold' => 70, 'limit' => 1]);
        $this->assertSame(2, $limited['total']);
        $this->assertCount(1, $limited['students']);
        $this->assertSame(0, $this->run_for($admin, ['courseid' => (int) $excluded->id])['total']);
        $this->assertSame(100.0, (float) $this->run_for($admin, ['threshold' => 500])['threshold']);
    }
}
