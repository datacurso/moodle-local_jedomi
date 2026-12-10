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
 * Guard: this Moodle 4.4 build is standalone, so no plugin file names the Datacurso AI provider plugin.
 *
 * Only the upgrade code that migrates sites that used the provider (and its test) may name it, and the changelog keeps
 * the entries of released versions as they were published, because released sections are immutable. This file builds
 * the name from two parts so that it does not contain it.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class no_provider_reference_test extends \basic_testcase {
    /** @var string[] Files that may name the provider, relative to the plugin root. */
    private const ALLOWED = [
        'db/upgrade.php',
        'db/upgradelib.php',
        'tests/upgradelib_test.php',
        'tests/no_provider_reference_test.php',
        'CHANGES.md',
    ];

    /** @var string[] Directories that are not part of the plugin files. */
    private const SKIPPED_DIRECTORIES = ['.git', '.atl', 'node_modules'];

    /**
     * No file of the plugin, whatever its type, contains the name of the provider plugin.
     *
     * @return void
     */
    public function test_no_file_names_the_provider_plugin(): void {
        $root = dirname(__DIR__);
        $needle = 'aiprovider' . '_datacurso';

        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn(\SplFileInfo $file): bool => !($file->isDir() && in_array($file->getFilename(), self::SKIPPED_DIRECTORIES, true))
        ));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (in_array($path, self::ALLOWED, true)) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), $needle)) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders, 'These files still name the Datacurso AI provider plugin');
    }

    /**
     * The allowed files exist, so the exceptions cannot hide a renamed file.
     *
     * @return void
     */
    public function test_the_allowed_files_exist(): void {
        foreach (self::ALLOWED as $path) {
            $this->assertFileExists(dirname(__DIR__) . '/' . $path);
        }
    }
}
