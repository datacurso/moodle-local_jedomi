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

namespace local_jedomi\output\admin;

use local_jedomi\local\service\feedback_service;

/**
 * Tests for the Ratings tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\ratings_tab
 */
final class ratings_tab_test extends \advanced_testcase {
    /**
     * Build a tab with its summary and the HTML of its report.
     *
     * @return ratings_tab
     */
    private function tab(): ratings_tab {
        return new ratings_tab(['total' => 3, 'good' => 2, 'bad' => 1, 'percentgood' => 66.7], '<div id="ratings-report"></div>');
    }

    /**
     * The tab exports the summary and the report.
     *
     * @return void
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $data = $this->tab()->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame(3, $data['total']);
        $this->assertSame(2, $data['good']);
        $this->assertSame(1, $data['bad']);
        $this->assertSame(format_float(66.7, 1) . '%', $data['percentgood']);
        $this->assertSame('<div id="ratings-report"></div>', $data['report']);
    }

    /**
     * The rendered tab shows the summary for the ratings module and the report, without the hand-written filter form
     * and paging bar.
     *
     * @return void
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php'));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab());

        foreach (['total', 'good', 'bad', 'percentgood'] as $indicator) {
            $this->assertStringContainsString('data-indicator="' . $indicator . '"', $html);
        }
        $this->assertStringContainsString('data-region="local_jedomi/admin/ratings/report"', $html);
        $this->assertStringContainsString('<div id="ratings-report"></div>', $html);
        $this->assertStringNotContainsString('rt_rating', $html);
        $this->assertStringNotContainsString('rt_page', $html);
    }

    /**
     * The tab built as the settings page builds it, for an administrator, renders the ratings report with its rows.
     *
     * @return void
     */
    public function test_render_with_the_ratings_report(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/jedomi/admin_settings.php', ['tab' => 'ratings']));
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Pérez']);
        $DB->insert_record(feedback_service::TABLE, (object) [
            'userid' => $user->id, 'rating' => 'good', 'sessionid' => 's', 'messagetext' => 'Answer',
            'timecreated' => 1000, 'timemodified' => 1000,
        ]);

        $html = $PAGE->get_renderer('local_jedomi')->render(ratings_tab::create(\context_system::instance()));

        $this->assertStringContainsString('data-region="core_reportbuilder/report"', $html);
        $this->assertStringContainsString('Ana Pérez', $html);
        $this->assertMatchesRegularExpression('/data-indicator="total"[^>]*>1</', $html);
    }
}
