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
 * Main participant and teacher view for PraisonAI Slot Poll.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use core\context\module as context_module;
use core\output\notification;
use core\url;
use mod_praisonslotpoll\ai_helper;
use mod_praisonslotpoll\event\course_module_viewed;
use mod_praisonslotpoll\manager;
use mod_praisonslotpoll\output\view_page;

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
require_capability('mod/praisonslotpoll:view', $context);

$manager = manager::create_from_coursemodule($cm, $course, $instance);
$activegroup = data_submitted() ? $requestedgroup : (int)groups_get_activity_group($cm, true);
$groupid = $manager->get_effective_group_id((int)$USER->id, $activegroup);

$pageparams = ['id' => $cm->id];
if ($groupid > 0) {
    $pageparams['group'] = $groupid;
}
$pageurl = new url('/mod/praisonslotpoll/view.php', $pageparams);

// Handle state-changing POST actions with sesskey validation and Post-Redirect-Get.
if (data_submitted() && $action !== '') {
    require_sesskey();

    try {
        if ($action === 'vote') {
            require_capability('mod/praisonslotpoll:vote', $context);
            $optionids = optional_param_array('optionids', [], PARAM_INT);
            $selected = $manager->cast_votes((int)$USER->id, $optionids, $groupid);
            $messagekey = $selected === [] ? 'voteretracted' : 'votesaved';
            redirect(
                $pageurl,
                get_string($messagekey, 'mod_praisonslotpoll'),
                null,
                notification::NOTIFY_SUCCESS
            );
        } else if ($action === 'retract') {
            require_capability('mod/praisonslotpoll:vote', $context);
            $manager->retract_votes((int)$USER->id);
            redirect(
                $pageurl,
                get_string('voteretracted', 'mod_praisonslotpoll'),
                null,
                notification::NOTIFY_SUCCESS
            );
        } else if ($action === 'confirm') {
            require_capability('mod/praisonslotpoll:confirm', $context);
            $confirmoptionid = required_param('confirmoptionid', PARAM_INT);
            $confirmnote = optional_param('confirmnote', '', PARAM_TEXT);
            $createcalendar = (bool)optional_param('createcalendar', 1, PARAM_BOOL);
            $notifyparticipants = (bool)optional_param('notifyparticipants', 1, PARAM_BOOL);

            $manager->confirm_slot(
                $confirmoptionid,
                (int)$USER->id,
                $confirmnote,
                $createcalendar,
                $notifyparticipants,
                $groupid
            );
            redirect(
                $pageurl,
                get_string('slotconfirmed', 'mod_praisonslotpoll'),
                null,
                notification::NOTIFY_SUCCESS
            );
        } else if ($action === 'reopen') {
            require_capability('mod/praisonslotpoll:confirm', $context);
            $manager->reopen_poll((int)$USER->id, $groupid);
            redirect(
                $pageurl,
                get_string('pollreopened', 'mod_praisonslotpoll'),
                null,
                notification::NOTIFY_SUCCESS
            );
        } else if ($action === 'aidraft') {
            require_capability('mod/praisonslotpoll:confirm', $context);
            if (!ai_helper::is_available($context, (int)$USER->id)) {
                throw new \moodle_exception('error:aiunavailable', 'mod_praisonslotpoll');
            }
            $confirmoptionid = required_param('confirmoptionid', PARAM_INT);
            $draft = ai_helper::draft_confirmation_note($manager, $confirmoptionid, (int)$USER->id, $groupid);
            if (!isset($SESSION->mod_praisonslotpoll_aidraft) || !is_array($SESSION->mod_praisonslotpoll_aidraft)) {
                $SESSION->mod_praisonslotpoll_aidraft = [];
            }
            $SESSION->mod_praisonslotpoll_aidraft[$cm->id] = [
                'text' => $draft,
                'optionid' => $confirmoptionid,
            ];
            redirect(
                $pageurl,
                get_string('aidraftgenerated', 'mod_praisonslotpoll'),
                null,
                notification::NOTIFY_INFO
            );
        }
    } catch (\moodle_exception $ex) {
        redirect($pageurl, $ex->getMessage(), null, notification::NOTIFY_ERROR);
    }
}

// Consume one-time AI draft if present in session.
$aidraft = '';
$selectedconfirmid = 0;
if (isset($SESSION->mod_praisonslotpoll_aidraft[$cm->id])) {
    $stored = $SESSION->mod_praisonslotpoll_aidraft[$cm->id];
    $aidraft = (string)($stored['text'] ?? '');
    $selectedconfirmid = (int)($stored['optionid'] ?? 0);
    unset($SESSION->mod_praisonslotpoll_aidraft[$cm->id]);
}

// Trigger course module viewed event and update completion state.
$event = course_module_viewed::create([
    'objectid' => $instance->id,
    'context' => $context,
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('praisonslotpoll', $instance);
$event->trigger();

$completion = new \completion_info($course);
$completion->set_module_viewed($cm);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_activity_record($instance);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('limitedwidth');
$PAGE->requires->js_call_amd('mod_praisonslotpoll/poll', 'init');

$groupmenuurl = new url('/mod/praisonslotpoll/view.php', ['id' => $cm->id]);
$groupmenu = groups_print_activity_menu($cm, $groupmenuurl, true);

/** @var \mod_praisonslotpoll\output\renderer $renderer */
$renderer = $PAGE->get_renderer('mod_praisonslotpoll');
$renderable = new view_page(
    $manager,
    (int)$USER->id,
    $groupid,
    $groupmenu,
    $aidraft,
    $selectedconfirmid
);

echo $OUTPUT->header();
echo $renderer->render($renderable);
echo $OUTPUT->footer();
