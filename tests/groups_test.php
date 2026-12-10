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

use core\task\manager as task_manager;
use mod_praisonslotpoll\task\send_confirmation_notifications;
use moodle_exception;

/**
 * Group isolation (SEPARATEGROUPS / VISIBLEGROUPS) and results visibility tests for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\manager::class)]
final class groups_test extends \advanced_testcase {
    /**
     * Test strict SEPARATEGROUPS isolation across voting, tallies, voters, report rows, and export rows.
     */
    public function test_separate_groups_strict_isolation(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $studenta1 = $gen->create_and_enrol($course, 'student', ['firstname' => 'Alice', 'lastname' => 'Alpha']);
        $studenta2 = $gen->create_and_enrol($course, 'student', ['firstname' => 'Aaron', 'lastname' => 'Alpha']);
        $studentb1 = $gen->create_and_enrol($course, 'student', ['firstname' => 'Bella', 'lastname' => 'Beta']);
        $studentnone = $gen->create_and_enrol($course, 'student', ['firstname' => 'NoGroup', 'lastname' => 'User']);

        groups_add_member($groupa->id, $studenta1->id);
        groups_add_member($groupa->id, $studenta2->id);
        groups_add_member($groupb->id, $studentb1->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $optshared = $plugingen->create_option((int) $poll->id, ['label' => 'Shared Slot', 'groupid' => 0]);
        $opta = $plugingen->create_option((int) $poll->id, ['label' => 'Group A Slot', 'groupid' => (int) $groupa->id]);
        $optb = $plugingen->create_option((int) $poll->id, ['label' => 'Group B Slot', 'groupid' => (int) $groupb->id]);

        $manager = manager::create_from_instance((int) $poll->id);
        $this->assertSame(SEPARATEGROUPS, $manager->get_group_mode());

        // Group A student cannot access Group B or All participants (0).
        $this->assertTrue($manager->is_user_allowed_in_group((int) $studenta1->id, (int) $groupa->id));
        $this->assertFalse($manager->is_user_allowed_in_group((int) $studenta1->id, (int) $groupb->id));
        $this->assertFalse($manager->is_user_allowed_in_group((int) $studenta1->id, 0));
        $this->assertSame((int) $groupa->id, $manager->get_effective_group_id((int) $studenta1->id, (int) $groupb->id));
        $this->assertSame((int) $groupa->id, $manager->get_effective_group_id((int) $studenta1->id, 0));

        // Student in no group receives effective group -1 and cannot vote.
        $this->assertSame(-1, $manager->get_effective_group_id((int) $studentnone->id, 0));
        $this->assertSame([], $manager->get_options(false, -1));
        $this->assertSame([], $manager->get_vote_counts(-1));
        $this->assertSame(0, $manager->count_distinct_voters(-1));
        $this->assertSame([], $manager->get_voters_by_option(-1));
        $this->assertSame([], $manager->get_report_rows(-1));

        try {
            $manager->cast_votes((int) $studentnone->id, [(int) $optshared->id]);
            $this->fail('Expected ungrouped student in SEPARATEGROUPS to be blocked.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // Student A1 cannot spoof Group B groupid.
        try {
            $manager->cast_votes((int) $studenta1->id, [(int) $optshared->id], (int) $groupb->id);
            $this->fail('Expected Group A student specifying Group B to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // Student A1 cannot vote for Group B-scoped option.
        try {
            $manager->cast_votes((int) $studenta1->id, [(int) $optb->id], (int) $groupa->id);
            $this->fail('Expected Group A student voting on Group B option to throw error:invalidoption.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }

        // Valid votes inside respective groups.
        $manager->cast_votes((int) $studenta1->id, [(int) $optshared->id, (int) $opta->id], (int) $groupa->id);
        $manager->cast_votes((int) $studentb1->id, [(int) $optshared->id, (int) $optb->id], (int) $groupb->id);

        // Group A views contain zero Group B votes, voters, report rows, or export rows.
        $countsa = $manager->get_vote_counts((int) $groupa->id);
        $this->assertSame(1, $countsa[(int) $optshared->id] ?? 0);
        $this->assertSame(1, $countsa[(int) $opta->id] ?? 0);
        $this->assertArrayNotHasKey((int) $optb->id, $countsa);
        $this->assertSame(1, $manager->count_distinct_voters((int) $groupa->id));

        $votersa = $manager->get_voters_by_option((int) $groupa->id);
        $this->assertCount(1, $votersa[(int) $optshared->id]);
        $this->assertSame((int) $studenta1->id, (int) $votersa[(int) $optshared->id][0]->id);
        $this->assertArrayNotHasKey((int) $optb->id, $votersa);

        $reporta = $manager->get_report_rows((int) $groupa->id);
        $reportaids = array_map(static fn($r): int => (int) $r->userid, $reporta);
        $this->assertContains((int) $studenta1->id, $reportaids);
        $this->assertContains((int) $studenta2->id, $reportaids);
        $this->assertNotContains((int) $studentb1->id, $reportaids);

        $exporta = $manager->get_export_rows((int) $groupa->id);
        $exportanames = array_column($exporta, 'fullname');
        $this->assertContains(fullname($studenta1), $exportanames);
        $this->assertNotContains(fullname($studentb1), $exportanames);
        $this->assertArrayNotHasKey('option_' . $optb->id, $exporta[0]);

        // Teacher with moodle/site:accessallgroups can inspect Group A, Group B, and All participants (0).
        $this->assertTrue($manager->is_user_allowed_in_group((int) $teacher->id, 0));
        $this->assertTrue($manager->is_user_allowed_in_group((int) $teacher->id, (int) $groupa->id));
        $this->assertTrue($manager->is_user_allowed_in_group((int) $teacher->id, (int) $groupb->id));
        $this->assertSame(0, $manager->get_effective_group_id((int) $teacher->id, 0));
        $this->assertSame((int) $groupa->id, $manager->get_effective_group_id((int) $teacher->id, (int) $groupa->id));
        $this->assertSame((int) $groupb->id, $manager->get_effective_group_id((int) $teacher->id, (int) $groupb->id));

        $countsall = $manager->get_vote_counts(0);
        $this->assertSame(2, $countsall[(int) $optshared->id]);
        $this->assertSame(1, $countsall[(int) $opta->id]);
        $this->assertSame(1, $countsall[(int) $optb->id]);
        $this->assertSame(2, $manager->count_distinct_voters(0));

        $countsb = $manager->get_vote_counts((int) $groupb->id);
        $this->assertSame(1, $countsb[(int) $optshared->id]);
        $this->assertSame(1, $countsb[(int) $optb->id]);
        $this->assertArrayNotHasKey((int) $opta->id, $countsb);
    }

    /**
     * Test VISIBLEGROUPS mode allows students to view other groups and all participants cleanly.
     */
    public function test_visible_groups_mode(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => VISIBLEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $studenta = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $studenta->id);

        $poll = $gen->create_module('praisonslotpoll', ['course' => $course->id], ['groupmode' => VISIBLEGROUPS]);
        $manager = manager::create_from_instance((int) $poll->id);

        $this->assertSame(VISIBLEGROUPS, $manager->get_group_mode());
        $this->assertTrue($manager->is_user_allowed_in_group((int) $studenta->id, 0));
        $this->assertTrue($manager->is_user_allowed_in_group((int) $studenta->id, (int) $groupa->id));
        $this->assertTrue($manager->is_user_allowed_in_group((int) $studenta->id, (int) $groupb->id));
        $this->assertSame(0, $manager->get_effective_group_id((int) $studenta->id, 0));
        $this->assertSame((int) $groupb->id, $manager->get_effective_group_id((int) $studenta->id, (int) $groupb->id));
    }

    /**
     * Test showresults modes (NEVER, AFTER_VOTE, AFTER_CLOSE, ALWAYS) and publishnames (0 vs 1) matrix.
     */
    public function test_showresults_and_publishnames_visibility_matrix(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student');

        // 1. SHOW_RESULTS_NEVER (even with publishnames = 1, student never sees results or names).
        $pollnever = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'showresults' => manager::SHOW_RESULTS_NEVER,
            'publishnames' => 1,
        ]);
        $mgrnever = manager::create_from_instance((int) $pollnever->id);
        $optnever = array_values($mgrnever->get_options())[0];

        $this->assertTrue($mgrnever->can_user_see_results((int) $teacher->id));
        $this->assertTrue($mgrnever->can_user_see_voter_names((int) $teacher->id));
        $this->assertFalse($mgrnever->can_user_see_results((int) $student->id));
        $this->assertFalse($mgrnever->can_user_see_voter_names((int) $student->id));

        $mgrnever->cast_votes((int) $student->id, [(int) $optnever->id]);
        $this->assertFalse($mgrnever->can_user_see_results((int) $student->id));
        $this->assertFalse($mgrnever->can_user_see_voter_names((int) $student->id));

        $mgrnever->confirm_slot((int) $optnever->id, (int) $teacher->id, '', false, false);
        $this->assertFalse($mgrnever->can_user_see_results((int) $student->id));
        $this->assertFalse($mgrnever->can_user_see_voter_names((int) $student->id));

        // 2. SHOW_RESULTS_AFTER_VOTE with publishnames = 0 vs publishnames = 1.
        $pollaftervote = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'showresults' => manager::SHOW_RESULTS_AFTER_VOTE,
            'publishnames' => 0,
        ]);
        $mgraftervote = manager::create_from_instance((int) $pollaftervote->id);
        $optaftervote = array_values($mgraftervote->get_options())[0];

        $this->assertFalse($mgraftervote->can_user_see_results((int) $student->id));
        $this->assertFalse($mgraftervote->can_user_see_voter_names((int) $student->id));
        $this->assertTrue($mgraftervote->can_user_see_results((int) $teacher->id));
        $this->assertTrue($mgraftervote->can_user_see_voter_names((int) $teacher->id));

        $mgraftervote->cast_votes((int) $student->id, [(int) $optaftervote->id]);
        $this->assertTrue($mgraftervote->can_user_see_results((int) $student->id));
        $this->assertFalse($mgraftervote->can_user_see_voter_names((int) $student->id));

        $DB->set_field('praisonslotpoll', 'publishnames', 1, ['id' => $pollaftervote->id]);
        $mgraftervote = manager::create_from_instance((int) $pollaftervote->id);
        $this->assertTrue($mgraftervote->can_user_see_voter_names((int) $student->id));

        // 3. SHOW_RESULTS_AFTER_CLOSE (hidden while open even after voting, visible after close/confirm).
        $pollafterclose = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'showresults' => manager::SHOW_RESULTS_AFTER_CLOSE,
            'publishnames' => 1,
            'closeat' => time() + DAYSECS,
        ]);
        $mgrafterclose = manager::create_from_instance((int) $pollafterclose->id);
        $optafterclose = array_values($mgrafterclose->get_options())[0];

        $mgrafterclose->cast_votes((int) $student->id, [(int) $optafterclose->id]);
        $this->assertFalse($mgrafterclose->can_user_see_results((int) $student->id));
        $this->assertFalse($mgrafterclose->can_user_see_voter_names((int) $student->id));

        // Simulate closeat passing.
        $DB->set_field('praisonslotpoll', 'closeat', time() - 60, ['id' => $pollafterclose->id]);
        $mgrafterclose = manager::create_from_instance((int) $pollafterclose->id);
        $this->assertTrue($mgrafterclose->can_user_see_results((int) $student->id));
        $this->assertTrue($mgrafterclose->can_user_see_voter_names((int) $student->id));

        // 4. SHOW_RESULTS_ALWAYS (visible before voting, publishnames controls voter names, negative group blocks).
        $pollalways = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'showresults' => manager::SHOW_RESULTS_ALWAYS,
            'publishnames' => 0,
        ]);
        $mgralways = manager::create_from_instance((int) $pollalways->id);
        $this->assertTrue($mgralways->can_user_see_results((int) $student->id));
        $this->assertFalse($mgralways->can_user_see_voter_names((int) $student->id));
        $this->assertFalse($mgralways->can_user_see_results((int) $student->id, -1));

        $DB->set_field('praisonslotpoll', 'publishnames', 1, ['id' => $pollalways->id]);
        $mgralways = manager::create_from_instance((int) $pollalways->id);
        $this->assertTrue($mgralways->can_user_see_voter_names((int) $student->id));
    }

    /**
     * Test confirm_slot() and reopen_poll() group authorization rules (C1).
     */
    public function test_confirm_and_reopen_group_authorization(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $editingteacher = $gen->create_and_enrol($course, 'editingteacher');
        $groupateacher = $gen->create_and_enrol($course, 'teacher');
        $groupbteacher = $gen->create_and_enrol($course, 'teacher');
        groups_add_member($groupa->id, $groupateacher->id);
        groups_add_member($groupb->id, $groupbteacher->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'Auth Poll', 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $optshared = $plugingen->create_option((int) $poll->id, ['label' => 'Shared Slot', 'groupid' => 0]);
        $opta = $plugingen->create_option((int) $poll->id, ['label' => 'Group A Slot', 'groupid' => (int) $groupa->id]);

        $manager = manager::create_from_instance((int) $poll->id);
        $teacherrole = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        assign_capability('mod/praisonslotpoll:confirm', CAP_ALLOW, $teacherrole->id, $manager->get_context()->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $teacherrole->id, $manager->get_context()->id);

        // 1. confirm_slot() rejects $groupid = -1 (never escalates to 0).
        try {
            $manager->confirm_slot((int) $optshared->id, (int) $editingteacher->id, '', false, false, -1);
            $this->fail('Expected confirm_slot with groupid=-1 to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // 2. confirm_slot() rejects mismatched $groupid vs $option->groupid.
        try {
            $manager->confirm_slot((int) $opta->id, (int) $editingteacher->id, '', false, false, (int) $groupb->id);
            $this->fail('Expected confirm_slot with mismatched groupid vs option->groupid to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // 3. Non-accessallgroups teacher cannot confirm with groupid=0 or foreign group.
        try {
            $manager->confirm_slot((int) $optshared->id, (int) $groupbteacher->id, '', false, false, 0);
            $this->fail('Expected restricted teacher confirming groupid=0 in SEPARATEGROUPS to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // 4. Confirming a group-only slot with groupid=0 scopes calendar event and queued task to $option->groupid.
        $confirmed = $manager->confirm_slot((int) $opta->id, (int) $editingteacher->id, 'Group A only', true, true, 0);
        $calevent = $DB->get_record('event', ['id' => $confirmed->calendareventid], '*', MUST_EXIST);
        $this->assertSame((int) $groupa->id, (int) $calevent->groupid);

        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        $this->assertSame((int) $groupa->id, (int) reset($tasks)->get_custom_data()->groupid);

        // 5. reopen_poll() rejects $groupid = -1.
        try {
            $manager->reopen_poll((int) $editingteacher->id, -1);
            $this->fail('Expected reopen_poll with groupid=-1 to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // 6. Non-accessallgroups teacher in Group B cannot reopen Group A's confirmed poll.
        try {
            $manager->reopen_poll((int) $groupbteacher->id, (int) $groupb->id);
            $this->fail('Expected Group B restricted teacher reopening Group A poll to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }
        try {
            $manager->reopen_poll((int) $groupbteacher->id, (int) $groupa->id);
            $this->fail('Expected Group B restricted teacher passing Group A to reopen_poll to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // 7. Non-accessallgroups teacher in Group A CAN reopen Group A's confirmed poll.
        $manager->reopen_poll((int) $groupateacher->id, (int) $groupa->id);
        $this->assertFalse($manager->is_confirmed());
    }

    /**
     * Test can_user_see_confirmed_slot() and build_ical() enforce SEPARATEGROUPS isolation (C4).
     */
    public function test_separate_groups_confirmed_slot_and_ical_isolation(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');
        $studentnone = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'Secret Group Poll', 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $optshared = $plugingen->create_option((int) $poll->id, ['label' => 'Shared Slot', 'groupid' => 0]);
        $opta = $plugingen->create_option((int) $poll->id, ['label' => 'Group A Secret', 'groupid' => (int) $groupa->id]);

        $manager = manager::create_from_instance((int) $poll->id);

        // Case 1: Group A option confirmed.
        $manager->confirm_slot((int) $opta->id, (int) $teacher->id, 'Group A secret note', true, false, (int) $groupa->id);

        $this->assertTrue($manager->can_user_see_confirmed_slot((int) $teacher->id));
        $this->assertTrue($manager->can_user_see_confirmed_slot((int) $studenta->id));
        $this->assertFalse($manager->can_user_see_confirmed_slot((int) $studentb->id));
        $this->assertFalse($manager->can_user_see_confirmed_slot((int) $studentnone->id));

        $this->assertStringContainsString('Group A Secret', $manager->build_ical((int) $studenta->id));
        $this->assertStringContainsString('Group A Secret', $manager->build_ical((int) $teacher->id));

        foreach ([$studentb, $studentnone] as $blocked) {
            try {
                $manager->build_ical((int) $blocked->id);
                $this->fail('Expected unauthorized student to be blocked from build_ical().');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:invalidgroup', $ex->errorcode);
            }
        }

        // Case 2: Shared option (groupid=0) confirmed with Group A calendar event still blocks Group B & ungrouped.
        $manager->reopen_poll((int) $teacher->id);
        $manager->confirm_slot((int) $optshared->id, (int) $teacher->id, 'Scoped via event', true, false, (int) $groupa->id);

        $this->assertTrue($manager->can_user_see_confirmed_slot((int) $studenta->id));
        $this->assertFalse($manager->can_user_see_confirmed_slot((int) $studentb->id));
        $this->assertFalse($manager->can_user_see_confirmed_slot((int) $studentnone->id));

        try {
            $manager->build_ical((int) $studentb->id);
            $this->fail('Expected Group B student to be blocked from Group A calendar-scoped iCal.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }
    }

    /**
     * Test VISIBLEGROUPS blocks group spoofing on voting and enforces global maxvotes across groups (H3).
     */
    public function test_visible_groups_voting_and_global_capacity_enforcement(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => VISIBLEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'slots' => []],
            ['groupmode' => VISIBLEGROUPS]
        );
        $optglobal = $plugingen->create_option((int) $poll->id, [
            'label' => 'Global Limited Slot',
            'groupid' => 0,
            'maxvotes' => 1,
        ]);
        $optb = $plugingen->create_option((int) $poll->id, [
            'label' => 'Group B Only Slot',
            'groupid' => (int) $groupb->id,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);

        // Student A cannot spoof group = Group B to vote on Group B's option.
        try {
            $manager->cast_votes((int) $studenta->id, [(int) $optb->id], (int) $groupb->id);
            $this->fail('Expected VISIBLEGROUPS group spoofing to throw error:invalidgroup.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidgroup', $ex->errorcode);
        }

        // Student A cannot vote on Group B's option via group = 0 either.
        try {
            $manager->cast_votes((int) $studenta->id, [(int) $optb->id], 0);
            $this->fail('Expected voting on Group B option via group=0 to throw error:invalidoption.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }

        // Student A takes the single global seat while voting in Group A.
        $manager->cast_votes((int) $studenta->id, [(int) $optglobal->id], (int) $groupa->id);

        // Student B switching to Group B cannot bypass global maxvotes = 1.
        try {
            $manager->cast_votes((int) $studentb->id, [(int) $optglobal->id], (int) $groupb->id);
            $this->fail('Expected global slot maxvotes=1 to block Group B student in VISIBLEGROUPS.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:slotfull', $ex->errorcode);
        }
    }

    /**
     * Test scoped vote diff preserves votes in other groups even when allowretract = 0 (H6).
     */
    public function test_scoped_vote_diff_preserves_other_group_votes(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $multigroupstudent = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $multigroupstudent->id);
        groups_add_member($groupb->id, $multigroupstudent->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'allowmultiple' => 1, 'allowretract' => 0, 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $opta = $plugingen->create_option((int) $poll->id, ['label' => 'Group A Slot', 'groupid' => (int) $groupa->id]);
        $optb = $plugingen->create_option((int) $poll->id, ['label' => 'Group B Slot', 'groupid' => (int) $groupb->id]);

        $manager = manager::create_from_instance((int) $poll->id);

        // Vote in Group A, then vote in Group B with allowretract=0; Group A vote must be preserved.
        $manager->cast_votes((int) $multigroupstudent->id, [(int) $opta->id], (int) $groupa->id);
        $manager->cast_votes((int) $multigroupstudent->id, [(int) $optb->id], (int) $groupb->id);

        $votes = $manager->get_user_votes((int) $multigroupstudent->id);
        $this->assertContains((int) $opta->id, $votes);
        $this->assertContains((int) $optb->id, $votes);
    }
}
