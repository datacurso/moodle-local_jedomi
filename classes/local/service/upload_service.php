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

use local_jedomi\ai\error_message;

/**
 * Upload limit and error mapping shared by the file, image and audio services of the custom AI service.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_service {
    /**
     * @var int Largest file attached in the web chat (extract_file.php, read_file.php) or read for Telegram, in bytes
     *     (20 MB): the PDF cap of the document service of the custom service (docservice_client::MAX_PDF_BYTES). A
     *     larger file is refused before it is read or sent (SEC-JD-074). The custom service keeps its smaller caps for
     *     images and text files.
     */
    public const MAX_UPLOAD_BYTES = 20971520;

    /**
     * Stop when a file on disk is larger than MAX_UPLOAD_BYTES, before it is read or sent (SEC-JD-074).
     *
     * @param string $path Path of the file on disk.
     * @return void
     * @throws \moodle_exception file_error_upload_too_large, with the cap in MB.
     */
    public static function require_upload_size(string $path): void {
        if (is_file($path) && (int) filesize($path) > self::MAX_UPLOAD_BYTES) {
            throw new \moodle_exception('file_error_upload_too_large', 'local_jedomi', '', self::max_upload_mb());
        }
    }

    /**
     * MAX_UPLOAD_BYTES in megabytes, as the messages tell it.
     *
     * @return int
     */
    public static function max_upload_mb(): int {
        return intdiv(self::MAX_UPLOAD_BYTES, 1048576);
    }

    /**
     * Code and user message for a failed upload; internal details never reach the message.
     *
     * @param \Throwable $e Failure.
     * @param array $statuserrors [code, message string key] for each HTTP status of the route, keyed by status.
     * @param array $localerrors [code, message string key] for each local_jedomi error code, keyed by error code.
     * @return array Keys code and message.
     */
    public static function error_for(\Throwable $e, array $statuserrors, array $localerrors): array {
        if ($e instanceof \moodle_exception && $e->module === 'local_jedomi' && $e->errorcode === 'file_error_upload_too_large') {
            return ['code' => 'file_too_large',
                'message' => get_string('file_error_upload_too_large', 'local_jedomi', self::max_upload_mb())];
        }
        if ($e instanceof \moodle_exception && $e->module === 'local_jedomi' && isset($localerrors[$e->errorcode])) {
            [$code, $key] = $localerrors[$e->errorcode];
            return ['code' => $code, 'message' => get_string($key, 'local_jedomi')];
        }
        $status = self::http_status($e);
        if ($status !== null && isset($statuserrors[$status])) {
            [$code, $key] = $statuserrors[$status];
            return ['code' => $code, 'message' => get_string($key, 'local_jedomi')];
        }
        return error_message::from_exception($e);
    }

    /**
     * HTTP status of an error answer of the custom AI service, or null for any other failure.
     *
     * @param \Throwable $e Failure.
     * @return int|null
     */
    public static function http_status(\Throwable $e): ?int {
        if ($e instanceof \moodle_exception && $e->module === 'local_jedomi' && $e->errorcode === 'custom_error_http') {
            return (int) $e->a;
        }
        return null;
    }
}
