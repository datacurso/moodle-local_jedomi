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

namespace local_jedomi\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_jedomi\local\service\feedback_service;
use local_jedomi\local\service\pending_action_service;

/**
 * Tests for the privacy provider of local_jedomi (answer feedback).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Create two users with feedback.
     *
     * @return array{0: \stdClass, 1: \stdClass}
     */
    private function create_users_with_feedback(): array {
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        feedback_service::record((int) $user1->id, 'good', 'sess_1', 'Answer one');
        feedback_service::record((int) $user1->id, 'bad', 'sess_1', 'Answer two');
        feedback_service::record((int) $user2->id, 'good', 'sess_2', 'Answer three');
        return [$user1, $user2];
    }

    /**
     * M10: the feedback table is declared in the metadata.
     * MDL-INT-079: the declaration includes the ratings.
     */
    public function test_metadata_declares_feedback_table(): void {
        $collection = provider::get_metadata(new collection('local_jedomi'));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());

        $this->assertContains('local_jedomi_feedback', $names);
    }

    /**
     * M10: a user's feedback is found in their user context and exported.
     * MDL-INT-079: the export gives the ratings of the user.
     */
    public function test_export_user_feedback(): void {
        $this->resetAfterTest();
        [$user1] = $this->create_users_with_feedback();
        $context = \context_user::instance($user1->id);

        $contextlist = provider::get_contexts_for_userid((int) $user1->id);
        $this->assertSame([(int) $context->id], array_map('intval', $contextlist->get_contextids()));

        provider::export_user_data(new approved_contextlist($user1, 'local_jedomi', [$context->id]));

        $data = writer::with_context($context)->get_data([get_string('privacy_feedback', 'local_jedomi')]);
        $this->assertCount(2, $data->feedback);
        $this->assertSame('Answer one', $data->feedback[0]['messagetext']);
    }

    /**
     * M10: deleting one user's data removes only their feedback.
     * MDL-INT-079: deletion by user removes the ratings of that user only.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        [$user1, $user2] = $this->create_users_with_feedback();
        $context = \context_user::instance($user1->id);

        provider::delete_data_for_user(new approved_contextlist($user1, 'local_jedomi', [$context->id]));

        $this->assertSame(0, $DB->count_records('local_jedomi_feedback', ['userid' => $user1->id]));
        $this->assertSame(1, $DB->count_records('local_jedomi_feedback', ['userid' => $user2->id]));
    }

    /**
     * M10: deleting a user context removes the feedback of that user.
     * MDL-INT-079: deletion by context removes the ratings of the user of that context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest();
        [$user1, $user2] = $this->create_users_with_feedback();

        provider::delete_data_for_all_users_in_context(\context_user::instance($user1->id));
        provider::delete_data_for_all_users_in_context(\context_system::instance());

        $this->assertSame(0, $DB->count_records('local_jedomi_feedback', ['userid' => $user1->id]));
        $this->assertSame(1, $DB->count_records('local_jedomi_feedback', ['userid' => $user2->id]));
    }

    /**
     * M10: the user list of a user context holds that user, and deleting it removes their feedback.
     * MDL-INT-079: deletion by list of users removes the ratings.
     */
    public function test_userlist_and_delete_data_for_users(): void {
        global $DB;
        $this->resetAfterTest();
        [$user1, $user2] = $this->create_users_with_feedback();
        $context = \context_user::instance($user1->id);

        $userlist = new userlist($context, 'local_jedomi');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $user1->id], array_map('intval', $userlist->get_userids()));

        provider::delete_data_for_users(new approved_userlist($context, 'local_jedomi', [$user1->id]));

        $this->assertSame(0, $DB->count_records('local_jedomi_feedback', ['userid' => $user1->id]));
        $this->assertSame(1, $DB->count_records('local_jedomi_feedback', ['userid' => $user2->id]));
    }
    /**
     * Fields declared for an item of the metadata.
     *
     * @param string $name Item name.
     * @return array|null Field names, or null when the item is not declared.
     */
    private function declared_fields(string $name): ?array {
        $collection = provider::get_metadata(new collection('local_jedomi'));
        foreach ($collection->get_collection() as $item) {
            if ($item->get_name() === $name) {
                return array_keys($item->get_privacy_fields());
            }
        }
        return null;
    }

    /**
     * Hold a web chat action that waits for the confirmation of a user.
     *
     * @param int $userid User.
     * @return void
     */
    private function hold_action(int $userid): void {
        $card = pending_action_service::hold($userid, 'send_messages', ['userids' => [2], 'message' => 'Hello']);
        $this->assertNotNull($card, 'Sending messages must wait for confirmation');
    }

    /**
     * MDL-INT-079: the declaration includes the pending actions of the user.
     */
    public function test_metadata_declares_pending_actions(): void {
        $this->assertNotNull($this->declared_fields('local_jedomi_pending_actions'));
        $this->assertContains('userid', $this->declared_fields('local_jedomi_pending_actions'));
    }

    /**
     * M44-S3: the build is standalone, so the locations of the retired Datacurso provider (conversations, speech and
     * files sent through it) are no longer declared and their strings are gone in both languages.
     */
    public function test_metadata_does_not_declare_the_retired_provider_locations(): void {
        global $CFG;
        foreach (['jedomi_ai_service', 'jedomi_speech_service', 'jedomi_file_service'] as $name) {
            $this->assertNull($this->declared_fields($name), "{$name} belongs to the retired provider");
        }
        foreach (['en', 'es'] as $lang) {
            $string = [];
            require($CFG->dirroot . "/local/jedomi/lang/{$lang}/local_jedomi.php");
            $leftover = array_filter(
                array_keys($string),
                static fn(string $key): bool => preg_match('/^privacy:metadata:jedomi_(ai|speech|file)_service/', $key) === 1
            );
            $this->assertSame([], array_values($leftover), "Provider privacy strings left in {$lang}");
        }
    }

    /**
     * The data sent to a custom AI service is declared, without a user or site identifier.
     */
    public function test_metadata_declares_the_custom_ai_service(): void {
        $custom = $this->declared_fields('jedomi_custom_ai_service');
        $this->assertNotNull($custom, 'The data sent to the custom AI service must be declared');
        $this->assertSame(['messages', 'text', 'files', 'filename', 'mimetype', 'question', 'language'], array_values($custom));
        $files = get_string('privacy:metadata:jedomi_custom_ai_service:files', 'local_jedomi');
        $this->assertStringContainsString('page images', $files);
        $this->assertStringContainsString('not anonymised', $files);
        $this->assertStringContainsString(
            'replaced by placeholders',
            get_string('privacy:metadata:jedomi_custom_ai_service:question', 'local_jedomi')
        );
        $this->assertStringNotContainsString('Datacurso', get_string('privacy:metadata:jedomi_custom_ai_service', 'local_jedomi'));
    }

    /**
     * The Datacurso AI services and the shop are declared as external locations, with a pseudonym of the user and the
     * license key and no Moodle user id.
     */
    public function test_metadata_declares_the_datacurso_service_and_the_shop(): void {
        $service = $this->declared_fields('jedomi_datacurso_ai_service');
        $this->assertNotNull($service, 'The data sent to the Datacurso AI services must be declared');
        foreach (
            ['messages', 'text', 'files', 'filename', 'mimetype', 'question', 'language', 'userid', 'siteid', 'siteurl',
            'timezone'] as $field
        ) {
            $this->assertContains($field, $service, $field);
        }
        $this->assertStringContainsString(
            'pseudonym',
            get_string('privacy:metadata:jedomi_datacurso_ai_service:userid', 'local_jedomi')
        );
        $shop = $this->declared_fields('jedomi_datacurso_shop');
        $this->assertSame(['licensekey'], $shop);
        // The locations of the old provider plugin stay gone.
        foreach (['jedomi_ai_service', 'jedomi_speech_service', 'jedomi_file_service'] as $name) {
            $this->assertNull($this->declared_fields($name), $name);
        }
    }

    /**
     * JEDOMI-SEC-007: every string of the privacy declaration exists in English and in Spanish.
     */
    public function test_every_privacy_string_exists_in_both_languages(): void {
        global $CFG;
        $string = [];
        require($CFG->dirroot . '/local/jedomi/lang/es/local_jedomi.php');
        $spanish = $string;

        $keys = [];
        foreach (provider::get_metadata(new collection('local_jedomi'))->get_collection() as $item) {
            $keys[] = $item->get_summary();
            foreach ($item->get_privacy_fields() ?? [] as $key) {
                $keys[] = $key;
            }
        }
        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertTrue(get_string_manager()->string_exists($key, 'local_jedomi'), "Missing English string {$key}");
            $this->assertArrayHasKey($key, $spanish, "Missing Spanish string {$key}");
        }
    }

    /**
     * The PDF files sent to the document service of the custom AI service, when documents are on, are declared.
     */
    public function test_metadata_declares_the_custom_document_service(): void {
        $docservice = $this->declared_fields('jedomi_custom_document_service');
        $this->assertNotNull($docservice, 'The files sent to the document service must be declared');
        $this->assertSame(['files', 'filename'], array_values($docservice));
        $this->assertStringContainsString('PDF', get_string('privacy:metadata:jedomi_custom_document_service', 'local_jedomi'));
        $files = get_string('privacy:metadata:jedomi_custom_document_service:files', 'local_jedomi');
        $this->assertStringContainsString('images', $files);
    }

    /**
     * MDL-INT-079: deleting by user, by list of users and by context removes the ratings and the pending actions of the
     * user and keeps those of the others.
     */
    public function test_every_deletion_removes_ratings_and_pending_actions(): void {
        global $DB;
        $this->resetAfterTest();
        $users = [];
        for ($i = 0; $i < 4; $i++) {
            $users[$i] = $this->getDataGenerator()->create_user();
            feedback_service::record((int) $users[$i]->id, 'good', 'sess', 'Answer');
            $this->hold_action((int) $users[$i]->id);
        }
        $this->assertSame(
            [(int) \context_user::instance($users[0]->id)->id],
            array_map('intval', provider::get_contexts_for_userid((int) $users[0]->id)->get_contextids())
        );

        $context0 = \context_user::instance($users[0]->id);
        provider::delete_data_for_user(new approved_contextlist($users[0], 'local_jedomi', [$context0->id]));
        $context1 = \context_user::instance($users[1]->id);
        provider::delete_data_for_users(new approved_userlist($context1, 'local_jedomi', [$users[1]->id]));
        provider::delete_data_for_all_users_in_context(\context_user::instance($users[2]->id));

        foreach ([0, 1, 2] as $i) {
            $this->assertSame(0, $DB->count_records('local_jedomi_feedback', ['userid' => $users[$i]->id]));
            $this->assertSame(0, $DB->count_records('local_jedomi_pending_actions', ['userid' => $users[$i]->id]));
        }
        $this->assertSame(1, $DB->count_records('local_jedomi_feedback', ['userid' => $users[3]->id]));
        $this->assertSame(1, $DB->count_records('local_jedomi_pending_actions', ['userid' => $users[3]->id]));
    }

    /**
     * Link a user to Telegram and give them a conversation, a message limit record and an agent.
     *
     * @param \stdClass $user User.
     * @param string $chatid Chat id.
     * @return void
     */
    private function create_telegram_and_agent_data(\stdClass $user, string $chatid): void {
        global $DB;
        $now = time();
        $DB->insert_record('local_jedomi_telegram_links', (object) ['userid' => $user->id, 'chatid' => $chatid,
            'username' => 'tg_' . $user->username, 'confirmed' => 1, 'timecreated' => $now, 'lastproactivesent' => 0]);
        $DB->insert_record('local_jedomi_telegram_sessions', (object) ['chatid' => $chatid,
            'messages' => json_encode([['role' => 'user', 'content' => 'My grades please']]), 'usercontext' => null,
            'lastactivity' => $now]);
        $DB->insert_record('local_jedomi_telegram_rate_limit', (object) ['chatid' => $chatid, 'windowstart' => $now,
            'msgcount' => 1, 'blockeduntil' => 0]);
        $DB->insert_record('local_jedomi_agents', (object) ['userid' => $user->id, 'name' => 'Weekly report',
            'prompt' => 'List the students at risk', 'schedule_cron' => '0 8 * * 1', 'context_type' => 'site',
            'enabled' => 1, 'failcount' => 0, 'nextrun' => $now + 3600, 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * MDL-INT-080: the declaration covers the Telegram data, the delivery to Telegram, the agents and their results, the
     * profiler queries and the technical log.
     */
    public function test_metadata_declares_telegram_agents_profiler_and_log(): void {
        $collection = provider::get_metadata(new collection('local_jedomi'));
        $names = array_map(static fn($item) => $item->get_name(), $collection->get_collection());

        $missing = array_values(array_diff([
            'local_jedomi_telegram_links',
            'local_jedomi_telegram_sessions',
            'local_jedomi_telegram_rate_limit',
            'local_jedomi_agents',
            'local_jedomi_agent_cache',
            'local_jedomi_query_log',
        ], $names));
        $this->assertSame([], $missing, 'Personal data tables not declared');
        $external = array_filter($names, static fn(string $name): bool => stripos($name, 'telegram') !== false
            && strpos($name, 'local_jedomi_') !== 0);
        $this->assertNotEmpty($external, 'The delivery of data to Telegram must be declared as an external location');
    }

    /**
     * MDL-INT-080: the export of a user includes their pending actions.
     */
    public function test_export_includes_the_pending_actions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->hold_action((int) $user->id);
        $context = \context_user::instance($user->id);

        $contextlist = provider::get_contexts_for_userid((int) $user->id);
        $this->assertContains((int) $context->id, array_map('intval', $contextlist->get_contextids()));
        provider::export_user_data(new approved_contextlist($user, 'local_jedomi', $contextlist->get_contextids()));

        $this->assertTrue(writer::with_context($context)->has_any_data(), 'The pending actions of the user are exported');
    }

    /**
     * MDL-INT-080: the export of a user includes their Telegram data and their agents.
     */
    public function test_export_includes_telegram_and_agent_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->create_telegram_and_agent_data($user, '880000001');

        $contextlist = provider::get_contexts_for_userid((int) $user->id);
        $this->assertNotEmpty($contextlist->get_contextids(), 'A user with Telegram data and agents has data to export');
        provider::export_user_data(new approved_contextlist($user, 'local_jedomi', $contextlist->get_contextids()));

        $writer = writer::with_context(\context_user::instance($user->id));
        $this->assertTrue($writer->has_any_data(), 'The Telegram data and the agents are exported');
        $this->assertNotEmpty($writer->get_data([get_string('privacy_telegram', 'local_jedomi')]), 'Telegram data exported');
        $this->assertNotEmpty($writer->get_data([get_string('privacy_agents', 'local_jedomi')]), 'Agents exported');
    }

    /**
     * MDL-INT-080: deleting the data of a user removes their Telegram link, conversation and limit records and their
     * agents, and keeps those of other users.
     */
    public function test_delete_removes_telegram_and_agent_data(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->create_telegram_and_agent_data($user, '880000002');
        $this->create_telegram_and_agent_data($other, '880000003');
        $context = \context_user::instance($user->id);

        provider::delete_data_for_user(new approved_contextlist($user, 'local_jedomi', [$context->id]));

        $this->assertSame([
            'links' => 0, 'sessions' => 0, 'limits' => 0, 'agents' => 0,
        ], [
            'links' => $DB->count_records('local_jedomi_telegram_links', ['userid' => $user->id]),
            'sessions' => $DB->count_records('local_jedomi_telegram_sessions', ['chatid' => '880000002']),
            'limits' => $DB->count_records('local_jedomi_telegram_rate_limit', ['chatid' => '880000002']),
            'agents' => $DB->count_records('local_jedomi_agents', ['userid' => $user->id]),
        ]);
        $this->assertSame(1, $DB->count_records('local_jedomi_agents', ['userid' => $other->id]));
    }

    /**
     * Store a row of the agent preview cache (agentid 0) for a user, as the preview does.
     *
     * @param int $userid User the preview ran for.
     * @param string $answer Answer of the preview.
     * @param int $timecreated When it was stored.
     * @return int Row id.
     */
    private function create_preview_cache(int $userid, string $answer, int $timecreated = 0): int {
        global $DB;
        return (int) $DB->insert_record('local_jedomi_agent_cache', (object) [
            'agentid' => 0,
            'context_hash' => sha1($userid . $answer),
            'result_json' => json_encode(['userid' => $userid, 'answer' => $answer, 'profiler' => [],
                'conversation' => [], 'anonymizer' => ['[person_1]' => 'Ximena']]),
            'plan_json' => json_encode([['tool' => 'execute_sql', 'arguments' => '{"query":"SELECT 1"}']]),
            'timecreated' => $timecreated ?: time(),
        ]);
    }

    /**
     * JEDOMI404-SEC-012: the agent previews of a user (cache rows with agentid 0, the owner inside the JSON) are found,
     * exported with their plan and deleted like the rest of their data; those of other users and the results of real
     * agents are kept. The plan of the results of real agents is exported too.
     */
    public function test_agent_previews_are_found_exported_and_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $mine = $this->create_preview_cache((int) $user->id, 'Answer about Ximena for the user');
        $theirs = $this->create_preview_cache((int) $other->id, 'Answer for another user');
        $context = \context_user::instance($user->id);

        $this->assertSame([(int) $context->id], array_map('intval', provider::get_contexts_for_userid((int) $user->id)
            ->get_contextids()), 'A user with only an agent preview has data');
        $userlist = new userlist($context, 'local_jedomi');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $user->id], array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($user, 'local_jedomi', [$context->id]));
        $exported = writer::with_context($context)->get_data([get_string('privacy_agent_previews', 'local_jedomi')]);
        $this->assertNotEmpty($exported, 'The previews are exported');
        $json = json_encode($exported);
        $this->assertStringContainsString('Answer about Ximena for the user', $json);
        $this->assertStringContainsString('execute_sql', $json, 'The plan is exported');
        $this->assertStringNotContainsString('Answer for another user', $json);

        provider::delete_data_for_user(new approved_contextlist($user, 'local_jedomi', [$context->id]));
        $this->assertFalse($DB->record_exists('local_jedomi_agent_cache', ['id' => $mine]));
        $this->assertTrue($DB->record_exists('local_jedomi_agent_cache', ['id' => $theirs]));

        $this->create_preview_cache((int) $user->id, 'Second preview');
        provider::delete_data_for_users(new approved_userlist($context, 'local_jedomi', [(int) $user->id]));
        $this->assertSame(1, $DB->count_records('local_jedomi_agent_cache', ['agentid' => 0]));

        $this->create_preview_cache((int) $user->id, 'Third preview');
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(1, $DB->count_records('local_jedomi_agent_cache', ['agentid' => 0]));
        $this->assertTrue($DB->record_exists('local_jedomi_agent_cache', ['id' => $theirs]));
    }

    /**
     * JEDOMI404-SEC-012: the export of an agent result includes the plan of tools it kept.
     */
    public function test_export_of_agent_results_includes_their_plan(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->create_telegram_and_agent_data($user, '880000009');
        $agentid = (int) $DB->get_field('local_jedomi_agents', 'id', ['userid' => $user->id]);
        $DB->insert_record('local_jedomi_agent_cache', (object) ['agentid' => $agentid, 'context_hash' => 'h',
            'result_json' => '{"answer":"Done"}', 'plan_json' => '[{"tool":"list_courses_planned"}]', 'timecreated' => time()]);
        $context = \context_user::instance($user->id);

        provider::export_user_data(new approved_contextlist($user, 'local_jedomi', [$context->id]));

        $agents = writer::with_context($context)->get_data([get_string('privacy_agents', 'local_jedomi')]);
        $this->assertStringContainsString('list_courses_planned', json_encode($agents));
    }

    /**
     * MDL-INT-109: the privacy declaration includes the technical log with the data it keeps (pseudonyms of users and
     * Telegram chats, and IP addresses of security failures), its retention and its deletion; the log keeps pseudonyms,
     * never the ids.
     *
     * @return void
     */
    public function test_metadata_declares_the_technical_log(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        $this->resetAfterTest();

        $items = provider::get_metadata(new collection('local_jedomi'))->get_collection();
        $logs = array_values(array_filter($items, static fn($item): bool =>
            $item->get_name() === \local_jedomi\privacy\technical_log::NAME));
        $this->assertCount(1, $logs, 'The technical log is declared');
        $log = $logs[0];
        $this->assertSame(['user', 'chat', 'ipaddress'], array_keys($log->get_privacy_fields()));
        $summary = get_string($log->get_summary(), 'local_jedomi');
        foreach (['jedomi.log', 'pseudonyms', '5 MB', '30 MB', 'oldest entries are deleted', 'delete the files'] as $fact) {
            $this->assertStringContainsString($fact, $summary, 'The summary tells what is kept, how long and how it is deleted');
        }
        foreach ($log->get_privacy_fields() as $identifier) {
            $this->assertNotEmpty(get_string($identifier, 'local_jedomi'));
        }

        // The log keeps a pseudonym: stable, different per kind of identifier, without the id itself.
        $chat = \local_jedomi_log_pseudonym('chat', '880000777');
        $this->assertSame($chat, \local_jedomi_log_pseudonym('chat', '880000777'));
        $this->assertStringNotContainsString('880000777', $chat);
        $this->assertNotSame(substr($chat, 5), substr(\local_jedomi_log_pseudonym('user', '880000777'), 5));
        $this->assertMatchesRegularExpression('/^chat#[0-9a-f]{12}$/', $chat);

        // The key is random per site: another key gives another pseudonym.
        set_config('log_key', str_repeat('a', 64), 'local_jedomi');
        $this->assertNotSame($chat, \local_jedomi_log_pseudonym('chat', '880000777'));
    }

    /**
     * Decision 7: the export includes the last use of the link and the PIN state, never the PIN hash; the deletion removes
     * them with the link.
     */
    public function test_export_and_delete_cover_the_link_use_and_the_pin(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->create_telegram_and_agent_data($user, '880000010');
        $lastused = time() - 60;
        $DB->set_field('local_jedomi_telegram_links', 'lastused', $lastused, ['userid' => $user->id]);
        \local_jedomi\local\service\telegram_pin_service::set_pin((int) $user->id, '135790');
        \local_jedomi\local\service\telegram_pin_service::verify((int) $user->id, '000000');
        $hash = (string) $DB->get_field('local_jedomi_telegram_links', 'pinhash', ['userid' => $user->id]);
        $context = \context_user::instance($user->id);

        provider::export_user_data(new approved_contextlist($user, 'local_jedomi', [$context->id]));
        $chat = writer::with_context($context)->get_data([get_string('privacy_telegram', 'local_jedomi')])->chats[0];
        $this->assertSame(\core_privacy\local\request\transform::datetime($lastused), $chat['lastused']);
        $this->assertSame(\core_privacy\local\request\transform::yesno(true), $chat['pinset']);
        $this->assertSame(1, $chat['pinfailures']);
        $this->assertStringNotContainsString($hash, json_encode($chat));

        $names = array_map(static fn($item) => $item->get_name(), provider::get_metadata(new collection('local_jedomi'))
            ->get_collection());
        $links = provider::get_metadata(new collection('local_jedomi'))->get_collection()[array_search(
            'local_jedomi_telegram_links',
            $names
        )]->get_privacy_fields();
        foreach (['lastused', 'pinhash', 'pinfailures', 'pinlockeduntil', 'pinverifiedat'] as $field) {
            $this->assertArrayHasKey($field, $links, $field);
        }

        provider::delete_data_for_user(new approved_contextlist($user, 'local_jedomi', [$context->id]));
        $this->assertFalse($DB->record_exists('local_jedomi_telegram_links', ['userid' => $user->id]));
    }

    /**
     * JEDOMI404-SEC-015: the accepted version of the privacy notice is declared and exported as a user preference.
     *
     * @return void
     */
    public function test_privacy_notice_preference_is_declared_and_exported(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $names = [];
        foreach (provider::get_metadata(new collection('local_jedomi'))->get_collection() as $item) {
            $names[] = $item->get_name();
        }
        $this->assertContains('local_jedomi_privacy_accepted', $names);

        $version = \local_jedomi\local\service\privacy_notice_service::accept((int) $user->id);
        provider::export_user_preferences((int) $user->id);

        $preferences = writer::with_context(\context_system::instance())->get_user_preferences('local_jedomi');
        $this->assertSame($version, $preferences->local_jedomi_privacy_accepted->value);
        $this->assertSame(
            get_string('privacy:metadata:preference:local_jedomi_privacy_accepted', 'local_jedomi'),
            $preferences->local_jedomi_privacy_accepted->description
        );
    }
}
