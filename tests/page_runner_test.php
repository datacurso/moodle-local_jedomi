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
 * The test runner tests/fixtures/page_runner.php leaves no report records behind.
 *
 * The page runs in its own process. The records it writes are invisible to the reset of the test process, which only
 * resets the tables that process wrote to. A system report record left by the page stays in the database while the
 * id sequence of its table is restarted after a later test, so on PostgreSQL the next report created collides with it.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class page_runner_test extends \advanced_testcase {
    /**
     * A page that shows a system report, opened through the runner, leaves the report table as it was.
     */
    public function test_a_page_with_a_report_leaves_no_report_record(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $before = $DB->count_records('reportbuilder_report');

        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner)
            . ' admin admin_settings.php ' . escapeshellarg(json_encode(['tab' => 'agents'])) . ' 2>&1');

        $this->assertStringContainsString('data-region="core_reportbuilder/report"', $output);
        $this->assertSame($before, $DB->count_records('reportbuilder_report'));
    }
}
