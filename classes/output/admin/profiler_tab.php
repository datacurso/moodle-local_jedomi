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

use core_reportbuilder\system_report_factory;
use local_jedomi\reportbuilder\local\helpers\filtered_ids;
use local_jedomi\reportbuilder\local\systemreports\query_log;
use local_jedomi\reportbuilder\local\systemreports\query_log_aggregate;

/**
 * Profiler tab of the Jedomi settings: indicators of the queries of every channel (agents, previews, web chat,
 * Telegram and companion), and one of two reports chosen with a selector: the queries grouped by text or the recent
 * queries log.
 *
 * The indicators follow the filters of the recent queries report; the local_jedomi/admin/profiler module refreshes
 * them when those filters change. The view is the "view" parameter of the page, so the paging, sorting and filters of
 * Report Builder keep working and the view survives a reload.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profiler_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var string View with the queries grouped by text (default). */
    public const VIEW_GROUPED = 'grouped';
    /** @var string View with the log of the recent queries. */
    public const VIEW_RECENT = 'recent';
    /** @var string[] Views a user may ask for. */
    public const VIEWS = [self::VIEW_GROUPED, self::VIEW_RECENT];

    /** @var \stdClass Indicators from query_profiler::get_aggregate(). */
    protected \stdClass $aggregate;
    /** @var string View shown. */
    protected string $view;
    /** @var string HTML of the report of the view. */
    protected string $report;
    /** @var \moodle_url Address of the tab, without the view. */
    protected \moodle_url $url;

    /**
     * Store the indicators and the report of the view.
     *
     * @param \stdClass $aggregate Indicators from query_profiler::get_aggregate().
     * @param string $view View shown, one of self::VIEWS.
     * @param string $report HTML of the report of the view.
     * @param \moodle_url $url Address of the tab, without the view parameter.
     */
    public function __construct(\stdClass $aggregate, string $view, string $report, \moodle_url $url) {
        $this->aggregate = $aggregate;
        $this->view = self::resolve_view($view);
        $this->report = $report;
        $this->url = $url;
    }

    /**
     * The view to show for the value of the view parameter: the grouped view unless it is a known view.
     *
     * @param string $requested Value of the view parameter.
     * @return string One of self::VIEWS.
     */
    public static function resolve_view(string $requested): string {
        return in_array($requested, self::VIEWS, true) ? $requested : self::VIEW_GROUPED;
    }

    /**
     * Build the tab for a view, creating and rendering only the report of that view.
     *
     * The indicators follow the filters of the recent queries report, so that report is created (not rendered) in
     * both views.
     *
     * @param string $requested Value of the view parameter.
     * @param \context $context Context of the reports.
     * @param \moodle_url $url Address of the tab, without the view parameter.
     * @return self
     */
    public static function for_view(string $requested, \context $context, \moodle_url $url): self {
        $view = self::resolve_view($requested);
        $recent = system_report_factory::create(query_log::class, $context);
        $report = $view === self::VIEW_RECENT ? $recent : system_report_factory::create(query_log_aggregate::class, $context);
        return new self(
            \local_jedomi\agent\query_profiler::get_aggregate(null, ['idsql' => filtered_ids::sql($recent)]),
            $view,
            $report->output(),
            $url
        );
    }

    /**
     * View shown.
     *
     * @return string One of self::VIEWS.
     */
    public function get_view(): string {
        return $this->view;
    }

    /**
     * Indicators as shown in the tab and sent by ajax/profiler_stats.php.
     *
     * @param \stdClass $aggregate Indicators from query_profiler::get_aggregate().
     * @return array total, slow, avg and max.
     */
    public static function export_indicators(\stdClass $aggregate): array {
        return [
            'total' => (int) $aggregate->total_queries,
            'slow' => (int) $aggregate->slow_queries,
            'avg' => get_string('query_profiler_ms', 'local_jedomi', format_float((float) $aggregate->avg_duration_ms, 2)),
            'max' => get_string('query_profiler_ms', 'local_jedomi', format_float((float) $aggregate->max_duration_ms, 2)),
        ];
    }

    /**
     * Selector of the view: a single select that goes to the same tab with the chosen view.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return string HTML of the selector.
     */
    private function render_selector(\renderer_base $output): string {
        $options = [];
        $selected = null;
        foreach (self::VIEWS as $view) {
            $url = new \moodle_url($this->url, ['view' => $view]);
            $options[$url->out(false)] = get_string('query_profiler_view_' . $view, 'local_jedomi');
            if ($view === $this->view) {
                $selected = $url->out(false);
            }
        }
        $select = new \url_select($options, $selected, null, 'local_jedomi_profiler_view');
        $select->set_label(get_string('query_profiler_view', 'local_jedomi'), ['class' => 'mr-2 me-2 font-weight-bold fw-bold']);
        return $output->render($select);
    }

    /**
     * Export the indicators, the view selector and the report for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        return self::export_indicators($this->aggregate) + [
            'viewselector' => $this->render_selector($output),
            'isgrouped' => $this->view === self::VIEW_GROUPED,
            'isrecent' => $this->view === self::VIEW_RECENT,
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
        return 'local_jedomi/admin/profiler_tab';
    }
}
