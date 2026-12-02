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

/**
 * A reply that changes nothing could not be sent: the message is not marked processed, so the inbox tries it again
 * (inbox_processor::MAX_ATTEMPTS) and then fails it for good with an entry in the technical log. It carries no text,
 * recipient nor detail of Meta, which the replier already logged without personal data.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reply_not_sent_exception extends \RuntimeException {
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct('WhatsApp reply not sent');
    }
}
