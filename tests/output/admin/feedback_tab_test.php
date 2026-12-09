<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.


namespace local_jedomi\output\admin;

use local_jedomi\local\service\feedback_service;

/**
 * Tests for the Feedback tab of the Jedomi settings (3488).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\feedback_tab
 */
final class feedback_tab_test extends \advanced_testcase {
    /** @var string Address of the tab, as admin_settings.php builds it. */
    private const TABURL = '/local/jedomi/admin_settings.php';

    /**
     * The tab exports the four figures and the report.
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url(self::TABURL));
        $tab = new feedback_tab(['total' => 8, 'good' => 6, 'bad' => 2, 'withcomment' => 1], '<div id="the-report"></div>');

        $data = $tab->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame(8, $data['total']);
        $this->assertSame(6, $data['good']);
        $this->assertSame(get_string('feedback_count_percent', 'local_jedomi', ['count' => 2, 'percent' => 25]), $data['bad']);
        $this->assertSame(1, $data['withcomment']);
        $this->assertSame('<div id="the-report"></div>', $data['report']);
    }

    /**
     * The rendered tab has the four tiles that the module refreshes, and the report.
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url(self::TABURL));
        $tab = new feedback_tab(['total' => 8, 'good' => 6, 'bad' => 2, 'withcomment' => 1], '<div id="the-report"></div>');

        $html = $PAGE->get_renderer('local_jedomi')->render($tab);

        foreach (['total', 'good', 'bad', 'withcomment'] as $indicator) {
            $this->assertStringContainsString('data-indicator="' . $indicator . '"', $html);
        }
        $this->assertStringContainsString('data-region="local_jedomi/admin/feedback/report"', $html);
        $this->assertStringContainsString('<div id="the-report"></div>', $html);
    }

    /**
     * The tab built for a page has the report with its filters and the figures of every rating.
     */
    public function test_for_context_builds_the_report_and_the_figures(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url(self::TABURL));
        $user = $this->getDataGenerator()->create_user();
        feedback_service::record((int) $user->id, feedback_service::RATING_BAD, 's', 'An answer', 'm1', 'Vague');

        $html = $PAGE->get_renderer('local_jedomi')->render(feedback_tab::for_context(\context_system::instance()));

        $this->assertStringContainsString('An answer', $html);
        $this->assertStringContainsString('Vague', $html);
        $this->assertStringContainsString(
            get_string('feedback_count_percent', 'local_jedomi', ['count' => 1, 'percent' => 100]),
            $html
        );
    }
}
