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

/**
 * Tests of the chatbot helper.
 *
 * @package    local_fredkichat
 * @category   test
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_fredkichat\bot_helper
 */
final class bot_helper_test extends \advanced_testcase {
    /**
     * An agent that already has a design keeps it; no second design is created.
     */
    public function test_ensure_bot_for_existing_agent(): void {
        global $DB;
        $this->resetAfterTest();
        $id = $DB->insert_record('local_fredkichat_bots', (object)array_merge(bot_helper::COLOURS, [
            'agentid' => 'agent-1', 'owneruserid' => 2, 'name' => 'Design', 'token' => 'abc',
            'timecreated' => time(), 'timemodified' => time(),
        ]));
        $this->assertSame((int)$id, bot_helper::ensure_bot_for_agent('agent-1', 'Agent'));
        $this->assertSame(1, $DB->count_records('local_fredkichat_bots', ['agentid' => 'agent-1']));
    }

    /**
     * Without a FredKI connection no standard design can be created.
     */
    public function test_ensure_bot_needs_connection(): void {
        $this->resetAfterTest();
        $this->expectException(\moodle_exception::class);
        bot_helper::ensure_bot_for_agent('agent-2', 'Agent');
    }

    /**
     * The upload setting is read from the start node of a workflow; without it nothing can be attached.
     */
    public function test_find_upload_setting(): void {
        $workflow = ['work_flow' => ['nodes' => [['type' => 'base-node', 'properties' => ['node_data' => [
            'file_upload_enable' => true,
            'file_upload_setting' => ['image' => true, 'document' => false, 'maxFiles' => 2, 'fileLimit' => 10],
        ]]]]]];
        $setting = admin_client::find_upload_setting($workflow);
        $this->assertTrue($setting['enabled']);
        $this->assertTrue($setting['image']);
        $this->assertFalse($setting['document']);
        $this->assertSame(2, $setting['maxfiles']);
        $this->assertSame(10, $setting['maxmb']);
        $this->assertFalse(admin_client::find_upload_setting(['name' => 'Simple agent'])['enabled']);
        $this->assertTrue(bot_helper::is_image_name('Screenshot.PNG'));
        $this->assertFalse(bot_helper::is_image_name('notes.pdf'));
    }
}
