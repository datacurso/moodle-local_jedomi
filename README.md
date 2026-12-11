# Jedomi AI Sidebar

**Jedomi AI Sidebar** (`local_jedomi`) adds an AI assistant to Moodle as a side panel available on every page. Administrators, managers, teachers and students ask questions in natural language and Jedomi answers with real data from the site, according to the role and permissions of each user. It can also run actions that change data after the user confirms them, read attached files, images and audio, answer from Telegram, and run scheduled AI agents that send their results to Telegram.

This build is **standalone** and targets **Moodle 4.4**. It needs no Moodle AI provider plugin. In the "AI service" tab
you choose where every AI request goes: the **custom AI service** (the default), an OpenAI-compatible endpoint of your
choice (OpenAI, DeepInfra, Ollama, LM Studio, vLLM...) with your own API key, or the **Datacurso service**, which needs
only a Datacurso license key and uses the credits of the license (the tab shows the balance). With the custom service,
PDF files are read through a **document service** that turns their pages into images (see "Documents" below).

### Cost and licensing

- This plugin is free to install and needs no license.
- The AI requests go to your own OpenAI-compatible service with your own API key; the costs of that service, if any,
  are agreed with its provider.
- Without the custom AI service configured, the plugin installs and its settings page can be used (roles, privacy,
  courses, web services, personalization, Telegram and agent settings), but Jedomi cannot answer: questions in the
  panel or in Telegram, file, image and voice reading and the scheduled agents all need the AI service.

This plugin is part of the **Datacurso AI Plugin Suite**.

## Pre-requisites

1. Moodle 4.4 (`MOODLE_404_STABLE`). This is the version this build requires and is tested with; other versions are
   not supported.
2. The address and API key of an OpenAI-compatible endpoint, and the models to use. Configure them in the
   "AI service" tab of the Jedomi settings (`local_jedomi/admin_settings.php?tab=aiservice`).
3. Optional, to read PDF files: a document service that turns PDF pages into images (see "Documents" below).
4. Moodle cron running, for the scheduled agents and the cleanup tasks.
5. Optional: a Telegram bot created with @BotFather and a public HTTPS address for the site, only if you want to use
   Jedomi from Telegram.

### Upgrading from a version that used the Datacurso service

Upgrade step `2026120401` forces the AI service of the site to the custom service. A site that used the Datacurso
service (or never chose a service) has **no AI until a service is configured**: open the Jedomi settings,
go to the "AI service" tab (`admin_settings.php?tab=aiservice`), enter the endpoint and the API key, press "Verify
connection" and save, or choose "Datacurso" and enter the license key of the site. The "Enabled" switch of Jedomi now
lives in that tab too. The settings kept by the old service
are left in place and are not read any more.

For the orientation chat for visitors and students (course catalogue and FAQ), see the
[orientation mode installation guide](docs/INSTALL_ORIENTATION.md).

## Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to `Site administration > Plugins > Install plugins`.
2. Upload the ZIP file with the plugin code. You should only be prompted to add
   extra details if your plugin type is not automatically detected.
3. Check the plugin validation report and finish the installation.

## Installing manually

The plugin can be also installed by putting the contents of this directory to

`{your/moodle/dirroot}/local/jedomi`

Afterwards, log in to your Moodle site as an admin and go to `Site administration > Notifications` to complete the installation.

Alternatively, you can run

```bash
php admin/cli/upgrade.php
```

to complete the installation from the command line.

## AI service

Jedomi offers two AI services, chosen in the "AI service" tab of the Jedomi settings:

- **Datacurso**: enter the Datacurso license key. The tab shows the remaining credit balance. Requests go to the
  Datacurso AI services with the license key; the models are fixed by Jedomi.
- **Custom**: any OpenAI-compatible service, configured as described below.

To set up the custom service:

- Enter the base URL of the OpenAI-compatible API exactly as the provider documents it (for
  example `https://api.openai.com/v1`, `https://api.deepinfra.com/v1/openai`, `https://api.groq.com/openai/v1` or
  `http://localhost:11434` for Ollama) and the API key, then press "Verify connection". A URL without a path gets
  `/v1`; a URL with a path is used as given, and each route (`/models`, `/chat/completions`, `/audio/transcriptions`,
  `/audio/speech`) is added to it. Jedomi calls `GET {url}/models` and, once the endpoint answers with an OpenAI
  model list, shows the fields of the service. The verification lists the ids of the models of the service (up to
  100, sorted, only ids the fields accept) and offers them as suggestions in the model fields, which stay free text; an
  id that is not listed can still be typed. The settings can only be saved while the address and key are the last pair
  verified. With a chat model typed, the verification also probes it with two tiny requests: the first finds the token
  parameter it accepts (`max_tokens`, or `max_completion_tokens` for newer OpenAI models), which every request then
  uses; the second, with one tool, tells whether it can call tools. Warnings say when the model cannot call tools,
  did not answer, or has no known context window; they never make the verification fail. A chat request refused for
  its token parameter is retried once with the other one, which is then kept.

Once verified, the tab shows these fields:

| Field | Default | Notes |
| --- | --- | --- |
| Chat model | (required) | Must support tool calling. |
| Image processing + image model | off | The model is shown, and required, only while the switch is on. |
| Documents + document service URL | off | Needs image processing; see below. |
| Audio processing + audio model | off | The model is shown, and required, only while the switch is on. |
| Voice conversation + voice model and voice | off | Needs audio processing. |
| Max tokens | 16384, or half the known context window when smaller | Kept free for the answer; must be smaller than the context window. |
| Context window (tokens) | detected | See below. |

The service has its own switches (`custom_files_enabled`, `custom_documents_enabled`, `custom_audio_enabled`,
`custom_voice_enabled`). A feature is on only while its switch is on and its model is set.

**Documents.** With "Documents" on, PDF files (attached in the web chat, sent in Telegram, or
read by the `document_read` tool from course activities) are sent to the document service, which turns them into page
images (`POST {url}/api/v1/pdf/to-images?dpi=150&fmt=JPEG`, multipart field `file`; answer
`{"total_pages": n, "pages": [{"page": 1, "format": "JPEG", "image": "<base64>"}]}`), and each page (at most 20) is read
by the image model. The document service URL follows the same rules as the service URL (HTTPS, HTTP only for a local
host with "Allow HTTP for local models", the cURL security of the site, no redirects); its requests have a 5 s
connection timeout and a 120 s total timeout, and the PDF (20 MB), the answer (32 MB) and each image (10 MB) have a
size cap; the answer cap is held while it arrives. A dropped connection or a busy service (502, 503, 504) is tried once
more after a short pause while time is left. The pages asked (`document_read` with `pages`) are chosen before the 20-page cap. The whole read of a PDF has one
deadline, the AI request timeout: the pages left when it runs out are skipped, and a page the image model fails on is
skipped while the others are kept; when the time runs out before any page is read, the user is told the document took
too long. On a site behind a proxy (Cloudflare closes requests after 100 seconds), ask for
fewer pages of long documents. Text files (`.txt`, `.csv`, `.md`, up to 2 MB, cut at 200,000 characters) are read on
the site, also only with "Documents" on and the document service URL. Word and
PowerPoint files are refused with a message asking for a PDF. With "Documents" off or no document service URL,
documents are refused as before.

**Context window.** "Verify connection" reads the context length of each model when the service tells it
(`max_model_len` of vLLM, `context_length` or `context_window`) and shows it for the chosen chat model as the
placeholder of the field ("16384 (auto)"); a value typed there overrides it. Before each AI request of the web chat,
Jedomi estimates the tokens (about four characters per token), keeps the max tokens (at most half the window) free
for the answer, and drops the
oldest messages that do not fit. The system message and the latest question (with the tool calls of the current
answer) always stay, an assistant tool call is dropped together with its results, and the kept history starts with a
user message. The technical log records each trimming (`CONTEXT_TRIMMED`, counts only). The max tokens sent with each
request is also at most half the known window. Empty and nothing detected means no trimming, and the settings page
warns about it.

**AI request timeout.** "AI request timeout (seconds)", after the fields of either service, sets how long the web chat
and the CLI wait for each AI answer, 10 to 600 seconds, 180 by default. Telegram and the scheduled
agents keep their own timeouts. A question of the web chat stops after three times this value in total (9 minutes
by default) and a Telegram question after 10 minutes, with a message for the user. While an AI round waits, the web
chat sends a signal of life every 15 seconds (the panel shows "Jedomi is still working on your answer…") so a proxy
that closes idle requests (Cloudflare closes them after 100 seconds) keeps the connection, and Telegram shows "typing"
again every 4 seconds. Closing the web chat aborts the AI call that waits. The `max_execution_time` of PHP or the
timeout of the web server can still end a request earlier.

**Slow or weak models.** An answer without text (out of tokens, or an empty stop) is asked again once, briefly and with
the same maximum tokens; a second one gets a clear message (web chat, Telegram) or fails the agent run with a clear
last error. The same tool called with the same arguments and failing with the same error three times stops the question
(or fails the agent run) with a message that names the tool.

About the AI service:

- The address must use HTTPS and respects the blocked hosts and allowed ports of the site cURL security settings. Only
  a loopback or private network host may use HTTP, with "Allow HTTP for local models" on. Redirects are never followed.
  A host name is looked up once per minute, and a lookup slower than 2 seconds is not trusted (the host then counts as
  not local).
- The API key never goes back to the browser, the Jedomi log or the events, and is only sent to the saved address:
  changing the address asks for the key again. It is stored encrypted with the encryption key of the site, kept in
  dataroot, so a copy of the database alone does not reveal it.
- PDF and text files can be read with "Documents" on (see above); Word and PowerPoint files cannot.
- Its requests use no credits of Datacurso: the costs are those of the service you configure.
- When a request fails, the user sees a clear message, and the technical log keeps the
  HTTP status, cURL error number or refusal reason, never the key or the answer.

## Personalization

The Personalization tab of the Jedomi settings (site configuration permission) sets:

- the avatar of the button and the panel: the Jedomi icon, one of ten preset avatars, or a custom image of up to
  512 KB;
- the position of the button (corner and distance, with a live preview) and the side the panel opens from. On screens
  up to 767 px wide the button is always bottom left (bottom right in right-to-left languages);
- the assistant name, the welcome message (with the placeholders `{assistantname}`, `{firstname}`, `{username}` and
  `{coursename}`) and site instructions for the AI, which can never override the security, permission, privacy,
  language or confirmation rules.

## Scheduled agents and their writes

Scheduled agents run on their own, so the actions they take are limited:

- **Approved writes**: an agent runs a web service function that changes data without confirmation only when that
  function is in its "Writes run without confirmation" list. The list offers the functions of the web service list
  saved for the role of the agent owner; without a saved list, an agent runs no web service function at all, also for
  reading, and its creator gets a notification when the agent is created or enabled. Enabling or disabling an agent
  removes the approved writes its owner may no longer approve and says which ones.
- **Scope**: an approved write runs only when its targets stay inside the course, category, user or site of the agent,
  checked on the server. A target outside the scope is rejected.
- **Held writes**: any other write, and a write whose targets cannot be verified, waits as a pending action of the agent
  creator for 7 days, to approve or reject in the Jedomi web chat. The card shows every argument of the write; data too
  long to show whole is marked as cut and can only be rejected. The same write proposed again in a later run waits
  once, and deleting the agent deletes its held writes.
- **Caps**: each run makes at most 20 approved writes to at most 50 distinct recipients; going over stops the run and
  counts as a failed run. A run holds at most 20 writes; the extra ones are neither held nor run, and this does not
  count as a failed run. Each cap has its own message.
- **Notification**: after each run with writes, the creator gets a Moodle notification (popup only by default; email
  can be turned on in the notification preferences) listing the writes run, waiting for approval and rejected.

Web service functions whose name, after its component, has a write word (such as `add`, `create`, `set` or `send`)
need confirmation in every channel even when they are declared as reading. In Telegram, an action whose data does not
fit whole in one message is not held: the user is told to ask for it in the web chat.

A new agent has no approved writes, so all its writes wait for approval until its owner approves, in the agent form,
the functions the agent needs.

## Site administrators

Jedomi never grants or removes site administrator status: the companion web service refuses `siteadmins` and the other
core settings that decide privileges, and when asked the AI gives the steps instead. To add a site administrator go to
Site administration > Users > Permissions > Site administrators (`/admin/roles/admins.php`), search the user in the
Users list, select them, click Add and confirm. "Assign system roles" is a different page: it gives the Manager role,
which is not site administrator.

## Telegram webhook

Telegram sends the webhook secret in the `X-Telegram-Bot-Api-Secret-Token` header; the secret is not part of the
webhook address, and a secret in the query string is refused. Saving the bot token registers the webhook with a new
secret. If Telegram cannot be reached at that moment, the Integrations tab shows a warning until the bot token is saved
again. While that warning is shown, "Drop pending updates" registers the webhook with a new secret. An update Telegram
delivers again (same `update_id`) is acknowledged and not processed twice.

The Telegram section of the Integrations tab has these buttons, each with its own help icon, that act at once without
saving the rest of the form:

- **Regenerate secret**: creates a new secret and registers the webhook with the current address of the site. Telegram
  discards the messages it was still holding, so they are never answered. Asks for confirmation.
- **Register the webhook again** (shown with a bot token saved): registers the current address of the site again,
  keeping the secret and the messages Telegram is still holding. Use it after the address of the site or of the tunnel
  changes. While the webhook must be registered again (the warning above), a new secret is used instead.
- **Remove the bot token** (shown with a bot token saved): deletes the token and the webhook in Telegram, so the bot
  stops answering; the links of the users are kept. Asks for confirmation.

The secrets of Jedomi are stored encrypted with the encryption key of the site, kept in dataroot: the bot token, the
API key of the custom AI service, the webhook secret, the secret that signs the chat permission tokens and the HMAC
secret of the companion web service. The permission token secret is generated automatically when the plugin is
installed and is not a field of the settings page; it is never shown.

## Telegram link security

- **Expiry**: a link unused for 30 days expires. The next message tells the user to link again from the profile, and
  the link no longer receives notifications.
- **Revocation**: the link is removed when the user is suspended or deleted or the password changes.
- **PIN for administrators and managers**: with "Require a PIN in Telegram for actions of administrators and managers"
  (Integrations → Telegram, off by default), each administrator and manager sets a PIN of 6 to 8 digits on the Jedomi
  Telegram page of their profile, stored only as a hash. The PIN replaces the Confirm button for their Telegram
  writes; after a right PIN it is not asked again for 15 minutes, but every write is still shown with its card and
  runs only after the Confirm button (or the confirmation word for critical writes). Three wrong PINs lock their Telegram
  writes for 15 minutes. Until the PIN is set their writes are refused with a link to set it; queries keep working.
  Relinking the chat, or a revocation, removes the PIN. A right PIN runs the action only when it is the only one
  waiting in the chat; with two or more waiting it runs none of them (a wrong PIN still counts toward the lock).
- **Confirmation word**: the word confirms a critical action only when it is the only one waiting in the chat. With
  two or more waiting, it runs none of them: the user cancels with its button each action not wanted and sends the
  word again.

## Anonymisation

Personal data is replaced by placeholders such as `[person_1]` or `[id_1]` before it reaches the AI service (messages,
attached texts, page context, history and tool results) in the web chat, Telegram, the scheduled agents and the agent
preview. The answer shown to the user and the arguments of the tools the AI calls get the real values back, so the user
never sees a placeholder. The level is set in the Privacy tab:

- **Basic** (default): names of site users, email addresses and identifier columns of tool results (user name, ID
  number, phones, address, IP address, messaging ids and web page).
- **Strict**: also free text (descriptions, messages, long texts) and codes mixing letters and digits inside texts.
- **Feedback only**: the AI receives the same as with Basic, and ratings are saved without the conversation text.

## Technical log and privacy

The plugin writes an operational and security trace to `{dataroot}/local/jedomi/jedomi.log`. It never keeps user ids,
Telegram chat ids or conversation texts: users and chats appear as pseudonyms (a keyed hash with a random key of the
site), and the source IP address is kept only for requests rejected for security reasons. The file rotates at 5 MB and
keeps the five previous files (about 30 MB in total), so the oldest entries are removed as new ones are written; an
administrator can delete the files at any time. The log is declared in the privacy registry of the site. Errors are
logged with their class and error code, never their message, which can quote a query or personal data; the user sees a
generic message with a reference that finds the entry. A PHP error of an AI call (a missing class of the service
client, a type error) is logged as `AI_ERROR` with the code `php_error`, its class and where it was raised, without its
message.

Each tool call of a Telegram conversation is logged as `[GATELOOP] tool` with the tool name, how it ended (`ok`,
`error`, `held`, `refused`), its machine error code and the web service or admin setting it targets, never its
arguments, its result or the text of its error. A tool that fails with any PHP error, not only an exception, is logged
as `[GATELOOP] tool_exception` with the class of the error and where it was raised (file relative to the Moodle root and
line); the AI gets the error as the result of the call and the conversation goes on.

The size at which the file rotates can be changed with the plugin setting `logmaxbytes` (in bytes), for example in
`config.php`: `$CFG->forced_plugin_settings['local_jedomi']['logmaxbytes'] = 10485760;`. The older
`$CFG->local_jedomi_logmaxbytes` is still read when that setting is not set.

Changes of the course, privacy and Telegram role settings, and settings written by the companion web service
(`local_jedomi_set_site_config`), also appear in the "Config changes" report of Moodle. The companion web service writes only
an allowlist of presentation and course default settings (site names, default timezone, country, city, language and
first day of the week, defaults of new courses), each checked against its type of value; any other setting, including
every setting of an AI provider plugin (`aiprovider_*`) and of Jedomi itself, is refused with the list of the settings
it may change.

## Database queries and their limits

The SQL tool only runs read-only `SELECT` queries. Each channel has its own limits, and the AI is told the limits of the
channel it works in:

| Channel | Rows | Time per query |
| --- | --- | --- |
| Web chat | 100 (setting, 10 to 1000) | 5 s |
| Telegram | 50 | 5 s |
| Companion web service (`local_jedomi_execute_sql`) | 100 | 5 s |
| Scheduled agents | 1000 | 30 s |

The row limit is applied by the database on every supported database. The time limit is applied by the database on
MySQL, MariaDB and PostgreSQL only: SQL Server and Oracle have no per-query time limit that can be set safely from
Moodle, so there a slow query runs until the database or PHP stops it. The SQL tool stays available on SQL Server and
Oracle with the row limit only: the risk is a long query of the AI on the production database. On those databases keep
the row limits low, watch the slow queries in the Query profiler tab, and set a time limit in the database itself if it
offers one (the help of the SQL settings says so too). The query profiler (Query profiler tab) records
the queries of the agents; its slow query threshold and the days its records are kept are set in the General tab, and
the scheduled task "Purge old query profiler records" removes the old records once a day. The row limit of the web chat
is set in the General tab too ("Maximum rows per query (web chat)", `sql_row_limit_web`); the other channels keep their
fixed limits.

Row locking clauses (`FOR UPDATE`, `FOR SHARE`, `LOCK IN SHARE MODE`, `NOWAIT`, `SKIP LOCKED`) are rejected for every
user, site administrators included. A user who is not a site administrator (managers and site-level course editors
included) writes a single `SELECT` with `FROM`,
`[LEFT] JOIN ... ON`, `WHERE` conditions joined by `AND`, `GROUP BY`, `HAVING`, `ORDER BY` and `LIMIT`, and only the
functions `COUNT`, `SUM`, `AVG`, `MIN`, `MAX`, `ROUND` and `COALESCE`; the course filter must be in `WHERE` or in a join,
never only in `HAVING`.

A course backup asked to the AI by an administrator can only be copied to an existing folder inside dataroot (given
relative to dataroot or absolute); any other folder, `..` or a symbolic link leading out of dataroot is refused.

## Manager reports

Administrators and managers get three read-only report tools in the web chat, Telegram and the scheduled agents. They
answer the manager quick actions "Inactive users", "No teacher" and "Global risk" with Moodle APIs instead of SQL, so
they work for managers who are not site administrators (whose SQL goes through the teacher rules). Teachers and
students are not offered them.

| Tool | Arguments | Capability checked in each course | Returns |
| --- | --- | --- | --- |
| `inactive_users` | `days` (1-365, default 30), `courseid`, `limit` | `moodle/course:viewparticipants` | Users with an active enrolment whose last access to the site is older than `days` (never logged in included; suspended users left out): user id, full name, course, last access |
| `courses_without_teacher` | `courseid`, `limit` | `moodle/course:viewparticipants` | Courses without a teacher (see below): id, short name, name, visible |
| `students_at_risk` | `threshold` (0-100, default 50), `days` (1-365, default 30), `courseid`, `limit` | `moodle/grade:viewall` | Students whose course total is below `threshold` percent or who have not accessed the course in `days`: user id, full name, course, course total percentage, last course access, reasons; and the count per course |

Each tool reads at most 200 courses (`truncated` says when there were more) and returns at most `limit` rows (1-100,
default 20) with the `total` of matches. The site course, hidden courses the user cannot see and excluded courses are
never read. Only the user id and full name of people are returned, and the full name is anonymised like the other tool
results.

- **Groups**: in a course whose group mode is separate groups, a user without `moodle/site:accessallgroups` in the
  course only gets the members of the groups they belong to (all of them when they are in several, nobody when they
  are in none), as on the participants page and in the grader report. Applies to `inactive_users` and
  `students_at_risk`.
- **Hidden grades**: `students_at_risk` reads the course total as the gradebook last computed it (courses waiting for a
  regrade are listed in `courses_pending_regrade`; the report never regrades). A course total hidden from the user
  (the course total item, or the grade of one student) is only used with `moodle/grade:viewhidden` in the course;
  without it that student gets no percentage and no `low_grade` reason, and can only be at risk for inactivity.
- **New enrolments**: in `students_at_risk`, a student whose earliest active enrolment in the course started within
  the last `days` days (its start date, or its creation date when it has none) is not `inactive`. A course total
  strictly below `threshold` is `low_grade`; a course total without a usable range gives no percentage.
- **Inherited teachers**: `courses_without_teacher` counts a teacher when an active user (neither suspended nor
  deleted) holds a role of the teacher or editing teacher archetype in a parent category of the course (with or
  without an enrolment), or in the course itself with an active enrolment in it. A course teacher whose enrolment is
  suspended, ended or missing does not count; assignments in the system context are not counted.
- **Partial results**: each course is read apart from the others. A course that fails is skipped, its id is listed in
  `courses_failed` and the technical log keeps the course id with the class of the error (never its message). A call
  stops between two courses after 20 seconds (`manager_report_tool::TIME_BUDGET`): `stopped_early` and `truncated` are
  then true and the result holds the courses read so far (`courses_read`).

## Own data tools

The own data tools (web chat, Telegram and scheduled agents) always read the user of the channel, never another user.
Students get `my_courses`, `my_grades` and `my_assignments`; teachers, managers and administrators get `my_courses`,
whose courses give the roles of the user in each one and `is_teacher`. The instructions of every channel tell the AI to
use these tools for questions about the current user and never to guess the id, username or email of the current user
in SQL or web service calls.

## Course exclusion

The Course availability tab sets which courses are in Jedomi: "All courses", "All courses except the selected ones",
or "Only the selected courses" (every course that is not selected counts as excluded; this mode needs at least one
course).
An excluded course is outside Jedomi, not only without the panel:

- **Role outside a course** (site home, dashboard, Telegram, scheduled agents, companion web service): computed
  ignoring excluded courses. A teacher whose taught courses are all excluded is a student there.
- **Web chat**: the panel is not shown in an excluded course, and the server refuses any request whose signed course is
  excluded (`course_unavailable`) in `chatproxy.php`, the conversation history web services
  (`local_jedomi_get_conversation`, `local_jedomi_update_conversation`), `extract_file.php` and `read_file.php`, not
  only in the page.
- **Teacher tools**: the course lists signed for the chat and Telegram, the courses named to the AI in Telegram, the
  own data tools (`my_courses`, `my_grades`, `my_assignments`) and `document_read` leave excluded courses out, and so
  do the manager reports (`inactive_users`, `courses_without_teacher`, `students_at_risk`).
- **Web service calls** (every channel, only while some course is outside Jedomi): the AI can only call a reduced set
  of about 40 functions (`ws_runner::RESTRICTED_ALLOWLIST`: course contents and lists, enrolled users, groups, grades,
  completion, assignments, forums, quizzes, calendar events, notes, users and messages); any other function is refused
  before it runs (`error_ws_restricted`). Other functions can name a course in ways Jedomi cannot read reliably (ids
  under other names, `{name, value}` options, context ids) or return course data without a course id, so they cannot
  be guarded. When every course is in Jedomi every function is available as before. An allowed call is refused before
  it runs when an argument, at any depth, names an excluded course (`error_course_excluded`): a course id (also
  `importfrom`/`importto` of `core_course_import_course`), an activity (course module, instance id such as `forumid`, or
  `module` with `instance`), a context (also by `contextlevel` and `instanceid`), a group or grouping, or a record mapped
  to its course (sections, forum discussions and posts, calendar events, quiz and H5P attempts, assignment and workshop
  submissions, glossary and database entries, group conversations and their messages, enrolment instances, grade
  items, scales; and the `id`/`ids` of the functions Jedomi knows). A call with an argument named like an identifier
  (ending in `id` or `ids`, or `instance`) that Jedomi cannot place in a course nor in a target of no course (users,
  cohorts, categories, roles, the system context, draft areas) is refused too (`error_argument_unplaced`, fail closed),
  for example the bare `id` of an unknown function, `notificationid`, quiz slots or competencies. A record that does
  not exist names no course and is left to the function. Results drop the courses of the course-listing functions,
  any listed record whose `courseid` or `course` is excluded, and the excluded courses of nested course lists
  (`courses`, `enrolledcourses` of users).
- **Teacher SQL**: a user who is not a site administrator can only read courses they manage that are in Jedomi; a query
  that names an excluded course is rejected (`sql_course_rejected`).
- **Agents**: an agent cannot be saved, nor previewed, in a context of an excluded course. An existing agent whose
  context is in an excluded course does not run: it stays enabled, its last error says why and it runs again at its
  next hour once the course is back in Jedomi. An agent of a user whose role drops runs with the lower role.
- **Grade notifications**: a graded assignment in an excluded course is not notified on Telegram. The check runs when
  the queued task runs, so excluding a course also stops the notifications already queued for it.
- **Site administrators and users who manage every course**: excluded courses are also left out of their course-level
  tools (web service calls naming a course, `document_read`, agents). Only the SQL of site administrators is site-wide,
  with no course allowlist, and is not limited by the course exclusion; managers and site-level course editors go
  through the teacher SQL rules.

## Web chat usage limits

These limits are applied in Moodle, so they hold whichever service the site uses:

- **Messages per user per minute (web chat)** (`chat_rate_limit`, General tab, 0 to 120, default 10; 0 turns it off).
  Every request of the chat panel that leads to an AI call counts one: each question (`chatproxy.php`) and each
  attached file, image or voice message read or transcribed (`extract_file.php`, `read_file.php`). A question with two
  attached files counts three. Requests refused because the user cannot use Jedomi there do not count. A user over the
  limit is told, in the chat, how many seconds to wait, and no AI request is made; the refusal is logged as
  `RATE_LIMITED` (pseudonymised user, no content). The window slides: each request counts for one minute. Site
  administrators are never limited. Telegram keeps its own limit, and the scheduled agents and the companion web service
  are not affected.
  - The counts are kept in the application cache `local_jedomi/chat_rate` under a per-user lock. On a site with
    several web servers the limit holds across them only when the application cache is a shared store (Redis or
    Memcached); with a file store on each server it applies per server.
  - If the lock cannot be taken (two requests of the same user at the same moment), the request is refused with
    "Please try again in a moment" (`rate_limit_busy`, logged as `RATE_LIMIT_BUSY`). If the cache store itself fails,
    requests go through without a limit and `RATE_LIMIT_UNAVAILABLE` is logged, so a cache fault never stops the chat.
- **Visitors** (users not logged in and the guest user; General tab, "Visitor chat usage"): the chat is open to them
  while the guest role has `local/jedomi:usechat`; prohibit it on the guest role to close it. They only get the
  tools of `local_jedomi\local\visitor_tools::NAMES`, no uploads, voice or history on the server. Their limits:
  messages per session and hour (`visitor_limit_session`, default 20), per address and hour (`visitor_limit_ip`, 40),
  all visitors per day, UTC (`visitor_limit_global`, 500) and characters per message (`visitor_max_chars`, 1000);
  0 turns a message limit off. They live in the caches `visitor_session` (session), `visitor_ip` (the address is stored
  hashed) and `visitor_global`; if the cache fails the message is refused (`VISITOR_LIMIT_UNAVAILABLE`), to protect the
  credits. Refusals are logged as `VISITOR_RATE_LIMITED` without content.
- **Request size**: `chatproxy.php` refuses a request body above 8 MB before decoding it. The text of attached files
  travels inside the conversation history, so the cap leaves room for two messages with five files at the 200,000
  character cap each.
- **Attachment size**: files attached in the chat (`extract_file.php`, `read_file.php`) and files read for Telegram are
  refused above 20 MB before they are read or sent; the panel refuses them before uploading. The AI service keeps
  its smaller caps for images (10 MB) and text files (2 MB). PHP's `upload_max_filesize` and `post_max_size` must allow
  the size you want to accept.

## Companion web service

The companion web service and its functions use the Moodle component prefix: the service is `local_jedomi_companion`
and its functions are `local_jedomi_execute_sql`, `local_jedomi_run_task`, `local_jedomi_purge_caches`,
`local_jedomi_extract_schema`, `local_jedomi_validate_password`, `local_jedomi_get_site_config`,
`local_jedomi_set_site_config`, `local_jedomi_read_file` and `local_jedomi_ws_execute`. Clients sign each request with
the function name they call (the HMAC signature covers the function name).

## Documentation

The complete documentation (configuration, roles and permissions, use of the chat, scheduled agents, Telegram and command line tools) is available at [https://docs.datacurso.com/docs/plugins/moodle-local_jedomi](https://docs.datacurso.com/docs/plugins/moodle-local_jedomi).

## Issue tracker

Report issues at [https://github.com/datacurso/moodle-local_jedomi/issues](https://github.com/datacurso/moodle-local_jedomi/issues).
