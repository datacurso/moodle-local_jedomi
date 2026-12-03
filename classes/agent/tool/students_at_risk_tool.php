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
 * Students at risk tool.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\agent\tool;

/**
 * Students whose course total is below a percentage or who have not accessed the course for a number of days.
 *
 * A course is read only when the user the tool runs for holds moodle/grade:viewall in it. The students are the users
 * with an active enrolment and moodle/course:isincompletionreports (the student archetype), not suspended nor deleted.
 * The course total is read with the grade API (grade_item::fetch_course_item() and grade_grade::fetch_users_grades())
 * as the gradebook last computed it: a course whose grades wait for a regrade is listed in courses_pending_regrade. A
 * student without a course total is only at risk for inactivity, and so is a student whose course total is hidden from
 * the user the tool runs for when they lack moodle/grade:viewhidden. The inactivity is the last access to the course
 * (user_lastaccess); no access at all counts as inactive, except for a student whose earliest active enrolment in the
 * course started (user_enrolments.timestart, or timecreated when it has no start) within the last days. In a course
 * with separate groups, a user without moodle/site:accessallgroups only gets the members of their groups.
 */
class students_at_risk_tool extends manager_report_tool {
    /** @var string Name of the tool in the AI tool calls. */
    public const NAME = 'students_at_risk';

    /** @var string Capability required in each course read. */
    public const CAPABILITY = 'moodle/grade:viewall';

    /** @var float Default course total percentage under which a student is at risk. */
    public const DEFAULT_THRESHOLD = 50.0;

    #[\Override]
    public function get_name(): string {
        return self::NAME;
    }

    #[\Override]
    protected function description_key(): string {
        return 'tool_students_at_risk_desc';
    }

    #[\Override]
    protected function properties(): array {
        return [
            'threshold' => [
                'type' => 'number',
                'description' => get_string('tool_students_at_risk_threshold', 'local_jedomi'),
            ],
            'days' => [
                'type' => 'integer',
                'description' => get_string('tool_manager_report_days', 'local_jedomi'),
            ],
        ];
    }

    /**
     * Threshold from the argument of the model, kept within 0 and 100.
     *
     * @param mixed $threshold Value given by the model; anything that is not a number gives the default.
     * @return float
     */
    public static function threshold($threshold): float {
        return is_numeric($threshold) ? max(0.0, min(100.0, (float) $threshold)) : self::DEFAULT_THRESHOLD;
    }

    #[\Override]
    protected function report(int $userid, \stdClass $params): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $threshold = self::threshold($params->threshold ?? null);
        $days = self::days($params->days ?? null);
        $limit = self::limit($params->limit ?? null);
        $cutoff = time() - $days * DAYSECS;
        ['courses' => $courses, 'truncated' => $truncated] = self::courses_for(
            $userid,
            self::CAPABILITY,
            self::course_id($params)
        );

        $total = 0;
        $students = [];
        $bycourse = [];
        $pending = [];
        $read = function (\stdClass $course) use (
            $userid,
            $threshold,
            $cutoff,
            $limit,
            &$total,
            &$students,
            &$bycourse,
            &$pending
        ): void {
            global $DB;
            $courseid = (int) $course->id;
            $context = \context_course::instance($courseid);
            // Separate groups: only the members of the groups of the user the report is read for.
            $groups = self::visible_groups($course, $userid);
            if ($groups === []) {
                return;
            }
            // Students with an active enrolment (Moodle enrolment API), not suspended nor deleted, with their last access
            // to this course only and the start of their earliest active enrolment in it (its creation when it has no
            // start date).
            [$enrolledsql, $sqlparams] = get_enrolled_sql($context, 'moodle/course:isincompletionreports', $groups ?? 0, true);
            $sqlparams += [
                'jedomicourseid' => $courseid,
                'jedomienrolcourseid' => $courseid,
                'jedomiactive' => ENROL_USER_ACTIVE,
                'jedomienabled' => ENROL_INSTANCE_ENABLED,
            ];
            $users = $DB->get_records_sql(
                "SELECT u.id, " . self::name_fields('u') . ", COALESCE(ula.timeaccess, 0) AS jedomiaccess,
                        st.enrolstart AS jedomienrolstart
                   FROM {user} u
                   JOIN ({$enrolledsql}) je ON je.id = u.id
                   JOIN (SELECT ue.userid,
                                MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END) AS enrolstart
                           FROM {user_enrolments} ue
                           JOIN {enrol} e ON e.id = ue.enrolid
                          WHERE e.courseid = :jedomienrolcourseid AND e.status = :jedomienabled
                                AND ue.status = :jedomiactive
                       GROUP BY ue.userid) st ON st.userid = u.id
              LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = :jedomicourseid
                  WHERE u.deleted = 0 AND u.suspended = 0
               ORDER BY u.id ASC",
                $sqlparams
            );
            if ($users === []) {
                return;
            }
            $needsregrade = grade_needs_regrade_final_grades($courseid);
            $viewhidden = has_capability('moodle/grade:viewhidden', $context, $userid);
            $percents = $this->course_percents($courseid, array_keys($users), $viewhidden);
            $name = self::course_name($course);
            $rows = [];
            $atrisk = 0;
            foreach ($users as $user) {
                $percent = $percents[(int) $user->id] ?? null;
                $access = (int) $user->jedomiaccess;
                $reasons = [];
                if ($percent !== null && $percent < $threshold) {
                    $reasons[] = 'low_grade';
                }
                // A student enrolled within the last days is not inactive yet.
                if ($access < $cutoff && (int) $user->jedomienrolstart < $cutoff) {
                    $reasons[] = 'inactive';
                }
                if ($reasons === []) {
                    continue;
                }
                $atrisk++;
                if (count($students) + count($rows) < $limit) {
                    $rows[] = [
                        'userid' => (int) $user->id,
                        'userfullname' => fullname($user),
                        'courseid' => $courseid,
                        'course' => $name,
                        'grade_percent' => $percent,
                        'last_course_access' => self::access_date($access),
                        'reasons' => $reasons,
                    ];
                }
            }
            // The course is only added once it is read in full.
            if ($needsregrade) {
                $pending[] = $courseid;
            }
            $students = array_merge($students, $rows);
            if ($atrisk > 0) {
                $total += $atrisk;
                $bycourse[] = ['courseid' => $courseid, 'course' => $name, 'at_risk' => $atrisk];
            }
        };
        $outcome = $this->read_courses($courses, $read);
        return [
            'threshold' => $threshold,
            'days' => $days,
            'total' => $total,
        ] + self::reading_fields($outcome, $truncated) + [
            'courses_pending_regrade' => $pending,
            'courses' => $bycourse,
            'students' => $students,
        ];
    }

    /**
     * Course totals of users as a percentage of the range of the course total, by user id.
     *
     * A course total hidden from the user the report is read for (the course total item, or the grade of one student) is
     * left out unless they hold moodle/grade:viewhidden in the course, as in the grader report.
     *
     * @param int $courseid Course.
     * @param int[] $userids Users.
     * @param bool $viewhidden Whether hidden course totals may be used.
     * @return array<int, float> Percentage by user id; a user without a course total is left out.
     */
    protected function course_percents(int $courseid, array $userids, bool $viewhidden): array {
        $item = \grade_item::fetch_course_item($courseid);
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range <= 0 || (!$viewhidden && $item->is_hidden())) {
            return [];
        }
        $percents = [];
        foreach (\grade_grade::fetch_users_grades($item, $userids, false) as $grade) {
            if ($grade->finalgrade === null) {
                continue;
            }
            $grade->grade_item = $item;
            if (!$viewhidden && $grade->is_hidden()) {
                continue;
            }
            $percents[(int) $grade->userid] = round(((float) $grade->finalgrade - (float) $item->grademin) / $range * 100, 2);
        }
        return $percents;
    }
}
