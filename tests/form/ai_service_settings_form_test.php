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
use local_jedomi\ai\model_settings;
use local_jedomi\local\secret_store;

/**
 * Tests for the form of the "AI service" tab.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\ai_service_settings_form
 */
final class ai_service_settings_form_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'aiservice']));
    }

    /**
     * Build the form and return its MoodleQuickForm.
     *
     * @return \MoodleQuickForm
     */
    private function mform(): \MoodleQuickForm {
        $form = new ai_service_settings_form(null);
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        return $property->getValue($form);
    }

    /**
     * The form builds on a site without any AI provider and has the fields of the custom service, no service select.
     *
     * @return void
     */
    public function test_form_builds_without_a_provider_or_service_select(): void {
        $mform = $this->mform();

        $this->assertFalse($mform->elementExists('ai_service'));
        foreach (['model', 'files_enabled', 'vision_model', 'audio_enabled', 'speech_model', 'max_tokens'] as $absent) {
            $this->assertFalse($mform->elementExists($absent), $absent);
        }
        foreach (['enabled', 'custom_gateway_url', 'custom_api_key', 'custom_allow_http', 'custom_verify', 'custom_verified',
            'custom_model', 'custom_files_enabled', 'custom_vision_model', 'custom_documents_enabled',
            'custom_docservice_url', 'custom_audio_enabled', 'custom_audio_model', 'custom_voice_enabled',
            'custom_speech_model', 'custom_speech_voice', 'custom_max_tokens', 'custom_context_window', 'ai_timeout'] as $field) {
            $this->assertTrue($mform->elementExists($field), $field);
        }
        $this->assertSame('advcheckbox', $mform->getElement('enabled')->getType());
        $this->assertSame('passwordunmask', $mform->getElement('custom_api_key')->getType());
        $this->assertSame('text', $mform->getElement('custom_model')->getType());
    }

    /**
     * Dependent fields hide with hideIf: the model fields until the connection is verified, the fields of a switch
     * until it is on. Enabled, the connection and the timeout are always shown.
     *
     * @return void
     */
    public function test_dependent_fields_are_hidden_with_hideif(): void {
        $mform = $this->mform();
        [, $dependencies] = $mform->getLockOptionObject();
        $hide = \MoodleQuickForm::DEP_HIDE;

        $this->assertArrayNotHasKey('ai_service', $dependencies);
        $models = ['custom_model', 'custom_files_enabled', 'custom_vision_model', 'custom_documents_enabled',
            'custom_docservice_url', 'custom_audio_enabled', 'custom_audio_model', 'custom_voice_enabled', 'custom_speech_model',
            'custom_speech_voice', 'custom_max_tokens', 'custom_context_window'];
        $this->assertSame($models, $dependencies['custom_verified']['neq']['1'][$hide]);
        $this->assertContains('custom_vision_model', $dependencies['custom_files_enabled']['notchecked'][1][$hide]);
        $this->assertContains('custom_docservice_url', $dependencies['custom_documents_enabled']['notchecked'][1][$hide]);
        $this->assertContains('custom_audio_model', $dependencies['custom_audio_enabled']['notchecked'][1][$hide]);
        foreach (['custom_speech_model', 'custom_speech_voice'] as $field) {
            $this->assertContains($field, $dependencies['custom_voice_enabled']['notchecked'][1][$hide]);
        }
        $hidden = [];
        array_walk_recursive($dependencies, static function ($name) use (&$hidden): void {
            $hidden[] = $name;
        });
        foreach (['enabled', 'custom_gateway_url', 'custom_api_key', 'custom_allow_http', 'custom_verify', 'ai_timeout'] as $shown) {
            $this->assertNotContains($shown, $hidden, $shown);
        }
    }

    /**
     * The saved key never reaches the page; the field shows that a key is saved.
     *
     * @return void
     */
    public function test_saved_key_never_reaches_the_page(): void {
        set_config('custom_gateway_url', 'https://api.example.com', 'local_jedomi');
        secret_store::set('custom_api_key', 'sk-secret-value');
        set_config('custom_model', 'llama', 'local_jedomi');

        $form = new ai_service_settings_form(null);
        $form->set_data(\local_jedomi\local\service\ai_settings_service::get_data());
        $html = $form->render();

        $this->assertStringNotContainsString('sk-secret-value', $html);
        $this->assertStringContainsString(s(get_string('custom_api_key_saved', 'local_jedomi')), $html);
    }

    /**
     * A key that cannot be decrypted shows a warning to enter it again; a readable one does not.
     *
     * @return void
     */
    public function test_unreadable_key_shows_a_warning(): void {
        [$method, $data] = explode(':', secret_store::encrypt('sk-secret'), 2);
        $raw = base64_decode($data);
        $raw[30] = chr(ord($raw[30]) ^ 0x01);
        set_config('custom_api_key', $method . ':' . base64_encode($raw), 'local_jedomi');
        $warning = get_string('custom_api_key_unreadable', 'local_jedomi');

        $mform = $this->mform();
        $this->assertSame($warning, $mform->getElement('custom_api_key')->getAttribute('placeholder'));
        $this->assertStringContainsString($warning, $mform->getElement('custom_api_key_unreadable')->toHtml());

        secret_store::set('custom_api_key', 'sk-new');
        $mform = $this->mform();
        $this->assertFalse($mform->elementExists('custom_api_key_unreadable'));
        $this->assertSame(
            get_string('custom_api_key_saved', 'local_jedomi'),
            $mform->getElement('custom_api_key')->getAttribute('placeholder')
        );
    }

    /**
     * Max tokens default to the value that fits the known window; the window shows the detected length.
     *
     * @return void
     */
    public function test_token_defaults_and_detected_window(): void {
        $this->assertSame((string) model_settings::DEFAULT_MAX_TOKENS, (string) $this->mform()->_defaultValues['custom_max_tokens']);

        set_config('custom_model', 'chat-model', 'local_jedomi');
        set_config('custom_context_lengths', json_encode(['chat-model' => 8192]), 'local_jedomi');
        $mform = $this->mform();

        $this->assertSame('4096', (string) $mform->_defaultValues['custom_max_tokens']);
        $this->assertSame(
            get_string('custom_context_window_detected', 'local_jedomi', 8192),
            $mform->getElement('custom_context_window')->getAttribute('placeholder')
        );
    }

    /**
     * Without a window for the chat model the form warns, and the warning hides while a window is typed.
     *
     * @return void
     */
    public function test_unknown_context_window_is_warned(): void {
        $this->assertFalse($this->mform()->elementExists('custom_context_window_unknown'));

        set_config('custom_model', 'chat-model', 'local_jedomi');
        $mform = $this->mform();

        $this->assertTrue($mform->elementExists('custom_context_window_unknown'));
        [, $dependencies] = $mform->getLockOptionObject();
        $this->assertContains(
            'custom_context_window_unknown',
            $dependencies['custom_context_window']['neq'][''][\MoodleQuickForm::DEP_HIDE]
        );
    }

    /**
     * The form validates through ai_settings_service: a bad timeout or an unverified pair is refused, nothing returned.
     *
     * @return void
     */
    public function test_validation_goes_through_the_settings_service(): void {
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
        ai_service::remember_verified('https://api.example.com', 'sk-new-key');
        $valid = [
            'enabled' => 1,
            'custom_gateway_url' => 'https://api.example.com/v1',
            'custom_api_key' => 'sk-new-key',
            'custom_allow_http' => 0,
            'custom_verified' => 1,
            'custom_model' => 'llama',
            'custom_max_tokens' => '',
            'custom_context_window' => '',
            'ai_timeout' => '60',
        ];

        ai_service_settings_form::mock_submit($valid);
        $data = (new ai_service_settings_form(null))->get_data();
        $this->assertNotNull($data);
        $this->assertSame('llama', $data->custom_model);

        ai_service_settings_form::mock_submit(['ai_timeout' => '0'] + $valid);
        $this->assertNull((new ai_service_settings_form(null))->get_data());

        ai_service_settings_form::mock_submit(['custom_gateway_url' => 'https://other.example.com'] + $valid);
        $this->assertNull((new ai_service_settings_form(null))->get_data());
    }
}
