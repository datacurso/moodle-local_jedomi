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

use local_jedomi\proxy\handler;

/**
 * Actions of the web chat that change data and wait for the user's confirmation.
 *
 * Jedomi, not the model, decides which tool needs confirmation: the action is stored here
 * with its arguments, the browser only gets its id and a description, and the action runs
 * when its owner confirms it within {@see EXPIRY} seconds, with the role the user has then.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_action_service {
    /** @var string Table name. */
    public const TABLE = 'local_jedomi_pending_actions';

    /** @var int Longest result of a confirmed action kept for the model, in characters. */
    public const MAX_RESULT = 1000;

    /** @var int Most actions of one answer held in one batch and confirmed together. */
    public const MAX_BATCH = 25;

    /** @var int Seconds an action can wait for confirmation. */
    public const EXPIRY = 900;

    /** @var int Seconds an action held by a scheduled agent waits for its creator, who is told by a notification. */
    public const AGENT_EXPIRY = 7 * DAYSECS;

    /** @var string[] Tool names the models use for the same tool, and the name Jedomi uses. */
    private const TOOL_ALIASES = [
        'create_agents' => 'create_agent',
        'delete_agents' => 'delete_agent',
        'list_agent' => 'list_agents',
        'call_webservice' => 'ws_execute',
    ];

    /** @var string Severity: the user must type the confirmation keyword. */
    public const SEVERITY_CRITICAL = 'critical';

    /** @var string Severity: changes site data or configuration. */
    public const SEVERITY_HIGH = 'high';

    /** @var string Severity: creates something or contacts users. */
    public const SEVERITY_MEDIUM = 'medium';

    /** @var string Status: the action ran. */
    public const STATUS_EXECUTED = 'executed';

    /** @var string Status: the user cancelled the action. */
    public const STATUS_CANCELLED = 'cancelled';

    /** @var string Status: the action ran but did not succeed, or was not allowed. */
    public const STATUS_FAILED = 'failed';

    /**
     * @var int Characters of the data (or of the message of send_messages) shown in the web card. Every argument is shown
     *     whole (JEDOMI-SEC-013); only data longer than this is cut, and then the card says so and cannot be confirmed.
     */
    public const DETAILS_LENGTH = 20000;

    /** @var int Characters of the data shown in a Telegram card, which must fit in one Telegram message (4096). */
    public const TELEGRAM_DETAILS_LENGTH = 3000;

    /** @var string[] Words in a web service function name that mark it as destructive. */
    private const DESTRUCTIVE_WORDS = ['delete', 'remove', 'unenrol'];

    /**
     * @var string[] Web service functions that change the state of the site at plugin, role or account level: always
     *     critical, so they need the confirmation keyword.
     */
    private const CRITICAL_FUNCTIONS = ['core_admin_set_plugin_state', 'core_role_assign_roles', 'core_role_unassign_roles',
        'core_user_create_users', 'core_user_update_users', 'core_user_delete_users', 'core_auth_set_plugin_state',
        'core_enrol_set_plugin_state'];

    /**
     * @var string[] Parts of a web service function name that mark a change of site configuration or plugin state:
     *     always critical.
     */
    private const CRITICAL_PARTS = ['set_plugin', 'set_config', 'enable_plugin', 'disable_plugin', 'plugin_state'];

    /**
     * @var string[] Words of a web service function name, after its component, that mark it as a write even when it is
     *     declared as reading (SEC-JD-039): a function wrongly declared as reading still needs confirmation.
     */
    private const WRITE_WORDS = ['add', 'archive', 'assign', 'change', 'create', 'delete', 'duplicate', 'edit', 'enrol',
        'import', 'insert', 'lock', 'mark', 'move', 'purge', 'remove', 'replace', 'reset', 'restore', 'revert', 'save',
        'send', 'set', 'submit', 'toggle', 'unassign', 'unblock', 'unenrol', 'unlock', 'update', 'upload', 'write'];

    /**
     * @var string[] Words of a web service function name, after its component, that mark a function declared as reading
     *     but changing state (JEDOMI404-SEC-011): it starts something for the user (tool_usertours_fetch_and_start_tour)
     *     or triggers an event. Besides these words, a name that starts with "view" (core_blog_view_entries,
     *     mod_lti_view_lti) or has the word "viewed" without starting with "get" (core_competency_competency_viewed) logs a
     *     view and may mark an activity as complete, so it is held too; a calendar view
     *     (core_calendar_get_calendar_monthly_view) or a check (core_reportbuilder_can_view_system_report) is not. The
     *     words "mark" and "set" are in WRITE_WORDS. core_message_get_messages is not held: in Moodle 4.4 its "read"
     *     argument only chooses which messages are returned, it marks nothing as read.
     */
    private const STATE_WORDS = ['start', 'trigger'];

    /**
     * Severity of a tool call, or null when it runs without confirmation.
     *
     * @param string $tool Tool name as the model called it.
     * @param array $args Tool arguments.
     * @return string|null One of the SEVERITY_* constants, or null for reading tools.
     */
    public static function severity(string $tool, array $args): ?string {
        [$tool, $args] = self::normalise($tool, $args);
        switch ($tool) {
            case 'delete_agent':
            case 'delete_agents':
                return self::SEVERITY_CRITICAL;
            case 'admin_execute':
                return self::SEVERITY_HIGH;
            case 'create_agent':
            case 'create_agents':
            case 'send_messages':
                return self::SEVERITY_MEDIUM;
            case 'ws_execute':
                return self::ws_severity((string) ($args['wsname'] ?? $args['ws_name'] ?? ''));
            default:
                return null;
        }
    }

    /**
     * Canonical name and arguments of a tool call: plural or alternative names become the tool name Jedomi uses
     * (call_webservice is ws_execute), and the web service function, sent as "function", "ws_name" or "wsname", is
     * always in "wsname". Every check (offered tools, severity, approval, scope) works on this form.
     *
     * @param string $tool Tool name as the model called it.
     * @param array $args Tool arguments.
     * @return array Tool name and arguments, in that order.
     */
    public static function normalise(string $tool, array $args): array {
        $tool = self::TOOL_ALIASES[$tool] ?? $tool;
        if ($tool === 'ws_execute') {
            $wsname = $args['wsname'] ?? $args['ws_name'] ?? $args['function'] ?? '';
            unset($args['wsname'], $args['ws_name'], $args['function']);
            $args['wsname'] = is_string($wsname) ? trim($wsname) : '';
        }
        return [$tool, $args];
    }

    /**
     * Severity of a web service function: only functions declared as 'read' whose name has no write word run without
     * confirmation.
     *
     * Moodle sets the type only when db/services.php declares it, so a function with a missing or
     * unexpected type is treated as writing. A function declared as reading whose name, after its component, has a write
     * word (see WRITE_WORDS, whole words only) is treated as writing too (SEC-JD-039).
     *
     * @param string $wsname Web service function name.
     * @return string|null
     */
    private static function ws_severity(string $wsname): ?string {
        try {
            $info = \core_external\external_api::external_function_info($wsname, IGNORE_MISSING);
        } catch (\Throwable $e) {
            // The function is declared but cannot be described: be safe and ask.
            return self::SEVERITY_HIGH;
        }
        if (!$info) {
            // An unknown function fails in ws_execute anyway.
            return null;
        }
        if (($info->type ?? '') === 'read' && !self::has_write_word($wsname, (string) ($info->component ?? ''))) {
            return null;
        }
        if (self::is_critical_function($wsname)) {
            return self::SEVERITY_CRITICAL;
        }
        foreach (self::DESTRUCTIVE_WORDS as $word) {
            if (stripos($wsname, $word) !== false) {
                return self::SEVERITY_CRITICAL;
            }
        }
        return self::SEVERITY_HIGH;
    }

    /**
     * Whether a web service function changes the site at plugin, configuration, role or account level (see
     * CRITICAL_FUNCTIONS and CRITICAL_PARTS).
     *
     * @param string $wsname Function name.
     * @return bool
     */
    private static function is_critical_function(string $wsname): bool {
        $name = strtolower($wsname);
        if (in_array($name, self::CRITICAL_FUNCTIONS, true)) {
            return true;
        }
        foreach (self::CRITICAL_PARTS as $part) {
            if (strpos($name, $part) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the name of a web service function, without its component, has a write word as a whole word: "add" in
     * mod_forum_can_add_discussion, but not "updates" in core_course_get_updates_since; or marks a function that changes
     * state although it is declared as reading (see STATE_WORDS).
     *
     * @param string $wsname Function name.
     * @param string $component Its component ("moodle" for the core functions).
     * @return bool
     */
    private static function has_write_word(string $wsname, string $component): bool {
        $name = \core_text::strtolower($wsname);
        if ($component !== '' && str_starts_with($name, $component . '_')) {
            $name = substr($name, strlen($component) + 1);
        } else if (preg_match('/^core_[a-z0-9]+_(.*)$/', $name, $match)) {
            $name = $match[1];
        }
        $words = explode('_', $name);
        if (!empty(array_intersect($words, self::WRITE_WORDS)) || !empty(array_intersect($words, self::STATE_WORDS))) {
            return true;
        }
        // A function that logs a view (see STATE_WORDS).
        return $words[0] === 'view' || (in_array('viewed', $words, true) && $words[0] !== 'get');
    }

    /**
     * Hold a tool call that needs confirmation.
     *
     * The action is stored in its canonical form (see normalise()), so it runs through the same tool when it is
     * confirmed. A scheduled agent never holds the same action twice for the same user (REL-002): the action it already
     * holds is returned instead.
     *
     * @param int $userid User who must confirm it.
     * @param string $tool Tool name.
     * @param array $args Tool arguments.
     * @param int $agentid Scheduled agent that proposed it (its creator confirms it in the web chat); 0 for the chat.
     * @param int $courseid Course the role of the user was computed in when it was held (the signed page course);
     *                      0 outside a course. Kept server side: the confirmation computes the role in it again.
     * @param string $batchid Batch of the actions held from the same answer, confirmed together; empty for an action
     *                      held alone.
     * @return array|null Data for the confirmation card (id, batchid, tool, severity, description, details, and
     *                    count and preview for send_messages), or null when the tool needs no confirmation.
     */
    public static function hold(
        int $userid,
        string $tool,
        array $args,
        int $agentid = 0,
        int $courseid = 0,
        string $batchid = ''
    ): ?array {
        global $DB;

        [$tool, $args] = self::normalise($tool, $args);
        $severity = self::severity($tool, $args);
        if ($severity === null) {
            return null;
        }

        $argsjson = json_encode($args, JSON_UNESCAPED_UNICODE);
        $id = $agentid > 0 ? self::held_by_agent($userid, $agentid, $tool, $args) : 0;
        if ($id === 0) {
            $id = (int) $DB->insert_record(self::TABLE, (object) [
                'userid' => $userid,
                'agentid' => $agentid,
                'courseid' => $courseid > SITEID ? $courseid : 0,
                'tool' => \core_text::substr($tool, 0, 64),
                'argsjson' => $argsjson,
                'severity' => $severity,
                'timecreated' => time(),
                'batchid' => $batchid === '' ? null : $batchid,
            ]);
        } else {
            // The action an agent already holds keeps its own batch.
            $batchid = (string) $DB->get_field(self::TABLE, 'batchid', ['id' => $id]);
        }

        return ['id' => $id, 'batchid' => $batchid] + self::card($userid, $tool, $args, $severity);
    }

    /**
     * Id of the same action, still valid, that an agent already holds for a user, or 0 (REL-002).
     *
     * @param int $userid User who must confirm it.
     * @param int $agentid Agent that holds it.
     * @param string $tool Canonical tool name.
     * @param array $args Canonical arguments.
     * @return int
     */
    private static function held_by_agent(int $userid, int $agentid, string $tool, array $args): int {
        global $DB;
        $fingerprint = self::fingerprint($tool, $args);
        $records = $DB->get_records(self::TABLE, ['userid' => $userid, 'agentid' => $agentid, 'tool' => $tool], 'id ASC');
        foreach ($records as $record) {
            $stored = json_decode((string) $record->argsjson, true);
            if (!self::is_expired($record) && is_array($stored) && self::fingerprint($tool, $stored) === $fingerprint) {
                return (int) $record->id;
            }
        }
        return 0;
    }

    /**
     * Fingerprint of an action: its tool and its arguments with the keys of their objects sorted, the parameters of a
     * web service or administration operation decoded when they come as JSON.
     *
     * @param string $tool Canonical tool name.
     * @param array $args Canonical arguments.
     * @return string
     */
    private static function fingerprint(string $tool, array $args): string {
        if (isset($args['params']) && is_string($args['params'])) {
            $decoded = json_decode($args['params'], true);
            $args['params'] = is_array($decoded) ? $decoded : $args['params'];
        }
        $sorted = static function ($value) use (&$sorted) {
            if (!is_array($value)) {
                return $value;
            }
            if (!array_is_list($value)) {
                ksort($value);
            }
            return array_map($sorted, $value);
        };
        return hash('sha256', $tool . '|' . json_encode($sorted($args), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Data of the confirmation card of an action, in readable language: what it does, all its data as "field: value"
     * lines and, for send_messages, the recipients that will really get the message and the message.
     *
     * Every argument is shown whole (JEDOMI-SEC-013). Only data longer than the limit is cut; then truncated is true and
     * the action can only be cancelled.
     *
     * @param int $userid User who would run the action.
     * @param string $tool Tool name.
     * @param array $args Tool arguments.
     * @param string $severity One of the SEVERITY_* constants.
     * @param int $limit Characters of the data shown: DETAILS_LENGTH (web) or TELEGRAM_DETAILS_LENGTH.
     * @return array Keys tool, severity, description, details and truncated, plus count and preview for send_messages.
     */
    public static function card(
        int $userid,
        string $tool,
        array $args,
        string $severity,
        int $limit = self::DETAILS_LENGTH
    ): array {
        $details = self::readable_details($tool, $args);
        $card = [
            'tool' => $tool,
            'severity' => $severity,
            'description' => self::describe($userid, $tool, $args),
            'details' => \core_text::substr($details, 0, $limit),
            'truncated' => \core_text::strlen($details) > $limit,
        ];
        if ($tool === 'send_messages') {
            $message = trim((string) ($args['message'] ?? ''));
            $card['count'] = count(message_service::contactable($userid, $args['user_ids'] ?? []));
            $card['preview'] = \core_text::substr($message, 0, $limit);
            $card['details'] = '';
            $card['truncated'] = \core_text::strlen($message) > $limit;
        }
        return $card;
    }

    /**
     * Cards of the actions a user still has to confirm in the web chat, oldest first, so the panel shows them again
     * after a page reload. Expired actions are left out. Each card keeps its batch, so the panel shows the actions held
     * from the same answer together again.
     *
     * @param int $userid User id.
     * @return array[] Cards as hold() returns them.
     */
    public static function cards_for_user(int $userid): array {
        global $DB;
        $records = array_filter(self::get_for_user($userid), static fn(\stdClass $record): bool => !self::is_expired($record));
        $agentids = array_unique(array_filter(array_map(static fn(\stdClass $record): int => (int) $record->agentid, $records)));
        // The names of the agents are read in one query, not one per action (RES-004).
        $names = empty($agentids) ? [] : $DB->get_records_list('local_jedomi_agents', 'id', $agentids, '', 'id, name');
        $cards = [];
        foreach ($records as $record) {
            $agentid = (int) $record->agentid;
            if ($agentid > 0 && !isset($names[$agentid])) {
                // The agent was deleted: its writes can no longer be approved (the cleanup removes them).
                continue;
            }
            $args = json_decode((string) $record->argsjson, true);
            $card = ['id' => (int) $record->id, 'batchid' => (string) ($record->batchid ?? '')]
                + self::card($userid, (string) $record->tool, is_array($args) ? $args : [], (string) $record->severity);
            if ($agentid > 0) {
                // The creator is told which of their agents proposed the action.
                $name = trim((string) $names[$agentid]->name);
                $card['description'] = get_string('pending_from_agent', 'local_jedomi', [
                    'agent' => $name !== '' ? $name : '#' . $agentid,
                    'description' => $card['description'],
                ]);
            }
            $cards[] = $card;
        }
        return $cards;
    }

    /**
     * Whether a held action can no longer be confirmed: actions of the chat wait EXPIRY seconds, actions held by a
     * scheduled agent wait AGENT_EXPIRY seconds.
     *
     * @param \stdClass $record Pending action record.
     * @return bool
     */
    public static function is_expired(\stdClass $record): bool {
        $expiry = empty($record->agentid) ? self::EXPIRY : self::AGENT_EXPIRY;
        return (int) $record->timecreated < time() - $expiry;
    }

    /**
     * Data of an action as readable "field: value" lines: the parameters of a web service or administration
     * operation, or the arguments of the other tools, without JSON. Lists are numbered; every value is shown whole
     * (JEDOMI-SEC-013), card() cuts the text only when it is longer than its limit.
     *
     * @param string $tool Tool name.
     * @param array $args Tool arguments.
     * @return string Lines separated by new lines; empty when there is nothing to show.
     */
    public static function readable_details(string $tool, array $args): string {
        $values = $args;
        if ($tool === 'ws_execute' || $tool === 'admin_execute') {
            // The function or operation name is already in the description: only its parameters are listed.
            $params = $args['params'] ?? [];
            if (is_string($params)) {
                $decoded = json_decode($params, true);
                $params = is_array($decoded) ? $decoded : ($params === '' ? [] : ['params' => $params]);
            }
            $values = is_array($params) ? $params : [];
        }
        $lines = [];
        self::detail_lines($values, '', $lines);
        return implode("\n", $lines);
    }

    /**
     * Add the "field: value" lines of a value to a list, walking into nested lists and objects.
     *
     * @param mixed $value Value to describe.
     * @param string $label Label of the value; empty at the top level.
     * @param string[] $lines Lines collected so far.
     * @return void
     */
    private static function detail_lines($value, string $label, array &$lines): void {
        if (is_array($value)) {
            $islist = array_is_list($value);
            foreach ($value as $key => $item) {
                $name = $islist ? '#' . ((int) $key + 1) : ucfirst(str_replace('_', ' ', (string) $key));
                self::detail_lines($item, $label === '' ? $name : $label . ' › ' . $name, $lines);
            }
            return;
        }
        if (is_bool($value)) {
            $text = get_string($value ? 'yes' : 'no');
        } else if ($value === null) {
            $text = '-';
        } else {
            $text = trim((string) $value);
        }
        $lines[] = $label === '' ? $text : $label . ': ' . $text;
    }

    /**
     * Short description of a held action, in the user's language.
     *
     * @param int $userid User who would run the action.
     * @param string $tool Tool name.
     * @param array $args Tool arguments.
     * @return string
     */
    private static function describe(int $userid, string $tool, array $args): string {
        switch ($tool) {
            case 'delete_agent':
            case 'delete_agents':
                return get_string('pending_desc_delete_agent', 'local_jedomi', (int) ($args['id'] ?? 0));
            case 'create_agent':
            case 'create_agents':
                $label = trim((string) ($args['name'] ?? '')) ?: trim((string) ($args['prompt'] ?? ''));
                return get_string('pending_desc_create_agent', 'local_jedomi', shorten_text($label, 80));
            case 'admin_execute':
                return get_string('pending_desc_admin_execute', 'local_jedomi', (string) ($args['name'] ?? ''));
            case 'send_messages':
                return get_string(
                    'pending_desc_send_messages',
                    'local_jedomi',
                    count(message_service::contactable($userid, $args['user_ids'] ?? []))
                );
            default:
                return get_string(
                    'pending_desc_ws_execute',
                    'local_jedomi',
                    (string) ($args['wsname'] ?? $args['ws_name'] ?? $tool)
                );
        }
    }

    /**
     * Confirm or cancel a held action of a user.
     *
     * The action is removed before it runs, so it can run only once. It runs with the role
     * the user has now: a user who lost the permission gets a "denied" result.
     *
     * A critical action runs only when the confirmation keyword is received; without it the action
     * is rejected and kept, so the user can still confirm it with the keyword.
     *
     * A write held by a scheduled agent is approved only by the creator of the agent (RISK-003): the user it was held for,
     * while the agent still exists and still belongs to them. Nobody approves it on their behalf, whatever their rank;
     * a site administrator may only cancel it. There is no delegation of this approval.
     *
     * An action whose data is too long to be shown whole in the card is never confirmed, only cancelled (JEDOMI-SEC-013).
     *
     * @param int $id Pending action id.
     * @param int $userid User resolving it (must be its owner; a site administrator may also cancel a write held by an
     *     agent).
     * @param bool $confirm True to run it, false to cancel it.
     * @param string $keyword Confirmation keyword typed by the user (critical actions).
     * @return array{status: string, message: string, sent: int, failed: int, result: string}
     * @throws \moodle_exception pending_action_not_found, pending_action_not_creator, pending_action_expired,
     *     pending_action_too_long or confirm_keyword_required.
     */
    public static function resolve(int $id, int $userid, bool $confirm, string $keyword = ''): array {
        // Two confirmations of one action at once (two tabs, a double click) run it only once (JEDOMI404-SEC-006): the
        // action is claimed under a lock and read again inside it, so the second request finds it busy or gone.
        $lock = self::claim('pa_' . $id);
        if ($lock === false) {
            throw new \moodle_exception('pending_action_not_found', 'local_jedomi');
        }
        try {
            return self::resolve_claimed($id, $userid, $confirm, $keyword);
        } finally {
            $lock->release();
        }
    }

    /**
     * Take the lock of one held action without waiting, so only one request resolves it.
     *
     * @param string $resource Lock resource of the action: 'pa_' or 'tpa_' followed by its id.
     * @return \core\lock\lock|false The lock, or false when another request holds it.
     */
    public static function claim(string $resource) {
        return \core\lock\lock_config::get_lock_factory('local_jedomi')->get_lock($resource, 0);
    }

    /**
     * Resolve a held action once its lock is held: see resolve().
     *
     * @param int $id Pending action id.
     * @param int $userid User resolving it.
     * @param bool $confirm True to run it, false to cancel it.
     * @param string $keyword Confirmation keyword typed by the user (critical actions).
     * @return array{status: string, message: string, sent: int, failed: int, result: string}
     * @throws \moodle_exception See resolve().
     */
    private static function resolve_claimed(int $id, int $userid, bool $confirm, string $keyword): array {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $id]);
        $owner = $record && (int) $record->userid === $userid;
        $admincancel = $record && !$confirm && !empty($record->agentid) && is_siteadmin($userid);
        if (!$owner && !$admincancel) {
            throw new \moodle_exception('pending_action_not_found', 'local_jedomi');
        }
        if ($confirm && !empty($record->agentid)) {
            $creatorid = $DB->get_field('local_jedomi_agents', 'userid', ['id' => (int) $record->agentid]);
            if ($creatorid === false || (int) $creatorid !== $userid) {
                // The agent was deleted or now belongs to someone else: its former creator cannot approve its writes.
                throw new \moodle_exception('pending_action_not_creator', 'local_jedomi');
            }
        }

        if (self::is_expired($record)) {
            $DB->delete_records(self::TABLE, ['id' => $record->id]);
            throw new \moodle_exception('pending_action_expired', 'local_jedomi');
        }
        if ($confirm) {
            $stored = json_decode((string) $record->argsjson, true);
            $card = self::card($userid, (string) $record->tool, is_array($stored) ? $stored : [], (string) $record->severity);
            if ($card['truncated']) {
                // The user could not see everything the action does.
                throw new \moodle_exception('pending_action_too_long', 'local_jedomi');
            }
        }
        if ($confirm && $record->severity === self::SEVERITY_CRITICAL && !self::is_confirm_keyword($keyword)) {
            throw new \moodle_exception('confirm_keyword_required', 'local_jedomi');
        }
        $DB->delete_records(self::TABLE, ['id' => $record->id]);
        self::action_event($confirm, (string) $record->tool, 'web', $userid);
        if (!$confirm) {
            return self::result(self::STATUS_CANCELLED, get_string('confirm_cancelled', 'local_jedomi'));
        }

        $args = json_decode($record->argsjson, true);
        // The role is computed again in the course stored when the action was held, never in one sent with the
        // confirmation, so a teacher of that course without an enrolment keeps the role (unit 7b).
        $role = self::role_in_course($userid, (int) ($record->courseid ?? 0));
        try {
            $decoded = json_decode(handler::run_tool($record->tool, is_array($args) ? $args : [], $role), true);
        } catch (\Throwable $e) {
            // The user gets the message of a Moodle exception, or a generic one with a reference of the technical log.
            $decoded = ['error' => 'tool_failed', 'usermessage' => \local_jedomi\local\safe_error::for_user($e, 'resolve_action')];
        }
        return self::summarise($record->tool, is_array($decoded) ? $decoded : ['error' => 'invalid_result']);
    }

    /**
     * Confirm or cancel together the actions a user holds in a batch (the write calls of one answer).
     *
     * Only the user's own actions of that batch are read, at most MAX_BATCH, and each one goes through resolve() in the
     * order it was held, with every check of a single action and its own event. An action that fails or cannot be
     * resolved (expired, too long, no longer allowed) is reported with its reason and does not stop the next ones; no
     * database transaction is left open between them. When one action of the batch is critical, the confirmation
     * keyword is checked once for the whole batch, before anything runs.
     *
     * @param string $batchid Batch id.
     * @param int $userid User resolving the batch (its owner).
     * @param bool $confirm True to run the actions, false to cancel them.
     * @param string $keyword Confirmation keyword typed by the user (batches with a critical action).
     * @return array{results: array[], executed: int, failed: int, cancelled: int} Results keep the id, status, message
     *     and result of each action.
     * @throws \moodle_exception confirm_keyword_required, when a critical action is confirmed without the keyword.
     */
    public static function resolve_batch(string $batchid, int $userid, bool $confirm, string $keyword = ''): array {
        global $DB;

        $records = self::get_batch($userid, $batchid);
        $critical = array_filter($records, static fn(\stdClass $record): bool => $record->severity === self::SEVERITY_CRITICAL);
        if ($confirm && !empty($critical) && !self::is_confirm_keyword($keyword)) {
            throw new \moodle_exception('confirm_keyword_required', 'local_jedomi');
        }

        $outcome = ['results' => [], 'executed' => 0, 'failed' => 0, 'cancelled' => 0];
        $callerstransaction = $DB->is_transaction_started();
        foreach ($records as $record) {
            try {
                $result = self::resolve((int) $record->id, $userid, $confirm, $keyword);
            } catch (\moodle_exception $e) {
                $result = self::result(self::STATUS_FAILED, $e->getMessage());
            } catch (\Throwable $e) {
                $result = self::result(self::STATUS_FAILED, \local_jedomi\local\safe_error::for_user($e, 'resolve_actions'));
            }
            if (!$callerstransaction && $DB->is_transaction_started()) {
                // The next action never runs inside a transaction a failed one left open.
                $DB->force_transaction_rollback();
            }
            $outcome[$result['status']]++;
            $outcome['results'][] = [
                'id' => (int) $record->id,
                'status' => $result['status'],
                'message' => $result['message'],
                'result' => $result['result'],
            ];
        }
        return $outcome;
    }

    /**
     * Jedomi role of a user in the course a held action belongs to, as it was computed when it was held.
     *
     * A course excluded from Jedomi gives no role: the role is then the one outside a course.
     *
     * @param int $userid User.
     * @param int $courseid Course stored with the held action; 0 or the site course outside a course.
     * @return string 'admin', 'manager', 'teacher' or 'student'.
     */
    public static function role_in_course(int $userid, int $courseid): string {
        global $CFG;
        require_once($CFG->dirroot . '/local/jedomi/lib.php');
        if ($courseid > SITEID && !\local_jedomi\course_access::is_course_in_jedomi($courseid)) {
            $courseid = 0;
        }
        return \local_jedomi_user_role($userid, $courseid);
    }

    /**
     * Course of a tool call of Telegram, where there is no page: the courseid of its arguments when the user can access
     * that course and it is in Jedomi, or 0.
     *
     * @param int $userid User.
     * @param array $args Tool arguments.
     * @return int
     */
    public static function course_of_args(int $userid, array $args): int {
        global $DB;
        $courseid = isset($args['courseid']) && is_numeric($args['courseid']) ? (int) $args['courseid'] : 0;
        if (
            $courseid <= SITEID || !$DB->record_exists('course', ['id' => $courseid])
                || !\local_jedomi\course_access::is_course_in_jedomi($courseid)
        ) {
            return 0;
        }
        $context = \context_course::instance($courseid);
        return is_enrolled($context, $userid, '', true) || has_capability('moodle/course:view', $context, $userid)
            || has_capability('moodle/course:manageactivities', $context, $userid) ? $courseid : 0;
    }

    /**
     * Trigger the event of a confirmed or cancelled action; its arguments are never part of the event.
     *
     * @param bool $confirm True when the action was confirmed, false when it was cancelled.
     * @param string $tool Name of the action (tool).
     * @param string $channel Channel of the conversation: web or telegram.
     * @param int $userid User who resolved the action.
     * @return void
     */
    public static function action_event(bool $confirm, string $tool, string $channel, int $userid): void {
        $class = $confirm ? \local_jedomi\event\action_confirmed::class : \local_jedomi\event\action_cancelled::class;
        $class::create([
            'context' => \context_system::instance(),
            'userid' => $userid,
            'other' => ['action' => $tool, 'channel' => $channel],
        ])->trigger();
    }

    /**
     * Whether a typed text is the confirmation keyword of critical actions (the confirm button label, in capitals).
     *
     * @param string $keyword Text typed by the user.
     * @return bool
     */
    public static function is_confirm_keyword(string $keyword): bool {
        $expected = \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));
        return $expected !== '' && \core_text::strtoupper(trim($keyword)) === $expected;
    }

    /**
     * Short result of a tool run for the user; internal errors are never shown.
     *
     * A failure gives the reason the tool put in "usermessage" (the language string of a Moodle exception, see
     * safe_error::user_message()), or a generic message; a refused permission always gives its own message.
     *
     * @param string $tool Tool name.
     * @param array $decoded Decoded tool result.
     * @return array{status: string, message: string, sent: int, failed: int, result: string}
     */
    public static function summarise(string $tool, array $decoded): array {
        if (isset($decoded['error'])) {
            if (is_string($decoded['error']) && str_starts_with($decoded['error'], 'permission_denied')) {
                return self::result(self::STATUS_FAILED, get_string('pending_action_denied', 'local_jedomi'));
            }
            $reason = is_string($decoded['usermessage'] ?? null) ? trim($decoded['usermessage']) : '';
            return self::result(self::STATUS_FAILED, $reason === ''
                ? get_string('pending_action_failed', 'local_jedomi')
                : get_string('pending_action_failed_reason', 'local_jedomi', $reason));
        }
        if ($tool !== 'send_messages') {
            return self::result(
                self::STATUS_EXECUTED,
                get_string('confirm_done', 'local_jedomi'),
                0,
                0,
                self::result_text($tool, $decoded)
            );
        }

        $sent = (int) ($decoded['sent'] ?? 0);
        $failed = (int) ($decoded['failed'] ?? 0);
        if ($sent === 0) {
            return self::result(self::STATUS_FAILED, get_string('no_messages_sent', 'local_jedomi'), 0, $failed);
        }
        $message = str_replace('{sent}', (string) $sent, get_string('messages_sent', 'local_jedomi'));
        if ($failed > 0) {
            $message .= ' ' . str_replace('{failed}', (string) $failed, get_string('messages_sent_fail', 'local_jedomi'));
        }
        return self::result(self::STATUS_EXECUTED, $message, $sent, $failed);
    }

    /**
     * Short text of what a confirmed web service call returned (such as the ids and short names of the courses it
     * created), so the chat can tell the model what was done; an empty string for any other tool or a failure.
     *
     * The text is plain JSON cut to MAX_RESULT characters, without anything that could pass as a marker of untrusted
     * data. It is kept in the history of the conversation, which is anonymised like any message before it reaches the
     * model.
     *
     * @param string $tool Tool name.
     * @param array $decoded Decoded tool result.
     * @return string
     */
    public static function result_text(string $tool, array $decoded): string {
        if ($tool !== 'ws_execute' || isset($decoded['error']) || !array_key_exists('result', $decoded)) {
            return '';
        }
        $value = $decoded['result'];
        if (is_string($value)) {
            // ws_execute returns the result of the function encoded once more.
            $inner = json_decode($value, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $inner : $value;
        }
        $text = is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $text = trim((string) preg_replace('/<<<\s*(END_)?UNTRUSTED_DATA[^>\n]*(>>>)?/i', '', $text));
        if ($text === '' || $text === 'null') {
            return '';
        }
        if (\core_text::strlen($text) > self::MAX_RESULT) {
            $text = \core_text::substr($text, 0, self::MAX_RESULT) . '...';
        }
        return get_string('pending_action_result', 'local_jedomi', $text);
    }

    /**
     * Build a result.
     *
     * @param string $status One of the STATUS_* constants.
     * @param string $message Message for the user.
     * @param int $sent Messages sent (send_messages only).
     * @param int $failed Messages not sent (send_messages only).
     * @param string $result What a confirmed web service call returned, for the model (see result_text()).
     * @return array{status: string, message: string, sent: int, failed: int, result: string}
     */
    private static function result(string $status, string $message, int $sent = 0, int $failed = 0, string $result = ''): array {
        return ['status' => $status, 'message' => $message, 'sent' => $sent, 'failed' => $failed, 'result' => $result];
    }

    /**
     * Remove actions that were not resolved in time, and the writes held by agents that no longer exist (REL-002).
     *
     * @return int Number of actions removed.
     */
    public static function purge_expired(): int {
        global $DB;
        $where = '(agentid = 0 AND timecreated < :cutoff) OR (agentid > 0 AND timecreated < :agentcutoff)'
            . ' OR (agentid > 0 AND NOT EXISTS (SELECT 1 FROM {local_jedomi_agents} a WHERE a.id = agentid))';
        $params = ['cutoff' => time() - self::EXPIRY, 'agentcutoff' => time() - self::AGENT_EXPIRY];
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $count;
    }

    /**
     * Whether a user has held actions.
     *
     * @param int $userid User id.
     * @return bool
     */
    public static function user_has_actions(int $userid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['userid' => $userid]);
    }

    /**
     * Held actions of a user, oldest first.
     *
     * @param int $userid User id.
     * @return \stdClass[]
     */
    public static function get_for_user(int $userid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated ASC, id ASC'));
    }

    /**
     * Held actions of a batch of a user, in the order they were held, at most MAX_BATCH. The actions of other users and
     * of other batches are never returned.
     *
     * @param int $userid Owner of the actions.
     * @param string $batchid Batch id.
     * @return \stdClass[]
     */
    public static function get_batch(int $userid, string $batchid): array {
        global $DB;
        if ($batchid === '') {
            return [];
        }
        return array_values($DB->get_records(
            self::TABLE,
            ['userid' => $userid, 'batchid' => $batchid],
            'id ASC',
            '*',
            0,
            self::MAX_BATCH
        ));
    }

    /**
     * Delete the writes an agent held for its creator, when the agent is deleted (REL-002).
     *
     * @param int $agentid Agent id.
     * @return void
     */
    public static function delete_for_agent(int $agentid): void {
        global $DB;
        if ($agentid > 0) {
            $DB->delete_records(self::TABLE, ['agentid' => $agentid]);
        }
    }

    /**
     * Delete the held actions of some users.
     *
     * @param int[] $userids User ids.
     */
    public static function delete_for_users(array $userids): void {
        global $DB;
        if (empty($userids)) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select(self::TABLE, "userid {$insql}", $params);
    }
}
