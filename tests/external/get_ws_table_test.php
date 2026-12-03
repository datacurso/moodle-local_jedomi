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

/**
 * Tests for the web service table of the APIs tab (local_jedomi_get_ws_table).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\get_ws_table
 */
final class get_ws_table_test extends \advanced_testcase {
    /**
     * Call the web service through the AJAX layer, as core/ajax does.
     *
     * @param array $args Arguments.
     * @param bool $withsesskey Whether the request carries the session key.
     * @return array Response of external_api::call_external_function().
     */
    private function call_ajax(array $args, bool $withsesskey = true): array {
        $_POST['sesskey'] = $withsesskey ? sesskey() : '';
        try {
            return external_api::call_external_function('local_jedomi_get_ws_table', $args, true);
        } finally {
            unset($_POST['sesskey']);
        }
    }

    /**
     * Issue #36 (plugins directory): an administrator gets one page of the table with the rows, the pagination and the
     * type counts, in the declared return structure.
     */
    public function test_administrator_gets_a_page_of_the_table(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $response = $this->call_ajax(['role' => 'teacher', 'search' => 'core_course_get_course', 'component' => '',
            'type' => 'all', 'page' => 1, 'perpage' => 10]);

        $this->assertFalse($response['error'], json_encode($response));
        $data = external_api::clean_returnvalue(get_ws_table::execute_returns(), $response['data']);
        $this->assertSame('teacher', $data['role']);
        $this->assertTrue($data['hasrows']);
        $names = array_column($data['rows'], 'name');
        $this->assertContains('core_course_get_courses', $names);
        foreach ($data['rows'] as $row) {
            $this->assertSame(['name', 'description', 'component', 'iswrite', 'checked'], array_keys($row));
        }
        $this->assertSame(1, $data['pagination']['page']);
        $this->assertSame(count($names), $data['pagination']['total']);
        $this->assertSame(['page' => 1, 'active' => true], $data['pagination']['pagelinks'][0]);
        $this->assertSame($data['counts']['all'], $data['counts']['read'] + $data['counts']['write']);
    }

    /**
     * Issue #36: an unknown role is shown as the administrator table, as the settings page does.
     */
    public function test_unknown_role_falls_back_to_the_administrator(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $result = external_api::clean_returnvalue(
            get_ws_table::execute_returns(),
            get_ws_table::execute('nobody', '', '', 'all', 1, 25)
        );

        $this->assertSame('admin', $result['role']);
    }

    /**
     * Issue #36: the session key is required through the AJAX layer.
     */
    public function test_session_key_is_required(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $response = $this->call_ajax(['role' => 'admin'], false);

        $this->assertTrue($response['error']);
        $this->assertSame('invalidsesskey', $response['exception']->errorcode);
    }

    /**
     * Issue #36: a request without a session is refused.
     */
    public function test_login_is_required(): void {
        $this->resetAfterTest();
        $this->setUser(null);

        $response = $this->call_ajax(['role' => 'admin']);

        $this->assertTrue($response['error']);
        $this->assertSame('servicerequireslogin', $response['exception']->errorcode);
    }

    /**
     * Issue #36: a manager without moodle/site:config cannot read the table.
     */
    public function test_site_configuration_permission_is_required(): void {
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        $this->setUser($manager);

        $this->expectException(\required_capability_exception::class);
        get_ws_table::execute('admin', '', '', 'all', 1, 25);
    }

    /**
     * Issue #36: the parameters are validated.
     */
    public function test_parameters_are_validated(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $response = $this->call_ajax(['role' => 'admin', 'page' => 'first']);

        $this->assertTrue($response['error']);
        $this->assertSame('invalidparameter', $response['exception']->errorcode);
    }
}
