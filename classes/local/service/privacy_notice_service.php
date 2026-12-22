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

namespace local_jedomi\local\service;

/**
 * Privacy notice that a user accepts before the web chat sends anything to the AI service (JEDOMI404-SEC-015).
 *
 * The notice tells the user that what they write and attach goes to an external AI service, and asks for their
 * authorisation. It is on unless the administrator turns it off in the Privacy tab. Each notice has a version: a short
 * hash of its text and policy address, so a changed notice must be accepted again. Logged-in users keep the accepted
 * version in a user preference; visitors (not logged in, or the guest user) keep it in their session. Site
 * administrators are not exempt. Only the web chat endpoints check it: Telegram users link their account from their
 * profile, and agents are created by staff.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class privacy_notice_service {
    /** @var string User preference with the accepted version of the notice. */
    public const PREFERENCE = 'local_jedomi_privacy_accepted';

    /** @var string Field of $SESSION with the version a visitor accepted. */
    private const SESSION_KEY = 'local_jedomi_privacy_accepted';

    /** @var string Error code of a request made before the notice was accepted. */
    public const ERROR_CODE = 'privacy_notice_required';

    /**
     * Whether the notice must be accepted before the chat: on when it was never saved.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $value = get_config('local_jedomi', 'privacy_notice_enabled');
        return $value === false || (bool) (int) $value;
    }

    /**
     * Text of the notice: the saved one, or the default language string when none is saved.
     *
     * @return string Plain text with simple Markdown.
     */
    public static function text(): string {
        $text = trim((string) get_config('local_jedomi', 'privacy_notice_text'));
        return $text !== '' ? $text : get_string('privacy_notice_default', 'local_jedomi');
    }

    /**
     * Address of the data processing policy, or '' when none is saved or it is not an http(s) address.
     *
     * @return string
     */
    public static function policy_url(): string {
        return self::clean_url((string) get_config('local_jedomi', 'privacy_policy_url'));
    }

    /**
     * A policy address cleaned as a URL, kept only when it is http or https.
     *
     * @param string $url Address.
     * @return string The address, or ''.
     */
    public static function clean_url(string $url): string {
        $url = clean_param(trim($url), PARAM_URL);
        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    /**
     * Version of the current notice: a short hash of its text and policy address.
     *
     * @return string Twelve hexadecimal characters.
     */
    public static function version(): string {
        return substr(sha1(self::text() . "\n" . self::policy_url()), 0, 12);
    }

    /**
     * Whether a user accepted the current version of the notice.
     *
     * @param int $userid User; 0 or the guest user for a visitor, whose acceptance is in the session.
     * @return bool
     */
    public static function has_accepted(int $userid): bool {
        global $SESSION;
        $version = self::version();
        if (self::is_visitor($userid)) {
            return ($SESSION->{self::SESSION_KEY} ?? null) === $version;
        }
        return get_user_preferences(self::PREFERENCE, null, $userid) === $version;
    }

    /**
     * Record that a user accepted the current version of the notice.
     *
     * @param int $userid User; 0 or the guest user for a visitor, whose acceptance is kept in the session.
     * @return string The accepted version.
     */
    public static function accept(int $userid): string {
        global $SESSION;
        $version = self::version();
        if (self::is_visitor($userid)) {
            $SESSION->{self::SESSION_KEY} = $version;
        } else {
            set_user_preference(self::PREFERENCE, $version, $userid);
        }
        return $version;
    }

    /**
     * Refusal of a request that would send content of a user to the AI before the notice was accepted.
     *
     * @param int $userid User of the request; 0 or the guest user for a visitor.
     * @return array|null ['code' => ..., 'message' => ...], or null when the request may go on.
     */
    public static function refusal(int $userid): ?array {
        if (!self::is_enabled() || self::has_accepted($userid)) {
            return null;
        }
        return ['code' => self::ERROR_CODE, 'message' => get_string('privacy_notice_required', 'local_jedomi')];
    }

    /**
     * Notice for the chat panel: whether it must be accepted, and its texts.
     *
     * The text is formatted as Markdown and cleaned on the server, so the panel only inserts this HTML.
     *
     * @param int $userid User of the panel; 0 or the guest user for a visitor.
     * @return array{required: bool, title: string, text_html: string, policy_url: string, policy_link_label: string,
     *     accept_label: string}
     */
    public static function sidebar_config(int $userid): array {
        $required = self::refusal($userid) !== null;
        return [
            'required' => $required,
            'title' => get_string('privacy_notice_title', 'local_jedomi'),
            'text_html' => $required
                ? format_text(self::text(), FORMAT_MARKDOWN, ['context' => \context_system::instance()])
                : '',
            'policy_url' => self::policy_url(),
            'policy_link_label' => get_string('privacy_notice_policy_link', 'local_jedomi'),
            'accept_label' => get_string('privacy_notice_accept', 'local_jedomi'),
        ];
    }

    /**
     * Whether a user id is a visitor: no user, or the guest user.
     *
     * @param int $userid User.
     * @return bool
     */
    private static function is_visitor(int $userid): bool {
        return $userid <= 0 || isguestuser($userid);
    }
}
