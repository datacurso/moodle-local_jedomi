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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\ai;

/**
 * The answers of the tools of one question, as the check of the figures reads them (see {@see figure_check}).
 *
 * The check applies to the figures of an answer that comes after a data tool of the question answered: a web service
 * (ws_execute) or a tool of a plugin. Those answers say what the figures are about; the figures of the answer must be in
 * the answers of the question, whichever tool gave them. An answer that is an error never counts as data, and a question
 * with no data tool answer is not checked.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class figure_turn {
    /** @var string[] Answers (JSON) of the data tools of the question. */
    private array $data = [];

    /** @var string[] Answers (JSON) of every tool of the question. */
    private array $all = [];

    /**
     * Keep the answer of a tool run in the question.
     *
     * @param string $name Tool name as the model called it.
     * @param string $result Answer of the tool, as given to the model.
     * @param bool $isdata Whether the tool is a data tool (a web service or a plugin tool).
     * @return void
     */
    public function record(string $name, string $result, bool $isdata): void {
        $answer = figure_check::data_of($result);
        $this->all[] = $answer;
        if ($isdata && !figure_check::is_error($answer)) {
            $this->data[] = $answer;
        }
    }

    /**
     * Whether a data tool answered in this question, so the figures of the answer are checked.
     *
     * @return bool
     */
    public function active(): bool {
        return $this->data !== [];
    }

    /**
     * Figures of an answer that no tool of the question gave; none while the check is off.
     *
     * @param string $text Answer of the model.
     * @return string[]
     */
    public function ungrounded(string $text): array {
        if (!$this->active()) {
            return [];
        }
        return figure_check::ungrounded($text, $this->all);
    }

    /**
     * Whether every data answer of the question says nobody had activity.
     *
     * @return bool
     */
    public function no_activity(): bool {
        return figure_check::no_activity($this->data);
    }
}
