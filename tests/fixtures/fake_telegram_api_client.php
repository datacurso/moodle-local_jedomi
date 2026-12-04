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

/**
 * Test double for the Telegram Bot API client.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\telegram;

/**
 * Telegram client that records sent messages instead of calling the Bot API.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_telegram_api_client extends api_client {
    /** @var array<int, array{chatid: int|string, text: string, replymarkup: ?array}> Messages sent, in order. */
    public array $sent = [];

    /** @var array<string, string> Content of each file id that download_file() can fetch. */
    public array $files = [];

    /** @var string[] File ids requested through download_file(), in order. */
    public array $downloads = [];

    /** @var string[] Callback query ids answered, in order. */
    public array $answeredcallbacks = [];

    /** @var string[] Chat actions sent (such as "typing"), in order. */
    public array $chatactions = [];

    /** @var array<int, int|null> Timeout of each chat action, in order; null for the default timeout. */
    public array $chatactiontimeouts = [];

    /** @var \Closure|null Called with the chat id and the action on each send_chat_action(); it may throw. */
    public ?\Closure $onchataction = null;

    /** @var array<int, array{chatid: int|string, caption: string, content: string}> Documents sent, in order. */
    public array $documents = [];

    /** @var array<int, array{chatid: int|string, messageid: int, text: string}> Messages edited, in order. */
    public array $edited = [];

    /** @var array<int, array{chatid: int|string, messageid: int}> Messages deleted, in order. */
    public array $deleted = [];

    /** @var bool Whether delete_message() fails. */
    public bool $deletefails = false;

    /** @var callable|null Called with the chat id and the text before each send_message(); it may throw. */
    public $onsend = null;

    /** @var bool Whether send_message() fails as the Bot API does when Telegram is down: it sends nothing and returns false. */
    public bool $sendfails = false;

    /**
     * Use a dummy token so no real bot configuration is needed.
     */
    public function __construct() {
        parent::__construct('test-token');
    }

    #[\Override]
    public function send_message(int|string $chatid, string $text, ?array $replymarkup = null, bool $truncate = false): bool {
        if ($this->onsend !== null) {
            ($this->onsend)($chatid, $text);
        }
        if ($this->sendfails) {
            return false;
        }
        $this->sent[] = ['chatid' => $chatid, 'text' => $text, 'replymarkup' => $replymarkup];
        return true;
    }

    #[\Override]
    public function edit_message_text(int|string $chatid, int $messageid, string $text, ?array $replymarkup = null): bool {
        $this->edited[] = ['chatid' => $chatid, 'messageid' => $messageid, 'text' => $text];
        return true;
    }

    #[\Override]
    public function delete_message(int|string $chatid, int $messageid): bool {
        if ($this->deletefails) {
            return false;
        }
        $this->deleted[] = ['chatid' => $chatid, 'messageid' => $messageid];
        return true;
    }

    #[\Override]
    public function send_document(int|string $chatid, string $filepath, string $caption = ''): bool {
        $this->documents[] = ['chatid' => $chatid, 'caption' => $caption, 'content' => (string) file_get_contents($filepath)];
        return true;
    }

    #[\Override]
    public function answer_callback_query(string $callbackid, string $text = ''): bool {
        $this->answeredcallbacks[] = $callbackid;
        return true;
    }

    #[\Override]
    public function send_chat_action(string $chatid, string $action = 'typing', ?int $timeout = null): bool {
        $this->chatactions[] = $action;
        $this->chatactiontimeouts[] = $timeout;
        if ($this->onchataction !== null) {
            return (bool) ($this->onchataction)($chatid, $action);
        }
        return true;
    }

    #[\Override]
    public function download_file(string $fileid): ?string {
        $this->downloads[] = $fileid;
        if (!array_key_exists($fileid, $this->files)) {
            return null;
        }
        $path = make_request_directory() . '/' . clean_param($fileid, PARAM_FILE);
        file_put_contents($path, $this->files[$fileid]);
        return $path;
    }
}
