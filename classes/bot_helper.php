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

namespace local_fredkichat;

/**
 * Helper functions for styled FredKI chatbots: access checks, public embeds and rate limits.
 *
 * @package    local_fredkichat
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bot_helper {
    /** @var string[] Colour fields of a chatbot design with their default values. */
    const COLOURS = [
        'headercolor' => '#A59480',
        'accentcolor' => '#9B8975',
        'backgroundcolor' => '#FCFBF9',
        'textcolor' => '#20222A',
        'botmessagecolor' => '#FFFFFF',
        'usermessagecolor' => '#DCEFFA',
        'bordercolor' => '#D6E6F2',
        'hovercolor' => '#E8F3FA',
        'footercolor' => '#6E7F8D',
    ];

    /**
     * Box with links to the hosted FredKI service by lernsteine.com and to self-hosting FredKI.
     *
     * @return string HTML.
     */
    public static function get_fredki_offer_html(): string {
        $links = \html_writer::link(
            'https://fredki.com/fredki_moodle_hosting/',
            get_string('getfredkihosted', 'local_fredkichat'),
            ['class' => 'btn btn-primary me-2 mb-2', 'target' => '_blank', 'rel' => 'noopener']
        ) . \html_writer::link(
            'https://github.com/lernsteine/FredKI',
            get_string('getfredkiselfhost', 'local_fredkichat'),
            ['class' => 'btn btn-outline-secondary mb-2', 'target' => '_blank', 'rel' => 'noopener']
        );
        return \html_writer::div(
            \html_writer::tag('h4', get_string('getfredki', 'local_fredkichat'), ['class' => 'h5']) .
            \html_writer::tag('p', get_string('getfredki_desc', 'local_fredkichat')) .
            \html_writer::div($links),
            'fredkichat-offer card card-body mt-4'
        );
    }

    /**
     * Logo URL of a chatbot design.
     *
     * @param int $botid Bot id.
     * @return \moodle_url|null
     */
    public static function get_logo_url(int $botid): ?\moodle_url {
        $context = \context_system::instance();
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'local_fredkichat', 'logo', $botid, 'itemid, filepath, filename', false);
        if (!$files) {
            return null;
        }
        $file = reset($files);
        return \moodle_url::make_pluginfile_url(
            $context->id,
            'local_fredkichat',
            'logo',
            $botid,
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * Whether the current user may use a chatbot inside Moodle.
     *
     * Access is granted to chatbot managers, to every logged-in user when site-wide access is enabled
     * for the chatbot, and otherwise only through a block that has selected this chatbot and that
     * the user can see in an accessible course. Blocks take part by implementing the component
     * callback "local_fredkichat_allows_bot" in their lib.php.
     *
     * @param \stdClass $bot Chatbot record.
     * @param int $blockid Block instance id the chat is opened from, 0 if none.
     * @return bool
     */
    public static function can_use_bot(\stdClass $bot, int $blockid): bool {
        global $DB;
        if (!isloggedin()) {
            return false;
        }
        if (has_capability('local/fredkichat:manage', \context_system::instance())) {
            return true;
        }
        if (!empty($bot->siteaccess) && !isguestuser()) {
            return true;
        }
        if ($blockid <= 0) {
            return false;
        }
        $instance = $DB->get_record('block_instances', ['id' => $blockid]);
        if (!$instance) {
            return false;
        }
        $parent = \context::instance_by_id((int)$instance->parentcontextid, IGNORE_MISSING);
        $coursecontext = $parent ? $parent->get_course_context(false) : false;
        if (!$coursecontext) {
            return false;
        }
        $course = get_course((int)$coursecontext->instanceid);
        if (!can_access_course($course)) {
            return false;
        }
        if (!has_capability('moodle/block:view', \context_block::instance($blockid))) {
            return false;
        }
        return (bool)component_callback(
            'block_' . $instance->blockname,
            'local_fredkichat_allows_bot',
            [$instance, (int)$bot->id],
            false
        );
    }

    /**
     * Require access to a chatbot inside Moodle.
     *
     * @param \stdClass $bot Chatbot record.
     * @param int $blockid Block instance id the chat is opened from, 0 if none.
     * @throws \moodle_exception
     */
    public static function require_bot_access(\stdClass $bot, int $blockid): void {
        if (!self::can_use_bot($bot, $blockid)) {
            throw new \moodle_exception('nobotaccess', 'local_fredkichat');
        }
    }

    /**
     * Enforce the configured message limit for the current user or, for public embeds, client address.
     *
     * @param \stdClass $bot Chatbot record.
     * @param bool $ispublic Whether the request comes from a public embed.
     * @throws \moodle_exception When the limit is exceeded.
     */
    public static function check_rate_limit(\stdClass $bot, bool $ispublic): void {
        global $USER;
        $limit = (int)get_config('local_fredkichat', $ispublic ? 'publicratelimit' : 'userratelimit');
        if ($limit <= 0) {
            return;
        }
        $subject = $ispublic ? 'ip' . sha1((string)getremoteaddr()) : 'u' . (int)$USER->id;
        $key = $subject . '_' . (int)$bot->id;
        $cache = \cache::make('local_fredkichat', 'ratelimit');
        $now = time();
        $entry = $cache->get($key);
        if (!is_array($entry) || ($entry['start'] ?? 0) < $now - HOURSECS) {
            $entry = ['start' => $now, 'count' => 0];
        }
        if ($entry['count'] >= $limit) {
            throw new \moodle_exception('ratelimitexceeded', 'local_fredkichat');
        }
        $entry['count']++;
        $cache->set($key, $entry);
    }

    /**
     * Return the greeting of a chatbot, refreshed from FredKI at most every five minutes.
     *
     * @param \stdClass $bot Chatbot record.
     * @return string
     */
    public static function get_agent_welcome(\stdClass $bot): string {
        global $DB;
        $stored = trim((string)($bot->agentwelcome ?? ''));
        if (empty($bot->agentid) || !admin_client::is_configured()) {
            return $stored;
        }
        $cache = \cache::make('local_fredkichat', 'agentmeta');
        $key = 'welcome_' . sha1((string)$bot->agentid);
        $cached = $cache->get($key);
        if (is_string($cached)) {
            return $cached;
        }
        try {
            $fresh = trim(admin_client::from_config()->get_agent_welcome((string)$bot->agentid));
        } catch (\Throwable $e) {
            // Keep the stored greeting while FredKI is unavailable and do not cache the failure.
            return $stored;
        }
        // An empty greeting in FredKI is a valid value and replaces the stored one.
        $cache->set($key, $fresh);
        if ($fresh !== $stored) {
            $DB->set_field('local_fredkichat_bots', 'agentwelcome', $fresh, ['id' => $bot->id]);
        }
        return $fresh;
    }

    /** File extensions that can be attached as images. */
    const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];

    /** File extensions that can be attached as documents. */
    const DOCUMENT_EXTENSIONS = ['pdf', 'docx', 'txt', 'md', 'html', 'htm', 'csv', 'xlsx', 'xls'];

    /**
     * Whether files can be attached in the chat of a chatbot, as set for its agent in FredKI.
     *
     * @param \stdClass $bot Chatbot record.
     * @return array ['enabled', 'image', 'document', 'maxfiles', 'maxmb', 'extensions']
     */
    public static function get_upload_setting(\stdClass $bot): array {
        $off = ['enabled' => false, 'image' => false, 'document' => false, 'maxfiles' => 0, 'maxmb' => 0];
        $agentid = trim((string)($bot->agentid ?? ''));
        if ($agentid === '') {
            return $off + ['extensions' => []];
        }
        $cache = \cache::make('local_fredkichat', 'agentmeta');
        $key = 'upload_' . sha1($agentid);
        $setting = json_decode((string)$cache->get($key), true);
        if (!is_array($setting)) {
            try {
                $setting = admin_client::from_config()->get_upload_setting($agentid);
            } catch (\moodle_exception $e) {
                $setting = $off;
            }
            $cache->set($key, json_encode($setting));
        }
        $setting = array_merge($off, $setting);
        $extensions = array_merge(
            $setting['image'] ? self::IMAGE_EXTENSIONS : [],
            $setting['document'] ? self::DOCUMENT_EXTENSIONS : []
        );
        return $setting + ['extensions' => $setting['enabled'] ? $extensions : []];
    }

    /**
     * The files attached to a chat message, checked against the upload setting of the chatbot.
     *
     * @param \stdClass $bot Chatbot record.
     * @param array $upload The entry of $_FILES (multiple files).
     * @return array [['path' => …, 'name' => …, 'mimetype' => …]]
     */
    public static function uploaded_files(\stdClass $bot, array $upload): array {
        $setting = self::get_upload_setting($bot);
        if (!$setting['enabled']) {
            throw new \moodle_exception('attachnotallowed', 'local_fredkichat');
        }
        $files = [];
        foreach ((array)($upload['name'] ?? []) as $i => $name) {
            if ((string)$name === '') {
                continue;
            }
            $name = clean_param((string)$name, PARAM_FILE);
            $path = (string)($upload['tmp_name'][$i] ?? '');
            if ((int)($upload['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($path)) {
                throw new \moodle_exception('attachfailed', 'local_fredkichat', '', s($name));
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name === '' || !in_array($extension, $setting['extensions'], true)) {
                throw new \moodle_exception('attachtype', 'local_fredkichat', '', s($name));
            }
            if ((int)($upload['size'][$i] ?? 0) > $setting['maxmb'] * 1024 * 1024) {
                throw new \moodle_exception(
                    'attachtoolarge',
                    'local_fredkichat',
                    '',
                    (object)['name' => s($name), 'max' => $setting['maxmb']]
                );
            }
            $files[] = ['path' => $path, 'name' => $name, 'mimetype' => mimeinfo('type', $name)];
        }
        if (count($files) > $setting['maxfiles']) {
            throw new \moodle_exception('attachtoomany', 'local_fredkichat', '', $setting['maxfiles']);
        }
        return $files;
    }

    /**
     * Whether a file name is an image for FredKI.
     *
     * @param string $name File name.
     * @return bool
     */
    public static function is_image_name(string $name): bool {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true);
    }

    /**
     * Note in the abuse log who sent a message to which chatbot (only if the log is switched on; no message text).
     *
     * @param \stdClass $bot Chatbot record.
     * @param int $blockid Block instance the chat was opened from, 0 if none.
     * @param string $chatid Chat id as stored by the client ("v3:agent:chat" or the FredKI chat id).
     * @param string $recordid Message record id in FredKI.
     * @return string The reference shown in FredKI if this was the first message of the chat, else ''.
     */
    public static function log_message(\stdClass $bot, int $blockid, string $chatid, string $recordid): string {
        global $DB, $USER;
        if (!get_config('local_fredkichat', 'logenabled') || empty($USER->id) || isguestuser()) {
            return '';
        }
        $parts = explode(':', $chatid);
        $fredkichatid = \core_text::substr((string)end($parts), 0, 64);
        $first = !$DB->record_exists('local_fredkichat_log', ['chatid' => $fredkichatid]);
        $courseid = 0;
        if ($blockid) {
            $parent = $DB->get_field('block_instances', 'parentcontextid', ['id' => $blockid]);
            $context = $parent ? \context::instance_by_id((int)$parent, IGNORE_MISSING) : null;
            $coursecontext = $context ? $context->get_course_context(false) : null;
            $courseid = $coursecontext ? (int)$coursecontext->instanceid : 0;
        }
        try {
            $DB->insert_record('local_fredkichat_log', (object)[
                'userid' => (int)$USER->id,
                'botid' => (int)$bot->id,
                'blockid' => $blockid,
                'courseid' => $courseid,
                'chatid' => $fredkichatid,
                'recordid' => \core_text::substr($recordid, 0, 64),
                'timecreated' => time(),
            ]);
        } catch (\dml_exception $e) {
            // The chat must not fail because of the log.
            debugging('FredKI Chat: abuse log entry failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
        return $first ? self::log_reference($fredkichatid) : '';
    }

    /**
     * Short reference of a chat, shown in the chat log of FredKI and accepted on the abuse log page.
     *
     * @param string $fredkichatid Chat id in FredKI.
     * @return string E.g. "M-445faf904a86".
     */
    public static function log_reference(string $fredkichatid): string {
        $hex = preg_replace('/[^0-9a-f]/', '', strtolower($fredkichatid));
        return 'M-' . substr($hex, -12);
    }

    /**
     * The id part of a search term: a full FredKI id, or a reference like "[M-445faf904a86]".
     *
     * @param string $term Search term.
     * @return array [exact id or '', reference suffix or '']
     */
    public static function parse_log_search(string $term): array {
        $term = trim($term, " \t[]");
        if (preg_match('/^M-([0-9a-f]{6,32})$/i', $term, $m)) {
            return ['', strtolower($m[1])];
        }
        return [$term, ''];
    }

    /**
     * A plain chat icon (speech bubble) for chatbots without a logo.
     *
     * @param int $size Width and height in pixels.
     * @return string SVG markup.
     */
    public static function chat_icon(int $size): string {
        return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false" ' .
            'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' .
            '<path d="M20 4H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h3v4l5-4h8a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1z"/>' .
            '<path d="M7.5 9h9M7.5 12.5h6"/></svg>';
    }

    /**
     * Return all chatbots indexed by FredKI agent id. Public API for other FredKI plugins.
     *
     * @return \stdClass[]
     */
    public static function get_bots_by_agentid(): array {
        global $DB;
        $result = [];
        foreach ($DB->get_records('local_fredkichat_bots', null, 'name ASC') as $bot) {
            $agentid = trim((string)($bot->agentid ?? ''));
            if ($agentid !== '') {
                $result[$agentid] = $bot;
            }
        }
        return $result;
    }

    /**
     * The chatbot design of a FredKI agent; a standard design is created if the agent has none yet.
     *
     * Public API for other FredKI plugins (e.g. FredKI Flex Agent): with a design, the chat runs through Moodle,
     * so FredKI only sees the Moodle server and never the IP address of a user. The standard design uses the
     * default colours, no logo, no site-wide access and no public embedding; administrators can change it later.
     *
     * @param string $agentid FredKI agent id.
     * @param string $name Name of the agent.
     * @return int Chatbot id.
     */
    public static function ensure_bot_for_agent(string $agentid, string $name): int {
        global $DB, $USER;
        $agentid = trim($agentid);
        if ($agentid === '') {
            throw new \moodle_exception('invalidagent', 'local_fredkichat');
        }
        $existing = $DB->get_records('local_fredkichat_bots', ['agentid' => $agentid], 'id ASC', 'id', 0, 1);
        if ($existing) {
            return (int)reset($existing)->id;
        }
        $client = admin_client::from_config();
        $access = $client->get_access_token($agentid);
        if ($access['token'] === '' || !$access['active']) {
            throw new \moodle_exception('agenttokenmissing', 'local_fredkichat');
        }
        try {
            $welcome = $client->get_agent_welcome($agentid);
        } catch (\moodle_exception $e) {
            $welcome = '';
        }
        $name = trim($name);
        $record = (object)array_merge(self::COLOURS, [
            'agentid' => $agentid,
            'owneruserid' => (int)($USER->id ?? 0),
            'name' => \core_text::substr($name !== '' ? $name : 'FredKI Chat', 0, 255),
            'agentwelcome' => $welcome,
            'token' => $access['token'],
            'siteaccess' => 0,
            'logoframe' => 1,
            'logoshape' => 'rounded',
            'launchershape' => 'round',
            'launcherwidth' => 68,
            'launcherheight' => 68,
            'launcherside' => 'right',
            'launcherbottom' => 24,
            'footertext' => get_string('footertext_default', 'local_fredkichat'),
            'externalenabled' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        return (int)$DB->insert_record('local_fredkichat_bots', $record);
    }

    /**
     * Generate a new unique public embed key.
     *
     * @return string
     */
    public static function generate_public_key(): string {
        global $DB;
        do {
            $key = bin2hex(random_bytes(24));
        } while ($DB->record_exists('local_fredkichat_bots', ['publickey' => $key]));
        return $key;
    }

    /**
     * Return the chatbot for a public embed key if external embedding is enabled.
     *
     * @param string $key Public embed key.
     * @return \stdClass|null
     */
    public static function get_public_bot(string $key): ?\stdClass {
        global $DB;
        if ($key === '') {
            return null;
        }
        $bot = $DB->get_record('local_fredkichat_bots', ['publickey' => $key, 'externalenabled' => 1]);
        return $bot ?: null;
    }

    /**
     * Normalise a newline-separated list of domains.
     *
     * @param string $raw Raw input.
     * @return string
     */
    public static function normalise_domains(string $raw): string {
        $domains = [];
        foreach (preg_split('/\R/u', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $wildcard = str_starts_with($line, '*.');
            $candidate = $wildcard ? substr($line, 2) : $line;
            if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $candidate)) {
                $candidate = 'https://' . $candidate;
            }
            $host = parse_url($candidate, PHP_URL_HOST);
            if (!$host) {
                continue;
            }
            $host = strtolower(rtrim($host, '.'));
            if ($host !== '') {
                $domains[$wildcard ? '*.' . $host : $host] = true;
            }
        }
        return implode("\n", array_keys($domains));
    }

    /**
     * Whether a host matches an entry of a domain list.
     *
     * @param string $raw Newline-separated domain list.
     * @param string $host Host to test.
     * @return bool
     */
    private static function domain_list_matches(string $raw, string $host): bool {
        foreach (preg_split('/\R/u', $raw) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry === '') {
                continue;
            }
            if (str_starts_with($entry, '*.')) {
                $base = substr($entry, 2);
                if ($host !== $base && str_ends_with($host, '.' . $base)) {
                    return true;
                }
            } else if ($host === $entry) {
                return true;
            }
        }
        return false;
    }

    /**
     * Host of the embedding page as reported by the browser.
     *
     * This is a convenience restriction for browsers only, not an authentication mechanism.
     *
     * @return string
     */
    public static function request_origin_host(): string {
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $header) {
            if (!empty($_SERVER[$header])) {
                $host = parse_url((string)$_SERVER[$header], PHP_URL_HOST);
                if ($host) {
                    return strtolower(rtrim($host, '.'));
                }
            }
        }
        return '';
    }

    /**
     * Whether the embedding domain is allowed for a public chatbot.
     *
     * @param \stdClass $bot Chatbot record.
     * @param string|null $requesthost Host to test, defaults to the request origin.
     * @return bool
     */
    public static function is_domain_allowed(\stdClass $bot, ?string $requesthost = null): bool {
        $allowedraw = trim((string)($bot->alloweddomains ?? ''));
        $blockedraw = trim((string)($bot->blockeddomains ?? ''));
        $host = strtolower(rtrim($requesthost ?? self::request_origin_host(), '.'));

        if ($host !== '' && $blockedraw !== '' && self::domain_list_matches($blockedraw, $host)) {
            return false;
        }
        if ($allowedraw === '') {
            return true;
        }
        return $host !== '' && self::domain_list_matches($allowedraw, $host);
    }

    /**
     * Require that the embedding domain is allowed.
     *
     * @param \stdClass $bot Chatbot record.
     * @throws \moodle_exception
     */
    public static function require_public_embed_domain(\stdClass $bot): void {
        if (!self::is_domain_allowed($bot)) {
            throw new \moodle_exception('externaldomainnotallowed', 'local_fredkichat');
        }
    }

    /**
     * Base64url encoding.
     *
     * @param string $value Raw value.
     * @return string
     */
    private static function base64url_encode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * Base64url decoding.
     *
     * @param string $value Encoded value.
     * @return string|false
     */
    private static function base64url_decode(string $value): string|false {
        $padding = (4 - strlen($value) % 4) % 4;
        return base64_decode(strtr($value . str_repeat('=', $padding), '-_', '+/'), true);
    }

    /**
     * Secret used to sign public chat tokens.
     *
     * @return string
     */
    private static function signing_secret(): string {
        $secret = (string)get_config('local_fredkichat', 'publicsigningsecret');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(32));
            set_config('publicsigningsecret', $secret, 'local_fredkichat');
        }
        return $secret;
    }

    /**
     * Create a signed, short-lived token for a public chat page.
     *
     * @param \stdClass $bot Chatbot record.
     * @return string
     */
    public static function create_public_token(\stdClass $bot): string {
        $claims = [
            'botid' => (int)$bot->id,
            'nonce' => bin2hex(random_bytes(16)),
            'exp' => time() + (12 * HOURSECS),
        ];
        $payload = self::base64url_encode(json_encode($claims, JSON_UNESCAPED_SLASHES));
        $signature = self::base64url_encode(hash_hmac('sha256', $payload, self::signing_secret(), true));
        return $payload . '.' . $signature;
    }

    /**
     * Verify a public chat token.
     *
     * @param string $token Token.
     * @return array Claims.
     * @throws \moodle_exception
     */
    public static function verify_public_token(string $token): array {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            throw new \moodle_exception('invalidpublictoken', 'local_fredkichat');
        }
        [$payload, $signature] = $parts;
        $expected = self::base64url_encode(hash_hmac('sha256', $payload, self::signing_secret(), true));
        if (!hash_equals($expected, $signature)) {
            throw new \moodle_exception('invalidpublictoken', 'local_fredkichat');
        }
        $decoded = self::base64url_decode($payload);
        $claims = $decoded !== false ? json_decode($decoded, true) : null;
        if (!is_array($claims) || empty($claims['botid']) || empty($claims['nonce']) || empty($claims['exp'])) {
            throw new \moodle_exception('invalidpublictoken', 'local_fredkichat');
        }
        if ((int)$claims['exp'] < time()) {
            throw new \moodle_exception('expiredpublictoken', 'local_fredkichat');
        }
        return $claims;
    }
}
