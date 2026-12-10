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

/**
 * Tests for the upgrade helper that removes the companion API prohibit left by older versions.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_jedomi_remove_companion_api_prohibits
 * @covers     ::local_jedomi_upgrade_ai_service
 * @covers     ::local_jedomi_upgrade_telegram_webhook
 * @covers     ::local_jedomi_upgrade_agent_write_approvals
 * @covers     ::local_jedomi_upgrade_custom_service_url
 * @covers     ::local_jedomi_upgrade_custom_feature_switches
 * @covers     ::local_jedomi_upgrade_agentwrites_email_default
 * @covers     ::local_jedomi_upgrade_encrypt_secrets
 * @covers     ::local_jedomi_upgrade_enabled_flag
 * @covers     ::local_jedomi_upgrade_legacy_model_settings
 * @covers     ::local_jedomi_upgrade_reset_unlisted_model
 * @covers     ::local_jedomi_upgrade_media_defaults
 * @covers     ::local_jedomi_upgrade_voice_defaults
 * @covers     ::local_jedomi_upgrade_force_custom_service
 * @covers     ::local_jedomi_upgrade_hidden_roles_to_capability
 * @covers     ::local_jedomi_hide_roles_from_chat
 */
final class upgradelib_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/local/jedomi/db/upgradelib.php');
        $this->resetAfterTest();
    }

    /**
     * Permission of a role for the companion capability at system context, or null when it has none.
     *
     * @param int $roleid Role id.
     * @return int|null
     */
    private function companion_permission(int $roleid): ?int {
        global $DB;
        $permission = $DB->get_field('role_capabilities', 'permission', [
            'roleid' => $roleid,
            'capability' => 'local/jedomi:companion_api',
            'contextid' => \context_system::instance()->id,
        ]);
        return $permission === false ? null : (int) $permission;
    }

    /**
     * MDL-INT-075 / MDL-INT-086: the update removes the prohibits of the companion permission of previous versions and keeps the
     * changes of the administrator.
     * The prohibit left on the authenticated user role is removed, so a manager holds the capability again, while an
     * allow set by an administrator on another role is kept.
     */
    public function test_prohibit_is_removed_and_administrator_values_are_kept(): void {
        global $DB;
        $systemcontext = \context_system::instance();
        $userroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'user']);
        $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $teacherroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $managerroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);

        // State left by the older defaults, plus values set by an administrator.
        assign_capability('local/jedomi:companion_api', CAP_PROHIBIT, $userroleid, $systemcontext->id, true);
        assign_capability('local/jedomi:companion_api', CAP_ALLOW, $studentroleid, $systemcontext->id, true);
        assign_capability('local/jedomi:companion_api', CAP_PREVENT, $teacherroleid, $systemcontext->id, true);
        $manager = $this->getDataGenerator()->create_user();
        role_assign($managerroleid, $manager->id, $systemcontext);
        $this->assertFalse(has_capability('local/jedomi:companion_api', $systemcontext, $manager));

        $this->assertSame(1, local_jedomi_remove_companion_api_prohibits());

        $this->assertNull($this->companion_permission($userroleid));
        $this->assertSame(CAP_ALLOW, $this->companion_permission($studentroleid));
        $this->assertSame(CAP_PREVENT, $this->companion_permission($teacherroleid));
        $this->assertSame(CAP_ALLOW, $this->companion_permission($managerroleid));
        $this->assertTrue(has_capability('local/jedomi:companion_api', $systemcontext, $manager));

        // Running it again changes nothing.
        $this->assertSame(0, local_jedomi_remove_companion_api_prohibits());
    }

    /**
     * MDL-INT-086: a prohibit set by the administrator on another role is kept.
     * A prohibit on a role whose archetype is not one of the old defaults (for example a manager role) is kept.
     */
    public function test_prohibit_on_other_archetypes_is_kept(): void {
        global $DB;
        $systemcontext = \context_system::instance();
        $customroleid = create_role('Custom manager', 'custommanager', '', 'manager');
        assign_capability('local/jedomi:companion_api', CAP_PROHIBIT, $customroleid, $systemcontext->id, true);

        local_jedomi_remove_companion_api_prohibits();

        $this->assertSame(CAP_PROHIBIT, $this->companion_permission($customroleid));
    }

    /**
     * The retired "none" service, a missing choice or an unknown value become the Datacurso service; the custom
     * service is kept.
     *
     * @return void
     */
    public function test_ai_service_without_a_valid_choice_becomes_datacurso(): void {
        $cases = ['none' => 'datacurso', 'other' => 'datacurso', 'datacurso' => 'datacurso', 'custom' => 'custom'];
        foreach ($cases as $saved => $expected) {
            set_config('ai_service', $saved, 'local_jedomi');
            local_jedomi_upgrade_ai_service();
            $this->assertSame($expected, get_config('local_jedomi', 'ai_service'), $saved);
        }
        unset_config('ai_service', 'local_jedomi');
        local_jedomi_upgrade_ai_service();
        $this->assertSame('datacurso', get_config('local_jedomi', 'ai_service'));
    }

    /**
     * Verification record as 1.6.1 stored it: a keyed fingerprint of the address without a trailing /v1 and the key.
     *
     * @param string $legacyurl Address as 1.6.1 fingerprinted it, without a trailing /v1.
     * @param string $key Key.
     * @param int $time Moment of the verification.
     * @return void
     */
    private function remember_legacy_verification(string $legacyurl, string $key, int $time): void {
        $secret = (string) get_config('local_jedomi', 'custom_verify_secret');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(32));
            set_config('custom_verify_secret', $secret, 'local_jedomi');
        }
        $hash = hash_hmac('sha256', $legacyurl . "\n" . $key, $secret);
        set_config('custom_verified', json_encode(['hash' => $hash, 'time' => $time]), 'local_jedomi');
    }

    /**
     * Time of the stored verification, or null when there is none.
     *
     * @return int|null
     */
    private function verification_time(): ?int {
        $record = json_decode((string) get_config('local_jedomi', 'custom_verified'), true);
        return is_array($record) ? (int) $record['time'] : null;
    }

    /**
     * A saved service URL keeps calling the same address after the upgrade: 1.6.1 used it without its trailing /v1 and
     * added /v1 to every route, so /v1 is saved back. A verified saved address and key stay verified, with the
     * time of their verification.
     *
     * @dataProvider custom_service_url_provider
     * @param string $saved Address as an older version saved it.
     * @param string $verifiedas Address as 1.6.1 fingerprinted it.
     * @param string $key Saved key; empty for none.
     * @param string $expected Address saved by the upgrade.
     * @return void
     */
    public function test_custom_service_url_keeps_its_address_and_verification(
        string $saved,
        string $verifiedas,
        string $key,
        string $expected
    ): void {
        set_config('custom_gateway_url', $saved, 'local_jedomi');
        set_config('custom_api_key', $key, 'local_jedomi');
        $this->remember_legacy_verification($verifiedas, $key, 1700000000);

        local_jedomi_upgrade_custom_service_url();

        $this->assertSame($expected, get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame($expected . '/models', \local_jedomi\ai\custom_endpoint::url(
            \local_jedomi\ai\ai_service::get_custom_url(),
            '/models'
        ));
        $this->assertTrue(\local_jedomi\ai\ai_service::is_verified($expected, $key));
        $this->assertSame(1700000000, $this->verification_time());
    }

    /**
     * Addresses as older versions saved them, as 1.6.1 fingerprinted them, and as the upgrade saves them.
     *
     * @return array
     */
    public static function custom_service_url_provider(): array {
        return [
            'host' => ['https://api.openai.com', 'https://api.openai.com', 'sk-saved', 'https://api.openai.com/v1'],
            'local host' => ['http://localhost:11434', 'http://localhost:11434', 'sk-saved', 'http://localhost:11434/v1'],
            'path without v1' => [
                'https://api.groq.com/openai',
                'https://api.groq.com/openai',
                'sk-saved',
                'https://api.groq.com/openai/v1',
            ],
            'trailing v1' => ['https://api.openai.com/v1/', 'https://api.openai.com', 'sk-saved', 'https://api.openai.com/v1'],
            'trailing upper case V1' => [
                'https://api.openai.com/V1',
                'https://api.openai.com',
                'sk-saved',
                'https://api.openai.com/v1',
            ],
            'empty key' => ['http://localhost:11434', 'http://localhost:11434', '', 'http://localhost:11434/v1'],
        ];
    }

    /**
     * A verification of an address and key that were not saved is dropped, since its address may now mean another
     * root of the API.
     *
     * @return void
     */
    public function test_custom_service_url_drops_a_verification_that_was_not_saved(): void {
        set_config('custom_gateway_url', 'https://api.openai.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-saved', 'local_jedomi');
        $this->remember_legacy_verification('https://other.example.com/openai', 'sk-other', 1700000000);

        local_jedomi_upgrade_custom_service_url();

        $this->assertSame('https://api.openai.com/v1', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertFalse(get_config('local_jedomi', 'custom_verified'));
        $this->assertFalse(\local_jedomi\ai\ai_service::is_verified('https://other.example.com/openai', 'sk-other'));
    }

    /**
     * Without a saved address, a 1.6.1 verification of a path (checked against that path plus /v1) is dropped, so
     * the same path, which now means the path without /v1, is not taken as verified.
     *
     * @return void
     */
    public function test_custom_service_url_without_a_saved_address_drops_the_verification(): void {
        $this->remember_legacy_verification('https://h.example.com/openai', 'sk-other', 1700000000);

        local_jedomi_upgrade_custom_service_url();

        $this->assertFalse(get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertFalse(get_config('local_jedomi', 'custom_verified'));
        $this->assertFalse(\local_jedomi\ai\ai_service::is_verified('https://h.example.com/openai', 'sk-other'));
    }

    /**
     * A saved address that was never verified gets its /v1 back and stays unverified.
     *
     * @return void
     */
    public function test_custom_service_url_saved_but_not_verified(): void {
        set_config('custom_gateway_url', 'https://api.groq.com/openai', 'local_jedomi');
        set_config('custom_api_key', 'sk-saved', 'local_jedomi');

        local_jedomi_upgrade_custom_service_url();

        $this->assertSame('https://api.groq.com/openai/v1', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertFalse(get_config('local_jedomi', 'custom_verified'));
        $this->assertFalse(\local_jedomi\ai\ai_service::is_verified('https://api.groq.com/openai/v1', 'sk-saved'));
    }

    /**
     * A verification that already matches the new fingerprint of the saved address and key is kept as it is.
     *
     * @return void
     */
    public function test_custom_service_url_keeps_a_verification_of_the_new_address(): void {
        set_config('custom_gateway_url', 'https://api.openai.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-saved', 'local_jedomi');
        \local_jedomi\ai\ai_service::remember_verified('https://api.openai.com/v1', 'sk-saved', 1600000000);

        local_jedomi_upgrade_custom_service_url();

        $this->assertSame('https://api.openai.com/v1', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertTrue(\local_jedomi\ai\ai_service::is_verified('https://api.openai.com/v1', 'sk-saved'));
        $this->assertSame(1600000000, $this->verification_time());
    }

    /**
     * The upgrade runs once: an address saved with the 1.6.2 rule afterwards, such as the DeepInfra one, and its
     * verification are never changed by running it again.
     *
     * @return void
     */
    public function test_custom_service_url_runs_only_once(): void {
        set_config('custom_gateway_url', 'https://api.openai.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-saved', 'local_jedomi');
        local_jedomi_upgrade_custom_service_url();

        set_config('custom_gateway_url', 'https://api.deepinfra.com/v1/openai', 'local_jedomi');
        \local_jedomi\ai\ai_service::remember_verified('https://api.deepinfra.com/v1/openai', 'sk-saved', 1600000000);
        local_jedomi_upgrade_custom_service_url();
        local_jedomi_upgrade_custom_service_url();

        $this->assertSame('https://api.deepinfra.com/v1/openai', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertTrue(\local_jedomi\ai\ai_service::is_verified('https://api.deepinfra.com/v1/openai', 'sk-saved'));
        $this->assertSame(1600000000, $this->verification_time());
    }

    /**
     * Telegram client that records its requests and answers them with the given result.
     *
     * @param bool $ok Whether Telegram accepts the requests.
     * @return \local_jedomi\telegram\api_client
     */
    private function telegram_client(bool $ok): \local_jedomi\telegram\api_client {
        return new class ($ok) extends \local_jedomi\telegram\api_client {
            /** @var array Requests made, as [method, params]. */
            public array $requests = [];
            /** @var bool Whether Telegram accepts the requests. */
            private bool $ok;

            /**
             * Store the canned answer.
             *
             * @param bool $ok Whether Telegram accepts the requests.
             */
            public function __construct(bool $ok) {
                parent::__construct('123:abc');
                $this->ok = $ok;
            }

            #[\Override]
            protected function post(string $method, array $params): ?array {
                $this->requests[] = [$method, $params];
                return $this->ok ? ['ok' => true, 'result' => true] : null;
            }
        };
    }

    /**
     * JEDOMI-SEC-004 / RES-001: with a bot token the update registers the webhook with a new secret as secret_token and
     * an address without secret by calling setWebhook alone (never deleteWebhook first), with a short total timeout,
     * and stores the new secret once Telegram accepted it; no warning is left and nothing is printed.
     */
    public function test_telegram_webhook_is_registered_again_with_a_new_secret(): void {
        \local_jedomi\telegram\manager::set_bot_token('123:abc');
        $oldsecret = \local_jedomi\telegram\manager::get_webhook_secret();
        $client = $this->telegram_client(true);

        $this->assertTrue(local_jedomi_upgrade_telegram_webhook($client));

        $newsecret = \local_jedomi\telegram\manager::get_webhook_secret();
        $this->assertNotSame($oldsecret, $newsecret);
        $this->assertSame([['setWebhook', [
            'url' => \local_jedomi\telegram\manager::get_webhook_url(),
            'secret_token' => $newsecret,
        ]]], $client->requests);
        $this->assertSame(10, $client->curl_options()['CURLOPT_TIMEOUT']);
        $this->assertSame(5, $client->curl_options()['CURLOPT_CONNECTTIMEOUT']);
        $this->assertFalse(\local_jedomi\telegram\manager::needs_webhook_registration());
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(\local_jedomi\task\register_telegram_webhook::class));
        $this->expectOutputString('');
    }

    /**
     * JEDOMI-SEC-004 / RES-001: when Telegram cannot be reached the update still finishes: the webhook is never
     * deleted, the stored secret stays (and is refused while the warning is shown), a retry task is queued, a line is
     * printed in the upgrade output, and saving the bot token again registers a new secret.
     */
    public function test_failed_telegram_registration_leaves_a_warning_and_queues_a_retry(): void {
        \local_jedomi\telegram\manager::set_bot_token('123:abc');
        $oldsecret = \local_jedomi\telegram\manager::get_webhook_secret();
        $client = $this->telegram_client(false);

        $this->expectOutputRegex('/Telegram webhook could not be registered/');
        $this->assertFalse(local_jedomi_upgrade_telegram_webhook($client));

        $this->assertSame(['setWebhook'], array_column($client->requests, 0));
        $this->assertSame($oldsecret, \local_jedomi\telegram\manager::get_webhook_secret());
        $this->assertFalse(\local_jedomi\telegram\manager::is_valid_webhook_request(
            ['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => $oldsecret]
        ));
        $this->assertTrue(\local_jedomi\telegram\manager::needs_webhook_registration());
        $this->assertTrue(\local_jedomi\local\service\admin_settings_service::get_telegram_settings()['needs_registration']);
        $tasks = \core\task\manager::get_adhoc_tasks(\local_jedomi\task\register_telegram_webhook::class);
        $this->assertCount(1, $tasks);
        $this->assertSame(
            \local_jedomi\task\register_telegram_webhook::ATTEMPTS,
            reset($tasks)->get_attempts_available()
        );

        $saved = \local_jedomi\local\service\admin_settings_service::verify_and_save_telegram_token(
            '123:abc',
            new class ('123:abc') extends \local_jedomi\telegram\api_client {
                #[\Override]
                protected function post(string $method, array $params): ?array {
                    return ['ok' => true, 'result' => ['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi']];
                }
            }
        );

        $this->assertTrue($saved);
        $this->assertFalse(\local_jedomi\telegram\manager::needs_webhook_registration());
        $this->assertNotSame($oldsecret, \local_jedomi\telegram\manager::get_webhook_secret());
    }

    /**
     * JEDOMI-SEC-004: without a bot token the secret is rotated, nothing is sent to Telegram and no warning is shown.
     */
    public function test_telegram_without_token_only_rotates_the_secret(): void {
        $oldsecret = \local_jedomi\telegram\manager::get_webhook_secret();
        $client = $this->telegram_client(true);

        $this->assertTrue(local_jedomi_upgrade_telegram_webhook($client));

        $this->assertNotSame($oldsecret, \local_jedomi\telegram\manager::get_webhook_secret());
        $this->assertSame([], $client->requests);
        $this->assertFalse(\local_jedomi\telegram\manager::needs_webhook_registration());
    }

    /**
     * JEDOMI-SEC-001: after the upgrade every existing agent has no approved writes, so all its writes wait for its
     * creator, and actions held by agents can name their agent.
     */
    public function test_existing_agents_have_no_approved_writes_after_the_upgrade(): void {
        global $DB;
        $dbman = $DB->get_manager();
        $id = (int) $DB->insert_record('local_jedomi_agents', (object) ['userid' => 2, 'prompt' => 'Old agent',
            'schedule_cron' => '0 8 * * *', 'timecreated' => time(), 'timemodified' => time(),
            'approvedwrites' => json_encode(['core_message_send_instant_messages'])]);

        local_jedomi_upgrade_agent_write_approvals();

        $this->assertTrue($dbman->field_exists('local_jedomi_agents', 'approvedwrites'));
        $this->assertTrue($dbman->field_exists('local_jedomi_pending_actions', 'agentid'));
        $agent = \local_jedomi\agent\agent_manager::get_agent($id);
        $this->assertSame([], \local_jedomi\agent\agent_manager::approved_writes($agent));
    }

    /**
     * The switches of the custom service (1.6.3) start on for each feature whose model was saved, so a configured site
     * keeps every feature it had; the documents start off, and the custom max tokens, AI request timeout and web row
     * limit get their defaults when they are not saved.
     *
     * @return void
     */
    public function test_custom_feature_switches_follow_the_saved_models(): void {
        set_config('custom_vision_model', 'vl', 'local_jedomi');
        set_config('custom_audio_model', '', 'local_jedomi');
        set_config('custom_speech_model', 'tts', 'local_jedomi');
        set_config('custom_speech_voice', 'alloy', 'local_jedomi');
        set_config('custom_max_tokens', '', 'local_jedomi');

        local_jedomi_upgrade_custom_feature_switches();

        $this->assertSame('1', get_config('local_jedomi', 'custom_files_enabled'));
        $this->assertSame('0', get_config('local_jedomi', 'custom_audio_enabled'));
        $this->assertSame('1', get_config('local_jedomi', 'custom_voice_enabled'));
        $this->assertSame('0', get_config('local_jedomi', 'custom_documents_enabled'));
        $this->assertSame('16384', get_config('local_jedomi', 'custom_max_tokens'));
        $this->assertSame('180', get_config('local_jedomi', 'ai_timeout'));
        $this->assertSame('100', get_config('local_jedomi', 'sql_row_limit_web'));
        // The Datacurso switches are never touched.
        $this->assertFalse(get_config('local_jedomi', 'audio_enabled'));
    }

    /**
     * Empty custom max tokens start on the default that fits the context window of the saved chat model: half the
     * window when it is known (typed, or detected on the last verification), so the answer never takes the whole window.
     *
     * @return void
     */
    public function test_custom_max_tokens_default_fits_the_known_window(): void {
        set_config('custom_model', 'gemma', 'local_jedomi');
        set_config('custom_context_lengths', json_encode(['gemma' => 16384, 'other' => 4096]), 'local_jedomi');
        set_config('custom_max_tokens', '', 'local_jedomi');

        local_jedomi_upgrade_custom_feature_switches();

        $this->assertSame('8192', get_config('local_jedomi', 'custom_max_tokens'));

        // A typed window wins over the detected one.
        set_config('custom_context_window', '4096', 'local_jedomi');
        set_config('custom_max_tokens', '', 'local_jedomi');

        local_jedomi_upgrade_custom_feature_switches();

        $this->assertSame('2048', get_config('local_jedomi', 'custom_max_tokens'));
    }

    /**
     * A voice model without a voice was off before, so its switch starts off; values already saved are kept and the
     * step can run again.
     *
     * @return void
     */
    public function test_custom_feature_switches_keep_saved_values(): void {
        set_config('custom_speech_model', 'tts', 'local_jedomi');
        set_config('custom_vision_model', 'vl', 'local_jedomi');
        set_config('custom_files_enabled', '0', 'local_jedomi');
        set_config('custom_max_tokens', '2048', 'local_jedomi');
        set_config('ai_timeout', '90', 'local_jedomi');
        set_config('sql_row_limit_web', '300', 'local_jedomi');

        local_jedomi_upgrade_custom_feature_switches();
        local_jedomi_upgrade_custom_feature_switches();

        $this->assertSame('0', get_config('local_jedomi', 'custom_voice_enabled'));
        $this->assertSame('0', get_config('local_jedomi', 'custom_files_enabled'));
        $this->assertSame('2048', get_config('local_jedomi', 'custom_max_tokens'));
        $this->assertSame('90', get_config('local_jedomi', 'ai_timeout'));
        $this->assertSame('300', get_config('local_jedomi', 'sql_row_limit_web'));
    }

    /**
     * The 2026111800 step of the upgrade sets the switches of the custom service.
     *
     * @return void
     */
    public function test_upgrade_step_sets_the_custom_switches(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        set_config('version', 2026111700, 'local_jedomi');
        set_config('custom_audio_model', 'whisper', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111700));

        $this->assertSame('1', get_config('local_jedomi', 'custom_audio_enabled'));
        $this->assertSame('0', get_config('local_jedomi', 'custom_files_enabled'));
    }

    /**
     * Decision 7: the 2026111902 step adds the last use and the PIN fields to the Telegram links.
     *
     * @return void
     */
    public function test_upgrade_step_adds_the_link_security_fields(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('local_jedomi_telegram_links');
        $fields = ['lastused', 'pinhash', 'pinfailures', 'pinlockeduntil', 'pinverifiedat'];
        foreach ($fields as $name) {
            $dbman->drop_field($table, new \xmldb_field($name));
        }
        set_config('version', 2026111901, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111901));

        foreach ($fields as $name) {
            $this->assertTrue($dbman->field_exists('local_jedomi_telegram_links', $name), $name);
        }
    }

    /**
     * RES-001, REL-002: the 2026111902 step sets the last use of the existing links to the time of the upgrade, so a
     * link created long before is not expired nor removed by the cleanup.
     *
     * @return void
     */
    public function test_upgrade_step_keeps_old_links_alive(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('local_jedomi_telegram_links');
        foreach (['lastused', 'pinhash', 'pinfailures', 'pinlockeduntil', 'pinverifiedat'] as $name) {
            $dbman->drop_field($table, new \xmldb_field($name));
        }
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_jedomi_telegram_links', (object) ['userid' => $user->id, 'chatid' => '784200001',
            'username' => 'linked', 'confirmed' => 1, 'timecreated' => time() - 60 * DAYSECS, 'lastproactivesent' => 0]);
        set_config('version', 2026111901, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111901));

        $link = $DB->get_record('local_jedomi_telegram_links', ['userid' => $user->id]);
        $this->assertGreaterThanOrEqual(time() - 5, (int) $link->lastused);
        $this->assertFalse(\local_jedomi\local\service\telegram_link_service::is_expired($link));
        $this->assertSame(0, \local_jedomi\local\service\telegram_link_service::unlink_expired());
        $this->assertTrue($DB->record_exists('local_jedomi_telegram_links', ['userid' => $user->id]));
    }
    /**
     * REL-005: the summary of the writes of an agent run is not sent by email by default, on a new site and after the
     * upgrade; the other outputs of the site default are kept, and so are the preferences of the users.
     *
     * @return void
     */
    public function test_agent_run_summary_is_not_emailed_by_default(): void {
        global $CFG;
        $messageproviders = [];
        include($CFG->dirroot . '/local/jedomi/db/messages.php');
        $this->assertSame(MESSAGE_PERMITTED, $messageproviders['agentwrites']['defaults']['email']);
        $this->assertSame(
            MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED,
            $messageproviders['agentwrites']['defaults']['popup']
        );

        $name = 'message_provider_local_jedomi_agentwrites_enabled';
        $user = $this->getDataGenerator()->create_user();
        set_user_preference($name, 'email', $user);
        set_config($name, 'email,popup', 'message');

        local_jedomi_upgrade_agentwrites_email_default();

        $this->assertSame('popup', get_config('message', $name));
        $this->assertSame('email', get_user_preferences($name, null, $user));
        set_config($name, 'email', 'message');
        local_jedomi_upgrade_agentwrites_email_default();
        $this->assertSame('', get_config('message', $name));
    }

    /**
     * JEDOMI-SEC-010: the upgrade encrypts with the key of the site the API key of the custom service saved in clear text,
     * keeps its value and adds no config log row; running it again changes nothing.
     */
    public function test_upgrade_encrypts_the_custom_service_key(): void {
        global $DB;
        set_config('custom_api_key', 'sk-saved', 'local_jedomi');
        $logs = $DB->count_records('config_log', ['name' => 'custom_api_key']);

        local_jedomi_upgrade_encrypt_secrets();

        $stored = get_config('local_jedomi', 'custom_api_key');
        $this->assertMatchesRegularExpression('/^sodium:/', $stored);
        $this->assertStringNotContainsString('sk-saved', $stored);
        $this->assertSame('sk-saved', \local_jedomi\ai\ai_service::get_custom_key());
        $this->assertSame($logs, $DB->count_records('config_log', ['name' => 'custom_api_key']));

        local_jedomi_upgrade_encrypt_secrets();
        $this->assertSame($stored, get_config('local_jedomi', 'custom_api_key'), 'An encrypted key is left as it is');
    }

    /**
     * JEDOMI-SEC-010: without secrets saved the upgrade saves nothing.
     */
    public function test_upgrade_without_secrets_saves_nothing(): void {
        $names = ['custom_api_key', 'telegram_bot_token', 'hmac_secret', 'spt_secret', 'telegram_webhook_secret'];
        foreach ($names as $name) {
            unset_config($name, 'local_jedomi');
        }

        local_jedomi_upgrade_encrypt_secrets();

        foreach ($names as $name) {
            $this->assertFalse(get_config('local_jedomi', $name), $name);
        }
    }

    /**
     * JEDOMI-SEC-010: the upgrade encrypts the companion HMAC secret, the permission token secret and the Telegram
     * webhook secret saved in clear text, keeps their values and leaves encrypted values as they are.
     */
    public function test_upgrade_encrypts_the_signing_secrets(): void {
        $secrets = ['hmac_secret' => str_repeat('ab', 32), 'spt_secret' => str_repeat('cd', 32),
            'telegram_webhook_secret' => str_repeat('ef', 16)];
        foreach ($secrets as $name => $plain) {
            set_config($name, $plain, 'local_jedomi');
        }

        local_jedomi_upgrade_encrypt_secrets();

        $stored = [];
        foreach ($secrets as $name => $plain) {
            $stored[$name] = (string) get_config('local_jedomi', $name);
            $this->assertTrue(\local_jedomi\local\secret_store::is_encrypted($stored[$name]), $name);
            $this->assertStringNotContainsString($plain, $stored[$name]);
            $this->assertSame($plain, \local_jedomi\local\secret_store::get($name));
        }
        $this->assertSame($secrets['telegram_webhook_secret'], \local_jedomi\telegram\manager::get_webhook_secret());

        local_jedomi_upgrade_encrypt_secrets();
        foreach ($stored as $name => $value) {
            $this->assertSame($value, get_config('local_jedomi', $name), "$name: an encrypted value is left as it is");
        }
    }

    /**
     * JEDOMI-SEC-010: the upgrade step of 1.8.0 encrypts the signing secrets saved in clear text.
     */
    public function test_upgrade_step_encrypts_the_signing_secrets(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        set_config('hmac_secret', 'plain-hmac-before-upgrade', 'local_jedomi');
        set_config('version', 2026111905, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111905));

        $stored = (string) get_config('local_jedomi', 'hmac_secret');
        $this->assertTrue(\local_jedomi\local\secret_store::is_encrypted($stored));
        $this->assertSame('plain-hmac-before-upgrade', \local_jedomi\local\secret_store::get('hmac_secret'));
    }

    /**
     * M44-S4, M44-S5, M44-S6: the provider flag is copied to local_jedomi/enabled only when that is unset.
     *
     * @dataProvider enabled_flag_provider
     * @param string|null $provider Provider flag before the step (null = unset).
     * @param string|null $local Local flag before the step (null = unset).
     * @param string|false $expected Local flag after the step (false = unset).
     */
    public function test_enabled_flag_is_copied_from_the_provider(?string $provider, ?string $local, $expected): void {
        unset_config('enabled', 'local_jedomi');
        unset_config('plugin_enabled_local_jedomi', 'aiprovider_datacurso');
        if ($provider !== null) {
            set_config('plugin_enabled_local_jedomi', $provider, 'aiprovider_datacurso');
        }
        if ($local !== null) {
            set_config('enabled', $local, 'local_jedomi');
        }

        local_jedomi_upgrade_enabled_flag();

        $this->assertSame($expected, get_config('local_jedomi', 'enabled'));
        $this->assertSame($provider ?? false, get_config('aiprovider_datacurso', 'plugin_enabled_local_jedomi'));
    }

    /**
     * Provider flag, local flag and the local flag expected after the step.
     *
     * @return array
     */
    public static function enabled_flag_provider(): array {
        return [
            'provider off, local unset' => ['0', null, '0'],
            'provider on, local unset' => ['1', null, '1'],
            'local already set is kept' => ['0', '1', '1'],
            'provider unset, local unset' => [null, null, false],
        ];
    }

    /**
     * M44-S7: running the step again leaves the same state and writes no extra config_log rows.
     */
    public function test_enabled_flag_step_is_idempotent(): void {
        global $DB;
        unset_config('enabled', 'local_jedomi');
        set_config('plugin_enabled_local_jedomi', '0', 'aiprovider_datacurso');

        local_jedomi_upgrade_enabled_flag();
        $rows = $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'enabled']);
        local_jedomi_upgrade_enabled_flag();

        $this->assertSame('0', get_config('local_jedomi', 'enabled'));
        $this->assertSame($rows, $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'enabled']));
    }

    /**
     * M44-R6: the frozen helper of step 2026102700 removes the legacy gateway URL and key and resets an unlisted chat
     * model, with literal values and no model catalogue.
     */
    public function test_frozen_legacy_model_settings_drop_the_gateway_and_reset_an_unlisted_model(): void {
        set_config('gateway_url', 'https://old.example.com', 'local_jedomi');
        set_config('api_key', 'old-key', 'local_jedomi');
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('model', 'jedomi/mistralai/Mistral-Small-3.2', 'local_jedomi');

        local_jedomi_upgrade_legacy_model_settings();

        $this->assertFalse(get_config('local_jedomi', 'gateway_url'));
        $this->assertFalse(get_config('local_jedomi', 'api_key'));
        $this->assertSame('https://api.example.com', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame('jedomi/google/gemma-4-26B-A4B-it', get_config('local_jedomi', 'model'));
    }

    /**
     * Chat models the legacy step kept, and others it replaced.
     *
     * @return array
     */
    public static function legacy_chat_model_provider(): array {
        return [
            'default' => ['jedomi/google/gemma-4-26B-A4B-it', 'jedomi/google/gemma-4-26B-A4B-it'],
            'deepseek' => ['jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017', 'jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017'],
            'glm' => ['jedomi/zai-org/GLM-5.3-Flash', 'jedomi/zai-org/GLM-5.3-Flash'],
            'mimo' => ['jedomi/XiaomiMiMo/MiMo-V2.6-Flash', 'jedomi/XiaomiMiMo/MiMo-V2.6-Flash'],
            'kimi' => ['jedomi/moonshotai/Kimi-K3.1-Pro', 'jedomi/moonshotai/Kimi-K3.1-Pro'],
            'vision only model' => ['jedomi/Qwen/Qwen3-VL-30B-A3B-Instruct', 'jedomi/google/gemma-4-26B-A4B-it'],
            'case differs' => ['jedomi/google/GEMMA-4-26B-A4B-it', 'jedomi/google/gemma-4-26B-A4B-it'],
            'unknown' => ['gpt-4o', 'jedomi/google/gemma-4-26B-A4B-it'],
            'empty' => ['', 'jedomi/google/gemma-4-26B-A4B-it'],
        ];
    }

    /**
     * M44-R6: the frozen helper of step 2026102801 keeps the five chat models and replaces any other value.
     *
     * @dataProvider legacy_chat_model_provider
     * @param string $saved Saved model.
     * @param string $expected Model after the step.
     */
    public function test_frozen_reset_unlisted_model(string $saved, string $expected): void {
        set_config('model', $saved, 'local_jedomi');

        local_jedomi_upgrade_reset_unlisted_model();

        $this->assertSame($expected, get_config('local_jedomi', 'model'));
    }

    /**
     * M44-R6: a missing model is also replaced, and running the helper again changes nothing.
     */
    public function test_frozen_reset_unlisted_model_sets_a_missing_model_once(): void {
        unset_config('model', 'local_jedomi');

        local_jedomi_upgrade_reset_unlisted_model();
        local_jedomi_upgrade_reset_unlisted_model();

        $this->assertSame('jedomi/google/gemma-4-26B-A4B-it', get_config('local_jedomi', 'model'));
    }

    /**
     * M44-S9: the frozen helper of step 2026110301 saves the media defaults that are not set and removes the document
     * service URL; saved values are kept.
     */
    public function test_frozen_media_defaults_fill_only_what_is_unset(): void {
        foreach (['files_enabled', 'audio_enabled', 'vision_model', 'audio_model'] as $name) {
            unset_config($name, 'local_jedomi');
        }
        set_config('audio_enabled', '1', 'local_jedomi');
        set_config('docservice_url', 'https://docs.example.com', 'local_jedomi');

        local_jedomi_upgrade_media_defaults();

        $this->assertSame('1', get_config('local_jedomi', 'files_enabled'));
        $this->assertSame('1', get_config('local_jedomi', 'audio_enabled'), 'A saved value is kept');
        $this->assertSame('jedomi/Qwen/Qwen3-VL-30B-A3B-Instruct', get_config('local_jedomi', 'vision_model'));
        $this->assertSame('jedomi/openai/whisper-large-v3-turbo', get_config('local_jedomi', 'audio_model'));
        $this->assertFalse(get_config('local_jedomi', 'docservice_url'));
    }

    /**
     * M44-S9: audio stays off until it is saved, and a second run changes nothing.
     */
    public function test_frozen_media_defaults_leave_audio_off_and_are_idempotent(): void {
        foreach (['files_enabled', 'audio_enabled', 'vision_model', 'audio_model'] as $name) {
            unset_config($name, 'local_jedomi');
        }

        local_jedomi_upgrade_media_defaults();
        set_config('vision_model', 'custom-choice', 'local_jedomi');
        local_jedomi_upgrade_media_defaults();

        $this->assertSame('0', get_config('local_jedomi', 'audio_enabled'));
        $this->assertSame('custom-choice', get_config('local_jedomi', 'vision_model'));
    }

    /**
     * M44-S9: the frozen helper of step 2026111100 saves the voice defaults that are not set (off, the default speech
     * model and its first voice, Rafael) and keeps what is saved.
     */
    public function test_frozen_voice_defaults_fill_only_what_is_unset(): void {
        foreach (['voice_enabled', 'speech_model', 'speech_voice'] as $name) {
            unset_config($name, 'local_jedomi');
        }
        set_config('speech_voice', 'Diego', 'local_jedomi');

        local_jedomi_upgrade_voice_defaults();

        $this->assertSame('0', get_config('local_jedomi', 'voice_enabled'));
        $this->assertSame('jedomi/inworld-ai/inworld-tts-1.5-mini', get_config('local_jedomi', 'speech_model'));
        $this->assertSame('Diego', get_config('local_jedomi', 'speech_voice'), 'A saved voice is kept');
    }

    /**
     * M44-S9: an empty site gets the default speech model with the voice Rafael.
     */
    public function test_frozen_voice_defaults_use_rafael_on_an_empty_site(): void {
        foreach (['voice_enabled', 'speech_model', 'speech_voice'] as $name) {
            unset_config($name, 'local_jedomi');
        }

        local_jedomi_upgrade_voice_defaults();

        $this->assertSame('Rafael', get_config('local_jedomi', 'speech_voice'));
    }

    /**
     * M44-R6: the old steps call the frozen helpers of upgradelib, not the model settings class, so pruning it cannot
     * change what they do.
     */
    public function test_old_upgrade_steps_call_the_frozen_helpers(): void {
        global $CFG;
        $source = file_get_contents($CFG->dirroot . '/local/jedomi/db/upgrade.php');

        foreach (['migrate_legacy_settings', 'reset_unlisted_model', 'apply_media_defaults', 'apply_voice_defaults'] as $method) {
            $this->assertStringNotContainsString('model_settings::' . $method, $source, $method);
        }
        foreach (
            ['legacy_model_settings', 'reset_unlisted_model', 'media_defaults', 'voice_defaults'] as $helper
        ) {
            $this->assertStringContainsString('local_jedomi_upgrade_' . $helper . '();', $source, $helper);
        }
    }

    /**
     * Saved choices of the AI service before the step and the one after it.
     *
     * @return array
     */
    public static function force_custom_provider(): array {
        return [
            'datacurso' => ['datacurso'],
            'retired none' => ['none'],
            'unknown value' => ['other'],
            'unset' => [null],
            'custom is kept' => ['custom'],
        ];
    }

    /**
     * M44-S8: the step leaves every site on the custom service, whatever it had saved.
     *
     * @dataProvider force_custom_provider
     * @param string|null $saved Saved ai_service before the step (null = unset).
     */
    public function test_force_custom_service_always_ends_on_custom(?string $saved): void {
        unset_config('ai_service', 'local_jedomi');
        if ($saved !== null) {
            set_config('ai_service', $saved, 'local_jedomi');
        }

        local_jedomi_upgrade_force_custom_service();

        $this->assertSame('custom', get_config('local_jedomi', 'ai_service'));
    }

    /**
     * M44-S8: a second run changes nothing and writes no extra config_log rows.
     */
    public function test_force_custom_service_is_idempotent(): void {
        global $DB;
        set_config('ai_service', 'datacurso', 'local_jedomi');

        local_jedomi_upgrade_force_custom_service();
        $rows = $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'ai_service']);
        local_jedomi_upgrade_force_custom_service();

        $this->assertSame('custom', get_config('local_jedomi', 'ai_service'));
        $this->assertSame($rows, $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'ai_service']));
    }

    /**
     * M44-S8: the rows of the retired provider and the other settings of the plugin are left untouched.
     */
    public function test_force_custom_service_leaves_other_settings_alone(): void {
        set_config('ai_service', 'datacurso', 'local_jedomi');
        set_config('licensekey', 'provider-key-left-alone', 'aiprovider_datacurso');
        set_config('plugin_enabled_local_jedomi', '1', 'aiprovider_datacurso');
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('enabled', '0', 'local_jedomi');

        local_jedomi_upgrade_force_custom_service();

        $this->assertSame('provider-key-left-alone', get_config('aiprovider_datacurso', 'licensekey'));
        $this->assertSame('1', get_config('aiprovider_datacurso', 'plugin_enabled_local_jedomi'));
        $this->assertSame('https://api.example.com', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame('0', get_config('local_jedomi', 'enabled'));
    }

    /**
     * M44-S8: the upgrade step 2026120401 runs the helper, after the released steps.
     */
    public function test_upgrade_step_forces_the_custom_service(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        set_config('version', 2026120400, 'local_jedomi');
        set_config('ai_service', 'datacurso', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026120400));

        $this->assertSame('custom', get_config('local_jedomi', 'ai_service'));
    }

    /**
     * Id of a role.
     *
     * @param string $shortname Role short name.
     * @return int
     */
    private function role_id(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }

    /**
     * The hidden roles become a prevent of the chat capability that really blocks their users, the other roles keep it
     * and the setting is removed.
     */
    public function test_hidden_roles_become_chat_capability_overrides(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $creator = $this->getDataGenerator()->create_user();
        role_assign($this->role_id('coursecreator'), $creator->id, \context_system::instance());
        set_config('hidden_roles', $this->role_id('student') . ',' . $this->role_id('coursecreator'), 'local_jedomi');

        local_jedomi_upgrade_hidden_roles_to_capability();
        accesslib_clear_all_caches_for_unit_testing();

        $coursecontext = \context_course::instance($course->id);
        $system = \context_system::instance();
        $this->assertFalse(\local_jedomi\local\access::can_use_chat((int) $student->id, $coursecontext));
        $this->assertFalse(\local_jedomi\local\access::can_use_chat((int) $creator->id, $system));
        $this->assertTrue(\local_jedomi\local\access::can_use_chat((int) $teacher->id, $coursecontext));
        $this->assertTrue(\local_jedomi\local\access::can_use_chat((int) get_admin()->id, $coursecontext));
        $this->assertFalse(get_config('local_jedomi', 'hidden_roles'));
    }

    /**
     * Without hidden roles the capabilities stay as installed, and the step can run again.
     */
    public function test_no_hidden_roles_changes_nothing(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        set_config('hidden_roles', '', 'local_jedomi');
        $before = $DB->count_records('role_capabilities', ['capability' => 'local/jedomi:usechat']);

        local_jedomi_upgrade_hidden_roles_to_capability();
        local_jedomi_upgrade_hidden_roles_to_capability();

        $this->assertSame($before, $DB->count_records('role_capabilities', ['capability' => 'local/jedomi:usechat']));
        $this->assertTrue(\local_jedomi\local\access::can_use_chat((int) $student->id, \context_course::instance($course->id)));
        $this->assertFalse(get_config('local_jedomi', 'hidden_roles'));
    }

    /**
     * Hiding the authenticated user role blocks a user without roles but not a teacher.
     */
    public function test_hiding_the_authenticated_user_role(): void {
        $course = $this->getDataGenerator()->create_course();
        $plain = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        set_config('hidden_roles', (string) $this->role_id('user'), 'local_jedomi');

        local_jedomi_upgrade_hidden_roles_to_capability();
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(\local_jedomi\local\access::can_use_chat((int) $plain->id, \context_system::instance()));
        $this->assertTrue(\local_jedomi\local\access::can_use_chat((int) $teacher->id, \context_course::instance($course->id)));
    }

    /**
     * The upgrade step 2026120800 runs the migration.
     */
    public function test_upgrade_step_migrates_the_hidden_roles(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        set_config('version', 2026120401, 'local_jedomi');
        set_config('hidden_roles', (string) $this->role_id('student'), 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026120401));
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(get_config('local_jedomi', 'hidden_roles'));
        $this->assertFalse(\local_jedomi\local\access::can_use_chat((int) $student->id, \context_course::instance($course->id)));
    }
}
