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


namespace local_jedomi\output\admin;

use core_reportbuilder\system_report_factory;
use local_jedomi\local\service\feedback_service;
use local_jedomi\reportbuilder\local\helpers\filtered_ids;
use local_jedomi\reportbuilder\local\systemreports\feedback;

/**
 * Feedback tab of the Jedomi settings: four figures over the report of the answers users rated.
 *
 * The figures follow the filters of the report; the local_jedomi/admin/feedback module refreshes them when those
 * filters change.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var array{total: int, good: int, bad: int, withcomment: int} Figures from feedback_service::get_stats(). */
    protected array $stats;
    /** @var string HTML of the report. */
    protected string $report;

    /**
     * Store the figures and the report.
     *
     * @param array $stats Figures from feedback_service::get_stats().
     * @param string $report HTML of the report.
     */
    public function __construct(array $stats, string $report) {
        $this->stats = $stats;
        $this->report = $report;
    }

    /**
     * Build the tab: the report of the answers rated and the figures of the ratings that match its filters.
     *
     * @param \context $context Context of the report.
     * @return self
     */
    public static function for_context(\context $context): self {
        $report = system_report_factory::create(feedback::class, $context);
        return new self(feedback_service::get_stats(filtered_ids::sql($report)), $report->output());
    }

    /**
     * Figures as shown in the tab and sent by ajax/feedback_stats.php.
     *
     * @param array $stats Figures from feedback_service::get_stats().
     * @return array total, good, bad (with its percentage of the rated answers) and withcomment.
     */
    public static function export_indicators(array $stats): array {
        $percent = $stats['total'] > 0 ? (int) round($stats['bad'] * 100 / $stats['total']) : 0;
        return [
            'total' => (int) $stats['total'],
            'good' => (int) $stats['good'],
            'bad' => get_string('feedback_count_percent', 'local_jedomi', ['count' => (int) $stats['bad'], 'percent' => $percent]),
            'withcomment' => (int) $stats['withcomment'],
        ];
    }

    /**
     * Export the figures and the report for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        return self::export_indicators($this->stats) + ['report' => $this->report];
    }

    /**
     * Template of the tab.
     *
     * @param \renderer_base $renderer Renderer used to render the tab.
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/admin/feedback_tab';
    }
}
