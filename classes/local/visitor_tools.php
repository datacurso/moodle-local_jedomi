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
 * The tools of the anonymous visitors: a fixed whitelist that no setting or role override can widen.
 *
 * Visitors get the public course catalogue (phase 4) and the answers of the FAQ (phase 5) and nothing else: never the
 * data of a user, SQL, web services, agents, site settings or the reading of files. Each phase registers its tool by
 * returning its definition from {@see self::definitions()}; whatever is not named in {@see self::NAMES} is dropped.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visitor_tools {
    /** @var string[] Names of the only tools a visitor can be offered. */
    public const NAMES = ['course_catalogue', 'faq_search'];

    /**
     * Definitions of the tools registered for visitors, in OpenAI function format.
     *
     * The catalogue tool is offered while the guest role has the catalogue capability; the FAQ tool follows the same
     * capability. Whatever is not named in {@see self::NAMES} is dropped.
     *
     * @return array
     */
    public static function definitions(): array {
        $definitions = [];
        if (\local_jedomi\agent\tool\course_catalogue_tool::is_offered(0)) {
            $definitions[] = \local_jedomi\agent\tool\course_catalogue_tool::definition();
        }
        if (\local_jedomi\agent\tool\faq_search_tool::is_offered(0)) {
            $definitions[] = \local_jedomi\agent\tool\faq_search_tool::definition();
        }
        return self::filter($definitions);
    }

    /**
     * Keep only the definitions whose name is in the whitelist.
     *
     * @param array $definitions Tool definitions.
     * @return array The allowed ones, in the same order.
     */
    public static function filter(array $definitions): array {
        $kept = [];
        foreach ($definitions as $definition) {
            $name = is_array($definition) ? ($definition['function']['name'] ?? null) : null;
            if (is_string($name) && in_array($name, self::NAMES, true)) {
                $kept[] = $definition;
            }
        }
        return $kept;
    }
}
