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

use local_jedomi\datacurso\ai_services_api;
use local_jedomi\datacurso\transport_policy;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Development URLs of the Datacurso AI services (unlinked page, site administrators only).
 *
 * Each field accepts nothing or an absolute http:// or https:// URL with a host. Whether plain HTTP may actually be used is
 * decided when the request is sent, by the transport policy.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class devsettings_form extends \moodleform {
    /** @var string Component that stores the settings. */
    private const COMPONENT = 'local_jedomi';

    /** @var string[] Settings of the form: standard region first, European region second. */
    private const SETTINGS = [
        ai_services_api::DEV_URL_SETTING,
        ai_services_api::DEV_URL_SETTING_EU,
    ];

    /**
     * Refuse anyone who is not a site administrator, even with moodle/site:config.
     *
     * @throws \require_login_exception When the user is not logged in.
     * @throws \moodle_exception When the user is not a site administrator.
     */
    public static function require_site_admin(): void {
        require_login(null, false);
        if (!is_siteadmin()) {
            throw new \moodle_exception('accessdenied', 'admin');
        }
    }

    /**
     * Whether a value is empty or an absolute http:// or https:// URL with a host.
     *
     * @param string $value Submitted value.
     * @return bool
     */
    public static function is_valid_service_url(string $value): bool {
        $url = trim($value);
        if ($url === '') {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        return in_array($scheme, ['http', 'https'], true)
            && $host !== ''
            && clean_param($url, PARAM_URL) === $url;
    }

    /**
     * The saved values, to prefill the form.
     *
     * @return array<string, string>
     */
    public static function current_data(): array {
        $data = [];
        foreach (self::SETTINGS as $name) {
            $data[$name] = (string) get_config(self::COMPONENT, $name);
        }
        return $data;
    }

    /**
     * Save the submitted URLs; an empty value unsets the setting. Every change goes to the config log.
     *
     * @param \stdClass $data Validated form data.
     */
    public static function save(\stdClass $data): void {
        foreach (self::SETTINGS as $name) {
            $value = trim((string) ($data->{$name} ?? ''));
            $previous = get_config(self::COMPONENT, $name);
            if ((string) $previous === $value) {
                continue;
            }
            // Moodle 4.4 set_config() has no logging argument, so the row is written explicitly.
            set_config($name, $value === '' ? null : $value, self::COMPONENT);
            add_to_config_log($name, $previous === false ? null : (string) $previous, $value, self::COMPONENT);
        }
    }

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('static', 'devsettings_intro', '', get_string('devsettings_desc', 'local_jedomi'));
        $mform->addElement('static', 'devsettings_insecure', '', get_string('devsettings_insecure_note', 'local_jedomi'));
        $mform->addElement(
            'static',
            'devsettings_insecure_state',
            '',
            transport_policy::allows_insecure_transport()
                ? get_string('devsettings_insecure_on', 'local_jedomi')
                : get_string('devsettings_insecure_off', 'local_jedomi')
        );

        $mform->addElement(
            'text',
            ai_services_api::DEV_URL_SETTING,
            get_string('datacurso_devservicesurl', 'local_jedomi'),
            ['size' => 60]
        );
        $mform->setType(ai_services_api::DEV_URL_SETTING, PARAM_RAW_TRIMMED);
        $mform->addElement('static', 'devurl_desc', '', get_string('datacurso_devservicesurl_desc', 'local_jedomi'));
        $mform->addElement(
            'static',
            'devurl_effective',
            '',
            get_string('devsettings_effectiveurl', 'local_jedomi', s(ai_services_api::configured_base_url(false)))
        );

        $mform->addElement(
            'text',
            ai_services_api::DEV_URL_SETTING_EU,
            get_string('datacurso_devservicesurleu', 'local_jedomi'),
            ['size' => 60]
        );
        $mform->setType(ai_services_api::DEV_URL_SETTING_EU, PARAM_RAW_TRIMMED);
        $mform->addElement('static', 'devurleu_desc', '', get_string('datacurso_devservicesurleu_desc', 'local_jedomi'));
        $mform->addElement(
            'static',
            'devurleu_effective',
            '',
            get_string('devsettings_effectiveurl', 'local_jedomi', s(ai_services_api::configured_base_url(true)))
        );

        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (self::SETTINGS as $name) {
            if (!self::is_valid_service_url((string) ($data[$name] ?? ''))) {
                $errors[$name] = get_string('devservicesurl_invalid', 'local_jedomi');
            }
        }
        return $errors;
    }
}
