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


namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\system_report;
use lang_string;
use local_jedomi\reportbuilder\local\entities\feedback as feedback_entity;

/**
 * System report of the Feedback tab: the answers users rated, with their comment.
 *
 * Renders {local_jedomi_feedback} with the Report Builder framework, providing filters (date, rating and user), sorting,
 * pagination and download. The table keeps no course, so there is no filter by course.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends system_report {
    /**
     * Initialise the report: main table, entities, columns and filters.
     */
    protected function initialise(): void {
        $entitymain = new feedback_entity();
        $mainalias = $entitymain->get_table_alias('local_jedomi_feedback');
        $this->set_main_table('local_jedomi_feedback', $mainalias);
        $this->add_entity($entitymain);

        $entityuser = new user();
        $useralias = $entityuser->get_table_alias('user');
        $this->add_entity($entityuser
            ->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$mainalias}.userid"));

        $this->set_default_per_page(10);
        $this->add_columns_from_entities([
            'feedback:timecreated',
            'user:fullname',
            'feedback:rating',
            'feedback:messagetext',
            'feedback:feedbackcomment',
        ]);
        $this->get_column('user:fullname')->set_title(new lang_string('feedback_user', 'local_jedomi'));

        $this->add_filters_from_entities([
            'feedback:timecreated',
            'feedback:rating',
            'user:fullname',
        ]);
        $this->get_filter('user:fullname')->set_header(new lang_string('feedback_user', 'local_jedomi'));

        $this->set_initial_sort_column('feedback:timecreated', SORT_DESC);
        $this->set_downloadable(true, static::get_name());
    }

    /**
     * Validate access to view this report.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('moodle/site:config', $this->get_context());
    }

    /**
     * Get the visible name of the report.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('tab_feedback', 'local_jedomi');
    }
}
