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
 * The Datacurso license key of the site.
 *
 * The key is a secret: it is stored encrypted ({@see secret_store}), sent only in the License-Key header of the requests
 * to Datacurso, and never shown again, written to a log or put in an event.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class license {
    /** @var string Setting that holds the (encrypted) license key. */
    public const SETTING = 'datacurso_licensekey';

    /**
     * The saved license key. Only for the server-side calls.
     *
     * @return string Empty when none is saved.
     */
    public static function get_key(): string {
        return trim(secret_store::get(self::SETTING));
    }

    /**
     * Whether a license key is saved.
     *
     * @return bool
     */
    public static function has_key(): bool {
        return self::get_key() !== '';
    }

    /**
     * A fingerprint of the license in force, so a new license resolves its own region.
     *
     * @return string Empty when no license is saved.
     */
    public static function fingerprint(): string {
        $key = self::get_key();
        return $key === '' ? '' : hash('sha256', $key);
    }
}
