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

namespace local_jedomi\output\admin;

use local_jedomi\local\service\admin_settings_service;

/**
 * APIs tab of the Jedomi settings: the web services each role may call through the chat.
 *
 * The functions are listed by the web service functions system report; this tab adds the role pills (the report
 * parameter), the form that enables or disables the selected rows and the one that enables or disables a whole component.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apis_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var string Role key whose list is shown. */
    protected string $role;
    /** @var string HTML of the functions report. */
    protected string $report;
    /** @var string[] Components for the whole component form. */
    protected array $components;

    /**
     * Store the role, the report and the components.
     *
     * @param string $role Role key whose list is shown.
     * @param string $report HTML of the functions report of that role.
     * @param string[] $components Components that declare web service functions.
     */
    public function __construct(string $role, string $report, array $components) {
        $this->role = $role;
        $this->report = $report;
        $this->components = $components;
    }

    /**
     * Export the role pills, the bulk forms and the report for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $roles = [];
        foreach (admin_settings_service::WS_ROLES as $key) {
            $url = new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'apis', 'role' => $key]);
            $roles[] = ['key' => $key, 'label' => get_string('api_role_' . $key, 'local_jedomi'), 'url' => $url->out(false),
                'active' => $key === $this->role];
        }
        $components = [];
        foreach ($this->components as $component) {
            $components[] = ['value' => $component];
        }

        return [
            'role' => $this->role,
            'rolelabel' => get_string('api_role_' . $this->role, 'local_jedomi'),
            'actionurl' => (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'apis', 'role' => $this->role]))
                ->out(false),
            'sesskey' => sesskey(),
            'hasrole' => true,
            'selectionlabel' => get_string('ws_selection_label', 'local_jedomi'),
            'selectionbuttons' => [
                ['state' => 'enable', 'label' => get_string('ws_enable_selected', 'local_jedomi'), 'primary' => true],
                ['state' => 'disable', 'label' => get_string('ws_disable_selected', 'local_jedomi'), 'primary' => false],
            ],
            'componentlabel' => get_string('ws_bulk_label', 'local_jedomi'),
            'componentbuttons' => [
                ['state' => 'enable', 'label' => get_string('ws_enable_all', 'local_jedomi'), 'primary' => true],
                ['state' => 'disable', 'label' => get_string('ws_disable_all', 'local_jedomi'), 'primary' => false],
            ],
            'roles' => $roles,
            'components' => $components,
            'report' => $this->report,
        ];
    }

    /**
     * Template of the tab.
     *
     * @param \renderer_base $renderer Renderer used to render the tab.
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/admin/apis_tab';
    }
}
