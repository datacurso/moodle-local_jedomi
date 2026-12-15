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
use local_jedomi\ai\model_settings;
use local_jedomi\datacurso\license;
use local_jedomi\datacurso\license_region;
use local_jedomi\plugin_state;

/**
 * Tests for the AI service settings of the "AI service" tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\ai_settings_service
 */
final class ai_settings_service_test extends \advanced_testcase {
    /**
     * Valid submitted values of the tab, with every feature switch off.
     *
     * @param array $overrides Values replacing the defaults.
     * @return array
     */
    private function valid_data(array $overrides = []): array {
        return array_merge([
            'enabled' => 1,
            'custom_gateway_url' => 'https://api.example.com/v1',
            'custom_api_key' => 'sk-new-key',
            'custom_allow_http' => 0,
            'custom_verified' => 1,
            'custom_model' => 'meta-llama/Llama-3.3-70B-Instruct',
            'custom_files_enabled' => 0,
            'custom_vision_model' => '',
            'custom_documents_enabled' => 0,
            'custom_docservice_url' => '',
            'custom_audio_enabled' => 0,
            'custom_audio_model' => '',
            'custom_voice_enabled' => 0,
            'custom_speech_model' => '',
            'custom_speech_voice' => '',
            'custom_max_tokens' => '',
            'custom_context_window' => '',
            'ai_timeout' => '60',
        ], $overrides);
    }

    /**
     * Allow any public address without resolving it, and remember the address and key of valid_data() as verified.
     *
     * @return void
     */
    private function verify_pair(): void {
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
        ai_service::remember_verified('https://api.example.com', 'sk-new-key');
    }

    /**
     * Valid values pass validation.
     *
     * @return void
     */
    public function test_validation_accepts_valid_values(): void {
        $this->resetAfterTest();
        $this->verify_pair();

        $this->assertSame([], ai_settings_service::validate($this->valid_data()));
    }

    /**
     * The address and key must be the verified pair; a changed address must be verified again.
     *
     * @return void
     */
    public function test_connection_must_be_verified(): void {
        $this->resetAfterTest();
        $this->verify_pair();

        $this->assertSame(
            ['custom_gateway_url' => get_string('error_custom_not_verified', 'local_jedomi')],
            ai_settings_service::validate($this->valid_data(['custom_gateway_url' => 'https://other.example.com']))
        );
        $this->assertSame(
            ['custom_gateway_url' => get_string('error_custom_not_verified', 'local_jedomi')],
            ai_settings_service::validate($this->valid_data(['custom_api_key' => 'sk-other']))
        );
        $this->assertSame(
            ['custom_gateway_url' => get_string('custom_verify_invalid_url', 'local_jedomi')],
            ai_settings_service::validate($this->valid_data(['custom_gateway_url' => 'not a url']))
        );
        $this->assertSame(
            ['custom_gateway_url' => get_string('custom_verify_http_not_allowed', 'local_jedomi')],
            ai_settings_service::validate($this->valid_data(['custom_gateway_url' => 'http://api.example.com']))
        );
    }

    /**
     * An empty key keeps the saved key, but only for the saved address.
     *
     * @return void
     */
    public function test_empty_key_is_accepted_only_for_the_saved_address(): void {
        $this->resetAfterTest();
        $this->verify_pair();
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-new-key', 'local_jedomi');

        $this->assertSame([], ai_settings_service::validate($this->valid_data(['custom_api_key' => ''])));
        $this->assertSame(
            ['custom_api_key' => get_string('custom_verify_key_required', 'local_jedomi')],
            ai_settings_service::validate($this->valid_data([
                'custom_api_key' => '',
                'custom_gateway_url' => 'https://b.example.com',
            ]))
        );
    }

    /**
     * Model ids, switches, tokens and window: invalid values and their errors.
     *
     * @dataProvider bad_values_provider
     * @param array $overrides Submitted values.
     * @param array $expected Expected errors as [field => string key].
     * @return void
     */
    public function test_invalid_values_are_rejected(array $overrides, array $expected): void {
        $this->resetAfterTest();
        $this->verify_pair();

        $errors = ai_settings_service::validate($this->valid_data($overrides));

        $this->assertSame(array_map(static fn(string $key): string => get_string($key, 'local_jedomi'), $expected), $errors);
    }

    /**
     * Invalid values and their errors.
     *
     * @return array
     */
    public static function bad_values_provider(): array {
        return [
            'no chat model' => [['custom_model' => ''], ['custom_model' => 'error_custom_model_required']],
            'spaces in a model' => [['custom_model' => 'my model'], ['custom_model' => 'error_custom_model_invalid']],
            'markup in a model' => [['custom_files_enabled' => 1, 'custom_vision_model' => '<b>x</b>'],
                ['custom_vision_model' => 'error_custom_model_invalid']],
            'images on without a model' => [['custom_files_enabled' => 1],
                ['custom_vision_model' => 'error_custom_model_required_switch']],
            'audio on without a model' => [['custom_audio_enabled' => 1],
                ['custom_audio_model' => 'error_custom_model_required_switch']],
            'voice without audio' => [['custom_voice_enabled' => 1, 'custom_speech_model' => 'tts', 'custom_speech_voice' => 'af'],
                ['custom_voice_enabled' => 'error_voice_requires_audio']],
            'voice without a model' => [['custom_audio_enabled' => 1, 'custom_audio_model' => 'whisper',
                'custom_voice_enabled' => 1, 'custom_speech_voice' => 'af'],
                ['custom_speech_model' => 'error_custom_model_required_switch']],
            'voice without a voice' => [['custom_audio_enabled' => 1, 'custom_audio_model' => 'whisper',
                'custom_voice_enabled' => 1, 'custom_speech_model' => 'tts'],
                ['custom_speech_voice' => 'error_custom_voice_required']],
            'documents without images' => [['custom_documents_enabled' => 1,
                'custom_docservice_url' => 'https://docs.example.com'],
                ['custom_documents_enabled' => 'error_documents_require_vision']],
            'documents without an address' => [['custom_files_enabled' => 1, 'custom_vision_model' => 'vl',
                'custom_documents_enabled' => 1], ['custom_docservice_url' => 'error_docservice_url_required']],
            'documents over public http' => [['custom_files_enabled' => 1, 'custom_vision_model' => 'vl',
                'custom_documents_enabled' => 1, 'custom_docservice_url' => 'http://docs.example.com'],
                ['custom_docservice_url' => 'custom_verify_http_not_allowed']],
            'documents address with a query' => [['custom_files_enabled' => 1, 'custom_vision_model' => 'vl',
                'custom_documents_enabled' => 1, 'custom_docservice_url' => 'https://docs.example.com/?key=1'],
                ['custom_docservice_url' => 'custom_verify_invalid_url']],
            'bad max tokens' => [['custom_max_tokens' => '12.5'], ['custom_max_tokens' => 'error_invalid_max_tokens']],
            'bad context window' => [['custom_context_window' => 'big'],
                ['custom_context_window' => 'error_invalid_context_window']],
            'context window too small' => [['custom_context_window' => '512'],
                ['custom_context_window' => 'error_invalid_context_window']],
            'context window too large' => [['custom_context_window' => '20000000'],
                ['custom_context_window' => 'error_invalid_context_window']],
            'zero timeout' => [['ai_timeout' => '0'], ['ai_timeout' => 'error_invalid_ai_timeout']],
            'negative timeout' => [['ai_timeout' => '-5'], ['ai_timeout' => 'error_invalid_ai_timeout']],
            'text timeout' => [['ai_timeout' => 'soon'], ['ai_timeout' => 'error_invalid_ai_timeout']],
        ];
    }

    /**
     * The timeout is optional in a submission (an older caller keeps the saved value).
     *
     * @return void
     */
    public function test_a_submission_without_timeout_is_valid(): void {
        $this->resetAfterTest();
        $this->verify_pair();
        $data = $this->valid_data();
        unset($data['ai_timeout']);

        $this->assertSame([], ai_settings_service::validate($data));
    }

    /**
     * The answer must fit in the window: the typed one, or the one detected for the chat model.
     *
     * @return void
     */
    public function test_max_tokens_must_fit_in_the_context_window(): void {
        $this->resetAfterTest();
        $this->verify_pair();

        $errors = ai_settings_service::validate($this->valid_data([
            'custom_context_window' => '2048',
            'custom_max_tokens' => '4000',
        ]));

        $this->assertSame(
            ['custom_max_tokens' => get_string('error_max_tokens_exceed_context', 'local_jedomi', 2048)],
            $errors
        );
        $this->assertSame([], ai_settings_service::validate($this->valid_data([
            'custom_context_window' => '2048',
            'custom_max_tokens' => '1000',
        ])));
    }

    /**
     * The window limits are the ones of the service constants.
     *
     * @return void
     */
    public function test_context_window_bounds(): void {
        $this->resetAfterTest();
        $this->verify_pair();

        foreach ([ai_settings_service::MIN_CONTEXT_WINDOW, ai_settings_service::MAX_CONTEXT_WINDOW] as $window) {
            $this->assertArrayNotHasKey(
                'custom_context_window',
                ai_settings_service::validate($this->valid_data(['custom_context_window' => (string) $window]))
            );
        }
        foreach ([ai_settings_service::MIN_CONTEXT_WINDOW - 1, ai_settings_service::MAX_CONTEXT_WINDOW + 1] as $window) {
            $this->assertArrayHasKey(
                'custom_context_window',
                ai_settings_service::validate($this->valid_data(['custom_context_window' => (string) $window]))
            );
        }
    }

    /**
     * The id pattern accepts plausible ids only.
     *
     * @return void
     */
    public function test_custom_id_pattern(): void {
        $this->assertSame(1, preg_match(ai_settings_service::CUSTOM_ID_PATTERN, 'meta-llama/Llama-3.3:70B@x+1'));
        $this->assertSame(0, preg_match(ai_settings_service::CUSTOM_ID_PATTERN, 'two words'));
        $this->assertSame(0, preg_match(ai_settings_service::CUSTOM_ID_PATTERN, str_repeat('a', 201)));
    }

    /**
     * The saved max tokens default to the value that fits the window, and are clamped.
     *
     * @return void
     */
    public function test_custom_max_tokens_default_and_clamp(): void {
        $this->assertSame(ai_service::default_custom_max_tokens(4096), ai_settings_service::custom_max_tokens('', 4096));
        $this->assertSame(
            model_settings::MAX_MAX_TOKENS,
            ai_settings_service::custom_max_tokens('999999', 0)
        );
    }

    /**
     * Saving stores the values, keeps the custom service when none is chosen and applies the Enabled switch through
     * plugin_state.
     *
     * @return void
     */
    public function test_save_persists_values_and_the_enabled_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('ai_service', 'datacurso', 'local_jedomi');

        // A submission that chooses no service is the custom one.
        ai_settings_service::save((object) $this->valid_data([
            'enabled' => 0,
            'custom_vision_model' => ' Qwen/Qwen2.5-VL-7B-Instruct ',
            'custom_max_tokens' => '999999',
            'ai_timeout' => '95',
        ]));

        $this->assertFalse(plugin_state::is_enabled());
        $this->assertSame(ai_service::CUSTOM, get_config('local_jedomi', 'ai_service'));
        $this->assertSame('https://api.example.com/v1', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame('meta-llama/Llama-3.3-70B-Instruct', get_config('local_jedomi', 'custom_model'));
        $this->assertSame('Qwen/Qwen2.5-VL-7B-Instruct', get_config('local_jedomi', 'custom_vision_model'));
        $this->assertSame((string) model_settings::MAX_MAX_TOKENS, get_config('local_jedomi', 'custom_max_tokens'));
        $this->assertSame('0', get_config('local_jedomi', 'custom_allow_http'));
        $this->assertSame('95', get_config('local_jedomi', 'ai_timeout'));

        ai_settings_service::save((object) $this->valid_data(['enabled' => 1]));
        $this->assertTrue(plugin_state::is_enabled());
    }

    /**
     * Choosing Datacurso needs a license key, typed now or saved before; the fields of the custom service are not
     * validated.
     *
     * @return void
     */
    public function test_datacurso_needs_a_license_key(): void {
        $this->resetAfterTest();
        $data = ['ai_service' => 'datacurso', 'ai_timeout' => '60'];

        $errors = ai_settings_service::validate($data);
        $this->assertSame(['datacurso_license_key'], array_keys($errors));
        $this->assertSame(get_string('error_datacurso_license_required', 'local_jedomi'), $errors['datacurso_license_key']);

        $this->assertSame([], ai_settings_service::validate($data + ['datacurso_license_key' => 'lic-1']));
        $this->assertSame(
            ['datacurso_license_key'],
            array_keys(ai_settings_service::validate($data + ['datacurso_license_key' => '   ']))
        );

        \local_jedomi\local\secret_store::set(license::SETTING, 'lic-saved');
        $this->assertSame([], ai_settings_service::validate($data));
        $this->assertSame(
            ['ai_timeout'],
            array_keys(ai_settings_service::validate(['ai_timeout' => 'x'] + $data))
        );
    }

    /**
     * Saving Datacurso keeps the license encrypted, logs it masked once, forgets the region of the old license, and leaves
     * the custom service as it was; an empty key keeps the saved one.
     *
     * @return void
     */
    public function test_save_datacurso_stores_the_license_encrypted_and_masked(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_model', 'llama', 'local_jedomi');
        license_region::remember(true, 'old');

        ai_settings_service::save((object) [
            'enabled' => 1,
            'ai_service' => 'datacurso',
            'datacurso_license_key' => ' lic-secret-1 ',
            'ai_timeout' => '90',
        ]);

        $this->assertSame(ai_service::DATACURSO, ai_service::get_active());
        $this->assertSame('lic-secret-1', license::get_key());
        $this->assertStringNotContainsString('lic-secret', (string) get_config('local_jedomi', license::SETTING));
        $this->assertMatchesRegularExpression('/^sodium:/', (string) get_config('local_jedomi', license::SETTING));
        $this->assertFalse(get_config('local_jedomi', license_region::REGION), 'The region of the old license is forgotten');
        $this->assertSame('https://api.example.com', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame('llama', get_config('local_jedomi', 'custom_model'));
        $this->assertSame('90', get_config('local_jedomi', 'ai_timeout'));
        $logs = $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => license::SETTING]);
        $this->assertCount(1, $logs);
        $this->assertSame('********', reset($logs)->value);

        // Blank keeps the license, and the region it resolved.
        license_region::remember(false, license::fingerprint());
        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => '']);
        $this->assertSame('lic-secret-1', license::get_key());
        $this->assertSame('0', get_config('local_jedomi', license_region::REGION));
        $this->assertCount(1, $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => license::SETTING]));

        // A new key replaces it, still masked.
        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-secret-2']);
        $this->assertSame('lic-secret-2', license::get_key());
        $logs = $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => license::SETTING]);
        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertSame('********', $log->value);
            $this->assertStringNotContainsString('lic-', (string) $log->oldvalue);
        }
    }

    /**
     * Going back to the custom service saves its settings and keeps the license of Datacurso.
     *
     * @return void
     */
    public function test_switching_back_to_custom_keeps_the_license(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->verify_pair();
        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-1']);

        ai_settings_service::save((object) $this->valid_data(['ai_service' => 'custom']));

        $this->assertSame(ai_service::CUSTOM, ai_service::get_active());
        $this->assertSame('https://api.example.com/v1', get_config('local_jedomi', 'custom_gateway_url'));
        $this->assertSame('lic-1', license::get_key());
    }

    /**
     * The form data tell the service in use and the saved license, decrypted, so the masked field shows it.
     *
     * @return void
     */
    public function test_get_data_tells_the_service_and_the_saved_license(): void {
        $this->resetAfterTest();
        $this->assertSame('custom', ai_settings_service::get_data()['ai_service']);
        $this->assertSame('', ai_settings_service::get_data()['datacurso_license_key']);

        set_config('ai_service', 'datacurso', 'local_jedomi');
        \local_jedomi\local\secret_store::set(license::SETTING, 'lic-secret-9');
        $data = ai_settings_service::get_data();

        $this->assertSame('datacurso', $data['ai_service']);
        $this->assertSame('lic-secret-9', $data['datacurso_license_key']);
    }

    /**
     * The form data carry the Datacurso fields with the saved values, or the defaults while nothing is saved.
     *
     * @return void
     */
    public function test_get_data_carries_the_datacurso_fields(): void {
        $this->resetAfterTest();
        $data = ai_settings_service::get_data();
        $this->assertSame(model_settings::DATACURSO_MODEL, $data['model']);
        $this->assertSame(1, $data['files_enabled']);
        $this->assertSame(model_settings::DATACURSO_VISION_MODEL, $data['vision_model']);
        $this->assertSame(1, $data['audio_enabled']);
        $this->assertSame(model_settings::DATACURSO_AUDIO_MODEL, $data['audio_model']);
        $this->assertSame(1, $data['voice_enabled']);
        $this->assertSame(model_settings::DATACURSO_SPEECH_MODEL, $data['speech_model']);
        $this->assertSame('Rafael', $data[model_settings::voice_field(model_settings::DATACURSO_SPEECH_MODEL)]);
        $this->assertSame((string) model_settings::DEFAULT_MAX_TOKENS, $data['max_tokens']);

        set_config('model', 'jedomi/zai-org/GLM-5.3-Flash', 'local_jedomi');
        set_config('files_enabled', '0', 'local_jedomi');
        set_config('speech_model', 'jedomi/Qwen/Qwen3-TTS', 'local_jedomi');
        set_config('speech_voice', 'Dylan', 'local_jedomi');
        set_config('max_tokens', '2048', 'local_jedomi');
        $data = ai_settings_service::get_data();
        $this->assertSame('jedomi/zai-org/GLM-5.3-Flash', $data['model']);
        $this->assertSame(0, $data['files_enabled']);
        $this->assertSame('Dylan', $data['speech_voice_qwen_qwen3_tts']);
        $this->assertSame('2048', $data['max_tokens']);
    }

    /**
     * Valid Datacurso fields; the models must be in the catalogue of their capability, the voice in the list of the
     * chosen speech model, and the max tokens a whole number. The fields of a switch that is off are not checked.
     *
     * @return void
     */
    public function test_datacurso_fields_are_validated(): void {
        $this->resetAfterTest();
        \local_jedomi\local\secret_store::set(license::SETTING, 'lic-1');
        $speech = model_settings::DATACURSO_SPEECH_MODEL;
        $valid = [
            'ai_service' => 'datacurso', 'ai_timeout' => '60', 'model' => model_settings::DATACURSO_MODEL,
            'files_enabled' => 1, 'vision_model' => model_settings::DATACURSO_VISION_MODEL,
            'audio_enabled' => 1, 'audio_model' => model_settings::DATACURSO_AUDIO_MODEL,
            'voice_enabled' => 1, 'speech_model' => $speech, model_settings::voice_field($speech) => 'Diego',
            'max_tokens' => '4096',
        ];
        $this->assertSame([], ai_settings_service::validate($valid));

        $invalid = get_string('error_invalid_model', 'local_jedomi');
        $this->assertSame(['model' => $invalid], ai_settings_service::validate(['model' => 'bogus'] + $valid));
        // A vision model is not a chat model, and an audio model is not a vision model.
        $this->assertSame(
            ['model' => $invalid],
            ai_settings_service::validate(['model' => model_settings::DATACURSO_AUDIO_MODEL] + $valid)
        );
        $this->assertSame(['vision_model' => $invalid], ai_settings_service::validate(
            ['vision_model' => model_settings::DATACURSO_AUDIO_MODEL] + $valid
        ));
        $this->assertSame(['audio_model' => $invalid], ai_settings_service::validate(['audio_model' => 'x'] + $valid));
        $this->assertSame(['speech_model' => $invalid], ai_settings_service::validate(['speech_model' => 'x'] + $valid));
        $this->assertSame(
            [model_settings::voice_field($speech) => get_string('error_invalid_voice', 'local_jedomi')],
            ai_settings_service::validate([model_settings::voice_field($speech) => 'Vivian'] + $valid)
        );
        $this->assertSame(
            ['max_tokens' => get_string('error_invalid_max_tokens', 'local_jedomi')],
            ai_settings_service::validate(['max_tokens' => 'many'] + $valid)
        );
        $this->assertSame(
            ['voice_enabled' => get_string('error_voice_requires_audio', 'local_jedomi')],
            ai_settings_service::validate(['audio_enabled' => 0] + $valid)
        );
        // Models behind a switch that is off are not checked.
        $this->assertSame([], ai_settings_service::validate(['files_enabled' => 0, 'vision_model' => 'x'] + $valid));
        $this->assertSame([], ai_settings_service::validate(
            ['voice_enabled' => 0, 'audio_enabled' => 0, 'audio_model' => 'x', 'speech_model' => 'x'] + $valid
        ));
        // The timeout is shared with the custom service.
        $this->assertSame(['ai_timeout'], array_keys(ai_settings_service::validate(['ai_timeout' => '5'] + $valid)));
    }

    /**
     * Saving Datacurso stores every field under its original config name; the max tokens are clamped, an unlisted
     * value falls back to the default, and the switches are saved as 0 or 1.
     *
     * @return void
     */
    public function test_save_datacurso_stores_the_fields(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qwen = 'jedomi/Qwen/Qwen3-TTS';
        ai_settings_service::save((object) [
            'ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-1', 'ai_timeout' => '90',
            'model' => 'jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017',
            'files_enabled' => 0, 'vision_model' => 'jedomi/Qwen/Qwen3-VL-235B-A22B-Instruct',
            'audio_enabled' => 1, 'audio_model' => 'jedomi/Qwen/Qwen3-ASR-1.7B',
            'voice_enabled' => 1, 'speech_model' => $qwen, model_settings::voice_field($qwen) => 'Ryan',
            'max_tokens' => '999999',
        ]);
        $this->assertSame('jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017', get_config('local_jedomi', 'model'));
        $this->assertSame('0', get_config('local_jedomi', 'files_enabled'));
        $this->assertSame('jedomi/Qwen/Qwen3-VL-235B-A22B-Instruct', get_config('local_jedomi', 'vision_model'));
        $this->assertSame('1', get_config('local_jedomi', 'audio_enabled'));
        $this->assertSame('jedomi/Qwen/Qwen3-ASR-1.7B', get_config('local_jedomi', 'audio_model'));
        $this->assertSame('1', get_config('local_jedomi', 'voice_enabled'));
        $this->assertSame($qwen, get_config('local_jedomi', 'speech_model'));
        $this->assertSame('Ryan', get_config('local_jedomi', 'speech_voice'));
        $this->assertSame((string) model_settings::MAX_MAX_TOKENS, get_config('local_jedomi', 'max_tokens'));
        $this->assertSame('90', get_config('local_jedomi', 'ai_timeout'));
        $this->assertSame('Ryan', model_settings::get_speech_voice());

        ai_settings_service::save((object) [
            'ai_service' => 'datacurso', 'model' => 'bogus', 'speech_model' => 'bogus', 'voice_enabled' => 0,
            'files_enabled' => 1, 'vision_model' => 'bogus', 'max_tokens' => '1',
        ]);
        $this->assertSame(model_settings::DATACURSO_MODEL, get_config('local_jedomi', 'model'));
        $this->assertSame(model_settings::DATACURSO_VISION_MODEL, get_config('local_jedomi', 'vision_model'));
        $this->assertSame(model_settings::DATACURSO_SPEECH_MODEL, get_config('local_jedomi', 'speech_model'));
        $this->assertSame('Rafael', get_config('local_jedomi', 'speech_voice'));
        $this->assertSame('0', get_config('local_jedomi', 'voice_enabled'));
        $this->assertSame((string) model_settings::MIN_MAX_TOKENS, get_config('local_jedomi', 'max_tokens'));
    }

    /**
     * The Datacurso fields of a submission for the custom service (or absent) are not saved.
     *
     * @return void
     */
    public function test_datacurso_fields_are_left_alone_by_the_custom_service(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->verify_pair();
        set_config('model', 'jedomi/zai-org/GLM-5.3-Flash', 'local_jedomi');
        ai_settings_service::save((object) $this->valid_data(['model' => 'jedomi/moonshotai/Kimi-K3.1-Pro']));
        $this->assertSame('jedomi/zai-org/GLM-5.3-Flash', get_config('local_jedomi', 'model'));

        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-1']);
        $this->assertSame('jedomi/zai-org/GLM-5.3-Flash', get_config('local_jedomi', 'model'));
        $this->assertFalse(get_config('local_jedomi', 'max_tokens'));
    }

    /**
     * Saving the unchanged license again (what the form posts now that the field shows it) neither rewrites it nor logs it.
     *
     * @return void
     */
    public function test_saving_the_shown_license_again_is_not_logged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-same']);
        $stored = get_config('local_jedomi', license::SETTING);
        $this->assertCount(1, $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => license::SETTING]));

        ai_settings_service::save((object) ['ai_service' => 'datacurso', 'datacurso_license_key' => 'lic-same']);

        $this->assertSame($stored, get_config('local_jedomi', license::SETTING), 'The ciphertext is not rewritten');
        $this->assertCount(1, $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => license::SETTING]));
    }

    /**
     * A submission without the Enabled field keeps the saved state.
     *
     * @return void
     */
    public function test_save_without_enabled_keeps_the_state(): void {
        $this->resetAfterTest();
        plugin_state::set_enabled(false);
        $data = $this->valid_data();
        unset($data['enabled']);

        ai_settings_service::save((object) $data);

        $this->assertFalse(plugin_state::is_enabled());
    }

    /**
     * A bad timeout is not saved; the saved one stays.
     *
     * @return void
     */
    public function test_save_ignores_an_invalid_timeout(): void {
        $this->resetAfterTest();
        set_config('ai_timeout', '120', 'local_jedomi');

        ai_settings_service::save((object) $this->valid_data(['ai_timeout' => '0']));

        $this->assertSame('120', get_config('local_jedomi', 'ai_timeout'));
    }

    /**
     * The key is stored encrypted and logged masked once; a blank key keeps it; a new one replaces it.
     *
     * @return void
     */
    public function test_key_is_encrypted_kept_when_blank_and_replaced_when_new(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->verify_pair();

        ai_settings_service::save((object) $this->valid_data());

        $this->assertSame('sk-new-key', ai_service::get_custom_key());
        $this->assertStringNotContainsString('sk-new-key', get_config('local_jedomi', 'custom_api_key'));
        $logs = $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'custom_api_key']);
        $this->assertCount(1, $logs);
        $this->assertSame('********', reset($logs)->value);

        // Blank keeps the stored secret and adds no log row.
        ai_settings_service::save((object) $this->valid_data(['custom_api_key' => '']));
        $this->assertSame('sk-new-key', ai_service::get_custom_key());
        $this->assertCount(1, $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'custom_api_key']));

        // A new value replaces it, still masked in the log.
        ai_settings_service::save((object) $this->valid_data(['custom_api_key' => 'sk-second']));
        $this->assertSame('sk-second', ai_service::get_custom_key());
        $logs = $DB->get_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'custom_api_key']);
        $this->assertCount(2, $logs);
        foreach ($logs as $log) {
            $this->assertSame('********', $log->value);
            $this->assertStringNotContainsString('sk-', (string) $log->oldvalue);
        }
    }

    /**
     * A key saved in clear text before is stored encrypted on the next save, without a log row.
     *
     * @return void
     */
    public function test_a_clear_text_key_is_encrypted_without_a_log_row(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-new-key', 'local_jedomi');

        ai_settings_service::save((object) $this->valid_data(['custom_api_key' => '']));

        $this->assertSame('sk-new-key', ai_service::get_custom_key());
        $this->assertMatchesRegularExpression('/^sodium:/', get_config('local_jedomi', 'custom_api_key'));
        $this->assertSame(0, $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'custom_api_key']));
    }

    /**
     * Only changed values reach the config log, and the Enabled switch logs once.
     *
     * @return void
     */
    public function test_save_logs_only_changes(): void {
        global $DB;
        $this->resetAfterTest();
        $data = (object) $this->valid_data(['enabled' => 0]);

        ai_settings_service::save($data);
        ai_settings_service::save($data);

        $conditions = ['plugin' => 'local_jedomi', 'name' => 'custom_model'];
        $this->assertSame(1, $DB->count_records('config_log', $conditions));
        $this->assertSame(1, $DB->count_records('config_log', ['plugin' => 'local_jedomi', 'name' => 'enabled']));
        ai_settings_service::save((object) $this->valid_data(['custom_model' => 'other-model']));
        $this->assertSame(2, $DB->count_records('config_log', $conditions));
    }

    /**
     * Every custom feature switched on with its fields is saved, the document service address without trailing slashes;
     * a switch turned off keeps its model but turns the feature off.
     *
     * @return void
     */
    public function test_every_feature_is_saved(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->valid_data([
            'custom_files_enabled' => 1,
            'custom_vision_model' => 'Qwen/Qwen2.5-VL-7B-Instruct',
            'custom_documents_enabled' => 1,
            'custom_docservice_url' => ' https://docs.example.com/ ',
            'custom_audio_enabled' => 1,
            'custom_audio_model' => 'whisper-1',
            'custom_voice_enabled' => 1,
            'custom_speech_model' => 'tts-1',
            'custom_speech_voice' => 'alloy',
            'custom_max_tokens' => '4096',
            'custom_context_window' => '32768',
        ]);

        ai_settings_service::save((object) $data);

        $expected = [
            'custom_files_enabled' => '1',
            'custom_vision_model' => 'Qwen/Qwen2.5-VL-7B-Instruct',
            'custom_documents_enabled' => '1',
            'custom_docservice_url' => 'https://docs.example.com',
            'custom_audio_enabled' => '1',
            'custom_audio_model' => 'whisper-1',
            'custom_voice_enabled' => '1',
            'custom_speech_model' => 'tts-1',
            'custom_speech_voice' => 'alloy',
            'custom_max_tokens' => '4096',
            'custom_context_window' => '32768',
        ];
        foreach ($expected as $name => $value) {
            $this->assertSame($value, get_config('local_jedomi', $name), $name);
        }
        $this->assertTrue(model_settings::is_files_enabled());
        $this->assertTrue(model_settings::is_voice_enabled());
        $this->assertSame(32768, ai_service::get_custom_context_window());

        ai_settings_service::save((object) array_merge($data, ['custom_files_enabled' => 0, 'custom_documents_enabled' => 0]));
        $this->assertSame('Qwen/Qwen2.5-VL-7B-Instruct', get_config('local_jedomi', 'custom_vision_model'));
        $this->assertFalse(model_settings::is_files_enabled());
        $this->assertFalse(model_settings::is_documents_enabled());
    }

    /**
     * Switches that are off need no model, and an invalid id behind one that is off is saved empty.
     *
     * @return void
     */
    public function test_switches_off_save_only_valid_ids(): void {
        $this->resetAfterTest();
        $this->verify_pair();
        $data = $this->valid_data(['custom_vision_model' => 'bad id', 'custom_audio_model' => 'whisper']);

        $this->assertSame([], ai_settings_service::validate($data));
        ai_settings_service::save((object) $data);

        $this->assertSame('0', get_config('local_jedomi', 'custom_files_enabled'));
        $this->assertSame('', get_config('local_jedomi', 'custom_vision_model'));
        $this->assertSame('whisper', get_config('local_jedomi', 'custom_audio_model'));
    }

    /**
     * An unsafe docservice address saved while documents are off is dropped, not kept.
     *
     * @return void
     */
    public function test_an_unsafe_docservice_address_is_not_kept(): void {
        $this->resetAfterTest();

        ai_settings_service::save((object) $this->valid_data(['custom_docservice_url' => 'http://docs.example.com']));

        $this->assertSame('', get_config('local_jedomi', 'custom_docservice_url'));
    }

    /**
     * Defaults on a new site: enabled, custom service, default tokens, empty window and no key.
     *
     * @return void
     */
    public function test_get_data_defaults(): void {
        $this->resetAfterTest();

        $data = ai_settings_service::get_data();

        $this->assertSame(1, $data['enabled']);
        $this->assertSame((string) model_settings::DEFAULT_MAX_TOKENS, $data['custom_max_tokens']);
        $this->assertSame('', $data['custom_context_window']);
        $this->assertSame('', $data['custom_docservice_url']);
        $this->assertSame('', $data['custom_gateway_url']);
        $this->assertSame(0, $data['custom_verified']);
        $this->assertSame(\local_jedomi\ai\client::configured_timeout(), $data['ai_timeout']);
        $this->assertSame('custom', $data['ai_service']);
        foreach (array_keys(ai_settings_service::CUSTOM_SWITCHES) as $switch) {
            $this->assertSame(0, $data[$switch], $switch);
        }
    }

    /**
     * The saved key never goes back to the page; the saved pair shows as verified.
     *
     * @return void
     */
    public function test_get_data_never_returns_the_key(): void {
        $this->resetAfterTest();
        $this->verify_pair();
        plugin_state::set_enabled(false);
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-new-key', 'local_jedomi');
        set_config('custom_model', 'llama', 'local_jedomi');
        set_config('custom_max_tokens', '2048', 'local_jedomi');

        $data = ai_settings_service::get_data();

        $this->assertArrayNotHasKey('custom_api_key', $data);
        $this->assertStringNotContainsString('sk-new-key', json_encode($data));
        $this->assertSame(0, $data['enabled']);
        $this->assertSame(1, $data['custom_verified']);
        $this->assertSame('llama', $data['custom_model']);
        $this->assertSame('2048', $data['custom_max_tokens']);
    }

    /**
     * A site that saved custom models before the switches existed shows them switched on.
     *
     * @return void
     */
    public function test_get_data_shows_saved_models_switched_on(): void {
        $this->resetAfterTest();
        set_config('custom_vision_model', 'vl', 'local_jedomi');
        set_config('custom_audio_model', 'whisper', 'local_jedomi');
        set_config('custom_speech_model', 'tts', 'local_jedomi');
        set_config('custom_speech_voice', 'alloy', 'local_jedomi');

        $data = ai_settings_service::get_data();

        $this->assertSame(1, $data['custom_files_enabled']);
        $this->assertSame(1, $data['custom_audio_enabled']);
        $this->assertSame(1, $data['custom_voice_enabled']);
        $this->assertSame(0, $data['custom_documents_enabled']);
    }

    /**
     * The default max tokens fit the known window.
     *
     * @return void
     */
    public function test_get_data_default_tokens_fit_the_detected_window(): void {
        $this->resetAfterTest();
        set_config('custom_model', 'chat-model', 'local_jedomi');
        set_config('custom_context_lengths', json_encode(['chat-model' => 8192]), 'local_jedomi');

        $this->assertSame('4096', ai_settings_service::get_data()['custom_max_tokens']);
    }
}
