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

namespace local_jedomi\output;

/**
 * Course page where a teacher sets the adherence level of Jedomi for the course (3486).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_adherence_page implements \core\output\named_templatable, \renderable, \templatable {
    /** @var string HTML of the form, rendered by moodleform. */
    private string $formhtml;

    /**
     * Store the rendered form.
     *
     * @param string $formhtml HTML of the form.
     */
    public function __construct(string $formhtml) {
        $this->formhtml = $formhtml;
    }

    /**
     * Template of the page.
     *
     * @param \renderer_base $renderer Renderer used to render the page.
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_jedomi/course_adherence_page';
    }

    /**
     * Export the page for the template.
     *
     * @param \renderer_base $output Renderer used to render the page.
     * @return array{form: string}
     */
    public function export_for_template(\renderer_base $output): array {
        return ['form' => $this->formhtml];
    }
}
