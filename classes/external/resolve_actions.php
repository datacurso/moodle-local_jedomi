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

use local_jedomi\plugin_state;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_jedomi\local\service\pending_action_service;

/**
 * Confirms or cancels together the actions the web chat holds for the current user from one answer
 * (local_jedomi_resolve_actions).
 *
 * Called from the sidebar through core/ajax, which checks the session key. Only the user's own actions of the batch are
 * resolved, each one with every check of local_jedomi_resolve_action, one after the other; a failure does not stop the
 * others.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resolve_actions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch of the actions held from one answer'),
            'confirm' => new external_value(PARAM_BOOL, 'True to run the actions, false to cancel them'),
            'keyword' => new external_value(
                PARAM_TEXT,
                'Confirmation keyword typed by the user (batches with a critical action)',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Confirm or cancel the actions of the batch.
     *
     * @param string $batchid Batch id.
     * @param bool $confirm True to run them, false to cancel them.
     * @param string $keyword Confirmation keyword typed by the user, required when one action is critical.
     * @return array
     */
    public static function execute(string $batchid, bool $confirm, string $keyword = ''): array {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['batchid' => $batchid, 'confirm' => $confirm, 'keyword' => $keyword]
        );

        plugin_state::require_enabled();

        $context = \context_user::instance($USER->id);
        self::validate_context($context);
        if (isguestuser() || !isloggedin()) {
            throw new \require_login_exception('Guests cannot resolve actions');
        }

        return pending_action_service::resolve_batch(
            (string) $params['batchid'],
            (int) $USER->id,
            (bool) $params['confirm'],
            (string) $params['keyword']
        );
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'results' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Pending action id'),
                'status' => new external_value(PARAM_ALPHA, 'executed, cancelled or failed'),
                'message' => new external_value(PARAM_TEXT, 'Short result for the user'),
                'result' => new external_value(
                    PARAM_TEXT,
                    'Short result of a confirmed web service call for the model; empty otherwise',
                    VALUE_OPTIONAL
                ),
            ]), 'Result of each action, in the order they were held'),
            'executed' => new external_value(PARAM_INT, 'Actions run'),
            'failed' => new external_value(PARAM_INT, 'Actions that failed or could not be resolved'),
            'cancelled' => new external_value(PARAM_INT, 'Actions cancelled'),
        ]);
    }
}
