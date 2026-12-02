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
use local_jedomi\local\service\admin_settings_service;
use local_jedomi\whatsapp\manager;

/**
 * Turns the WhatsApp channel on or off (local_jedomi_set_whatsapp_enabled).
 *
 * Called from the "Integrations" tab of the Jedomi settings page through core/ajax when the "Enable WhatsApp
 * integration" switch of the WhatsApp card is toggled, as the Telegram one is. The channel is turned on only when every
 * Cloud API credential is saved.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_whatsapp_enabled extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'enabled' => new external_value(PARAM_BOOL, 'Whether the WhatsApp channel should be on'),
        ]);
    }

    /**
     * Store the switch state and return the stored one, with whether every credential is saved.
     *
     * @param bool $enabled Whether the WhatsApp channel should be on.
     * @return array
     */
    public static function execute(bool $enabled): array {
        $params = self::validate_parameters(self::execute_parameters(), ['enabled' => $enabled]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        return [
            'enabled' => admin_settings_service::set_whatsapp_enabled($params['enabled']),
            'configured' => manager::is_configured(),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'enabled' => new external_value(PARAM_BOOL, 'Stored state of the WhatsApp channel'),
            'configured' => new external_value(PARAM_BOOL, 'Whether every Cloud API credential is saved'),
        ]);
    }
}
