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
 * Which database tables the AI may find, describe and query.
 *
 * The administrator chooses them in the Tables tab of the settings. The choice is stored in two settings of the plugin:
 * `blocked_tables` (JSON list of the blocked tables, without the database prefix; absent until the tab is first saved) and
 * `allowed_tables` (JSON list of the tables of a default-blocked component that the administrator allowed on purpose).
 *
 * Until the tab is saved every table is allowed except the ones of the components in {@see self::DEFAULT_BLOCKED_COMPONENTS}.
 * Heatmap keeps its tables blocked by default because it works only with groups of at least 5 people: its tables hold the
 * visits of every student, and their data reaches the AI only through the Heatmap tools, which answer anonymous aggregates.
 * A table of such a component that appears after the tab was saved (a plugin installed later) is blocked too, unless the
 * administrator allowed it. Any other table that appears later is allowed.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_access {
    /**
     * @var string[] Components whose tables are blocked until the administrator allows them: Heatmap and the ones of its
     *      former plugin name. Their tables are the ones the install.xml of the component defines or that start with its name.
     */
    public const DEFAULT_BLOCKED_COMPONENTS = ['local_datacurso_heatmap', 'local_datcursoheatmap'];

    /**
     * Whether the AI may use a table.
     *
     * @param string $table Table name without the database prefix, with or without Moodle braces.
     * @return bool
     */
    public static function is_allowed(string $table): bool {
        $table = strtolower(trim($table, " \t\n\r{}"));
        $blocked = self::read('blocked_tables');
        if ($blocked !== null && in_array($table, $blocked, true)) {
            return false;
        }
        $allowed = self::read('allowed_tables') ?? [];
        if (in_array($table, $allowed, true)) {
            return true;
        }
        return !self::is_default_blocked($table);
    }

    /**
     * The tables of a list the AI may use, in their order.
     *
     * @param string[] $tables Table names without the database prefix.
     * @return string[]
     */
    public static function filter_allowed(array $tables): array {
        return array_values(array_filter($tables, static fn(string $table): bool => self::is_allowed($table)));
    }

    /**
     * Whether a table belongs to a component that is blocked until the administrator allows it.
     *
     * @param string $table Table name without the database prefix, in lowercase.
     * @return bool
     */
    public static function is_default_blocked(string $table): bool {
        $table = strtolower(trim($table, " \t\n\r{}"));
        foreach (self::DEFAULT_BLOCKED_COMPONENTS as $component) {
            if (str_starts_with($table, $component . '_') || in_array($table, table_components::tables_of($component), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Store the choice of the administrator.
     *
     * @param string[] $blocked Tables the AI may not use.
     * @param string[] $allowed Tables of the default-blocked components the administrator allowed.
     * @return void
     */
    public static function store(array $blocked, array $allowed): void {
        set_config('blocked_tables', self::encode($blocked), 'local_jedomi');
        set_config('allowed_tables', self::encode($allowed), 'local_jedomi');
    }

    /**
     * A list of tables as the JSON that is stored.
     *
     * @param string[] $tables Table names.
     * @return string
     */
    private static function encode(array $tables): string {
        $tables = array_map('strtolower', $tables);
        sort($tables);
        return json_encode(array_values(array_unique($tables)));
    }

    /**
     * A stored list of tables.
     *
     * @param string $name Setting name.
     * @return string[]|null Null when it was never saved.
     */
    private static function read(string $name): ?array {
        $value = get_config('local_jedomi', $name);
        if ($value === false) {
            return null;
        }
        $list = json_decode((string) $value, true);
        if (!is_array($list)) {
            return [];
        }
        return array_map('strval', $list);
    }
}
