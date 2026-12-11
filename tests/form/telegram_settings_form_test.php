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

/**
 * Tests for the Telegram form of the Integrations tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\form\telegram_settings_form
 */
final class telegram_settings_form_test extends \advanced_testcase {
    /**
     * Valid values for every field.
     *
     * @return array
     */
    private function valid_submission(): array {
        return [
            'telegram_bot_token' => '',
            'telegram_rate_limit' => 30,
            'telegram_cooldown' => 5,
            'telegram_max_turns' => 10,
            'telegram_gateway_timeout' => 45,
            'telegram_role_visible_3' => 0,
            'telegram_role_visible_5' => 1,
        ];
    }

    /**
     * MDL-UNIT-005: a valid submission returns the limits and the visible roles.
     *
     * @return void
     */
    public function test_valid_submission_is_returned(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $roles = [['id' => 3, 'shortname' => 'editingteacher', 'name' => 'Teacher'],
            ['id' => 5, 'shortname' => 'student', 'name' => 'Student']];
        telegram_settings_form::mock_submit($this->valid_submission());

        $data = (new telegram_settings_form(null, ['roles' => $roles, 'tokenset' => false]))->get_data();

        $this->assertSame(30, (int) $data->telegram_rate_limit);
        $this->assertSame(45, (int) $data->telegram_gateway_timeout);
        $this->assertSame([5], telegram_settings_form::visible_role_ids($data, $roles));
        $this->assertEmpty($data->regeneratesecret ?? '');
    }

    /**
     * The Register the webhook again button is a no-submit button shown only when a bot token is stored.
     *
     * @return void
     */
    public function test_register_webhook_button_is_shown_only_with_a_token(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $pattern = '/<input[^>]*name="registerwebhook"[^>]*data-no-submit="1"/';

        $withtoken = new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]);
        $this->assertMatchesRegularExpression($pattern, $withtoken->render());
        $this->assertStringContainsString(get_string('telegram_register_webhook', 'local_jedomi'), $withtoken->render());

        $withouttoken = new telegram_settings_form(null, ['roles' => [], 'tokenset' => false]);
        $this->assertStringNotContainsString('name="registerwebhook"', $withouttoken->render());
    }

    /**
     * The bot token is removed with a no-submit danger button that asks for confirmation, shown only when a token is
     * stored; the former checkbox is gone. Regenerate secret asks for confirmation the same way.
     *
     * @return void
     */
    public function test_remove_token_is_a_confirmed_button_shown_only_with_a_token(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = (new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]))->render();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="telegramremovetoken"[^>]*data-no-submit="1"/',
            $html
        );
        $this->assertMatchesRegularExpression('/<input[^>]*class="[^"]*btn-danger[^"]*"[^>]*name="telegramremovetoken"/', $html);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="telegramremovetoken"[^>]*data-action="local_jedomi\/admin\/integrations\/confirm"/',
            $html
        );
        $this->assertStringContainsString(s(get_string('telegram_remove_token_confirm', 'local_jedomi')), $html);
        $this->assertStringNotContainsString('name="telegram_remove_token"', $html);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="regeneratesecret"[^>]*data-action="local_jedomi\/admin\/integrations\/confirm"/',
            $html
        );
        $this->assertStringContainsString(s(get_string('telegram_regenerate_confirm', 'local_jedomi')), $html);

        $html = (new telegram_settings_form(null, ['roles' => [], 'tokenset' => false]))->render();
        $this->assertStringNotContainsString('name="telegramremovetoken"', $html);
    }

    /**
     * Every action button is rendered with its own help icon right beside it, in the same format (a submit button
     * alone does not show a help icon in the Boost theme).
     *
     * @return void
     */
    public function test_every_action_button_has_a_help_icon(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]);
        $html = $form->render();

        $buttons = ['regeneratesecret' => 'telegram_webhook_secret', 'registerwebhook' => 'telegram_register_webhook',
            'telegramremovetoken' => 'telegram_remove_token'];
        foreach ($buttons as $name => $identifier) {
            $this->assertMatchesRegularExpression(
                '/name="' . $name . '"(?:(?!<input).)*?data-toggle="popover"(?:(?!<input).)*?'
                    . preg_quote(s(get_string($identifier, 'local_jedomi')), '/') . '/s',
                $html,
                "{$name} shows the help of {$identifier} beside it"
            );
        }
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        $this->assertFalse($mform->elementExists('regeneratesecret_help'), 'The static help line is replaced');
    }

    /**
     * The help and the confirmation of the webhook buttons say which one keeps the messages Telegram is still holding.
     *
     * @return void
     */
    public function test_webhook_button_help_explains_the_pending_messages(): void {
        $regenerate = get_string('telegram_webhook_secret_help', 'local_jedomi');
        $confirm = get_string('telegram_regenerate_confirm', 'local_jedomi');
        $register = get_string('telegram_register_webhook_help', 'local_jedomi');

        $this->assertStringContainsString('discards', $regenerate);
        $this->assertStringContainsString('discarded', $confirm);
        $this->assertStringContainsString('keeps', $register);
        $this->assertStringContainsString('address', $register);
    }

    /**
     * Values outside the allowed ranges.
     *
     * @return array
     */
    public static function out_of_range_provider(): array {
        return [
            'rate limit above 1000' => ['telegram_rate_limit', 1001],
            'negative cooldown' => ['telegram_cooldown', -1],
            'zero max turns' => ['telegram_max_turns', 0],
            'timeout below 5' => ['telegram_gateway_timeout', 4],
            'timeout above the effective limit' => ['telegram_gateway_timeout', 51],
        ];
    }

    /**
     * MDL-UNIT-005: values outside the allowed ranges are rejected and the form returns no data to save.
     *
     * @dataProvider out_of_range_provider
     * @param string $field Field name.
     * @param int $value Submitted value.
     * @return void
     */
    public function test_out_of_range_values_are_rejected(string $field, int $value): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        telegram_settings_form::mock_submit([$field => $value] + $this->valid_submission());

        $form = new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]);

        $this->assertNull($form->get_data());
    }

    /**
     * Allowed range of each number field, as documented for the administrator.
     *
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function range_provider(): array {
        return [
            'message limit' => ['telegram_rate_limit', 0, 1000],
            'block time' => ['telegram_cooldown', 0, 1440],
            'max turns' => ['telegram_max_turns', 1, 100],
            'AI response time' => ['telegram_gateway_timeout', 5, 50],
        ];
    }

    /**
     * MDL-UNIT-005: the exact limits of each range are accepted.
     *
     * @dataProvider range_provider
     * @param string $field Field name.
     * @param int $min Smallest accepted value.
     * @param int $max Largest accepted value.
     * @return void
     */
    public function test_values_at_the_limits_are_accepted(string $field, int $min, int $max): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach ([$min, $max] as $value) {
            telegram_settings_form::mock_submit([$field => $value] + $this->valid_submission());
            $data = (new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]))->get_data();

            $this->assertNotNull($data, "{$field}={$value} must be accepted");
            $this->assertSame($value, (int) $data->{$field});
        }
    }

    /**
     * MDL-UNIT-005: a value just outside a range gets the message that states the limits, and nothing is returned to save.
     *
     * @dataProvider range_provider
     * @param string $field Field name.
     * @param int $min Smallest accepted value.
     * @param int $max Largest accepted value.
     * @return void
     */
    public function test_values_just_outside_the_limits_show_the_range_message(string $field, int $min, int $max): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $expected = get_string('error_value_range', 'local_jedomi', ['min' => $min, 'max' => $max]);

        foreach ([$min - 1, $max + 1] as $value) {
            $submission = [$field => $value] + $this->valid_submission();
            telegram_settings_form::mock_submit($submission);
            $form = new telegram_settings_form(null, ['roles' => [], 'tokenset' => true]);

            $this->assertNull($form->get_data(), "{$field}={$value} must not be returned to save");
            $errors = $form->validation($submission, []);
            $this->assertSame([$field => $expected], $errors);
            $this->assertStringContainsString((string) $min, $errors[$field]);
            $this->assertStringContainsString((string) $max, $errors[$field]);
        }
    }
}
