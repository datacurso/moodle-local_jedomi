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

use local_jedomi\local\personalization;
use local_jedomi\telegram\api_client;
use local_jedomi\telegram\manager;
use local_jedomi\whatsapp\cloud_api_client;
use local_jedomi\whatsapp\cloud_api_exception;
use local_jedomi\whatsapp\manager as whatsapp_manager;
use local_jedomi\whatsapp\templates as whatsapp_templates;
use local_jedomi\whatsapp\whatsapp_channel;
use local_jedomi\whatsapp\whatsapp_limits;

/**
 * Reads and saves the settings shown in the tabs of the Jedomi admin page.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_settings_service {
    /** @var string[] Course availability modes. */
    public const COURSE_MODES = ['all', 'exclude', 'include'];

    /** @var string[] Anonymization levels. */
    public const ANONYMIZATION_LEVELS = ['basic', 'strict', 'feedback'];

    /** @var string[] Role keys that have their own web service allowlist. */
    public const WS_ROLES = ['admin', 'manager', 'teacher', 'student'];

    /** @var string[] Web service type filters: every function, read functions and write functions. */
    public const WS_TYPES = ['all', 'Lectura', 'Escritura'];

    /** @var int[] Page sizes offered for the web service table. */
    public const WS_PERPAGE_OPTIONS = [25, 50, 100, 200];

    /** @var int Months of WhatsApp usage shown, the current one included. */
    public const WHATSAPP_USAGE_MONTHS = 12;

    /** @var string[] Settings of the Cloud API data of WhatsApp: the IDs of Meta and the secrets. */
    private const WHATSAPP_CREDENTIALS = ['whatsapp_phone_number_id', 'whatsapp_waba_id', 'whatsapp_access_token',
        'whatsapp_app_secret', 'whatsapp_verify_token'];

    /**
     * Settings of the General tab.
     *
     * The permission token secret is never returned, so the form never shows it (JEDOMI-SEC-010).
     *
     * @return array{profiler_slow_ms: int, profiler_retention_days: int, sql_row_limit_web: int, chat_rate_limit: int}
     */
    public static function get_general_settings(): array {
        return [
            'profiler_slow_ms' => \local_jedomi\agent\query_profiler::slow_threshold_ms(),
            'profiler_retention_days' => \local_jedomi\agent\query_profiler::retention_days(),
            'sql_row_limit_web' => \local_jedomi\local\query_runner::web_row_limit(),
            'chat_rate_limit' => chat_rate_limit_service::per_minute(),
        ];
    }

    /**
     * Save the settings of the General tab.
     *
     * @param int|null $slowms Slow query threshold in milliseconds; null keeps the current value.
     * @param int|null $retentiondays Days the profiler records are kept; null keeps the current value.
     * @param int|null $sqlrowlimitweb Rows a query of the web chat returns at most, kept within the accepted range; null
     *        keeps the current value.
     * @param int|null $chatratelimit Messages per user and minute of the web chat (0 for no limit), at most
     *        chat_rate_limit_service::MAX_PER_MINUTE; a negative value saves the default; null keeps the current value.
     * @return void
     */
    public static function save_general_settings(
        ?int $slowms = null,
        ?int $retentiondays = null,
        ?int $sqlrowlimitweb = null,
        ?int $chatratelimit = null
    ): void {
        if ($slowms !== null) {
            set_config('profiler_slow_ms', max(1, $slowms), 'local_jedomi');
        }
        if ($retentiondays !== null) {
            set_config('profiler_retention_days', max(1, $retentiondays), 'local_jedomi');
        }
        if ($sqlrowlimitweb !== null) {
            $limit = min(
                \local_jedomi\local\query_runner::WEB_ROW_LIMIT_MAX,
                max(\local_jedomi\local\query_runner::WEB_ROW_LIMIT_MIN, $sqlrowlimitweb)
            );
            set_config('sql_row_limit_web', $limit, 'local_jedomi');
        }
        if ($chatratelimit !== null) {
            // A negative value never turns the limit off: it falls back to the default, as per_minute() reads it.
            $messages = $chatratelimit < 0
                ? chat_rate_limit_service::DEFAULT_PER_MINUTE
                : min(chat_rate_limit_service::MAX_PER_MINUTE, $chatratelimit);
            set_config(chat_rate_limit_service::SETTING, $messages, 'local_jedomi');
        }
        \local_jedomi\event\settings_updated::create_for_tab('general')->trigger();
    }

    /**
     * Settings of the Course availability tab.
     *
     * @return array{course_mode: string, course_ids: int[]}
     */
    public static function get_course_settings(): array {
        return [
            'course_mode' => (string) (get_config('local_jedomi', 'course_mode') ?: 'all'),
            'course_ids' => self::parse_ids((string) (get_config('local_jedomi', 'course_list') ?: '')),
        ];
    }

    /**
     * Save the settings of the Course availability tab.
     *
     * @param string $mode One of {@see self::COURSE_MODES}; anything else is stored as "all".
     * @param array $courseids Course ids; values that are not positive integers are dropped.
     * @return void
     * @throws \moodle_exception error_course_include_empty for "only the selected courses" without a course (REL-001),
     *     which would leave every course outside Jedomi; nothing is saved then.
     */
    public static function save_course_settings(string $mode, array $courseids): void {
        if (!in_array($mode, self::COURSE_MODES, true)) {
            $mode = 'all';
        }
        $ids = self::valid_course_ids($courseids);
        if ($mode === 'include' && empty($ids)) {
            throw new \moodle_exception('error_course_include_empty', 'local_jedomi');
        }
        self::save_logged('course_mode', $mode);
        self::save_logged('course_list', implode(',', $ids));
        \local_jedomi\event\settings_updated::create_for_tab('course')->trigger();
    }

    /**
     * The course ids of a submitted list that are positive integers, in their order.
     *
     * @param array $courseids Submitted course ids.
     * @return int[]
     */
    public static function valid_course_ids(array $courseids): array {
        return array_values(array_filter(array_map('intval', $courseids), static fn(int $id): bool => $id > 0));
    }

    /**
     * Settings of the Privacy tab.
     *
     * @return array{anonymization_level: string, hidden_role_ids: int[]}
     */
    public static function get_privacy_settings(): array {
        return [
            'anonymization_level' => (string) (get_config('local_jedomi', 'anonymization_level') ?: 'basic'),
            'hidden_role_ids' => self::parse_ids((string) (get_config('local_jedomi', 'hidden_roles') ?: '')),
        ];
    }

    /**
     * Store a setting of local_jedomi that changes who can use Jedomi or what reaches the AI (courses, roles,
     * anonymization), with a row in the config log of Moodle when its value changes (SEC-JD-112), so the "Config changes"
     * report shows who changed it and when.
     *
     * @param string $name Setting name.
     * @param string $value New value.
     * @return void
     */
    private static function save_logged(string $name, string $value): void {
        $previous = get_config('local_jedomi', $name);
        set_config($name, $value, 'local_jedomi', $previous === false || (string) $previous !== $value);
    }

    /**
     * Save the settings of the Privacy tab.
     *
     * @param string $level One of {@see self::ANONYMIZATION_LEVELS}; anything else is stored as "basic".
     * @param int[] $visibleroleids Roles that can use the chat; every other role is hidden.
     * @return void
     */
    public static function save_privacy_settings(string $level, array $visibleroleids): void {
        if (!in_array($level, self::ANONYMIZATION_LEVELS, true)) {
            $level = 'basic';
        }
        self::save_logged('anonymization_level', $level);
        self::save_logged('hidden_roles', implode(',', self::hidden_role_ids($visibleroleids)));
        \local_jedomi\event\settings_updated::create_for_tab('privacy')->trigger();
    }

    /**
     * Roles of the site that can use Jedomi, in sort order, with their display name.
     *
     * The guest role and the role of authenticated users on the site home are left out: guests never use Jedomi and the
     * site home role is never assigned to a user, so a visibility switch for them would have no effect.
     *
     * @return array<int, array{id: int, shortname: string, name: string}>
     */
    public static function get_roles(): array {
        global $CFG, $DB;
        $context = \context_system::instance();
        $excluded = [(int) ($CFG->guestroleid ?? 0), (int) ($CFG->defaultfrontpageroleid ?? 0)];
        $roles = [];
        foreach ($DB->get_records('role', null, 'sortorder ASC', 'id, shortname, name, description, archetype') as $role) {
            if (in_array((int) $role->id, $excluded, true) || in_array($role->archetype, ['guest', 'frontpage'], true)) {
                continue;
            }
            $name = role_get_name($role, $context);
            $roles[] = [
                'id' => (int) $role->id,
                'shortname' => (string) $role->shortname,
                'name' => $name !== '' ? $name : (string) $role->shortname,
            ];
        }
        return $roles;
    }

    /**
     * Settings and status of the Telegram integration.
     *
     * @return array{enabled: int, bot_token_set: bool, bot_token_unreadable: bool, bot_username: string, bot_firstname: string,
     *     bot_verified: int, webhook_error: int, webhook_url: string, rate_limit: int, cooldown: int,
     *     max_turns: int, gateway_timeout: int, hidden_role_ids: int[], last_error: string,
     *     last_error_time: int, webhook_ok_time: int, needs_registration: bool, require_pin: int, is_configured: bool}
     */
    public static function get_telegram_settings(): array {
        $maxturns = get_config('local_jedomi', 'telegram_max_turns');
        $settings = [
            'enabled' => (int) get_config('local_jedomi', 'telegram_enabled'),
            'bot_token_set' => !empty(get_config('local_jedomi', 'telegram_bot_token')),
            'bot_token_unreadable' => manager::is_bot_token_unreadable(),
            'bot_username' => (string) (get_config('local_jedomi', 'telegram_bot_username') ?: ''),
            'bot_firstname' => (string) (get_config('local_jedomi', 'telegram_bot_firstname') ?: ''),
            'bot_verified' => (int) get_config('local_jedomi', 'telegram_bot_verified'),
            'webhook_error' => (int) get_config('local_jedomi', 'telegram_webhook_error'),
            'webhook_url' => manager::get_webhook_url(),
            'rate_limit' => manager::get_rate_limit(),
            'cooldown' => manager::get_cooldown(),
            'max_turns' => ($maxturns === false) ? 10 : (int) $maxturns,
            'gateway_timeout' => \local_jedomi\telegram\webhook_handler::get_ai_timeout(),
            'hidden_role_ids' => self::parse_ids((string) (get_config('local_jedomi', 'telegram_hidden_roles') ?: '')),
            'last_error' => manager::get_last_webhook_error(),
            'last_error_time' => manager::get_last_webhook_error_time(),
            'webhook_ok_time' => manager::get_webhook_ok_time(),
            'needs_registration' => manager::needs_webhook_registration(),
            'require_pin' => (int) get_config('local_jedomi', 'telegram_require_pin'),
        ];
        $settings['is_configured'] = $settings['enabled'] && $settings['bot_token_set'] && !$settings['bot_token_unreadable']
            && $settings['bot_verified'];
        return $settings;
    }

    /**
     * Check a bot token with getMe and, when it is valid, store it and register the webhook.
     *
     * An invalid token is not stored and the previous token is removed with its webhook, so no token stays in use
     * while the card shows the bot as disconnected.
     *
     * @param string $token Bot token from @BotFather.
     * @param api_client|null $client Client to use; a client for the given token when null.
     * @param api_client|null $previousclient Client of the stored token, used to remove its webhook; built when null.
     * @return bool Whether the token was valid and stored.
     */
    public static function verify_and_save_telegram_token(
        string $token,
        ?api_client $client = null,
        ?api_client $previousclient = null
    ): bool {
        $client = $client ?? new api_client($token);
        $botinfo = $client->get_me();
        if (!$botinfo) {
            self::remove_telegram_token($previousclient);
            return false;
        }

        manager::set_bot_token($token);
        set_config('telegram_bot_username', $botinfo['username'], 'local_jedomi');
        set_config('telegram_bot_firstname', $botinfo['first_name'], 'local_jedomi');
        set_config('telegram_bot_verified', 1, 'local_jedomi');

        // Register the webhook again: delete the old one first, then set the new URL with the secret. Saving the token
        // answers the warning of a registration the update could not make; a failure here shows its own error.
        if (manager::needs_webhook_registration()) {
            // The secret kept by a failed update was in the webhook address of earlier versions: use a new one.
            manager::replace_webhook_secret();
        }
        manager::clear_webhook_registration_need();
        $client->delete_webhook();
        if ($client->set_webhook(manager::get_webhook_url(), manager::get_webhook_secret())) {
            manager::clear_last_webhook_error();
        } else {
            manager::set_last_webhook_error('telegram_webhook_set_failed');
        }
        return true;
    }

    /**
     * Register the Telegram webhook again at the current address of the site, keeping the secret and the messages
     * Telegram is still holding (see manager::register_webhook_again()).
     *
     * @param api_client|null $client Client of the stored token; built from the stored token when null.
     * @return array{0: string, 1: string} Message to show, safe as HTML, and one of the notification types.
     */
    public static function register_telegram_webhook(?api_client $client = null): array {
        if (manager::register_webhook_again($client)) {
            return [
                get_string('telegram_webhook_registered', 'local_jedomi', s(manager::get_webhook_url())),
                \core\output\notification::NOTIFY_SUCCESS,
            ];
        }
        return [s(manager::get_last_webhook_error()), \core\output\notification::NOTIFY_ERROR];
    }

    /**
     * Remove the stored bot token: its webhook is deleted in Telegram, so the bot stops receiving messages, and the
     * bot details, the verified flag and the webhook state are forgotten.
     *
     * A token that cannot be decrypted is still removed, but its webhook cannot be deleted in Telegram without it.
     *
     * @param api_client|null $client Client of the stored token; built from the stored token when null.
     * @return bool False when a stored token could not be decrypted, so its webhook may remain registered in Telegram.
     */
    public static function remove_telegram_token(?api_client $client = null): bool {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        $webhookremoved = true;
        $token = manager::get_bot_token();
        if ($token === null && manager::is_bot_token_unreadable()) {
            $webhookremoved = false;
            \local_jedomi_log('[local_jedomi] Telegram bot token removed without deleting its webhook: it could not be decrypted');
        } else if ($token !== null) {
            $client = $client ?? new api_client($token);
            if (!$client->delete_webhook()) {
                \local_jedomi_log('[local_jedomi] Telegram webhook could not be deleted while removing the bot token');
            }
        }
        foreach (['telegram_bot_token', 'telegram_bot_username', 'telegram_bot_firstname'] as $name) {
            unset_config($name, 'local_jedomi');
        }
        set_config('telegram_bot_verified', 0, 'local_jedomi');
        manager::forget_webhook_state();
        \local_jedomi\local\secret_store::clear_unreadable('telegram_bot_token');
        return $webhookremoved;
    }

    /**
     * Save the Telegram limits and the roles that can use the bot.
     *
     * @param int $ratelimit Messages per minute allowed per user.
     * @param int $cooldown Minutes a user waits after reaching the limit.
     * @param int $maxturns Conversation turns kept as context.
     * @param int $gatewaytimeout Seconds to wait for the AI service.
     * @param int[] $visibleroleids Roles that can use the bot; every other role is hidden.
     * @param bool $requirepin Whether administrators and managers confirm their Telegram writes with a PIN.
     * @return void
     */
    public static function save_telegram_settings(
        int $ratelimit,
        int $cooldown,
        int $maxturns,
        int $gatewaytimeout,
        array $visibleroleids,
        bool $requirepin = false
    ): void {
        set_config('telegram_rate_limit', $ratelimit, 'local_jedomi');
        set_config('telegram_cooldown', $cooldown, 'local_jedomi');
        set_config('telegram_max_turns', $maxturns, 'local_jedomi');
        set_config('telegram_gateway_timeout', $gatewaytimeout, 'local_jedomi');
        self::save_logged('telegram_hidden_roles', implode(',', self::hidden_role_ids($visibleroleids)));
        set_config('telegram_require_pin', (int) $requirepin, 'local_jedomi');
        \local_jedomi\event\settings_updated::create_for_tab('telegram')->trigger();
    }

    /**
     * Settings and state of the WhatsApp channel. The access token, the App Secret and the verify token are never
     * returned: only whether each one is saved.
     *
     * @return array{enabled: bool, is_configured: bool, webhook_url: string, phone_number_id: string, waba_id: string,
     *     secrets_set: array<string, bool>, graph_api_version: string, processing_mode: string, display_number: string,
     *     escalation_contact: string, template_grade_posted: string, template_reply_ready: string,
     *     template_language: string, monthly_cap: int, optout_error_codes: string, rate_limit: int, cooldown: int,
     *     max_turns: int, gateway_timeout: int, hidden_role_ids: int[], staff_tools: bool, staff_writes: string,
     *     staff_link_expiry: int, require_pin: bool, credentials_set: bool, usage: array}
     */
    public static function get_whatsapp_settings(): array {
        $channel = new whatsapp_channel();
        $maxturns = get_config('local_jedomi', 'whatsapp_max_turns');
        $credentialsset = false;
        foreach (self::WHATSAPP_CREDENTIALS as $name) {
            $credentialsset = $credentialsset || (string) get_config('local_jedomi', $name) !== '';
        }
        return [
            'enabled' => whatsapp_manager::is_enabled(),
            'is_configured' => whatsapp_manager::is_configured(),
            'webhook_url' => (new \moodle_url('/local/jedomi/whatsapp_webhook.php'))->out(false),
            'phone_number_id' => whatsapp_manager::get_phone_number_id(),
            'waba_id' => whatsapp_manager::get_waba_id(),
            'secrets_set' => [
                'whatsapp_access_token' => whatsapp_manager::get_access_token() !== '',
                'whatsapp_app_secret' => whatsapp_manager::get_app_secret() !== '',
                'whatsapp_verify_token' => whatsapp_manager::get_verify_token() !== '',
            ],
            'graph_api_version' => whatsapp_manager::get_graph_api_version(),
            'processing_mode' => whatsapp_manager::get_processing_mode(),
            'display_number' => whatsapp_manager::get_display_number(),
            'escalation_contact' => whatsapp_manager::get_escalation_contact(),
            'template_grade_posted' => whatsapp_manager::get_template_name(whatsapp_templates::GRADE_POSTED),
            'template_reply_ready' => whatsapp_manager::get_template_name(whatsapp_templates::REPLY_READY),
            'template_language' => whatsapp_manager::get_template_language(),
            'monthly_cap' => whatsapp_manager::get_monthly_cap(),
            'optout_error_codes' => implode(', ', whatsapp_manager::get_opt_out_error_codes()),
            'rate_limit' => $channel->rate_limiter()->limit(),
            'cooldown' => $channel->rate_limiter()->cooldown_minutes(),
            'max_turns' => ($maxturns === false || $maxturns === '') ? 10 : (int) $maxturns,
            'gateway_timeout' => $channel->ai_timeout(),
            'hidden_role_ids' => self::parse_ids((string) (get_config('local_jedomi', 'whatsapp_hidden_roles') ?: '')),
            'staff_tools' => whatsapp_limits::staff_tools(),
            'staff_writes' => self::whatsapp_staff_writes(),
            'staff_link_expiry' => (int) (whatsapp_limits::staff_link_expiry() / DAYSECS),
            'require_pin' => !empty(get_config('local_jedomi', 'whatsapp_require_pin')),
            'credentials_set' => $credentialsset,
            'usage' => self::whatsapp_usage(),
        ];
    }

    /**
     * WhatsApp messages of every user per month, over the last WHATSAPP_USAGE_MONTHS months, newest first: messages
     * received, service replies sent, templates sent and media received (see usage_meter). No user is named.
     *
     * @return array[] Each with the keys period (YYYYMM), inbound, outservice, outtemplate and media (int).
     */
    private static function whatsapp_usage(): array {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $month = (int) date('n', $now) - (self::WHATSAPP_USAGE_MONTHS - 1);
        $year = (int) date('Y', $now);
        while ($month < 1) {
            $month += 12;
            $year--;
        }
        $records = $DB->get_records_sql(
            'SELECT period, SUM(inbound) AS inbound, SUM(outservice) AS outservice, SUM(outtemplate) AS outtemplate,
                    SUM(media) AS media
               FROM {' . whatsapp_link_service::USAGE_TABLE . '}
              WHERE period >= :since
           GROUP BY period
           ORDER BY period DESC',
            ['since' => $year * 100 + $month]
        );
        $usage = [];
        foreach ($records as $record) {
            $usage[] = [
                'period' => (int) $record->period,
                'inbound' => (int) $record->inbound,
                'outservice' => (int) $record->outservice,
                'outtemplate' => (int) $record->outtemplate,
                'media' => (int) $record->media,
            ];
        }
        return $usage;
    }

    /**
     * Delete the saved Cloud API data of WhatsApp (the phone number ID, the WABA ID, the access token, the App Secret
     * and the verify token, also when they cannot be decrypted) and turn the channel off. The links and the
     * conversations of the users are kept. The change is logged without any value and triggers settings_updated.
     *
     * @return void
     */
    public static function delete_whatsapp_credentials(): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        foreach (self::WHATSAPP_CREDENTIALS as $name) {
            unset_config($name, 'local_jedomi');
            \local_jedomi\local\secret_store::clear_unreadable($name);
        }
        self::save_logged('whatsapp_enabled', '0');
        \local_jedomi_log('WhatsApp Cloud API data deleted', ['user' => \local_jedomi_log_pseudonym('user', (int) $USER->id)]);
        \local_jedomi\event\settings_updated::create_for_tab('whatsapp')->trigger();
    }

    /**
     * Saved staff writes setting of WhatsApp, whatever the staff tools switch: one of the whatsapp_limits::STAFF_WRITES_*
     * constants, none for an unknown value.
     *
     * @return string
     */
    private static function whatsapp_staff_writes(): string {
        $writes = (string) get_config('local_jedomi', 'whatsapp_staff_writes');
        $known = [whatsapp_limits::STAFF_WRITES_NONCRITICAL, whatsapp_limits::STAFF_WRITES_ALL];
        return in_array($writes, $known, true) ? $writes : whatsapp_limits::STAFF_WRITES_NONE;
    }

    /**
     * Values of the WhatsApp form for the given settings, without any secret.
     *
     * @param array $settings Settings from get_whatsapp_settings().
     * @param array $roles Roles the form is built with, from get_roles().
     * @return array<string, mixed>
     */
    public static function whatsapp_form_defaults(array $settings, array $roles): array {
        $defaults = [];
        $fields = [
            'phone_number_id', 'waba_id', 'graph_api_version', 'processing_mode', 'display_number', 'escalation_contact',
            'template_grade_posted', 'template_reply_ready', 'template_language', 'monthly_cap', 'optout_error_codes',
            'rate_limit', 'cooldown', 'max_turns', 'gateway_timeout', 'staff_writes', 'staff_link_expiry',
        ];
        foreach ($fields as $name) {
            $defaults['whatsapp_' . $name] = $settings[$name];
        }
        $defaults['whatsapp_staff_tools'] = (int) $settings['staff_tools'];
        $defaults['whatsapp_require_pin'] = (int) $settings['require_pin'];
        foreach ($roles as $role) {
            $defaults['whatsapp_role_visible_' . $role['id']] = (int) !in_array($role['id'], $settings['hidden_role_ids'], true);
        }
        return $defaults;
    }

    /**
     * Save the settings of the WhatsApp channel and log the change (without the values).
     *
     * A secret left empty keeps the saved one; the saved Cloud API data is deleted with delete_whatsapp_credentials().
     * Without an enabled key, as the form sends them, the state of the switch is kept. The channel stays on only when
     * every credential is saved, so a caller cannot turn on a channel that would fail every message.
     *
     * @param array $settings Settings from whatsapp_settings_form::settings().
     * @param int[] $visibleroleids Roles that can use the channel; every other role is hidden.
     * @return bool Whether the channel is on after saving.
     * @throws \moodle_exception config_value_invalid_msg for a value the form would have rejected.
     */
    public static function save_whatsapp_settings(array $settings, array $visibleroleids): bool {
        whatsapp_manager::set_phone_number_id((string) $settings['phone_number_id']);
        whatsapp_manager::set_waba_id((string) $settings['waba_id']);
        $secretsetters = ['access_token' => 'set_access_token', 'app_secret' => 'set_app_secret',
            'verify_token' => 'set_verify_token'];
        foreach ($secretsetters as $name => $setter) {
            $secret = trim((string) ($settings[$name] ?? ''));
            if ($secret !== '') {
                whatsapp_manager::$setter($secret);
            }
        }
        whatsapp_manager::set_graph_api_version((string) $settings['graph_api_version']);
        whatsapp_manager::set_processing_mode((string) $settings['processing_mode']);
        whatsapp_manager::set_display_number((string) $settings['display_number']);
        whatsapp_manager::set_escalation_contact((string) $settings['escalation_contact']);
        whatsapp_manager::set_template_name(whatsapp_templates::GRADE_POSTED, (string) $settings['template_grade_posted']);
        whatsapp_manager::set_template_name(whatsapp_templates::REPLY_READY, (string) $settings['template_reply_ready']);
        whatsapp_manager::set_template_language((string) $settings['template_language']);
        whatsapp_manager::set_monthly_cap((int) $settings['monthly_cap']);
        whatsapp_manager::set_opt_out_error_codes((string) $settings['optout_error_codes']);
        set_config('whatsapp_rate_limit', (int) $settings['rate_limit'], 'local_jedomi');
        set_config('whatsapp_cooldown', (int) $settings['cooldown'], 'local_jedomi');
        set_config('whatsapp_max_turns', (int) $settings['max_turns'], 'local_jedomi');
        set_config('whatsapp_gateway_timeout', (int) $settings['gateway_timeout'], 'local_jedomi');
        // The staff settings send data of other users to Meta: their changes are logged; a value the form would refuse
        // opens nothing more than the form allows.
        self::save_logged('whatsapp_staff_tools', !empty($settings['staff_tools']) ? '1' : '0');
        $writes = (string) ($settings['staff_writes'] ?? whatsapp_limits::STAFF_WRITES_NONE);
        $writes = in_array($writes, whatsapp_limits::STAFF_WRITES, true) ? $writes : whatsapp_limits::STAFF_WRITES_NONE;
        self::save_logged('whatsapp_staff_writes', $writes);
        $expiry = (int) ($settings['staff_link_expiry'] ?? whatsapp_limits::STAFF_LINK_EXPIRY_DAYS);
        self::save_logged('whatsapp_staff_link_expiry', (string) max(1, min(30, $expiry)));
        self::save_logged('whatsapp_require_pin', !empty($settings['require_pin']) ? '1' : '0');
        self::save_logged('whatsapp_hidden_roles', implode(',', self::hidden_role_ids($visibleroleids)));
        $wanted = array_key_exists('enabled', $settings) ? !empty($settings['enabled']) : whatsapp_manager::is_enabled();
        $enabled = $wanted && whatsapp_manager::is_configured();
        self::save_logged('whatsapp_enabled', $enabled ? '1' : '0');
        \local_jedomi\event\settings_updated::create_for_tab('whatsapp')->trigger();
        return $enabled;
    }

    /**
     * Turn the WhatsApp channel on or off from the switch of the Integrations tab, and log the change.
     *
     * Like the form used to, the channel is turned on only when every Cloud API credential is saved.
     *
     * @param bool $enabled Whether the channel should be on.
     * @return bool Whether the channel is on after saving.
     */
    public static function set_whatsapp_enabled(bool $enabled): bool {
        $enabled = $enabled && whatsapp_manager::is_configured();
        self::save_logged('whatsapp_enabled', $enabled ? '1' : '0');
        \local_jedomi\event\settings_updated::create_for_tab('whatsapp')->trigger();
        return $enabled;
    }

    /**
     * Check the saved WhatsApp settings with one read of the phone number in the Graph API. Only for site administrators.
     *
     * The result carries the HTTP status and the error code of Meta, never the text Meta answered, so it can be shown.
     *
     * @return array{status: string, name: string, httpcode: int, metacode: int} Status ok, not_configured or failed;
     *     name is the verified name of the number when the check succeeded.
     * @throws \required_capability_exception When the user cannot configure the site.
     */
    public static function check_whatsapp_connection(): array {
        require_capability('moodle/site:config', \context_system::instance());
        $result = ['status' => 'failed', 'name' => '', 'httpcode' => 0, 'metacode' => 0];
        if (whatsapp_manager::get_phone_number_id() === '' || whatsapp_manager::get_access_token() === '') {
            return array_merge($result, ['status' => 'not_configured']);
        }
        try {
            $answer = cloud_api_client::instance()->health_check();
        } catch (cloud_api_exception $e) {
            return array_merge($result, ['httpcode' => $e->get_http_code(), 'metacode' => $e->get_meta_code()]);
        } catch (\moodle_exception $e) {
            // Network failures and invalid settings: the detail stays in the log of the client.
            return $result;
        }
        return array_merge($result, ['status' => 'ok', 'name' => (string) ($answer['verified_name'] ?? '')]);
    }

    /**
     * Message and notification type that report a result of check_whatsapp_connection(), safe to show as HTML.
     *
     * @param array $result Result of check_whatsapp_connection().
     * @return array{0: string, 1: string} Message and one of the notification types.
     */
    public static function describe_whatsapp_health(array $result): array {
        switch ($result['status']) {
            case 'ok':
                return [
                    get_string('whatsapp_health_ok', 'local_jedomi', s((string) $result['name'])),
                    \core\output\notification::NOTIFY_SUCCESS,
                ];
            case 'not_configured':
                return [
                    get_string('whatsapp_health_not_configured', 'local_jedomi'),
                    \core\output\notification::NOTIFY_WARNING,
                ];
            default:
                return [
                    get_string('whatsapp_health_failed', 'local_jedomi', [
                        'http' => (int) $result['httpcode'],
                        'code' => (int) $result['metacode'],
                    ]),
                    \core\output\notification::NOTIFY_ERROR,
                ];
        }
    }

    /**
     * Settings of the Personalization tab, normalised; the welcome message is the default one while none is set.
     *
     * @return array{avatar: string, position: array{corner: string, x: int, y: int, side: string},
     *     assistant_name: string, welcome_message: string, custom_prompt: string}
     */
    public static function get_personalization_settings(): array {
        return [
            'avatar' => personalization::avatar(),
            'position' => personalization::position(),
            'assistant_name' => personalization::assistant_name(),
            'welcome_message' => personalization::welcome_template(),
            'custom_prompt' => personalization::custom_prompt(),
        ];
    }

    /**
     * Save the settings of the Personalization tab, normalised, and log the change (without the values).
     *
     * A welcome message equal to the default one of the current language is stored empty, so every user keeps getting
     * the default message in their own language.
     *
     * @param string $avatar One of {@see personalization::AVATARS}; anything else is stored as the Jedomi icon.
     * @param array $position Corner, x, y and side of the button; see {@see personalization::normalise_position()}.
     * @param string $assistantname Name of the assistant; empty for Jedomi.
     * @param string $welcomemessage Welcome message with placeholders; empty for the default one.
     * @param string $customprompt Site instructions for the AI, capped at {@see personalization::CUSTOM_PROMPT_MAX}.
     * @param int|null $avatardraftid Draft area of the custom avatar field; null leaves the custom avatar unchanged.
     * @return void
     */
    public static function save_personalization_settings(
        string $avatar,
        array $position,
        string $assistantname,
        string $welcomemessage,
        string $customprompt,
        ?int $avatardraftid = null
    ): void {
        set_config('avatar', personalization::clean_avatar($avatar), 'local_jedomi');
        set_config('avatar_position', json_encode(personalization::normalise_position($position)), 'local_jedomi');
        set_config('assistant_name', personalization::clean_name($assistantname), 'local_jedomi');

        $welcome = self::normalise_newlines(trim(clean_param($welcomemessage, PARAM_NOTAGS)));
        $welcome = \core_text::substr($welcome, 0, personalization::WELCOME_MAX);
        if ($welcome === self::normalise_newlines(personalization::default_welcome())) {
            $welcome = '';
        }
        set_config('welcome_message', $welcome, 'local_jedomi');
        set_config('custom_prompt', personalization::clean_custom_prompt($customprompt), 'local_jedomi');

        if ($avatardraftid !== null) {
            file_save_draft_area_files(
                $avatardraftid,
                \context_system::instance()->id,
                'local_jedomi',
                personalization::FILEAREA,
                0,
                self::custom_avatar_options()
            );
        }
        \local_jedomi\event\settings_updated::create_for_tab('personalization')->trigger();
    }

    /**
     * Options of the custom avatar file area: one web image of up to 512 KB.
     *
     * @return array{subdirs: int, maxfiles: int, maxbytes: int, accepted_types: string[]}
     */
    public static function custom_avatar_options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => personalization::AVATAR_MAXBYTES,
            'accepted_types' => ['web_image'],
        ];
    }

    /**
     * Text with Unix line ends.
     *
     * @param string $text Text with any line ends.
     * @return string
     */
    private static function normalise_newlines(string $text): string {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * Role key for the web service allowlist, falling back to "admin" for an unknown key.
     *
     * @param string $role Requested role key.
     * @return string One of {@see self::WS_ROLES}.
     */
    public static function normalise_ws_role(string $role): string {
        return in_array($role, self::WS_ROLES, true) ? $role : 'admin';
    }

    /**
     * Save the web service allowlist of a role.
     *
     * Without $shown the list is replaced. With $shown (the functions the administrator saw, on the
     * visible page or filter) only those change: the functions allowed elsewhere are kept. While the
     * administrator has no saved list, every function counts as allowed.
     *
     * @param string $role One of {@see self::WS_ROLES}.
     * @param string[] $wsnames Web service function names selected (the role may call them).
     * @param string[]|null $shown Function names the selection was made on; null to replace the whole list.
     * @return void
     */
    public static function save_ws_allowlist(string $role, array $wsnames, ?array $shown = null): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        $role = self::normalise_ws_role($role);
        if ($shown !== null) {
            $current = \local_jedomi_role_has_full_ws_access($role)
                ? $DB->get_fieldset_select('external_functions', 'name', '1 = 1')
                : \local_jedomi_get_role_allowlist($role);
            $wsnames = array_merge(array_diff($current, $shown), $wsnames);
        }
        set_config('ws_allowlist_' . $role, json_encode(array_values(array_unique($wsnames))), 'local_jedomi');
        \local_jedomi\event\settings_updated::create_for_tab('apis')->trigger();
    }

    /**
     * Components that declare web service functions, for the component filter.
     *
     * @return string[]
     */
    public static function get_ws_components(): array {
        global $DB;
        return array_values($DB->get_fieldset_sql('SELECT DISTINCT component FROM {external_functions} ORDER BY component'));
    }

    /**
     * One page of the web service table of a role, with the type counts of the filtered functions.
     *
     * @param string $role Role key; an unknown key is treated as "admin".
     * @param string $search Text the function name must contain; empty for any.
     * @param string $component Component the function must belong to; empty for any.
     * @param string $type One of {@see self::WS_TYPES}; anything else is treated as "all".
     * @param int $page Page number, starting at 1; capped to the last page.
     * @param int $perpage Rows per page, between 10 and 200.
     * @return array{rows: array<int, array{name: string, description: string, component: string, iswrite: bool,
     *     checked: bool}>, total: int, pages: int, page: int, count_all: int, count_read: int, count_write: int}
     */
    public static function get_ws_table(
        string $role,
        string $search,
        string $component,
        string $type,
        int $page,
        int $perpage
    ): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');

        $role = self::normalise_ws_role($role);
        $type = in_array($type, self::WS_TYPES, true) ? $type : 'all';
        $perpage = max(10, min(200, $perpage));

        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = $DB->sql_like('ef.name', ':search', false, false);
            $params['search'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        if ($component !== '') {
            $where[] = 'ef.component = :component';
            $params['component'] = $component;
        }
        $wheresql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $functions = $DB->get_records_sql(
            "SELECT ef.name, ef.component
               FROM {external_functions} ef
               $wheresql
           ORDER BY ef.component, ef.name",
            $params
        );

        // The type and the description are declared in the db/services.php of each component, so the type is
        // filtered here and not in SQL. Every function is either read or write.
        $declarations = self::ws_declarations(array_unique(array_column($functions, 'component')));
        $filtered = [];
        $countread = 0;
        $countwrite = 0;
        foreach ($functions as $function) {
            $declared = $declarations[$function->name] ?? [];
            $access = self::ws_access((string) $function->name, (string) ($declared['type'] ?? ''));
            if ($access === 'Escritura') {
                $countwrite++;
            } else {
                $countread++;
            }
            if ($type === 'all' || $access === $type) {
                $filtered[] = ['name' => (string) $function->name, 'component' => (string) $function->component,
                    'iswrite' => $access === 'Escritura', 'description' => (string) ($declared['description'] ?? '')];
            }
        }

        $total = count($filtered);
        $pages = max(1, (int) ceil($total / $perpage));
        $page = min(max(1, $page), $pages);

        $allowlist = \local_jedomi_get_role_allowlist($role);
        // Before the first save the administrator can run every function: the table shows it.
        $fullaccess = \local_jedomi_role_has_full_ws_access($role);
        $rows = [];
        foreach (array_slice($filtered, ($page - 1) * $perpage, $perpage) as $function) {
            $rows[] = [
                'name' => $function['name'],
                'description' => shorten_text($function['description'], 160),
                'component' => $function['component'],
                'iswrite' => $function['iswrite'],
                'checked' => $fullaccess || in_array($function['name'], $allowlist, true),
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'count_all' => count($functions),
            'count_read' => $countread,
            'count_write' => $countwrite,
        ];
    }

    /**
     * Type and description of the web service functions declared by some components.
     *
     * Read from the db/services.php of each component, where Moodle reads them too.
     *
     * @param string[] $components Component names (moodle for core).
     * @return array<string, array{type: string, description: string}> Keyed by function name.
     */
    private static function ws_declarations(array $components): array {
        $declarations = [];
        foreach ($components as $component) {
            $dir = \core_component::get_component_directory((string) $component);
            $file = $dir ? $dir . '/db/services.php' : '';
            if ($file === '' || !is_readable($file)) {
                continue;
            }
            $functions = [];
            include($file);
            foreach ((array) $functions as $name => $definition) {
                $declarations[$name] = [
                    'type' => (string) ($definition['type'] ?? ''),
                    'description' => trim((string) ($definition['description'] ?? '')),
                ];
            }
        }
        return $declarations;
    }

    /**
     * Access type of a web service function: its declared type, or a guess from its name when it declares none.
     *
     * @param string $name Function name.
     * @param string $declared Type declared in db/services.php ("read" or "write"), or empty.
     * @return string "Lectura" or "Escritura", see {@see self::WS_TYPES}.
     */
    public static function ws_access(string $name, string $declared): string {
        if ($declared === 'write') {
            return 'Escritura';
        }
        if ($declared === 'read') {
            return 'Lectura';
        }
        return \local_jedomi_classify_ws_access($name) === 'Escritura' ? 'Escritura' : 'Lectura';
    }

    /**
     * Parse a comma separated list of ids, dropping empty and non numeric values.
     *
     * @param string $list Comma separated ids.
     * @return int[]
     */
    private static function parse_ids(string $list): array {
        return array_values(array_filter(array_map('intval', explode(',', $list))));
    }

    /**
     * Ids of the roles that are not in the given visible list.
     *
     * @param int[] $visibleroleids Visible role ids.
     * @return int[]
     */
    private static function hidden_role_ids(array $visibleroleids): array {
        $visible = array_map('intval', $visibleroleids);
        $hidden = [];
        foreach (self::get_roles() as $role) {
            if (!in_array($role['id'], $visible, true)) {
                $hidden[] = $role['id'];
            }
        }
        return $hidden;
    }
}
