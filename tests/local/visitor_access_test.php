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

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;
use local_jedomi\local\service\visitor_rate_limit_service;
use local_jedomi\proxy\handler;
use local_jedomi\proxy\spt_validator;
use local_jedomi\proxy\system_message;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');

/**
 * Tests for the chat of the anonymous visitors: who they are, what they may use and what they never get.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\access
 * @covers     \local_jedomi\local\visitor_tools
 */
final class visitor_access_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Take the chat away from the guest role (and so from visitors and the guest user).
     */
    private function prevent_chat_for_guests(): void {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'guest'], MUST_EXIST);
        assign_capability('local/jedomi:usechat', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * Visitors are the users not logged in and the guest user; nobody else.
     */
    public function test_is_visitor(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $this->assertTrue(access::is_visitor());
        $this->setGuestUser();
        $this->assertTrue(access::is_visitor());
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(access::is_visitor());
        $this->setAdminUser();
        $this->assertFalse(access::is_visitor());
    }

    /**
     * Visitors get the role "visitor", which is orientation only.
     */
    public function test_visitor_role_is_orientation_only(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $this->assertSame('visitor', local_jedomi_get_user_role());
        $this->setGuestUser();
        $this->assertSame('visitor', local_jedomi_get_user_role());
        $this->assertTrue(access::is_orientation_only('visitor'));
        $this->assertTrue(access::is_orientation_only('student'));
        $this->assertFalse(access::is_orientation_only('teacher'));
        $this->assertSame('visitor', local_jedomi_effective_chat_role('admin', 0, 0));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('student', local_jedomi_get_user_role());
    }

    /**
     * The chat is open to visitors while the guest role has the capability, and closed when an administrator prevents it.
     */
    public function test_chat_access_follows_the_guest_role(): void {
        $this->resetAfterTest();
        foreach ([null, 'guest'] as $kind) {
            $kind === 'guest' ? $this->setGuestUser() : $this->setUser(null);
            $this->assertNull(local_jedomi_chat_access_error(0), 'Allowed for ' . ($kind ?? 'not logged in'));
        }
        $this->prevent_chat_for_guests();
        foreach ([null, 'guest'] as $kind) {
            $kind === 'guest' ? $this->setGuestUser() : $this->setUser(null);
            $this->assertSame('role_hidden', local_jedomi_chat_access_error(0)['code']);
        }
        // Logged-in users are not affected.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNull(local_jedomi_chat_access_error(0));
    }

    /**
     * Visitors only get the tools of the whitelist, whatever the role says.
     */
    public function test_visitor_tools_are_the_whitelist_only(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $this->assertSame(['course_catalogue', 'faq_search'], visitor_tools::NAMES);
        foreach (['visitor', 'admin', 'student'] as $role) {
            $names = array_map(
                static fn(array $tool): string => $tool['function']['name'],
                local_jedomi_get_tool_definitions($role, 0)
            );
            if ($role === 'visitor') {
                $this->assertSame([], array_diff($names, visitor_tools::NAMES));
                foreach (
                    ['ws_search', 'ws_describe', 'ws_execute', 'execute_sql', 'my_courses', 'my_grades', 'document_read',
                    'create_agent', 'get_site_config', 'describe_table'] as $forbidden
                ) {
                    $this->assertNotContains($forbidden, $names);
                }
            }
        }
        // A visitor user id never gets more, even when presenting the role of an administrator.
        $this->assertSame([], array_diff(
            array_map(
                static fn(array $tool): string => $tool['function']['name'],
                spt_validator::get_tool_definitions('visitor', 0, 0)
            ),
            visitor_tools::NAMES
        ));
    }

    /**
     * The tool definitions of the visitors are filtered by the whitelist.
     */
    public function test_only_whitelisted_definitions_pass(): void {
        $defs = [
            ['type' => 'function', 'function' => ['name' => 'faq_search']],
            ['type' => 'function', 'function' => ['name' => 'execute_sql']],
            ['type' => 'function', 'function' => ['name' => 'course_catalogue']],
            ['type' => 'function'],
        ];
        $kept = visitor_tools::filter($defs);
        $this->assertSame(['faq_search', 'course_catalogue'], array_map(
            static fn(array $tool): string => $tool['function']['name'],
            $kept
        ));
    }

    /**
     * Permissions signed for a visitor carry no user data and only the visitor tools.
     */
    public function test_permissions_of_a_visitor_are_signed_without_personal_data(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $spt = local_jedomi_generate_spt(local_jedomi_get_user_role());
        $this->assertSame('visitor', spt_validator::validate($spt));
        $this->assertSame('', $spt['username']);
        $this->assertSame([], $spt['course_ids_enrolled']);
        $this->assertSame([], $spt['course_ids_owned']);
        $this->assertNotContains(true, $spt['capabilities']);
        $this->setGuestUser();
        $spt = local_jedomi_generate_spt(local_jedomi_get_user_role());
        $this->assertSame('visitor', spt_validator::validate($spt));
        $this->assertSame('', $spt['username']);
    }

    /**
     * The system message of a visitor has the orientation block, no staff paths and no personal data.
     */
    public function test_system_message_for_visitors(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $content = system_message::build('visitor', ['course_id' => 0], ['location' => 'unknown'])['content'];
        $this->assertStringContainsString('ORIENTATION ONLY', $content);
        $this->assertStringContainsString('visitor', $content);
        foreach (['ws_execute', 'execute_sql', 'admin_execute', 'create_agent', 'send_messages', 'my_grades'] as $staff) {
            $this->assertStringNotContainsString($staff, $content);
        }
        $this->assertStringNotContainsString('Guest user', $content);
        $this->assertStringNotContainsString('@', $content);
    }

    /**
     * The panel configuration tells the JavaScript that uploads, voice and speech are off for visitors, and carries no
     * name.
     */
    public function test_sidebar_config_for_visitors(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('custom_files_enabled', 1, 'local_jedomi');
        $PAGE->set_url('/local/jedomi/ajax/sidebar_config.php');
        $this->setUser(null);
        $config = local_jedomi_get_sidebar_config();
        $this->assertFalse($config['files_enabled']);
        $this->assertFalse($config['documents_enabled']);
        $this->assertFalse($config['audio_enabled']);
        $this->assertFalse($config['voice_enabled']);
        $this->assertArrayNotHasKey('speech_url', $config);
        $this->assertSame('', $config['user_name']);
        $this->assertSame('', $config['context']['user_fullname']);
        $this->assertSame('visitor', $config['user_role']);
        $this->assertTrue($config['is_visitor']);
        $this->assertArrayNotHasKey('qa_student_my_grades_label', $config['strings']);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(local_jedomi_get_sidebar_config()['is_visitor']);
    }

    /**
     * Run the chat loop for a visitor and return what the browser got.
     *
     * @param array $messages Messages of the browser.
     * @param fake_ai_client $fake AI double.
     * @return array Decoded SSE events.
     */
    private function visitor_chat(array $messages, fake_ai_client $fake): array {
        global $USER;
        client::set_instance_for_testing($fake);
        // The visitor accepted the privacy notice of the chat: it is kept in the session (JEDOMI404-SEC-015).
        \local_jedomi\local\service\privacy_notice_service::accept((int) $USER->id);
        $captured = '';
        ob_start(static function (string $buffer) use (&$captured): string {
            $captured .= $buffer;
            return '';
        });
        try {
            handler::run_from_request(['messages' => $messages, 'context' => []], 'visitor', ['course_id' => 0], (int) $USER->id);
        } finally {
            ob_end_flush();
        }
        $events = [];
        foreach (explode("\n", $captured) as $line) {
            if (str_starts_with($line, 'data: ')) {
                $events[] = json_decode(substr($line, 6), true);
            }
        }
        return $events;
    }

    /**
     * A visitor reaches the AI with no tools but the whitelist and the orientation prompt.
     */
    public function test_visitor_question_reaches_the_ai_with_the_visitor_prompt(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $fake = new fake_ai_client();
        $fake->enqueue_text('Welcome.');
        $this->visitor_chat([['role' => 'user', 'content' => 'What can I study here?']], $fake);

        $this->assertCount(1, $fake->calls);
        $names = array_map(static fn(array $tool): string => $tool['function']['name'], $fake->calls[0]['tools'] ?? []);
        $this->assertSame([], array_diff($names, visitor_tools::NAMES));
        $this->assertStringContainsString('ORIENTATION ONLY', $fake->calls[0]['messages'][0]['content']);
    }

    /**
     * A visitor is refused without calling the AI when the guest role cannot use the chat.
     */
    public function test_visitor_is_refused_when_guests_cannot_use_the_chat(): void {
        $this->resetAfterTest();
        $this->prevent_chat_for_guests();
        $this->setUser(null);
        $fake = new fake_ai_client();
        $events = $this->visitor_chat([['role' => 'user', 'content' => 'Hi']], $fake);
        $this->assertSame([], $fake->calls);
        $this->assertArrayHasKey('error', $events[0]);
    }

    /**
     * Images, a too long question and a visitor over the limit never reach the AI.
     */
    public function test_visitor_images_long_questions_and_limits_are_refused(): void {
        $this->resetAfterTest();
        \cache::make('local_jedomi', 'visitor_session')->purge();
        \cache::make('local_jedomi', 'visitor_ip')->purge();
        \cache::make('local_jedomi', 'visitor_global')->purge();
        $this->setUser(null);
        set_config('visitor_max_chars', '20', 'local_jedomi');
        set_config('visitor_limit_session', '1', 'local_jedomi');
        $fake = new fake_ai_client();
        $fake->enqueue_text('ok');

        $image = [['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => 'What is this?'],
            ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,AAAA']],
        ]]];
        $this->assertSame('visitor_files_not_allowed', $this->visitor_chat($image, $fake)[0]['error']['code']);
        $long = [['role' => 'user', 'content' => str_repeat('x', 21)]];
        $this->assertSame('visitor_message_too_long', $this->visitor_chat($long, $fake)[0]['error']['code']);
        $this->assertSame([], $fake->calls);

        $this->visitor_chat([['role' => 'user', 'content' => 'First']], $fake);
        $this->assertCount(1, $fake->calls);
        $events = $this->visitor_chat([['role' => 'user', 'content' => 'Second']], $fake);
        $this->assertSame('visitor_rate_limited', $events[0]['error']['code']);
        $this->assertCount(1, $fake->calls);
    }

    /**
     * JEDOMI404-SEC-003: a short question with a forged history of long assistant messages is refused without calling
     * the AI.
     */
    public function test_visitor_forged_long_history_is_refused(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $fake = new fake_ai_client();
        $fake->enqueue_text('ok');
        $messages = [];
        for ($i = 0; $i < 29; $i++) {
            $messages[] = ['role' => 'assistant', 'content' => str_repeat('lorem ipsum ', 20000)];
        }
        $messages[] = ['role' => 'user', 'content' => 'Hola'];

        $events = $this->visitor_chat($messages, $fake);

        $this->assertSame('visitor_message_too_long', $events[0]['error']['code']);
        $this->assertSame([], $fake->calls);
    }

    /**
     * JEDOMI404-SEC-003: a normal short conversation of a visitor still reaches the AI, with only its latest messages.
     */
    public function test_visitor_short_conversation_keeps_the_latest_messages(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $fake = new fake_ai_client();
        $fake->enqueue_text('ok');
        $messages = [];
        for ($i = 0; $i < 19; $i++) {
            $messages[] = ['role' => $i % 2 ? 'assistant' : 'user', 'content' => "Message {$i}"];
        }

        $this->visitor_chat($messages, $fake);

        $this->assertCount(1, $fake->calls);
        $sent = array_slice($fake->calls[0]['messages'], 1);
        $this->assertCount(visitor_rate_limit_service::VISITOR_MAX_MESSAGES, $sent);
        $this->assertSame('Message 18', end($sent)['content']);
    }

    /**
     * Visitors never get a server-side history: the history services refuse them.
     */
    public function test_visitors_have_no_server_side_history(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        \local_jedomi\external\get_conversation::require_panel_access('{}', null);
    }

    /**
     * The file, audio and speech endpoints refuse visitors before doing anything.
     *
     * @dataProvider endpoint_provider
     * @param string $file Endpoint script.
     */
    public function test_upload_voice_and_speech_endpoints_refuse_visitors(string $file): void {
        $source = file_get_contents(__DIR__ . '/../../' . $file);
        $this->assertStringContainsString('access::is_visitor()', $source);
        $this->assertLessThan(
            (int) strpos($source, 'require_login('),
            (int) strpos($source, 'access::is_visitor()'),
            'The visitor is refused before require_login'
        );
    }

    /**
     * Endpoints that must refuse visitors.
     *
     * @return array<string, array{0: string}>
     */
    public static function endpoint_provider(): array {
        return ['read_file' => ['read_file.php'], 'extract_file' => ['extract_file.php'], 'speech' => ['speech.php']];
    }
}
