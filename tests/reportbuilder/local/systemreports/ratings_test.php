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

namespace local_jedomi\reportbuilder\local\systemreports;

use core_reportbuilder\external\systemreports\retrieve;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\user_filter_manager;
use core_reportbuilder\manager;
use core_reportbuilder\system_report_factory;
use local_jedomi\local\service\feedback_service;
use local_jedomi\reportbuilder\local\entities\feedback;
use local_jedomi\reportbuilder\local\helpers\filtered_ids;

/**
 * Tests for the ratings system report of the Ratings tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\reportbuilder\local\systemreports\ratings
 * @covers     \local_jedomi\reportbuilder\local\entities\feedback
 */
final class ratings_test extends \advanced_testcase {
    /**
     * Insert a rating directly, with a fixed creation time.
     *
     * @param int $userid User who rated.
     * @param string $rating good or bad.
     * @param int $time Creation time.
     * @param string $text Answer excerpt.
     * @param string|null $comment Comment, if any.
     * @return int Id of the rating.
     */
    private function rate(int $userid, string $rating, int $time, string $text = 'Answer', ?string $comment = null): int {
        global $DB;
        return (int) $DB->insert_record(feedback_service::TABLE, (object) [
            'userid' => $userid,
            'rating' => $rating,
            'sessionid' => 's',
            'messagetext' => $text,
            'feedbackcomment' => $comment,
            'timecreated' => $time,
            'timemodified' => $time,
        ]);
    }

    /**
     * The ratings report for the current user, with the given filter values saved for them.
     *
     * @param array $filters Filter values.
     * @return \core_reportbuilder\system_report
     */
    private function report(array $filters = []): \core_reportbuilder\system_report {
        $report = system_report_factory::create(ratings::class, \context_system::instance());
        user_filter_manager::set($report->get_report_persistent()->get('id'), $filters);
        manager::reset_caches();
        return system_report_factory::create(ratings::class, \context_system::instance());
    }

    /**
     * Rows of the report for the current user, as HTML cells.
     *
     * @param array $filters Filter values.
     * @return array[]
     */
    private function rows(array $filters = []): array {
        $this->report($filters);
        $result = retrieve::execute(ratings::class, ['contextid' => \context_system::instance()->id], '', '', 0, [], 0, 100);
        return array_map(fn(array $row): array => array_map('strval', $row['columns']), $result['data']['rows']);
    }

    /**
     * Cells of a column without tags.
     *
     * @param array $rows Rows.
     * @param int $column Column index.
     * @return string[]
     */
    private function texts(array $rows, int $column): array {
        return array_map(fn(array $row): string => trim(html_entity_decode(strip_tags($row[$column]))), $rows);
    }

    /**
     * The report lists the ratings of logged-in users newest first: date, user linked to the profile, rating, escaped
     * and shortened answer excerpt (a dash without text) and escaped comment (a dash without comment).
     */
    public function test_columns(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Pérez']);
        $this->rate((int) $user->id, 'good', 1000);
        $this->rate((int) $user->id, 'bad', 3000, '<b>Bold</b> ' . str_repeat('long ', 100), '<i>Too vague</i>');
        $this->rate((int) $user->id, 'good', 2000, '');
        $this->rate((int) $CFG->siteguest, 'bad', 4000);
        $this->rate(0, 'bad', 5000);

        $rows = $this->rows();

        $this->assertCount(3, $rows, 'The guest user and ratings without a user are left out');
        $this->assertSame([
            userdate(3000, get_string('strftimedatetimeshort', 'core_langconfig')),
            userdate(2000, get_string('strftimedatetimeshort', 'core_langconfig')),
            userdate(1000, get_string('strftimedatetimeshort', 'core_langconfig')),
        ], $this->texts($rows, 0));
        $this->assertSame(['Ana Pérez', 'Ana Pérez', 'Ana Pérez'], $this->texts($rows, 1));
        $this->assertStringContainsString('/user/profile.php?id=' . $user->id, $rows[0][1]);
        $this->assertSame([
            get_string('ratings_rating_bad', 'local_jedomi'),
            get_string('ratings_rating_good', 'local_jedomi'),
            get_string('ratings_rating_good', 'local_jedomi'),
        ], $this->texts($rows, 2));
        $this->assertStringNotContainsString('<b>', $rows[0][3], 'The answer excerpt is plain text');
        $this->assertStringStartsWith('Bold long', $this->texts($rows, 3)[0]);
        $this->assertLessThanOrEqual(feedback::EXCERPT_LENGTH, \core_text::strlen($this->texts($rows, 3)[0]));
        $this->assertSame('-', $this->texts($rows, 3)[1], 'An answer stored without text shows a dash');
        $this->assertStringContainsString('&lt;i&gt;Too vague&lt;/i&gt;', $rows[0][4], 'The comment is escaped');
        $this->assertSame('-', $this->texts($rows, 4)[1]);
    }

    /**
     * The rating, date, comment and user filters narrow the list, and the summary of the tab follows them.
     */
    public function test_filters_and_summary(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $ana = (int) $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Pérez'])->id;
        $bob = (int) $this->getDataGenerator()->create_user(['firstname' => 'Bob', 'lastname' => 'Brown'])->id;
        $now = time();
        $this->rate($ana, 'good', $now - 10, 'Good one');
        $this->rate($ana, 'bad', $now - 20, 'Bad with comment', 'Too vague');
        $this->rate($bob, 'bad', $now - 30, 'Bad without comment');
        $this->rate($bob, 'good', $now - 10 * DAYSECS, 'Old one');

        $bad = ['feedback:rating_operator' => select::EQUAL_TO, 'feedback:rating_value' => 'bad'];
        $recent = ['feedback:timecreated_operator' => date::DATE_RANGE, 'feedback:timecreated_from' => $now - DAYSECS,
            'feedback:timecreated_to' => $now + DAYSECS];
        $withcomment = ['feedback:comment_operator' => text::IS_NOT_EMPTY];
        $byuser = ['user:fullname_operator' => text::CONTAINS, 'user:fullname_value' => 'Bob'];

        $this->assertSame(['Bad with comment', 'Bad without comment'], $this->texts($this->rows($bad), 3));
        $this->assertSame(['Good one', 'Bad with comment', 'Bad without comment'], $this->texts($this->rows($recent), 3));
        $this->assertSame(['Bad with comment'], $this->texts($this->rows($withcomment), 3));
        $this->assertSame(['Bad without comment', 'Old one'], $this->texts($this->rows($byuser), 3));

        $this->assertSame(
            ['total' => 4, 'good' => 2, 'bad' => 2, 'percentgood' => 50.0],
            feedback_service::summary(filtered_ids::sql($this->report()))
        );
        $this->assertSame(
            ['total' => 2, 'good' => 0, 'bad' => 2, 'percentgood' => 0.0],
            feedback_service::summary(filtered_ids::sql($this->report($bad)))
        );
        $this->assertSame(
            ['total' => 2, 'good' => 1, 'bad' => 1, 'percentgood' => 50.0],
            feedback_service::summary(filtered_ids::sql($this->report($byuser)))
        );
    }

    /**
     * ajax/ratings_stats.php gives the summary of the ratings that match the filters of the report, and only to users
     * who configure the site.
     */
    public function test_ratings_stats_endpoint_follows_the_report_filters(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->getDataGenerator()->create_user(['username' => 'ratingsmanager']);
        $this->getDataGenerator()->role_assign('manager', \core_user::get_user_by_username('ratingsmanager')->id);
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $this->rate($userid, 'good', time());
        $this->rate($userid, 'good', time());
        $this->rate($userid, 'bad', time());
        $this->setAdminUser();
        $this->report(['feedback:rating_operator' => select::EQUAL_TO, 'feedback:rating_value' => 'good']);

        require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/subprocess_tables.php');
        local_jedomi_track_subprocess_writes();
        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        $request = static fn(string $username): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($runner) . ' ' . escapeshellarg($username) . ' ajax/ratings_stats.php {} 2>&1');

        $answer = json_decode(trim($request('admin')), true);
        $this->assertTrue($answer['ok'] ?? false);
        $this->assertSame(2, $answer['indicators']['total']);
        $this->assertSame(2, $answer['indicators']['good']);
        $this->assertSame(0, $answer['indicators']['bad']);
        $this->assertSame(format_float(100, 1) . '%', $answer['indicators']['percentgood']);
        $this->assertStringNotContainsString('"ok":true', $request('ratingsmanager'));
    }

    /**
     * Only users who configure the site can view the ratings report.
     */
    public function test_report_requires_the_site_configuration_permission(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->setUser($manager);

        $this->expectException(\core_reportbuilder\report_access_exception::class);
        $this->report()->require_can_view();
    }
}
