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
 * Tests for the form of the Privacy tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\privacy_settings_form
 */
final class privacy_settings_form_test extends \advanced_testcase {
    /**
     * MDL-UNIT-010: the form returns the anonymization level and has no role boxes, only the note about the capability.
     *
     * @return void
     */
    public function test_form_returns_the_level_and_points_to_the_roles_page(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        privacy_settings_form::mock_submit(['anonymization_level' => 'strict']);

        $form = new privacy_settings_form(null);
        $data = $form->get_data();

        $this->assertSame('strict', $data->anonymization_level);
        $this->assertObjectNotHasProperty('role_visible_5', $data);
        $html = $form->render();
        $this->assertStringContainsString('local/jedomi:usechat', $html);
        $this->assertStringContainsString('/admin/roles/manage.php', $html);
    }

    /**
     * MDL-UNIT-010: an unknown anonymization level is rejected.
     *
     * @return void
     */
    public function test_unknown_level_is_rejected(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        privacy_settings_form::mock_submit(['anonymization_level' => 'everything']);

        $this->assertNull((new privacy_settings_form(null))->get_data());
    }

    /**
     * JEDOMI404-SEC-015: the form returns the privacy notice switch, its text and the policy address, and the switch is
     * on when nothing was saved.
     *
     * @return void
     */
    public function test_form_returns_the_privacy_notice_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $html = (new privacy_settings_form(null))->render();
        $this->assertMatchesRegularExpression(
            '/<input type="checkbox"[^>]*name="privacy_notice_enabled"[^>]*checked/',
            $html,
            'On by default'
        );

        privacy_settings_form::mock_submit([
            'anonymization_level' => 'basic',
            'privacy_notice_enabled' => 0,
            'privacy_notice_text' => 'Our **notice**.',
            'privacy_policy_url' => 'https://example.com/policy',
        ]);

        $data = (new privacy_settings_form(null))->get_data();

        $this->assertSame(0, (int) $data->privacy_notice_enabled);
        $this->assertSame('Our **notice**.', $data->privacy_notice_text);
        $this->assertSame('https://example.com/policy', $data->privacy_policy_url);
    }

    /**
     * JEDOMI404-SEC-015: a policy address that is not http or https is rejected.
     *
     * @return void
     */
    public function test_policy_url_must_be_http(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        privacy_settings_form::mock_submit([
            'anonymization_level' => 'basic',
            'privacy_notice_enabled' => 1,
            'privacy_policy_url' => 'ftp://example.com/policy',
        ]);

        $this->assertNull((new privacy_settings_form(null))->get_data());
    }
}
