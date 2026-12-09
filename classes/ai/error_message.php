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

namespace local_jedomi\ai;

/**
 * Translates AI client failures into a stable code and a user message.
 *
 * The same code and message are shown in the web chat, agent preview, Telegram, agents and CLI.
 * Internal details (exception text, hosts, bodies) never reach the message.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class error_message {
    /** @var string Code: the organisation has no AI credit left. */
    public const CODE_NO_CREDIT = 'no_credit';

    /** @var string Code: the Datacurso license is missing, invalid or not allowed. */
    public const CODE_LICENSE = 'license';

    /** @var string Code: the Datacurso license is not allowed on this site. */
    public const CODE_SITE_NOT_ALLOWED = 'site_not_allowed';

    /** @var string Code: the subscription of the Datacurso license is not active. */
    public const CODE_SUBSCRIPTION_INACTIVE = 'subscription_inactive';

    /** @var string Code: the Datacurso service refuses this version of the plugin (HTTP 426). */
    public const CODE_UPDATE_REQUIRED = 'update_required';

    /** @var string Code: the Datacurso service reached its usage budget (HTTP 402). */
    public const CODE_QUOTA_EXCEEDED = 'quota_exceeded';

    /** @var string Code: the per-user rate limit was reached. */
    public const CODE_RATE_LIMITED = 'rate_limited';

    /** @var string Code: the AI service cannot be reached or failed. */
    public const CODE_UNAVAILABLE = 'unavailable';

    /** @var string Code: the AI request took longer than the allowed time. */
    public const CODE_TIMEOUT = 'timeout';

    /** @var string Code: the model of the custom AI service cannot call tools. */
    public const CODE_TOOLS_UNSUPPORTED = 'tools_unsupported';

    /** @var string Code: any other failure. */
    public const CODE_GENERIC = 'generic';

    /**
     * Code and message for a failure.
     *
     * @param \Throwable $e Failure raised by the AI client.
     * @param string|null $lang Language for the message; null for the current language.
     * @return array{code: string, message: string}
     */
    public static function from_exception(\Throwable $e, ?string $lang = null): array {
        [$code, $key, $a] = self::classify($e);
        $message = get_string_manager()->get_string($key, 'local_jedomi', $a, $lang ?? current_language());
        return ['code' => $code, 'message' => $message];
    }

    /**
     * Map a failure to its code, language string key and string parameter.
     *
     * @param \Throwable $e Failure raised by the AI client.
     * @return array{0: string, 1: string, 2: mixed}
     */
    private static function classify(\Throwable $e): array {
        if ($e instanceof \moodle_exception && $e->module === 'local_jedomi') {
            return str_starts_with($e->errorcode, 'datacurso_error_')
                ? self::classify_datacurso($e)
                : self::classify_custom_service($e);
        }
        return [self::CODE_GENERIC, 'ai_error_generic', null];
    }

    /**
     * Map a failure of the Datacurso service to its code, string key and parameter.
     *
     * The answer of the service, the status and the cURL error are never shown to the user.
     *
     * @param \moodle_exception $e Failure with a datacurso_error_* code.
     * @return array
     */
    private static function classify_datacurso(\moodle_exception $e): array {
        switch ($e->errorcode) {
            case 'datacurso_error_notokens':
                return [self::CODE_NO_CREDIT, 'ai_error_nocredit', null];
            case 'datacurso_error_ratelimit':
                $retryat = is_scalar($e->a) ? trim((string) $e->a) : '';
                return $retryat !== ''
                    ? [self::CODE_RATE_LIMITED, 'ai_error_ratelimit', $retryat]
                    : [self::CODE_RATE_LIMITED, 'ai_error_ratelimit_noretry', null];
            case 'datacurso_error_invalidlicense':
            case 'datacurso_error_licensenotallowed':
                return [self::CODE_LICENSE, 'ai_error_license', null];
            case 'datacurso_error_sitenotallowed':
                return [self::CODE_SITE_NOT_ALLOWED, 'ai_error_sitenotallowed', null];
            case 'datacurso_error_subscription':
                return [self::CODE_SUBSCRIPTION_INACTIVE, 'ai_error_subscription', null];
            case 'datacurso_error_updaterequired':
            case 'datacurso_error_versionrequired':
                return [self::CODE_UPDATE_REQUIRED, 'ai_error_updaterequired', null];
            case 'datacurso_error_curl':
                return self::is_timeout($e)
                    ? [self::CODE_TIMEOUT, 'ai_error_timeout', null]
                    : [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null];
            case 'datacurso_error_emptyresponse':
            case 'datacurso_error_insecuretransport':
            case 'datacurso_error_plugindisabled':
                return [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null];
            case 'datacurso_error_http':
                if ((int) $e->a === 402) {
                    return [self::CODE_QUOTA_EXCEEDED, 'ai_error_quota', null];
                }
                return (int) $e->a >= 500
                    ? [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null]
                    : [self::CODE_GENERIC, 'ai_error_generic', null];
            default:
                return [self::CODE_GENERIC, 'ai_error_generic', null];
        }
    }

    /**
     * Map a failure of the custom AI service to its code, string key and parameter.
     *
     * The status or cURL error is never shown to the user.
     *
     * @param \moodle_exception $e Failure with the local_jedomi component.
     * @return array
     */
    private static function classify_custom_service(\moodle_exception $e): array {
        switch ($e->errorcode) {
            case 'ai_error_tools_unsupported':
                return [self::CODE_TOOLS_UNSUPPORTED, 'ai_error_tools_unsupported', null];
            case 'custom_error_unreachable':
                return self::is_timeout($e)
                    ? [self::CODE_TIMEOUT, 'ai_error_timeout', null]
                    : [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null];
            case 'custom_error_url':
            case 'telegram_file_unavailable':
                return [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null];
            case 'custom_error_http':
                $status = (int) $e->a;
                if ($status === 429) {
                    return [self::CODE_RATE_LIMITED, 'ai_error_ratelimit_noretry', null];
                }
                return ($status >= 500 || in_array($status, [401, 403, 404], true) || ($status >= 300 && $status < 400))
                    ? [self::CODE_UNAVAILABLE, 'ai_error_unavailable', null]
                    : [self::CODE_GENERIC, 'ai_error_generic', null];
            default:
                return [self::CODE_GENERIC, 'ai_error_generic', null];
        }
    }

    /**
     * Detail of a failure of the AI service for the technical log of the administrator.
     *
     * The HTTP status (custom_error_http, datacurso_error_http), the cURL error number (custom_error_unreachable,
     * datacurso_error_curl) or the reason the address was refused (custom_error_url) is kept, so the failures can be told apart in the log. These parameters never
     * contain the key, the answer, the address or the text of libcurl; the user message is unchanged
     * ({@see self::classify_custom_service()}). Any other failure, whose parameter may be a free text, adds nothing.
     *
     * @param \Throwable $e Failure raised by the AI client.
     * @return array ['detail' => string] for a custom service failure, else empty.
     */
    public static function log_detail(\Throwable $e): array {
        $codes = [
            'custom_error_http', 'custom_error_unreachable', 'custom_error_url', 'datacurso_error_http', 'datacurso_error_curl',
        ];
        if (
            !$e instanceof \moodle_exception || $e->module !== 'local_jedomi'
            || !in_array($e->errorcode, $codes, true) || !is_scalar($e->a)
        ) {
            return [];
        }
        return ['detail' => (string) $e->a];
    }

    /**
     * Whether a failure is a request timeout (cURL error 28).
     *
     * A timed-out request must not be resent: the AI service may have processed and billed it.
     *
     * @param \Throwable $e Failure raised by the AI client.
     * @return bool
     */
    public static function is_timeout(\Throwable $e): bool {
        if (!$e instanceof \moodle_exception || (int) $e->a !== CURLE_OPERATION_TIMEDOUT) {
            return false;
        }
        return $e->module === 'local_jedomi'
            && in_array($e->errorcode, ['custom_error_unreachable', 'datacurso_error_curl'], true);
    }
}
