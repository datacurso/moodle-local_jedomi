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

namespace local_jedomi\external;

use core_external\external_api;
use local_jedomi\whatsapp\manager;

/**
 * Tests for the WhatsApp enable switch web service.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\set_whatsapp_enabled
 * @covers     \local_jedomi\local\service\admin_settings_service::set_whatsapp_enabled
 */
final class set_whatsapp_enabled_test extends \advanced_testcase {
    /**
     * Call the web service and clean its result like the AJAX layer does.
     *
     * @param bool $enabled Requested state.
     * @return array
     */
    private function call(bool $enabled): array {
        return external_api::clean_returnvalue(
            set_whatsapp_enabled::execute_returns(),
            set_whatsapp_enabled::execute($enabled)
        );
    }

    /**
     * Save every Cloud API credential, so the channel can be turned on.
     *
     * @return void
     */
    private function save_credentials(): void {
        manager::set_phone_number_id('123456789012345');
        manager::set_waba_id('987654321098765');
        manager::set_access_token('EAAG-access-token');
        manager::set_app_secret('the-app-secret');
        manager::set_verify_token('the-verify-token');
    }

    /**
     * With every credential saved, an administrator turns the channel on and off from the switch, and each change is
     * reported as a settings change of WhatsApp.
     *
     * @return void
     */
    public function test_admin_turns_the_channel_on_and_off(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->save_credentials();
        $sink = $this->redirectEvents();

        $this->assertSame(['enabled' => true, 'configured' => true], $this->call(true));
        $this->assertTrue(manager::is_enabled());
        $this->assertSame(['enabled' => false, 'configured' => true], $this->call(false));
        $this->assertFalse(manager::is_enabled());

        $events = array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \local_jedomi\event\settings_updated
        );
        $sink->close();
        $this->assertCount(2, $events);
    }

    /**
     * The switch keeps the rule of the form: the channel is not turned on while a Cloud API credential is missing, and
     * the answer says so.
     *
     * @return void
     */
    public function test_enabling_is_refused_while_a_credential_is_missing(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->save_credentials();
        unset_config('whatsapp_access_token', 'local_jedomi');

        $this->assertSame(['enabled' => false, 'configured' => false], $this->call(true));
        $this->assertFalse(manager::is_enabled());
        $this->assertSame('0', get_config('local_jedomi', 'whatsapp_enabled'));
    }

    /**
     * Users without the site configuration permission cannot change it.
     *
     * @return void
     */
    public function test_requires_site_config_capability(): void {
        $this->resetAfterTest();
        $this->save_credentials();
        $this->setUser($this->getDataGenerator()->create_user());

        try {
            set_whatsapp_enabled::execute(true);
            $this->fail('required_capability_exception expected');
        } catch (\required_capability_exception $e) {
            $this->assertFalse(manager::is_enabled());
        }
    }

    /**
     * The function is declared for AJAX and restricted to site administrators.
     *
     * @return void
     */
    public function test_service_is_declared_for_ajax(): void {
        $functions = [];
        require(__DIR__ . '/../../db/services.php');

        $this->assertArrayHasKey('local_jedomi_set_whatsapp_enabled', $functions);
        $declaration = $functions['local_jedomi_set_whatsapp_enabled'];
        $this->assertSame('local_jedomi\external\set_whatsapp_enabled', $declaration['classname']);
        $this->assertSame('write', $declaration['type']);
        $this->assertTrue($declaration['ajax']);
        $this->assertSame('moodle/site:config', $declaration['capabilities']);
    }
}
