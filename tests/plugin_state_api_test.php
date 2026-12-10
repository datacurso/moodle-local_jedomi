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

namespace local_jedomi;

/**
 * Tests for the plugin enabled state owned by local_jedomi.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\plugin_state
 */
final class plugin_state_api_test extends \advanced_testcase {
    /**
     * Count the config_log rows written for local_jedomi/enabled.
     *
     * @return int
     */
    private function log_rows(): int {
        global $DB;
        return $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'enabled']);
    }

    /**
     * PES-S1: an unset flag means enabled.
     */
    public function test_unset_flag_is_enabled(): void {
        $this->resetAfterTest();
        unset_config('enabled', 'local_jedomi');
        $this->assertTrue(plugin_state::is_enabled());
        $this->assertNull(plugin_state::disabled_error());
    }

    /**
     * PES-S2: '0' and empty are disabled, '1' is enabled.
     *
     * @dataProvider flag_provider
     * @param string $value Stored value.
     * @param bool $expected Expected state.
     */
    public function test_stored_flag_decides_the_state(string $value, bool $expected): void {
        $this->resetAfterTest();
        set_config('enabled', $value, 'local_jedomi');
        $this->assertSame($expected, plugin_state::is_enabled());
    }

    /**
     * Stored values and the state they mean.
     *
     * @return array
     */
    public static function flag_provider(): array {
        return [
            'zero' => ['0', false],
            'empty' => ['', false],
            'one' => ['1', true],
        ];
    }

    /**
     * PES-S6: set_enabled stores 1/0 and logs only real changes.
     */
    public function test_set_enabled_logs_once_per_change(): void {
        $this->resetAfterTest();
        unset_config('enabled', 'local_jedomi');
        $before = $this->log_rows();

        plugin_state::set_enabled(false);
        plugin_state::set_enabled(false);
        $this->assertSame('0', get_config('local_jedomi', 'enabled'));
        $this->assertSame($before + 1, $this->log_rows());

        plugin_state::set_enabled(true);
        $this->assertSame('1', get_config('local_jedomi', 'enabled'));
        $this->assertSame($before + 2, $this->log_rows());

        plugin_state::set_enabled(true);
        $this->assertSame($before + 2, $this->log_rows());
    }

    /**
     * PES-S8: the disabled error comes from local_jedomi strings.
     */
    public function test_disabled_error_uses_plugin_strings(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(false);
        $error = plugin_state::disabled_error();
        $this->assertSame('plugindisabled', $error['code']);
        $this->assertSame(
            get_string('plugindisabled', 'local_jedomi', get_string('pluginname', 'local_jedomi')),
            $error['message']
        );
        $this->assertStringContainsString(get_string('pluginname', 'local_jedomi'), $error['message']);
    }

    /**
     * PES-S5: require_enabled is silent while enabled.
     */
    public function test_require_enabled_passes_when_enabled(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(true);
        plugin_state::require_enabled();
        $this->assertTrue(plugin_state::is_enabled());
    }

    /**
     * PES-S3: a non-admin gets the plain message with no link.
     */
    public function test_require_enabled_refuses_non_admins_without_a_link(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        plugin_state::set_enabled(false);

        try {
            plugin_state::require_enabled();
            $this->fail('Expected a moodle_exception.');
        } catch (\moodle_exception $e) {
            $this->assertSame('plugindisabled', $e->errorcode);
            $this->assertStringContainsString(get_string('pluginname', 'local_jedomi'), $e->getMessage());
            $this->assertEmpty((string) $e->link);
            $this->assertStringNotContainsString('admin_settings.php', $e->getMessage());
        }
    }

    /**
     * PES-S4: an admin gets a message that links to the AI service tab of the settings page.
     */
    public function test_require_enabled_points_admins_to_the_ai_service_tab(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        plugin_state::set_enabled(false);
        $url = (new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'aiservice']))->out(false);

        try {
            plugin_state::require_enabled();
            $this->fail('Expected a moodle_exception.');
        } catch (\moodle_exception $e) {
            $this->assertSame('plugindisabled_admin', $e->errorcode);
            $this->assertSame($url, (string) $e->link);
            $this->assertStringContainsString('admin_settings.php', $e->getMessage());
            $this->assertStringContainsString('tab=aiservice', $e->getMessage());
        }
    }
}
