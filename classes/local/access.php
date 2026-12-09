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

namespace local_jedomi\local;

/**
 * The one place that decides what a user gets from Jedomi, from Moodle capabilities.
 *
 * The chat, the catalogue tools and the tools that read the own data of the user are each bound to a capability that
 * administrators can change per role and per course. Callers pass the user and the context of the page or request; site
 * administrators pass every check through Moodle itself. This class never excludes guests: whether a visitor without
 * session may reach the chat is decided by the callers (the widget, the proxy and the configuration), not here.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {
    /** @var string Capability to use the chat. */
    public const CAP_USECHAT = 'local/jedomi:usechat';

    /** @var string Capability to use the catalogue tools. */
    public const CAP_VIEWCATALOGUE = 'local/jedomi:viewcatalogue';

    /** @var string Capability to use the tools that read the own data of the user. */
    public const CAP_VIEWOWNDATA = 'local/jedomi:viewowndata';

    /**
     * Context of a course of a request: the course, or the site outside a course or when the course does not exist.
     *
     * @param int $courseid Course of the page or request; 0 or the site course outside a course.
     * @return \context
     */
    public static function context_for_course(int $courseid): \context {
        if ($courseid > SITEID) {
            $context = \context_course::instance($courseid, IGNORE_MISSING);
            if ($context) {
                return $context;
            }
        }
        return \context_system::instance();
    }

    /**
     * Whether a user can use the chat in a context.
     *
     * @param int $userid User.
     * @param \context $context Context of the page or request.
     * @return bool
     */
    public static function can_use_chat(int $userid, \context $context): bool {
        return self::has($userid, self::CAP_USECHAT, $context);
    }

    /**
     * Whether a user can use the catalogue tools.
     *
     * @param int $userid User.
     * @param \context|null $context Context of the page or request; the site when null.
     * @return bool
     */
    public static function can_view_catalogue(int $userid, ?\context $context = null): bool {
        return self::has($userid, self::CAP_VIEWCATALOGUE, $context ?? \context_system::instance());
    }

    /**
     * Whether a user can use the tools that read their own courses, grades and assignments.
     *
     * Nobody has own data without a user: a user id of 0 always gets false.
     *
     * @param int $userid User.
     * @param \context|null $context Context of the page or request; the site when null.
     * @return bool
     */
    public static function can_view_own_data(int $userid, ?\context $context = null): bool {
        if ($userid <= 0) {
            return false;
        }
        return self::has($userid, self::CAP_VIEWOWNDATA, $context ?? \context_system::instance());
    }

    /**
     * Whether a Jedomi role only gets the orientation chat: it has no staff tools (SQL, web services, agents).
     *
     * @param string $role Jedomi role: see local_jedomi_user_role().
     * @return bool
     */
    public static function is_orientation_only(string $role): bool {
        return $role === 'student';
    }

    /**
     * Check a capability for a user.
     *
     * @param int $userid User.
     * @param string $capability Capability.
     * @param \context $context Context.
     * @return bool
     */
    private static function has(int $userid, string $capability, \context $context): bool {
        return has_capability($capability, $context, $userid);
    }
}
