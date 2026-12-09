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
     * Build a tab with a stand-in for the report.
     *
     * @return tables_tab
     */
    private function tab(): tables_tab {
        return new tables_tab('<div data-region="core_reportbuilder/report">REPORT</div>', ['moodle', 'mod_forum', 'unknown'], 500);
    }

    /**
     * The tab exports the forms, the components, the count and the report.
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $data = $this->tab()->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame(['moodle', 'mod_forum', 'unknown'], array_column($data['components'], 'value'));
        $this->assertSame(500, $data['countall']);
        $this->assertFalse($data['hasrole']);
        $this->assertSame(['allow', 'block'], array_column($data['selectionbuttons'], 'state'));
        $this->assertSame(['allow', 'block'], array_column($data['componentbuttons'], 'state'));
        $this->assertStringContainsString('tab=tables', $data['actionurl']);
        $this->assertStringContainsString('REPORT', $data['report']);
        $this->assertSame(sesskey(), $data['sesskey']);
    }

    /**
     * The rendered tab has the report and two forms that post the session key: one for the ticked tables and one for a
     * whole component. They carry no role.
     */
    public function test_renders_the_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab());

        $this->assertStringContainsString('REPORT', $html);
        $this->assertSame(2, substr_count($html, 'name="sesskey" value="' . sesskey() . '"'));
        $this->assertStringNotContainsString('api_role', $html);
        $this->assertStringContainsString('name="action" value="bulkselected"', $html);
        $this->assertStringContainsString('name="action" value="bulkcomponent"', $html);
        $this->assertStringContainsString(get_string('tables_allow_selected', 'local_jedomi'), $html);
        $this->assertStringContainsString(get_string('tables_block_selected', 'local_jedomi'), $html);
        $this->assertStringContainsString(get_string('tables_allow_all', 'local_jedomi'), $html);
        $this->assertStringContainsString('<option value="mod_forum">', $html);
        $this->assertMatchesRegularExpression('/name="bulk_state" value="allow" disabled/', $html);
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
