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

namespace local_jedomi\local;

/**
 * Shared guard for the read-only database query offered to the AI in every channel.
 *
 * The web chat, Telegram and the agents all call it before running a query. It applies four layers:
 *
 * 1. For every user (site administrators included): functions and clauses that read or write server files, pause or
 *    lock the database (row locking clauses such as FOR UPDATE and LOCK IN SHARE MODE included), reach other databases
 *    or reveal server variables or information (version, account, database, connection) are rejected
 *    (sql_function_rejected), and so are executable comments and optimizer hints (MySQL and MariaDB), which the
 *    database runs although they look like comments.
 * 2. For every user: anything the guard and the database could read differently is rejected (sql_construct_rejected):
 *    control characters, placeholders Moodle would bind at another place than the guard reads them (inside a comment
 *    or a string) and, outside MySQL, quoting the guard does not follow (double-quoted identifiers, dollar quoting,
 *    escape strings, backslashes and nested comments on PostgreSQL).
 * 3. For every user: tables and columns that hold credentials, keys, tokens, site configuration or sessions are
 *    rejected (sql_sensitive_rejected); columns are recognised by name in any table (see is_sensitive_column()).
 * 4. For every user who is not a site administrator (teachers, managers and site-level course editors included), an
 *    allowlist instead of a denylist. The query must be a
 *    single SELECT whose every token fits the small grammar of sql_select_parser (sql_construct_rejected), HAVING
 *    included: no CASE,
 *    OR, NOT, subqueries, UNION, comments, quoted identifiers, variables or functions other than COUNT, SUM, AVG, MIN,
 *    MAX, ROUND and COALESCE. Every table it reads must be either:
 *    - course data (the course table, a table with a course column, a known child table of one, the context table or a
 *      table tied to a context), which must then be limited to courses the user manages by plain conditions ANDed in
 *      the WHERE clause or in the join of the table (sql_course_rejected and sql_course_unfiltered_rejected); or
 *    - one of ALLOWED_TABLES, which hold no personal data; or
 *    - the user table, read only through USER_COLUMNS (identity columns, never with "*") and only for users tied to
 *      a course table limited to the managed courses by a join on the user id, such as
 *      "JOIN {user_enrolments} ue ON ue.userid = u.id" with the enrolment limited to the course
 *      (sql_user_column_rejected and sql_table_not_allowed).
 *    Any other table (messages, notifications, user preferences, other databases...) is rejected
 *    (sql_table_not_allowed). Tables, aliases and conditions come from the tokens, never from text patterns.
 *    Inside the managed courses, the query must not read what Moodle would not show the user (JEDOMI-SEC-017): tables of
 *    an activity type with an activity hidden from the user or without its view capability, tables about every activity
 *    (activity list, completion, events, grade book, logs) when any activity is, the grade book and the logs without
 *    their read capabilities (sql_activity_rejected), user rows of assignments whose blind marking hides the identities
 *    (sql_blind_marking_rejected) and hidden categories (sql_category_rejected) are refused.
 *
 * Only site administrators keep reading every table except the sensitive ones. A permission held at the site level,
 * such as moodle/course:update or the manager role, never lifts the allowlist: such users read the courses they
 * manage through the same allowlist, column limits and course checks as a teacher.
 *
 * @package    local_jedomi
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sql_guard {
    /** @var string[] Tables (without prefix) whose rows hold credentials, keys, tokens, configuration or sessions. */
    private const SENSITIVE_TABLES = [
        'config', 'config_plugins', 'config_log', 'sessions',
        'external_tokens', 'external_services_users', 'user_private_key',
        'user_password_history', 'user_password_resets', 'user_devices',
        'oauth2_issuer', 'oauth2_endpoint', 'oauth2_system_account', 'oauth2_access_token', 'oauth2_refresh_token',
        'oauth2_user_field_mapping', 'auth_oauth2_linked_login',
        'messageinbound_datakeys', 'repository_instance_config', 'portfolio_instance_config',
        'local_jedomi_telegram_links',
    ];

    /**
     * @var string[] Table name prefixes (without the database prefix) that are always sensitive. Every table of Jedomi,
     *      present or future, is one: they hold Telegram sessions, pending actions, the hidden instructions of agents,
     *      feedback and the query log, which are read only through their own tools and pages.
     */
    private const SENSITIVE_TABLE_PREFIXES = ['oauth2_', 'local_jedomi_'];

    /** @var string[] Column names that hold credentials or secrets in any table. */
    private const SENSITIVE_COLUMNS = [
        'password', 'secret', 'clientsecret', 'privatetoken', 'token', 'sid', 'datakey',
        'passwordsaltmain', 'sessionkey', 'linkcode', 'link_code', 'enrolmentkey',
    ];

    /**
     * @var string Pattern of the column names that hold credentials or secrets in any table, core or plugin: names ending
     *      in secret, token, password, passwd, privatekey, apikey, sessionkey or salt (such as refreshtoken, consumersecret,
     *      approval_token, guestpassword or servicesalt), optionally followed by "key". Names that only contain the word,
     *      such as tokentype, accesstokenurl or prompttokens, are not matched.
     */
    private const SENSITIVE_COLUMN_PATTERN =
        '/(?:secret|token|passw(?:or)?d|private_?key|api_?key|session_?key|salt)(?:_?key)?$/';

    /** @var string[] Column names that match SENSITIVE_COLUMN_PATTERN but hold no secret: a token counter and a flag. */
    private const HARMLESS_COLUMNS = ['completiontoken', 'usepassword'];

    /** @var string Backquote character MySQL uses to quote identifiers. */
    private const BACKQUOTE = "\x60";

    /** @var string[] Column names that identify a course. */
    private const COURSE_COLUMNS = ['courseid', 'course', 'course_id'];

    /**
     * @var array<string, array{0: string, 1: string}> Course data tables without a course column: the column that
     *      points to their parent table, and that parent table (whose id it holds).
     */
    private const CHILD_TABLES = [
        'user_enrolments' => ['enrolid', 'enrol'],
        'grade_grades' => ['itemid', 'grade_items'],
        'grade_grades_history' => ['itemid', 'grade_items'],
        'assign_submission' => ['assignment', 'assign'],
        'assign_grades' => ['assignment', 'assign'],
        'assign_user_flags' => ['assignment', 'assign'],
        'assign_user_mapping' => ['assignment', 'assign'],
        'forum_posts' => ['discussion', 'forum_discussions'],
        'quiz_attempts' => ['quiz', 'quiz'],
        'quiz_grades' => ['quiz', 'quiz'],
        'groups_members' => ['groupid', 'groups'],
        'course_modules_completion' => ['coursemoduleid', 'course_modules'],
    ];

    /**
     * @var string[] Tables without course data that a user who is not a site administrator may read, because they hold
     *      no personal data: role (role names and archetypes, shown to every teacher in the participants page), modules
     *      (the installed activity types) and course_categories (the category tree shown in the course listing). Tables
     *      with a course column (such as scale or grade_letters) are course data and follow the course check instead.
     */
    private const ALLOWED_TABLES = ['role', 'modules', 'course_categories'];

    /**
     * @var string[] Course tables about every activity of the course (JEDOMI-SEC-017): the list of activities, their
     *      completion and calendar events. Tables named after an activity type (such as assign or forum_posts) are
     *      about the activities of that type only. Tables starting with a prefix of TABLE_CAPABILITIES are about every
     *      activity as well.
     */
    private const ACTIVITY_TABLES = ['course_modules', 'course_modules_completion', 'event'];

    /**
     * @var array<string, string[]> Capabilities a user who is not a site administrator needs in the course to read the
     *      course tables starting with each prefix (JEDOMI-SEC-017): the grade book and the logs.
     */
    private const TABLE_CAPABILITIES = [
        'grade_' => ['moodle/grade:viewall', 'moodle/grade:viewhidden'],
        'logstore_' => ['report/log:view'],
    ];

    /**
     * @var array<string, string> Capability to view an activity, for the activity types whose capability is not
     *      mod/<type>:view. An activity type without either is only checked for its visibility.
     */
    private const MODULE_VIEW_CAPABILITIES = ['forum' => 'mod/forum:viewdiscussion', 'wiki' => 'mod/wiki:viewpage'];

    /**
     * @var string[] Course tables a user who is not a site administrator may read, besides course, context and
     *      CHILD_TABLES (JEDOMI-SEC-017): the course structure, enrolments, groups, grade book, logs and the tables of the
     *      standard activities. Any other table with a course or context column (such as post with the private notes of
     *      other teachers, search_simpledb_index with the text of hidden content, feedback answers or the tables of other
     *      plugins) is refused: the list fails closed.
     */
    private const TEACHER_COURSE_TABLES = [
        'enrol', 'role_assignments', 'groups', 'groupings', 'groupings_groups', 'course_sections', 'course_modules',
        'course_completions', 'course_completion_criteria', 'event', 'grade_items', 'grade_categories', 'grade_letters',
        'scale', 'logstore_standard_log',
        'assign', 'book', 'choice', 'data', 'folder', 'forum', 'forum_discussions', 'glossary', 'h5pactivity', 'label',
        'lesson', 'lti', 'page', 'quiz', 'resource', 'scorm', 'url', 'wiki', 'workshop',
    ];

    /**
     * @var string[] Course tables with a row per student (JEDOMI-SEC-017): a teacher in separate groups mode without
     *      moodle/site:accessallgroups may not read them, because the guard cannot limit them to the own groups.
     */
    private const USER_LEVEL_TABLES = [
        'user_enrolments', 'role_assignments', 'groups_members', 'course_modules_completion', 'course_completions',
        'grade_grades', 'grade_grades_history', 'logstore_standard_log', 'assign_submission', 'assign_grades',
        'assign_user_flags', 'assign_user_mapping', 'quiz_attempts', 'quiz_grades', 'forum_posts', 'forum_discussions',
        'event',
    ];

    /**
     * @var string[] Course tables whose user column a user who is not a site administrator may join to the user table
     *      (JEDOMI404-SEC-010): the course membership (enrolments, role assignments, group members) and the rows each
     *      student has in the course (completion, grades, submissions, attempts). Tables that also hold users who are
     *      not in the course, such as the logs or the calendar events (an administrator who visited or edited the course),
     *      give no names: their users are joined through the membership instead.
     */
    private const USER_TIE_TABLES = [
        'user_enrolments', 'role_assignments', 'groups_members', 'course_modules_completion', 'course_completions',
        'grade_grades', 'grade_grades_history', 'assign_submission', 'assign_grades', 'assign_user_flags',
        'assign_user_mapping', 'quiz_attempts', 'quiz_grades',
    ];

    /**
     * @var array<string, string[]> Tables with the submissions or grades of an activity type, and the capability to grade
     *      or review that type that every activity of the type must grant besides its view capability (JEDOMI-SEC-017).
     */
    private const MODULE_GRADE_CAPABILITIES = [
        'assign' => ['mod/assign:grade', 'assign_submission', 'assign_grades', 'assign_user_flags', 'assign_user_mapping'],
        'quiz' => ['mod/quiz:viewreports', 'quiz_attempts', 'quiz_grades'],
    ];

    /** @var string[] Columns of the user table that a user who is not a site administrator may read: the identity. */
    private const USER_COLUMNS = ['id', 'firstname', 'lastname', 'middlename', 'alternatename', 'firstnamephonetic',
        'lastnamephonetic'];

    /**
     * @var string[] Patterns of the functions and clauses rejected for every user: they read or write server files,
     *      pause or lock the database, reach other databases, reveal server variables or, on PostgreSQL, have side
     *      effects (stop other sessions, move sequences, change settings, write large objects or list server files).
     */
    private const BLOCKED_FUNCTIONS = ['load_file', 'sleep', 'benchmark', 'get_lock', 'release_lock', 'release_all_locks',
        'pg_sleep\w*', 'pg_read_file', 'pg_read_binary_file', 'lo_import', 'lo_export', 'dblink\w*',
        'current_user', 'session_user', 'system_user', 'pg_terminate_backend', 'pg_cancel_backend', 'pg_advisory\w*',
        'pg_try_advisory\w*', 'setval', 'nextval', 'set_config', 'lo_\w+', 'pg_ls_\w+', 'pg_stat_file', 'pg_notify',
        'pg_reload_conf'];

    /**
     * @var string[] Words of the statements that change data or the database structure, rejected for every user, site
     *      administrators included (JEDOMI404-SEC-001), wherever they are written: a CTE, a subquery or a second
     *      statement. INTO covers INSERT INTO, REPLACE INTO and SELECT INTO a new table; replace() alone is a string
     *      function and stays allowed. Compared with the whole words of the query without its literals and comments, so
     *      columns such as timemodified or deleted are not affected.
     */
    private const WRITE_KEYWORDS = ['insert', 'update', 'delete', 'merge', 'truncate', 'alter', 'drop', 'create', 'grant',
        'revoke', 'copy', 'call', 'vacuum', 'reindex', 'cluster', 'refresh', 'into'];

    /**
     * @var string[] Patterns of the functions rejected for every user when called (JEDOMI404-SEC-002): they turn whole
     *      rows, tables or queries into one JSON or XML value, so the columns refused by name (such as the password hash)
     *      would leave inside it, and the XML functions read tables named inside string literals the guard cannot see.
     */
    private const ROW_EXPORT_FUNCTIONS = ['row_to_json', 'to_json', 'to_jsonb', 'json_agg', 'jsonb_agg', 'json_object_agg',
        'jsonb_object_agg', 'array_to_json', 'query_to_xml\w*', 'table_to_xml\w*', 'cursor_to_xml\w*', 'schema_to_xml\w*',
        'database_to_xml\w*'];

    /** @var string[] Words that end a FROM clause or a table: never the alias of a table. */
    private const NOT_ALIASES = ['where', 'join', 'left', 'right', 'inner', 'outer', 'full', 'cross', 'natural', 'on',
        'using', 'group', 'order', 'having', 'limit', 'offset', 'union', 'intersect', 'except', 'window', 'lateral',
        'tablesample', 'for', 'fetch', 'and', 'as', 'select', 'from'];

    /**
     * @var array<string, string> Words that start a clause, and the clause they start: the tables of a FROM clause
     *      (and of a join) are read as tables, the other clauses as values.
     */
    private const CLAUSE_WORDS = ['select' => 'select', 'from' => 'from', 'join' => 'from', 'where' => 'other',
        'on' => 'other', 'using' => 'other', 'group' => 'other', 'having' => 'other', 'order' => 'other',
        'limit' => 'other', 'offset' => 'other', 'union' => 'other', 'intersect' => 'other', 'except' => 'other',
        'window' => 'other'];

    /**
     * @var string[] Functions rejected for every user when called (followed by "("), because they reveal the database
     *      server: its version, account, database, schema, connection, settings or address. Without "(" these names are
     *      ordinary columns (such as version) and are accepted.
     */
    private const SERVER_INFO_FUNCTIONS = ['version', 'user', 'database', 'schema', 'connection_id', 'current_database',
        'current_schema', 'current_schemas', 'current_setting', 'inet_server_addr', 'inet_server_port', 'pg_backend_pid'];

    /**
     * @var string[] Patterns of the row locking clauses rejected for every user, site administrators included
     *      (SEC-JD-037): FOR UPDATE, FOR NO KEY UPDATE, FOR SHARE, FOR KEY SHARE, LOCK IN SHARE
     *      MODE, and the NOWAIT and SKIP LOCKED options. A read-only query never needs to lock rows, and a lock held
     *      until the timeout blocks the writes of the whole site.
     */
    private const LOCKING_CLAUSES = ['for\s+(?:no\s+key\s+)?update', 'for\s+(?:key\s+)?share', 'lock\s+in\s+share\s+mode',
        'nowait', 'skip\s+locked'];

    /** @var string[] Patterns of the placeholders Moodle binds, as lib/dml/moodle_database.php counts them. */
    private const PLACEHOLDERS = ['/\?/', '/(?<!:):[a-z][a-z0-9_]*/', '/\$[1-9][0-9]*/'];

    /**
     * @var int Longest query read, in bytes (RISK-004). Far above any query of the allowed subset, and below the length
     *      at which the PCRE JIT stack of a default PHP build runs out on a single string literal (about 8150 bytes), so
     *      a query that fits is read whole; a longer one is rejected before it is read. A regular expression that still
     *      fails rejects the query as well.
     */
    public const MAX_QUERY_LENGTH = 8000;

    /**
     * Check a query and return why it is rejected, or null when it can run.
     *
     * For a user who is not a site administrator, the query must fit the grammar of sql_select_parser, and every table
     * it reads must be course data limited to courses the user manages (with plain conditions ANDed in the WHERE clause
     * or in the join of the table), a table of ALLOWED_TABLES, or the user table read through USER_COLUMNS and tied to
     * such a limited course table.
     *
     * @param string $sql Query as written by the AI (Moodle placeholders or prefixed table names).
     * @param int $userid User the query runs for; 0 skips the course check.
     * @param array $params Query parameters, so a course given as a parameter is checked as well.
     * @return string|null Reason of the rejection (language string identifier) or null when allowed.
     */
    public static function rejection_reason(string $sql, int $userid = 0, array $params = []): ?string {
        global $DB;
        $family = $DB->get_dbfamily();
        $unreadable = self::unreadable_rejection($sql);
        if ($unreadable !== null) {
            return $unreadable;
        }
        $ambiguous = self::params_rejection($sql, $params);
        if ($ambiguous !== null) {
            return $ambiguous;
        }
        $code = self::lex($sql, $family);
        if ($code === null) {
            return 'sql_construct_rejected';
        }
        $code = strtolower($code);
        if (self::has_executable_comment($sql) || self::calls_blocked_function($code)) {
            return 'sql_function_rejected';
        }
        if (array_intersect(self::identifiers($code), self::WRITE_KEYWORDS) !== []) {
            return 'sql_write_rejected';
        }
        $syntax = self::syntax_rejection($sql, $family);
        if ($syntax !== null) {
            return $syntax;
        }
        foreach (self::referenced_tables($code) as $table) {
            if (self::is_sensitive_table($table)) {
                return 'sql_sensitive_rejected';
            }
        }
        foreach (self::identifiers($code) as $identifier) {
            if (self::is_sensitive_column($identifier)) {
                return 'sql_sensitive_rejected';
            }
        }
        if (self::reads_whole_rows($code)) {
            return 'sql_whole_row_rejected';
        }
        if ($userid > 0 && !is_siteadmin($userid)) {
            return self::course_rejection($sql, $userid, $params);
        }
        return null;
    }

    /**
     * Reason to reject parameters that the database could read differently from the guard, or null (JEDOMI-SEC-015).
     *
     * moodle_database::fix_sql_params() reads a named placeholder :name from the key name (without the colon) and the
     * question marks from the values in order, whatever their keys. Only the shapes with one reading pass, so the guard
     * checks exactly the values the database runs with: no parameters, a list (keys 0, 1, 2...) with one value per
     * question mark, or one plain key (lowercase, no colon) per named placeholder, each written once. Mixed or colon
     * keys, unused values, lists for named placeholders, names for question marks and $1 placeholders are refused.
     *
     * @param string $sql Query.
     * @param array $params Query parameters.
     * @return string|null sql_params_rejected or null.
     */
    public static function params_rejection(string $sql, array $params): ?string {
        // The same patterns as moodle_database::fix_sql_params().
        $namedcount = preg_match_all('/(?<!:):[a-z][a-z0-9_]*/', $sql, $named);
        $questions = substr_count($sql, '?');
        if (preg_match('/\$[1-9][0-9]*/', $sql) || ($namedcount > 0 && $questions > 0)) {
            return 'sql_params_rejected';
        }
        if ($params === []) {
            // Moodle refuses a placeholder without a value before running anything.
            return null;
        }
        if (array_is_list($params)) {
            return $namedcount === 0 && count($params) === $questions ? null : 'sql_params_rejected';
        }
        if ($questions > 0) {
            return 'sql_params_rejected';
        }
        $names = array_map(static fn(string $match): string => substr($match, 1), $named[0]);
        if (count(array_unique($names)) !== count($names)) {
            return 'sql_params_rejected';
        }
        $keys = array_keys($params);
        foreach ($keys as $key) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
                return 'sql_params_rejected';
            }
        }
        sort($names);
        sort($keys);
        return $names === $keys ? null : 'sql_params_rejected';
    }

    /**
     * Reason to reject a query that the guard and the database could read differently, or null.
     *
     * Rejects what unreadable_rejection() rejects (too long, a carriage return) and a query the regular expressions
     * cannot read; control characters other than tab and line feed; a double dash followed by a byte that is not ASCII
     * (whether it starts a comment depends on the character set); a different number of placeholders in the query than
     * in its code (Moodle counts every placeholder, also those inside comments and strings, so the parameters would
     * shift); and, outside MySQL, the quoting the guard does not follow: double quotes and backslashes everywhere, and on
     * PostgreSQL dollar quoting, escape strings and nested comments (and brackets on SQL Server, q-quoting on Oracle).
     *
     * @param string $sql Query.
     * @param string $family Database family, as moodle_database::get_dbfamily() returns it.
     * @return string|null sql_construct_rejected, a reason of unreadable_rejection() or null.
     */
    public static function syntax_rejection(string $sql, string $family): ?string {
        $rejected = 'sql_construct_rejected';
        $unreadable = self::unreadable_rejection($sql);
        if ($unreadable !== null) {
            return $unreadable;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|--[\x80-\xFF]/', $sql) !== 0) {
            return $rejected;
        }
        if (
            ($family !== 'mysql' && strpbrk($sql, '"\\') !== false)
                || ($family === 'postgres' && strpos($sql, '$') !== false)
                || ($family === 'mssql' && strpos($sql, '[') !== false)
        ) {
            return $rejected;
        }
        $comments = [];
        $code = self::lex($sql, $family, $comments);
        if ($code === null) {
            return $rejected;
        }
        if ($family === 'postgres') {
            if (preg_match("/(?<![A-Za-z0-9_])[eE]''/", $code) !== 0) {
                return $rejected;
            }
            foreach ($comments as $comment) {
                if (strpos(substr($comment, 2), '/*') !== false) {
                    return $rejected;
                }
            }
        }
        if ($family === 'oracle' && preg_match("/(?<![A-Za-z0-9_])[nN]?[qQ]''/", $code) !== 0) {
            return $rejected;
        }
        foreach (self::PLACEHOLDERS as $pattern) {
            $count = preg_match_all($pattern, $sql);
            if ($count === false || $count !== preg_match_all($pattern, $code)) {
                return $rejected;
            }
        }
        return null;
    }

    /**
     * Tell whether a query calls a function or uses a clause rejected for every user, row locking clauses included.
     *
     * @param string $code Lowercase query without literals and comments.
     * @return bool
     */
    private static function calls_blocked_function(string $code): bool {
        $code = str_replace(self::BACKQUOTE, ' ', $code);
        $pattern = '/\b(?:' . implode('|', self::BLOCKED_FUNCTIONS) . ')\b|\b(?:' . implode('|', self::SERVER_INFO_FUNCTIONS)
            . ')\s*\(|\b(?:' . implode('|', self::LOCKING_CLAUSES) . ')\b|\binto\s+(?:outfile|dumpfile)\b|@@|(?:^|;)\s*copy\b/';
        return preg_match($pattern, $code) !== 0;
    }

    /**
     * Tell whether a query holds an executable comment or optimizer hint (MySQL "/*!", MariaDB "/*M!", "/*+"), which
     * the database runs although it looks like a comment. Searched in the whole query, strings included.
     *
     * @param string $sql Query.
     * @return bool
     */
    private static function has_executable_comment(string $sql): bool {
        return preg_match('/\/\*\s*(?:m\s*)?[!+]/i', $sql) !== 0;
    }

    /**
     * Pattern of the quoted parts of a query as the guard reads them: string literals, quoted identifiers and comments.
     *
     * The whole match is the only capturing group, so preg_split() with PREG_SPLIT_DELIM_CAPTURE returns the code at even
     * positions and the quoted parts at odd ones. See lex() for the quoting each database family follows.
     *
     * @param string $family Database family, as moodle_database::get_dbfamily() returns it.
     * @return string
     */
    public static function quoted_parts_pattern(string $family): string {
        if ($family === 'mysql') {
            return '/(\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|\x60(?:[^\x60]|\x60\x60)*\x60'
                . '|--(?=[ \t\r\n]|$)[^\n]*|#[^\n]*|\/\*.*?\*\/)/s';
        }
        return '/(\'(?:[^\']|\'\')*\'|--[^\n]*|\/\*.*?\*\/)/s';
    }

    /**
     * Read a query from left to right, replacing its string literals by empty strings, its comments by a space and the
     * characters of its quoted identifiers that are not part of a name by "_", so a quote inside a comment or an
     * identifier, or a comment mark inside a string, cannot hide code from the guard.
     *
     * In MySQL "--" starts a comment only when whitespace follows it ("--1" is a double minus), "#" starts one, strings
     * may use double quotes and backslash escapes, and backquotes quote identifiers. Elsewhere "--" always starts a
     * comment; the double quotes and backslashes that other databases read differently are rejected by
     * syntax_rejection(). Reading more code than the database does keeps the guard on the safe side.
     *
     * A regular expression that fails (a backtracking or JIT stack limit) returns null, never a query read in part, so
     * the caller rejects the query instead of checking less code than the database runs (RISK-004).
     *
     * @param string $sql Query.
     * @param string $family Database family.
     * @param string[] $comments Set to the comments of the query.
     * @return string|null Query read, or null when it could not be read.
     */
    private static function lex(string $sql, string $family, array &$comments = []): ?string {
        $pattern = self::quoted_parts_pattern($family);
        $failed = false;
        $code = preg_replace_callback($pattern, static function (array $m) use (&$comments, &$failed): string {
            $first = $m[0][0];
            if ($first === "'" || $first === '"') {
                return $first . $first;
            }
            if ($first === self::BACKQUOTE) {
                $name = preg_replace('/[^A-Za-z0-9_$]/', '_', substr($m[0], 1, -1));
                $failed = $failed || $name === null;
                return self::BACKQUOTE . $name . self::BACKQUOTE;
            }
            $comments[] = $m[0];
            return ' ';
        }, $sql);
        return $code === null || $failed ? null : $code;
    }

    /**
     * Reason to reject a query before it is read: longer than MAX_QUERY_LENGTH (RISK-004), or with a carriage return,
     * which ends a "--" comment on PostgreSQL and SQL Server while the guard, like MySQL, ends it only at a line feed, so
     * code after it could run unseen (RISK-003). The AI is told to write line breaks as line feeds.
     *
     * @param string $sql Query.
     * @return string|null sql_too_long_rejected, sql_carriage_return_rejected or null.
     */
    private static function unreadable_rejection(string $sql): ?string {
        if (strlen($sql) > self::MAX_QUERY_LENGTH) {
            return 'sql_too_long_rejected';
        }
        if (strpos($sql, "\r") !== false) {
            return 'sql_carriage_return_rejected';
        }
        return null;
    }

    /**
     * Reason to reject a query of a user who is not a site administrator, or null when it fits the grammar and reads
     * only course data limited to the managed courses, allowed tables and identity columns of the users of those courses.
     *
     * @param string $sql Query.
     * @param int $userid User the query runs for.
     * @param array $params Query parameters.
     * @return string|null
     */
    private static function course_rejection(string $sql, int $userid, array $params): ?string {
        try {
            $tokens = sql_select_parser::tokenize($sql, $params);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        $prefix = self::prefix();
        // Every table named anywhere (placeholders and prefixed names) must be readable, before the grammar is checked.
        $coursedata = false;
        $selects = 0;
        foreach ($tokens as $index => $token) {
            $table = $token['type'] === 'table' ? $token['value'] : null;
            if ($token['type'] === 'word') {
                $selects += $token['value'] === 'select' ? 1 : 0;
                if ($prefix !== '' && strpos($token['value'], $prefix) === 0) {
                    $table = substr($token['value'], strlen($prefix));
                }
                if (in_array($token['value'], ['from', 'join'], true) && !self::is_site_table($tokens, $index + 1, $prefix)) {
                    return 'sql_table_not_allowed';
                }
            }
            if ($table !== null) {
                if (!self::is_readable_table($table)) {
                    return 'sql_table_not_allowed';
                }
                $coursedata = $coursedata || $table === 'user' || self::course_scope($table) !== null;
            }
        }
        // Course data and users are only followed in a single SELECT: a subquery could read them unfiltered.
        if ($coursedata && $selects !== 1) {
            return 'sql_course_unfiltered_rejected';
        }
        try {
            $query = sql_select_parser::parse($tokens, $prefix);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        $instances = $query['instances'];
        foreach ($instances as $index => $instance) {
            if (!self::is_readable_table($instance['table'])) {
                return 'sql_table_not_allowed';
            }
            $instances[$index]['scope'] = self::course_scope($instance['table']);
            $instances[$index]['columns'] = self::table_columns($instance['table']);
        }
        $rejection = self::unknown_column_rejection($query, $instances);
        if ($rejection !== null) {
            return $rejection;
        }
        $global = $query['where'];
        $conditions = $query['where'];
        foreach ($instances as $instance) {
            $conditions = array_merge($conditions, $instance['on']);
            if ($instance['kind'] === 'inner') {
                $global = array_merge($global, $instance['on']);
            }
        }
        foreach ($conditions as $condition) {
            foreach (self::named_courses($condition, $instances) as $courseid) {
                if (!self::manages_course($userid, $courseid)) {
                    return 'sql_course_rejected';
                }
            }
        }
        $restricted = [];
        $courseids = [];
        $rejection = self::course_filter_rejection($instances, $global, $userid, $restricted, $courseids);
        if ($rejection === null) {
            $rejection = self::user_rejection($query, $instances, $global, $restricted);
        }
        if ($rejection === null) {
            $rejection = self::activity_rejection($instances, $courseids, $userid);
        }
        if ($rejection === null) {
            $rejection = self::category_rejection($instances, $global, $userid);
        }
        return $rejection;
    }

    /**
     * Tell whether the token after FROM or JOIN names a table of this site: a placeholder, or a prefixed name that is not
     * qualified with another database. Anything else that is not a name is left to the grammar.
     *
     * @param array[] $tokens Tokens of the query.
     * @param int $index Index of the token after FROM or JOIN.
     * @param string $prefix Database prefix.
     * @return bool
     */
    private static function is_site_table(array $tokens, int $index, string $prefix): bool {
        $token = $tokens[$index] ?? null;
        if ($token === null || $token['type'] !== 'word') {
            return true;
        }
        $next = $tokens[$index + 1] ?? null;
        if ($next !== null && $next['type'] === 'punct' && $next['value'] === '.') {
            return false;
        }
        return $prefix === '' || strpos($token['value'], $prefix) === 0;
    }

    /**
     * Tell whether a user who is not a site administrator may read a table at all: course data, the user table or one
     * of ALLOWED_TABLES.
     *
     * @param string $table Table name without prefix.
     * @return bool
     */
    private static function is_readable_table(string $table): bool {
        return $table === 'user' || in_array($table, self::ALLOWED_TABLES, true) || self::course_scope($table) !== null;
    }

    /**
     * Columns of a table in lowercase.
     *
     * @param string $table Table name without prefix.
     * @return string[] Empty when the table does not exist.
     */
    private static function table_columns(string $table): array {
        global $DB;
        try {
            return array_map('strtolower', array_keys($DB->get_columns($table)));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Reason to reject a query that names a column no table of the query has (a keyword the database could read as a
     * value, such as CURRENT_USER, or a typo), or that qualifies a column or "*" with a name that is not a table of the
     * query. A select alias is accepted in GROUP BY, HAVING and ORDER BY.
     *
     * @param array $query Parsed query.
     * @param array[] $instances Table instances with their columns.
     * @return string|null
     */
    private static function unknown_column_rejection(array $query, array $instances): ?string {
        $refs = array_column($instances, 'ref');
        foreach ($query['stars'] as $qualifier) {
            if ($qualifier !== null && !in_array($qualifier, $refs, true)) {
                return 'sql_construct_rejected';
            }
        }
        foreach ($query['columns'] as $column) {
            $known = false;
            foreach ($instances as $instance) {
                $mine = $column['qualifier'] === null || $column['qualifier'] === $instance['ref'];
                $known = $known || ($mine && in_array($column['column'], $instance['columns'], true));
            }
            $alias = $column['qualifier'] === null && in_array($column['clause'], ['group', 'having', 'order'], true)
                && in_array($column['column'], $query['aliases'], true);
            if (!$known && !$alias) {
                return 'sql_construct_rejected';
            }
        }
        return null;
    }

    /**
     * Index of the table instance a column operand belongs to: the instance its qualifier names, or the only instance
     * that has the column when it is unqualified (as the database resolves it).
     *
     * @param array $operand Operand of a condition.
     * @param array[] $instances Table instances with their columns.
     * @return int|null Null when the operand is not a column or its table cannot be told.
     */
    private static function owner(array $operand, array $instances): ?int {
        if ($operand['type'] !== 'column') {
            return null;
        }
        $owners = [];
        foreach ($instances as $index => $instance) {
            $mine = $operand['qualifier'] === null || $operand['qualifier'] === $instance['ref'];
            if ($mine && in_array($operand['column'], $instance['columns'], true)) {
                $owners[] = $index;
            }
        }
        return count($owners) === 1 ? $owners[0] : null;
    }

    /**
     * Tell whether an operand is the given column of the given table instance.
     *
     * @param array $operand Operand of a condition.
     * @param int $index Index of the table instance.
     * @param string $column Column name.
     * @param array[] $instances Table instances with their columns.
     * @return bool
     */
    private static function is_column(array $operand, int $index, string $column, array $instances): bool {
        return $operand['type'] === 'column' && $operand['column'] === $column && self::owner($operand, $instances) === $index;
    }

    /**
     * Course ids a condition names: a course column, or the id of the course table, compared with or listed as numbers.
     *
     * @param array $condition Condition.
     * @param array[] $instances Table instances with their columns.
     * @return int[]
     */
    private static function named_courses(array $condition, array $instances): array {
        $iscourse = static function (array $operand) use ($instances): bool {
            if ($operand['type'] !== 'column') {
                return false;
            }
            if (in_array($operand['column'], self::COURSE_COLUMNS, true)) {
                return true;
            }
            $owner = self::owner($operand, $instances);
            return $operand['column'] === 'id' && $owner !== null && $instances[$owner]['table'] === 'course';
        };
        if ($condition['op'] === 'in' && $iscourse($condition['left'])) {
            return array_map('intval', $condition['values']);
        }
        if ($condition['op'] !== '=') {
            return [];
        }
        foreach ([[$condition['left'], $condition['right']], [$condition['right'], $condition['left']]] as [$own, $other]) {
            if ($iscourse($own) && $other['type'] === 'number' && ctype_digit($other['value'])) {
                return [(int) $other['value']];
            }
        }
        return [];
    }

    /**
     * Reason to reject a query that reads course data without limiting every course table to courses the user manages,
     * or null when it is limited.
     *
     * @param array[] $instances Table instances with their scope and columns.
     * @param array[] $global Conditions that apply to every row: the WHERE conditions and those of the inner joins.
     * @param int $userid User the query runs for.
     * @param array $restricted Set to the indexes of the instances limited to managed courses (value true).
     * @param int[] $courseids Set to the ids of the courses the query reads: every limited instance is in one of them.
     * @return string|null
     */
    private static function course_filter_rejection(
        array $instances,
        array $global,
        int $userid,
        array &$restricted,
        array &$courseids
    ): ?string {
        $restricted = [];
        $courseids = [];
        $scoped = array_filter($instances, static fn(array $instance): bool => $instance['scope'] !== null);
        $ids = [];
        do {
            $changed = false;
            foreach ($scoped as $index => $instance) {
                if (isset($restricted[$index])) {
                    continue;
                }
                $conditions = $instance['kind'] === 'left' ? array_merge($global, $instance['on']) : $global;
                $found = self::restriction($index, $conditions, $instances, $restricted);
                if ($found !== null) {
                    $restricted[$index] = true;
                    $ids = array_merge($ids, $found);
                    $changed = true;
                }
            }
        } while ($changed);
        if (count($restricted) !== count($scoped)) {
            return 'sql_course_unfiltered_rejected';
        }
        $courseids = array_values(array_unique(array_map('intval', $ids)));
        foreach ($courseids as $courseid) {
            if (!self::manages_course($userid, $courseid)) {
                return 'sql_course_rejected';
            }
        }
        return null;
    }

    /**
     * Reason to reject a query of a user who is not a site administrator that reads activity data the user cannot see
     * in Moodle (JEDOMI-SEC-017), or null.
     *
     * In every course the query reads, a table of an activity type is refused when an activity of that type is hidden
     * from the user or its view capability is missing, and a table about every activity (ACTIVITY_TABLES, grade book,
     * logs) when any activity is. The grade book and the logs need their read capabilities (TABLE_CAPABILITIES). The
     * tables of assignments with a user column are refused while an assignment with blind marking hides the identities
     * from the user (sql_blind_marking_rejected). Moodle shows these rows only on pages the user cannot open, and a
     * query cannot be limited to some activities, so the whole table is refused (fail closed).
     *
     * @param array[] $instances Table instances of the query.
     * @param int[] $courseids Courses the query reads.
     * @param int $userid User the query runs for.
     * @return string|null sql_activity_rejected, sql_blind_marking_rejected, sql_separate_groups_rejected or null.
     */
    private static function activity_rejection(array $instances, array $courseids, int $userid): ?string {
        // The activities of each course are checked once per query.
        $limits = [];
        foreach ($instances as $instance) {
            if (in_array($instance['table'], self::USER_LEVEL_TABLES, true)) {
                foreach ($courseids as $courseid) {
                    $limits[$courseid] = $limits[$courseid] ?? self::activity_limits($userid, $courseid);
                    if ($limits[$courseid]['separate']) {
                        return 'sql_separate_groups_rejected';
                    }
                }
            }
            $rule = self::activity_rule($instance['table']);
            if ($rule === null) {
                continue;
            }
            foreach ($courseids as $courseid) {
                $context = \context_course::instance($courseid);
                foreach ($rule['capabilities'] as $capability) {
                    if (!has_capability($capability, $context, $userid)) {
                        return 'sql_activity_rejected';
                    }
                }
                $limits[$courseid] = $limits[$courseid] ?? self::activity_limits($userid, $courseid);
                $hidden = $limits[$courseid]['hidden'];
                if ($rule['module'] === null ? !empty($hidden) : isset($hidden[$rule['module']])) {
                    return 'sql_activity_rejected';
                }
                if ($rule['graded'] && isset($limits[$courseid]['ungraded'][$rule['module']])) {
                    return 'sql_activity_rejected';
                }
                if ($rule['identity'] && $limits[$courseid]['blind']) {
                    return 'sql_blind_marking_rejected';
                }
            }
        }
        return null;
    }

    /**
     * How a course table depends on the activities of the course, or null when it does not.
     *
     * @param string $table Table name without prefix.
     * @return array|null module (activity type, or null for every activity), capabilities needed in the course, and
     *      identity (true for the tables of assignments with a user column, hidden by blind marking), and graded (true
     *      for the tables of MODULE_GRADE_CAPABILITIES, which need the grade capability of every activity of the type).
     */
    private static function activity_rule(string $table): ?array {
        foreach (self::TABLE_CAPABILITIES as $prefix => $capabilities) {
            if (strpos($table, $prefix) === 0) {
                return ['module' => null, 'capabilities' => $capabilities, 'identity' => false, 'graded' => false];
            }
        }
        if (in_array($table, self::ACTIVITY_TABLES, true)) {
            return ['module' => null, 'capabilities' => [], 'identity' => false, 'graded' => false];
        }
        foreach (array_keys(\core_component::get_plugin_list('mod')) as $module) {
            if ($table === $module || strpos($table, $module . '_') === 0) {
                $identity = $module === 'assign' && $table !== 'assign' && in_array('userid', self::table_columns($table), true);
                $graded = in_array($table, array_slice(self::MODULE_GRADE_CAPABILITIES[$module] ?? [], 1), true);
                return ['module' => $module, 'capabilities' => [], 'identity' => $identity, 'graded' => $graded];
            }
        }
        return null;
    }

    /**
     * What a user cannot see among the activities of a course: the activity types with an activity hidden from the user
     * or without its view capability, and whether an assignment with blind marking hides the identities from the user.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @return array{hidden: array<string, bool>, blind: bool, ungraded: array<string, bool>, separate: bool} separate is
     *      true when the course or one of its activities uses separate groups and the user may not access all groups.
     */
    private static function activity_limits(int $userid, int $courseid): array {
        global $DB;
        $blindassigns = [];
        if (array_key_exists('assign', \core_component::get_plugin_list('mod'))) {
            $blindassigns = array_map('intval', $DB->get_fieldset_select(
                'assign',
                'id',
                'course = ? AND blindmarking = 1 AND revealidentities = 0',
                [$courseid]
            ));
        }
        $modinfo = get_fast_modinfo($courseid, $userid);
        $allgroups = has_capability('moodle/site:accessallgroups', \context_course::instance($courseid), $userid);
        $limits = ['hidden' => [], 'blind' => false, 'ungraded' => [],
            'separate' => (int) $modinfo->get_course()->groupmode === SEPARATEGROUPS && !$allgroups];
        foreach ($modinfo->get_cms() as $cm) {
            if (
                (int) $cm->effectivegroupmode === SEPARATEGROUPS
                    && !has_capability('moodle/site:accessallgroups', $cm->context, $userid)
            ) {
                $limits['separate'] = true;
            }
            $grade = self::MODULE_GRADE_CAPABILITIES[$cm->modname][0] ?? null;
            if ($grade !== null && !has_capability($grade, $cm->context, $userid)) {
                $limits['ungraded'][$cm->modname] = true;
            }
            $capability = self::MODULE_VIEW_CAPABILITIES[$cm->modname] ?? 'mod/' . $cm->modname . ':view';
            $viewable = get_capability_info($capability, false) === null || has_capability($capability, $cm->context, $userid);
            if (!$cm->uservisible || !$viewable) {
                $limits['hidden'][$cm->modname] = true;
            } else if (
                $cm->modname === 'assign' && in_array((int) $cm->instance, $blindassigns, true)
                    && !has_capability('mod/assign:viewblinddetails', $cm->context, $userid)
            ) {
                $limits['blind'] = true;
            }
        }
        return $limits;
    }

    /**
     * Reason to reject a query of a user who is not a site administrator that could read hidden categories
     * (JEDOMI-SEC-017), or null: the categories are read only when the user may see every hidden category, or when the
     * query limits them to the visible ones (visible = 1).
     *
     * @param array[] $instances Table instances of the query.
     * @param array[] $global Conditions that apply to every row.
     * @param int $userid User the query runs for.
     * @return string|null sql_category_rejected or null.
     */
    private static function category_rejection(array $instances, array $global, int $userid): ?string {
        foreach ($instances as $index => $instance) {
            if ($instance['table'] !== 'course_categories') {
                continue;
            }
            $conditions = $instance['kind'] === 'left' ? array_merge($global, $instance['on']) : $global;
            $visibleonly = false;
            foreach ($conditions as $condition) {
                if ($condition['op'] !== '=') {
                    continue;
                }
                foreach ([[$condition['left'], $condition['right']], [$condition['right'], $condition['left']]] as [$own, $other]) {
                    $visibleonly = $visibleonly || (self::is_column($own, $index, 'visible', $instances)
                        && $other['type'] === 'number' && $other['value'] === '1');
                }
            }
            if (!$visibleonly && !self::sees_hidden_categories($userid)) {
                return 'sql_category_rejected';
            }
        }
        return null;
    }

    /**
     * Tell whether a user may see every hidden category of the site.
     *
     * @param int $userid User id.
     * @return bool
     */
    private static function sees_hidden_categories(int $userid): bool {
        global $DB;
        foreach ($DB->get_fieldset_select('course_categories', 'id', 'visible = 0') as $categoryid) {
            $context = \context_coursecat::instance((int) $categoryid, IGNORE_MISSING);
            if (!$context || !has_capability('moodle/category:viewhiddencategories', $context, $userid)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Course ids a course table instance is limited to by the conditions, or null when it is not limited.
     *
     * A course column (or the course id of a course context) limited by "= number" or "IN (numbers)", or equal to the
     * course column of another limited instance; for a child table, its parent column equal to the id of a limited
     * instance of the parent table.
     *
     * @param int $index Index of the instance.
     * @param array[] $conditions Conditions that apply to the instance.
     * @param array[] $instances Every table instance of the query.
     * @param array $restricted Instances already known to be limited, keyed by instance index (value true).
     * @return int[]|null
     */
    private static function restriction(int $index, array $conditions, array $instances, array $restricted): ?array {
        $scope = $instances[$index]['scope'];
        $column = $scope['type'] === 'context' ? 'instanceid' : $scope['column'];
        if ($scope['type'] === 'context' && !self::has_course_level($index, $conditions, $instances)) {
            return null;
        }
        foreach ($conditions as $condition) {
            $whole = $condition['op'] === 'in' && array_filter($condition['values'], 'ctype_digit') === $condition['values'];
            if ($whole && $scope['type'] !== 'child' && self::is_column($condition['left'], $index, $column, $instances)) {
                return array_map('intval', $condition['values']);
            }
            if ($condition['op'] !== '=') {
                continue;
            }
            foreach ([[$condition['left'], $condition['right']], [$condition['right'], $condition['left']]] as [$own, $other]) {
                if (!self::is_column($own, $index, $column, $instances)) {
                    continue;
                }
                if ($scope['type'] !== 'child' && $other['type'] === 'number' && ctype_digit($other['value'])) {
                    return [(int) $other['value']];
                }
                $linked = self::owner($other, $instances);
                if ($linked === null || $linked === $index || !isset($restricted[$linked])) {
                    continue;
                }
                // A child table links to the id of its parent; a course table to the course column of another one.
                $parent = $instances[$linked];
                if ($scope['type'] === 'child') {
                    $key = $parent['table'] === $scope['parent'] ? 'id' : null;
                } else {
                    $key = self::course_key($parent);
                }
                if ($key !== null && $other['column'] === $key) {
                    return [];
                }
            }
        }
        return null;
    }

    /**
     * Column of a table instance that holds a course id: its course column, or the instance id of a course context.
     *
     * @param array $instance Table instance with its scope.
     * @return string|null Null for tables that do not hold a course id.
     */
    private static function course_key(array $instance): ?string {
        $scope = $instance['scope'];
        if ($scope === null || $scope['type'] === 'child') {
            return null;
        }
        return $scope['type'] === 'context' ? 'instanceid' : $scope['column'];
    }

    /**
     * Whether the conditions limit a context instance to the course level.
     *
     * @param int $index Index of the context instance.
     * @param array[] $conditions Conditions that apply to the instance.
     * @param array[] $instances Every table instance of the query.
     * @return bool
     */
    private static function has_course_level(int $index, array $conditions, array $instances): bool {
        foreach ($conditions as $condition) {
            if ($condition['op'] !== '=') {
                continue;
            }
            foreach ([[$condition['left'], $condition['right']], [$condition['right'], $condition['left']]] as [$own, $other]) {
                if (
                    self::is_column($own, $index, 'contextlevel', $instances) && $other['type'] === 'number'
                        && $other['value'] === (string) CONTEXT_COURSE
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Reason to reject a query of a user who is not a site administrator that reads the user table, or null when it
     * reads only identity columns of users tied to a membership or student table (USER_TIE_TABLES) limited to the
     * managed courses.
     *
     * @param array $query Parsed query.
     * @param array[] $instances Table instances with their scope and columns.
     * @param array[] $global Conditions that apply to every row.
     * @param array $restricted Indexes of the instances limited to managed courses (value true).
     * @return string|null
     */
    private static function user_rejection(array $query, array $instances, array $global, array $restricted): ?string {
        $users = array_keys(array_filter($instances, static fn(array $instance): bool => $instance['table'] === 'user'));
        if (empty($users)) {
            return null;
        }
        // Every column with "*" (COUNT(*) aside) is refused: only listed columns are read.
        if (!empty($query['stars'])) {
            return 'sql_user_column_rejected';
        }
        $usercolumns = $instances[$users[0]]['columns'];
        foreach ($query['columns'] as $column) {
            $private = in_array($column['column'], $usercolumns, true)
                && !in_array($column['column'], self::USER_COLUMNS, true);
            if ($column['qualifier'] !== null) {
                // A qualified column of the user table.
                $owner = array_search($column['qualifier'], array_column($instances, 'ref'), true);
                $private = $private && $owner !== false && $instances[$owner]['table'] === 'user';
            }
            // An unqualified column could belong to the user table: only the identity columns are accepted.
            if ($private) {
                return 'sql_user_column_rejected';
            }
        }
        foreach ($users as $index) {
            $conditions = $instances[$index]['kind'] === 'left' ? array_merge($global, $instances[$index]['on']) : $global;
            $tied = false;
            foreach ($conditions as $condition) {
                if ($condition['op'] !== '=') {
                    continue;
                }
                foreach ([[$condition['left'], $condition['right']], [$condition['right'], $condition['left']]] as [$own, $other]) {
                    $linked = self::owner($other, $instances);
                    $tied = $tied || (self::is_column($own, $index, 'id', $instances) && $linked !== null
                        && isset($restricted[$linked]) && $other['column'] === 'userid'
                        && in_array($instances[$linked]['table'], self::USER_TIE_TABLES, true));
                }
            }
            if (!$tied) {
                return 'sql_table_not_allowed';
            }
        }
        return null;
    }

    /**
     * How a table holds course data: its course column, its parent table, or none.
     *
     * @param string $table Table name without prefix.
     * @return array|null Scope (type direct with column, context, child with column and parent) or null.
     */
    private static function course_scope(string $table): ?array {
        if ($table === 'course') {
            return ['type' => 'direct', 'column' => 'id'];
        }
        if ($table === 'context') {
            return ['type' => 'context'];
        }
        if (isset(self::CHILD_TABLES[$table])) {
            [$column, $parent] = self::CHILD_TABLES[$table];
            return ['type' => 'child', 'column' => $column, 'parent' => $parent];
        }
        if (!in_array($table, self::TEACHER_COURSE_TABLES, true)) {
            return null;
        }
        $columns = self::table_columns($table);
        foreach (self::COURSE_COLUMNS as $column) {
            if (in_array($column, $columns, true)) {
                return ['type' => 'direct', 'column' => $column];
            }
        }
        if (in_array('contextid', $columns, true)) {
            return ['type' => 'child', 'column' => 'contextid', 'parent' => 'context'];
        }
        return null;
    }

    /**
     * Tell whether a table, given without the database prefix, holds sensitive data.
     *
     * @param string $table Table name without prefix.
     * @return bool
     */
    public static function is_sensitive_table(string $table): bool {
        $table = strtolower($table);
        if (in_array($table, self::SENSITIVE_TABLES, true)) {
            return true;
        }
        foreach (self::SENSITIVE_TABLE_PREFIXES as $prefix) {
            if (strpos($table, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove the sensitive columns from a result row (for queries reading every column with "*").
     *
     * @param array $row Result row.
     * @return array Row without sensitive columns.
     */
    public static function filter_row(array $row): array {
        foreach (array_keys($row) as $column) {
            if (self::is_sensitive_column((string) $column)) {
                unset($row[$column]);
            }
        }
        return $row;
    }

    /**
     * Tell whether a column name holds credentials or secrets: one of SENSITIVE_COLUMNS, or a name matching
     * SENSITIVE_COLUMN_PATTERN that is not one of HARMLESS_COLUMNS.
     *
     * @param string $column Column name.
     * @return bool
     */
    public static function is_sensitive_column(string $column): bool {
        $column = strtolower($column);
        if (in_array($column, self::SENSITIVE_COLUMNS, true)) {
            return true;
        }
        return !in_array($column, self::HARMLESS_COLUMNS, true) && preg_match(self::SENSITIVE_COLUMN_PATTERN, $column) === 1;
    }

    /**
     * Table names (without prefix) referenced by a query: placeholders, prefixed names and names after FROM or JOIN.
     *
     * @param string $code Lowercase query without literals.
     * @return string[]
     */
    private static function referenced_tables(string $code): array {
        global $DB;
        $tables = [];
        if (preg_match_all('/\{\s*([a-z0-9_]+)\s*\}/', $code, $matches)) {
            $tables = array_merge($tables, $matches[1]);
        }
        $prefix = strtolower($DB->get_prefix());
        foreach (self::identifiers($code) as $identifier) {
            if ($prefix === '' || strpos($identifier, $prefix) === 0) {
                $tables[] = substr($identifier, strlen($prefix));
            }
        }
        if (preg_match_all('/\b(?:from|join)\s+\x60?([a-z0-9_]+)\x60?/', $code, $matches)) {
            $tables = array_merge($tables, $matches[1]);
        }
        return array_unique($tables);
    }

    /**
     * Tell whether a query reads whole rows of a table (JEDOMI404-SEC-002), which would carry the columns refused by name.
     *
     * Rejected: a call of ROW_EXPORT_FUNCTIONS; a table, or the alias of a table or of a derived table, used as a value
     * (not followed or preceded by a dot), as PostgreSQL then returns the whole row; and alias.* inside parentheses that
     * do not start a subquery (a call or a row constructor) or followed by a cast. The star of a select list and
     * alias.column stay allowed: the runner drops the sensitive columns of the result by their name.
     *
     * @param string $code Lowercase query without literals and comments.
     * @return bool
     */
    private static function reads_whole_rows(string $code): bool {
        $code = str_replace(self::BACKQUOTE, '', $code);
        if (preg_match('/\b(?:' . implode('|', self::ROW_EXPORT_FUNCTIONS) . ')\s*\(/', $code) !== 0) {
            return true;
        }
        preg_match_all('/\{\s*[a-z0-9_]+\s*\}|[a-z_][a-z0-9_$]*|[0-9]+|::|\S/', $code, $matches);
        $tokens = array_map(static fn(string $token): string => preg_replace('/\s+/', '', $token), $matches[0]);
        [$sources, $declarations] = self::row_sources($tokens);
        foreach ($tokens as $index => $token) {
            $previous = $tokens[$index - 1] ?? '';
            $next = $tokens[$index + 1] ?? '';
            $qualified = $previous === '.' || $next === '.' || $previous === 'as';
            if (isset($sources[$token]) && !isset($declarations[$index]) && !$qualified) {
                return true;
            }
        }
        return self::has_row_star($tokens);
    }

    /**
     * Tables and aliases of the FROM clauses of a query, and the positions where they are declared.
     *
     * @param string[] $tokens Tokens of the query.
     * @return array{0: array<string, bool>, 1: array<int, bool>} Names of the row sources and positions of their
     *      declarations.
     */
    private static function row_sources(array $tokens): array {
        $sources = [];
        $declarations = [];
        $clauses = ['other'];
        $opened = [];
        foreach ($tokens as $index => $token) {
            $depth = count($clauses) - 1;
            $previous = $tokens[$index - 1] ?? '';
            if ($token === '(') {
                $clauses[] = $clauses[$depth];
                $opened[] = ($tokens[$index + 1] ?? '') === 'select';
                continue;
            }
            if ($token === ')') {
                $subquery = (bool) array_pop($opened);
                if (count($clauses) > 1) {
                    array_pop($clauses);
                }
                if ($subquery && $clauses[count($clauses) - 1] === 'from') {
                    self::add_alias($tokens, $index, $sources, $declarations);
                }
                continue;
            }
            if (isset(self::CLAUSE_WORDS[$token])) {
                $clauses[$depth] = self::CLAUSE_WORDS[$token];
                continue;
            }
            $istable = preg_match('/^(?:\{[a-z0-9_]+\}|[a-z_][a-z0-9_$]*)$/', $token) === 1
                && !in_array($token, self::NOT_ALIASES, true) && !in_array($tokens[$index + 1] ?? '', ['(', '.'], true);
            if ($istable && $clauses[$depth] === 'from' && in_array($previous, ['from', 'join', ',', '(', 'only'], true)) {
                $sources[$token] = true;
                $declarations[$index] = true;
                self::add_alias($tokens, $index, $sources, $declarations);
            }
        }
        return [$sources, $declarations];
    }

    /**
     * Record the alias written after a table or a derived table, if any.
     *
     * @param string[] $tokens Tokens of the query.
     * @param int $index Position of the table, or of the parenthesis closing the derived table.
     * @param bool[] $sources Names of the row sources, as keys.
     * @param bool[] $declarations Positions of the declarations, as keys.
     */
    private static function add_alias(array $tokens, int $index, array &$sources, array &$declarations): void {
        $position = ($tokens[$index + 1] ?? '') === 'as' ? $index + 2 : $index + 1;
        $alias = $tokens[$position] ?? '';
        if (preg_match('/^[a-z_][a-z0-9_$]*$/', $alias) === 1 && !in_array($alias, self::NOT_ALIASES, true)) {
            $sources[$alias] = true;
            $declarations[$position] = true;
        }
    }

    /**
     * Tell whether alias.* is written inside parentheses that do not start a subquery, or followed by a cast.
     *
     * @param string[] $tokens Tokens of the query.
     * @return bool
     */
    private static function has_row_star(array $tokens): bool {
        $subqueries = [];
        foreach ($tokens as $index => $token) {
            if ($token === '(') {
                $subqueries[] = ($tokens[$index + 1] ?? '') === 'select';
            } else if ($token === ')') {
                array_pop($subqueries);
            } else if ($token === '*' && ($tokens[$index - 1] ?? '') === '.') {
                $inside = $subqueries !== [] && !end($subqueries);
                if ($inside || ($tokens[$index + 1] ?? '') === '::') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Every identifier of a query, with backquotes removed and split on the dots of qualified names.
     *
     * @param string $code Lowercase query without literals.
     * @return string[]
     */
    private static function identifiers(string $code): array {
        preg_match_all('/[a-z_][a-z0-9_]*/', str_replace(self::BACKQUOTE, '', $code), $matches);
        return array_unique($matches[0]);
    }

    /**
     * Database prefix in lowercase.
     *
     * @return string
     */
    private static function prefix(): string {
        global $DB;
        return strtolower($DB->get_prefix());
    }

    /**
     * Tell whether a user manages a course that is in Jedomi.
     *
     * An excluded course is outside Jedomi, so it is never accepted, also when the user manages it.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @return bool False as well when the course does not exist, so an unknown id is never accepted.
     */
    private static function manages_course(int $userid, int $courseid): bool {
        if (!\local_jedomi\course_access::is_course_in_jedomi($courseid)) {
            return false;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return $context && has_capability('moodle/course:update', $context, $userid);
    }
}
