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

namespace local_jedomi\event;

/**
 * Event visitor_quota_reached: the daily quota of messages shared by the anonymous visitors of the chat ran out.
 *
 * It is logged once per UTC day and has no personal data: no address, session or message.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class visitor_quota_reached extends \core\event\base {
    /**
     * Set the basic event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Localised name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_visitor_quota_reached', 'local_jedomi');
    }

    /**
     * Non-localised description of the event.
     *
     * @return string
     */
    public function get_description() {
        return "The daily quota of {$this->other['limit']} messages shared by the visitors of the chat was reached.";
    }

    /**
     * Check the required data of the event.
     *
     * @return void
     * @throws \coding_exception When the limit is missing.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['limit'])) {
            throw new \coding_exception('The limit must be set in other.');
        }
    }

    /**
     * Mapping of the other data for backup and restore: none of it refers to a database record.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
