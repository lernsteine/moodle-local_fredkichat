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
 * Chat client for the public FredKI chat API of one agent (FredKI based on MaxKB v3, with fallback to v2).
 *
 * @package    local_fredkichat
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var string Base URL of the FredKI instance. */
    private string $host;

    /** @var string Public access token of the agent. */
    private string $accesstoken;

    /**
     * Constructor.
     *
     * @param string $host Base URL of the FredKI instance.
     * @param string $accesstoken Public access token of the agent.
     */
    public function __construct(string $host, string $accesstoken) {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $this->host = rtrim($host, '/');
        $this->accesstoken = trim($accesstoken);
    }

    /** @var string Prefix of chat ids opened through the FredKI v3 chat API ("v3:<agent id>:<chat id>"). */
    private const V3_PREFIX = 'v3:';

    /**
     * Chat state of the last session that stream_message() had to replace (for example after the FredKI
     * server was upgraded and the stored chat no longer works). Callers that keep the state should save it.
     *
     * @var array|null ['bearer' => string, 'chatid' => string]
     */
    public ?array $replacedstate = null;

    /**
     * Open an anonymous FredKI chat session.
     *
     * FredKI based on MaxKB v3 opens chats per agent (/chat/api/v3/application/<id>/open); the old
     * global /chat/api/open is refused there. Older FredKI (MaxKB v2) only knows the old way, which is
     * used as a fallback. The returned chat id is opaque for callers.
     *
     * @return array ['bearer' => string, 'chatid' => string]
     */
    public function open_session(): array {
        try {
            return $this->open_session_v3();
        } catch (\moodle_exception $e) {
            // Not a v3 server (or the v3 way is not available): use the v2 chat API.
            return $this->open_session_v2();
        }
    }

    /**
     * Open a chat through the FredKI v3 chat API.
     *
     * @return array ['bearer' => string, 'chatid' => string]
     */
    private function open_session_v3(): array {
        $auth = $this->json_request('POST', '/chat/api/v3/auth/anonymous', ['access_token' => $this->accesstoken], null);
        $bearer = is_string($auth) ? $auth : (string)($auth['token'] ?? '');
        if ($bearer === '') {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        $profile = $this->json_request('GET', '/chat/api/application/profile', null, $bearer);
        $agentid = is_array($profile) ? (string)($profile['id'] ?? '') : '';
        if (!preg_match('/^[0-9a-f-]{32,36}$/i', $agentid)) {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        $open = $this->json_request('GET', '/chat/api/v3/application/' . rawurlencode($agentid) . '/open', null, $bearer);
        $chatid = is_string($open) ? $open : (string)($open['chat_id'] ?? '');
        if ($chatid === '') {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        self::remember_api_version('v3');
        return ['bearer' => $bearer, 'chatid' => self::V3_PREFIX . $agentid . ':' . $chatid];
    }

    /**
     * Open a chat through the FredKI v2 chat API.
     *
     * @return array ['bearer' => string, 'chatid' => string]
     */
    private function open_session_v2(): array {
        $auth = $this->json_request('POST', '/chat/api/auth/anonymous', ['access_token' => $this->accesstoken], null);
        $bearer = is_string($auth) ? $auth : (string)($auth['token'] ?? '');
        if ($bearer === '') {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        $open = $this->json_request('GET', '/chat/api/open', null, $bearer);
        $chatid = is_string($open) ? $open : (string)($open['chat_id'] ?? '');
        if ($chatid === '') {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        self::remember_api_version('v2');
        return ['bearer' => $bearer, 'chatid' => $chatid];
    }

    /**
     * Remember which FredKI chat API the server speaks (v2 or v3).
     *
     * @param string $version 'v2' or 'v3'.
     */
    private static function remember_api_version(string $version): void {
        if (get_config('local_fredkichat', 'apiversion') !== $version) {
            set_config('apiversion', $version, 'local_fredkichat');
        }
    }

    /**
     * Whether a stored chat state must be replaced because the server now speaks the v3 chat API
     * and the state still belongs to a chat opened through the v2 API.
     *
     * @param array|null $state ['bearer' => string, 'chatid' => string]
     * @return bool
     */
    public static function state_outdated(?array $state): bool {
        if (!is_array($state) || empty($state['chatid'])) {
            return false;
        }
        return strpos((string)$state['chatid'], self::V3_PREFIX) !== 0
            && get_config('local_fredkichat', 'apiversion') === 'v3';
    }

    /**
     * Stream a FredKI answer and forward only visible answer chunks.
     *
     * Reasoning and other internal fields of the upstream stream are intentionally ignored.
     *
     * If a chat opened through the v2 API is refused (the FredKI server was upgraded to v3 in the
     * meantime), a new chat is opened once and the message is sent there; the new state is available
     * in $replacedstate.
     *
     * @param string $bearer Anonymous chat bearer token.
     * @param string $chatid FredKI chat id as returned by open_session().
     * @param string $message User message.
     * @param callable $onchunk Called with each visible content chunk.
     * @param callable $ondone Called with the record id and usage information at the end.
     * @param array $files Attached files: [['path' => …, 'name' => …, 'mimetype' => …]] (FredKI v3 only).
     */
    public function stream_message(
        string $bearer,
        string $chatid,
        string $message,
        callable $onchunk,
        callable $ondone,
        array $files = []
    ): void {
        $this->replacedstate = null;
        if (strpos($chatid, self::V3_PREFIX) === 0) {
            $this->stream_v3($bearer, $chatid, $message, $onchunk, $ondone, $files);
            return;
        }
        if ($files) {
            // Attachments need the v3 chat API: continue in a new chat if possible.
            $state = $this->open_session();
            if (strpos($state['chatid'], self::V3_PREFIX) !== 0) {
                throw new \moodle_exception('attachunsupported', 'local_fredkichat');
            }
            $this->replacedstate = $state;
            $this->stream_v3($state['bearer'], $state['chatid'], $message, $onchunk, $ondone, $files);
            return;
        }
        try {
            $this->stream_v2($bearer, $chatid, $message, $onchunk, $ondone);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'apierror') {
                throw $e;
            }
            // The stored v2 chat no longer works: open a new chat (v3 if available) and send there.
            $state = $this->open_session();
            $this->replacedstate = $state;
            if (strpos($state['chatid'], self::V3_PREFIX) === 0) {
                $this->stream_v3($state['bearer'], $state['chatid'], $message, $onchunk, $ondone);
            } else {
                $this->stream_v2($state['bearer'], $state['chatid'], $message, $onchunk, $ondone);
            }
        }
    }

    /**
     * Send a message through the FredKI v2 chat API. Throws 'apierror' if FredKI refuses the request.
     *
     * @param string $bearer Bearer token.
     * @param string $chatid Chat id.
     * @param string $message User message.
     * @param callable $onchunk Chunk callback.
     * @param callable $ondone Done callback.
     */
    private function stream_v2(
        string $bearer,
        string $chatid,
        string $message,
        callable $onchunk,
        callable $ondone
    ): void {
        $payload = json_encode([
            'message' => $message,
            'stream' => true,
            're_chat' => false,
            'image_list' => [],
            'document_list' => [],
            'audio_list' => [],
            'video_list' => [],
            'other_list' => [],
            'form_data' => new \stdClass(),
        ]);
        $recordid = '';
        $usage = [];
        $sent = false;
        $parser = function (array $event) use (&$recordid, &$usage, &$sent, $onchunk): void {
            if (($event['operate'] ?? false) !== true) {
                return;
            }
            if (!empty($event['chat_record_id'])) {
                $recordid = (string)$event['chat_record_id'];
            }
            if (!empty($event['usage']) && is_array($event['usage'])) {
                $usage = $event['usage'];
            }
            $content = (string)($event['content'] ?? '');
            if ($content !== '') {
                $sent = true;
                $onchunk($content, $event);
            }
        };
        $result = $this->post_stream('/chat/api/chat_message/' . rawurlencode($chatid), $bearer, $payload, $parser);
        if ($result === null) {
            return;
        }
        if (!$sent && ($result['refused'] || $result['status'] < 200 || $result['status'] >= 300)) {
            throw new \moodle_exception('apierror', 'local_fredkichat', '', $result['status']);
        }
        $ondone($recordid, $usage);
    }

    /**
     * Send a message through the FredKI v3 chat API.
     *
     * The v3 stream sends events like {"chat_record_id": "…", "content": [{"type": "TEXT", "content": "…"}]}
     * and ends with "[DONE]". Only TEXT parts are visible answer text.
     *
     * @param string $bearer Bearer token.
     * @param string $chatid Chat id in the form "v3:<agent id>:<chat id>".
     * @param string $message User message.
     * @param callable $onchunk Chunk callback.
     * @param callable $ondone Done callback.
     * @param array $files Attached files.
     */
    private function stream_v3(
        string $bearer,
        string $chatid,
        string $message,
        callable $onchunk,
        callable $ondone,
        array $files = []
    ): void {
        $parts = explode(':', substr($chatid, strlen(self::V3_PREFIX)), 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        [$agentid, $realchatid] = $parts;
        $question = ['type' => 'QUESTION', 'content' => $message];
        foreach ($files as $file) {
            $list = bot_helper::is_image_name((string)$file['name']) ? 'image_list' : 'document_list';
            $question[$list][] = $this->upload_file_v3($bearer, $realchatid, $file);
        }
        $payload = json_encode([
            'message' => $question,
            'stream' => true,
            're_chat' => false,
            'form_data' => new \stdClass(),
        ]);
        $recordid = '';
        $usage = [];
        $sent = false;
        $parser = function (array $event) use (&$recordid, &$usage, &$sent, $onchunk): void {
            if (!empty($event['chat_record_id'])) {
                $recordid = (string)$event['chat_record_id'];
            }
            if (!empty($event['usage']) && is_array($event['usage'])) {
                $usage = $event['usage'];
            }
            $items = $event['content'] ?? [];
            if (!is_array($items)) {
                return;
            }
            foreach ($items as $item) {
                if (!is_array($item) || ($item['type'] ?? '') !== 'TEXT' || !is_string($item['content'] ?? null)) {
                    continue;
                }
                if ($item['content'] !== '') {
                    $sent = true;
                    $onchunk($item['content'], $item);
                }
            }
        };
        $path = '/chat/api/v3/application/' . rawurlencode($agentid) . '/chat/' . rawurlencode($realchatid) . '/chat_message';
        $result = $this->post_stream($path, $bearer, $payload, $parser);
        if ($result === null) {
            return;
        }
        if (!$sent && ($result['refused'] || $result['status'] < 200 || $result['status'] >= 300)) {
            throw new \moodle_exception('apierror', 'local_fredkichat', '', $result['status']);
        }
        $ondone($recordid, $usage);
    }

    /**
     * Set the summary of a chat as shown in the chat log of FredKI (FredKI v3 only).
     *
     * @param string $bearer Bearer token of the chat.
     * @param string $chatid Chat id as stored ("v3:agent:chat").
     * @param string $abstract New summary.
     */
    public function set_abstract(string $bearer, string $chatid, string $abstract): void {
        if (strpos($chatid, self::V3_PREFIX) !== 0) {
            return;
        }
        $parts = explode(':', substr($chatid, strlen(self::V3_PREFIX)), 2);
        if (count($parts) !== 2) {
            return;
        }
        $this->json_request(
            'PUT',
            '/chat/api/v3/application/' . rawurlencode($parts[0]) . '/chat/' . rawurlencode($parts[1]),
            ['abstract' => \core_text::substr($abstract, 0, 1000)],
            $bearer
        );
    }

    /**
     * Upload one attached file into the FredKI chat (kept by FredKI as a chat file).
     *
     * @param string $bearer Bearer token of the chat.
     * @param string $realchatid FredKI chat id.
     * @param array $file ['path' => …, 'name' => …, 'mimetype' => …]
     * @return array ['url' => …, 'file_id' => …, 'name' => …] as FredKI expects it in the message.
     */
    private function upload_file_v3(string $bearer, string $realchatid, array $file): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader(['Accept: application/json', 'Accept-Language: en-US', 'Authorization: Bearer ' . $bearer]);
        $raw = $curl->post($this->host . '/chat/api/oss/file', [
            'file' => new \CURLFile((string)$file['path'], (string)($file['mimetype'] ?? ''), (string)$file['name']),
            'source_id' => $realchatid,
            'source_type' => 'CHAT',
        ], ['CURLOPT_TIMEOUT' => 120, 'CURLOPT_CONNECTTIMEOUT' => 10]);
        $status = (int)($curl->get_info()['http_code'] ?? 0);
        $data = json_decode((string)$raw, true);
        $url = is_array($data) ? ($data['data'] ?? null) : null;
        $refused = isset($data['code']) && (int)$data['code'] !== 200;
        if ($curl->get_errno() || $status < 200 || $status >= 300 || !is_string($url) || $url === '' || $refused) {
            debugging('FredKI upload failed: HTTP ' . $status . ' ' . substr((string)$raw, 0, 300), DEBUG_DEVELOPER);
            throw new \moodle_exception('attachfailed', 'local_fredkichat', '', s((string)$file['name']));
        }
        $fileid = basename((string)strtok($url, '?#'));
        return ['url' => $url, 'file_id' => $fileid, 'name' => (string)$file['name']];
    }

    /**
     * POST a message and feed every SSE data event to $parser.
     *
     * @param string $path API path.
     * @param string $bearer Bearer token.
     * @param string $payload JSON payload.
     * @param callable $parser Called with each decoded event array.
     * @return array|null ['status' => int, 'refused' => bool], null if the browser went away.
     */
    private function post_stream(string $path, string $bearer, string $payload, callable $parser): ?array {
        $buffer = '';
        $aborted = false;
        $refused = false;
        $writer = function ($ch, $chunk) use (&$buffer, &$aborted, &$refused, $parser) {
            if (connection_aborted()) {
                // Returning 0 aborts the upstream transfer when the browser has gone away.
                $aborted = true;
                return 0;
            }
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = rtrim(substr($buffer, 0, $pos), "\r");
                $buffer = substr($buffer, $pos + 1);
                if ($line !== '' && $line[0] === '{') {
                    // A plain JSON answer instead of a stream: FredKI refused the request.
                    $error = json_decode($line, true);
                    if (is_array($error) && isset($error['code']) && (int)$error['code'] !== 200) {
                        $refused = true;
                    }
                    continue;
                }
                if (strpos($line, 'data:') !== 0) {
                    continue;
                }
                $json = trim(substr($line, 5));
                if ($json === '' || $json === '[DONE]') {
                    continue;
                }
                $event = json_decode($json, true);
                if (is_array($event)) {
                    $parser($event);
                }
            }
            return strlen($chunk);
        };

        // Moodle's curl class keeps proxy settings and the HTTP security blocklist in effect.
        $curl = new \curl();
        $curl->setHeader([
            'Content-Type: application/json',
            'Accept: text/event-stream, */*',
            'Authorization: Bearer ' . $bearer,
        ]);
        $curl->post($this->host . $path, $payload, [
            'CURLOPT_RETURNTRANSFER' => false,
            'CURLOPT_WRITEFUNCTION' => $writer,
            'CURLOPT_CONNECTTIMEOUT' => 15,
            'CURLOPT_TIMEOUT' => 180,
            'CURLOPT_BUFFERSIZE' => 1024,
            'CURLOPT_TCP_NODELAY' => true,
            'CURLOPT_HTTP_VERSION' => CURL_HTTP_VERSION_1_1,
        ]);
        if ($aborted) {
            return null;
        }
        // A last line without a trailing newline.
        if ($buffer !== '' && $buffer[0] === '{') {
            $error = json_decode($buffer, true);
            if (is_array($error) && isset($error['code']) && (int)$error['code'] !== 200) {
                $refused = true;
            }
        }
        if ($curl->get_errno()) {
            debugging('FredKI stream failed: ' . $curl->error, DEBUG_DEVELOPER);
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        return ['status' => (int)($curl->get_info()['http_code'] ?? 0), 'refused' => $refused];
    }

    /**
     * Send a JSON request and unwrap the MaxKB result envelope.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @param array|null $payload JSON payload.
     * @param string|null $bearer Bearer token.
     * @return mixed The data part of the response.
     */
    private function json_request(string $method, string $path, ?array $payload, ?string $bearer) {
        $curl = new \curl();
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        $curl->setHeader($headers);
        $options = ['CURLOPT_TIMEOUT' => 30, 'CURLOPT_CONNECTTIMEOUT' => 10];
        if ($method === 'GET') {
            $raw = $curl->get($this->host . $path, [], $options);
        } else if ($method === 'PUT') {
            // Moodle's curl::put() only uploads files; send the JSON body as a PUT request instead.
            $raw = $curl->post($this->host . $path, json_encode($payload ?? []), $options + ['CURLOPT_CUSTOMREQUEST' => 'PUT']);
        } else {
            $raw = $curl->post($this->host . $path, json_encode($payload ?? []), $options);
        }
        if ($curl->get_errno()) {
            debugging('FredKI request failed: ' . $curl->error, DEBUG_DEVELOPER);
            throw new \moodle_exception('connectionfailed', 'local_fredkichat');
        }
        $data = json_decode((string)$raw, true);
        $status = (int)($curl->get_info()['http_code'] ?? 0);
        if ($status < 200 || $status >= 300 || !is_array($data) || (isset($data['code']) && (int)$data['code'] !== 200)) {
            debugging('FredKI chat API error on ' . $path . ': HTTP ' . $status, DEBUG_DEVELOPER);
            throw new \moodle_exception('apierror', 'local_fredkichat', '', $status);
        }
        return $data['data'] ?? null;
    }
}
