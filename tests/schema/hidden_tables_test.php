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

namespace local_jedomi\schema;

use local_jedomi\local\sql_guard;
use local_jedomi\proxy\handler;

/**
 * The tables of Heatmap are never part of the database schema Jedomi gives the AI: its report data is read only
 * through the Heatmap tools.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\schema\hidden_tables
 * @covers     \local_jedomi\schema\table_indexer
 * @covers     \local_jedomi\schema\table_descriptor
 */
final class hidden_tables_test extends \advanced_testcase {
    /**
     * Skip the test when Heatmap is not installed: its tables are the ones the searches could return.
     */
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        global $DB;
        if (!$DB->get_manager()->table_exists('local_datacurso_heatmap_daily')) {
            $this->markTestSkipped('local_datacurso_heatmap is not installed.');
        }
        $this->resetAfterTest();
    }

    /**
     * The Heatmap tables are recognised with and without the legacy plugin name, ordinary tables are not.
     */
    public function test_heatmap_tables_are_hidden(): void {
        $this->assertTrue(hidden_tables::is_hidden('local_datacurso_heatmap_logs'));
        $this->assertTrue(hidden_tables::is_hidden('LOCAL_DATACURSO_HEATMAP_DAILY'));
        $this->assertTrue(hidden_tables::is_hidden('local_datcursoheatmap_logs'));
        $this->assertFalse(hidden_tables::is_hidden('course'));
        $this->assertFalse(hidden_tables::is_hidden('local_jedomi_agents'));
    }

    /**
     * The search of tables by intent never returns a Heatmap table, whatever the words of the search.
     */
    public function test_table_search_never_returns_heatmap_tables(): void {
        foreach (['heatmap', 'local_datacurso_heatmap_logs', 'page visit active time scroll', 'daily aggregates'] as $query) {
            $tables = array_column(table_indexer::search($query, 20), 'name');
            foreach ($tables as $table) {
                $this->assertFalse(hidden_tables::is_hidden($table), "'$query' returned $table");
            }
        }
    }

    /**
     * A search cached before the exclusion existed is cleaned when it is read.
     */
    public function test_cached_search_with_heatmap_tables_is_cleaned(): void {
        $cache = \cache::make('local_jedomi', 'schema_cache');
        $key = 'tbl_idx_' . md5('visits|8');
        $cache->set($key, [
            ['name' => 'local_datacurso_heatmap_logs', 'comment' => ''],
            ['name' => 'logstore_standard_log', 'comment' => ''],
        ]);

        $this->assertSame(['logstore_standard_log'], array_column(table_indexer::search('visits', 8), 'name'));
    }

    /**
     * The table tools of the web chat give no structure and no name of a Heatmap table.
     */
    public function test_web_chat_table_tools_hide_heatmap_tables(): void {
        $this->setAdminUser();

        $described = json_decode(handler::run_tool('describe_table', ['tablename' => 'local_datacurso_heatmap_daily'], 'admin'), true);
        $searched = json_decode(handler::run_tool('search_tables', ['query' => 'heatmap daily'], 'admin'), true);

        $this->assertSame(['error' => 'permission_denied'], $described);
        $this->assertSame([], array_filter(array_column($searched['tables'], 'name'), [hidden_tables::class, 'is_hidden']));
    }

    /**
     * The agent tools and the plain descriptor give no Heatmap table either.
     */
    public function test_agent_tools_and_descriptor_hide_heatmap_tables(): void {
        $described = json_decode((new \local_jedomi\agent\tool\describe_table_tool())
            ->execute((object) ['tablename' => 'local_datacurso_heatmap_logs']), true);
        $this->assertSame(['error' => 'permission_denied'], $described);

        $found = json_decode((new \local_jedomi\agent\tool\search_tables_tool())
            ->execute((object) ['query' => 'heatmap', 'limit' => 20]), true);
        $this->assertSame([], array_filter(array_column($found['tables'], 'name'), [hidden_tables::class, 'is_hidden']));

        $this->assertSame([], array_filter(table_descriptor::search_tables('heatmap')['tables'], [hidden_tables::class, 'is_hidden']));
        $this->assertArrayHasKey('error', table_descriptor::describe('local_datacurso_heatmap_logs'));
    }

    /**
     * A query on a Heatmap table is refused for everyone, administrators included: the report is read with its tools.
     */
    public function test_database_query_on_a_heatmap_table_is_refused(): void {
        $this->setAdminUser();
        $reason = sql_guard::rejection_reason('SELECT COUNT(*) FROM {local_datacurso_heatmap_daily}', (int) get_admin()->id);

        $this->assertSame('sql_sensitive_rejected', $reason);
    }

    /**
     * The schema the companion service downloads has no Heatmap table.
     */
    public function test_companion_schema_extraction_skips_heatmap_tables(): void {
        $this->assertTrue(hidden_tables::is_hidden('local_datacurso_heatmap_snap'));
        $this->assertSame(
            ['course'],
            hidden_tables::without(['local_datacurso_heatmap_snap', 'course', 'local_datcursoheatmap_x'])
        );
    }
}
