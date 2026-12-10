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

use core\hook\output\before_footer_html_generation;

/**
 * Tests for the Jedomi state kept in local_jedomi/enabled and the sidebar that follows it.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\hook_callbacks
 * @covers     \local_jedomi\plugin_state
 */
final class plugin_state_test extends \advanced_testcase {
    /**
     * Run the sidebar hook as a logged-in admin and tell whether the sidebar was injected.
     *
     * @return bool True when the sidebar AMD module was requested.
     */
    private function sidebar_injected(): bool {
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/my/'));
        $PAGE->set_context(\context_system::instance());

        hook_callbacks::before_footer(new before_footer_html_generation($PAGE->get_renderer('core')));

        return str_contains($PAGE->requires->get_end_code(), 'local_jedomi/sidebar');
    }

    /**
     * PES-S7d: with no state saved, Jedomi is enabled and the sidebar is injected.
     *
     * @return void
     */
    public function test_sidebar_is_injected_when_the_state_is_unset(): void {
        $this->resetAfterTest();
        unset_config('enabled', 'local_jedomi');

        $this->assertTrue($this->sidebar_injected());
    }

    /**
     * PES-S7d: enabled, the sidebar is injected.
     *
     * @return void
     */
    public function test_sidebar_is_injected_when_enabled(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(true);

        $this->assertTrue($this->sidebar_injected());
    }

    /**
     * PES-S7d: disabled, the sidebar is not injected.
     *
     * @return void
     */
    public function test_sidebar_is_not_injected_when_disabled(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(false);

        $this->assertFalse($this->sidebar_injected());
    }

    /**
     * PES-S7d: the state of the provider plugin, if any, has no effect on the sidebar.
     *
     * @return void
     */
    public function test_state_of_other_plugins_is_ignored(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(true);
        set_config('plugin_enabled_local_jedomi', '0', 'some_other_plugin');

        $this->assertTrue($this->sidebar_injected());
    }

    /**
     * M44-S6: the 2026102902 step deletes the old setting and, with no provider flag to copy, 2026120400 leaves it unset
     * (enabled); the AI service settings are kept.
     *
     * @return void
     */
    public function test_upgrade_removes_old_enabled_setting(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        $this->resetAfterTest();
        set_config('enabled', '1', 'local_jedomi');
        set_config('model', 'jedomi/zai-org/GLM-5.3-Flash', 'local_jedomi');
        set_config('max_tokens', 4096, 'local_jedomi');
        set_config('version', 2026102901, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026102901));

        $this->assertFalse(get_config('local_jedomi', 'enabled'));
        $this->assertTrue(plugin_state::is_enabled());
        $this->assertSame('jedomi/zai-org/GLM-5.3-Flash', get_config('local_jedomi', 'model'));
        $this->assertSame('4096', get_config('local_jedomi', 'max_tokens'));
        $this->assertGreaterThanOrEqual(2026102902, (int) get_config('local_jedomi', 'version'));
    }

    /**
     * M44-R1: the plugin declares Moodle 4.4 and no dependency on the provider.
     *
     * @return void
     */
    public function test_installation_requires_moodle_44_and_no_provider(): void {
        $info = \core_plugin_manager::instance()->get_plugin_info('local_jedomi');

        $this->assertSame([], (array) $info->dependencies);
        $this->assertTrue($info->is_core_dependency_satisfied((int) $GLOBALS['CFG']->version));
    }

    /**
     * MDL-INT-001: Jedomi keeps no connection settings of its own (service address or API key).
     */
    public function test_plugin_has_no_connection_settings_of_its_own(): void {
        $config = (array) get_config('local_jedomi');

        foreach (array_keys($config) as $name) {
            $this->assertDoesNotMatchRegularExpression(
                '/(gateway|api_?key|api_?url|service_?url|docservice)/i',
                $name,
                "Setting {$name} looks like a connection setting; the connection belongs to the provider"
            );
        }
    }

    /**
     * MDL-INT-087: a new installation has the same data structure as an updated one and the protection against
     * overwrites between processes works in both.
     *
     * The test site is installed from db/install.xml, so its columns are the ones of a new installation; every field
     * that an upgrade step adds must be among them.
     *
     * @return void
     */
    public function test_new_installation_matches_an_updated_one(): void {
        global $DB;
        $this->resetAfterTest();
        $added = [
            'local_jedomi_telegram_sessions' => ['iteration'],
            'local_jedomi_agents' => ['lastresult', 'lasterror'],
        ];
        foreach ($added as $table => $fields) {
            $columns = $DB->get_columns($table);
            foreach ($fields as $field) {
                $this->assertArrayHasKey($field, $columns, "{$table}.{$field} is created by a new installation");
            }
        }

        // The protection against stale writes works: an older iteration does not overwrite a newer one.
        \local_jedomi\telegram\session::set_context('776000001', ['step' => 'newer', 'iteration' => 3]);
        \local_jedomi\telegram\session::set_context('776000001', ['step' => 'stale', 'iteration' => 2]);
        $this->assertSame('newer', \local_jedomi\telegram\session::get_context('776000001')['step']);
        \local_jedomi\telegram\session::set_context('776000001', ['step' => 'reset', 'iteration' => 0]);
        $this->assertSame('reset', \local_jedomi\telegram\session::get_context('776000001')['step']);
    }
    /**
     * MDL-INT-078: the Telegram processing, the task alert, the profiler and the chat and agent queries work the same on
     * every database supported by Moodle, with their time limits applied. SQL Server and Oracle have no per-query
     * time limit: that is documented (README) and the AI is told the time limit only for MySQL, MariaDB and PostgreSQL.
     *
     * @return void
     */
    public function test_features_work_on_every_supported_database(): void {
        global $CFG;
        $this->resetAfterTest();

        // The Telegram lock uses the Moodle lock API, never the MySQL-only GET_LOCK.
        $lock = \local_jedomi\telegram\webhook_handler::acquire_chat_lock('778000001');
        $this->assertInstanceOf(\core\lock\lock::class, $lock);
        $lock->release();

        // No query of the plugin writes a LIMIT clause: the limits go through the $DB limit parameters.
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($CFG->dirroot . '/local/jedomi/classes'));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $source = file_get_contents($file->getPathname());
                $this->assertDoesNotMatchRegularExpression('/\bGET_LOCK\s*\(/', $source, $file->getFilename());
                $this->assertDoesNotMatchRegularExpression('/^\s*LIMIT\s+\d+/mi', $source, $file->getFilename());
            }
        }

        // The profiler statistics run on the current database.
        \local_jedomi\agent\query_profiler::log_query(1, 'SELECT 1', 12.5, 1);
        $aggregate = \local_jedomi\agent\query_profiler::get_aggregate();
        $this->assertSame(1, $aggregate->total_queries);
        // The slowest queries report groups by query on the current database.
        $this->setAdminUser();
        $source = \local_jedomi\reportbuilder\local\systemreports\query_log_aggregate::class;
        \core_reportbuilder\system_report_factory::create($source, \context_system::instance());
        $slowest = \core_reportbuilder\external\systemreports\retrieve::execute(
            $source,
            ['contextid' => \context_system::instance()->id]
        );
        $this->assertCount(1, $slowest['data']['rows']);

        // Each channel has a time limit, and the README documents the databases without one.
        foreach (['web', 'telegram', 'companion', 'agent'] as $channel) {
            $this->assertGreaterThan(0, \local_jedomi\local\query_runner::time_limit_ms($channel));
        }
        $readme = file_get_contents($CFG->dirroot . '/local/jedomi/README.md');
        $this->assertStringContainsString('SQL Server and Oracle have no per-query time limit', $readme);
    }
}
