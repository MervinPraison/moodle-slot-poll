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
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_stepslib.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_stepslib.php');
require_once($CFG->dirroot . '/mod/praisonslotpoll/backup/moodle2/backup_praisonslotpoll_stepslib.php');
require_once($CFG->dirroot . '/mod/praisonslotpoll/backup/moodle2/restore_praisonslotpoll_stepslib.php');

use backup;
use backup_controller;
use restore_controller;
use restore_dbops;
use stdClass;

/**
 * Backup and restore round-trip tests for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_praisonslotpoll_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_praisonslotpoll_activity_structure_step::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Back up a course and restore it into a brand-new course.
     *
     * @param stdClass $course Source course record.
     * @param bool $includeuserinfo Whether to include user data.
     * @return int Restored course ID.
     */
    private function backup_and_restore_course(stdClass $course, bool $includeuserinfo = true): int {
        global $CFG, $USER;

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        set_config('backup_general_users', $includeuserinfo ? 1 : 0, 'backup');

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            (int) $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($includeuserinfo);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];

        $fp = get_file_packer('application/vnd.moodle.backup');
        $filepath = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($fp, $filepath);
        $bc->destroy();

        $newcourseid = restore_dbops::create_new_course(
            $course->fullname . ' Copy',
            $course->shortname . '_copy_' . substr($backupid, 0, 8),
            (int) $course->category
        );

        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id,
            backup::TARGET_NEW_COURSE
        );
        if ($rc->get_plan()->setting_exists('users')) {
            $rc->get_plan()->get_setting('users')->set_value($includeuserinfo);
        }
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Test full Moodle Backup & Restore 2 round-trip remaps options, votes, and confirmedoptionid.
     */
    public function test_backup_restore_roundtrip_remaps_confirmed_option_and_votes(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $base = time() + (3 * DAYSECS);
        $poll = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'name' => 'Capstone Demo Poll',
            'allowmultiple' => 1,
            'allowretract' => 1,
            'maxvotesperoption' => 5,
            'showresults' => manager::SHOW_RESULTS_ALWAYS,
            'publishnames' => 1,
            'completionvote' => 1,
            'slots' => [],
        ]);

        $opt1 = $plugingen->create_option((int) $poll->id, [
            'timestart' => $base,
            'timeend' => $base + HOURSECS,
            'label' => 'Option Morning',
            'location' => 'Room A',
            'maxvotes' => 4,
            'sortorder' => 0,
        ]);
        $opt2 = $plugingen->create_option((int) $poll->id, [
            'timestart' => $base + DAYSECS,
            'timeend' => $base + DAYSECS + HOURSECS,
            'label' => 'Option Winner',
            'location' => 'Auditorium',
            'maxvotes' => 10,
            'sortorder' => 1,
        ]);
        $opt3 = $plugingen->create_option((int) $poll->id, [
            'timestart' => $base + (2 * DAYSECS),
            'timeend' => $base + (2 * DAYSECS) + HOURSECS,
            'label' => 'Option Evening',
            'location' => 'Room C',
            'sortorder' => 2,
        ]);
        $plugingen->create_option((int) $poll->id, [
            'timestart' => $base + (3 * DAYSECS),
            'timeend' => $base + (3 * DAYSECS) + HOURSECS,
            'label' => 'Option Archived',
            'isarchived' => 1,
            'sortorder' => 3,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $manager->cast_votes((int) $student1->id, [(int) $opt1->id, (int) $opt2->id]);
        $manager->cast_votes((int) $student2->id, [(int) $opt2->id, (int) $opt3->id]);
        $manager->confirm_slot((int) $opt2->id, (int) $teacher->id, 'Confirmed for Auditorium', false, false);

        // Execute backup & restore with user data.
        $newcourseid = $this->backup_and_restore_course($course, true);

        $restoredpoll = $DB->get_record('praisonslotpoll', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertNotEquals((int) $poll->id, (int) $restoredpoll->id);
        $this->assertSame('Capstone Demo Poll', $restoredpoll->name);
        $this->assertSame(1, (int) $restoredpoll->allowmultiple);
        $this->assertSame(5, (int) $restoredpoll->maxvotesperoption);
        $this->assertSame(manager::SHOW_RESULTS_ALWAYS, (int) $restoredpoll->showresults);
        $this->assertSame(1, (int) $restoredpoll->publishnames);
        $this->assertSame('Confirmed for Auditorium', $restoredpoll->confirmnote);
        $this->assertSame((int) $teacher->id, (int) $restoredpoll->confirmedby);
        $this->assertSame(1, (int) $restoredpoll->completionvote);

        // Verify all 4 options (3 active + 1 archived) were restored with fresh IDs and preserved metadata.
        $restoredoptions = array_values($DB->get_records(
            'praisonslotpoll_options',
            ['pollid' => $restoredpoll->id],
            'sortorder ASC, id ASC'
        ));
        $this->assertCount(4, $restoredoptions);
        $this->assertSame('Option Morning', $restoredoptions[0]->label);
        $this->assertSame('Room A', $restoredoptions[0]->location);
        $this->assertSame(4, (int) $restoredoptions[0]->maxvotes);
        $this->assertSame('Option Winner', $restoredoptions[1]->label);
        $this->assertSame('Auditorium', $restoredoptions[1]->location);
        $this->assertSame('Option Evening', $restoredoptions[2]->label);
        $this->assertSame('Option Archived', $restoredoptions[3]->label);
        $this->assertSame(1, (int) $restoredoptions[3]->isarchived);

        $restoredwinner = $restoredoptions[1];
        $this->assertNotEquals((int) $opt2->id, (int) $restoredwinner->id);

        // Crucial check: confirmedoptionid must be remapped to the NEW restored winner option ID.
        $this->assertSame((int) $restoredwinner->id, (int) $restoredpoll->confirmedoptionid);
        $this->assertNotEquals((int) $opt2->id, (int) $restoredpoll->confirmedoptionid);

        // Verify all 4 votes were restored and mapped to the new option IDs.
        $restoredmanager = manager::create_from_instance((int) $restoredpoll->id);
        $s1votes = $restoredmanager->get_user_votes((int) $student1->id);
        $s2votes = $restoredmanager->get_user_votes((int) $student2->id);
        sort($s1votes, SORT_NUMERIC);
        sort($s2votes, SORT_NUMERIC);

        $expected1 = [(int) $restoredoptions[0]->id, (int) $restoredoptions[1]->id];
        sort($expected1, SORT_NUMERIC);
        $expected2 = [(int) $restoredoptions[1]->id, (int) $restoredoptions[2]->id];
        sort($expected2, SORT_NUMERIC);

        $this->assertSame($expected1, $s1votes);
        $this->assertSame($expected2, $s2votes);

        // Verify backup & restore without userinfo clears confirmation state, skips archived options, and excludes votes.
        $nousercourseid = $this->backup_and_restore_course($course, false);
        $nouserpoll = $DB->get_record('praisonslotpoll', ['course' => $nousercourseid], '*', MUST_EXIST);
        $this->assertSame(0, (int) $nouserpoll->confirmedoptionid);
        $this->assertSame(0, (int) $nouserpoll->confirmedby);
        $this->assertSame(0, (int) $nouserpoll->timeconfirmed);
        $this->assertNull($nouserpoll->confirmnote);
        $this->assertSame(0, (int) $nouserpoll->calendareventid);

        $nouseroptions = array_values($DB->get_records(
            'praisonslotpoll_options',
            ['pollid' => $nouserpoll->id],
            'sortorder ASC, id ASC'
        ));
        $this->assertCount(3, $nouseroptions);
        foreach ($nouseroptions as $opt) {
            $this->assertSame(0, (int) $opt->isarchived);
            $this->assertNotSame('Option Archived', $opt->label);
        }
        $this->assertSame(0, $DB->count_records('praisonslotpoll_votes', ['pollid' => $nouserpoll->id]));
    }

    /**
     * Test restoring a SEPARATEGROUPS poll remaps group-scoped option and vote group IDs cleanly.
     */
    public function test_backup_restore_remaps_separate_groups_options(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group Alpha']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group Beta']);

        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'Grouped Poll', 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $optshared = $plugingen->create_option((int) $poll->id, [
            'label' => 'Shared Slot',
            'groupid' => 0,
            'sortorder' => 0,
        ]);
        $opta = $plugingen->create_option((int) $poll->id, [
            'label' => 'Alpha Only Slot',
            'groupid' => (int) $groupa->id,
            'sortorder' => 1,
        ]);
        $optb = $plugingen->create_option((int) $poll->id, [
            'label' => 'Beta Only Slot',
            'groupid' => (int) $groupb->id,
            'sortorder' => 2,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $manager->cast_votes((int) $studenta->id, [(int) $optshared->id, (int) $opta->id], (int) $groupa->id);
        $manager->cast_votes((int) $studentb->id, [(int) $optb->id], (int) $groupb->id);

        $newcourseid = $this->backup_and_restore_course($course, true);

        $restoredgroups = groups_get_all_groups($newcourseid);
        $groupsbyname = [];
        foreach ($restoredgroups as $grp) {
            $groupsbyname[$grp->name] = (int) $grp->id;
        }
        $this->assertArrayHasKey('Group Alpha', $groupsbyname);
        $this->assertArrayHasKey('Group Beta', $groupsbyname);
        $newgroupaid = $groupsbyname['Group Alpha'];
        $newgroupbid = $groupsbyname['Group Beta'];
        $this->assertNotEquals((int) $groupa->id, $newgroupaid);
        $this->assertNotEquals((int) $groupb->id, $newgroupbid);

        $restoredpoll = $DB->get_record('praisonslotpoll', ['course' => $newcourseid], '*', MUST_EXIST);
        $restoredoptions = array_values($DB->get_records(
            'praisonslotpoll_options',
            ['pollid' => $restoredpoll->id],
            'sortorder ASC, id ASC'
        ));
        $this->assertCount(3, $restoredoptions);
        $this->assertSame(0, (int) $restoredoptions[0]->groupid);
        $this->assertSame($newgroupaid, (int) $restoredoptions[1]->groupid);
        $this->assertSame($newgroupbid, (int) $restoredoptions[2]->groupid);

        $votea = $DB->get_record('praisonslotpoll_votes', [
            'pollid' => $restoredpoll->id,
            'optionid' => $restoredoptions[1]->id,
            'userid' => $studenta->id,
        ], '*', MUST_EXIST);
        $this->assertSame($newgroupaid, (int) $votea->groupid);

        $voteb = $DB->get_record('praisonslotpoll_votes', [
            'pollid' => $restoredpoll->id,
            'optionid' => $restoredoptions[2]->id,
            'userid' => $studentb->id,
        ], '*', MUST_EXIST);
        $this->assertSame($newgroupbid, (int) $voteb->groupid);
    }
}
