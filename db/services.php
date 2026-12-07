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
 * Web Service function and service definitions for local_jedomi CompanionWS.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_jedomi_save_feedback' => [
        'classname'    => 'local_jedomi\external\save_feedback',
        'methodname'   => 'execute',
        'description'  => 'Store the current user\'s rating of a Jedomi answer.',
        'type'         => 'write',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_resolve_action' => [
        'classname'    => 'local_jedomi\external\resolve_action',
        'methodname'   => 'execute',
        'description'  => 'Confirm or cancel an action the Jedomi chat is waiting to run for the current user.',
        'type'         => 'write',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_set_telegram_enabled' => [
        'classname'    => 'local_jedomi\external\set_telegram_enabled',
        'methodname'   => 'execute',
        'description'  => 'Enable or disable the Telegram integration from the Jedomi settings page switch.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_set_whatsapp_enabled' => [
        'classname'    => 'local_jedomi\external\set_whatsapp_enabled',
        'methodname'   => 'execute',
        'description'  => 'Turn the WhatsApp channel on or off from the Jedomi settings page switch.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_get_ws_table' => [
        'classname'    => 'local_jedomi\external\get_ws_table',
        'methodname'   => 'execute',
        'description'  => 'One page of the web service table of the APIs tab of the Jedomi settings page.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_get_conversation' => [
        'classname'    => 'local_jedomi\external\get_conversation',
        'methodname'   => 'execute',
        'description'  => 'Conversation history of the Jedomi panel and the actions waiting for confirmation.',
        'type'         => 'read',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_update_conversation' => [
        'classname'    => 'local_jedomi\external\update_conversation',
        'methodname'   => 'execute',
        'description'  => 'Append a message to, undo the last question of or clear the conversation history of the Jedomi panel.',
        'type'         => 'write',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_verify_custom_service' => [
        'classname'    => 'local_jedomi\external\verify_custom_service',
        'methodname'   => 'execute',
        'description'  => 'Check that an address and key answer as an OpenAI-compatible AI service (GET /v1/models).',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'loginrequired' => true,
    ],
    'local_jedomi_execute_sql' => [
        'classname'    => 'local_jedomi\external\execute_sql',
        'methodname'   => 'execute',
        'description'  => 'Execute a read-only SELECT query on the Moodle database.',
        'type'         => 'read',
        'capabilities' => 'local/jedomi:companion_api',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_run_task' => [
        'classname'    => 'local_jedomi\external\run_task',
        'methodname'   => 'execute',
        'description'  => 'Trigger a Moodle scheduled task by class name.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_purge_caches' => [
        'classname'    => 'local_jedomi\external\purge_caches',
        'methodname'   => 'execute',
        'description'  => 'Purge all Moodle caches.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_extract_schema' => [
        'classname'    => 'local_jedomi\external\extract_schema',
        'methodname'   => 'execute',
        'description'  => 'Extract the complete Moodle database schema as JSON.',
        'type'         => 'read',
        'capabilities' => 'local/jedomi:companion_api',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_validate_password' => [
        'classname'    => 'local_jedomi\external\validate_password',
        'methodname'   => 'execute',
        'description'  => 'Validate a password against the Moodle site password policy.',
        'type'         => 'read',
        'capabilities' => 'local/jedomi:companion_api',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_get_site_config' => [
        'classname'    => 'local_jedomi\external\get_site_config',
        'methodname'   => 'execute',
        'description'  => 'Return a pre-approved subset of Moodle site configuration values.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_read_file' => [
        'classname'    => 'local_jedomi\external\read_file',
        'methodname'   => 'execute',
        'description'  => 'Read a Moodle source file for diagnostic purposes. Blocked paths and whitelist enforced.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_set_site_config' => [
        'classname'    => 'local_jedomi\external\set_site_config',
        'methodname'   => 'execute',
        'description'  => 'Write an allowlisted Moodle site config value. Any other key is refused.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
    'local_jedomi_search_courses' => [
        'classname'    => 'local_jedomi\external\search_courses',
        'methodname'   => 'execute',
        'description'  => 'Search courses by name for the Jedomi course-availability chip selector.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
    ],
    'local_jedomi_ws_execute' => [
        'classname'    => 'local_jedomi\external\ws_execute',
        'methodname'   => 'execute',
        'description'  => 'Execute a Moodle web service function on behalf of the user.',
        'type'         => 'write',
        'capabilities' => 'local/jedomi:companion_api',
        'ajax'         => false,
        'services'     => ['local_jedomi_companion'],
    ],
];

$services = [
    'local_jedomi_companion' => [
        'name'          => 'Jedomi Companion API',
        'functions'     => [
            'local_jedomi_execute_sql',
            'local_jedomi_run_task',
            'local_jedomi_purge_caches',
            'local_jedomi_extract_schema',
            'local_jedomi_validate_password',
            'local_jedomi_get_site_config',
            'local_jedomi_set_site_config',
            'local_jedomi_read_file',
            'local_jedomi_ws_execute',
        ],
        'enabled'       => 1,
        'shortname'     => 'local_jedomi_companion',
        'downloadfiles' => 0,
        'uploadfiles'   => 0,
        'restrictedusers' => 1,
    ],
];
