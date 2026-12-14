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
     * The menu lists every tab in order, links each one to its page and marks the current tab as active.
     */
    public function test_the_menu_lists_the_tabs_and_marks_the_current_one(): void {
        global $PAGE;
        $tabs = ['general' => 'tab_general', 'agents' => 'tab_agents', 'feedback' => 'tab_feedback'];
        $navigation = new settings_navigation($tabs, 'agents');

        $data = $navigation->export_for_template($PAGE->get_renderer('core'));

        $items = $data['nodearray'];
        $this->assertSame([
            get_string('tab_general', 'local_jedomi'),
            get_string('tab_agents', 'local_jedomi'),
            get_string('tab_feedback', 'local_jedomi'),
        ], array_column($items, 'text'));
        $this->assertSame([false, true, false], array_column($items, 'isactive'));
        $agentsurl = (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'agents']))->out(false);
        $this->assertSame($agentsurl, $items[1]['url']);
    }

    /**
     * The menu renders as the more menu of Moodle: tabs in a line, and a "More" menu for the tabs that do not fit.
     */
    public function test_the_menu_renders_as_the_more_menu(): void {
        global $PAGE;
        $navigation = new settings_navigation(['general' => 'tab_general', 'agents' => 'tab_agents'], 'general');

        $html = $PAGE->get_renderer('local_jedomi')->render($navigation);

        $this->assertStringContainsString('moremenu', $html);
        $this->assertStringContainsString('data-region="morebutton"', $html);
        // The class that themes such as RemUI use to style the navigation of a course.
        $this->assertStringContainsString('edw-tabs-navigation', $html);
        $this->assertStringNotContainsString('role="combobox"', $html);
    }

    /**
     * A tab name with HTML is shown as text, because the more menu prints the names unescaped.
     */
    public function test_a_tab_name_is_escaped(): void {
        global $PAGE;
        $navigation = new settings_navigation(['general' => 'tab_general'], 'general');
        $data = $navigation->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(s(get_string('tab_general', 'local_jedomi')), $data['nodearray'][0]['text']);
    }

    /**
     * A tab that the page does not offer cannot be the current one.
     */
    public function test_an_unknown_current_tab_is_refused(): void {
        $this->expectException(\coding_exception::class);
        new settings_navigation(['general' => 'tab_general'], 'agents');
    }
}
