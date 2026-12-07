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
 * Base of the read-only manager report tools.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\agent\tool;

/**
 * Read-only reports for administrators and managers built with Moodle APIs, never with SQL written by the AI.
 *
 * Each report reads course by course, and a course is read only when the user the tool runs for holds the capability of
 * the report in that course context (and can see the course when it is hidden). The site course and the courses outside
 * Jedomi (course exclusion) are never read, at most MAX_COURSES courses are read (the result then says it is truncated),
 * and the only personal data returned is the user id and full name, under the userfullname key so the anonymiser of
 * every channel replaces it with a placeholder. Each course is read apart from the others (a failing course is listed
 * in courses_failed) and within TIME_BUDGET seconds per call (past them the result says it stopped early).
 */
abstract class manager_report_tool implements agent_tool {
    use acts_for_user;

    /** @var string[] Jedomi roles the reports are offered to. */
    private const OFFERED_ROLES = ['admin', 'manager'];

    /** @var int Default number of days without access. */
    public const DEFAULT_DAYS = 30;

    /** @var int Longest number of days without access. */
    public const MAX_DAYS = 365;

    /** @var int Default number of rows returned. */
    public const DEFAULT_LIMIT = 20;

    /** @var int Most rows returned. */
    public const MAX_LIMIT = 100;

    /** @var int Most courses read by one call. */
    public const MAX_COURSES = 200;

    /** @var int Seconds one call may spend reading courses; past them it stops before the next course. */
    public const TIME_BUDGET = 20;

    /**
     * Whether the reports are offered to a role.
     *
     * @param string $role Jedomi role: admin, manager, teacher or student.
     * @return bool
     */
    public static function is_offered(string $role): bool {
        return in_array($role, self::OFFERED_ROLES, true);
    }

    /**
     * Names of every report tool, in the order they are offered.
     *
     * @return string[]
     */
    public static function names(): array {
        return [inactive_users_tool::NAME, courses_without_teacher_tool::NAME, students_at_risk_tool::NAME];
    }

    /**
     * Definitions of every report tool, in the order they are offered.
     *
     * @return array
     */
    public static function definitions(): array {
        return array_map(static fn(string $name): array => self::create($name)->get_definition(), self::names());
    }

    /**
     * Run a report tool by name.
     *
     * @param string $name Tool name.
     * @param array $args Arguments from the AI.
     * @param string $role Jedomi role of the channel.
     * @param int|null $userid User the report is read for; null for the session user.
     * @return string|null JSON result, or null when the name is not a report tool.
     */
    public static function run(string $name, array $args, string $role, ?int $userid = null): ?string {
        $tool = self::create($name, $userid);
        if ($tool === null) {
            return null;
        }
        if (!self::is_offered($role)) {
            return json_encode(['error' => 'permission_denied']);
        }
        return $tool->execute((object) $args);
    }

    /**
     * Report tool of a name; with names(), the only place that lists the reports.
     *
     * @param string $name Tool name.
     * @param int|null $userid User the report is read for; null for the session user.
     * @return self|null Null when the name is not a report tool.
     */
    public static function create(string $name, ?int $userid = null): ?self {
        return match ($name) {
            inactive_users_tool::NAME => new inactive_users_tool($userid),
            courses_without_teacher_tool::NAME => new courses_without_teacher_tool($userid),
            students_at_risk_tool::NAME => new students_at_risk_tool($userid),
            default => null,
        };
    }

    /**
     * Description language string identifier of the tool.
     *
     * @return string
     */
    abstract protected function description_key(): string;

    /**
     * JSON schema properties of the arguments the tool adds to courseid and limit.
     *
     * @return array
     */
    abstract protected function properties(): array;

    /**
     * Read the report.
     *
     * @param int $userid User the report is read for.
     * @param \stdClass $params Arguments from the AI.
     * @return array
     */
    abstract protected function report(int $userid, \stdClass $params): array;

    #[\Override]
    public function get_definition(): array {
        $properties = $this->properties() + [
            'courseid' => [
                'type' => 'integer',
                'description' => get_string('tool_manager_report_courseid', 'local_jedomi'),
            ],
            'limit' => [
                'type' => 'integer',
                'description' => get_string('tool_manager_report_limit', 'local_jedomi'),
            ],
        ];
        return [
            'type' => 'function',
            'function' => [
                'name' => $this->get_name(),
                'description' => get_string($this->description_key(), 'local_jedomi'),
                'parameters' => [
                    'type' => 'object',
                    'properties' => $properties,
                ],
            ],
        ];
    }

    #[\Override]
    public function execute(\stdClass $params): string {
        if (!self::is_offered($this->actor_role())) {
            return json_encode(['error' => 'permission_denied']);
        }
        try {
            return json_encode($this->report($this->actor_id(), $params), JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            return json_encode(['error' => \local_jedomi\local\safe_error::for_model($e)]);
        }
    }

    /**
     * Number of days from the argument of the model, kept within 1 and MAX_DAYS.
     *
     * @param mixed $days Value given by the model; anything that is not a number gives the default.
     * @return int
     */
    public static function days($days): int {
        return is_numeric($days) ? max(1, min(self::MAX_DAYS, (int) $days)) : self::DEFAULT_DAYS;
    }

    /**
     * Number of rows from the argument of the model, kept within 1 and MAX_LIMIT.
     *
     * @param mixed $limit Value given by the model; anything that is not a number gives the default.
     * @return int
     */
    public static function limit($limit): int {
        return is_numeric($limit) ? max(1, min(self::MAX_LIMIT, (int) $limit)) : self::DEFAULT_LIMIT;
    }

    /**
     * Courses a user may read for a report, in id order.
     *
     * A course is kept when it is not the site course, it is in Jedomi, the user holds the capability in its context
     * and, when it is hidden, the user can see hidden courses. At most $max courses are kept.
     *
     * @param int $userid User the report is read for.
     * @param string $capability Capability required in each course context.
     * @param int $courseid Only this course; 0 for every course.
     * @param int $max Most courses kept.
     * @return array{courses: array<int, \stdClass>, truncated: bool} Courses (id, fullname, shortname, visible, groupmode) by id,
     *     and whether more courses could be read.
     */
    public static function courses_for(int $userid, string $capability, int $courseid = 0, int $max = self::MAX_COURSES): array {
        global $DB;
        $fields = 'id, fullname, shortname, visible, groupmode';
        if ($courseid > 0) {
            $candidates = $DB->get_records('course', ['id' => $courseid], '', $fields);
        } else {
            $candidates = get_user_capability_course(
                $capability,
                $userid,
                true,
                'fullname, shortname, visible, groupmode',
                'id ASC'
            ) ?: [];
        }
        $courses = [];
        foreach ($candidates as $course) {
            $id = (int) $course->id;
            if ($id <= SITEID || !\local_jedomi\course_access::is_course_in_jedomi($id)) {
                continue;
            }
            $context = \context_course::instance($id);
            if (!has_capability($capability, $context, $userid)) {
                continue;
            }
            if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context, $userid)) {
                continue;
            }
            if (count($courses) >= $max) {
                return ['courses' => $courses, 'truncated' => true];
            }
            $courses[$id] = $course;
        }
        return ['courses' => $courses, 'truncated' => false];
    }

    /**
     * Current time in seconds, read by the work budget of read_courses().
     *
     * @return float
     */
    protected function now(): float {
        return microtime(true);
    }

    /**
     * Read courses one by one, each one apart from the others and within the work budget of the call.
     *
     * A course whose reading throws is skipped, its id is listed in courses_failed and the technical log keeps the
     * course id with the class and error code of the exception (never its message); the other courses are still read.
     * Between two courses, once TIME_BUDGET seconds have passed since the first one started, the reading stops and
     * stopped_early is true, so the report holds partial results. The callback should only add to the report once it has
     * read the whole course, so a failing course adds nothing.
     *
     * @param \stdClass[] $courses Courses to read.
     * @param callable $read Reads one course; called with the course.
     * @return array{courses_read: int, courses_failed: int[], stopped_early: bool} Courses read in full, ids of the
     *     courses that failed, and whether the budget stopped the reading before the last course.
     */
    protected function read_courses(array $courses, callable $read): array {
        $start = $this->now();
        $done = 0;
        $failed = [];
        $first = true;
        foreach ($courses as $course) {
            if (!$first && $this->now() - $start >= self::TIME_BUDGET) {
                return ['courses_read' => $done, 'courses_failed' => $failed, 'stopped_early' => true];
            }
            $first = false;
            try {
                $read($course);
                $done++;
            } catch (\Throwable $e) {
                $failed[] = (int) $course->id;
                require_once(__DIR__ . '/../../../lib.php');
                \local_jedomi_log('MANAGER_REPORT_COURSE_FAILED', [
                    'where' => 'agent/tool/' . $this->get_name(),
                    'courseid' => (int) $course->id,
                    'exception' => \local_jedomi\local\safe_error::describe($e),
                ]);
            }
        }
        return ['courses_read' => $done, 'courses_failed' => $failed, 'stopped_early' => false];
    }

    /**
     * Fields of a report about how its courses were read.
     *
     * @param array $outcome Outcome of read_courses().
     * @param bool $truncated Whether more courses could be read than MAX_COURSES.
     * @return array{courses_read: int, courses_failed: int[], truncated: bool, stopped_early: bool}
     */
    protected static function reading_fields(array $outcome, bool $truncated): array {
        return [
            'courses_read' => $outcome['courses_read'],
            'courses_failed' => $outcome['courses_failed'],
            'truncated' => $truncated || $outcome['stopped_early'],
            'stopped_early' => $outcome['stopped_early'],
        ];
    }

    /**
     * Groups a user is limited to in a course, as on the participants page and in the grader report.
     *
     * In a course whose group mode is separate groups, a user without moodle/site:accessallgroups in the course context
     * only sees the members of the groups they belong to (all of them when they are in several, nobody when they are in
     * none). In any other course, or with that capability, every user of the course can be seen.
     *
     * @param \stdClass $course Course with id and groupmode.
     * @param int $userid User the report is read for.
     * @return int[]|null Ids of the groups the report is limited to (empty: nobody), or null when it is not limited.
     */
    public static function visible_groups(\stdClass $course, int $userid): ?array {
        $courseid = (int) $course->id;
        if ((int) groups_get_course_groupmode($course) !== SEPARATEGROUPS) {
            return null;
        }
        if (has_capability('moodle/site:accessallgroups', \context_course::instance($courseid), $userid)) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_all_groups($courseid, $userid)));
    }

    /**
     * Course id argument of the model; 0 when none is given.
     *
     * @param \stdClass $params Arguments from the AI.
     * @return int
     */
    protected static function course_id(\stdClass $params): int {
        return is_numeric($params->courseid ?? null) ? max(0, (int) $params->courseid) : 0;
    }

    /**
     * Full name of a course for the result.
     *
     * @param \stdClass $course Course with id and fullname.
     * @return string
     */
    protected static function course_name(\stdClass $course): string {
        return format_string($course->fullname, true, ['context' => \context_course::instance((int) $course->id)]);
    }

    /**
     * Date of an access for the result.
     *
     * @param int $time Time of the access; 0 when there was none.
     * @return string ISO 8601 date, or "never".
     */
    protected static function access_date(int $time): string {
        return $time > 0 ? date('c', $time) : 'never';
    }

    /**
     * Fields of the users table selected for a full name, without a leading comma.
     *
     * @param string $alias Alias of the users table.
     * @return string
     */
    protected static function name_fields(string $alias): string {
        return \core_user\fields::for_name()->get_sql($alias, false, '', '', false)->selects;
    }
}
