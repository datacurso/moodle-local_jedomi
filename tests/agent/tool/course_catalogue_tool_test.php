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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\agent\tool;

use local_jedomi\local\visitor_tools;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Tests for the read-only course catalogue tool.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\course_catalogue_tool
 * @covers     \local_jedomi\local\course_catalogue
 */
final class course_catalogue_tool_test extends \advanced_testcase {
    /**
     * Run the tool for the current user.
     *
     * @param array $args Tool arguments.
     * @return array Decoded result.
     */
    private function run_tool(array $args = []): array {
        return json_decode(course_catalogue_tool::run($args), true);
    }

    /**
     * Ids of the courses of a result.
     *
     * @param array $result Decoded result.
     * @return int[]
     */
    private function ids(array $result): array {
        return array_map(static fn(array $course): int => (int) $course['id'], $result['courses']);
    }

    /**
     * Set the enabled self enrolment instance of a course.
     *
     * @param int $courseid Course.
     * @param array $fields Fields of the instance to set.
     */
    private function set_self(int $courseid, array $fields): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'self'], '*', MUST_EXIST);
        foreach ($fields as $name => $value) {
            $instance->$name = $value;
        }
        $DB->update_record('enrol', $instance);
    }

    /**
     * Find a course in a result.
     *
     * @param array $result Decoded result.
     * @param int $courseid Course.
     * @return array
     */
    private function course_of(array $result, int $courseid): array {
        foreach ($result['courses'] as $course) {
            if ((int) $course['id'] === $courseid) {
                return $course;
            }
        }
        $this->fail('The course is not in the result.');
    }

    /**
     * The definition names the tool and declares the four optional arguments.
     */
    public function test_definition(): void {
        $this->resetAfterTest();
        $definition = course_catalogue_tool::definition();

        $this->assertSame('course_catalogue', $definition['function']['name']);
        $this->assertSame(
            ['query', 'upcoming_only', 'category', 'limit'],
            array_keys($definition['function']['parameters']['properties'])
        );
        $this->assertArrayNotHasKey('required', $definition['function']['parameters']);
    }

    /**
     * Hidden courses, courses of hidden categories and the site course are not listed.
     */
    public function test_hidden_and_site_courses_are_excluded(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $visible = $generator->create_course(['fullname' => 'Public course']);
        $hidden = $generator->create_course(['fullname' => 'Hidden course', 'visible' => 0]);
        $hiddencat = $generator->create_category(['visible' => 0]);
        $incat = $generator->create_course(['fullname' => 'In hidden category', 'category' => $hiddencat->id]);

        $ids = $this->ids($this->run_tool());

        $this->assertContains((int) $visible->id, $ids);
        $this->assertNotContains((int) $hidden->id, $ids);
        $this->assertNotContains((int) $incat->id, $ids);
        $this->assertNotContains((int) SITEID, $ids);
    }

    /**
     * Hidden courses stay out of the listing even for an administrator.
     */
    public function test_hidden_courses_are_excluded_for_administrators(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $hidden = $this->getDataGenerator()->create_course(['visible' => 0]);

        $this->assertNotContains((int) $hidden->id, $this->ids($this->run_tool()));
    }

    /**
     * The query matches the name, the summary, the category name and the tags, without case.
     */
    public function test_query_matches_name_summary_category_and_tags(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $byname = $generator->create_course(['fullname' => 'Introduction to Cooking', 'shortname' => 'COOK1']);
        $bysummary = $generator->create_course(['fullname' => 'Alpha', 'summary' => '<p>Learn about <b>Astronomy</b></p>']);
        $cat = $generator->create_category(['name' => 'Gardening']);
        $bycat = $generator->create_course(['fullname' => 'Beta', 'category' => $cat->id]);
        $bytag = $generator->create_course(['fullname' => 'Gamma']);
        \core_tag_tag::set_item_tags('core', 'course', $bytag->id, \context_course::instance($bytag->id), ['Robotics']);
        $other = $generator->create_course(['fullname' => 'Unrelated']);

        $this->assertSame([(int) $byname->id], $this->ids($this->run_tool(['query' => 'COOKING'])));
        $this->assertSame([(int) $bysummary->id], $this->ids($this->run_tool(['query' => 'astronomy'])));
        $this->assertSame([(int) $bycat->id], $this->ids($this->run_tool(['query' => 'gardening'])));
        $this->assertSame([(int) $bytag->id], $this->ids($this->run_tool(['query' => 'robotics'])));
        $this->assertSame([], $this->ids($this->run_tool(['query' => 'nothingmatchesthis'])));
        $this->assertNotContains((int) $other->id, $this->ids($this->run_tool(['query' => 'cooking astronomy'])));
    }

    /**
     * The category argument filters by category name.
     */
    public function test_category_filter(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $art = $generator->create_category(['name' => 'Arts']);
        $science = $generator->create_category(['name' => 'Science']);
        $inart = $generator->create_course(['category' => $art->id]);
        $generator->create_course(['category' => $science->id]);

        $this->assertSame([(int) $inart->id], $this->ids($this->run_tool(['category' => 'arts'])));
    }

    /**
     * Only courses starting within the window are upcoming, and the window is a setting.
     */
    public function test_upcoming_window(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $soon = $generator->create_course(['startdate' => time() + 10 * DAYSECS]);
        $far = $generator->create_course(['startdate' => time() + 200 * DAYSECS]);
        $past = $generator->create_course(['startdate' => time() - 10 * DAYSECS]);

        $result = $this->run_tool(['upcoming_only' => true]);
        $this->assertSame([(int) $soon->id], $this->ids($result));
        $this->assertTrue($result['courses'][0]['is_upcoming']);
        $this->assertSame(date('Y-m-d', $soon->startdate), $result['courses'][0]['startdate']);

        $all = $this->run_tool();
        $this->assertFalse($this->course_of($all, (int) $far->id)['is_upcoming']);
        $this->assertFalse($this->course_of($all, (int) $past->id)['is_upcoming']);

        set_config('catalogue_upcoming_days', 365, 'local_jedomi');
        $this->assertEqualsCanonicalizing(
            [(int) $soon->id, (int) $far->id],
            $this->ids($this->run_tool(['upcoming_only' => true]))
        );
    }

    /**
     * An open self enrolment is reported as open and its key is never returned.
     */
    public function test_self_enrolment_open_and_key_never_exposed(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course();
        $this->set_self((int) $course->id, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1, 'password' => 'S3cretKey']);

        $result = $this->run_tool();
        $entry = $this->course_of($result, (int) $course->id);
        $self = array_values(array_filter($entry['enrolment'], static fn(array $e): bool => $e['method'] === 'self'));

        $this->assertCount(1, $self);
        $this->assertTrue($self[0]['open']);
        $this->assertTrue($self[0]['key_required']);
        $this->assertStringNotContainsString('S3cretKey', json_encode($result));
        $this->assertSame(get_string('catalogue_modality_selfkey', 'local_jedomi'), $entry['modality']);
        $this->assertStringContainsString('/enrol/index.php?id=' . $course->id, $entry['enrol_url']);
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $entry['url']);
    }

    /**
     * A self enrolment without key is open and says so.
     */
    public function test_self_enrolment_without_key(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course();
        $this->set_self((int) $course->id, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1, 'password' => '']);

        $entry = $this->course_of($this->run_tool(), (int) $course->id);

        $this->assertSame(get_string('catalogue_modality_selfopen', 'local_jedomi'), $entry['modality']);
    }

    /**
     * A self enrolment that does not accept new enrolments, or is out of its dates, is closed, with its dates.
     */
    public function test_self_enrolment_closed_or_dated(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $nonew = $generator->create_course();
        $this->set_self((int) $nonew->id, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 0]);
        $notyet = $generator->create_course();
        $start = time() + 5 * DAYSECS;
        $this->set_self((int) $notyet->id, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1, 'enrolstartdate' => $start]);
        $ended = $generator->create_course();
        $this->set_self((int) $ended->id, [
            'status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1, 'enrolenddate' => time() - DAYSECS,
        ]);

        $result = $this->run_tool();
        $selfof = function (int $courseid) use ($result): array {
            $entry = $this->course_of($result, $courseid);
            $self = array_values(array_filter($entry['enrolment'], static fn(array $e): bool => $e['method'] === 'self'));
            return [$entry, $self[0]];
        };

        [$entry, $self] = $selfof((int) $nonew->id);
        $this->assertFalse($self['open']);
        $this->assertSame(get_string('catalogue_modality_selfclosed', 'local_jedomi'), $entry['modality']);
        [, $self] = $selfof((int) $notyet->id);
        $this->assertFalse($self['open']);
        $this->assertSame(date('Y-m-d', $start), $self['enrol_start']);
        $this->assertNull($self['enrol_end']);
        [, $self] = $selfof((int) $ended->id);
        $this->assertFalse($self['open']);
        $this->assertNotNull($self['enrol_end']);
    }

    /**
     * A disabled self enrolment is not reported; a course with manual enrolment only is managed by an administrator.
     */
    public function test_manual_enrolment_only_is_managed(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course();
        $this->set_self((int) $course->id, ['status' => ENROL_INSTANCE_DISABLED]);

        $entry = $this->course_of($this->run_tool(), (int) $course->id);
        $methods = array_column($entry['enrolment'], 'method');

        $this->assertNotContains('self', $methods);
        $this->assertContains('manual', $methods);
        foreach ($entry['enrolment'] as $enrolment) {
            if ($enrolment['method'] === 'manual') {
                $this->assertFalse($enrolment['open']);
            }
        }
        $this->assertSame(get_string('catalogue_modality_managed', 'local_jedomi'), $entry['modality']);
    }

    /**
     * An enabled guest access instance is reported as guest access, with the key flag and no key.
     */
    public function test_guest_enrolment(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course();
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $course->id, 'enrol' => 'self']);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $course->id, 'enrol' => 'guest']);
        $DB->set_field('enrol', 'password', 'GuestK3y', ['courseid' => $course->id, 'enrol' => 'guest']);

        $result = $this->run_tool();
        $entry = $this->course_of($result, (int) $course->id);
        $guest = array_values(array_filter($entry['enrolment'], static fn(array $e): bool => $e['method'] === 'guest'));

        $this->assertCount(1, $guest);
        $this->assertTrue($guest[0]['key_required']);
        $this->assertStringNotContainsString('GuestK3y', json_encode($result));
        $this->assertSame(get_string('catalogue_modality_guest', 'local_jedomi'), $entry['modality']);
    }

    /**
     * The limit defaults to 10 and is capped at 25.
     */
    public function test_limit_is_capped(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        for ($i = 0; $i < 27; $i++) {
            $this->getDataGenerator()->create_course();
        }

        $this->assertCount(10, $this->run_tool()['courses']);
        $this->assertCount(3, $this->run_tool(['limit' => 3])['courses']);
        $this->assertCount(25, $this->run_tool(['limit' => 500])['courses']);
        $this->assertCount(1, $this->run_tool(['limit' => 0])['courses']);
        $this->assertSame(27, $this->run_tool(['limit' => 3])['total_matching']);
    }

    /**
     * The output carries no teacher or participant data.
     */
    public function test_output_has_no_personal_data(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Taught course']);
        $teacher = $generator->create_user(['firstname' => 'Zebulon', 'lastname' => 'Quimby', 'email' => 'zq@example.com']);
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $json = course_catalogue_tool::run([]);

        $this->assertStringNotContainsString('Zebulon', $json);
        $this->assertStringNotContainsString('Quimby', $json);
        $this->assertStringNotContainsString('zq@example.com', $json);
        $entry = $this->course_of(json_decode($json, true), (int) $course->id);
        foreach (['contacts', 'teachers', 'participants', 'enrolled_users'] as $key) {
            $this->assertArrayNotHasKey($key, $entry);
        }
    }

    /**
     * The summary is plain text, trimmed.
     */
    public function test_summary_is_plain_text_and_trimmed(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course(['summary' => '<p>Hello <b>world</b></p>' . str_repeat(' long', 200)]);

        $summary = $this->course_of($this->run_tool(), (int) $course->id)['summary'];

        $this->assertStringStartsWith('Hello world', $summary);
        $this->assertStringNotContainsString('<', $summary);
        $this->assertLessThanOrEqual(405, \core_text::strlen($summary));
    }

    /**
     * A visitor gets results while the guest role has the catalogue capability, and the tool is offered only then.
     */
    public function test_visitor_is_offered_the_tool_only_with_the_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser(null);
        $course = $this->getDataGenerator()->create_course();

        $names = array_column(array_column(local_jedomi_get_tool_definitions('visitor', 0), 'function'), 'name');
        $this->assertContains('course_catalogue', $names);
        $this->assertSame([], array_diff($names, visitor_tools::NAMES));
        $this->assertContains((int) $course->id, $this->ids($this->run_tool()));

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'guest'], MUST_EXIST);
        assign_capability('local/jedomi:viewcatalogue', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $names = array_column(array_column(local_jedomi_get_tool_definitions('visitor', 0), 'function'), 'name');
        $this->assertNotContains('course_catalogue', $names);
        $this->assertSame(['error' => 'permission_denied'], $this->run_tool());
    }

    /**
     * Logged-in users are offered the tool when they can view the catalogue.
     */
    public function test_student_is_offered_the_tool(): void {
        global $DB;
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $names = array_column(array_column(local_jedomi_get_tool_definitions('student', (int) $student->id), 'function'), 'name');
        $this->assertContains('course_catalogue', $names);
        $names = array_column(array_column(local_jedomi_get_tool_definitions('teacher', (int) $student->id), 'function'), 'name');
        $this->assertContains('course_catalogue', $names);

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'user'], MUST_EXIST);
        assign_capability('local/jedomi:viewcatalogue', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $names = array_column(array_column(local_jedomi_get_tool_definitions('student', (int) $student->id), 'function'), 'name');
        $this->assertNotContains('course_catalogue', $names);
    }

    /**
     * The tool is offered in the web chat and in Telegram (which runs as the linked user), never to the agents.
     */
    public function test_tool_is_offered_in_the_web_chat_and_telegram_only(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        foreach (['web' => true, 'telegram' => true, 'agent' => false] as $channel => $offered) {
            $names = array_column(
                array_column(local_jedomi_get_tool_definitions('student', (int) $student->id, $channel), 'function'),
                'name'
            );
            $this->assertSame($offered, in_array('course_catalogue', $names, true), $channel);
        }
    }

    /**
     * The tool reads as the session user: a run for another user is refused, a run for the session user works.
     */
    public function test_run_for_another_user_than_the_session_user_is_refused(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_course(['fullname' => 'Session User Marker']);
        $student = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $this->assertSame(['error' => 'permission_denied'], json_decode(course_catalogue_tool::run([], (int) $other->id), true));
        $this->assertStringContainsString('Session User Marker', course_catalogue_tool::run([], (int) $student->id));
    }

    /**
     * The visitor tools registry holds the catalogue definition.
     */
    public function test_visitor_tools_registers_the_catalogue(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $names = array_column(array_column(visitor_tools::definitions(), 'function'), 'name');

        $this->assertContains('course_catalogue', $names);
    }
}
