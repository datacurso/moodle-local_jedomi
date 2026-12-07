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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Tests for the offer of the manager report tools (inactive_users, courses_without_teacher, students_at_risk) in every
 * channel, and for the manager quick actions that use them.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\manager_report_tool
 * @covers     \local_jedomi\proxy\handler
 * @covers     \local_jedomi\telegram\webhook_handler
 * @covers     \local_jedomi\telegram\prompt_builder
 * @covers     \local_jedomi\messaging\tool_runner
 * @covers     \local_jedomi\whatsapp\whatsapp_limits
 * @covers     \local_jedomi\agent\tool_executor
 */
final class manager_report_tool_test extends \advanced_testcase {
    /** @var string[] Names of the manager report tools. */
    private const NAMES = ['inactive_users', 'courses_without_teacher', 'students_at_risk'];

    /**
     * Only admins and managers are offered the tools; the web chat refuses them to the other roles.
     */
    public function test_only_admins_and_managers_get_the_tools(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame(self::NAMES, manager_report_tool::names());

        foreach (['admin' => true, 'manager' => true, 'teacher' => false, 'student' => false, '' => false] as $role => $offered) {
            foreach (['web', 'telegram', 'agent'] as $channel) {
                $names = array_column(
                    array_column(\local_jedomi_get_tool_definitions($role, null, $channel), 'function'),
                    'name'
                );
                foreach (self::NAMES as $name) {
                    $this->assertSame($offered, in_array($name, $names, true), "{$name} offered to '{$role}' in {$channel}");
                }
            }
            $this->assertSame($offered, manager_report_tool::is_offered($role));
        }

        foreach (['teacher', 'student'] as $role) {
            foreach (self::NAMES as $name) {
                $denied = json_decode(\local_jedomi\proxy\handler::run_tool($name, [], $role), true);
                $this->assertSame('permission_denied', $denied['error'] ?? null, "The web chat denies {$name} to '{$role}'");
            }
        }
    }

    /**
     * Every report is built from its name alone, so the list of names is the only place that names the reports.
     */
    public function test_reports_are_built_from_their_names(): void {
        $this->resetAfterTest();
        foreach (manager_report_tool::names() as $name) {
            $tool = manager_report_tool::create($name, (int) get_admin()->id);
            $this->assertInstanceOf(manager_report_tool::class, $tool, $name);
            $this->assertSame($name, $tool->get_name());
        }
        $this->assertNull(manager_report_tool::create('execute_sql'));
        $this->assertFalse(\local_jedomi\agent\agent_manager::is_tool_readonly('not_a_report'));
    }

    /**
     * The web chat dispatcher runs each tool for an admin; every report says which courses failed and whether it stopped
     * early.
     */
    public function test_web_chat_dispatch_runs_the_tools(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach (self::NAMES as $name) {
            $result = json_decode(\local_jedomi\proxy\handler::run_tool($name, [], 'admin'), true);
            $this->assertArrayHasKey('total', $result, $name);
            $this->assertArrayHasKey('truncated', $result, $name);
            $this->assertSame([], $result['courses_failed'], $name);
            $this->assertFalse($result['stopped_early'], $name);
        }
    }

    /**
     * Telegram runs the tools for a manager and denies them to a teacher, whatever role the caller claims; the prompt
     * of a manager describes them.
     */
    public function test_telegram_dispatch_follows_the_role_of_the_user(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $gen->create_course()->id, 'editingteacher');
        $telegram = \local_jedomi\telegram\webhook_handler::class;
        $supported = $telegram::supported_tools();

        foreach (self::NAMES as $name) {
            $this->assertContains($name, $supported, "Telegram offers {$name}");
            $result = json_decode($telegram::execute_tool($name, [], (int) $manager->id), true);
            $denied = json_decode($telegram::execute_tool($name, [], (int) $teacher->id, 'admin'), true);
            $this->assertArrayHasKey('total', $result, $name);
            $this->assertSame('permission_denied', $denied['error'] ?? null, $name);
        }

        $prompt = \local_jedomi\telegram\prompt_builder::build('manager', 'en', self::NAMES, []);
        foreach (self::NAMES as $name) {
            $this->assertStringContainsString("- {$name}(", $prompt);
        }
    }

    /**
     * WhatsApp, with the staff tools on, offers and runs the tools for a manager and denies them to a teacher, whatever
     * role the caller claims; with the staff tools off they are not offered. The WhatsApp prompt describes them and
     * carries the rule of the current user, as on Telegram.
     */
    public function test_whatsapp_dispatch_follows_the_role_of_the_user(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $gen->create_course()->id, 'editingteacher');
        $names = static fn(array $tools): array => array_column(array_column($tools, 'function'), 'name');

        $runner = (new \local_jedomi\whatsapp\whatsapp_channel())->tool_runner();
        foreach (self::NAMES as $name) {
            $this->assertNotContains($name, \local_jedomi\whatsapp\whatsapp_limits::supported_tools(), "{$name} without staff");
            $this->assertNotContains($name, $names($runner->tool_definitions('manager', (int) $manager->id)));
        }

        set_config('whatsapp_staff_tools', 1, 'local_jedomi');
        $runner = (new \local_jedomi\whatsapp\whatsapp_channel())->tool_runner();
        $managertools = $names($runner->tool_definitions('manager', (int) $manager->id));
        $teachertools = $names($runner->tool_definitions('teacher', (int) $teacher->id));
        foreach (self::NAMES as $name) {
            $this->assertContains($name, $managertools, "WhatsApp offers {$name} to a manager");
            $this->assertNotContains($name, $teachertools, "WhatsApp does not offer {$name} to a teacher");
            $result = json_decode($runner->execute($name, [], (int) $manager->id), true);
            $denied = json_decode($runner->execute($name, [], (int) $teacher->id, 'admin'), true);
            $this->assertArrayHasKey('total', $result, $name);
            $this->assertSame('permission_denied', $denied['error'] ?? null, $name);
        }

        $prompt = \local_jedomi\messaging\prompt_builder::build(
            'manager',
            'en',
            self::NAMES,
            [],
            new \local_jedomi\whatsapp\whatsapp_limits()
        );
        foreach (self::NAMES as $name) {
            $this->assertStringContainsString("- {$name}(", $prompt);
        }
        $this->assertStringContainsString('- ' . \local_jedomi\proxy\system_message::current_user_rule() . "\n", $prompt);
    }

    /**
     * The agents of a manager can run the tools; the agents of a teacher are not offered them.
     */
    public function test_agents_follow_the_role_of_the_creator(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $manager = $gen->create_user();
        $gen->role_assign('manager', $manager->id);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $gen->create_course()->id, 'editingteacher');

        $managertools = new \local_jedomi\agent\tool_executor(0, (int) $manager->id);
        $teachertools = new \local_jedomi\agent\tool_executor(0, (int) $teacher->id);
        foreach (self::NAMES as $name) {
            $this->assertTrue($managertools->is_offered($name), $name);
            $this->assertArrayHasKey('total', json_decode($managertools->execute($name, '{}'), true), $name);
            $this->assertFalse($teachertools->is_offered($name), $name);
            $this->assertTrue(\local_jedomi\agent\agent_manager::is_tool_readonly($name), $name);
        }
    }

    /**
     * The manager quick actions that need data of every course name the tool that answers them, in both languages.
     */
    public function test_manager_quick_actions_reference_the_tools(): void {
        $expected = [
            'qa_manager_inactive_users_msg' => 'inactive_users',
            'qa_manager_no_teacher_msg' => 'courses_without_teacher',
            'qa_manager_global_risk_msg' => 'students_at_risk',
        ];
        foreach (['en', 'es'] as $lang) {
            $string = [];
            include(dirname(__DIR__, 3) . "/lang/{$lang}/local_jedomi.php");
            foreach ($expected as $key => $tool) {
                $this->assertStringContainsString($tool, $string[$key], "{$lang}/{$key}");
            }
        }
    }
}
