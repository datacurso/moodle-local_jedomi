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

use local_jedomi\telegram\api_client;

/**
 * Tests for the service that reads and saves the Jedomi admin settings tabs.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\admin_settings_service
 */
final class admin_settings_service_test extends \advanced_testcase {
    /**
     * Build a Telegram client double that never calls the Bot API.
     *
     * @param array|null $botinfo What getMe returns; null simulates an invalid token.
     * @param bool $webhookok Whether setWebhook succeeds.
     * @return api_client
     */
    private function fake_client(?array $botinfo, bool $webhookok = true): api_client {
        return new class ($botinfo, $webhookok) extends api_client {
            /** @var array|null Bot info returned by get_me(). */
            private ?array $botinfo;
            /** @var bool Result of set_webhook(). */
            private bool $webhookok;
            /** @var string[] Bot API methods called, in order. */
            public array $calls = [];

            /**
             * Store the canned answers.
             *
             * @param array|null $botinfo Bot info returned by get_me().
             * @param bool $webhookok Result of set_webhook().
             */
            public function __construct(?array $botinfo, bool $webhookok) {
                parent::__construct('test-token');
                $this->botinfo = $botinfo;
                $this->webhookok = $webhookok;
            }

            #[\Override]
            public function get_me(): ?array {
                $this->calls[] = 'getMe';
                return $this->botinfo;
            }

            #[\Override]
            public function delete_webhook(): bool {
                $this->calls[] = 'deleteWebhook';
                return true;
            }

            #[\Override]
            public function set_webhook(string $url, string $secrettoken, bool $droppending = false): bool {
                $this->calls[] = 'setWebhook';
                return $this->webhookok;
            }
        };
    }

    /**
     * MDL-UNIT-012: general settings carry no secret and no longer carry a training data option.
     *
     * @return void
     */
    public function test_general_settings_defaults(): void {
        $this->resetAfterTest();
        unset_config('spt_secret', 'local_jedomi');

        $this->assertSame(
            ['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30, 'sql_row_limit_web' => 100,
                'chat_rate_limit' => 10, 'visitor_limit_session' => 20, 'visitor_limit_ip' => 40,
                'visitor_limit_global' => 500, 'visitor_max_chars' => 1000, 'catalogue_upcoming_days' => 90,
                'faq_glossary_cmid' => 0, 'support_channels' => ''],
            admin_settings_service::get_general_settings()
        );
    }

    /**
     * MDL-UNIT-012: saving the general settings stores nothing about training data.
     *
     * @return void
     */
    public function test_save_general_settings(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings();

        $this->assertFalse(get_config('local_jedomi', 'collect_training_data'));
        $this->assertSame(
            ['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30, 'sql_row_limit_web' => 100,
                'chat_rate_limit' => 10, 'visitor_limit_session' => 20, 'visitor_limit_ip' => 40,
                'visitor_limit_global' => 500, 'visitor_max_chars' => 1000, 'catalogue_upcoming_days' => 90,
                'faq_glossary_cmid' => 0, 'support_channels' => ''],
            admin_settings_service::get_general_settings()
        );
    }

    /**
     * The upcoming window of the catalogue is saved within its range, and null keeps the current value.
     *
     * @return void
     */
    public function test_save_general_settings_saves_the_catalogue_window_within_its_range(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings(null, null, null, null, [], 30);
        $this->assertSame(30, admin_settings_service::get_general_settings()['catalogue_upcoming_days']);
        admin_settings_service::save_general_settings(null, null, null, null, [], 99999);
        $this->assertSame(730, admin_settings_service::get_general_settings()['catalogue_upcoming_days']);
        admin_settings_service::save_general_settings(null, null, null, null, [], 0);
        $this->assertSame(1, admin_settings_service::get_general_settings()['catalogue_upcoming_days']);
        admin_settings_service::save_general_settings();
        $this->assertSame(1, admin_settings_service::get_general_settings()['catalogue_upcoming_days']);
    }

    /**
     * The FAQ glossary is saved only when it is a glossary, the support channels text is cleaned, and null keeps both.
     *
     * @return void
     */
    public function test_save_general_settings_saves_the_faq_settings(): void {
        $this->resetAfterTest();
        $glossary = $this->getDataGenerator()->create_module('glossary', ['course' => SITEID]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => SITEID]);

        admin_settings_service::save_general_settings(null, null, null, null, [], null, $glossary->cmid, ' <b>Call</b> 123 ');
        $settings = admin_settings_service::get_general_settings();
        $this->assertSame((int) $glossary->cmid, $settings['faq_glossary_cmid']);
        $this->assertSame('Call 123', $settings['support_channels']);

        admin_settings_service::save_general_settings();
        $settings = admin_settings_service::get_general_settings();
        $this->assertSame((int) $glossary->cmid, $settings['faq_glossary_cmid']);
        $this->assertSame('Call 123', $settings['support_channels']);

        admin_settings_service::save_general_settings(null, null, null, null, [], null, $page->cmid, str_repeat('x', 3000));
        $settings = admin_settings_service::get_general_settings();
        $this->assertSame(0, $settings['faq_glossary_cmid'], 'A module that is not a glossary is not accepted');
        $this->assertSame(2000, \core_text::strlen($settings['support_channels']));
    }

    /**
     * The limits of the visitors are saved within their ranges, and a missing key keeps the current value.
     *
     * @return void
     */
    public function test_save_general_settings_saves_the_visitor_limits_within_their_ranges(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings(null, null, null, null, ['session' => 5, 'ip' => -3, 'global' => 0,
            'chars' => 999999]);
        $saved = admin_settings_service::get_general_settings();
        $this->assertSame(5, $saved['visitor_limit_session']);
        $this->assertSame(0, $saved['visitor_limit_ip']);
        $this->assertSame(0, $saved['visitor_limit_global']);
        $this->assertSame(4000, $saved['visitor_max_chars']);

        admin_settings_service::save_general_settings(null, null, null, null, ['chars' => 0]);
        $this->assertSame(1, admin_settings_service::get_general_settings()['visitor_max_chars']);
        $this->assertSame(5, admin_settings_service::get_general_settings()['visitor_limit_session']);
    }

    /**
     * JEDOMI-SEC-010: the permission token secret is generated automatically: it is never sent to the form and saving the
     * General tab keeps it.
     *
     * @return void
     */
    public function test_general_settings_never_show_nor_change_the_secret(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        \local_jedomi\local\secret_store::set('spt_secret', 'kept-spt-secret');

        $settings = admin_settings_service::get_general_settings();
        $this->assertArrayNotHasKey('spt_secret', $settings);
        $form = new \local_jedomi\form\general_settings_form();
        $form->set_data($settings);
        $html = $form->render();
        $this->assertStringNotContainsString('kept-spt-secret', $html);
        $this->assertStringNotContainsString((string) get_config('local_jedomi', 'spt_secret'), $html);

        admin_settings_service::save_general_settings(250, 7, 300, 20, ['session' => 5], 30, 0, 'Mail us');
        $this->assertSame('kept-spt-secret', \local_jedomi\local\secret_store::get('spt_secret'), 'Saving keeps it');
        $this->assertSame('kept-spt-secret', \local_jedomi_get_spt_secret());
    }

    /**
     * The row limit of the web chat is a setting of the General tab, kept within its range.
     *
     * @return void
     */
    public function test_save_general_settings_stores_the_web_row_limit(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings(null, null, 300);
        $this->assertSame(300, admin_settings_service::get_general_settings()['sql_row_limit_web']);
        $this->assertSame(300, \local_jedomi\local\query_runner::row_limit('web'));

        admin_settings_service::save_general_settings(null, null, 5000);
        $this->assertSame(1000, admin_settings_service::get_general_settings()['sql_row_limit_web']);

        // Saving without it keeps the saved value.
        admin_settings_service::save_general_settings(500, 10);
        $this->assertSame(1000, admin_settings_service::get_general_settings()['sql_row_limit_web']);
    }

    /**
     * JEDOMI-SEC-006: the message limit of the web chat is a setting of the General tab, kept within 0 and 120; a negative
     * value falls back to the default (REL-003).
     *
     * @return void
     */
    public function test_save_general_settings_stores_the_chat_rate_limit(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings(null, null, null, 30);
        $this->assertSame(30, admin_settings_service::get_general_settings()['chat_rate_limit']);
        $this->assertSame(30, chat_rate_limit_service::per_minute());

        admin_settings_service::save_general_settings(null, null, null, 0);
        $this->assertSame(0, admin_settings_service::get_general_settings()['chat_rate_limit']);

        admin_settings_service::save_general_settings(null, null, null, 500);
        $this->assertSame(120, admin_settings_service::get_general_settings()['chat_rate_limit']);

        // A negative value never turns the limit off: it falls back to the default, as per_minute() reads it.
        admin_settings_service::save_general_settings(null, null, null, -5);
        $this->assertSame(10, admin_settings_service::get_general_settings()['chat_rate_limit']);

        // Saving without it keeps the saved value.
        admin_settings_service::save_general_settings(null, null, null, 0);
        admin_settings_service::save_general_settings(null, null, 200);
        $this->assertSame(0, admin_settings_service::get_general_settings()['chat_rate_limit']);
    }

    /**
     * MDL-INT-037: the slow query threshold and the profiler retention are settings of the General tab.
     *
     * @return void
     */
    public function test_save_general_settings_stores_the_profiler_settings(): void {
        $this->resetAfterTest();

        admin_settings_service::save_general_settings(250, 7);

        $settings = admin_settings_service::get_general_settings();
        $this->assertSame(250, $settings['profiler_slow_ms']);
        $this->assertSame(7, $settings['profiler_retention_days']);
        $this->assertSame(250, \local_jedomi\agent\query_profiler::slow_threshold_ms());
        $this->assertSame(7, \local_jedomi\agent\query_profiler::retention_days());
    }

    /**
     * MDL-UNIT-007: course availability drops empty and non-numeric ids and never stores an unknown mode.
     *
     * @return void
     */
    public function test_save_course_settings_normalises_values(): void {
        $this->resetAfterTest();

        admin_settings_service::save_course_settings('include', ['5', 0, 'x', 7]);
        $this->assertSame(['course_mode' => 'include', 'course_ids' => [5, 7]], admin_settings_service::get_course_settings());

        admin_settings_service::save_course_settings('bogus', []);
        $this->assertSame('all', get_config('local_jedomi', 'course_mode'));
        $this->assertSame('', get_config('local_jedomi', 'course_list'));
    }

    /**
     * REL-001: "only the selected courses" without a valid course is refused and the saved settings stay as they were,
     * as the form refuses it.
     */
    public function test_save_course_settings_refuses_include_without_courses(): void {
        $this->resetAfterTest();
        admin_settings_service::save_course_settings('exclude', ['9']);

        try {
            admin_settings_service::save_course_settings('include', ['0', 'x']);
            $this->fail('Include mode without courses must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_course_include_empty', $e->errorcode);
        }
        $this->assertSame(['course_mode' => 'exclude', 'course_ids' => [9]], admin_settings_service::get_course_settings());
    }

    /**
     * MDL-UNIT-010: privacy settings keep the anonymization level, and no longer store hidden roles.
     *
     * @return void
     */
    public function test_save_privacy_settings_stores_the_level_only(): void {
        $this->resetAfterTest();

        admin_settings_service::save_privacy_settings('strict');

        $settings = admin_settings_service::get_privacy_settings();
        $this->assertSame(['anonymization_level' => 'strict'], $settings);
        $this->assertFalse(get_config('local_jedomi', 'hidden_roles'));
    }

    /**
     * JEDOMI404-SEC-015: the privacy notice settings are saved and read back, the switch is on when never saved, and a
     * policy address that is not http or https is not stored.
     *
     * @return void
     */
    public function test_save_privacy_notice_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertSame(
            ['privacy_notice_enabled' => 1, 'privacy_notice_text' => '', 'privacy_policy_url' => ''],
            admin_settings_service::get_privacy_notice_settings()
        );

        admin_settings_service::save_privacy_notice_settings(false, '  Our notice.  ', 'https://example.com/policy');
        $this->assertSame(
            [
                'privacy_notice_enabled' => 0,
                'privacy_notice_text' => 'Our notice.',
                'privacy_policy_url' => 'https://example.com/policy',
            ],
            admin_settings_service::get_privacy_notice_settings()
        );

        admin_settings_service::save_privacy_notice_settings(true, '', 'javascript:alert(1)');
        $this->assertSame(
            ['privacy_notice_enabled' => 1, 'privacy_notice_text' => '', 'privacy_policy_url' => ''],
            admin_settings_service::get_privacy_notice_settings()
        );
    }

    /**
     * MDL-UNIT-010: an unknown anonymization level is never stored; "basic" is kept instead.
     *
     * @return void
     */
    public function test_save_privacy_settings_rejects_unknown_level(): void {
        $this->resetAfterTest();

        admin_settings_service::save_privacy_settings('everything');

        $this->assertSame('basic', get_config('local_jedomi', 'anonymization_level'));
        $this->assertFalse(get_config('local_jedomi', 'hide_from_guests'));
    }

    /**
     * SEC-JD-112: a change of the anonymization level, the roles or the courses is recorded in the config log of Moodle
     * with its old and new value, and saving the same values again adds no row.
     *
     * @return void
     */
    public function test_privacy_course_and_role_changes_are_in_the_config_log(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('anonymization_level', 'basic', 'local_jedomi');
        set_config('course_mode', 'all', 'local_jedomi');
        $roleids = array_column(admin_settings_service::get_roles(), 'id');
        $count = static fn(string $name): int => $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => $name]);

        admin_settings_service::save_privacy_settings('strict');
        admin_settings_service::save_course_settings('exclude', ['9']);
        admin_settings_service::save_telegram_settings(30, 5, 10, 45, array_slice($roleids, 1));

        $level = $DB->get_record('config_log', ['plugin' => 'local_jedomi', 'name' => 'anonymization_level'], '*', MUST_EXIST);
        $this->assertSame('basic', $level->oldvalue);
        $this->assertSame('strict', $level->value);
        $this->assertSame((int) get_admin()->id, (int) $level->userid);
        $mode = $DB->get_record('config_log', ['plugin' => 'local_jedomi', 'name' => 'course_mode'], '*', MUST_EXIST);
        $this->assertSame('all', $mode->oldvalue);
        $this->assertSame('exclude', $mode->value);
        foreach (['course_list', 'telegram_hidden_roles'] as $name) {
            $this->assertSame(1, $count($name), $name);
        }

        admin_settings_service::save_privacy_settings('strict');
        admin_settings_service::save_course_settings('exclude', ['9']);
        foreach (['anonymization_level', 'course_mode', 'course_list'] as $name) {
            $this->assertSame(1, $count($name), "{$name} unchanged: no new row");
        }
    }

    /**
     * MDL-INT-096: roles are listed with a display name and their short name, except the guest role and the role of
     * authenticated users on the site home, whose switches would have no effect.
     *
     * @return void
     */
    public function test_get_roles_lists_every_role_with_a_label(): void {
        global $CFG, $DB;
        $this->resetAfterTest();

        $roles = admin_settings_service::get_roles();

        $ids = array_column($roles, 'id');
        $this->assertNotContains((int) $CFG->guestroleid, $ids);
        $this->assertNotContains((int) $CFG->defaultfrontpageroleid, $ids);
        $this->assertNotContains('guest', array_column($roles, 'shortname'));
        $this->assertNotContains('frontpage', array_column($roles, 'shortname'));
        $this->assertCount($DB->count_records('role') - 2, $roles);
        foreach ($roles as $role) {
            $this->assertIsInt($role['id']);
            $this->assertNotSame('', $role['name']);
            $this->assertNotSame('', $role['shortname']);
        }
    }

    /**
     * A valid token is stored, the bot details are saved and the webhook is registered.
     * MDL-INT-014: a valid token is checked with Telegram, stored encrypted with the bot name and the webhook is registered.
     * MDL-CTR-009: the success answers of the token check and of the webhook registration are interpreted.
     *
     * @return void
     */
    public function test_verify_and_save_telegram_token_with_a_valid_token(): void {
        $this->resetAfterTest();
        $client = $this->fake_client(['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi']);

        $this->assertTrue(admin_settings_service::verify_and_save_telegram_token('123:abc', $client));

        $this->assertSame('123:abc', \local_jedomi\telegram\manager::get_bot_token());
        $this->assertSame('jedomibot', get_config('local_jedomi', 'telegram_bot_username'));
        $this->assertSame('Jedomi', get_config('local_jedomi', 'telegram_bot_firstname'));
        $this->assertSame('1', get_config('local_jedomi', 'telegram_bot_verified'));
        $this->assertSame(['getMe', 'deleteWebhook', 'setWebhook'], $client->calls);
        $this->assertSame('', \local_jedomi\telegram\manager::get_last_webhook_error());
    }

    /**
     * A failed webhook registration after a valid token keeps the token and records the error.
     * MDL-INT-014: when the webhook registration fails the token is kept and the error is recorded.
     * MDL-CTR-009: an error answer of the webhook registration is interpreted.
     *
     * @return void
     */
    public function test_verify_and_save_telegram_token_records_webhook_failure(): void {
        $this->resetAfterTest();
        $client = $this->fake_client(['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi'], false);

        $this->assertTrue(admin_settings_service::verify_and_save_telegram_token('123:abc', $client));

        $this->assertSame('123:abc', \local_jedomi\telegram\manager::get_bot_token());
        $this->assertSame(
            get_string('telegram_webhook_set_failed', 'local_jedomi'),
            \local_jedomi\telegram\manager::get_last_webhook_error()
        );
    }

    /**
     * An invalid token is not stored and the bot is marked as not verified.
     * MDL-INT-014: an invalid token is not stored.
     * MDL-CTR-009: an error answer of the token check is interpreted.
     *
     * @return void
     */
    public function test_verify_and_save_telegram_token_with_an_invalid_token(): void {
        $this->resetAfterTest();
        $client = $this->fake_client(null);

        $this->assertFalse(admin_settings_service::verify_and_save_telegram_token('bad', $client));

        $this->assertNull(\local_jedomi\telegram\manager::get_bot_token());
        $this->assertSame('0', get_config('local_jedomi', 'telegram_bot_verified'));
        $this->assertSame(['getMe'], $client->calls);
    }

    /**
     * Telegram limits and role visibility are saved; the guest and site home roles are never offered nor stored.
     *
     * @return void
     */
    public function test_save_telegram_settings(): void {
        global $CFG;
        $this->resetAfterTest();
        $roleids = array_column(admin_settings_service::get_roles(), 'id');
        $this->assertNotContains((int) $CFG->guestroleid, $roleids);
        $this->assertNotContains((int) $CFG->defaultfrontpageroleid, $roleids);

        admin_settings_service::save_telegram_settings(40, 6, 12, 45, [$roleids[0]]);

        $settings = admin_settings_service::get_telegram_settings();
        $this->assertSame(40, $settings['rate_limit']);
        $this->assertSame(6, $settings['cooldown']);
        $this->assertSame(12, $settings['max_turns']);
        $this->assertSame(45, $settings['gateway_timeout']);
        $this->assertSame(array_slice($roleids, 1), $settings['hidden_role_ids']);
    }

    /**
     * Telegram settings report a configured bot only when it is enabled, has a token and was verified.
     *
     * @return void
     */
    public function test_get_telegram_settings_reports_configuration_state(): void {
        $this->resetAfterTest();
        set_config('telegram_enabled', 1, 'local_jedomi');
        set_config('telegram_bot_verified', 1, 'local_jedomi');

        $this->assertFalse(admin_settings_service::get_telegram_settings()['is_configured']);

        \local_jedomi\telegram\manager::set_bot_token('123:abc');
        $settings = admin_settings_service::get_telegram_settings();
        $this->assertTrue($settings['is_configured']);
        $this->assertTrue($settings['bot_token_set']);
        $this->assertSame(10, $settings['max_turns']);
        $this->assertSame(\local_jedomi\telegram\webhook_handler::MAX_AI_TIMEOUT, $settings['gateway_timeout']);
        $this->assertStringEndsWith('/local/jedomi/telegram_webhook.php', $settings['webhook_url']);
        $this->assertFalse($settings['needs_registration']);
    }

    /**
     * The web service allowlist of a role is replaced by the given names.
     * MDL-INT-017: the saved list of each role is persisted.
     *
     * @return void
     */
    public function test_save_ws_allowlist(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        $this->resetAfterTest();

        admin_settings_service::save_ws_allowlist('teacher', ['core_course_get_courses', 'core_user_get_users']);

        $this->assertSame(
            ['core_course_get_courses', 'core_user_get_users'],
            \local_jedomi_get_role_allowlist('teacher')
        );
    }

    /**
     * MDL-UNIT-052: the four roles of the APIs tab are recognised and an unknown role falls back to the admin role.
     *
     * @return void
     */
    public function test_normalise_ws_role(): void {
        foreach (['admin', 'manager', 'teacher', 'student'] as $role) {
            $this->assertSame($role, admin_settings_service::normalise_ws_role($role));
        }
        foreach (['guest', '', 'ADMIN', 'editingteacher', 'unknown'] as $role) {
            $this->assertSame('admin', admin_settings_service::normalise_ws_role($role));
        }
    }

    /**
     * MDL-UNIT-052: saving a list for an unknown role stores it as the admin list and creates no list for that role.
     *
     * @return void
     */
    public function test_ws_allowlist_of_unknown_role_is_stored_as_admin_list(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        $this->resetAfterTest();

        admin_settings_service::save_ws_allowlist('guest', ['core_course_get_courses']);

        $this->assertSame(['core_course_get_courses'], \local_jedomi_get_role_allowlist('admin'));
        $this->assertFalse(get_config('local_jedomi', 'ws_allowlist_guest'));
    }

    /**
     * The web service table filters by name and type, paginates and counts the types.
     * MDL-INT-019: the table filters by type and name and paginates.
     *
     * @return void
     */
    public function test_get_ws_table_filters_and_paginates(): void {
        $this->resetAfterTest();
        set_config('ws_allowlist_teacher', json_encode(['core_course_get_courses']), 'local_jedomi');

        $table = admin_settings_service::get_ws_table('teacher', 'core_course_get_course', '', 'all', 1, 10);

        $names = array_column($table['rows'], 'name');
        $this->assertContains('core_course_get_courses', $names);
        $this->assertGreaterThanOrEqual($table['count_read'] + $table['count_write'], $table['count_all']);
        $this->assertSame(1, $table['page']);
        $row = $table['rows'][array_search('core_course_get_courses', $names)];
        $this->assertTrue($row['checked']);
        $this->assertFalse($row['iswrite']);
        $this->assertSame('moodle', $row['component']);

        $write = admin_settings_service::get_ws_table('teacher', '', '', 'Escritura', 1, 10);
        $this->assertNotEmpty($write['rows']);
        foreach ($write['rows'] as $writerow) {
            $this->assertTrue($writerow['iswrite']);
        }
        $this->assertLessThanOrEqual(10, count($write['rows']));
        $this->assertSame((int) ceil($write['total'] / 10), $write['pages']);
    }

    /**
     * MDL-INT-018: saving the list from one page or filter keeps the functions allowed on the others.
     *
     * @return void
     */
    public function test_saving_from_one_page_keeps_the_functions_allowed_on_other_pages(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_teacher', 'local_jedomi');

        admin_settings_service::save_ws_allowlist('teacher', ['core_course_get_courses'], ['core_course_get_courses']);
        admin_settings_service::save_ws_allowlist(
            'teacher',
            ['core_user_get_users_by_field'],
            ['core_user_get_users_by_field', 'core_user_get_users']
        );

        $this->assertEqualsCanonicalizing(
            ['core_course_get_courses', 'core_user_get_users_by_field'],
            \local_jedomi_get_role_allowlist('teacher')
        );

        admin_settings_service::save_ws_allowlist('teacher', [], ['core_user_get_users_by_field']);
        $this->assertSame(
            ['core_course_get_courses'],
            \local_jedomi_get_role_allowlist('teacher'),
            'Unchecking a shown function removes only that function'
        );
    }

    /**
     * MDL-INT-018: the first save of the administrator from one page only removes what was unchecked there.
     *
     * @return void
     */
    public function test_first_save_of_the_administrator_only_changes_what_was_unchecked(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_admin', 'local_jedomi');

        admin_settings_service::save_ws_allowlist(
            'admin',
            ['core_course_get_courses'],
            ['core_course_get_courses', 'core_course_delete_courses']
        );

        $allowed = \local_jedomi_get_role_allowlist('admin');
        $this->assertContains('core_course_get_courses', $allowed);
        $this->assertContains('core_user_get_users_by_field', $allowed, 'Functions on other pages keep their access');
        $this->assertNotContains('core_course_delete_courses', $allowed);
    }

    /**
     * A page beyond the last one is capped to the last page.
     * MDL-INT-019: a page out of range is moved to the last available page.
     *
     * @return void
     */
    public function test_get_ws_table_caps_page(): void {
        $this->resetAfterTest();

        $table = admin_settings_service::get_ws_table('admin', 'core_course_get_courses', '', 'all', 99, 10);

        $this->assertSame($table['pages'], $table['page']);
    }
    /**
     * MDL-INT-014: the stored token is never kept in clear text.
     */
    public function test_verified_token_is_stored_encrypted(): void {
        $this->resetAfterTest();
        $client = $this->fake_client(['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi']);

        admin_settings_service::verify_and_save_telegram_token('123456:secret-bot-token', $client);

        $this->assertStringNotContainsString('secret-bot-token', (string) get_config('local_jedomi', 'telegram_bot_token'));
        $this->assertSame('123456:secret-bot-token', \local_jedomi\telegram\manager::get_bot_token());
    }

    /**
     * MDL-INT-015: the administrator can remove the stored token, the shown state matches the token in use and the other
     * changes of the form are kept when a token is rejected.
     *
     * @return void
     */
    public function test_token_can_be_removed_and_state_matches_the_token_in_use(): void {
        $this->resetAfterTest();
        $this->assertTrue(admin_settings_service::verify_and_save_telegram_token(
            '123:abc',
            $this->fake_client(['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi'])
        ));
        $previous = $this->fake_client(null);

        // A rejected token does not leave the previous one in use, and the other changes are saved as usual.
        $this->assertFalse(admin_settings_service::verify_and_save_telegram_token('bad', $this->fake_client(null), $previous));
        admin_settings_service::save_telegram_settings(12, 3, 10, 45, []);

        $this->assertSame(['deleteWebhook'], $previous->calls, 'The webhook of the previous token is deleted');
        $this->assertNull(\local_jedomi\telegram\manager::get_bot_token());
        $settings = admin_settings_service::get_telegram_settings();
        $this->assertFalse($settings['bot_token_set']);
        $this->assertSame(0, $settings['bot_verified']);
        $this->assertSame('', $settings['bot_username']);
        $this->assertSame(0, $settings['webhook_ok_time']);
        $this->assertSame(12, $settings['rate_limit']);
        $this->assertSame(3, $settings['cooldown']);

        // A stored token can be removed on purpose.
        $this->assertTrue(admin_settings_service::verify_and_save_telegram_token(
            '123:abc',
            $this->fake_client(['id' => 1, 'username' => 'jedomibot', 'first_name' => 'Jedomi'])
        ));
        $this->assertGreaterThan(0, admin_settings_service::get_telegram_settings()['webhook_ok_time']);
        $client = $this->fake_client(null);
        admin_settings_service::remove_telegram_token($client);

        $this->assertSame(['deleteWebhook'], $client->calls);
        $this->assertNull(\local_jedomi\telegram\manager::get_bot_token());
        $settings = admin_settings_service::get_telegram_settings();
        $this->assertFalse($settings['is_configured']);
        $this->assertSame('', $settings['last_error']);
        $this->assertSame(0, $settings['webhook_ok_time']);
    }

    /**
     * MDL-INT-019: the component filter and the rows per page limit the table.
     */
    public function test_get_ws_table_filters_by_component_and_rows_per_page(): void {
        $this->resetAfterTest();

        $table = admin_settings_service::get_ws_table('teacher', '', 'mod_assign', 'all', 1, 10);

        $this->assertNotEmpty($table['rows']);
        $this->assertCount(min(10, $table['total']), $table['rows']);
        foreach ($table['rows'] as $row) {
            $this->assertSame('mod_assign', $row['component']);
        }
        $this->assertSame((int) ceil($table['total'] / 10), $table['pages']);
        $wide = admin_settings_service::get_ws_table('teacher', '', 'mod_assign', 'all', 1, 50);
        $this->assertCount(min(50, $wide['total']), $wide['rows']);
        $this->assertSame($table['total'], $wide['total']);
    }

    /**
     * MDL-INT-018: before the first save the table shows the real access of the administrator to every function.
     */
    public function test_first_visit_shows_the_real_access_of_the_administrator(): void {
        $this->resetAfterTest();
        unset_config('ws_allowlist_admin', 'local_jedomi');

        $table = admin_settings_service::get_ws_table('admin', 'core_course_', '', 'all', 1, 200);

        $this->assertContains(true, array_column($table['rows'], 'iswrite'), 'Precondition: the page has write functions');
        foreach ($table['rows'] as $row) {
            $this->assertTrue($row['checked'], "{$row['name']} is allowed to the administrator and must be shown as such");
        }
    }

    /**
     * MDL-INT-018: saving without any function selected does not give full access.
     */
    public function test_saving_without_functions_does_not_give_full_access(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_ws_allowlist('admin', ['core_course_get_courses']);

        admin_settings_service::save_ws_allowlist('admin', []);

        $result = json_decode(\local_jedomi\proxy\handler::run_tool(
            'ws_execute',
            ['wsname' => 'core_webservice_get_site_info', 'params' => '{}'],
            'admin'
        ), true);
        $this->assertArrayNotHasKey('result', $result, 'A function that is not selected must not be run');
    }

    /**
     * Personalization: without settings the tab shows the current icon, corner, name and the default welcome message.
     *
     * @return void
     */
    public function test_personalization_settings_defaults(): void {
        $this->resetAfterTest();

        $settings = admin_settings_service::get_personalization_settings();

        $this->assertSame([
            'avatar' => 'default',
            'position' => ['corner' => 'bottom-left', 'x' => 24, 'y' => 24, 'side' => 'left'],
            'assistant_name' => 'Jedomi',
            'welcome_message' => get_string('welcome_message_default', 'local_jedomi'),
            'welcome_message_visitor' => get_string('welcome_message_visitor_default', 'local_jedomi'),
            'welcome_message_student' => get_string('welcome_message_student_default', 'local_jedomi'),
            'custom_prompt' => '',
        ], $settings);
    }

    /**
     * Personalization: the values are normalised before they are stored, and the change is logged without them.
     *
     * @return void
     */
    public function test_save_personalization_settings_normalises_and_logs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();

        admin_settings_service::save_personalization_settings(
            '04',
            ['corner' => 'top-right', 'x' => '30', 'y' => 900, 'side' => 'right'],
            ' <i>Robo</i> ',
            'Hello {firstname}',
            'Be brief.'
        );

        $this->assertSame('04', get_config('local_jedomi', 'avatar'));
        $this->assertSame(
            ['corner' => 'top-right', 'x' => 30, 'y' => 500, 'side' => 'right'],
            json_decode(get_config('local_jedomi', 'avatar_position'), true)
        );
        $this->assertSame('Robo', get_config('local_jedomi', 'assistant_name'));
        $this->assertSame('Hello {firstname}', get_config('local_jedomi', 'welcome_message'));
        $this->assertSame('Be brief.', get_config('local_jedomi', 'custom_prompt'));
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_jedomi\event\settings_updated::class, $events[0]);
        $this->assertSame('personalization', $events[0]->other['tab']);
        $this->assertStringNotContainsString('Robo', json_encode($events[0]->get_data()));

        admin_settings_service::save_personalization_settings('evil', [], '', '', str_repeat('p', 3000));
        $this->assertSame('default', get_config('local_jedomi', 'avatar'));
        $this->assertSame('Jedomi', admin_settings_service::get_personalization_settings()['assistant_name']);
        $this->assertSame(2000, \core_text::strlen(get_config('local_jedomi', 'custom_prompt')));
    }

    /**
     * Personalization: saving the default welcome message unchanged keeps it empty, so every user gets it in their
     * own language.
     *
     * @return void
     */
    public function test_saving_the_default_welcome_message_keeps_it_translated(): void {
        $this->resetAfterTest();

        $default = get_string('welcome_message_default', 'local_jedomi');
        admin_settings_service::save_personalization_settings('default', [], 'Jedomi', str_replace("\n", "\r\n", $default), '');

        $this->assertSame('', get_config('local_jedomi', 'welcome_message'));
    }

    /**
     * Personalization: the visitor welcome message is cleaned and capped; the default one is stored empty so every
     * visitor gets it in their own language, and leaving it out keeps the stored one.
     *
     * @return void
     */
    public function test_save_personalization_settings_stores_the_visitor_welcome_message(): void {
        $this->resetAfterTest();

        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, ' <b>Hi</b> {assistantname} ');
        $this->assertSame('Hi {assistantname}', get_config('local_jedomi', 'welcome_message_visitor'));
        $this->assertSame('Hi {assistantname}', admin_settings_service::get_personalization_settings()['welcome_message_visitor']);

        admin_settings_service::save_personalization_settings('default', [], '', '', '');
        $this->assertSame('Hi {assistantname}', get_config('local_jedomi', 'welcome_message_visitor'));

        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, str_repeat('v', 3000));
        $this->assertSame(
            \local_jedomi\local\personalization::WELCOME_MAX,
            \core_text::strlen(get_config('local_jedomi', 'welcome_message_visitor'))
        );

        $default = get_string('welcome_message_visitor_default', 'local_jedomi');
        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, str_replace("\n", "\r\n", $default));
        $this->assertSame('', get_config('local_jedomi', 'welcome_message_visitor'));
    }

    /**
     * Personalization: the student welcome message is cleaned and capped; either student default is stored empty so
     * every student gets it in their own language, and leaving it out keeps the stored one.
     *
     * @return void
     */
    public function test_save_personalization_settings_stores_the_student_welcome_message(): void {
        $this->resetAfterTest();

        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, null, ' <b>Hi</b> {firstname} ');
        $this->assertSame('Hi {firstname}', get_config('local_jedomi', 'welcome_message_student'));
        $this->assertSame('Hi {firstname}', admin_settings_service::get_personalization_settings()['welcome_message_student']);

        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, 'Visitor');
        $this->assertSame('Hi {firstname}', get_config('local_jedomi', 'welcome_message_student'));

        admin_settings_service::save_personalization_settings('default', [], '', '', '', null, null, str_repeat('s', 3000));
        $this->assertSame(
            \local_jedomi\local\personalization::WELCOME_MAX,
            \core_text::strlen(get_config('local_jedomi', 'welcome_message_student'))
        );

        foreach (['welcome_message_student_default', 'welcome_message_student_noowndata_default'] as $key) {
            set_config('welcome_message_student', 'Custom', 'local_jedomi');
            $default = str_replace("\n", "\r\n", get_string($key, 'local_jedomi'));
            admin_settings_service::save_personalization_settings('default', [], '', '', '', null, null, $default);
            $this->assertSame('', get_config('local_jedomi', 'welcome_message_student'), $key);
        }
    }

    /**
     * Personalization: the custom avatar uploaded in the form is stored in the customavatar file area, one file only.
     *
     * @return void
     */
    public function test_custom_avatar_is_saved_from_the_draft_area(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $draftid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'robo.png',
        ], 'png-bytes');

        admin_settings_service::save_personalization_settings('default', [], 'Robo', '', '', $draftid);

        $files = $fs->get_area_files(\context_system::instance()->id, 'local_jedomi', 'customavatar', 0, 'id', false);
        $this->assertSame(['robo.png'], array_values(array_map(fn($file) => $file->get_filename(), $files)));
        $url = \local_jedomi\local\personalization::avatar_url();
        $revision = reset($files)->get_timemodified();
        $this->assertStringContainsString('/local_jedomi/customavatar/' . $revision . '/robo.png', $url);
    }

    /**
     * Decision 7: the PIN for administrators and managers is off by default and saved with the Telegram settings.
     *
     * @return void
     */
    public function test_require_pin_setting(): void {
        $this->resetAfterTest();
        $this->assertSame(0, admin_settings_service::get_telegram_settings()['require_pin']);

        admin_settings_service::save_telegram_settings(30, 5, 10, 45, [], true);
        $this->assertSame(1, admin_settings_service::get_telegram_settings()['require_pin']);

        admin_settings_service::save_telegram_settings(30, 5, 10, 45, [], false);
        $this->assertSame(0, admin_settings_service::get_telegram_settings()['require_pin']);
    }

    /**
     * A value encrypted with the key of the site and then altered, as after a change of that key.
     *
     * @return string
     */
    private static function unreadable_secret(): string {
        [$method, $data] = explode(':', \local_jedomi\local\secret_store::encrypt('123:abc'), 2);
        $raw = base64_decode($data);
        $raw[30] = chr(ord($raw[30]) ^ 0x01);
        return $method . ':' . base64_encode($raw);
    }

    /**
     * A bot token that cannot be decrypted is reported, and removing it unsets it and tells that the webhook may remain.
     *
     * @return void
     */
    public function test_unreadable_token_is_reported_and_can_be_removed(): void {
        $this->resetAfterTest();
        set_config('telegram_bot_token', self::unreadable_secret(), 'local_jedomi');
        set_config('telegram_bot_verified', 1, 'local_jedomi');

        $settings = admin_settings_service::get_telegram_settings();
        $this->assertTrue($settings['bot_token_set']);
        $this->assertTrue($settings['bot_token_unreadable']);
        $this->assertFalse($settings['is_configured']);

        $client = $this->fake_client(null);
        $this->assertFalse(admin_settings_service::remove_telegram_token($client), 'The webhook could not be deleted');

        $this->assertSame([], $client->calls, 'Telegram cannot be called without the token');
        $this->assertFalse(get_config('local_jedomi', 'telegram_bot_token'));
        $settings = admin_settings_service::get_telegram_settings();
        $this->assertFalse($settings['bot_token_set']);
        $this->assertFalse($settings['bot_token_unreadable']);
        $this->assertFalse(get_config('local_jedomi', 'secret_unreadable_telegram_bot_token'));
    }

    /**
     * Removing a readable token deletes its webhook and reports it.
     *
     * @return void
     */
    public function test_removing_a_readable_token_reports_the_webhook_deleted(): void {
        $this->resetAfterTest();
        \local_jedomi\telegram\manager::set_bot_token('123:abc');

        $this->assertTrue(admin_settings_service::remove_telegram_token($this->fake_client(null)));
    }

    /**
     * Register the webhook again: a success clears the last error and reports the registered address.
     *
     * @return void
     */
    public function test_registering_the_webhook_again_reports_the_address(): void {
        $this->resetAfterTest();
        \local_jedomi\telegram\manager::set_bot_token('123:abc');
        \local_jedomi\telegram\manager::set_last_webhook_error('telegram_webhook_set_failed');
        $client = $this->fake_client(null);

        [$message, $type] = admin_settings_service::register_telegram_webhook($client);

        $this->assertSame(['setWebhook'], $client->calls);
        $this->assertSame(\core\output\notification::NOTIFY_SUCCESS, $type);
        $this->assertStringContainsString(s(\local_jedomi\telegram\manager::get_webhook_url()), $message);
        $this->assertSame('', \local_jedomi\telegram\manager::get_last_webhook_error());
    }

    /**
     * Register the webhook again: a refusal of Telegram is recorded and reported with the stored webhook error.
     *
     * @return void
     */
    public function test_registering_the_webhook_again_reports_the_failure(): void {
        $this->resetAfterTest();
        \local_jedomi\telegram\manager::set_bot_token('123:abc');

        [$message, $type] = admin_settings_service::register_telegram_webhook($this->fake_client(null, false));

        $expected = get_string('telegram_webhook_set_failed', 'local_jedomi');
        $this->assertSame(\core\output\notification::NOTIFY_ERROR, $type);
        $this->assertSame($expected, $message);
        $this->assertSame($expected, \local_jedomi\telegram\manager::get_last_webhook_error());
    }
}
