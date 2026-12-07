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
 * Models, feature switches and token settings of the custom AI service.
 *
 * The getters Jedomi uses (get_model(), is_files_enabled()...) answer the settings of the custom service ({@see ai_service}):
 * its free-text models, and a feature is on only while its own switch (custom_*_enabled) is on and its model is set.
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
     * Chat model for every AI call.
     *
     * @return string The custom chat model; empty when none is saved.
     */
    public static function get_model(): string {
        return ai_service::get_custom_model(self::CAPABILITY_CHAT);
    }

    /**
     * Model that reads images and PDF pages.
     *
     * @return string The custom vision model; empty when none is saved.
     */
    public static function get_vision_model(): string {
        return ai_service::get_custom_model(self::CAPABILITY_VISION);
    }

    /**
     * Model that transcribes audio.
     *
     * @return string The custom audio model; empty when none is saved.
     */
    public static function get_audio_model(): string {
        return ai_service::get_custom_model(self::CAPABILITY_AUDIO);
    }

    /**
     * Model that reads the answers aloud in the voice conversation.
     *
     * @return string The custom speech model; empty when none is saved.
     */
    public static function get_speech_model(): string {
        return ai_service::get_custom_model(self::CAPABILITY_SPEECH);
    }

    /**
     * Voice that reads the answers aloud.
     *
     * @return string The custom voice; empty when none is saved.
     */
    public static function get_speech_voice(): string {
        return ai_service::get_custom_voice();
    }

    /**
     * Whether images, PDF pages and attached files can be processed: the images switch (custom_files_enabled, which covers
     * images only, despite its name) and the vision model. Documents need more: see {@see self::is_documents_enabled()}.
     *
     * @return bool
     */
    public static function is_files_enabled(): bool {
        return self::is_custom_feature_on('custom_files_enabled', self::CAPABILITY_VISION);
    }

    /**
     * Whether documents (PDF, and text files) can be read: only while file processing is on, the documents switch is on
     * and the address of the document service is saved. PDF files are turned into page images that the vision model
     * reads, and text files are read on the site (Word and PowerPoint files stay refused).
     *
     * @return bool
     */
    public static function is_documents_enabled(): bool {
        if (!self::is_files_enabled()) {
            return false;
        }
        return self::is_custom_switch_on('custom_documents_enabled') && ai_service::get_docservice_url() !== '';
    }

    /**
     * Whether audio can be transcribed: its switch and its audio model.
     *
     * @return bool
     */
    public static function is_audio_enabled(): bool {
        return self::is_custom_feature_on('custom_audio_enabled', self::CAPABILITY_AUDIO);
    }

    /**
     * Whether the voice conversation of the sidebar can be used: its switch, its speech model and its voice. Off while
     * audio processing is off, because what the user says is transcribed by the audio model.
     *
     * @return bool
     */
    public static function is_voice_enabled(): bool {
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
     * @param string $name Switch: a custom_*_enabled switch.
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
        return ai_service::get_custom_max_tokens();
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
