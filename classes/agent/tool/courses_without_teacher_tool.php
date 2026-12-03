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
 * Courses without teacher tool.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\agent\tool;

/**
 * Courses without a teacher: nobody holds a role of the editing teacher or teacher archetype for the course.
 *
 * A course is read only when the user the tool runs for holds moodle/course:viewparticipants in it: the least
 * privileged capability that shows who holds which role in a course (the participants page). The roles of the
 * archetypes come from get_archetype_roles(), so a custom role based on a teacher archetype counts too. A course has a
 * teacher when a user who is neither deleted nor suspended holds one of those roles either in a parent category of the
 * course (an inherited assignment, with or without an enrolment) or in the course itself with an active enrolment in
 * it (Moodle enrolment API). A course-level teacher whose enrolment is suspended, ended or missing does not count;
 * assignments in the system context are not counted.
 */
class courses_without_teacher_tool extends manager_report_tool {
    /** @var string Name of the tool in the AI tool calls. */
    public const NAME = 'courses_without_teacher';

    /** @var string Capability required in each course read. */
    public const CAPABILITY = 'moodle/course:viewparticipants';

    #[\Override]
    public function get_name(): string {
        return self::NAME;
    }

    #[\Override]
    protected function description_key(): string {
        return 'tool_courses_without_teacher_desc';
    }

    #[\Override]
    protected function properties(): array {
        return [];
    }

    #[\Override]
    protected function report(int $userid, \stdClass $params): array {
        $limit = self::limit($params->limit ?? null);
        ['courses' => $courses, 'truncated' => $truncated] = self::courses_for(
            $userid,
            self::CAPABILITY,
            self::course_id($params)
        );
        $roleids = array_merge(
            array_keys(get_archetype_roles('editingteacher')),
            array_keys(get_archetype_roles('teacher'))
        );

        $total = 0;
        $list = [];
        $read = function (\stdClass $course) use ($roleids, $limit, &$total, &$list): void {
            $context = \context_course::instance((int) $course->id);
            if (self::has_teacher($context, $roleids)) {
                return;
            }
            if (count($list) < $limit) {
                $list[] = [
                    'courseid' => (int) $course->id,
                    'shortname' => format_string($course->shortname, true, ['context' => $context]),
                    'course' => self::course_name($course),
                    'visible' => (bool) $course->visible,
                ];
            }
            $total++;
        };
        $outcome = $this->read_courses($courses, $read);
        return ['total' => $total] + self::reading_fields($outcome, $truncated) + ['courses' => $list];
    }

    /**
     * Whether a course has a teacher, by the rule of the class: a user neither deleted nor suspended who holds a teacher
     * role in a parent category, or in the course with an active enrolment in it.
     *
     * @param \context_course $context Context of the course.
     * @param int[] $roleids Roles of the teacher archetypes.
     * @return bool
     */
    private static function has_teacher(\context_course $context, array $roleids): bool {
        global $DB;
        if ($roleids === []) {
            return false;
        }
        [$rolesql, $roleparams] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'jedomirole');
        $categories = [];
        foreach ($context->get_parent_contexts() as $parent) {
            if ((int) $parent->contextlevel === CONTEXT_COURSECAT) {
                $categories[] = (int) $parent->id;
            }
        }
        if ($categories !== []) {
            [$contextsql, $contextparams] = $DB->get_in_or_equal($categories, SQL_PARAMS_NAMED, 'jedomictx');
            $inherited = $DB->record_exists_sql(
                "SELECT 1
                   FROM {role_assignments} ra
                   JOIN {user} u ON u.id = ra.userid
                  WHERE ra.contextid {$contextsql} AND ra.roleid {$rolesql} AND u.deleted = 0 AND u.suspended = 0",
                $contextparams + $roleparams
            );
            if ($inherited) {
                return true;
            }
        }
        $enrolled = get_enrolled_join($context, 'ra.userid', true);
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {role_assignments} ra
               JOIN {user} u ON u.id = ra.userid
                    {$enrolled->joins}
              WHERE ra.contextid = :jedomicontextid AND ra.roleid {$rolesql} AND u.deleted = 0 AND u.suspended = 0
                    AND {$enrolled->wheres}",
            ['jedomicontextid' => $context->id] + $roleparams + $enrolled->params
        );
    }
}
