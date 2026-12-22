<?php
// This file is part of Moodle - https://moodle.org/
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

/**
 * CLI Operations Registry — index of admin actions not exposed via web services.
 *
 * Each operation has a name, description, parameter definition, and a handler
 * callback. The AI can search, describe, and execute operations through this
 * registry, following the same pattern as ws_indexer for web services.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_jedomi\schema;

/**
 * Registry of admin CLI operations the AI can search, describe,
 * and execute, mirroring the ws_indexer pattern for web services.
 */
class cli_registry {
    /** @var string[] Module types create_mod makes with Moodle core when local_coursegen is not installed. */
    public const CORE_MOD_TYPES = ['glossary', 'page', 'url', 'label', 'folder', 'forum'];

    /**
     * Return all registered CLI operations.
     *
     * Each entry: name, description, params (name → type/required/description).
     *
     * @return array
     */
    public static function get_all(): array {
        return [
            [
                'name'        => 'backup',
                'description' => 'Perform a full Moodle course backup. Creates a .mbz backup file.',
                'params'      => [
                    'courseid' => [
                        'type'        => 'int',
                        'required'    => true,
                        'description' => 'Course ID to back up.',
                    ],
                    'destination' => [
                        'type'        => 'string',
                        'required'    => false,
                        'description' => 'Optional folder inside the Moodle data directory (dataroot) to store the backup '
                            . 'file, relative to dataroot or absolute. Any other folder is refused.',
                    ],
                ],
            ],
            [
                'name'        => 'scheduled_task',
                'description' => 'Run a specific Moodle scheduled task by class name.',
                'params'      => [
                    'task_class' => [
                        'type'        => 'string',
                        'required'    => true,
                        'description' => 'Full class name of the task (e.g. core\task\send_new_user_passwords).',
                    ],
                ],
            ],
            [
                'name'        => 'purge_caches',
                'description' => 'Purge all Moodle caches (theme, JS, language, filter, etc.). No parameters required.',
                'params'      => [],
            ],
            [
                'name'        => 'create_mod',
                'description' => 'Create a course module (activity/resource) inside a course, or on the site home'
                    . ' (courseid 1). Without the local_coursegen plugin only these types can be created:'
                    . ' glossary, page, url, label, folder, forum.',
                'params'      => [
                    'courseid' => [
                        'type'        => 'int',
                        'required'    => true,
                        'description' => 'Course ID where the module will be created (1 = the site home).',
                    ],
                    'resource_type' => [
                        'type'        => 'string',
                        'required'    => true,
                        'description' => 'Module plugin name (e.g. page, assign, quiz, forum,'
                            . ' resource, label, folder, glossary, choice; without local_coursegen only'
                            . ' glossary, page, url, label, folder, forum).',
                    ],
                    'parameters' => [
                        'type'        => 'object',
                        'required'    => true,
                        'description' => 'JSON object of module creation parameters.'
                            . ' Required fields for every module type: name (string, the activity'
                            . ' title) and intro (HTML string, the description). Content fields'
                            . ' depend on the resource_type: for "page" use content (HTML), for'
                            . ' "assign" use activity (HTML) and duedate (timestamp), for "quiz"'
                            . ' use question and answer structures. Standard fields supported:'
                            . ' name, intro, introformat (0=MOODLE, 1=HTML, 2=PLAIN), visible'
                            . ' (0/1), timemodified, section. Module-specific fields are passed'
                            . ' through as-is. Without local_coursegen: name, intro, visible, and'
                            . ' content (page), externalurl (url, http or https), displayformat'
                            . ' ("faq" or "dictionary") and defaultapproval (0/1) (glossary); a label'
                            . ' needs intro.',
                    ],
                    'section' => [
                        'type'        => 'int',
                        'required'    => false,
                        'description' => 'Section number where to place the module (default: 0, the first section).',
                    ],
                    'beforemod' => [
                        'type'        => 'int',
                        'required'    => false,
                        'description' => 'Optional cm id to insert this module before.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Search operations by keyword across name and description.
     *
     * @param  string $query Search keywords.
     * @param  int    $limit Max results.
     * @return array
     */
    public static function search(string $query, int $limit = 8): array {
        $all     = self::get_all();
        $results = [];
        $query   = strtolower(trim($query));

        if (empty($query)) {
            return array_slice($all, 0, $limit);
        }

        foreach ($all as $op) {
            $name        = strtolower($op['name']);
            $description = strtolower($op['description']);

            $score = 0;
            if (strpos($name, $query) !== false) {
                $score += 10;
            }
            if (strpos($description, $query) !== false) {
                $score += 5;
            }
            // Check individual words.
            foreach (explode(' ', $query) as $word) {
                if (strlen($word) < 2) {
                    continue;
                }
                if (strpos($name, $word) !== false) {
                    $score += 3;
                }
                if (strpos($description, $word) !== false) {
                    $score += 1;
                }
            }

            if ($score > 0) {
                $results[] = [
                    'name'        => $op['name'],
                    'description' => $op['description'],
                    'score'       => $score,
                ];
            }
        }

        usort($results, static fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($results, 0, $limit);
    }

    /**
     * Get full documentation for a specific operation by name.
     *
     * @param  string $name Operation name.
     * @return array
     */
    public static function describe(string $name): array {
        foreach (self::get_all() as $op) {
            if ($op['name'] === $name) {
                return $op;
            }
        }
        return ['error' => 'operation not found: ' . $name];
    }

    /**
     * Whether a user may run the administration operations: a site administrator or a user with moodle/site:config.
     *
     * @param int $userid Moodle user id.
     * @return bool
     */
    public static function can_execute(int $userid): bool {
        if ($userid <= 0) {
            return false;
        }
        return is_siteadmin($userid) || has_capability('moodle/site:config', \context_system::instance(), $userid);
    }

    /**
     * Execute a CLI operation.
     *
     * Defense in depth: every operation here (purge_caches, scheduled tasks,
     * backups, create_mod) is a privileged admin action. Callers are expected
     * to have already role-gated the call, but this check is enforced again
     * here — independently of any caller-supplied role — so a bug or bypass
     * upstream cannot reach these operations without real Moodle capability.
     *
     * @param  string $name   Operation name.
     * @param  array  $params Operation parameters.
     * @param  int    $userid Moodle user id performing the operation.
     * @return array           Result with success/error + data.
     */
    public static function execute(string $name, array $params, int $userid): array {
        if (!self::can_execute($userid)) {
            return ['error' => 'permission_denied'];
        }
        if (self::names_excluded_course($params)) {
            $message = get_string('error_course_excluded', 'local_jedomi');
            return self::fail('error_course_excluded', $message, ['message' => $message]);
        }

        return match ($name) {
            'backup'         => self::execute_backup($params, $userid),
            'scheduled_task' => self::execute_scheduled_task($params),
            'purge_caches'   => self::execute_purge_caches($params),
            'create_mod'     => self::execute_create_mod($params, $userid),
            default          => self::fail('unknown operation: ' . $name, self::reason('cli_error_operation_unknown')),
        };
    }

    /**
     * Error result of an operation: the error the AI model reads, unchanged, and a reason for the user that the
     * confirmation card shows (see pending_action_service::summarise()); without a reason the card is generic.
     *
     * @param string $error Error for the AI model.
     * @param string|null $usermessage Localised reason for the user, or null for none.
     * @param array $extra Other keys of the result.
     * @return array
     */
    private static function fail(string $error, ?string $usermessage, array $extra = []): array {
        $result = ['error' => $error] + $extra;
        if ($usermessage !== null && trim($usermessage) !== '') {
            $result['usermessage'] = $usermessage;
        }
        return $result;
    }

    /**
     * Localised reason of a failed operation.
     *
     * @param string $identifier Language string of local_jedomi.
     * @param mixed $a Value for the string.
     * @return string
     */
    private static function reason(string $identifier, $a = null): string {
        return get_string($identifier, 'local_jedomi', $a);
    }

    /**
     * Error result of an operation that threw an exception: the reason for the user is the language string of a Moodle
     * exception, never a database error, a path or debug information (see safe_error::user_message()).
     *
     * @param string $prefix Start of the error for the AI model.
     * @param \Throwable $e Exception.
     * @return array
     */
    private static function fail_on(string $prefix, \Throwable $e): array {
        return self::fail(
            $prefix . ': ' . \local_jedomi\local\safe_error::for_model($e),
            \local_jedomi\local\safe_error::user_message($e)
        );
    }

    /**
     * Whether the parameters of an operation name a course outside Jedomi (RISK-001): the course of "courseid" (backup,
     * create_mod) or the course of the activity "beforemod" (create_mod). Operations without a course (scheduled_task,
     * purge_caches) name none.
     *
     * @param array $params Operation parameters.
     * @return bool
     */
    private static function names_excluded_course(array $params): bool {
        global $DB;
        if (!\local_jedomi\course_access::is_restricted()) {
            return false;
        }
        $courseids = [];
        if (isset($params['courseid']) && is_numeric($params['courseid'])) {
            $courseids[] = (int) $params['courseid'];
        }
        if (isset($params['beforemod']) && is_numeric($params['beforemod']) && (int) $params['beforemod'] > 0) {
            $courseids[] = (int) $DB->get_field('course_modules', 'course', ['id' => (int) $params['beforemod']]);
        }
        foreach ($courseids as $courseid) {
            if (!\local_jedomi\course_access::is_course_in_jedomi($courseid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Real path of the folder a backup may be copied to, or null when it is not an existing folder inside dataroot
     * (SEC-JD-029).
     *
     * A relative path is read from dataroot. The path is resolved with realpath(), so "..", and a symbolic link that
     * leads out of dataroot, are refused like any other folder outside it.
     *
     * @param string $destination Folder given by the AI.
     * @return string|null
     */
    public static function backup_folder(string $destination): ?string {
        global $CFG;
        $root = realpath($CFG->dataroot);
        if ($root === false || $destination === '' || strpos($destination, "\0") !== false) {
            return null;
        }
        $absolute = $destination[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $destination) === 1;
        $real = realpath($absolute ? $destination : $CFG->dataroot . DIRECTORY_SEPARATOR . $destination);
        if ($real === false || !is_dir($real)) {
            return null;
        }
        return ($real === $root || strpos($real, $root . DIRECTORY_SEPARATOR) === 0) ? $real : null;
    }

    /**
     * Copy a backup file to a folder inside dataroot; the stored backup file is deleted only once the copy succeeded.
     *
     * @param \stored_file $file Backup file made by the backup.
     * @param string $dir Destination folder.
     * @param string $filename Name of the copy.
     * @return array ['stored_at' => path] or ['error' => reason, 'usermessage' => reason for the user]; on an error the
     *               stored backup file is kept.
     */
    public static function store_backup_copy(\stored_file $file, string $dir, string $filename): array {
        $target = $dir . DIRECTORY_SEPARATOR . $filename;
        $reason = self::reason('cli_error_backup_copy');
        if (is_link($target)) {
            return self::fail('destination is a link', $reason);
        }
        if (!is_writable($dir)) {
            return self::fail('destination not writable', $reason);
        }
        if (!$file->copy_content_to($target)) {
            return self::fail('copy to the destination failed', $reason);
        }
        $file->delete();
        return ['stored_at' => $target];
    }

    /**
     * Execute a course backup as the user who asks for it (JEDOMI404-SEC-009): it needs the backup capability in the
     * course, and the user data is included only when the user may back it up (Moodle locks it otherwise).
     *
     * @param  array $params Operation parameters (courseid, destination).
     * @param  int   $userid Moodle user id performing the operation.
     * @return array         Result with success/error + data.
     */
    private static function execute_backup(array $params, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');

        $courseid    = (int) ($params['courseid'] ?? 0);
        $destination = trim((string) ($params['destination'] ?? ''));

        if ($courseid <= 1) {
            return self::fail('invalid course id', self::reason('cli_error_course_required'));
        }
        // SEC-JD-029: the backup is copied only into an existing folder inside dataroot, checked before it is made.
        $dir = null;
        if ($destination !== '') {
            $dir = self::backup_folder($destination);
            if ($dir === null) {
                $message = self::reason('cli_backup_destination_outside_dataroot');
                return self::fail('destination_outside_dataroot', $message, ['message' => $message]);
            }
        }

        try {
            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        } catch (\Exception $e) {
            return self::fail(
                'course not found: ' . \local_jedomi\local\safe_error::for_model($e),
                \local_jedomi\local\safe_error::user_message($e) ?? self::reason('cli_error_course_not_found')
            );
        }

        if (!has_capability('moodle/backup:backupcourse', \context_course::instance($course->id), $userid)) {
            return self::fail('permission denied: moodle/backup:backupcourse', self::reason('cli_error_backup_permission'));
        }

        try {
            $bc = new \backup_controller(
                \backup::TYPE_1COURSE,
                $course->id,
                \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_YES,
                \backup::MODE_GENERAL,
                $userid
            );

            $format  = $bc->get_format();
            $type    = $bc->get_type();
            $id      = $bc->get_id();
            $users   = $bc->get_plan()->get_setting('users')->get_value();
            $anon    = $bc->get_plan()->get_setting('anonymize')->get_value();
            $filename = \backup_plan_dbops::get_default_backup_filename($format, $type, $id, $users, $anon);
            $bc->get_plan()->get_setting('filename')->set_value($filename);

            $bc->finish_ui();
            $bc->execute_plan();
            $results = $bc->get_results();
            $file    = $results['backup_destination'] ?? null;

            $filedetails = $file ? [
                'filename' => $filename,
                'size'     => $file->get_filesize(),
                'mimetype' => $file->get_mimetype(),
            ] : [];

            if ($dir !== null && $file) {
                $stored = self::store_backup_copy($file, $dir, $filename);
                if (isset($stored['error'])) {
                    $bc->destroy();
                    return self::fail($stored['error'], $stored['usermessage'] ?? null, ['backup' => $filedetails]);
                }
                $filedetails['stored_at'] = $stored['stored_at'];
            }

            $bc->destroy();

            return [
                'success'   => true,
                'courseid'  => $course->id,
                'coursename' => $course->fullname,
                'backup'    => $filedetails,
            ];
        } catch (\Throwable $e) {
            if (isset($bc)) {
                $bc->destroy();
            }
            return self::fail_on('backup failed', $e);
        }
    }

    /**
     * Execute a scheduled task.
     *
     * @param  array $params Operation parameters (task_class).
     * @return array         Result with success/error + data.
     */
    private static function execute_scheduled_task(array $params): array {
        $taskclass = $params['task_class'] ?? '';

        if (empty($taskclass)) {
            return self::fail('task_class is required', self::reason('cli_error_task_class_required'));
        }

        if (!class_exists($taskclass)) {
            return self::fail('task class not found: ' . $taskclass, self::reason('cli_error_task_not_found', $taskclass));
        }

        try {
            $task = \core\task\manager::get_scheduled_task($taskclass);
            if (!$task) {
                return self::fail(
                    'scheduled task not found: ' . $taskclass,
                    self::reason('cli_error_task_not_found', $taskclass)
                );
            }

            if (!$task->is_component_enabled()) {
                return self::fail(
                    'task component is disabled: ' . $taskclass,
                    self::reason('cli_error_task_disabled', $taskclass)
                );
            }

            \core\task\manager::run_from_cli($task);
            return ['success' => true, 'task' => $taskclass];
        } catch (\Throwable $e) {
            return self::fail_on('task execution failed', $e);
        }
    }

    /**
     * Purge all Moodle caches.
     *
     * @param  array $params Operation parameters (unused).
     * @return array         Result with success/error + data.
     */
    private static function execute_purge_caches(array $params): array {
        try {
            purge_all_caches();
            return ['success' => true, 'message' => 'All Moodle caches purged successfully.'];
        } catch (\Throwable $e) {
            return self::fail_on('cache purge failed', $e);
        }
    }

    /**
     * Create a course module: with local_coursegen's mod_manager when it is installed, otherwise with Moodle core for the
     * types of CORE_MOD_TYPES. The site home (course SITEID) is a course too.
     *
     * @param  array $params Operation parameters (courseid, resource_type, ...).
     * @param  int   $userid Moodle user id performing the operation.
     * @return array         Result with success/error + data.
     */
    private static function execute_create_mod(array $params, int $userid): array {
        global $CFG, $DB;

        $courseid     = (int) ($params['courseid'] ?? 0);
        $resourcetype = trim($params['resource_type'] ?? '');
        $rawparams    = $params['parameters'] ?? [];
        $sectionnum   = (int) ($params['section'] ?? 0);
        $beforemod    = isset($params['beforemod']) ? (int) $params['beforemod'] : null;

        if ($courseid < 1) {
            return self::fail('invalid course id', self::reason('cli_error_course_missing'));
        }
        if (empty($resourcetype)) {
            return self::fail('resource_type is required', self::reason('cli_error_resource_type_required'));
        }
        // Whatever creates it (local_coursegen or Moodle core), the user needs the addinstance capability of the module
        // in the course, as in the course editor.
        $modname = \core_text::strtolower($resourcetype);
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (
            $context && \core_component::get_component_directory('mod_' . $modname) !== null
                && !has_capability("mod/{$modname}:addinstance", $context, $userid)
        ) {
            return ['error' => 'permission_denied'];
        }

        $coursegenpath = $CFG->dirroot . '/local/coursegen/classes/mod_manager.php';
        if (!file_exists($coursegenpath)) {
            return self::create_core_mod(
                $courseid,
                $modname,
                is_array($rawparams) ? $rawparams : (array) $rawparams,
                $sectionnum,
                $beforemod
            );
        }
        require_once($coursegenpath);

        try {
            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        } catch (\Exception $e) {
            return self::fail(
                'course not found: ' . \local_jedomi\local\safe_error::for_model($e),
                \local_jedomi\local\safe_error::user_message($e) ?? self::reason('cli_error_course_not_found')
            );
        }

        try {
            $resultinfo = [
                'result' => [
                    'resource_type' => $resourcetype,
                    'parameters'    => (array) $rawparams,
                ],
            ];

            $newcm = \local_coursegen\mod_manager::create_from_ai_result(
                $resultinfo,
                $course,
                $sectionnum,
                $beforemod
            );

            return self::created_mod(
                $course,
                (int) $newcm->id,
                $newcm->modname ?? $resourcetype,
                (int) ($newcm->instance ?? 0),
                $sectionnum,
                $resourcetype
            );
        } catch (\Throwable $e) {
            return self::fail_on('create_mod failed', $e);
        }
    }

    /**
     * Success result of create_mod.
     *
     * @param \stdClass $course Course.
     * @param int $cmid Course module id.
     * @param string $modname Module name.
     * @param int $instance Instance id.
     * @param int $sectionnum Section number.
     * @param string $resourcetype Type asked for.
     * @return array
     */
    private static function created_mod(
        \stdClass $course,
        int $cmid,
        string $modname,
        int $instance,
        int $sectionnum,
        string $resourcetype
    ): array {
        return [
            'success'      => true,
            'courseid'     => (int) $course->id,
            'coursename'   => $course->fullname,
            'cmid'         => $cmid,
            'modname'      => $modname,
            'instance'     => $instance,
            'sectionnum'   => $sectionnum,
            'resource_type' => $resourcetype,
        ];
    }

    /**
     * Create a module of CORE_MOD_TYPES with Moodle core (create_module()), when local_coursegen is not installed.
     *
     * Only the fields this method knows are read from the parameters of the AI, each cleaned; the addinstance
     * capability of the module was already checked by execute_create_mod().
     *
     * @param int $courseid Course id.
     * @param string $type Module name.
     * @param array $fields Parameters given by the AI.
     * @param int $sectionnum Section number.
     * @param int|null $beforemod Course module id to insert the module before.
     * @return array
     */
    private static function create_core_mod(
        int $courseid,
        string $type,
        array $fields,
        int $sectionnum,
        ?int $beforemod
    ): array {
        global $CFG, $DB;

        if (!in_array($type, self::CORE_MOD_TYPES, true)) {
            return self::fail(
                'local_coursegen plugin is not installed: without it only these resource_type values can be created: '
                    . implode(', ', self::CORE_MOD_TYPES),
                self::reason('cli_error_coursegen_types')
            );
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return self::fail('course not found: ' . $courseid, self::reason('cli_error_course_not_found'));
        }
        $name = trim(clean_param((string) ($fields['name'] ?? ''), PARAM_TEXT));
        if ($name === '' && $type !== 'label') {
            return self::fail('parameters.name is required', self::reason('cli_error_name_required'));
        }
        $intro = clean_text((string) ($fields['intro'] ?? ''), FORMAT_HTML);
        if ($type === 'label' && trim(strip_tags($intro, '<img><video><audio><iframe>')) === '') {
            return self::fail('parameters.intro is required for a label', self::reason('cli_error_label_text_required'));
        }

        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');

        $moduleinfo = (object) [
            'modulename'          => $type,
            'course'              => $courseid,
            'section'             => $sectionnum,
            'visible'             => (int) ($fields['visible'] ?? 1) === 0 ? 0 : 1,
            'visibleoncoursepage' => 1,
            'cmidnumber'          => '',
            'groupmode'           => 0,
            'groupingid'          => 0,
            'completion'          => 0,
            'completionview'      => 0,
            'completionexpected'  => 0,
            'availability'        => null,
            'beforemod'           => $beforemod ?: null,
            'name'                => \core_text::substr($name, 0, 255),
            'introeditor'         => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
        ];
        $extra = self::core_mod_fields($type, $fields);
        if (isset($extra['error'])) {
            return $extra;
        }
        foreach ($extra as $field => $value) {
            $moduleinfo->$field = $value;
        }

        try {
            $created = create_module($moduleinfo);
            return self::created_mod(
                $course,
                (int) $created->coursemodule,
                $type,
                (int) $created->instance,
                $sectionnum,
                $type
            );
        } catch (\Throwable $e) {
            return self::fail_on('create_mod failed', $e);
        }
    }

    /**
     * Fields of one module type for create_module(), with the defaults its add_instance function needs, or an error.
     *
     * @param string $type Module name, one of CORE_MOD_TYPES.
     * @param array $fields Parameters given by the AI.
     * @return array
     */
    private static function core_mod_fields(string $type, array $fields): array {
        global $CFG;
        switch ($type) {
            case 'page':
                return [
                    'content'           => clean_text((string) ($fields['content'] ?? ''), FORMAT_HTML),
                    'contentformat'     => FORMAT_HTML,
                    'display'           => RESOURCELIB_DISPLAY_AUTO,
                    'printintro'        => 0,
                    'printlastmodified' => 1,
                ];
            case 'url':
                $address = trim((string) ($fields['externalurl'] ?? ($fields['url'] ?? '')));
                if (
                    preg_match('~^https?://~i', $address) !== 1
                        || clean_param($address, PARAM_URL) !== $address
                ) {
                    return self::fail(
                        'parameters.externalurl must be an http or https address',
                        self::reason('cli_error_url_invalid')
                    );
                }
                return ['externalurl' => $address, 'display' => RESOURCELIB_DISPLAY_AUTO];
            case 'glossary':
                $format = \core_text::strtolower(trim((string) ($fields['displayformat'] ?? '')));
                return [
                    'displayformat'          => str_contains($format, 'faq') ? 'faq' : 'dictionary',
                    'defaultapproval'        => (int) ($fields['defaultapproval'] ?? 1) === 0 ? 0 : 1,
                    'mainglossary'           => 0,
                    'globalglossary'         => 0,
                    'allowduplicatedentries' => (int) ($CFG->glossary_dupentries ?? 0),
                    'allowcomments'          => (int) ($CFG->glossary_allowcomments ?? 0),
                    'usedynalink'            => (int) ($CFG->glossary_linkbydefault ?? 0),
                    'approvaldisplayformat'  => 'default',
                    'entbypage'              => !empty($CFG->glossary_entbypage) ? (int) $CFG->glossary_entbypage : 10,
                    'showalphabet'           => 1,
                    'showall'                => 1,
                    'showspecial'            => 1,
                    'allowprintview'         => 1,
                    'rsstype'                => 0,
                    'rssarticles'            => 0,
                    'grade'                  => 100,
                    'assessed'               => 0,
                ];
            case 'forum':
                require_once($CFG->dirroot . '/mod/forum/lib.php');
                return [
                    'type'           => 'general',
                    'assessed'       => 0,
                    'scale'          => 0,
                    'forcesubscribe' => FORUM_CHOOSESUBSCRIBE,
                    'grade_forum'    => 0,
                ];
            case 'folder':
                return [
                    'display'      => 0,
                    'showexpanded' => (int) get_config('folder', 'showexpanded'),
                    'files'        => file_get_unused_draft_itemid(),
                ];
            default:
                // A label: its name comes from its text.
                return ['showdescription' => 1];
        }
    }
}
