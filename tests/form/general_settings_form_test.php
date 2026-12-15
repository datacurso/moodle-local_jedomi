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

/**
 * Tests for the form of the General tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\general_settings_form
 */
final class general_settings_form_test extends \advanced_testcase {
    /**
     * MDL-UNIT-012: a submitted form returns its values and no permission token secret.
     *
     * @return void
     */
    public function test_submitted_values_are_returned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        general_settings_form::mock_submit(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => 250, 'chat_rate_limit' => 20]);

        $data = (new general_settings_form())->get_data();

        $this->assertObjectNotHasProperty('spt_secret', $data);
        $this->assertSame(250, $data->sql_row_limit_web);
        $this->assertSame('20', $data->chat_rate_limit);
    }

    /**
     * The FAQ glossary selector lists the glossaries of the site and the support channels text is returned as sent.
     *
     * @return void
     */
    public function test_faq_settings_are_offered_and_returned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $glossary = $this->getDataGenerator()->create_module('glossary', ['course' => SITEID, 'name' => 'Preguntas']);
        $this->assertArrayHasKey((int) $glossary->cmid, \local_jedomi\local\faq::glossary_options());
        general_settings_form::mock_submit(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => 100, 'chat_rate_limit' => 10, 'catalogue_upcoming_days' => 90,
            'faq_glossary_cmid' => $glossary->cmid, 'support_channels' => 'Mail help@example.org']);

        $data = (new general_settings_form())->get_data();

        $this->assertNotNull($data);
        $this->assertSame((int) $glossary->cmid, (int) $data->faq_glossary_cmid);
        $this->assertSame('Mail help@example.org', $data->support_channels);
    }

    /**
     * MDL-UNIT-013: the permission token secret is generated automatically, so the form no longer shows a field nor a
     * Security card for it, and its strings are gone; the secret itself keeps working.
     *
     * @return void
     */
    public function test_permission_token_secret_is_not_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $form = new general_settings_form();
        ob_start();
        $form->display();
        $html = ob_get_clean();

        $this->assertStringNotContainsString('spt_secret', $html);
        $this->assertStringNotContainsString('securityheader', $html);
        $this->assertStringNotContainsString('Permission token secret', $html);
        foreach (['spt_secret', 'spt_secret_help', 'security_heading', 'security_heading_help'] as $string) {
            $this->assertFalse(get_string_manager()->string_exists($string, 'local_jedomi'), $string);
        }
        $this->assertNotSame('', \local_jedomi_get_spt_secret(), 'The secret is still generated');
    }

    /**
     * MDL-INT-008: the training data option had no effect, so it is no longer shown nor saved, and the upgrade removes
     * its stored value.
     *
     * @return void
     */
    public function test_training_data_option_is_not_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        general_settings_form::mock_submit([
            'profiler_slow_ms' => 1000,
            'profiler_retention_days' => 30,
            'collect_training_data' => 1,
        ]);

        $form = new general_settings_form();
        ob_start();
        $form->display();
        $html = ob_get_clean();
        $data = $form->get_data();

        $this->assertStringNotContainsString('collect_training_data', $html);
        $this->assertObjectNotHasProperty('collect_training_data', $data);
        $this->assertFalse(get_string_manager()->string_exists('collect_training_data', 'local_jedomi'));
        $upgrade = file_get_contents(__DIR__ . '/../../db/upgrade.php');
        $this->assertStringContainsString("unset_config('collect_training_data', 'local_jedomi')", $upgrade);
    }

    /**
     * The row limit of the web chat is in the General tab, with a help button, and accepts only 10 to 1000.
     *
     * @dataProvider row_limit_provider
     * @param int $value Submitted value.
     * @param bool $valid Whether it is accepted.
     * @return void
     */
    public function test_web_row_limit_is_validated(int $value, bool $valid): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new general_settings_form();

        $errors = $form->validation(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => $value], []);

        if ($valid) {
            $this->assertArrayNotHasKey('sql_row_limit_web', $errors);
        } else {
            $this->assertSame(get_string('sql_row_limit_web_invalid', 'local_jedomi'), $errors['sql_row_limit_web']);
        }
        $html = $form->render();
        $this->assertStringContainsString('name="sql_row_limit_web"', $html);
        $this->assertStringContainsString(s(get_string('sql_row_limit_web', 'local_jedomi')), $html);
    }

    /**
     * Row limits and whether they are accepted.
     *
     * @return array
     */
    public static function row_limit_provider(): array {
        return [
            'below' => [9, false],
            'lowest' => [10, true],
            'default' => [100, true],
            'highest' => [1000, true],
            'above' => [1001, false],
        ];
    }

    /**
     * JEDOMI-SEC-006: the message limit of the web chat is in the General tab, with a help button and the default of 10,
     * and accepts only 0 (no limit) to 120.
     *
     * @dataProvider chat_rate_limit_provider
     * @param int $value Submitted value.
     * @param bool $valid Whether it is accepted.
     * @return void
     */
    public function test_chat_rate_limit_is_validated(int $value, bool $valid): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new general_settings_form();

        $errors = $form->validation(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => 100, 'chat_rate_limit' => $value], []);

        if ($valid) {
            $this->assertArrayNotHasKey('chat_rate_limit', $errors);
        } else {
            $this->assertSame(get_string('chat_rate_limit_invalid', 'local_jedomi'), $errors['chat_rate_limit']);
        }
        $html = $form->render();
        $this->assertStringContainsString('name="chat_rate_limit"', $html);
        $this->assertStringContainsString('value="10"', $html);
        $this->assertStringContainsString(s(get_string('chat_rate_limit', 'local_jedomi')), $html);
        $this->assertNotEmpty(get_string('chat_rate_limit_help', 'local_jedomi'));
    }

    /**
     * Message limits and whether they are accepted.
     *
     * @return array
     */
    public static function chat_rate_limit_provider(): array {
        return [
            'negative' => [-1, false],
            'off' => [0, true],
            'default' => [10, true],
            'highest' => [120, true],
            'above' => [121, false],
        ];
    }

    /**
     * REL-002: an empty or non-numeric message limit is refused, never saved as 0 (no limit).
     *
     * @dataProvider invalid_chat_rate_limit_provider
     * @param string $value Submitted value.
     * @return void
     */
    public function test_chat_rate_limit_must_be_a_number(string $value): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new general_settings_form();

        $errors = $form->validation(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => 100, 'chat_rate_limit' => $value], []);
        $this->assertSame(get_string('chat_rate_limit_invalid', 'local_jedomi'), $errors['chat_rate_limit']);

        general_settings_form::mock_submit(['profiler_slow_ms' => 1000, 'profiler_retention_days' => 30,
            'sql_row_limit_web' => 100, 'chat_rate_limit' => $value]);
        $this->assertNull((new general_settings_form())->get_data());
    }

    /**
     * Message limits that are not whole numbers.
     *
     * @return array
     */
    public static function invalid_chat_rate_limit_provider(): array {
        return [
            'empty' => [''],
            'text' => ['abc'],
            'decimal' => ['2.5'],
        ];
    }
}
