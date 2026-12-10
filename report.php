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
 * Teacher response matrix, summary tallies, export, and AI summary report.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\context\module as context_module;
use core\output\notification;
use core\url;
use mod_praisonslotpoll\ai_helper;
use mod_praisonslotpoll\manager;
use mod_praisonslotpoll\output\report_page;

$id = optional_param('id', 0, PARAM_INT);
$p = optional_param('p', 0, PARAM_INT);
$requestedgroup = optional_param('group', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

if ($id) {
    $cm = get_coursemodule_from_id('praisonslotpoll', $id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $instance = $DB->get_record('praisonslotpoll', ['id' => $cm->instance], '*', MUST_EXIST);
} else if ($p) {
    $instance = $DB->get_record('praisonslotpoll', ['id' => $p], '*', MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $instance->course], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('praisonslotpoll', $instance->id, $course->id, false, MUST_EXIST);
} else {
    throw new \moodle_exception('missingidandcmid', 'mod_praisonslotpoll');
}

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/praisonslotpoll:viewreport', $context);

$manager = manager::create_from_coursemodule($cm, $course, $instance);
$activegroup = data_submitted() ? $requestedgroup : (int)groups_get_activity_group($cm, true);
$groupid = $manager->get_effective_group_id((int)$USER->id, $activegroup);

$pageparams = ['id' => $cm->id];
if ($groupid > 0) {
    $pageparams['group'] = $groupid;
}
$pageurl = new url('/mod/praisonslotpoll/report.php', $pageparams);

if (data_submitted() && $action === 'aisummary') {
    require_sesskey();
    require_capability('mod/praisonslotpoll:confirm', $context);

    try {
        if (!ai_helper::is_available($context, (int)$USER->id)) {
            throw new \moodle_exception('error:aiunavailable', 'mod_praisonslotpoll');
        }
        $summary = ai_helper::summarize_availability($manager, (int)$USER->id, $groupid);
        if (!isset($SESSION->mod_praisonslotpoll_aisummary) || !is_array($SESSION->mod_praisonslotpoll_aisummary)) {
            $SESSION->mod_praisonslotpoll_aisummary = [];
        }
        $SESSION->mod_praisonslotpoll_aisummary[$cm->id] = $summary;
        redirect(
            $pageurl,
            get_string('aisummarygenerated', 'mod_praisonslotpoll'),
            null,
            notification::NOTIFY_INFO
        );
    } catch (\moodle_exception $ex) {
        redirect($pageurl, $ex->getMessage(), null, notification::NOTIFY_ERROR);
    }
}

$aisummary = '';
if (isset($SESSION->mod_praisonslotpoll_aisummary[$cm->id])) {
    $aisummary = (string)$SESSION->mod_praisonslotpoll_aisummary[$cm->id];
    unset($SESSION->mod_praisonslotpoll_aisummary[$cm->id]);
}

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_activity_record($instance);
$PAGE->set_title(format_string($instance->name) . ' - ' . get_string('report', 'mod_praisonslotpoll'));
$PAGE->set_heading(format_string($course->fullname));

$groupmenuurl = new url('/mod/praisonslotpoll/report.php', ['id' => $cm->id]);
$groupmenu = groups_print_activity_menu($cm, $groupmenuurl, true);

/** @var \mod_praisonslotpoll\output\renderer $renderer */
$renderer = $PAGE->get_renderer('mod_praisonslotpoll');
$renderable = new report_page($manager, (int)$USER->id, $groupid, $groupmenu, $aisummary);

echo $OUTPUT->header();
echo $renderer->render($renderable);
echo $OUTPUT->footer();
