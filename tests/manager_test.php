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
use mod_praisonslotpoll\event\poll_reopened;
use mod_praisonslotpoll\event\slot_confirmed;
use mod_praisonslotpoll\event\vote_retracted;
use mod_praisonslotpoll\event\vote_submitted;
use mod_praisonslotpoll\task\send_confirmation_notifications;
use moodle_exception;
use stdClass;

/**
 * Adversarial unit and security tests for mod_praisonslotpoll\manager and ai_helper.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\ai_helper::class)]
final class manager_test extends \advanced_testcase {
    /**
     * Helper to build a course, poll instance, manager, and default options.
     *
     * @param array $pollparams Optional poll record overrides.
     * @param array $cmoptions Optional course module overrides.
     * @return array Fixture containing course, poll, manager, options, and generator.
     */
    private function create_poll_fixture(array $pollparams = [], array $cmoptions = []): array {
        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');
        $course = $gen->create_course();

        $record = array_merge(['course' => $course->id, 'name' => 'Sprint Planning Poll'], $pollparams);
        $poll = $gen->create_module('praisonslotpoll', $record, $cmoptions);
        $manager = manager::create_from_instance((int) $poll->id);
        $options = array_values($manager->get_options());

        return [
            'course' => $course,
            'poll' => $poll,
            'manager' => $manager,
            'options' => $options,
            'generator' => $plugingen,
        ];
    }

    /**
     * Test multi-select voting, 50x duplicate option ID deduplication, and idempotent re-vote diff updates.
     */
    public function test_voting_multiselect_dedup_and_diff_update(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture(['allowmultiple' => 1, 'allowretract' => 1]);
        $course = $fixture['course'];
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];

        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];
        $opt3 = $plugingen->create_option((int) $fixture['poll']->id, ['label' => 'Slot 3']);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        // Attempt 50x vote stuffing on opt1 plus duplicates on opt2 and invalid zero/negative IDs.
        $stuffed = array_merge(
            array_fill(0, 50, (int) $opt1->id),
            [(int) $opt2->id, (int) $opt2->id, 0, -99]
        );

        $eventsink = $this->redirectEvents();
        $saved = $manager->cast_votes((int) $student->id, $stuffed);
        $events = $eventsink->get_events();
        $eventsink->close();

        $expectedfirst = [(int) $opt1->id, (int) $opt2->id];
        sort($expectedfirst, SORT_NUMERIC);
        $this->assertSame($expectedfirst, $saved);
        $this->assertSame(2, $DB->count_records('praisonslotpoll_votes', [
            'pollid' => $fixture['poll']->id,
            'userid' => $student->id,
        ]));

        $submittedevents = array_values(array_filter($events, static fn($e): bool => $e instanceof vote_submitted));
        $this->assertCount(1, $submittedevents);
        $this->assertSame($expectedfirst, $submittedevents[0]->other['optionids']);

        // Record original vote ID for opt2 to verify diff update preserves unchanged rows.
        $opt2vote = $DB->get_record('praisonslotpoll_votes', [
            'pollid' => $fixture['poll']->id,
            'userid' => $student->id,
            'optionid' => $opt2->id,
        ], '*', MUST_EXIST);

        // Re-vote keeping opt2, dropping opt1, adding opt3.
        $updated = $manager->cast_votes((int) $student->id, [(int) $opt3->id, (int) $opt2->id]);
        $expectedsecond = [(int) $opt2->id, (int) $opt3->id];
        sort($expectedsecond, SORT_NUMERIC);
        $this->assertSame($expectedsecond, $updated);

        $this->assertFalse($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $fixture['poll']->id,
            'userid' => $student->id,
            'optionid' => $opt1->id,
        ]));
        $opt2voteafter = $DB->get_record('praisonslotpoll_votes', [
            'pollid' => $fixture['poll']->id,
            'userid' => $student->id,
            'optionid' => $opt2->id,
        ], '*', MUST_EXIST);
        $this->assertSame((int) $opt2vote->id, (int) $opt2voteafter->id);
        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $fixture['poll']->id,
            'userid' => $student->id,
            'optionid' => $opt3->id,
        ]));

        // Empty selection when allowretract = 1 retracts all votes cleanly.
        $eventsink = $this->redirectEvents();
        $cleared = $manager->cast_votes((int) $student->id, []);
        $retractevents = $eventsink->get_events();
        $eventsink->close();

        $this->assertSame([], $cleared);
        $this->assertFalse($manager->has_user_voted((int) $student->id));
        $retracted = array_values(array_filter($retractevents, static fn($e): bool => $e instanceof vote_retracted));
        $this->assertCount(1, $retracted);
    }

    /**
     * Test single-select mode rejects multiple distinct options while deduplicating identical IDs.
     */
    public function test_voting_single_select_enforcement(): void {
        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture(['allowmultiple' => 0, 'allowretract' => 1]);
        $manager = $fixture['manager'];
        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];

        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');

        // Duplicate copies of the same single option ID deduplicate to 1 and succeed.
        $saved = $manager->cast_votes((int) $student->id, [(int) $opt1->id, (int) $opt1->id]);
        $this->assertSame([(int) $opt1->id], $saved);

        // Two distinct option IDs must be rejected.
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:multiplenotallowed', 'mod_praisonslotpoll'));
        $manager->cast_votes((int) $student->id, [(int) $opt1->id, (int) $opt2->id]);
    }

    /**
     * Test cross-poll IDOR rejection on cast_votes and confirm_slot.
     */
    public function test_cross_poll_idor_rejection(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture1 = $this->create_poll_fixture(['name' => 'Poll Alpha']);
        $fixture2 = $this->create_poll_fixture(['name' => 'Poll Beta']);

        $student = $this->getDataGenerator()->create_and_enrol($fixture1['course'], 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture1['course'], 'editingteacher');
        $foreignoptionid = (int) $fixture2['options'][0]->id;

        try {
            $fixture1['manager']->cast_votes((int) $student->id, [$foreignoptionid]);
            $this->fail('Expected cross-poll IDOR vote to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }

        $this->assertSame(0, $DB->count_records('praisonslotpoll_votes', ['pollid' => $fixture1['poll']->id]));

        try {
            $fixture1['manager']->confirm_slot($foreignoptionid, (int) $teacher->id);
            $this->fail('Expected cross-poll IDOR confirm_slot to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }
    }

    /**
     * Test archived slots cannot be voted on or confirmed.
     */
    public function test_archived_slot_rejection(): void {
        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];

        $archived = $plugingen->create_option((int) $fixture['poll']->id, [
            'label' => 'Archived Slot',
            'isarchived' => 1,
        ]);

        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');

        try {
            $manager->cast_votes((int) $student->id, [(int) $archived->id]);
            $this->fail('Expected archived option vote to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }

        try {
            $manager->confirm_slot((int) $archived->id, (int) $teacher->id);
            $this->fail('Expected archived option confirmation to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:invalidoption', $ex->errorcode);
        }
    }

    /**
     * Test closed poll, confirmed poll lock, and allowretract = 0 enforcement.
     */
    public function test_closed_confirmed_and_retract_locks(): void {
        $this->resetAfterTest();

        // Past closeat locks both voting and retracting.
        $closedfixture = $this->create_poll_fixture(['closeat' => time() - 60]);
        $student1 = $this->getDataGenerator()->create_and_enrol($closedfixture['course'], 'student');
        $this->assertTrue($closedfixture['manager']->is_closed());
        $this->assertFalse($closedfixture['manager']->is_voting_open());

        try {
            $closedfixture['manager']->cast_votes((int) $student1->id, [(int) $closedfixture['options'][0]->id]);
            $this->fail('Expected closed poll cast_votes to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:pollclosed', $ex->errorcode);
        }

        try {
            $closedfixture['manager']->retract_votes((int) $student1->id);
            $this->fail('Expected closed poll retract_votes to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:pollclosed', $ex->errorcode);
        }

        // Non-retractable poll forbids retracting and dropping prior selections, and rejects empty submission.
        $noretract = $this->create_poll_fixture(['allowmultiple' => 1, 'allowretract' => 0]);
        $student2 = $this->getDataGenerator()->create_and_enrol($noretract['course'], 'student');
        $teacher2 = $this->getDataGenerator()->create_and_enrol($noretract['course'], 'editingteacher');
        $opt1 = (int) $noretract['options'][0]->id;
        $opt2 = (int) $noretract['options'][1]->id;

        try {
            $noretract['manager']->cast_votes((int) $student2->id, []);
            $this->fail('Expected empty selection with allowretract=0 to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:nooptionselected', $ex->errorcode);
        }

        $noretract['manager']->cast_votes((int) $student2->id, [$opt1]);

        try {
            $noretract['manager']->retract_votes((int) $student2->id);
            $this->fail('Expected retract_votes with allowretract=0 to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:retractnotallowed', $ex->errorcode);
        }

        try {
            $noretract['manager']->cast_votes((int) $student2->id, [$opt2]);
            $this->fail('Expected dropping an existing vote with allowretract=0 to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:retractnotallowed', $ex->errorcode);
        }

        // Adding another slot while keeping prior vote is permitted in multi-select.
        $this->assertSame([$opt1, $opt2], $noretract['manager']->cast_votes((int) $student2->id, [$opt1, $opt2]));

        // Confirming locks voting and retracting.
        $noretract['manager']->confirm_slot($opt1, (int) $teacher2->id, '', false, false);
        $this->assertTrue($noretract['manager']->is_confirmed());
        $this->assertTrue($noretract['manager']->is_closed());

        try {
            $noretract['manager']->cast_votes((int) $student2->id, [$opt1]);
            $this->fail('Expected confirmed poll cast_votes to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:pollclosed', $ex->errorcode);
        }

        try {
            $noretract['manager']->retract_votes((int) $student2->id);
            $this->fail('Expected confirmed poll retract_votes to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:pollclosed', $ex->errorcode);
        }
    }

    /**
     * Test capacity limits (maxvotesperoption and per-slot maxvotes override) without false self-overflow.
     */
    public function test_capacity_enforcement_and_self_revote(): void {
        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture([
            'allowmultiple' => 1,
            'allowretract' => 1,
            'maxvotesperoption' => 1,
        ]);
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];

        $opt1 = $fixture['options'][0];
        $opt2 = $plugingen->create_option((int) $fixture['poll']->id, [
            'label' => 'Room for Two',
            'maxvotes' => 2,
        ]);

        $this->assertSame(1, $manager->get_effective_max_votes($opt1));
        $this->assertSame(2, $manager->get_effective_max_votes($opt2));

        $student1 = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $student3 = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');

        // Student 1 fills slot 1 (capacity 1).
        $manager->cast_votes((int) $student1->id, [(int) $opt1->id]);

        // Student 2 must be blocked from full slot 1.
        try {
            $manager->cast_votes((int) $student2->id, [(int) $opt1->id]);
            $this->fail('Expected full slot to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:slotfull', $ex->errorcode);
        }

        // Student 1 can keep their own full slot 1 while also voting for slot 2 (no false overflow).
        $saved = $manager->cast_votes((int) $student1->id, [(int) $opt1->id, (int) $opt2->id]);
        $this->assertContains((int) $opt1->id, $saved);
        $this->assertContains((int) $opt2->id, $saved);

        // Student 2 takes the 2nd seat on slot 2 (capacity 2).
        $manager->cast_votes((int) $student2->id, [(int) $opt2->id]);

        // Student 3 is blocked from slot 2 (2/2 full).
        try {
            $manager->cast_votes((int) $student3->id, [(int) $opt2->id]);
            $this->fail('Expected slot 2 at per-slot limit to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:slotfull', $ex->errorcode);
        }

        // Once student 1 retracts, slot 1 opens up for student 2.
        $manager->retract_votes((int) $student1->id);
        $this->assertSame([(int) $opt1->id], $manager->cast_votes((int) $student2->id, [(int) $opt1->id]));
    }

    /**
     * Test safe slot editing via sync_options: hard-delete unvoted, soft-archive voted, freeze voted/confirmed timestamps.
     */
    public function test_sync_options_safe_editing_and_timestamp_freeze(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $pollid = (int) $fixture['poll']->id;
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];

        $unvoted = $fixture['options'][0];
        $voted = $fixture['options'][1];
        $confirmed = $plugingen->create_option($pollid, ['label' => 'Confirmed Slot']);

        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');

        $manager->cast_votes((int) $student->id, [(int) $voted->id]);
        $manager->confirm_slot((int) $confirmed->id, (int) $teacher->id, '', false, false);

        $newstart = time() + (10 * DAYSECS);
        $newend = $newstart + HOURSECS;

        // Attempt to change timestamps on unvoted, voted, and confirmed slots.
        $manager->sync_options([
            [
                'id' => (int) $unvoted->id,
                'timestart' => $newstart,
                'timeend' => $newend,
                'label' => 'Updated Unvoted',
            ],
            [
                'id' => (int) $voted->id,
                'timestart' => $newstart + DAYSECS,
                'timeend' => $newend + DAYSECS,
                'label' => 'Relabeled Voted',
            ],
            [
                'id' => (int) $confirmed->id,
                'timestart' => $newstart + (2 * DAYSECS),
                'timeend' => $newend + (2 * DAYSECS),
                'label' => 'Relabeled Confirmed',
            ],
        ]);

        // Unvoted slot timestamps updated; voted and confirmed timestamps stayed strictly frozen.
        $unvotedafter = $DB->get_record('praisonslotpoll_options', ['id' => $unvoted->id], '*', MUST_EXIST);
        $this->assertSame($newstart, (int) $unvotedafter->timestart);
        $this->assertSame($newend, (int) $unvotedafter->timeend);
        $this->assertSame('Updated Unvoted', $unvotedafter->label);

        $votedafter = $DB->get_record('praisonslotpoll_options', ['id' => $voted->id], '*', MUST_EXIST);
        $this->assertSame((int) $voted->timestart, (int) $votedafter->timestart);
        $this->assertSame((int) $voted->timeend, (int) $votedafter->timeend);
        $this->assertSame('Relabeled Voted', $votedafter->label);

        $confirmedafter = $DB->get_record('praisonslotpoll_options', ['id' => $confirmed->id], '*', MUST_EXIST);
        $this->assertSame((int) $confirmed->timestart, (int) $confirmedafter->timestart);
        $this->assertSame((int) $confirmed->timeend, (int) $confirmedafter->timeend);

        // Now delete unvoted and voted slots and add a brand-new slot.
        $manager->sync_options([
            [
                'id' => (int) $unvoted->id,
                'delete' => true,
            ],
            [
                'id' => (int) $voted->id,
                'delete' => true,
            ],
            [
                'id' => (int) $confirmed->id,
                'timestart' => (int) $confirmed->timestart,
                'timeend' => (int) $confirmed->timeend,
                'label' => 'Relabeled Confirmed',
            ],
            [
                'id' => 0,
                'timestart' => $newstart + (3 * DAYSECS),
                'timeend' => $newend + (3 * DAYSECS),
                'label' => 'Brand New Slot',
            ],
        ]);

        // Unvoted slot is hard-deleted.
        $this->assertFalse($DB->record_exists('praisonslotpoll_options', ['id' => $unvoted->id]));

        // Voted slot is soft-archived and its votes are preserved.
        $archivedvoted = $DB->get_record('praisonslotpoll_options', ['id' => $voted->id], '*', MUST_EXIST);
        $this->assertSame(1, (int) $archivedvoted->isarchived);
        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $pollid,
            'optionid' => $voted->id,
            'userid' => $student->id,
        ]));

        // Active options exclude the soft-archived slot and include the new slot.
        $active = $manager->get_options(false);
        $this->assertArrayNotHasKey((int) $voted->id, $active);
        $this->assertCount(2, $active);
        $all = $manager->get_options(true);
        $this->assertArrayHasKey((int) $voted->id, $all);
        $this->assertCount(3, $all);
    }

    /**
     * Test confirm_slot and reopen_poll lifecycle including calendar event, adhoc task, and Moodle events.
     */
    public function test_confirm_and_reopen_lifecycle(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $manager = $fixture['manager'];
        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];

        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');

        $eventsink = $this->redirectEvents();
        $updated = $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Bring lab notes', true, true, 0);
        $confirmevents = $eventsink->get_events();
        $eventsink->close();

        $this->assertSame((int) $opt1->id, (int) $updated->confirmedoptionid);
        $this->assertSame((int) $teacher->id, (int) $updated->confirmedby);
        $this->assertGreaterThan(0, (int) $updated->timeconfirmed);
        $this->assertSame('Bring lab notes', $updated->confirmnote);
        $this->assertGreaterThan(0, (int) $updated->calendareventid);

        // Verify Moodle calendar event exists with exact timestamps and duration.
        $calevent = $DB->get_record('event', ['id' => $updated->calendareventid], '*', MUST_EXIST);
        $this->assertSame('praisonslotpoll', $calevent->modulename);
        $this->assertSame((int) $fixture['poll']->id, (int) $calevent->instance);
        $this->assertSame(manager::CALENDAR_EVENT_TYPE_CONFIRMED, $calevent->eventtype);
        $this->assertSame((int) $opt1->timestart, (int) $calevent->timestart);
        $this->assertSame((int) $opt1->timeend - (int) $opt1->timestart, (int) $calevent->timeduration);

        // Verify adhoc task queued.
        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        $taskdata = reset($tasks)->get_custom_data();
        $this->assertSame((int) $fixture['poll']->id, (int) $taskdata->pollid);
        $this->assertSame((int) $opt1->id, (int) $taskdata->optionid);
        $this->assertSame(1, (int) $taskdata->confirmseq);

        // Verify slot_confirmed event triggered.
        $confirmedevents = array_values(array_filter($confirmevents, static fn($e): bool => $e instanceof slot_confirmed));
        $this->assertCount(1, $confirmedevents);
        $this->assertSame((int) $opt1->id, (int) $confirmedevents[0]->other['optionid']);

        // Reopen poll and verify cleanup and re-enabled voting.
        $eventsink = $this->redirectEvents();
        $manager->reopen_poll((int) $teacher->id);
        $reopenevents = $eventsink->get_events();
        $eventsink->close();

        $reopenedrecord = $DB->get_record('praisonslotpoll', ['id' => $fixture['poll']->id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $reopenedrecord->confirmedoptionid);
        $this->assertSame(0, (int) $reopenedrecord->confirmedby);
        $this->assertSame(0, (int) $reopenedrecord->timeconfirmed);
        $this->assertNull($reopenedrecord->confirmnote);
        $this->assertSame(0, (int) $reopenedrecord->calendareventid);
        $this->assertFalse($DB->record_exists('event', ['id' => $calevent->id]));
        $this->assertTrue($manager->is_voting_open());

        $reopened = array_values(array_filter($reopenevents, static fn($e): bool => $e instanceof poll_reopened));
        $this->assertCount(1, $reopened);

        // Student can vote again after reopening.
        $this->assertSame([(int) $opt2->id], $manager->cast_votes((int) $student->id, [(int) $opt2->id]));
    }

    /**
     * Test CSV formula-injection neutralization directly and via export rows.
     */
    public function test_neutralize_csv_cell_and_export_rows(): void {
        $this->resetAfterTest();

        $this->assertSame("'=CMD()", manager::neutralize_csv_cell('=CMD()'));
        $this->assertSame("'+1+1", manager::neutralize_csv_cell('+1+1'));
        $this->assertSame("'-2+3", manager::neutralize_csv_cell('-2+3'));
        $this->assertSame("'@SUM(A1)", manager::neutralize_csv_cell('@SUM(A1)'));
        $this->assertSame("'\t=1", manager::neutralize_csv_cell("\t=1"));
        $this->assertSame("'\r+1", manager::neutralize_csv_cell("\r+1"));
        $this->assertSame("'  =evil", manager::neutralize_csv_cell('  =evil'));
        $this->assertSame("'  +1", manager::neutralize_csv_cell('  +1'));
        $this->assertSame('', manager::neutralize_csv_cell(''));
        $this->assertSame('Alice Smith', manager::neutralize_csv_cell('Alice Smith'));
        $this->assertSame('Room 101', manager::neutralize_csv_cell('Room 101'));

        // Verify get_export_rows neutralizes dangerous student names.
        $fixture = $this->create_poll_fixture();
        $evilstudent = $this->getDataGenerator()->create_user([
            'firstname' => '=HYPERLINK("http://evil")',
            'lastname' => 'User',
        ]);
        $this->getDataGenerator()->enrol_user($evilstudent->id, $fixture['course']->id, 'student');

        $rows = $fixture['manager']->get_export_rows(0);
        $this->assertCount(1, $rows);
        $this->assertStringStartsWith("'", $rows[0]['fullname']);
    }

    /**
     * Test RFC 5545 iCalendar (.ics) generation, escaping, CRLF endings, and unconfirmed rejection.
     */
    public function test_build_ical_rfc5545_and_unconfirmed_rejection(): void {
        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture(['name' => 'Weekly Sync, Group A; Fall']);
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];

        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');

        // Unconfirmed poll must throw.
        try {
            $manager->build_ical((int) $student->id);
            $this->fail('Expected build_ical on unconfirmed poll to throw moodle_exception.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:notconfirmed', $ex->errorcode);
        }

        $start = gmmktime(14, 30, 0, 12, 15, 2026);
        $end = gmmktime(15, 30, 0, 12, 15, 2026);
        $slot = $plugingen->create_option((int) $fixture['poll']->id, [
            'timestart' => $start,
            'timeend' => $end,
            'label' => 'Lab, Room; A\\B',
            'location' => 'Building 1, Room 2; East',
        ]);

        $manager->confirm_slot(
            (int) $slot->id,
            (int) $teacher->id,
            "Line 1, with comma; semi\nLine 2 \\ backslash",
            false,
            false
        );

        $ical = $manager->build_ical((int) $student->id);

        // Must use strict CRLF endings with no bare LF.
        $this->assertStringEndsWith("\r\n", $ical);
        $withoutcrlf = str_replace("\r\n", '', $ical);
        $this->assertStringNotContainsString("\n", $withoutcrlf);
        $this->assertStringNotContainsString("\r", $withoutcrlf);

        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $ical);
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $ical);
        $this->assertStringContainsString("END:VEVENT\r\n", $ical);
        $this->assertStringContainsString("END:VCALENDAR\r\n", $ical);
        $this->assertStringContainsString('DTSTART:' . gmdate('Ymd\THis\Z', $start) . "\r\n", $ical);
        $this->assertStringContainsString('DTEND:' . gmdate('Ymd\THis\Z', $end) . "\r\n", $ical);

        // Verify RFC 5545 escaping of commas, semicolons, backslashes, and newlines.
        $this->assertStringContainsString('Weekly Sync\, Group A\; Fall - Lab\, Room\; A\\\\B', $ical);
        $this->assertStringContainsString('LOCATION:Building 1\, Room 2\; East', $ical);
        $this->assertStringContainsString('Line 1\, with comma\; semi\nLine 2 \\\\ backslash', $ical);
    }

    /**
     * Test course reset (praisonslotpoll_reset_userdata) and delete instance (praisonslotpoll_delete_instance).
     */
    public function test_course_reset_and_delete_instance(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture1 = $this->create_poll_fixture(['name' => 'Course 1 Poll']);
        $fixture2 = $this->create_poll_fixture(['name' => 'Course 2 Poll']);

        $teacher1 = $this->getDataGenerator()->create_and_enrol($fixture1['course'], 'editingteacher');
        $student1 = $this->getDataGenerator()->create_and_enrol($fixture1['course'], 'student');
        $teacher2 = $this->getDataGenerator()->create_and_enrol($fixture2['course'], 'editingteacher');
        $student2 = $this->getDataGenerator()->create_and_enrol($fixture2['course'], 'student');

        $fixture1['manager']->cast_votes((int) $student1->id, [(int) $fixture1['options'][0]->id]);
        $confirmed1 = $fixture1['manager']->confirm_slot(
            (int) $fixture1['options'][0]->id,
            (int) $teacher1->id,
            'Confirmed note',
            true,
            false
        );

        $fixture2['manager']->cast_votes((int) $student2->id, [(int) $fixture2['options'][0]->id]);
        $confirmed2 = $fixture2['manager']->confirm_slot(
            (int) $fixture2['options'][0]->id,
            (int) $teacher2->id,
            'Other course note',
            true,
            false
        );

        // Insert notification ledger rows for both polls.
        $DB->insert_record('praisonslotpoll_notifs', (object) [
            'pollid' => $fixture1['poll']->id,
            'optionid' => $fixture1['options'][0]->id,
            'userid' => $student1->id,
            'groupid' => 0,
            'eventtype' => manager::NOTIF_EVENT_CONFIRMED,
            'confirmseq' => 1,
            'sentby' => $teacher1->id,
            'timesent' => time(),
        ]);
        $DB->insert_record('praisonslotpoll_notifs', (object) [
            'pollid' => $fixture2['poll']->id,
            'optionid' => $fixture2['options'][0]->id,
            'userid' => $student2->id,
            'groupid' => 0,
            'eventtype' => manager::NOTIF_EVENT_CONFIRMED,
            'confirmseq' => 1,
            'sentby' => $teacher2->id,
            'timesent' => time(),
        ]);

        // Unchecked reset option should do nothing.
        $noop = praisonslotpoll_reset_userdata((object) [
            'courseid' => $fixture1['course']->id,
            'reset_praisonslotpoll_votes' => 0,
        ]);
        $this->assertSame([], $noop);
        $this->assertSame(1, $DB->count_records('praisonslotpoll_votes', ['pollid' => $fixture1['poll']->id]));

        // Run course reset on course 1.
        $status = praisonslotpoll_reset_userdata((object) [
            'courseid' => $fixture1['course']->id,
            'reset_praisonslotpoll_votes' => 1,
        ]);
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);

        // Course 1 votes, notifs, calendar event, and confirmation state wiped; options preserved.
        $this->assertSame(0, $DB->count_records('praisonslotpoll_votes', ['pollid' => $fixture1['poll']->id]));
        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $fixture1['poll']->id]));
        $this->assertFalse($DB->record_exists('event', ['id' => $confirmed1->calendareventid]));
        $this->assertSame(2, $DB->count_records('praisonslotpoll_options', ['pollid' => $fixture1['poll']->id]));

        $resetpoll = $DB->get_record('praisonslotpoll', ['id' => $fixture1['poll']->id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $resetpoll->confirmedoptionid);
        $this->assertSame(0, (int) $resetpoll->confirmedby);
        $this->assertSame(0, (int) $resetpoll->timeconfirmed);
        $this->assertNull($resetpoll->confirmnote);
        $this->assertSame(0, (int) $resetpoll->calendareventid);

        // Course 2 remains completely untouched.
        $this->assertSame(1, $DB->count_records('praisonslotpoll_votes', ['pollid' => $fixture2['poll']->id]));
        $this->assertSame(1, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $fixture2['poll']->id]));
        $this->assertTrue($DB->record_exists('event', ['id' => $confirmed2->calendareventid]));

        // Delete instance 2 and verify zero orphans across all tables.
        $this->assertTrue(praisonslotpoll_delete_instance((int) $fixture2['poll']->id));
        $this->assertFalse($DB->record_exists('praisonslotpoll', ['id' => $fixture2['poll']->id]));
        $this->assertSame(0, $DB->count_records('praisonslotpoll_options', ['pollid' => $fixture2['poll']->id]));
        $this->assertSame(0, $DB->count_records('praisonslotpoll_votes', ['pollid' => $fixture2['poll']->id]));
        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $fixture2['poll']->id]));
        $this->assertFalse($DB->record_exists('event', ['id' => $confirmed2->calendareventid]));

        // Deleting a non-existent instance returns false cleanly.
        $this->assertFalse(praisonslotpoll_delete_instance(999999));
    }

    /**
     * Test ai_helper::is_available() safely returns false when no AI provider is configured.
     */
    public function test_ai_helper_unavailable_safely(): void {
        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');

        $this->assertFalse(ai_helper::is_available($fixture['manager']->get_context(), (int) $teacher->id));

        try {
            ai_helper::draft_confirmation_note($fixture['manager'], (int) $fixture['options'][0]->id, (int) $teacher->id);
            $this->fail('Expected draft_confirmation_note to throw error:aiunavailable.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:aiunavailable', $ex->errorcode);
        }

        try {
            ai_helper::summarize_availability($fixture['manager'], (int) $teacher->id, 0);
            $this->fail('Expected summarize_availability to throw error:aiunavailable.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:aiunavailable', $ex->errorcode);
        }
    }

    /**
     * Test deleting the linked calendar event directly from {event} does not crash lifecycle operations (C3).
     */
    public function test_missing_calendar_event_resilience(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $manager = $fixture['manager'];
        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');

        // 1. Confirm, delete {event} row directly, then reopen_poll() must succeed cleanly.
        $confirmed = $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Note 1', true, false);
        $this->assertGreaterThan(0, (int) $confirmed->calendareventid);
        $DB->delete_records('event', ['id' => $confirmed->calendareventid]);

        $manager->reopen_poll((int) $teacher->id);
        $this->assertFalse($manager->is_confirmed());
        $this->assertSame(0, (int) $DB->get_field('praisonslotpoll', 'calendareventid', ['id' => $fixture['poll']->id]));

        // 2. Confirm, delete {event} row directly, then re-confirming via confirm_slot() recreates the event cleanly.
        $confirmed2 = $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Note 2', true, false);
        $staleeventid = (int) $confirmed2->calendareventid;
        $DB->delete_records('event', ['id' => $staleeventid]);

        $confirmed3 = $manager->confirm_slot((int) $opt2->id, (int) $teacher->id, 'Note 3', true, false);
        $this->assertGreaterThan(0, (int) $confirmed3->calendareventid);
        $this->assertNotSame($staleeventid, (int) $confirmed3->calendareventid);
        $this->assertTrue($DB->record_exists('event', ['id' => $confirmed3->calendareventid]));

        // 3. Delete {event} row directly, then praisonslotpoll_reset_userdata() must succeed cleanly.
        $DB->delete_records('event', ['id' => $confirmed3->calendareventid]);
        $status = praisonslotpoll_reset_userdata((object) [
            'courseid' => $fixture['course']->id,
            'reset_praisonslotpoll_votes' => 1,
        ]);
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);

        // 4. Confirm again, delete {event} row directly, then praisonslotpoll_delete_instance() must succeed cleanly.
        $freshmgr = manager::create_from_instance((int) $fixture['poll']->id);
        $confirmed4 = $freshmgr->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Note 4', true, false);
        $DB->delete_records('event', ['id' => $confirmed4->calendareventid]);

        $this->assertTrue(praisonslotpoll_delete_instance((int) $fixture['poll']->id));
        $this->assertFalse($DB->record_exists('praisonslotpoll', ['id' => $fixture['poll']->id]));
    }

    /**
     * Test sync_options refuses deleting or omitting the currently confirmed slot (H4).
     */
    public function test_sync_options_refuses_deleting_or_omitting_confirmed_slot(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture();
        $manager = $fixture['manager'];
        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'editingteacher');

        $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, '', false, false);

        // Explicit delete flag on confirmed slot must throw.
        try {
            $manager->sync_options([
                ['id' => (int) $opt1->id, 'delete' => true],
                [
                    'id' => (int) $opt2->id,
                    'timestart' => (int) $opt2->timestart,
                    'timeend' => (int) $opt2->timeend,
                    'label' => 'Kept Slot',
                ],
            ]);
            $this->fail('Expected deleting confirmed slot to throw error:cannotdeleteconfirmedslot.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:cannotdeleteconfirmedslot', $ex->errorcode);
        }

        // Omitting confirmed slot from submitted list must also throw and roll back.
        try {
            $manager->sync_options([
                [
                    'id' => (int) $opt2->id,
                    'timestart' => (int) $opt2->timestart,
                    'timeend' => (int) $opt2->timeend,
                    'label' => 'Only Non-Confirmed Slot',
                ],
            ]);
            $this->fail('Expected omitting confirmed slot to throw error:cannotdeleteconfirmedslot.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:cannotdeleteconfirmedslot', $ex->errorcode);
        }

        $confirmedrecord = $DB->get_record('praisonslotpoll_options', ['id' => $opt1->id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $confirmedrecord->isarchived);
    }

    /**
     * Test scoped vote diff preserves votes on archived slots even when allowretract = 0 (H6).
     */
    public function test_scoped_vote_diff_preserves_archived_slot_votes(): void {
        global $DB;

        $this->resetAfterTest();
        $fixture = $this->create_poll_fixture(['allowmultiple' => 1, 'allowretract' => 0]);
        $manager = $fixture['manager'];
        $plugingen = $fixture['generator'];
        $opt1 = $fixture['options'][0];
        $opt2 = $fixture['options'][1];
        $opt3 = $plugingen->create_option((int) $fixture['poll']->id, ['label' => 'Slot 3']);

        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $manager->cast_votes((int) $student->id, [(int) $opt1->id, (int) $opt2->id]);

        // Soft-archive opt1 while keeping its vote intact.
        $DB->set_field('praisonslotpoll_options', 'isarchived', 1, ['id' => $opt1->id]);

        // Adding opt3 while keeping active opt2 must succeed and preserve the archived vote on opt1.
        $saved = $manager->cast_votes((int) $student->id, [(int) $opt2->id, (int) $opt3->id]);
        $expected = [(int) $opt2->id, (int) $opt3->id];
        sort($expected, SORT_NUMERIC);
        $this->assertSame($expected, $saved);

        $allvotes = $manager->get_user_votes((int) $student->id);
        $this->assertContains((int) $opt1->id, $allvotes);
        $this->assertContains((int) $opt2->id, $allvotes);
        $this->assertContains((int) $opt3->id, $allvotes);
    }

    /**
     * Test submitting empty optionids throws error:nooptionselected for first-time voters and single-select mode (M2).
     */
    public function test_empty_submission_rejection_rules(): void {
        $this->resetAfterTest();

        // 1. Multi-select with allowretract=1 still rejects empty submission when user has no existing votes.
        $multi = $this->create_poll_fixture(['allowmultiple' => 1, 'allowretract' => 1]);
        $student1 = $this->getDataGenerator()->create_and_enrol($multi['course'], 'student');
        try {
            $multi['manager']->cast_votes((int) $student1->id, []);
            $this->fail('Expected empty submission with no existing votes to throw error:nooptionselected.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:nooptionselected', $ex->errorcode);
        }

        // 2. Single-select with allowretract=1 rejects empty submission even after the user has voted.
        $single = $this->create_poll_fixture(['allowmultiple' => 0, 'allowretract' => 1]);
        $student2 = $this->getDataGenerator()->create_and_enrol($single['course'], 'student');
        $single['manager']->cast_votes((int) $student2->id, [(int) $single['options'][0]->id]);
        try {
            $single['manager']->cast_votes((int) $student2->id, []);
            $this->fail('Expected empty submission in single-select mode to throw error:nooptionselected.');
        } catch (moodle_exception $ex) {
            $this->assertSame('error:nooptionselected', $ex->errorcode);
        }
        $this->assertSame([(int) $single['options'][0]->id], $single['manager']->get_user_votes((int) $student2->id));
    }

    /**
     * Test soft-deleted users (u.deleted = 1) are excluded from get_vote_counts() and count_distinct_voters() (L2).
     */
    public function test_soft_deleted_users_excluded_from_vote_counts(): void {
        global $DB;

        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);

        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        groups_add_member($groupa->id, $student1->id);
        groups_add_member($groupa->id, $student2->id);

        $poll = $gen->create_module('praisonslotpoll', ['course' => $course->id], ['groupmode' => SEPARATEGROUPS]);
        $manager = manager::create_from_instance((int) $poll->id);
        $opt1 = array_values($manager->get_options())[0];

        $manager->cast_votes((int) $student1->id, [(int) $opt1->id], (int) $groupa->id);
        $manager->cast_votes((int) $student2->id, [(int) $opt1->id], (int) $groupa->id);

        $this->assertSame(2, $manager->get_vote_counts(0)[(int) $opt1->id] ?? 0);
        $this->assertSame(2, $manager->count_distinct_voters(0));
        $this->assertSame(2, $manager->get_vote_counts((int) $groupa->id)[(int) $opt1->id] ?? 0);
        $this->assertSame(2, $manager->count_distinct_voters((int) $groupa->id));

        // Soft-delete student2 directly in {user}.
        $DB->set_field('user', 'deleted', 1, ['id' => $student2->id]);

        $this->assertSame(1, $manager->get_vote_counts(0)[(int) $opt1->id] ?? 0);
        $this->assertSame(1, $manager->count_distinct_voters(0));
        $this->assertSame(1, $manager->get_vote_counts((int) $groupa->id)[(int) $opt1->id] ?? 0);
        $this->assertSame(1, $manager->count_distinct_voters((int) $groupa->id));
    }
}
