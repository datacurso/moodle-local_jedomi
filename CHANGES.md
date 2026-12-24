# Changes

## Unreleased


## 1.0.2 (2026-12-18)

Request limit v2, privacy fixes and clearer messages when the AI usage limit is reached. The AI provider now words the refusals in plain language and tells the moment to try again as "today at 9:03 PM", "tomorrow at 8:00 AM" or "on Monday 21 December at 8:00 AM", in the time zone and language of the user, without the year.

The usage limit message uses the provider helper for the moment to try again, in the language of the user or of the Telegram chat (requires the provider 2026121800). It no longer says "after 18 December" without the article.

- Changed: the refusals of the request limit that the provider words for the user and Jedomi did not list (license over its site limit, request counter unavailable, signature not accepted) show the provider's message, in the language of the user, instead of the generic error; they are reported as `license` and `unavailable` and never as a usage limit (`error_message_test`)
- Changed: a question refused because the user already has one running (`error_request_in_progress` of the provider) shows the
  provider's message, in the language of the user, instead of the generic error, and the end to end check reports it as a
  usage limit failure
- Changed: the request limit is counted by the Datacurso services, not by the provider in Moodle: the test of that counter is
  removed. The rounds of a question after the first one are marked as follow-ups of the first call
  (`X-Follow-Up-Of`) through the provider, so the services count one question
- Changed: the request limit of the Datacurso AI provider counts one question, not each round: the first call of a question is
  counted and the following rounds (after a tool result) are marked as follow-ups in the web chat, Telegram, the agent
  preview and the scheduled agents. The provider enables the limit by default (100 questions per user per day for
  Jedomi, documented in the README)
- Changed: a question refused by the limit shows the time to try again in the web chat and Telegram. A scheduled agent refused by
  it waits for that time instead of counting a failure, so the limit never disables an agent
- Changed: the visible name of the plugin is only "Jedomi AI" in English and Spanish ("Jedomi AI Sidebar" and "Panel lateral de IA Jedomi" before)
- Fixed: the legend of the "Agents by role" chart showed "undefined: undefined" instead of each role with its number of agents
- Changed: the README explains where Jedomi works (whole site, only some courses, inside a course and its activities) and shows annotated screenshots of the chat panel, the options menu, the settings menu, the course availability section and the agent panel
- Changed: the quick actions of the web chat take at most two rows instead of one row that scrolled sideways. The actions that do not fit are hidden behind a "+N more" button that shows them all and becomes "Show less"; the rows adapt when the panel changes width
- Changed: "New conversation" and "Download conversation" in the options menu of the web chat show a plus and a download icon
- Changed: the agent panel of the Agents tab goes from the top to the bottom of the screen, with a thin grey border and no blue frame, and its "Preview" button is grey like "Cancel". The Agents and Query profiler tabs keep their summary above the table on small screens
- Changed: the sections of the settings are chosen again from the drop-down menu at the top of the page
- Changed: the summary of the Agents tab shows four figures (agents, active, disabled and executions in 30 days) and three charts, each in its own box with a title, drawn with Moodle's Chart.js library with 13 px text and a tooltip: agents by role (a doughnut with its legend on the right showing "Role: N"), agents by status (horizontal bars, active in green and disabled in grey) and executions per day of the last 30 days (full width, with readable dates). The summary keeps following the filters of the agents table. Removes the hand-drawn canvas code
- Changed: the name of an agent in the agents table, and "View details" in its menu, open a panel on the right instead of a text-only window. The panel shows the name, status, context and schedule, four figures (executions in 30 days, executions with error, last and next run), a chart of its executions per day that separates the successful runs from the failed ones, its last result, its instruction and the writes it may run. Its footer has "Edit" (opens the form in the same panel), "Run now" and "Close". The split comes from the `agent_run` events of the standard log; when the site does not keep it, the chart shows only the last run and a note says so. `ajax/agent_stats.php` answers the figures of one agent with the `agentid` parameter (same capability and session key as before)
- Changed: the Agents tab creates and edits an agent in a panel on the right of the page (560 px) instead of a form at the bottom, so the page no longer jumps. A "Create agent" button above the agents report and "Edit" in each row open the same form; the footer of the panel is always visible with "Save changes", "Preview" and "Cancel", and the panel closes with the X, Cancel or Escape and gives the focus back to the button that opened it. Saving closes the panel and reloads the report in place, keeping its filters and page. The preview, the fields and their messages work as before. The "Delete agents" card stays at the end of the tab
- Added: course adherence level (course only, course first, open) for students. The site default is set in the Course availability tab (default: course first) and each course can set its own from a "Jedomi" link in the "More" menu of the course, for users who can edit the course (`moodle/course:update`); the choice is saved in the plugin configuration, with no schema change. The web chat enforces it in code: the temperature of the AI call (0.2, 0.4, 0.7), a mark the AI writes when the answer is not from the course (removed before the user sees it), the standard "not in this course" message in "Course only", and a notice in "Course first" when the answer is not from the course or no course material was consulted. Teachers, managers and pages outside a course are not limited
- Added: the Feedback tab of the settings lists the answers users rated as helpful or as needing improvement, with Moodle's Report Builder: date, user, rating, the rated answer (shortened) and the comment, with filters by date, rating and user, sorting, paging and the standard download formats. Four figures on top (rated answers, helpful, to improve with its percentage, and with comment) follow the filters of the report. It needs the same permission as the other tabs. There is no filter by course because the ratings table keeps no course. Removes the unused `feedback_url` of the sidebar configuration, which pointed to a file that does not exist
- Changed: the Telegram card of the Integrations tab is collapsible, like the cards of the other settings sections: its header shows the icon, the name, an On/Off badge and the switch, and the body is collapsed unless the settings were just saved or the form came back with errors. The switch still saves at once, updates the badge and opens the settings when it is turned on
- Changed: the badge at the top of the chat says what Jedomi answers about and with which level: "About: <course short name> · <level>" inside a course (for example "About: l2_curso · Course only"), and "About: <page>" elsewhere. The level shows only to the users it limits (students); teachers and managers see the course only. The full text appears as a tooltip on mouse hover and when the badge gets the keyboard focus (it is focusable and the tooltip is linked to it). The badge is 210 px wide at most; the width, position and layer of the panel do not change
- Added: course adherence level (course only, course first, open) for students. The site default is set in the Course availability tab (default: course first) and each course can set its own from a "Jedomi" link in the "More" menu of the course, for users who can edit the course (`moodle/course:update`); the choice is saved in the plugin configuration, with no schema change. The web chat enforces it in code: the temperature of the AI call (0.2, 0.4, 0.7), a mark the AI writes when the answer is not from the course (removed before the user sees it), the standard "not in this course" message in "Course only", and a notice in "Course first" when the answer is not from the course or no course material was consulted. Teachers, managers and pages outside a course are not limited
- Changed: the APIs and Tables tabs list their rows with Moodle's Report Builder (system reports), like the Agents and Query profiler tabs. The APIs report shows each web service function with its description, component, type and whether the chosen role may call it, with filters (component, type, name, enabled), sorting and paging; the role stays chosen with the buttons above it. The Tables report lists the database tables with filters (component, name, allowed), sorting and paging. Each row has a checkbox: "Enable selected" and "Disable selected" (APIs) and "Allow selected" and "Block selected" (Tables) act on the ticked rows, and enabling a selection that has functions that change data shows them and asks for a confirmation before anything changes. "Enable all", "Disable all", "Allow all" and "Block all" stay, with a component chosen next to them and the same confirmations. The details of an agent stay a card in a modal: it is a single record, not a list. Removes `ajax/ws_table.php`, `ajax/table_list.php`, the `local_jedomi/admin/apis` and `local_jedomi/admin/tables` modules and their templates, and `admin_settings_service::get_ws_table()`, `table_settings_service::get_table()` and `table_settings_service::save()`
- Changed: the Query profiler tab shows one report at a time. A selector under the indicators switches between "Queries" (grouped by text, the default) and "Recent queries" (the log); the choice is the `view` parameter of the page (`view=grouped` or `view=recent`, any other value shows the grouped queries), so the paging, sorting and filters of the report keep working and the view survives a reload. Only the report of the chosen view is built, and the indicators stay at the top in both views
- Added: the Tables tab of the settings lists the database tables of the site with their component (core, plugin or unknown) and lets the administrator choose which ones the AI may find, describe and query, with a filter by component, a name search, pagination, a checkbox per table, "Allow all" and "Block all" for the filtered component (allowing a whole component asks for a confirmation) and the same capability as the APIs tab. A blocked table is refused everywhere the fixed list of hidden tables was: the schema search, the description of a table, the schema the companion service downloads and any SQL that names it. Until the tab is saved the tables of Heatmap stay blocked (it works only with groups of at least 5 people) and every other table is allowed; a Heatmap table that appears later stays blocked unless it was allowed. Replaces `\local_jedomi\schema\hidden_tables` with `\local_jedomi\schema\table_access`
- Changed: a plugin is used through its web services only, enabled per role in the APIs tab. A web service result over 100 KB is replaced by a `tool_result_too_large` error, like the plugin tools. The `tool_registry` hook stays as a generic integration point for other plugins
- Added: the APIs tab has "Enable all" and "Disable all" for the component chosen in the component filter and the role shown. Enabling first shows a confirmation that lists the functions of that component that change data and will be enabled too; a role without a saved list starts from the full list, as when saving one page. Both actions check the session key and the site configuration capability
- Verified: `ws_execute` through Telegram runs as the Moodle user linked to the chat, so a linked user without the capability a function declares is refused
- Add `\local_jedomi\public_api::chat_available(int $userid, \context $context)`: other plugins ask whether the Jedomi chat is offered to a user in a context (active user who is not a guest, Jedomi enabled in the Datacurso AI provider, the course available to Jedomi and a role not hidden from it) before they show something that opens it
- Add the AMD module `local_jedomi/api` for other plugins: `isAvailable()` tells whether the panel is on the page, and `openWithSuggestion(prompt)` (or `{prompt, source}`) opens the panel with the text written in the message field, as plain text the user can change and send. It is never sent on its own; a suggestion is cut to 4000 characters and waits up to 15 seconds for a panel that is still loading
- Add the hook `\local_jedomi\hook\tool_registry`: other plugins give Jedomi their own tools from their `db/hooks.php`. The web chat dispatches it with the user, the signed course (or the system) and the channel, offers a tool only when its plugin's `is_available($userid, $context)` answers true, runs it as the session user, logs it as a Jedomi tool and anonymises its result like any other. A tool without `is_available()`, with a malformed name, with the name of a Jedomi tool or of an earlier plugin tool, or whose definition names another tool is ignored; a failing tool answers a controlled error, and a result over 100 KB is replaced by a `tool_result_too_large` error. A tool declares with `is_read_only()` whether it only reads: a tool that changes something, or does not declare it, waits for the user's confirmation card (severity high) and runs only when confirmed, as the user and only if its plugin still offers it in the context it was held in. Telegram and the scheduled agents do not offer plugin tools yet
- Fixed: the instructions of the web chat, Telegram and the scheduled agents carry the date of today (`- Today: 2026-11-18 (Wednesday), time zone America/Bogota`), taken from the server clock in the time zone of the user and never from the request, with a rule to read relative dates ("last month", "since ...") against it. Before, the AI did not know the date and compared periods of earlier years when asked about "last month"
- Added: data still being prepared is asked again. A read-only plugin tool, or a web service function run with `ws_execute`, that answers a JSON object with `"meta": {"pending": true}` at its top level (the contract of the `tool_registry` hook) is run again with the same arguments after 10 seconds, at most 3 runs within 25 seconds and 30 seconds of waiting in all for one turn (`\local_jedomi\local\plugin_tool_retry`), and the AI gets the last answer. A tool or function that changes data, an answer with `error`, a failing tool or any other shape (a text, `"pending": "true"`, `pending` outside `meta`) is never run again. If the data is still being prepared after the last run, the instructions tell the AI to say that it will be ready in about a minute, never that there is no data. Each new run is logged (`PLUGIN_TOOL_PENDING_RETRY`)
- Security (JEDOMI-PR33-SEC-001): an error of a plugin tool reaches the AI through `safe_error::for_model()`, like the Jedomi tools, so a failing database query of another plugin no longer sends its SQL and parameters to the AI when developer debugging is shown
- Security: the chat opened from an anonymous report page is bound on the server. A page of another plugin declares itself with `\local_jedomi\public_api::mark_anonymous_report($component, $functions = [])`; the footer then gives the panel a token signed for the user, the session and that component (`reportsig`, `reportcomponent`), and the permissions asked with it carry a signed `source` mark (`report:<component>`), so the restriction cannot be dropped by omitting or editing the page address. In report mode the tools are an allow-list (the web service tools), and `ws_execute` runs only the safe functions that give no data of users plus the functions the page listed (`$functions`, signed with the permissions and the token, and kept only when they belong to the component and are read functions); with no list only the safe ones run, and administration or plugin tools are neither offered nor run
- Fixed: the figures of an answer in the web chat come from a tool answer of the same question. Once a data tool (a web service run with `ws_execute`, or a plugin tool) has answered, a percentage, a count of students or an hour that no tool gave in that question is asked again once with the tool, and a second answer with it is replaced by a message; when every data answer says there was no activity, figures are asked again without them. The instructions say how to read `meta.nodata`, `meta.message` and the notice `invalidgroup` and to call the tool again for every group, period or metric. No rule names a plugin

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
