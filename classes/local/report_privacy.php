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

/**
 * What the chat opened from an anonymous report page may not hand out: data of particular students.
 *
 * A report page of a plugin declares itself with {@see \local_jedomi\public_api::mark_anonymous_report()}. The chat
 * opened from it is as anonymous as the report. The rule is enforced here, in code, and the system message only tells
 * the model about it: from the report the tools that read the database freely are not offered, and a call to them, or to
 * a web service that gives data of users, is refused with a fixed answer however the user asks. The web services that
 * run are the safe ones (courses, activities and groups) and the functions that the report page listed when it declared
 * itself, which must belong to its component and be read functions. A report that lists none runs only the safe ones.
 * Telegram, the agents and every other page keep their tools.
 *
 * The restriction is bound on the server, not to what the browser says. The report page gives the panel a token signed
 * for the user, the session, the component and the list of functions; with it the permissions are signed with a "source"
 * mark that carries the component and a "report_functions" list, both covered by the signature, so neither can be
 * dropped, changed or widened by the browser, and
 * the chat of that session is restricted whatever address the browser sends. In report mode the tools are an
 * allow-list, so a tool that is not known is not offered.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_privacy {
    /** @var string Error code of a call refused because it would give data of particular students. */
    public const ERROR = 'student_data_not_available_from_report';

    /** @var string Start of the "source" mark of the signed permissions issued for the chat opened from a report. */
    public const SOURCE_PREFIX = 'report:';

    /** @var string Tool names that are offered and run from the report. */
    private const ALLOWED_TOOLS = ['ws_search', 'ws_describe', 'ws_execute'];

    /**
     * @var string[] Web service functions run from the report whatever its component: they give courses, activities and
     *      groups, never rows of users. Any other function of another component is refused (the list fails closed).
     */
    private const SAFE_WEB_SERVICES = [
        'core_group_get_course_groups', 'core_group_get_course_groupings', 'core_course_get_contents',
        'core_course_get_courses_by_field', 'core_course_get_courses', 'core_course_get_categories',
        'core_course_get_course_module', 'core_course_get_course_module_by_instance', 'core_webservice_get_site_info',
        'core_enrol_get_course_enrolment_methods',
    ];

    /** @var string Component the page of this request declared as the owner of its report; '' when none. */
    private static string $declared = '';

    /** @var string[] Functions the page of this request declared that its report may run. */
    private static array $declaredfunctions = [];

    /**
     * The page being rendered is the anonymous report of a component: the panel it shows is restricted.
     *
     * @param string $component Frankenstyle name of the plugin that owns the report page.
     * @param string[] $functions Web service functions the report may run; only the names that belong to the component
     *                            and are read functions are kept. Empty: only the safe functions run.
     * @return void
     * @throws \coding_exception When it is not an installed component: the restriction is never silently dropped.
     */
    public static function declare_page(string $component, array $functions = []): void {
        $clean = clean_param($component, PARAM_COMPONENT);
        if ($clean === '' || $clean !== $component || \core_component::get_component_directory($component) === null) {
            throw new \coding_exception('The report component must be an installed plugin: ' . $component);
        }
        self::$declared = $component;
        self::$declaredfunctions = self::own_read_functions($component, $functions);
    }

    /**
     * Functions the page of this request declared that its report may run.
     *
     * @return string[]
     */
    public static function declared_functions(): array {
        return self::$declaredfunctions;
    }

    /**
     * The names of a list that belong to a component and are read functions, without repeats, in order.
     *
     * @param string $component Component.
     * @param array $names Candidate function names.
     * @return string[]
     */
    private static function own_read_functions(string $component, array $names): array {
        $kept = [];
        foreach ($names as $name) {
            if (is_string($name) && !in_array($name, $kept, true) && self::is_read_function_of($name, $component)) {
                $kept[] = $name;
            }
        }
        return $kept;
    }

    /**
     * Component the page of this request declared as the owner of its report.
     *
     * @return string Frankenstyle name, or '' when the page did not declare one.
     */
    public static function declared_component(): string {
        return self::$declared;
    }

    /**
     * Forget the declaration of the page: for PHPUnit tests that render several pages in one request.
     *
     * @return void
     */
    public static function reset_declared_page_for_testing(): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('report_privacy::reset_declared_page_for_testing() is only for PHPUnit tests');
        }
        self::$declared = '';
        self::$declaredfunctions = [];
    }

    /**
     * Value of the "source" mark of the signed permissions issued for the chat opened from the report of a component.
     *
     * @param string $component Component that owns the report.
     * @return string
     */
    public static function source_for(string $component): string {
        return self::SOURCE_PREFIX . $component;
    }

    /**
     * Component of the report some signed permissions were issued for.
     *
     * @param array $spt Validated signed permissions.
     * @return string Component, or '' when the permissions are not those of a report.
     */
    public static function component(array $spt): string {
        $source = $spt['source'] ?? null;
        if (!is_string($source) || !str_starts_with($source, self::SOURCE_PREFIX)) {
            return '';
        }
        $component = substr($source, strlen(self::SOURCE_PREFIX));
        return clean_param($component, PARAM_COMPONENT) === $component ? $component : '';
    }

    /**
     * Functions the report of some signed permissions may run.
     *
     * @param array $spt Validated signed permissions.
     * @return string[] Names; empty when the permissions list none.
     */
    public static function functions(array $spt): array {
        $list = $spt['report_functions'] ?? null;
        if (!is_array($list)) {
            return [];
        }
        return array_values(array_filter($list, 'is_string'));
    }

    /**
     * Whether some signed permissions were issued for the chat opened from a report.
     *
     * @param array $spt Validated signed permissions.
     * @return bool
     */
    public static function is_report_session(array $spt): bool {
        return self::component($spt) !== '';
    }

    /**
     * Token that the page of the report gives the panel to ask for report permissions: signed for the user, the session
     * and the component, so it cannot be made by anyone else.
     *
     * @param int $userid User of the session.
     * @param string $component Component that owns the report.
     * @param string[] $functions Functions the report may run (the order does not matter).
     * @return string Hex token.
     */
    public static function token(int $userid, string $component, array $functions = []): string {
        $binding = substr(hash('sha256', sesskey()), 0, 16);
        sort($functions);
        $list = hash('sha256', json_encode(array_values($functions)));
        return hash_hmac(
            'sha256',
            'report|' . $component . '|' . $list . '|' . $userid . '|' . $binding,
            \local_jedomi_get_spt_secret()
        );
    }

    /**
     * Whether a token is the one of this user, session and component.
     *
     * @param string $token Token sent by the browser.
     * @param int $userid User of the session.
     * @param string $component Component the browser says owns the report.
     * @param string[] $functions Functions the browser says the report may run.
     * @return bool
     */
    public static function token_is_valid(string $token, int $userid, string $component, array $functions = []): bool {
        return $token !== '' && $component !== '' && hash_equals(self::token($userid, $component, $functions), $token);
    }

    /**
     * The component of a report as the browser asked for it, when its token proves it.
     *
     * @param string $token Token sent by the browser.
     * @param string $component Component sent by the browser.
     * @param int $userid User of the session.
     * @param string[] $functions Functions sent by the browser with the component.
     * @return string The component, or '' when the token is not the one of this user, session, component and functions.
     */
    public static function verified_component(string $token, string $component, int $userid, array $functions = []): string {
        if (!self::token_is_valid($token, $userid, $component, $functions)) {
            return '';
        }
        return $component;
    }

    /**
     * The tools offered from the report: an allow-list of the web service tools.
     *
     * @param array $tools Tool definitions in the OpenAI format.
     * @return array The definitions of the tools that remain, in their order.
     */
    public static function filter_tools(array $tools): array {
        return array_values(array_filter(
            $tools,
            static fn(array $tool): bool => in_array((string) ($tool['function']['name'] ?? ''), self::ALLOWED_TOOLS, true)
        ));
    }

    /**
     * The answer to a call that would give data of particular students from the report, or null when it may run.
     *
     * @param string $tool Tool name as the model called it.
     * @param array $args Tool arguments.
     * @param string $component Component that owns the report (see {@see self::component()}); '' for none.
     * @param string[] $functions Functions the report may run (see {@see self::functions()}).
     * @return array|null Error answer (error code and detail) or null.
     */
    public static function refusal(string $tool, array $args, string $component = '', array $functions = []): ?array {
        [$tool, $args] = pending_action_service::normalise($tool, $args);
        $refused = !in_array($tool, self::ALLOWED_TOOLS, true)
            || ($tool === 'ws_execute' && !self::web_service_runs((string) ($args['wsname'] ?? ''), $component, $functions));
        if (!$refused) {
            return null;
        }
        return ['error' => self::ERROR, 'detail' => get_string('error_student_data_from_report', 'local_jedomi')];
    }

    /**
     * Whether a web service function may run from the report: a safe one, or one the report listed that belongs to its
     * component and is a read function (checked again here, whatever the permissions say).
     *
     * @param string $wsname Function name.
     * @param string $component Component that owns the report; '' for none.
     * @param string[] $functions Functions the report listed.
     * @return bool
     */
    private static function web_service_runs(string $wsname, string $component, array $functions): bool {
        if (in_array($wsname, self::SAFE_WEB_SERVICES, true)) {
            return true;
        }
        if ($component === '' || !in_array($wsname, $functions, true)) {
            return false;
        }
        return self::is_read_function_of($wsname, $component);
    }

    /**
     * Whether a function exists, belongs to a component and only reads (the same rule that decides which functions
     * need confirmation).
     *
     * @param string $wsname Function name.
     * @param string $component Component.
     * @return bool
     */
    private static function is_read_function_of(string $wsname, string $component): bool {
        try {
            $info = \core_external\external_api::external_function_info($wsname, IGNORE_MISSING);
        } catch (\Throwable $e) {
            return false;
        }
        if (!$info || (string) ($info->component ?? '') !== $component) {
            return false;
        }
        return !pending_action_service::is_write_function($wsname);
    }
}
