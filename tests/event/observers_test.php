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

namespace local_jedomi\event;

use local_jedomi\plugin_state;
use local_jedomi\task\send_grade_notification;
use local_jedomi\telegram\api_client;
use local_jedomi\telegram\fake_telegram_api_client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_telegram_api_client.php');

/**
 * Tests for the proactive Telegram notifications: grade notification and scheduled task alert.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\event\observers
 * @covers     \local_jedomi\task\send_grade_notification
 */
final class observers_test extends \advanced_testcase {
    /** @var string Linked Telegram chat id. */
    private const CHATID = '771000077';

    /** @var int Minimum seconds between two proactive notifications to the same chat. */
    private const INTERVAL = 300;

    /** @var int Maximum number of tasks listed in the alert. */
    private const MAX_TASKS = 10;

    /** @var fake_telegram_api_client Telegram double. */
    private fake_telegram_api_client $telegram;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        plugin_state::set_enabled(true);
        set_config('telegram_enabled', 1, 'local_jedomi');
        $this->telegram = new fake_telegram_api_client();
        api_client::set_instance_for_testing($this->telegram);
    }

    #[\Override]
    protected function tearDown(): void {
        api_client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Link a user to the test chat.
     *
     * @param int $userid User id.
     * @param int $lastsent Time of the last proactive notification.
     * @return void
     */
    private function link_chat(int $userid, int $lastsent = 0): void {
        global $DB;
        $DB->insert_record('local_jedomi_telegram_links', (object) [
            'userid' => $userid,
            'chatid' => self::CHATID,
            'username' => 'linked',
            'confirmed' => 1,
            'timecreated' => time(),
            'lastproactivesent' => $lastsent,
        ]);
    }

    /**
     * Set the time of the last proactive notification of the test chat.
     *
     * @param int $time Timestamp.
     * @return void
     */
    private function set_last_sent(int $time): void {
        global $DB;
        $DB->set_field('local_jedomi_telegram_links', 'lastproactivesent', $time, ['chatid' => self::CHATID]);
    }

    /**
     * Wait for the start of a new second so the checks run within the same second.
     *
     * @return int The current time.
     */
    private function start_of_a_new_second(): int {
        $now = time();
        while (time() === $now) {
            usleep(10000);
        }
        return time();
    }

    /**
     * Create a linked student and an assignment in a course.
     *
     * @return array{0: \stdClass, 1: \assign, 2: \stdClass} Student, assignment and course.
     */
    private function linked_student_with_assignment(): array {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Biology 101']);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->link_chat((int) $student->id);
        $instance = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Cell essay']);
        $context = \context_module::instance($instance->cmid);
        $assign = new \assign($context, get_coursemodule_from_id('assign', $instance->cmid), $course);
        return [$student, $assign, $course];
    }

    /**
     * Fire the graded event for a student, with the given grade when one is given, without running the queued task.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $student Student.
     * @param float $value Grade given to the student.
     * @return \stdClass The assign_grades record.
     */
    private function fire_graded_event(\assign $assign, \stdClass $student, float $value = 50.0): \stdClass {
        global $DB;
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', $value, ['id' => $grade->id]);
        $grade->grade = $value;
        observers::submission_graded(\mod_assign\event\submission_graded::create_from_grade($assign, $grade));
        return $grade;
    }

    /**
     * Fire the graded event for a student and run the grade notification task it queues, as cron does.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $student Student.
     * @param float $value Grade given to the student.
     * @return void
     */
    private function grade(\assign $assign, \stdClass $student, float $value = 50.0): void {
        $this->fire_graded_event($assign, $student, $value);
        $this->runAdhocTasks(send_grade_notification::class);
    }

    /**
     * Issue #37 (plugins directory): the observer only queues one ad hoc task with the student, the course module and
     * the grade record; it sends nothing and changes no bookkeeping.
     *
     * @return void
     */
    public function test_observer_only_queues_the_notification_task(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();

        $grade = $this->fire_graded_event($assign, $student, 70.0);

        $this->assertSame([], $this->telegram->sent, 'Nothing is sent from the observer');
        $this->assertSame(0, (int) $DB->get_field('local_jedomi_telegram_links', 'lastproactivesent', ['chatid' => self::CHATID]));
        $this->assertNull(get_user_preferences('local_jedomi_grade_notifications', null, $student->id));
        $tasks = \core\task\manager::get_adhoc_tasks(send_grade_notification::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $expected = ['userid' => (int) $student->id, 'cmid' => (int) $assign->get_course_module()->id,
            'gradeid' => (int) $grade->id];
        $this->assertEquals((object) $expected, $task->get_custom_data());
    }

    /**
     * Issue #37 (plugins directory): running the queued task sends the notification and records the time of the chat
     * and the grade notified for the assignment.
     *
     * @return void
     */
    public function test_task_sends_the_notification_and_records_it(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', 64.0, ['id' => $grade->id]);
        $cmid = (int) $assign->get_course_module()->id;

        $task = new send_grade_notification();
        $task->set_custom_data(['userid' => (int) $student->id, 'cmid' => $cmid, 'gradeid' => (int) $grade->id]);
        $task->execute();

        $this->assertCount(1, $this->telegram->sent);
        $this->assertStringContainsString('Cell essay', $this->telegram->sent[0]['text']);
        $this->assertGreaterThanOrEqual(
            time() - 5,
            (int) $DB->get_field('local_jedomi_telegram_links', 'lastproactivesent', ['chatid' => self::CHATID])
        );
        $notified = json_decode((string) get_user_preferences('local_jedomi_grade_notifications', '', $student->id), true);
        $this->assertSame(format_float(64.0, 5, false), $notified[$cmid][1]);
    }

    /**
     * MDL-UNIT-064: the grade notification names the assignment and the course.
     * MDL-INT-071: the graded linked student receives the notification with the assignment and the course.
     *
     * @return void
     */
    public function test_grade_notification_names_the_assignment_and_the_course(): void {
        [$student, $assign] = $this->linked_student_with_assignment();

        $this->grade($assign, $student);

        $this->assertCount(1, $this->telegram->sent);
        $this->assertSame(self::CHATID, (string) $this->telegram->sent[0]['chatid']);
        $this->assertStringContainsString('Cell essay', $this->telegram->sent[0]['text']);
        $this->assertStringContainsString('Biology 101', $this->telegram->sent[0]['text']);
    }

    /**
     * MDL-UNIT-064: a second notification within the minimum interval is dropped and one after it is sent.
     * MDL-INT-071: no more than one notification is sent within the minimum interval.
     *
     * @return void
     */
    public function test_second_grade_notification_respects_the_minimum_interval(): void {
        [$student, $assign] = $this->linked_student_with_assignment();

        $this->grade($assign, $student, 60.0);
        $this->grade($assign, $student, 65.0);
        $this->assertCount(1, $this->telegram->sent);

        $this->set_last_sent(time() - self::INTERVAL * 2);
        $this->grade($assign, $student, 75.0);
        $this->assertCount(2, $this->telegram->sent);
    }

    /**
     * MDL-UNIT-064: one second before the end of the interval the notification is dropped; exactly at the end it is sent.
     *
     * @return void
     */
    public function test_grade_notification_at_the_interval_limit(): void {
        [$student, $assign] = $this->linked_student_with_assignment();

        $now = $this->start_of_a_new_second();
        $this->set_last_sent($now - self::INTERVAL + 1);
        $this->grade($assign, $student);
        $this->assertCount(0, $this->telegram->sent);

        $now = $this->start_of_a_new_second();
        $this->set_last_sent($now - self::INTERVAL);
        $this->grade($assign, $student);
        $this->assertCount(1, $this->telegram->sent);
    }

    /**
     * Leave every scheduled task healthy and enabled.
     *
     * @return void
     */
    private function all_tasks_healthy(): void {
        global $DB;
        $DB->set_field('task_scheduled', 'faildelay', 0);
        $DB->set_field('task_scheduled', 'disabled', 0);
    }

    /**
     * Make some scheduled tasks fail.
     *
     * @param int $count Number of failing tasks.
     * @return string[] Short class names of the failing tasks.
     */
    private function failing_tasks(int $count): array {
        global $DB;
        $tasks = $DB->get_records('task_scheduled', null, 'id', 'id, classname', 0, $count);
        $this->assertCount($count, $tasks);
        $names = [];
        foreach ($tasks as $task) {
            $DB->set_field('task_scheduled', 'faildelay', 120, ['id' => $task->id]);
            $names[] = basename(str_replace('\\', '/', $task->classname));
        }
        return $names;
    }

    /**
     * Log the linked admin in through the observer.
     *
     * @return string[] Texts sent to Telegram.
     */
    private function admin_logs_in(): array {
        $admin = get_admin();
        observers::user_loggedin(\core\event\user_loggedin::create([
            'userid' => $admin->id,
            'objectid' => $admin->id,
            'other' => ['username' => $admin->username],
        ]));
        return array_column($this->telegram->sent, 'text');
    }

    /**
     * MDL-UNIT-065: the alert lists the scheduled tasks that are failing.
     * MDL-INT-073: a linked administrator who logs in with failing tasks receives the alert.
     *
     * @return void
     */
    public function test_alert_lists_the_failing_tasks(): void {
        $this->link_chat((int) get_admin()->id);
        $this->all_tasks_healthy();
        $names = $this->failing_tasks(3);

        $texts = $this->admin_logs_in();

        $this->assertCount(1, $texts);
        foreach ($names as $name) {
            $this->assertStringContainsString($name, $texts[0]);
        }
    }

    /**
     * MDL-UNIT-065: the list of tasks in the alert is limited to the defined maximum.
     * MDL-INT-073: the alert has a bounded list of tasks.
     *
     * @return void
     */
    public function test_alert_list_is_limited_to_the_maximum(): void {
        $this->link_chat((int) get_admin()->id);
        $this->all_tasks_healthy();
        $this->failing_tasks(self::MAX_TASKS + 5);

        $texts = $this->admin_logs_in();

        $this->assertCount(1, $texts);
        $this->assertSame(self::MAX_TASKS, substr_count($texts[0], '•'));
    }

    /**
     * MDL-UNIT-065: the maximum number of failing tasks is listed in full.
     *
     * @return void
     */
    public function test_alert_lists_every_task_at_the_maximum(): void {
        $this->link_chat((int) get_admin()->id);
        $this->all_tasks_healthy();
        $this->failing_tasks(self::MAX_TASKS);

        $texts = $this->admin_logs_in();

        $this->assertSame(self::MAX_TASKS, substr_count($texts[0], '•'));
    }

    /**
     * MDL-UNIT-065: without tasks with problems no alert is sent.
     *
     * @return void
     */
    public function test_no_alert_without_tasks_with_problems(): void {
        $this->link_chat((int) get_admin()->id);
        $this->all_tasks_healthy();

        $this->assertSame([], $this->admin_logs_in());
    }

    /**
     * MDL-UNIT-092: tasks disabled on purpose are not in the alert, and the alert asks for no answer the bot ignores.
     *
     * @return void
     */
    public function test_alert_excludes_tasks_disabled_on_purpose(): void {
        global $DB;
        $this->link_chat((int) get_admin()->id);
        $this->all_tasks_healthy();
        $failing = $this->failing_tasks(2);
        $disabled = $DB->get_records('task_scheduled', ['faildelay' => 0], 'id', 'id, classname', 0, 1);
        $disabledtask = reset($disabled);
        $DB->set_field('task_scheduled', 'disabled', 1, ['id' => $disabledtask->id]);
        $DB->set_field('task_scheduled', 'faildelay', 60, ['id' => $disabledtask->id]);

        $texts = $this->admin_logs_in();

        $this->assertCount(1, $texts);
        $this->assertSame(2, substr_count($texts[0], '•'), 'Only the enabled failing tasks are listed');
        foreach ($failing as $name) {
            $this->assertStringContainsString($name, $texts[0]);
        }
        $this->assertStringNotContainsString(basename(str_replace('\\', '/', $disabledtask->classname)) . ':', $texts[0]);
        $this->assertStringNotContainsString('FIX', $texts[0], 'No answer the bot does not handle is asked for');
        $this->assertStringContainsString('/admin/tool/task/scheduledtasks.php', $texts[0]);

        // Only tasks disabled on purpose: no alert.
        $this->telegram->sent = [];
        $this->set_last_sent(0);
        $this->all_tasks_healthy();
        $DB->set_field('task_scheduled', 'disabled', 1, ['id' => $disabledtask->id]);
        $this->assertSame([], $this->admin_logs_in());
    }

    /**
     * MDL-UNIT-038 (grade notification part): the grade notification is a string of the plugin, not a fixed English text.
     *
     * @return void
     */
    public function test_grade_notification_uses_the_string_of_the_plugin(): void {
        [$student, $assign] = $this->linked_student_with_assignment();
        $this->grade($assign, $student);
        $expected = get_string('telegram_notify_graded', 'local_jedomi', ['assignment' => 'Cell essay', 'course' => 'Biology 101']);
        $this->assertSame($expected, $this->telegram->sent[0]['text']);
    }
    /**
     * Create a linked student and an assignment with the given settings, and grade the student.
     *
     * @param array $settings Assignment settings.
     * @return array{0: \stdClass, 1: \assign, 2: \stdClass} Student, assignment and its module record.
     */
    private function graded_student(array $settings): array {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Biology 101']);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->link_chat((int) $student->id);
        $instance = $this->getDataGenerator()->create_module(
            'assign',
            ['course' => $course->id, 'name' => 'Cell essay'] + $settings
        );
        $context = \context_module::instance($instance->cmid);
        $assign = new \assign($context, get_coursemodule_from_id('assign', $instance->cmid), $course);
        return [$student, $assign, $instance];
    }

    /**
     * MDL-INT-072: a grade hidden from the student is not notified.
     *
     * @return void
     */
    public function test_hidden_grade_is_not_notified(): void {
        [$student, $assign, $instance] = $this->graded_student([]);
        $gradeitem = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $instance->id, 'courseid' => $instance->course]);
        $gradeitem->set_hidden(1);

        $this->grade($assign, $student);

        $this->assertSame([], $this->telegram->sent, 'The student cannot see the grade yet');
    }

    /**
     * MDL-INT-072: with the marking workflow, a grade not yet released is not notified.
     *
     * @return void
     */
    public function test_grade_not_released_in_the_marking_workflow_is_not_notified(): void {
        [$student, $assign] = $this->graded_student(['markingworkflow' => 1]);

        $this->grade($assign, $student);

        $this->assertSame([], $this->telegram->sent, 'The grade is not released to the student');
    }

    /**
     * MDL-INT-072: with anonymous submissions whose identities are not revealed, the grade is not notified.
     *
     * @return void
     */
    public function test_grade_with_anonymous_submissions_is_not_notified(): void {
        [$student, $assign] = $this->graded_student(['blindmarking' => 1]);

        $this->grade($assign, $student);

        $this->assertSame([], $this->telegram->sent, 'The anonymous grade is not visible to the student yet');
    }

    /**
     * MDL-INT-072: the minimum interval of a notification does not drop the notification of another assignment.
     *
     * @return void
     */
    public function test_interval_of_one_assignment_does_not_drop_another_assignment(): void {
        [$student, $first, $course] = $this->linked_student_with_assignment();
        $instance = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Lab report']);
        $second = new \assign(
            \context_module::instance($instance->cmid),
            get_coursemodule_from_id('assign', $instance->cmid),
            $course
        );

        $this->grade($first, $student);
        $this->grade($second, $student);

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertCount(2, $texts, 'Each assignment gets its notification');
        $this->assertStringContainsString('Lab report', $texts[1]);
    }

    /**
     * MDL-INT-105: a linked student whose role is blocked for Telegram or whose account is suspended gets no grade
     * notification.
     *
     * @return void
     */
    public function test_grade_notification_follows_the_role_and_account_rules(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);

        set_config('telegram_hidden_roles', (string) $studentrole, 'local_jedomi');
        $this->grade($assign, $student, 60.0);
        $this->assertSame([], $this->telegram->sent, 'A role blocked for Telegram gets no notification');

        unset_config('telegram_hidden_roles', 'local_jedomi');
        $DB->set_field('user', 'suspended', 1, ['id' => $student->id]);
        $this->grade($assign, $student, 70.0);
        $this->assertSame([], $this->telegram->sent, 'A suspended account gets no notification');

        $DB->set_field('user', 'suspended', 0, ['id' => $student->id]);
        $this->grade($assign, $student, 80.0);
        $this->assertCount(1, $this->telegram->sent, 'An active student with an allowed role gets it');
    }

    /**
     * MDL-INT-107: regrading a submission several times after the minimum interval does not repeat the grade
     * notification.
     *
     * @return void
     */
    public function test_grade_notification_is_not_repeated_on_each_regrade(): void {
        [$student, $assign] = $this->linked_student_with_assignment();

        $this->grade($assign, $student, 85.0);
        $this->set_last_sent(time() - self::INTERVAL * 2);
        $this->grade($assign, $student, 85.0);
        $this->set_last_sent(time() - self::INTERVAL * 2);
        $this->grade($assign, $student, 85.0);
        $this->assertCount(1, $this->telegram->sent, 'A regrade with the same grade is not notified again');

        $this->set_last_sent(time() - self::INTERVAL * 2);
        $this->grade($assign, $student, 90.0);
        $this->assertCount(2, $this->telegram->sent, 'A changed grade is notified');
    }

    /**
     * RISK-002: recording the time of a notification changes only that time, never the PIN state or the last use
     * written meanwhile by the bot.
     *
     * @return void
     */
    public function test_notification_keeps_the_pin_state_written_meanwhile(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $this->telegram->onsend = static function () use ($DB): void {
            $DB->set_field('local_jedomi_telegram_links', 'pinhash', 'hash', ['chatid' => self::CHATID]);
            $DB->set_field('local_jedomi_telegram_links', 'lastused', 12345, ['chatid' => self::CHATID]);
        };

        $this->grade($assign, $student);

        $link = $DB->get_record('local_jedomi_telegram_links', ['chatid' => self::CHATID]);
        $this->assertSame('hash', $link->pinhash);
        $this->assertSame(12345, (int) $link->lastused);
        $this->assertGreaterThanOrEqual(time() - 5, (int) $link->lastproactivesent);
    }
    /**
     * Build the grade notification task that the observer would queue for a student and an assignment.
     *
     * @param \stdClass $student Student.
     * @param \assign $assign Assignment.
     * @param int $gradeid Id of the assign_grades record.
     * @return send_grade_notification
     */
    private function notification_task(\stdClass $student, \assign $assign, int $gradeid): send_grade_notification {
        $task = new send_grade_notification();
        $task->set_custom_data(['userid' => (int) $student->id, 'cmid' => (int) $assign->get_course_module()->id,
            'gradeid' => $gradeid]);
        return $task;
    }

    /**
     * Assert that no notification was sent and that no bookkeeping was written for the student.
     *
     * @param \stdClass $student Student.
     * @return void
     */
    private function assert_nothing_sent_nor_recorded(\stdClass $student): void {
        global $DB;
        $this->assertSame([], $this->telegram->sent);
        $this->assertSame(0, (int) $DB->get_field('local_jedomi_telegram_links', 'lastproactivesent', ['chatid' => self::CHATID]));
        $this->assertNull(get_user_preferences('local_jedomi_grade_notifications', null, $student->id));
    }

    /**
     * RES-001: when Telegram fails, the task records nothing and fails so the ad hoc task is retried; the retry sends
     * the notification and records it once.
     *
     * @return void
     */
    public function test_failed_send_is_retried_and_recorded_once(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', 64.0, ['id' => $grade->id]);
        $task = $this->notification_task($student, $assign, (int) $grade->id);
        $this->telegram->sendfails = true;

        try {
            $task->execute();
            $this->fail('A failed send must make the task fail so it is retried');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_telegram_send_failed', $e->errorcode);
            $this->assertSame('local_jedomi', $e->module);
        }
        $this->assert_nothing_sent_nor_recorded($student);

        $this->telegram->sendfails = false;
        $task->execute();
        $task->execute();

        $this->assertCount(1, $this->telegram->sent, 'The retry sends it once');
        $lastsent = (int) $DB->get_field('local_jedomi_telegram_links', 'lastproactivesent', ['chatid' => self::CHATID]);
        $this->assertGreaterThan(0, $lastsent);
        $notified = json_decode((string) get_user_preferences('local_jedomi_grade_notifications', '', $student->id), true);
        $this->assertSame(format_float(64.0, 5, false), $notified[(int) $assign->get_course_module()->id][1]);
    }

    /**
     * RES-004 / REL-001: a grade record deleted or reset to ungraded before the task runs is not notified.
     *
     * @return void
     */
    public function test_missing_or_ungraded_grade_is_not_notified(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);

        $DB->set_field('assign_grades', 'grade', -1, ['id' => $grade->id]);
        $this->notification_task($student, $assign, (int) $grade->id)->execute();
        $this->assert_nothing_sent_nor_recorded($student);

        $DB->set_field('assign_grades', 'grade', null, ['id' => $grade->id]);
        $this->notification_task($student, $assign, (int) $grade->id)->execute();
        $this->assert_nothing_sent_nor_recorded($student);

        $DB->delete_records('assign_grades', ['id' => $grade->id]);
        $this->notification_task($student, $assign, (int) $grade->id)->execute();
        $this->assert_nothing_sent_nor_recorded($student);
    }

    /**
     * A grade in a course excluded from Jedomi is not notified on Telegram: the queued task completes without an
     * exception (so it is not retried), sends nothing and records nothing.
     *
     * @return void
     */
    public function test_grade_in_an_excluded_course_is_not_notified(): void {
        [$student, $assign, $course] = $this->linked_student_with_assignment();
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $course->id, 'local_jedomi');

        $grade = $this->fire_graded_event($assign, $student, 64.0);
        $this->notification_task($student, $assign, (int) $grade->id)->execute();
        $this->runAdhocTasks(send_grade_notification::class);

        $this->assert_nothing_sent_nor_recorded($student);
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(send_grade_notification::class), 'Not retried');
    }

    /**
     * RES-004 / REL-001: a course module deleted before the task runs is not notified and the task completes.
     *
     * @return void
     */
    public function test_deleted_course_module_is_not_notified(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', 64.0, ['id' => $grade->id]);
        $task = $this->notification_task($student, $assign, (int) $grade->id);

        course_delete_module((int) $assign->get_course_module()->id);
        $task->execute();

        $this->assert_nothing_sent_nor_recorded($student);
    }

    /**
     * RES-004 / REL-001: a student deleted or suspended before the task runs is not notified and the task completes.
     *
     * @return void
     */
    public function test_deleted_or_suspended_student_is_not_notified(): void {
        global $DB;
        [$student, $assign] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', 64.0, ['id' => $grade->id]);
        $task = $this->notification_task($student, $assign, (int) $grade->id);

        $DB->set_field('user', 'suspended', 1, ['id' => $student->id]);
        $task->execute();
        $this->assert_nothing_sent_nor_recorded($student);

        $DB->set_field('user', 'suspended', 0, ['id' => $student->id]);
        delete_user($DB->get_record('user', ['id' => $student->id]));
        $task->execute();
        $this->assertSame([], $this->telegram->sent);
    }

    /**
     * JEDOMI404-SEC-016: a grade is not notified to a student no longer enrolled in the course, nor when the assignment
     * is hidden from the student, when the task runs.
     *
     * @return void
     */
    public function test_grade_is_not_notified_without_enrolment_or_a_visible_assignment(): void {
        global $DB;
        [$student, $assign, $course] = $this->linked_student_with_assignment();
        $grade = $assign->get_user_grade((int) $student->id, true);
        $DB->set_field('assign_grades', 'grade', 64.0, ['id' => $grade->id]);
        $task = $this->notification_task($student, $assign, (int) $grade->id);

        set_coursemodule_visible((int) $assign->get_course_module()->id, 0);
        $task->execute();
        $this->assert_nothing_sent_nor_recorded($student);

        set_coursemodule_visible((int) $assign->get_course_module()->id, 1);
        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $enrol->unenrol_user($instance, (int) $student->id);
        $task->execute();
        $this->assert_nothing_sent_nor_recorded($student);
    }
}
