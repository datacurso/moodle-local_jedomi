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

namespace local_jedomi\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_jedomi\local\service\conversation_history_service;

/**
 * Change of the conversation history of the panel (local_jedomi_update_conversation).
 *
 * Called by the panel through core/ajax: append adds a message, undolast removes the last question and what follows
 * it (edited, stopped or failed question) and clear empties the history ("New conversation" button). The history
 * lives in the session cache of the user.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_conversation extends external_api {
    /** @var string[] Changes of the history. */
    private const ACTIONS = ['append', 'undolast', 'clear'];

    /** @var string[] Roles of the messages that can be appended. */
    private const ROLES = ['user', 'assistant'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(get_conversation::panel_parameters() + [
            'action' => new external_value(PARAM_ALPHA, 'append, undolast or clear'),
            'role' => new external_value(PARAM_ALPHA, 'Role of the appended message: user or assistant', VALUE_DEFAULT, ''),
            'content' => new external_value(PARAM_RAW_TRIMMED, 'Text of the appended message', VALUE_DEFAULT, ''),
            'display' => new external_value(
                PARAM_RAW_TRIMMED,
                'What the chat showed for an appended question',
                VALUE_DEFAULT,
                ''
            ),
            'images' => new external_value(PARAM_INT, 'Number of images of an appended question', VALUE_DEFAULT, 0),
            'messageid' => new external_value(PARAM_ALPHANUMEXT, 'Id of an appended answer', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Apply a change to the history of the session.
     *
     * @param string $spt Signed permissions of the panel, JSON encoded.
     * @param int|null $courseid Course of the page, or null when none is compared.
     * @param string $action append, undolast or clear.
     * @param string $role Role of the appended message.
     * @param string $content Text of the appended message.
     * @param string $display What the chat showed for an appended question.
     * @param int $images Number of images of an appended question.
     * @param string $messageid Id of an appended answer.
     * @return array
     */
    public static function execute(
        string $spt,
        ?int $courseid,
        string $action,
        string $role = '',
        string $content = '',
        string $display = '',
        int $images = 0,
        string $messageid = ''
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'spt' => $spt,
            'courseid' => $courseid,
            'action' => $action,
            'role' => $role,
            'content' => $content,
            'display' => $display,
            'images' => $images,
            'messageid' => $messageid,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        get_conversation::require_panel_access($params['spt'], $params['courseid']);

        if (!in_array($params['action'], self::ACTIONS, true)) {
            throw new \invalid_parameter_exception(get_string('error_unknown_action', 'local_jedomi', s($params['action'])));
        }
        $userid = (int) $USER->id;
        if ($params['action'] === 'append') {
            if (!in_array($params['role'], self::ROLES, true)) {
                throw new \invalid_parameter_exception('invalid role');
            }
            $count = conversation_history_service::append(
                $userid,
                $params['role'],
                $params['content'],
                $params['display'],
                $params['images'],
                $params['messageid']
            );
            return ['count' => $count];
        }
        if ($params['action'] === 'undolast') {
            return ['count' => conversation_history_service::undo_last($userid)];
        }
        conversation_history_service::clear($userid);
        return ['count' => 0, 'message' => get_string('conversation_cleared', 'local_jedomi')];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Messages in the history after the change'),
            'message' => new external_value(PARAM_TEXT, 'Confirmation shown when the history is cleared', VALUE_OPTIONAL),
        ]);
    }
}
