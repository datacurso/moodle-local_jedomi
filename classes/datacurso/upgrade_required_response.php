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
 * The answer of a service that refuses the plugin (HTTP 426), turned into an exception.
 *
 * What happened is read from detail.error_code, the stable code the services agree on with the plugins:
 * PLUGIN_UPDATE_REQUIRED means this release is older than the minimum the service accepts, with the plugin, its release
 * and the minimum as plain fields. The text of the answer is never used to decide. Any other answer, an update answer
 * without its data, or one that cannot be read, asks the person to update to the latest version.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upgrade_required_response {
    /** Value of detail.error_code for a release that is too old. Part of the contract with the services. */
    public const ERROR_PLUGIN_UPDATE_REQUIRED = 'PLUGIN_UPDATE_REQUIRED';

    /** Longest value taken from the service for the message. */
    private const MAX_VALUE_LENGTH = 64;

    /** @var array The detail of the answer; empty when the body could not be read. */
    private array $detail;

    /**
     * Constructor.
     *
     * @param string $response Raw body of the answer.
     */
    public function __construct(string $response) {
        $decoded = json_decode($response, true);
        $detail = is_array($decoded) ? ($decoded['detail'] ?? null) : null;
        $this->detail = is_array($detail) ? $detail : [];
    }

    /**
     * Build the exception to throw for this answer.
     *
     * @return \moodle_exception datacurso_error_updaterequired with plugin, version and minimum, or
     *         datacurso_error_versionrequired.
     */
    public function to_exception(): \moodle_exception {
        $a = new \stdClass();
        $a->plugin = $this->read_field('plugin');
        $a->version = $this->read_field('version');
        $a->minimum = $this->read_field('minimum');

        if (($this->detail['error_code'] ?? '') !== self::ERROR_PLUGIN_UPDATE_REQUIRED || $a->plugin === '' || $a->minimum === '') {
            debugging('The service requires the plugin to report its version', DEBUG_DEVELOPER);
            return new \moodle_exception('datacurso_error_versionrequired', 'local_jedomi');
        }

        debugging('The service no longer supports this plugin release', DEBUG_DEVELOPER);
        return new \moodle_exception('datacurso_error_updaterequired', 'local_jedomi', '', $a);
    }

    /**
     * Read one value of the detail as plain short text; the values come from the service, so they are cleaned.
     *
     * @param string $field Name of the field.
     * @return string Empty when it is missing or is not text.
     */
    private function read_field(string $field): string {
        $value = $this->detail[$field] ?? '';
        if (!is_string($value)) {
            return '';
        }
        return \core_text::substr(clean_param($value, PARAM_TEXT), 0, self::MAX_VALUE_LENGTH);
    }
}
