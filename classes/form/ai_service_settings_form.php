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

use local_jedomi\ai\ai_service;
use local_jedomi\ai\client;
use local_jedomi\ai\model_settings;
use local_jedomi\datacurso\license;
use local_jedomi\local\secret_store;
use local_jedomi\local\service\ai_settings_service;
use local_jedomi\local\service\credit_balance_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form of the "AI service" tab of the Jedomi settings: the Enabled switch, the choice of service (custom or Datacurso) and
 * the fields of the one chosen.
 *
 * With Datacurso, the fields are the license key (masked, with the eye toggle, and filled with the saved key; an empty
 * field keeps it), the credit balance of the license, read-only, the chat model, a switch per feature (files and images,
 * audio, voice conversation) whose model (and voice) is shown only while it is on, and the max tokens. The fields of
 * the custom service are hidden.
 *
 * With the custom service, below "Enabled" come the address, the API key (never sent back to the page: an empty field keeps the saved key),
 * "Allow HTTP for local models" and a "Verify connection" button, which calls local_jedomi_verify_custom_service. The
 * rest of the fields appear once the connection is verified (custom_verified): the chat model, then a switch per
 * feature (images, documents, audio and voice) whose fields are shown only while it is on, then the max tokens and the
 * context window. The AI request timeout closes the form. The form only draws the fields: it validates through
 * {@see ai_settings_service::validate()} and the page saves through {@see ai_settings_service::save()}.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_service_settings_form extends \moodleform {
    /** @var string Component whose strings label the fields. */
    private const COMPONENT = 'local_jedomi';

    /**
     * Define the form fields.
     *
     * @return void
     */
    protected function definition(): void {
        global $PAGE;
        $mform = $this->_form;

        $mform->addElement('advcheckbox', 'enabled', get_string('ai_enabled', self::COMPONENT));
        $mform->setType('enabled', PARAM_BOOL);
        $mform->setDefault('enabled', 1);
        $mform->addHelpButton('enabled', 'ai_enabled', self::COMPONENT);

        $mform->addElement('select', ai_service::CONFIG, get_string('ai_service', self::COMPONENT), [
            ai_service::CUSTOM => get_string('ai_service_custom', self::COMPONENT),
            ai_service::DATACURSO => get_string('ai_service_datacurso', self::COMPONENT),
        ]);
        $mform->setType(ai_service::CONFIG, PARAM_ALPHA);
        $mform->setDefault(ai_service::CONFIG, ai_service::get_active());
        $mform->addHelpButton(ai_service::CONFIG, 'ai_service', self::COMPONENT);

        $before = $this->element_names();
        $this->add_connection_fields();
        $this->add_verified_fields();
        foreach (array_diff($this->element_names(), $before) as $field) {
            if ($mform->getElementType($field) !== 'hidden') {
                $mform->hideIf($field, ai_service::CONFIG, 'neq', ai_service::CUSTOM);
            }
        }
        $this->add_datacurso_fields();

        $mform->addElement('text', 'ai_timeout', get_string('ai_timeout', self::COMPONENT), ['size' => 6]);
        $mform->setType('ai_timeout', PARAM_RAW_TRIMMED);
        $mform->setDefault('ai_timeout', client::DEFAULT_TIMEOUT);
        $mform->addHelpButton('ai_timeout', 'ai_timeout', self::COMPONENT);

        $PAGE->requires->js_call_amd('local_jedomi/admin/custom_service', 'init', [[
            'defaultmaxtokens' => model_settings::DEFAULT_MAX_TOKENS,
            'minmaxtokens' => model_settings::MIN_MAX_TOKENS,
        ]]);

        $this->add_action_buttons(false);
    }

    /**
     * Add the fields of the Datacurso service, shown only for Datacurso: the license key, the credit balance, the chat
     * model, the feature switches with their models and voice, and the max tokens.
     *
     * The key field is filled with the saved key by the page (masked, with the eye toggle); it shows a placeholder when
     * none is saved or the saved one cannot be read. The balance is read only when Datacurso is the saved service and a
     * license is saved, so the shop is not asked otherwise.
     *
     * @return void
     */
    private function add_datacurso_fields(): void {
        $mform = $this->_form;
        $before = $this->element_names();
        $this->add_license_fields();

        $this->add_model_select(model_settings::CAPABILITY_CHAT);
        $labels = ['files_enabled' => 'files_processing', 'audio_enabled' => 'audio_processing'];
        foreach (ai_settings_service::DATACURSO_SWITCHES as $switch => $capability) {
            $mform->addElement('advcheckbox', $switch, get_string($labels[$switch], self::COMPONENT), get_string($switch, self::COMPONENT));
            $mform->setType($switch, PARAM_BOOL);
            $mform->setDefault($switch, 1);
            $mform->addHelpButton($switch, $switch, self::COMPONENT);
            $mform->hideIf($this->add_model_select($capability), $switch, 'notchecked');
        }
        $this->add_voice_fields();

        $mform->addElement('text', 'max_tokens', get_string('max_tokens', self::COMPONENT), ['size' => 10]);
        $mform->setType('max_tokens', PARAM_RAW_TRIMMED);
        $mform->setDefault('max_tokens', (string) model_settings::DEFAULT_MAX_TOKENS);
        $mform->addHelpButton('max_tokens', 'max_tokens', self::COMPONENT);

        foreach (array_diff($this->element_names(), $before) as $field) {
            $mform->hideIf($field, ai_service::CONFIG, 'neq', ai_service::DATACURSO);
        }
    }

    /**
     * Add the license key and the credit balance.
     *
     * @return void
     */
    private function add_license_fields(): void {
        $mform = $this->_form;
        if (secret_store::is_unreadable(license::SETTING)) {
            $placeholder = get_string('datacurso_license_key_unreadable', self::COMPONENT);
        } else {
            $placeholder = get_string('datacurso_license_key_placeholder', self::COMPONENT);
        }
        $mform->addElement('passwordunmask', 'datacurso_license_key', get_string('datacurso_license_key', self::COMPONENT), [
            'placeholder' => $placeholder,
            'autocomplete' => 'new-password',
        ]);
        $mform->setType('datacurso_license_key', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('datacurso_license_key', 'datacurso_license_key', self::COMPONENT);

        $balance = ai_service::get_active() === ai_service::DATACURSO ? credit_balance_service::get_balance() : null;
        if ($balance !== null) {
            $text = $balance['status'] === credit_balance_service::STATUS_SUCCESS
                ? get_string('datacurso_balance_value', self::COMPONENT, number_format($balance['balance']))
                : $balance['message'];
            $mform->addElement('static', 'datacurso_balance', get_string('datacurso_balance', self::COMPONENT), s($text));
            $mform->addHelpButton('datacurso_balance', 'datacurso_balance', self::COMPONENT);
        }
    }

    /**
     * Add the model selector of a capability of the Datacurso service, with only the models of that capability.
     *
     * @param string $capability One of the model_settings::CAPABILITY_* constants.
     * @return string Name of the added field.
     */
    private function add_model_select(string $capability): string {
        $mform = $this->_form;
        $field = model_settings::MODEL_SETTINGS[$capability];
        $mform->addElement('select', $field, get_string($field, self::COMPONENT), model_settings::get_available_models($capability));
        $mform->setType($field, PARAM_RAW_TRIMMED);
        $mform->setDefault($field, model_settings::get_default_model($capability));
        $mform->addHelpButton($field, $field, self::COMPONENT);
        return $field;
    }

    /**
     * Add the voice conversation switch, its speech model and one voice selector per speech model, which lists only the
     * voices of its model and shows only while the switch is on and that model is chosen.
     *
     * @return void
     */
    private function add_voice_fields(): void {
        $mform = $this->_form;
        $mform->addElement(
            'advcheckbox',
            'voice_enabled',
            get_string('voice_conversation', self::COMPONENT),
            get_string('voice_enabled', self::COMPONENT)
        );
        $mform->setType('voice_enabled', PARAM_BOOL);
        $mform->setDefault('voice_enabled', 1);
        $mform->addHelpButton('voice_enabled', 'voice_enabled', self::COMPONENT);

        $modelfield = $this->add_model_select(model_settings::CAPABILITY_SPEECH);
        $mform->hideIf($modelfield, 'voice_enabled', 'notchecked');
        foreach (array_keys(model_settings::get_available_models(model_settings::CAPABILITY_SPEECH)) as $model) {
            $field = model_settings::voice_field($model);
            $voices = [];
            foreach (model_settings::get_voices($model) as $voice) {
                $voices[$voice] = str_replace('_', ' ', $voice);
            }
            $mform->addElement('select', $field, get_string('speech_voice', self::COMPONENT), $voices);
            $mform->setType($field, PARAM_RAW_TRIMMED);
            $mform->setDefault($field, model_settings::get_default_voice($model));
            $mform->addHelpButton($field, 'speech_voice', self::COMPONENT);
            $mform->hideIf($field, 'voice_enabled', 'notchecked');
            $mform->hideIf($field, $modelfield, 'neq', $model);
        }
    }

    /**
     * Add the address, the key, HTTP for local models, the verification button and its result.
     *
     * The key field is never filled from the saved value: it shows a placeholder when a key is saved.
     *
     * @return void
     */
    private function add_connection_fields(): void {
        $mform = $this->_form;
        $mform->addElement('text', 'custom_gateway_url', get_string('custom_gateway_url', self::COMPONENT), [
            'size' => 60,
            'placeholder' => 'https://api.openai.com/v1',
        ]);
        $mform->setType('custom_gateway_url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('custom_gateway_url', 'custom_gateway_url', self::COMPONENT);

        // A saved key that cannot be decrypted (the encryption key of the site changed) is not offered as optional.
        $unreadable = secret_store::is_unreadable('custom_api_key');
        if ($unreadable) {
            $placeholder = get_string('custom_api_key_unreadable', self::COMPONENT);
        } else {
            $placeholder = ai_service::get_custom_key() !== ''
                ? get_string('custom_api_key_saved', self::COMPONENT)
                : get_string('custom_api_key_placeholder', self::COMPONENT);
        }
        $mform->addElement('passwordunmask', 'custom_api_key', get_string('custom_api_key', self::COMPONENT), [
            'placeholder' => $placeholder,
            'autocomplete' => 'new-password',
        ]);
        $mform->setType('custom_api_key', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('custom_api_key', 'custom_api_key', self::COMPONENT);
        if ($unreadable) {
            $mform->addElement('static', 'custom_api_key_unreadable', '', \html_writer::div(
                get_string('custom_api_key_unreadable', self::COMPONENT),
                'alert alert-warning mb-0',
                ['role' => 'alert']
            ));
        }

        $mform->addElement('advcheckbox', 'custom_allow_http', '', get_string('custom_allow_http', self::COMPONENT));
        $mform->setType('custom_allow_http', PARAM_BOOL);
        $mform->addHelpButton('custom_allow_http', 'custom_allow_http', self::COMPONENT);

        $mform->addElement('button', 'custom_verify', get_string('custom_verify', self::COMPONENT));
        $mform->addElement(
            'static',
            'custom_verify_status',
            '',
            \html_writer::div('', '', ['data-region' => 'local_jedomi-custom-verify-status', 'aria-live' => 'polite'])
        );
        // Set by the page when the connection is verified; the server checks the verified pair again on saving.
        $mform->addElement('hidden', 'custom_verified', 0);
        $mform->setType('custom_verified', PARAM_INT);
    }

    /**
     * Add the fields shown once the connection is verified: the chat model, the feature switches with their fields, the
     * max tokens and the context window.
     *
     * @return void
     */
    private function add_verified_fields(): void {
        $mform = $this->_form;
        $before = $this->element_names();
        $this->add_text('custom_model', 40);
        foreach (ai_settings_service::CUSTOM_SWITCHES as $switch => $info) {
            $mform->addElement(
                'advcheckbox',
                $switch,
                get_string($info['label'], self::COMPONENT),
                get_string($switch, self::COMPONENT)
            );
            $mform->setType($switch, PARAM_BOOL);
            $mform->addHelpButton($switch, $switch, self::COMPONENT);
            foreach ($info['fields'] as $field) {
                $this->add_text($field, $field === 'custom_docservice_url' ? 60 : 40);
                $mform->hideIf($field, $switch, 'notchecked');
            }
        }
        $mform->getElement('custom_docservice_url')->updateAttributes(['placeholder' => 'https://docs.example.com']);
        $this->add_text('custom_max_tokens', 10);
        $default = ai_service::default_custom_max_tokens(ai_service::get_custom_context_window());
        $mform->setDefault('custom_max_tokens', (string) $default);
        $chatmodel = ai_service::get_custom_model(model_settings::CAPABILITY_CHAT);
        $detected = ai_service::get_detected_context_window($chatmodel);
        $this->add_text('custom_context_window', 10);
        if ($detected > 0) {
            $mform->getElement('custom_context_window')->updateAttributes([
                'placeholder' => get_string('custom_context_window_detected', self::COMPONENT, $detected),
            ]);
        }
        if ($chatmodel !== '' && ai_service::get_custom_context_window() <= 0) {
            // RES-006: without a window the conversation is never trimmed; the warning hides while one is typed.
            $mform->addElement(
                'static',
                'custom_context_window_unknown',
                '',
                \html_writer::div(get_string('custom_context_window_unknown', self::COMPONENT), 'alert alert-warning mb-0')
            );
            $mform->hideIf('custom_context_window_unknown', 'custom_context_window', 'neq', '');
        }

        foreach (array_diff($this->element_names(), $before) as $field) {
            $mform->hideIf($field, 'custom_verified', 'neq', '1');
        }
    }

    /**
     * Add a free-text field with its help button.
     *
     * @param string $field Field name; also the string of its label and help.
     * @param int $size Size of the field.
     * @return void
     */
    private function add_text(string $field, int $size): void {
        $mform = $this->_form;
        $mform->addElement('text', $field, get_string($field, self::COMPONENT), ['size' => $size]);
        $mform->setType($field, PARAM_RAW_TRIMMED);
        $mform->addHelpButton($field, $field, self::COMPONENT);
    }

    /**
     * Names of the elements added so far.
     *
     * @return string[]
     */
    private function element_names(): array {
        $names = [];
        foreach ($this->_form->_elements as $element) {
            $name = $element->getName();
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * Validate through the settings service, which also saves the values.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + ai_settings_service::validate($data);
    }
}
