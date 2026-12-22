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

namespace local_jedomi\task;

/**
 * Scheduled task of the tests that fails with a PHP error whose message must not reach the caller.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class failing_test_scheduled_task extends \core\task\scheduled_task {
    /** @var string Message of the error, which must never be returned. */
    public const SECRET_MESSAGE = 'Secret detail /var/www/moodledata/private';

    #[\Override]
    public function get_name() {
        return 'Failing test task';
    }

    #[\Override]
    public function execute() {
        throw new \Error(self::SECRET_MESSAGE);
    }
}
