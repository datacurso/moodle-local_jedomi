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

/**
 * Web service function of the tests: answers what a test scripted, to prove how Jedomi treats the answers of any
 * web service (size limit, data still being prepared, figures).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\fixtures;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

/**
 * Function that answers the scripted answers in order, the last one repeated. Its method has a name no other function
 * uses, so Jedomi finds the function of the method without loading other plugins' classes.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fake_data_ws extends external_api {
    /** @var array[] Answers in the shape of execute_returns(), in order. */
    public static array $answers = [];

    /** @var int Times the function ran. */
    public static int $runs = 0;

    /**
     * No parameters.
     *
     * @return external_function_parameters
     */
    public static function fake_execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * The next scripted answer.
     *
     * @return array
     */
    public static function fake_execute(): array {
        $position = min(self::$runs, count(self::$answers) - 1);
        self::$runs++;
        return self::$answers[$position];
    }

    /**
     * Shape of the answer: a meta object and some text.
     *
     * @return external_single_structure
     */
    public static function fake_execute_returns(): external_single_structure {
        return new external_single_structure([
            'meta' => new external_single_structure([
                'pending' => new external_value(PARAM_BOOL, 'Data still being prepared', VALUE_OPTIONAL),
                'nodata' => new external_value(PARAM_BOOL, 'There is no data', VALUE_OPTIONAL),
            ], 'Meta', VALUE_OPTIONAL),
            'payload' => new external_value(PARAM_RAW, 'Text', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Forget the script and the runs.
     *
     * @return void
     */
    public static function reset(): void {
        self::$answers = [];
        self::$runs = 0;
    }
}
