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

namespace local_fredkichat\task;

/**
 * Deletes entries of the abuse log after the retention period (and all of them when the log is switched off).
 *
 * @package    local_fredkichat
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_log extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanuplog', 'local_fredkichat');
    }

    /**
     * Delete old entries.
     */
    public function execute(): void {
        global $DB;
        if (!get_config('local_fredkichat', 'logenabled')) {
            $DB->delete_records('local_fredkichat_log');
            return;
        }
        $days = max(1, (int)get_config('local_fredkichat', 'logretention') ?: 180);
        $DB->delete_records_select('local_fredkichat_log', 'timecreated < ?', [time() - $days * DAYSECS]);
    }
}
