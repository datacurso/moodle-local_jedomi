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

/**
 * Event observer implementations for Telegram proactive notifications.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\event;

use local_jedomi\telegram\api_client;

/**
 * Event observers that send proactive Telegram notifications to linked users.
 */
class observers {
    /** Minimum seconds between two proactive notifications to the same chat. */
    public const COOLDOWN = 300;

    /** Most scheduled tasks listed in the alert of the administrator. */
    private const MAX_ALERT_TASKS = 10;

    /**
     * Queue the Telegram notification of a graded assignment for the student.
     *
     * Only an ad hoc task is queued, with the student, the course module and the assign_grades record: the checks and
     * the message run in \local_jedomi\task\send_grade_notification, so grading never waits for Telegram.
     *
     * @param \mod_assign\event\submission_graded $event
     */
    public static function submission_graded(\mod_assign\event\submission_graded $event): void {
        // Submission_graded: userid = teacher who graded, relateduserid = student.
        $studentid = (int) $event->relateduserid;
        if (!$studentid) {
            return;
        }
        $task = new \local_jedomi\task\send_grade_notification();
        $task->set_custom_data([
            'userid' => $studentid,
            'cmid' => (int) $event->contextinstanceid,
            'gradeid' => (int) $event->objectid,
        ]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Language of a user for a notification, or the site language when the user's one is not installed.
     *
     * @param int $userid User.
     * @return string
     */
    private static function user_language(int $userid): string {
        return \local_jedomi\local\user_language::for_user($userid);
    }

    /**
     * Tell a linked administrator on login about the scheduled tasks that are failing.
     *
     * Tasks disabled on purpose are not listed, and the alert points to the scheduled tasks page.
     *
     * @param \core\event\user_loggedin $event
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        $userid = (int) $event->userid;
        if (!is_siteadmin($userid)) {
            return; // Only notify admins.
        }

        $link = \local_jedomi_telegram_recipient($userid);
        if (!$link || !self::check_cooldown($link)) {
            return;
        }

        $failing = $DB->get_records_select(
            'task_scheduled',
            'faildelay > 0 AND disabled = 0',
            null,
            'faildelay DESC, id ASC',
            'id, classname, faildelay',
            0,
            self::MAX_ALERT_TASKS
        );
        if (empty($failing)) {
            return; // All good.
        }

        $lang = self::user_language($userid);
        $strings = get_string_manager();
        $lines = [$strings->get_string('telegram_task_alert_heading', 'local_jedomi', null, $lang)];
        foreach ($failing as $task) {
            $lines[] = '• ' . $strings->get_string('telegram_task_alert_failing', 'local_jedomi', [
                'name' => s(basename(str_replace('\\', '/', $task->classname))),
                'delay' => (int) $task->faildelay,
            ], $lang);
        }
        $url = (new \moodle_url('/admin/tool/task/scheduledtasks.php'))->out(false);
        $lines[] = "\n" . $strings->get_string('telegram_task_alert_footer', 'local_jedomi', $url, $lang);

        api_client::instance()->send_message((string) $link->chatid, implode("\n", $lines));

        self::update_cooldown($link);
    }

    /**
     * Revoke the Telegram link of a user who was suspended (Decision 7).
     *
     * @param \core\event\user_updated $event
     * @return void
     */
    public static function user_updated(\core\event\user_updated $event): void {
        global $DB;
        $userid = (int) $event->objectid;
        if (
            $DB->record_exists('local_jedomi_telegram_links', ['userid' => $userid])
                && $DB->record_exists('user', ['id' => $userid, 'suspended' => 1])
        ) {
            \local_jedomi\local\service\telegram_link_service::unlink($userid);
        }
    }

    /**
     * Revoke the Telegram link of a deleted user (Decision 7).
     *
     * @param \core\event\user_deleted $event
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        \local_jedomi\local\service\telegram_link_service::unlink((int) $event->objectid);
    }

    /**
     * Revoke the Telegram link of a user whose password changed (Decision 7): whoever had the old password cannot keep
     * acting through the chat, nor link a new chat with a code created before the change (JEDOMI404-SEC-008).
     *
     * @param \core\event\user_password_updated $event
     * @return void
     */
    public static function user_password_updated(\core\event\user_password_updated $event): void {
        \local_jedomi\local\service\telegram_link_service::unlink((int) $event->relateduserid);
        \local_jedomi\telegram\manager::invalidate_link_codes_of_user((int) $event->relateduserid);
    }

    // ... ── Cooldown helpers ─────────────────────────────────────────────────────

    /**
     * Check whether enough time has passed since the last proactive message to this link.
     *
     * @param \stdClass $link Telegram link record with a lastproactivesent field.
     * @return bool True if the 5-minute cooldown has elapsed and a message may be sent.
     */
    public static function check_cooldown(\stdClass $link): bool {
        return ($link->lastproactivesent + self::COOLDOWN) <= time();
    }

    /**
     * Record the current time as the last proactive send for this link. Only that field is written, so the PIN state
     * and the last use written meanwhile by the bot are kept (RISK-002).
     *
     * @param \stdClass $link Telegram link record to update.
     */
    public static function update_cooldown(\stdClass $link): void {
        global $DB;
        $link->lastproactivesent = time();
        $DB->set_field('local_jedomi_telegram_links', 'lastproactivesent', $link->lastproactivesent, ['id' => $link->id]);
    }
}
