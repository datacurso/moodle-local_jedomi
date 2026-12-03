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
 * Inactive users tool.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\agent\tool;

/**
 * Users with an active enrolment whose last access to the site is older than a number of days.
 *
 * The last access is the last access to the site (user.lastaccess), as in the "Which users haven't accessed the system"
 * quick action; 0 (never logged in) counts as inactive. A course is read only when the user the tool runs for holds
 * moodle/course:viewparticipants in it (the capability of the participants page, which lists the last access).
 * Suspended and deleted users and suspended or ended enrolments are left out. A user enrolled in several courses is
 * listed once per course. In a course with separate groups, a user without moodle/site:accessallgroups only gets the
 * members of their groups.
 */
class inactive_users_tool extends manager_report_tool {
    /** @var string Name of the tool in the AI tool calls. */
    public const NAME = 'inactive_users';

    /** @var string Capability required in each course read. */
    public const CAPABILITY = 'moodle/course:viewparticipants';

    #[\Override]
    public function get_name(): string {
        return self::NAME;
    }

    #[\Override]
    protected function description_key(): string {
        return 'tool_inactive_users_desc';
    }

    #[\Override]
    protected function properties(): array {
        return [
            'days' => [
                'type' => 'integer',
                'description' => get_string('tool_manager_report_days', 'local_jedomi'),
            ],
        ];
    }

    #[\Override]
    protected function report(int $userid, \stdClass $params): array {
        $days = self::days($params->days ?? null);
        $limit = self::limit($params->limit ?? null);
        $cutoff = time() - $days * DAYSECS;
        ['courses' => $courses, 'truncated' => $truncated] = self::courses_for(
            $userid,
            self::CAPABILITY,
            self::course_id($params)
        );

        $total = 0;
        $users = [];
        $read = function (\stdClass $course) use ($userid, $cutoff, $limit, &$total, &$users): void {
            global $DB;
            // Separate groups: only the members of the groups of the user the report is read for.
            $groups = self::visible_groups($course, $userid);
            if ($groups === []) {
                return;
            }
            // Users with an active enrolment in the course (Moodle enrolment API), not suspended nor deleted.
            [$enrolledsql, $sqlparams] = get_enrolled_sql(\context_course::instance((int) $course->id), '', $groups ?? 0, true);
            $from = "FROM {user} u
                      JOIN ({$enrolledsql}) je ON je.id = u.id
                     WHERE u.deleted = 0 AND u.suspended = 0 AND u.lastaccess < :jedomicutoff";
            $sqlparams['jedomicutoff'] = $cutoff;
            $count = $DB->count_records_sql("SELECT COUNT(1) {$from}", $sqlparams);
            $rows = [];
            if ($count > 0 && count($users) < $limit) {
                $records = $DB->get_records_sql(
                    "SELECT u.id, u.lastaccess, " . self::name_fields('u') . " {$from} ORDER BY u.lastaccess ASC, u.id ASC",
                    $sqlparams,
                    0,
                    $limit - count($users)
                );
                $name = self::course_name($course);
                foreach ($records as $user) {
                    $rows[] = [
                        'userid' => (int) $user->id,
                        'userfullname' => fullname($user),
                        'courseid' => (int) $course->id,
                        'course' => $name,
                        'last_access' => self::access_date((int) $user->lastaccess),
                    ];
                }
            }
            // The course is only added once it is read in full.
            $total += $count;
            $users = array_merge($users, $rows);
        };
        $outcome = $this->read_courses($courses, $read);
        return [
            'days' => $days,
            'basis' => 'site_last_access',
            'total' => $total,
        ] + self::reading_fields($outcome, $truncated) + [
            'users' => $users,
        ];
    }
}
