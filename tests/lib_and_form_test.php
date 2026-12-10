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

declare(strict_types=1);

namespace mod_praisonslotpoll;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/praisonslotpoll/lib.php');
require_once($CFG->dirroot . '/mod/praisonslotpoll/mod_form.php');
require_once($CFG->dirroot . '/calendar/lib.php');
require_once($CFG->libdir . '/completionlib.php');

use calendar_event;
use core_calendar\action_factory;
use core_calendar\local\event\entities\action_interface;
use mod_praisonslotpoll_mod_form;
use stdClass;

/**
 * Tests for mod_praisonslotpoll lib.php callbacks, update instance, and mod_form validation.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll_mod_form::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('praisonslotpoll_supports')]
#[\PHPUnit\Framework\Attributes\CoversFunction('praisonslotpoll_scale_used')]
#[\PHPUnit\Framework\Attributes\CoversFunction('praisonslotpoll_scale_used_anywhere')]
#[\PHPUnit\Framework\Attributes\CoversFunction('praisonslotpoll_update_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_praisonslotpoll_core_calendar_is_event_visible')]
#[\PHPUnit\Framework\Attributes\CoversFunction('mod_praisonslotpoll_core_calendar_provide_event_action')]
final class lib_and_form_test extends \advanced_testcase {
    /**
     * Build a mod_praisonslotpoll_mod_form instance for an existing poll record.
     *
     * @param stdClass $course Course record.
     * @param stdClass $poll Poll record with cmid.
     * @return mod_praisonslotpoll_mod_form
     */
    private function create_edit_form(stdClass $course, stdClass $poll): mod_praisonslotpoll_mod_form {
        global $DB, $PAGE;

        $cm = get_coursemodule_from_id('praisonslotpoll', (int) $poll->cmid, (int) $course->id, false, MUST_EXIST);
        $module = $DB->get_record('modules', ['name' => 'praisonslotpoll'], '*', MUST_EXIST);

        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/modedit.php', ['update' => (int) $cm->id]);
        $PAGE->set_course($course);
        $PAGE->set_cm($cm, $course);

        $current = clone $poll;
        $current->coursemodule = (int) $cm->id;
        $current->instance = (int) $poll->id;
        $current->section = (int) $cm->section;
        $current->module = (int) $module->id;
        $current->modulename = 'praisonslotpoll';
        $current->update = (int) $cm->id;

        return new mod_praisonslotpoll_mod_form($current, 0, $cm, $course);
    }

    /**
     * Test praisonslotpoll_supports(), praisonslotpoll_scale_used(), and praisonslotpoll_scale_used_anywhere().
     */
    public function test_supports_and_scale_callbacks(): void {
        $this->assertTrue(praisonslotpoll_supports(FEATURE_GROUPS));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_GROUPINGS));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_SHOW_DESCRIPTION));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertTrue(praisonslotpoll_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertSame(MOD_PURPOSE_COLLABORATION, praisonslotpoll_supports(FEATURE_MOD_PURPOSE));
        $this->assertFalse(praisonslotpoll_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertFalse(praisonslotpoll_supports(FEATURE_GRADE_OUTCOMES));
        $this->assertNull(praisonslotpoll_supports('unknown_feature_constant'));

        if (defined('FEATURE_MOD_OTHERPURPOSE')) {
            $this->assertSame(MOD_PURPOSE_COMMUNICATION, praisonslotpoll_supports(FEATURE_MOD_OTHERPURPOSE));
        }

        $this->assertFalse(praisonslotpoll_scale_used(1, 1));
        $this->assertFalse(praisonslotpoll_scale_used_anywhere(1));
    }

    /**
     * Test calendar visibility and action callbacks via component_callback() including SEPARATEGROUPS and completion.
     */
    public function test_calendar_visibility_and_action_callbacks(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $CFG->enablecompletion = 1;

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course([
            'groupmode' => SEPARATEGROUPS,
            'groupmodeforce' => 1,
            'enablecompletion' => 1,
        ]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');
        $studentnone = $gen->create_and_enrol($course, 'student');
        $outsider = $gen->create_user();

        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            [
                'course' => $course->id,
                'name' => 'Calendar Callback Poll',
                'completionvote' => 1,
                'slots' => [],
            ],
            [
                'groupmode' => SEPARATEGROUPS,
                'completion' => COMPLETION_TRACKING_AUTOMATIC,
            ]
        );
        $opta = $plugingen->create_option((int) $poll->id, [
            'label' => 'Group A Session',
            'groupid' => (int) $groupa->id,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $confirmed = $manager->confirm_slot((int) $opta->id, (int) $teacher->id, 'Bring workbook', true, false, (int) $groupa->id);
        $eventrec = $DB->get_record('event', ['id' => $confirmed->calendareventid], '*', MUST_EXIST);
        $calevent = calendar_event::load($eventrec);
        $factory = new action_factory();

        // 1. User without mod/praisonslotpoll:view (outsider) cannot see event or receive action.
        $this->assertFalse(component_callback(
            'mod_praisonslotpoll',
            'core_calendar_is_event_visible',
            [$calevent, (int) $outsider->id]
        ));
        $this->assertNull(component_callback(
            'mod_praisonslotpoll',
            'core_calendar_provide_event_action',
            [$calevent, $factory, (int) $outsider->id]
        ));

        // 2. Wrong group (Group B) and ungrouped student cannot see Group A event in SEPARATEGROUPS.
        foreach ([$studentb, $studentnone] as $blocked) {
            $this->assertFalse(component_callback(
                'mod_praisonslotpoll',
                'core_calendar_is_event_visible',
                [$calevent, (int) $blocked->id]
            ));
            $this->assertNull(component_callback(
                'mod_praisonslotpoll',
                'core_calendar_provide_event_action',
                [$calevent, $factory, (int) $blocked->id]
            ));
        }

        // 3. Group A member and teacher can see event and receive a valid action_interface with group URL param.
        foreach ([$studenta, $teacher] as $allowed) {
            $this->assertTrue(component_callback(
                'mod_praisonslotpoll',
                'core_calendar_is_event_visible',
                [$calevent, (int) $allowed->id]
            ));
            $action = component_callback(
                'mod_praisonslotpoll',
                'core_calendar_provide_event_action',
                [$calevent, $factory, (int) $allowed->id]
            );
            $this->assertInstanceOf(action_interface::class, $action);
            $this->assertSame(get_string('viewpoll', 'mod_praisonslotpoll'), $action->get_name());
            $this->assertSame(1, $action->get_item_count());
            $this->assertTrue($action->is_actionable());
            $this->assertSame((string) $groupa->id, $action->get_url()->get_param('group'));
        }

        // 4. Course-level event (groupid=0) in SEPARATEGROUPS is still hidden from ungrouped student.
        $manager->reopen_poll((int) $teacher->id);
        $completiontype = defined('\core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED')
            ? \core_completion\api::COMPLETION_EVENT_TYPE_DATE_COMPLETION_EXPECTED
            : 'expectcompletionon';
        $expectevent = calendar_event::create((object) [
            'name' => 'Expected completion',
            'description' => '',
            'format' => FORMAT_HTML,
            'courseid' => (int) $course->id,
            'groupid' => 0,
            'userid' => 0,
            'modulename' => 'praisonslotpoll',
            'instance' => (int) $poll->id,
            'eventtype' => $completiontype,
            'type' => CALENDAR_EVENT_TYPE_ACTION,
            'timestart' => time() + DAYSECS,
            'timesort' => time() + DAYSECS,
            'timeduration' => 0,
            'visible' => 1,
        ], false);

        $this->assertFalse(component_callback(
            'mod_praisonslotpoll',
            'core_calendar_is_event_visible',
            [$expectevent, (int) $studentnone->id]
        ));

        // 5. expectcompletionon returns action_interface while studentA is incomplete, and null once completed!
        $beforeaction = component_callback(
            'mod_praisonslotpoll',
            'core_calendar_provide_event_action',
            [$expectevent, $factory, (int) $studenta->id]
        );
        $this->assertInstanceOf(action_interface::class, $beforeaction);

        $manager->cast_votes((int) $studenta->id, [(int) $opta->id], (int) $groupa->id);

        $afteraction = component_callback(
            'mod_praisonslotpoll',
            'core_calendar_provide_event_action',
            [$expectevent, $factory, (int) $studenta->id]
        );
        $this->assertNull($afteraction);
    }

    /**
     * Test praisonslotpoll_update_instance() preserves optiongroupid and refreshes confirmed calendar event title/location.
     */
    public function test_update_instance_preserves_optiongroupid_and_refreshes_calendar_event(): void {
        global $DB;

        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'Original Poll Name', 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $opta = $plugingen->create_option((int) $poll->id, [
            'label' => 'Original Slot',
            'location' => 'Room 100',
            'groupid' => (int) $groupa->id,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $confirmed = $manager->confirm_slot((int) $opta->id, (int) $teacher->id, 'Bring laptop', true, false, (int) $groupa->id);

        // Simulate mod_form submission updating poll title, slot label, and location while passing optiongroupid.
        $update = (object) [
            'instance' => (int) $poll->id,
            'coursemodule' => (int) $poll->cmid,
            'name' => 'Updated Poll Title',
            'intro' => '<p>Updated intro</p>',
            'introformat' => FORMAT_HTML,
            'allowmultiple' => 1,
            'allowretract' => 1,
            'maxvotesperoption' => 0,
            'showresults' => manager::SHOW_RESULTS_AFTER_VOTE,
            'publishnames' => 0,
            'closeat' => 0,
            'createcalendar' => 1,
            'completionvote' => 0,
            'option_repeats' => 1,
            'optionid' => [(int) $opta->id],
            'optiongroupid' => [(int) $groupa->id],
            'optionenabled' => [1],
            'optiondelete' => [0],
            'timestart' => [(int) $opta->timestart],
            'timeend' => [(int) $opta->timeend],
            'optionlabel' => ['Renamed Slot'],
            'optionlocation' => ['Main Hall 202'],
            'optionmaxvotes' => [0],
        ];

        $this->assertTrue(praisonslotpoll_update_instance($update));

        // Option groupid must be preserved and label/location updated.
        $optupdated = $DB->get_record('praisonslotpoll_options', ['id' => $opta->id], '*', MUST_EXIST);
        $this->assertSame((int) $groupa->id, (int) $optupdated->groupid);
        $this->assertSame('Renamed Slot', $optupdated->label);
        $this->assertSame('Main Hall 202', $optupdated->location);

        // Linked calendar event title and location must be refreshed while retaining groupid.
        $calevent = $DB->get_record('event', ['id' => $confirmed->calendareventid], '*', MUST_EXIST);
        $this->assertSame('Updated Poll Title: Renamed Slot', $calevent->name);
        $this->assertSame('Main Hall 202', $calevent->location);
        $this->assertSame((int) $groupa->id, (int) $calevent->groupid);
    }

    /**
     * Test mod_form validation rules and completion_rule_enabled() with suffix.
     */
    public function test_mod_form_validation_and_completion_rule_suffix(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $poll = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Validation Poll']);
        $manager = manager::create_from_instance((int) $poll->id);
        $options = array_values($manager->get_options());
        $opt1 = $options[0];
        $opt2 = $options[1];

        // Two students vote on opt2 so current vote count is 2; teacher confirms opt1.
        $manager->cast_votes((int) $student1->id, [(int) $opt2->id]);
        $manager->cast_votes((int) $student2->id, [(int) $opt2->id]);
        $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, '', false, false);

        $form = $this->create_edit_form($course, $poll);

        $basedata = [
            'modulename' => 'praisonslotpoll',
            'instance' => (int) $poll->id,
            'coursemodule' => (int) $poll->cmid,
            'cmidnumber' => '',
            'availabilityconditionsjson' => '{"op":"&","c":[],"showc":[]}',
            'name' => 'Validation Poll',
            'maxvotesperoption' => 0,
            'option_repeats' => 2,
            'optionid' => [(int) $opt1->id, (int) $opt2->id],
            'optionenabled' => [1, 1],
            'optiondelete' => [0, 0],
            'timestart' => [(int) $opt1->timestart, (int) $opt2->timestart],
            'timeend' => [(int) $opt1->timeend, (int) $opt2->timeend],
            'optionlabel' => ['Slot 1', 'Slot 2'],
            'optionlocation' => ['Room 1', 'Room 2'],
            'optionmaxvotes' => [0, 0],
        ];

        // 1. Valid payload passes with zero errors.
        $this->assertSame([], $form->validation($basedata, []));

        // 2. Blocking confirmed slot deletion via optiondelete=1.
        $delconfirmed = $basedata;
        $delconfirmed['optiondelete'][0] = 1;
        $errors = $form->validation($delconfirmed, []);
        $this->assertArrayHasKey('optiondelete[0]', $errors);
        $this->assertSame(get_string('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll'), $errors['optiondelete[0]']);

        // 3. Blocking confirmed slot deletion via unchecking optionenabled.
        $disableconfirmed = $basedata;
        $disableconfirmed['optionenabled'][0] = 0;
        $errors = $form->validation($disableconfirmed, []);
        $this->assertArrayHasKey('optionenabled[0]', $errors);
        $this->assertSame(get_string('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll'), $errors['optionenabled[0]']);

        // 4. Blocking per-slot maxvotes lower than current vote count (2).
        $lowslotmax = $basedata;
        $lowslotmax['optionmaxvotes'][1] = 1;
        $errors = $form->validation($lowslotmax, []);
        $this->assertArrayHasKey('optionmaxvotes[1]', $errors);
        $this->assertSame(get_string('error:maxvotesbelowcurrent', 'mod_praisonslotpoll', 2), $errors['optionmaxvotes[1]']);

        // 5. Blocking global maxvotesperoption lower than current vote count (2).
        $lowglobalmax = $basedata;
        $lowglobalmax['maxvotesperoption'] = 1;
        $errors = $form->validation($lowglobalmax, []);
        $this->assertArrayHasKey('maxvotesperoption', $errors);
        $this->assertSame(get_string('error:maxvotesbelowcurrent', 'mod_praisonslotpoll', 2), $errors['maxvotesperoption']);

        // 6. Blocking timestart <= 0.
        $badstart = $basedata;
        $badstart['timestart'][1] = 0;
        $errors = $form->validation($badstart, []);
        $this->assertArrayHasKey('timestart[1]', $errors);
        $this->assertSame(get_string('error:invalidtimestart', 'mod_praisonslotpoll'), $errors['timestart[1]']);

        // 7. Blocking timeend <= timestart.
        $badend = $basedata;
        $badend['timeend'][1] = (int) $opt2->timestart;
        $errors = $form->validation($badend, []);
        $this->assertArrayHasKey('timeend[1]', $errors);
        $this->assertSame(get_string('error:timeendbeforestart', 'mod_praisonslotpoll'), $errors['timeend[1]']);

        // 8. Blocking >255 char label and location.
        $toolong = $basedata;
        $toolong['optionlabel'][1] = str_repeat('L', 256);
        $toolong['optionlocation'][1] = str_repeat('R', 256);
        $errors = $form->validation($toolong, []);
        $this->assertArrayHasKey('optionlabel[1]', $errors);
        $this->assertArrayHasKey('optionlocation[1]', $errors);

        // 9. Blocking 0 active slots on an unconfirmed poll.
        $unconfirmedpoll = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Empty Slots Poll']);
        $emptyform = $this->create_edit_form($course, $unconfirmedpoll);
        $zeroslots = [
            'modulename' => 'praisonslotpoll',
            'instance' => (int) $unconfirmedpoll->id,
            'coursemodule' => (int) $unconfirmedpoll->cmid,
            'cmidnumber' => '',
            'availabilityconditionsjson' => '{"op":"&","c":[],"showc":[]}',
            'name' => 'Empty Slots Poll',
            'maxvotesperoption' => 0,
            'option_repeats' => 2,
            'optionid' => [0, 0],
            'optionenabled' => [0, 0],
            'optiondelete' => [0, 0],
            'timestart' => [0, 0],
            'timeend' => [0, 0],
            'optionlabel' => ['', ''],
            'optionlocation' => ['', ''],
            'optionmaxvotes' => [0, 0],
        ];
        $errors = $emptyform->validation($zeroslots, []);
        $this->assertArrayHasKey('optionenabled[0]', $errors);
        $this->assertSame(get_string('error:atleastoneslot', 'mod_praisonslotpoll'), $errors['optionenabled[0]']);

        // 10. completion_rule_enabled() respects form suffix.
        $this->assertFalse($form->completion_rule_enabled(['completionvote' => 0]));
        $this->assertTrue($form->completion_rule_enabled(['completionvote' => 1]));

        $form->set_suffix('_custom');
        $this->assertFalse($form->completion_rule_enabled(['completionvote' => 1]));
        $this->assertTrue($form->completion_rule_enabled(['completionvote_custom' => 1]));
    }
}
