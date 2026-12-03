# Changes

## 1.1.0 (2026-12-02)

**Compatibility note:** This version is compatible only with **Moodle 4.5**.

### Added

- WhatsApp channel through the Meta WhatsApp Cloud API, with no intermediary: each institution connects its own Meta
  app, WhatsApp Business Account and number
- WhatsApp card in the Integrations tab: encrypted write-only Cloud API credentials, webhook URL, connection check,
  templates, limits, role access and a setup guide for the institution
- Signed webhook (`X-Hub-Signature-256`) with inline or background processing, an inbox whose failed messages are
  retried with a limit of attempts, and a rescue task
- Verified linking: students link their account from the profile with a one-time code and a consent text, choose
  chat and grade notifications, and use `AYUDA`, `NUEVO`, `BAJA`/`STOP`, `ALTA`/`START` and `DESVINCULAR` on WhatsApp
- Conversation with the assistant on WhatsApp with the tools of students (courses, grades, assignments), voice notes,
  photos and PDF and other documents; questions outside Moodle are declined and a person to contact is offered
- Grade notifications with the `grade_posted` template, the `reply_ready` template when the 24-hour window is closed,
  delivery statuses, opt-out error codes and a monthly message limit per student
- Staff tools on WhatsApp, off by default: read tools for teachers, managers and administrators, and optional changes
  (non-critical only, or all with the confirmation word for critical ones), with a shorter link expiry for the staff
  (7 days by default) and unlinking when the number of a member of the staff changes
- Confirmation cards with interactive **Confirm**/**Cancel** buttons, a short action reference and a 15-minute expiry;
  `SÍ`/`NO` still answers when only one action is waiting
- WhatsApp confirmation word with the reference of the card (`CONFIRMAR #XXXX`) to choose one of several critical
  actions waiting
- WhatsApp setting "Block changes of administrators and managers" (`whatsapp_require_pin`, off by default): when on,
  administrators and managers are not offered the write tools on WhatsApp and are sent to Telegram or the web chat;
  the Telegram PIN setting no longer affects WhatsApp
- WhatsApp prompt rules for the staff: call a write tool directly (the confirmation card asks for confirmation) and
  never name internal functions or tools to the user
- `action_refused` event when a change is refused (PIN needed, severity not allowed, card not delivered)
- "Delete the saved Cloud API data" button in the WhatsApp card, confirmed first: removes the phone number ID, the
  WhatsApp Business Account ID, the access token, the App Secret and the verify token and turns WhatsApp off, keeping
  the links and conversations of the users
- "Register the webhook again" button in the Telegram card: registers the current site address (after a domain or
  tunnel change) keeping the webhook secret and the messages Telegram is still holding
- "Usage per month" table in the WhatsApp card with the messages received, service replies, templates and media
  received of all users over the last 12 months
- WhatsApp data declared in the Privacy API (links, conversations and the data sent to Meta) with export and deletion,
  and pseudonymised entries in the technical log
- PHP errors in AI calls (a missing class of the provider, a type error) are logged as `AI_ERROR` with the code
  `php_error`, their class and their location, without the message content
- Each tool call of a Telegram or WhatsApp conversation is logged as `[GATELOOP] tool` with the tool name, how it
  ended (`ok`, `error`, `held`, `refused`), its machine error code and the web service or admin setting it targets,
  never its arguments, its result or the text of its error

### Changed

- Telegram and WhatsApp are collapsible cards in the Integrations tab, collapsed by default, with the name and the
  on/off state in the header; the card just saved, or with errors in its form, opens expanded
- WhatsApp is turned on and off with a switch in the header of its card, saved at once like the Telegram one, and
  still only when every Cloud API credential is saved
- "Remove the bot token" in the Telegram card is a button confirmed first instead of a checkbox saved with the form,
  and "Regenerate secret" has a help icon that explains that the messages Telegram is still holding are discarded
- The permission token secret is no longer a field of the General tab: it is generated automatically and keeps
  signing the chat permissions
- The confirmation word alone no longer runs a critical action when two or more are waiting, on Telegram and
  WhatsApp: on WhatsApp the user adds the reference of the card, on Telegram the user cancels the unwanted ones with
  their button and sends the word again
- WhatsApp templates are sent only to users who may get that message category now (channel on, active account, role
  allowed, consent accepted, link not expired), and a template not sent is logged with its reason
- A WhatsApp message whose processing fails with an error other than an unsent reply is marked failed at once instead
  of being retried, so the AI or a confirmed write never runs twice

### Fixed

- A button pressed on WhatsApp while replies were held is answered, then the held replies are delivered
- A held action is not run when its tool is no longer offered by the channel at confirmation time
- Held WhatsApp actions are kept for the same 15 minutes the confirmation allows, instead of 5
- The result of a confirmed WhatsApp action that could not be delivered is held and delivered with the next message
- A WhatsApp confirmation card that cannot arrive whole is not sent: the action is not held and the user is told
- The technical log no longer reports a confirmation result as held when the 24-hour window was closed and the
  result went to the closed window handler
- One failing user no longer stops the cleanup of expired WhatsApp links
- Tool errors are logged with their class and location only, never their message
- A right Telegram PIN with more than one action waiting runs none, as the confirmation word already did
- WhatsApp messages received before the channel was turned off wait pending until it is on again, not lost
- PHPDoc parameter types accepted by moodlecheck (native types or `T[]`, every parameter documented)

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
