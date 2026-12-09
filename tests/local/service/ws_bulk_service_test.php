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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Enabling or disabling every web service function of a component for a role at once (the APIs tab).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\ws_bulk_service
 */
final class ws_bulk_service_test extends \advanced_testcase {
    /** @var string Component with read and write functions, the one of the plugin. */
    private const COMPONENT = 'local_jedomi';

    /**
     * Names of the functions of the component in the database.
     *
     * @return string[]
     */
    private function names(): array {
        global $DB;
        return array_values($DB->get_fieldset_select('external_functions', 'name', 'component = ?', [self::COMPONENT]));
    }

    /**
     * The functions that change data are listed apart, with their declared type, so the administrator sees them before
     * enabling the component.
     */
    public function test_write_functions_lists_the_functions_that_change_data(): void {
        $writes = ws_bulk_service::write_functions(self::COMPONENT);

        $this->assertContains('local_jedomi_save_feedback', $writes);
        $this->assertContains('local_jedomi_set_site_config', $writes);
        $this->assertNotContains('local_jedomi_validate_password', $writes);
        $this->assertSame($writes, array_values(array_unique($writes)));
        $this->assertSame([], ws_bulk_service::write_functions(''));
        $this->assertSame([], ws_bulk_service::write_functions('local_nosuchcomponent'));
    }

    /**
     * Enabling a component adds all its functions to the list of the role and keeps the other ones.
     */
    public function test_enable_adds_the_whole_component_and_keeps_the_rest(): void {
        $this->resetAfterTest();
        set_config('ws_allowlist_teacher', json_encode(['core_course_get_courses']), 'local_jedomi');

        $count = ws_bulk_service::set_enabled('teacher', self::COMPONENT, true);

        $allowed = \local_jedomi_get_role_allowlist('teacher');
        $this->assertSame(count($this->names()), $count);
        $this->assertContains('core_course_get_courses', $allowed);
        $this->assertEqualsCanonicalizing(
            array_merge(['core_course_get_courses'], $this->names()),
            $allowed
        );
    }

    /**
     * Disabling a component removes all its functions from the list and keeps the other ones.
     */
    public function test_disable_removes_the_whole_component_and_keeps_the_rest(): void {
        $this->resetAfterTest();
        set_config(
            'ws_allowlist_teacher',
            json_encode(array_merge(['core_course_get_courses'], $this->names())),
            'local_jedomi'
        );

        ws_bulk_service::set_enabled('teacher', self::COMPONENT, false);

        $this->assertSame(['core_course_get_courses'], \local_jedomi_get_role_allowlist('teacher'));
    }

    /**
     * An administrator who never saved a list can run every function: disabling a component first expands to the full
     * list, so the other components stay allowed.
     */
    public function test_an_admin_without_a_saved_list_gets_the_full_list_first(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_admin', 'local_jedomi');

        ws_bulk_service::set_enabled('admin', self::COMPONENT, false);

        $allowed = \local_jedomi_get_role_allowlist('admin');
        $this->assertContains('core_course_get_courses', $allowed);
        $this->assertSame([], array_intersect($this->names(), $allowed));
    }

    /**
     * Enabling twice changes nothing more, and a role that is not one of the four is saved as the administrator.
     */
    public function test_enable_is_idempotent_and_normalises_the_role(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_teacher', 'local_jedomi');
        unset_config('ws_allowlist_admin', 'local_jedomi');

        ws_bulk_service::set_enabled('teacher', self::COMPONENT, true);
        ws_bulk_service::set_enabled('teacher', self::COMPONENT, true);
        ws_bulk_service::set_enabled('guest', self::COMPONENT, false);

        $this->assertEqualsCanonicalizing($this->names(), \local_jedomi_get_role_allowlist('teacher'));
        $this->assertFalse(get_config('local_jedomi', 'ws_allowlist_guest'));
        $this->assertSame([], array_intersect($this->names(), \local_jedomi_get_role_allowlist('admin')));
    }

    /**
     * No component, or one without functions, changes nothing.
     */
    public function test_an_empty_or_unknown_component_changes_nothing(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_student', 'local_jedomi');

        $this->assertSame(0, ws_bulk_service::set_enabled('student', '', true));
        $this->assertSame(0, ws_bulk_service::set_enabled('student', 'local_nosuchcomponent', true));

        $this->assertFalse(get_config('local_jedomi', 'ws_allowlist_student'));
    }
}
