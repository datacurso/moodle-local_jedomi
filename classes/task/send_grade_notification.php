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

/**
 * Ad hoc task that tells a student on Telegram that an assignment was graded.
 *
 * Queued by the submission_graded observer with only the student, the course module and the assign_grades record, so
 * grading never waits for Telegram. The checks run here, when the task runs (see observers::send_telegram_grade()):
 * only a linked student who may use the bot gets it (active account, role allowed for Telegram), only when the
 * student can see the grade, only when the grade differs from the one last notified on Telegram for that assignment
 * and only outside the minimum interval of the chat. WhatsApp has its own task, send_whatsapp_grade_notification.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_grade_notification extends \core\task\adhoc_task {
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
        $data = (array) $this->get_custom_data();
        observers::send_telegram_grade(
            (int) ($data['userid'] ?? 0),
            (int) ($data['cmid'] ?? 0),
            (int) ($data['gradeid'] ?? 0)
        );
    }
}
