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

/**
 * Guard: the settings extension of the Datacurso AI provider is gone and nothing refers to it.
 *
 * The class implemented an interface of the provider, which does not exist on Moodle 4.4, so its file is checked
 * on disk instead of loading the class.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class no_settings_extension_test extends \basic_testcase {
    /**
     * The class, its test, its link template and its Behat feature are deleted.
     *
     * @return void
     */
    public function test_the_extension_and_its_files_are_absent(): void {
        $root = dirname(__DIR__);

        foreach (
            [
                'classes/aiprovider/settings_extension.php',
                'tests/aiprovider/settings_extension_test.php',
                'templates/provider_settings_link.mustache',
                'tests/behat/provider_settings.feature',
            ] as $file
        ) {
            $this->assertFileDoesNotExist($root . '/' . $file);
        }
        $this->assertDirectoryDoesNotExist($root . '/classes/aiprovider');
    }

    /**
     * No code, template, Behat feature, script or string refers to the extension or to its provider link.
     *
     * @return void
     */
    public function test_nothing_refers_to_the_extension(): void {
        $root = dirname(__DIR__);
        $needles = ['settings_extension', 'provider_settings_link', 'provider_settings_info', 'local_jedomi\\aiprovider'];
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root));
            if (preg_match('#^/(amd/build|\.git|\.atl|node_modules)/#', $path) || $path === '/tests/no_settings_extension_test.php') {
                continue;
            }
            if (!preg_match('/\.(php|js|mustache|feature)$/', $path)) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            foreach ($needles as $needle) {
                if (str_contains($source, $needle)) {
                    $found[] = $path . ' => ' . $needle;
                }
            }
        }

        $this->assertSame([], $found);
    }
}
