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
 * HTTP client for the Datacurso AI services, on the host of the region of the license.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_services_api extends datacurso_api_base {
    /** Default base URL of the standard Datacurso AI service. */
    private const DEFAULT_BASE_URL = 'https://plugins-ai.datacurso.com';

    /** Default base URL of the EU-hosted Datacurso AI service. */
    private const DEFAULT_BASE_URL_EU = 'https://eu.plugins-ai.datacurso.com';

    /** Setting holding the development URL of the standard region (no page sets it). */
    public const DEV_URL_SETTING = 'datacurso_devservicesurl';

    /** Setting holding the development URL of the European region (no page sets it). */
    public const DEV_URL_SETTING_EU = 'datacurso_devservicesurleu';

    /**
     * Constructor.
     *
     * The base URL is, in this order: the URL passed for the region of the license, the development URL configured for
     * that region, and the production URL of that region. The European region never uses the standard development URL, so
     * the data of a European site does not leave the European deployment by accident.
     *
     * @param string|null $licensekey License key; null for the saved one.
     * @param string|null $baseurl Standard-region base URL; null for the configured or production one.
     * @param string|null $baseurleu EU-region base URL; null for the configured or production one.
     * @throws \moodle_exception When the region is not known yet and the shop cannot be asked.
     */
    public function __construct(?string $licensekey = null, ?string $baseurl = null, ?string $baseurleu = null) {
        if ($this->is_for_ue()) {
            $finalbaseurl = $baseurleu ?? self::configured_base_url(true);
        } else {
            $finalbaseurl = $baseurl ?? self::configured_base_url(false);
        }
        parent::__construct($finalbaseurl, $licensekey);
    }

    /**
     * The base URL a region uses when no URL is passed to the constructor.
     *
     * @param bool $eu True for the European region.
     * @return string
     */
    public static function configured_base_url(bool $eu): string {
        $setting = $eu ? self::DEV_URL_SETTING_EU : self::DEV_URL_SETTING;
        $configured = trim((string) get_config('local_jedomi', $setting));
        if ($configured !== '') {
            return $configured;
        }
        return $eu ? self::DEFAULT_BASE_URL_EU : self::DEFAULT_BASE_URL;
    }
}
