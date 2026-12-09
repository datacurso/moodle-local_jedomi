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

namespace local_jedomi\schema;

/**
 * Tables that are never part of the database schema Jedomi gives to the AI.
 *
 * The tables of Heatmap hold the visits of every student. Their data reaches the AI only through the Heatmap tools,
 * which answer anonymous aggregates, so the AI neither finds these tables when it searches the schema, nor describes
 * them, nor queries them, nor gets them in the schema the companion service downloads.
 *
 * To hide the tables of another plugin the same way, add the prefix of its tables (without the database prefix) to
 * {@see self::PREFIXES}.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hidden_tables {
    /**
     * @var string[] Prefixes (lowercase, without the database prefix) of the hidden tables: those of Heatmap and the
     *      ones of its former plugin name.
     */
    private const PREFIXES = ['local_datacurso_heatmap_', 'local_datcursoheatmap_'];

    /**
     * Whether a table is hidden from the AI.
     *
     * @param string $table Table name without the database prefix, with or without Moodle braces.
     * @return bool
     */
    public static function is_hidden(string $table): bool {
        $table = strtolower(trim($table, " \t\n\r{}"));
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($table, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The table names that are not hidden, in their order.
     *
     * @param string[] $tables Table names without the database prefix.
     * @return string[]
     */
    public static function without(array $tables): array {
        return array_values(array_filter($tables, static fn(string $table): bool => !self::is_hidden($table)));
    }
}
