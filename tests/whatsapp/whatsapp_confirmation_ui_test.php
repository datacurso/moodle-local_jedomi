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

use local_jedomi\local\service\pending_action_service;
use local_jedomi\local\service\whatsapp_link_service;
use local_jedomi\messaging\confirmation_card;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_cloud_api_client.php');

/**
 * Tests for the cards of the held actions on WhatsApp: the interactive reply buttons, the text fallback, the short
 * reference of the action, and the delivery rules of the transport (24-hour window, monthly limit, usage).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\whatsapp\whatsapp_confirmation_ui
 * @covers     \local_jedomi\whatsapp\whatsapp_transport
 */
final class whatsapp_confirmation_ui_test extends \advanced_testcase {
    /** @var string BSUID of the user. */
    private const BSUID = 'US.13491208655302741918';

    /** @var string Phone of the user. */
    private const WAID = '16505551234';

    /** @var int Frozen time of the tests. */
    private const NOW = 1800000000;

    /** @var string Id of the held action of the tests. */
    private const ACTIONID = 'AbCdEfGh12345678';

    /** @var fake_cloud_api_client Client double. */
    private fake_cloud_api_client $client;

    /** @var int Linked user. */
    private int $userid;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(self::NOW);
        set_config('whatsapp_enabled', 1, 'local_jedomi');
        $this->client = new fake_cloud_api_client();
        cloud_api_client::set_instance_for_testing($this->client);
        $this->userid = (int) $this->getDataGenerator()->create_user()->id;
    }

    #[\Override]
    protected function tearDown(): void {
        cloud_api_client::set_instance_for_testing(null);
        parent::tearDown();
    }

    /**
     * Link the user of the test.
     *
     * @param int $lastinbound Last inbound message.
     */
    private function link(int $lastinbound = self::NOW - HOURSECS): void {
        global $DB;
        $DB->insert_record(whatsapp_link_service::LINKS_TABLE, (object) ['userid' => $this->userid, 'bsuid' => self::BSUID,
            'waid' => self::WAID, 'phone' => '+' . self::WAID, 'confirmed' => 1, 'consentat' => self::NOW - DAYSECS,
            'consentversion' => consent::VERSION, 'consentcategories' => 'chat,grades', 'lastused' => $lastinbound,
            'lastinbound' => $lastinbound, 'timecreated' => self::NOW - DAYSECS]);
    }

    /**
     * A card of the tests.
     *
     * @param string $severity Severity.
     * @param string $details Details of the action.
     * @return confirmation_card
     */
    private static function card(string $severity = 'medium', string $details = 'name: Digest'): confirmation_card {
        return new confirmation_card(self::ACTIONID, 'create_agent', $severity, false, [
            'description' => 'Create the agent', 'details' => $details, 'count' => 0, 'preview' => '',
        ]);
    }

    /**
     * Usage counter of the user in the current month.
     *
     * @param string $counter Column.
     * @return int
     */
    private function usage(string $counter): int {
        global $DB;
        return (int) $DB->get_field(
            whatsapp_link_service::USAGE_TABLE,
            $counter,
            ['userid' => $this->userid, 'period' => (int) date('Ym', self::NOW)]
        );
    }

    /**
     * A medium card is one interactive message with its data, the short reference of the action, when it expires, the
     * SÍ/NO reply and two buttons, Confirm and Cancel, whose ids carry the action; the titles fit the limit of Meta.
     */
    public function test_a_card_is_one_interactive_message_with_confirm_and_cancel(): void {
        $this->link();
        $ui = new whatsapp_confirmation_ui();

        $this->assertTrue($ui->show(whatsapp_link_service::chatkey(self::BSUID), self::card()));

        $calls = $this->client->calls_to('send_buttons');
        $this->assertCount(1, $calls);
        $this->assertSame([], $this->client->calls_to('send_text'));
        [$to, $body, $buttons] = $calls[0]['args'];
        $this->assertSame(['to' => self::WAID], $to->to_payload());
        $this->assertStringContainsString('Create the agent', $body);
        $this->assertStringContainsString('name: Digest', $body);
        $reference = whatsapp_confirmation_ui::reference(self::ACTIONID);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}$/', $reference);
        $this->assertStringContainsString('#' . $reference, $body);
        $this->assertStringNotContainsString(self::ACTIONID, $body, 'The id of the action is never shown');
        $this->assertStringContainsString('15', $body);
        $this->assertStringContainsString(get_string('whatsapp_confirm_reply', 'local_jedomi'), $body);
        $this->assertSame([
            'confirm:' . self::ACTIONID => get_string('confirm_btn_yes', 'local_jedomi'),
            'cancel:' . self::ACTIONID => get_string('confirm_btn_no', 'local_jedomi'),
        ], $buttons);
        foreach ($buttons as $title) {
            $this->assertLessThanOrEqual(whatsapp_limits::BUTTON_TITLE_LENGTH, \core_text::strlen($title));
        }
        $this->assertLessThanOrEqual(whatsapp_limits::INTERACTIVE_BODY_LENGTH, \core_text::strlen($body));
        $this->assertSame(1, $this->usage('outservice'));
    }

    /**
     * A critical card asks for the confirmation word and has only the Cancel button.
     */
    public function test_a_critical_card_has_only_the_cancel_button(): void {
        $this->link();
        $ui = new whatsapp_confirmation_ui();

        $this->assertTrue($ui->show(whatsapp_link_service::chatkey(self::BSUID), self::card(
            pending_action_service::SEVERITY_CRITICAL
        )));

        [, $body, $buttons] = $this->client->calls_to('send_buttons')[0]['args'];
        $this->assertStringContainsString($ui->keyword_prompt(), $body);
        $this->assertStringNotContainsString(get_string('whatsapp_confirm_reply', 'local_jedomi'), $body);
        $this->assertSame(['cancel:' . self::ACTIONID => get_string('confirm_btn_no', 'local_jedomi')], $buttons);
    }

    /**
     * A card longer than the body of an interactive message is sent as text first, then the buttons with a short
     * body that names the action.
     */
    public function test_a_long_card_is_text_then_buttons(): void {
        $this->link();
        $details = str_repeat('Summarise the week. ', 60);

        $this->assertTrue((new whatsapp_confirmation_ui())->show(
            whatsapp_link_service::chatkey(self::BSUID),
            self::card('medium', $details)
        ));

        $texts = $this->client->calls_to('send_text');
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Summarise the week.', $texts[0]['args'][1]);
        $buttons = $this->client->calls_to('send_buttons');
        $this->assertCount(1, $buttons);
        $body = $buttons[0]['args'][1];
        $this->assertLessThanOrEqual(whatsapp_limits::INTERACTIVE_BODY_LENGTH, \core_text::strlen($body));
        $this->assertStringContainsString('#' . whatsapp_confirmation_ui::reference(self::ACTIONID), $body);
        $this->assertSame(['send_text', 'send_buttons'], array_column($this->client->calls, 'method'));
        $this->assertSame(2, $this->usage('outservice'));
    }

    /**
     * A card that would need more messages than an answer may have would arrive cut, so nothing is sent and the card
     * is not delivered: the confirmation service then holds nothing and the AI tells the user.
     */
    public function test_a_card_too_long_to_arrive_whole_is_not_sent(): void {
        $this->link();
        $details = str_repeat('Summarise the week. ', 400);

        $this->assertFalse((new whatsapp_confirmation_ui())->show(
            whatsapp_link_service::chatkey(self::BSUID),
            self::card('medium', $details)
        ));

        $this->assertSame([], $this->client->calls);
        $this->assertSame(0, $this->usage('outservice'));
    }

    /**
     * When Meta refuses the buttons the card is sent as text, which asks to reply SÍ or NO.
     */
    public function test_the_card_falls_back_to_text_when_the_buttons_fail(): void {
        $this->link();
        $this->client->responses['send_buttons'] = new cloud_api_exception(400, 131009, 'Parameter value is not valid');

        $this->assertTrue((new whatsapp_confirmation_ui())->show(whatsapp_link_service::chatkey(self::BSUID), self::card()));

        $texts = $this->client->calls_to('send_text');
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Create the agent', $texts[0]['args'][1]);
        $this->assertStringContainsString(get_string('whatsapp_confirm_reply', 'local_jedomi'), $texts[0]['args'][1]);
        $this->assertSame(1, $this->usage('outservice'));
    }

    /**
     * With the 24-hour window closed the card is not delivered and not held for later: nothing is sent, not even the
     * reply_ready template.
     */
    public function test_a_closed_window_delivers_nothing(): void {
        global $DB;
        $this->link(self::NOW - 2 * DAYSECS);

        $this->assertFalse((new whatsapp_confirmation_ui())->show(whatsapp_link_service::chatkey(self::BSUID), self::card()));

        $this->assertSame([], $this->client->calls);
        $this->assertFalse($DB->record_exists(
            whatsapp_link_service::SESSIONS_TABLE,
            ['chatid' => whatsapp_link_service::HELD_PREFIX . whatsapp_link_service::chatkey(self::BSUID)]
        ));
    }

    /**
     * At the monthly limit no card nor button is sent.
     */
    public function test_at_the_monthly_cap_no_card_is_sent(): void {
        $this->link();
        set_config('whatsapp_monthly_cap', 1, 'local_jedomi');
        usage_meter::add($this->userid, usage_meter::OUTSERVICE);
        usage_meter::add($this->userid, usage_meter::OUTSERVICE);

        $this->assertFalse((new whatsapp_confirmation_ui())->show(whatsapp_link_service::chatkey(self::BSUID), self::card()));

        $this->assertSame([], $this->client->calls_to('send_buttons'));
        $this->assertSame([], $this->client->calls_to('send_text'));
    }

    /**
     * A chat without a link gets nothing.
     */
    public function test_a_chat_without_link_gets_nothing(): void {
        $this->assertFalse((new whatsapp_confirmation_ui())->show(whatsapp_link_service::chatkey(self::BSUID), self::card()));
        $this->assertSame([], $this->client->calls);
    }

    /**
     * The reference of an action is short, stable and differs between actions.
     */
    public function test_the_reference_is_short_and_stable(): void {
        $this->assertSame(
            whatsapp_confirmation_ui::reference(self::ACTIONID),
            whatsapp_confirmation_ui::reference(self::ACTIONID)
        );
        $this->assertNotSame(
            whatsapp_confirmation_ui::reference(self::ACTIONID),
            whatsapp_confirmation_ui::reference('ZyXwVuTs87654321')
        );
    }
}
