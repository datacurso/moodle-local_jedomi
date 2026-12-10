<?php
// This file is part of Moodle - https://moodle.org/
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

/**
 * Upgrade helper functions for local_jedomi.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove the companion API prohibit that versions before 2026111000 set by default.
 *
 * Those versions prohibited 'local/jedomi:companion_api' for the coursecreator, editingteacher, teacher, student,
 * guest, user and frontpage archetypes. Every logged-in user holds the authenticated user role, so that prohibit
 * removed the capability from managers too. Only a CAP_PROHIBIT at system context on roles of those archetypes is
 * removed; any other value (allow or prevent) set by an administrator is kept, and no role is granted anything.
 *
 * @return int Number of roles whose prohibit was removed.
 */
function local_jedomi_remove_companion_api_prohibits(): int {
    global $DB;

    $capability = 'local/jedomi:companion_api';
    $archetypes = ['coursecreator', 'editingteacher', 'teacher', 'student', 'guest', 'user', 'frontpage'];
    $systemcontext = context_system::instance();

    [$insql, $params] = $DB->get_in_or_equal($archetypes, SQL_PARAMS_NAMED);
    $params['capability'] = $capability;
    $params['contextid'] = $systemcontext->id;
    $params['prohibit'] = CAP_PROHIBIT;
    $roleids = $DB->get_fieldset_sql(
        "SELECT DISTINCT r.id
           FROM {role} r
           JOIN {role_capabilities} rc ON rc.roleid = r.id
          WHERE r.archetype $insql
            AND rc.capability = :capability
            AND rc.contextid = :contextid
            AND rc.permission = :prohibit",
        $params
    );

    foreach ($roleids as $roleid) {
        unassign_capability($capability, (int) $roleid, $systemcontext->id);
    }
    if ($roleids) {
        $systemcontext->mark_dirty();
    }

    return count($roleids);
}

/**
 * Leave every site on a real AI service: the retired "none" value, a missing choice or any other value becomes the
 * Datacurso service; the custom service is kept. Jedomi is switched off with "Enabled" of the provider instead.
 *
 * @return void
 */
function local_jedomi_upgrade_ai_service(): void {
    if (get_config('local_jedomi', 'ai_service') !== 'custom') {
        set_config('ai_service', 'datacurso', 'local_jedomi');
    }
}

/**
 * Leave every site on the custom AI service: the Datacurso service is retired, so a saved "datacurso", the retired
 * "none", an unknown value or no choice at all becomes "custom".
 *
 * Only the ai_service setting is written, and only when it is not "custom" already: the rows of the retired provider
 * and the other settings of the plugin are left untouched, and a second run changes nothing. A site that used the
 * Datacurso service has no working AI until the custom service is set up in the AI service tab.
 *
 * @return void
 */
function local_jedomi_upgrade_force_custom_service(): void {
    if (get_config('local_jedomi', 'ai_service') !== 'custom') {
        set_config('ai_service', 'custom', 'local_jedomi');
    }
}

/**
 * Copy the Enabled flag that the retired Datacurso AI provider kept for Jedomi to the local_jedomi/enabled setting.
 *
 * Only when local_jedomi/enabled is not set yet and the provider flag exists; an unset provider flag leaves the
 * plugin enabled (unset means enabled). The provider setting is left untouched and a second run changes nothing.
 *
 * @return void
 */
function local_jedomi_upgrade_enabled_flag(): void {
    if (get_config('local_jedomi', 'enabled') !== false) {
        return;
    }
    $providerflag = get_config('aiprovider_datacurso', 'plugin_enabled_local_jedomi');
    if ($providerflag === false) {
        return;
    }
    \local_jedomi\plugin_state::set_enabled(!empty($providerflag));
}

/**
 * Frozen helper of the step 2026102700: remove the legacy gateway URL and key, and replace a chat model that is not
 * one of the five listed then with the default one.
 *
 * Frozen with literal values: the model catalogue it used no longer exists, and an old step must not change when the
 * live settings class does. Every other setting is left untouched. Safe to run more than once.
 *
 * @return void
 */
function local_jedomi_upgrade_legacy_model_settings(): void {
    foreach (['gateway_url', 'api_key'] as $name) {
        unset_config($name, 'local_jedomi');
    }
    local_jedomi_upgrade_reset_unlisted_model();
}

/**
 * Frozen helper of the step 2026102801: replace a saved chat model that is missing or not one of the five listed then
 * with the default one (case-sensitive match). Safe to run more than once.
 *
 * @return void
 */
function local_jedomi_upgrade_reset_unlisted_model(): void {
    $listed = [
        'jedomi/google/gemma-4-26B-A4B-it',
        'jedomi/deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'jedomi/zai-org/GLM-5.3-Flash',
        'jedomi/XiaomiMiMo/MiMo-V2.6-Flash',
        'jedomi/moonshotai/Kimi-K3.1-Pro',
    ];
    $model = trim((string) get_config('local_jedomi', 'model'));
    if (!in_array($model, $listed, true)) {
        set_config('model', 'jedomi/google/gemma-4-26B-A4B-it', 'local_jedomi');
    }
}

/**
 * Frozen helper of the step 2026110301: save the file and audio defaults that are not set yet and remove the address of
 * the document-to-image service. Saved values are kept. Safe to run more than once.
 *
 * @return void
 */
function local_jedomi_upgrade_media_defaults(): void {
    $defaults = [
        'files_enabled' => '1',
        'audio_enabled' => '0',
        'vision_model' => 'jedomi/Qwen/Qwen3-VL-30B-A3B-Instruct',
        'audio_model' => 'jedomi/openai/whisper-large-v3-turbo',
    ];
    foreach ($defaults as $name => $value) {
        if (get_config('local_jedomi', $name) === false) {
            set_config($name, $value, 'local_jedomi');
        }
    }
    unset_config('docservice_url', 'local_jedomi');
}

/**
 * Frozen helper of the step 2026111100: save the voice conversation defaults that are not set yet (off, the default
 * speech model and its first voice). Saved values are kept. Safe to run more than once.
 *
 * @return void
 */
function local_jedomi_upgrade_voice_defaults(): void {
    $defaults = [
        'voice_enabled' => '0',
        'speech_model' => 'jedomi/inworld-ai/inworld-tts-1.5-mini',
        'speech_voice' => 'Rafael',
    ];
    foreach ($defaults as $name => $value) {
        if (get_config('local_jedomi', $name) === false) {
            set_config($name, $value, 'local_jedomi');
        }
    }
}

/**
 * Keep one rating for repeated clicks on the same answer, from before ratings had a message id.
 *
 * Ratings of the same user, chat session and answer excerpt are the same answer rated several times: only the newest
 * one stays. Ratings without an excerpt (the "Feedback only" privacy level) cannot be told apart and are all kept.
 *
 * @return int Number of ratings removed.
 */
function local_jedomi_deduplicate_feedback(): int {
    global $DB;

    $seen = [];
    $duplicates = [];
    $records = $DB->get_recordset_select(
        'local_jedomi_feedback',
        'messageid IS NULL',
        [],
        'id DESC',
        'id, userid, sessionid, messagetext'
    );
    foreach ($records as $record) {
        $text = trim((string) $record->messagetext);
        if ($text === '') {
            continue;
        }
        $key = $record->userid . '|' . (string) $record->sessionid . '|' . sha1($text);
        if (isset($seen[$key])) {
            $duplicates[] = (int) $record->id;
        } else {
            $seen[$key] = true;
        }
    }
    $records->close();

    foreach (array_chunk($duplicates, 500) as $chunk) {
        $DB->delete_records_list('local_jedomi_feedback', 'id', $chunk);
    }
    return count($duplicates);
}

/**
 * Rotate the Telegram webhook secret and register the webhook again with it as secret_token (JEDOMI-SEC-004).
 *
 * Earlier versions sent the secret in the webhook address, where access logs and proxies could keep it, and the
 * webhook no longer accepts it there. Without a bot token the secret is only rotated. With a bot token setWebhook is
 * called alone (it replaces the previous webhook at once) with a new secret, stored only once Telegram accepted it,
 * and with a short timeout so the upgrade never waits long (RES-001). When Telegram cannot be reached the update still
 * finishes: the webhook refuses every request, the Integrations tab warns, a line is printed and an adhoc task retries
 * the registration and notifies the site administrators.
 *
 * @param \local_jedomi\telegram\api_client|null $client Client of the stored token; built from it when null.
 * @return bool Whether the webhook is ready: registered again, or no bot token is configured.
 */
function local_jedomi_upgrade_telegram_webhook(?\local_jedomi\telegram\api_client $client = null): bool {
    $token = \local_jedomi\telegram\manager::get_bot_token();
    if ($token === null) {
        \local_jedomi\telegram\manager::replace_webhook_secret();
        \local_jedomi\telegram\manager::clear_webhook_registration_need();
        return true;
    }
    $client = $client ?? new \local_jedomi\telegram\api_client($token);
    $client->set_timeout(\local_jedomi\task\register_telegram_webhook::TIMEOUT);
    if (\local_jedomi\telegram\manager::register_webhook_with_new_secret($client)) {
        \local_jedomi\telegram\manager::clear_webhook_registration_need();
        return true;
    }
    \local_jedomi\telegram\manager::require_webhook_registration();
    \local_jedomi\task\register_telegram_webhook::queue();
    mtrace('local_jedomi: the Telegram webhook could not be registered with its new secret, so the bot does not '
        . 'receive messages. A background task retries it and notifies the site administrators; you can also save '
        . 'the bot token again in the Integrations tab of Jedomi.');
    return false;
}

/**
 * Add the approved writes of the agents and the agent of the held actions (JEDOMI-SEC-001).
 *
 * Every existing agent is left without approved writes: from now on all its writes wait for the approval of its
 * creator until the creator approves some of them in the agent form.
 *
 * @return void
 */
function local_jedomi_upgrade_agent_write_approvals(): void {
    global $DB;
    $dbman = $DB->get_manager();

    $agents = new xmldb_table('local_jedomi_agents');
    $approved = new xmldb_field('approvedwrites', XMLDB_TYPE_TEXT, null, null, null, null, null, 'lasterror');
    if (!$dbman->field_exists($agents, $approved)) {
        $dbman->add_field($agents, $approved);
    }
    $DB->set_field('local_jedomi_agents', 'approvedwrites', null);

    $pending = new xmldb_table('local_jedomi_pending_actions');
    $agentid = new xmldb_field('agentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userid');
    if (!$dbman->field_exists($pending, $agentid)) {
        $dbman->add_field($pending, $agentid);
    }
}

/**
 * Keep the saved custom service URL calling the same address under the new address rule of 1.6.2.
 *
 * Up to 1.6.1 the address was saved without a trailing /v1 and every route added /v1, so the root of its API was always
 * the saved address plus /v1. From 1.6.2 an address with a path is used as given, so that root is saved instead. The
 * verification of the saved address and key, a keyed fingerprint of the old saved address, is stored again for the
 * new address with its original time (or kept when it already matches it); any other verification is dropped, also
 * when no address is saved, since its address may now mean another root. The step runs once: it records that it ran
 * (custom_url_rule_upgraded), so running it again never adds /v1 to an address saved with the 1.6.2 rule.
 *
 * @return void
 */
function local_jedomi_upgrade_custom_service_url(): void {
    if (get_config('local_jedomi', 'custom_url_rule_upgraded')) {
        return;
    }
    $keep = false;
    $saved = trim((string) get_config('local_jedomi', 'custom_gateway_url'));
    if ($saved !== '') {
        $legacy = rtrim((string) preg_replace('~/v1$~i', '', rtrim($saved, '/')), '/');
        $url = \local_jedomi\ai\custom_endpoint::normalise($legacy . '/v1');
        set_config('custom_gateway_url', $url, 'local_jedomi');

        $key = \local_jedomi\ai\ai_service::get_custom_key();
        $record = json_decode((string) get_config('local_jedomi', 'custom_verified'), true);
        $secret = (string) get_config('local_jedomi', 'custom_verify_secret');
        $hash = is_array($record) && is_string($record['hash'] ?? null) ? $record['hash'] : '';
        if (\local_jedomi\ai\ai_service::is_verified($url, $key)) {
            $keep = true;
        } else if ($hash !== '' && $secret !== '' && hash_equals($hash, hash_hmac('sha256', $legacy . "\n" . $key, $secret))) {
            \local_jedomi\ai\ai_service::remember_verified($url, $key, (int) ($record['time'] ?? time()));
            $keep = true;
        }
    }
    if (!$keep) {
        unset_config('custom_verified', 'local_jedomi');
    }
    set_config('custom_url_rule_upgraded', 1, 'local_jedomi');
}

/**
 * Give the custom service its own feature switches (1.6.3), and save the defaults of the new settings.
 *
 * Up to 1.6.2 a feature of the custom service was on while its model was saved. Each switch that is not saved yet starts
 * on when that was the case (images with an image model, audio with an audio model, voice with a voice model and a
 * voice), so a configured site keeps every feature it had; documents, new in 1.6.3, start off. The custom max tokens
 * start on the default when they are empty: half the context window of the chat model when it is known, otherwise the
 * Jedomi default (the value they already meant), and the AI request timeout and the row
 * limit of the web chat get their defaults when not saved. Values already saved are kept, the Datacurso switches are
 * never touched, and the step can run again.
 *
 * @return void
 */
function local_jedomi_upgrade_custom_feature_switches(): void {
    $saved = static fn(string $name): bool => trim((string) get_config('local_jedomi', $name)) !== '';
    $defaults = [
        'custom_files_enabled' => $saved('custom_vision_model') ? '1' : '0',
        'custom_audio_enabled' => $saved('custom_audio_model') ? '1' : '0',
        'custom_voice_enabled' => $saved('custom_speech_model') && $saved('custom_speech_voice') ? '1' : '0',
        'custom_documents_enabled' => '0',
        'ai_timeout' => (string) \local_jedomi\ai\client::DEFAULT_TIMEOUT,
        'sql_row_limit_web' => (string) \local_jedomi\local\query_runner::CHANNEL_LIMITS['web'][0],
    ];
    foreach ($defaults as $name => $value) {
        if (get_config('local_jedomi', $name) === false) {
            set_config($name, $value, 'local_jedomi');
        }
    }
    if (!$saved('custom_max_tokens')) {
        $window = \local_jedomi\ai\ai_service::get_custom_context_window();
        set_config('custom_max_tokens', (string) \local_jedomi\ai\ai_service::default_custom_max_tokens($window), 'local_jedomi');
    }
}

/**
 * Remove email from the site default outputs of the summary of the writes of an agent run (REL-005): each run may send
 * one, so it is shown in the notifications only. The other outputs of the site default and the preferences of each
 * user are kept.
 *
 * @return void
 */
function local_jedomi_upgrade_agentwrites_email_default(): void {
    $name = 'message_provider_local_jedomi_agentwrites_enabled';
    $current = get_config('message', $name);
    if ($current === false) {
        return;
    }
    $outputs = array_filter(explode(',', (string) $current), static fn(string $output): bool => $output !== ''
        && $output !== 'email');
    set_config($name, implode(',', $outputs), 'message');
}

/**
 * Encrypt with the key of the site (\core\encryption, in dataroot) the secrets saved by 1.6.x (JEDOMI-SEC-010): the
 * Telegram bot token, encrypted then with a key derived from the database, and the API key of the custom AI service,
 * saved then in clear text. Values already encrypted with the key of the site are left as they are, so the step can run
 * again. The change is not written to the config log: the secrets keep their value.
 *
 * @return void
 */
function local_jedomi_upgrade_encrypt_secrets(): void {
    \local_jedomi\telegram\manager::reencrypt_legacy_bot_token();
    foreach (['custom_api_key', 'hmac_secret', 'spt_secret', 'telegram_webhook_secret'] as $name) {
        \local_jedomi\local\secret_store::encrypt_legacy($name);
    }
}

/**
 * Take the chat capability away from roles, so that their users lose the chat.
 *
 * Moodle adds the permissions of the roles of a user: a prevent on one role does nothing while another role of the user
 * allows. To keep the rule of the retired "hidden roles" setting (a user is blocked only when every role they hold is hidden)
 * the hidden roles and the authenticated user role are prevented and every other role is allowed explicitly. Guest roles
 * are left as installed.
 *
 * @param int[] $roleids Roles whose users lose the chat.
 * @return void
 */
function local_jedomi_hide_roles_from_chat(array $roleids): void {
    global $CFG, $DB;

    $roleids = array_values(array_unique(array_map('intval', $roleids)));
    if (!$roleids) {
        return;
    }
    $system = \context_system::instance();
    $skip = array_filter([(int) ($CFG->guestroleid ?? 0), (int) ($CFG->defaultfrontpageroleid ?? 0)]);
    $authenticated = (int) ($CFG->defaultuserroleid ?? 0);
    foreach ($DB->get_records('role', null, '', 'id') as $role) {
        $id = (int) $role->id;
        if (in_array($id, $skip, true)) {
            continue;
        }
        $permission = in_array($id, $roleids, true) || $id === $authenticated ? CAP_PREVENT : CAP_ALLOW;
        assign_capability('local/jedomi:usechat', $permission, $id, $system->id, true);
    }
}

/**
 * Replace the retired "hidden roles" setting by overrides of the chat capability (local/jedomi:usechat), and remove it.
 *
 * @return void
 */
function local_jedomi_upgrade_hidden_roles_to_capability(): void {
    $hidden = array_filter(array_map('intval', explode(',', (string) get_config('local_jedomi', 'hidden_roles'))));
    local_jedomi_hide_roles_from_chat($hidden);
    unset_config('hidden_roles', 'local_jedomi');
}
