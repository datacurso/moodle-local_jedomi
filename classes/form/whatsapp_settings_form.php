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

use local_jedomi\whatsapp\cloud_api_client;
use local_jedomi\whatsapp\manager;
use local_jedomi\whatsapp\templates;
use local_jedomi\whatsapp\whatsapp_limits;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * WhatsApp form of the Integrations tab of the Jedomi settings: Cloud API credentials, templates, limits, the tools of
 * the staff and role access.
 *
 * The access token, the App Secret and the verify token are write-only: the form never shows them, and an empty field
 * keeps the saved value. The channel cannot be turned on while a credential is missing. The Check connection button is
 * a no-submit button: the page handles it on its own, without saving the form.
 *
 * When some Cloud API data is saved, a checkbox deletes all of it (the IDs and the secrets) and turns the channel off.
 *
 * Custom data: roles (array of ['id' => int, 'shortname' => string, 'name' => string]), secretsset (array of bool
 * keyed by secret field name, whether that secret is already saved) and credentialsset (bool, whether any Cloud API
 * datum, ID or secret, is saved).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatsapp_settings_form extends \moodleform {
    use card_sections;

    /** @var string[] Write-only fields. */
    public const SECRET_FIELDS = ['whatsapp_access_token', 'whatsapp_app_secret', 'whatsapp_verify_token'];

    /** @var string[] Fields of the numeric IDs of Meta. */
    private const ID_FIELDS = ['whatsapp_phone_number_id', 'whatsapp_waba_id'];

    /** @var array<string, int[]> Allowed range of each number field, as [min, max]. */
    private const RANGES = [
        'whatsapp_rate_limit' => [0, 1000],
        'whatsapp_cooldown' => [0, 1440],
        'whatsapp_max_turns' => [1, 100],
        'whatsapp_gateway_timeout' => [5, \local_jedomi\messaging\conversation_engine::MAX_AI_TIMEOUT],
        'whatsapp_staff_link_expiry' => [1, 30],
    ];

    /** @var string[] Fields of the range list shown in the Staff section instead of the limits. */
    private const STAFF_RANGE_FIELDS = ['whatsapp_staff_link_expiry'];

    /**
     * Define the form fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $this->add_subsection('whatsappconnectionheader', get_string('whatsapp_connection_heading', 'local_jedomi'));
        $mform->addElement(
            'advcheckbox',
            'whatsapp_enabled',
            get_string('whatsapp_enabled', 'local_jedomi'),
            get_string('whatsapp_enabled_desc', 'local_jedomi')
        );
        foreach (self::ID_FIELDS as $field) {
            $mform->addElement('text', $field, get_string($field, 'local_jedomi'), ['size' => 24, 'inputmode' => 'numeric']);
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->addHelpButton($field, $field, 'local_jedomi');
        }
        $secretsset = $this->_customdata['secretsset'] ?? [];
        foreach (self::SECRET_FIELDS as $field) {
            $placeholder = !empty($secretsset[$field])
                ? get_string('whatsapp_secret_placeholder_saved', 'local_jedomi')
                : get_string('whatsapp_secret_placeholder', 'local_jedomi');
            $mform->addElement(
                'passwordunmask',
                $field,
                get_string($field, 'local_jedomi'),
                ['placeholder' => $placeholder, 'autocomplete' => 'new-password', 'size' => 48]
            );
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->addHelpButton($field, $field, 'local_jedomi');
        }
        if (!empty($this->_customdata['credentialsset'])) {
            $mform->addElement(
                'advcheckbox',
                'whatsapp_delete_credentials',
                get_string('whatsapp_delete_credentials', 'local_jedomi'),
                get_string('whatsapp_delete_credentials_desc', 'local_jedomi')
            );
            foreach (array_merge(self::ID_FIELDS, self::SECRET_FIELDS) as $field) {
                $mform->disabledIf($field, 'whatsapp_delete_credentials', 'checked');
            }
        }
        $mform->addElement('text', 'whatsapp_graph_api_version', get_string('whatsapp_graph_api_version', 'local_jedomi'), [
            'size' => 8,
            'placeholder' => manager::DEFAULT_GRAPH_API_VERSION,
        ]);
        $mform->setType('whatsapp_graph_api_version', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('whatsapp_graph_api_version', 'whatsapp_graph_api_version', 'local_jedomi');
        $mform->addElement('select', 'whatsapp_processing_mode', get_string('whatsapp_processing_mode', 'local_jedomi'), [
            manager::PROCESSING_INLINE => get_string('whatsapp_processing_inline', 'local_jedomi'),
            manager::PROCESSING_QUEUE => get_string('whatsapp_processing_queue', 'local_jedomi'),
        ]);
        $mform->addHelpButton('whatsapp_processing_mode', 'whatsapp_processing_mode', 'local_jedomi');
        // Checking the connection is an action of its own: it does not save, nor validate, the rest of the form.
        $mform->registerNoSubmitButton('whatsapphealthcheck');
        $mform->addElement(
            'submit',
            'whatsapphealthcheck',
            get_string('whatsapp_health_check', 'local_jedomi'),
            ['data-action' => 'local_jedomi/admin/integrations/whatsapp-health-check'],
            false,
            ['customclassoverride' => 'btn-outline-secondary']
        );
        $mform->addElement('static', 'whatsapphealthcheck_desc', '', get_string('whatsapp_health_check_desc', 'local_jedomi'));

        $this->add_subsection('whatsappinstitutionheader', get_string('whatsapp_institution_heading', 'local_jedomi'));
        $mform->addElement('text', 'whatsapp_display_number', get_string('whatsapp_display_number', 'local_jedomi'), [
            'size' => 20,
            'inputmode' => 'tel',
        ]);
        $mform->setType('whatsapp_display_number', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('whatsapp_display_number', 'whatsapp_display_number', 'local_jedomi');
        $mform->addElement('text', 'whatsapp_escalation_contact', get_string('whatsapp_escalation_contact', 'local_jedomi'), [
            'size' => 48,
            'maxlength' => manager::ESCALATION_CONTACT_LENGTH,
        ]);
        $mform->setType('whatsapp_escalation_contact', PARAM_TEXT);
        $mform->addHelpButton('whatsapp_escalation_contact', 'whatsapp_escalation_contact', 'local_jedomi');

        $this->add_subsection('whatsapptemplatesheader', get_string('whatsapp_templates_heading', 'local_jedomi'));
        foreach ([templates::GRADE_POSTED, templates::REPLY_READY] as $template) {
            $field = 'whatsapp_template_' . $template;
            $mform->addElement('text', $field, get_string($field, 'local_jedomi'), ['size' => 32, 'placeholder' => $template]);
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->addHelpButton($field, $field, 'local_jedomi');
        }
        $mform->addElement('text', 'whatsapp_template_language', get_string('whatsapp_template_language', 'local_jedomi'), [
            'size' => 8,
        ]);
        $mform->setType('whatsapp_template_language', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('whatsapp_template_language', 'whatsapp_template_language', 'local_jedomi');

        $this->add_subsection('whatsapplimitsheader', get_string('whatsapp_limits_heading', 'local_jedomi'));
        foreach (array_diff(array_keys(self::RANGES), self::STAFF_RANGE_FIELDS) as $field) {
            $mform->addElement('text', $field, get_string($field, 'local_jedomi'), ['size' => 6]);
            $mform->setType($field, PARAM_INT);
            $mform->addHelpButton($field, $field, 'local_jedomi');
        }
        $mform->addElement('text', 'whatsapp_monthly_cap', get_string('whatsapp_monthly_cap', 'local_jedomi'), ['size' => 6]);
        $mform->setType('whatsapp_monthly_cap', PARAM_INT);
        $mform->addHelpButton('whatsapp_monthly_cap', 'whatsapp_monthly_cap', 'local_jedomi');
        $mform->addElement('text', 'whatsapp_optout_error_codes', get_string('whatsapp_optout_error_codes', 'local_jedomi'), [
            'size' => 24,
        ]);
        $mform->setType('whatsapp_optout_error_codes', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('whatsapp_optout_error_codes', 'whatsapp_optout_error_codes', 'local_jedomi');

        $this->add_subsection('whatsappstaffheader', get_string('whatsapp_staff_heading', 'local_jedomi'));
        $mform->addElement(
            'advcheckbox',
            'whatsapp_staff_tools',
            get_string('whatsapp_staff_tools', 'local_jedomi'),
            get_string('whatsapp_staff_tools_desc', 'local_jedomi')
        );
        $mform->addHelpButton('whatsapp_staff_tools', 'whatsapp_staff_tools', 'local_jedomi');
        $mform->addElement('select', 'whatsapp_staff_writes', get_string('whatsapp_staff_writes', 'local_jedomi'), [
            whatsapp_limits::STAFF_WRITES_NONE => get_string('whatsapp_staff_writes_none', 'local_jedomi'),
            whatsapp_limits::STAFF_WRITES_NONCRITICAL => get_string('whatsapp_staff_writes_noncritical', 'local_jedomi'),
            whatsapp_limits::STAFF_WRITES_ALL => get_string('whatsapp_staff_writes_all', 'local_jedomi'),
        ]);
        $mform->addHelpButton('whatsapp_staff_writes', 'whatsapp_staff_writes', 'local_jedomi');
        $mform->addElement(
            'advcheckbox',
            'whatsapp_require_pin',
            get_string('whatsapp_require_pin', 'local_jedomi'),
            get_string('whatsapp_require_pin_desc', 'local_jedomi')
        );
        $mform->addHelpButton('whatsapp_require_pin', 'whatsapp_require_pin', 'local_jedomi');
        $mform->setDefault('whatsapp_require_pin', 0);
        $mform->addElement(
            'text',
            'whatsapp_staff_link_expiry',
            get_string('whatsapp_staff_link_expiry', 'local_jedomi'),
            ['size' => 4]
        );
        $mform->setType('whatsapp_staff_link_expiry', PARAM_INT);
        $mform->addHelpButton('whatsapp_staff_link_expiry', 'whatsapp_staff_link_expiry', 'local_jedomi');

        $this->add_subsection('whatsappaccessheader', get_string('whatsapp_access_heading', 'local_jedomi'));
        $mform->addElement(
            'static',
            'whatsapp_role_visibility_desc',
            '',
            get_string('whatsapp_role_visibility_desc', 'local_jedomi')
        );
        foreach ($this->_customdata['roles'] ?? [] as $role) {
            $mform->addElement('advcheckbox', 'whatsapp_role_visible_' . $role['id'], $role['name'], $role['shortname']);
            $mform->setDefault('whatsapp_role_visible_' . $role['id'], 1);
        }

        $this->add_action_buttons(false);
    }

    /**
     * Check the format of every field, and that the channel is turned on only with every credential.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $text = static fn(string $field): string => trim((string) ($data[$field] ?? ''));

        foreach (self::ID_FIELDS as $field) {
            if ($text($field) !== '' && preg_match(cloud_api_client::ID_PATTERN, $text($field)) !== 1) {
                $errors[$field] = get_string('whatsapp_error_id', 'local_jedomi');
            }
        }
        $version = $text('whatsapp_graph_api_version');
        if ($version !== '' && !manager::is_valid_graph_api_version($version)) {
            $errors['whatsapp_graph_api_version'] = get_string('whatsapp_error_graph_api_version', 'local_jedomi');
        }
        $mode = $text('whatsapp_processing_mode');
        if (!in_array($mode, [manager::PROCESSING_INLINE, manager::PROCESSING_QUEUE], true)) {
            $errors['whatsapp_processing_mode'] = get_string('whatsapp_error_processing_mode', 'local_jedomi');
        }
        $number = $text('whatsapp_display_number');
        if ($number !== '' && manager::normalise_display_number($number) === null) {
            $errors['whatsapp_display_number'] = get_string('whatsapp_error_display_number', 'local_jedomi');
        }
        if (\core_text::strlen($text('whatsapp_escalation_contact')) > manager::ESCALATION_CONTACT_LENGTH) {
            $errors['whatsapp_escalation_contact'] = get_string(
                'whatsapp_error_escalation_contact',
                'local_jedomi',
                manager::ESCALATION_CONTACT_LENGTH
            );
        }
        foreach ([templates::GRADE_POSTED, templates::REPLY_READY] as $template) {
            $field = 'whatsapp_template_' . $template;
            if ($text($field) !== '' && !manager::is_valid_template_name($text($field))) {
                $errors[$field] = get_string('whatsapp_error_template_name', 'local_jedomi');
            }
        }
        $language = $text('whatsapp_template_language');
        if ($language !== '' && !manager::is_valid_template_language($language)) {
            $errors['whatsapp_template_language'] = get_string('whatsapp_error_template_language', 'local_jedomi');
        }
        foreach (self::RANGES as $field => [$min, $max]) {
            $value = (int) ($data[$field] ?? 0);
            if ($value < $min || $value > $max) {
                $errors[$field] = get_string('error_value_range', 'local_jedomi', ['min' => $min, 'max' => $max]);
            }
        }
        if (!in_array($text('whatsapp_staff_writes'), whatsapp_limits::STAFF_WRITES, true)) {
            $errors['whatsapp_staff_writes'] = get_string('whatsapp_error_staff_writes', 'local_jedomi');
        }
        if ((int) ($data['whatsapp_monthly_cap'] ?? 0) < 0) {
            $errors['whatsapp_monthly_cap'] = get_string('whatsapp_error_monthly_cap', 'local_jedomi');
        }
        if (manager::parse_opt_out_error_codes($text('whatsapp_optout_error_codes')) === null) {
            $errors['whatsapp_optout_error_codes'] = get_string('whatsapp_error_optout_error_codes', 'local_jedomi');
        }
        // Deleting the Cloud API data turns the channel off, whatever the enable checkbox says.
        $deleting = !empty($data['whatsapp_delete_credentials']);
        if (!empty($data['whatsapp_enabled']) && !$deleting && !$this->has_every_credential($data)) {
            $errors['whatsapp_enabled'] = get_string('whatsapp_enable_not_configured', 'local_jedomi');
        }
        return $errors;
    }

    /**
     * Whether every credential is typed now or already saved, so the channel can be turned on.
     *
     * @param array $data Submitted values.
     * @return bool
     */
    private function has_every_credential(array $data): bool {
        foreach (self::ID_FIELDS as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                return false;
            }
        }
        $secretsset = $this->_customdata['secretsset'] ?? [];
        foreach (self::SECRET_FIELDS as $field) {
            if (trim((string) ($data[$field] ?? '')) === '' && empty($secretsset[$field])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Ids of the roles left visible in the submitted data.
     *
     * @param \stdClass $data Data returned by get_data().
     * @param array $roles Roles the form was built with.
     * @return int[]
     */
    public static function visible_role_ids(\stdClass $data, array $roles): array {
        $visible = [];
        foreach ($roles as $role) {
            if (!empty($data->{'whatsapp_role_visible_' . $role['id']})) {
                $visible[] = (int) $role['id'];
            }
        }
        return $visible;
    }

    /**
     * Settings to save from the submitted data, in the shape of admin_settings_service::save_whatsapp_settings().
     *
     * @param \stdClass $data Data returned by get_data().
     * @return array
     */
    public static function settings(\stdClass $data): array {
        $settings = ['enabled' => !empty($data->whatsapp_enabled)];
        $textfields = [
            'phone_number_id', 'waba_id', 'access_token', 'app_secret', 'verify_token', 'graph_api_version',
            'processing_mode', 'display_number', 'escalation_contact', 'template_grade_posted', 'template_reply_ready',
            'template_language', 'optout_error_codes',
        ];
        foreach ($textfields as $name) {
            $settings[$name] = trim((string) ($data->{'whatsapp_' . $name} ?? ''));
        }
        foreach (['monthly_cap', 'rate_limit', 'cooldown', 'max_turns', 'gateway_timeout', 'staff_link_expiry'] as $name) {
            $settings[$name] = (int) ($data->{'whatsapp_' . $name} ?? 0);
        }
        $settings['staff_tools'] = !empty($data->whatsapp_staff_tools);
        $settings['staff_writes'] = trim((string) ($data->whatsapp_staff_writes ?? whatsapp_limits::STAFF_WRITES_NONE));
        $settings['require_pin'] = !empty($data->whatsapp_require_pin);
        $settings['delete_credentials'] = !empty($data->whatsapp_delete_credentials);
        return $settings;
    }
}
