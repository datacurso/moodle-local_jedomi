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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Tests for the collapsed state of the quick actions of the sidebar, kept as a user preference.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_jedomi_user_preferences
 * @covers     ::local_jedomi_get_sidebar_config
 */
final class quick_actions_preference_test extends \advanced_testcase {
    /** @var string Name of the preference. */
    private const PREFERENCE = 'local_jedomi_quick_actions_collapsed';

    /**
     * The preference is declared, so core_user can write it, and only accepts 0 and 1.
     *
     * @return void
     */
    public function test_preference_is_declared_with_allowed_values(): void {
        $this->resetAfterTest();
        \core_user::reset_caches();

        $definition = \core_user::get_preference_definition(self::PREFERENCE);

        $this->assertSame(PARAM_INT, $definition['type']);
        $this->assertSame([0, 1], $definition['choices']);
        $this->assertSame(0, $definition['default']);
        $this->assertSame(0, \core_user::clean_preference('7', self::PREFERENCE));
        $this->assertSame(0, \core_user::clean_preference('abc', self::PREFERENCE));
        $this->assertSame(1, \core_user::clean_preference('1', self::PREFERENCE));
        $this->assertSame(0, \core_user::clean_preference('0', self::PREFERENCE));
    }

    /**
     * Only the user can change their own preference.
     *
     * @return void
     */
    public function test_preference_is_editable_only_by_its_owner(): void {
        $this->resetAfterTest();
        \core_user::reset_caches();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->assertTrue(\core_user::can_edit_preference(self::PREFERENCE, $user));
        $this->assertFalse(\core_user::can_edit_preference(self::PREFERENCE, $other));
    }

    /**
     * The sidebar configuration exports the collapsed state from the preference of the user.
     *
     * @return void
     */
    public function test_sidebar_config_exports_the_collapsed_state(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/local/jedomi/ajax/sidebar_config.php');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->assertFalse(local_jedomi_get_sidebar_config()['quick_actions_collapsed']);

        set_user_preference(self::PREFERENCE, 1, $user);
        $this->assertTrue(local_jedomi_get_sidebar_config()['quick_actions_collapsed']);

        set_user_preference(self::PREFERENCE, 0, $user);
        $this->assertFalse(local_jedomi_get_sidebar_config()['quick_actions_collapsed']);
    }

    /**
     * The configuration has the strings of the quick actions title and toggle.
     *
     * @return void
     */
    public function test_sidebar_config_has_the_toggle_strings(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/local/jedomi/ajax/sidebar_config.php');
        $this->setUser($this->getDataGenerator()->create_user());

        $strings = local_jedomi_get_sidebar_config()['strings'];

        $this->assertSame('Quick actions', $strings['quick_actions_title']);
        $this->assertSame('Hide', $strings['quick_actions_hide']);
        $this->assertSame('Show', $strings['quick_actions_show']);
    }

    /**
     * The configuration has the strings of the button that shows the quick actions that do not fit.
     *
     * @return void
     */
    public function test_sidebar_config_has_the_show_more_strings(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/local/jedomi/ajax/sidebar_config.php');
        $this->setUser($this->getDataGenerator()->create_user());

        $strings = local_jedomi_get_sidebar_config()['strings'];

        $this->assertSame('+{$a} more', $strings['quick_actions_more']);
        $this->assertSame('Show less', $strings['quick_actions_less']);
    }

    /**
     * The panel renders the title, the toggle and the initial state from the preference.
     *
     * @return void
     */
    public function test_template_renders_the_state_from_the_preference(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/'));
        $strings = ['quick_actions_title' => 'Quick actions', 'quick_actions_hide' => 'Hide',
            'quick_actions_show' => 'Show'];

        $expanded = $OUTPUT->render_from_template('local_jedomi/sidebar', ['strings' => $strings,
            'quick_actions_collapsed' => false]);
        $collapsed = $OUTPUT->render_from_template('local_jedomi/sidebar', ['strings' => $strings,
            'quick_actions_collapsed' => true]);

        $toggleattr = 'data-action="local_jedomi/sidebar/quick-actions-toggle"';
        $toggletag = '~<button\b[^>]*' . $toggleattr . '[^>]*>~';
        $hidden = '~id="jedomi-quick-actions"[^>]*\bhidden\b~';

        $this->assertStringContainsString('Quick actions', $expanded);
        $this->assertSame(1, preg_match($toggletag, $expanded, $toggle));
        $this->assertStringContainsString('aria-expanded="true"', $toggle[0]);
        $this->assertStringContainsString('aria-controls="jedomi-quick-actions"', $toggle[0]);
        $this->assertMatchesRegularExpression('~' . $toggleattr . '[^>]*>\s*Hide\s*<~', $expanded);
        $this->assertDoesNotMatchRegularExpression($hidden, $expanded);

        $this->assertSame(1, preg_match($toggletag, $collapsed, $toggle));
        $this->assertStringContainsString('aria-expanded="false"', $toggle[0]);
        $this->assertMatchesRegularExpression('~' . $toggleattr . '[^>]*>\s*Show\s*<~', $collapsed);
        $this->assertMatchesRegularExpression($hidden, $collapsed);
    }

    /**
     * The preference is declared in the privacy metadata and exported with the data of the user.
     *
     * @return void
     */
    public function test_preference_is_declared_and_exported_for_privacy(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $collection = \local_jedomi\privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('local_jedomi'));

        $preferences = array_filter(
            $collection->get_collection(),
            fn($item) => $item instanceof \core_privacy\local\metadata\types\user_preference
        );
        $names = array_map(fn($item) => $item->get_name(), $preferences);
        $this->assertContains(self::PREFERENCE, $names);

        set_user_preference(self::PREFERENCE, 1, $user);
        \local_jedomi\privacy\provider::export_user_preferences($user->id);
        $writer = \core_privacy\local\request\writer::with_context(\context_system::instance());
        $exported = $writer->get_user_preferences('local_jedomi');
        $this->assertSame('1', $exported->{self::PREFERENCE}->value);
    }
}
