<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_fredkichat;

use core_privacy\local\request\approved_contextlist;

/**
 * Tests of the abuse log.
 *
 * @package    local_fredkichat
 * @category   test
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkichat\bot_helper::log_message
 * @covers     \local_fredkichat\task\cleanup_log
 * @covers     \local_fredkichat\privacy\provider
 */
final class log_test extends \advanced_testcase {
    /**
     * A chatbot record for the tests.
     *
     * @return \stdClass
     */
    private function bot(): \stdClass {
        global $DB;
        $bot = (object)array_merge(bot_helper::COLOURS, ['agentid' => 'agent-1', 'owneruserid' => 0, 'name' => 'Bot',
            'token' => 'abc', 'timecreated' => time(), 'timemodified' => time()]);
        $bot->id = $DB->insert_record('local_fredkichat_bots', $bot);
        return $bot;
    }

    /**
     * Nothing is logged while the log is off; with the log on, the FredKI ids are kept without the message.
     */
    public function test_log_message(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $bot = $this->bot();

        bot_helper::log_message($bot, 0, 'v3:agent-1:chat-1', 'record-1');
        $this->assertSame(0, $DB->count_records('local_fredkichat_log'));

        set_config('logenabled', 1, 'local_fredkichat');
        $this->assertSame('M-445faf904a86', bot_helper::log_message(
            $bot,
            0,
            'v3:agent-1:01a2800e-1a93-7135-972d-445faf904a86',
            'record-1'
        ));
        $this->assertSame('', bot_helper::log_message($bot, 0, 'v3:agent-1:01a2800e-1a93-7135-972d-445faf904a86', 'record-2'));
        $this->assertSame(['', '445faf904a86'], bot_helper::parse_log_search('[M-445faf904a86]'));
        $this->assertSame(['record-1', ''], bot_helper::parse_log_search(' record-1 '));
        $DB->delete_records('local_fredkichat_log');
        bot_helper::log_message($bot, 0, 'v3:agent-1:chat-1', 'record-1');
        $entry = $DB->get_record('local_fredkichat_log', []);
        $this->assertSame((int)$user->id, (int)$entry->userid);
        $this->assertSame('chat-1', $entry->chatid);
        $this->assertSame('record-1', $entry->recordid);

        $this->setGuestUser();
        bot_helper::log_message($bot, 0, 'v3:agent-1:chat-2', 'record-2');
        $this->assertSame(1, $DB->count_records('local_fredkichat_log'));
    }

    /**
     * Old entries are deleted; all entries are deleted when the log is switched off.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('logenabled', 1, 'local_fredkichat');
        set_config('logretention', 10, 'local_fredkichat');
        foreach ([time() - 20 * DAYSECS, time()] as $i => $time) {
            $DB->insert_record('local_fredkichat_log', (object)['userid' => 2, 'botid' => 1, 'chatid' => 'c' . $i,
                'recordid' => 'r' . $i, 'timecreated' => $time]);
        }
        (new task\cleanup_log())->execute();
        $this->assertSame(['c1'], array_values($DB->get_fieldset_select('local_fredkichat_log', 'chatid', '1 = 1')));
        set_config('logenabled', 0, 'local_fredkichat');
        (new task\cleanup_log())->execute();
        $this->assertSame(0, $DB->count_records('local_fredkichat_log'));
    }

    /**
     * The privacy API finds and deletes the log entries of a user.
     */
    public function test_privacy(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_fredkichat_log', (object)['userid' => $user->id, 'botid' => 1, 'chatid' => 'c',
            'recordid' => 'r', 'timecreated' => time()]);
        $contexts = privacy\provider::get_contexts_for_userid((int)$user->id);
        $this->assertCount(1, $contexts);
        privacy\provider::delete_data_for_user(new approved_contextlist($user, 'local_fredkichat', $contexts->get_contextids()));
        $this->assertSame(0, $DB->count_records('local_fredkichat_log'));
    }
}
