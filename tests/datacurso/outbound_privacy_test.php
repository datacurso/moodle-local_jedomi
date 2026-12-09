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

namespace local_jedomi\datacurso;

/**
 * Tests for the pseudonym of the users sent to the Datacurso services.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\datacurso\outbound_privacy
 */
final class outbound_privacy_test extends \advanced_testcase {
    /**
     * The pseudonym is stable, has the shape of a token, and does not contain the user id.
     */
    public function test_pseudonym_is_stable_and_not_the_user_id(): void {
        $this->resetAfterTest();

        $first = outbound_privacy::pseudonymise_userid(42);

        $this->assertSame($first, outbound_privacy::pseudonymise_userid(42));
        $this->assertSame($first, outbound_privacy::pseudonymise_userid('42'));
        $this->assertNotSame($first, outbound_privacy::pseudonymise_userid(43));
        $this->assertTrue(outbound_privacy::is_pseudonym($first));
        $this->assertNotSame('42', $first);
    }

    /**
     * The secret is created once, kept encrypted, and different sites get different pseudonyms.
     */
    public function test_secret_is_created_once_and_kept_encrypted(): void {
        $this->resetAfterTest();
        unset_config(outbound_privacy::SECRET_SETTING, 'local_jedomi');

        $secret = outbound_privacy::get_pseudonym_secret();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);
        $this->assertSame($secret, outbound_privacy::get_pseudonym_secret());
        $this->assertNotSame($secret, (string) get_config('local_jedomi', outbound_privacy::SECRET_SETTING));

        $before = outbound_privacy::pseudonymise_userid(1);
        unset_config(outbound_privacy::SECRET_SETTING, 'local_jedomi');
        $this->assertNotSame($before, outbound_privacy::pseudonymise_userid(1));
    }

    /**
     * A value that already is a pseudonym is kept; any other value is pseudonymised, and an empty one never gives an empty
     * token.
     */
    public function test_value_is_pseudonymised_unless_it_already_is_a_pseudonym(): void {
        $this->resetAfterTest();
        $token = outbound_privacy::pseudonymise_userid(5);

        $this->assertSame($token, outbound_privacy::pseudonymise_userid_value($token));
        $this->assertSame($token, outbound_privacy::pseudonymise_userid_value(5));
        $this->assertSame($token, outbound_privacy::pseudonymise_userid_value('5'));
        $this->assertTrue(outbound_privacy::is_pseudonym(outbound_privacy::pseudonymise_userid_value(null)));
        $this->assertFalse(outbound_privacy::is_pseudonym('5'));
        $this->assertFalse(outbound_privacy::is_pseudonym(strtoupper($token)));
    }
}
