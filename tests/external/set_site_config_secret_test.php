<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\external;

/**
 * Tests that local_jedomi_set_site_config never writes a secret setting.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\set_site_config
 */
final class set_site_config_secret_test extends \advanced_testcase {
    /** @var string Secret of the site used by the tests. */
    private const SECRET = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('hmac_secret', self::SECRET, 'local_jedomi');
    }

    /**
     * Call the web service with a valid signature.
     *
     * @param string $name Setting name.
     * @param string $value Value.
     * @param string $plugin Plugin, empty for core.
     * @return array Result of the web service.
     */
    private function call(string $name, string $value, string $plugin): array {
        $params = ['name' => $name, 'value' => $value, 'plugin' => $plugin];
        ksort($params);
        $hash = hash('sha256', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $now = time();
        $signature = hash_hmac('sha256', "local_jedomi_set_site_config:{$now}:{$hash}", self::SECRET);
        return set_site_config::execute($name, $value, $plugin, $signature, $now, $hash);
    }

    /**
     * Secret settings of local_jedomi, of core and settings shown as passwords.
     *
     * @return array
     */
    public static function secret_provider(): array {
        return [
            'AI API key' => ['custom_api_key', 'local_jedomi'],
            'Datacurso license key' => ['datacurso_licensekey', 'local_jedomi'],
            'Datacurso pseudonym secret' => ['datacurso_pseudonym_secret', 'local_jedomi'],
            'Telegram bot token' => ['telegram_bot_token', 'local_jedomi'],
            'Telegram webhook secret' => ['telegram_webhook_secret', 'local_jedomi'],
            'chat token secret' => ['spt_secret', 'local_jedomi'],
            'SMTP password' => ['smtppass', ''],
            'proxy password' => ['proxypassword', ''],
            'password setting not listed by name' => ['cronremotepassword', ''],
        ];
    }

    /**
     * A secret setting is refused, and nothing is written to the settings nor to the config log.
     *
     * @dataProvider secret_provider
     * @param string $name Setting name.
     * @param string $plugin Plugin, empty for core.
     * @return void
     */
    public function test_secret_setting_is_refused(string $name, string $plugin): void {
        global $DB;
        $component = $plugin === '' ? 'core' : $plugin;
        $before = get_config($component, $name);
        $logs = $DB->count_records('config_log');

        $result = $this->call($name, 'leaked-secret-value', $plugin);

        $this->assertSame('error', $result['status']);
        $this->assertSame(get_string('config_key_secret_msg', 'local_jedomi'), $result['message']);
        $this->assertSame($before, get_config($component, $name), 'The setting is not changed');
        $this->assertSame($logs, $DB->count_records('config_log'), 'Nothing is written to the config log');
        $this->assertFalse($DB->record_exists_select('config_log', $DB->sql_like('value', ':v'), ['v' => '%leaked-secret%']));
    }

    /**
     * Core settings that grant or decide privileges.
     *
     * @return array
     */
    public static function privilege_provider(): array {
        return [
            'site administrators' => ['siteadmins'],
            'guest user' => ['siteguest'],
            'role of authenticated users' => ['defaultuserroleid'],
            'role of visitors not logged in' => ['notloggedinroleid'],
            'role of the guest user' => ['guestroleid'],
            'role of course creators in new courses' => ['creatornewroleid'],
            'alternate login address' => ['alternateloginurl'],
            'enabled authentication plugins' => ['auth'],
            'self registration plugin' => ['registerauth'],
            'site administrators in mixed case' => ['SiteAdmins'],
            'site administrators in upper case' => ['SITEADMINS'],
            'role of the guest user in mixed case' => ['GuestRoleId'],
        ];
    }

    /**
     * The AI never grants site administrator status nor changes the settings that decide privileges: they are refused
     * and nothing is written.
     *
     * @dataProvider privilege_provider
     * @param string $name Core setting name.
     * @return void
     */
    public function test_privilege_setting_is_refused(string $name): void {
        global $DB;
        $before = get_config('core', $name);
        $logs = $DB->count_records('config_log');
        $value = $name === 'alternateloginurl' ? 'https://attacker.example/login' : (string) get_admin()->id . ',999';

        $result = $this->call($name, $value, '');

        $this->assertSame('error', $result['status']);
        $this->assertSame(get_string('config_key_blocked_msg', 'local_jedomi'), $result['message']);
        $this->assertSame($before, get_config('core', $name), 'The setting is not changed');
        $this->assertSame($logs, $DB->count_records('config_log'), 'Nothing is written to the config log');
    }

    /**
     * An ordinary setting is still written.
     *
     * @return void
     */
    public function test_ordinary_setting_is_written(): void {
        $result = $this->call('fullname', 'Renamed site', '');

        $this->assertSame('success', $result['status']);
        $this->assertSame('Renamed site', get_config('core', 'fullname'));
    }

    /**
     * The secret list has no row for the settings of an AI provider: they are refused as not allowed instead.
     *
     * @return void
     */
    public function test_secret_list_has_no_ai_provider_component(): void {
        $keys = (new \ReflectionClassConstant(set_site_config::class, 'SECRET_KEYS'))->getValue();

        foreach (array_keys($keys) as $component) {
            $this->assertStringStartsNotWith('aiprovider_', $component);
        }
        $this->assertContains('custom_api_key', $keys['local_jedomi']);
        $this->assertContains('datacurso_licensekey', $keys['local_jedomi']);
    }
}
