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
 * Figures in an answer that no data tool gave in this question (3279).
 *
 * A model that answers a follow-up for another group or period from the figures of an earlier answer, or from nothing,
 * gives figures the report does not show. The web chat asks once for the tool call; a second answer with figures that
 * are still not in a tool answer is replaced by a message, so no invented figure reaches the user.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class figure_check {
    /**
     * The percentages and the counts of students an answer states, as plain numbers ("55", "8").
     *
     * @param string $text Answer of the model.
     * @return string[] Numbers, with a dot as the decimal separator, without repeats.
     */
    public static function figures(string $text): array {
        $found = [];
        $patterns = [
            '/(?<![\d.,])(\d{1,3}(?:[.,]\d+)?)\s*%/u',
            '/(?<![\d.,])(\d+)\s+(?:estudiantes|alumnos|students)\b/iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[1] as $number) {
                    $found[] = str_replace(',', '.', $number);
                }
            }
        }
        return array_values(array_unique($found));
    }

    /**
     * The hours of the day an answer states ("15:00", "a las 14 h"), as plain numbers ("15", "14").
     *
     * @param string $text Answer of the model.
     * @return string[] Hours without repeats.
     */
    public static function times(string $text): array {
        $found = [];
        $patterns = [
            '/(?<![\d:.,])(\d{1,2}):\d{2}(?![\d:])/u',
            '/(?<![\d:.,])(\d{1,2})\s*(?:h|hs|horas)\b/iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[1] as $hour) {
                    $found[] = (string) (int) $hour;
                }
            }
        }
        return array_values(array_unique($found));
    }

    /**
     * The figures and hours of an answer that appear in none of the answers of the tools of the question.
     *
     * @param string $text Answer of the model.
     * @param string[] $results Raw answers (JSON) of the tools run in this question.
     * @return string[] Figures nobody gave; empty when every figure comes from a tool answer or there is none.
     */
    public static function ungrounded(string $text, array $results): array {
        $joined = implode("\n", $results);
        $missing = [];
        foreach (self::figures($text) as $number) {
            if (!preg_match('/(?<![\d.])' . preg_quote($number, '/') . '(?![\d])/', $joined)) {
                $missing[] = $number;
            }
        }
        foreach (self::times($text) as $hour) {
            if (!preg_match('/"hour"\s*:\s*' . preg_quote($hour, '/') . '(?![\d])/', $joined)) {
                $missing[] = $hour;
            }
        }
        return array_values(array_unique($missing));
    }

    /**
     * The data of an answer of a tool: the text inside the {"result": "..."} wrapper of ws_execute, or the answer itself.
     *
     * @param string $result Answer of a tool, as given to the model.
     * @return string
     */
    public static function data_of(string $result): string {
        $decoded = json_decode($result, true);
        if (is_array($decoded) && array_keys($decoded) === ['result'] && is_string($decoded['result'])) {
            return $decoded['result'];
        }
        return $result;
    }

    /**
     * Whether an answer is an error of the tool: a JSON object with an "error" key.
     *
     * @param string $result Answer of a tool.
     * @return bool
     */
    public static function is_error(string $result): bool {
        $decoded = json_decode($result, true);
        return is_array($decoded) && array_key_exists('error', $decoded);
    }

    /**
     * Whether every data answer of the question says that no student had activity in the period (3383).
     *
     * An answer says it with `meta.nodata`, or, the overview, with `activestudents` 0. Then any count of students or
     * percentage in the answer of the model is wrong: the population the report counts is not who took part.
     *
     * @param string[] $results Raw answers (JSON) of the tools run in this question.
     * @return bool False when there is no answer, one cannot be read or one of them has activity.
     */
    public static function no_activity(array $results): bool {
        if ($results === []) {
            return false;
        }
        foreach ($results as $result) {
            $data = json_decode($result, true);
            if (!is_array($data)) {
                return false;
            }
            $nodata = !empty($data['meta']['nodata']);
            $nobody = array_key_exists('activestudents', $data) && $data['activestudents'] === 0;
            if (!$nodata && !$nobody) {
                return false;
            }
        }
        return true;
    }

    /**
     * Message added to the conversation to ask for the answer without figures when nobody had activity.
     *
     * @return array User message for the AI.
     */
    public static function no_activity_retry_message(): array {
        return [
            'role' => 'user',
            'content' => 'Your previous answer has figures, but the tools say that no student had any activity in'
                . ' that period, so it was not shown. The students the report counts (meta.population, studentscounted) are not'
                . ' participants. Answer again, in the language of the user, saying that no student had activity in the'
                . ' period, and give no count of students and no percentage.',
        ];
    }

    /**
     * Message added to the conversation to ask for the tool call behind the figures.
     *
     * @return array User message for the AI.
     */
    public static function retry_message(): array {
        return [
            'role' => 'user',
            'content' => 'Your previous answer has figures that no data tool gave for this question, so it was not shown.'
                . ' Call the tool now with the group and the period of the last question of the user (find the group id with the'
                . ' group list first), and answer only with what it returns. If the group does not exist, or the tool says'
                . ' there is no data, say so and give no figure.',
        ];
    }
}
