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
require_once($CFG->libdir . '/completionlib.php');

use coding_exception;
use completion_info;
use core\activity_dates;
use mod_praisonslotpoll\completion\custom_completion;

/**
 * Custom completion, activity dates, and course module info tests for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\completion\custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\dates::class)]
final class completion_test extends \advanced_testcase {
    /**
     * Test custom completion transitions on cast_votes and retract_votes.
     */
    public function test_custom_completion_lifecycle(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->enablecompletion = 1;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $student = $gen->create_and_enrol($course, 'student');

        $poll = $gen->create_module(
            'praisonslotpoll',
            [
                'course' => $course->id,
                'name' => 'Completion Poll',
                'completionvote' => 1,
            ],
            [
                'completion' => COMPLETION_TRACKING_AUTOMATIC,
            ]
        );

        $modinfo = get_fast_modinfo($course, (int) $student->id);
        $cm = $modinfo->get_cm((int) $poll->cmid);
        $completion = new completion_info($course);
        $manager = manager::create_from_coursemodule($cm, $course);
        $opt1 = array_values($manager->get_options())[0];

        // Static metadata checks.
        $this->assertSame(['completionvote'], custom_completion::get_defined_custom_rules());
        $custom = new custom_completion($cm, (int) $student->id);
        $descriptions = $custom->get_custom_rule_descriptions();
        $this->assertArrayHasKey('completionvote', $descriptions);
        $this->assertSame(get_string('completiondetail:vote', 'mod_praisonslotpoll'), $descriptions['completionvote']);
        $this->assertSame(['completionview', 'completionvote'], $custom->get_sort_order());

        // Initially incomplete.
        $this->assertSame(COMPLETION_INCOMPLETE, $custom->get_state('completionvote'));
        $data = $completion->get_data($cm, false, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, (int) $data->completionstate);

        // Voting marks completionvote complete and updates completion_info.
        $manager->cast_votes((int) $student->id, [(int) $opt1->id]);
        $this->assertSame(COMPLETION_COMPLETE, $custom->get_state('completionvote'));
        $data = $completion->get_data($cm, false, (int) $student->id);
        $this->assertSame(COMPLETION_COMPLETE, (int) $data->completionstate);

        // Retracting votes transitions completion back to incomplete.
        $manager->retract_votes((int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $custom->get_state('completionvote'));
        $data = $completion->get_data($cm, false, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, (int) $data->completionstate);

        // Unknown rule throws coding_exception.
        $this->expectException(coding_exception::class);
        $custom->get_state('unknownrule');
    }

    /**
     * Test mod_praisonslotpoll\dates::get_dates() for open, future close, past close, and confirmed slots.
     */
    public function test_dates_get_dates_for_module(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student');

        // 1. No close date and unconfirmed -> empty dates.
        $pollempty = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'closeat' => 0,
        ]);
        $cmempty = get_fast_modinfo($course, (int) $student->id)->get_cm((int) $pollempty->cmid);
        $this->assertSame([], activity_dates::get_dates_for_module($cmempty, (int) $student->id));

        // 2. Future close date -> 'Closes:' label.
        $futureclose = time() + (2 * DAYSECS);
        $pollfuture = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'closeat' => $futureclose,
        ]);
        $cmfuture = get_fast_modinfo($course, (int) $student->id)->get_cm((int) $pollfuture->cmid);
        $datesfuture = activity_dates::get_dates_for_module($cmfuture, (int) $student->id);
        $this->assertCount(1, $datesfuture);
        $this->assertSame('closeat', $datesfuture[0]['dataid']);
        $this->assertSame(get_string('activitydate:closes', 'course'), $datesfuture[0]['label']);
        $this->assertSame($futureclose, (int) $datesfuture[0]['timestamp']);

        // 3. Past close date -> 'Closed:' label.
        $pastclose = time() - DAYSECS;
        $pollpast = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'closeat' => $pastclose,
        ]);
        $cmpast = get_fast_modinfo($course, (int) $student->id)->get_cm((int) $pollpast->cmid);
        $datespast = activity_dates::get_dates_for_module($cmpast, (int) $student->id);
        $this->assertCount(1, $datespast);
        $this->assertSame('closeat', $datespast[0]['dataid']);
        $this->assertSame(get_string('activitydate:closed', 'course'), $datespast[0]['label']);
        $this->assertSame($pastclose, (int) $datespast[0]['timestamp']);

        // 4. Confirming a slot adds 'confirmedslot' activity date after cache purge.
        $mgrfuture = manager::create_from_instance((int) $pollfuture->id);
        $opt1 = array_values($mgrfuture->get_options())[0];
        $mgrfuture->confirm_slot((int) $opt1->id, (int) $teacher->id, '', false, false);

        $cmconfirmed = get_fast_modinfo($course, (int) $student->id)->get_cm((int) $pollfuture->cmid);
        $datesconfirmed = activity_dates::get_dates_for_module($cmconfirmed, (int) $student->id);
        $this->assertCount(2, $datesconfirmed);
        $this->assertSame('closeat', $datesconfirmed[0]['dataid']);
        $this->assertSame('confirmedslot', $datesconfirmed[1]['dataid']);
        $this->assertSame(get_string('activitydate:confirmedslot', 'mod_praisonslotpoll'), $datesconfirmed[1]['label']);
        $this->assertSame((int) $opt1->timestart, (int) $datesconfirmed[1]['timestamp']);
    }

    /**
     * Test praisonslotpoll_get_coursemodule_info() returns expected cached_cm_info and customdata.
     */
    public function test_get_coursemodule_info(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $CFG->enablecompletion = 1;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');

        $closeat = time() + (3 * DAYSECS);
        $poll = $gen->create_module(
            'praisonslotpoll',
            [
                'course' => $course->id,
                'name' => 'Info Poll',
                'intro' => '<p>Pick your preferred slot</p>',
                'closeat' => $closeat,
                'completionvote' => 1,
            ],
            [
                'showdescription' => 1,
                'completion' => COMPLETION_TRACKING_AUTOMATIC,
            ]
        );

        $mgr = manager::create_from_instance((int) $poll->id);
        $opt1 = array_values($mgr->get_options())[0];
        $confirmed = $mgr->confirm_slot((int) $opt1->id, (int) $teacher->id, '', false, false);

        $cmrecord = $DB->get_record('course_modules', ['id' => $poll->cmid], '*', MUST_EXIST);
        $info = praisonslotpoll_get_coursemodule_info($cmrecord);

        $this->assertNotNull($info);
        $this->assertSame('Info Poll', $info->name);
        $this->assertStringContainsString('Pick your preferred slot', $info->content);
        $this->assertSame($closeat, $info->customdata['closeat']);
        $this->assertSame((int) $opt1->id, $info->customdata['confirmedoptionid']);
        $this->assertSame((int) $confirmed->timeconfirmed, $info->customdata['timeconfirmed']);
        $this->assertSame(1, $info->customdata['customcompletionrules']['completionvote']);

        // Missing instance returns null safely.
        $fake = clone $cmrecord;
        $fake->instance = 999999;
        $this->assertNull(praisonslotpoll_get_coursemodule_info($fake));
    }
}
