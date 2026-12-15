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

namespace local_jedomi\ai;

/**
 * Tests for the choice of the AI service (custom or Datacurso) and the settings that follow it.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\ai_service
 * @covers     \local_jedomi\ai\model_settings
 */
final class ai_service_test extends \advanced_testcase {
    /**
     * Save a custom service with every model.
     *
     * @return void
     */
    private function configure_custom(): void {
        set_config('ai_service', ai_service::CUSTOM, 'local_jedomi');
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        set_config('custom_api_key', 'sk-test-secret', 'local_jedomi');
        set_config('custom_model', 'meta-llama/Llama-3.3-70B-Instruct', 'local_jedomi');
        set_config('custom_vision_model', 'Qwen/Qwen2.5-VL-7B-Instruct', 'local_jedomi');
        set_config('custom_audio_model', 'openai/whisper-large-v3', 'local_jedomi');
        set_config('custom_speech_model', 'hexgrad/Kokoro-82M', 'local_jedomi');
        set_config('custom_speech_voice', 'af_bella', 'local_jedomi');
        set_config('custom_max_tokens', '2048', 'local_jedomi');
    }

    /**
     * The service in use is the custom one until Datacurso is saved; any other value is the custom one.
     *
     * @return void
     */
    public function test_custom_is_the_default_and_datacurso_is_saved_explicitly(): void {
        $this->resetAfterTest();
        unset_config('ai_service', 'local_jedomi');

        $this->assertSame(ai_service::CUSTOM, ai_service::get_active());
        $this->assertTrue(ai_service::is_custom());

        foreach (['none', 'unknown', ''] as $saved) {
            set_config('ai_service', $saved, 'local_jedomi');
            $this->assertSame(ai_service::CUSTOM, ai_service::get_active(), $saved);
        }

        set_config('ai_service', 'datacurso', 'local_jedomi');
        $this->assertSame(ai_service::DATACURSO, ai_service::get_active());
        $this->assertFalse(ai_service::is_custom());

        set_config('ai_service', 'custom', 'local_jedomi');
        $this->assertSame(ai_service::CUSTOM, ai_service::get_active());
    }

    /**
     * With Datacurso, the models are the ones of the service, the voice is one it accepts, every feature is on, and the
     * custom settings are not used; switching back gives the custom ones again.
     *
     * @return void
     */
    public function test_model_settings_follow_the_datacurso_service(): void {
        $this->resetAfterTest();
        $this->configure_custom();
        set_config('ai_service', ai_service::DATACURSO, 'local_jedomi');

        $this->assertSame(model_settings::DATACURSO_MODEL, model_settings::get_model());
        $this->assertSame(model_settings::DATACURSO_VISION_MODEL, model_settings::get_vision_model());
        $this->assertSame(model_settings::DATACURSO_AUDIO_MODEL, model_settings::get_audio_model());
        $this->assertSame(model_settings::DATACURSO_SPEECH_MODEL, model_settings::get_speech_model());
        $this->assertSame(model_settings::DATACURSO_SPEECH_VOICE, model_settings::get_speech_voice());
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());
        $this->assertStringStartsWith('jedomi/', model_settings::get_model());
        $this->assertTrue(model_settings::is_files_enabled());
        $this->assertTrue(model_settings::is_documents_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());
        $this->assertTrue(model_settings::is_voice_enabled());
        // The context window of the custom service does not trim the conversation of Datacurso.
        set_config('custom_context_window', '4096', 'local_jedomi');
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, context_window::answer_tokens());
        $messages = [['role' => 'user', 'content' => str_repeat('word ', 20000)]];
        $this->assertSame($messages, context_window::fit_for_custom_service($messages, []));

        set_config('ai_service', ai_service::CUSTOM, 'local_jedomi');
        $this->assertSame('meta-llama/Llama-3.3-70B-Instruct', model_settings::get_model());
    }

    /**
     * Jedomi uses the free-text models, voice and max tokens of the custom service.
     *
     * @return void
     */
    public function test_model_settings_follow_the_custom_service(): void {
        $this->resetAfterTest();
        $this->configure_custom();

        $this->assertSame('meta-llama/Llama-3.3-70B-Instruct', model_settings::get_model());
        $this->assertSame('Qwen/Qwen2.5-VL-7B-Instruct', model_settings::get_vision_model());
        $this->assertSame('openai/whisper-large-v3', model_settings::get_audio_model());
        $this->assertSame('hexgrad/Kokoro-82M', model_settings::get_speech_model());
        $this->assertSame('af_bella', model_settings::get_speech_voice());
        $this->assertSame(2048, model_settings::get_max_tokens());
        $this->assertTrue(model_settings::is_files_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());
        $this->assertTrue(model_settings::is_voice_enabled());
        // Documents need their switch and the address of the document service.
        $this->assertFalse(model_settings::is_documents_enabled());
    }

    /**
     * A feature is on only when its model is set; voice also needs audio.
     *
     * @return void
     */
    public function test_custom_features_follow_their_models(): void {
        $this->resetAfterTest();
        $this->configure_custom();
        set_config('custom_vision_model', '', 'local_jedomi');
        set_config('custom_audio_model', '', 'local_jedomi');
        set_config('custom_max_tokens', '', 'local_jedomi');

        $this->assertFalse(model_settings::is_files_enabled());
        $this->assertFalse(model_settings::is_audio_enabled());
        $this->assertFalse(model_settings::is_voice_enabled(), 'The voice conversation needs the audio model');
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());
    }

    /**
     * Custom settings are read trimmed, and the address normalised.
     *
     * @return void
     */
    public function test_custom_getters(): void {
        $this->resetAfterTest();
        $this->configure_custom();
        set_config('custom_gateway_url', ' https://api.example.com/v1/ ', 'local_jedomi');
        set_config('custom_allow_http', 1, 'local_jedomi');

        $this->assertSame('https://api.example.com/v1', ai_service::get_custom_url());
        $this->assertSame('sk-test-secret', ai_service::get_custom_key());
        $this->assertTrue(ai_service::allows_custom_http());
        $this->assertSame('meta-llama/Llama-3.3-70B-Instruct', ai_service::get_custom_model(model_settings::CAPABILITY_CHAT));
    }

    /**
     * A verified address and key are remembered by a fingerprint that holds neither of them.
     *
     * @return void
     */
    public function test_verification_fingerprint(): void {
        $this->resetAfterTest();

        $this->assertFalse(ai_service::is_verified('https://api.example.com', 'sk-one'));

        ai_service::remember_verified('https://api.example.com/v1/', 'sk-one');

        $this->assertTrue(ai_service::is_verified('https://api.example.com', 'sk-one'));
        $this->assertFalse(ai_service::is_verified('https://api.example.com', 'sk-two'));
        $this->assertFalse(ai_service::is_verified('https://other.example.com', 'sk-one'));
        $stored = (string) get_config('local_jedomi', 'custom_verified');
        $this->assertStringNotContainsString('sk-one', $stored);
        $this->assertStringNotContainsString('api.example.com', $stored);
        $this->assertGreaterThan(0, json_decode($stored, true)['time']);
    }

    /**
     * The fingerprint follows the address the requests go to: a host and the same host with /v1 are one service,
     * while a path with and without /v1 are two different services.
     *
     * @return void
     */
    public function test_verification_fingerprint_follows_the_api_root(): void {
        $this->resetAfterTest();

        ai_service::remember_verified('http://localhost:11434', 'sk-one');
        $this->assertTrue(ai_service::is_verified('http://localhost:11434/v1/', 'sk-one'));

        ai_service::remember_verified('https://api.deepinfra.com/v1/openai', 'sk-one');
        $this->assertTrue(ai_service::is_verified(' https://api.deepinfra.com/v1/openai/ ', 'sk-one'));
        $this->assertFalse(ai_service::is_verified('https://api.deepinfra.com/v1/openai/v1', 'sk-one'));
        $this->assertFalse(ai_service::is_verified('https://api.deepinfra.com', 'sk-one'));
    }

    /**
     * The upgrade of a site that was on the Datacurso service, or never chose, ends on the custom service: the old step
     * 2026111302 still writes "datacurso", and the step 2026120401 that follows corrects it.
     *
     * @return void
     */
    public function test_upgrade_ends_on_the_custom_service(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
        $this->resetAfterTest();
        unset_config('ai_service', 'local_jedomi');
        set_config('version', 2026111300, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111300));
        $this->assertSame(ai_service::CUSTOM, get_config('local_jedomi', 'ai_service'));

        set_config('ai_service', 'datacurso', 'local_jedomi');
        set_config('version', 2026111300, 'local_jedomi');
        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111300));
        $this->assertSame(ai_service::CUSTOM, get_config('local_jedomi', 'ai_service'));
    }
}
