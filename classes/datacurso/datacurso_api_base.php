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

use local_jedomi\plugin_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Base client of the Datacurso AI services API.
 *
 * Every request carries the license key in the License-Key header, and the site, the pseudonymised user, the language,
 * the site address and the time zone in the body. A request is refused before anything is sent when Jedomi is disabled,
 * no license key is saved or the URL is not HTTPS (see {@see transport_policy}); a redirect is never followed; and every
 * error answer of the service is raised as a local_jedomi exception that {@see \local_jedomi\ai\error_message} maps to
 * a user message. The rate limit and the credits are enforced by the service.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datacurso_api_base {
    /** @var \Closure|null Builds the cURL wrapper in PHPUnit tests, so the transport never touches the network. */
    private static ?\Closure $testtransport = null;

    /** @var string Base URL of the requests. */
    protected string $baseurl;

    /** @var string License key. */
    protected string $licensekey;

    /**
     * Constructor.
     *
     * @param string $baseurl Base URL of the AI services.
     * @param string|null $licensekey License key; null for the saved one.
     */
    public function __construct(string $baseurl, ?string $licensekey = null) {
        $this->baseurl = rtrim($baseurl, '/');
        $this->licensekey = $licensekey ?? license::get_key();
    }

    /**
     * Replace the cURL wrapper of every client. Only for PHPUnit tests.
     *
     * @param \Closure|null $factory fn(bool $ignoresecurity = false): \curl, or null to restore the real one.
     * @return void
     */
    public static function set_transport_for_testing(?\Closure $factory): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('datacurso_api_base::set_transport_for_testing() is only for PHPUnit tests');
        }
        self::$testtransport = $factory;
    }

    /**
     * The cURL wrapper of a request.
     *
     * @param bool $ignoresecurity Skip the cURL security of the site; only for a request pinned to a local development host
     *        ({@see transport_policy::local_pin_options()}).
     * @return \curl
     */
    public static function create_transport(bool $ignoresecurity = false): \curl {
        if (self::$testtransport !== null) {
            return (self::$testtransport)($ignoresecurity);
        }
        return new \curl(['ignoresecurity' => $ignoresecurity]);
    }

    /**
     * A persistent UUID that identifies this site to the services. Unlike a hash of the site address it survives a change
     * of address; the services use it as site_id to keep the counters of sites that share a license apart.
     *
     * @return string
     */
    public static function get_site_uuid(): string {
        $siteuuid = get_config('local_jedomi', 'datacurso_site_uuid');
        if (!empty($siteuuid)) {
            return (string) $siteuuid;
        }
        $siteuuid = \core\uuid::generate();
        set_config('datacurso_site_uuid', $siteuuid, 'local_jedomi');
        return $siteuuid;
    }

    /**
     * Total request timeout, in seconds.
     *
     * @return int
     */
    protected function get_timeout(): int {
        return transport_policy::AI_SERVICES_TIMEOUT;
    }

    /**
     * The cURL wrapper of a request; a seam for subclasses that add options (the heartbeat of the web chat).
     *
     * @param bool $ignoresecurity Skip the cURL security of the site (a request pinned to a local development host).
     * @return \curl
     */
    protected function create_curl(bool $ignoresecurity = false): \curl {
        return self::create_transport($ignoresecurity);
    }

    /**
     * JSON API call.
     *
     * @param string $method HTTP method (GET, POST).
     * @param string $path Relative endpoint, such as /jedomi/v1/chat/completions.
     * @param array $body Data of the request.
     * @return array|null Decoded answer.
     * @throws \moodle_exception
     */
    public function request(string $method, string $path, array $body = []): ?array {
        $response = $this->dispatch($method, $path, $body, ['Content-Type: application/json']);
        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            debugging('JSON decode error: ' . json_last_error_msg() . ' (' . strlen($response) . ' bytes)', DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_json', 'local_jedomi');
        }
        return $decoded;
    }

    /**
     * JSON API call whose successful answer is returned as it is, for routes that answer a binary body (audio).
     *
     * @param string $method HTTP method.
     * @param string $path Relative endpoint.
     * @param array $body Data of the request.
     * @return string Body of the successful answer, unchanged.
     * @throws \moodle_exception
     */
    public function request_raw(string $method, string $path, array $body = []): string {
        return $this->dispatch($method, $path, $body, ['Content-Type: application/json']);
    }

    /**
     * Upload a file of the file storage API using multipart/form-data.
     *
     * @param string $path Relative endpoint.
     * @param \stored_file $file File to upload; a temporary copy is made and removed here.
     * @param array $extraparams Extra form fields.
     * @return array|null Decoded answer.
     * @throws \moodle_exception
     */
    public function upload_file(string $path, \stored_file $file, array $extraparams = []): ?array {
        $filepath = $file->copy_content_to_temp();
        if (!$filepath || !file_exists($filepath)) {
            throw new \coding_exception('Temporary file could not be created for upload.');
        }
        try {
            return $this->upload_path($path, $filepath, $file->get_filename(), $file->get_mimetype(), $extraparams);
        } finally {
            @unlink($filepath);
        }
    }

    /**
     * Upload a file on disk using multipart/form-data.
     *
     * @param string $path Relative endpoint.
     * @param string $filepath Path of the file on disk.
     * @param string $filename File name sent to the service.
     * @param string $mimetype Type of the file.
     * @param array $extraparams Extra form fields.
     * @return array|null Decoded answer.
     * @throws \moodle_exception
     */
    public function upload_path(string $path, string $filepath, string $filename, string $mimetype, array $extraparams = []): ?array {
        $payload = $extraparams + ['file' => new \CURLFile($filepath, $mimetype, $filename)];
        $response = $this->dispatch('UPLOAD', $path, $payload, []);
        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \moodle_exception('datacurso_error_json', 'local_jedomi');
        }
        return $decoded;
    }

    /**
     * Whether the license belongs to the European deployment (resolved once, see {@see license_region}).
     *
     * @return bool
     * @throws \moodle_exception When the region is not known yet and the shop cannot be asked.
     */
    public function is_for_ue(): bool {
        return license_region::is_european();
    }

    /**
     * Send a request after the local checks and return the body of a successful answer.
     *
     * @param string $method HTTP method (GET, POST, UPLOAD).
     * @param string $path Relative endpoint.
     * @param array $payload Data of the request.
     * @param array $headers Extra headers.
     * @return string Body of the successful answer.
     * @throws \moodle_exception
     */
    private function dispatch(string $method, string $path, array $payload, array $headers): string {
        global $USER, $CFG;

        $path = '/' . ltrim($path, '/');
        if (!plugin_state::is_enabled()) {
            throw new \moodle_exception('datacurso_error_plugindisabled', 'local_jedomi');
        }
        if ($this->licensekey === '') {
            throw new \moodle_exception('datacurso_error_invalidlicense', 'local_jedomi');
        }
        $url = $this->baseurl . $path;
        transport_policy::require_secure_url($url);

        // The cURL security of the site is skipped only for a request pinned to a checked local development host.
        $pin = transport_policy::local_pin_options($url);
        $curl = $this->create_curl(!empty($pin));
        $options = transport_policy::curl_options($this->get_timeout()) + $pin + [
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_HTTPHEADER' => array_merge(['License-Key: ' . $this->licensekey], $headers),
        ];

        // The services key per-user accounting by userid, so it is a stable pseudonym; the raw Moodle id never leaves the
        // site. A pseudonym the caller already derived is kept as it is.
        $defaults = [
            'site_id' => self::get_site_uuid(),
            'userid' => outbound_privacy::pseudonymise_userid_value($payload['userid'] ?? ($USER->id ?? 0)),
            'lang' => $payload['lang'] ?? current_language(),
            'site_url' => $CFG->wwwroot,
            'timezone' => \core_date::get_user_timezone(),
        ];
        switch (strtoupper($method)) {
            case 'GET':
                $response = $curl->get($url, $payload, $options);
                break;
            case 'POST':
                $response = $curl->post($url, json_encode(array_merge($payload, $defaults), JSON_UNESCAPED_UNICODE), $options);
                break;
            case 'UPLOAD':
                $response = $curl->post($url, array_merge($payload, $defaults), $options);
                break;
            default:
                throw new \coding_exception('Invalid HTTP method: ' . $method);
        }
        $httpstatus = (int) ($curl->get_info()['http_code'] ?? 0);

        if (transport_policy::is_redirect($httpstatus)) {
            // A redirect is never followed: it would hand the license key and the payload to another host.
            debugging("Redirect answer {$httpstatus} from Datacurso was not followed", DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_http', 'local_jedomi', '', $httpstatus);
        }
        if ($curl->error) {
            // The raw libcurl text may contain hostnames: it is kept for developers only.
            debugging('cURL error errno ' . $curl->errno . ' (' . $curl->error . ')', DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_curl', 'local_jedomi', '', (int) $curl->errno);
        }
        if (!$response) {
            debugging('Empty response from Datacurso', DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_emptyresponse', 'local_jedomi');
        }
        $this->raise_for_status($httpstatus, (string) $response);

        return (string) $response;
    }

    /**
     * Raise the exception of an error answer: 403 (by its detail), 426 and any status from 400.
     *
     * @param int $httpstatus HTTP status of the answer.
     * @param string $response Body of the answer; never logged, it may contain internals of the service.
     * @return void
     * @throws \moodle_exception
     */
    private function raise_for_status(int $httpstatus, string $response): void {
        if ($httpstatus === 403) {
            $decoded = json_decode($response, true);
            $detail = is_array($decoded) ? ($decoded['detail'] ?? '') : '';
            $detail = is_string($detail) ? $detail : '';
            if ($detail === 'rate_limit_exceeded') {
                $resetat = (int) ($decoded['reset_at'] ?? 0);
                $retryat = $resetat > 0 ? userdate($resetat, get_string('strftimedatetime', 'langconfig')) : '';
                throw new \moodle_exception('datacurso_error_ratelimit', 'local_jedomi', '', $retryat);
            }
            $codes = [
                'tokens_not_sufficient' => 'datacurso_error_notokens',
                'license_not_allowed' => 'datacurso_error_licensenotallowed',
                'site_not_allowed' => 'datacurso_error_sitenotallowed',
                'subscription_inactive' => 'datacurso_error_subscription',
            ];
            debugging('Datacurso refused the request: ' . ($codes[$detail] ?? 'forbidden'), DEBUG_DEVELOPER);
            throw new \moodle_exception($codes[$detail] ?? 'datacurso_error_forbidden', 'local_jedomi');
        }
        if ($httpstatus === 426) {
            throw (new upgrade_required_response($response))->to_exception();
        }
        if ($httpstatus >= 400) {
            debugging("HTTP error {$httpstatus} from Datacurso (" . strlen($response) . ' bytes)', DEBUG_DEVELOPER);
            throw new \moodle_exception('datacurso_error_http', 'local_jedomi', '', $httpstatus);
        }
    }
}
