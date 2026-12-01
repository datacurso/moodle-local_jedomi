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

namespace local_jedomi\proxy;

use local_jedomi\ai\client;
use local_jedomi\ai\fake_ai_client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_ai_client.php');
if (file_exists($CFG->dirroot . '/local/datacurso_heatmap/tests/fixtures/ai_fixtures.php')) {
    require_once($CFG->dirroot . '/local/datacurso_heatmap/tests/fixtures/ai_fixtures.php');
}

/**
 * The download link of the course story survives the anonymisation of the web chat: the AI gets the tool result
 * anonymised, repeats the link it received and the teacher still gets the exact original link.
 *
 * Skipped when Heatmap or its Jedomi tools are not installed.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Jedomi Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\proxy\handler
 */
final class handler_story_link_test extends \advanced_testcase {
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
        client::set_instance_for_testing(null);
        if (class_exists(\local_datacurso_heatmap\local\snapshot::class)) {
            \local_datacurso_heatmap\local\snapshot::reset_request_state();
        }
        parent::tearDown();
    }

    /**
     * Levels of anonymisation to check: the default one (none saved) and the strict one.
     *
     * @return array
     */
    public static function levels(): array {
        return ['default level' => [''], 'basic level' => ['basic'], 'strict level' => ['strict']];
    }

    /**
     * The teacher asks for the story, the model repeats the link it was given as a markdown link and the answer
     * streamed to the teacher carries the original link, with its plain parameters (dates, group, format).
     *
     * @dataProvider levels
     * @param string $level Anonymisation level; '' keeps the default.
     */
    public function test_story_link_reaches_the_teacher_intact(string $level): void {
        $data = $this->ai_course(6);
        set_config('snapshotsenabled', 0, 'local_datacurso_heatmap');
        if ($level !== '') {
            set_config('anonymization_level', $level, 'local_jedomi');
        }
        $teacher = $data['teacher'];
        $this->setUser($teacher);
        $from = userdate(time() - 10 * DAYSECS, '%Y-%m-%d', 99, false);
        $to = userdate(time(), '%Y-%m-%d', 99, false);

        $fake = new fake_ai_client();
        $fake->enqueue_tool_calls([['id' => 'call_1', 'type' => 'function', 'function' => [
            'name' => 'heatmap_get_course_story',
            'arguments' => json_encode(['courseid' => (int) $data['course']->id, 'from' => $from, 'to' => $to,
                'format' => 'pdf']),
        ]]]);
        $seenbymodel = '';
        $fake->oncall = function (int $number) use ($fake, &$seenbymodel): void {
            if ($number !== 2) {
                return;
            }
            $content = $fake->calls[1]['messages'][2]['content'];
            preg_match('/^<<<UNTRUSTED_DATA id=\w+ source="[^"]*">>>\n(.*)\n<<<END_UNTRUSTED_DATA id=\w+>>>$/s', $content, $m);
            $result = json_decode($m[1] ?? '', true);
            $seenbymodel = (string) ($result['downloadurl'] ?? '');
            $fake->enqueue_text("Here is the story: [Download the story]($seenbymodel)");
        };
        client::set_instance_for_testing($fake);
        $context = \context_course::instance($data['course']->id);

        $output = '';
        ob_start(static function (string $buffer) use (&$output): string {
            $output .= $buffer;
            return '';
        });
        try {
            handler::run([['role' => 'user', 'content' => "Give me the course story from $from to $to"]], 'teacher',
                (int) $teacher->id, null, $context);
        } finally {
            ob_end_flush();
        }

        $this->assertNotSame('', $seenbymodel, 'The tool result reached the model with a download link');
        $text = '';
        foreach (explode("\n", $output) as $line) {
            $event = str_starts_with($line, 'data: ') ? json_decode(substr($line, 6), true) : null;
            if (is_array($event) && isset($event['choices'][0]['delta']['content'])) {
                $text .= $event['choices'][0]['delta']['content'];
            }
        }
        $this->assertMatchesRegularExpression('~\[Download the story\]\((https?://[^)\s]+)\)~', $text);
        preg_match('~\[Download the story\]\(([^)\s]+)\)~', $text, $m);
        $delivered = new \moodle_url(html_entity_decode($m[1]));
        $this->assertSame((int) $data['course']->id, (int) $delivered->get_param('courseid'));
        // The link has plain parameters and no token; what the anonymiser masks in it is restored, so the story page
        // accepts it for this teacher.
        $this->assertNull($delivered->get_param('token'));
        $this->assertSame('pdf', $delivered->get_param('format'));
        $result = \local_datacurso_heatmap\local\story\request::from_link(
            $data['course'],
            (string) $delivered->get_param('from'),
            (string) $delivered->get_param('to'),
            (int) $delivered->get_param('groupid'),
            (string) $delivered->get_param('format')
        );
        $this->assertArrayHasKey('path', $result, "Level '$level': the delivered link does not open the story");
        $this->assertStringNotContainsString('[id_', $text);
    }
}
