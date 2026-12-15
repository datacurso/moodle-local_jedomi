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
 * The read-only search of the course catalogue behind the course_catalogue tool.
 *
 * It lists only what an anonymous visitor could see on the site: visible courses of visible categories, and only when
 * the user may view the course list. It never enrols anybody and returns no data of people (no teachers, no
 * participants) and no enrolment key, only whether a key is needed.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_catalogue {
    /** @var int Courses returned when the limit is not given. */
    public const DEFAULT_LIMIT = 10;

    /** @var int Most courses a call returns. */
    public const MAX_LIMIT = 25;

    /** @var int Days ahead a course start counts as upcoming when the setting is not set. */
    public const DEFAULT_UPCOMING_DAYS = 90;

    /** @var int Longest upcoming window, in days. */
    public const MAX_UPCOMING_DAYS = 730;

    /** @var int Characters of the summary of a course. */
    private const SUMMARY_LENGTH = 400;

    /**
     * Days ahead a course start counts as upcoming (setting catalogue_upcoming_days).
     *
     * @return int
     */
    public static function upcoming_days(): int {
        $days = (int) get_config('local_jedomi', 'catalogue_upcoming_days');
        return $days < 1 ? self::DEFAULT_UPCOMING_DAYS : min(self::MAX_UPCOMING_DAYS, $days);
    }

    /**
     * Search the catalogue as the current user.
     *
     * @param string $query Interest keywords; empty for no text filter.
     * @param bool $upcomingonly Only courses that start within the upcoming window.
     * @param string $category Part of the name of a category; empty for any.
     * @param int $limit Courses to return, kept within 1 and MAX_LIMIT.
     * @return array{total_matching: int, courses: array[]}
     */
    public static function search(string $query = '', bool $upcomingonly = false, string $category = '', int $limit = self::DEFAULT_LIMIT): array {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $now = time();
        $until = $now + self::upcoming_days() * DAYSECS;
        $terms = self::terms($query);
        $category = \core_text::strtolower(trim($category));

        $tags = $terms ? self::tags_by_course() : [];
        $matches = [];
        foreach (self::candidates() as $course) {
            if (!\core_course_category::can_view_course_info($course)) {
                continue;
            }
            if ($category !== '' && !str_contains(\core_text::strtolower($course->categoryname), $category)) {
                continue;
            }
            if ($upcomingonly && !($course->startdate > $now && $course->startdate <= $until)) {
                continue;
            }
            $score = 0;
            if ($terms) {
                $score = self::score($course, $terms, $tags[(int) $course->id] ?? []);
                if ($score === 0) {
                    continue;
                }
            }
            $matches[] = [$score, $course];
        }

        usort($matches, static function (array $a, array $b) use ($upcomingonly): int {
            if ($a[0] !== $b[0]) {
                return $b[0] <=> $a[0];
            }
            if ($upcomingonly) {
                return $a[1]->startdate <=> $b[1]->startdate;
            }
            return $a[1]->sortorder <=> $b[1]->sortorder;
        });

        $courses = [];
        foreach (array_slice($matches, 0, $limit) as [, $course]) {
            $courses[] = self::describe($course, $now, $until);
        }
        return ['total_matching' => count($matches), 'courses' => $courses];
    }

    /**
     * Visible courses of visible categories, without the site course.
     *
     * @return \stdClass[]
     */
    private static function candidates(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT c.id, c.category, c.fullname, c.shortname, c.summary, c.summaryformat, c.startdate, c.enddate,
                    c.visible, c.sortorder, cc.name AS categoryname
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE c.id <> :siteid AND c.visible = 1 AND cc.visible = 1
           ORDER BY c.sortorder",
            ['siteid' => SITEID]
        );
    }

    /**
     * Tag names of the courses.
     *
     * @return array<int, string[]>
     */
    private static function tags_by_course(): array {
        global $DB;
        $records = $DB->get_records_sql(
            "SELECT ti.id, ti.itemid, t.rawname
               FROM {tag_instance} ti
               JOIN {tag} t ON t.id = ti.tagid
              WHERE ti.component = :component AND ti.itemtype = :itemtype",
            ['component' => 'core', 'itemtype' => 'course']
        );
        $tags = [];
        foreach ($records as $record) {
            $tags[(int) $record->itemid][] = $record->rawname;
        }
        return $tags;
    }

    /**
     * Words of the query, lower case.
     *
     * @param string $query Interest keywords.
     * @return string[]
     */
    private static function terms(string $query): array {
        $words = preg_split('/[\s,;]+/u', \core_text::strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_filter($words, static fn(string $word): bool => \core_text::strlen($word) >= 2)));
    }

    /**
     * Relevance of a course for the terms: name and short name weigh more than category and tags, and these more than
     * the summary.
     *
     * @param \stdClass $course Course record with its category name.
     * @param string[] $terms Terms of the query.
     * @param string[] $tags Tag names of the course.
     * @return int
     */
    private static function score(\stdClass $course, array $terms, array $tags): int {
        $name = \core_text::strtolower($course->fullname . ' ' . $course->shortname);
        $category = \core_text::strtolower($course->categoryname . ' ' . implode(' ', $tags));
        $summary = \core_text::strtolower(strip_tags((string) $course->summary));
        $score = 0;
        foreach ($terms as $term) {
            $score += (str_contains($name, $term) ? 3 : 0) + (str_contains($category, $term) ? 2 : 0)
                + (str_contains($summary, $term) ? 1 : 0);
        }
        return $score;
    }

    /**
     * The public description of a course.
     *
     * @param \stdClass $course Course record with its category name.
     * @param int $now Current time.
     * @param int $until End of the upcoming window.
     * @return array
     */
    private static function describe(\stdClass $course, int $now, int $until): array {
        $context = \context_course::instance($course->id);
        $enrolment = self::enrolment((int) $course->id, $now);
        return [
            'id' => (int) $course->id,
            'fullname' => format_string($course->fullname, true, ['context' => $context]),
            'shortname' => format_string($course->shortname, true, ['context' => $context]),
            'category' => format_string($course->categoryname, true, ['context' => $context]),
            'summary' => self::summary($course, $context),
            'startdate' => self::date((int) $course->startdate),
            'enddate' => self::date((int) $course->enddate),
            'is_upcoming' => $course->startdate > $now && $course->startdate <= $until,
            'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'enrol_url' => (new \moodle_url('/enrol/index.php', ['id' => $course->id]))->out(false),
            'enrolment' => $enrolment,
            'modality' => self::modality($enrolment),
        ];
    }

    /**
     * Plain text summary of a course, trimmed.
     *
     * @param \stdClass $course Course record.
     * @param \context $context Course context.
     * @return string
     */
    private static function summary(\stdClass $course, \context $context): string {
        $text = format_text((string) $course->summary, (int) $course->summaryformat, ['context' => $context]);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return \core_text::strlen($text) > self::SUMMARY_LENGTH
            ? rtrim(\core_text::substr($text, 0, self::SUMMARY_LENGTH)) . '...'
            : $text;
    }

    /**
     * ISO date of a timestamp, or null when it is not set.
     *
     * @param int $time Timestamp.
     * @return string|null
     */
    private static function date(int $time): ?string {
        return $time > 0 ? date('Y-m-d', $time) : null;
    }

    /**
     * The enabled enrolment methods of a course: whether each is open now, its dates and whether it asks for a key
     * (never the key itself).
     *
     * @param int $courseid Course.
     * @param int $now Current time.
     * @return array[]
     */
    private static function enrolment(int $courseid, int $now): array {
        global $CFG;
        require_once($CFG->libdir . '/enrollib.php');

        $methods = [];
        foreach (enrol_get_instances($courseid, true) as $instance) {
            $start = (int) ($instance->enrolstartdate ?? 0);
            $end = (int) ($instance->enrolenddate ?? 0);
            $haskey = $instance->enrol === 'self' || $instance->enrol === 'guest' ? !empty($instance->password) : false;
            switch ($instance->enrol) {
                case 'self':
                    $method = 'self';
                    $open = !empty($instance->customint6) && ($start == 0 || $start <= $now) && ($end == 0 || $end >= $now);
                    break;
                case 'guest':
                    $method = 'guest';
                    $open = true;
                    break;
                case 'manual':
                    $method = 'manual';
                    $open = false;
                    break;
                default:
                    $method = 'other';
                    $open = false;
            }
            $methods[] = [
                'method' => $method,
                'label' => match ($method) {
                    'self' => get_string('catalogue_label_self', 'local_jedomi'),
                    'guest' => get_string('catalogue_label_guest', 'local_jedomi'),
                    'manual' => get_string('catalogue_label_manual', 'local_jedomi'),
                    default => get_string('catalogue_label_other', 'local_jedomi'),
                },
                'open' => $open,
                'enrol_start' => $method === 'self' ? self::date($start) : null,
                'enrol_end' => $method === 'self' ? self::date($end) : null,
                'key_required' => $haskey,
            ];
        }
        return $methods;
    }

    /**
     * Plain-language summary of how a user can get into a course.
     *
     * @param array[] $enrolment Enrolment methods of the course.
     * @return string
     */
    private static function modality(array $enrolment): string {
        $open = array_filter($enrolment, static fn(array $m): bool => $m['method'] === 'self' && $m['open']);
        $self = array_filter($enrolment, static fn(array $m): bool => $m['method'] === 'self');
        $methods = array_column($enrolment, 'method');
        if ($open) {
            return in_array(true, array_column($open, 'key_required'), true)
                ? get_string('catalogue_modality_selfkey', 'local_jedomi')
                : get_string('catalogue_modality_selfopen', 'local_jedomi');
        }
        if ($self) {
            return get_string('catalogue_modality_selfclosed', 'local_jedomi');
        }
        if (in_array('guest', $methods, true)) {
            return get_string('catalogue_modality_guest', 'local_jedomi');
        }
        if (in_array('manual', $methods, true)) {
            return get_string('catalogue_modality_managed', 'local_jedomi');
        }
        return get_string('catalogue_modality_none', 'local_jedomi');
    }
}
