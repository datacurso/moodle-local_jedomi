# Jedomi AI

**Jedomi AI** (`local_jedomi`) adds an AI assistant to Moodle as a side panel available on every page. Administrators, managers, teachers and students ask questions in natural language and Jedomi answers with real data from the site, according to the role and permissions of each user. It can also run actions that change data after the user confirms them, read attached files, images and audio, answer from Telegram, and run scheduled AI agents that send their results to Telegram.

The AI requests go to one of two AI services, chosen by the administrator:

- **Datacurso service** (the default): through the **Datacurso AI Provider**, which supplies the license, the credits and
  the usage limits.
- **Custom service**: straight to an OpenAI-compatible endpoint of your choice (OpenAI, DeepInfra, Ollama, LM Studio,
  vLLM...), with your own API key.

### Cost and licensing

- This plugin and the Datacurso AI Provider are free to install.
- With the Datacurso service, every AI request consumes credits of a Datacurso license, which is purchased from
  Datacurso.
- With the custom service, the AI requests go to your own OpenAI-compatible service with your own API key and use no
  Datacurso credits; the costs of that service, if any, are agreed with its provider.
- Without any AI service configured, the plugin installs and its settings page can be used (roles, privacy, courses,
  web services, personalization, Telegram and agent settings), but Jedomi cannot answer: questions in the panel or in
  Telegram, file, image and voice reading and the scheduled agents all need an AI service.

This plugin is part of the **Datacurso AI Plugin Suite**.

## Pre-requisites

1. Moodle 4.5 (`MOODLE_405_STABLE`). This is the version the plugin requires and is tested with; later versions are
   not supported yet.
2. The Moodle AI provider **Datacurso AI Provider** (`aiprovider_datacurso`) 2026111900 (release 1.9.0) or later,
   installed **before** Jedomi, with whichever AI service you use: its settings page holds the Jedomi settings and its
   "Enabled" switch turns Jedomi on or off. Download it for free from
   [https://moodle.org/plugins/aiprovider_datacurso/versions](https://moodle.org/plugins/aiprovider_datacurso/versions).
3. Only with the Datacurso service: a valid license key configured in the Datacurso AI Provider settings, as documented
   at [https://docs.datacurso.com/docs/plugins/moodle-aiprovider_datacurso/getting-license-keys](https://docs.datacurso.com/docs/plugins/moodle-aiprovider_datacurso/getting-license-keys).
   With the custom service no Datacurso license is needed.
4. Only with the custom service: the address and API key of an OpenAI-compatible endpoint, and the models to use.
5. Moodle cron running, for the scheduled agents and the cleanup tasks.
6. Optional: a Telegram bot created with @BotFather and a public HTTPS address for the site, only if you want to use
   Jedomi from Telegram.

### IMPORTANT
This plugin will not install unless the **Datacurso AI Provider** plugin is installed. With the Datacurso service it
also needs a valid license of the provider to work.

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

Choose the service on the Jedomi page of the Datacurso AI Provider settings, with the "AI service" select (under
"Enabled"):

- **Datacurso service**: the chat, file and image, audio and voice models offered by Datacurso. Each request uses
  Datacurso credits and is recorded in the consumption history of the provider.
- **Custom service**: enter the base URL of the OpenAI-compatible API exactly as the provider documents it (for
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

Once verified, the custom service mirrors the Datacurso fields:

| Field | Default | Notes |
| --- | --- | --- |
| Chat model | (required) | Must support tool calling. |
| Image processing + image model | off | The model is shown, and required, only while the switch is on. |
| Documents + document service URL | off | Needs image processing; see below. |
| Audio processing + audio model | off | The model is shown, and required, only while the switch is on. |
| Voice conversation + voice model and voice | off | Needs audio processing. |
| Max tokens | 16384, or half the known context window when smaller | Kept free for the answer; must be smaller than the context window. |
| Context window (tokens) | detected | See below. |

The custom service has its own switches (`custom_files_enabled`, `custom_documents_enabled`, `custom_audio_enabled`,
`custom_voice_enabled`): the Datacurso switches belong to the Datacurso service, so switching services never turns a
feature of the other one on or off. A feature is on only while its switch is on and its model is set.

**Documents with the custom service.** With "Documents" on, PDF files (attached in the web chat, sent in Telegram, or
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
and the CLI wait for each AI answer, for both services: 10 to 600 seconds, 180 by default. Telegram and the scheduled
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

About the custom service:

- The address must use HTTPS and respects the blocked hosts and allowed ports of the site cURL security settings. Only
  a loopback or private network host may use HTTP, with "Allow HTTP for local models" on. Redirects are never followed.
  A host name is looked up once per minute, and a lookup slower than 2 seconds is not trusted (the host then counts as
  not local).
- The API key never goes back to the browser, the Jedomi log or the events, and is only sent to the saved address:
  changing the address asks for the key again. It is stored encrypted with the encryption key of the site, kept in
  dataroot, so a copy of the database alone does not reveal it.
- PDF and text files can be read with "Documents" on (see above); Word and PowerPoint files cannot.
- Its requests use no Datacurso credits and are not recorded in the consumption history of the provider.
- When a request fails, the user sees the same message as with the Datacurso service, and the technical log keeps the
  HTTP status, cURL error number or refusal reason, never the key or the answer.

## Where Jedomi works

Jedomi works at three levels, and each level is set in the Course availability section of the settings:

![Course availability and Answers inside a course](docs/images/course-availability.png)

- **Whole site**: with "All courses" (the default) the panel appears on every page of the site to logged-in users whose
  role is allowed: site home, Dashboard, profile, calendar, site administration, every course and every activity.
- **Only some courses**: "All courses except the selected ones" or "Only the selected courses" take courses out of
  Jedomi. An excluded course has no panel and gives no data to Jedomi in any channel (see
  [Course exclusion](#course-exclusion)). The pages that do not belong to a course keep the panel.
- **Inside a course and its activities**: the panel sends the course and the activity of the page, and the server checks
  them again before using them. The header shows the course ("About: <course>"). "Answers inside a course" sets how
  strictly Jedomi answers students there: only with the course content, course first, or open (see
  [Answers inside a course](#answers-inside-a-course)).

The panel never appears to guests or users who are not logged in, while a quiz attempt is in progress (attempt and
summary pages), or in pop-up, embedded and secure (exam) windows. The per-role visibility (Privacy section) hides it from
roles that are turned off, and switching Jedomi off in the Datacurso AI provider hides it everywhere.

## Web chat

![Chat panel with the course badge and the quick actions](docs/images/chat-panel.png)

- The header shows where the user is ("About: <course>", with the full name in a tooltip), an options menu with "New
  conversation" (asks for confirmation only when the conversation has messages) and "Download conversation" (a plain
  text file with the date, the site, the course and the time of every message), each with its icon, the half and full
  width buttons and a close button that looks the same in every theme.

  ![Conversation options menu](docs/images/chat-options-menu.png)
- The quick actions take at most two rows, with no sideways scroll. When they do not fit, the last ones are hidden
  behind a "+N more" button, which shows them all and then becomes "Show less". The rows adapt when the panel changes
  width. The quick actions can be hidden and shown; the choice is kept for the user.
- The microphone, the voice message bar and the audio attach option appear only while audio processing is on for the
  AI service in use ("Audio processing" with the Datacurso service, or the audio switch and model of the custom
  service). The voice conversation button also needs "Voice conversation" on. With audio off the message field shows
  only the attach and send buttons, so two sites can show a different message field with the same version of Jedomi.
- Each answer can be rated as helpful or as needing improvement, with an optional comment; the ratings are listed in
  the Feedback tab.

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

The secrets of Jedomi are stored encrypted with the encryption key of the site, kept in dataroot: the bot token, the
API key of the custom AI service, the webhook secret, the secret that signs the chat permission tokens and the HMAC
secret of the companion web service. The permission token secret is never shown in the General
tab: leave the field empty to keep it, or type a new one to replace it.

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
  Relinking the chat, or a revocation, removes the PIN.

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
generic message with a reference that finds the entry.

The size at which the file rotates can be changed with the plugin setting `logmaxbytes` (in bytes), for example in
`config.php`: `$CFG->forced_plugin_settings['local_jedomi']['logmaxbytes'] = 10485760;`. The older
`$CFG->local_jedomi_logmaxbytes` is still read when that setting is not set.

Changes of the course, privacy and Telegram role settings, and settings written by the companion web service
(`local_jedomi_set_site_config`), also appear in the "Config changes" report of Moodle. The companion web service writes only
an allowlist of presentation and course default settings (site names, default timezone, country, city, language and
first day of the week, defaults of new courses), each checked against its type of value; any other setting, including
every setting of an AI provider of Moodle (`aiprovider_*`) and of Jedomi itself, is refused with the list of the settings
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
the queries of the agents; the tab shows the indicators and, with the "View" selector, either the queries grouped by
text ("Queries", the default) or the log of the "Recent queries" (`admin_settings.php?tab=profiler&view=recent`); its slow query threshold and the days its records are kept are set in the General tab, and
the scheduled task "Purge old query profiler records" removes the old records once a day. The row limit of the web chat
is set in the General tab too ("Maximum rows per query (web chat)", `sql_row_limit_web`); the other channels keep their
fixed limits.

### Tables the AI may query

The Tables tab of the settings lists the database tables of the site (without the prefix) with their component (`moodle`
for core, the plugin for the tables its `db/install.xml` defines, `unknown` for the ones no install file defines) and whether
the AI may query each one. The list is a Moodle report: it has filters (component, name, allowed), sorting and paging, and a
checkbox per row. "Allow selected" and "Block selected" apply to the ticked rows, and "Allow all" and "Block all" apply to
every table of the component chosen next to them (allowing a whole component asks for a confirmation). A blocked
table is not found when the AI searches the schema, is not described, is not part of the schema the companion service
downloads, and any query that names it is refused. The choice is kept in the `blocked_tables` and `allowed_tables` settings.

Until the tab is first saved every table is allowed except the ones of Heatmap, which start blocked because Heatmap works
only with groups of at least 5 people and its data reaches the AI only through its own tools. A Heatmap table created after
the tab was saved (for example by a later version of the plugin) is blocked too until an administrator allows it; any other
new table is allowed.

### Admin tables

The lists of the settings are Moodle system reports (Report Builder), so they share the same filters, sorting, paging and
row selection: the agents (Agents tab), the profiled queries (Query profiler tab), the web service functions of a role
(APIs tab), the database tables (Tables tab) and the rated answers (Feedback tab). Every filter of these lists is in the
"Filters" menu of the report, with no filter forms above the table. In the APIs tab the role is chosen with the "Role"
filter of that menu (a link with `role=<role>` opens the list of that role); the report shows each function with its description, component, type (read or write) and whether the role may call it, filters
by component, type, name and enabled state, and "Enable selected" and "Disable selected" act on the ticked rows (enabling a
selection that has functions that change data first shows them and asks for a confirmation), next to "Enable all" and
"Disable all" for a whole component. The enabled state and the type come from lists, not from table columns, so they are
turned into SQL `IN` lists of function names; the list of database tables is not a database table either, so the report
reads one constant row per table through a `UNION ALL`, which MySQL, MariaDB and PostgreSQL accept. The selection acts on the
rows of the page shown.

![Drop-down menu of the settings sections](docs/images/settings-menu.png)

The sections of the settings are chosen from the drop-down menu at the top of the page. On screens narrower than
1400 px the cards use less space; the Agents and Query profiler tabs keep their summary above the table, and the
Feedback tab shows its figures after the table.

The Feedback tab (site configuration permission) lists every answer users rated as helpful or as needing improvement,
with the user, the date, the rating, the optional comment and the rated answer, plus the totals of the filtered rows.

The details of an agent are the one exception: they are a sheet of one record (its name, creator, status, schedule, context,
figures, a chart of its runs, instruction, last result and approved writes) opened in a panel on the right, not a list of
rows, so Report Builder, which lists rows, does not apply to it.

An agent is created ("Create agent" above the agents report) and edited ("Edit" in its row or in its details) in the same
panel on the right: 560 px wide, from the top to the bottom of the screen, with "Save changes", "Preview" and "Cancel"
always visible at the bottom. It closes with the X, Cancel or Escape, and saving reloads the report in place, keeping its
filters and page.

![Agent panel with its buttons always visible](docs/images/agent-panel.png)

The "Agents by role" chart of the summary lists each role with its number of agents ("Manager: 2") in its legend.

Row locking clauses (`FOR UPDATE`, `FOR SHARE`, `LOCK IN SHARE MODE`, `NOWAIT`, `SKIP LOCKED`) are rejected for every
user, site administrators included. A user who does not manage every course writes a single `SELECT` with `FROM`,
`[LEFT] JOIN ... ON`, `WHERE` conditions joined by `AND`, `GROUP BY`, `HAVING`, `ORDER BY` and `LIMIT`, and only the
functions `COUNT`, `SUM`, `AVG`, `MIN`, `MAX`, `ROUND` and `COALESCE`; the course filter must be in `WHERE` or in a join,
never only in `HAVING`.

A course backup asked to the AI by an administrator can only be copied to an existing folder inside dataroot (given
relative to dataroot or absolute); any other folder, `..` or a symbolic link leading out of dataroot is refused.

## Course exclusion

The Course availability tab sets which courses are in Jedomi: "All courses", "All courses except the selected ones",
or "Only the selected courses" (every course that is not selected counts as excluded; this mode needs at least one
course).
An excluded course is outside Jedomi, not only without the panel:

- **Role outside a course** (site home, dashboard, Telegram, scheduled agents, companion web service): computed
  ignoring excluded courses. A teacher whose taught courses are all excluded is a student there.
- **Web chat**: the panel is not shown in an excluded course, and the server refuses any request whose signed course is
  excluded (`course_unavailable`) in `chatproxy.php`, `conversation.php`, `extract_file.php` and `read_file.php`, not
  only in the page.
- **Teacher tools**: the course lists signed for the chat and Telegram, the courses named to the AI in Telegram, the
  own data tools (`my_courses`, `my_grades`, `my_assignments`) and `document_read` leave excluded courses out.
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
- **Teacher SQL**: a user who does not manage every course can only read courses they manage that are in Jedomi; a query
  that names an excluded course is rejected (`sql_course_rejected`).
- **Agents**: an agent cannot be saved, nor previewed, in a context of an excluded course. An existing agent whose
  context is in an excluded course does not run: it stays enabled, its last error says why and it runs again at its
  next hour once the course is back in Jedomi. An agent of a user whose role drops runs with the lower role.
- **Site administrators and users who manage every course**: excluded courses are also left out of their course-level
  tools (web service calls naming a course, `document_read`, agents). Their SQL is site-wide, with no course allowlist,
  and is not limited by the course exclusion.

## Answers inside a course

The level sets how strictly Jedomi answers students inside a course; teachers and managers are not limited:

- **Course only**: answers only with the content of the course; if the question is not in the course, it says so.
- **Course first** (the default): uses the course first; when it answers from general knowledge, it says so with a
  notice.
- **Open**: answers with general knowledge, without notices.

The site default is set in the Course availability tab. Each course can set its own level in the "Jedomi" link of its
"More" menu, shown to users who can update the course settings (`moodle/course:update`). The level is applied in the
code, not only in the instructions to the AI: it sets the temperature of the request and replaces or marks the answers
that do not come from the course.

## Web chat usage limits

These limits are applied in Moodle, so they hold with the Datacurso AI service and with the custom AI service alike:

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
- **Request size**: `chatproxy.php` refuses a request body above 8 MB before decoding it. The text of attached files
  travels inside the conversation history, so the cap leaves room for two messages with five files at the 200,000
  character cap each.
- **Attachment size**: files attached in the chat (`extract_file.php`, `read_file.php`) and files read for Telegram are
  refused above 20 MB before they are read or sent; the panel refuses them before uploading. The custom AI service keeps
  its smaller caps for images (10 MB) and text files (2 MB). PHP's `upload_max_filesize` and `post_max_size` must allow
  the size you want to accept.

## Request limit of the Datacurso AI provider

With the Datacurso AI service, the requests of each user are counted by the AI service itself, in a single counter
per site, user and plugin, so the count holds whatever the number of Moodle servers or simultaneous requests. The limit
is **on by default: 100 questions per user per day** for Jedomi, so a site that configures nothing is protected and
nothing fails. The administrator can change the value or turn it off on purpose in the settings of the Datacurso AI
provider (Site administration > AI > AI providers); the provider sends that configuration to the service signed, and
each request also travels signed, so the service only accepts requests that come from the Moodle site. It does not
apply to the custom AI service.

- **One question counts one**, not each round. A question with tools makes several calls to the AI service (one after
  each tool result); the first one is counted and the following ones are sent marked as follow-ups of the same question,
  which the service honours only while that question is still open. The mark comes from the loop of Jedomi (never from
  the browser), in the web chat, Telegram, the agent preview and the scheduled agents.
- Audio transcription, speech, and file reading calls are not counted.
- A refused question shows, in the chat and in Telegram, "You have reached the AI usage limit for now. You can try again
  after <date and time>." and the AI model is not called. It is never dropped silently.
- A scheduled agent refused by the limit is not a failure: it keeps its failure count (so it is never disabled by the
  limit), waits for the time the limit reopens, and shows the message as its last error.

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
