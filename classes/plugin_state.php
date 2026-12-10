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

namespace local_jedomi;

/**
 * Enabled state of the plugin, kept in the local_jedomi/enabled setting.
 *
 * A site that never saved the setting is enabled.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_state {
    /** @var string Name of the setting that holds the state. */
    public const CONFIG = 'enabled';

    /**
     * Whether the plugin is enabled: true when the setting is unset or not empty, false for '0' or empty.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $value = get_config('local_jedomi', self::CONFIG);
        return $value === false || !empty($value);
    }

    /**
     * Stop the request with an exception when the plugin is disabled.
     *
     * Site administrators get a message that links to the AI service tab so they can enable it again.
     *
     * @return void
     * @throws \moodle_exception When the plugin is disabled.
     */
    public static function require_enabled(): void {
        if (self::is_enabled()) {
            return;
        }
        $name = get_string('pluginname', 'local_jedomi');
        if (has_capability('moodle/site:config', \context_system::instance())) {
            $url = new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'aiservice']);
            throw new \moodle_exception(
                'plugindisabled_admin',
                'local_jedomi',
                $url,
                (object) ['name' => $name, 'url' => $url->out(false)]
            );
        }
        throw new \moodle_exception('plugindisabled', 'local_jedomi', '', $name);
    }

    /**
     * Store the state ('1' or '0') and write a config_log row only when the value changes.
     *
     * @param bool $on Whether the plugin is enabled.
     * @return void
     */
    public static function set_enabled(bool $on): void {
        $old = get_config('local_jedomi', self::CONFIG);
        $new = $on ? '1' : '0';
        if ($old === $new) {
            return;
        }
        set_config(self::CONFIG, $new, 'local_jedomi');
        add_to_config_log(self::CONFIG, $old === false ? null : $old, $new, 'local_jedomi');
    }

    /**
     * Error to answer on JSON/SSE/bot channels when the plugin is disabled.
     *
     * @return array|null ['code' => 'plugindisabled', 'message' => ...], or null when enabled.
     */
    public static function disabled_error(): ?array {
        if (self::is_enabled()) {
            return null;
        }
        $name = get_string('pluginname', 'local_jedomi');
        return ['code' => 'plugindisabled', 'message' => get_string('plugindisabled', 'local_jedomi', $name)];
    }
}
