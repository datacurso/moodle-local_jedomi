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

/**
 * Tables tab of the Jedomi settings: the database tables the AI may query.
 *
 * The tables are listed by the database tables system report; this tab adds the form that allows or blocks the selected
 * rows and the one that allows or blocks every table of a component.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tables_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var string HTML of the tables report. */
    protected string $report;
    /** @var string[] Components that have tables. */
    protected array $components;
    /** @var int Number of tables in the database. */
    protected int $countall;

    /**
     * Store the report, the components and the number of tables.
     *
     * @param string $report HTML of the tables report.
     * @param string[] $components Components that have tables in this site.
     * @param int $countall Number of tables in the database.
     */
    public function __construct(string $report, array $components, int $countall) {
        $this->report = $report;
        $this->components = $components;
        $this->countall = $countall;
    }

    /**
     * Export the bulk forms and the report for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $components = [];
        foreach ($this->components as $component) {
            $components[] = ['value' => $component];
        }

        return [
            'actionurl' => (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'tables']))->out(false),
            'sesskey' => sesskey(),
            'hasrole' => false,
            'selectionlabel' => get_string('tables_selection_label', 'local_jedomi'),
            'selectionbuttons' => [
                ['state' => 'allow', 'label' => get_string('tables_allow_selected', 'local_jedomi'), 'primary' => true],
                ['state' => 'block', 'label' => get_string('tables_block_selected', 'local_jedomi'), 'primary' => false],
            ],
            'componentlabel' => get_string('ws_bulk_label', 'local_jedomi'),
            'componentbuttons' => [
                ['state' => 'allow', 'label' => get_string('tables_allow_all', 'local_jedomi'), 'primary' => true],
                ['state' => 'block', 'label' => get_string('tables_block_all', 'local_jedomi'), 'primary' => false],
            ],
            'components' => $components,
            'countall' => $this->countall,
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
        return 'local_jedomi/admin/tables_tab';
    }
}
