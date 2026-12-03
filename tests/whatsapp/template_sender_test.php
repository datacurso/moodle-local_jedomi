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

use local_jedomi\local\service\whatsapp_link_service;
use local_jedomi\messaging\fake_plugin_state;
use local_jedomi\messaging\plugin_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_cloud_api_client.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_plugin_state.php');

/**
 * Tests for the templates sent to a link: a template reaches only a user who may get it now, and a template that is
 * not sent is recorded in the technical log with a reason code, without personal data.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\whatsapp\template_sender
 * @covers     \local_jedomi\whatsapp\whatsapp_closed_window_handler
 */
final class template_sender_test extends \advanced_testcase {
    /** @var string BSUID of the student. */
    private const BSUID = 'US.13491208655302741918';

    /** @var string Phone of the student. */
    private const WAID = '16505551234';

    /** @var fake_cloud_api_client Client double. */
    private fake_cloud_api_client $client;

    /** @var string Technical log file. */
    private string $logfile;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        \core\di::set(plugin_state::class, fake_plugin_state::enabled());
        set_config('whatsapp_enabled', 1, 'local_jedomi');
        $this->client = new fake_cloud_api_client();
        cloud_api_client::set_instance_for_testing($this->client);
        $this->logfile = $CFG->dataroot . '/local/jedomi/jedomi.log';
        @unlink($this->logfile);
    }

    #[\Override]
    protected function tearDown(): void {
        cloud_api_client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * A student linked on WhatsApp, with both consent categories, whose window is closed.
     *
     * @param array $fields Fields of the link that replace the default ones.
     * @return \stdClass The link.
     */
    private function linked_student(array $fields = []): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['firstname' => 'NAME-MARKER']);
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user((int) $user->id, (int) $course->id, 'student');
        $id = $DB->insert_record(whatsapp_link_service::LINKS_TABLE, (object) array_merge(['userid' => $user->id,
            'bsuid' => self::BSUID, 'waid' => self::WAID, 'phone' => '+' . self::WAID, 'confirmed' => 1,
            'consentat' => time() - DAYSECS, 'consentversion' => consent::VERSION, 'consentcategories' => 'chat,grades',
            'lastused' => time() - HOURSECS, 'lastinbound' => time() - 2 * DAYSECS, 'lastproactivesent' => 0,
            'timecreated' => time() - 2 * DAYSECS], $fields));
        return $DB->get_record(whatsapp_link_service::LINKS_TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * The technical log written by the test.
     *
     * @return string
     */
    private function log(): string {
        return (string) @file_get_contents($this->logfile);
    }

    /**
     * Assert the log holds no personal data of the student.
     *
     * @param string $log Technical log.
     */
    private function assert_no_personal_data(string $log): void {
        foreach ([self::WAID, self::BSUID, 'NAME-MARKER'] as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
    }

    /**
     * Ways an account or a role stops a user from getting a proactive message.
     *
     * @return array
     */
    public static function not_served_provider(): array {
        return [
            'suspended account' => ['suspended'],
            'deleted account' => ['deleted'],
            'account that cannot log in' => ['nologin'],
            'role blocked for WhatsApp' => ['hiddenrole'],
        ];
    }

    /**
     * Block the user of a link as the provider says.
     *
     * @param \stdClass $link Link.
     * @param string $change Change of the provider.
     */
    private static function block(\stdClass $link, string $change): void {
        global $DB;
        switch ($change) {
            case 'suspended':
                $DB->set_field('user', 'suspended', 1, ['id' => $link->userid]);
                break;
            case 'deleted':
                $DB->set_field('user', 'deleted', 1, ['id' => $link->userid]);
                break;
            case 'nologin':
                $DB->set_field('user', 'auth', 'nologin', ['id' => $link->userid]);
                break;
            default:
                $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
                set_config('whatsapp_hidden_roles', (string) $studentrole, 'local_jedomi');
        }
    }

    /**
     * No template (grade_posted or reply_ready) reaches a user whose account cannot be served or whose role is blocked
     * for WhatsApp; the refusal is logged with its reason, without personal data.
     *
     * @dataProvider not_served_provider
     * @param string $change How the user is blocked.
     */
    public function test_no_template_to_a_user_who_may_not_be_served(string $change): void {
        $link = $this->linked_student();
        self::block($link, $change);

        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));
        $grade = ['course' => 'C', 'activity' => 'A', 'grade' => '1'];
        $this->assertFalse(template_sender::send($link, templates::GRADE_POSTED, $grade));

        $this->assertSame([], $this->client->calls);
        $log = $this->log();
        $this->assertStringContainsString('WhatsApp template not sent', $log);
        $this->assertStringContainsString('"reason":"notallowed"', $log);
        $this->assert_no_personal_data($log);
    }

    /**
     * A reply held in a closed window for a user who may no longer be served is held, but no reply_ready template is
     * sent.
     *
     * @dataProvider not_served_provider
     * @param string $change How the user is blocked.
     */
    public function test_a_held_reply_sends_no_template_to_a_user_who_may_not_be_served(string $change): void {
        $link = $this->linked_student();
        self::block($link, $change);

        (new whatsapp_closed_window_handler())->reply_held($link, 'Held answer');

        $this->assertSame([], $this->client->calls);
        $this->assertSame(['Held answer'], held_replies::peek($link));
    }

    /**
     * A template is sent to a user who may be served, and counted.
     */
    public function test_a_template_is_sent_to_a_user_who_may_be_served(): void {
        $link = $this->linked_student();

        $this->assertTrue(template_sender::send($link, templates::REPLY_READY, []));

        $this->assertCount(1, $this->client->calls_to('send_template'));
        $this->assertSame(1, usage_meter::outgoing((int) $link->userid));
    }

    /**
     * A template refused by Meta is logged with the HTTP status and the error code of Meta; any other error with its
     * class and place. Neither the phone, the BSUID nor the name of the student is logged.
     */
    public function test_a_failed_template_is_logged_with_its_codes(): void {
        $link = $this->linked_student();
        $this->client->responses['send_template'] = new cloud_api_exception(400, 132001, 'Template does not exist');

        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));
        $this->client->responses['send_template'] = new \moodle_exception('error');
        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));

        $log = $this->log();
        $this->assertStringContainsString('"reason":"meta","http":400,"code":132001', $log);
        $this->assertStringContainsString('"reason":"error","class":"core\\\\exception\\\\moodle_exception errorcode=error"', $log);
        $this->assertStringContainsString('template_sender_test.php', $log);
        $this->assertStringNotContainsString('Template does not exist', $log);
        $this->assertSame(0, usage_meter::outgoing((int) $link->userid));
        $this->assert_no_personal_data($log);
    }

    /**
     * A template not sent because the student stopped the messages or reached the monthly limit is logged with that
     * reason, not dropped silently.
     */
    public function test_a_template_skipped_by_opt_out_or_limit_is_logged(): void {
        $optedout = $this->linked_student(['optedout' => 1, 'optoutat' => time()]);
        $this->assertFalse(template_sender::send($optedout, templates::REPLY_READY, []));

        $this->assertStringContainsString('"reason":"optedout"', $this->log());
        $this->assertSame([], $this->client->calls);
    }

    /**
     * A template not sent because the monthly limit is reached is logged with that reason.
     */
    public function test_a_template_skipped_by_the_monthly_limit_is_logged(): void {
        $link = $this->linked_student();
        manager::set_monthly_cap(1);
        usage_meter::add((int) $link->userid, usage_meter::OUTSERVICE);

        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));

        $this->assertStringContainsString('"reason":"monthlycap"', $this->log());
        $this->assertSame([], $this->client->calls);
    }

    /**
     * A template not sent because the channel itself is off (for example after the Cloud API data is deleted) is
     * logged as channeloff, not as a refusal of the user.
     */
    public function test_a_template_skipped_because_the_channel_is_off_is_logged_as_channeloff(): void {
        $link = $this->linked_student();
        set_config('whatsapp_enabled', 0, 'local_jedomi');

        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));

        $log = $this->log();
        $this->assertStringContainsString('"reason":"channeloff"', $log);
        $this->assertStringNotContainsString('"reason":"notallowed"', $log);
        $this->assertSame([], $this->client->calls);
    }

    /**
     * An error while checking whether the user may get the template does not escape: the template is not sent and
     * the error is logged with its class and place, without its message or personal data.
     */
    public function test_an_error_in_the_eligibility_check_is_logged_and_not_thrown(): void {
        $link = $this->linked_student();
        \core\di::set(plugin_state::class, new class extends plugin_state {
            #[\Override]
            public function disabled_error(): ?array {
                throw new \coding_exception('SECRET-MESSAGE-MARKER');
            }
        });

        $this->assertFalse(template_sender::send($link, templates::REPLY_READY, []));

        $log = $this->log();
        $this->assertStringContainsString('WhatsApp template not sent', $log);
        $this->assertStringContainsString('"reason":"error","class":"', $log);
        $this->assertStringContainsString('"where":"', $log);
        $this->assertStringNotContainsString('SECRET-MESSAGE-MARKER', $log);
        $this->assertSame([], $this->client->calls);
        $this->assertSame(0, usage_meter::outgoing((int) $link->userid));
        $this->assert_no_personal_data($log);
    }
}
