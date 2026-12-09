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
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use local_jedomi\local\service\table_settings_service;
use local_jedomi\schema\table_access;
use local_jedomi\schema\table_components;

/**
 * Database table entity for the tables report of the Tables tab.
 *
 * The list of the tables of the database is not a table, and a system report needs a real main table, so the report
 * is anchored on the one-row condition of {config} and this entity joins a derived table that holds one row per
 * database table: its name, its component and whether the AI may use it. The derived table is a UNION ALL of constant
 * rows, which MySQL and PostgreSQL both accept. Every value in it is checked against a fixed pattern first, so nothing
 * but names made of lowercase letters, digits and underscores reaches the SQL.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class db_table extends base {
    /** @var string Pattern of the names that may be written in the derived table. */
    private const SAFE_NAME = '/^[a-z0-9_]+$/';

    /**
     * Database tables that this entity uses: the anchor of the report and the derived table of the database tables.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            'config',
            'local_jedomi_dbtables',
        ];
    }

    /**
     * The default title for this entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entity_db_table', 'local_jedomi');
    }

    /**
     * Alias of the derived table with one row per database table.
     *
     * @return string
     */
    public function get_tables_alias(): string {
        return $this->get_table_alias('local_jedomi_dbtables');
    }

    /**
     * Join that adds one row per database table to the anchor row of the report.
     *
     * @return string
     */
    public function get_tables_join(): string {
        $rows = [];
        foreach (table_settings_service::all_tables() as $table) {
            if (!preg_match(self::SAFE_NAME, $table)) {
                continue;
            }
            $component = table_components::component_of($table);
            if (!preg_match(self::SAFE_NAME, $component)) {
                $component = table_components::UNKNOWN;
            }
            $allowed = table_access::is_allowed($table) ? 1 : 0;
            $rows[] = "SELECT '{$table}' AS name, '{$component}' AS component, {$allowed} AS allowed";
        }
        if (empty($rows)) {
            $rows[] = "SELECT 'none' AS name, 'none' AS component, 0 AS allowed WHERE 1 = 0";
        }
        return 'JOIN (' . implode(' UNION ALL ', $rows) . ') ' . $this->get_tables_alias() . ' ON 1 = 1';
    }

    /**
     * Initialise the entity, adding all columns and filters.
     *
     * @return base
     */
    public function initialise(): base {
        $this->add_join($this->get_tables_join());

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
        $alias = $this->get_tables_alias();

        $columns = [];

        $columns[] = (new column('name', new lang_string('tables_name', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.name")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => \html_writer::tag('code', s((string) $value)));

        $columns[] = (new column('component', new lang_string('ws_component', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.component")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => \html_writer::span(
                s((string) $value),
                'badge badge-secondary bg-secondary'
            ));

        $columns[] = (new column('allowed', new lang_string('tables_allowed_column', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.allowed")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => (int) $value === 1
                ? \html_writer::span(get_string('tables_allowed', 'local_jedomi'), 'badge badge-success bg-success')
                : \html_writer::span(get_string('tables_blocked', 'local_jedomi'), 'badge badge-secondary bg-secondary'));

        return $columns;
    }

    /**
     * Returns the list of all available filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_tables_alias();

        $filters = [];

        $filters[] = (new filter(
            select::class,
            'component',
            new lang_string('ws_component', 'local_jedomi'),
            $this->get_entity_name(),
            "{$alias}.component"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                $components = table_settings_service::get_components();
                return array_combine($components, $components);
            });

        $filters[] = (new filter(
            text::class,
            'name',
            new lang_string('tables_name', 'local_jedomi'),
            $this->get_entity_name(),
            "{$alias}.name"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([text::ANY_VALUE, text::CONTAINS, text::IS_EQUAL_TO, text::STARTS_WITH]);

        $filters[] = (new filter(
            select::class,
            'allowed',
            new lang_string('tables_allowed_column', 'local_jedomi'),
            $this->get_entity_name(),
            "{$alias}.allowed"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static fn(): array => [
                1 => get_string('tables_allowed', 'local_jedomi'),
                0 => get_string('tables_blocked', 'local_jedomi'),
            ]);

        return $filters;
    }
}
