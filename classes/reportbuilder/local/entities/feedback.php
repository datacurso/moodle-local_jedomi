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


namespace local_jedomi\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use local_jedomi\local\service\feedback_service;

/**
 * Answer rating entity for the report of the Feedback tab.
 *
 * Backed by {local_jedomi_feedback}: one row for each answer a user rated as helpful or as needing improvement.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends base {
    /** @var int Longest part of the rated answer and of the comment shown in the report, in characters. */
    private const SHORT_LENGTH = 120;

    /**
     * Database tables that this entity uses.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            'local_jedomi_feedback',
        ];
    }

    /**
     * The default title for this entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entity_feedback', 'local_jedomi');
    }

    /**
     * Initialise the entity, adding all columns and filters.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }

        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }

        return $this;
    }

    /**
     * Returns the list of all available columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $tablealias = $this->get_table_alias('local_jedomi_feedback');

        $columns = [];

        $columns[] = (new column(
            'timecreated',
            new lang_string('feedback_date', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$tablealias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                return userdate((int) $value, get_string('strftimedatetime', 'core_langconfig'));
            });

        $columns[] = (new column(
            'rating',
            new lang_string('feedback_rating', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$tablealias}.rating")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                $good = $value === feedback_service::RATING_GOOD;
                return \html_writer::span(
                    get_string($good ? 'action_helpful' : 'action_improve', 'local_jedomi'),
                    $good ? 'badge badge-success bg-success' : 'badge badge-warning bg-warning'
                );
            });

        $columns[] = (new column(
            'messagetext',
            new lang_string('feedback_answer', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$tablealias}.messagetext")
            ->add_callback(static function ($value): string {
                return s(shorten_text((string) $value, self::SHORT_LENGTH));
            });

        $columns[] = (new column(
            'feedbackcomment',
            new lang_string('feedback_comment_column', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$tablealias}.feedbackcomment")
            ->add_callback(static function ($value): string {
                return s(shorten_text((string) $value, self::SHORT_LENGTH));
            });

        return $columns;
    }

    /**
     * Returns the list of all available filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $tablealias = $this->get_table_alias('local_jedomi_feedback');

        $filters = [];

        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('feedback_date', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.timecreated"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([
                date::DATE_ANY,
                date::DATE_RANGE,
                date::DATE_PREVIOUS,
                date::DATE_CURRENT,
            ]);

        $filters[] = (new filter(
            select::class,
            'rating',
            new lang_string('feedback_rating', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.rating"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                return [
                    feedback_service::RATING_GOOD => get_string('action_helpful', 'local_jedomi'),
                    feedback_service::RATING_BAD => get_string('action_improve', 'local_jedomi'),
                ];
            });

        return $filters;
    }
}
