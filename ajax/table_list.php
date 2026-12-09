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

/**
 * AJAX endpoint: one page of the table list of the Tables tab, as JSON data.
 *
 * Called by the local_jedomi/admin/tables module when the filters or the page change. The rows are rendered in the
 * browser with the local_jedomi/admin/table_list template.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');

use local_jedomi\local\service\table_settings_service;
use local_jedomi\output\admin\apis_tab;

require_login(null, false);
require_sesskey();
require_capability('moodle/site:config', context_system::instance());

$component = optional_param('component', '', PARAM_COMPONENT);
$table = table_settings_service::get_table(
    optional_param('search', '', PARAM_TEXT),
    $component,
    optional_param('page', 1, PARAM_INT),
    optional_param('perpage', 25, PARAM_INT)
);

echo json_encode([
    'component' => $component,
    'rows' => $table['rows'],
    'hasrows' => !empty($table['rows']),
    'pagination' => apis_tab::export_pagination($table['page'], $table['pages'], $table['total']),
]);
