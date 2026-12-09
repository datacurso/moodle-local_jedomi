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

use local_jedomi\local\service\ws_bulk_service;
use local_jedomi\schema\table_access;

/**
 * Tests for the bulk actions of the APIs and Tables tabs posted to the settings page.
 *
 * The page ends the request with redirect(), so each request runs in its own process through
 * tests/fixtures/page_runner.php, and the result is read from the settings it saved.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class admin_bulk_selection_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        // The page runs in a separate PHP process, which only sees committed data (PostgreSQL included).
        $this->resetAfterTest();
        $this->preventResetByRollback();
        require_once(__DIR__ . '/../lib.php');
    }

    /**
     * Post a request to the settings page.
     *
     * @param string $username User who posts.
     * @param array $params Parameters.
     * @return string Output of the page.
     */
    private function post(string $username, array $params): string {
        global $CFG;
        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($username)
            . ' admin_settings.php ' . escapeshellarg(json_encode($params)) . ' 2>&1');
        // The other process saved settings: forget the ones this process kept in memory.
        \cache::make('core', 'config')->purge();
        return $output;
    }

    /**
     * Ids of web service functions, as the report checkboxes carry them.
     *
     * @param string[] $names Function names.
     * @return string Comma separated ids.
     */
    private function ids(array $names): string {
        global $DB;
        return implode(',', $DB->get_fieldset_select('external_functions', 'id', 'name IN (\'' . implode("','", $names) . '\')'));
    }

    /**
     * Parameters of an APIs selection action.
     *
     * @param string[] $names Functions selected.
     * @param string $state enable or disable.
     * @param array $more More parameters.
     * @return array
     */
    private function selection(array $names, string $state, array $more = []): array {
        return $more + ['tab' => 'apis', 'action' => 'bulkselected', 'api_role' => 'teacher', 'bulk_state' => $state,
            'selected' => $this->ids($names)];
    }

    /**
     * MDL-INT-075: a request without a valid session key changes nothing.
     */
    public function test_a_request_without_a_valid_sesskey_changes_nothing(): void {
        set_config('ws_allowlist_teacher', json_encode([]), 'local_jedomi');
        $before = (string) get_config('local_jedomi', 'blocked_tables');

        $apis = $this->post('admin', $this->selection(['local_jedomi_validate_password'], 'enable', ['_sesskey' => 'wrong']));
        $tables = $this->post('admin', ['tab' => 'tables', 'action' => 'bulkselected', 'bulk_state' => 'block',
            'selected' => 'course', '_sesskey' => 'wrong']);

        $this->assertStringContainsString('sesskey', $apis);
        $this->assertStringContainsString('sesskey', $tables);
        $this->assertSame([], local_jedomi_get_role_allowlist('teacher'));
        $this->assertSame($before, (string) get_config('local_jedomi', 'blocked_tables'));
    }

    /**
     * MDL-INT-075: a user who cannot configure the site cannot change either list.
     */
    public function test_a_user_without_the_site_configuration_permission_changes_nothing(): void {
        $manager = $this->getDataGenerator()->create_user(['username' => 'bulkmanager']);
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        set_config('ws_allowlist_teacher', json_encode([]), 'local_jedomi');
        $before = (string) get_config('local_jedomi', 'blocked_tables');

        $this->post('bulkmanager', $this->selection(['local_jedomi_validate_password'], 'enable'));
        $this->post('bulkmanager', ['tab' => 'tables', 'action' => 'bulkselected', 'bulk_state' => 'block',
            'selected' => 'course']);

        $this->assertSame([], local_jedomi_get_role_allowlist('teacher'));
        $this->assertSame($before, (string) get_config('local_jedomi', 'blocked_tables'));
    }

    /**
     * Enabling a selection without write functions is applied at once and only for the chosen role.
     */
    public function test_enabling_a_selection_without_writes_is_applied(): void {
        set_config('ws_allowlist_teacher', json_encode(['core_course_get_courses']), 'local_jedomi');
        set_config('ws_allowlist_student', json_encode([]), 'local_jedomi');

        $this->post('admin', $this->selection(['local_jedomi_validate_password'], 'enable'));

        $this->assertEqualsCanonicalizing(
            ['core_course_get_courses', 'local_jedomi_validate_password'],
            local_jedomi_get_role_allowlist('teacher')
        );
        $this->assertSame([], local_jedomi_get_role_allowlist('student'));
    }

    /**
     * Enabling a selection with write functions shows them and changes nothing until it is confirmed.
     */
    public function test_enabling_a_selection_with_writes_asks_for_confirmation(): void {
        set_config('ws_allowlist_teacher', json_encode([]), 'local_jedomi');
        $names = ['local_jedomi_validate_password', 'local_jedomi_save_feedback'];

        $page = $this->post('admin', $this->selection($names, 'enable'));

        $this->assertStringContainsString('local_jedomi_save_feedback', $page, 'The write function is listed');
        $this->assertStringNotContainsString('<code>local_jedomi_validate_password</code>', $page);
        $this->assertStringContainsString('name="confirmed" value="1"', $page);
        $this->assertSame([], local_jedomi_get_role_allowlist('teacher'), 'Nothing changes before the confirmation');

        $this->post('admin', $this->selection($names, 'enable', ['confirmed' => 1]));

        $this->assertEqualsCanonicalizing($names, local_jedomi_get_role_allowlist('teacher'));
    }

    /**
     * Disabling a selection needs no confirmation, also for write functions.
     */
    public function test_disabling_a_selection_needs_no_confirmation(): void {
        set_config('ws_allowlist_teacher', json_encode(['local_jedomi_save_feedback', 'core_course_get_courses']), 'local_jedomi');

        $this->post('admin', $this->selection(['local_jedomi_save_feedback'], 'disable'));

        $this->assertSame(['core_course_get_courses'], local_jedomi_get_role_allowlist('teacher'));
    }

    /**
     * Enabling a whole component asks for confirmation when it has write functions, and applies it once confirmed.
     */
    public function test_enabling_a_component_asks_for_confirmation_and_applies_it(): void {
        set_config('ws_allowlist_teacher', json_encode([]), 'local_jedomi');
        $params = ['tab' => 'apis', 'action' => 'bulkcomponent', 'api_role' => 'teacher', 'bulk_state' => 'enable',
            'bulk_component' => 'local_jedomi'];

        $page = $this->post('admin', $params);

        $this->assertStringContainsString('local_jedomi_save_feedback', $page);
        $this->assertSame([], local_jedomi_get_role_allowlist('teacher'));

        $this->post('admin', $params + ['confirmed' => 1]);

        $this->assertEqualsCanonicalizing(
            array_keys(ws_bulk_service::functions_of('local_jedomi')),
            local_jedomi_get_role_allowlist('teacher')
        );

        $this->post('admin', ['bulk_state' => 'disable'] + $params);

        $this->assertSame([], local_jedomi_get_role_allowlist('teacher'));
    }

    /**
     * Blocking and allowing a selection of tables changes only those tables, with no confirmation.
     */
    public function test_blocking_and_allowing_a_selection_of_tables(): void {
        unset_config('blocked_tables', 'local_jedomi');
        $params = ['tab' => 'tables', 'action' => 'bulkselected', 'selected' => 'course,user,No Such-Table!'];

        $this->post('admin', $params + ['bulk_state' => 'block']);

        $this->assertFalse(table_access::is_allowed('course'));
        $this->assertFalse(table_access::is_allowed('user'));
        $this->assertTrue(table_access::is_allowed('course_modules'));

        $this->post('admin', ['selected' => 'user', 'bulk_state' => 'allow'] + $params);

        $this->assertTrue(table_access::is_allowed('user'));
        $this->assertFalse(table_access::is_allowed('course'));
    }

    /**
     * Allowing a whole component of tables asks for confirmation first; blocking it does not.
     */
    public function test_allowing_a_component_of_tables_asks_for_confirmation(): void {
        unset_config('blocked_tables', 'local_jedomi');
        $params = ['tab' => 'tables', 'action' => 'bulkcomponent', 'bulk_component' => 'local_jedomi'];

        $this->post('admin', $params + ['bulk_state' => 'block']);
        $this->assertFalse(table_access::is_allowed('local_jedomi_agents'));

        $page = $this->post('admin', $params + ['bulk_state' => 'allow']);
        $this->assertStringContainsString('name="confirmed" value="1"', $page);
        $this->assertFalse(table_access::is_allowed('local_jedomi_agents'), 'Nothing changes before the confirmation');

        $this->post('admin', $params + ['bulk_state' => 'allow', 'confirmed' => 1]);
        $this->assertTrue(table_access::is_allowed('local_jedomi_agents'));
    }
}
