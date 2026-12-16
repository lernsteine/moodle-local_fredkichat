# FredKI Chat (local_fredkichat)

Give agents of the open-source AI platform **FredKI** a Moodle look and use them as a native, streaming chat inside Moodle.

The plugin itself is free software under the GNU GPL v3 or later.

FredKI is free and open-source software (GNU GPL v3). You can run your own FredKI server
without payment and without functional limits: https://github.com/lernsteine/FredKI.
lernsteine.com additionally offers FredKI as an optional hosted service; it is not required.
The plugin works the same with both.

## Features

- Load the agents that the configured FredKI service account can access.
- One Moodle design per agent: nine colours, logo/avatar, notice text, imprint/privacy/feedback links.
- Greeting of the agent is loaded from FredKI; bullet lines become clickable starter questions.
- Streaming answers with a "thinking" indicator and a stop button. Internal reasoning output is never shown.
- Chat history per browser tab (`sessionStorage`), several threads.
- Floating launcher button with normal and enlarged view.
- Optional public embedding on external websites (e.g. WordPress) with domain allow/block lists.
- Message limits per Moodle user and per external visitor address.

Teachers select the agents for their courses with the companion block **FredKI Flex Agent** (`block_fredkiflexagent`).

## Access control

A chatbot design can be used

1. by users with `local/fredkichat:manage` (preview),
2. in courses whose FredKI Flex Agent block has selected it, by users who can access that course and see the block,
3. by all logged-in users only if "Available to all logged-in users" is enabled for the design,
4. by anonymous visitors of other websites only if "Allow external embedding" is enabled.

## Requirements

- Moodle 4.4 or later
- PHP cURL extension
- A FredKI server (self-hosted or hosted, see above) with a service account

## Installation

1. Install the plugin in `local/fredkichat`.
2. Site administration > Plugins > Local plugins > FredKI Chat: enter the FredKI URL, workspace, user name and password.
3. Site administration > Plugins > Local plugins > FredKI chatbot designs: create a design for an agent.

If FredKI runs in a private network, its host may have to be removed from the "cURL blocked hosts list"
(Site administration > General > Security > HTTP security).

## Privacy

- FredKI credentials are only used on the Moodle server.
- Chat messages are sent to FredKI to be answered. They are not stored in Moodle and no Moodle user identity is sent.
- Moodle stores which user created a chatbot design (Privacy API implemented).
- Only if the abuse log is switched on: who used which chatbot when, without the message text (see below).

## Abuse log (optional, off by default)

Under *Site administration → Plugins → Local plugins → FredKI® Chat → Abuse log* a site can switch on a log of who
used which chatbot when: Moodle user, chatbot, course, FredKI® chat id, FredKI® message id and time. The message
text is not stored in Moodle; it stays in the FredKI® chat log. A problematic question found in FredKI® can so be
traced back to a person on the page *Abuse log* (capability `local/fredkichat:viewlog`, no role has it by default).
Every lookup is kept in the Moodle log. Entries are deleted after the retention period (default 180 days), and all of
them when the log is switched off. Website visitors (public embedding) are not logged.

Before switching it on, the site (the controller) should mention it in its privacy notice, weigh the legitimate
interest (Art. 6 (1) (f) GDPR) and, for employees, check whether the works council has to agree (in Germany § 87
(1) no. 6 BetrVG). This is no legal advice.

Text block for the privacy notice (German):

> Wenn Sie den KI-Chat FredKI® nutzen, speichern wir zur Aufklärung von Missbrauch, wer wann welchen Chatbot genutzt
> hat (Nutzerkonto, Chatbot, Kurs, Zeitpunkt und die Kennung des Gesprächs in FredKI®). Die Inhalte Ihrer Nachrichten
> speichert Moodle nicht; sie werden vom Chat-Dienst FredKI® (Auftragsverarbeiter: LERNSTEINE®, Server in Deutschland)
> für [180] Tage gespeichert. Rechtsgrundlage ist unser berechtigtes Interesse an einem missbrauchsfreien Betrieb
> (Art. 6 Abs. 1 lit. f DSGVO). Die Einträge werden nach [180] Tagen gelöscht und nur bei konkretem Verdacht von
> [Funktion/Person] eingesehen.

Text block for the privacy notice (English):

> When you use the AI chat FredKI®, we keep a record of who used which chatbot when (user account, chatbot, course,
> time and the id of the conversation in FredKI®) to be able to clear up misuse. Moodle does not store the content
> of your messages; the chat service FredKI® (processor: LERNSTEINE®, servers in Germany) keeps it for [180] days.
> The legal basis is our legitimate interest in operation free of misuse (Art. 6 (1) (f) GDPR). The entries are
> deleted after [180] days and only looked at by [role/person] in case of a concrete suspicion.

## License

2026 lernsteine.com – GNU GPL v3 or later.
