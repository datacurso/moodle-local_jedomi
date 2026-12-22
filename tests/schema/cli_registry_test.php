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

namespace local_jedomi\schema;

/**
 * Tests for the administration operations offered to the AI.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\schema\cli_registry
 */
final class cli_registry_test extends \advanced_testcase {
    /**
     * SEC-JD-029: a backup folder is accepted only when it exists inside dataroot, given relative or absolute.
     */
    public function test_backup_folder_must_be_inside_dataroot(): void {
        global $CFG;
        $this->resetAfterTest();
        $inside = make_writable_directory($CFG->dataroot . '/jedomi_backups');
        $root = realpath($CFG->dataroot);

        $this->assertSame(realpath($inside), cli_registry::backup_folder('jedomi_backups'));
        $this->assertSame(realpath($inside), cli_registry::backup_folder($inside));
        $this->assertSame($root, cli_registry::backup_folder($CFG->dataroot));

        $this->assertNull(cli_registry::backup_folder($CFG->dirroot), 'The Moodle code folder is outside dataroot');
        $this->assertNull(cli_registry::backup_folder('/'));
        $this->assertNull(cli_registry::backup_folder('jedomi_backups/../..'), 'Traversal out of dataroot');
        $this->assertNull(cli_registry::backup_folder('no_such_folder'), 'A folder that does not exist');
        $this->assertNull(cli_registry::backup_folder(''));
        $this->assertNull(cli_registry::backup_folder("jedomi_backups\0/x"));
    }

    /**
     * SEC-JD-029: a symbolic link inside dataroot that leads out of it is refused.
     */
    public function test_backup_folder_refuses_a_link_out_of_dataroot(): void {
        global $CFG;
        $this->resetAfterTest();
        $outside = make_request_directory();
        $link = $CFG->dataroot . '/jedomi_link_out';
        if (strpos((string) realpath($outside), (string) realpath($CFG->dataroot) . DIRECTORY_SEPARATOR) === 0) {
            $this->markTestSkipped('The request directory is inside dataroot on this site.');
        }
        if (!@symlink($outside, $link)) {
            $this->markTestSkipped('Symbolic links cannot be created here.');
        }
        try {
            $this->assertNull(cli_registry::backup_folder('jedomi_link_out'));
            $this->assertNull(cli_registry::backup_folder($link));
        } finally {
            @unlink($link);
        }
    }

    /**
     * SEC-JD-029: a backup with a destination outside dataroot is refused before it is made, and nothing is written there.
     */
    public function test_backup_with_a_destination_outside_dataroot_is_refused(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $outside = $CFG->dirroot . '/local/jedomi';
        $before = $DB->count_records('backup_controllers');

        $result = cli_registry::execute(
            'backup',
            ['courseid' => (int) $course->id, 'destination' => $outside],
            (int) get_admin()->id
        );

        $this->assertSame('destination_outside_dataroot', $result['error'] ?? null);
        $this->assertSame(get_string('cli_backup_destination_outside_dataroot', 'local_jedomi'), $result['message']);
        $this->assertSame($result['message'], $result['usermessage']);
        $this->assertSame($before, $DB->count_records('backup_controllers'), 'No backup was started');
        $this->assertEmpty(glob($outside . '/*.mbz'));
    }

    /**
     * SEC-JD-029: a backup with a folder inside dataroot is stored there.
     */
    public function test_backup_with_a_destination_inside_dataroot_is_stored_there(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $inside = make_writable_directory($CFG->dataroot . '/jedomi_backups');

        $result = cli_registry::execute(
            'backup',
            ['courseid' => (int) $course->id, 'destination' => 'jedomi_backups'],
            (int) get_admin()->id
        );

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertStringStartsWith(realpath($inside) . DIRECTORY_SEPARATOR, $result['backup']['stored_at']);
        $this->assertFileExists($result['backup']['stored_at']);
    }

    /**
     * A backup whose copy to the destination fails keeps the stored backup file and returns an error.
     *
     * @return void
     */
    public function test_failed_backup_copy_keeps_the_stored_file(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        $file = $this->createMock(\stored_file::class);
        $file->method('copy_content_to')->willReturn(false);
        $file->expects($this->never())->method('delete');

        $result = cli_registry::store_backup_copy($file, $dir, 'backup.mbz');

        $this->assertSame('copy to the destination failed', $result['error']);
        $this->assertSame(get_string('cli_error_backup_copy', 'local_jedomi'), $result['usermessage']);
        $this->assertArrayNotHasKey('stored_at', $result);
    }

    /**
     * A destination that is a link is refused as a link, and the stored backup file is kept.
     *
     * @return void
     */
    public function test_backup_copy_to_a_link_is_refused(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        if (!@symlink($dir . '/elsewhere.mbz', $dir . '/backup.mbz')) {
            $this->markTestSkipped('Symbolic links cannot be created here.');
        }
        $file = $this->createMock(\stored_file::class);
        $file->expects($this->never())->method('copy_content_to');
        $file->expects($this->never())->method('delete');

        $result = cli_registry::store_backup_copy($file, $dir, 'backup.mbz');

        $this->assertSame('destination is a link', $result['error']);
    }

    /**
     * A successful copy deletes the stored backup file and returns where the copy is.
     *
     * @return void
     */
    public function test_successful_backup_copy_returns_the_destination(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        $file = $this->createMock(\stored_file::class);
        $file->method('copy_content_to')->willReturn(true);
        $file->expects($this->once())->method('delete');

        $result = cli_registry::store_backup_copy($file, $dir, 'backup.mbz');

        $this->assertSame(['stored_at' => $dir . DIRECTORY_SEPARATOR . 'backup.mbz'], $result);
    }
    /**
     * An operation refused before it runs keeps the error the model reads and adds a reason for the user, which the
     * confirmation card shows.
     */
    public function test_refused_operations_give_a_reason_for_the_user(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $adminid = (int) get_admin()->id;
        $reason = static fn(string $id, $a = null): string => get_string($id, 'local_jedomi', $a);
        $cases = [
            'create_mod without a course' => [['create_mod', ['courseid' => 0, 'resource_type' => 'label']],
                'invalid course id', $reason('cli_error_course_missing')],
            'backup without a course' => [['backup', []], 'invalid course id', $reason('cli_error_course_required')],
            'create_mod without a type' => [['create_mod', ['courseid' => 2]], 'resource_type is required',
                $reason('cli_error_resource_type_required')],
            'task without a class' => [['scheduled_task', []], 'task_class is required',
                $reason('cli_error_task_class_required')],
            'unknown task class' => [['scheduled_task', ['task_class' => '\\local_jedomi\\no_such_task']],
                'task class not found: \\local_jedomi\\no_such_task',
                $reason('cli_error_task_not_found', '\\local_jedomi\\no_such_task')],
            'unknown operation' => [['nosuchoperation', []], 'unknown operation: nosuchoperation',
                $reason('cli_error_operation_unknown')],
        ];
        foreach ($cases as $case => [[$name, $params], $error, $usermessage]) {
            $result = cli_registry::execute($name, $params, $adminid);
            $this->assertSame($error, $result['error'] ?? null, $case);
            $this->assertSame($usermessage, $result['usermessage'] ?? null, $case);
        }
    }

    /**
     * A confirmed create_mod without a course tells the user why it failed, through the JSON the tool returns.
     */
    public function test_confirmation_card_shows_the_reason_of_a_failed_operation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $result = cli_registry::execute('create_mod', ['courseid' => 0, 'resource_type' => 'label'], (int) get_admin()->id);

        $summary = \local_jedomi\local\service\pending_action_service::summarise(
            'admin_execute',
            json_decode(json_encode($result), true)
        );

        $this->assertStringContainsString(get_string('cli_error_course_missing', 'local_jedomi'), $summary['message']);
        $this->assertNotSame(get_string('pending_action_failed', 'local_jedomi'), $summary['message']);
    }

    /**
     * Skip a test of the core fallback of create_mod when local_coursegen is installed (it then creates the activity).
     */
    private function require_no_coursegen(): void {
        global $CFG;
        if (file_exists($CFG->dirroot . '/local/coursegen/classes/mod_manager.php')) {
            $this->markTestSkipped('local_coursegen is installed on this site.');
        }
    }

    /**
     * Without local_coursegen, create_mod of a type Moodle core cannot create says which types it can create.
     */
    public function test_create_mod_without_coursegen_lists_the_types_it_can_create(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();
        $course = $this->getDataGenerator()->create_course();

        $result = cli_registry::execute(
            'create_mod',
            ['courseid' => (int) $course->id, 'resource_type' => 'quiz', 'parameters' => ['name' => 'Quiz']],
            (int) get_admin()->id
        );

        $this->assertStringContainsString('local_coursegen', $result['error'] ?? '');
        $this->assertSame(get_string('cli_error_coursegen_types', 'local_jedomi'), $result['usermessage'] ?? null);
    }

    /**
     * Without local_coursegen, a FAQ glossary is created on the site home with Moodle core, its entries approved by
     * default and not the main glossary.
     */
    public function test_create_mod_without_coursegen_creates_a_faq_glossary_on_the_site_home(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();

        $result = cli_registry::execute('create_mod', ['courseid' => SITEID, 'resource_type' => 'glossary', 'section' => 1,
            'parameters' => ['name' => 'Frequent questions', 'intro' => '<p>Answers</p><script>alert(1)</script>',
                'displayformat' => 'FAQ']], (int) get_admin()->id);

        $this->assertTrue($result['success'] ?? false, json_encode($result));
        $this->assertSame((int) SITEID, $result['courseid']);
        $this->assertSame('glossary', $result['modname']);
        $this->assertSame(1, $result['sectionnum']);
        $glossary = $DB->get_record('glossary', ['id' => $result['instance']], '*', MUST_EXIST);
        $this->assertSame('Frequent questions', $glossary->name);
        $this->assertSame('faq', $glossary->displayformat);
        $this->assertEquals(1, $glossary->defaultapproval);
        $this->assertEquals(0, $glossary->mainglossary);
        $this->assertEquals(SITEID, $glossary->course);
        $this->assertStringNotContainsString('<script', $glossary->intro);
        $cm = get_coursemodule_from_id('glossary', $result['cmid'], SITEID, false, MUST_EXIST);
        $this->assertEquals($result['instance'], $cm->instance);
    }

    /**
     * Without local_coursegen, a page and a link are created in a course with Moodle core.
     */
    public function test_create_mod_without_coursegen_creates_a_page_and_a_url(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();
        $course = $this->getDataGenerator()->create_course();
        $adminid = (int) get_admin()->id;

        $page = cli_registry::execute('create_mod', ['courseid' => (int) $course->id, 'resource_type' => 'page',
            'parameters' => ['name' => 'Welcome', 'content' => '<p>Hello</p>']], $adminid);
        $url = cli_registry::execute('create_mod', ['courseid' => (int) $course->id, 'resource_type' => 'url',
            'parameters' => ['name' => 'Moodle', 'externalurl' => 'https://moodle.org/']], $adminid);

        $this->assertTrue($page['success'] ?? false, json_encode($page));
        $this->assertSame('<p>Hello</p>', $DB->get_field('page', 'content', ['id' => $page['instance']]));
        $this->assertSame('page', $page['modname']);
        $this->assertTrue($url['success'] ?? false, json_encode($url));
        $this->assertSame('https://moodle.org/', $DB->get_field('url', 'externalurl', ['id' => $url['instance']]));
    }

    /**
     * Without local_coursegen, a label, a folder and a forum are created with Moodle core, before another activity.
     */
    public function test_create_mod_without_coursegen_creates_a_label_a_folder_and_a_forum(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();
        $course = $this->getDataGenerator()->create_course();
        $first = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $adminid = (int) get_admin()->id;
        $create = static fn(string $type, array $fields): array => cli_registry::execute(
            'create_mod',
            ['courseid' => (int) $course->id, 'resource_type' => $type, 'beforemod' => (int) $first->cmid,
            'parameters' => $fields],
            $adminid
        );

        $label = $create('label', ['intro' => '<p>Read this first</p>']);
        $folder = $create('folder', ['name' => 'Files']);
        $forum = $create('forum', ['name' => 'Questions', 'intro' => '<p>Ask here</p>']);

        foreach (['label' => $label, 'folder' => $folder, 'forum' => $forum] as $type => $result) {
            $this->assertTrue($result['success'] ?? false, $type . ': ' . json_encode($result));
            $this->assertTrue($DB->record_exists($type, ['id' => $result['instance'], 'course' => $course->id]), $type);
        }
        $this->assertSame('general', $DB->get_field('forum', 'type', ['id' => $forum['instance']]));
        $this->assertSame(
            get_string('cli_error_label_text_required', 'local_jedomi'),
            $create('label', ['intro' => ' '])['usermessage'] ?? null
        );
        $sequence = explode(',', $DB->get_field('course_sections', 'sequence', ['course' => $course->id, 'section' => 0]));
        $this->assertLessThan(array_search($first->cmid, $sequence), array_search($forum['cmid'], $sequence));
    }

    /**
     * Without local_coursegen, a link with an address that is not a web address is refused, and nothing is created.
     */
    public function test_create_mod_without_coursegen_refuses_an_invalid_url(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();
        $course = $this->getDataGenerator()->create_course();

        foreach (['javascript:alert(1)', 'not a url', ''] as $address) {
            $result = cli_registry::execute('create_mod', ['courseid' => (int) $course->id, 'resource_type' => 'url',
                'parameters' => ['name' => 'Link', 'externalurl' => $address]], (int) get_admin()->id);
            $this->assertArrayHasKey('error', $result, $address);
            $this->assertSame(get_string('cli_error_url_invalid', 'local_jedomi'), $result['usermessage'] ?? null);
        }
        $this->assertSame(0, $DB->count_records('url', ['course' => $course->id]));
    }

    /**
     * Without local_coursegen, an activity without a name (other than a label) is refused.
     */
    public function test_create_mod_without_coursegen_needs_a_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->require_no_coursegen();
        $course = $this->getDataGenerator()->create_course();

        $result = cli_registry::execute('create_mod', ['courseid' => (int) $course->id, 'resource_type' => 'forum',
            'parameters' => ['name' => '  ']], (int) get_admin()->id);

        $this->assertArrayHasKey('error', $result);
        $this->assertSame(get_string('cli_error_name_required', 'local_jedomi'), $result['usermessage'] ?? null);
    }

    /**
     * A user who may run the administration operations but may not add that activity to the course is refused, whether
     * local_coursegen or Moodle core would create it.
     */
    public function test_create_mod_needs_the_addinstance_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('Site configurator', 'jedomisiteconfig', '');
        $system = \context_system::instance();
        assign_capability('moodle/site:config', CAP_ALLOW, $roleid, $system->id);
        assign_capability('mod/page:addinstance', CAP_PROHIBIT, $roleid, $system->id);
        role_assign($roleid, $user->id, $system->id);
        $this->setUser($user);

        $result = cli_registry::execute('create_mod', ['courseid' => (int) $course->id, 'resource_type' => 'page',
            'parameters' => ['name' => 'Welcome', 'content' => '<p>Hello</p>']], (int) $user->id);

        $this->assertSame('permission_denied', $result['error'] ?? null);
        $this->assertSame(0, $DB->count_records('page', ['course' => $course->id]));
    }

    /**
     * An operation on a course excluded from Jedomi gives the exclusion message to the user.
     */
    public function test_excluded_course_gives_its_message_to_the_user(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        set_config('course_mode', 'exclude', 'local_jedomi');
        set_config('course_list', (string) $course->id, 'local_jedomi');

        $result = cli_registry::execute('backup', ['courseid' => (int) $course->id], (int) get_admin()->id);

        $this->assertSame('error_course_excluded', $result['error'] ?? null);
        $this->assertSame(get_string('error_course_excluded', 'local_jedomi'), $result['usermessage'] ?? null);
    }

    /**
     * JEDOMI404-SEC-009: a backup runs as the user who asks for it, never as the administrator, and needs the backup
     * capability in the course.
     */
    public function test_backup_runs_as_the_requesting_user_and_needs_the_backup_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $system = \context_system::instance();
        $roleid = create_role('Configurer', 'jedomiconfigurer', '');
        assign_capability('moodle/site:config', CAP_ALLOW, $roleid, $system->id);
        assign_capability('moodle/backup:backupcourse', CAP_ALLOW, $roleid, $system->id);
        role_assign($roleid, $user->id, $system->id);
        $this->setUser($user);

        $allowed = cli_registry::execute('backup', ['courseid' => (int) $course->id], (int) $user->id);

        $this->assertTrue($allowed['success'] ?? false, json_encode($allowed));
        $this->assertSame([(int) $user->id], array_map('intval', $DB->get_fieldset_select(
            'backup_controllers',
            'DISTINCT userid',
            'itemid = ?',
            [$course->id]
        )));

        assign_capability('moodle/backup:backupcourse', CAP_PROHIBIT, $roleid, $system->id, true);
        $before = $DB->count_records('backup_controllers');

        $refused = cli_registry::execute('backup', ['courseid' => (int) $course->id], (int) $user->id);

        $this->assertArrayHasKey('error', $refused);
        $this->assertSame(get_string('cli_error_backup_permission', 'local_jedomi'), $refused['usermessage'] ?? null);
        $this->assertSame($before, $DB->count_records('backup_controllers'), 'No backup was started');
    }
}
