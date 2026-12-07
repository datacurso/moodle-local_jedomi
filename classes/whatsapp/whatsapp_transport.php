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
use local_jedomi\messaging\transport;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

/**
 * Transport of the WhatsApp channel, over the Cloud API client.
 *
 * The chat key (wa_ plus the BSUID) is resolved to the link of the student, which is addressed by its phone ("to")
 * when Meta shared it and by its BSUID ("recipient") otherwise; only one of them is sent. A user at the monthly limit
 * gets its single notice and nothing else (monthly_cap). Free-form messages are sent only while the 24-hour window of
 * the student is open; outside it nothing is sent and the closed window handler is given the text. Texts are split by
 * paragraph into parts of whatsapp_limits::MESSAGE_LENGTH characters, at most whatsapp_limits::MAX_PARTS messages, the
 * last one a link to the web chat when the answer is longer. The activity marks the latest message of the student as
 * read and shows the typing indicator.
 *
 * An error of Meta is logged with its HTTP status and error code only, and never shown to the student.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatsapp_transport implements transport {
    /** @var string Page of the web chat offered when an answer does not fit in WhatsApp. */
    public const WEB_CHAT_PATH = '/my/';

    /** @var whatsapp_limits Limits of the channel. */
    private whatsapp_limits $limits;

    /**
     * Transport with the limits of the channel.
     *
     * @param whatsapp_limits|null $limits Limits; the default ones when null.
     */
    public function __construct(?whatsapp_limits $limits = null) {
        $this->limits = $limits ?? new whatsapp_limits();
    }

    #[\Override]
    public function send_text(string $chatkey, string $text): bool {
        return $this->deliver($chatkey, $text);
    }

    /**
     * Send a text now, only while the window is open: unlike send_text(), a text that cannot be sent now is not held
     * for later (a confirmation card would expire before the student sees it).
     *
     * @param string $chatkey Chat key.
     * @param string $text WhatsApp text.
     * @return bool Whether every part was sent.
     */
    public function send_now(string $chatkey, string $text): bool {
        $link = $this->sendable_link($chatkey);
        return $link !== null && $this->send_parts($link, $text);
    }

    /**
     * Send the card of a held action with its reply buttons, now, while the window is open; nothing is held when it
     * cannot be sent. A card that fits the body of an interactive message is one message with the buttons; a longer
     * one is sent as text first, then the buttons with a short body. When Meta refuses the buttons, the card goes as
     * text alone: it already says how to answer by text. A card that would need more than MAX_PARTS messages would
     * arrive cut, so it is not sent at all and the action is not held. Each message counts towards the monthly limit
     * and the usage.
     *
     * @param string $chatkey Chat key.
     * @param string $card WhatsApp text of the card, with how to answer it by text.
     * @param string[] $buttons Title of each button, keyed by the id WhatsApp sends back (1 to 3).
     * @param string $shortbody Body of the buttons when the card does not fit in an interactive message.
     * @return bool Whether the card reached the chat.
     */
    public function send_card(string $chatkey, string $card, array $buttons, string $shortbody): bool {
        if (count(formatter::chunk($card, $this->limits->message_length())) > $this->limits->max_parts()) {
            \local_jedomi_log('WhatsApp card too long to arrive whole, not sent', ['length' => \core_text::strlen($card)]);
            return false;
        }
        $link = $this->sendable_link($chatkey);
        if ($link === null) {
            return false;
        }
        if (\core_text::strlen($card) <= whatsapp_limits::INTERACTIVE_BODY_LENGTH) {
            return $this->send_buttons_message($link, $card, $buttons) || $this->send_parts($link, $card);
        }
        if (!$this->send_parts($link, $card)) {
            return false;
        }
        if (monthly_cap::allows((int) $link->userid)) {
            $this->send_buttons_message($link, $shortbody, $buttons);
        } else {
            monthly_cap::notify($link);
        }
        return true;
    }

    #[\Override]
    public function send_activity(string $chatkey, ?int $timeout = null): bool {
        global $DB;
        $link = self::link($chatkey);
        if ($link === null) {
            return false;
        }
        $rows = $DB->get_records_select(
            whatsapp_link_service::INBOX_TABLE,
            'bsuid = :bsuid AND status <> :failed',
            ['bsuid' => $link->bsuid, 'failed' => inbox_processor::STATUS_FAILED],
            'timecreated DESC, id DESC',
            'id, wamid',
            0,
            1
        );
        $row = reset($rows);
        if (!$row) {
            return false;
        }
        try {
            cloud_api_client::instance()->mark_read_typing((string) $row->wamid, $timeout);
            return true;
        } catch (\Throwable $e) {
            self::log_failure('typing', $e);
            return false;
        }
    }

    #[\Override]
    public function format_answer(string $markdown): string {
        return formatter::to_whatsapp($markdown);
    }

    #[\Override]
    public function is_blank(string $formatted): bool {
        // Format characters alone show nothing.
        return trim((string) preg_replace('/[\s*_~\x60]+/u', '', $formatted)) === '';
    }

    #[\Override]
    public function send_answer(string $chatkey, string $formatted): bool {
        return $this->deliver($chatkey, $formatted);
    }

    /**
     * Send a text in parts to the link of a chat, while its window is open.
     *
     * @param string $chatkey Chat key.
     * @param string $text WhatsApp text.
     * @return bool Whether every part was sent.
     */
    private function deliver(string $chatkey, string $text): bool {
        $link = self::link($chatkey);
        if ($link === null) {
            return false;
        }
        if (!monthly_cap::allows((int) $link->userid)) {
            monthly_cap::notify($link);
            return false;
        }
        if (!window::is_open($link, \core\di::get(\core\clock::class)->time())) {
            self::closed_window_handler()->reply_held($link, $text);
            return false;
        }
        return $this->send_parts($link, $text);
    }

    /**
     * Link of a chat that can be sent a free-form message now: linked, under the monthly limit (otherwise its notice
     * is sent) and with the window open. Nothing is held when it cannot.
     *
     * @param string $chatkey Chat key.
     * @return \stdClass|null
     */
    private function sendable_link(string $chatkey): ?\stdClass {
        $link = self::link($chatkey);
        if ($link === null) {
            return null;
        }
        if (!monthly_cap::allows((int) $link->userid)) {
            monthly_cap::notify($link);
            return null;
        }
        if (!window::is_open($link, \core\di::get(\core\clock::class)->time())) {
            return null;
        }
        return $link;
    }

    /**
     * Send an interactive message with reply buttons to a link whose window is open, and count it.
     *
     * @param \stdClass $link Link.
     * @param string $body Body of the message.
     * @param string[] $buttons Title of each button, keyed by its id.
     * @return bool Whether Meta accepted it.
     */
    private function send_buttons_message(\stdClass $link, string $body, array $buttons): bool {
        try {
            $to = recipient_ref::from_link($link->waid, $link->bsuid);
            cloud_api_client::instance()->send_buttons($to, $body, $buttons);
        } catch (\Throwable $e) {
            self::log_failure('buttons', $e);
            return false;
        }
        usage_meter::add((int) $link->userid, usage_meter::OUTSERVICE);
        return true;
    }

    /**
     * Send a text in parts to a link whose window is open, counting each part.
     *
     * @param \stdClass $link Link.
     * @param string $text WhatsApp text.
     * @return bool Whether every part was sent.
     */
    private function send_parts(\stdClass $link, string $text): bool {
        try {
            $to = recipient_ref::from_link($link->waid, $link->bsuid);
        } catch (\invalid_parameter_exception $e) {
            return false;
        }
        $client = cloud_api_client::instance();
        foreach ($this->parts($text) as $index => $part) {
            if ($index > 0 && !monthly_cap::allows((int) $link->userid)) {
                // The limit is reached within a long answer: the notice replaces the rest.
                monthly_cap::notify($link);
                return false;
            }
            try {
                $client->send_text($to, $part);
            } catch (\Throwable $e) {
                self::log_failure('text', $e);
                return false;
            }
            usage_meter::add((int) $link->userid, usage_meter::OUTSERVICE);
        }
        return true;
    }

    /**
     * Parts of a text: at most MAX_PARTS; a longer text keeps one part less and ends with a link to the web chat.
     *
     * @param string $text Text.
     * @return string[]
     */
    private function parts(string $text): array {
        $parts = formatter::chunk($text, $this->limits->message_length());
        $max = $this->limits->max_parts();
        if (count($parts) <= $max) {
            return $parts;
        }
        $parts = array_slice($parts, 0, $max - 1);
        $parts[] = get_string(
            'whatsapp_msg_continue_on_web',
            'local_jedomi',
            (new \moodle_url(self::WEB_CHAT_PATH))->out(false)
        );
        return $parts;
    }

    /**
     * Link of a chat key that receives messages, or null.
     *
     * @param string $chatkey Chat key (wa_ plus the BSUID).
     * @return \stdClass|null
     */
    private static function link(string $chatkey): ?\stdClass {
        global $DB;
        $bsuid = whatsapp_channel::bsuid_of($chatkey);
        if ($bsuid === null) {
            return null;
        }
        $link = $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['bsuid' => $bsuid, 'confirmed' => 1]);
        return $link && empty($link->optedout) ? $link : null;
    }

    /**
     * Closed window handler registered in the container, or the one that holds the reply and sends reply_ready.
     *
     * @return closed_window_handler
     */
    private static function closed_window_handler(): closed_window_handler {
        $container = \core\di::get_container();
        return $container->has(closed_window_handler::class)
            ? $container->get(closed_window_handler::class)
            : new whatsapp_closed_window_handler();
    }

    /**
     * Log a failed request with the HTTP status and the error code of Meta only.
     *
     * @param string $kind What was sent.
     * @param \Throwable $e Error.
     */
    private static function log_failure(string $kind, \Throwable $e): void {
        if ($e instanceof cloud_api_exception) {
            \local_jedomi_log('WhatsApp ' . $kind . ' not sent', ['http' => $e->get_http_code(), 'code' => $e->get_meta_code()]);
            return;
        }
        \local_jedomi_log('WhatsApp ' . $kind . ' not sent', ['error' => \local_jedomi\local\safe_error::describe($e)]);
    }
}
