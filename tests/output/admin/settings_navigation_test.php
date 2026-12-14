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

namespace local_jedomi\output\admin;

/**
 * Tests of the menu that moves between the tabs of the settings page.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\settings_navigation
 */
final class settings_navigation_test extends \advanced_testcase {
    /**
     * The menu lists every tab in order, links each one to its page and selects the current tab.
     */
    public function test_the_menu_lists_the_tabs_and_selects_the_current_one(): void {
        global $PAGE;
        $tabs = ['general' => 'tab_general', 'agents' => 'tab_agents', 'feedback' => 'tab_feedback'];
        $navigation = new settings_navigation($tabs, 'agents');

        $data = $navigation->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data['hasselector']);
        $selector = $data['selector'];
        $this->assertSame(get_string('tab_agents', 'local_jedomi'), $selector['selectedoption']);
        $names = array_column($selector['options'], 'name');
        $this->assertSame([
            get_string('tab_general', 'local_jedomi'),
            get_string('tab_agents', 'local_jedomi'),
            get_string('tab_feedback', 'local_jedomi'),
        ], $names);
        $agentsurl = (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'agents']))->out(false);
        $this->assertSame($agentsurl, $selector['value']);
        $this->assertSame(get_string('settings_navigation', 'local_jedomi'), $selector['label']);
    }

    /**
     * The menu renders as the tertiary navigation selector of Moodle, not as a strip of tabs.
     */
    public function test_the_menu_renders_as_a_select_menu(): void {
        global $PAGE;
        $navigation = new settings_navigation(['general' => 'tab_general', 'agents' => 'tab_agents'], 'general');

        $html = $PAGE->get_renderer('local_jedomi')->render($navigation);

        $this->assertStringContainsString('tertiary-navigation', $html);
        $this->assertStringContainsString('role="combobox"', $html);
        $this->assertStringNotContainsString('nav-tabs', $html);
    }

    /**
     * A tab that the page does not offer cannot be the current one.
     */
    public function test_an_unknown_current_tab_is_refused(): void {
        $this->expectException(\coding_exception::class);
        new settings_navigation(['general' => 'tab_general'], 'agents');
    }
}
