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

use core_reportbuilder\external\systemreports\retrieve;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\manager;
use core_reportbuilder\system_report_factory;
use core_reportbuilder\table\system_report_table;

/**
 * Tests for the web service functions system report of the APIs tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\reportbuilder\local\systemreports\ws_functions
 * @covers     \local_jedomi\reportbuilder\local\entities\ws_function
 */
final class ws_functions_test extends \advanced_testcase {
    /** @var string Component with read and write functions, the one of the plugin. */
    private const COMPONENT = 'local_jedomi';

    /**
     * The report of a role for the current user, with the given filter values saved for them.
     *
     * @param string $role Role key.
     * @param array $filters Filter values.
     * @return ws_functions
     */
    private function report(string $role, array $filters = []): ws_functions {
        // The report is cached for the request with the parameters of its first load, so each role needs a fresh one.
        manager::reset_caches();
        $report = system_report_factory::create(
            ws_functions::class,
            \context_system::instance(),
            '',
            '',
            0,
            ['role' => $role]
        );
        user_filter_manager::set($report->get_report_persistent()->get('id'), $filters);
        return $report;
    }

    /**
     * Rows of the report as the table shows them.
     *
     * @param string $role Role key.
     * @param array $filters Filter values.
     * @return array[] Each row: the checkbox, name, description, component, type and enabled state, without tags.
     */
    private function rows(string $role, array $filters = []): array {
        $this->report($role, $filters);
        // In the browser the filters are saved by one request and read by the next; here the report must be read again.
        manager::reset_caches();
        $result = retrieve::execute(
            ws_functions::class,
            ['contextid' => \context_system::instance()->id],
            '',
            '',
            0,
            [['name' => 'role', 'value' => $role]],
            0,
            500
        );
        return array_map(
            fn(array $row): array => array_map(fn($value): string => trim(strip_tags((string) $value)), $row['columns']),
            $result['data']['rows']
        );
    }

    /**
     * Names shown by the report.
     *
     * @param string $role Role key.
     * @param array $filters Filter values.
     * @return string[]
     */
    private function names(string $role, array $filters = []): array {
        return array_column($this->rows($role, $filters), 0);
    }

    /**
     * Filter values that limit the report to the functions of the plugin.
     *
     * @param array $more More filter values.
     * @return array
     */
    private function plugin(array $more = []): array {
        return $more + ['ws_function:component_operator' => select::EQUAL_TO, 'ws_function:component_value' => self::COMPONENT];
    }

    /**
     * The table shows the name, the description, the component, the type and the enabled state of each function.
     */
    public function test_columns_show_name_description_component_type_and_enabled_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ws_allowlist_teacher', json_encode(['local_jedomi_save_feedback']), 'local_jedomi');

        $rows = $this->rows('teacher', $this->plugin());
        $byname = array_column($rows, null, 0);

        $this->assertArrayHasKey('local_jedomi_save_feedback', $byname);
        $this->assertArrayHasKey('local_jedomi_validate_password', $byname);
        $row = $byname['local_jedomi_save_feedback'];
        $this->assertSame(self::COMPONENT, $row[2]);
        $this->assertSame(get_string('ws_type_write', 'local_jedomi'), $row[3]);
        $this->assertSame(get_string('ws_enabled', 'local_jedomi'), $row[4]);
        $this->assertSame(
            get_string('ws_type_read', 'local_jedomi'),
            $byname['local_jedomi_validate_password'][3]
        );
        $this->assertSame(get_string('ws_disabled', 'local_jedomi'), $byname['local_jedomi_validate_password'][4]);
        $this->assertNotSame('', $row[1], 'The description comes from the db/services.php of the component');
        $names = array_column($rows, 0);
        $sorted = $names;
        sort($sorted);
        $this->assertSame($sorted, $names, 'Sorted by name');
    }

    /**
     * Each role has its own list; an administrator without a saved list can run every function.
     */
    public function test_the_enabled_state_follows_the_list_of_the_role(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('ws_allowlist_admin', 'local_jedomi');
        set_config('ws_allowlist_manager', json_encode(['local_jedomi_validate_password']), 'local_jedomi');

        $admin = array_column($this->rows('admin', $this->plugin()), 4, 0);
        $manager = array_column($this->rows('manager', $this->plugin()), 4, 0);
        $student = array_column($this->rows('student', $this->plugin()), 4, 0);

        $this->assertSame([get_string('ws_enabled', 'local_jedomi')], array_values(array_unique($admin)));
        $this->assertSame(get_string('ws_enabled', 'local_jedomi'), $manager['local_jedomi_validate_password']);
        $this->assertSame(get_string('ws_disabled', 'local_jedomi'), $manager['local_jedomi_save_feedback']);
        $this->assertSame([get_string('ws_disabled', 'local_jedomi')], array_values(array_unique($student)));
    }

    /**
     * The role whose list is shown is a filter of the Report Builder filters menu, and its value wins over the parameter.
     */
    public function test_the_role_is_a_report_filter_that_chooses_the_list_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ws_allowlist_manager', json_encode(['local_jedomi_validate_password']), 'local_jedomi');

        $this->assertArrayHasKey('ws_function:role', $this->report('admin')->get_filter_instances());
        $viafilter = array_column($this->rows('admin', $this->plugin(['ws_function:role_value' => 'manager'])), 4, 0);
        $withoutfilter = array_column($this->rows('manager', $this->plugin()), 4, 0);

        $this->assertSame($withoutfilter, $viafilter);
        $this->assertSame(get_string('ws_enabled', 'local_jedomi'), $viafilter['local_jedomi_validate_password']);
        $this->assertSame(get_string('ws_disabled', 'local_jedomi'), $viafilter['local_jedomi_save_feedback']);
    }

    /**
     * The role filter shows its name once, as the header of the filter, like the filters of core.
     */
    public function test_the_role_filter_shows_its_name_once(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $filter = $this->report('admin')->get_filter_instances()['ws_function:role'];
        $mform = new \MoodleQuickForm('rolefilter', 'post', '');
        $filter->setup_form($mform);

        $this->assertTrue($mform->elementExists('ws_function:role_group'));
        $group = $mform->getElement('ws_function:role_group');
        $elements = $group->getElements();
        $this->assertSame(['ws_function:role_value'], array_map(fn($e) => $e->getName(), $elements));
        $header = get_string('ws_role_filter', 'local_jedomi');
        $this->assertSame(get_string('filterfieldvalue', 'core_reportbuilder', $header), $elements[0]->getLabel());
        $this->assertStringContainsString('<legend class="sr-only">' . $header . '<', $mform->toHtml());
    }

    /**
     * The role filter never removes rows: it only chooses the list the enabled column reads.
     */
    public function test_the_role_filter_does_not_remove_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $all = $this->names('admin', $this->plugin());
        $student = $this->names('admin', $this->plugin(['ws_function:role_value' => 'student']));

        $this->assertSame($all, $student);
    }

    /**
     * A link that carries a role (the "role" URL parameter) is saved as the value of the role filter.
     */
    public function test_selecting_a_role_saves_it_as_the_filter_value(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();

        $this->assertNull(ws_functions::saved_role($context));
        ws_functions::select_role($context, 'teacher');
        $this->assertSame('teacher', ws_functions::saved_role($context));
        $this->assertSame('teacher', $this->report('admin', ['ws_function:role_value' => 'teacher'])->get_role());

        ws_functions::select_role($context, 'nosuchrole');
        $this->assertSame('admin', ws_functions::saved_role($context), 'An unknown role is the administrator');
    }

    /**
     * An unknown role is treated as the administrator.
     */
    public function test_an_unknown_role_is_the_administrator(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ws_allowlist_admin', json_encode(['local_jedomi_validate_password']), 'local_jedomi');

        $rows = array_column($this->rows('nosuchrole', $this->plugin()), 4, 0);

        $this->assertSame(get_string('ws_enabled', 'local_jedomi'), $rows['local_jedomi_validate_password']);
        $this->assertSame(get_string('ws_disabled', 'local_jedomi'), $rows['local_jedomi_save_feedback']);
    }

    /**
     * The filters limit the rows by component, name, type and enabled state.
     */
    public function test_filters_by_component_name_type_and_enabled_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ws_allowlist_teacher', json_encode(['local_jedomi_save_feedback', 'core_course_get_courses']), 'local_jedomi');

        $component = $this->names('teacher', $this->plugin());
        $name = $this->names('teacher', [
            'ws_function:name_operator' => text::CONTAINS, 'ws_function:name_value' => 'jedomi_save_feed',
        ]);
        $writes = $this->names('teacher', $this->plugin(['ws_function:type_operator' => select::EQUAL_TO,
            'ws_function:type_value' => 'write']));
        $reads = $this->names('teacher', $this->plugin(['ws_function:type_operator' => select::EQUAL_TO,
            'ws_function:type_value' => 'read']));
        $enabled = $this->names('teacher', ['ws_function:enabled_operator' => select::EQUAL_TO,
            'ws_function:enabled_value' => 1]);
        $disabled = $this->names('teacher', $this->plugin(['ws_function:enabled_operator' => select::EQUAL_TO,
            'ws_function:enabled_value' => 0]));

        $this->assertContains('local_jedomi_save_feedback', $component);
        $this->assertNotContains('core_course_get_courses', $component);
        $this->assertSame(['local_jedomi_save_feedback'], $name);
        $this->assertContains('local_jedomi_save_feedback', $writes);
        $this->assertNotContains('local_jedomi_validate_password', $writes);
        $this->assertContains('local_jedomi_validate_password', $reads);
        $this->assertNotContains('local_jedomi_save_feedback', $reads);
        $this->assertEqualsCanonicalizing(['core_course_get_courses', 'local_jedomi_save_feedback'], $enabled);
        $this->assertNotContains('local_jedomi_save_feedback', $disabled);
        $this->assertContains('local_jedomi_validate_password', $disabled);
    }

    /**
     * Filtering by the enabled state also works for an administrator without a saved list and for a role with an
     * empty list.
     */
    public function test_enabled_filter_with_full_access_and_with_an_empty_list(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('ws_allowlist_admin', 'local_jedomi');
        set_config('ws_allowlist_student', json_encode([]), 'local_jedomi');
        $yes = ['ws_function:enabled_operator' => select::EQUAL_TO, 'ws_function:enabled_value' => 1];
        $no = ['ws_function:enabled_operator' => select::EQUAL_TO, 'ws_function:enabled_value' => 0];

        $this->assertSame([], $this->names('admin', $this->plugin($no)));
        $this->assertNotEmpty($this->names('admin', $this->plugin($yes)));
        $this->assertSame([], $this->names('student', $this->plugin($yes)));
        $this->assertNotEmpty($this->names('student', $this->plugin($no)));
    }

    /**
     * Names of the first rows of the table sorted by a column.
     *
     * @param string $column Column of the entity.
     * @param int $direction SORT_ASC or SORT_DESC.
     * @return string[]
     */
    private function sorted_by(string $column, int $direction): array {
        $report = $this->report('teacher', $this->plugin());
        $table = system_report_table::create($report->get_report_persistent()->get('id'), $report->get_parameters());
        $table->set_sortdata([[
            'sortby' => $report->get_column('ws_function:' . $column)->get_column_alias(),
            'sortorder' => $direction,
        ]]);
        $table->guess_base_url();
        $table->setup();
        $table->query_db(100, false);
        $names = [];
        foreach ($table->rawdata as $record) {
            $names[] = $record->name;
        }
        $table->close_recordset();
        return $names;
    }

    /**
     * The table sorts by the enabled state and by the type, which come from the lists and not from a table column.
     */
    public function test_sorts_by_enabled_state_and_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ws_allowlist_teacher', json_encode(['local_jedomi_validate_password']), 'local_jedomi');

        $enabledfirst = $this->sorted_by('enabled', SORT_DESC);
        $enabledlast = $this->sorted_by('enabled', SORT_ASC);
        $writesfirst = $this->sorted_by('type', SORT_DESC);
        $readsfirst = $this->sorted_by('type', SORT_ASC);

        $this->assertSame('local_jedomi_validate_password', $enabledfirst[0]);
        $this->assertSame('local_jedomi_validate_password', end($enabledlast));
        $writes = \local_jedomi\local\service\ws_bulk_service::write_functions(self::COMPONENT);
        $this->assertContains($writesfirst[0], $writes, 'Descending puts the write functions first');
        $this->assertNotContains($readsfirst[0], $writes, 'Ascending puts the read functions first');
    }

    /**
     * MDL-UNIT-053: each function shows its description and its declared type; every function has a type.
     */
    public function test_functions_show_their_description_and_declared_type(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $functions = [];
        require($CFG->dirroot . '/lib/db/services.php');
        $rows = array_column($this->rows('admin', [
            'ws_function:name_operator' => text::STARTS_WITH, 'ws_function:name_value' => 'core_course_',
        ]), null, 0);

        $this->assertNotEmpty($rows);
        foreach ($rows as $name => $row) {
            $declared = $functions[$name] ?? [];
            if (!empty($declared['description'])) {
                $this->assertNotSame('', $row[1], "{$name} shows its description");
            }
            if (isset($declared['type'])) {
                $expected = get_string('ws_type_' . $declared['type'], 'local_jedomi');
                $this->assertSame($expected, $row[3], "{$name} has its declared type");
            }
            $this->assertContains($row[3], [
                get_string('ws_type_read', 'local_jedomi'),
                get_string('ws_type_write', 'local_jedomi'),
            ]);
        }
    }

    /**
     * Each row carries a checkbox with the id of the function, labelled with its name, so the selection can be resolved
     * to names.
     */
    public function test_each_row_has_a_checkbox_with_the_function_id(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $report = $this->report('teacher');
        $id = (int) $DB->get_field('external_functions', 'id', ['name' => 'local_jedomi_save_feedback']);

        $this->assertNotNull($report->get_checkbox_toggleall(true));
        $checkbox = $report->get_checkbox_toggleall(false, (object) ['id' => $id, 'name' => 'local_jedomi_save_feedback']);
        $data = $checkbox->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame($id, (int) $data->value);
        $this->assertSame('local_jedomi_save_feedback', $data->label);
    }

    /**
     * Only the users who configure the site can view the report.
     */
    public function test_the_report_requires_the_site_configuration_permission(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->setUser($manager);

        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $this->report('teacher')->require_can_view();
    }
}
