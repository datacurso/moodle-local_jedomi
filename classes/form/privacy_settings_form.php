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

use local_jedomi\local\service\admin_settings_service;
use local_jedomi\local\service\privacy_notice_service;

/**
 * Form of the Privacy tab of the Jedomi settings: who can use the chat, how data is anonymised and the privacy notice
 * accepted before the chat.
 *
 * Custom data: roles (array of ['id' => int, 'shortname' => string, 'name' => string]).
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class privacy_settings_form extends \moodleform {
    use card_sections;

    /**
     * Define the form fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $this->add_card_start(
            'accessheader',
            get_string('privacy_access_heading', 'local_jedomi'),
            get_string('privacy_access_heading_help', 'local_jedomi'),
            'i/permissions',
            'blue'
        );
        $mform->addElement(
            'static',
            'rolevisibility',
            get_string('role_visibility_label', 'local_jedomi'),
            get_string('role_visibility_help', 'local_jedomi') . ' ' . \html_writer::link(
                new \moodle_url('/admin/roles/manage.php'),
                get_string('role_visibility_link', 'local_jedomi')
            )
        );

        $this->add_card_end();

        $this->add_card_start(
            'anonheader',
            get_string('privacy_anon_heading', 'local_jedomi'),
            get_string('privacy_anon_heading_help', 'local_jedomi'),
            'i/hide',
            'indigo'
        );
        $mform->addElement(
            'static',
            'anonhelp',
            get_string('anonymization_level', 'local_jedomi'),
            get_string('anonymization_level_help', 'local_jedomi')
        );
        $labels = ['basic' => 'anon_basic', 'strict' => 'anon_strict', 'feedback' => 'anon_feedback_only'];
        foreach (admin_settings_service::ANONYMIZATION_LEVELS as $level) {
            $mform->addElement(
                'radio',
                'anonymization_level',
                get_string($labels[$level], 'local_jedomi'),
                get_string($labels[$level] . '_desc', 'local_jedomi'),
                $level
            );
        }
        $mform->setType('anonymization_level', PARAM_ALPHA);
        $mform->setDefault('anonymization_level', 'basic');
        $this->add_card_end();

        // Privacy notice accepted in the chat before anything is sent to the AI (JEDOMI404-SEC-015).
        $this->add_card_start(
            'noticeheader',
            get_string('privacy_notice_heading', 'local_jedomi'),
            get_string('privacy_notice_heading_help', 'local_jedomi'),
            'i/info',
            'sky'
        );
        $mform->addElement('advcheckbox', 'privacy_notice_enabled', get_string('privacy_notice_enabled', 'local_jedomi'));
        $mform->addHelpButton('privacy_notice_enabled', 'privacy_notice_enabled', 'local_jedomi');
        $mform->setType('privacy_notice_enabled', PARAM_INT);
        $mform->setDefault('privacy_notice_enabled', 1);
        $mform->addElement(
            'textarea',
            'privacy_notice_text',
            get_string('privacy_notice_text', 'local_jedomi'),
            ['rows' => 6, 'cols' => 60, 'placeholder' => get_string('privacy_notice_default', 'local_jedomi')]
        );
        $mform->addHelpButton('privacy_notice_text', 'privacy_notice_text', 'local_jedomi');
        $mform->setType('privacy_notice_text', PARAM_TEXT);
        $mform->addElement('text', 'privacy_policy_url', get_string('privacy_policy_url', 'local_jedomi'), ['size' => 60]);
        $mform->addHelpButton('privacy_policy_url', 'privacy_policy_url', 'local_jedomi');
        $mform->setType('privacy_policy_url', PARAM_URL);
        $this->add_card_end();

        $this->add_action_buttons(false);
    }

    /**
     * Reject an anonymization level that is not offered.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!in_array($data['anonymization_level'] ?? '', admin_settings_service::ANONYMIZATION_LEVELS, true)) {
            $errors['anonymization_level'] = get_string('required');
        }
        $url = trim((string) ($data['privacy_policy_url'] ?? ''));
        if ($url !== '' && privacy_notice_service::clean_url($url) === '') {
            $errors['privacy_policy_url'] = get_string('privacy_policy_url_invalid', 'local_jedomi');
        }
        return $errors;
    }
}
