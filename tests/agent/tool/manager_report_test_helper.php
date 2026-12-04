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

namespace local_jedomi\agent\tool;

/**
 * Shared setup of the manager report tool tests.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait manager_report_test_helper {
    /**
     * A Jedomi manager (moodle/user:update at the site level) who holds the given capabilities only in some courses.
     *
     * @param int[] $courseids Courses where the user gets the capabilities.
     * @param string[] $capabilities Capabilities given in those courses only.
     * @return int User id.
     */
    protected function scoped_manager(array $courseids, array $capabilities): int {
        $user = $this->getDataGenerator()->create_user();
        $system = \context_system::instance();
        $siterole = create_role('Site user editor', 'jedomisiteeditor' . $user->id, '');
        assign_capability('moodle/user:update', CAP_ALLOW, $siterole, $system->id);
        role_assign($siterole, $user->id, $system->id);

        $courserole = create_role('Course reader', 'jedomicoursereader' . $user->id, '');
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $courserole, $system->id);
        }
        foreach ($courseids as $courseid) {
            role_assign($courserole, $user->id, \context_course::instance($courseid)->id);
        }
        accesslib_clear_all_caches_for_unit_testing();
        return (int) $user->id;
    }

    /**
     * Make a user a member of course groups: they are enrolled as a student who accessed the site and the course today.
     *
     * @param int $userid User.
     * @param \stdClass $course Course.
     * @param \stdClass[] $groups Groups of the course.
     */
    protected function join_groups(int $userid, \stdClass $course, array $groups): void {
        global $DB;
        $this->getDataGenerator()->enrol_user($userid, $course->id, 'student');
        $DB->set_field('user', 'lastaccess', time(), ['id' => $userid]);
        $DB->insert_record('user_lastaccess', ['userid' => $userid, 'courseid' => $course->id, 'timeaccess' => time()]);
        foreach ($groups as $group) {
            $this->getDataGenerator()->create_group_member(['userid' => $userid, 'groupid' => $group->id]);
        }
    }
}
