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

namespace local_jedomi\whatsapp;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

use local_jedomi\local\secret_store;
use local_jedomi\local\service\whatsapp_link_service;
use local_jedomi\messaging\conversation_engine;

/**
 * Processes one row of the WhatsApp inbox, inline after the early response or from the rescue task.
 *
 * A row is claimed with a conditional update (pending, or processing for longer than LOCK_TTL, to processing) under a
 * lock per row, so the webhook and the rescue task never process it twice. Identity change system messages move the
 * link to the new BSUID here; every other message goes to the message_processor port. A message whose reply changes
 * nothing and could not be sent (reply_not_sent_exception) goes back to pending for another attempt, up to MAX_ATTEMPTS,
 * and then fails for good with an entry in the technical log. Any other error fails the row at once: the processor may
 * have run the AI or a confirmed write already, and running the message again would repeat them. A finished row (done
 * or failed) keeps no payload.
 *
 * While the channel is off (manager::is_enabled(): the switch is off, or the Cloud API data was deleted, which turns it
 * off) no row is claimed: it stays pending with its payload and attempts, so the message of the student is not lost
 * for want of the credentials to answer it, and it is processed once the channel is on again. The cleanup task still
 * removes it after cleanup_whatsapp::INBOX_TTL, as any other row.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inbox_processor {
    /** @var string Stored, waiting to be processed. */
    public const STATUS_PENDING = 'pending';

    /** @var string Taken by a worker. */
    public const STATUS_PROCESSING = 'processing';

    /** @var string Processed. */
    public const STATUS_DONE = 'done';

    /** @var string Not processable, or failed MAX_ATTEMPTS times. */
    public const STATUS_FAILED = 'failed';

    /** @var string The row was processed now. */
    public const RESULT_DONE = 'done';

    /** @var string The row was already finished, or does not exist: nothing to do. */
    public const RESULT_SKIPPED = 'skipped';

    /** @var string Another worker holds the row; try again after LOCK_TTL. */
    public const RESULT_BUSY = 'busy';

    /** @var string Processing failed and the row is pending again for another attempt. */
    public const RESULT_RETRY = 'retry';

    /** @var string The row failed for good. */
    public const RESULT_FAILED = 'failed';

    /** @var string The channel is off: the row was left pending, untouched, until it is on again. */
    public const RESULT_WAITING = 'waiting';

    /** @var int Seconds after which a row left in processing is taken over, as the conversation lock. */
    public const LOCK_TTL = conversation_engine::LOCK_TTL;

    /** @var int Attempts before a row fails for good. */
    public const MAX_ATTEMPTS = 3;

    /** @var string Table of the inbox. */
    private const TABLE = whatsapp_link_service::INBOX_TABLE;

    /**
     * Process a row when it is pending, or processing for longer than LOCK_TTL.
     *
     * @param int $inboxid Row id.
     * @return string One of the RESULT_* constants.
     */
    public function process(int $inboxid): string {
        $lock = self::acquire_lock($inboxid);
        if ($lock === false) {
            return self::RESULT_BUSY;
        }
        try {
            return $this->process_unlocked($inboxid);
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Claim and process a row; the caller holds the lock of the row when one is available.
     *
     * @param int $inboxid Row id.
     * @return string One of the RESULT_* constants.
     */
    private function process_unlocked(int $inboxid): string {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $inboxid]);
        if (!$row || in_array($row->status, [self::STATUS_DONE, self::STATUS_FAILED], true)) {
            return self::RESULT_SKIPPED;
        }
        $now = self::now();
        if ($row->status === self::STATUS_PROCESSING && (int) $row->timeprocessed >= $now - self::LOCK_TTL) {
            return self::RESULT_BUSY;
        }
        if (!manager::is_enabled()) {
            self::log_waiting();
            return self::RESULT_WAITING;
        }
        if ((int) $row->attempts >= self::MAX_ATTEMPTS) {
            $this->finish($inboxid, self::STATUS_FAILED, $now);
            self::log_failed($inboxid, (int) $row->attempts);
            return self::RESULT_FAILED;
        }
        if (!$this->claim($row, $now)) {
            return self::RESULT_BUSY;
        }
        $attempts = (int) $row->attempts + 1;

        $message = self::decode((string) $row->payload);
        if ($message === null) {
            $this->finish($inboxid, self::STATUS_FAILED, $now);
            \local_jedomi_log('WhatsApp inbox: unreadable payload', ['row' => $inboxid]);
            return self::RESULT_FAILED;
        }

        try {
            if ($message->is_identity_change()) {
                whatsapp_link_service::apply_identity_change(
                    $message->previousbsuid,
                    $message->bsuid,
                    $message->newwaid,
                    $message->systemtype === inbound::NUMBER_CHANGED
                );
            } else {
                self::message_processor()->process($message);
            }
        } catch (\Throwable $e) {
            \local_jedomi_log('WhatsApp inbox: processing failed', [
                'row' => $inboxid,
                'attempt' => $attempts,
                // Under "class", not "error": the log redacts an "error" value, which would hide the class too.
                'class' => \local_jedomi\local\safe_error::describe($e),
                'where' => \local_jedomi\local\safe_error::where($e),
            ]);
            if (!$e instanceof reply_not_sent_exception || $attempts >= self::MAX_ATTEMPTS) {
                $this->finish($inboxid, self::STATUS_FAILED, self::now());
                self::log_failed($inboxid, $attempts);
                return self::RESULT_FAILED;
            }
            $DB->set_field(self::TABLE, 'status', self::STATUS_PENDING, ['id' => $inboxid]);
            return self::RESULT_RETRY;
        }

        $this->finish($inboxid, self::STATUS_DONE, self::now());
        return self::RESULT_DONE;
    }

    /**
     * Take a row with a conditional update: pending, or processing since before LOCK_TTL, becomes processing.
     *
     * @param \stdClass $row Row as read.
     * @param int $now Current time.
     * @return bool Whether this worker took it.
     */
    private function claim(\stdClass $row, int $now): bool {
        global $DB;
        $DB->execute(
            'UPDATE {' . self::TABLE . '}
                SET status = :processing, attempts = :attempts, timeprocessed = :now
              WHERE id = :id AND attempts = :previous
                AND (status = :pending OR (status = :stale AND timeprocessed < :cutoff))',
            [
                'processing' => self::STATUS_PROCESSING,
                'attempts' => (int) $row->attempts + 1,
                'now' => $now,
                'id' => $row->id,
                'previous' => (int) $row->attempts,
                'pending' => self::STATUS_PENDING,
                'stale' => self::STATUS_PROCESSING,
                'cutoff' => $now - self::LOCK_TTL,
            ]
        );
        $claimed = $DB->get_record(self::TABLE, ['id' => $row->id], 'status, attempts, timeprocessed');
        return $claimed
            && $claimed->status === self::STATUS_PROCESSING
            && (int) $claimed->attempts === (int) $row->attempts + 1
            && (int) $claimed->timeprocessed === $now;
    }

    /**
     * Finish a row and blank its payload, so no message stays stored after it is handled.
     *
     * @param int $inboxid Row id.
     * @param string $status STATUS_DONE or STATUS_FAILED.
     * @param int $now Current time.
     */
    private function finish(int $inboxid, string $status, int $now): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $inboxid, 'status' => $status, 'payload' => '',
            'timeprocessed' => $now]);
    }

    /**
     * Log how many rows wait for the channel to be on again; no row content is logged.
     */
    private static function log_waiting(): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal([self::STATUS_PENDING, self::STATUS_PROCESSING]);
        \local_jedomi_log('WhatsApp inbox: channel off, rows wait', [
            'waiting' => $DB->count_records_select(self::TABLE, "status {$insql}", $params),
        ]);
    }

    /**
     * Log a row that failed for good, by its id and attempts only: the message is never logged.
     *
     * @param int $inboxid Row id.
     * @param int $attempts Attempts made.
     */
    private static function log_failed(int $inboxid, int $attempts): void {
        \local_jedomi_log('WhatsApp inbox: message failed for good', ['row' => $inboxid, 'attempts' => $attempts]);
    }

    /**
     * The message stored in an encrypted payload.
     *
     * @param string $payload Stored payload.
     * @return inbound|null Null when it cannot be decrypted or parsed.
     */
    private static function decode(string $payload): ?inbound {
        try {
            $data = json_decode(secret_store::decrypt($payload), true);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($data) || !is_array($data['message'] ?? null)) {
            return null;
        }
        $contact = is_array($data['contact'] ?? null) ? [$data['contact']] : [];
        return inbound_parser::parse($data['message'], $contact);
    }

    /**
     * The message processor registered in the container, or the chat_processor of the channel.
     *
     * @return message_processor
     */
    private static function message_processor(): message_processor {
        $container = \core\di::get_container();
        return $container->has(message_processor::class)
            ? $container->get(message_processor::class)
            : new chat_processor();
    }

    /**
     * Take the lock of a row.
     *
     * @param int $inboxid Row id.
     * @return \core\lock\lock|false|null The lock, false when another process holds it, null when no lock factory is
     *     available (the conditional update still keeps a second worker out).
     */
    private static function acquire_lock(int $inboxid) {
        try {
            $factory = \core\lock\lock_config::get_lock_factory('local_jedomi_whatsapp_inbox');
            return $factory->get_lock('inbox_' . $inboxid, 0) ?: false;
        } catch (\Throwable $e) {
            \local_jedomi_log('WhatsApp inbox: lock not available (' . get_class($e) . ')');
            return null;
        }
    }

    /**
     * Current time on the Moodle clock.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
