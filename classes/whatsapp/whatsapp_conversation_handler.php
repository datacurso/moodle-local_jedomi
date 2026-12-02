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

use local_jedomi\local\service\whatsapp_link_service;
use local_jedomi\local\user_language;
use local_jedomi\messaging\channel;
use local_jedomi\messaging\inbound_message;
use local_jedomi\messaging\router;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

/**
 * Conversation of the WhatsApp channel: the default conversation_handler of the chat_processor.
 *
 * A message of a linked student who receives messages is counted, then, when the student accepted the chat category,
 * handled under the lock of the chat of the BSUID (one message per chat at a time), in the language of the student.
 * A student at the monthly limit gets its single notice and the AI is not called (monthly_cap). Replies held while the
 * window was closed are delivered first, and that message only opens the window, as the reply_ready template asks
 * (when none of them can be sent, the message is handled as usual).
 * A pressed reply button (confirm:<id> or cancel:<id>) answers its held action, then the held replies are delivered.
 * Otherwise SÍ or NO answers the only held action of the chat, and the confirmation word (alone, or with the reference
 * of the card when more than one critical action waits) a critical one; anything else goes through the router of the
 * core with the WhatsApp channel (message limit per minute, confirmation word, NUEVO and the conversation engine). The
 * answer to a held action that cannot be sent is held and delivered by the next message. A voice note,
 * photo or document reaches the router with its media and caption, and the media pipeline of the core reads it (see
 * whatsapp_media_source); a video or a sticker has no media, so the student is asked for text.
 *
 * WhatsApp sends one media per message: several photos sent together arrive as separate messages, each one handled
 * (and counted by the message limit) on its own, one at a time under the chat lock.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class whatsapp_conversation_handler implements conversation_handler {
    #[\Override]
    public function handle(inbound $message, \stdClass $link, \stdClass $user): void {
        $userid = (int) $link->userid;
        usage_meter::add($userid, usage_meter::INBOUND);
        if ($message->media !== null) {
            usage_meter::add($userid, usage_meter::MEDIA);
        }

        $channel = new whatsapp_channel();
        $chatkey = whatsapp_link_service::chatkey((string) $link->bsuid);
        user_language::run($userid, static function () use ($channel, $chatkey, $message, $link, $userid): void {
            if (!consent::accepted($link, consent::CHAT)) {
                $channel->transport()->send_text($chatkey, get_string('whatsapp_msg_chat_not_accepted', 'local_jedomi'));
                return;
            }
            if (!monthly_cap::allows($userid)) {
                monthly_cap::notify($link);
                return;
            }
            $lock = self::acquire_chat_lock($chatkey);
            if ($lock === false) {
                \local_jedomi_log('WhatsApp: another process is handling the chat', [
                    'chat' => \local_jedomi_log_pseudonym('wa', (string) $link->bsuid),
                ]);
                $channel->transport()->send_text($chatkey, $channel->message(channel::MESSAGE_STILL_PROCESSING));
                return;
            }
            try {
                if ($message->replyid !== null && $message->replyid !== '') {
                    // A pressed button is answered first and the held replies then follow, so neither is lost.
                    self::answer_button($channel, $chatkey, $message->replyid, $link);
                    self::deliver_held($channel, $chatkey, $link);
                } else if (!self::deliver_held($channel, $chatkey, $link)) {
                    self::route($channel, $chatkey, $message, $link);
                }
            } finally {
                if ($lock !== null) {
                    $lock->release();
                }
            }
        });
    }

    /**
     * Take the lock that keeps two workers from handling messages of the same chat at once.
     *
     * @param string $chatkey Chat key (wa_ plus the BSUID).
     * @return \core\lock\lock|false|null The lock, false when another process holds it, null when no lock factory is
     *     available (the message is then handled without the lock).
     */
    public static function acquire_chat_lock(string $chatkey) {
        try {
            $factory = \core\lock\lock_config::get_lock_factory('local_jedomi_whatsapp_chat');
            // The BSUID is personal data: the lock is keyed by its hash.
            return $factory->get_lock('chat_' . sha1($chatkey), 0) ?: false;
        } catch (\Throwable $e) {
            \local_jedomi_log('WhatsApp: chat lock not available (' . get_class($e) . '), proceeding without it');
            return null;
        }
    }

    /**
     * Send the replies held while the window of the student was closed, in order, and remove the ones sent.
     *
     * Delivery stops at the first reply that is not sent (an error of Meta, the monthly limit): that reply and the
     * following ones stay held for the next message. The message that found held replies is not routed when at least
     * one of them was sent, so the student gets them before any new answer; when none could be sent, the message is
     * routed as usual, so a held reply that keeps failing never silences the student until it expires.
     *
     * @param whatsapp_channel $channel Channel.
     * @param string $chatkey Chat key.
     * @param \stdClass $link Link of the student.
     * @return bool Whether at least one held reply was sent.
     */
    private static function deliver_held(whatsapp_channel $channel, string $chatkey, \stdClass $link): bool {
        $texts = held_replies::peek($link);
        if ($texts === []) {
            return false;
        }
        $sent = 0;
        foreach ($texts as $text) {
            if (!$channel->transport()->send_text($chatkey, $text)) {
                break;
            }
            $sent++;
        }
        held_replies::acknowledge($link, $texts, $sent);
        if ($sent === 0) {
            \local_jedomi_log('WhatsApp: no held reply sent, the message is handled as usual', [
                'chat' => \local_jedomi_log_pseudonym('wa', (string) $link->bsuid),
                'held' => count($texts),
            ]);
            return false;
        }
        if ($sent < count($texts)) {
            \local_jedomi_log('WhatsApp: held replies not all sent, the rest waits for the next message', [
                'chat' => \local_jedomi_log_pseudonym('wa', (string) $link->bsuid),
                'sent' => $sent,
                'held' => count($texts),
            ]);
        }
        return true;
    }

    /**
     * Answer the held action of a pressed reply button (confirm:<id> or cancel:<id>) with the result for the user. The
     * action is found by its id and the chat, and confirmation_service checks the linked user, the role, the PIN, the
     * severity policy and the expiry. Any other reply id (a list option, an unknown button) is ignored and logged
     * without personal data. A press does not count towards the message limit: it never calls the AI.
     *
     * @param whatsapp_channel $channel Channel.
     * @param string $chatkey Chat key.
     * @param string $replyid Id of the pressed button.
     * @param \stdClass $link Link of the user.
     */
    private static function answer_button(whatsapp_channel $channel, string $chatkey, string $replyid, \stdClass $link): void {
        $confirmations = $channel->confirmation_service();
        $reply = $confirmations->ui()->parse_reply($replyid);
        if ($reply === null || $reply->actionid === '') {
            \local_jedomi_log('WhatsApp: reply id not of a held action, ignored', [
                'chat' => \local_jedomi_log_pseudonym('wa', (string) $link->bsuid),
            ]);
            return;
        }
        self::send_result($channel, $chatkey, $link, $confirmations->resolve($chatkey, $reply->actionid, $reply->mode));
    }

    /**
     * Send the answer to a held action (its result, or why it did not run). When it cannot be sent (an error of Meta,
     * the monthly limit), it is held for the student and delivered by the next message, as a reply that found the
     * window closed, which the transport already holds itself. The failure is logged without the text or the BSUID.
     *
     * @param whatsapp_channel $channel Channel.
     * @param string $chatkey Chat key.
     * @param \stdClass $link Link of the user.
     * @param string $text Answer.
     */
    private static function send_result(whatsapp_channel $channel, string $chatkey, \stdClass $link, string $text): void {
        global $DB;
        if ($channel->transport()->send_text($chatkey, $text)) {
            return;
        }
        $current = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['id' => $link->id]);
        if (!$current) {
            return;
        }
        $chat = ['chat' => \local_jedomi_log_pseudonym('wa', (string) $link->bsuid)];
        if (!window::is_open($current, \core\di::get(\core\clock::class)->time())) {
            // The transport found the window closed and already handed the result to the closed window handler.
            \local_jedomi_log('WhatsApp: result of a confirmation not sent, the window is closed', $chat);
            return;
        }
        held_replies::hold($current, $text);
        \local_jedomi_log('WhatsApp: result of a confirmation not sent, held for the next message', $chat);
    }

    /**
     * Answer a held action with SÍ or NO, or with the confirmation word, or hand the message to the router. With more
     * than one action waiting, SÍ or NO answers none of them and the user is asked to use the buttons of the card
     * (unit 13, D5); with more than one critical action waiting, the confirmation word alone runs none of them and the
     * user is asked to add the reference of the card (CONFIRMAR #A1B2), so an action the user did not choose never
     * runs.
     *
     * @param whatsapp_channel $channel Channel.
     * @param string $chatkey Chat key.
     * @param inbound $message Message.
     * @param \stdClass $link Link of the user.
     */
    private static function route(whatsapp_channel $channel, string $chatkey, inbound $message, \stdClass $link): void {
        $confirmations = $channel->confirmation_service();
        $ui = $confirmations->ui();
        $mode = $ui instanceof whatsapp_confirmation_ui ? $ui->text_reply_mode($message->text) : null;
        if ($mode !== null && $message->media === null) {
            if ($confirmations->count_waiting($chatkey) > 1) {
                $channel->transport()->send_text($chatkey, get_string('whatsapp_confirm_use_button', 'local_jedomi'));
                return;
            }
            $waiting = $confirmations->waiting($chatkey);
            if ($waiting !== null) {
                self::send_result($channel, $chatkey, $link, $confirmations->resolve($chatkey, $waiting, $mode));
                return;
            }
        }
        $reference = $message->media === null ? whatsapp_confirmation_ui::keyword_reference($message->text) : null;
        if ($reference !== null && self::answer_keyword($channel, $chatkey, $link, $reference)) {
            return;
        }
        (new router($channel))->route(self::to_message($chatkey, $message));
    }

    /**
     * Answer the critical actions of the chat with the confirmation word. The word alone runs the only critical action
     * waiting; with more than one, it runs none and the user is asked for the reference. The word with a reference
     * runs the waiting critical action with that reference only; a reference no action has (or that two have) runs
     * nothing. confirmation_service checks the linked user, the role, the PIN, the severity policy and the expiry.
     *
     * @param whatsapp_channel $channel Channel.
     * @param string $chatkey Chat key.
     * @param \stdClass $link Link of the user.
     * @param string $reference Reference typed after the word; empty for the word alone.
     * @return bool Whether the word was answered here; false when no critical action waits, for the router.
     */
    private static function answer_keyword(
        whatsapp_channel $channel,
        string $chatkey,
        \stdClass $link,
        string $reference
    ): bool {
        $confirmations = $channel->confirmation_service();
        $critical = $confirmations->waiting_critical_ids($chatkey);
        if ($critical === []) {
            return false;
        }
        if ($reference === '') {
            if (count($critical) > 1) {
                $channel->transport()->send_text($chatkey, get_string(
                    'whatsapp_confirm_choose_reference',
                    'local_jedomi',
                    whatsapp_confirmation_ui::keyword()
                ));
                return true;
            }
            $actionid = $critical[0];
        } else {
            $chosen = array_values(array_filter(
                $critical,
                static fn(string $id): bool => whatsapp_confirmation_ui::reference($id) === $reference
            ));
            if (count($chosen) !== 1) {
                $channel->transport()->send_text($chatkey, get_string('pending_action_not_found', 'local_jedomi'));
                return true;
            }
            $actionid = $chosen[0];
        }
        $result = $confirmations->resolve($chatkey, $actionid, \local_jedomi\messaging\confirmation_service::MODE_KEYWORD);
        self::send_result($channel, $chatkey, $link, $result);
        return true;
    }

    /**
     * The message for the core: a text message with its text, a media message with its media and caption.
     *
     * @param string $chatkey Chat key.
     * @param inbound $message Message.
     * @return inbound_message
     */
    private static function to_message(string $chatkey, inbound $message): inbound_message {
        return new inbound_message(
            inbound::CHANNEL,
            $chatkey,
            $message->wamid,
            $message->text,
            $message->replyid,
            $message->media,
            $message->media !== null ? $message->caption : '',
            true,
            '',
            $message->wamid
        );
    }
}
