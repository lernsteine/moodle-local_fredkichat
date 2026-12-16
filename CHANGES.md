# Changes

## 1.2.21 (2026-12-16)

- With the log switched on, the summary of each chat in the FredKI® chat log starts with a short reference like
  `[M-445faf904a86]` (the chat log of FredKI® shows no ids); the abuse log page finds the person by it.

## 1.2.20 (2026-12-16)

- Optional abuse log (off by default): for every chat message Moodle notes who sent it, to which chatbot, from which
  course and when, with the chat id and message id in FredKI®, but not the message text. The new page "Abuse log"
  finds the person by FredKI® chat id or message id, or by chatbot and day. Only users with the new capability
  `local/fredkichat:viewlog` can open it (no role has it by default), and every lookup is kept in the Moodle log.
  Entries are deleted after the retention period (default 180 days) and all of them when the log is switched off.
  Privacy API: export and deletion. README: notes and text blocks for the privacy notice.

## 1.2.19 (2026-12-16)

- In the sent message, attachments are shown in their own row below the text: images with a small preview,
  other files by name (no English "Attached:" text in the message any more).

## 1.2.18 (2026-12-16)

- Plain line icons instead of the "F" (chat button and chat header without a logo, list of designs) and instead of
  the paper clip emoji.
- Attached images show a small preview; a clear hint when images are not allowed for the agent in FredKI®.

## 1.2.17 (2026-12-16)

- Images and documents can be attached in the chat: with the paper clip, by pasting a screenshot with Ctrl+V or by
  dragging files into the chat. The paper clip appears only if file upload is allowed for the agent in FredKI®
  (start node of the workflow); allowed types (images, documents), number of files and size come from there.
- The files go through Moodle to FredKI® (FredKI® 3 chat API), so FredKI® still never receives the IP address of a
  user. FredKI® keeps them with the chat. Privacy metadata updated.

## 1.2.16 (2026-12-16)

- New for other FredKI® plugins: `bot_helper::ensure_bot_for_agent()` returns the chatbot design of a FredKI® agent
  and creates a standard design if there is none yet (default colours, no logo, no site-wide access, no public
  embedding). FredKI® Flex Agent uses it so that every chat runs through Moodle.

## 1.2.15 (2026-12-16)

- The list of chatbot designs has a button "FredKI® connection settings" for site administrators.
- The settings page is reachable at /admin/settings.php?section=local_fredkichat (before: local_fredkichat_settings). Moodle shows no "Settings" link in the plugin overview for local plugins.

## 1.2.14 (2026-12-15)

- Works with the new FredKI® version (based on MaxKB v3): chats are opened per agent through the new chat API (`/chat/api/v3/application/<agent>/open`), messages are sent in the new format and the new answer stream is read. The old way is refused there ("No permission to access").
- Older FredKI® servers (MaxKB v2) keep working: the plugin tries the new chat API first and falls back to the old one.
- After the FredKI® server has been upgraded, running conversations continue automatically in a new chat instead of showing an error.
- The chat used by FredKI® Flex Agent, FredKI® Commander and the FredKI® course format benefits from this as well, without changes to those plugins.

## 1.2.13 (2026-12-14)

- The floating chat button no longer covers Moodle's own help button (?) in the bottom corner: inside Moodle it moves up above it automatically.
- The message area of the chat always shows a visible scrollbar, and only the messages scroll, not the whole chat window.
- New options per chatbot design: "Chat button position" (bottom right as before, or bottom left) and "Chat button distance from bottom" (0–400 px, default 24).

## 1.2.12 (2026-11-24)

- Settings and the list of chatbot designs show where to get a FredKI® server: hosted by lernsteine.com or self-hosted from GitHub.

## 1.2.11 (2026-11-24)

- "Keep proportions of the chat button": changing the width adjusts the height and the other way round.

## 1.2.10 (2026-11-24)

- New options per chatbot design: width and height of the floating chat button (40–320 × 40–160 px, default 68 × 68). A wide round button becomes a pill.

## 1.2.9 (2026-11-24)

- New option per chatbot design: "Chat button shape" – round (default, as before) or square with rounded corners.

## 1.2.8 (2026-11-24)

- New option per chatbot design: "Logo shape" – rectangle with rounded corners (default, as before) or round.
- Chatbot designs can be copied, including the logo. The copy opens for editing; external embedding is switched off for it.

## 1.2.7 (2026-11-17)

- New option per chatbot design: "White frame around the logo" (on by default, as before). Untick it for logos with their own background.

## 1.2.6 (2026-11-17)

- Chatbot design form: "Save and return" saves and goes back to the list of designs; "Save and continue editing" stays on the form.

## 1.2.5 (2026-11-13)

- LICENSE file with the full GNU GPL v3 text in the plugin root.
- README: FredKI can be self-hosted for free (https://github.com/lernsteine/FredKI); the hosted service is optional.

## 1.2.4 (2026-10-29)

- Fixed: missing space between the greeting and the starter questions.

## 1.2.3 (2026-10-29)

- Passes the Moodle plugin CI on Moodle 4.4, 4.5 and 5.0 (stylelint, ESLint, Mustache lint, grunt build).
- Stylesheet reformatted without !important; chat template uses valid HTML structure.
- Accessible label of tables in answers is now a language string.

## 1.2.2 (2026-10-29)

- Fixed: with developer debugging enabled, a debugging notice could break the chat launcher script.

## 1.2.1 (2026-10-28)

- Greeting changes in FredKI appear after at most five minutes (was 15).
- A greeting that was deleted in FredKI is now also removed in Moodle.

## 1.2.0 (2026-10-28)

- Licensed under GNU GPL v3 or later; coding style follows the Moodle coding standard.
- Access check: a chatbot is only usable through a course block that selected it, by managers,
  or by all logged-in users when "Available to all logged-in users" is enabled.
- Fixed FredKI (MaxKB v2) API endpoints instead of trying several variants; management token is cached.
- HTTP requests use Moodle's curl class, so proxy settings and the HTTP security blocklist apply.
- Message limits per Moodle user and per external visitor.
- Scheduled task removes expired public embed sessions.
- Agent greetings are cached instead of being loaded on every chat opening.
- Complete Privacy API implementation.
- All texts are language strings; English and German.
- Removed the deprecated global design template and unused fields.
