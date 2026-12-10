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

namespace local_jedomi\agent;

/**
 * An agent run refused by the request limit of the AI provider.
 *
 * It is not a failure of the agent: the run waits for the window of the limit to reopen, and it does not count towards
 * the failures that disable an agent.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_rate_limited extends run_failure {
    /** @var int Moment (unix time) the limit allows a new question; 0 when the refusal gave no time. */
    public readonly int $resetat;

    /**
     * Constructor.
     *
     * @param string $message Message for the user, with the time to try again.
     * @param int $resetat Moment (unix time) the limit allows a new question; 0 when unknown.
     */
    public function __construct(string $message, int $resetat) {
        parent::__construct($message);
        $this->resetat = $resetat;
    }

    /**
     * Failure to throw for an AI error of a run: a wait for the limit window, or a plain run failure.
     *
     * @param \Throwable $e Failure raised by the AI client.
     * @param string $message Message of the user for that failure.
     * @return run_failure
     */
    public static function for_ai_error(\Throwable $e, string $message): run_failure {
        if (\local_jedomi\ai\error_message::from_exception($e)['code'] === \local_jedomi\ai\error_message::CODE_RATE_LIMITED) {
            return new self($message, \local_jedomi\ai\error_message::retry_time($e));
        }
        return new run_failure($message);
    }
}
