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

namespace local_jedomi\whatsapp;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

/**
 * Sends a template of the catalog to a link, with the name and language of the approved template.
 *
 * Templates are sent inside or outside the 24-hour window, only to a user who may get a proactive message of the
 * consent category of the template now (local_jedomi_whatsapp_recipient(): channel on, active account, role allowed for
 * WhatsApp, consent accepted, link not expired). A link that stopped the messages, or whose user reached the monthly
 * limit, gets nothing either. Each template sent counts as a template of the month. A template not sent is logged with
 * a reason code (optedout, channeloff when the channel itself is off, notallowed, monthlycap, meta with the HTTP status
 * and the error code of Meta, or error with the class and the place of the exception) and a pseudonym of the chat only.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_sender {
    /**
     * Send a template to a link.
     *
     * @param \stdClass $link Link of the student.
     * @param string $template One of the templates constants.
     * @param string[] $values Value of each datum of the template.
     * @return bool Whether Meta accepted the message.
     * @throws \coding_exception For an unknown template or a missing datum.
     */
    public static function send(\stdClass $link, string $template, array $values): bool {
        $components = templates::components($template, $values);
        $userid = (int) $link->userid;
        $context = ['template' => $template, 'chat' => \local_jedomi_log_pseudonym('wa', (string) ($link->bsuid ?? ''))];
        try {
            $skipped = self::skip_reason($link, $userid, $template);
            if ($skipped !== null) {
                \local_jedomi_log('WhatsApp template not sent', $context + ['reason' => $skipped]);
                return false;
            }
            $to = recipient_ref::from_link($link->waid ?? null, (string) ($link->bsuid ?? ''));
            cloud_api_client::instance()->send_template(
                $to,
                manager::get_template_name($template),
                manager::get_template_language(),
                $components
            );
        } catch (\Throwable $e) {
            if ($e instanceof cloud_api_exception) {
                $context += ['reason' => 'meta', 'http' => $e->get_http_code(), 'code' => $e->get_meta_code()];
            } else {
                // Under "class", not "error": the log redacts an "error" value, which would hide the class too.
                $context += ['reason' => 'error', 'class' => \local_jedomi\local\safe_error::describe($e),
                    'where' => \local_jedomi\local\safe_error::where($e)];
            }
            \local_jedomi_log('WhatsApp template not sent', $context);
            return false;
        }
        usage_meter::add($userid, usage_meter::OUTTEMPLATE);
        return true;
    }

    /**
     * Why a template may not be sent to a link now, or null when it may.
     *
     * The channel state is checked first, so a channel that is off (Jedomi disabled, or the WhatsApp integration off,
     * for example after the Cloud API data is deleted) is told apart from a refusal of the user.
     *
     * @param \stdClass $link Link of the student.
     * @param int $userid Moodle user id of the link.
     * @param string $template One of the templates constants.
     * @return string|null optedout, channeloff, notallowed or monthlycap; null when the template may be sent.
     */
    private static function skip_reason(\stdClass $link, int $userid, string $template): ?string {
        if (!empty($link->optedout)) {
            return 'optedout';
        }
        if ((new \local_jedomi\messaging\access_guard('whatsapp'))->channel_denial() !== null) {
            return 'channeloff';
        }
        if (\local_jedomi_whatsapp_recipient($userid, templates::CATEGORIES[$template]) === null) {
            return 'notallowed';
        }
        if (!monthly_cap::allows($userid)) {
            return 'monthlycap';
        }
        return null;
    }
}
