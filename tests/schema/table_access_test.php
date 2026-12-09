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
 * The tables the administrator blocks, and the ones of Heatmap until they are allowed, are never part of the database
 * schema Jedomi gives the AI: the Heatmap report data is read only through the Heatmap tools.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\schema\table_access
 * @covers     \local_jedomi\schema\table_indexer
 * @covers     \local_jedomi\schema\table_descriptor
 */
final class table_access_test extends \advanced_testcase {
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
     * The tables of a list that the AI may not use.
     *
     * @param string[] $names Table names.
     * @return string[]
     */
    private function blocked_among(array $names): array {
        return array_values(array_filter($names, static fn(string $name): bool => !table_access::is_allowed($name)));
    }

    /**
     * Until the tables are saved, the Heatmap tables (with and without the legacy plugin name) are blocked and the
     * ordinary ones are allowed.
     */
    public function test_default_blocks_the_heatmap_tables(): void {
        unset_config('blocked_tables', 'local_jedomi');
        unset_config('allowed_tables', 'local_jedomi');

        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_logs'));
        $this->assertFalse(table_access::is_allowed('LOCAL_DATACURSO_HEATMAP_DAILY'));
        $this->assertFalse(table_access::is_allowed('{local_datcursoheatmap_logs}'));
        $this->assertTrue(table_access::is_allowed('course'));
        $this->assertTrue(table_access::is_allowed('local_jedomi_agents'));
        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap')); // Not a table of the component.
    }

    /**
     * The administrator can allow the Heatmap tables, and one that appears later (a plugin installed after saving)
     * is blocked again unless it was allowed too.
     */
    public function test_saved_list_allows_heatmap_tables_and_blocks_new_ones(): void {
        table_access::store(['course'], ['local_datacurso_heatmap_daily']);

        $this->assertTrue(table_access::is_allowed('local_datacurso_heatmap_daily'));
        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_brandnew'));
        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertTrue(table_access::is_allowed('user'));
        $this->assertTrue(table_access::is_allowed('local_newplugin_things'));
    }

    /**
     * A table that is both listed as blocked and as an override stays blocked: the explicit block wins.
     */
    public function test_blocked_list_wins_over_overrides(): void {
        table_access::store(['local_datacurso_heatmap_daily'], ['local_datacurso_heatmap_daily']);

        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_daily'));
    }

    /**
     * The tables of a list that are allowed, in their order.
     */
    public function test_filter_allowed_keeps_the_allowed_tables(): void {
        table_access::store(['grade_items'], []);

        $this->assertSame(
            ['course'],
            table_access::filter_allowed(['local_datacurso_heatmap_snap', 'course', 'grade_items', 'local_datcursoheatmap_x'])
        );
    }

    /**
     * The search of tables by intent never returns a Heatmap table, whatever the words of the search.
     */
    public function test_table_search_never_returns_heatmap_tables(): void {
        foreach (['heatmap', 'local_datacurso_heatmap_logs', 'page visit active time scroll', 'daily aggregates'] as $query) {
            $tables = array_column(table_indexer::search($query, 20), 'name');
            foreach ($tables as $table) {
                $this->assertTrue(table_access::is_allowed($table), "'$query' returned $table");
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

        $args = ['tablename' => 'local_datacurso_heatmap_daily'];
        $described = json_decode(handler::run_tool('describe_table', $args, 'admin'), true);
        $searched = json_decode(handler::run_tool('search_tables', ['query' => 'heatmap daily'], 'admin'), true);

        $this->assertSame(['error' => 'permission_denied'], $described);
        $this->assertSame([], $this->blocked_among(array_column($searched['tables'], 'name')));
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
        $this->assertSame([], $this->blocked_among(array_column($found['tables'], 'name')));

        $this->assertSame([], $this->blocked_among(table_descriptor::search_tables('heatmap')['tables']));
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
     * A table blocked by the administrator is refused by the searches, the description and the queries, and allowed
     * again when the administrator allows it.
     */
    public function test_a_table_blocked_by_the_administrator_is_refused_everywhere(): void {
        $this->setAdminUser();
        table_access::store(['grade_items'], []);

        $adminid = (int) get_admin()->id;
        $args = ['tablename' => 'grade_items'];

        $this->assertNotContains('grade_items', array_column(table_indexer::search('grade items', 20), 'name'));
        $this->assertArrayHasKey('error', table_descriptor::describe('grade_items'));
        $this->assertSame(['error' => 'permission_denied'], json_decode(handler::run_tool('describe_table', $args, 'admin'), true));
        $this->assertSame('sql_sensitive_rejected', sql_guard::rejection_reason('SELECT COUNT(*) FROM {grade_items}', $adminid));

        table_access::store([], []);

        $this->assertArrayNotHasKey('error', table_descriptor::describe('grade_items'));
        $this->assertContains('grade_items', array_column(table_indexer::search('grade items', 20), 'name'));
    }

    /**
     * Allowing the Heatmap tables makes them searchable and describable again.
     */
    public function test_allowed_heatmap_tables_are_found_again(): void {
        table_access::store([], ['local_datacurso_heatmap_daily']);

        $this->assertArrayNotHasKey('error', table_descriptor::describe('local_datacurso_heatmap_daily'));
    }

    /**
     * The schema the companion service downloads has no blocked table.
     */
    public function test_companion_schema_extraction_skips_blocked_tables(): void {
        $this->assertFalse(table_access::is_allowed('local_datacurso_heatmap_snap'));
        $this->assertSame(
            ['course'],
            table_access::filter_allowed(['local_datacurso_heatmap_snap', 'course', 'local_datcursoheatmap_x'])
        );
    }
}
