# Jedomi AI Sidebar

**Jedomi AI Sidebar** (`local_jedomi`) adds an AI assistant to Moodle as a side panel available on every page. Administrators, managers, teachers and students ask questions in natural language and Jedomi answers with real data from the site, according to the role and permissions of each user. It can also run actions that change data after the user confirms them, read attached files, images and audio, answer from Telegram and WhatsApp, and run scheduled AI agents that send their results to Telegram.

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

The Telegram card has three buttons, each with its own help icon, that act at once without saving the rest of the form:

- **Regenerate secret**: creates a new secret and registers the webhook with the current address of the site. Telegram
  discards the messages it was still holding, so they are never answered. Asks for confirmation.
- **Register the webhook again** (shown with a bot token saved): registers the current address of the site again,
  keeping the secret and the messages Telegram is still holding. Use it after the address of the site or of the tunnel
  changes.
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
  Relinking the chat, or a revocation, removes the PIN.
- **Confirmation word**: the word confirms a critical action only when it is the only one waiting in the chat. With
  two or more waiting, it runs none of them: the user cancels with its button each action not wanted and sends the
  word again.

## WhatsApp

Students can chat with Jedomi on WhatsApp and receive their grade notifications there. Jedomi talks directly to the
Meta WhatsApp Cloud API, with no intermediary: each institution owns its Meta app, its WhatsApp Business Account
(WABA), its number and its tokens, and pays Meta for the messages delivered. Jedomi only connects them to Moodle.

### Requirements

- A Meta business portfolio of the institution, with the business verification started (it can take several days).
- A Meta app with the WhatsApp use case, linked to that portfolio, and a WhatsApp Business Account with its own
  number (not in use in the WhatsApp app), an approved display name and a payment method.
- A system user with a permanent token that has the `whatsapp_business_messaging` and `whatsapp_business_management`
  permissions, and the App Secret of the app.
- A Moodle site reachable over HTTPS with a valid certificate.

### Settings

Site administration > Plugins > Local plugins > Jedomi AI Sidebar > Integrations > WhatsApp. Telegram and WhatsApp are
collapsible cards, collapsed by default, with the on/off state in their header; select the header to show the
settings. The card just saved, or with errors in its form, opens expanded.

- **Credentials**: phone number ID, WhatsApp Business Account ID, access token, App Secret and a verify token you
  choose. They are stored encrypted with the encryption key of the site. The access token, the App Secret and the verify
  token are never shown again: leave the field empty to keep the saved value.
- **Delete the saved Cloud API data**: a button shown once any of those five values is saved. After a confirmation, it
  deletes the two IDs and the three secrets (also a secret that can no longer be decrypted) and turns WhatsApp off,
  without saving the rest of the form; the links and conversations of the users are kept. The deletion is written to
  the technical log without any value.
- **Graph API version** (default `v25.0`) and **processing mode**: immediately, after answering Meta (default), or in a
  background task for sites whose proxies hold the early answer back.
- **Enable WhatsApp integration**: the switch in the header of the card, saved at once like the Telegram one. It stays
  off, with a warning, until every credential is saved.
- **Webhook URL**: `https://<site>/local/jedomi/whatsapp_webhook.php`, shown read-only with a copy button.
- **Check connection**: reads the number from Meta with the saved settings and shows its verified name, or only the
  HTTP status and the Meta error code when it fails (never the text Meta answered).
- **Institution**: the WhatsApp number shown to students (E.164, such as `+57 300 123 4567`) and the contact of a
  person (email address, phone or office, up to 200 characters) that Jedomi offers when a student needs one.
- **Templates**: the names of the approved templates and their language code (default: the site language).
- **Limits and costs**: messages per minute, block time, conversation turns, AI response timeout, monthly message limit
  per student and opt-out error codes.
- **Staff**: tools for teachers, managers and administrators, off by default. **Staff tools on WhatsApp** offers the
  read tools of Telegram (database queries, site overview, web service and admin setting search, agent list, and the
  manager reports `inactive_users`, `courses_without_teacher` and `students_at_risk` for administrators and managers)
  with their usual role and permission checks. `my_courses` (the courses of the user, with their role in each one) is
  offered to teachers, managers and administrators whether the staff tools are on or off. **Staff changes on WhatsApp**: none (default, read only), non-critical (web
  service functions allowed for the role, admin settings and agents) or all (critical changes too, with the
  confirmation word). **Days a staff link can go unused**: 1 to 30, default 7 (students: 30). Turning the staff tools
  on sends data of other users (names, grades, query results) to Meta in the answers and confirmation cards.
- **Access by role**: the roles whose users can use Jedomi on WhatsApp. Site administrators always have access.
- **Usage per month** (below the form): the WhatsApp messages of all users in each of the last 12 months, newest
  first: messages received, service replies, templates and media received. No user is named. Meta bills the
  templates and the conversations, so check the cost in the billing of the WhatsApp Business Account.

### Institution setup

Do these steps once, in this order. The Jedomi step goes before the webhook, because Meta checks the verify token as
soon as the webhook is saved.

1. Create the business portfolio at business.facebook.com with the Facebook account of the administrator, and start
   the business verification (Business settings > Security center > Business verification).
2. Create the app at developers.facebook.com (My Apps > Create App) with the WhatsApp use case, linked to the
   portfolio. This creates the WhatsApp Business Account of the institution.
3. Register the number of the institution (Use cases > Customize (WhatsApp) > API Setup > Add phone number), verify it by SMS or call and
   request the display name.
4. Add a payment method to the WhatsApp Business Account (WhatsApp Manager > Settings > Payment methods).
5. Create a system user (Business settings > Users > System users) and give it full control of three assets, each
   under Business settings > Accounts > the asset > Assign people:
   - **Apps**: the Meta app. Without it, the token wizard shows no permissions.
   - **Messaging accounts**: the WhatsApp Business Account (WABA) that owns the number (for the test number, *Test
     WhatsApp Business Account*). Without it, every send fails with `code=10 (#10) Viewer cannot access the provided
     Paid Message Account`. **Check connection** can still pass, because it only reads the number.
   - **WhatsApp accounts**: the phone number.

   Only a business portfolio admin can assign people, so request the three assignments at once, and check that the
   system user is listed in the People tab of each asset. Then generate a permanent token (expiration Never) with
   `whatsapp_business_messaging` and `whatsapp_business_management`. Assets assigned later apply to the same token;
   generate a new one only if its permissions change or it is revoked. Copy the App Secret from App settings > Basic >
   App secret (Show).
6. In Jedomi AI Sidebar > Integrations > WhatsApp, enter the phone number ID, the WhatsApp Business Account ID, the token, the App
   Secret and a verify token you choose, save, and select **Check connection**.
7. In the app, go to Use cases > Customize (WhatsApp) > Configuration > Webhook: paste the webhook URL shown by Jedomi as the Callback URL,
   enter the same verify token and select Verify and save. Then, under Webhook fields, subscribe to `messages`.
8. In WhatsApp Manager, create the utility templates below and wait for their approval. Enter their names, if you
   changed them, and their language in Jedomi.
9. Enter the contact of a person, the roles allowed and the limits, enable the integration and save.

### Confirmations and staff links

A change asked for on WhatsApp is held until the user answers its card, which shows the data of the change, a short
reference (such as `Action #3FA2`) and that it expires in 15 minutes. A non-critical change has the **Confirm** and
**Cancel** buttons, and `SÍ`/`NO` also work while it is the only change waiting; a critical change has only **Cancel**
and runs when the user types the confirmation word (the Confirm label in capitals in the language of the user:
`CONFIRMAR` in Spanish, `CONFIRM` in English). With two or more critical changes waiting, the word alone runs none of
them and asks for the reference of the card: `CONFIRMAR #3FA2` (the `#` is optional) runs only that change, and a
reference no waiting change has runs nothing. With two or more changes waiting, `SÍ`/`NO` answers none of them and the
user is asked to use the buttons. A card is sent only while the 24-hour window is open: otherwise nothing is held and
the user asks again. When the number or WhatsApp identity of a member of the staff
changes, the link is removed and must be created again from the profile; a student's link moves to the new identity.

WhatsApp cannot hold a PIN safely (a message cannot be deleted and stays in the history of Meta), so it has its own
setting, **Block changes of administrators and managers** (staff section, off by default); the Telegram PIN setting does not
affect WhatsApp. When it is on, administrators and managers are not offered the write tools on WhatsApp and the AI
tells them to make changes on Telegram or in the Jedomi web chat; a write called anyway is still refused. When it is
off, their changes are protected by the verified link, the staff link expiry (7 days by default), the unlinking when
their number changes, the confirmation card and the `CONFIRMAR` word for critical actions. With the staff tools on,
the AI calls a write tool directly instead of asking for confirmation in its own words (the card does that), and never
names internal functions or tools to the user.

Students then link their account from their profile (Jedomi on WhatsApp): they accept the consent text, choose the
messages they want (chat and grade notifications) and send the one-time code (valid for 10 minutes) from their own
WhatsApp account: the link of the profile opens WhatsApp with `JEDOMI <code>`. On WhatsApp, `AYUDA`/`HELP` lists the
commands, `NUEVO`/`NEW` starts a new conversation, `BAJA`/`STOP` stops the messages, `ALTA`/`START` restarts them and
`DESVINCULAR`/`UNLINK` removes the link and its data (the link can also be removed from the profile). Commands are
read in any case, with or without a leading `/`.

### Voice notes, photos and documents

A voice note or an audio file is transcribed and answered; it needs audio processing on in the AI service settings,
otherwise the student is asked for text. Photos (JPG, PNG, WEBP) are read by the vision model, and documents (PDF,
Word and PowerPoint) are read like the files of the web chat, with their caption as the question. Each file is
downloaded from Meta in two steps with the access token, up to 16 MB, under the same type and size rules as the other
channels, and the temporary file is removed after it is read. A type Jedomi cannot read is refused before it is
downloaded; a video or a sticker gets a request for text. WhatsApp sends one file per message, so several photos sent
together are answered one by one. Jedomi always answers in text on WhatsApp: it does not send spoken answers.

### Templates to approve in Meta

Both templates use the utility category and the language set in Jedomi. The variables must be exactly these:

| Template | Variables of the body | Sent when |
|---|---|---|
| `grade_posted` | `{{1}}` course, `{{2}}` activity, `{{3}}` grade | A grade is posted and the student accepted grade notifications |
| `reply_ready` | none | An answer is ready while the 24-hour window of the student is closed |

### Local development with the Meta test number

1. Create a test app with the WhatsApp use case. Meta assigns a test number (free messages for 90 days, according to
   its console) and the pre-approved `hello_world` template.
2. Add up to five recipient numbers in Use cases > Customize (WhatsApp) > API Setup and confirm each one with the code Meta sends. Sending to
   any other number fails with error 131030.
3. Copy the temporary access token (it expires within a few hours; use it only for a quick test, then create the permanent system-user token) and the App Secret.
4. Open an HTTPS tunnel (for example a Cloudflare tunnel) to the local Moodle and set it as `wwwroot`.
5. Enter the settings in Jedomi AI Sidebar > Integrations > WhatsApp, then configure the webhook in the app with the tunnel URL and
   the verify token, and subscribe to `messages`.
6. Send `hello_world` to your phone from API Setup to open the conversation, then write to the test number.

There is no sandbox: the test number is the development environment. The tunnel URL changes on every start, so
update the webhook in the app each time.

### Limits

- **Tools**: students get the tools of students (their courses, grades and assignments). Teachers, managers and
  administrators get the staff tools only when they are turned on (see Settings).
- **Messages per minute**: a student over the limit is blocked for the block time set in the limits section.
- **24-hour window**: Meta allows free-form messages only within 24 hours of the last message of the student. A reply
  that finds the window closed is held, and the `reply_ready` template tells the student to write any message to see
  it. Outside the window only approved templates are sent.
- **Monthly limit**: messages Jedomi sends to each student per month (answers, notices and templates); 0 means no
  limit. At the limit the student gets a single notice (sent while the 24-hour window is open) and Jedomi stops
  answering until the next month. The answers to `AYUDA`, `BAJA`, `ALTA` and `DESVINCULAR` are not limited, so a
  student can always stop the messages or unlink.
- **Templates**: a template is sent only to a user who may get that kind of message now: WhatsApp on, active account,
  role allowed, consent for that category (grade notifications for `grade_posted`, chat for `reply_ready`), link not
  expired, messages not stopped and monthly limit not reached. A template not sent is logged with its reason only.
  Grade notifications are sent for assignment grades the student can see, once per grade, from a background task
  (cron must run).
- **Opt-out error codes**: a failed delivery with one of these codes marks the student as opted out. Meta documents only
  `131050`; confirm the list with your number before relying on it.
- **Grade notifications**: enable them in only one plugin, Message Hub or Jedomi, so students do not get the same
  notification twice.

### Privacy

Messages, the answers of Jedomi and the course data needed to answer them go through WhatsApp, a service of Meta, and
are processed by Meta under its terms. Students accept this in the consent text before linking. Jedomi logs WhatsApp
users only by a pseudonym, never by their number, profile name or the text of their messages. Unlinking removes the
link and the conversation data of the student. To disconnect the site from Meta, use **Delete the saved Cloud API
data** (see Settings); the data kept by Meta is managed in the Meta app and the WhatsApp Business Account of the
institution.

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

Administrators and managers get three read-only report tools in the web chat, Telegram, WhatsApp (only while
**Staff tools on WhatsApp** is on, as the other staff read tools) and the scheduled agents. They answer the manager
quick actions "Inactive users", "No teacher" and "Global risk" with Moodle APIs instead of SQL, so they work for
managers who are not site administrators (whose SQL goes through the teacher rules). Teachers and students are not
offered them.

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

The own data tools (web chat, Telegram, WhatsApp and scheduled agents) always read the user of the channel, never
another user.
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
- **Site administrators and users who manage every course**: excluded courses are also left out of their course-level
  tools (web service calls naming a course, `document_read`, agents). Only the SQL of site administrators is site-wide,
  with no course allowlist, and is not limited by the course exclusion; managers and site-level course editors go
  through the teacher SQL rules.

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
