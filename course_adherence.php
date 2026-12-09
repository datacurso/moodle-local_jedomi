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
 * Course page where a teacher sets how strictly Jedomi answers the students of the course.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_jedomi\form\course_adherence_form;
use local_jedomi\local\course_adherence;
use local_jedomi\output\course_adherence_page;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = context_course::instance($course->id);
require_capability(course_adherence::MANAGE_CAPABILITY, $context);

$pageurl = new moodle_url('/local/jedomi/course_adherence.php', ['id' => $course->id]);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('adherence_page_title', 'local_jedomi'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$form = new course_adherence_form($pageurl, ['courseid' => (int) $course->id]);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $course->id]));
}
if ($data = $form->get_data()) {
    require_sesskey();
    course_adherence::save_course_level((int) $course->id, (string) $data->level);
    redirect($pageurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form->set_data(['id' => $course->id, 'level' => course_adherence::course_override((int) $course->id) ?? '']);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('adherence_page_title', 'local_jedomi'));
echo $PAGE->get_renderer('local_jedomi')->render(new course_adherence_page($form->render()));
echo $OUTPUT->footer();
