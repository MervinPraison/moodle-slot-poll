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

/**
 * Adhoc notification task tests for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\task\send_confirmation_notifications::class)]
final class task_test extends \advanced_testcase {
    /**
     * Test confirmation notification delivery, ledger idempotency on retry, and fresh delivery on re-confirmation.
     */
    public function test_confirmation_notifications_idempotency_and_reconfirm_sequence(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $outsider = $gen->create_user();

        $poll = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'name' => 'Project Kickoff Poll',
        ]);
        $manager = manager::create_from_instance((int) $poll->id);
        $options = array_values($manager->get_options());

        // Confirm slot 1 (commits its own transaction before we execute the adhoc task).
        $manager->confirm_slot((int) $options[0]->id, (int) $teacher->id, 'Bring project charter', false, true, 0);

        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        /** @var send_confirmation_notifications $task1 */
        $task1 = reset($tasks);
        $this->assertSame(1, (int) $task1->get_custom_data()->confirmseq);

        $sink = $this->redirectMessages();
        $task1->execute();
        $messages = $sink->get_messages();

        // All 3 enrolled viewers (teacher + student1 + student2) receive exactly 1 message; outsider gets none.
        $this->assertCount(3, $messages);
        $recipientids = array_map(static fn($m): int => (int) $m->useridto, $messages);
        sort($recipientids, SORT_NUMERIC);
        $expectedrecipients = [(int) $teacher->id, (int) $student1->id, (int) $student2->id];
        sort($expectedrecipients, SORT_NUMERIC);
        $this->assertSame($expectedrecipients, $recipientids);
        $this->assertNotContains((int) $outsider->id, $recipientids);

        foreach ($messages as $msg) {
            $this->assertSame('mod_praisonslotpoll', $msg->component);
            $this->assertSame('slotconfirmed', $msg->eventtype);
            $this->assertStringContainsString('Bring project charter', $msg->fullmessage);
        }

        // Verify idempotency ledger records.
        $this->assertSame(3, $DB->count_records('praisonslotpoll_notifs', [
            'pollid' => $poll->id,
            'confirmseq' => 1,
        ]));

        // Retrying the exact same task must deliver zero duplicates.
        $sink->clear();
        $task1->execute();
        $this->assertSame(0, $sink->count());
        $this->assertSame(3, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll->id]));

        // Reopen and re-confirm slot 2 -> increments confirmseq to 2 and sends fresh notifications.
        $manager->reopen_poll((int) $teacher->id);
        $manager->confirm_slot((int) $options[1]->id, (int) $teacher->id, 'Updated to afternoon', false, true, 0);

        $alltasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $task2 = null;
        foreach ($alltasks as $candidate) {
            if ((int) $candidate->get_custom_data()->confirmseq === 2) {
                $task2 = $candidate;
                break;
            }
        }
        $this->assertNotNull($task2);

        $sink->clear();
        $task2->execute();
        $secondmessages = $sink->get_messages();
        $sink->close();

        $this->assertCount(3, $secondmessages);
        foreach ($secondmessages as $msg) {
            $this->assertStringContainsString('Updated to afternoon', $msg->fullmessage);
        }

        $this->assertSame(3, $DB->count_records('praisonslotpoll_notifs', [
            'pollid' => $poll->id,
            'confirmseq' => 2,
        ]));
        $this->assertSame(6, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll->id]));
    }

    /**
     * Test SEPARATEGROUPS recipient scoping sends confirmation notifications only to target group members.
     */
    public function test_confirmation_notifications_separate_groups_scoping(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');

        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'Group A Session'],
            ['groupmode' => SEPARATEGROUPS]
        );
        $manager = manager::create_from_instance((int) $poll->id);
        $opt1 = array_values($manager->get_options())[0];

        // Confirm scoped strictly to Group A.
        $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Group A room', false, true, (int) $groupa->id);

        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        /** @var send_confirmation_notifications $task */
        $task = reset($tasks);

        $sink = $this->redirectMessages();
        $task->execute();
        $messages = $sink->get_messages();
        $sink->close();

        // Only Group A member (studentA) receives the message; Group B member (studentB) receives nothing.
        $recipientids = array_map(static fn($m): int => (int) $m->useridto, $messages);
        $this->assertSame([(int) $studenta->id], $recipientids);
        $this->assertNotContains((int) $studentb->id, $recipientids);

        $this->assertTrue($DB->record_exists('praisonslotpoll_notifs', [
            'pollid' => $poll->id,
            'userid' => $studenta->id,
            'groupid' => $groupa->id,
        ]));
        $this->assertFalse($DB->record_exists('praisonslotpoll_notifs', [
            'pollid' => $poll->id,
            'userid' => $studentb->id,
        ]));
    }

    /**
     * Test stale queued notification task exits cleanly if poll was reopened before task execution.
     */
    public function test_stale_task_skips_reopened_poll(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_and_enrol($course, 'student');

        $poll = $gen->create_module('praisonslotpoll', ['course' => $course->id]);
        $manager = manager::create_from_instance((int) $poll->id);
        $opt1 = array_values($manager->get_options())[0];

        $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Initial confirmation', false, true, 0);
        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        /** @var send_confirmation_notifications $staletask */
        $staletask = reset($tasks);

        // Reopen before the adhoc task executes.
        $manager->reopen_poll((int) $teacher->id);

        $sink = $this->redirectMessages();
        $staletask->execute();
        $count = $sink->count();
        $sink->close();

        $this->assertSame(0, $count);
        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll->id]));
    }

    /**
     * Test stale queued notification task with outdated timeconfirmed is skipped after reopen and re-confirm (M1).
     */
    public function test_stale_task_skips_reconfirmed_poll_with_outdated_timeconfirmed(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_and_enrol($course, 'student');

        $poll = $gen->create_module('praisonslotpoll', ['course' => $course->id]);
        $manager = manager::create_from_instance((int) $poll->id);
        $opt1 = array_values($manager->get_options())[0];

        // First confirmation queues stale task for opt1.
        $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Stale first note', false, true, 0);
        $tasks = task_manager::get_adhoc_tasks(send_confirmation_notifications::class);
        $this->assertCount(1, $tasks);
        /** @var send_confirmation_notifications $staletask */
        $staletask = reset($tasks);
        $staledata = $staletask->get_custom_data();
        $this->assertGreaterThan(0, (int) $staledata->timeconfirmed);

        // Reopen and re-confirm the exact SAME option at a later timeconfirmed timestamp.
        $manager->reopen_poll((int) $teacher->id);
        $reconfirmed = $manager->confirm_slot((int) $opt1->id, (int) $teacher->id, 'Fresh second note', false, true, 0);

        // Ensure strict timestamp delta even when both calls happen inside the same second.
        $newtimeconfirmed = (int) $staledata->timeconfirmed + 15;
        $DB->set_field('praisonslotpoll', 'timeconfirmed', $newtimeconfirmed, ['id' => $poll->id]);
        $this->assertSame((int) $opt1->id, (int) $reconfirmed->confirmedoptionid);

        // Executing the stale task must deliver zero messages and insert zero ledger rows.
        $sink = $this->redirectMessages();
        $staletask->execute();
        $count = $sink->count();
        $sink->close();

        $this->assertSame(0, $count);
        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll->id]));
    }
}
