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

namespace local_jedomi\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
if (file_exists($CFG->dirroot . '/local/datacurso_heatmap/tests/fixtures/ai_fixtures.php')) {
    require_once($CFG->dirroot . '/local/datacurso_heatmap/tests/fixtures/ai_fixtures.php');
}

/**
 * The course story of Heatmap asked through Jedomi: the tool is offered to the teacher, answers a signed link and the
 * link opens a real PDF or Excel file for the requested dates.
 *
 * Skipped when Heatmap or its Jedomi tools are not installed.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Jedomi Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\plugin_tools
 */
final class plugin_tools_heatmap_story_test extends \advanced_testcase {
    use \local_datacurso_heatmap\ai_fixtures;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\local_datacurso_heatmap\local\ai\jedomi_hook::class)) {
            $this->markTestSkipped('local_datacurso_heatmap with its Jedomi tools is not installed.');
        }
        $this->resetAfterTest();
    }

    #[\Override]
    protected function tearDown(): void {
        if (class_exists(\local_datacurso_heatmap\local\snapshot::class)) {
            \local_datacurso_heatmap\local\snapshot::reset_request_state();
        }
        parent::tearDown();
    }

    /**
     * Ask the story tool as the teacher of a course with data and return the answer.
     *
     * @param array $data Course data of ai_course().
     * @param string $format pdf or xlsx.
     * @param string $from First day.
     * @param string $to Last day.
     * @return array Decoded answer of the tool.
     */
    private function ask_story(array $data, string $format, string $from, string $to): array {
        set_config('snapshotsenabled', 0, 'local_datacurso_heatmap');
        $this->setUser($data['teacher']);
        $context = \context_course::instance($data['course']->id);
        $tools = plugin_tools::available((int) $data['teacher']->id, $context, 'web');
        $this->assertArrayHasKey('heatmap_get_course_story', $tools);
        $this->assertTrue(plugin_tools::is_read_only($tools['heatmap_get_course_story']));
        $answer = plugin_tools::execute($tools['heatmap_get_course_story'], [
            'courseid' => (int) $data['course']->id, 'from' => $from, 'to' => $to, 'format' => $format,
        ]);
        return json_decode($answer, true);
    }

    /**
     * Resolve a download link as the story page does, without sending the file.
     *
     * @param array $data Course data of ai_course().
     * @param string $downloadurl Link the tool answered.
     * @return array Result of the request.
     */
    private function resolve(array $data, string $downloadurl): array {
        $url = new \moodle_url($downloadurl);
        $this->assertSame((int) $data['course']->id, (int) $url->get_param('courseid'));
        // The link carries plain parameters only: no signed token to copy wrong.
        $this->assertNull($url->get_param('token'));
        return \local_datacurso_heatmap\local\story\request::from_link(
            $data['course'],
            (string) $url->get_param('from'),
            (string) $url->get_param('to'),
            (int) $url->get_param('groupid'),
            (string) $url->get_param('format')
        );
    }

    /**
     * The teacher asks for the story of some dates: the tool is offered in the web chat, answers a link on the site
     * and the link gives a real PDF named with the requested dates.
     */
    public function test_teacher_gets_a_pdf_story_for_the_requested_dates(): void {
        $data = $this->ai_course(6);
        $from = userdate(time() - 10 * DAYSECS, '%Y-%m-%d', 99, false);
        $to = userdate(time(), '%Y-%m-%d', 99, false);

        $answer = $this->ask_story($data, 'pdf', $from, $to);

        $this->assertNotSame('', $answer['downloadurl']);
        $this->assertSame(get_string('story:pdflabel', 'local_datacurso_heatmap'), $answer['downloadlabel']);
        $this->assertArrayNotHasKey('expires', $answer);
        $this->assertStringStartsWith((new \moodle_url('/local/datacurso_heatmap/story.php'))->out(false), $answer['downloadurl']);
        $this->assertStringContainsString("-story-{$from}_{$to}", $answer['filename']);
        $result = $this->resolve($data, $answer['downloadurl']);
        $this->assertArrayHasKey('path', $result);
        $this->assertSame('application/pdf', $result['mimetype']);
        $this->assertStringContainsString("-story-{$from}_{$to}-", $result['filename']);
        $this->assertStringEndsWith('.pdf', $result['filename']);
        $this->assertSame('%PDF', file_get_contents($result['path'], false, null, 0, 4));
    }

    /**
     * The same request in Excel gives a real XLSX file (a zip) named with the requested dates.
     */
    public function test_teacher_gets_an_excel_story_for_the_requested_dates(): void {
        $data = $this->ai_course(6);
        $from = userdate(time() - 10 * DAYSECS, '%Y-%m-%d', 99, false);
        $to = userdate(time(), '%Y-%m-%d', 99, false);

        $answer = $this->ask_story($data, 'xlsx', $from, $to);

        $this->assertNotSame('', $answer['downloadurl']);
        $this->assertSame(get_string('story:xlsxlabel', 'local_datacurso_heatmap'), $answer['downloadlabel']);
        $result = $this->resolve($data, $answer['downloadurl']);
        $this->assertArrayHasKey('path', $result);
        $this->assertStringEndsWith('.xlsx', $result['filename']);
        $this->assertStringContainsString("-story-{$from}_{$to}-", $result['filename']);
        $this->assertSame('PK', file_get_contents($result['path'], false, null, 0, 2));
    }

    /**
     * A student is not offered the story tool, and naming it gives no link.
     */
    public function test_student_is_not_offered_the_story_tool(): void {
        $data = $this->ai_course(6);
        $student = $data['students'][0];
        $this->setUser($student);
        $context = \context_course::instance($data['course']->id);

        $tools = plugin_tools::available((int) $student->id, $context, 'web');

        $this->assertArrayNotHasKey('heatmap_get_course_story', $tools);
        $this->assertSame([], array_filter(array_keys($tools), static fn($n) => str_starts_with($n, 'heatmap_')));
    }
}
