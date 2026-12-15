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

use core_external\external_api;
use local_jedomi\agent\agent_manager;
use local_jedomi\local\service\pending_action_service;

/**
 * Tests for confirming or cancelling together the actions the web chat held from one answer.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\resolve_actions
 * @covers     \local_jedomi\local\service\pending_action_service
 */
final class resolve_actions_test extends \advanced_testcase {
    /** @var string Batch of the tests. */
    private const BATCH = 'abcdefghijklmnopqrstuvwxyz012345';

    /**
     * Call the web service and clean its result like the AJAX layer does.
     *
     * @param string $batchid Batch id.
     * @param bool $confirm Whether the user confirms.
     * @param string $keyword Confirmation keyword typed by the user.
     * @return array
     */
    private function resolve(string $batchid, bool $confirm, string $keyword = ''): array {
        return external_api::clean_returnvalue(
            resolve_actions::execute_returns(),
            resolve_actions::execute($batchid, $confirm, $keyword)
        );
    }

    /**
     * The confirmation keyword the panel asks the user to type for critical actions.
     *
     * @return string
     */
    private function keyword(): string {
        return \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));
    }

    /**
     * Hold the creation of a course in a batch of the admin.
     *
     * @param string $shortname Short name of the course.
     * @param string $batchid Batch id.
     * @return int Pending action id.
     */
    private function hold_course(string $shortname, string $batchid = self::BATCH): int {
        $categoryid = (int) \core_course_category::get_default()->id;
        return (int) pending_action_service::hold((int) get_admin()->id, 'ws_execute', [
            'wsname' => 'core_course_create_courses',
            'params' => json_encode(['courses' => [['fullname' => 'New', 'shortname' => $shortname,
                'categoryid' => $categoryid]]]),
        ], 0, 0, $batchid)['id'];
    }

    /**
     * Create a scheduled agent of the admin.
     *
     * @return int Agent id.
     */
    private function create_agent(): int {
        return agent_manager::create_agent((object) [
            'userid' => (int) get_admin()->id,
            'name' => 'Daily report',
            'prompt' => 'Count the users',
            'schedule_cron' => '0 8 * * *',
        ]);
    }

    /**
     * Confirming a batch runs every action in order, removes them and reports each result.
     */
    public function test_confirm_runs_every_action_of_the_batch(): void {
        global $DB;
        $this->resetAfterTest();
        // Reset without the rollback of a test transaction, so an open transaction would be seen.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $ids = [$this->hold_course('batch1'), $this->hold_course('batch2'), $this->hold_course('batch3')];
        $sink = $this->redirectEvents();

        $result = $this->resolve(self::BATCH, true);

        $this->assertSame(3, $result['executed']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame(0, $result['cancelled']);
        $this->assertSame($ids, array_column($result['results'], 'id'));
        $this->assertSame(['executed', 'executed', 'executed'], array_column($result['results'], 'status'));
        $this->assertStringContainsString('batch2', $result['results'][1]['result']);
        foreach (['batch1', 'batch2', 'batch3'] as $shortname) {
            $this->assertTrue($DB->record_exists('course', ['shortname' => $shortname]));
        }
        $this->assertSame(0, $DB->count_records(pending_action_service::TABLE));
        $this->assertFalse($DB->is_transaction_started(), 'No transaction is left open');
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_jedomi\event\action_confirmed);
        $this->assertCount(3, $events, 'Each action logs its own event');
    }

    /**
     * Cancelling a batch removes every action without running it, and each logs its event.
     */
    public function test_cancel_removes_every_action_without_running_it(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->hold_course('cancel1');
        $this->hold_course('cancel2');
        $sink = $this->redirectEvents();

        $result = $this->resolve(self::BATCH, false);

        $this->assertSame(
            ['executed' => 0, 'failed' => 0, 'cancelled' => 2],
            array_intersect_key($result, ['executed' => 0, 'failed' => 0, 'cancelled' => 0])
        );
        $this->assertSame(['cancelled', 'cancelled'], array_column($result['results'], 'status'));
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'cancel1']));
        $this->assertSame(0, $DB->count_records(pending_action_service::TABLE));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_jedomi\event\action_cancelled);
        $this->assertCount(2, $events);
    }

    /**
     * An action that fails does not stop the next ones, and its result gives the real reason.
     */
    public function test_a_failure_does_not_stop_the_others_and_reports_its_reason(): void {
        global $DB;
        $this->resetAfterTest();
        // Reset without the rollback of a test transaction, so an open transaction would be seen.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->hold_course('partial1');
        $this->hold_course('partial1');
        $this->hold_course('partial2');

        $result = $this->resolve(self::BATCH, true);

        $this->assertSame(2, $result['executed']);
        $this->assertSame(1, $result['failed']);
        $this->assertSame(['executed', 'failed', 'executed'], array_column($result['results'], 'status'));
        $this->assertSame(get_string(
            'pending_action_failed_reason',
            'local_jedomi',
            get_string('shortnametaken', 'error', 'partial1')
        ), $result['results'][1]['message']);
        $this->assertTrue($DB->record_exists('course', ['shortname' => 'partial2']));
        $this->assertFalse($DB->is_transaction_started());
    }

    /**
     * An expired action of the batch is reported as failed with its reason; the others still run.
     */
    public function test_expired_action_is_reported_and_the_others_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $expired = $this->hold_course('expired1');
        $this->hold_course('expired2');
        $DB->set_field(
            pending_action_service::TABLE,
            'timecreated',
            time() - pending_action_service::EXPIRY - 1,
            ['id' => $expired]
        );

        $result = $this->resolve(self::BATCH, true);

        $this->assertSame(['failed', 'executed'], array_column($result['results'], 'status'));
        $this->assertSame(get_string('pending_action_expired', 'local_jedomi'), $result['results'][0]['message']);
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'expired1']));
        $this->assertTrue($DB->record_exists('course', ['shortname' => 'expired2']));
    }

    /**
     * The actions of another user, and of another batch, are never touched.
     */
    public function test_batch_of_another_user_or_another_batch_is_untouched(): void {
        global $DB;
        $this->resetAfterTest();
        $this->hold_course('other1');
        $this->setAdminUser();
        $mine = $this->hold_course('mine1', 'zyxwvutsrqponmlkjihgfedcba543210');
        $this->setUser($this->getDataGenerator()->create_user());

        $result = $this->resolve(self::BATCH, true);

        $this->assertSame([], $result['results']);
        $this->assertSame(0, $result['executed']);
        $this->assertSame(2, $DB->count_records(pending_action_service::TABLE));
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'other1']));

        $this->setAdminUser();
        $this->resolve(self::BATCH, false);
        $this->assertTrue($DB->record_exists(pending_action_service::TABLE, ['id' => $mine]), 'Another batch is kept');
    }

    /**
     * A batch with a critical action runs nothing without the confirmation keyword, and everything with it.
     */
    public function test_critical_batch_needs_the_keyword_once(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $agentid = $this->create_agent();
        pending_action_service::hold((int) get_admin()->id, 'delete_agent', ['id' => $agentid], 0, 0, self::BATCH);
        $this->hold_course('critical1');

        foreach (['', 'yes'] as $wrong) {
            try {
                $this->resolve(self::BATCH, true, $wrong);
                $this->fail('A critical batch must not run without the keyword');
            } catch (\moodle_exception $e) {
                $this->assertSame('confirm_keyword_required', $e->errorcode);
            }
        }
        $this->assertNotNull(agent_manager::get_agent($agentid));
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'critical1']));
        $this->assertSame(2, $DB->count_records(pending_action_service::TABLE));

        $result = $this->resolve(self::BATCH, true, $this->keyword());

        $this->assertSame(2, $result['executed']);
        $this->assertNull(agent_manager::get_agent($agentid));
        $this->assertTrue($DB->record_exists('course', ['shortname' => 'critical1']));
    }

    /**
     * Guests cannot resolve a batch.
     */
    public function test_guest_cannot_resolve(): void {
        $this->resetAfterTest();
        $this->setGuestUser();

        $this->expectException(\moodle_exception::class);
        resolve_actions::execute(self::BATCH, true);
    }
}
