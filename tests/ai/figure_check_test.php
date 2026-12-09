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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_jedomi\ai;

/**
 * Figures that no data tool gave in the question (3279).
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\ai\figure_check
 */
final class figure_check_test extends \advanced_testcase {
    public function test_it_finds_the_percentages_and_the_counts_of_students(): void {
        $text = 'El Grupo B tuvo un alcance del 40%, 8 estudiantes; antes 12,5 % y 7 students.';

        $this->assertSame(['40', '12.5', '8', '7'], figure_check::figures($text));
        $this->assertSame([], figure_check::figures('No hay datos para ese período.'));
    }

    public function test_figures_from_a_tool_answer_are_grounded(): void {
        $result = json_encode(['meta' => ['population' => 20], 'activities' => [['reachcount' => 3, 'reachpct' => 15]]]);

        $this->assertSame([], figure_check::ungrounded('Alcance del 15%, 3 estudiantes.', [$result]));
    }

    public function test_figures_no_tool_gave_are_not_grounded(): void {
        $result = json_encode(['meta' => ['population' => 20], 'activities' => [['reachcount' => 3, 'reachpct' => 15]]]);

        $this->assertSame(['40', '8'], figure_check::ungrounded('Alcance del 40%, 8 estudiantes.', [$result]));
        $this->assertSame(['55'], figure_check::ungrounded('Alcance del 55%.', []), 'Without any tool answer nothing is grounded.');
        $this->assertSame(
            ['5'],
            figure_check::ungrounded('5%', [json_encode(['reachpct' => 55, 'n' => 15])]),
            'A number inside another number is not a match.'
        );
    }

    public function test_a_peak_hour_is_grounded_only_by_an_hour_of_a_tool_answer(): void {
        $calendar = json_encode(['hours' => [['hour' => 9, 'activestudenthours' => 4], ['hour' => 15, 'activestudenthours' => 7]]]);
        $map = json_encode(['meta' => ['nodata' => true, 'population' => 14, 'minsize' => 5], 'activities' => []]);

        $this->assertSame(['15'], figure_check::times('La hora con más actividad fue a las 15:00.'));
        $this->assertSame(['14'], figure_check::times('El pico fue a las 14 h y el segundo a las 14:30.'));
        $this->assertSame([], figure_check::ungrounded('La hora pico fue a las 15:00.', [$calendar]));
        $this->assertSame(['14'], figure_check::ungrounded('La hora pico fue a las 14:00.', [$calendar]));
        $this->assertSame(
            ['14'],
            figure_check::ungrounded('La hora pico fue a las 14:00.', [$map]),
            '14 is the population here, not an hour.'
        );
    }

    public function test_the_retry_message_asks_for_the_tool_call_without_naming_a_plugin(): void {
        $message = figure_check::retry_message();

        $this->assertSame('user', $message['role']);
        $this->assertStringContainsString('no data tool gave', $message['content']);
        $this->assertStringNotContainsStringIgnoringCase('heatmap', $message['content']);
        $this->assertStringNotContainsString('_*', $message['content']);
    }

    public function test_the_answer_of_a_web_service_is_unwrapped_to_its_data(): void {
        $data = json_encode(['meta' => ['nodata' => true], 'reachpct' => 15]);

        $this->assertSame($data, figure_check::data_of(json_encode(['result' => $data])));
        $this->assertSame($data, figure_check::data_of($data), 'The answer of a plugin tool is already the data.');
        $this->assertSame('not json', figure_check::data_of('not json'));
        $this->assertSame(
            json_encode(['result' => 5, 'x' => 1]),
            figure_check::data_of(json_encode(['result' => 5, 'x' => 1])),
            'Only the wrapper of ws_execute, a "result" text alone, is opened.'
        );
    }

    public function test_a_question_where_every_data_answer_has_no_activity_is_detected(): void {
        $overview = json_encode(['meta' => ['nodata' => false, 'population' => 14], 'studentscounted' => 14, 'activestudents' => 0,
            'activepercent' => 0]);
        $map = json_encode(['meta' => ['nodata' => true, 'activestudents' => 0, 'population' => 14], 'activities' => []]);
        $withdata = json_encode(['meta' => ['nodata' => false, 'population' => 14], 'activities' => [['reachpct' => 50]]]);

        $this->assertTrue(figure_check::no_activity([$map]));
        $this->assertTrue(figure_check::no_activity([$overview, $map]), 'The overview of an empty period says 0 active.');
        $this->assertFalse(figure_check::no_activity([$map, $withdata]), 'One answer with data: the figures can be real.');
        $this->assertFalse(figure_check::no_activity([]), 'No tool answer: nothing to say about the period.');
        $this->assertFalse(figure_check::no_activity(['not json', $map]));
        $message = figure_check::no_activity_retry_message();
        $this->assertSame('user', $message['role']);
        $this->assertStringNotContainsStringIgnoringCase('heatmap', $message['content']);
    }
}
