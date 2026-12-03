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

namespace local_jedomi\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Telegram form of the Integrations tab of the Jedomi settings: bot token, limits and role access.
 *
 * The Regenerate secret, Register the webhook again and Remove the bot token buttons are no-submit buttons: the page
 * handles each on its own, without saving the form. The last two are shown only when a bot token is stored.
 *
 * Custom data: roles (array of ['id' => int, 'shortname' => string, 'name' => string]) and
 * tokenset (bool, whether a bot token is already stored).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class telegram_settings_form extends \moodleform {
    use card_sections;

    /** @var array<string, int[]> Allowed range of each number field, as [min, max]. */
    private const RANGES = [
        'telegram_rate_limit' => [0, 1000],
        'telegram_cooldown' => [0, 1440],
        'telegram_max_turns' => [1, 100],
        'telegram_gateway_timeout' => [5, \local_jedomi\messaging\conversation_engine::MAX_AI_TIMEOUT],
    ];

    /**
     * Define the form fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $this->add_subsection('telegrambotheader', get_string('telegram_bot_heading', 'local_jedomi'));
        $tokenset = !empty($this->_customdata['tokenset']);
        $placeholder = $tokenset
            ? get_string('telegram_bot_token_placeholder_saved', 'local_jedomi')
            : get_string('telegram_bot_token_placeholder', 'local_jedomi');
        $mform->addElement(
            'passwordunmask',
            'telegram_bot_token',
            get_string('telegram_bot_token', 'local_jedomi'),
            ['placeholder' => $placeholder, 'autocomplete' => 'new-password']
        );
        $mform->setType('telegram_bot_token', PARAM_TEXT);
        $mform->addElement('static', 'telegram_bot_token_help', '', get_string('telegram_bot_token_help', 'local_jedomi'));
        // Each button is an action of its own: it does not save, nor validate, the rest of the form.
        // The class replaces btn-primary instead of being added to it: both together gave orange text on a blue button.
        // Danger, not warning: it breaks the current webhook, and Boost's warning colour fails contrast on white.
        $this->add_action_button(
            'regeneratesecret',
            'regenerate',
            'telegram_webhook_secret',
            'btn-outline-danger',
            'telegram_regenerate_confirm'
        );
        if ($tokenset) {
            // Registers the current address of the site again, keeping the secret and the pending updates.
            $this->add_action_button(
                'registerwebhook',
                'telegram_register_webhook',
                'telegram_register_webhook',
                'btn-outline-secondary'
            );
            $this->add_action_button(
                'telegramremovetoken',
                'telegram_remove_token',
                'telegram_remove_token',
                'btn-danger',
                'telegram_remove_token_confirm'
            );
        }

        $this->add_subsection('telegramlimitsheader', get_string('telegram_limits_heading', 'local_jedomi'));
        foreach (array_keys(self::RANGES) as $field) {
            $mform->addElement('text', $field, get_string($field, 'local_jedomi'), ['size' => 6]);
            $mform->setType($field, PARAM_INT);
            $mform->addHelpButton($field, $field, 'local_jedomi');
        }

        $this->add_subsection('telegramaccessheader', get_string('telegram_access_heading', 'local_jedomi'));
        $mform->addElement(
            'static',
            'telegram_role_visibility_help',
            '',
            get_string('telegram_role_visibility_help', 'local_jedomi')
        );
        foreach ($this->_customdata['roles'] ?? [] as $role) {
            $mform->addElement('advcheckbox', 'telegram_role_visible_' . $role['id'], $role['name'], $role['shortname']);
            $mform->setDefault('telegram_role_visible_' . $role['id'], 1);
        }
        // Decision 7: off by default; administrators and managers then confirm their Telegram writes with a PIN.
        $mform->addElement(
            'advcheckbox',
            'telegram_require_pin',
            get_string('telegram_require_pin', 'local_jedomi'),
            get_string('telegram_require_pin_desc', 'local_jedomi')
        );
        $mform->addHelpButton('telegram_require_pin', 'telegram_require_pin', 'local_jedomi');
        $mform->setDefault('telegram_require_pin', 0);

        $this->add_action_buttons(false);
    }

    /**
     * Add a no-submit action button with its help icon; with a confirmation, the page asks it before the button runs.
     *
     * @param string $name Element name, as sent when the button is pressed.
     * @param string $label Identifier of the label string of local_jedomi.
     * @param string $help Identifier of the help string of local_jedomi (with its _help string).
     * @param string $class Button class, replacing btn-primary.
     * @param string $confirm Identifier of the confirmation question of local_jedomi; empty for none.
     * @return void
     */
    private function add_action_button(string $name, string $label, string $help, string $class, string $confirm = ''): void {
        $mform = $this->_form;
        $text = get_string($label, 'local_jedomi');
        $attributes = [];
        if ($confirm !== '') {
            $attributes = [
                'data-action' => 'local_jedomi/admin/integrations/confirm',
                'data-confirm-title' => $text,
                'data-confirm-question' => get_string($confirm, 'local_jedomi'),
            ];
        }
        $mform->registerNoSubmitButton($name);
        self::add_button_with_help($mform, $name, $text, $attributes, $class, $help);
    }

    /**
     * Add a no-submit button with its help icon right beside it. A submit button alone does not show a help icon in
     * the Boost theme, so the button and the icon are grouped; the button keeps its own name.
     *
     * @param \MoodleQuickForm $mform Form.
     * @param string $name Name of the button.
     * @param string $text Text of the button.
     * @param array $attributes Attributes of the button.
     * @param string $class Bootstrap class of the button.
     * @param string $help Identifier of the help string (without the _help suffix).
     * @return void
     */
    public static function add_button_with_help(
        \MoodleQuickForm $mform,
        string $name,
        string $text,
        array $attributes,
        string $class,
        string $help
    ): void {
        global $OUTPUT;
        $mform->addGroup([
            $mform->createElement('submit', $name, $text, $attributes, false, ['customclassoverride' => $class]),
            $mform->createElement('static', $name . '_helpicon', '', $OUTPUT->help_icon($help, 'local_jedomi')),
        ], $name . '_group', '', ' ', false);
    }

    /**
     * Check that every number is inside its allowed range.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (self::RANGES as $field => [$min, $max]) {
            $value = (int) ($data[$field] ?? 0);
            if ($value < $min || $value > $max) {
                $errors[$field] = get_string('error_value_range', 'local_jedomi', ['min' => $min, 'max' => $max]);
            }
        }
        return $errors;
    }

    /**
     * Ids of the roles left visible in the submitted data.
     *
     * @param \stdClass $data Data returned by get_data().
     * @param array $roles Roles the form was built with.
     * @return int[]
     */
    public static function visible_role_ids(\stdClass $data, array $roles): array {
        $visible = [];
        foreach ($roles as $role) {
            if (!empty($data->{'telegram_role_visible_' . $role['id']})) {
                $visible[] = (int) $role['id'];
            }
        }
        return $visible;
    }
}
