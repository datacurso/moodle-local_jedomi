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
 * The region a license belongs to (European or global), resolved once and kept for a week.
 *
 * The region decides the host every request goes to and is a property of the license: it changes when the license changes
 * and at no other time. When the shop cannot be asked and the region of this license is already known, the known one is
 * kept; when nothing is known the failure is raised, because guessing would send the data of a site to a region it may
 * not be allowed to reach.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_region {
    /** @var string Component the configuration belongs to. */
    private const COMPONENT = 'local_jedomi';

    /** @var string Config holding the region: '1' for the European deployment. */
    public const REGION = 'datacurso_licenseregion';

    /** @var string Config holding the fingerprint of the license the region was resolved for. */
    public const FINGERPRINT = 'datacurso_licenseregion_key';

    /** @var string Config holding when the region was last resolved. */
    public const CHECKED = 'datacurso_licenseregion_checked';

    /** @var int How long a resolved region is trusted before it is asked for again. */
    public const TTL = WEEKSECS;

    /**
     * Whether the license of this site belongs to the European deployment.
     *
     * @return bool
     * @throws \moodle_exception When the region is not known and the shop cannot be asked.
     */
    public static function is_european(): bool {
        $fingerprint = license::fingerprint();
        $stored = get_config(self::COMPONENT, self::REGION);
        $known = $stored !== false && get_config(self::COMPONENT, self::FINGERPRINT) === $fingerprint;

        if ($known && (time() - (int) get_config(self::COMPONENT, self::CHECKED)) < self::TTL) {
            return (bool) $stored;
        }

        try {
            $european = static::ask_the_shop();
        } catch (\moodle_exception $e) {
            if (!$known) {
                throw $e;
            }
            debugging('Datacurso shop unreachable, keeping the known region: ' . get_class($e), DEBUG_DEVELOPER);
            return (bool) $stored;
        }

        self::remember($european, $fingerprint);
        return $european;
    }

    /**
     * Forget the resolved region, so that the next request asks for it again. Called when the license key changes.
     *
     * @return void
     */
    public static function forget(): void {
        unset_config(self::REGION, self::COMPONENT);
        unset_config(self::FINGERPRINT, self::COMPONENT);
        unset_config(self::CHECKED, self::COMPONENT);
    }

    /**
     * Keep the region, and the license it belongs to, for the requests that follow.
     *
     * @param bool $european Whether the license belongs to the European deployment.
     * @param string $fingerprint Fingerprint of the license it was resolved for.
     * @return void
     */
    public static function remember(bool $european, string $fingerprint): void {
        set_config(self::REGION, $european ? '1' : '0', self::COMPONENT);
        set_config(self::FINGERPRINT, $fingerprint, self::COMPONENT);
        set_config(self::CHECKED, (string) time(), self::COMPONENT);
    }

    /**
     * Ask the shop which region this license belongs to. A separate step so tests answer without the network.
     *
     * @return bool
     * @throws \moodle_exception When the shop cannot be reached or no license is saved.
     */
    protected static function ask_the_shop(): bool {
        $response = (new datacurso_api())->get('tokens/saldo');
        return !empty($response['is_for_eu']);
    }
}
