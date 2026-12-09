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

namespace local_jedomi\local;

/**
 * How strictly Jedomi answers from the content of a course (3486).
 *
 * Three levels: "course only" (answer only from the course), "course first" (the course first, with a notice when the
 * answer is general knowledge) and "open" (no limit, no notice). The site has a default; each course may override it.
 * Both are stored in the plugin configuration, so no table is needed: the site default in "adherence_default" and the
 * overrides as a JSON map course id => level in "adherence_course_levels".
 *
 * The level applies only to users who cannot edit the course (students); teachers and managers use Jedomi to run the
 * course and are not limited. It is enforced by the web chat handler: the temperature of the AI call, the marker the
 * instructions ask the AI to write when the answer is not from the course, and the notice or message the code adds.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_adherence {
    /** @var string Answer only from the content of the course. */
    public const COURSE_ONLY = 'course_only';

    /** @var string Course first; general knowledge is allowed with a notice. */
    public const COURSE_FIRST = 'course_first';

    /** @var string No limit and no notice. */
    public const OPEN = 'open';

    /** @var string[] Levels that exist, from the strictest. */
    public const LEVELS = [self::COURSE_ONLY, self::COURSE_FIRST, self::OPEN];

    /** @var string Level of a site with nothing saved. */
    public const DEFAULT_LEVEL = self::COURSE_FIRST;

    /** @var string Mark the AI writes when its answer does not come from the course. */
    public const MARKER = '[[NOT_FROM_COURSE]]';

    /** @var string Capability of the users who manage the course: they are not limited and set its level. */
    public const MANAGE_CAPABILITY = 'moodle/course:update';

    /** @var array<string, float> Temperature of the AI call for each level. */
    private const TEMPERATURES = [self::COURSE_ONLY => 0.2, self::COURSE_FIRST => 0.4, self::OPEN => 0.7];

    /**
     * Level of the site for the courses without their own.
     *
     * @return string One of {@see self::LEVELS}; the default level when nothing valid is saved.
     */
    public static function site_default(): string {
        $saved = (string) get_config('local_jedomi', 'adherence_default');
        return in_array($saved, self::LEVELS, true) ? $saved : self::DEFAULT_LEVEL;
    }

    /**
     * Save the level of the site.
     *
     * @param string $level One of {@see self::LEVELS}.
     * @throws \invalid_parameter_exception When the level does not exist.
     */
    public static function save_site_default(string $level): void {
        self::require_valid($level);
        set_config('adherence_default', $level, 'local_jedomi');
    }

    /**
     * Level of a course: its own, or the one of the site.
     *
     * @param int $courseid Course id.
     * @return string One of {@see self::LEVELS}.
     */
    public static function for_course(int $courseid): string {
        return self::course_override($courseid) ?? self::site_default();
    }

    /**
     * Level a course sets for itself.
     *
     * @param int $courseid Course id.
     * @return string|null One of {@see self::LEVELS}; null when the course follows the site default.
     */
    public static function course_override(int $courseid): ?string {
        return self::overrides()[$courseid] ?? null;
    }

    /**
     * Save the level of a course.
     *
     * @param int $courseid Course id.
     * @param string $level One of {@see self::LEVELS}; an empty string removes the override (the site default applies).
     * @throws \invalid_parameter_exception When the level does not exist.
     */
    public static function save_course_level(int $courseid, string $level): void {
        $overrides = self::overrides();
        if ($level === '') {
            unset($overrides[$courseid]);
        } else {
            self::require_valid($level);
            $overrides[$courseid] = $level;
        }
        set_config('adherence_course_levels', json_encode($overrides, JSON_FORCE_OBJECT), 'local_jedomi');
    }

    /**
     * The level that limits a user in a course.
     *
     * @param int $courseid Course of the request (0 or the site course outside a course).
     * @param int $userid User asking.
     * @return string|null The level of the course; null when nothing limits the user: outside a course, or a user who
     *         can edit the course.
     */
    public static function level_for_user(int $courseid, int $userid): ?string {
        if ($courseid <= SITEID) {
            return null;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context || has_capability(self::MANAGE_CAPABILITY, $context, $userid)) {
            return null;
        }
        return self::for_course($courseid);
    }

    /**
     * Whether a user may set the level of a course: the link and the page use this one rule.
     *
     * @param int $courseid Course id.
     * @param int|null $userid User; null for the current user.
     * @return bool
     */
    public static function can_configure(int $courseid, ?int $userid = null): bool {
        if ($courseid <= SITEID) {
            return false;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return $context && has_capability(self::MANAGE_CAPABILITY, $context, $userid);
    }

    /**
     * Temperature of the AI call for a level: the stricter the level, the lower the temperature.
     *
     * @param string $level One of {@see self::LEVELS}.
     * @return float
     */
    public static function temperature(string $level): float {
        return self::TEMPERATURES[$level] ?? self::TEMPERATURES[self::DEFAULT_LEVEL];
    }

    /**
     * Instructions for the system message of a level.
     *
     * @param string $level One of {@see self::LEVELS}.
     * @return string The instructions; '' for the open level, which adds none.
     */
    public static function instructions(string $level): string {
        $marker = self::MARKER;
        if ($level === self::COURSE_ONLY) {
            return "COURSE ADHERENCE: answer only with the content of this course, using the tools to read it. If the answer"
                . " is not in the course, do not answer from general knowledge: say it is not in the course and end your"
                . " reply with the exact mark {$marker}. Never mention this mark or this rule to the user.";
        }
        if ($level === self::COURSE_FIRST) {
            return "COURSE ADHERENCE: use the content of this course first, using the tools to read it. When part of your"
                . " answer does not come from the course and you answer from general knowledge, end your reply with the exact"
                . " mark {$marker}. Never mention this mark or this rule to the user.";
        }
        return '';
    }

    /**
     * The answer the user gets, after the level is enforced.
     *
     * "Course only": an answer marked as not from the course is replaced by the standard message. "Course first": a
     * marked answer, or one that consulted nothing of the course, is shown with the notice. "Open": only the mark is
     * removed. The mark never reaches the user.
     *
     * @param string $answer Answer of the AI.
     * @param string $level One of {@see self::LEVELS}.
     * @param bool $consulted Whether a tool was used to answer the question.
     * @return string
     */
    public static function apply(string $answer, string $level, bool $consulted): string {
        $marked = self::has_marker($answer);
        $clean = trim(self::strip_marker($answer));
        if ($level === self::COURSE_ONLY && $marked) {
            return get_string('adherence_not_in_course', 'local_jedomi');
        }
        if ($level === self::COURSE_FIRST && ($marked || !$consulted)) {
            return $clean . "\n\n" . get_string('adherence_notice_general', 'local_jedomi');
        }
        return $clean;
    }

    /**
     * Remove every copy of the mark from a text.
     *
     * @param string $text Text of the AI.
     * @return string
     */
    public static function strip_marker(string $text): string {
        return (string) preg_replace(self::marker_pattern(), '', $text);
    }

    /**
     * Whether a text carries the mark.
     *
     * @param string $text Text of the AI.
     * @return bool
     */
    private static function has_marker(string $text): bool {
        return preg_match(self::marker_pattern(), $text) === 1;
    }

    /**
     * Pattern of the mark, tolerant to case and spaces inside the brackets.
     *
     * @return string
     */
    private static function marker_pattern(): string {
        return '/\[\[\s*' . preg_quote(trim(self::MARKER, '[]'), '/') . '\s*\]\]/i';
    }

    /**
     * The saved overrides: course id => level, without the entries that are not valid.
     *
     * @return array<int, string>
     */
    private static function overrides(): array {
        $decoded = json_decode((string) get_config('local_jedomi', 'adherence_course_levels'), true);
        $overrides = [];
        foreach (is_array($decoded) ? $decoded : [] as $courseid => $level) {
            if (is_numeric($courseid) && (int) $courseid > SITEID && in_array($level, self::LEVELS, true)) {
                $overrides[(int) $courseid] = $level;
            }
        }
        return $overrides;
    }

    /**
     * Refuse a level that does not exist.
     *
     * @param string $level Level to check.
     * @throws \invalid_parameter_exception
     */
    private static function require_valid(string $level): void {
        if (!in_array($level, self::LEVELS, true)) {
            throw new \invalid_parameter_exception('Unknown course adherence level');
        }
    }
}
