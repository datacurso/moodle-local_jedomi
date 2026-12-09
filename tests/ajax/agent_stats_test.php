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
 * Tests for the statistics endpoint of the Agents tab (ajax/agent_stats.php).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\ajax;

use local_jedomi\agent\agent_manager;

/**
 * The endpoint answers the summary of the agents report and, with an agent id, the figures of that agent. It ends the
 * request when it refuses a user, so each call runs in its own process through tests/fixtures/page_runner.php.
 *
 * @coversNothing
 */
final class agent_stats_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        // The endpoint runs in a separate PHP process, which only sees committed data (PostgreSQL included).
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    /**
     * Call the endpoint.
     *
     * @param string $username User that calls it.
     * @param array $params Request parameters; _sesskey sends another session key.
     * @return string Raw output.
     */
    private function call(string $username, array $params): string {
        global $CFG;
        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($username)
            . ' ajax/agent_stats.php ' . escapeshellarg(json_encode($params)) . ' 2>&1');
    }

    /**
     * Create an agent that ran once.
     *
     * @return int Agent id.
     */
    private function agent_that_ran(): int {
        $creator = $this->getDataGenerator()->create_user();
        $id = agent_manager::create_agent((object) [
            'userid' => $creator->id, 'prompt' => 'Counts courses', 'schedule_cron' => '0 8 * * *', 'enabled' => 1,
        ]);
        agent_manager::mark_run($id, true, 'ok');
        return $id;
    }

    /**
     * The summary keeps working and carries the tiles.
     */
    public function test_summary_carries_the_tiles(): void {
        $this->agent_that_ran();

        $answer = json_decode(trim($this->call('admin', [])), true);

        $this->assertTrue($answer['ok']);
        $this->assertSame(1, $answer['charts']['totals']['agents']);
    }

    /**
     * With an agent id the endpoint answers the figures and the per-day split of that agent.
     */
    public function test_agent_figures_for_a_user_who_manages_agents(): void {
        $id = $this->agent_that_ran();
        $manager = $this->getDataGenerator()->create_user(['username' => 'agentmanager']);
        $this->getDataGenerator()->role_assign('manager', $manager->id);

        $answer = json_decode(trim($this->call('agentmanager', ['agentid' => $id])), true);

        $this->assertTrue($answer['ok']);
        $this->assertCount(30, $answer['agent']['per_day']);
        $this->assertArrayHasKey('log_enabled', $answer['agent']);
        $this->assertArrayHasKey('lastrun', $answer['agent']);
    }

    /**
     * A user without the capability to manage agents gets nothing.
     */
    public function test_user_without_the_capability_is_refused(): void {
        $id = $this->agent_that_ran();
        $this->getDataGenerator()->create_user(['username' => 'plainuser']);

        $output = $this->call('plainuser', ['agentid' => $id]);

        $this->assertStringNotContainsString('"ok":true', $output);
        $this->assertStringNotContainsString('per_day', $output);
    }

    /**
     * A request with another session key is refused.
     */
    public function test_wrong_session_key_is_refused(): void {
        $id = $this->agent_that_ran();

        $output = $this->call('admin', ['agentid' => $id, '_sesskey' => 'wrong']);

        $this->assertStringNotContainsString('"ok":true', $output);
        $this->assertStringNotContainsString('per_day', $output);
    }

    /**
     * An agent that does not exist is answered with an error, not with empty figures.
     */
    public function test_unknown_agent_is_an_error(): void {
        $answer = json_decode(trim($this->call('admin', ['agentid' => 999999])), true);

        $this->assertFalse($answer['ok']);
        $this->assertNotEmpty($answer['error']);
    }
}
