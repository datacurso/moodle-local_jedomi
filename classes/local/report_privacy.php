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

namespace local_jedomi\local;

use local_jedomi\local\service\pending_action_service;
use local_jedomi\proxy\system_message;

/**
 * What the chat opened from the Heatmap report may not hand out: data of particular students.
 *
 * The Heatmap report is anonymous, and so is the assistant opened from it. The rule is enforced here, in code, and
 * the system message only tells the model about it: from the report page the tools that read the database freely are
 * not offered, and a call to them, or to a web service that gives data of users, is refused with a fixed answer however
 * the user asks. Counts come from the Heatmap tools, which answer aggregates. Telegram, the agents and every other page
 * keep their tools.
 *
 * The page is read from the address the browser sends. It can only narrow what the user gets: a forged address of the
 * report gives the user fewer tools, never more.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_privacy {
    /** @var string Path that holds every page of the Heatmap report. */
    private const REPORT_PATH = '/local/datacurso_heatmap/';

    /** @var string Error code of a call refused because it would give data of particular students. */
    public const ERROR = 'student_data_not_available_from_report';

    /** @var string[] Tools that read any table of the database. */
    private const DATABASE_TOOLS = ['execute_sql', 'search_tables', 'describe_table'];

    /**
     * @var string[] Web service functions run from the report: they give courses, activities and groups, never rows of
     *      users. Any other function is refused (the list fails closed).
     */
    private const SAFE_WEB_SERVICES = [
        'core_group_get_course_groups', 'core_group_get_course_groupings', 'core_course_get_contents',
        'core_course_get_courses_by_field', 'core_course_get_courses', 'core_course_get_categories',
        'core_course_get_course_module', 'core_course_get_course_module_by_instance', 'core_webservice_get_site_info',
        'core_enrol_get_course_enrolment_methods',
    ];

    /**
     * Whether the chat is open on a page of the Heatmap report.
     *
     * @param string $pageurl Address of the page as the browser sent it, absolute or relative, with or without query.
     * @return bool
     */
    public static function is_report_page(string $pageurl): bool {
        return str_starts_with(system_message::page_path($pageurl), self::REPORT_PATH);
    }

    /**
     * The tools offered from the report: the ones that read the database freely are left out.
     *
     * @param array $tools Tool definitions in the OpenAI format.
     * @return array The definitions of the tools that remain, in their order.
     */
    public static function filter_tools(array $tools): array {
        return array_values(array_filter(
            $tools,
            static fn(array $tool): bool => !in_array($tool['function']['name'] ?? '', self::DATABASE_TOOLS, true)
        ));
    }

    /**
     * The answer to a call that would give data of particular students from the report, or null when it may run.
     *
     * @param string $tool Tool name as the model called it.
     * @param array $args Tool arguments.
     * @return array|null Error answer (error code and detail) or null.
     */
    public static function refusal(string $tool, array $args): ?array {
        [$tool, $args] = pending_action_service::normalise($tool, $args);
        $refused = in_array($tool, self::DATABASE_TOOLS, true)
            || ($tool === 'ws_execute' && !in_array((string) ($args['wsname'] ?? ''), self::SAFE_WEB_SERVICES, true));
        if (!$refused) {
            return null;
        }
        return ['error' => self::ERROR, 'detail' => get_string('error_student_data_from_report', 'local_jedomi')];
    }
}
