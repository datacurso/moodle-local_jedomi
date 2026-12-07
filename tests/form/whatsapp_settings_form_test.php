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

namespace local_jedomi\form;

use local_jedomi\local\service\admin_settings_service;
use local_jedomi\whatsapp\manager;

/**
 * Tests for the WhatsApp form of the Integrations tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\whatsapp_settings_form
 */
final class whatsapp_settings_form_test extends \advanced_testcase {
    /** @var array Roles the form is built with. */
    private const ROLES = [
        ['id' => 3, 'shortname' => 'editingteacher', 'name' => 'Teacher'],
        ['id' => 5, 'shortname' => 'student', 'name' => 'Student'],
    ];

    /**
     * Valid values for every field, with the channel off and no secret typed.
     *
     * @return array
     */
    private static function valid_submission(): array {
        return [
            'whatsapp_phone_number_id' => '123456789012345',
            'whatsapp_waba_id' => '987654321098765',
            'whatsapp_access_token' => '',
            'whatsapp_app_secret' => '',
            'whatsapp_verify_token' => '',
            'whatsapp_graph_api_version' => 'v25.0',
            'whatsapp_processing_mode' => manager::PROCESSING_INLINE,
            'whatsapp_display_number' => '+57 300 123 4567',
            'whatsapp_escalation_contact' => 'soporte@inst.example',
            'whatsapp_template_grade_posted' => 'grade_posted',
            'whatsapp_template_reply_ready' => 'reply_ready',
            'whatsapp_template_language' => 'es',
            'whatsapp_monthly_cap' => 0,
            'whatsapp_optout_error_codes' => '131050',
            'whatsapp_rate_limit' => 30,
            'whatsapp_cooldown' => 5,
            'whatsapp_max_turns' => 10,
            'whatsapp_gateway_timeout' => 45,
            'whatsapp_staff_tools' => 1,
            'whatsapp_staff_writes' => 'noncritical',
            'whatsapp_staff_link_expiry' => 7,
            'whatsapp_require_pin' => 1,
            'whatsapp_role_visible_3' => 0,
            'whatsapp_role_visible_5' => 1,
        ];
    }

    /**
     * Form with no secret saved, unless told otherwise.
     *
     * @param bool $secretsset Whether the access token, the App Secret and the verify token are saved.
     * @return whatsapp_settings_form
     */
    private function form(bool $secretsset = false): whatsapp_settings_form {
        return new whatsapp_settings_form(null, [
            'roles' => self::ROLES,
            'secretsset' => [
                'whatsapp_access_token' => $secretsset,
                'whatsapp_app_secret' => $secretsset,
                'whatsapp_verify_token' => $secretsset,
            ],
        ]);
    }

    /**
     * A valid submission returns its values and the visible roles.
     *
     * @return void
     */
    public function test_valid_submission_is_returned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        whatsapp_settings_form::mock_submit(self::valid_submission());

        $data = $this->form()->get_data();

        $this->assertNotNull($data);
        $this->assertSame('123456789012345', $data->whatsapp_phone_number_id);
        $this->assertSame(45, (int) $data->whatsapp_gateway_timeout);
        $this->assertSame([5], whatsapp_settings_form::visible_role_ids($data, self::ROLES));
        $settings = whatsapp_settings_form::settings($data);
        $this->assertTrue($settings['staff_tools']);
        $this->assertSame('noncritical', $settings['staff_writes']);
        $this->assertSame(7, $settings['staff_link_expiry']);
        $this->assertTrue($settings['require_pin']);
        $this->assertFalse(whatsapp_settings_form::settings((object) [])['require_pin'], 'Off when not sent');
        $this->assertEmpty($data->whatsapphealthcheck ?? '');
    }

    /**
     * Optional fields left empty restore their defaults, so they are accepted.
     *
     * @return void
     */
    public function test_optional_fields_can_be_left_empty(): void {
        $this->resetAfterTest();
        $form = $this->form();
        $data = [
            'whatsapp_graph_api_version' => '',
            'whatsapp_display_number' => '',
            'whatsapp_escalation_contact' => '',
            'whatsapp_template_grade_posted' => '',
            'whatsapp_template_reply_ready' => '',
            'whatsapp_template_language' => '',
            'whatsapp_optout_error_codes' => '',
        ] + self::valid_submission();

        $this->assertSame([], $form->validation($data, []));
    }

    /**
     * Invalid values of each field.
     *
     * @return array
     */
    public static function invalid_value_provider(): array {
        return [
            'phone number ID with letters' => ['whatsapp_phone_number_id', '12345abc'],
            'WABA ID with a dash' => ['whatsapp_waba_id', '9876-5432'],
            'display number too short' => ['whatsapp_display_number', '+57 300'],
            'display number with letters' => ['whatsapp_display_number', '57300ABC4567'],
            'display number starting with 0' => ['whatsapp_display_number', '0573001234567'],
            'graph version without minor' => ['whatsapp_graph_api_version', 'v25'],
            'graph version without v' => ['whatsapp_graph_api_version', '25.0'],
            'negative monthly cap' => ['whatsapp_monthly_cap', -1],
            'opt-out code that is not a number' => ['whatsapp_optout_error_codes', '131050, blocked'],
            'contact longer than 200 characters' => ['whatsapp_escalation_contact', str_repeat('x', 201)],
            'template name with capitals and spaces' => ['whatsapp_template_grade_posted', 'Grade Posted'],
            'template language that is not a code' => ['whatsapp_template_language', 'spanish'],
            'unknown processing mode' => ['whatsapp_processing_mode', 'cron'],
            'rate limit above 1000' => ['whatsapp_rate_limit', 1001],
            'negative cooldown' => ['whatsapp_cooldown', -1],
            'zero max turns' => ['whatsapp_max_turns', 0],
            'timeout below 5' => ['whatsapp_gateway_timeout', 4],
            'unknown staff writes' => ['whatsapp_staff_writes', 'everything'],
            'staff link expiry of 0 days' => ['whatsapp_staff_link_expiry', 0],
            'staff link expiry above 30 days' => ['whatsapp_staff_link_expiry', 31],
        ];
    }

    /**
     * Each invalid value gets an error on its own field.
     *
     * @dataProvider invalid_value_provider
     * @param string $field Field name.
     * @param mixed $value Submitted value.
     * @return void
     */
    public function test_invalid_values_are_rejected(string $field, $value): void {
        $this->resetAfterTest();

        $errors = $this->form()->validation([$field => $value] + self::valid_submission(), []);

        $this->assertSame([$field], array_keys($errors));
    }

    /**
     * The edge values of the free fields are accepted: 15 digits, 200 characters, several codes, a regional language.
     *
     * @return void
     */
    public function test_edge_values_are_accepted(): void {
        $this->resetAfterTest();
        $data = [
            'whatsapp_display_number' => '123456789012345',
            'whatsapp_escalation_contact' => str_repeat('x', 200),
            'whatsapp_optout_error_codes' => '131050, 131049 131026',
            'whatsapp_template_language' => 'es_MX',
            'whatsapp_graph_api_version' => 'v26.1',
            'whatsapp_monthly_cap' => 500,
            'whatsapp_processing_mode' => manager::PROCESSING_QUEUE,
        ] + self::valid_submission();

        $this->assertSame([], $this->form()->validation($data, []));
    }

    /**
     * The channel is turned on and off with the switch in the header of the WhatsApp card, saved at once like the
     * Telegram one: the form has no enable checkbox, does not validate it and does not return it, so saving the form
     * keeps the state of the switch.
     *
     * @return void
     */
    public function test_the_enable_switch_is_not_part_of_the_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->assertStringNotContainsString('name="whatsapp_enabled"', $this->form()->render());
        $this->assertSame([], $this->form()->validation(['whatsapp_enabled' => 1] + self::valid_submission(), []));
        $this->assertArrayNotHasKey('enabled', whatsapp_settings_form::settings((object) ['whatsapp_enabled' => 1]));
    }

    /**
     * Secrets are write-only: the rendered form never carries a saved secret, and says it is saved instead.
     *
     * @return void
     */
    public function test_saved_secrets_are_never_written_into_the_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        manager::set_access_token('EAAG-real-access-token');
        manager::set_app_secret('real-app-secret-value');
        manager::set_verify_token('real-verify-token-value');
        $settings = admin_settings_service::get_whatsapp_settings();
        $form = new whatsapp_settings_form(null, ['roles' => self::ROLES, 'secretsset' => $settings['secrets_set']]);

        $form->set_data(admin_settings_service::whatsapp_form_defaults($settings, self::ROLES));
        $html = $form->render();

        foreach (['EAAG-real-access-token', 'real-app-secret-value', 'real-verify-token-value'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringContainsString(get_string('whatsapp_secret_placeholder_saved', 'local_jedomi'), $html);
    }

    /**
     * The saved Cloud API data is deleted with a no-submit danger button that asks for confirmation, offered only when
     * some of it is saved, with its own help icon; the former checkbox is gone and the form no longer deletes anything.
     *
     * @return void
     */
    public function test_delete_cloud_api_data_is_a_confirmed_button_offered_only_when_saved(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $without = new whatsapp_settings_form(null, ['roles' => self::ROLES, 'secretsset' => [], 'credentialsset' => false]);
        $with = new whatsapp_settings_form(null, ['roles' => self::ROLES, 'secretsset' => [], 'credentialsset' => true]);

        $this->assertStringNotContainsString('name="whatsappdeletecredentials"', $without->render());
        $html = $with->render();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="whatsappdeletecredentials"[^>]*data-no-submit="1"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input[^>]*class="[^"]*btn-danger[^"]*"[^>]*name="whatsappdeletecredentials"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="whatsappdeletecredentials"[^>]*data-action="local_jedomi\/admin\/integrations\/confirm"/',
            $html
        );
        $this->assertStringContainsString(s(get_string('whatsapp_delete_credentials_confirm', 'local_jedomi')), $html);
        $this->assertStringNotContainsString('name="whatsapp_delete_credentials"', $html);
        $this->assertMatchesRegularExpression(
            '/name="whatsappdeletecredentials"(?:(?!<input).)*?data-toggle="popover"(?:(?!<input).)*?'
                . preg_quote(s(get_string('whatsapp_delete_credentials', 'local_jedomi')), '/') . '/s',
            $html,
            'The delete button shows its help beside it'
        );
        $this->assertArrayNotHasKey('delete_credentials', whatsapp_settings_form::settings((object) [
            'whatsapp_delete_credentials' => 1,
        ]));
    }

    /**
     * The connection check is a no-submit button: it does not save, nor validate, the form.
     *
     * @return void
     */
    public function test_health_check_button_does_not_submit_the_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        whatsapp_settings_form::mock_submit([
            'whatsapp_rate_limit' => 99999,
            'whatsapphealthcheck' => get_string('whatsapp_health_check', 'local_jedomi'),
        ] + self::valid_submission());

        $form = $this->form();

        $this->assertNull($form->get_data(), 'The rest of the form is neither validated nor saved');
        ob_start();
        $form->display();
        $html = ob_get_clean();
        $this->assertMatchesRegularExpression('/<input[^>]*name="whatsapphealthcheck"[^>]*data-no-submit="1"/', $html);
    }

    /**
     * The connection check shows its help icon beside it, like the other action buttons, instead of a loose line.
     *
     * @return void
     */
    public function test_health_check_button_has_its_help_beside_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->form()->render();

        $this->assertMatchesRegularExpression(
            '/name="whatsapphealthcheck"(?:(?!<input).)*?data-toggle="popover"(?:(?!<input).)*?'
                . preg_quote(s(get_string('whatsapp_health_check', 'local_jedomi')), '/') . '/s',
            $html
        );
        $this->assertStringNotContainsString('whatsapphealthcheck_desc', $html);
    }
}
