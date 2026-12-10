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
}
