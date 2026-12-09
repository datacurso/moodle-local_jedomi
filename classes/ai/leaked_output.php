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

/**
 * Text of the model that must not reach the user: its thinking, and a tool call it wrote as text instead of making it.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class leaked_output {
    /**
     * The text without the thinking blocks some models write between tags, and without an unclosed one.
     *
     * @param string $text Text of the model.
     * @return string The visible text, trimmed.
     */
    public static function strip_thinking(string $text): string {
        $text = preg_replace('#<(think|thinking|reasoning)>.*?</\1>#is', '', $text) ?? $text;
        $text = preg_replace('#<(think|thinking|reasoning)>.*$#is', '', $text) ?? $text;
        return trim($text);
    }

    /**
     * Whether the whole answer is a tool call written as text: a call tag, a call of a tool at the end of the text
     * (alone or after a sentence) or a JSON object that names a tool and its arguments.
     *
     * An answer that only mentions a tool, or shows a function name inside a sentence, is not a call.
     *
     * @param string $text Text of the model.
     * @param string[] $toolnames Names of the tools of Jedomi and of the plugins, offered or not.
     * @return bool
     */
    public static function is_tool_call_text(string $text, array $toolnames): bool {
        $text = trim($text);
        $text = trim(preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $text) ?? $text);
        if ($text === '') {
            return false;
        }
        if (preg_match('/<\s*\|?\s*(?:tool_call|function_call|tool_use|function_calls)\b/i', $text)) {
            return true;
        }
        if ($toolnames !== []) {
            $names = implode('|', array_map(static fn(string $name): string => preg_quote($name, '#'), $toolnames));
            if (preg_match('#(?:^|\n)[ \t]*(?:' . $names . ')[ \t]*\((?:[^()]|\([^()]*\))*\)[ \t]*;?\s*$#', $text)) {
                return true;
            }
        }
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            $name = $decoded['name'] ?? $decoded['tool'] ?? $decoded['function'] ?? null;
            $hasargs = array_key_exists('arguments', $decoded) || array_key_exists('parameters', $decoded)
                || array_key_exists('params', $decoded);
            return is_string($name) && $hasargs && in_array($name, $toolnames, true);
        }
        return false;
    }

    /**
     * Message added to the conversation to ask the model to make the tool call it wrote as text.
     *
     * @return array User message for the AI.
     */
    public static function retry_message(): array {
        return [
            'role' => 'user',
            'content' => 'Your previous answer was a tool call written as text, so it did not run. Make the real tool call,'
                . ' or if you already have the data, answer the last question of the user now in plain text.',
        ];
    }
}
