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

namespace local_jedomi;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Tests for the "Jedomi" link of the course "More" menu (3486).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_jedomi_extend_navigation_course
 */
final class course_adherence_navigation_test extends \advanced_testcase {
    /**
     * Run the navigation callback as a user and return the node the link was added to.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $user User the menu is built for.
     * @return \navigation_node
     */
    private function menu_for(\stdClass $course, \stdClass $user): \navigation_node {
        $this->setUser($user);
        $node = \navigation_node::create('course', null, \navigation_node::TYPE_COURSE);
        local_jedomi_extend_navigation_course($node, $course, \context_course::instance($course->id));
        return $node;
    }

    /**
     * An editing teacher gets the link, pointing at the course page.
     */
    public function test_editing_teacher_sees_the_link(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $node = $this->menu_for($course, $teacher);
        $link = $node->get('local_jedomi_adherence');

        $this->assertNotFalse($link);
        $this->assertStringContainsString('/local/jedomi/course_adherence.php', $link->action->out(false));
        $this->assertSame((string) $course->id, $link->action->get_param('id'));
    }

    /**
     * A student does not get the link.
     */
    public function test_student_does_not_see_the_link(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->assertFalse($this->menu_for($course, $student)->get('local_jedomi_adherence'));
    }

    /**
     * The site course has no link.
     */
    public function test_site_course_has_no_link(): void {
        $this->resetAfterTest();
        $site = get_site();
        $this->assertFalse($this->menu_for($site, get_admin())->get('local_jedomi_adherence'));
    }

    /**
     * A course left out of Jedomi has no link either: nothing of Jedomi works there.
     */
    public function test_course_outside_jedomi_has_no_link(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $course->id, 'local_jedomi');

        $this->assertFalse($this->menu_for($course, get_admin())->get('local_jedomi_adherence'));
    }
}
