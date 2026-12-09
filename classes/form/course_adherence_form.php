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

namespace local_jedomi\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

use local_jedomi\local\course_adherence;

/**
 * Form of the course page where a teacher sets how strictly Jedomi answers the students of the course (3486).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_adherence_form extends \moodleform {
    /**
     * Define the form fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);

        $options = ['' => get_string(
            'adherence_use_default',
            'local_jedomi',
            get_string('adherence_level_' . course_adherence::site_default(), 'local_jedomi')
        )];
        foreach (course_adherence::LEVELS as $level) {
            $options[$level] = get_string('adherence_level_' . $level, 'local_jedomi');
        }
        $mform->addElement('select', 'level', get_string('adherence_level', 'local_jedomi'), $options);
        $mform->setType('level', PARAM_ALPHAEXT);
        foreach (course_adherence::LEVELS as $level) {
            $mform->addElement('static', 'desc_' . $level, '', '<strong>' . get_string('adherence_level_' . $level, 'local_jedomi')
                . '</strong>: ' . get_string('adherence_level_' . $level . '_desc', 'local_jedomi'));
        }

        $this->add_action_buttons();
    }
}
