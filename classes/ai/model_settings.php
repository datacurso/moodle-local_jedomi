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
 * Models, feature switches and token settings of the AI service in use.
 *
 * The getters Jedomi uses (get_model(), is_files_enabled()...) follow the service in use ({@see ai_service}). With the
 * custom service they answer its free-text models, and a feature is on only while its own switch (custom_*_enabled) is on
 * and its model is set. With the Datacurso service they answer the models saved from the catalogue of models evaluated for
 * Jedomi (which plugins-ai accepts with the jedomi/ prefix), with the DATACURSO_* constants as the defaults, and each
 * feature follows its saved switch (files_enabled, audio_enabled, voice_enabled; on until saved).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class model_settings {
    /** @var string Capability: answer chat messages and call tools. */
    public const CAPABILITY_CHAT = 'chat';

    /** @var string Capability: read images and PDF pages. */
    public const CAPABILITY_VISION = 'vision';

    /** @var string Capability: transcribe audio. */
    public const CAPABILITY_AUDIO = 'audio';

    /** @var string Capability: read text aloud (text to speech) with one of its voices. */
    public const CAPABILITY_SPEECH = 'speech';

    /** @var string[] Every capability, in the order of the settings page. */
    public const CAPABILITIES = [
        self::CAPABILITY_CHAT,
        self::CAPABILITY_VISION,
        self::CAPABILITY_AUDIO,
        self::CAPABILITY_SPEECH,
    ];

    /** @var string Chat model of the Datacurso service. */
    public const DATACURSO_MODEL = 'jedomi/google/gemma-4-26B-A4B-it';

    /** @var string Vision model of the Datacurso service. */
    public const DATACURSO_VISION_MODEL = 'jedomi/Qwen/Qwen3-VL-30B-A3B-Instruct';

    /** @var string Audio (transcription) model of the Datacurso service. */
    public const DATACURSO_AUDIO_MODEL = 'jedomi/openai/whisper-large-v3-turbo';

    /** @var string Speech model of the Datacurso service. */
    public const DATACURSO_SPEECH_MODEL = 'jedomi/inworld-ai/inworld-tts-1.5-mini';

    /** @var string Voice of the speech model of the Datacurso service (a voice it accepts in Spanish). */
    public const DATACURSO_SPEECH_VOICE = 'Rafael';

    /** @var string Prefix of the form field with the voices of each speech model. */
    public const VOICE_FIELD_PREFIX = 'speech_voice_';

    /** @var array<string, string> Config name of the model of each capability of the Datacurso service. */
    public const MODEL_SETTINGS = [
        self::CAPABILITY_CHAT => 'model',
        self::CAPABILITY_VISION => 'vision_model',
        self::CAPABILITY_AUDIO => 'audio_model',
        self::CAPABILITY_SPEECH => 'speech_model',
    ];

    /** @var int Default answer size limit, in tokens. */
    public const DEFAULT_MAX_TOKENS = 16384;

    /** @var int Smallest accepted answer size limit, in tokens. */
    public const MIN_MAX_TOKENS = 256;

    /** @var int Largest answer size limit accepted by the settings form, in tokens. */
    public const MAX_MAX_TOKENS = 128000;

    /**
     * @var array<string, string> Capability of the model of each feature switch of the custom service that has one; the
     *      documents switch has none (it needs the address of the document service).
     */
    public const CUSTOM_SWITCH_CAPABILITIES = [
        'custom_files_enabled' => self::CAPABILITY_VISION,
        'custom_audio_enabled' => self::CAPABILITY_AUDIO,
        'custom_voice_enabled' => self::CAPABILITY_SPEECH,
    ];

    /**
     * Every model the Datacurso service accepts, keyed by model id, with its display name, capabilities and, for speech
     * models, its voices (the first one is the default voice).
     *
     * Ids and voices are exact and case-sensitive.
     *
     * @return array<string, array{name: string, capabilities: string[], voices?: string[]}>
     */
    public static function get_catalogue(): array {
        $chatvision = [self::CAPABILITY_CHAT, self::CAPABILITY_VISION];
        // Vision-only models come first, so the vision selector lists them before the multimodal chat models.
        return [
            self::DATACURSO_VISION_MODEL => ['name' => 'Qwen3-VL 30B A3B', 'capabilities' => [self::CAPABILITY_VISION]],
            'jedomi/Qwen/Qwen3-VL-235B-A22B-Instruct' => [
                'name' => 'Qwen3-VL 235B A22B',
                'capabilities' => [self::CAPABILITY_VISION],
            ],
            self::DATACURSO_MODEL => ['name' => 'Gemma 4 26B A4B', 'capabilities' => $chatvision],
            'jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017' => ['name' => 'DeepSeek V4.1 Flash', 'capabilities' => $chatvision],
            'jedomi/zai-org/GLM-5.3-Flash' => ['name' => 'GLM 5.3 Flash', 'capabilities' => $chatvision],
            'jedomi/XiaomiMiMo/MiMo-V2.6-Flash' => ['name' => 'MiMo V2.6 Flash', 'capabilities' => $chatvision],
            'jedomi/moonshotai/Kimi-K3.1-Pro' => ['name' => 'Kimi K3.1 Pro', 'capabilities' => $chatvision],
            self::DATACURSO_AUDIO_MODEL => ['name' => 'Whisper large-v3 turbo', 'capabilities' => [self::CAPABILITY_AUDIO]],
            'jedomi/Qwen/Qwen3-ASR-1.7B' => ['name' => 'Qwen3-ASR 1.7B', 'capabilities' => [self::CAPABILITY_AUDIO]],
            'jedomi/mistralai/Voxtral-Mini-3B-2507' => ['name' => 'Voxtral Mini 3B', 'capabilities' => [self::CAPABILITY_AUDIO]],
            self::DATACURSO_SPEECH_MODEL => [
                'name' => 'Inworld TTS 1.5 mini',
                'capabilities' => [self::CAPABILITY_SPEECH],
                'voices' => ['Rafael', 'Diego', 'Lupita', 'Miguel'],
            ],
            'jedomi/Qwen/Qwen3-TTS' => [
                'name' => 'Qwen3-TTS',
                'capabilities' => [self::CAPABILITY_SPEECH],
                'voices' => ['Vivian', 'Serena', 'Uncle_Fu', 'Dylan', 'Eric', 'Ryan', 'Aiden', 'Ono_Anna', 'Sohee'],
            ],
        ];
    }

    /**
     * Models with a capability, keyed by model id, with the default one of that capability first.
     *
     * @param string $capability One of the CAPABILITY_* constants.
     * @return array<string, string> Model id => display name.
     */
    public static function get_available_models(string $capability = self::CAPABILITY_CHAT): array {
        $models = [];
        foreach (self::get_catalogue() as $model => $info) {
            if (in_array($capability, $info['capabilities'], true)) {
                $models[$model] = $info['name'];
            }
        }
        $default = self::get_default_model($capability);
        if (isset($models[$default])) {
            $models = [$default => $models[$default]] + $models;
        }
        return $models;
    }

    /**
     * Default model of a capability of the Datacurso service.
     *
     * @param string $capability One of the CAPABILITY_* constants.
     * @return string
     */
    public static function get_default_model(string $capability): string {
        return match ($capability) {
            self::CAPABILITY_VISION => self::DATACURSO_VISION_MODEL,
            self::CAPABILITY_AUDIO => self::DATACURSO_AUDIO_MODEL,
            self::CAPABILITY_SPEECH => self::DATACURSO_SPEECH_MODEL,
            default => self::DATACURSO_MODEL,
        };
    }

    /**
     * Whether a model id is in the list of a capability (case-sensitive).
     *
     * @param string $model Model id.
     * @param string $capability One of the CAPABILITY_* constants.
     * @return bool
     */
    public static function is_available(string $model, string $capability = self::CAPABILITY_CHAT): bool {
        return array_key_exists($model, self::get_available_models($capability));
    }

    /**
     * Voices of a speech model, with its default voice first.
     *
     * @param string $model Model id.
     * @return string[] Empty for a model that is not a speech model.
     */
    public static function get_voices(string $model): array {
        $info = self::get_catalogue()[$model] ?? [];
        return in_array(self::CAPABILITY_SPEECH, $info['capabilities'] ?? [], true) ? ($info['voices'] ?? []) : [];
    }

    /**
     * Default voice of a speech model: the first one of its list.
     *
     * @param string $model Model id.
     * @return string Empty for a model that is not a speech model.
     */
    public static function get_default_voice(string $model): string {
        return self::get_voices($model)[0] ?? '';
    }

    /**
     * Name of the form field with the voices of a speech model, for example speech_voice_qwen_qwen3_tts.
     *
     * @param string $model Speech model id.
     * @return string
     */
    public static function voice_field(string $model): string {
        $name = str_starts_with($model, 'jedomi/') ? substr($model, strlen('jedomi/')) : $model;
        return self::VOICE_FIELD_PREFIX . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    }

    /**
     * Configured model of a capability of the Datacurso service, or its default one when missing or not in its list.
     *
     * @param string $capability One of the CAPABILITY_* constants.
     * @return string
     */
    public static function get_configured_model(string $capability): string {
        $model = trim((string) get_config('local_jedomi', self::MODEL_SETTINGS[$capability]));
        return self::is_available($model, $capability) ? $model : self::get_default_model($capability);
    }

    /**
     * Voice of the Datacurso service.
     *
     * @return string The configured voice when it belongs to the configured speech model, or the default voice of that model.
     */
    public static function get_configured_voice(): string {
        $model = self::get_configured_model(self::CAPABILITY_SPEECH);
        $voice = trim((string) get_config('local_jedomi', 'speech_voice'));
        return in_array($voice, self::get_voices($model), true) ? $voice : self::get_default_voice($model);
    }

    /**
     * Answer size limit of the Datacurso service.
     *
     * @return int The saved limit, or the default one when it is missing or too small.
     */
    public static function get_configured_max_tokens(): int {
        $maxtokens = (int) get_config('local_jedomi', 'max_tokens');
        return $maxtokens >= self::MIN_MAX_TOKENS ? min($maxtokens, self::MAX_MAX_TOKENS) : self::DEFAULT_MAX_TOKENS;
    }

    /**
     * Chat model for every AI call.
     *
     * @return string The custom chat model (empty when none is saved), or the configured Datacurso one.
     */
    public static function get_model(): string {
        return ai_service::is_custom()
            ? ai_service::get_custom_model(self::CAPABILITY_CHAT)
            : self::get_configured_model(self::CAPABILITY_CHAT);
    }

    /**
     * Model that reads images and PDF pages.
     *
     * @return string The custom vision model (empty when none is saved), or the configured Datacurso one.
     */
    public static function get_vision_model(): string {
        return ai_service::is_custom()
            ? ai_service::get_custom_model(self::CAPABILITY_VISION)
            : self::get_configured_model(self::CAPABILITY_VISION);
    }

    /**
     * Model that transcribes audio.
     *
     * @return string The custom audio model (empty when none is saved), or the configured Datacurso one.
     */
    public static function get_audio_model(): string {
        return ai_service::is_custom()
            ? ai_service::get_custom_model(self::CAPABILITY_AUDIO)
            : self::get_configured_model(self::CAPABILITY_AUDIO);
    }

    /**
     * Model that reads the answers aloud in the voice conversation.
     *
     * @return string The custom speech model (empty when none is saved), or the configured Datacurso one.
     */
    public static function get_speech_model(): string {
        return ai_service::is_custom()
            ? ai_service::get_custom_model(self::CAPABILITY_SPEECH)
            : self::get_configured_model(self::CAPABILITY_SPEECH);
    }

    /**
     * Voice that reads the answers aloud.
     *
     * @return string The custom voice (empty when none is saved), or the configured Datacurso one.
     */
    public static function get_speech_voice(): string {
        return ai_service::is_custom()
            ? ai_service::get_custom_voice()
            : self::get_configured_voice();
    }

    /**
     * Whether images, PDF pages and attached files can be processed. With Datacurso, its switch (files_enabled, on until
     * saved); with the custom service, the images switch (custom_files_enabled, which covers images only, despite its
     * name) and the vision model. Documents need more: see {@see self::is_documents_enabled()}.
     *
     * @return bool
     */
    public static function is_files_enabled(): bool {
        if (!ai_service::is_custom()) {
            return self::is_switch_on('files_enabled', true);
        }
        return self::is_custom_feature_on('custom_files_enabled', self::CAPABILITY_VISION);
    }

    /**
     * Whether documents (PDF, and text files) can be read: with Datacurso, while file processing is on; with the custom
     * service, only while file processing is on, the documents switch is on and the address of the document service is
     * saved. PDF files are turned into page images that the vision model
     * reads, and text files are read on the site (Word and PowerPoint files stay refused).
     *
     * @return bool
     */
    public static function is_documents_enabled(): bool {
        if (!self::is_files_enabled()) {
            return false;
        }
        if (!ai_service::is_custom()) {
            return true;
        }
        return self::is_custom_switch_on('custom_documents_enabled') && ai_service::get_docservice_url() !== '';
    }

    /**
     * Whether audio can be transcribed: with Datacurso, its switch (audio_enabled, on until saved); with the custom
     * service, its switch and its audio model.
     *
     * @return bool
     */
    public static function is_audio_enabled(): bool {
        if (!ai_service::is_custom()) {
            return self::is_switch_on('audio_enabled', true);
        }
        return self::is_custom_feature_on('custom_audio_enabled', self::CAPABILITY_AUDIO);
    }

    /**
     * Whether the voice conversation of the sidebar can be used: its switch (and, for the custom service, its speech model
     * and its voice). Off while
     * audio processing is off, because what the user says is transcribed by the audio model.
     *
     * @return bool
     */
    public static function is_voice_enabled(): bool {
        if (!ai_service::is_custom()) {
            return self::is_switch_on('voice_enabled', true) && self::is_audio_enabled();
        }
        return self::is_custom_feature_on('custom_voice_enabled', self::CAPABILITY_SPEECH)
            && ai_service::get_custom_voice() !== ''
            && self::is_audio_enabled();
    }

    /**
     * Whether a feature of the custom service is on: its model is set and its switch is on
     * ({@see self::is_custom_switch_on()}).
     *
     * @param string $switch Switch: custom_files_enabled, custom_audio_enabled or custom_voice_enabled.
     * @param string $capability Capability of its model.
     * @return bool
     */
    public static function is_custom_feature_on(string $switch, string $capability): bool {
        return ai_service::get_custom_model($capability) !== '' && self::is_custom_switch_on($switch);
    }

    /**
     * Saved state of a feature switch of the custom service, the one rule of the runtime and the settings page. A
     * switch that was never saved (a site configured before 1.6.3) counts as on while its model (and, for the voice
     * conversation, its voice) is saved, as the feature was on with its model alone; the documents switch, which came
     * later, counts as off.
     *
     * @param string $switch Switch: custom_files_enabled, custom_documents_enabled, custom_audio_enabled or
     *        custom_voice_enabled.
     * @return bool
     */
    public static function is_custom_switch_on(string $switch): bool {
        $capability = self::CUSTOM_SWITCH_CAPABILITIES[$switch] ?? null;
        $configured = $capability !== null && ai_service::get_custom_model($capability) !== ''
            && ($capability !== self::CAPABILITY_SPEECH || ai_service::get_custom_voice() !== '');
        return self::is_switch_on($switch, $configured);
    }

    /**
     * Saved state of a feature switch.
     *
     * @param string $name Switch: files_enabled, audio_enabled, voice_enabled or a custom_*_enabled switch.
     * @param bool $default State until it is saved.
     * @return bool
     */
    public static function is_switch_on(string $name, bool $default): bool {
        $value = get_config('local_jedomi', $name);
        return $value === false ? $default : (bool) (int) $value;
    }

    /**
     * Answer size limit for every AI call.
     *
     * @return int
     */
    public static function get_max_tokens(): int {
        return ai_service::is_custom() ? ai_service::get_custom_max_tokens() : self::get_configured_max_tokens();
    }

    /**
     * Max tokens within the range the settings accept, the one limit of saving.
     *
     * @param int $maxtokens Max tokens.
     * @return int From MIN_MAX_TOKENS to MAX_MAX_TOKENS.
     */
    public static function clamp_max_tokens(int $maxtokens): int {
        return min(self::MAX_MAX_TOKENS, max(self::MIN_MAX_TOKENS, $maxtokens));
    }
}
