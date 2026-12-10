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

namespace local_jedomi\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use local_jedomi\local\service\feedback_service;

/**
 * Rating entity for the ratings report of the Ratings tab.
 *
 * Backed by {local_jedomi_feedback}. The anonymisation levels of the Privacy tab govern what text is stored with a
 * rating ("Feedback only" stores no answer text), so an answer stored without text shows a dash.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends base {
    /** @var int Longest answer excerpt shown in the report, in characters. */
    public const EXCERPT_LENGTH = 160;

    /**
     * Database tables that this entity uses.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            feedback_service::TABLE,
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
     * Readable labels of the ratings, by value.
     *
     * @return string[]
     */
    public static function rating_options(): array {
        return [
            feedback_service::RATING_GOOD => get_string('ratings_rating_good', 'local_jedomi'),
            feedback_service::RATING_BAD => get_string('ratings_rating_bad', 'local_jedomi'),
        ];
    }

    /**
     * Returns the list of all available columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $tablealias = $this->get_table_alias(feedback_service::TABLE);

        $columns = [];

        // Date column.
        $columns[] = (new column(
            'timecreated',
            new lang_string('ratings_col_date', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$tablealias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                return userdate((int) $value, get_string('strftimedatetimeshort', 'core_langconfig'));
            });

        // Rating column: green for a helpful answer, red for one that needs improvement.
        $columns[] = (new column(
            'rating',
            new lang_string('ratings_col_rating', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$tablealias}.rating")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                $good = $value === feedback_service::RATING_GOOD;
                $label = self::rating_options()[$good ? feedback_service::RATING_GOOD : feedback_service::RATING_BAD];
                return \html_writer::span($label, $good ? 'badge badge-success bg-success' : 'badge badge-danger bg-danger');
            });

        // Answer column: plain text excerpt of the rated answer.
        $columns[] = (new column(
            'answer',
            new lang_string('ratings_col_answer', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$tablealias}.messagetext")
            ->add_callback(static function ($value): string {
                $text = trim(strip_tags((string) $value));
                return $text === '' ? '-' : s(shorten_text($text, self::EXCERPT_LENGTH, true));
            });

        // Comment column: the user's own words, escaped.
        $columns[] = (new column(
            'comment',
            new lang_string('ratings_col_comment', 'local_jedomi'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_LONGTEXT)
            ->add_field("{$tablealias}.feedbackcomment")
            ->add_callback(static function ($value): string {
                $comment = trim((string) $value);
                return $comment === '' ? '-' : s($comment);
            });

        return $columns;
    }

    /**
     * Returns the list of all available filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $tablealias = $this->get_table_alias(feedback_service::TABLE);

        $filters = [];

        // Rating filter.
        $filters[] = (new filter(
            select::class,
            'rating',
            new lang_string('ratings_col_rating', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.rating"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static fn(): array => self::rating_options());

        // Date filter.
        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('ratings_col_date', 'local_jedomi'),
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

        // Comment filter: whether the rating has a comment, or the words it contains.
        $filters[] = (new filter(
            text::class,
            'comment',
            new lang_string('ratings_col_comment', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.feedbackcomment"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([
                text::ANY_VALUE,
                text::IS_NOT_EMPTY,
                text::IS_EMPTY,
                text::CONTAINS,
            ]);

        return $filters;
    }
}
