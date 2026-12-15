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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\agent\tool;

use local_jedomi\local\access;
use local_jedomi\local\course_catalogue;

/**
 * Read-only tool that lists the courses of the site open to the public view, for the orientation chat.
 *
 * It is offered to visitors and to logged-in users that can view the catalogue (capability local/jedomi:viewcatalogue)
 * and never enrols anybody. The courses are searched as the session user.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_catalogue_tool {
    /** @var string Name of the tool in the AI tool calls. */
    public const NAME = 'course_catalogue';

    /**
     * Whether the tool is offered to a user: the user must be able to view the catalogue on the site.
     *
     * @param int $userid User; 0 for a visitor.
     * @return bool
     */
    public static function is_offered(int $userid): bool {
        return access::can_view_catalogue($userid);
    }

    /**
     * OpenAI-compatible function definition of the tool.
     *
     * @return array
     */
    public static function definition(): array {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::NAME,
                'description' => get_string('tool_course_catalogue_desc', 'local_jedomi', course_catalogue::upcoming_days()),
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => get_string('tool_course_catalogue_query', 'local_jedomi'),
                        ],
                        'upcoming_only' => [
                            'type' => 'boolean',
                            'description' => get_string('tool_course_catalogue_upcoming', 'local_jedomi'),
                        ],
                        'category' => [
                            'type' => 'string',
                            'description' => get_string('tool_course_catalogue_category', 'local_jedomi'),
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => get_string('tool_course_catalogue_limit', 'local_jedomi', course_catalogue::MAX_LIMIT),
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Run the tool for the session user (a visitor included).
     *
     * The tool reads as the session user, so a run for another user (for example a Telegram chat whose linked user is
     * not the session user) is refused.
     *
     * @param array $args Arguments from the AI: query, upcoming_only, category and limit, all optional.
     * @param int|null $userid User the tool runs for; null for the session user.
     * @return string JSON result, or a permission_denied error when the user cannot view the catalogue.
     */
    public static function run(array $args, ?int $userid = null): string {
        global $USER;
        $sessionuserid = (int) ($USER->id ?? 0);
        if (($userid !== null && $userid !== $sessionuserid) || !self::is_offered($sessionuserid)) {
            return json_encode(['error' => 'permission_denied']);
        }
        try {
            $limit = is_numeric($args['limit'] ?? null) ? (int) $args['limit'] : course_catalogue::DEFAULT_LIMIT;
            $upcoming = filter_var($args['upcoming_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $result = course_catalogue::search(
                is_string($args['query'] ?? null) ? $args['query'] : '',
                $upcoming,
                is_string($args['category'] ?? null) ? $args['category'] : '',
                $limit
            );
            return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\Throwable $e) {
            return json_encode([
                'error' => get_string('summary_error_prefix', 'local_jedomi') . \local_jedomi\local\safe_error::for_model($e),
            ]);
        }
    }
}
