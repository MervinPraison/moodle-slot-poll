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
 * List all PraisonAI Slot Poll activities in a course.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\context\course as context_course;
use core\url;
use mod_praisonslotpoll\event\course_module_instance_list_viewed;

$courseid = required_param('id', PARAM_INT);

// Moodle 5.0+ redirects to the unified course activity overview page.
if (class_exists(\core_courseformat\activityoverviewbase::class)) {
    \core_courseformat\activityoverviewbase::redirect_to_overview_page($courseid, 'praisonslotpoll');
}

// Moodle 4.5 LTS fallback listing table.
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

require_login($course);

$coursecontext = context_course::instance($course->id);

$event = course_module_instance_list_viewed::create([
    'context' => $coursecontext,
]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$strplural = get_string('modulenameplural', 'mod_praisonslotpoll');

$PAGE->set_url(new url('/mod/praisonslotpoll/index.php', ['id' => $course->id]));
$PAGE->set_context($coursecontext);
$PAGE->set_title(format_string($course->shortname) . ': ' . $strplural);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

echo $OUTPUT->header();
echo $OUTPUT->heading($strplural);

$polls = get_all_instances_in_course('praisonslotpoll', $course);
if (empty($polls)) {
    notice(
        get_string('thereareno', 'moodle', $strplural),
        new url('/course/view.php', ['id' => $course->id])
    );
}

$usesections = course_format_uses_sections($course->format);

$table = new \html_table();
$table->attributes['class'] = 'generaltable mod_index';

if ($usesections) {
    $strsectionname = get_string('sectionname', 'format_' . $course->format);
    $table->head = [
        $strsectionname,
        get_string('name'),
        get_string('pollstatus', 'mod_praisonslotpoll'),
    ];
    $table->align = ['center', 'left', 'left'];
} else {
    $table->head = [
        get_string('name'),
        get_string('pollstatus', 'mod_praisonslotpoll'),
    ];
    $table->align = ['left', 'left'];
}

$now = time();
foreach ($polls as $poll) {
    $linkattributes = [];
    if (!$poll->visible) {
        $linkattributes['class'] = 'dimmed';
    }
    $link = \html_writer::link(
        new url('/mod/praisonslotpoll/view.php', ['id' => $poll->coursemodule]),
        format_string($poll->name, true, ['context' => $coursecontext]),
        $linkattributes
    );

    if (!empty($poll->confirmedoptionid)) {
        $status = get_string('statusconfirmed', 'mod_praisonslotpoll');
    } else if (!empty($poll->closeat) && (int)$poll->closeat <= $now) {
        $status = get_string('statusclosed', 'mod_praisonslotpoll');
    } else {
        $status = get_string('statusopen', 'mod_praisonslotpoll');
    }

    if ($usesections) {
        $table->data[] = [get_section_name($course, $poll->section), $link, $status];
    } else {
        $table->data[] = [$link, $status];
    }
}

echo \html_writer::table($table);
echo $OUTPUT->footer();
