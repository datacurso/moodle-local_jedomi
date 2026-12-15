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

namespace local_jedomi\local;

/**
 * FAQ of the orientation chat, read from a Moodle glossary, plus the support channels of the site.
 *
 * The glossary is a normal activity (decision D2): the administrator picks it in the General tab, usually a glossary on
 * the front page so that visitors can read it. Only approved entries are searched, and only when the session user (a
 * visitor included) could open the glossary: its module must be visible, the course reachable and the user must hold
 * mod/glossary:view in it. Otherwise only the free text of the support_channels setting is returned.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class faq {
    /** @var int Entries returned when the caller gives no limit. */
    public const DEFAULT_LIMIT = 5;

    /** @var int Most entries a call returns. */
    public const MAX_LIMIT = 10;

    /** @var int Characters of the answer of an entry. */
    public const ANSWER_LENGTH = 800;

    /** @var int Characters of the support channels setting. */
    public const SUPPORT_CHANNELS_MAX = 2000;

    /** @var int Glossary entries read per call; a FAQ glossary is small. */
    private const MAX_ENTRIES = 500;

    /** @var string[] Fragments of a category name that mark the entries as support channels. */
    private const CHANNEL_CATEGORY_HINTS = ['canal', 'support', 'soporte'];

    /**
     * Course module id of the glossary used as the FAQ source; 0 when none.
     *
     * @return int
     */
    public static function glossary_cmid(): int {
        return max(0, (int) get_config('local_jedomi', 'faq_glossary_cmid'));
    }

    /**
     * Free text with the support channels of the site (setting support_channels).
     *
     * @return string
     */
    public static function support_channels_text(): string {
        return self::clean_support_channels((string) get_config('local_jedomi', 'support_channels'));
    }

    /**
     * Clean the support channels text: tags removed, trimmed and capped.
     *
     * @param string $text Raw text.
     * @return string
     */
    public static function clean_support_channels(string $text): string {
        $text = trim(strip_tags($text));
        return \core_text::substr($text, 0, self::SUPPORT_CHANNELS_MAX);
    }

    /**
     * Whether a course module id is a glossary that exists.
     *
     * @param int $cmid Course module.
     * @return bool
     */
    public static function is_glossary_cmid(int $cmid): bool {
        global $DB;
        $sql = "SELECT cm.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'glossary'
                 WHERE cm.id = :cmid AND cm.deletioninprogress = 0";
        return $DB->record_exists_sql($sql, ['cmid' => $cmid]);
    }

    /**
     * The glossaries of the site, to choose the FAQ source.
     *
     * @return array<int, string> Course module id => "Course: glossary".
     */
    public static function glossary_options(): array {
        global $DB;
        $sql = "SELECT cm.id AS cmid, g.name AS glossaryname, c.shortname, c.id AS courseid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'glossary'
                  JOIN {glossary} g ON g.id = cm.instance
                  JOIN {course} c ON c.id = cm.course
                 WHERE cm.deletioninprogress = 0
              ORDER BY c.sortorder, g.name, cm.id";
        $options = [];
        foreach ($DB->get_records_sql($sql) as $row) {
            $coursename = (int) $row->courseid === (int) SITEID ? get_string('frontpage', 'admin') : format_string($row->shortname);
            $options[(int) $row->cmid] = $coursename . ': ' . format_string($row->glossaryname);
        }
        return $options;
    }

    /**
     * Search the FAQ as the session user.
     *
     * @param string $query Words of the question.
     * @param int $limit Entries to return, kept within 1 and MAX_LIMIT.
     * @return array{entries: array[], support_channels: array{entries: array[], text: string}}
     */
    public static function search(string $query, int $limit = self::DEFAULT_LIMIT): array {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $result = ['entries' => [], 'support_channels' => ['entries' => [], 'text' => self::support_channels_text()]];
        $glossary = self::readable_glossary();
        if ($glossary === null) {
            return $result;
        }
        [$entries, $channels] = self::load_entries($glossary);
        $result['support_channels']['entries'] = array_map(
            static fn(array $entry): array => ['concept' => $entry['concept'], 'answer' => $entry['answer']],
            array_slice($channels, 0, self::MAX_LIMIT)
        );

        $terms = self::terms($query);
        if (!$terms) {
            return $result;
        }
        $scored = [];
        foreach ($entries as $entry) {
            $score = self::score($entry, $terms);
            if ($score > 0) {
                $scored[] = ['score' => $score, 'entry' => $entry];
            }
        }
        usort($scored, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: strcmp($a['entry']['concept'], $b['entry']['concept']);
        });
        foreach (array_slice($scored, 0, $limit) as $item) {
            $entry = $item['entry'];
            $result['entries'][] = [
                'concept' => $entry['concept'],
                'answer' => $entry['answer'],
                'category' => $entry['category'],
            ];
        }
        return $result;
    }

    /**
     * The configured glossary when the session user can open it.
     *
     * @return \stdClass|null Record with id (glossary), cmid and context, or null.
     */
    private static function readable_glossary(): ?\stdClass {
        global $DB, $USER;
        $cmid = self::glossary_cmid();
        if ($cmid < 1 || !self::is_glossary_cmid($cmid)) {
            return null;
        }
        $cm = get_coursemodule_from_id('glossary', $cmid);
        if (!$cm) {
            return null;
        }
        $course = $DB->get_record('course', ['id' => $cm->course]);
        if (!$course) {
            return null;
        }
        // The front page is open to everybody; any other course needs enrolment or guest access.
        if ((int) $course->id !== (int) SITEID && !can_access_course($course)) {
            return null;
        }
        $cminfo = get_fast_modinfo($course, (int) ($USER->id ?? 0))->get_cm($cmid);
        $context = \context_module::instance($cmid);
        if (!$cminfo->uservisible || !has_capability('mod/glossary:view', $context)) {
            return null;
        }
        return (object) ['id' => (int) $cm->instance, 'cmid' => $cmid, 'context' => $context];
    }

    /**
     * Approved entries of a glossary, split into FAQ entries and support channel entries.
     *
     * @param \stdClass $glossary Glossary from {@see self::readable_glossary()}.
     * @return array{0: array[], 1: array[]} FAQ entries and channel entries.
     */
    private static function load_entries(\stdClass $glossary): array {
        global $DB;
        $records = $DB->get_records(
            'glossary_entries',
            ['glossaryid' => $glossary->id, 'approved' => 1],
            'concept ASC',
            'id, concept, definition, definitionformat',
            0,
            self::MAX_ENTRIES
        );
        if (!$records) {
            return [[], []];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
        $aliases = [];
        foreach ($DB->get_records_select('glossary_alias', "entryid {$insql}", $params) as $alias) {
            $aliases[(int) $alias->entryid][] = (string) $alias->alias;
        }
        $categories = [];
        $channelids = [];
        $sql = "SELECT ec.id, ec.entryid, gc.name
                  FROM {glossary_entries_categories} ec
                  JOIN {glossary_categories} gc ON gc.id = ec.categoryid AND gc.glossaryid = :glossaryid
                 WHERE ec.entryid {$insql}";
        foreach ($DB->get_records_sql($sql, ['glossaryid' => $glossary->id] + $params) as $row) {
            $name = format_string($row->name, true, ['context' => $glossary->context]);
            $categories[(int) $row->entryid][] = $name;
            if (self::is_channel_category($name)) {
                $channelids[(int) $row->entryid] = true;
            }
        }

        $entries = [];
        $channels = [];
        foreach ($records as $record) {
            $entry = [
                'concept' => trim(strip_tags(format_string($record->concept, true, ['context' => $glossary->context]))),
                'answer' => self::plain_text($record->definition, (int) $record->definitionformat, $glossary->context),
                'category' => implode(', ', $categories[(int) $record->id] ?? []),
                'aliases' => $aliases[(int) $record->id] ?? [],
            ];
            if (isset($channelids[(int) $record->id])) {
                $channels[] = $entry;
            } else {
                $entries[] = $entry;
            }
        }
        return [$entries, $channels];
    }

    /**
     * Whether a glossary category groups support channels, by its name.
     *
     * @param string $name Category name.
     * @return bool
     */
    private static function is_channel_category(string $name): bool {
        $name = \core_text::strtolower($name);
        foreach (self::CHANNEL_CATEGORY_HINTS as $hint) {
            if (str_contains($name, $hint)) {
                return true;
            }
        }
        return false;
    }

    /**
     * A definition as plain text of at most ANSWER_LENGTH characters.
     *
     * @param string $definition Stored definition.
     * @param int $format Text format.
     * @param \context $context Context of the glossary.
     * @return string
     */
    private static function plain_text(string $definition, int $format, \context $context): string {
        $html = format_text($definition, $format, ['context' => $context, 'para' => false]);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return \core_text::substr($text, 0, self::ANSWER_LENGTH);
    }

    /**
     * Search terms of a question: lowercase words of at least 3 characters, without duplicates.
     *
     * @param string $query Question.
     * @return string[]
     */
    private static function terms(string $query): array {
        $words = preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($words, static fn(string $w): bool => \core_text::strlen($w) >= 3)));
    }

    /**
     * Score an entry: a term in the concept counts 5, in an alias 3 and in the definition 1.
     *
     * @param array $entry Entry.
     * @param string[] $terms Search terms.
     * @return int
     */
    private static function score(array $entry, array $terms): int {
        $concept = \core_text::strtolower($entry['concept']);
        $aliases = \core_text::strtolower(implode(' ', $entry['aliases']));
        $answer = \core_text::strtolower($entry['answer']);
        $score = 0;
        foreach ($terms as $term) {
            $score += str_contains($concept, $term) ? 5 : 0;
            $score += str_contains($aliases, $term) ? 3 : 0;
            $score += str_contains($answer, $term) ? 1 : 0;
        }
        return $score;
    }
}
