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

use core\output\notification;
use local_jedomi\whatsapp\cloud_api_client;
use local_jedomi\whatsapp\cloud_api_exception;
use local_jedomi\whatsapp\fake_cloud_api_client;
use local_jedomi\whatsapp\manager;
use local_jedomi\whatsapp\templates;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_cloud_api_client.php');

/**
 * Tests for the WhatsApp settings of the Integrations tab: reading, saving, the enable guard and the connection check.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\admin_settings_service
 */
final class admin_settings_service_whatsapp_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        cloud_api_client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Settings as the form returns them, with every credential typed.
     *
     * @param array $overrides Values to change.
     * @return array
     */
    private static function submission(array $overrides = []): array {
        return $overrides + [
            'enabled' => false,
            'phone_number_id' => '123456789012345',
            'waba_id' => '987654321098765',
            'access_token' => 'EAAG-access-token',
            'app_secret' => 'the-app-secret',
            'verify_token' => 'the-verify-token',
            'graph_api_version' => 'v26.0',
            'processing_mode' => manager::PROCESSING_QUEUE,
            'display_number' => '+57 300 123 4567',
            'escalation_contact' => 'soporte@inst.example',
            'template_grade_posted' => 'nota_publicada',
            'template_reply_ready' => 'respuesta_lista',
            'template_language' => 'es_MX',
            'monthly_cap' => 300,
            'optout_error_codes' => '131050, 131049',
            'rate_limit' => 12,
            'cooldown' => 7,
            'max_turns' => 20,
            'gateway_timeout' => 30,
            'staff_tools' => true,
            'staff_writes' => 'noncritical',
            'staff_link_expiry' => 10,
            'require_pin' => true,
        ];
    }

    /**
     * Without any setting, the defaults of the channel are shown and nothing is configured.
     *
     * @return void
     */
    public function test_defaults(): void {
        global $CFG;
        $this->resetAfterTest();

        $settings = admin_settings_service::get_whatsapp_settings();

        $this->assertFalse($settings['enabled']);
        $this->assertFalse($settings['is_configured']);
        $this->assertSame($CFG->wwwroot . '/local/jedomi/whatsapp_webhook.php', $settings['webhook_url']);
        $this->assertSame('v25.0', $settings['graph_api_version']);
        $this->assertSame(manager::PROCESSING_INLINE, $settings['processing_mode']);
        $this->assertSame(['whatsapp_access_token' => false, 'whatsapp_app_secret' => false,
            'whatsapp_verify_token' => false], $settings['secrets_set']);
        $this->assertSame('131050', $settings['optout_error_codes']);
        $this->assertSame(templates::GRADE_POSTED, $settings['template_grade_posted']);
        $this->assertSame(0, $settings['monthly_cap']);
        $this->assertSame(30, $settings['rate_limit']);
        $this->assertSame(5, $settings['cooldown']);
        $this->assertSame(10, $settings['max_turns']);
        $this->assertSame(\local_jedomi\messaging\conversation_engine::MAX_AI_TIMEOUT, $settings['gateway_timeout']);
        $this->assertSame([], $settings['hidden_role_ids']);
        $this->assertFalse($settings['staff_tools']);
        $this->assertSame('none', $settings['staff_writes']);
        $this->assertSame(7, $settings['staff_link_expiry']);
        $this->assertFalse($settings['require_pin']);
    }

    /**
     * Every setting is saved; the secrets are stored encrypted and the settings read back never carry them.
     *
     * @return void
     */
    public function test_save_stores_every_setting_and_keeps_the_secrets_out_of_the_read_back(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $student = (int) $this->getDataGenerator()->create_role(['shortname' => 'wastudent']);

        admin_settings_service::save_whatsapp_settings(self::submission(), [$student]);

        $this->assertSame('EAAG-access-token', manager::get_access_token());
        $this->assertSame('the-app-secret', manager::get_app_secret());
        $this->assertSame('the-verify-token', manager::get_verify_token());
        $this->assertNotSame('EAAG-access-token', get_config('local_jedomi', 'whatsapp_access_token'), 'Stored encrypted');
        $this->assertSame('573001234567', manager::get_display_number());
        $this->assertSame('soporte@inst.example', manager::get_escalation_contact());
        $this->assertSame('nota_publicada', manager::get_template_name(templates::GRADE_POSTED));
        $this->assertSame('respuesta_lista', manager::get_template_name(templates::REPLY_READY));
        $this->assertSame('es_MX', manager::get_template_language());
        $this->assertSame([131050, 131049], manager::get_opt_out_error_codes());
        $this->assertSame(300, manager::get_monthly_cap());
        $this->assertSame(manager::PROCESSING_QUEUE, manager::get_processing_mode());
        $this->assertSame('v26.0', manager::get_graph_api_version());

        $settings = admin_settings_service::get_whatsapp_settings();
        $this->assertTrue($settings['is_configured']);
        $this->assertSame(12, $settings['rate_limit']);
        $this->assertSame(7, $settings['cooldown']);
        $this->assertSame(20, $settings['max_turns']);
        $this->assertSame(30, $settings['gateway_timeout']);
        $this->assertTrue($settings['staff_tools']);
        $this->assertSame('noncritical', $settings['staff_writes']);
        $this->assertSame(10, $settings['staff_link_expiry']);
        $this->assertTrue($settings['require_pin']);
        $this->assertSame('1', get_config('local_jedomi', 'whatsapp_require_pin'));
        $this->assertSame(
            \local_jedomi\whatsapp\whatsapp_limits::STAFF_WRITES_NONCRITICAL,
            \local_jedomi\whatsapp\whatsapp_limits::staff_writes()
        );
        $this->assertSame(10 * DAYSECS, \local_jedomi\whatsapp\whatsapp_limits::staff_link_expiry());
        $this->assertNotContains($student, $settings['hidden_role_ids']);
        $this->assertNotEmpty($settings['hidden_role_ids'], 'Every role not left visible is hidden');
        $flat = json_encode($settings);
        foreach (['EAAG-access-token', 'the-app-secret', 'the-verify-token'] as $secret) {
            $this->assertStringNotContainsString($secret, $flat);
        }
        $this->assertSame(['whatsapp_access_token' => true, 'whatsapp_app_secret' => true,
            'whatsapp_verify_token' => true], $settings['secrets_set']);
    }

    /**
     * A staff writes value the form would refuse is saved as no writes, and the staff link expiry is kept within 1 to
     * 30 days, so a caller that skipped the form cannot open more than the form allows.
     *
     * @return void
     */
    public function test_staff_settings_out_of_range_are_kept_safe(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        admin_settings_service::save_whatsapp_settings(self::submission(['staff_writes' => 'everything',
            'staff_link_expiry' => 90]), []);

        $settings = admin_settings_service::get_whatsapp_settings();
        $this->assertSame('none', $settings['staff_writes']);
        $this->assertSame(30, $settings['staff_link_expiry']);
    }

    /**
     * A secret left empty keeps the saved one, as the "saved" placeholder promises.
     *
     * @return void
     */
    public function test_empty_secret_keeps_the_saved_one(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), []);

        admin_settings_service::save_whatsapp_settings(
            self::submission(['access_token' => '', 'app_secret' => '  ', 'verify_token' => 'new-verify']),
            []
        );

        $this->assertSame('EAAG-access-token', manager::get_access_token());
        $this->assertSame('the-app-secret', manager::get_app_secret());
        $this->assertSame('new-verify', manager::get_verify_token());
    }

    /**
     * The channel is not turned on while a credential is missing, even if the form guard was skipped.
     *
     * @return void
     */
    public function test_enabling_is_refused_while_not_configured(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $enabled = admin_settings_service::save_whatsapp_settings(
            self::submission(['enabled' => true, 'access_token' => '']),
            []
        );

        $this->assertFalse($enabled);
        $this->assertFalse(manager::is_enabled());
    }

    /**
     * With every credential, the channel is turned on; turning it off keeps the credentials.
     *
     * @return void
     */
    public function test_enabling_and_disabling_with_every_credential(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertTrue(admin_settings_service::save_whatsapp_settings(self::submission(['enabled' => true]), []));
        $this->assertTrue(manager::is_enabled());

        $this->assertFalse(admin_settings_service::save_whatsapp_settings(self::submission(['access_token' => '']), []));
        $this->assertFalse(manager::is_enabled());
        $this->assertTrue(manager::is_configured());
    }

    /**
     * The form no longer carries the enable switch: saving settings without it keeps the state of the switch, and the
     * channel still goes off when a credential is missing after the save.
     *
     * @return void
     */
    public function test_saving_without_the_switch_keeps_its_state(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = self::submission();
        unset($form['enabled']);

        $this->assertFalse(admin_settings_service::save_whatsapp_settings($form, []));
        $this->assertFalse(manager::is_enabled());

        $this->assertTrue(admin_settings_service::set_whatsapp_enabled(true));
        $this->assertTrue(admin_settings_service::save_whatsapp_settings($form, []));
        $this->assertTrue(manager::is_enabled());

        unset_config('whatsapp_access_token', 'local_jedomi');
        $this->assertFalse(admin_settings_service::save_whatsapp_settings(['access_token' => ''] + $form, []));
        $this->assertFalse(manager::is_enabled());
    }

    /**
     * Deleting the saved Cloud API data clears the access token, the App Secret, the verify token, the phone number ID
     * and the WABA ID, turns the channel off even when it is asked on, keeps the other settings and logs the change
     * without any value.
     *
     * @return void
     */
    public function test_deleting_the_cloud_api_data_clears_it_and_turns_the_channel_off(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $logfile = $CFG->dataroot . '/local/jedomi/jedomi.log';
        $this->assertTrue(admin_settings_service::save_whatsapp_settings(self::submission(['enabled' => true]), []));
        $this->assertTrue(admin_settings_service::get_whatsapp_settings()['credentials_set']);
        @unlink($logfile);
        $sink = $this->redirectEvents();

        $enabled = admin_settings_service::save_whatsapp_settings(
            self::submission(['enabled' => true, 'delete_credentials' => true]),
            []
        );

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\settings_updated
        ));
        $sink->close();
        $this->assertFalse($enabled);
        $this->assertFalse(manager::is_enabled());
        $this->assertFalse(manager::is_configured());
        $names = ['whatsapp_access_token', 'whatsapp_app_secret', 'whatsapp_verify_token', 'whatsapp_phone_number_id',
            'whatsapp_waba_id'];
        foreach ($names as $name) {
            $this->assertEmpty(get_config('local_jedomi', $name), $name);
        }
        $settings = admin_settings_service::get_whatsapp_settings();
        $this->assertFalse($settings['credentials_set']);
        $this->assertSame(['whatsapp_access_token' => false, 'whatsapp_app_secret' => false,
            'whatsapp_verify_token' => false], $settings['secrets_set']);
        $this->assertSame('', $settings['phone_number_id']);
        $this->assertSame('', $settings['waba_id']);
        $this->assertSame(300, $settings['monthly_cap'], 'The other settings are kept');
        $this->assertCount(1, $events);
        $log = (string) @file_get_contents($logfile);
        $this->assertStringContainsString('WhatsApp Cloud API data deleted', $log);
        foreach (['EAAG-access-token', 'the-app-secret', 'the-verify-token', '123456789012345', '987654321098765'] as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
    }

    /**
     * The usage of WhatsApp is summed over every user per month, newest month first, and only the last
     * WHATSAPP_USAGE_MONTHS months are kept; no user is named.
     *
     * @return void
     */
    public function test_usage_is_summed_per_month(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1800000000);
        $rows = [
            [2, 202701, 5, 4, 1, 2],
            [3, 202701, 1, 1, 2, 0],
            [2, 202612, 7, 6, 0, 1],
            [2, 202501, 9, 9, 9, 9],
        ];
        foreach ($rows as [$userid, $period, $inbound, $outservice, $outtemplate, $media]) {
            $DB->insert_record(whatsapp_link_service::USAGE_TABLE, (object) ['userid' => $userid, 'period' => $period,
                'inbound' => $inbound, 'outservice' => $outservice, 'outtemplate' => $outtemplate, 'media' => $media]);
        }

        $usage = admin_settings_service::get_whatsapp_settings()['usage'];

        $this->assertSame([
            ['period' => 202701, 'inbound' => 6, 'outservice' => 5, 'outtemplate' => 3, 'media' => 2],
            ['period' => 202612, 'inbound' => 7, 'outservice' => 6, 'outtemplate' => 0, 'media' => 1],
        ], $usage);
    }

    /**
     * Saving logs a settings change for the WhatsApp tab.
     *
     * @return void
     */
    public function test_save_triggers_the_settings_updated_event(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();

        admin_settings_service::save_whatsapp_settings(self::submission(), []);

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\settings_updated
        ));
        $this->assertCount(1, $events);
        $this->assertSame('whatsapp', $events[0]->other['tab']);
    }

    /**
     * The form defaults carry the saved values, the visible roles and no secret.
     *
     * @return void
     */
    public function test_form_defaults(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), [5]);
        $roles = [['id' => 3, 'shortname' => 'editingteacher', 'name' => 'Teacher'],
            ['id' => 5, 'shortname' => 'student', 'name' => 'Student']];

        $defaults = admin_settings_service::whatsapp_form_defaults(admin_settings_service::get_whatsapp_settings(), $roles);

        $this->assertSame('123456789012345', $defaults['whatsapp_phone_number_id']);
        $this->assertSame('573001234567', $defaults['whatsapp_display_number']);
        $this->assertSame('131050, 131049', $defaults['whatsapp_optout_error_codes']);
        $this->assertSame(0, $defaults['whatsapp_role_visible_3']);
        $this->assertSame(1, $defaults['whatsapp_role_visible_5']);
        $this->assertSame(1, $defaults['whatsapp_staff_tools']);
        $this->assertSame('noncritical', $defaults['whatsapp_staff_writes']);
        $this->assertSame(10, $defaults['whatsapp_staff_link_expiry']);
        $this->assertSame(1, $defaults['whatsapp_require_pin']);
        $this->assertArrayNotHasKey('whatsapp_enabled', $defaults, 'The switch of the card header is not in the form');
        foreach (['whatsapp_access_token', 'whatsapp_app_secret', 'whatsapp_verify_token'] as $secret) {
            $this->assertArrayNotHasKey($secret, $defaults);
        }
    }

    /**
     * Without the credentials the check reports it and calls nothing.
     *
     * @return void
     */
    public function test_health_check_without_configuration_calls_nothing(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $fake = new fake_cloud_api_client();
        cloud_api_client::set_instance_for_testing($fake);

        $result = admin_settings_service::check_whatsapp_connection();

        $this->assertSame('not_configured', $result['status']);
        $this->assertSame([], $fake->calls);
    }

    /**
     * A successful check reports the verified name of the number, escaped in the message.
     *
     * @return void
     */
    public function test_health_check_success(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), []);
        $fake = new fake_cloud_api_client();
        $fake->responses['health_check'] = ['id' => '123456789012345', 'verified_name' => '<b>Inst</b>',
            'display_phone_number' => '+57 300 123 4567'];
        cloud_api_client::set_instance_for_testing($fake);

        $result = admin_settings_service::check_whatsapp_connection();
        [$message, $type] = admin_settings_service::describe_whatsapp_health($result);

        $this->assertSame('ok', $result['status']);
        $this->assertCount(1, $fake->calls_to('health_check'));
        $this->assertSame(notification::NOTIFY_SUCCESS, $type);
        $this->assertStringContainsString('&lt;b&gt;Inst&lt;/b&gt;', $message);
        $this->assertStringNotContainsString('<b>Inst</b>', $message);
    }

    /**
     * A failed check reports only the HTTP status and the Meta error code, never the text Meta answered.
     *
     * @return void
     */
    public function test_health_check_failure_shows_codes_only(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), []);
        $fake = new fake_cloud_api_client();
        $fake->responses['health_check'] = new cloud_api_exception(401, 190, 'Error validating access token: <secret detail>');
        cloud_api_client::set_instance_for_testing($fake);

        $result = admin_settings_service::check_whatsapp_connection();
        [$message, $type] = admin_settings_service::describe_whatsapp_health($result);

        $this->assertSame(['status' => 'failed', 'name' => '', 'httpcode' => 401, 'metacode' => 190], $result);
        $this->assertSame(notification::NOTIFY_ERROR, $type);
        $this->assertStringContainsString('401', $message);
        $this->assertStringContainsString('190', $message);
        $this->assertStringNotContainsString('validating', $message);
        $this->assertStringNotContainsString('secret detail', $message);
    }

    /**
     * Any other failure of the request (network, invalid settings) is reported as a failure without detail.
     *
     * @return void
     */
    public function test_health_check_unexpected_failure_is_reported_without_detail(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), []);
        $fake = new fake_cloud_api_client();
        $fake->responses['health_check'] = new \moodle_exception('generalexceptionmessage', 'error', '', 'curl detail');
        cloud_api_client::set_instance_for_testing($fake);

        $result = admin_settings_service::check_whatsapp_connection();
        [$message] = admin_settings_service::describe_whatsapp_health($result);

        $this->assertSame(['status' => 'failed', 'name' => '', 'httpcode' => 0, 'metacode' => 0], $result);
        $this->assertStringNotContainsString('curl detail', $message);
    }

    /**
     * Only site administrators can run the check: anyone else is refused before any call.
     *
     * @return void
     */
    public function test_health_check_is_only_for_administrators(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_settings_service::save_whatsapp_settings(self::submission(), []);
        $fake = new fake_cloud_api_client();
        cloud_api_client::set_instance_for_testing($fake);
        $this->setUser($this->getDataGenerator()->create_user());

        try {
            admin_settings_service::check_whatsapp_connection();
            $this->fail('A user without moodle/site:config must not run the check');
        } catch (\required_capability_exception $e) {
            $this->assertSame([], $fake->calls);
        }
    }
}
