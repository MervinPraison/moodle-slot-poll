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
 * Library of interface functions and constants for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Return if the plugin supports a given Moodle feature.
 *
 * @param string $feature Constant representing the feature.
 * @return mixed True if supported, false if not, string/const for purpose, or null if unknown.
 */
function praisonslotpoll_supports(string $feature) {
    if (defined('FEATURE_MOD_OTHERPURPOSE') && $feature === FEATURE_MOD_OTHERPURPOSE) {
        return MOD_PURPOSE_COMMUNICATION;
    }

    switch ($feature) {
        case FEATURE_GROUPS:
            return true;
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_COLLABORATION;
        case FEATURE_GRADE_HAS_GRADE:
            return false;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        default:
            return null;
    }
}

/**
 * Extract normalized slot payloads from a mod_form submission object.
 *
 * @param stdClass $data Form data object.
 * @return array List of normalized slot arrays.
 */
function praisonslotpoll_extract_slots_from_form(stdClass $data): array {
    // Allow direct programmatic slot arrays (e.g. from unit test generators).
    if (!empty($data->slots) && is_array($data->slots)) {
        return $data->slots;
    }

    $repeatcount = 0;
    if (isset($data->option_repeats)) {
        $repeatcount = (int) $data->option_repeats;
    } else if (!empty($data->timestart) && is_array($data->timestart)) {
        $repeatcount = count($data->timestart);
    }

    $slots = [];
    for ($i = 0; $i < $repeatcount; $i++) {
        $optionid = isset($data->optionid[$i]) ? (int) $data->optionid[$i] : 0;
        $enabled = !empty($data->optionenabled[$i]);
        $delete = !empty($data->optiondelete[$i]);

        if (!$enabled && $optionid === 0) {
            continue;
        }

        if (!$enabled && $optionid > 0) {
            $delete = true;
        }

        $slot = [
            'id' => $optionid,
            'timestart' => isset($data->timestart[$i]) ? (int) $data->timestart[$i] : 0,
            'timeend' => isset($data->timeend[$i]) ? (int) $data->timeend[$i] : 0,
            'label' => isset($data->optionlabel[$i]) ? trim((string) $data->optionlabel[$i]) : '',
            'location' => isset($data->optionlocation[$i]) ? trim((string) $data->optionlocation[$i]) : '',
            'maxvotes' => isset($data->optionmaxvotes[$i]) ? max(0, (int) $data->optionmaxvotes[$i]) : 0,
            'delete' => $delete,
        ];
        if (isset($data->optiongroupid[$i])) {
            $slot['groupid'] = max(0, (int) $data->optiongroupid[$i]);
        }
        $slots[] = $slot;
    }

    return $slots;
}

/**
 * Saves a new instance of mod_praisonslotpoll into the database.
 *
 * @param stdClass $data Submitted form data.
 * @param mod_praisonslotpoll_mod_form|null $mform Optional form instance.
 * @return int New instance ID.
 */
function praisonslotpoll_add_instance(stdClass $data, ?mod_praisonslotpoll_mod_form $mform = null): int {
    global $DB;

    $now = time();
    $record = new stdClass();
    $record->course = (int) $data->course;
    $record->name = (string) $data->name;
    $record->intro = isset($data->intro) ? (string) $data->intro : '';
    $record->introformat = isset($data->introformat) ? (int) $data->introformat : FORMAT_HTML;
    $record->allowmultiple = isset($data->allowmultiple) ? (int) !empty($data->allowmultiple) : 1;
    $record->allowretract = isset($data->allowretract) ? (int) !empty($data->allowretract) : 1;
    $record->maxvotesperoption = isset($data->maxvotesperoption) ? max(0, (int) $data->maxvotesperoption) : 0;
    $record->showresults = isset($data->showresults)
        ? (int) $data->showresults
        : \mod_praisonslotpoll\manager::SHOW_RESULTS_AFTER_VOTE;
    $record->publishnames = !empty($data->publishnames) ? 1 : 0;
    $record->closeat = !empty($data->closeat) ? (int) $data->closeat : 0;
    $record->confirmedoptionid = 0;
    $record->confirmedby = 0;
    $record->timeconfirmed = 0;
    $record->confirmnote = null;
    $record->calendareventid = 0;
    $record->createcalendar = isset($data->createcalendar) ? (int) !empty($data->createcalendar) : 1;
    $record->completionvote = !empty($data->completionvote) ? 1 : 0;
    $record->timecreated = $now;
    $record->timemodified = $now;

    $transaction = $DB->start_delegated_transaction();
    $record->id = (int) $DB->insert_record('praisonslotpoll', $record);

    $slots = praisonslotpoll_extract_slots_from_form($data);
    $sortorder = 0;
    foreach ($slots as $rawslot) {
        $slot = (array) $rawslot;
        if (!empty($slot['delete'])) {
            continue;
        }
        $timestart = (int) ($slot['timestart'] ?? 0);
        $timeend = (int) ($slot['timeend'] ?? 0);
        if ($timestart <= 0 || $timeend <= $timestart) {
            continue;
        }
        $label = isset($slot['label']) ? trim((string) $slot['label']) : '';
        $location = isset($slot['location']) ? trim((string) $slot['location']) : '';

        $option = (object) [
            'pollid' => $record->id,
            'timestart' => $timestart,
            'timeend' => $timeend,
            'label' => ($label !== '') ? $label : null,
            'location' => ($location !== '') ? $location : null,
            'maxvotes' => max(0, (int) ($slot['maxvotes'] ?? 0)),
            'groupid' => max(0, (int) ($slot['groupid'] ?? 0)),
            'sortorder' => $sortorder++,
            'isarchived' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $DB->insert_record('praisonslotpoll_options', $option);
    }

    $transaction->allow_commit();

    if (!empty($data->coursemodule)) {
        $completionexpected = !empty($data->completionexpected) ? (int) $data->completionexpected : null;
        \core_completion\api::update_completion_date_event(
            (int) $data->coursemodule,
            'praisonslotpoll',
            $record->id,
            $completionexpected
        );
    }

    return $record->id;
}

/**
 * Updates an instance of mod_praisonslotpoll in the database.
 *
 * @param stdClass $data Submitted form data.
 * @param mod_praisonslotpoll_mod_form|null $mform Optional form instance.
 * @return bool True on success.
 */
function praisonslotpoll_update_instance(stdClass $data, ?mod_praisonslotpoll_mod_form $mform = null): bool {
    global $DB;

    $id = (int) ($data->instance ?? $data->id);
    $existing = $DB->get_record('praisonslotpoll', ['id' => $id], '*', MUST_EXIST);

    $existing->name = (string) $data->name;
    $existing->intro = isset($data->intro) ? (string) $data->intro : $existing->intro;
    $existing->introformat = isset($data->introformat) ? (int) $data->introformat : (int) $existing->introformat;
    $existing->allowmultiple = !empty($data->allowmultiple) ? 1 : 0;
    $existing->allowretract = !empty($data->allowretract) ? 1 : 0;
    $existing->maxvotesperoption = isset($data->maxvotesperoption) ? max(0, (int) $data->maxvotesperoption) : 0;
    $existing->showresults = isset($data->showresults) ? (int) $data->showresults : (int) $existing->showresults;
    $existing->publishnames = !empty($data->publishnames) ? 1 : 0;
    $existing->closeat = !empty($data->closeat) ? (int) $data->closeat : 0;
    $existing->createcalendar = !empty($data->createcalendar) ? 1 : 0;
    $existing->completionvote = !empty($data->completionvote) ? 1 : 0;
    $existing->timemodified = time();

    $transaction = $DB->start_delegated_transaction();

    try {
        $DB->update_record('praisonslotpoll', $existing);

        $slots = praisonslotpoll_extract_slots_from_form($data);
        $hasformslots = isset($data->option_repeats) || isset($data->slots) || isset($data->timestart);
        $needsrefresh = !empty($existing->confirmedoptionid) && !empty($existing->calendareventid);
        if ($hasformslots || $needsrefresh) {
            $pollmanager = \mod_praisonslotpoll\manager::create_from_instance($id);
            if ($hasformslots) {
                $pollmanager->sync_options($slots);
            }
            if ($pollmanager->is_confirmed() && !empty($pollmanager->get_instance()->calendareventid)) {
                $pollmanager->refresh_confirmed_calendar_event();
            }
        }

        $transaction->allow_commit();
    } catch (\Throwable $e) {
        $transaction->rollback($e);
    }

    if (!empty($data->coursemodule)) {
        $completionexpected = !empty($data->completionexpected) ? (int) $data->completionexpected : null;
        \core_completion\api::update_completion_date_event(
            (int) $data->coursemodule,
            'praisonslotpoll',
            $id,
            $completionexpected
        );
    }

    return true;
}

/**
 * Removes an instance of mod_praisonslotpoll from the database.
 *
 * @param int $id Instance ID.
 * @return bool True if deleted, false if instance did not exist.
 */
function praisonslotpoll_delete_instance(int $id): bool {
    global $CFG, $DB;

    $poll = $DB->get_record('praisonslotpoll', ['id' => $id]);
    if (!$poll) {
        return false;
    }

    require_once($CFG->dirroot . '/calendar/lib.php');

    $transaction = $DB->start_delegated_transaction();

    if (!empty($poll->calendareventid)) {
        $eventrec = $DB->get_record('event', [
            'id' => (int) $poll->calendareventid,
            'modulename' => 'praisonslotpoll',
            'instance' => $poll->id,
        ]);
        if ($eventrec) {
            $event = \calendar_event::load($eventrec);
            if ($event) {
                $event->delete();
            }
        }
    }

    $events = $DB->get_records('event', ['modulename' => 'praisonslotpoll', 'instance' => $poll->id]);
    foreach ($events as $eventrecord) {
        $event = \calendar_event::load($eventrecord);
        if ($event) {
            $event->delete();
        }
    }

    $DB->delete_records('praisonslotpoll_notifs', ['pollid' => $id]);
    $DB->delete_records('praisonslotpoll_votes', ['pollid' => $id]);
    $DB->delete_records('praisonslotpoll_options', ['pollid' => $id]);
    $DB->delete_records('praisonslotpoll', ['id' => $id]);

    $transaction->allow_commit();

    return true;
}

/**
 * Given a course_module object, returns cached_cm_info with extra display and completion data.
 *
 * @param stdClass $coursemodule The course_modules record.
 * @return cached_cm_info|null
 */
function praisonslotpoll_get_coursemodule_info($coursemodule): ?cached_cm_info {
    global $DB;

    $fields = 'id, name, intro, introformat, closeat, confirmedoptionid, timeconfirmed, completionvote';
    $poll = $DB->get_record('praisonslotpoll', ['id' => $coursemodule->instance], $fields);
    if (!$poll) {
        return null;
    }

    $result = new cached_cm_info();
    $result->name = $poll->name;

    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('praisonslotpoll', $poll, $coursemodule->id, false);
    }

    if (!empty($poll->closeat)) {
        $result->customdata['closeat'] = (int) $poll->closeat;
    }
    if (!empty($poll->confirmedoptionid)) {
        $result->customdata['confirmedoptionid'] = (int) $poll->confirmedoptionid;
    }
    if (!empty($poll->timeconfirmed)) {
        $result->customdata['timeconfirmed'] = (int) $poll->timeconfirmed;
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionvote'] = (int) $poll->completionvote;
    }

    return $result;
}

/**
 * Add mod_praisonslotpoll elements to the course reset form.
 *
 * @param MoodleQuickForm $mform The course reset form.
 * @return void
 */
function praisonslotpoll_reset_course_form_definition(MoodleQuickForm $mform): void {
    $mform->addElement('header', 'praisonslotpollheader', get_string('modulenameplural', 'mod_praisonslotpoll'));
    $mform->addElement(
        'checkbox',
        'reset_praisonslotpoll_votes',
        get_string('resetvotes', 'mod_praisonslotpoll')
    );
}

/**
 * Course reset form default values.
 *
 * @param stdClass $course The course being reset.
 * @return array
 */
function praisonslotpoll_reset_course_form_defaults(stdClass $course): array {
    return ['reset_praisonslotpoll_votes' => 1];
}

/**
 * Actual implementation of the reset course functionality for mod_praisonslotpoll.
 *
 * @param stdClass $data The reset form submission data.
 * @return array Status entries describing actions performed.
 */
function praisonslotpoll_reset_userdata(stdClass $data): array {
    global $CFG, $DB;

    $status = [];
    if (empty($data->reset_praisonslotpoll_votes)) {
        return $status;
    }

    $polls = $DB->get_records('praisonslotpoll', ['course' => $data->courseid]);
    if (!empty($polls)) {
        require_once($CFG->dirroot . '/calendar/lib.php');

        $pollids = array_keys($polls);
        [$insql, $inparams] = $DB->get_in_or_equal($pollids, SQL_PARAMS_NAMED, 'poll');

        $transaction = $DB->start_delegated_transaction();

        $DB->delete_records_select('praisonslotpoll_votes', "pollid {$insql}", $inparams);
        $DB->delete_records_select('praisonslotpoll_notifs', "pollid {$insql}", $inparams);

        $now = time();
        foreach ($polls as $poll) {
            if (!empty($poll->calendareventid)) {
                $eventrec = $DB->get_record('event', [
                    'id' => (int) $poll->calendareventid,
                    'modulename' => 'praisonslotpoll',
                    'instance' => $poll->id,
                ]);
                if ($eventrec) {
                    $event = \calendar_event::load($eventrec);
                    if ($event) {
                        $event->delete();
                    }
                }
            }
            $events = $DB->get_records('event', [
                'modulename' => 'praisonslotpoll',
                'instance' => $poll->id,
            ]);
            foreach ($events as $eventrecord) {
                $event = \calendar_event::load($eventrecord);
                if ($event) {
                    $event->delete();
                }
            }

            $poll->confirmedoptionid = 0;
            $poll->confirmedby = 0;
            $poll->timeconfirmed = 0;
            $poll->confirmnote = null;
            $poll->calendareventid = 0;
            $poll->timemodified = $now;
            $DB->update_record('praisonslotpoll', $poll);
        }

        $transaction->allow_commit();
    }

    $status[] = [
        'component' => get_string('modulenameplural', 'mod_praisonslotpoll'),
        'item' => get_string('resetvotes', 'mod_praisonslotpoll'),
        'error' => false,
    ];

    return $status;
}

/**
 * Determine whether a calendar event belonging to mod_praisonslotpoll is visible to a user.
 *
 * @param calendar_event $event The calendar event.
 * @param int $userid User ID (0 for current user).
 * @return bool
 */
function mod_praisonslotpoll_core_calendar_is_event_visible(calendar_event $event, int $userid = 0): bool {
    global $USER;

    if (!$userid) {
        $userid = (int) $USER->id;
    }

    if (empty($event->courseid) || empty($event->instance)) {
        return false;
    }

    try {
        $modinfo = get_fast_modinfo((int) $event->courseid, $userid);
        $cm = $modinfo->instances['praisonslotpoll'][$event->instance] ?? null;
    } catch (\Throwable $e) {
        return false;
    }

    if (!$cm || !$cm->uservisible) {
        return false;
    }

    $context = \core\context\module::instance((int) $cm->id);
    if (!has_capability('mod/praisonslotpoll:view', $context, $userid)) {
        return false;
    }

    $canaccessall = has_capability('moodle/site:accessallgroups', $context, $userid);
    if (!empty($event->groupid)) {
        if (!$canaccessall && !groups_is_member((int) $event->groupid, $userid)) {
            return false;
        }
    } else {
        $groupmode = (int) groups_get_activity_groupmode($cm);
        if ($groupmode === SEPARATEGROUPS && !$canaccessall) {
            $usergroups = groups_get_all_groups((int) $event->courseid, $userid, $cm->groupingid);
            if (empty($usergroups)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Provide calendar action item for confirmed slot events on the Timeline / Dashboard.
 *
 * @param calendar_event $event The calendar event.
 * @param \core_calendar\action_factory $factory The action factory.
 * @param int $userid User ID (0 for current user).
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function mod_praisonslotpoll_core_calendar_provide_event_action(
    calendar_event $event,
    \core_calendar\action_factory $factory,
    int $userid = 0
) {
    global $CFG, $USER;

    if (!$userid) {
        $userid = (int) $USER->id;
    }

    if (!mod_praisonslotpoll_core_calendar_is_event_visible($event, $userid)) {
        return null;
    }

    try {
        $modinfo = get_fast_modinfo((int) $event->courseid, $userid);
        $cm = $modinfo->instances['praisonslotpoll'][$event->instance] ?? null;
    } catch (\Throwable $e) {
        return null;
    }

    if (!$cm) {
        return null;
    }

    $completionexpectedtype = defined('\core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED')
        ? \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED
        : 'expectcompletionon';

    if ($event->eventtype === $completionexpectedtype) {
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($modinfo->get_course());
        $completiondata = $completion->get_data($cm, false, $userid);
        if ((int) $completiondata->completionstate !== COMPLETION_INCOMPLETE) {
            return null;
        }
    }

    $urlparams = ['id' => (int) $cm->id];
    if (!empty($event->groupid) && (int) $event->groupid > 0) {
        $urlparams['group'] = (int) $event->groupid;
    }

    return $factory->create_instance(
        get_string('viewpoll', 'mod_praisonslotpoll'),
        new \core\url('/mod/praisonslotpoll/view.php', $urlparams),
        1,
        true
    );
}

/**
 * Checks if a scale is being used by a given instance of mod_praisonslotpoll.
 *
 * @param int $id Instance ID.
 * @param int $scaleid Scale ID.
 * @return bool Always false (activity has no grades).
 */
function praisonslotpoll_scale_used($id, $scaleid): bool {
    return false;
}

/**
 * Checks if a scale is being used by any instance of mod_praisonslotpoll.
 *
 * @param int $scaleid Scale ID.
 * @return bool Always false (activity has no grades).
 */
function praisonslotpoll_scale_used_anywhere($scaleid): bool {
    return false;
}
