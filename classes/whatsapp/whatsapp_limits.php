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

namespace local_jedomi\whatsapp;

use local_jedomi\local\service\pending_action_service;
use local_jedomi\local\service\telegram_pin_service;
use local_jedomi\messaging\channel_limits;

/**
 * Limits of the WhatsApp channel: the length of a message part and the parts of an answer, the reply buttons, the
 * data of a held action, the tools of the channel with the staff settings (staff tools, staff writes, staff link
 * expiry) and the rules of the prompt, with the two rules of the policy of Meta (answer only about this Moodle site,
 * and offer a person when one is needed).
 *
 * The real limit of the text body of the Cloud API is not confirmed, so the length of a part is kept here.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class whatsapp_limits implements channel_limits {
    /** @var int Characters of a message part. */
    public const MESSAGE_LENGTH = 1600;

    /** @var int Messages of one answer; a longer answer is cut to one part less and a link to the web chat. */
    public const MAX_PARTS = 4;

    /** @var int Characters of the data of a held action shown in its message. */
    public const DETAILS_LENGTH = 1200;

    /** @var string Staff writes setting: no write tool is offered (default). */
    public const STAFF_WRITES_NONE = 'none';

    /** @var string Staff writes setting: the write tools are offered and only the non-critical writes are held. */
    public const STAFF_WRITES_NONCRITICAL = 'noncritical';

    /** @var string Staff writes setting: every write is held; a critical one is confirmed with the confirmation word. */
    public const STAFF_WRITES_ALL = 'all';

    /** @var string[] Values of the staff writes setting. */
    public const STAFF_WRITES = [self::STAFF_WRITES_NONE, self::STAFF_WRITES_NONCRITICAL, self::STAFF_WRITES_ALL];

    /**
     * @var string[] Read tools of the students over their own data: the only tools of the channel while the staff tools
     *      are off (the default), since every message and tool result leaves the site to Meta. None of them is ever held
     *      for confirmation (pending_action_service::severity() is null for them).
     */
    public const STUDENT_TOOLS = ['my_courses', 'my_grades', 'my_assignments'];

    /**
     * @var string[] Read tools of the staff (teachers, managers and administrators), offered when the administrator turns
     *      the staff tools on: data of other users then leaves the site to Meta. Each tool still follows the role and
     *      capability rules of the web chat and Telegram: the manager reports (inactive_users, courses_without_teacher,
     *      students_at_risk) are offered to administrators and managers only, as on Telegram.
     */
    public const STAFF_READ_TOOLS = [
        'describe_table', 'search_tables', 'execute_sql', 'get_site_config', 'site_overview', 'ws_search', 'ws_describe',
        'admin_search', 'admin_describe', 'list_agents', 'inactive_users', 'courses_without_teacher', 'students_at_risk',
    ];

    /**
     * @var string[] Write tools of the staff, offered only when the staff writes setting is noncritical or all; their
     *      writes are held until the user confirms them. ws_execute also runs read web services: with no writes they are
     *      not available, and the queries go through execute_sql and site_overview.
     */
    public const STAFF_WRITE_TOOLS = ['ws_execute', 'admin_execute', 'create_agent', 'delete_agent'];

    /** @var int Characters of the body of an interactive message (limit of Meta). */
    public const INTERACTIVE_BODY_LENGTH = 1024;

    /** @var int Characters of the title of a reply button (limit of Meta). */
    public const BUTTON_TITLE_LENGTH = 20;

    /** @var int Days a staff link can go unused before it expires, by default. */
    public const STAFF_LINK_EXPIRY_DAYS = 7;

    /**
     * Tools the channel can run with the current settings: the student tools; with the staff tools on, also the staff
     * read tools; with staff writes too, the staff write tools. Always some of the tools of Telegram, never the
     * document reader nor the bulk messages.
     *
     * With a user, the tools offered to that user: without the staff write tools when the user needs a PIN on
     * WhatsApp (pin_required()), since WhatsApp cannot ask for it.
     *
     * @param int $userid Moodle user the tools are offered to; 0 for the tools the channel can run.
     * @return string[]
     */
    public static function supported_tools(int $userid = 0): array {
        if (!self::staff_tools()) {
            return self::STUDENT_TOOLS;
        }
        $tools = array_merge(self::STUDENT_TOOLS, self::STAFF_READ_TOOLS);
        if (self::staff_writes() !== self::STAFF_WRITES_NONE && !self::pin_required($userid)) {
            $tools = array_merge($tools, self::STAFF_WRITE_TOOLS);
        }
        return $tools;
    }

    /**
     * Whether the writes of a user need a PIN on WhatsApp: the setting whatsapp_require_pin is on and the user is an
     * administrator or a manager. The Telegram setting telegram_require_pin does not apply here. WhatsApp cannot ask for
     * a PIN, so these users are not offered the write tools and their writes are refused before they are held.
     *
     * @param int $userid Moodle user id.
     * @return bool
     */
    public static function pin_required(int $userid): bool {
        return !empty(get_config('local_jedomi', 'whatsapp_require_pin')) && telegram_pin_service::has_pin_role($userid);
    }

    /**
     * Whether the administrator turned on the staff tools.
     *
     * @return bool
     */
    public static function staff_tools(): bool {
        return !empty(get_config('local_jedomi', 'whatsapp_staff_tools'));
    }

    /**
     * Writes the staff can make on WhatsApp: one of the STAFF_WRITES_* constants. None while the staff tools are off or
     * for an unknown value.
     *
     * @return string
     */
    public static function staff_writes(): string {
        if (!self::staff_tools()) {
            return self::STAFF_WRITES_NONE;
        }
        $writes = (string) get_config('local_jedomi', 'whatsapp_staff_writes');
        $known = [self::STAFF_WRITES_NONCRITICAL, self::STAFF_WRITES_ALL];
        return in_array($writes, $known, true) ? $writes : self::STAFF_WRITES_NONE;
    }

    /**
     * Whether a write of a severity can be held on WhatsApp: none with no writes, all but the critical ones with
     * non-critical writes, and every one with all.
     *
     * @param string $severity One of the pending_action_service::SEVERITY_* constants.
     * @return bool
     */
    public static function allows_severity(string $severity): bool {
        return match (self::staff_writes()) {
            self::STAFF_WRITES_ALL => true,
            self::STAFF_WRITES_NONCRITICAL => $severity !== pending_action_service::SEVERITY_CRITICAL,
            default => false,
        };
    }

    /**
     * Seconds a staff link can go unused before it expires: whatsapp_staff_link_expiry days, from 1 to 30.
     *
     * @return int
     */
    public static function staff_link_expiry(): int {
        $days = get_config('local_jedomi', 'whatsapp_staff_link_expiry');
        $days = ($days === false || $days === '') ? self::STAFF_LINK_EXPIRY_DAYS : (int) $days;
        return max(1, min(30, $days)) * DAYSECS;
    }

    /**
     * Characters of a message part.
     *
     * @return int
     */
    public function message_length(): int {
        return self::MESSAGE_LENGTH;
    }

    /**
     * Messages of one answer at most.
     *
     * @return int
     */
    public function max_parts(): int {
        return self::MAX_PARTS;
    }

    /**
     * Reply buttons of an interactive message.
     *
     * @return int
     */
    public function max_buttons(): int {
        return cloud_api_client::MAX_BUTTONS;
    }

    /**
     * No tool progress lines: each one would reach the student as a separate WhatsApp message.
     *
     * @return bool
     */
    #[\Override]
    public function progress_messages(): bool {
        return false;
    }

    #[\Override]
    public function format_rules(string $userlang, int $userid = 0): string {
        $contact = manager::get_escalation_contact();
        $person = $contact !== ''
            ? "tell them they can contact a person at: {$contact}"
            : 'tell them to contact their teacher or the institution';
        $length = self::MESSAGE_LENGTH;
        $scope = self::staff_tools()
            ? "- Answer only about this Moodle site (its courses, users and the data the tools return) and about using "
                . "Moodle; politely decline any other topic.\n"
                . "- Summarise tables as short lists; never more than 10 items; offer the web chat for full lists.\n"
            : "- Answer only about the user's courses on this site and about using Moodle; politely decline any other "
                . "topic.\n";
        $scope .= "- Images and files the user sends are in scope when they relate to Moodle, the courses or the study "
            . "material; describe them.\n";
        if (self::staff_tools()) {
            $scope .= "- Never mention internal function or tool names (tools, web services, admin operations) to the user; "
                . "describe what they do in plain words.\n";
            if (self::staff_writes() !== self::STAFF_WRITES_NONE) {
                $scope .= self::pin_required($userid)
                    ? "- Changes are not available to this user on WhatsApp: when the user asks for one, say it is only "
                        . "available on Telegram or in the Jedomi web chat.\n"
                    : "- To make a change the user asked for, call the tool directly with the final arguments: do not ask "
                        . "the user to confirm it in your own words; the system shows a confirmation card.\n";
            }
        }
        return "⚡ WHATSAPP RULES:\n"
            . "- The user is WAITING on WhatsApp. Don't do extra iterations.\n"
            . "- Use ONLY WhatsApp formatting: *bold*, _italic_, ~strikethrough~ and " . formatter::MONOSPACE . 'monospace'
            . formatter::MONOSPACE . ".\n"
            . "- NO Markdown headings, tables or HTML. Write links as plain addresses.\n"
            . "- Keep the answer short, if possible under {$length} characters.\n"
            . "- Be concise, direct, respond in {$userlang} only.\n"
            . $scope
            . "- When the user needs a person (a complaint, a personal or urgent problem, or something you cannot solve), "
            . "{$person}.\n\n";
    }
}
