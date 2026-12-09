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
 * Tests for the APIs tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\apis_tab
 */
final class apis_tab_test extends \advanced_testcase {
    /**
     * Build a tab for a role, with a stand-in for the report.
     *
     * @return apis_tab
     */
    private function tab(): apis_tab {
        return new apis_tab('teacher', '<div data-region="core_reportbuilder/report">REPORT</div>', ['moodle', 'mod_forum']);
    }

    /**
     * The tab exports the role pills, the role label, the forms and the report.
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $data = $this->tab()->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame('teacher', $data['role']);
        $this->assertSame(get_string('api_role_teacher', 'local_jedomi'), $data['rolelabel']);
        $this->assertSame(['admin', 'manager', 'teacher', 'student'], array_column($data['roles'], 'key'));
        $this->assertSame([false, false, true, false], array_column($data['roles'], 'active'));
        $this->assertStringContainsString('role=manager', $data['roles'][1]['url']);
        $this->assertSame(['moodle', 'mod_forum'], array_column($data['components'], 'value'));
        $this->assertSame(['enable', 'disable'], array_column($data['selectionbuttons'], 'state'));
        $this->assertSame(['enable', 'disable'], array_column($data['componentbuttons'], 'state'));
        $this->assertTrue($data['hasrole']);
        $this->assertStringContainsString('REPORT', $data['report']);
        $this->assertSame(sesskey(), $data['sesskey']);
    }

    /**
     * The rendered tab has the role pills, the report, and two forms that post the role and the session key: one for the
     * ticked functions and one for a whole component.
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab());

        $this->assertStringContainsString('REPORT', $html);
        $this->assertStringContainsString(get_string('ws_role_filter', 'local_jedomi'), $html);
        $this->assertStringContainsString('data-region="local_jedomi/admin/selection-wrapper"', $html);
        $this->assertSame(2, substr_count($html, 'name="sesskey" value="' . sesskey() . '"'));
        $this->assertSame(2, substr_count($html, 'name="api_role" value="teacher"'));
        $this->assertStringContainsString('name="action" value="bulkselected"', $html);
        $this->assertStringContainsString('name="action" value="bulkcomponent"', $html);
        $this->assertStringContainsString('name="selected"', $html);
        $this->assertStringContainsString('data-form="local_jedomi/admin/selection"', $html);
        $this->assertStringContainsString(get_string('ws_enable_selected', 'local_jedomi'), $html);
        $this->assertStringContainsString(get_string('ws_disable_selected', 'local_jedomi'), $html);
        $this->assertStringContainsString(get_string('ws_enable_all', 'local_jedomi'), $html);
        $this->assertStringContainsString(get_string('ws_disable_all', 'local_jedomi'), $html);
        $this->assertStringContainsString('<option value="mod_forum">', $html);
        // The buttons of the ticked functions start disabled: the selection module enables them.
        $this->assertMatchesRegularExpression('/name="bulk_state" value="enable" disabled/', $html);
    }

    /**
     * MDL-UNIT-053: the role buttons are translated.
     */
    public function test_role_buttons_are_translated(): void {
        global $CFG;
        $this->resetAfterTest();

        // The test dataroot has no language packs: a minimal langconfig lets the string manager read lang/es.
        check_dir_exists($CFG->dataroot . '/lang/es');
        file_put_contents(
            $CFG->dataroot . '/lang/es/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Español';\n\$string['parentlanguage'] = '';\n"
        );
        $strings = get_string_manager();
        $strings->reset_caches();
        foreach (['admin', 'manager', 'teacher', 'student'] as $role) {
            $this->assertNotSame(
                $strings->get_string('api_role_' . $role, 'local_jedomi', null, 'en'),
                $strings->get_string('api_role_' . $role, 'local_jedomi', null, 'es'),
                "The {$role} button is translated"
            );
        }
    }
}
