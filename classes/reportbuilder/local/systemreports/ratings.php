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

namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use lang_string;
use local_jedomi\local\service\feedback_service;
use local_jedomi\reportbuilder\local\entities\feedback;

/**
 * Ratings system report of the Ratings tab.
 *
 * Renders {local_jedomi_feedback} with the Report Builder framework, providing filters, pagination, sorting and
 * download. Only the ratings of logged-in users are listed: the guest user and ratings without a user are left out.
 * The user who rated is shown by name, linked to the profile.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ratings extends system_report {
    /**
     * Initialise the report: main table, entities, columns and filters.
     */
    protected function initialise(): void {
        global $CFG;

        $entitymain = new feedback();
        $mainalias = $entitymain->get_table_alias(feedback_service::TABLE);

        $this->set_main_table(feedback_service::TABLE, $mainalias);
        $this->add_entity($entitymain);
        $this->add_base_fields("{$mainalias}.id");
        $this->set_default_per_page(25);

        $guestparam = database::generate_param_name();
        $this->add_base_condition_sql(
            "{$mainalias}.userid > 0 AND {$mainalias}.userid <> :{$guestparam}",
            [$guestparam => (int) $CFG->siteguest]
        );

        // Join the core user entity for the name of the user who rated.
        $entityuser = new user();
        $useralias = $entityuser->get_table_alias('user');
        $this->add_entity($entityuser->add_join(
            "JOIN {user} {$useralias} ON {$useralias}.id = {$mainalias}.userid"
        ));

        $this->add_columns_from_entities([
            'feedback:timecreated',
            'user:fullnamewithlink',
            'feedback:rating',
            'feedback:answer',
            'feedback:comment',
        ]);
        $this->get_column('user:fullnamewithlink')->set_title(new lang_string('ratings_col_user', 'local_jedomi'));

        $this->add_filters_from_entities([
            'feedback:rating',
            'feedback:timecreated',
            'user:fullname',
            'feedback:comment',
        ]);
        $this->get_filter('user:fullname')->set_header(new lang_string('ratings_col_user', 'local_jedomi'));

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
        return get_string('ratings_heading', 'local_jedomi');
    }
}
