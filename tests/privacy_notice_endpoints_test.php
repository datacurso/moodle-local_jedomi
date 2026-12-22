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

use local_jedomi\local\service\privacy_notice_service;

/**
 * The web endpoints that send user content to the AI refuse it before the privacy notice is accepted, and the panel
 * accepts the notice through ajax/sidebar_config.php (JEDOMI404-SEC-015).
 *
 * The endpoints end the request with die(), so each request runs in its own process through
 * tests/fixtures/page_runner.php.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\privacy_notice_service
 */
final class privacy_notice_endpoints_test extends \advanced_testcase {
    /**
     * Post to an endpoint as a user and decode its JSON answer.
     *
     * @param string $username User.
     * @param string $script Endpoint, relative to the plugin.
     * @param array $params Parameters.
     * @return array
     */
    private function post_as(string $username, string $script, array $params): array {
        global $CFG;
        // The other process only sees what is committed: on PostgreSQL the test runs inside a transaction until this.
        $this->preventResetByRollback();
        $runner = $CFG->dirroot . '/local/jedomi/tests/fixtures/page_runner.php';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($username) . ' '
            . escapeshellarg($script) . ' ' . escapeshellarg(json_encode($params)) . ' 2>&1';
        $output = (string) shell_exec($command);
        // The runner has already started the page, so an endpoint may warn that AJAX_SCRIPT is defined again: the answer
        // is the last line.
        $lines = preg_split('/\R/', trim($output));
        $answer = json_decode((string) end($lines), true);
        $this->assertIsArray($answer, 'Unexpected endpoint output: ' . $output);
        return $answer;
    }

    /**
     * Create a user that the runner can log in as.
     *
     * @return \stdClass
     */
    private function create_user(): \stdClass {
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_jedomi');
        return $this->getDataGenerator()->create_user(['username' => 'notice' . strtolower(random_string(8))]);
    }

    /**
     * Before the notice is accepted, the file endpoints refuse the request with privacy_notice_required.
     *
     * @dataProvider endpoint_provider
     * @param string $script Endpoint.
     */
    public function test_file_endpoint_refuses_before_acceptance(string $script): void {
        $user = $this->create_user();

        $answer = $this->post_as($user->username, $script, ['generate_spt' => 'student', 'courseid' => 0]);

        $this->assertSame('privacy_notice_required', $answer['error']['code'] ?? null);
        $this->assertSame(get_string('privacy_notice_required', 'local_jedomi'), $answer['error']['message']);
    }

    /**
     * After the notice is accepted, the file endpoints go past the check (the request then fails for its missing file).
     *
     * @dataProvider endpoint_provider
     * @param string $script Endpoint.
     */
    public function test_file_endpoint_goes_on_after_acceptance(string $script): void {
        $user = $this->create_user();
        set_user_preference(privacy_notice_service::PREFERENCE, privacy_notice_service::version(), $user);

        $answer = $this->post_as($user->username, $script, ['generate_spt' => 'student', 'courseid' => 0]);

        $this->assertNotSame('privacy_notice_required', $answer['error']['code'] ?? null);
    }

    /**
     * File endpoints of the sidebar.
     *
     * @return array
     */
    public static function endpoint_provider(): array {
        return [
            'documents and audio' => ['extract_file.php'],
            'images' => ['read_file.php'],
        ];
    }

    /**
     * The panel accepts the notice with action=accept_privacy: the current version is saved as a preference of the user
     * and the next configuration no longer asks for it.
     *
     * @return void
     */
    public function test_sidebar_config_accepts_the_notice(): void {
        $user = $this->create_user();

        $before = $this->post_as($user->username, 'ajax/sidebar_config.php', ['courseid' => 0]);
        $this->assertTrue($before['privacy_notice']['required']);
        $this->assertNotSame('', $before['privacy_notice']['text_html']);

        $answer = $this->post_as($user->username, 'ajax/sidebar_config.php', ['action' => 'accept_privacy']);

        $this->assertSame(['accepted' => true, 'version' => privacy_notice_service::version()], $answer);
        $this->assertSame(
            privacy_notice_service::version(),
            get_user_preferences(privacy_notice_service::PREFERENCE, null, $user->id)
        );
        $after = $this->post_as($user->username, 'ajax/sidebar_config.php', ['courseid' => 0]);
        $this->assertFalse($after['privacy_notice']['required']);
    }
}
