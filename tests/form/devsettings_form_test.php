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

use local_jedomi\datacurso\ai_services_api;

/**
 * Tests for the form of the development URLs of the Datacurso AI services.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\devsettings_form
 */
final class devsettings_form_test extends \advanced_testcase {
    /**
     * Submit the form with both URLs.
     *
     * @param string $url Standard-region URL.
     * @param string $eu European-region URL.
     * @return \stdClass|null Submitted data, or null when the form is not valid.
     */
    private function submit(string $url, string $eu): ?\stdClass {
        devsettings_form::mock_submit([
            ai_services_api::DEV_URL_SETTING => $url,
            ai_services_api::DEV_URL_SETTING_EU => $eu,
        ]);
        $form = new devsettings_form(new \moodle_url('/local/jedomi/devsettings.php'));
        return $form->get_data();
    }

    public function test_current_data_is_empty_then_returns_saved_values(): void {
        $this->resetAfterTest();
        $this->assertSame(
            [ai_services_api::DEV_URL_SETTING => '', ai_services_api::DEV_URL_SETTING_EU => ''],
            devsettings_form::current_data()
        );

        set_config(ai_services_api::DEV_URL_SETTING, 'https://dev.example.test', 'local_jedomi');
        set_config(ai_services_api::DEV_URL_SETTING_EU, 'http://eu.example.test', 'local_jedomi');
        $this->assertSame(
            [
                ai_services_api::DEV_URL_SETTING => 'https://dev.example.test',
                ai_services_api::DEV_URL_SETTING_EU => 'http://eu.example.test',
            ],
            devsettings_form::current_data()
        );
    }

    public function test_save_sets_both_settings_and_logs_them(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        devsettings_form::save((object) [
            ai_services_api::DEV_URL_SETTING => ' https://dev.example.test ',
            ai_services_api::DEV_URL_SETTING_EU => 'http://eu.example.test',
        ]);

        $this->assertSame('https://dev.example.test', get_config('local_jedomi', ai_services_api::DEV_URL_SETTING));
        $this->assertSame('http://eu.example.test', get_config('local_jedomi', ai_services_api::DEV_URL_SETTING_EU));
        $this->assertSame('https://dev.example.test', ai_services_api::configured_base_url(false));
        $log = $DB->get_record('config_log', ['plugin' => 'local_jedomi', 'name' => ai_services_api::DEV_URL_SETTING]);
        $this->assertSame('https://dev.example.test', $log->value);
        $this->assertNull($log->oldvalue);
        $this->assertTrue($DB->record_exists(
            'config_log',
            ['plugin' => 'local_jedomi', 'name' => ai_services_api::DEV_URL_SETTING_EU]
        ));
    }

    public function test_save_empty_value_clears_the_setting_and_logs_the_change(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config(ai_services_api::DEV_URL_SETTING, 'https://dev.example.test', 'local_jedomi');
        set_config(ai_services_api::DEV_URL_SETTING_EU, 'https://eu.example.test', 'local_jedomi');

        devsettings_form::save((object) [ai_services_api::DEV_URL_SETTING => '', ai_services_api::DEV_URL_SETTING_EU => '']);

        $this->assertFalse(get_config('local_jedomi', ai_services_api::DEV_URL_SETTING));
        $this->assertFalse(get_config('local_jedomi', ai_services_api::DEV_URL_SETTING_EU));
        $this->assertSame('https://plugins-ai.datacurso.com', ai_services_api::configured_base_url(false));
        $log = $DB->get_record('config_log', ['plugin' => 'local_jedomi', 'name' => ai_services_api::DEV_URL_SETTING]);
        $this->assertSame('https://dev.example.test', $log->oldvalue);
        $this->assertSame('', $log->value);
    }

    public function test_save_unchanged_value_writes_no_log(): void {
        global $DB;
        $this->resetAfterTest();
        set_config(ai_services_api::DEV_URL_SETTING, 'https://dev.example.test', 'local_jedomi');

        devsettings_form::save((object) [
            ai_services_api::DEV_URL_SETTING => 'https://dev.example.test',
            ai_services_api::DEV_URL_SETTING_EU => '',
        ]);

        $this->assertSame(0, $DB->count_records('config_log', ['plugin' => 'local_jedomi']));
    }

    public function test_valid_urls_are_accepted(): void {
        $this->resetAfterTest();
        $data = $this->submit('https://dev.example.test:8443/base', 'http://localhost:8000');
        $this->assertNotNull($data);
        $this->assertSame('http://localhost:8000', $data->{ai_services_api::DEV_URL_SETTING_EU});
        $this->assertNotNull($this->submit('', ''));
    }

    /**
     * An invalid URL is rejected in either field.
     *
     * @dataProvider invalid_url_provider
     * @param string $value Value that must be rejected.
     */
    public function test_invalid_urls_are_rejected(string $value): void {
        $this->resetAfterTest();
        $this->assertNull($this->submit($value, ''));
        $this->assertNull($this->submit('', $value));
    }

    /**
     * Values that are not an absolute http or https URL with a host.
     *
     * @return array<string, array{string}>
     */
    public static function invalid_url_provider(): array {
        return [
            'no scheme' => ['dev.example.test'],
            'ftp scheme' => ['ftp://dev.example.test'],
            'javascript scheme' => ['javascript:alert(1)'],
            'no host' => ['https://'],
            'text' => ['not a url'],
        ];
    }

    public function test_require_site_admin_allows_admin_and_denies_manager(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        devsettings_form::require_site_admin();

        $manager = $this->getDataGenerator()->create_user();
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_system::instance()->id);
        $this->setUser($manager);

        $this->expectException(\moodle_exception::class);
        devsettings_form::require_site_admin();
    }
}
