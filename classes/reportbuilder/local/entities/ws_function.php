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
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;
use local_jedomi\local\service\admin_settings_service;
use local_jedomi\local\service\ws_catalog;
use local_jedomi\reportbuilder\local\filters\ws_role;

/**
 * Web service function entity for the functions report of the APIs tab.
 *
 * Backed by {external_functions}. The role whose list is shown (a filter of the report's filters menu) is set before the
 * entity is added to the report: the
 * enabled state of each function comes from the list of that role, stored as a JSON setting, so it is turned into a SQL
 * IN list of the names in it. The type of each function (read or write) is declared in the db/services.php of its
 * component, so it is turned into an IN list of the names of the write functions.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ws_function extends base {
    /** @var string Role key whose list is shown. */
    private string $role = 'admin';

    /** @var ws_catalog|null Types and descriptions of the functions. */
    private ?ws_catalog $catalog = null;

    /**
     * Set the role whose list is shown; an unknown key is treated as the administrator.
     *
     * @param string $role Role key.
     * @return static
     */
    public function set_role(string $role): static {
        $this->role = admin_settings_service::normalise_ws_role($role);
        return $this;
    }

    /**
     * Database tables that this entity uses.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [
            'external_functions',
        ];
    }

    /**
     * The default title for this entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entity_ws_function', 'local_jedomi');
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
            $this->add_filter($filter);
            // The role chooses the list the enabled column reads; it is not a condition for custom reports.
            if ($filter->get_name() !== 'role') {
                $this->add_condition($filter);
            }
        }

        return $this;
    }

    /**
     * Types and descriptions of the functions, read once.
     *
     * @return ws_catalog
     */
    private function catalog(): ws_catalog {
        if ($this->catalog === null) {
            $this->catalog = new ws_catalog();
        }
        return $this->catalog;
    }

    /**
     * SQL that gives 1 for the functions the role may call and 0 for the others.
     *
     * @return array [string $sql, array $params]
     */
    private function enabled_sql(): array {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        // Before the first save the administrator can run every function.
        if (\local_jedomi_role_has_full_ws_access($this->role)) {
            return ['1', []];
        }
        $names = array_values(array_unique(array_filter(
            array_map('strval', \local_jedomi_get_role_allowlist($this->role)),
            static fn(string $name): bool => $name !== ''
        )));
        return $this->flag_sql($names, '1', '0');
    }

    /**
     * SQL that gives "write" for the functions that change data and "read" for the others.
     *
     * @return array [string $sql, array $params]
     */
    private function type_sql(): array {
        return $this->flag_sql($this->catalog()->write_names(), "'write'", "'read'");
    }

    /**
     * SQL that gives one value when the function name is in a list and another when it is not.
     *
     * @param string[] $names Names in the list.
     * @param string $inlist SQL of the value for the names in the list.
     * @param string $notinlist SQL of the value for the other names.
     * @return array [string $sql, array $params]
     */
    private function flag_sql(array $names, string $inlist, string $notinlist): array {
        global $DB;
        if (empty($names)) {
            return [$notinlist, []];
        }
        $namefield = $this->get_table_alias('external_functions') . '.name';
        [$insql, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, database::generate_param_name() . '_');
        return ["CASE WHEN {$namefield} {$insql} THEN {$inlist} ELSE {$notinlist} END", $params];
    }

    /**
     * Returns the list of all available columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $tablealias = $this->get_table_alias('external_functions');
        [$typesql, $typeparams] = $this->type_sql();
        [$enabledsql, $enabledparams] = $this->enabled_sql();

        $columns = [];

        $columns[] = (new column('name', new lang_string('ws_name', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$tablealias}.name")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => \html_writer::tag('code', s((string) $value)));

        $columns[] = (new column('description', new lang_string('ws_description', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$tablealias}.name, {$tablealias}.component")
            ->add_callback(fn($value, \stdClass $row): string => s(shorten_text(
                $this->catalog()->description((string) $row->name, (string) $row->component),
                160
            )));

        $columns[] = (new column('component', new lang_string('ws_component', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$tablealias}.component")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => \html_writer::span(
                s((string) $value),
                'badge badge-secondary bg-secondary'
            ));

        $columns[] = (new column('type', new lang_string('ws_type', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field($typesql, 'type', $typeparams)
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => $value === 'write'
                ? \html_writer::span(get_string('ws_type_write', 'local_jedomi'), 'badge badge-danger bg-danger')
                : \html_writer::span(get_string('ws_type_read', 'local_jedomi'), 'badge badge-success bg-success'));

        $columns[] = (new column('enabled', new lang_string('ws_enabled_column', 'local_jedomi'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field($enabledsql, 'enabled', $enabledparams)
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => (int) $value === 1
                ? \html_writer::span(get_string('ws_enabled', 'local_jedomi'), 'badge badge-success bg-success')
                : \html_writer::span(get_string('ws_disabled', 'local_jedomi'), 'badge badge-secondary bg-secondary'));

        return $columns;
    }

    /**
     * Returns the list of all available filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $tablealias = $this->get_table_alias('external_functions');
        [$typesql, $typeparams] = $this->type_sql();
        [$enabledsql, $enabledparams] = $this->enabled_sql();

        $filters = [];

        $filters[] = (new filter(
            ws_role::class,
            'role',
            new lang_string('ws_role_filter', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.id"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                $roles = [];
                foreach (admin_settings_service::WS_ROLES as $key) {
                    $roles[$key] = get_string('api_role_' . $key, 'local_jedomi');
                }
                return $roles;
            });

        $filters[] = (new filter(
            select::class,
            'component',
            new lang_string('ws_component', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.component"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                $components = admin_settings_service::get_ws_components();
                return array_combine($components, $components);
            });

        $filters[] = (new filter(
            text::class,
            'name',
            new lang_string('ws_name', 'local_jedomi'),
            $this->get_entity_name(),
            "{$tablealias}.name"
        ))
            ->add_joins($this->get_joins())
            ->set_limited_operators([text::ANY_VALUE, text::CONTAINS, text::IS_EQUAL_TO, text::STARTS_WITH]);

        $filters[] = (new filter(
            select::class,
            'type',
            new lang_string('ws_type', 'local_jedomi'),
            $this->get_entity_name(),
            $typesql,
            $typeparams
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static fn(): array => [
                'read' => get_string('ws_type_read', 'local_jedomi'),
                'write' => get_string('ws_type_write', 'local_jedomi'),
            ]);

        $filters[] = (new filter(
            select::class,
            'enabled',
            new lang_string('ws_enabled_column', 'local_jedomi'),
            $this->get_entity_name(),
            $enabledsql,
            $enabledparams
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static fn(): array => [
                1 => get_string('yes'),
                0 => get_string('no'),
            ]);

        return $filters;
    }
}
