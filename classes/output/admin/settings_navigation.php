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
 * Menu that moves between the tabs of the settings page: the more menu that Moodle uses for the navigation of a course.
 * The tabs that fit are shown in a line, the others go into its "More" menu, and the current tab is marked as active.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_navigation implements \core\output\named_templatable, \renderable, \templatable {
    /** @var string[] Tabs the user can open, in menu order: tab key => language string of its label. */
    private array $tabs;

    /** @var string Current tab. */
    private string $current;

    /**
     * Constructor.
     *
     * @param string[] $tabs Tabs the user can open, in menu order: tab key => language string of its label.
     * @param string $current Current tab, one of the keys of $tabs.
     * @throws \coding_exception When the current tab is not in the menu.
     */
    public function __construct(array $tabs, string $current) {
        if (!array_key_exists($current, $tabs)) {
            throw new \coding_exception('Unknown local_jedomi settings tab: ' . $current);
        }
        $this->tabs = $tabs;
        $this->current = $current;
    }

    /**
     * Address of a tab of the settings page.
     *
     * @param string $tab Tab key.
     * @return string
     */
    private static function get_url(string $tab): string {
        return (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => $tab]))->out(false);
    }

    /**
     * Data for the template: the context of core/moremenu, with one item per tab.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $items = [];
        foreach ($this->tabs as $tab => $identifier) {
            // The more menu prints the names unescaped, so they are escaped here.
            $items[] = [
                'text' => s(get_string($identifier, 'local_jedomi')),
                'url' => self::get_url($tab),
                'isactive' => $tab === $this->current,
                'key' => $tab,
            ];
        }
        $menu = new \core\navigation\output\more_menu((object) $items, 'nav-tabs', false);
        return $menu->export_for_template($output);
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/admin/settings_navigation';
    }
}
