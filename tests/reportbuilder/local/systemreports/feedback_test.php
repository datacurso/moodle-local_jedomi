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


namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\external\systemreports\retrieve;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\system_report_factory;
use local_jedomi\local\service\feedback_service;
use local_jedomi\output\admin\feedback_tab;
use local_jedomi\reportbuilder\local\helpers\filtered_ids;

/**
 * Tests for the system report of the Feedback tab (3488).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\reportbuilder\local\systemreports\feedback
 * @covers     \local_jedomi\reportbuilder\local\entities\feedback
 * @covers     \local_jedomi\local\service\feedback_service
 * @covers     \local_jedomi\output\admin\feedback_tab
 */
final class feedback_test extends \advanced_testcase {
    /**
     * Store a rating at a given moment.
     *
     * @param int $userid User who rated.
     * @param string $rating Rating, good or bad.
     * @param string $answer Rated answer.
     * @param string $comment Comment; '' for none.
     * @param int $time Moment of the rating.
     */
    private function rate(int $userid, string $rating, string $answer, string $comment, int $time): void {
        global $DB;
        $DB->insert_record('local_jedomi_feedback', (object) [
            'userid' => $userid,
            'rating' => $rating,
            'sessionid' => 's',
            'messagetext' => $answer,
            'feedbackcomment' => $comment === '' ? null : $comment,
            'timecreated' => $time,
            'timemodified' => $time,
        ]);
    }

    /**
     * Store the ratings of the tests: Ann rated two answers (one with a comment), Bob one, 10 days ago.
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: int} Ann, Bob and the current time.
     */
    private function ratings(): array {
        $ann = $this->getDataGenerator()->create_user(['firstname' => 'Ann', 'lastname' => 'Alpha']);
        $bob = $this->getDataGenerator()->create_user(['firstname' => 'Bob', 'lastname' => 'Beta']);
        $now = time();
        $this->rate((int) $ann->id, 'good', 'Answer A', '', $now - 300);
        $this->rate((int) $ann->id, 'bad', 'Answer B', 'Too vague', $now - 200);
        $this->rate((int) $bob->id, 'bad', 'Answer C', '', $now - 10 * DAYSECS);
        return [$ann, $bob, $now];
    }

    /**
     * A report for the current user, with the given filter values saved for them.
     *
     * @param array $filters Filter values.
     * @return \core_reportbuilder\system_report
     */
    private function report(array $filters = []): \core_reportbuilder\system_report {
        $report = system_report_factory::create(feedback::class, \context_system::instance());
        user_filter_manager::set($report->get_report_persistent()->get('id'), $filters);
        return $report;
    }

    /**
     * Rows of the report for the current user, as HTML cells.
     *
     * @param array $filters Filter values.
     * @return array[]
     */
    private function rows(array $filters = []): array {
        $this->report($filters);
        $result = retrieve::execute(feedback::class, ['contextid' => \context_system::instance()->id], '', '', 0, [], 0, 100);
        return array_map(fn(array $row): array => array_map('strval', $row['columns']), $result['data']['rows']);
    }

    /**
     * Cells without tags.
     *
     * @param array $rows Rows.
     * @param int $column Column index.
     * @return string[]
     */
    private function texts(array $rows, int $column): array {
        return array_map(fn(array $row): string => trim(html_entity_decode(strip_tags($row[$column]))), $rows);
    }

    /**
     * Statistics of the ratings that match the filters.
     *
     * @param array $filters Filter values.
     * @return array
     */
    private function stats(array $filters = []): array {
        return feedback_service::get_stats(filtered_ids::sql($this->report($filters)));
    }

    /**
     * The report lists date, user, rating, answer and comment, newest first, with the text escaped and shortened.
     */
    public function test_columns_and_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$ann, $bob] = $this->ratings();
        $long = str_repeat('word ', 80) . '<b>end</b>';
        $this->rate((int) $bob->id, 'good', $long, '<i>nice</i>', time() - 100);

        $rows = $this->rows();

        $this->assertCount(4, $rows);
        $this->assertSame([fullname($bob), fullname($ann), fullname($ann), fullname($bob)], $this->texts($rows, 1));
        $this->assertSame(
            [get_string('action_helpful', 'local_jedomi'), get_string('action_helpful', 'local_jedomi'),
                get_string('action_improve', 'local_jedomi'), get_string('action_improve', 'local_jedomi')],
            $this->texts($rows, 2)
        );
        $this->assertSame(['Answer A', 'Answer B', 'Answer C'], array_slice($this->texts($rows, 3), 1));
        $this->assertLessThan(200, \core_text::strlen($this->texts($rows, 3)[0]), 'The rated answer is shortened');
        $this->assertStringNotContainsString('<b>', $rows[0][3], 'The answer is escaped');
        $this->assertStringNotContainsString('<i>', $rows[0][4], 'The comment is escaped');
        $this->assertSame(['<i>nice</i>', '', 'Too vague', ''], array_map(
            fn(string $cell): string => trim(html_entity_decode(strip_tags($cell))),
            array_column($rows, 4)
        ));
        $this->assertNotSame('', $this->texts($rows, 0)[0]);
    }

    /**
     * The date, rating and user filters restrict the report.
     */
    public function test_filters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, , $now] = $this->ratings();

        $bad = ['feedback:rating_operator' => select::EQUAL_TO, 'feedback:rating_value' => feedback_service::RATING_BAD];
        $byuser = ['user:fullname_operator' => text::CONTAINS, 'user:fullname_value' => 'Bob'];
        $recent = ['feedback:timecreated_operator' => date::DATE_RANGE, 'feedback:timecreated_from' => $now - DAYSECS,
            'feedback:timecreated_to' => $now + DAYSECS];

        $this->assertSame(['Answer B', 'Answer C'], $this->texts($this->rows($bad), 3));
        $this->assertSame(['Answer C'], $this->texts($this->rows($byuser), 3));
        $this->assertSame(['Answer A', 'Answer B'], $this->texts($this->rows($recent), 3));
    }

    /**
     * The four figures count every rating without filters.
     */
    public function test_stats_without_filters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->ratings();

        $this->assertSame(['total' => 3, 'good' => 1, 'bad' => 2, 'withcomment' => 1], $this->stats());
        $this->assertSame(['total' => 0, 'good' => 0, 'bad' => 0, 'withcomment' => 0], feedback_service::get_stats(
            ['SELECT id FROM {local_jedomi_feedback} WHERE 1 = 0', []]
        ));
    }

    /**
     * The figures follow the filters of the report.
     */
    public function test_stats_follow_the_filters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, , $now] = $this->ratings();

        $recent = ['feedback:timecreated_operator' => date::DATE_RANGE, 'feedback:timecreated_from' => $now - DAYSECS,
            'feedback:timecreated_to' => $now + DAYSECS];
        $byuser = ['user:fullname_operator' => text::CONTAINS, 'user:fullname_value' => 'Bob'];
        $bad = ['feedback:rating_operator' => select::EQUAL_TO, 'feedback:rating_value' => feedback_service::RATING_BAD];

        $this->assertSame(['total' => 2, 'good' => 1, 'bad' => 1, 'withcomment' => 1], $this->stats($recent));
        $this->assertSame(['total' => 1, 'good' => 0, 'bad' => 1, 'withcomment' => 0], $this->stats($byuser));
        $this->assertSame(['total' => 2, 'good' => 0, 'bad' => 2, 'withcomment' => 1], $this->stats($bad));
    }

    /**
     * The tiles show the counts, the share to improve as a percentage and no division by zero.
     */
    public function test_indicators_for_the_tiles(): void {
        $this->assertSame([
            'total' => 4,
            'good' => 3,
            'bad' => get_string('feedback_count_percent', 'local_jedomi', ['count' => 1, 'percent' => 25]),
            'withcomment' => 1,
        ], feedback_tab::export_indicators(['total' => 4, 'good' => 3, 'bad' => 1, 'withcomment' => 1]));
        $this->assertSame(
            get_string('feedback_count_percent', 'local_jedomi', ['count' => 0, 'percent' => 0]),
            feedback_tab::export_indicators(['total' => 0, 'good' => 0, 'bad' => 0, 'withcomment' => 0])['bad']
        );
    }

    /**
     * Only users who configure the site can view the report, like the other tabs.
     */
    public function test_report_requires_the_site_configuration_permission(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->setUser($manager);

        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $this->report()->require_can_view();
    }

    /**
     * The report can be downloaded.
     */
    public function test_report_is_downloadable(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue($this->report()->can_be_downloaded());
    }

    /**
     * ajax/feedback_stats.php gives the figures of the ratings that match the filters, only to site administrators.
     */
    public function test_stats_endpoint_follows_the_report_filters(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->getDataGenerator()->create_user(['username' => 'feedbackmanager']);
        $this->getDataGenerator()->role_assign('manager', \core_user::get_user_by_username('feedbackmanager')->id);
        $this->ratings();
        $this->setAdminUser();
        $this->report(['feedback:rating_operator' => select::EQUAL_TO, 'feedback:rating_value' => feedback_service::RATING_BAD]);

        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        $request = static fn(string $username): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($runner) . ' ' . escapeshellarg($username) . ' ajax/feedback_stats.php {} 2>&1');

        $answer = json_decode(trim($request('admin')), true);
        $this->assertTrue($answer['ok'] ?? false);
        $this->assertSame(2, $answer['indicators']['total']);
        $this->assertSame(0, $answer['indicators']['good']);
        $this->assertSame(1, $answer['indicators']['withcomment']);
        $this->assertStringNotContainsString('"ok":true', $request('feedbackmanager'));
    }
}
