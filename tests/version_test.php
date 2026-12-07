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

namespace local_jedomi;

/**
 * Version metadata tests for the Moodle 4.4 baseline.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class version_test extends \basic_testcase {
    /**
     * Load the plugin version metadata.
     *
     * @return \stdClass
     */
    private function load_plugin(): \stdClass {
        global $CFG;
        $plugin = new \stdClass();
        require($CFG->dirroot . '/local/jedomi/version.php');
        return $plugin;
    }

    /**
     * The plugin targets Moodle 4.4 only.
     */
    public function test_targets_moodle_44(): void {
        $plugin = $this->load_plugin();
        $this->assertSame(2024042200, $plugin->requires);
        $this->assertSame([404, 404], $plugin->supported);
    }

    /**
     * The plugin is standalone: it depends on no other plugin.
     */
    public function test_has_no_dependencies(): void {
        $plugin = $this->load_plugin();
        $this->assertSame([], $plugin->dependencies ?? []);
    }

    /**
     * The version never goes backwards relative to the last released checkpoint.
     */
    public function test_version_is_not_regressed(): void {
        $plugin = $this->load_plugin();
        $this->assertGreaterThan(2026120300, $plugin->version);
    }
}
