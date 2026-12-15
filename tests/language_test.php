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

namespace local_jedomi;

/**
 * Tests for the English and Spanish language strings of Jedomi.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class language_test extends \basic_testcase {
    use \local_jedomi\tests\spanish_strings;

    /**
     * MDL-UNIT-058: both languages declare the same strings, no visible text is fixed in code or templates and no
     * declared string is unused.
     *
     * A string counts as used when its key appears in the code, the templates, the JavaScript or the tests of the plugin,
     * or when it belongs to a family whose key is built at run time (listed below with the code that builds it).
     *
     * @return void
     */
    public function test_english_and_spanish_declare_the_same_used_strings(): void {
        $root = dirname(__DIR__);
        // The files are read directly: the string manager fills a missing Spanish string with the English one.
        $read = static function (string $lang) use ($root): array {
            $string = [];
            include($root . "/lang/{$lang}/local_jedomi.php");
            return $string;
        };
        $en = $read('en');
        $es = $read('es');
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($es))), 'Every string is translated');
        $this->assertSame([], array_values(array_diff(array_keys($es), array_keys($en))), 'No Spanish string is left over');

        $source = '';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root));
            $skipped = preg_match('#^/(lang|amd/build|\.git|node_modules)/#', $path);
            if ($skipped || !preg_match('/\.(php|js|mustache|feature)$/', $path)) {
                continue;
            }
            $source .= file_get_contents($file->getPathname()) . "\n";
        }

        // Families whose key is built at run time: help buttons (addHelpButton($field, $field)), anonymisation levels
        // (privacy_settings_form), API roles (apis_tab), course modes (course_settings_form), creator reasons
        // (agent_runner), profiler origins (query_log report entity), spoken placeholders (speech_service), Telegram guide steps
        // (integrations_tab), tool progress labels (webhook_handler, by the name of the tool the AI calls) and the
        // corners, sides, distances and length errors of personalization_settings_form, and the verification results of
        // the custom AI service (custom_verify_<reason>, verify_custom_service and ai_settings_service).
        $dynamic = [
            '/^privacy:metadata/', '/^jedomi:/', '/^cachedef_/', '/^messageprovider:/', '/^pluginname$/',
            '/_help$/',
            '/^anon_[a-z_]+_desc$/',
            '/^api_role_/',
            '/^course_mode_/',
            '/^agent_disabled_reason_creator_/',
            '/^query_profiler_origin_/',
            '/^speech_placeholder_/',
            '/^telegram_step(U?\d)_(title|desc)$/',
            '/^tool_progress_/',
            '/^personalization_(corner|side|offset)_/',
            '/^personalization_[a-z_]+_toolong$/',
            '/^custom_verify_[a-z_]+$/',
        ];
        $unused = [];
        foreach (array_keys($en) as $key) {
            foreach ($dynamic as $pattern) {
                if (preg_match($pattern, $key)) {
                    continue 2;
                }
            }
            if (!preg_match('/(?<![A-Za-z0-9_:])' . preg_quote($key, '/') . '(?![A-Za-z0-9_])/', $source)) {
                $unused[] = $key;
            }
        }
        $this->assertSame([], $unused, 'Every declared string is used');
    }

    /**
     * M44-S12: the strings of the retired Datacurso provider plugin that no longer apply (its per-model prices, the
     * model listing note of the provider and its legacy switches) are gone in both languages, and the help texts do not
     * describe the provider plugin. The Datacurso service brought back its own strings: the service select, the license,
     * the credit errors and the models, switches, voice and max tokens of its fields.
     *
     * @return void
     */
    public function test_provider_strings_are_pruned_and_the_datacurso_field_strings_are_back(): void {
        $root = dirname(__DIR__);
        $back = [
            'model', 'model_help', 'vision_model', 'vision_model_help', 'audio_model', 'audio_model_help',
            'speech_model', 'speech_model_help', 'speech_voice', 'speech_voice_help', 'files_enabled', 'files_enabled_help',
            'files_processing', 'audio_enabled', 'audio_enabled_help', 'audio_processing', 'voice_enabled',
            'voice_enabled_help', 'voice_conversation', 'max_tokens', 'max_tokens_help', 'error_invalid_model',
            'error_invalid_voice',
        ];
        foreach (['en', 'es'] as $lang) {
            $string = [];
            include($root . "/lang/{$lang}/local_jedomi.php");
            $this->assertSame([], array_values(array_diff($back, array_keys($string))), "Datacurso field strings missing in {$lang}");
            $this->assertArrayNotHasKey('datacurso_license_key_saved', $string, "The 'key is saved' placeholder is gone in {$lang}");
            foreach ($string as $key => $value) {
                if (str_starts_with($key, 'privacy:metadata:jedomi_custom')) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression('/AI provider|licen[cs]e of the Datacurso|credits? of the Datacurso|'
                    . 'proveedor de IA|créditos de Datacurso/iu', (string) $value, "{$lang}/{$key} describes the retired provider");
            }
        }
    }

    /**
     * MDL-UNIT-059: Spanish strings use usted consistently, without voseo, tuteo or unnecessary English terms. Quoted
     * examples, code, placeholders, commands and technical identifiers are not checked.
     *
     * @return void
     */
    public function test_spanish_strings_use_neutral_usted(): void {
        $manager = get_string_manager();
        $es = self::plugin_spanish_strings();
        $en = $manager->load_component_strings('local_jedomi', 'en', true);
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($es))), 'Every string is translated');

        $tuteo = '/\b(tú|vos|tenés|podés|querés|sabés|hacé|escribí|elegí|usá|intentá|tu|tus|te|ti|contigo|puedes|tienes|'
            . 'quieres|debes|necesitas|haz)\b/iu';
        $english = '/\b(admin|manager|student|teacher|dashboard|e-?mails?|default|click|login|logout|feedback|upload|'
            . 'download|webservice)\b/iu';
        $technical = ['/"[^"]*"/u', '/«[^»]*»/u', '/<code>.*?<\/code>/u', '/\{\$a[^}]*\}/u', '/@\w+/u', '/\/\w+/u',
            '/\b\w+_\w+\b/u'];
        foreach ($es as $key => $value) {
            $text = preg_replace($technical, ' ', (string) $value);
            $this->assertDoesNotMatchRegularExpression($tuteo, $text, "es/{$key} uses tuteo or voseo");
            $this->assertDoesNotMatchRegularExpression($english, $text, "es/{$key} keeps an English term");
        }
    }

    /**
     * READ-001: the signal of a slow answer names Jedomi and reads naturally in both languages.
     *
     * @return void
     */
    public function test_still_working_names_jedomi(): void {
        $manager = get_string_manager();
        $en = $manager->load_component_strings('local_jedomi', 'en', true);

        $this->assertSame('Jedomi is still working on your answer…', $en['still_working']);
        $this->assertSame('Jedomi sigue trabajando en su respuesta…', self::plugin_spanish_strings()['still_working']);
    }

    /**
     * U7: the help of the document fields describes the documents of the custom service of
     * 1.6.3: PDF and text files need the documents switch and the document service; Word and PowerPoint are refused.
     *
     * @return void
     */
    public function test_custom_documents_help_is_current(): void {
        foreach (['custom_docservice_url_help', 'custom_documents_enabled_help'] as $key) {
            $this->assertStringContainsString('.txt', get_string($key, 'local_jedomi'), $key);
            $this->assertStringContainsString('.txt', self::plugin_spanish_string($key), $key);
        }
        $this->assertStringContainsString('also need', get_string('custom_docservice_url_help', 'local_jedomi'));
    }

    /**
     * Every cache definition declared in db/caches.php has its cachedef_ string in English and in Spanish, so the cache
     * administration page never shows a missing string.
     *
     * @return void
     */
    public function test_every_cache_definition_has_a_name(): void {
        $definitions = [];
        include(dirname(__DIR__) . '/db/caches.php');
        $this->assertNotEmpty($definitions);

        $en = get_string_manager()->load_component_strings('local_jedomi', 'en', true);
        $es = self::plugin_spanish_strings();
        foreach (array_keys($definitions) as $name) {
            $this->assertArrayHasKey("cachedef_{$name}", $en, "en/cachedef_{$name} is missing");
            $this->assertNotSame('', trim($en["cachedef_{$name}"]), "en/cachedef_{$name} is empty");
            $this->assertArrayHasKey("cachedef_{$name}", $es, "es/cachedef_{$name} is missing");
            $this->assertNotSame('', trim($es["cachedef_{$name}"]), "es/cachedef_{$name} is empty");
        }
    }

    /**
     * The quick actions read like a request of the user: no message they send names an internal tool of the AI.
     *
     * @return void
     */
    public function test_quick_action_messages_do_not_name_tools(): void {
        $tools = '/\b(send_messages|execute_sql|ws_execute|ws_search)\b/';
        foreach (['en', 'es'] as $lang) {
            $string = [];
            include(dirname(__DIR__) . "/lang/{$lang}/local_jedomi.php");
            $messages = array_filter($string, static fn($key) => preg_match('/^qa_\w+_msg$/', $key), ARRAY_FILTER_USE_KEY);
            $this->assertNotEmpty($messages);
            foreach ($messages as $key => $value) {
                $this->assertDoesNotMatchRegularExpression($tools, $value, "{$lang}/{$key} names a tool");
            }
        }
    }

    /**
     * The help of the chat permission describes the access of visitors: the guest role has the permission, so guests and
     * users who are not logged in get the chat, with the orientation answers and the limits of visitors.
     *
     * @return void
     */
    public function test_role_visibility_help_describes_visitor_access(): void {
        $en = get_string('role_visibility_help', 'local_jedomi');
        $es = self::plugin_spanish_string('role_visibility_help');
        $this->assertStringNotContainsString('do not get it', $en);
        $this->assertStringNotContainsString('todavía no lo tienen', $es);
        $this->assertStringContainsString('Guest role', $en);
        $this->assertStringContainsString('rol Invitado', $es);
    }
}
