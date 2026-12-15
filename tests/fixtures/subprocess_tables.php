<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Helper for tests that run a page of the plugin in another process.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Marks as modified the tables that a page run in another process may write.
 *
 * The PHPUnit reset only clears the tables that the test process wrote. A page run through
 * tests/fixtures/page_runner.php creates its system report row in another process, so without this
 * the row is kept for the next tests and, on PostgreSQL, a later report can get the same id.
 */
function local_jedomi_track_subprocess_writes(): void {
    global $DB;
    \testing_util::set_table_modified_by_sql('UPDATE ' . $DB->get_prefix() . 'reportbuilder_report');
}
