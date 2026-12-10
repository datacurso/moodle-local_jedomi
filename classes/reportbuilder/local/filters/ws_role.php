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

namespace local_jedomi\reportbuilder\local\filters;

use core_reportbuilder\local\filters\select;
use MoodleQuickForm;

/**
 * Role filter of the web service functions report.
 *
 * It does not limit the rows: it chooses the role whose list the "enabled" column and the bulk actions of the APIs tab
 * work with, so it is a single select without an operator.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ws_role extends select {
    /**
     * Add the select of the role, with no operator, in a group whose label is hidden like the filters of core, so the
     * name of the filter shows once, as its header.
     *
     * @param MoodleQuickForm $mform Form of the filters.
     */
    public function setup_form(MoodleQuickForm $mform): void {
        $label = get_string('filterfieldvalue', 'core_reportbuilder', $this->get_header());
        $value = $mform->createElement('select', $this->name . '_value', $label, $this->get_select_options());
        $mform->addGroup([$value], $this->name . '_group', $this->get_header(), '', false)
            ->setHiddenLabel(true);
    }

    /**
     * The filter never removes rows.
     *
     * @param array $values Filter values.
     * @return array [string $sql, array $params]
     */
    public function get_sql_filter(array $values): array {
        return ['', []];
    }

    /**
     * The filter counts as applied when it chooses a role other than the first one.
     *
     * @param array $values Filter values.
     * @return bool
     */
    public function applies_to_values(array $values): bool {
        $options = array_keys($this->get_select_options());
        $value = $values["{$this->name}_value"] ?? null;
        return $value !== null && $options && (string) $value !== (string) reset($options);
    }

    /**
     * Sample values for the stress tests of reports.
     *
     * @return array
     */
    public function get_sample_values(): array {
        $options = array_keys($this->get_select_options());
        return ["{$this->name}_value" => end($options)];
    }
}
