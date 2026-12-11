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

namespace local_jedomi\task;

use local_jedomi\event\observers;
use local_jedomi\local\service\student_data_service;
use local_jedomi\telegram\api_client;

/**
 * Ad hoc task that tells a student on Telegram that an assignment was graded.
 *
 * Queued by the submission_graded observer with only the student, the course module and the assign_grades record, so
 * grading never waits for Telegram. The checks run here, when the task runs: only a linked student who may use the
 * bot gets it (active account, role allowed for Telegram), only in a course that is in Jedomi, only when the student
 * can see the grade, only when the grade differs from the one last notified for that assignment and only outside the
 * minimum interval of the chat.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_grade_notification extends \core\task\adhoc_task {
    /** User preference with the assignments whose grade was notified, with the time and the grade notified. */
    private const GRADE_PREFERENCE = 'local_jedomi_grade_notifications';

    /** Most assignments remembered per user with the grade last notified, so the preference stays small. */
    private const MAX_REMEMBERED_GRADES = 20;

    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_send_grade_notification', 'local_jedomi');
    }

    /**
     * Send the grade notification when it still applies.
     *
     * @return void
     * @throws \moodle_exception When Telegram does not accept the message, so the task is retried.
     */
    public function execute(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        $data = (array) $this->get_custom_data();
        $studentid = (int) ($data['userid'] ?? 0);
        $cmid = (int) ($data['cmid'] ?? 0);
        $gradeid = (int) ($data['gradeid'] ?? 0);
        if (!$studentid || !$cmid) {
            return;
        }

        $link = \local_jedomi_telegram_recipient($studentid);
        if (!$link) {
            return;
        }

        $cm = get_coursemodule_from_id('assign', $cmid, 0, false, IGNORE_MISSING);
        if (!$cm || !student_data_service::assign_grade_is_visible((int) $cm->instance, (int) $cm->course, $studentid)) {
            // The student cannot see the grade yet: it is hidden, not released or anonymous.
            return;
        }
        if (!\local_jedomi\course_access::is_course_in_jedomi((int) $cm->course)) {
            // A course excluded from Jedomi gets no notification; returning (not throwing) means no retry.
            return;
        }

        // A grade deleted or reset to ungraded before the task runs is not notified.
        $grade = self::grade_value($gradeid);
        if ($grade === '') {
            return;
        }

        // A regrade that leaves the same grade is not notified again.
        $notified = self::grade_notifications($studentid);
        if (isset($notified[$cmid]) && $notified[$cmid]['grade'] === $grade) {
            return;
        }

        if (!self::check_grade_cooldown($link, $cmid, $notified)) {
            return;
        }

        $coursename = $DB->get_field('course', 'fullname', ['id' => $cm->course]) ?: '';
        $text = get_string_manager()->get_string('telegram_notify_graded', 'local_jedomi', [
            'assignment' => s($cm->name),
            'course' => s($coursename),
        ], \local_jedomi\local\user_language::for_user($studentid));

        if (!api_client::instance()->send_message((string) $link->chatid, $text)) {
            // Nothing is recorded, so the ad hoc task retry sends it later.
            throw new \moodle_exception('error_telegram_send_failed', 'local_jedomi');
        }

        // Recorded only after a successful send.
        observers::update_cooldown($link);
        self::record_grade_notification($studentid, $cmid, $grade, $notified);
    }

    /**
     * Grade of an assignment grade record, normalised so equal grades compare equal; empty when not graded.
     *
     * @param int $gradeid Id of the assign_grades record.
     * @return string
     */
    private static function grade_value(int $gradeid): string {
        global $DB;
        $grade = $DB->get_field('assign_grades', 'grade', ['id' => $gradeid]);
        if ($grade === false || $grade === null || (float) $grade < 0) {
            return '';
        }
        return format_float((float) $grade, 5, false);
    }

    /**
     * Whether a grade notification may be sent: after the minimum interval of the chat, or within it when it is
     * about an assignment not notified during the interval, so the interval never drops another assignment.
     *
     * @param \stdClass $link Telegram link record.
     * @param int $cmid Course module of the graded assignment.
     * @param array $notified Notified assignments, see grade_notifications().
     * @return bool
     */
    private static function check_grade_cooldown(\stdClass $link, int $cmid, array $notified): bool {
        if (observers::check_cooldown($link)) {
            return true;
        }
        $since = time() - observers::COOLDOWN;
        $recent = array_filter($notified, static fn(array $entry): bool => $entry['time'] > $since);
        return !empty($recent) && !isset($recent[$cmid]);
    }

    /**
     * Assignments whose grade was notified to a user, with the time and the grade of the last notification.
     *
     * @param int $userid Student.
     * @return array<int, array{time: int, grade: ?string}> Keyed by course module id.
     */
    private static function grade_notifications(int $userid): array {
        $stored = json_decode((string) get_user_preferences(self::GRADE_PREFERENCE, '', $userid), true);
        if (!is_array($stored)) {
            return [];
        }
        $notified = [];
        foreach ($stored as $cmid => $entry) {
            if (is_array($entry)) {
                $notified[(int) $cmid] = [
                    'time' => (int) ($entry[0] ?? 0),
                    'grade' => isset($entry[1]) ? (string) $entry[1] : null,
                ];
            } else {
                // Format of earlier versions: only the time.
                $notified[(int) $cmid] = ['time' => (int) $entry, 'grade' => null];
            }
        }
        return $notified;
    }

    /**
     * Remember the grade of an assignment notified to a user, keeping only the most recent assignments.
     *
     * @param int $userid Student.
     * @param int $cmid Course module of the assignment.
     * @param string $grade Grade notified.
     * @param array $notified Notified assignments, see grade_notifications().
     * @return void
     */
    private static function record_grade_notification(int $userid, int $cmid, string $grade, array $notified): void {
        $notified[$cmid] = ['time' => time(), 'grade' => $grade];
        uasort($notified, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);
        $stored = [];
        foreach (array_slice($notified, 0, self::MAX_REMEMBERED_GRADES, true) as $id => $entry) {
            $stored[$id] = [$entry['time'], $entry['grade']];
        }
        set_user_preference(self::GRADE_PREFERENCE, json_encode($stored), $userid);
    }
}
