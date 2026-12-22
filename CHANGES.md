# Changes

## 1.1.0 (2026-12-14)

**Compatibility note:** This version is compatible only with **Moodle 4.4**.

This version adds orientation mode in five steps: (1) the Datacurso service as an alternative to the custom
service, (2) the capabilities `usechat`, `viewcatalogue` and `viewowndata`, (3) the chat for anonymous visitors with usage
limits, (4) the `course_catalogue` tool and (5) the `faq_search` tool. See `docs/INSTALL_ORIENTATION.md` to set it up.

### Added

- New **Ratings** tab in the Jedomi settings (`/local/jedomi/admin_settings.php?tab=ratings`, site administrators): a
  Report Builder list, newest first, of the ratings that logged-in users of any role gave to the answers (date, user
  linked to the profile, rating, answer excerpt and comment), with sorting, download and filters by rating, date, user
  and comment (has a comment or contains words), and a summary (total, helpful, need improvement, % helpful) that
  follows the filters of the list. Ratings of the guest user are left out
- Hidden developer page `/local/jedomi/devsettings.php` (site administrators only, not linked anywhere) to set the
  development URLs of the Datacurso service (standard and EU region); empty means production. Changes are logged and
  plain `http://` still needs `$CFG->local_jedomi_allow_insecure_transport`
- Read-only `faq_search` tool for the orientation chat (same audience as the catalogue, capability
  `local/jedomi:viewcatalogue`): answers from the approved entries of a Moodle glossary (concept, aliases and definition
  as plain text, ranked by term matches) when the session user, a visitor included, can open the glossary, and always
  adds the support channels (entries of a glossary category named like "canal", "support" or "soporte", plus the free
  text). New General tab settings `faq_glossary_cmid` (glossary selector) and `support_channels`; the orientation
  prompt tells the model to call `faq_search` first and to give the support channels when a person is needed
- Read-only `course_catalogue` tool for the orientation chat (visitors and users with `local/jedomi:viewcatalogue`):
  searches visible courses of visible categories by interest (name, summary, category, tags), upcoming courses and
  category, and reports course and enrolment links, dates and the enrolment methods (self, manual, guest) with a
  plain-language modality; never enrols, never returns an enrolment key and no teacher or participant data. New General
  tab setting `catalogue_upcoming_days` (90)
- The chat is open to anonymous visitors (users not logged in and the guest user) while the guest role has
  `local/jedomi:usechat`: `access::is_visitor()` tells them apart, they get the role `visitor` (orientation only, a
  short system prompt with no personal data) and only the tools of `local_jedomi\local\visitor_tools::NAMES`
  (`course_catalogue`, `faq_search`, to be registered by the catalogue and FAQ phases); never own data, SQL, web services,
  agents, site settings or file reading. File and image upload, voice, speech and the server-side history stay off for
  visitors
- Usage limits for visitors in the General tab: messages per session and hour (20), per address and hour (40), all
  visitors per day (500) and maximum message length (1000); 0 turns a limit off. New caches `visitor_session`,
  `visitor_ip` and `visitor_global` (version 2026120801); the address is only kept hashed
- Capabilities `local/jedomi:usechat`, `local/jedomi:viewcatalogue` and `local/jedomi:viewowndata`: who can use the chat
  and the tools that read the own courses, grades and assignments is decided with Moodle permissions, per role and per
  course; `local_jedomi\local\access` is the single place that checks them. Students without `viewowndata` get no own
  data tools nor grade and assignment quick actions, and the student role gets an orientation-only system prompt
- Upgrade step `2026120800` turns the retired `hidden_roles` setting into prevents of `usechat` and removes it; the
  Privacy tab points to the role definitions instead of listing roles
- The "AI service" tab of the Jedomi settings (`admin_settings.php?tab=aiservice`) holds the endpoint, the API key,
  the models, the feature switches, the AI request timeout and the "Enabled" switch of Jedomi
- `local_jedomi\plugin_state` owns the enabled flag of Jedomi; changes are written to the Moodle config log
- Upgrade step `2026120400` copies the previous enabled flag into the plugin settings
- Guard tests that fail if a plugin file names the retired Datacurso provider plugin outside the upgrade code
- The Datacurso service is back as an alternative to the custom service, with its own client in `local_jedomi\datacurso`
  (no provider plugin): the "AI service" tab has a service select, the license key (stored encrypted, masked in the
  config log, never shown again) and the read-only credit balance; chat, audio, speech, image and file requests use the
  `/jedomi/v1/*` routes with the `License-Key` header, HTTPS only, and a pseudonym of the user instead of the user id
- Errors of the Datacurso service (license, site, subscription, credits, usage limit and plugin update required) have
  their own messages in English and Spanish
- Privacy provider: the Datacurso AI services and the Datacurso shop are declared as external locations
- Installation and configuration guide for orientation mode (`docs/INSTALL_ORIENTATION.md`) and dispatch tests of the
  catalogue and FAQ tools for visitors and students
- The write calls of one web chat answer (up to 25) are held as one batch with one card ("Confirm all" / "Cancel all",
  the keyword once when one is critical) and run one after the other through the new `local_jedomi_resolve_actions`,
  reporting each result; upgrade step `2026120900` adds `batchid` to `local_jedomi_pending_actions` (Telegram unchanged)
- Each tool call of a Telegram conversation is logged as `[GATELOOP] tool` with the tool name, how it ended (`ok`,
  `error`, `held`, `refused`), its machine error code and the web service or admin setting it targets, never its
  arguments, its result or the text of its error
- "Register the webhook again" button in the Telegram section of the Integrations tab (shown with a bot token saved):
  registers the current site address (after a domain or tunnel change) keeping the webhook secret and the messages
  Telegram is still holding, without saving the rest of the form. "Regenerate secret" and the new button each have a
  help icon beside them
- PHP errors in AI calls (a missing class of the service client, a type error) are logged as `AI_ERROR` with the code
  `php_error`, their class and their location, without the message content
- `safe_error::where()` gives the file, relative to the Moodle root, and the line where an exception was raised, for
  the technical log

### Changed

- Clearer Telegram strings (English and Spanish): the help and the confirmation of "Regenerate secret" say that a new
  secret is created and that the messages Telegram is still holding are discarded and never answered
- "Remove the bot token" in the Telegram section of the Integrations tab is a danger button confirmed first, with its
  own help icon, instead of a checkbox saved with the form; nothing else typed in the form is saved when it runs.
  "Regenerate secret" asks for confirmation through the same generic confirmation of the page
- Telegram offers the `course_catalogue` and `faq_search` tools to linked users, as the web chat does and with the same
  permission (`local/jedomi:viewcatalogue`); both read as the linked user and refuse any other user
- Visitors (not logged in, or the guest user) no longer see the Helpful and Improve buttons under the answers, only
  Copy: they could press them but their rating was never saved. The feedback web service keeps refusing them
- Jedomi is standalone: it requires Moodle 4.4 only and no longer depends on a Moodle AI provider plugin
- Every AI request goes to the service chosen in the "AI service" tab: the custom (OpenAI-compatible) service by default,
  or Datacurso; with the custom service PDF files are read through the document service
- The slowest queries report of the Query profiler groups the runs with a derived table, because system reports of
  Moodle 4.4 do not group rows
- The Agents link of managers who cannot configure the site is in the plugins category of the administration menu,
  because Moodle 4.4 has no AI category
- Privacy provider: the locations of the retired provider (conversations, speech and files) are no longer declared; the
  custom AI service and its document service remain declared
- The README describes the standalone build
- The General tab no longer shows the "Permission token secret" field nor its Security card: the secret is generated
  automatically and an existing one keeps being used

### Removed

- The model catalogue and the settings extension of the Datacurso provider plugin; the consumption reports of Datacurso
  are not part of this build
- Unused language strings of the retired provider in English and Spanish

### Fixed

- The welcome message greets a visitor with a neutral word ("visitor") instead of leaving "Hi, !" when it uses `{username}` or `{firstname}`
- The permission tests of the Agents and Query profiler reports use the exception class of Moodle 4.4
- The Telegram handler frees the chat when Jedomi is disabled while a tool loop is running
- A right Telegram PIN or the confirmation word with two or more actions waiting in the chat runs none of them, so an
  action the user did not choose never runs; the user is asked to cancel with its button each action not wanted and
  to send the PIN or the word again (new strings `confirm_pin_several` and `confirm_keyword_several`)
- A tool of the Telegram tool loop that fails with a PHP error (such as a `TypeError`), not only an exception, no
  longer stops the conversation: the AI gets the error as the result of the call, and the technical log keeps its
  class, the tool and where it was raised (`[GATELOOP] tool_exception`), never its message
- Grade notifications are no longer sent on Telegram for assignments of courses excluded from Jedomi; the queued task
  checks the course when it runs and completes without a retry
- The "Notify group" quick action for teachers no longer names an internal tool (`send_messages`) in the question it
  sends, and asks for the message in plain words
- The help of the role visibility setting no longer says that guests and visitors who are not logged in do not get the
  chat: they get it when the Guest role has `local/jedomi:usechat`, with orientation answers only, no attachments and
  the visitor limits
- The `.txt` export of a conversation keeps the text the user saw: no `UNTRUSTED_DATA` markers and no text extracted
  from the attached files
- The agent preview no longer shows the system prompt, shows the results of the tools in the collapsed details of each
  call and shows the answer formatted (Markdown) instead of raw text

### Security

- The SQL tool of the agents accepts only `SELECT`, like every other channel, and the query guard refuses, for every
  user including site administrators, any query that changes data or the database structure (`INSERT`, `UPDATE`,
  `DELETE`, `CREATE`, `DROP`, `SELECT INTO` and similar, also inside a CTE) and the PostgreSQL functions with side
  effects (`pg_terminate_backend`, `setval`, `set_config`, `lo_*` and similar)
- The query guard refuses, for every user including site administrators, a query that reads whole rows of a table,
  which carried the columns it refuses by name such as the password hash: `row_to_json` and the other JSON and XML
  exports of rows, tables or queries, a table alias used alone as a value and `ROW(u.*)`
- The chat of a visitor keeps only the latest 12 messages and refuses a history, questions and answers together,
  longer than 10 times the maximum length of a visitor message, so forged long answers no longer reach the AI
- An approved write of a scheduled agent that carries in its text the personal data the run read (a name, an e-mail or
  an identifier) is held for the creator instead of running without confirmation, so content the agent reads cannot make
  it send other people's data
- The answer of every channel keeps the placeholders of a web address of another site hidden behind HTML tags
  (`https://evil.example/?d=<b></b>[email_1]`), so stripping the tags after the restore no longer rebuilds the address
  with the real values
- When someone other than the owner changes the instruction, the context or the role filter of an agent, the writes the
  owner approved are cleared, so they no longer run without confirmation for an instruction the owner did not write
- The agent previews kept in the agent cache are exported and deleted with the data of the user who ran them, the export
  of the agent results includes their plan of tools, and the daily purge task removes the previews older than 7 days
- The instruction of a scheduled agent and the name of its course reach the AI anonymised with the placeholders of the
  run, in the scheduled run and in the agent preview, as the help of the anonymisation level says; the answer still gets
  the real values back
- Two confirmations of one held action at the same time, in the web chat or in Telegram, run it only once: the
  action is claimed under a lock and read again before it runs, and the second confirmation gets the not found message
- Linking a Moodle account to a new Telegram chat unlinks its previous chat, with its conversation and held actions,
  and tells that chat; forwarded messages, their captions and forwarded voice messages reach the AI as untrusted data;
  a password change also invalidates the link code the user still had
- A scheduled agent whose creator no longer has the capability to manage agents is skipped; the agent preview refuses
  a context its user cannot access and an agent they cannot manage; the list and delete agent tools need that
  capability; a course backup of the companion runs as the requesting user with the backup capability of the course;
  the synchronous task run accepts scheduled tasks only and returns a safe message for any error
- A user who is not a site administrator reads the names of users only through the course membership or the rows of
  each student (grades, submissions, attempts, completion), never through the logs or the calendar events, and in
  separate groups mode without access to all groups no longer reads the calendar events of the course
- Web service functions declared as reading that change state are held for confirmation too: those that log a view
  (a name that starts with view or has viewed, such as core_blog_view_entries or mod_lti_view_lti) and those that start
  or trigger something
- One address of the anonymous visitors may send at most three times its hourly limit per UTC day, so it cannot use
  the whole daily quota of the site, and the first time in a day the shared quota runs out the event
  visitor_quota_reached is logged, without personal data
- The technical log keeps only the length of an unreadable tool call of the Telegram bot, the type, file name and
  line of a fatal error of the webhook and the file name of a missing document; the database errors sent to the AI
  replace the quoted values with ?; database queries are refused on databases whose query time cannot be limited; the
  schema of the companion is read with the database API on every database and leaves out the sensitive tables
- A graded assignment is notified on Telegram, and its grade listed to the student, only while the student is still
  actively enrolled in the course and can see the assignment
- The web chat shows a privacy notice that every user, including visitors and site administrators, must accept before
  anything they write or attach is sent to the AI service; the server refuses the chat, the file and the speech
  requests until then, a changed notice must be accepted again, and the Privacy tab sets its switch (on by default),
  its text and the address of the data processing policy

### Upgrade notes

- Upgrade step `2026120401` forces the AI service to the custom service. Sites that used the Datacurso service, or never
  chose a service, have no AI until the custom service is configured in `admin_settings.php?tab=aiservice`
- The settings kept by the Datacurso service are left in the database and are not read any more

## 1.0.1 (2026-12-03)

### Security

- SQL guard: only site administrators run queries without the table allowlist. Users with `moodle/course:update` or the
  manager role at the site level now go through the table allowlist, the column limits and the course checks of a
  teacher, in the chat, Telegram, the agents and the companion web service

### Added

- Read-only manager report tools for administrators and managers in the chat, Telegram and the agents:
  `inactive_users`, `courses_without_teacher` and `students_at_risk`. They read course by course with Moodle APIs
  (enrolment, role and grade APIs), only in the courses where the user holds the capability of the report, never in
  excluded courses, and return at most 100 rows and 200 courses. They follow separate groups and hidden course totals,
  count teachers inherited from a category, do not flag new enrolments as inactive, and return partial results
  (`courses_failed`, `stopped_early`) when a course fails or the 20-second budget runs out. The manager quick actions
  "Inactive users", "No teacher" and "Global risk" use them instead of SQL

### Fixed

- Missing names of the `conversation`, `telegram_link_codes` and `schema_cache` cache definitions
- Teachers, managers and administrators can ask for their own courses: `my_courses` is offered to them in the chat,
  Telegram and the agents (not `my_grades` nor `my_assignments`), and each course gives the roles of the user in it and
  `is_teacher`. The instructions of every channel tell the AI to use the own data tools for questions about the current
  user and never to guess the id, username or email of the current user in SQL or web service calls

### Changed

- The web service table of the APIs tab and the conversation history of the panel use external functions
  (`local_jedomi_get_ws_table`, `local_jedomi_get_conversation`, `local_jedomi_update_conversation`) through
  `core/ajax`; `ajax/ws_table.php` and `conversation.php` were removed
- The Telegram grade notification is sent from an ad hoc task (`send_grade_notification`) queued by the
  `submission_graded` observer, so grading never waits for Telegram. A failed send is retried by the task, and a
  missing or ungraded grade is not notified

## 1.0.0 (2026-11-23)

First public release of Jedomi, an AI assistant for Moodle 4.5 that works through the Datacurso AI provider
(`aiprovider_datacurso` 1.9.0 or later) or an OpenAI-compatible service of your own.

### Web chat

- Floating chat panel on every page, aware of the page context (course, activity, page type) and of the role of the
  user (administrator, manager, teacher or student), with role-specific tools and quick actions
- Streaming answers with Markdown, a stop button, editing of the last question, copy, and ratings with an optional
  comment
- Attach up to five files per message: images, PDF, Word, PowerPoint, text and CSV files, and audio files
- Voice messages and a hands-free voice conversation (silence detection, spoken answers, interruptions)
- Actions that change data wait for the user's confirmation on a card that shows every argument; critical actions need
  a confirmation word
- Answers in the language of the user's latest message; English and Spanish included
- Accessible panel: keyboard shortcuts (Alt+Shift+J, Alt+Shift+N), focus handling, screen reader announcements, WCAG AA
  contrast, reduced motion and right-to-left support

### Tools

- Database queries with a SQL guard: administrators and managers read every non-sensitive table; teachers read only
  the data of their own courses that Moodle would show them; students read only their own courses, grades and
  assignments
- Moodle web service calls limited by an allowlist per role and by the capabilities each function declares
- Site overview, activity PDF reading, internal messages and administration operations for administrators
- Writing a small allowlist of site settings (site names, timezone, country, language, course defaults)

### Scheduled agents

- Agents that run an instruction on a schedule in a course, category, user or site context
- Approved writes run only inside the scope of the agent and within per-run caps; any other write waits for the
  creator's approval
- Retries with backoff, safe re-runs, failure notices and automatic disabling after repeated failures
- Agents tab with a Report builder report, filters and charts, and a preview with a query profiler

### Telegram

- Telegram bot linked to the Moodle account, with the same roles, tools and confirmations as the web chat
- Photos, documents and voice messages; grade and scheduled task notifications
- Optional PIN for administrators and managers, link expiry and revocation, per-chat rate limits

### Administration

- Settings in tabs: General, Course availability, Privacy, APIs, Integrations, Agents, Query profiler and
  Personalization (avatar, button position, assistant name, welcome message, site instructions)
- Choice of AI service: Datacurso service (credits) or a custom OpenAI-compatible service (OpenAI, DeepInfra, Ollama,
  vLLM...) with connection check, model suggestions, context window and optional document service
- Course inclusion or exclusion, hidden roles, per-user message limit and request timeouts
- Companion web services (`local_jedomi_companion`) signed with HMAC for external clients
- Command-line chat and end-to-end check scripts

### Security and privacy

- Personal data anonymised before it reaches the AI at three levels (Basic, Strict, Feedback only), and restored only
  in answers and tool arguments that stay on the site, never in links to other sites
- Untrusted content (tool results, files, Moodle names) is marked as data, never instructions, in every channel
- Secrets encrypted with the site key; signed chat permissions; replay protection for companion requests
- Every external service that receives user data declared in the Privacy API; export and deletion of the plugin data
- Pseudonymised technical log with size-based retention; Moodle events and config log entries for every change
- Exception details never reach the browser, Telegram or the log
