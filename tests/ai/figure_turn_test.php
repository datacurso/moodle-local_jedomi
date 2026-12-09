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

namespace local_jedomi\ai;

/**
 * Tests for the answers of the tools of one question that the check of the figures reads.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\figure_turn
 */
final class figure_turn_test extends \advanced_testcase {
    public function test_the_check_is_off_until_a_data_tool_answers(): void {
        $turn = new figure_turn();
        $turn->record('execute_sql', json_encode(['rows' => [['n' => 40]]]), false);

        $this->assertFalse($turn->active());
        $this->assertSame([], $turn->ungrounded('40% of users'));
    }

    public function test_a_data_answer_turns_it_on_and_every_answer_of_the_question_grounds_the_figures(): void {
        $turn = new figure_turn();
        $turn->record('execute_sql', json_encode(['rows' => [['n' => 40]]]), false);
        $turn->record('ws_execute', json_encode(['result' => json_encode(['reachpct' => 15])]), true);

        $this->assertTrue($turn->active());
        $this->assertSame([], $turn->ungrounded('15% of them, and 40% of users'));
        $this->assertSame(['55'], $turn->ungrounded('55%'));
    }

    public function test_an_error_answer_is_not_data(): void {
        $turn = new figure_turn();
        $turn->record('ws_execute', json_encode(['error' => 'tool_result_too_large', 'tool' => 'ws_execute']), true);
        $turn->record('demo_report', json_encode(['error' => 'tool_failed', 'tool' => 'demo_report']), true);

        $this->assertFalse($turn->active());
    }

    public function test_no_activity_reads_only_the_data_answers(): void {
        $turn = new figure_turn();
        $turn->record('execute_sql', json_encode(['rows' => [['n' => 3]]]), false);
        $this->assertFalse($turn->no_activity());

        $turn->record('ws_execute', json_encode(['result' => json_encode(['meta' => ['nodata' => true]])]), true);
        $this->assertTrue($turn->no_activity());

        $turn->record('demo_report', json_encode(['meta' => ['nodata' => false], 'reachpct' => 4]), true);
        $this->assertFalse($turn->no_activity());
    }
}
