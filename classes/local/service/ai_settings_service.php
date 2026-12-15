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

use local_jedomi\ai\ai_service;
use local_jedomi\ai\client;
use local_jedomi\ai\custom_endpoint;
use local_jedomi\ai\model_settings;
use local_jedomi\datacurso\license;
use local_jedomi\datacurso\license_region;
use local_jedomi\local\secret_store;
use local_jedomi\plugin_state;

/**
 * Settings of the "AI service" tab: the service Jedomi talks to, Datacurso or an OpenAI-compatible custom one.
 *
 * With Datacurso, the fields are the license key (saved encrypted, and shown back in the masked field; an empty field
 * keeps the saved key), the chat model, a switch per feature (files and images, audio, voice conversation) with the model
 * of each (and the voice) from the catalogue of {@see model_settings}, and the max tokens. With the custom service, the
 * service has an address, an API key (never sent back to the page: an empty field keeps the saved key), "Allow HTTP
 * for local models" and a "Verify connection" button. Saving requires the address and key to be the last verified
 * pair. Below them: the chat model, then a switch per feature (images, documents, audio and voice) whose fields are
 * required only while it is on; then the max tokens and the context window. The AI request timeout (ai_timeout) closes
 * the list. This class validates and saves a submission; the form only draws the fields.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_settings_service {
    /** @var string Component whose config stores the values. */
    private const COMPONENT = 'local_jedomi';

    /** @var string Pattern of a model or voice id of the custom service: no spaces or markup, up to 200 characters. */
    public const CUSTOM_ID_PATTERN = '~^[A-Za-z0-9._:/@+\-]{1,200}\z~';

    /**
     * @var array<string, array{label: string, fields: string[]}> Feature switches of the custom service, in the order of
     *      the page: the string of their label column and the fields shown, and required, only while they are on.
     */
    public const CUSTOM_SWITCHES = [
        'custom_files_enabled' => ['label' => 'custom_files_processing', 'fields' => ['custom_vision_model']],
        'custom_documents_enabled' => ['label' => 'custom_documents_processing', 'fields' => ['custom_docservice_url']],
        'custom_audio_enabled' => ['label' => 'custom_audio_processing', 'fields' => ['custom_audio_model']],
        'custom_voice_enabled' => [
            'label' => 'custom_voice_conversation',
            'fields' => ['custom_speech_model', 'custom_speech_voice'],
        ],
    ];

    /** @var array<string, string> Capability of the model of each feature switch of the Datacurso service. */
    public const DATACURSO_SWITCHES = [
        'files_enabled' => model_settings::CAPABILITY_VISION,
        'audio_enabled' => model_settings::CAPABILITY_AUDIO,
    ];

    /** @var string[] Model and voice id fields of the custom service that hang from a switch. */
    public const CUSTOM_ID_FIELDS = ['custom_vision_model', 'custom_audio_model', 'custom_speech_model', 'custom_speech_voice'];

    /** @var int Smallest context window accepted, in tokens. */
    public const MIN_CONTEXT_WINDOW = 1024;

    /** @var int Largest context window accepted, in tokens. */
    public const MAX_CONTEXT_WINDOW = 10000000;

    /**
     * Values Jedomi uses now, to prefill the form. The saved license of Datacurso goes back to the page, in its masked
     * field; the API key of the custom service never does.
     *
     * @return array<string, mixed>
     */
    public static function get_data(): array {
        $url = ai_service::get_custom_url();
        $data = [
            'enabled' => (int) plugin_state::is_enabled(),
            ai_service::CONFIG => ai_service::get_active(),
            'custom_gateway_url' => $url,
            'custom_allow_http' => (int) ai_service::allows_custom_http(),
            'custom_verified' => (int) ($url !== '' && ai_service::is_verified($url, ai_service::get_custom_key())),
        ];
        foreach (ai_service::CUSTOM_MODEL_SETTINGS as $capability => $field) {
            $data[$field] = ai_service::get_custom_model($capability);
        }
        $data['custom_speech_voice'] = ai_service::get_custom_voice();
        foreach (array_keys(self::CUSTOM_SWITCHES) as $switch) {
            $data[$switch] = (int) model_settings::is_custom_switch_on($switch);
        }
        $data['custom_docservice_url'] = ai_service::get_docservice_url();
        $maxtokens = trim((string) get_config(self::COMPONENT, 'custom_max_tokens'));
        $data['custom_max_tokens'] = $maxtokens !== ''
            ? $maxtokens
            : (string) ai_service::default_custom_max_tokens(ai_service::get_custom_context_window());
        $data['custom_context_window'] = trim((string) get_config(self::COMPONENT, 'custom_context_window'));
        $data['ai_timeout'] = client::configured_timeout();
        return $data + ['datacurso_license_key' => license::get_key()] + self::get_datacurso_data();
    }

    /**
     * Values of the Datacurso fields now: the models, the switches, the voice of the speech model in use and the max
     * tokens.
     *
     * @return array<string, mixed>
     */
    private static function get_datacurso_data(): array {
        $data = [
            'files_enabled' => (int) model_settings::is_switch_on('files_enabled', true),
            'audio_enabled' => (int) model_settings::is_switch_on('audio_enabled', true),
            'voice_enabled' => (int) model_settings::is_switch_on('voice_enabled', true),
        ];
        foreach (model_settings::MODEL_SETTINGS as $capability => $field) {
            $data[$field] = model_settings::get_configured_model($capability);
        }
        $data[model_settings::voice_field($data['speech_model'])] = model_settings::get_configured_voice();
        $data['max_tokens'] = (string) model_settings::get_configured_max_tokens();
        return $data;
    }

    /**
     * Validate the connection, the chat model, the fields of the switches that are on, the token fields and the timeout.
     *
     * @param array $data Submitted form data.
     * @return array<string, string> Error messages keyed by element name; empty when valid.
     */
    public static function validate(array $data): array {
        $errors = self::selected_service($data) === ai_service::DATACURSO
            ? self::validate_datacurso($data)
            : self::validate_custom($data);
        // A submission without the timeout (an older caller) keeps the saved value.
        if (array_key_exists('ai_timeout', $data) && self::parse_timeout($data['ai_timeout']) === null) {
            $errors['ai_timeout'] = get_string('error_invalid_ai_timeout', self::COMPONENT);
        }
        return $errors;
    }

    /**
     * Service chosen in a submission.
     *
     * @param array|\stdClass $data Submitted form data.
     * @return string ai_service::DATACURSO or ai_service::CUSTOM (also when the field is missing or has any other value).
     */
    public static function selected_service(array|\stdClass $data): string {
        $data = (array) $data;
        return ($data[ai_service::CONFIG] ?? '') === ai_service::DATACURSO ? ai_service::DATACURSO : ai_service::CUSTOM;
    }

    /**
     * Validate the Datacurso service: a license key is needed, typed now or saved before; the models must be in the
     * catalogue (those behind a switch that is off are not checked), the voice conversation needs audio and one of the
     * voices of its model, and the max tokens must be a whole number. A field missing from the submission (an older
     * caller) keeps its saved value.
     *
     * @param array $data Submitted form data.
     * @return array Error messages keyed by element name; empty when valid.
     */
    private static function validate_datacurso(array $data): array {
        $errors = [];
        if (trim((string) ($data['datacurso_license_key'] ?? '')) === '' && !license::has_key()) {
            $errors['datacurso_license_key'] = get_string('error_datacurso_license_required', self::COMPONENT);
        }
        $invalid = get_string('error_invalid_model', self::COMPONENT);
        if (array_key_exists('model', $data) && !model_settings::is_available(trim((string) $data['model']))) {
            $errors['model'] = $invalid;
        }
        foreach (self::DATACURSO_SWITCHES as $switch => $capability) {
            $field = model_settings::MODEL_SETTINGS[$capability];
            if (
                !empty($data[$switch]) && array_key_exists($field, $data)
                && !model_settings::is_available(trim((string) $data[$field]), $capability)
            ) {
                $errors[$field] = $invalid;
            }
        }
        $errors += self::validate_datacurso_voice($data);
        if (array_key_exists('max_tokens', $data) && !preg_match('/^\d+$/', trim((string) $data['max_tokens']))) {
            $errors['max_tokens'] = get_string('error_invalid_max_tokens', self::COMPONENT);
        }
        return $errors;
    }

    /**
     * Validate the voice conversation of Datacurso: it needs audio processing, a listed speech model and a voice of it.
     *
     * @param array $data Submitted form data.
     * @return array<string, string> Error messages keyed by element name; empty when valid or switched off.
     */
    private static function validate_datacurso_voice(array $data): array {
        if (empty($data['voice_enabled'])) {
            return [];
        }
        if (empty($data['audio_enabled'])) {
            return ['voice_enabled' => get_string('error_voice_requires_audio', self::COMPONENT)];
        }
        if (!array_key_exists('speech_model', $data)) {
            return [];
        }
        $model = trim((string) $data['speech_model']);
        if (!model_settings::is_available($model, model_settings::CAPABILITY_SPEECH)) {
            return ['speech_model' => get_string('error_invalid_model', self::COMPONENT)];
        }
        $field = model_settings::voice_field($model);
        if (array_key_exists($field, $data) && !in_array(trim((string) $data[$field]), model_settings::get_voices($model), true)) {
            return [$field => get_string('error_invalid_voice', self::COMPONENT)];
        }
        return [];
    }

    /**
     * AI request timeout of a submission.
     *
     * @param mixed $value Submitted value.
     * @return int|null Seconds, or null when it is not a whole number within the accepted range.
     */
    public static function parse_timeout($value): ?int {
        $value = trim((string) $value);
        if (!preg_match('/^\d+$/', $value) || (int) $value < client::MIN_TIMEOUT || (int) $value > client::MAX_TIMEOUT) {
            return null;
        }
        return (int) $value;
    }

    /**
     * Validate the fields of the custom service: the connection, the chat model, the fields of the switches that are on
     * and the token fields.
     *
     * @param array $data Submitted form data.
     * @return array Error messages keyed by element name; empty when valid.
     */
    private static function validate_custom(array $data): array {
        $errors = self::validate_connection($data);
        if (!empty($errors)) {
            return $errors;
        }
        $model = trim((string) ($data['custom_model'] ?? ''));
        if ($model === '') {
            $errors['custom_model'] = get_string('error_custom_model_required', self::COMPONENT);
        } else if (!preg_match(self::CUSTOM_ID_PATTERN, $model)) {
            $errors['custom_model'] = get_string('error_custom_model_invalid', self::COMPONENT);
        }
        $errors += self::validate_switches($data);
        if (!isset($errors['custom_model'])) {
            $errors += self::validate_tokens($data, $model);
        }
        return $errors;
    }

    /**
     * Validate the connection of the custom service: an allowed address, a key and the verified pair.
     *
     * @param array $data Submitted form data.
     * @return array The first error, keyed by element name; empty when valid.
     */
    private static function validate_connection(array $data): array {
        $url = custom_endpoint::normalise((string) ($data['custom_gateway_url'] ?? ''));
        $refused = custom_endpoint::check($url, !empty($data['custom_allow_http']));
        if ($refused !== null) {
            return ['custom_gateway_url' => get_string('custom_verify_' . $refused, self::COMPONENT)];
        }
        $key = ai_service::effective_key($url, (string) ($data['custom_api_key'] ?? ''));
        if ($key === null) {
            return ['custom_api_key' => get_string('custom_verify_key_required', self::COMPONENT)];
        }
        if (!ai_service::is_verified($url, $key)) {
            return ['custom_gateway_url' => get_string('error_custom_not_verified', self::COMPONENT)];
        }
        return [];
    }

    /**
     * Validate the fields of each switch that is on, which are then required, and the switches that need another one:
     * the voice conversation needs audio (the user is transcribed) and documents need images (the vision model reads
     * the pages). The error of a switch replaces those of its own fields.
     *
     * @param array $data Submitted form data.
     * @return array Error messages keyed by element name; empty when valid.
     */
    private static function validate_switches(array $data): array {
        $errors = [];
        foreach (self::CUSTOM_SWITCHES as $switch => $info) {
            if (empty($data[$switch])) {
                continue;
            }
            foreach ($info['fields'] as $field) {
                $errors += $field === 'custom_docservice_url'
                    ? self::validate_docservice_url($data)
                    : self::validate_id($data, $field);
            }
        }
        $needs = [
            'custom_voice_enabled' => ['custom_audio_enabled', 'error_voice_requires_audio'],
            'custom_documents_enabled' => ['custom_files_enabled', 'error_documents_require_vision'],
        ];
        foreach ($needs as $switch => [$needed, $error]) {
            if (!empty($data[$switch]) && empty($data[$needed])) {
                $errors = [$switch => get_string($error, self::COMPONENT)]
                    + array_diff_key($errors, array_flip(self::CUSTOM_SWITCHES[$switch]['fields']));
            }
        }
        return $errors;
    }

    /**
     * Validate a model or voice id field of a switch that is on: required, and a plausible id.
     *
     * @param array $data Submitted form data.
     * @param string $field Field name.
     * @return array The error of the field, or empty.
     */
    private static function validate_id(array $data, string $field): array {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            $error = $field === 'custom_speech_voice' ? 'error_custom_voice_required' : 'error_custom_model_required_switch';
            return [$field => get_string($error, self::COMPONENT)];
        }
        if (!preg_match(self::CUSTOM_ID_PATTERN, $value)) {
            return [$field => get_string('error_custom_model_invalid', self::COMPONENT)];
        }
        return [];
    }

    /**
     * Validate the max tokens and the context window, and that the answer fits in the window: the typed one, or the one
     * detected for the chat model.
     *
     * @param array $data Submitted form data.
     * @param string $model Chat model, already valid.
     * @return array Error messages keyed by element name; empty when valid.
     */
    private static function validate_tokens(array $data, string $model): array {
        $errors = [];
        $maxtokens = trim((string) ($data['custom_max_tokens'] ?? ''));
        if ($maxtokens !== '' && !preg_match('/^-?\d+$/', $maxtokens)) {
            $errors['custom_max_tokens'] = get_string('error_invalid_max_tokens', self::COMPONENT);
        }
        $window = self::parse_context_window((string) ($data['custom_context_window'] ?? ''));
        if ($window === null) {
            $errors['custom_context_window'] = get_string('error_invalid_context_window', self::COMPONENT);
        }
        if (!empty($errors)) {
            return $errors;
        }
        $window = $window > 0 ? $window : ai_service::get_detected_context_window($model);
        if ($window > 0 && self::custom_max_tokens($maxtokens, $window) >= $window) {
            return ['custom_max_tokens' => get_string('error_max_tokens_exceed_context', self::COMPONENT, $window)];
        }
        return [];
    }

    /**
     * Context window of a submission, with the limits validation and saving share.
     *
     * @param string $value Submitted value.
     * @return int|null Tokens; 0 when empty; null when it is not a whole number from MIN_CONTEXT_WINDOW to
     *         MAX_CONTEXT_WINDOW.
     */
    public static function parse_context_window(string $value): ?int {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/^\d+$/', $value) || (int) $value < self::MIN_CONTEXT_WINDOW || (int) $value > self::MAX_CONTEXT_WINDOW) {
            return null;
        }
        return (int) $value;
    }

    /**
     * Validate the address of the document service: required while documents are on, with the policy of the address of
     * the custom service.
     *
     * @param array $data Submitted form data.
     * @return array Error messages keyed by element name; empty when valid.
     */
    public static function validate_docservice_url(array $data): array {
        $url = ai_service::normalise_docservice_url((string) ($data['custom_docservice_url'] ?? ''));
        if ($url === '') {
            return ['custom_docservice_url' => get_string('error_docservice_url_required', self::COMPONENT)];
        }
        $refused = custom_endpoint::check($url, !empty($data['custom_allow_http']));
        if ($refused !== null) {
            return ['custom_docservice_url' => get_string('custom_verify_' . $refused, self::COMPONENT)];
        }
        return [];
    }

    /**
     * Max tokens of the custom service as they are saved: clamped to the accepted range; when empty, the default that
     * fits the context window ({@see ai_service::default_custom_max_tokens()}).
     *
     * @param string $value Submitted value, already checked to be a whole number or empty.
     * @param int $window Context window of the submission, in tokens; 0 when it is not known.
     * @return int
     */
    public static function custom_max_tokens(string $value, int $window): int {
        if ($value === '') {
            return ai_service::default_custom_max_tokens($window);
        }
        return model_settings::clamp_max_tokens((int) $value);
    }

    /**
     * Save the values in the local_jedomi config: the service chosen and its own settings. The Enabled switch goes
     * through plugin_state. An empty key keeps the saved one; the keys are logged masked. A changed value is written to the
     * config log.
     *
     * @param \stdClass $data Validated form data.
     * @return void
     */
    public static function save(\stdClass $data): void {
        if (property_exists($data, 'enabled')) {
            plugin_state::set_enabled(!empty($data->enabled));
        }
        $service = self::selected_service($data);
        self::save_value(ai_service::CONFIG, $service);
        if ($service === ai_service::DATACURSO) {
            self::save_datacurso($data);
        } else {
            self::save_custom($data);
        }
        $timeout = property_exists($data, 'ai_timeout') ? self::parse_timeout($data->ai_timeout) : null;
        if ($timeout !== null) {
            self::save_value('ai_timeout', (string) $timeout);
        }
    }

    /**
     * Save the settings of the Datacurso service: the license key, the models, the switches, the voice and the max
     * tokens. A field missing from the data keeps its saved value; a model that is not in the catalogue is replaced
     * with the default one. The settings of the custom service are left as they are.
     *
     * An empty key keeps the saved one, and so does the saved key sent back by the masked field; a new key is logged
     * masked and makes the region of the license be resolved again.
     *
     * @param \stdClass $data Validated form data.
     * @return void
     */
    private static function save_datacurso(\stdClass $data): void {
        $typed = trim((string) ($data->datacurso_license_key ?? ''));
        if ($typed !== '' && $typed !== license::get_key()) {
            self::save_secret(license::SETTING, $typed);
            license_region::forget();
        }
        if (property_exists($data, 'model')) {
            self::save_model($data, model_settings::CAPABILITY_CHAT);
        }
        foreach (self::DATACURSO_SWITCHES as $switch => $capability) {
            if (property_exists($data, $switch)) {
                self::save_value($switch, empty($data->{$switch}) ? '0' : '1');
            }
            if (property_exists($data, model_settings::MODEL_SETTINGS[$capability])) {
                self::save_model($data, $capability);
            }
        }
        if (property_exists($data, 'voice_enabled')) {
            self::save_value('voice_enabled', empty($data->voice_enabled) ? '0' : '1');
        }
        if (property_exists($data, 'speech_model')) {
            $model = self::save_model($data, model_settings::CAPABILITY_SPEECH);
            $voice = trim((string) ($data->{model_settings::voice_field($model)} ?? ''));
            if (!in_array($voice, model_settings::get_voices($model), true)) {
                $voice = model_settings::get_default_voice($model);
            }
            self::save_value('speech_voice', $voice);
        }
        if (property_exists($data, 'max_tokens')) {
            self::save_value('max_tokens', (string) model_settings::clamp_max_tokens((int) $data->max_tokens));
        }
    }

    /**
     * Save the Datacurso model of a capability, or the default one when the submitted one is not in its list.
     *
     * @param \stdClass $data Validated form data.
     * @param string $capability One of the model_settings::CAPABILITY_* constants.
     * @return string The model saved.
     */
    private static function save_model(\stdClass $data, string $capability): string {
        $field = model_settings::MODEL_SETTINGS[$capability];
        $model = trim((string) ($data->{$field} ?? ''));
        if (!model_settings::is_available($model, $capability)) {
            $model = model_settings::get_default_model($capability);
        }
        self::save_value($field, $model);
        return $model;
    }

    /**
     * Save the settings of the custom service.
     *
     * @param \stdClass $data Validated form data.
     * @return void
     */
    private static function save_custom(\stdClass $data): void {
        $url = custom_endpoint::normalise((string) ($data->custom_gateway_url ?? ''));
        self::save_value('custom_gateway_url', $url);
        self::save_secret('custom_api_key', ai_service::effective_key($url, (string) ($data->custom_api_key ?? '')) ?? '');
        self::save_value('custom_allow_http', empty($data->custom_allow_http) ? '0' : '1');
        self::save_value('custom_model', trim((string) ($data->custom_model ?? '')));
        foreach (array_keys(self::CUSTOM_SWITCHES) as $switch) {
            self::save_value($switch, empty($data->{$switch}) ? '0' : '1');
        }
        // A model behind a switch that is off was not checked: it is kept for later only when it is a valid id.
        foreach (self::CUSTOM_ID_FIELDS as $field) {
            $value = trim((string) ($data->{$field} ?? ''));
            self::save_value($field, preg_match(self::CUSTOM_ID_PATTERN, $value) ? $value : '');
        }
        $docservice = ai_service::normalise_docservice_url((string) ($data->custom_docservice_url ?? ''));
        if ($docservice !== '' && custom_endpoint::check($docservice, !empty($data->custom_allow_http)) !== null) {
            $docservice = '';
        }
        self::save_value('custom_docservice_url', $docservice);
        $window = (int) self::parse_context_window((string) ($data->custom_context_window ?? ''));
        self::save_value('custom_context_window', $window > 0 ? (string) $window : '');
        $known = $window > 0 ? $window : ai_service::get_detected_context_window(trim((string) ($data->custom_model ?? '')));
        $maxtokens = self::custom_max_tokens(trim((string) ($data->custom_max_tokens ?? '')), $known);
        self::save_value('custom_max_tokens', (string) $maxtokens);
    }

    /**
     * Store a secret of local_jedomi encrypted (JEDOMI-SEC-010); a change is written to the config log masked, as Moodle
     * does for passwords. A secret saved in clear text before 1.7.0 is encrypted again without a log row.
     *
     * @param string $name Setting name.
     * @param string $value New value.
     * @return void
     */
    private static function save_secret(string $name, string $value): void {
        $stored = (string) get_config(self::COMPONENT, $name);
        $previous = secret_store::get($name);
        if ($previous === $value && ($value === '' || secret_store::is_encrypted($stored))) {
            return;
        }
        secret_store::set($name, $value);
        if ($previous !== $value) {
            add_to_config_log($name, $previous === '' ? null : '********', $value === '' ? '' : '********', self::COMPONENT);
        }
    }

    /**
     * Store a setting of local_jedomi, writing a config log row only when the value changes. Moodle 4.4 set_config()
     * has no logging argument, so the row is written explicitly.
     *
     * @param string $name Setting name.
     * @param string $value New value.
     * @return void
     */
    private static function save_value(string $name, string $value): void {
        $previous = get_config(self::COMPONENT, $name);
        if ($previous !== false && (string) $previous === $value) {
            return;
        }
        set_config($name, $value, self::COMPONENT);
        add_to_config_log($name, $previous === false ? null : (string) $previous, $value, self::COMPONENT);
    }
}
