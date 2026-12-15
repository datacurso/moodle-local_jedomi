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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * HTTP client for the Datacurso shop (Tokens Manager) API: the credit balance.
 *
 * The shop is not gated by the Enabled switch of the plugin, so the balance can be read while Jedomi is disabled.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datacurso_api {
    /** @var string Base URL of the shop API. */
    private const BASE_URL = 'https://shop.datacurso.com/index.php?m=tokens_manager&api=';

    /** @var string License key sent in the License-Key header. */
    private string $licensekey;

    /**
     * Constructor.
     *
     * @param string|null $licensekey License key; null for the saved one. A missing key is refused when a request is made.
     */
    public function __construct(?string $licensekey = null) {
        $this->licensekey = $licensekey ?? license::get_key();
    }

    /**
     * GET request.
     *
     * @param string $endpoint API endpoint.
     * @param array $params Query parameters.
     * @return array Decoded JSON answer.
     * @throws \moodle_exception datacurso_error_invalidlicense, datacurso_error_insecuretransport, datacurso_error_curl,
     *         datacurso_error_http or datacurso_error_json.
     */
    public function get(string $endpoint, array $params = []): array {
        $url = (new \moodle_url(rtrim(self::BASE_URL, '/') . '/' . ltrim($endpoint, '/'), $params))->out(false);
        if ($this->licensekey === '') {
            throw new \moodle_exception('datacurso_error_invalidlicense', 'local_jedomi');
        }
        transport_policy::require_secure_url($url);

        $curl = datacurso_api_base::create_transport();
        $options = transport_policy::curl_options(transport_policy::SHOP_TIMEOUT) + [
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_HTTPHEADER' => ['License-Key: ' . $this->licensekey],
        ];
        $response = $curl->get($url, [], $options);
        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);

        // The messages never include the URL, the body or the transport error text (they may hold hostnames): those
        // details are only made available to developers.
        if ($curl->error) {
            debugging("Datacurso shop request failed: cURL errno {$curl->errno} ({$curl->error})", DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_curl', 'local_jedomi', '', (int) $curl->errno);
        }
        if (transport_policy::is_redirect($httpcode) || $httpcode >= 400) {
            // A redirect is never followed: it would hand the license key to another host.
            debugging("Datacurso shop request answered HTTP {$httpcode}", DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_http', 'local_jedomi', '', $httpcode);
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            debugging('Datacurso shop request returned invalid JSON: ' . json_last_error_msg(), DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_json', 'local_jedomi');
        }
        return $decoded;
    }
}
