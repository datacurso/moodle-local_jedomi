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

namespace local_jedomi\local\service;

/**
 * Tests for the privacy notice that must be accepted before the chat (JEDOMI404-SEC-015).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\privacy_notice_service
 */
final class privacy_notice_service_test extends \advanced_testcase {
    /**
     * The notice is on when it was never saved, and its text is the default language string.
     *
     * @return void
     */
    public function test_defaults_are_enabled_with_the_default_text(): void {
        $this->resetAfterTest();

        $this->assertTrue(privacy_notice_service::is_enabled());
        $this->assertSame(get_string('privacy_notice_default', 'local_jedomi'), privacy_notice_service::text());
        $this->assertSame('', privacy_notice_service::policy_url());

        set_config('privacy_notice_enabled', 0, 'local_jedomi');
        $this->assertFalse(privacy_notice_service::is_enabled());
    }

    /**
     * A saved text replaces the default one; an empty text falls back to it. Only http(s) policy addresses are used.
     *
     * @return void
     */
    public function test_saved_text_and_policy_url(): void {
        $this->resetAfterTest();

        set_config('privacy_notice_text', '  Custom notice.  ', 'local_jedomi');
        $this->assertSame('Custom notice.', privacy_notice_service::text());
        set_config('privacy_notice_text', '   ', 'local_jedomi');
        $this->assertSame(get_string('privacy_notice_default', 'local_jedomi'), privacy_notice_service::text());

        set_config('privacy_policy_url', 'https://example.com/policy', 'local_jedomi');
        $this->assertSame('https://example.com/policy', privacy_notice_service::policy_url());
        set_config('privacy_policy_url', 'javascript:alert(1)', 'local_jedomi');
        $this->assertSame('', privacy_notice_service::policy_url());
        set_config('privacy_policy_url', 'ftp://example.com/policy', 'local_jedomi');
        $this->assertSame('', privacy_notice_service::policy_url());
    }

    /**
     * The version changes when the text or the policy address change, so a changed notice must be accepted again.
     *
     * @return void
     */
    public function test_version_changes_with_the_text_and_the_url(): void {
        $this->resetAfterTest();

        $default = privacy_notice_service::version();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $default);

        set_config('privacy_notice_text', 'Another notice.', 'local_jedomi');
        $text = privacy_notice_service::version();
        $this->assertNotSame($default, $text);

        set_config('privacy_policy_url', 'https://example.com/policy', 'local_jedomi');
        $this->assertNotSame($text, privacy_notice_service::version());
    }

    /**
     * A logged-in user accepts the current version in a user preference; a new version must be accepted again.
     *
     * @return void
     */
    public function test_user_accepts_the_current_version(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->assertFalse(privacy_notice_service::has_accepted((int) $user->id));
        $this->assertNotNull(privacy_notice_service::refusal((int) $user->id));

        $version = privacy_notice_service::accept((int) $user->id);

        $this->assertSame(privacy_notice_service::version(), $version);
        $this->assertSame($version, get_user_preferences(privacy_notice_service::PREFERENCE, null, $user->id));
        $this->assertTrue(privacy_notice_service::has_accepted((int) $user->id));
        $this->assertNull(privacy_notice_service::refusal((int) $user->id));
        $this->assertFalse(privacy_notice_service::has_accepted((int) $other->id), 'Each user accepts for themselves');

        set_config('privacy_notice_text', 'A changed notice.', 'local_jedomi');
        $this->assertFalse(privacy_notice_service::has_accepted((int) $user->id), 'A changed notice is accepted again');
    }

    /**
     * Site administrators are not exempt: they see the notice users see.
     *
     * @return void
     */
    public function test_admin_is_not_exempt(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $refusal = privacy_notice_service::refusal((int) get_admin()->id);

        $this->assertSame('privacy_notice_required', $refusal['code'] ?? null);
        $this->assertSame(get_string('privacy_notice_required', 'local_jedomi'), $refusal['message']);
    }

    /**
     * A visitor (not logged in) keeps the accepted version in the session, never in a preference.
     *
     * @return void
     */
    public function test_visitor_accepts_in_the_session(): void {
        global $DB, $SESSION;
        $this->resetAfterTest();
        $this->setUser(null);

        $this->assertFalse(privacy_notice_service::has_accepted(0));

        $version = privacy_notice_service::accept(0);

        $this->assertSame($version, $SESSION->local_jedomi_privacy_accepted ?? null);
        $this->assertTrue(privacy_notice_service::has_accepted(0));
        $this->assertSame(0, $DB->count_records('user_preferences', ['name' => privacy_notice_service::PREFERENCE]));

        // The guest user is a visitor too: the acceptance stays in the session, never in a preference of the guest account.
        $this->setGuestUser();
        unset($SESSION->local_jedomi_privacy_accepted);
        $guestid = (int) guest_user()->id;
        $this->assertFalse(privacy_notice_service::has_accepted($guestid));
        privacy_notice_service::accept($guestid);
        $this->assertTrue(privacy_notice_service::has_accepted($guestid));
        $this->assertNull(get_user_preferences(privacy_notice_service::PREFERENCE, null, $guestid));
    }

    /**
     * With the notice off nothing has to be accepted.
     *
     * @return void
     */
    public function test_disabled_notice_requires_nothing(): void {
        $this->resetAfterTest();
        set_config('privacy_notice_enabled', 0, 'local_jedomi');
        $user = $this->getDataGenerator()->create_user();

        $this->assertNull(privacy_notice_service::refusal((int) $user->id));
        $this->assertFalse(privacy_notice_service::sidebar_config((int) $user->id)['required']);
    }

    /**
     * The panel gets the notice with its text formatted and cleaned on the server, and the policy link.
     *
     * @return void
     */
    public function test_sidebar_config_has_the_formatted_notice(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        set_config('privacy_notice_text', "**Read** this.<script>alert(1)</script>", 'local_jedomi');
        set_config('privacy_policy_url', 'https://example.com/policy', 'local_jedomi');

        $notice = privacy_notice_service::sidebar_config((int) $user->id);

        $this->assertTrue($notice['required']);
        $this->assertSame(get_string('privacy_notice_title', 'local_jedomi'), $notice['title']);
        $this->assertStringContainsString('<strong>Read</strong>', $notice['text_html']);
        $this->assertStringNotContainsString('<script', $notice['text_html']);
        $this->assertSame('https://example.com/policy', $notice['policy_url']);
        $this->assertSame(get_string('privacy_notice_policy_link', 'local_jedomi'), $notice['policy_link_label']);
        $this->assertSame(get_string('privacy_notice_accept', 'local_jedomi'), $notice['accept_label']);

        privacy_notice_service::accept((int) $user->id);
        $this->assertFalse(privacy_notice_service::sidebar_config((int) $user->id)['required']);
    }
}
