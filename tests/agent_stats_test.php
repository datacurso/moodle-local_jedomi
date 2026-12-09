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

/**
 * Tests for the numbers of the summary and of the agent panel of the Agents tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi;

use local_jedomi\agent\agent_manager;

/**
 * Tiles of the summary and the per-agent figures, counted from the agent_run events of the standard log.
 *
 * @covers \local_jedomi\agent\agent_manager
 */
final class agent_stats_test extends \advanced_testcase {
    /**
     * Enable or disable the standard log store.
     *
     * @param bool $enabled Whether the store is enabled.
     */
    private function use_standard_log(bool $enabled): void {
        set_config('enabled_stores', $enabled ? 'logstore_standard' : '', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
    }

    /**
     * Create an agent.
     *
     * @param string $prompt Instruction.
     * @param int $enabled Whether it starts enabled.
     * @return int Agent id.
     */
    private function make_agent(string $prompt, int $enabled = 1): int {
        $creator = $this->getDataGenerator()->create_user();
        return agent_manager::create_agent((object) [
            'userid' => $creator->id, 'prompt' => $prompt, 'schedule_cron' => '0 8 * * *', 'enabled' => $enabled,
        ]);
    }

    /**
     * Move the oldest logged run of an agent back in time.
     *
     * @param int $agentid Agent id.
     * @param int $daysago Days to move it back.
     */
    private function age_oldest_run(int $agentid, int $daysago): void {
        global $DB;
        $runs = $DB->get_records(
            'logstore_standard_log',
            ['eventname' => '\\' . \local_jedomi\event\agent_run::class, 'objectid' => $agentid],
            'id ASC'
        );
        $this->assertNotEmpty($runs);
        $first = reset($runs);
        $DB->set_field('logstore_standard_log', 'timecreated', time() - ($daysago * DAYSECS), ['id' => $first->id]);
    }

    /**
     * The four tiles of the summary: agents, active, disabled and executions of the last 30 days, for the matching agents.
     */
    public function test_summary_tiles_count_agents_and_executions(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->use_standard_log(true);
        $on = $this->make_agent('Runs twice', 1);
        $other = $this->make_agent('Runs once', 1);
        $off = $this->make_agent('Disabled and runs once', 0);
        agent_manager::mark_run($on, true, 'ok');
        agent_manager::mark_run($on, false, 'failed');
        agent_manager::mark_run($other, true, 'ok');
        agent_manager::mark_run($off, true, 'ok');
        $this->age_oldest_run($off, 45);

        $all = agent_manager::get_chart_stats([])->totals;
        $this->assertSame(3, $all->agents);
        $this->assertSame(2, $all->enabled);
        $this->assertSame(1, $all->disabled);
        $this->assertSame(3, $all->executions, 'Runs older than 30 days are not counted');

        $enabled = agent_manager::get_chart_stats(['status' => 'enabled'])->totals;
        $this->assertSame(2, $enabled->agents);
        $this->assertSame(0, $enabled->disabled);
        $this->assertSame(3, $enabled->executions);

        $none = agent_manager::get_chart_stats(['status' => 'disabled'])->totals;
        $this->assertSame(1, $none->agents);
        $this->assertSame(0, $none->executions);
    }

    /**
     * Without the standard log the executions tile counts the last run of each agent, like the chart.
     */
    public function test_summary_tiles_without_the_standard_log(): void {
        $this->resetAfterTest();
        $this->use_standard_log(false);
        $one = $this->make_agent('One');
        $this->make_agent('Never run');
        agent_manager::mark_run($one, true, 'ok');

        $totals = agent_manager::get_chart_stats([])->totals;
        $this->assertSame(2, $totals->agents);
        $this->assertSame(1, $totals->executions);
    }

    /**
     * The panel of an agent splits its runs of each day into successful and failed ones, from its own log only.
     */
    public function test_agent_stats_split_successful_and_failed_runs_per_day(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->use_standard_log(true);
        $id = $this->make_agent('Watched agent');
        $other = $this->make_agent('Another agent');
        agent_manager::mark_run($id, true, 'ok');
        agent_manager::mark_run($id, false, 'failed');
        agent_manager::mark_run($id, true, 'ok');
        agent_manager::mark_run($id, true, 'ok');
        agent_manager::mark_run($other, false, 'failed');
        $this->age_oldest_run($id, 2);

        $stats = agent_manager::get_agent_stats($id);

        $this->assertTrue($stats->log_enabled);
        $this->assertCount(30, $stats->per_day);
        $today = end($stats->per_day);
        $this->assertSame(date('Y-m-d'), $today->day);
        $this->assertSame(2, $today->success);
        $this->assertSame(1, $today->failed);
        $before = $stats->per_day[27];
        $this->assertSame(date('Y-m-d', time() - (2 * DAYSECS)), $before->day);
        $this->assertSame(1, $before->success);
        $this->assertSame(0, $before->failed);
        $this->assertSame(4, $stats->executions_30d);
        $this->assertSame(1, $stats->failed_30d, 'The failure of the other agent is not counted');
        $agent = agent_manager::get_agent($id);
        $this->assertSame((int) $agent->lastrun, $stats->lastrun);
        $this->assertSame((int) $agent->nextrun, $stats->nextrun);
    }

    /**
     * Runs older than 30 days are left out of the figures and of the chart.
     */
    public function test_agent_stats_ignore_runs_older_than_30_days(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->use_standard_log(true);
        $id = $this->make_agent('Old runs');
        agent_manager::mark_run($id, false, 'failed');
        agent_manager::mark_run($id, true, 'ok');
        $this->age_oldest_run($id, 40);

        $stats = agent_manager::get_agent_stats($id);

        $this->assertSame(1, $stats->executions_30d);
        $this->assertSame(0, $stats->failed_30d);
    }

    /**
     * Without the standard log only the last run is known: the chart has it and the figures that need the log are empty.
     */
    public function test_agent_stats_without_the_standard_log_fall_back_to_the_last_run(): void {
        $this->resetAfterTest();
        $this->use_standard_log(false);
        $id = $this->make_agent('No log');
        agent_manager::mark_run($id, true, 'ok');

        $stats = agent_manager::get_agent_stats($id);

        $this->assertFalse($stats->log_enabled);
        $this->assertCount(30, $stats->per_day);
        $today = end($stats->per_day);
        $this->assertSame(1, $today->success);
        $this->assertSame(0, $today->failed);
        $this->assertNull($stats->executions_30d);
        $this->assertNull($stats->failed_30d);
        $this->assertGreaterThan(0, $stats->lastrun);
    }

    /**
     * An agent that does not exist has no figures.
     */
    public function test_agent_stats_of_an_unknown_agent_fail(): void {
        $this->resetAfterTest();
        $this->expectException(\moodle_exception::class);
        agent_manager::get_agent_stats(999999);
    }
}
