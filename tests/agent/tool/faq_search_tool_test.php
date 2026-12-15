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

namespace local_jedomi\agent\tool;

use local_jedomi\local\visitor_tools;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/lib.php');

/**
 * Tests for the FAQ search tool, fed by a Moodle glossary.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\agent\tool\faq_search_tool
 * @covers     \local_jedomi\local\faq
 */
final class faq_search_tool_test extends \advanced_testcase {
    /**
     * Run the tool for the current user.
     *
     * @param array $args Tool arguments.
     * @return array Decoded result.
     */
    private function run_tool(array $args): array {
        return json_decode(faq_search_tool::run($args), true);
    }

    /**
     * Create a glossary on the front page and configure it as the FAQ source.
     *
     * @return \stdClass Glossary module record (with cmid).
     */
    private function create_glossary(): \stdClass {
        $glossary = $this->getDataGenerator()->create_module('glossary', ['course' => SITEID]);
        set_config('faq_glossary_cmid', $glossary->cmid, 'local_jedomi');
        return $glossary;
    }

    /**
     * Add an entry to a glossary.
     *
     * @param \stdClass $glossary Glossary.
     * @param string $concept Concept.
     * @param string $definition Definition.
     * @param bool $approved Whether the entry is approved.
     * @param string[] $aliases Aliases.
     * @return \stdClass Entry.
     */
    private function add_entry(
        \stdClass $glossary,
        string $concept,
        string $definition,
        bool $approved = true,
        array $aliases = []
    ): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_glossary');
        $entry = $generator->create_content($glossary, [
            'concept' => $concept,
            'definition' => $definition,
            'approved' => $approved ? 1 : 0,
        ], $aliases);
        return $entry;
    }

    /**
     * Concepts of the entries of a result.
     *
     * @param array $result Decoded result.
     * @return string[]
     */
    private function concepts(array $result): array {
        return array_column($result['entries'], 'concept');
    }

    /**
     * The tool is offered in the web chat and in Telegram (which runs as the linked user), never to the agents.
     */
    public function test_tool_is_offered_in_the_web_chat_and_telegram_only(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        foreach (['web' => true, 'telegram' => true, 'agent' => false] as $channel => $offered) {
            $names = array_column(
                array_column(local_jedomi_get_tool_definitions('student', (int) $student->id, $channel), 'function'),
                'name'
            );
            $this->assertSame($offered, in_array('faq_search', $names, true), $channel);
        }
    }

    /**
     * The tool reads as the session user: a run for another user is refused, a run for the session user works.
     */
    public function test_run_for_another_user_than_the_session_user_is_refused(): void {
        $this->resetAfterTest();
        set_config('support_channels', 'Write to help@example.org', 'local_jedomi');
        $student = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $this->assertSame(
            ['error' => 'permission_denied'],
            json_decode(faq_search_tool::run(['query' => 'help'], (int) $other->id), true)
        );
        $result = json_decode(faq_search_tool::run(['query' => 'help'], (int) $student->id), true);
        $this->assertSame('Write to help@example.org', $result['support_channels']['text']);
    }

    /**
     * Without a configured glossary only the support channels text comes back.
     */
    public function test_without_glossary_only_the_support_channels_setting_is_returned(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        set_config('support_channels', 'Write to help@example.org', 'local_jedomi');

        $result = $this->run_tool(['query' => 'matricula']);

        $this->assertSame([], $result['entries']);
        $this->assertSame('Write to help@example.org', $result['support_channels']['text']);
        $this->assertSame([], $result['support_channels']['entries']);
    }

    /**
     * Only approved entries are searched.
     */
    public function test_only_approved_entries_are_returned(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');
        $this->add_entry($glossary, 'Matricula pendiente', 'Sin aprobar.', false);

        $result = $this->run_tool(['query' => 'matricula']);

        $this->assertSame(['Matricula'], $this->concepts($result));
    }

    /**
     * Concept matches rank above alias matches, which rank above definition matches.
     */
    public function test_scoring_ranks_concept_over_alias_over_definition(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Horarios', 'Consulta la pagina de certificado de notas.');
        $this->add_entry($glossary, 'Constancias', 'Documentos oficiales.', true, ['Certificado']);
        $this->add_entry($glossary, 'Certificado de estudios', 'Se solicita en linea.');
        $this->add_entry($glossary, 'Otro tema', 'Nada que ver.');

        $result = $this->run_tool(['query' => 'certificado']);

        $this->assertSame(['Certificado de estudios', 'Constancias', 'Horarios'], $this->concepts($result));
    }

    /**
     * Matching ignores case and accents of the query terms case, and the answer is plain text and trimmed.
     */
    public function test_answer_is_plain_text_and_trimmed(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Becas', '<p>Hay <b>becas</b> disponibles.</p>' . str_repeat(' palabra', 300));

        $result = $this->run_tool(['query' => 'BECAS']);

        $answer = $result['entries'][0]['answer'];
        $this->assertStringStartsWith('Hay becas disponibles.', $answer);
        $this->assertStringNotContainsString('<', $answer);
        $this->assertLessThanOrEqual(800, \core_text::strlen($answer));
    }

    /**
     * The limit defaults to 5 and is capped at 10.
     */
    public function test_limit_is_capped(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        for ($i = 1; $i <= 12; $i++) {
            $this->add_entry($glossary, "Tramite {$i}", 'Detalle del tramite.');
        }

        $this->assertCount(5, $this->run_tool(['query' => 'tramite'])['entries']);
        $this->assertCount(2, $this->run_tool(['query' => 'tramite', 'limit' => 2])['entries']);
        $this->assertCount(10, $this->run_tool(['query' => 'tramite', 'limit' => 50])['entries']);
    }

    /**
     * Entries of a category named like support channels are returned as channels, together with the setting text.
     */
    public function test_support_channel_category_entries_are_extracted(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Secretaria', 'Lunes a viernes 8-16 h.');
        $mail = $this->add_entry($glossary, 'Correo', 'help@example.org');
        $this->getDataGenerator()->get_plugin_generator('mod_glossary')
            ->create_category($glossary, ['name' => 'Canales de atención'], [$mail]);
        set_config('support_channels', 'Telefono 123', 'local_jedomi');

        $result = $this->run_tool(['query' => 'secretaria']);

        $this->assertSame(['Secretaria'], $this->concepts($result));
        $this->assertSame(['Correo'], array_column($result['support_channels']['entries'], 'concept'));
        $this->assertSame('help@example.org', $result['support_channels']['entries'][0]['answer']);
        $this->assertSame('Telefono 123', $result['support_channels']['text']);
    }

    /**
     * A hidden glossary exposes only the support channels text.
     */
    public function test_hidden_glossary_is_not_exposed(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');
        set_coursemodule_visible($glossary->cmid, 0);
        set_config('support_channels', 'Telefono 123', 'local_jedomi');

        $result = $this->run_tool(['query' => 'matricula']);

        $this->assertSame([], $result['entries']);
        $this->assertSame('Telefono 123', $result['support_channels']['text']);
    }

    /**
     * A visitor gets the glossary while the guest role can view it, and not when the guest is prohibited.
     */
    public function test_visitor_needs_the_guest_to_view_the_glossary(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');
        $this->assertSame(['Matricula'], $this->concepts($this->run_tool(['query' => 'matricula'])));

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'guest'], MUST_EXIST);
        assign_capability('mod/glossary:view', CAP_PROHIBIT, $roleid, \context_module::instance($glossary->cmid)->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertSame([], $this->run_tool(['query' => 'matricula'])['entries']);
    }

    /**
     * The guest user is treated as a visitor too.
     */
    public function test_guest_user_gets_the_glossary(): void {
        $this->resetAfterTest();
        $this->setGuestUser();
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');

        $this->assertSame(['Matricula'], $this->concepts($this->run_tool(['query' => 'matricula'])));
    }

    /**
     * A logged-in student gets the glossary and the tool is offered to them.
     */
    public function test_student_is_offered_the_tool_and_gets_entries(): void {
        $this->resetAfterTest();
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $names = array_column(array_column(local_jedomi_get_tool_definitions('student', (int) $student->id), 'function'), 'name');
        $this->assertContains('faq_search', $names);
        $this->assertSame(['Matricula'], $this->concepts($this->run_tool(['query' => 'matricula'])));
    }

    /**
     * Without the catalogue capability the tool is not offered and refuses to run.
     */
    public function test_tool_is_not_offered_without_the_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'user'], MUST_EXIST);
        assign_capability('local/jedomi:viewcatalogue', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(faq_search_tool::is_offered((int) $student->id));
        $names = array_column(array_column(local_jedomi_get_tool_definitions('student', (int) $student->id), 'function'), 'name');
        $this->assertNotContains('faq_search', $names);
        $this->assertSame(['error' => 'permission_denied'], $this->run_tool(['query' => 'matricula']));
    }

    /**
     * The visitor whitelist registers the FAQ tool.
     */
    public function test_faq_search_is_registered_for_visitors(): void {
        $this->resetAfterTest();
        $this->setUser(null);

        $names = array_column(array_column(visitor_tools::definitions(), 'function'), 'name');

        $this->assertContains('faq_search', $names);
    }

    /**
     * An empty query returns no entries, only the channels.
     */
    public function test_empty_query_returns_no_entries(): void {
        $this->resetAfterTest();
        $this->setUser(null);
        $glossary = $this->create_glossary();
        $this->add_entry($glossary, 'Matricula', 'Se hace en secretaria.');

        $this->assertSame([], $this->run_tool(['query' => '  '])['entries']);
    }
}
