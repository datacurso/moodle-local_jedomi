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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_jedomi\local\service\conversation_history_service;
use local_jedomi\local\service\pending_action_service;

/**
 * Conversation history of the panel and the actions waiting for confirmation (local_jedomi_get_conversation).
 *
 * Called by the panel through core/ajax when a page loads, so the conversation of the session and the cards of the
 * actions still waiting for confirmation are shown again. The history lives in the session cache of the user.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_conversation extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::panel_parameters());
    }

    /**
     * Parameters shared by the conversation web services: the signed permissions of the panel and the course of the
     * page.
     *
     * @return external_value[]
     */
    public static function panel_parameters(): array {
        return [
            'spt' => new external_value(PARAM_RAW, 'Signed permissions of the panel, JSON encoded'),
            'courseid' => new external_value(
                PARAM_INT,
                'Course of the page the panel is on; null when none is compared',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ];
    }

    /**
     * Check that the current user may use the panel with the given signed permissions: logged in, not a guest, the
     * plugin enabled and the course signed in the permissions (never the course the browser names) still allowed.
     *
     * @param string $spt Signed permissions of the panel, JSON encoded.
     * @param int|null $courseid Course of the page sent by the browser, or null when none is compared.
     * @return void
     * @throws \moodle_exception When the panel cannot be used.
     */
    public static function require_panel_access(string $spt, ?int $courseid): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        if (!isloggedin() || isguestuser()) {
            throw new \moodle_exception('chat_error_guest', 'local_jedomi');
        }
        $disabled = \local_jedomi_plugin_disabled_error();
        if ($disabled !== null) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', $disabled['message']);
        }
        $signed = \local_jedomi_signed_request_course(json_decode($spt, true), $courseid);
        if ($signed['error'] !== null) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', $signed['error']['message']);
        }
    }

    /**
     * Return the history of the session and the cards of the actions waiting for confirmation.
     *
     * @param string $spt Signed permissions of the panel, JSON encoded.
     * @param int|null $courseid Course of the page, or null when none is compared.
     * @return array
     */
    public static function execute(string $spt, ?int $courseid = null): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['spt' => $spt, 'courseid' => $courseid]);
        $context = \context_system::instance();
        self::validate_context($context);
        self::require_panel_access($params['spt'], $params['courseid']);

        return [
            'messages' => conversation_history_service::get((int) $USER->id),
            'pendingactions' => pending_action_service::cards_for_user((int) $USER->id),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'messages' => new external_multiple_structure(new external_single_structure([
                'role' => new external_value(PARAM_ALPHA, 'user or assistant'),
                'content' => new external_value(PARAM_RAW, 'Text of the message'),
                'display' => new external_value(PARAM_RAW, 'What the chat showed for a question', VALUE_OPTIONAL),
                'images' => new external_value(PARAM_INT, 'Number of images of a question', VALUE_OPTIONAL),
                'id' => new external_value(PARAM_ALPHANUMEXT, 'Id of an answer', VALUE_OPTIONAL),
            ]), 'Messages of the history, oldest first'),
            'pendingactions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Id of the action waiting for confirmation'),
                'batchid' => new external_value(
                    PARAM_ALPHANUMEXT,
                    'Batch of the actions of the same answer, confirmed together; empty for an action alone',
                    VALUE_OPTIONAL
                ),
                'tool' => new external_value(PARAM_ALPHANUMEXT, 'Tool of the action'),
                'severity' => new external_value(PARAM_ALPHANUMEXT, 'Severity of the action'),
                'description' => new external_value(PARAM_RAW, 'Description of the action'),
                'details' => new external_value(PARAM_RAW, 'Data of the action'),
                'truncated' => new external_value(PARAM_BOOL, 'Whether the data was cut'),
                'count' => new external_value(PARAM_INT, 'Recipients of the messages', VALUE_OPTIONAL),
                'preview' => new external_value(PARAM_RAW, 'Beginning of the message', VALUE_OPTIONAL),
            ]), 'Cards of the actions waiting for confirmation'),
        ]);
    }
}
