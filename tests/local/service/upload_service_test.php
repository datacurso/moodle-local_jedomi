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
 * Tests for the upload limits and the error mapping shared by the file, image and audio services.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\upload_service
 */
final class upload_service_test extends \advanced_testcase {
    /**
     * The cap is the PDF cap of the document service, 20 MB, and is told in megabytes.
     *
     * @return void
     */
    public function test_upload_cap_is_20_megabytes(): void {
        $this->assertSame(20971520, upload_service::MAX_UPLOAD_BYTES);
        $this->assertSame(\local_jedomi\ai\docservice_client::MAX_PDF_BYTES, upload_service::MAX_UPLOAD_BYTES);
        $this->assertSame(20, upload_service::max_upload_mb());
    }

    /**
     * A file above the cap is refused before it is read; a file at the cap, a missing file and a small file pass.
     *
     * @return void
     */
    public function test_require_upload_size(): void {
        $path = make_request_directory() . '/big.bin';
        $handle = fopen($path, 'w');
        ftruncate($handle, upload_service::MAX_UPLOAD_BYTES);
        fclose($handle);
        clearstatcache();
        upload_service::require_upload_size($path);
        $this->assertTrue(true);

        $handle = fopen($path, 'w');
        ftruncate($handle, upload_service::MAX_UPLOAD_BYTES + 1);
        fclose($handle);
        clearstatcache();
        try {
            upload_service::require_upload_size($path);
            $this->fail('A file above the cap must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('file_error_upload_too_large', $e->errorcode);
            $this->assertSame('file_too_large', upload_service::error_for($e, [], [])['code']);
        }

        upload_service::require_upload_size(make_request_directory() . '/missing.bin');
    }

    /**
     * Only the HTTP errors of the custom service carry a status.
     *
     * @return void
     */
    public function test_http_status_is_read_only_from_the_custom_service(): void {
        $this->assertSame(413, upload_service::http_status(new \moodle_exception('custom_error_http', 'local_jedomi', '', 413)));
        $this->assertNull(upload_service::http_status(new \moodle_exception('httperror', 'aiprovider_x', '', 413)));
        $this->assertNull(upload_service::http_status(new \RuntimeException('x')));
    }

    /**
     * Status and local errors use the routes of the caller; the rest uses the common message.
     *
     * @return void
     */
    public function test_error_for_maps_status_local_and_common_failures(): void {
        $status = [422 => ['file_no_text', 'file_error_no_text']];
        $local = ['files_error_disabled' => ['files_disabled', 'files_error_disabled']];

        $e = new \moodle_exception('custom_error_http', 'local_jedomi', '', 422);
        $this->assertSame(
            ['code' => 'file_no_text', 'message' => get_string('file_error_no_text', 'local_jedomi')],
            upload_service::error_for($e, $status, $local)
        );
        $e = new \moodle_exception('files_error_disabled', 'local_jedomi');
        $this->assertSame('files_disabled', upload_service::error_for($e, $status, $local)['code']);
        $e = new \moodle_exception('custom_error_http', 'local_jedomi', '', 500);
        $this->assertSame('unavailable', upload_service::error_for($e, $status, $local)['code']);
    }

    /**
     * A Telegram file that cannot be downloaded is shown as an unavailable service, without its internal text.
     *
     * @return void
     */
    public function test_telegram_file_unavailable_maps_to_unavailable(): void {
        $e = new \moodle_exception('telegram_file_unavailable', 'local_jedomi');

        $result = upload_service::error_for($e, [], []);

        $this->assertSame(\local_jedomi\ai\error_message::CODE_UNAVAILABLE, $result['code']);
        $this->assertSame(get_string('ai_error_unavailable', 'local_jedomi'), $result['message']);
        $this->assertTrue(get_string_manager()->string_exists('telegram_file_unavailable', 'local_jedomi'));
    }

    /**
     * The old provider upload class stays gone; the upload service sends files to the Datacurso client of Jedomi, and the
     * status of a Datacurso HTTP error is read as the one of the custom service.
     *
     * @return void
     */
    public function test_files_are_sent_only_to_the_datacurso_client_of_jedomi(): void {
        $this->assertFalse(class_exists('local_jedomi\\local\\service\\provider_upload_service'));
        foreach (['send', 'send_stored_file', 'set_api_for_testing'] as $method) {
            $this->assertTrue(method_exists(upload_service::class, $method), $method);
        }
        $this->assertSame(413, upload_service::http_status(new \moodle_exception('datacurso_error_http', 'local_jedomi', '', 413)));
        $this->assertSame(429, upload_service::http_status(new \moodle_exception('custom_error_http', 'local_jedomi', '', 429)));
        $this->assertNull(upload_service::http_status(new \moodle_exception('datacurso_error_curl', 'local_jedomi', '', 7)));
    }
}
