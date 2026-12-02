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

namespace local_jedomi\whatsapp;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;
use local_jedomi\local\secret_store;
use local_jedomi\local\service\whatsapp_link_service;
use local_jedomi\messaging\fake_plugin_state;
use local_jedomi\messaging\plugin_state;
use local_jedomi\provider_absence_probe;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_cloud_api_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_plugin_state.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/provider_absence_probe.php');

/**
 * End-to-end tests of a WhatsApp conversation with doubles: a message stored in the inbox is processed by the default
 * pieces (inbox_processor, chat_processor and the WhatsApp conversation handler), runs the router and the conversation
 * engine with the WhatsApp channel, and the answer goes back through the fake Cloud API client. The AI is
 * fake_ai_client; nothing reaches Meta, Telegram or the Datacurso AI provider.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\whatsapp\whatsapp_conversation_handler
 * @covers     \local_jedomi\whatsapp\whatsapp_channel
 * @covers     \local_jedomi\whatsapp\whatsapp_commands
 * @covers     \local_jedomi\whatsapp\whatsapp_transport
 * @covers     \local_jedomi\whatsapp\usage_meter
 * @covers     \local_jedomi\whatsapp\chat_processor
 * @covers     \local_jedomi\whatsapp\held_replies
 */
final class whatsapp_conversation_test extends \advanced_testcase {
    /** @var string BSUID of the student. */
    private const BSUID = 'US.13491208655302741918';

    /** @var string Phone of the student. */
    private const WAID = '16505551234';

    /** @var int Frozen time of the tests. */
    private const NOW = 1800000000;

    /** @var fake_cloud_api_client Client double. */
    private fake_cloud_api_client $client;

    /** @var fake_ai_client AI double. */
    private fake_ai_client $ai;

    /** @var int Messages delivered, for unique wamids. */
    private int $count = 0;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        provider_absence_probe::start();
        set_config('whatsapp_enabled', 1, 'local_jedomi');
        \core\di::set(plugin_state::class, fake_plugin_state::enabled());
        $this->client = new fake_cloud_api_client();
        cloud_api_client::set_instance_for_testing($this->client);
        $this->ai = new fake_ai_client();
        client::set_instance_for_testing($this->ai);
    }

    #[\Override]
    protected function assertPostConditions(): void {
        parent::assertPostConditions();
        $this->assertSame([], provider_absence_probe::touched(), 'The test reached the Datacurso AI provider.');
    }

    #[\Override]
    protected function tearDown(): void {
        cloud_api_client::set_instance_for_testing(null);
        client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * A linked student.
     *
     * @param string|null $waid Phone of the link; null when Meta did not share it.
     * @param array $fields Fields of the link that replace the default ones.
     * @param int|null $userid Existing user; a new one when null.
     * @return int User id.
     */
    private function student(?string $waid = self::WAID, array $fields = [], ?int $userid = null): int {
        global $DB;
        $userid = $userid ?? (int) $this->getDataGenerator()->create_user(['firstname' => 'Ada'])->id;
        $DB->insert_record(whatsapp_link_service::LINKS_TABLE, (object) array_merge(
            ['userid' => $userid,
            'bsuid' => self::BSUID, 'waid' => $waid, 'phone' => $waid ? '+' . $waid : null, 'confirmed' => 1,
            'consentat' => self::NOW - DAYSECS, 'consentversion' => consent::VERSION, 'consentcategories' => 'chat,grades',
            'lastused' => self::NOW - HOURSECS, 'lastinbound' => self::NOW - HOURSECS, 'timecreated' => self::NOW - DAYSECS],
            $fields
        ));
        return $userid;
    }

    /**
     * Deliver a message from the student as the webhook stores it, and process it with the default pieces.
     *
     * @param array $content Type-specific fields of the message, e.g. ['type' => 'text', 'text' => ['body' => 'Hi']].
     * @param bool $withphone Whether Meta shares the phone of the sender.
     * @return string Wamid of the message.
     */
    private function deliver(array $content, bool $withphone = true): string {
        global $DB;
        $this->count++;
        $wamid = 'wamid.E2E' . $this->count;
        $message = ['from_user_id' => self::BSUID, 'id' => $wamid, 'timestamp' => (string) self::NOW] + $content;
        if ($withphone) {
            $message['from'] = self::WAID;
        }
        $id = $DB->insert_record(whatsapp_link_service::INBOX_TABLE, (object) [
            'wamid' => $wamid,
            'bsuid' => self::BSUID,
            'payload' => secret_store::encrypt(json_encode(['message' => $message, 'contact' => null])),
            'status' => inbox_processor::STATUS_PENDING,
            'attempts' => 0,
            'timecreated' => self::NOW,
            'timeprocessed' => 0,
        ]);
        $limit = (int) ini_get('max_execution_time');
        $result = (new inbox_processor())->process((int) $id);
        set_time_limit($limit);
        $this->assertSame(inbox_processor::RESULT_DONE, $result);
        return $wamid;
    }

    /**
     * Deliver a text message.
     *
     * @param string $text Text.
     * @param bool $withphone Whether Meta shares the phone of the sender.
     * @return string Wamid.
     */
    private function say(string $text, bool $withphone = true): string {
        return $this->deliver(['type' => 'text', 'text' => ['body' => $text]], $withphone);
    }

    /**
     * Texts sent, in order, with the fields of their body that address the recipient.
     *
     * @return array<int, array{payload: array, text: string}>
     */
    private function sent(): array {
        return array_map(
            static fn(array $call): array => ['payload' => $call['args'][0]->to_payload(), 'text' => $call['args'][1]],
            $this->client->calls_to('send_text')
        );
    }

    /**
     * A usage counter of the month.
     *
     * @param int $userid User id.
     * @param string $counter Column.
     * @return int
     */
    private static function usage(int $userid, string $counter): int {
        global $DB;
        return (int) $DB->get_field(
            whatsapp_link_service::USAGE_TABLE,
            $counter,
            ['userid' => $userid, 'period' => (int) date('Ym', self::NOW)]
        );
    }

    /**
     * A question of a student linked with phone is answered end to end: the message is marked read with the typing
     * indicator, the answer goes only to the phone ("to"), formatted for WhatsApp, the turn is kept under the chat key
     * of the BSUID, the answer is recorded for the whatsapp channel and the month counts one message each way.
     */
    public function test_a_question_is_answered_to_the_phone_only(): void {
        global $DB;
        $userid = $this->student();
        $this->ai->enqueue_text('Hola **Ada**, tiene 2 cursos.');
        $sink = $this->redirectEvents();

        $wamid = $this->say('¿Cuántos cursos tengo?');

        $this->assertSame([['payload' => ['to' => self::WAID], 'text' => 'Hola *Ada*, tiene 2 cursos.']], $this->sent());
        $typing = $this->client->calls_to('mark_read_typing');
        $this->assertNotEmpty($typing);
        $this->assertSame([$wamid, null], $typing[0]['args'], 'The first activity uses the usual timeout');

        $chatkey = 'wa_' . self::BSUID;
        $this->assertSame([
            ['role' => 'user', 'content' => '¿Cuántos cursos tengo?'],
            ['role' => 'assistant', 'content' => 'Hola **Ada**, tiene 2 cursos.'],
        ], (new whatsapp_channel())->store()->get($chatkey));
        $this->assertTrue($DB->record_exists(whatsapp_link_service::SESSIONS_TABLE, ['chatid' => $chatkey]));

        $system = $this->ai->calls[0]['messages'][0]['content'];
        $this->assertStringContainsString('WHATSAPP', $system);
        $this->assertSame($userid, $this->ai->calls[0]['userid']);
        $toolnames = array_map(static fn(array $tool): string => $tool['function']['name'], $this->ai->calls[0]['tools']);
        $this->assertSame([], array_diff($toolnames, whatsapp_limits::STUDENT_TOOLS));

        $answered = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\chat_answered
        ));
        $this->assertCount(1, $answered);
        $this->assertSame('whatsapp', $answered[0]->other['channel']);

        $this->assertSame(1, self::usage($userid, 'inbound'));
        $this->assertSame(1, self::usage($userid, 'outservice'));
    }

    /**
     * Without a phone the answer goes only to the BSUID ("recipient").
     */
    public function test_without_phone_the_answer_goes_to_the_bsuid_only(): void {
        $this->student(null);
        $this->ai->enqueue_text('Hola.');

        $this->say('Hola', false);

        $this->assertSame([['payload' => ['recipient' => self::BSUID], 'text' => 'Hola.']], $this->sent());
    }

    /**
     * NUEVO starts a new conversation: the history is cleared and the AI greets the student by name.
     */
    public function test_nuevo_starts_a_new_conversation(): void {
        $this->student();
        $chatkey = 'wa_' . self::BSUID;
        $store = (new whatsapp_channel())->store();
        $store->append($chatkey, 'user', 'pregunta vieja');
        $store->append($chatkey, 'assistant', 'respuesta vieja');
        $this->ai->enqueue_text('¡Hola, Ada!');

        $this->say('nuevo');

        $this->assertCount(1, $this->ai->calls);
        $contents = array_column($this->ai->calls[0]['messages'], 'content');
        $this->assertNotContains('pregunta vieja', $contents);
        $this->assertSame(
            get_string('telegram_new_conversation_greeting', 'local_jedomi', 'Ada'),
            $store->get($chatkey)[0]['content']
        );
        $this->assertCount(2, $store->get($chatkey));
        $this->assertSame(['¡Hola, Ada!'], array_column($this->sent(), 'text'));
    }

    /**
     * Messages over the limit per minute get the rate limit message and never reach the AI.
     */
    public function test_messages_over_the_rate_limit_do_not_reach_the_ai(): void {
        set_config('whatsapp_rate_limit', 1, 'local_jedomi');
        set_config('whatsapp_cooldown', 3, 'local_jedomi');
        $userid = $this->student();
        $this->ai->enqueue_text('Respuesta.');

        $this->say('Uno');
        $this->say('Dos');

        $this->assertCount(1, $this->ai->calls);
        $this->assertSame(
            ['Respuesta.', get_string('whatsapp_msg_rate_limited', 'local_jedomi', ['minutes' => 3])],
            array_column($this->sent(), 'text')
        );
        $this->assertSame(2, self::usage($userid, 'inbound'));
    }

    /**
     * While another process holds the chat of the BSUID, a message gets the still processing message and is not run.
     */
    public function test_a_busy_chat_gets_the_still_processing_message(): void {
        global $CFG;
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $this->student();
        $lock = whatsapp_conversation_handler::acquire_chat_lock('wa_' . self::BSUID);
        $this->assertInstanceOf(\core\lock\lock::class, $lock);
        try {
            $this->say('Hola');
        } finally {
            $lock->release();
        }

        $this->assertSame([], $this->ai->calls);
        $this->assertSame([get_string('whatsapp_msg_still_processing', 'local_jedomi')], array_column($this->sent(), 'text'));
    }

    /**
     * The chat lock is per BSUID and free again once released.
     */
    public function test_the_chat_lock_is_per_bsuid(): void {
        global $CFG;
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $taken = [];
        try {
            $taken[] = $first = whatsapp_conversation_handler::acquire_chat_lock('wa_US.1');
            $this->assertInstanceOf(\core\lock\lock::class, $first);
            $taken[] = $second = whatsapp_conversation_handler::acquire_chat_lock('wa_US.1');
            $this->assertFalse($second);
            $taken[] = $other = whatsapp_conversation_handler::acquire_chat_lock('wa_US.2');
            $this->assertInstanceOf(\core\lock\lock::class, $other);
            $first->release();
            $taken[] = $again = whatsapp_conversation_handler::acquire_chat_lock('wa_US.1');
            $this->assertInstanceOf(\core\lock\lock::class, $again);
        } finally {
            foreach ($taken as $held) {
                if ($held instanceof \core\lock\lock) {
                    $held->release();
                }
            }
        }
    }

    /**
     * A video is not read: the student is asked for text, nothing is downloaded and nothing reaches the AI; it is not
     * counted as received media.
     */
    public function test_a_video_gets_the_text_only_message(): void {
        $userid = $this->student();

        $this->deliver(['type' => 'video', 'video' => ['id' => '1234567890', 'mime_type' => 'video/mp4',
            'caption' => 'Mire esto']]);

        $this->assertSame([], $this->ai->calls);
        $this->assertSame([], $this->client->calls_to('get_media_url'));
        $this->assertSame([get_string('whatsapp_msg_text_only', 'local_jedomi')], array_column($this->sent(), 'text'));
        $this->assertSame(0, self::usage($userid, 'media'));
        $this->assertSame(1, self::usage($userid, 'inbound'));
    }

    /**
     * A student who did not accept the chat category gets a notice and the question does not reach the AI.
     */
    public function test_a_student_without_chat_consent_gets_a_notice(): void {
        $this->student(self::WAID, ['consentcategories' => consent::GRADES]);

        $this->say('Hola');

        $this->assertSame([], $this->ai->calls);
        $this->assertSame([get_string('whatsapp_msg_chat_not_accepted', 'local_jedomi')], array_column($this->sent(), 'text'));
    }

    /**
     * NO cancels the held action of the chat; SÍ answers it as the confirm button does. Neither reaches the AI.
     */
    public function test_si_and_no_answer_a_held_action(): void {
        global $DB;
        set_config('whatsapp_staff_tools', 1, 'local_jedomi');
        set_config('whatsapp_staff_writes', whatsapp_limits::STAFF_WRITES_NONCRITICAL, 'local_jedomi');
        $userid = $this->student();
        $channel = new whatsapp_channel();
        $chatkey = 'wa_' . self::BSUID;
        $args = ['name' => 'Digest', 'prompt' => 'Summarise', 'schedule_cron' => '0 8 * * 1'];

        $channel->confirmation_service()->hold($chatkey, $userid, 'create_agent', $args);
        $this->assertSame(1, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->say('NO');
        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $texts = array_column($this->sent(), 'text');
        $this->assertSame(get_string('confirm_cancelled', 'local_jedomi'), end($texts));

        $channel->confirmation_service()->hold($chatkey, $userid, 'create_agent', $args);
        $this->say('Sí');
        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * Press a reply button of a WhatsApp message.
     *
     * @param string $id Id of the button, as the card sent it.
     * @param string $kind button_reply or list_reply.
     * @return string Wamid.
     */
    private function press(string $id, string $kind = 'button_reply'): string {
        return $this->deliver(['type' => 'interactive', 'interactive' => ['type' => $kind, $kind => ['id' => $id,
            'title' => 'Confirmar']]]);
    }

    /**
     * Turn on the staff tools with the given writes.
     *
     * @param string $writes One of the whatsapp_limits::STAFF_WRITES_* constants.
     */
    private static function staff(string $writes = whatsapp_limits::STAFF_WRITES_NONCRITICAL): void {
        set_config('whatsapp_staff_tools', 1, 'local_jedomi');
        set_config('whatsapp_staff_writes', $writes, 'local_jedomi');
    }

    /**
     * Hold an action in the chat of the tests and return its id.
     *
     * @param int $userid User of the action.
     * @param string $tool Tool.
     * @param array $args Arguments.
     * @return string Id of the held action.
     */
    private static function held_action(int $userid, string $tool, array $args): string {
        global $DB;
        $chatkey = 'wa_' . self::BSUID;
        $result = json_decode(
            (string) (new whatsapp_channel())->confirmation_service()->hold($chatkey, $userid, $tool, $args),
            true
        );
        self::assertSame('awaiting_confirmation', $result['status'] ?? $result['reason'] ?? '');
        $records = $DB->get_records(
            whatsapp_link_service::PENDING_TABLE,
            ['chatid' => $chatkey],
            'id DESC',
            'id, callbackid',
            0,
            1
        );
        return (string) reset($records)->callbackid;
    }

    /**
     * Texts sent, without the cards of the held actions.
     *
     * @return string[]
     */
    private function texts(): array {
        return array_column($this->sent(), 'text');
    }

    /**
     * The Confirm button runs the held action once, as the linked user, records it for the whatsapp channel and
     * answers with the result; a second press finds nothing. The AI is not called.
     */
    public function test_the_confirm_button_runs_the_action_once(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        $this->assertSame(
            ['confirm:' . $actionid, 'cancel:' . $actionid],
            array_keys($this->client->calls_to('send_buttons')[0]['args'][2])
        );

        $sink = $this->redirectEvents();
        $this->press('confirm:' . $actionid);
        $confirmed = array_values(array_filter($sink->get_events(), static fn($e): bool =>
            $e instanceof \local_jedomi\event\action_confirmed));
        $sink->close();

        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertCount(1, $confirmed);
        $this->assertSame(['action' => 'create_agent', 'channel' => 'whatsapp'], $confirmed[0]->other);
        $this->assertSame([get_string('confirm_done', 'local_jedomi')], $this->texts());

        $this->press('confirm:' . $actionid);
        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']), 'It runs once');
        $texts = $this->texts();
        $this->assertSame(get_string('pending_action_not_found', 'local_jedomi'), end($texts));
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * The Cancel button cancels the held action and records it for the whatsapp channel.
     */
    public function test_the_cancel_button_cancels_the_action(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);

        $sink = $this->redirectEvents();
        $this->press('cancel:' . $actionid);
        $cancelled = array_values(array_filter($sink->get_events(), static fn($e): bool =>
            $e instanceof \local_jedomi\event\action_cancelled));
        $sink->close();

        $this->assertSame(0, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertSame('whatsapp', $cancelled[0]->other['channel']);
        $this->assertSame([get_string('confirm_cancelled', 'local_jedomi')], $this->texts());
    }

    /**
     * The button of an action held in another chat finds nothing, and that action stays waiting.
     */
    public function test_the_button_of_another_chat_finds_nothing(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        // Held in the chat of another identity (its card went there).
        $actionid = 'OtherChatAction01';
        $DB->insert_record(whatsapp_link_service::PENDING_TABLE, (object) ['callbackid' => $actionid,
            'chatid' => 'wa_US.OTHER', 'actionjson' => json_encode(['name' => 'create_agent', 'params' => ['name' => 'Digest',
            'prompt' => 'Summarise', 'schedule_cron' => '0 8 * * 1'], 'userid' => $adminid]), 'courseid' => 0,
            'timecreated' => time()]);

        $this->press('confirm:' . $actionid);

        $this->assertSame([get_string('pending_action_not_found', 'local_jedomi')], $this->texts());
        $this->assertSame(1, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertSame(0, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
    }

    /**
     * The Confirm button of a critical action (from an older card) asks for the confirmation word and keeps the action;
     * the word runs it.
     */
    public function test_a_critical_action_runs_only_with_the_word(): void {
        global $DB;
        self::staff(whatsapp_limits::STAFF_WRITES_ALL);
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $owner = $this->getDataGenerator()->create_user();
        $agentid = \local_jedomi\agent\agent_manager::create_agent((object) ['userid' => $owner->id, 'name' => 'Report',
            'prompt' => 'List', 'schedule_cron' => '0 8 * * 1', 'context_type' => 'site']);
        $actionid = self::held_action($adminid, 'delete_agent', ['id' => $agentid]);
        $this->assertSame(['cancel:' . $actionid], array_keys($this->client->calls_to('send_buttons')[0]['args'][2]));

        $this->press('confirm:' . $actionid);
        $this->assertSame([(new whatsapp_confirmation_ui())->keyword_prompt()], $this->texts());
        $this->assertTrue($DB->record_exists('local_jedomi_agents', ['id' => $agentid]));

        $this->say(\core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi')));
        $this->assertFalse($DB->record_exists('local_jedomi_agents', ['id' => $agentid]));
        $texts = $this->texts();
        $this->assertSame(get_string('confirm_done', 'local_jedomi'), end($texts));
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * The button of an expired action tells the user it expired and removes it.
     */
    public function test_the_button_of_an_expired_action(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        $DB->set_field(whatsapp_link_service::PENDING_TABLE, 'timecreated', time() - 901, ['callbackid' => $actionid]);

        $this->press('confirm:' . $actionid);

        $this->assertSame([get_string('pending_action_expired', 'local_jedomi')], $this->texts());
        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
    }

    /**
     * With replies held while the window was closed, a press of a button still answers the action, and then the held
     * replies are delivered.
     */
    public function test_a_button_with_held_replies_answers_and_delivers_them(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['bsuid' => self::BSUID], '*', MUST_EXIST);
        held_replies::hold($link, 'Tiene *2* cursos.');

        $this->press('confirm:' . $actionid);

        $this->assertSame([get_string('confirm_done', 'local_jedomi'), 'Tiene *2* cursos.'], $this->texts());
        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertSame([], $this->held());
    }

    /**
     * A reply id that is not of a held action (a list option, an unknown button) is ignored: nothing runs, nothing is
     * sent and the AI is not called.
     */
    public function test_an_unknown_reply_is_ignored(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);

        $this->press('option:1', 'list_reply');

        $this->assertSame([], $this->texts());
        $this->assertSame([], $this->ai->calls);
        $this->assertSame(1, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
    }

    /**
     * An administrator who needs a PIN (whatsapp_require_pin on), which WhatsApp cannot ask for, cannot confirm with
     * the button: the action is not run and the user is sent to the web chat.
     */
    public function test_the_button_of_a_user_who_needs_a_pin(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        set_config('whatsapp_require_pin', 1, 'local_jedomi');

        $this->press('confirm:' . $actionid);

        $this->assertSame([get_string('whatsapp_pin_unavailable', 'local_jedomi')], $this->texts());
        $this->assertSame(0, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
    }

    /**
     * With two actions waiting, SÍ or NO answers none of them and asks to use the buttons of the card.
     */
    public function test_si_with_two_actions_waiting_asks_for_the_button(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $args = ['name' => 'Digest', 'prompt' => 'Summarise', 'schedule_cron' => '0 8 * * 1'];
        self::held_action($adminid, 'create_agent', $args);
        self::held_action($adminid, 'create_agent', $args);

        $this->say('Sí');

        $this->assertSame([get_string('whatsapp_confirm_use_button', 'local_jedomi')], $this->texts());
        $this->assertSame(2, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertSame(0, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * Hold two critical actions (the deletion of two agents) of an administrator, with all the staff writes on.
     *
     * @return array [int[] agent ids, string[] action ids], in the order they were held.
     */
    private function two_critical_actions(): array {
        self::staff(whatsapp_limits::STAFF_WRITES_ALL);
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $owner = $this->getDataGenerator()->create_user();
        $agentids = [];
        $actionids = [];
        foreach (['Report', 'Digest'] as $name) {
            $agentid = \local_jedomi\agent\agent_manager::create_agent((object) ['userid' => $owner->id, 'name' => $name,
                'prompt' => 'List', 'schedule_cron' => '0 8 * * 1', 'context_type' => 'site']);
            $agentids[] = $agentid;
            $actionids[] = self::held_action($adminid, 'delete_agent', ['id' => $agentid]);
        }
        return [$agentids, $actionids];
    }

    /**
     * With two critical actions waiting, the bare confirmation word runs none of them: the user is asked to type the
     * word with the reference of the card, and the AI is not called.
     */
    public function test_the_word_with_two_critical_actions_runs_none(): void {
        global $DB;
        [$agentids] = $this->two_critical_actions();
        $keyword = \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));

        $this->say($keyword);

        $this->assertSame([get_string('whatsapp_confirm_choose_reference', 'local_jedomi', $keyword)], $this->texts());
        $this->assertSame(2, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        foreach ($agentids as $agentid) {
            $this->assertTrue($DB->record_exists('local_jedomi_agents', ['id' => $agentid]));
        }
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * The confirmation word followed by the short reference of a card runs that action only, with or without the #,
     * in any case.
     */
    public function test_the_word_with_a_reference_runs_only_that_action(): void {
        global $DB;
        [$agentids, $actionids] = $this->two_critical_actions();
        $keyword = \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));

        $this->say($keyword . ' #' . whatsapp_confirmation_ui::reference($actionids[0]));

        $this->assertFalse($DB->record_exists('local_jedomi_agents', ['id' => $agentids[0]]));
        $this->assertTrue($DB->record_exists('local_jedomi_agents', ['id' => $agentids[1]]));
        $this->assertSame([get_string('confirm_done', 'local_jedomi')], $this->texts());

        $this->say(\core_text::strtolower($keyword . ' ' . whatsapp_confirmation_ui::reference($actionids[1])));

        $this->assertFalse($DB->record_exists('local_jedomi_agents', ['id' => $agentids[1]]));
        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * The confirmation word with a reference that no waiting action has runs nothing and says the action was not
     * found.
     */
    public function test_the_word_with_an_unknown_reference_runs_nothing(): void {
        global $DB;
        [$agentids, $actionids] = $this->two_critical_actions();
        $keyword = \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));
        $references = array_map([whatsapp_confirmation_ui::class, 'reference'], $actionids);
        $unknown = 'FFFF';
        while (in_array($unknown, $references, true)) {
            $unknown = sprintf('%04X', hexdec($unknown) - 1);
        }

        $this->say($keyword . ' #' . $unknown);

        $this->assertSame([get_string('pending_action_not_found', 'local_jedomi')], $this->texts());
        $this->assertSame(2, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        foreach ($agentids as $agentid) {
            $this->assertTrue($DB->record_exists('local_jedomi_agents', ['id' => $agentid]));
        }
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * When the result of a confirmed write cannot be sent (an error of Meta), it is not lost: it is held for the
     * student and delivered by the next message, and the failure is logged without the text or the phone.
     */
    public function test_the_result_of_a_confirmed_write_that_is_not_sent_is_held(): void {
        global $CFG, $DB;
        $logfile = $CFG->dataroot . '/local/jedomi/jedomi.log';
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        @unlink($logfile);
        $this->client->responses['send_text'] = new cloud_api_exception(500, 131000, 'Something went wrong');

        $this->press('confirm:' . $actionid);

        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertSame([get_string('confirm_done', 'local_jedomi')], $this->held());
        $log = (string) @file_get_contents($logfile);
        $this->assertStringContainsString('result of a confirmation not sent', $log);
        $this->assertStringNotContainsString(self::WAID, $log);
        $this->assertStringNotContainsString(self::BSUID, $log);

        unset($this->client->responses['send_text']);
        $this->say('ok');

        $texts = $this->texts();
        $this->assertSame(get_string('confirm_done', 'local_jedomi'), end($texts));
        $this->assertSame([], $this->held());
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * RES-002: when the window is closed, the transport holds the result itself; the handler holds nothing more and
     * its log line does not claim it held the result.
     */
    public function test_a_result_not_sent_with_the_window_closed_is_held_once_and_logged_as_such(): void {
        global $CFG, $DB;
        $logfile = $CFG->dataroot . '/local/jedomi/jedomi.log';
        $this->student(self::WAID, ['lastinbound' => self::NOW - 2 * DAYSECS]);
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['bsuid' => self::BSUID], '*', MUST_EXIST);
        @unlink($logfile);

        $method = new \ReflectionMethod(whatsapp_conversation_handler::class, 'send_result');
        $method->invoke(null, new whatsapp_channel(), 'wa_' . self::BSUID, $link, 'RESULT-MARKER');

        $this->assertSame(['RESULT-MARKER'], $this->held());
        $this->assertSame([], $this->client->calls_to('send_text'));
        $log = (string) @file_get_contents($logfile);
        $this->assertStringContainsString('result of a confirmation not sent, the window is closed', $log);
        $this->assertStringNotContainsString('held for the next message', $log);
        $this->assertStringNotContainsString('RESULT-MARKER', $log);
        $this->assertStringNotContainsString(self::BSUID, $log);
    }

    /**
     * The same for the result of a write confirmed with SÍ.
     */
    public function test_the_result_of_a_write_confirmed_by_text_that_is_not_sent_is_held(): void {
        global $DB;
        self::staff();
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        self::held_action($adminid, 'create_agent', ['name' => 'Digest', 'prompt' => 'Summarise',
            'schedule_cron' => '0 8 * * 1']);
        $this->client->responses['send_text'] = new cloud_api_exception(500, 131000, 'Something went wrong');

        $this->say('Sí');

        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'Digest']));
        $this->assertSame([get_string('confirm_done', 'local_jedomi')], $this->held());
    }

    /**
     * Without a held action, NO is a question for the AI.
     */
    public function test_no_without_a_held_action_is_a_question(): void {
        $this->student();
        $this->ai->enqueue_text('Entendido.');

        $this->say('No');

        $this->assertCount(1, $this->ai->calls);
    }

    /**
     * A write tool is never run in WhatsApp version 1, even for an administrator: it is not offered, so a call of the
     * AI is denied, nothing is held, and only the answer is sent (no tool progress line).
     */
    public function test_a_write_tool_is_not_run_on_whatsapp(): void {
        global $DB;
        set_config('whatsapp_require_pin', 1, 'local_jedomi');
        $this->student(self::WAID, [], (int) get_admin()->id);
        $this->ai->enqueue_tool_calls([['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_agent',
            'arguments' => json_encode(['name' => 'Digest', 'prompt' => 'Summarise', 'schedule_cron' => '0 8 * * 1'])]]]);
        $this->ai->enqueue_text('Hágalo en el chat web.');

        $this->say('Cree un agente');

        $this->assertSame(0, $DB->count_records(whatsapp_link_service::PENDING_TABLE));
        $this->assertCount(2, $this->ai->calls);
        $toolresults = array_values(array_filter(
            $this->ai->calls[1]['messages'],
            static fn(array $message): bool => $message['role'] === 'tool'
        ));
        $this->assertStringContainsString('permission_denied', $toolresults[0]['content']);
        $this->assertSame(['Hágalo en el chat web.'], array_column($this->sent(), 'text'));
    }

    /**
     * A student's read tool runs, and WhatsApp sends no tool progress line: only the answer reaches the student.
     */
    public function test_a_read_tool_runs_without_progress_messages(): void {
        $this->student();
        $this->ai->enqueue_tool_calls([['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'my_courses',
            'arguments' => '{}']]]);
        $this->ai->enqueue_text('No tienes cursos.');

        $this->say('¿Qué cursos tengo?');

        $this->assertCount(2, $this->ai->calls);
        $toolresults = array_values(array_filter(
            $this->ai->calls[1]['messages'],
            static fn(array $message): bool => $message['role'] === 'tool'
        ));
        $this->assertStringNotContainsString('permission_denied', $toolresults[0]['content']);
        $this->assertSame(['No tienes cursos.'], array_column($this->sent(), 'text'));
    }

    /**
     * Privacy of the technical log: across linking, an inbound question with a tool call, a reply Meta refuses, a
     * notification sent and one refused, and a confirmed write whose result is not sent, the log keeps no phone, no
     * BSUID, no name or email of the user, no text of a message or of a template, no text of an error of Meta and no
     * link code.
     */
    public function test_the_technical_log_keeps_no_personal_data_of_the_flows(): void {
        global $CFG, $DB;
        $logfile = $CFG->dataroot . '/local/jedomi/jedomi.log';
        @unlink($logfile);
        self::staff();
        $student = $this->getDataGenerator()->create_user(['firstname' => 'FIRSTNAMEMARKER', 'lastname' => 'LASTNAMEMARKER',
            'email' => 'emailmarker@example.com']);
        $code = link_codes::generate((int) $student->id, new consent(consent::VERSION, consent::CATEGORIES, self::NOW - 60));

        // Linking with the code of the profile.
        $this->say('JEDOMI ' . $code);
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['userid' => $student->id], '*', MUST_EXIST);

        // An inbound question answered after a read tool call.
        $this->ai->enqueue_tool_calls([['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'my_courses',
            'arguments' => '{}']]]);
        $this->ai->enqueue_text('ANSWERMARKER one');
        $this->say('QUESTIONMARKER one');

        // An answer Meta refuses.
        $this->client->responses['send_text'] = new cloud_api_exception(500, 131000, 'METAERRORMARKER');
        $this->ai->enqueue_text('ANSWERMARKER two');
        $this->say('QUESTIONMARKER two');
        unset($this->client->responses['send_text']);

        // A notification sent, and one Meta refuses.
        $grade = ['course' => 'COURSEMARKER', 'activity' => 'ACTIVITYMARKER', 'grade' => '99'];
        $this->assertTrue(template_sender::send($link, templates::GRADE_POSTED, $grade));
        $this->client->responses['send_template'] = new cloud_api_exception(400, 132001, 'METAERRORMARKER');
        $this->assertFalse(template_sender::send($link, templates::GRADE_POSTED, $grade));

        // A write confirmed by an administrator on the same chat, whose result Meta refuses.
        $DB->delete_records(whatsapp_link_service::LINKS_TABLE, ['userid' => $student->id]);
        $DB->update_record('user', (object) ['id' => get_admin()->id, 'firstname' => 'FIRSTNAMEMARKER',
            'lastname' => 'LASTNAMEMARKER']);
        $adminid = $this->student(self::WAID, [], (int) get_admin()->id);
        $actionid = self::held_action($adminid, 'create_agent', ['name' => 'AGENTMARKER', 'prompt' => 'PROMPTMARKER',
            'schedule_cron' => '0 8 * * 1']);
        $this->client->responses['send_text'] = new cloud_api_exception(500, 131000, 'METAERRORMARKER');
        $this->press('confirm:' . $actionid);
        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['name' => 'AGENTMARKER']));

        $log = (string) @file_get_contents($logfile);
        // Each flow ran and left its own entry, so the checks below cannot pass on an empty or partial log. Linking
        // writes no log line: the confirmed link proves it ran.
        $this->assertSame(1, (int) $link->confirmed, 'Linking ran');
        $this->assertGreaterThanOrEqual(2, substr_count($log, '[GATELOOP] calling_ai chat=chat#'), 'Both questions ran');
        $this->assertMatchesRegularExpression('/\[GATELOOP\] state_save chat=chat#\w+ iter=0 /', $log, 'The tool call ran');
        $this->assertMatchesRegularExpression('/\[GATELOOP\] text response for chat chat#\w+ at iter 1,/', $log);
        // One for the refused reply, one for the refused result of the confirmation.
        $this->assertGreaterThanOrEqual(2, substr_count($log, 'WhatsApp text not sent | {"http":500,"code":131000}'));
        $this->assertStringContainsString('WhatsApp template not sent | {"template":"grade_posted","chat":"wa#', $log);
        $this->assertStringContainsString('"reason":"meta","http":400,"code":132001', $log);
        $this->assertStringContainsString('WhatsApp: result of a confirmation not sent, held for the next message', $log);
        $markers = [self::WAID, self::BSUID, substr(self::BSUID, 3), 'FIRSTNAMEMARKER', 'LASTNAMEMARKER', 'emailmarker',
            'QUESTIONMARKER', 'ANSWERMARKER', 'METAERRORMARKER', 'COURSEMARKER', 'ACTIVITYMARKER', 'AGENTMARKER',
            'PROMPTMARKER', $code];
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $log);
        }
    }

    /**
     * The real conversation handler is the default one of the chat_processor.
     */
    public function test_the_chat_processor_uses_the_whatsapp_conversation_by_default(): void {
        $this->student();
        $this->ai->enqueue_text('Hola.');

        $this->say('Hola');

        $this->assertCount(1, $this->ai->calls);
    }

    /**
     * A reply held while the window was closed is delivered by the next message of the student, before anything
     * else: that message only opens the window, as the reply_ready template asks, and does not reach the AI.
     */
    public function test_the_next_message_delivers_the_held_reply(): void {
        global $DB;
        $userid = $this->student(self::WAID, ['lastinbound' => self::NOW - DAYSECS]);
        $transport = new whatsapp_transport();
        $transport->send_answer('wa_' . self::BSUID, 'Tiene *2* cursos.');
        $this->assertCount(1, $this->client->calls_to('send_template'));

        $this->say('ok');

        $this->assertSame(['Tiene *2* cursos.'], array_column($this->sent(), 'text'));
        $this->assertSame([], $this->ai->calls);
        $this->assertFalse($DB->record_exists(
            whatsapp_link_service::SESSIONS_TABLE,
            ['chatid' => whatsapp_link_service::HELD_PREFIX . 'wa_' . self::BSUID]
        ));
        $this->assertSame(1, self::usage($userid, 'outservice'));

        $this->ai->enqueue_text('Hola.');
        $this->say('Hola');
        $this->assertCount(1, $this->ai->calls, 'The following message goes to the AI as usual');
    }

    /**
     * Hold replies while the window of the student is closed, as the transport does.
     *
     * @param string[] $texts Texts held, in order.
     */
    private function hold(array $texts): void {
        $transport = new whatsapp_transport();
        foreach ($texts as $text) {
            $transport->send_answer('wa_' . self::BSUID, $text);
        }
    }

    /**
     * Texts still held for the student.
     *
     * @return string[]
     */
    private function held(): array {
        global $DB;
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['bsuid' => self::BSUID], '*', MUST_EXIST);
        return held_replies::peek($link);
    }

    /**
     * When Meta rejects a held reply, the ones delivered before it are removed, and the rejected one and those after
     * it stay held, in order; the message is not routed to the AI. The next message delivers the rest.
     */
    public function test_a_failed_held_reply_keeps_it_and_the_following_ones(): void {
        $this->student(self::WAID, ['lastinbound' => self::NOW - DAYSECS]);
        $this->hold(['One', 'Two', 'Three']);
        $attempts = 0;
        $this->client->responses['send_text'] = function () use (&$attempts): array {
            $attempts++;
            if ($attempts === 2) {
                throw new cloud_api_exception(400, 131047, 'Re-engagement message');
            }
            return ['messages' => [['id' => 'wamid.ok' . $attempts]]];
        };

        $this->say('ok');

        $this->assertSame(['One', 'Two'], array_column($this->sent(), 'text'), 'Delivery stops at the failed reply');
        $this->assertSame(['Two', 'Three'], $this->held());
        $this->assertSame([], $this->ai->calls, 'The message only opened the window');

        unset($this->client->responses['send_text']);
        $this->say('ok');

        $this->assertSame(['One', 'Two', 'Two', 'Three'], array_column($this->sent(), 'text'));
        $this->assertSame([], $this->held());
        $this->assertSame([], $this->ai->calls);
    }

    /**
     * When no held reply can be sent, every one stays held, but the message is not swallowed: it is routed to the AI
     * and answered, so a reply that keeps failing never silences the student. The next message delivers the held ones.
     */
    public function test_when_no_held_reply_is_sent_the_message_is_answered(): void {
        $this->student(self::WAID, ['lastinbound' => self::NOW - DAYSECS]);
        $this->hold(['One', 'Two']);
        $attempts = 0;
        $this->client->responses['send_text'] = function () use (&$attempts): array {
            $attempts++;
            if ($attempts === 1) {
                throw new cloud_api_exception(500, 131000, 'Something went wrong');
            }
            return ['messages' => [['id' => 'wamid.ok' . $attempts]]];
        };
        $this->ai->enqueue_text('Hola.');

        $this->say('Hola');

        $this->assertSame(['One', 'Two'], $this->held());
        $this->assertCount(1, $this->ai->calls, 'The message reached the AI');
        $this->assertSame(['One', 'Hola.'], array_column($this->sent(), 'text'));

        unset($this->client->responses['send_text']);
        $this->say('Hola');

        $this->assertSame(['One', 'Hola.', 'One', 'Two'], array_column($this->sent(), 'text'));
        $this->assertSame([], $this->held());
        $this->assertCount(1, $this->ai->calls);
    }

    /**
     * At the monthly limit the student gets one notice and nothing more costs: the AI is not called, a voice note is
     * not downloaded, and no other message or template is sent that month.
     */
    public function test_at_the_monthly_cap_the_ai_is_not_called(): void {
        global $DB;
        $userid = $this->student();
        manager::set_monthly_cap(2);
        $DB->insert_record(whatsapp_link_service::USAGE_TABLE, (object) ['userid' => $userid,
            'period' => (int) date('Ym', self::NOW), 'inbound' => 0, 'outservice' => 1, 'outtemplate' => 1, 'media' => 0]);

        $this->say('¿Cuántos cursos tengo?');
        $this->say('¿Y mis tareas?');
        $this->deliver(['type' => 'audio', 'audio' => ['id' => '1234567890', 'mime_type' => 'audio/ogg', 'voice' => true]]);
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['userid' => $userid], '*', MUST_EXIST);
        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));

        $this->assertSame([], $this->ai->calls);
        $this->assertSame([], $this->client->calls_to('get_media_url'));
        $this->assertSame([], $this->client->calls_to('send_template'));
        $this->assertSame([get_string('whatsapp_msg_monthly_cap', 'local_jedomi')], array_column($this->sent(), 'text'));
        $this->assertSame(3, self::usage($userid, 'inbound'), 'Messages received are still counted');
        $this->assertSame(3, usage_meter::outgoing($userid), 'Only the notice passed the limit');
    }
}
