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

/**
 * Abuse log: look up who used a chatbot, by FredKI chat id or message id, or by chatbot and time.
 *
 * @package    local_fredkichat
 * @copyright  2026 lernsteine.com
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_fredkichat_log');
$context = context_system::instance();
require_capability('local/fredkichat:viewlog', $context);

$id = trim(optional_param('id', '', PARAM_RAW_TRIMMED));
$id = preg_replace('/[^0-9A-Za-z\-\[\]]/', '', $id);
$botid = optional_param('botid', 0, PARAM_INT);
$day = optional_param('day', '', PARAM_RAW_TRIMMED);
$search = optional_param('search', 0, PARAM_BOOL);

$PAGE->set_url(new moodle_url('/local/fredkichat/log.php'));
$title = get_string('abuselog', 'local_fredkichat');
$PAGE->set_title($title);
$PAGE->set_heading($title);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::div(get_string('abuselog_page', 'local_fredkichat'), 'mb-3');
if (!get_config('local_fredkichat', 'logenabled')) {
    echo $OUTPUT->notification(get_string('logdisabled', 'local_fredkichat'), 'warning');
}

$bots = $DB->get_records_menu('local_fredkichat_bots', null, 'name', 'id, name');
$botoptions = [0 => get_string('allbots', 'local_fredkichat')] + array_map('format_string', $bots);

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
    'class' => 'd-flex flex-wrap align-items-end mb-4', 'style' => 'gap: .75rem']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'search', 'value' => 1]);
echo html_writer::div(
    html_writer::label(get_string('logid', 'local_fredkichat'), 'fredkichat-log-id', true, ['class' => 'd-block']) .
    html_writer::empty_tag('input', ['type' => 'text', 'name' => 'id', 'id' => 'fredkichat-log-id', 'value' => $id,
        'size' => 40, 'class' => 'form-control'])
);
echo html_writer::div(
    html_writer::label(get_string('chatbot', 'local_fredkichat'), 'fredkichat-log-bot', true, ['class' => 'd-block']) .
    html_writer::select($botoptions, 'botid', $botid, false, ['id' => 'fredkichat-log-bot', 'class' => 'custom-select'])
);
echo html_writer::div(
    html_writer::label(get_string('logday', 'local_fredkichat'), 'fredkichat-log-day', true, ['class' => 'd-block']) .
    html_writer::empty_tag('input', ['type' => 'date', 'name' => 'day', 'id' => 'fredkichat-log-day', 'value' => $day,
        'class' => 'form-control'])
);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('search')]);
echo html_writer::end_tag('form');

if ($search) {
    $where = [];
    $params = [];
    if ($id !== '') {
        [$exact, $reference] = \local_fredkichat\bot_helper::parse_log_search($id);
        if ($reference !== '') {
            $where[] = $DB->sql_like('l.chatid', ':reference', false);
            $params['reference'] = '%' . $DB->sql_like_escape($reference);
        } else {
            $where[] = '(l.chatid = :chatid OR l.recordid = :recordid)';
            $params += ['chatid' => $exact, 'recordid' => $exact];
        }
    }
    if ($botid) {
        $where[] = 'l.botid = :botid';
        $params['botid'] = $botid;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        $start = make_timestamp(...array_map('intval', explode('-', $day)));
        $where[] = 'l.timecreated >= :start AND l.timecreated < :end';
        $params += ['start' => $start, 'end' => $start + DAYSECS];
    }
    if (!$where) {
        echo $OUTPUT->notification(get_string('logsearchempty', 'local_fredkichat'), 'info');
    } else {
        // Every lookup is kept in the Moodle log.
        \local_fredkichat\event\log_searched::create([
            'context' => $context,
            'other' => ['id' => $id, 'botid' => $botid, 'day' => $day],
        ])->trigger();

        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT l.*, $userfields
                  FROM {local_fredkichat_log} l
                  JOIN {user} u ON u.id = l.userid
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY l.timecreated DESC";
        $rows = $DB->get_records_sql($sql, $params, 0, 500);
        if (!$rows) {
            echo $OUTPUT->notification(get_string('lognothing', 'local_fredkichat'), 'info');
        } else {
            $table = new html_table();
            $table->head = [
                get_string('time'),
                get_string('user'),
                get_string('course'),
                get_string('chatbot', 'local_fredkichat'),
                get_string('logreference', 'local_fredkichat'),
                get_string('logchatid', 'local_fredkichat'),
                get_string('logrecordid', 'local_fredkichat'),
            ];
            foreach ($rows as $row) {
                $course = '';
                if ($row->courseid) {
                    $coursename = $DB->get_field('course', 'fullname', ['id' => $row->courseid]);
                    $course = $coursename !== false ? html_writer::link(new moodle_url(
                        '/course/view.php',
                        ['id' => $row->courseid]
                    ), format_string($coursename)) : (string)$row->courseid;
                }
                $table->data[] = [
                    userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                    html_writer::link(new moodle_url('/user/profile.php', ['id' => $row->userid]), fullname($row)),
                    $course,
                    format_string($bots[$row->botid] ?? (string)$row->botid),
                    html_writer::tag('code', \local_fredkichat\bot_helper::log_reference($row->chatid)),
                    html_writer::tag('code', s($row->chatid)),
                    html_writer::tag('code', s($row->recordid)),
                ];
            }
            echo html_writer::table($table);
        }
    }
}

echo $OUTPUT->footer();
