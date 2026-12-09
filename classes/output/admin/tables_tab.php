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
 * Tables tab of the Jedomi settings: the database tables the AI may query.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tables_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var array Page of the table from table_settings_service::get_table(). */
    protected array $table;
    /** @var string[] Components for the component filter. */
    protected array $components;
    /** @var string Current name search. */
    protected string $search;
    /** @var string Current component filter. */
    protected string $component;
    /** @var int Current page size. */
    protected int $perpage;

    /**
     * Store the table and the current filters.
     *
     * @param array $table Page of the table from table_settings_service::get_table().
     * @param string[] $components Components for the component filter.
     * @param string $search Current name search.
     * @param string $component Current component filter; empty for all.
     * @param int $perpage Current page size.
     */
    public function __construct(array $table, array $components, string $search, string $component, int $perpage) {
        $this->table = $table;
        $this->components = $components;
        $this->search = $search;
        $this->component = $component;
        $this->perpage = $perpage;
    }

    /**
     * Export the filters, the rows and the pagination for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $components = [];
        foreach ($this->components as $component) {
            $components[] = ['value' => $component, 'selected' => $component === $this->component];
        }
        $perpageoptions = [];
        foreach (admin_settings_service::WS_PERPAGE_OPTIONS as $option) {
            $perpageoptions[] = ['value' => $option, 'selected' => $option === $this->perpage];
        }
        $pagination = apis_tab::export_pagination($this->table['page'], $this->table['pages'], $this->table['total']);

        return [
            'actionurl' => (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'tables']))->out(false),
            'sesskey' => sesskey(),
            'hascomponent' => $this->component !== '',
            'component' => $this->component,
            'search' => $this->search,
            'components' => $components,
            'perpageoptions' => $perpageoptions,
            'countall' => $this->table['count_all'],
            'rows' => array_values($this->table['rows']),
            'hasrows' => !empty($this->table['rows']),
            'pagination' => $pagination,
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
