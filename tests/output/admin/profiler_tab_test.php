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

/**
 * Tests for the Profiler tab of the Jedomi settings.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\output\admin\profiler_tab
 */
final class profiler_tab_test extends \advanced_testcase {
    /** @var string Address of the tab, as admin_settings.php builds it. */
    private const TABURL = '/local/jedomi/admin_settings.php';

    /**
     * Build a tab with its indicators, the view and the HTML of the report of that view.
     *
     * @param string $view View shown.
     * @return profiler_tab
     */
    private function tab(string $view = profiler_tab::VIEW_RECENT): profiler_tab {
        $aggregate = (object) ['total_queries' => 12, 'slow_queries' => 2, 'avg_duration_ms' => 3.5, 'max_duration_ms' => 1500];
        return new profiler_tab(
            $aggregate,
            $view,
            '<div id="the-report"></div>',
            new \moodle_url(self::TABURL, ['tab' => 'profiler'])
        );
    }

    /**
     * MDL-UNIT-100: the tab exports the indicators and the report of the view.
     *
     * @return void
     */
    public function test_export_for_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url(self::TABURL));

        $data = $this->tab()->export_for_template($PAGE->get_renderer('local_jedomi'));

        $this->assertSame(12, $data['total']);
        $this->assertSame(2, $data['slow']);
        $this->assertSame(get_string('query_profiler_ms', 'local_jedomi', '3.50'), $data['avg']);
        $this->assertSame(get_string('query_profiler_ms', 'local_jedomi', '1500.00'), $data['max']);
        $this->assertSame('<div id="the-report"></div>', $data['report']);
        $this->assertTrue($data['isrecent']);
        $this->assertFalse($data['isgrouped']);
    }

    /**
     * MDL-UNIT-100: the rendered tab shows the indicators, the view selector and the report, without the hand-written
     * filter form and paging bar.
     *
     * @return void
     */
    public function test_render(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url(self::TABURL));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab());

        foreach (['total', 'slow', 'avg', 'max'] as $indicator) {
            $this->assertStringContainsString('data-indicator="' . $indicator . '"', $html);
        }
        $this->assertStringContainsString('data-region="local_jedomi/admin/profiler/recent"', $html);
        $this->assertStringContainsString('<div id="the-report"></div>', $html);
        $this->assertStringContainsString('view=grouped', $html);
        $this->assertStringContainsString('view=recent', $html);
        $this->assertStringNotContainsString('qp_min_ms', $html);
        $this->assertStringNotContainsString('qp_sort', $html);
    }

    /**
     * MDL-UNIT-100: the grouped view has no recent queries region, which the profiler module watches for reloads.
     *
     * @return void
     */
    public function test_render_grouped_has_no_recent_region(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url(new \moodle_url(self::TABURL));

        $html = $PAGE->get_renderer('local_jedomi')->render($this->tab(profiler_tab::VIEW_GROUPED));

        $this->assertStringContainsString('<div id="the-report"></div>', $html);
        $this->assertStringNotContainsString('data-region="local_jedomi/admin/profiler/recent"', $html);
        $this->assertStringContainsString('data-indicator="total"', $html);
    }

    /**
     * MDL-UNIT-100: the view comes from a whitelist; a missing or invalid value falls back to the grouped view.
     *
     * @return void
     */
    public function test_resolve_view(): void {
        $this->assertSame('grouped', profiler_tab::resolve_view('grouped'));
        $this->assertSame('recent', profiler_tab::resolve_view('recent'));
        $this->assertSame('grouped', profiler_tab::resolve_view(''));
        $this->assertSame('grouped', profiler_tab::resolve_view('bogus'));
        $this->assertSame('grouped', profiler_tab::resolve_view('RECENT'));
    }

    /**
     * MDL-UNIT-100: only the report of the selected view is built; the default view is the grouped queries.
     *
     * @dataProvider view_provider
     * @param string $requested Value of the view parameter.
     * @param string $expectedview View shown.
     * @param string $present Header of a column of the report that must be on the page.
     * @param string $absent Header of a column of the other report.
     * @return void
     */
    public function test_for_view_builds_only_selected_report(
        string $requested,
        string $expectedview,
        string $present,
        string $absent
    ): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url(self::TABURL));
        \local_jedomi\agent\query_profiler::log_query(0, 'SELECT 1', 5.0, 1, 'web', 0);

        $url = new \moodle_url(self::TABURL, ['tab' => 'profiler']);
        $tab = profiler_tab::for_view($requested, \context_system::instance(), $url);
        $html = $PAGE->get_renderer('local_jedomi')->render($tab);

        $this->assertSame($expectedview, $tab->get_view());
        $this->assertStringContainsString('>' . get_string($present, 'local_jedomi') . '<', $html);
        $this->assertStringNotContainsString('>' . get_string($absent, 'local_jedomi') . '<', $html);
        $this->assertStringContainsString('data-indicator="total"', $html);
    }

    /**
     * Views to request and what each one shows.
     *
     * @return array
     */
    public static function view_provider(): array {
        return [
            'default' => ['', 'grouped', 'query_profiler_count', 'query_profiler_rows'],
            'grouped' => ['grouped', 'grouped', 'query_profiler_count', 'query_profiler_rows'],
            'recent' => ['recent', 'recent', 'query_profiler_rows', 'query_profiler_count'],
            'invalid' => ['nonsense', 'grouped', 'query_profiler_count', 'query_profiler_rows'],
        ];
    }
}
