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
 * The restriction is bound on the server, not to what the browser says. The report page gives the panel a token signed
 * for the user and the session; with it the permissions are signed with a "source" mark that the signature covers, so
 * the mark cannot be dropped from them and the chat of that session is restricted whatever address the browser sends.
 * The address of the page is still read, but it can only add the restriction: a forged address of the report gives the
 * user fewer tools, never more. In report mode the tools are an allow-list, so a tool that is not known is not offered.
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

    /** @var string Value of the "source" mark of the signed permissions issued for the chat opened from the report. */
    public const SOURCE = 'heatmap_report';

    /** @var string Tool names that are offered and run from the report (besides the {@see self::TOOL_PREFIX} ones). */
    private const ALLOWED_TOOLS = ['ws_search', 'ws_describe', 'ws_execute'];

    /** @var string Prefix of the aggregate tools of the Heatmap. */
    private const TOOL_PREFIX = 'heatmap_';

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
     * Whether the chat is open on a page of the Heatmap report, read from the address as the browser sent it.
     *
     * The raw address is checked, not a cleaned one, and the report path is looked for anywhere in it, so a site in a
     * subdirectory, a relative path with that directory, other letter case or an address that the cleaner would drop
     * are all the report (fail closed: this check can only restrict).
     *
     * @param string $pageurl Address of the page as the browser sent it, absolute or relative, with or without query.
     * @return bool
     */
    public static function is_report_page(string $pageurl): bool {
        $path = (string) preg_replace('/[?#].*$/s', '', trim($pageurl));
        $path = \core_text::strtolower(rawurldecode($path));
        return str_contains($path, self::REPORT_PATH);
    }

    /**
     * Whether some signed permissions were issued for the chat opened from the Heatmap report.
     *
     * @param array $spt Validated signed permissions.
     * @return bool
     */
    public static function is_report_session(array $spt): bool {
        return ($spt['source'] ?? null) === self::SOURCE;
    }

    /**
     * Token that the page of the report gives the panel to ask for report permissions: signed for the user and the
     * session, so it cannot be made by anyone else.
     *
     * @param int $userid User of the session.
     * @return string Hex token.
     */
    public static function token(int $userid): string {
        $binding = substr(hash('sha256', sesskey()), 0, 16);
        return hash_hmac('sha256', 'report|' . $userid . '|' . $binding, \local_jedomi_get_spt_secret());
    }

    /**
     * Whether a token is the one of this user and session.
     *
     * @param string $token Token sent by the browser.
     * @param int $userid User of the session.
     * @return bool
     */
    public static function token_is_valid(string $token, int $userid): bool {
        return $token !== '' && hash_equals(self::token($userid), $token);
    }

    /**
     * The tools offered from the report: an allow-list of the Heatmap tools and the web service tools.
     *
     * @param array $tools Tool definitions in the OpenAI format.
     * @return array The definitions of the tools that remain, in their order.
     */
    public static function filter_tools(array $tools): array {
        return array_values(array_filter(
            $tools,
            static fn(array $tool): bool => self::tool_is_allowed((string) ($tool['function']['name'] ?? ''))
        ));
    }

    /**
     * Whether a tool may be offered and run from the report.
     *
     * @param string $tool Tool name.
     * @return bool
     */
    private static function tool_is_allowed(string $tool): bool {
        return in_array($tool, self::ALLOWED_TOOLS, true) || str_starts_with($tool, self::TOOL_PREFIX);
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
        $refused = !self::tool_is_allowed($tool)
            || ($tool === 'ws_execute' && !in_array((string) ($args['wsname'] ?? ''), self::SAFE_WEB_SERVICES, true));
        if (!$refused) {
            return null;
        }
        return ['error' => self::ERROR, 'detail' => get_string('error_student_data_from_report', 'local_jedomi')];
    }
}
