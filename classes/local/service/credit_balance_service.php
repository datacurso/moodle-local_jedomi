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

use local_jedomi\datacurso\datacurso_api;
use local_jedomi\datacurso\license;

/**
 * The credit balance of the Datacurso license, read from the shop (GET tokens/saldo).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credit_balance_service {
    /** @var string Status: the balance was read. */
    public const STATUS_SUCCESS = 'success';

    /** @var string Status: the balance could not be read. */
    public const STATUS_ERROR = 'error';

    /** @var string Status: no license is saved, so the shop is not asked. */
    public const STATUS_NO_LICENSE = 'nolicense';

    /**
     * Get the credit balance of the saved license.
     *
     * @param datacurso_api|null $api Shop client; null for the one of the saved license.
     * @return array{status: string, balance: int, message: string} The message is the text to show when the status is not
     *         success; it never contains the answer of the shop or the license.
     */
    public static function get_balance(?datacurso_api $api = null): array {
        if (!license::has_key()) {
            return [
                'status' => self::STATUS_NO_LICENSE,
                'balance' => 0,
                'message' => get_string('datacurso_balance_nolicense', 'local_jedomi'),
            ];
        }
        try {
            $response = ($api ?? new datacurso_api())->get('/tokens/saldo');
        } catch (\Throwable $e) {
            return self::failure();
        }
        if (($response['status'] ?? 'error') !== 'success') {
            return self::failure();
        }
        return ['status' => self::STATUS_SUCCESS, 'balance' => (int) ($response['saldo_actual'] ?? 0), 'message' => ''];
    }

    /**
     * The result of a balance that could not be read.
     *
     * @return array{status: string, balance: int, message: string}
     */
    private static function failure(): array {
        return [
            'status' => self::STATUS_ERROR,
            'balance' => 0,
            'message' => get_string('datacurso_balance_error', 'local_jedomi'),
        ];
    }
}
