# Orientation mode: installation and configuration guide

Orientation mode lets anonymous visitors and students ask the Jedomi chat about the course catalogue and frequently asked
questions, without exposing any personal or site data. This guide takes a Moodle administrator from a clean install to a
verified orientation chat.

## Quick path

1. Install the plugin and run the upgrade (see "Install or upgrade").
2. Configure the AI service in the "AI service" tab.
3. Check the permissions of the guest role and of the authenticated user role (see "Roles").
4. Set the visitor limits, the catalogue window and the FAQ glossary in the "General" tab.
5. Walk through the checklist in "Verify the setup".

## Prerequisites

| Item | Requirement |
|------|-------------|
| Moodle | 4.4 (`MOODLE_404_STABLE`). Other versions are not supported by this build. |
| PHP | 8.1 or later, as required by Moodle 4.4. |
| Visitors | `forcelogin` must be off (Site administration > Security > Site security settings > Force users to log in), otherwise visitors cannot reach any page that shows the chat. |
| Cron | Running, for the cleanup tasks. |
| Reverse proxy | If the site is behind a proxy or load balancer, set Moodle `$CFG->getremoteaddrconf` (and the proxy headers) so `getremoteaddr()` returns the real client address. Without it, every visitor shares one address and the per-address limit applies to all of them together. |
| AI backend | A Datacurso license with credit balance, or an OpenAI-compatible service (see "AI backend"). |

## Install or upgrade

1. Copy the plugin to `{dirroot}/local/jedomi`, or upload the ZIP in Site administration > Plugins > Install plugins.
2. Complete the upgrade in Site administration > Notifications, or run `php admin/cli/upgrade.php`.
3. The upgrade creates the capabilities `local/jedomi:usechat`, `local/jedomi:viewcatalogue` and
   `local/jedomi:viewowndata` and converts the retired `hidden_roles` setting into Prevent overrides of `usechat`.
4. Purge caches after the upgrade (Site administration > Development > Purge caches). The visitor limits use the new
   caches `visitor_session`, `visitor_ip` and `visitor_global`.
5. The JavaScript is shipped built. If you change a file under `amd/src`, run `grunt amd` to rebuild `amd/build`.

## AI backend

Open Site administration > Plugins > Local plugins > Jedomi AI Sidebar > "AI service" tab
(`/local/jedomi/admin_settings.php?tab=aiservice`). Choose one service:

- **Datacurso**: enter the license key (stored encrypted and never shown again). The tab shows the credit balance.
  Requests use HTTPS only. The chat needs a license that is active and has credits.
- **Custom service (OpenAI-compatible)**: enter the base URL and API key, press "Verify connection", pick the models and
  save. Settings can only be saved while the address and key are the last pair verified.

Check that the "Enabled" switch of the tab is on.

## Roles

Who can use the orientation chat is decided with Moodle permissions.

| Who | Setting |
|-----|---------|
| Visitors (not logged in, and the guest user) | The guest role needs `local/jedomi:usechat` and `local/jedomi:viewcatalogue` set to Allow at the system level. |
| Authenticated users | Keep `usechat` and `viewcatalogue` on the Authenticated user role. |
| Hide grades, courses and assignments from students | Set `local/jedomi:viewowndata` to **Prohibit** on the Authenticated user role (or on the student role). |

Use **Prohibit**, not Prevent: Prevent can be overridden by another role of the same user, and visitors are judged by the
guest role in the system context. Without `viewowndata`, a student gets no own-data tools and no grade or assignment quick
actions, and the system prompt is orientation-only. Visitors never get own-data tools, SQL, web services, agents, site
settings, file reading, uploads, voice or server-side history, whatever the roles say.

To close the chat to visitors, set `local/jedomi:usechat` to Prohibit on the guest role.

## Visitor limits

General tab > "Visitor chat usage". They only apply to visitors. `0` turns a limit off.

| Setting | Default | Meaning |
|---------|---------|---------|
| Messages per session and hour | 20 | One anonymous session. |
| Messages per address and hour | 40 | Visitors behind one network address. The address is kept hashed, only in a cache. |
| Messages of all visitors per day | 500 | Daily total, day boundary in UTC. |
| Maximum message length | 1000 | Characters per message. Longer messages are refused with no AI request. |

## Course catalogue

General tab > "Course catalogue" > "Upcoming courses window (days)" (default 90, range 1-730). A course is upcoming when it
starts within that many days. The tool lists only visible courses of visible categories, shows links, dates and the
enrolment methods (self, manual, guest) in plain language, and never enrols anyone, returns an enrolment key or shows
teacher or participant data.

## FAQ glossary

1. Create a Glossary activity on the front page (site home) and add the questions as entries (concept = question or topic,
   definition = answer, aliases = other wordings).
2. Approve the entries. Only approved entries are used.
3. Let visitors read it: the guest role needs `mod/glossary:view` (Allow), and the activity must be visible.
4. Optional: create a glossary category whose name contains "canal", "support" or "soporte" and put the entries that
   describe support channels in it. They are given when a person is needed.
5. General tab > "FAQ and support channels": select the glossary in "FAQ glossary" and, optionally, write the free text
   of "Support channels" (contacts, links, opening hours). Without a glossary, only this text is used.

## Verify the setup

Use a private browser window for the visitor checks.

| Role | Check | Expected |
|------|-------|----------|
| Visitor | Open the home page, open the chat. | The chat is available. |
| Visitor | Ask for courses on a topic. | A list of public courses with links, dates and enrolment modality. |
| Visitor | Ask a question that is in the glossary. | The answer comes from the glossary and the support channels are offered. |
| Visitor | Ask for grades, other users or the database. | Refused or redirected to logging in; no data. |
| Visitor | Check the panel. | No upload, voice or history. |
| Visitor | Send more messages than the session limit, or a message over the length limit. | A clear refusal and no AI request. |
| Student | Ask for courses and for an FAQ. | Same answers as the visitor. |
| Student | Ask for own grades. | Available, unless `viewowndata` is prohibited; then the chat explains it cannot help. |
| Teacher or manager | Open the chat. | Their usual tools are unchanged. |
| Administrator | Set the guest `usechat` to Prohibit. | The chat disappears for visitors. |

## Developer note: development URLs

Site administrators can point the Datacurso service to a local or staging server at `/local/jedomi/devsettings.php`. The
page is not linked from any menu. Leave both URLs empty in production. A plain `http://` URL is only used when
`config.php` has `$CFG->local_jedomi_allow_insecure_transport = true;`.

## Known limitations

- Telegram has no catalogue or FAQ tools.
- Search is accent-sensitive: "programacion" does not match "programación".
- The Datacurso service has no model picker; the model is chosen by the service.
- The headers `X-RateLimit-*` are not sent; limits are only reported in the chat.
- `amd/build/*.min.js` and the `.map` files were edited by hand. Run `grunt amd` to regenerate them from `amd/src`.
- The Behat features were written but not executed in this build (no Selenium); the PHPUnit tests were run.
