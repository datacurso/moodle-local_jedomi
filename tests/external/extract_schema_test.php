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

namespace local_jedomi\external;

/**
 * Tests for the database schema function of the companion service.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\external\extract_schema
 */
final class extract_schema_test extends \advanced_testcase {
    /** @var string Secret of the site used by the tests. */
    private const SECRET = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('hmac_secret', self::SECRET, 'local_jedomi');
    }

    /**
     * Tables of the schema returned for some domains, through the signed web service.
     *
     * @param string[] $domains Substrings of the table names.
     * @return array Decoded schema.
     */
    private function schema(array $domains): array {
        $params = ['include_row_counts' => false, 'domains' => $domains];
        ksort($params);
        $hash = hash('sha256', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $now = time();
        $signature = hash_hmac('sha256', "local_jedomi_extract_schema:{$now}:{$hash}", self::SECRET);
        $limit = (int) ini_get('max_execution_time');
        $result = extract_schema::execute(false, $domains, $signature, $now, $hash);
        // The function raises the PHP time limit for large sites.
        set_time_limit($limit);
        return json_decode($result['schema_json'], true);
    }

    /**
     * JEDOMI404-SEC-016: the schema is read with the database API, so it works on every supported database, keeps its
     * shape and leaves out the sensitive tables, such as the configuration, the sessions and the tokens.
     */
    public function test_schema_leaves_out_the_sensitive_tables(): void {
        global $CFG;

        $schema = $this->schema(['course_categories', 'config', 'sessions', 'external_tokens']);

        $tables = array_keys($schema['tables']);
        $this->assertContains($CFG->prefix . 'course_categories', $tables);
        foreach (['config', 'config_plugins', 'config_log', 'sessions', 'external_tokens'] as $sensitive) {
            $this->assertNotContains($CFG->prefix . $sensitive, $tables, $sensitive);
        }
        $this->assertSame(count($tables), $schema['total_tables']);
        $table = $schema['tables'][$CFG->prefix . 'course_categories'];
        $this->assertSame(['comment', 'columns', 'foreign_keys'], array_keys($table));
        $this->assertSame(['type', 'nullable', 'default', 'comment', 'key', 'extra'], array_keys($table['columns']['name']));
        $this->assertSame('PRI', $table['columns']['id']['key']);
        $this->assertFalse($table['columns']['name']['nullable']);
    }
}
