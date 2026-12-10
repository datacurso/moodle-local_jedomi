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
use local_jedomi\local\service\feedback_service;
use local_jedomi\reportbuilder\local\helpers\filtered_ids;
use local_jedomi\reportbuilder\local\systemreports\ratings;

/**
 * Ratings tab of the Jedomi settings: a summary of the ratings logged-in users gave to the answers and the ratings
 * report, newest first.
 *
 * The summary counts the ratings that match the filters of the report; the local_jedomi/admin/ratings module refreshes
 * it when those filters change. The user who rated is shown by name, linked to the profile. The anonymisation levels of
 * the Privacy tab govern what reaches the AI service and what text is stored with a rating ("Feedback only" stores no
 * answer text); none of them hides from administrators who rated.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ratings_tab implements \core\output\named_templatable, \renderable, \templatable {
    /** @var array Counts from feedback_service::summary(). */
    protected array $summary;
    /** @var string HTML of the ratings report. */
    protected string $report;

    /**
     * Store the summary and the report.
     *
     * @param array $summary Counts from feedback_service::summary().
     * @param string $report HTML of the ratings report.
     */
    public function __construct(array $summary, string $report) {
        $this->summary = $summary;
        $this->report = $report;
    }

    /**
     * Build the tab as the settings page shows it: the ratings report and the summary of the ratings it shows with the
     * filters the current user saved.
     *
     * @param \context $context Context of the report.
     * @return self
     */
    public static function create(\context $context): self {
        $report = system_report_factory::create(ratings::class, $context);
        return new self(feedback_service::summary(filtered_ids::sql($report)), $report->output());
    }

    /**
     * Summary as shown in the tab and sent by ajax/ratings_stats.php.
     *
     * @param array $summary Counts from feedback_service::summary().
     * @return array total, good, bad and percentgood (formatted).
     */
    public static function export_summary(array $summary): array {
        return [
            'total' => (int) $summary['total'],
            'good' => (int) $summary['good'],
            'bad' => (int) $summary['bad'],
            'percentgood' => format_float((float) $summary['percentgood'], 1) . '%',
        ];
    }

    /**
     * Export the summary and the report for the template.
     *
     * @param \renderer_base $output Renderer used to render the tab.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        return self::export_summary($this->summary) + ['report' => $this->report];
    }

    /**
     * Template of the tab.
     *
     * @param \renderer_base $renderer Renderer used to render the tab.
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/admin/ratings_tab';
    }
}
