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

/**
 * Tests for the Tables tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\tables_tab
 */
final class tables_tab_test extends \advanced_testcase {
    /**
     * Build a tab with two rows.
     *
     * @return tables_tab
     */
    private function tab(string $component = 'moodle'): tables_tab {
        $table = [
            'rows' => [
                ['name' => 'course', 'component' => 'moodle', 'checked' => true],
                ['name' => 'user', 'component' => 'moodle', 'checked' => false],
            ],
            'total' => 60, 'pages' => 3, 'page' => 2, 'count_all' => 500,
        ];
        return new tables_tab($table, ['moodle', 'mod_forum', 'unknown'], 'cou', $component, 25);
    }

    /**
     * The tab exports the filters, the rows and the pagination.
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $data = $this->tab()->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame('cou', $data['search']);
        $this->assertSame([true, false, false], array_column($data['components'], 'selected'));
        $this->assertSame([true, false, false, false], array_column($data['perpageoptions'], 'selected'));
        $this->assertTrue($data['hasrows']);
        $this->assertTrue($data['hascomponent']);
        $this->assertSame(['course', 'user'], array_column($data['rows'], 'name'));
        $this->assertSame(500, $data['countall']);
        $this->assertSame([1, 2, 3], array_column($data['pagination']['pagelinks'], 'page'));
        $this->assertStringContainsString('tab=tables', $data['actionurl']);
        $this->assertSame(sesskey(), $data['sesskey']);
    }

    /**
     * Without a component the bulk buttons are not usable.
     */
    public function test_without_component_the_bulk_actions_need_one(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $data = $this->tab('')->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertFalse($data['hascomponent']);
        $this->assertSame('', $data['component']);
    }

    /**
     * The tab renders with its template and names the checkbox of each table.
     */
    public function test_renders_the_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab());

        $this->assertStringContainsString('name="tb_allowed[]" value="course"', $html);
        $this->assertStringContainsString('name="tb_shown[]" value="user"', $html);
        $this->assertStringContainsString('value="saveallowedtables"', $html);
    }

    /**
     * The tab uses its own template.
     */
    public function test_template_name(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $this->assertSame('local_jedomi/admin/tables_tab', $this->tab()->get_template_name($PAGE->get_renderer('local_jedomi')));
    }
}
