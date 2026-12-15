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

use local_jedomi\local\secret_store;

/**
 * The user pseudonym sent to the Datacurso services instead of the Moodle user id.
 *
 * The services need a stable per-person key for their per-user accounting and rate limits, but not the Moodle id. The
 * pseudonym is an HMAC of the id keyed with a secret generated once for the site (kept encrypted, never transmitted), so
 * the same user on the same site always gets the same token, the id cannot be recovered from it and tokens cannot be
 * correlated across sites. Resolving a token back to a user is out of scope here (it serves the consumption reports,
 * which this build does not have), so no cache or user_deleted observer is needed.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class outbound_privacy {
    /** @var string Setting that holds the (encrypted) secret that keys the pseudonyms. */
    public const SECRET_SETTING = 'datacurso_pseudonym_secret';

    /**
     * The secret that keys the user pseudonyms of this site: 64 hexadecimal characters created on first use.
     *
     * It is deliberately not the site UUID sent to the services as site_id: a key known to the recipient would make the
     * tokens reversible by enumerating user ids.
     *
     * @return string
     */
    public static function get_pseudonym_secret(): string {
        return secret_store::get_or_generate(self::SECRET_SETTING, 32);
    }

    /**
     * Derive a stable, non-reversible, site-scoped token for a user id (32 lowercase hexadecimal characters).
     *
     * @param int|string $userid Moodle user id.
     * @return string
     */
    public static function pseudonymise_userid(int|string $userid): string {
        return substr(hash_hmac('sha256', (string) $userid, self::get_pseudonym_secret()), 0, 32);
    }

    /**
     * Whether a value has the shape of a pseudonym.
     *
     * @param string $value Value to inspect.
     * @return bool
     */
    public static function is_pseudonym(string $value): bool {
        return preg_match('/^[0-9a-f]{32}$/', $value) === 1;
    }

    /**
     * Pseudonymise a user id value, keeping it as it is when it already is a pseudonym.
     *
     * @param mixed $value Raw user id or pseudonym.
     * @return string
     */
    public static function pseudonymise_userid_value(mixed $value): string {
        if (is_string($value) && self::is_pseudonym($value)) {
            return $value;
        }
        return self::pseudonymise_userid(is_scalar($value) ? (string) $value : '');
    }
}
