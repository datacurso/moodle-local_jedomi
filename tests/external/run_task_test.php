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

namespace local_jedomi\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/failing_test_scheduled_task.php');

/**
 * Tests for the task execution function of the companion service.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\run_task
 */
final class run_task_test extends \advanced_testcase {
    /** @var string Secret of the site used by the tests. */
    private const SECRET = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('hmac_secret', self::SECRET, 'local_jedomi');
    }

    /**
     * Run a task through the signed web service.
     *
     * @param string $taskclass Task class.
     * @param bool $sync Whether it runs synchronously.
     * @return array Result of the web service.
     */
    private function call_task(string $taskclass, bool $sync): array {
        $params = ['task_class' => $taskclass, 'sync' => $sync];
        ksort($params);
        $hash = hash('sha256', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $now = time();
        $signature = hash_hmac('sha256', "local_jedomi_run_task:{$now}:{$hash}", self::SECRET);
        return run_task::execute($taskclass, $sync, $signature, $now, $hash);
    }

    /**
     * JEDOMI404-SEC-009: the synchronous mode runs only scheduled tasks; an adhoc task class is refused without running.
     */
    public function test_sync_mode_refuses_an_adhoc_task(): void {
        $result = $this->call_task('\\local_jedomi\\task\\run_scheduled_task_adhoc', true);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString(get_string('task_not_found_msg', 'local_jedomi'), $result['output']);
        $this->assertStringNotContainsString('no classname in custom data', $result['output'], 'The task never ran');
    }

    /**
     * JEDOMI404-SEC-009: a scheduled task that fails with any error gives a safe message, never the raw error.
     */
    public function test_sync_failure_never_returns_the_raw_error(): void {
        global $DB;
        $DB->insert_record('task_scheduled', (object) ['component' => 'local_jedomi',
            'classname' => '\\local_jedomi\\task\\failing_test_scheduled_task', 'minute' => '0', 'hour' => '0',
            'day' => '*', 'month' => '*', 'dayofweek' => '*', 'nextruntime' => time() + DAYSECS, 'disabled' => 0]);

        $result = $this->call_task('\\local_jedomi\\task\\failing_test_scheduled_task', true);

        $this->assertSame('error', $result['status']);
        $this->assertStringNotContainsString(\local_jedomi\task\failing_test_scheduled_task::SECRET_MESSAGE, $result['output']);
        $this->assertStringContainsString(
            \local_jedomi\local\safe_error::for_model(new \Error('x')),
            $result['output']
        );
    }
}
