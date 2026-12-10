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

namespace local_jedomi\local\service;

/**
 * Tests for the ratings summary of the feedback service (Ratings tab of the Jedomi settings).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\feedback_service
 */
final class feedback_service_test extends \advanced_testcase {
    /**
     * Insert a rating directly, with a fixed creation time.
     *
     * @param int $userid User who rated.
     * @param string $rating good or bad.
     * @param int $time Creation time.
     * @param string|null $comment Comment, if any.
     * @param string $text Answer excerpt.
     * @return int Id of the rating.
     */
    private function rate(int $userid, string $rating, int $time, ?string $comment = null, string $text = 'Answer'): int {
        global $DB;
        return (int) $DB->insert_record(feedback_service::TABLE, (object) [
            'userid' => $userid,
            'rating' => $rating,
            'sessionid' => 's',
            'messagetext' => $text,
            'messageid' => null,
            'feedbackcomment' => $comment,
            'timecreated' => $time,
            'timemodified' => $time,
        ]);
    }

    /**
     * The summary counts the ratings of logged-in users only: the guest user and user id 0 are left out.
     *
     * @return void
     */
    public function test_summary_counts_good_and_bad_of_real_users(): void {
        global $CFG;
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->rate((int) $student->id, 'good', 1000);
        $this->rate((int) $student->id, 'good', 1001);
        $this->rate((int) $teacher->id, 'bad', 1002);
        $this->rate((int) $teacher->id, 'good', 1003);
        $this->rate((int) $CFG->siteguest, 'bad', 1004);
        $this->rate(0, 'bad', 1005);

        $this->assertSame(['total' => 4, 'good' => 3, 'bad' => 1, 'percentgood' => 75.0], feedback_service::summary());
    }

    /**
     * Without ratings the summary is all zeros, with no division by zero.
     *
     * @return void
     */
    public function test_summary_without_ratings(): void {
        $this->resetAfterTest();

        $this->assertSame(['total' => 0, 'good' => 0, 'bad' => 0, 'percentgood' => 0.0], feedback_service::summary());
    }

    /**
     * The summary can be limited to the ratings selected by a query of ids (the filters of the ratings report), and
     * still leaves out the guest user.
     *
     * @return void
     */
    public function test_summary_of_selected_ids(): void {
        global $CFG;
        $this->resetAfterTest();
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $this->rate($userid, 'good', 100);
        $bad = $this->rate($userid, 'bad', 200, 'Too vague');
        $good = $this->rate($userid, 'good', 300);
        $guest = $this->rate((int) $CFG->siteguest, 'bad', 400);

        $summary = feedback_service::summary([
            'SELECT id FROM {' . feedback_service::TABLE . '} WHERE id IN (:a, :b, :c)',
            ['a' => $bad, 'b' => $good, 'c' => $guest],
        ]);

        $this->assertSame(['total' => 2, 'good' => 1, 'bad' => 1, 'percentgood' => 50.0], $summary);
    }
}
