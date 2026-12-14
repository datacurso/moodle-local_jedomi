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
 * Menu that moves between the tabs of the settings page: the tertiary navigation selector that Moodle uses for sibling
 * pages, as in the gradebook, with the current tab selected.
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
     * Data for the template: the select menu of core/tertiary_navigation_selector.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $menu = [];
        foreach ($this->tabs as $tab => $identifier) {
            $menu[self::get_url($tab)] = get_string($identifier, 'local_jedomi');
        }
        $selectmenu = new \core\output\select_menu('local_jedomi_settings_tabs', $menu, self::get_url($this->current));
        $selectmenu->set_label(get_string('settings_navigation', 'local_jedomi'), ['class' => 'sr-only']);
        return ['hasselector' => true, 'selector' => (array) $selectmenu->export_for_template($output)];
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/admin/settings_navigation';
    }
}
