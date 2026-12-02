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
use local_jedomi\messaging\confirmation_card;
use local_jedomi\messaging\confirmation_reply;
use local_jedomi\messaging\confirmation_service;
use local_jedomi\messaging\confirmation_ui;

/**
 * Confirmation UI of the WhatsApp channel: the card of a held action is an interactive message with the reply buttons
 * Confirm (confirm:<id>) and Cancel (cancel:<id>), or Cancel only for a critical action, which runs only with the
 * confirmation word. The card also asks to reply SÍ or NO (or the word), names the action with a short reference
 * derived from its id (never the id itself) and says when it expires. The card is sent only while the 24-hour window is
 * open; when the buttons fail it goes as text. The data of the action is escaped, so it cannot format the message.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatsapp_confirmation_ui implements confirmation_ui {
    /** @var string Prefix of the payload of the confirm button of a held action. */
    public const PAYLOAD_CONFIRM = 'confirm:';

    /** @var string Prefix of the payload of the cancel button of a held action. */
    public const PAYLOAD_CANCEL = 'cancel:';

    /** @var string[] Replies that confirm a held action, as the confirm button does (upper case). */
    private const YES = ['SÍ', 'SI', 'YES'];

    /** @var string[] Replies that cancel a held action (upper case), besides the cancel button label. */
    private const NO = ['NO', 'CANCELAR', 'CANCEL'];

    /** @var whatsapp_transport Transport of the messages. */
    private whatsapp_transport $transport;

    /**
     * UI that sends through the WhatsApp transport.
     *
     * @param whatsapp_transport|null $transport Transport; a new one when null.
     */
    public function __construct(?whatsapp_transport $transport = null) {
        $this->transport = $transport ?? new whatsapp_transport();
    }

    #[\Override]
    public function details_length(): int {
        return whatsapp_limits::DETAILS_LENGTH;
    }

    #[\Override]
    public function show(string $chatkey, confirmation_card $card): bool {
        if ($card->askpin) {
            // WhatsApp never asks for the PIN (no_pin_policy); such a card would have no button to press.
            return $this->transport->send_now($chatkey, $this->text($card));
        }
        $reference = self::reference($card->actionid);
        $buttons = [];
        if (!$card->is_critical()) {
            $buttons[self::PAYLOAD_CONFIRM . $card->actionid] = self::button_title('confirm_btn_yes');
            $shortbody = get_string('whatsapp_confirm_buttons_body', 'local_jedomi', $reference);
        } else {
            $shortbody = get_string('whatsapp_confirm_critical_body', 'local_jedomi', [
                'ref' => $reference,
                'keyword' => self::keyword(),
            ]);
        }
        $buttons[self::PAYLOAD_CANCEL . $card->actionid] = self::button_title('confirm_btn_no');
        return $this->transport->send_card($chatkey, $this->text($card), $buttons, $shortbody);
    }

    /**
     * Short reference of a held action shown on its card, so the user can tell two cards apart. It is derived from the
     * id of the action with a hash and never reveals the id.
     *
     * @param string $actionid Id of the held action.
     * @return string Four characters, 0-9 and A-F.
     */
    public static function reference(string $actionid): string {
        return strtoupper(substr(sha1($actionid), 0, 4));
    }

    /**
     * Reference typed with the confirmation word: CONFIRMAR alone, or followed by the short reference of a card, with or
     * without # (CONFIRMAR #A1B2), in any case.
     *
     * @param string $text Text of the user.
     * @return string|null The reference in capitals, an empty string for the word alone, or null when the text is not
     *     the confirmation word.
     */
    public static function keyword_reference(string $text): ?string {
        $keyword = self::keyword();
        if ($keyword === '') {
            return null;
        }
        $pattern = '/^' . preg_quote($keyword, '/') . '(?:\s+#?\s*([0-9A-F]{4}))?$/u';
        if (preg_match($pattern, \core_text::strtoupper(trim($text)), $matches) !== 1) {
            return null;
        }
        return $matches[1] ?? '';
    }

    /**
     * Title of a reply button, cut to the length Meta accepts.
     *
     * @param string $identifier String of the title.
     * @return string
     */
    private static function button_title(string $identifier): string {
        return \core_text::substr(get_string($identifier, 'local_jedomi'), 0, whatsapp_limits::BUTTON_TITLE_LENGTH);
    }

    #[\Override]
    public function notify(string $chatkey, string $message): void {
        $this->transport->send_text($chatkey, $message);
    }

    #[\Override]
    public function parse_reply(string $payload): ?confirmation_reply {
        if (str_starts_with($payload, self::PAYLOAD_CONFIRM)) {
            return new confirmation_reply(confirmation_service::MODE_BUTTON, substr($payload, strlen(self::PAYLOAD_CONFIRM)));
        }
        if (str_starts_with($payload, self::PAYLOAD_CANCEL)) {
            return new confirmation_reply(confirmation_service::MODE_CANCEL, substr($payload, strlen(self::PAYLOAD_CANCEL)));
        }
        return null;
    }

    /**
     * How a text answers a held action: SÍ (also SI and YES) as the confirm button, NO (also CANCELAR, CANCEL and the
     * cancel button label) as the cancel button.
     *
     * @param string $text Text of the student.
     * @return string|null confirmation_service::MODE_BUTTON, confirmation_service::MODE_CANCEL, or null for any other
     *     text.
     */
    public function text_reply_mode(string $text): ?string {
        $word = \core_text::strtoupper(trim($text));
        if ($word === '') {
            return null;
        }
        if (in_array($word, self::YES, true)) {
            return confirmation_service::MODE_BUTTON;
        }
        $no = array_merge(self::NO, [\core_text::strtoupper(get_string('confirm_btn_no', 'local_jedomi'))]);
        return in_array($word, $no, true) ? confirmation_service::MODE_CANCEL : null;
    }

    #[\Override]
    public function keyword_prompt(): string {
        return get_string('whatsapp_confirm_keyword', 'local_jedomi', self::keyword());
    }

    #[\Override]
    public function pin_prompt(): string {
        return get_string('whatsapp_pin_unavailable', 'local_jedomi');
    }

    /**
     * Message of a held action: its description and data, as the web card shows them, and how to answer it.
     *
     * @param confirmation_card $card Card of the action.
     * @return string WhatsApp text.
     */
    private function text(confirmation_card $card): string {
        $data = $card->card;
        $text = '*' . formatter::escape((string) $data['description']) . '*';
        if ($card->tool === 'send_messages') {
            $text = '*' . formatter::escape(str_replace(
                '{count}',
                (string) $data['count'],
                get_string('confirm_send_bulk', 'local_jedomi')
            )) . '*';
            if ((string) $data['preview'] !== '') {
                $text .= "\n_" . formatter::escape((string) $data['preview']) . '_';
            }
        }
        if ((string) $data['details'] !== '') {
            $text .= "\n" . formatter::escape((string) $data['details']);
        }
        $message = get_string('whatsapp_confirm_action', 'local_jedomi', $text) . "\n" . get_string(
            'whatsapp_confirm_reference',
            'local_jedomi',
            ['ref' => self::reference($card->actionid), 'minutes' => (int) (pending_action_service::EXPIRY / MINSECS)]
        );
        if ($card->askpin) {
            return $message . "\n\n" . $this->pin_prompt();
        }
        if ($card->is_critical()) {
            return $message . "\n\n" . $this->keyword_prompt();
        }
        return $message . "\n\n" . get_string('whatsapp_confirm_reply', 'local_jedomi');
    }

    /**
     * Confirmation word of critical actions: the confirm button label in capitals, as in the web chat and Telegram.
     *
     * @return string
     */
    public static function keyword(): string {
        return \core_text::strtoupper(get_string('confirm_btn_yes', 'local_jedomi'));
    }
}
