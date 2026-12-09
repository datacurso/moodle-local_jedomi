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
 * Tests for the AI model settings of the custom service and the upgrade steps that used to save the old defaults.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\model_settings
 */
final class model_settings_test extends \advanced_testcase {
    /**
     * Load the plugin upgrade function and the upgrade library it uses.
     */
    private function load_upgrade_script(): void {
        global $CFG;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/jedomi/db/upgrade.php');
    }

    /**
     * Save the models of the custom service.
     */
    private function configure_custom(): void {
        set_config('custom_model', 'chat-model', 'local_jedomi');
        set_config('custom_vision_model', 'vision-model', 'local_jedomi');
        set_config('custom_audio_model', 'audio-model', 'local_jedomi');
        set_config('custom_speech_model', 'speech-model', 'local_jedomi');
        set_config('custom_speech_voice', 'alloy', 'local_jedomi');
    }

    /**
     * M44-R5: the provider-only helpers (legacy migration, upgrade defaults, routing check) stay gone; the Datacurso
     * catalogue of Phase 1 is back for the fields of the Datacurso service.
     */
    public function test_provider_helpers_are_gone_and_the_catalogue_is_back(): void {
        foreach (
            ['is_routable', 'migrate_legacy_settings', 'reset_unlisted_model', 'apply_media_defaults', 'apply_voice_defaults']
            as $method
        ) {
            $this->assertFalse(method_exists(model_settings::class, $method), $method);
        }
        foreach (
            ['get_catalogue', 'get_available_models', 'get_default_model', 'is_available', 'get_configured_model',
                'get_configured_voice', 'get_configured_max_tokens', 'get_voices', 'get_default_voice', 'voice_field'] as $method
        ) {
            $this->assertTrue(method_exists(model_settings::class, $method), $method);
        }
        $this->assertSame(['chat', 'vision', 'audio', 'speech'], model_settings::CAPABILITIES);
    }

    /**
     * The catalogue lists the models of each capability with the default first, and the voices of a speech model.
     */
    public function test_catalogue_lists_models_and_voices(): void {
        $chat = model_settings::get_available_models(model_settings::CAPABILITY_CHAT);
        $this->assertSame(model_settings::DATACURSO_MODEL, array_key_first($chat));
        $this->assertSame('DeepSeek V4.1 Flash', $chat['jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017']);
        $this->assertSame(
            model_settings::DATACURSO_VISION_MODEL,
            array_key_first(model_settings::get_available_models(model_settings::CAPABILITY_VISION))
        );
        $this->assertSame(
            'Whisper large-v3 turbo',
            model_settings::get_available_models(model_settings::CAPABILITY_AUDIO)[model_settings::DATACURSO_AUDIO_MODEL]
        );
        $this->assertTrue(model_settings::is_available(model_settings::DATACURSO_SPEECH_MODEL, model_settings::CAPABILITY_SPEECH));
        $this->assertFalse(model_settings::is_available(model_settings::DATACURSO_AUDIO_MODEL));
        $this->assertFalse(model_settings::is_available('nope'));
        $this->assertSame(
            ['Rafael', 'Diego', 'Lupita', 'Miguel'],
            model_settings::get_voices(model_settings::DATACURSO_SPEECH_MODEL)
        );
        $this->assertSame([], model_settings::get_voices(model_settings::DATACURSO_MODEL));
        $this->assertSame('Rafael', model_settings::get_default_voice(model_settings::DATACURSO_SPEECH_MODEL));
        $this->assertSame('speech_voice_qwen_qwen3_tts', model_settings::voice_field('jedomi/Qwen/Qwen3-TTS'));
    }

    /**
     * With Datacurso, the getters answer the saved models, voice and max tokens, and the defaults while nothing (or an
     * unlisted value) is saved.
     */
    public function test_datacurso_getters_honour_the_saved_settings(): void {
        $this->resetAfterTest();
        $this->configure_custom();
        set_config('ai_service', ai_service::DATACURSO, 'local_jedomi');
        $this->assertSame(model_settings::DATACURSO_MODEL, model_settings::get_model());
        $this->assertSame(model_settings::DATACURSO_SPEECH_VOICE, model_settings::get_speech_voice());
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());

        set_config('model', 'jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017', 'local_jedomi');
        set_config('vision_model', 'jedomi/Qwen/Qwen3-VL-235B-A22B-Instruct', 'local_jedomi');
        set_config('audio_model', 'jedomi/Qwen/Qwen3-ASR-1.7B', 'local_jedomi');
        set_config('speech_model', 'jedomi/Qwen/Qwen3-TTS', 'local_jedomi');
        set_config('speech_voice', 'Serena', 'local_jedomi');
        set_config('max_tokens', '4096', 'local_jedomi');
        $this->assertSame('jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017', model_settings::get_model());
        $this->assertSame('jedomi/Qwen/Qwen3-VL-235B-A22B-Instruct', model_settings::get_vision_model());
        $this->assertSame('jedomi/Qwen/Qwen3-ASR-1.7B', model_settings::get_audio_model());
        $this->assertSame('jedomi/Qwen/Qwen3-TTS', model_settings::get_speech_model());
        $this->assertSame('Serena', model_settings::get_speech_voice());
        $this->assertSame(4096, model_settings::get_max_tokens());

        // Unlisted model, a voice of another model and a too small limit fall back to the defaults.
        set_config('model', 'bogus', 'local_jedomi');
        set_config('speech_voice', 'Rafael', 'local_jedomi');
        set_config('max_tokens', '10', 'local_jedomi');
        $this->assertSame(model_settings::DATACURSO_MODEL, model_settings::get_model());
        $this->assertSame('Vivian', model_settings::get_speech_voice());
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());

        // The custom service is not affected.
        set_config('ai_service', ai_service::CUSTOM, 'local_jedomi');
        $this->assertSame('chat-model', model_settings::get_model());
        $this->assertSame('alloy', model_settings::get_speech_voice());
    }

    /**
     * With Datacurso the saved switches decide; unsaved they are on, and the voice conversation needs audio.
     */
    public function test_datacurso_features_follow_the_saved_switches(): void {
        $this->resetAfterTest();
        set_config('ai_service', ai_service::DATACURSO, 'local_jedomi');
        $this->assertTrue(model_settings::is_files_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());
        $this->assertTrue(model_settings::is_voice_enabled());

        set_config('files_enabled', '0', 'local_jedomi');
        $this->assertFalse(model_settings::is_files_enabled());
        $this->assertFalse(model_settings::is_documents_enabled());
        set_config('files_enabled', '1', 'local_jedomi');
        $this->assertTrue(model_settings::is_documents_enabled());

        set_config('voice_enabled', '0', 'local_jedomi');
        $this->assertFalse(model_settings::is_voice_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());
        set_config('voice_enabled', '1', 'local_jedomi');
        set_config('audio_enabled', '0', 'local_jedomi');
        $this->assertFalse(model_settings::is_audio_enabled());
        $this->assertFalse(model_settings::is_voice_enabled());
    }

    /**
     * The models and the voice are the ones saved for the custom service, empty when none is saved.
     */
    public function test_models_and_voice_are_the_custom_ones(): void {
        $this->resetAfterTest();
        foreach (['custom_model', 'custom_vision_model', 'custom_audio_model', 'custom_speech_model', 'custom_speech_voice'] as $name) {
            unset_config($name, 'local_jedomi');
        }
        $this->assertSame('', model_settings::get_model());
        $this->assertSame('', model_settings::get_vision_model());
        $this->assertSame('', model_settings::get_audio_model());
        $this->assertSame('', model_settings::get_speech_model());
        $this->assertSame('', model_settings::get_speech_voice());

        $this->configure_custom();
        // The old settings of the Datacurso service never matter while the custom service is in use.
        set_config('model', 'jedomi/google/gemma-4-26B-A4B-it', 'local_jedomi');
        set_config('ai_service', 'custom', 'local_jedomi');

        $this->assertSame('chat-model', model_settings::get_model());
        $this->assertSame('vision-model', model_settings::get_vision_model());
        $this->assertSame('audio-model', model_settings::get_audio_model());
        $this->assertSame('speech-model', model_settings::get_speech_model());
        $this->assertSame('alloy', model_settings::get_speech_voice());
    }

    /**
     * The answer size limit is the one of the custom service: the saved value, or the default when it is unset or too
     * small.
     */
    public function test_max_tokens_is_the_custom_one_with_a_safe_default(): void {
        $this->resetAfterTest();

        unset_config('custom_max_tokens', 'local_jedomi');
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());

        set_config('custom_max_tokens', 100, 'local_jedomi');
        $this->assertSame(model_settings::DEFAULT_MAX_TOKENS, model_settings::get_max_tokens());

        set_config('custom_max_tokens', 8000, 'local_jedomi');
        $this->assertSame(8000, model_settings::get_max_tokens());

        set_config('max_tokens', 4096, 'local_jedomi');
        $this->assertSame(8000, model_settings::get_max_tokens(), 'The old setting is ignored');
    }

    /**
     * Each feature needs its switch and its model: a model saved before the switches existed counts as switched on, a
     * switch that is off turns the feature off, and a switch on without a model is off too.
     *
     * @return void
     */
    public function test_custom_features_need_their_switch_and_their_model(): void {
        $this->resetAfterTest();
        $this->configure_custom();

        // Saved before 1.6.3: no switches yet.
        $this->assertTrue(model_settings::is_files_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());
        $this->assertTrue(model_settings::is_voice_enabled());

        set_config('custom_files_enabled', 0, 'local_jedomi');
        set_config('custom_voice_enabled', 0, 'local_jedomi');
        $this->assertFalse(model_settings::is_files_enabled());
        $this->assertFalse(model_settings::is_voice_enabled());
        $this->assertTrue(model_settings::is_audio_enabled());

        set_config('custom_audio_enabled', 1, 'local_jedomi');
        set_config('custom_audio_model', '', 'local_jedomi');
        $this->assertFalse(model_settings::is_audio_enabled(), 'A switch on without a model never breaks the runtime');
        $this->assertFalse(model_settings::is_voice_enabled(), 'The voice conversation needs the audio model');
    }

    /**
     * The switches of the retired service never turn a feature on.
     */
    public function test_the_old_switches_are_ignored(): void {
        $this->resetAfterTest();
        foreach (['custom_vision_model', 'custom_audio_model', 'custom_speech_model'] as $name) {
            unset_config($name, 'local_jedomi');
        }
        set_config('files_enabled', 1, 'local_jedomi');
        set_config('audio_enabled', 1, 'local_jedomi');
        set_config('voice_enabled', 1, 'local_jedomi');

        $this->assertFalse(model_settings::is_files_enabled());
        $this->assertFalse(model_settings::is_documents_enabled());
        $this->assertFalse(model_settings::is_audio_enabled());
        $this->assertFalse(model_settings::is_voice_enabled());
    }

    /**
     * Documents need the documents switch, the address of the document service and image processing (the pages are read
     * by the vision model); they are off until switched on.
     *
     * @return void
     */
    public function test_custom_documents_need_the_document_service_and_images(): void {
        $this->resetAfterTest();
        set_config('custom_vision_model', 'vl', 'local_jedomi');
        set_config('custom_files_enabled', 1, 'local_jedomi');

        $this->assertFalse(model_settings::is_documents_enabled(), 'Off until switched on');
        set_config('custom_documents_enabled', 1, 'local_jedomi');
        $this->assertFalse(model_settings::is_documents_enabled(), 'Off without the address of the document service');
        set_config('custom_docservice_url', 'https://docs.example.com', 'local_jedomi');
        $this->assertTrue(model_settings::is_documents_enabled());
        set_config('custom_files_enabled', 0, 'local_jedomi');
        $this->assertFalse(model_settings::is_documents_enabled(), 'Off without image processing');
    }

    /**
     * READ-005: one rule for the switches: a switch never saved is on while its model (and the voice, for the voice
     * conversation) is saved; the documents switch is off until saved; a saved value wins.
     *
     * @return void
     */
    public function test_custom_switch_rule(): void {
        $this->resetAfterTest();
        foreach (['custom_files_enabled', 'custom_documents_enabled', 'custom_audio_enabled', 'custom_voice_enabled'] as $switch) {
            $this->assertFalse(model_settings::is_custom_switch_on($switch), $switch);
        }
        set_config('custom_vision_model', 'vl', 'local_jedomi');
        set_config('custom_speech_model', 'tts', 'local_jedomi');
        $this->assertTrue(model_settings::is_custom_switch_on('custom_files_enabled'));
        $this->assertFalse(model_settings::is_custom_switch_on('custom_voice_enabled'), 'No voice yet');
        set_config('custom_speech_voice', 'alloy', 'local_jedomi');
        $this->assertTrue(model_settings::is_custom_switch_on('custom_voice_enabled'));
        $this->assertFalse(model_settings::is_custom_switch_on('custom_documents_enabled'));

        set_config('custom_files_enabled', '0', 'local_jedomi');
        set_config('custom_documents_enabled', '1', 'local_jedomi');
        $this->assertFalse(model_settings::is_custom_switch_on('custom_files_enabled'));
        $this->assertTrue(model_settings::is_custom_switch_on('custom_documents_enabled'));
    }

    /**
     * READ-006: one range of the max tokens for saving.
     *
     * @return void
     */
    public function test_clamp_max_tokens(): void {
        $this->assertSame(model_settings::MIN_MAX_TOKENS, model_settings::clamp_max_tokens(-5));
        $this->assertSame(4096, model_settings::clamp_max_tokens(4096));
        $this->assertSame(model_settings::MAX_MAX_TOKENS, model_settings::clamp_max_tokens(999999));
    }

    /**
     * The 2026102801 upgrade step replaces a saved model outside the five listed then with the default one, with the
     * frozen helper of upgradelib.
     * MDL-INT-086: an invalid model is replaced by the default model.
     */
    public function test_upgrade_replaces_unlisted_model_with_default(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026102800, 'local_jedomi');
        set_config('model', 'jedomi/mistralai/Mistral-Small-3.2-24B-Instruct-2506', 'local_jedomi');
        set_config('max_tokens', 4096, 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026102800));

        $this->assertSame('jedomi/google/gemma-4-26B-A4B-it', get_config('local_jedomi', 'model'));
        $this->assertSame('4096', get_config('local_jedomi', 'max_tokens'));
        // Later upgrade steps run too, so the stored version is at least the one of this step.
        $this->assertGreaterThanOrEqual(2026102801, (int) get_config('local_jedomi', 'version'));
    }

    /**
     * The 2026102801 upgrade step keeps a saved model that was listed.
     * MDL-INT-086: a valid model is kept.
     */
    public function test_upgrade_keeps_listed_model(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026102800, 'local_jedomi');
        set_config('model', 'jedomi/XiaomiMiMo/MiMo-V2.6-Flash', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026102800));

        $this->assertSame('jedomi/XiaomiMiMo/MiMo-V2.6-Flash', get_config('local_jedomi', 'model'));
    }

    /**
     * M6: the 2026110301 upgrade step saves the defaults of the new settings and removes docservice_url.
     * MDL-INT-086: the update stores the missing file and audio defaults and removes the document conversion setting.
     */
    public function test_upgrade_saves_media_defaults_and_removes_docservice_url(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026110300, 'local_jedomi');
        set_config('docservice_url', 'http://localhost:8000', 'local_jedomi');
        unset_config('files_enabled', 'local_jedomi');
        unset_config('audio_enabled', 'local_jedomi');
        unset_config('vision_model', 'local_jedomi');
        unset_config('audio_model', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026110300));

        $this->assertSame('1', get_config('local_jedomi', 'files_enabled'));
        $this->assertSame('0', get_config('local_jedomi', 'audio_enabled'));
        $this->assertSame('jedomi/Qwen/Qwen3-VL-30B-A3B-Instruct', get_config('local_jedomi', 'vision_model'));
        $this->assertSame('jedomi/openai/whisper-large-v3-turbo', get_config('local_jedomi', 'audio_model'));
        $this->assertFalse(get_config('local_jedomi', 'docservice_url'));
    }

    /**
     * M6: the upgrade step keeps values an administrator already saved.
     * MDL-INT-086: the update keeps the saved file and audio settings.
     */
    public function test_upgrade_keeps_saved_media_settings(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026110300, 'local_jedomi');
        set_config('files_enabled', 0, 'local_jedomi');
        set_config('audio_enabled', 1, 'local_jedomi');
        set_config('vision_model', 'jedomi/zai-org/GLM-5.3-Flash', 'local_jedomi');
        set_config('audio_model', 'jedomi/Qwen/Qwen3-ASR-1.7B', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026110300));

        $this->assertSame('0', get_config('local_jedomi', 'files_enabled'));
        $this->assertSame('1', get_config('local_jedomi', 'audio_enabled'));
        $this->assertSame('jedomi/zai-org/GLM-5.3-Flash', get_config('local_jedomi', 'vision_model'));
        $this->assertSame('jedomi/Qwen/Qwen3-ASR-1.7B', get_config('local_jedomi', 'audio_model'));
    }

    /**
     * MDL-INT-086: the upgrade leaves the voice conversation off with the default model and voice.
     * V5: the 2026111100 upgrade step leaves the voice conversation off, with the default model and its default voice.
     */
    public function test_upgrade_saves_voice_defaults(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026111000, 'local_jedomi');
        unset_config('voice_enabled', 'local_jedomi');
        unset_config('speech_model', 'local_jedomi');
        unset_config('speech_voice', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111000));

        $this->assertSame('0', get_config('local_jedomi', 'voice_enabled'));
        $this->assertSame('jedomi/inworld-ai/inworld-tts-1.5-mini', get_config('local_jedomi', 'speech_model'));
        $this->assertSame('Rafael', get_config('local_jedomi', 'speech_voice'));
        $this->assertGreaterThanOrEqual(2026111100, (int) get_config('local_jedomi', 'version'));
    }

    /**
     * MDL-INT-086: the upgrade does not touch voice values already saved.
     * V5: the upgrade step keeps the voice settings an administrator already saved.
     */
    public function test_upgrade_keeps_saved_voice_settings(): void {
        $this->resetAfterTest();
        $this->load_upgrade_script();
        set_config('version', 2026111000, 'local_jedomi');
        set_config('voice_enabled', 1, 'local_jedomi');
        set_config('speech_model', 'jedomi/Qwen/Qwen3-TTS', 'local_jedomi');
        set_config('speech_voice', 'Serena', 'local_jedomi');

        $this->assertTrue(xmldb_local_jedomi_upgrade(2026111000));

        $this->assertSame('1', get_config('local_jedomi', 'voice_enabled'));
        $this->assertSame('jedomi/Qwen/Qwen3-TTS', get_config('local_jedomi', 'speech_model'));
        $this->assertSame('Serena', get_config('local_jedomi', 'speech_voice'));
    }
}
