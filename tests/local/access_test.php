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

namespace local_jedomi\local;

/**
 * Tests for the capability policy that decides what a user gets from Jedomi.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\access
 */
final class access_test extends \advanced_testcase {
    /**
     * Id of a role.
     *
     * @param string $shortname Role short name.
     * @return int
     */
    private function role_id(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }

    /**
     * Users of each kind, the student, teacher and manager of one course.
     *
     * @return array{course: \stdClass, users: array<string, int>}
     */
    private function scenario(): array {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $manager = $generator->create_user();
        role_assign($this->role_id('manager'), $manager->id, \context_system::instance());
        $users = [
            'guest' => (int) guest_user()->id,
            'user' => (int) $generator->create_user()->id,
            'student' => (int) $generator->create_and_enrol($course, 'student')->id,
            'teacher' => (int) $generator->create_and_enrol($course, 'editingteacher')->id,
            'manager' => (int) $manager->id,
            'admin' => (int) get_admin()->id,
        ];
        return ['course' => $course, 'users' => $users];
    }

    /**
     * Expected answers of the default capability matrix: chat, catalogue and own data.
     *
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    public static function matrix_provider(): array {
        return [
            'guest' => ['guest', true, true, false],
            'authenticated user' => ['user', true, true, true],
            'student' => ['student', true, true, true],
            'teacher' => ['teacher', true, true, true],
            'manager' => ['manager', true, true, true],
            'admin' => ['admin', true, true, true],
        ];
    }

    /**
     * Each kind of user gets the chat, the catalogue and the own data its default roles allow, at the site and in a course.
     *
     * @dataProvider matrix_provider
     * @param string $kind Kind of user.
     * @param bool $chat Expected chat access.
     * @param bool $catalogue Expected catalogue access.
     * @param bool $owndata Expected own data access.
     */
    public function test_default_capability_matrix(string $kind, bool $chat, bool $catalogue, bool $owndata): void {
        $data = $this->scenario();
        $userid = $data['users'][$kind];
        $site = \context_system::instance();
        $course = \context_course::instance($data['course']->id);

        foreach ([$site, $course] as $context) {
            $this->assertSame($chat, access::can_use_chat($userid, $context), "{$kind} chat");
            $this->assertSame($catalogue, access::can_view_catalogue($userid, $context), "{$kind} catalogue");
            $this->assertSame($owndata, access::can_view_own_data($userid, $context), "{$kind} own data");
        }
    }

    /**
     * Without a user nothing is offered.
     */
    public function test_nobody_gets_nothing_to_use(): void {
        $this->resetAfterTest();
        $this->assertFalse(access::can_view_own_data(0, \context_system::instance()));
    }

    /**
     * A prohibit of the chat in one course leaves the user the chat everywhere else.
     */
    public function test_chat_prohibited_in_one_course_stays_allowed_elsewhere(): void {
        $data = $this->scenario();
        $other = $this->getDataGenerator()->create_course();
        $studentid = $data['users']['student'];
        $this->getDataGenerator()->enrol_user($studentid, $other->id, 'student');
        $blocked = \context_course::instance($data['course']->id);
        assign_capability('local/jedomi:usechat', CAP_PROHIBIT, $this->role_id('student'), $blocked->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(access::can_use_chat($studentid, $blocked));
        $this->assertTrue(access::can_use_chat($studentid, \context_course::instance($other->id)));
        $this->assertTrue(access::can_use_chat($data['users']['admin'], $blocked), 'Site administrators are never blocked');
    }

    /**
     * Removing the own data capability from the authenticated user role leaves a student only the orientation.
     */
    public function test_own_data_can_be_removed_per_course(): void {
        $data = $this->scenario();
        $course = \context_course::instance($data['course']->id);
        assign_capability('local/jedomi:viewowndata', CAP_PROHIBIT, $this->role_id('student'), $course->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(access::can_view_own_data($data['users']['student'], $course));
        $this->assertTrue(access::can_view_own_data($data['users']['student'], \context_system::instance()));
        $this->assertTrue(access::can_view_own_data($data['users']['teacher'], $course));
    }

    /**
     * The context of a course id is the course, or the site outside a course.
     */
    public function test_context_for_course(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame(\context_course::instance($course->id)->id, access::context_for_course((int) $course->id)->id);
        $this->assertSame(\context_system::instance()->id, access::context_for_course(0)->id);
        $this->assertSame(\context_system::instance()->id, access::context_for_course(SITEID)->id);
        $this->assertSame(\context_system::instance()->id, access::context_for_course(999999)->id);
    }

    /**
     * Only the student role is left with the orientation, because it has no staff tools.
     */
    public function test_orientation_only_is_the_student_role(): void {
        $this->assertTrue(access::is_orientation_only('student'));
        foreach (['teacher', 'manager', 'admin'] as $role) {
            $this->assertFalse(access::is_orientation_only($role), $role);
        }
    }
}
