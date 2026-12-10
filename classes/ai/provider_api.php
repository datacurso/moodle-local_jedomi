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

use local_jedomi\datacurso\ai_services_api;

/**
 * Datacurso AI services client of the AI calls: a total request timeout and the heartbeat of the web chat.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_api extends ai_services_api {
    /** @var int Total request timeout, in seconds. */
    private int $timeout;

    /**
     * Constructor.
     *
     * @param int $timeout Total request timeout, in seconds.
     */
    public function __construct(int $timeout) {
        parent::__construct();
        $this->timeout = max(1, $timeout);
    }

    /**
     * POST a JSON request to a route that answers audio, and return the audio.
     *
     * @param string $path Route of the AI service.
     * @param array $body JSON body; the client adds the site, the pseudonymised user, the time zone and the language.
     * @return string Audio bytes of the answer.
     * @throws \moodle_exception Datacurso errors, or ai_error_invalidanswer when a successful answer has no audio.
     */
    public function request_audio(string $path, array $body): string {
        $audio = $this->request_raw('POST', $path, $body);
        json_decode($audio);
        if ($audio === '' || json_last_error() === JSON_ERROR_NONE) {
            // A JSON answer (or no body at all) carries no audio.
            throw new \moodle_exception('ai_error_invalidanswer', 'local_jedomi');
        }
        return $audio;
    }

    #[\Override]
    protected function get_timeout(): int {
        return $this->timeout;
    }

    #[\Override]
    protected function create_curl(bool $ignoresecurity = false): \curl {
        $curl = parent::create_curl($ignoresecurity);
        // While a question waits, the progress of the request sends its signals of life ({@see heartbeat}).
        $curl->setopt(heartbeat::curl_options());
        return $curl;
    }
}
