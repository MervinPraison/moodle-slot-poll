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

namespace mod_praisonslotpoll\privacy;

use core\context\course as context_course;
use core\context\module as context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_praisonslotpoll\manager;

/**
 * Privacy API unit tests for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\privacy\provider::class)]
final class provider_test extends provider_testcase {
    /**
     * Helper to insert a notification ledger row directly.
     *
     * @param int $pollid Poll ID.
     * @param int $optionid Option ID.
     * @param int $userid Recipient user ID.
     * @param int $sentby Sender user ID.
     * @param int $confirmseq Confirmation sequence number.
     * @return int Inserted record ID.
     */
    private function insert_notif(int $pollid, int $optionid, int $userid, int $sentby, int $confirmseq = 1): int {
        global $DB;

        return (int) $DB->insert_record('praisonslotpoll_notifs', (object) [
            'pollid' => $pollid,
            'optionid' => $optionid,
            'userid' => $userid,
            'groupid' => 0,
            'eventtype' => manager::NOTIF_EVENT_CONFIRMED,
            'confirmseq' => $confirmseq,
            'sentby' => $sentby,
            'timesent' => time(),
        ]);
    }

    /**
     * Test provider::get_metadata() describes all personal data tables and subsystem links.
     */
    public function test_get_metadata(): void {
        $collection = new collection('mod_praisonslotpoll');
        $newcollection = provider::get_metadata($collection);
        $items = $newcollection->get_collection();

        $this->assertCount(5, $items);

        $byname = [];
        foreach ($items as $item) {
            $byname[$item->get_name()] = $item;
        }

        $this->assertArrayHasKey('praisonslotpoll', $byname);
        $this->assertArrayHasKey('praisonslotpoll_votes', $byname);
        $this->assertArrayHasKey('praisonslotpoll_notifs', $byname);
        $this->assertArrayHasKey('core_ai', $byname);
        $this->assertArrayHasKey('core_calendar', $byname);

        $pollfields = $byname['praisonslotpoll']->get_privacy_fields();
        $this->assertArrayHasKey('confirmedby', $pollfields);
        $this->assertArrayHasKey('confirmnote', $pollfields);
        $this->assertArrayHasKey('timeconfirmed', $pollfields);

        $votefields = $byname['praisonslotpoll_votes']->get_privacy_fields();
        $this->assertArrayHasKey('pollid', $votefields);
        $this->assertArrayHasKey('optionid', $votefields);
        $this->assertArrayHasKey('userid', $votefields);
        $this->assertArrayHasKey('groupid', $votefields);
        $this->assertArrayHasKey('timecreated', $votefields);
        $this->assertArrayHasKey('timemodified', $votefields);

        $notiffields = $byname['praisonslotpoll_notifs']->get_privacy_fields();
        $this->assertArrayHasKey('pollid', $notiffields);
        $this->assertArrayHasKey('optionid', $notiffields);
        $this->assertArrayHasKey('userid', $notiffields);
        $this->assertArrayHasKey('groupid', $notiffields);
        $this->assertArrayHasKey('eventtype', $notiffields);
        $this->assertArrayHasKey('confirmseq', $notiffields);
        $this->assertArrayHasKey('sentby', $notiffields);
        $this->assertArrayHasKey('timesent', $notiffields);
    }

    /**
     * Test provider::get_contexts_for_userid() and provider::get_users_in_context().
     */
    public function test_get_contexts_for_userid_and_users_in_context(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $student3 = $gen->create_and_enrol($course, 'student');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Poll 1']);
        $poll2 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Poll 2']);

        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $mgr2 = manager::create_from_instance((int) $poll2->id);
        $opt1 = array_values($mgr1->get_options())[0];
        $opt2 = array_values($mgr2->get_options())[0];

        $ctx1 = context_module::instance((int) $poll1->cmid);
        $ctx2 = context_module::instance((int) $poll2->cmid);

        $mgr1->cast_votes((int) $student1->id, [(int) $opt1->id]);
        $mgr2->cast_votes((int) $student2->id, [(int) $opt2->id]);
        $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student1->id, (int) $teacher->id);

        // Verify contexts per user.
        $this->assertEquals([$ctx1->id], provider::get_contexts_for_userid((int) $student1->id)->get_contextids());
        $this->assertEquals([$ctx2->id], provider::get_contexts_for_userid((int) $student2->id)->get_contextids());
        $this->assertEquals([$ctx1->id], provider::get_contexts_for_userid((int) $teacher->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid((int) $student3->id)->get_contextids());

        // Verify users in poll 1 context (student1 + teacher sender, not student2 or student3).
        $userlist1 = new userlist($ctx1, 'mod_praisonslotpoll');
        provider::get_users_in_context($userlist1);
        $ids1 = $userlist1->get_userids();
        sort($ids1, SORT_NUMERIC);
        $expected1 = [(int) $teacher->id, (int) $student1->id];
        sort($expected1, SORT_NUMERIC);
        $this->assertEquals($expected1, $ids1);

        // Verify users in poll 2 context (only student2).
        $userlist2 = new userlist($ctx2, 'mod_praisonslotpoll');
        provider::get_users_in_context($userlist2);
        $this->assertEquals([(int) $student2->id], $userlist2->get_userids());

        // Non-module context returns empty userlist.
        $coursectx = context_course::instance((int) $course->id);
        $courseuserlist = new userlist($coursectx, 'mod_praisonslotpoll');
        provider::get_users_in_context($courseuserlist);
        $this->assertEmpty($courseuserlist->get_userids());
    }

    /**
     * Test provider::export_user_data() exports only the targeted user's votes and notifications.
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Poll Export']);
        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $opts = array_values($mgr1->get_options());

        $mgr1->cast_votes((int) $student1->id, [(int) $opts[0]->id]);
        $mgr1->cast_votes((int) $student2->id, [(int) $opts[1]->id]);
        $this->insert_notif((int) $poll1->id, (int) $opts[0]->id, (int) $student1->id, (int) $teacher->id);
        $this->insert_notif((int) $poll1->id, (int) $opts[0]->id, (int) $student2->id, (int) $teacher->id);

        $ctx1 = context_module::instance((int) $poll1->cmid);
        $this->export_context_data_for_user((int) $student1->id, $ctx1, 'mod_praisonslotpoll');

        $writer = writer::with_context($ctx1);
        $this->assertTrue($writer->has_any_data());

        $data = $writer->get_data([]);
        $this->assertObjectHasProperty('votes', $data);
        $this->assertObjectHasProperty('notifications', $data);
        $this->assertCount(1, $data->votes);
        $this->assertSame((int) $opts[0]->id, (int) $data->votes[0]->optionid);
        $this->assertCount(1, $data->notifications);
        $this->assertSame((int) $opts[0]->id, (int) $data->notifications[0]->optionid);
        $this->assertSame(manager::NOTIF_EVENT_CONFIRMED, $data->notifications[0]->eventtype);
    }

    /**
     * Test provider::delete_data_for_user() deletes only the targeted user in the targeted context.
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Poll 1']);
        $poll2 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Poll 2']);

        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $mgr2 = manager::create_from_instance((int) $poll2->id);
        $opt1 = array_values($mgr1->get_options())[0];
        $opt2 = array_values($mgr2->get_options())[0];

        $mgr1->cast_votes((int) $student1->id, [(int) $opt1->id]);
        $mgr1->cast_votes((int) $student2->id, [(int) $opt1->id]);
        $mgr2->cast_votes((int) $student1->id, [(int) $opt2->id]);

        $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student1->id, (int) $teacher->id);
        $notif2id = $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student2->id, (int) $teacher->id);
        $this->insert_notif((int) $poll2->id, (int) $opt2->id, (int) $student1->id, (int) $teacher->id);

        $ctx1 = context_module::instance((int) $poll1->cmid);

        // Delete student1 data ONLY in poll1.
        $approved = new approved_contextlist($student1, 'mod_praisonslotpoll', [$ctx1->id]);
        provider::delete_data_for_user($approved);

        // Student1 wiped in poll1, untouched in poll2; student2 untouched in poll1.
        $this->assertFalse($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $poll1->id,
            'userid' => $student1->id,
        ]));
        $this->assertFalse($DB->record_exists('praisonslotpoll_notifs', [
            'pollid' => $poll1->id,
            'userid' => $student1->id,
        ]));
        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $poll1->id,
            'userid' => $student2->id,
        ]));
        $this->assertTrue($DB->record_exists('praisonslotpoll_notifs', ['id' => $notif2id]));
        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $poll2->id,
            'userid' => $student1->id,
        ]));
        $this->assertTrue($DB->record_exists('praisonslotpoll_notifs', [
            'pollid' => $poll2->id,
            'userid' => $student1->id,
        ]));

        // Deleting teacher anonymizes sentby to 0 without deleting student2's notification record.
        $teacherapproved = new approved_contextlist($teacher, 'mod_praisonslotpoll', [$ctx1->id]);
        provider::delete_data_for_user($teacherapproved);

        $notif2 = $DB->get_record('praisonslotpoll_notifs', ['id' => $notif2id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $notif2->sentby);
    }

    /**
     * Test provider::delete_data_for_users() deletes only selected users within the targeted context.
     */
    public function test_delete_data_for_users(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $student3 = $gen->create_and_enrol($course, 'student');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id]);
        $poll2 = $gen->create_module('praisonslotpoll', ['course' => $course->id]);

        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $mgr2 = manager::create_from_instance((int) $poll2->id);
        $opt1 = array_values($mgr1->get_options())[0];
        $opt2 = array_values($mgr2->get_options())[0];

        $mgr1->cast_votes((int) $student1->id, [(int) $opt1->id]);
        $mgr1->cast_votes((int) $student2->id, [(int) $opt1->id]);
        $mgr1->cast_votes((int) $student3->id, [(int) $opt1->id]);
        $mgr2->cast_votes((int) $student1->id, [(int) $opt2->id]);

        $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student1->id, (int) $teacher->id);
        $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student2->id, (int) $teacher->id);
        $notif3id = $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student3->id, (int) $teacher->id);

        $ctx1 = context_module::instance((int) $poll1->cmid);
        $approvedlist = new approved_userlist($ctx1, 'mod_praisonslotpoll', [
            (int) $student1->id,
            (int) $student2->id,
            (int) $teacher->id,
        ]);
        provider::delete_data_for_users($approvedlist);

        // Only student3 survives in poll1 (with sentby anonymized to 0), and student1 survives in poll2.
        $this->assertSame(1, $DB->count_records('praisonslotpoll_votes', ['pollid' => $poll1->id]));
        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $poll1->id,
            'userid' => $student3->id,
        ]));
        $this->assertSame(1, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll1->id]));
        $notif3 = $DB->get_record('praisonslotpoll_notifs', ['id' => $notif3id], '*', MUST_EXIST);
        $this->assertSame(0, (int) $notif3->sentby);

        $this->assertTrue($DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $poll2->id,
            'userid' => $student1->id,
        ]));
    }

    /**
     * Test provider::delete_data_for_all_users_in_context() wipes only the specified activity context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id]);
        $poll2 = $gen->create_module('praisonslotpoll', ['course' => $course->id]);

        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $mgr2 = manager::create_from_instance((int) $poll2->id);
        $opt1 = array_values($mgr1->get_options())[0];
        $opt2 = array_values($mgr2->get_options())[0];

        $mgr1->cast_votes((int) $student1->id, [(int) $opt1->id]);
        $mgr1->cast_votes((int) $student2->id, [(int) $opt1->id]);
        $mgr2->cast_votes((int) $student1->id, [(int) $opt2->id]);

        $this->insert_notif((int) $poll1->id, (int) $opt1->id, (int) $student1->id, (int) $teacher->id);
        $this->insert_notif((int) $poll2->id, (int) $opt2->id, (int) $student1->id, (int) $teacher->id);

        $ctx1 = context_module::instance((int) $poll1->cmid);
        provider::delete_data_for_all_users_in_context($ctx1);

        $this->assertSame(0, $DB->count_records('praisonslotpoll_votes', ['pollid' => $poll1->id]));
        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll1->id]));

        // Poll 2 data remains completely untouched.
        $this->assertSame(1, $DB->count_records('praisonslotpoll_votes', ['pollid' => $poll2->id]));
        $this->assertSame(1, $DB->count_records('praisonslotpoll_notifs', ['pollid' => $poll2->id]));
    }

    /**
     * Test teacher who confirms a slot with notify=false is discovered, exported, and anonymized by all delete methods.
     */
    public function test_teacher_confirmed_without_notifications_privacy_lifecycle(): void {
        global $DB;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher1 = $gen->create_and_enrol($course, 'editingteacher');
        $teacher2 = $gen->create_and_enrol($course, 'editingteacher');

        $poll1 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Silent Confirm 1']);
        $poll2 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Silent Confirm 2']);
        $poll3 = $gen->create_module('praisonslotpoll', ['course' => $course->id, 'name' => 'Silent Confirm 3']);

        $mgr1 = manager::create_from_instance((int) $poll1->id);
        $mgr2 = manager::create_from_instance((int) $poll2->id);
        $mgr3 = manager::create_from_instance((int) $poll3->id);
        $opt1 = array_values($mgr1->get_options())[0];
        $opt2 = array_values($mgr2->get_options())[0];
        $opt3 = array_values($mgr3->get_options())[0];

        // Confirm with notify=false so zero notification ledger rows exist.
        $mgr1->confirm_slot((int) $opt1->id, (int) $teacher1->id, 'Confirmed silently 1', false, false);
        $mgr2->confirm_slot((int) $opt2->id, (int) $teacher1->id, 'Confirmed silently 2', false, false);
        $mgr3->confirm_slot((int) $opt3->id, (int) $teacher2->id, 'Confirmed silently 3', false, false);

        $this->assertSame(0, $DB->count_records('praisonslotpoll_notifs'));

        $ctx1 = context_module::instance((int) $poll1->cmid);
        $ctx2 = context_module::instance((int) $poll2->cmid);
        $ctx3 = context_module::instance((int) $poll3->cmid);

        // 1. get_contexts_for_userid discovers both contexts for teacher1.
        $ctxids = provider::get_contexts_for_userid((int) $teacher1->id)->get_contextids();
        sort($ctxids, SORT_NUMERIC);
        $expectedctx = [(int) $ctx1->id, (int) $ctx2->id];
        sort($expectedctx, SORT_NUMERIC);
        $this->assertEquals($expectedctx, $ctxids);

        // 2. get_users_in_context includes teacher1 in ctx1 even without votes or notifications.
        $userlist = new userlist($ctx1, 'mod_praisonslotpoll');
        provider::get_users_in_context($userlist);
        $this->assertEquals([(int) $teacher1->id], $userlist->get_userids());

        // 3. export_user_data exports confirmations for teacher1.
        $this->export_context_data_for_user((int) $teacher1->id, $ctx1, 'mod_praisonslotpoll');
        $writer = writer::with_context($ctx1);
        $this->assertTrue($writer->has_any_data());
        $exported = $writer->get_data([]);
        $this->assertObjectHasProperty('confirmations', $exported);
        $this->assertCount(1, $exported->confirmations);
        $this->assertSame((int) $opt1->id, (int) $exported->confirmations[0]->optionid);
        $this->assertSame('Confirmed silently 1', $exported->confirmations[0]->confirmnote);
        $this->assertNotEmpty($exported->confirmations[0]->timeconfirmed);

        // 4. delete_data_for_user anonymizes confirmedby=0 ONLY in ctx1.
        $approved = new approved_contextlist($teacher1, 'mod_praisonslotpoll', [$ctx1->id]);
        provider::delete_data_for_user($approved);
        $this->assertSame(0, (int) $DB->get_field('praisonslotpoll', 'confirmedby', ['id' => $poll1->id]));
        $this->assertSame((int) $teacher1->id, (int) $DB->get_field('praisonslotpoll', 'confirmedby', ['id' => $poll2->id]));

        // 5. delete_data_for_users anonymizes confirmedby=0 ONLY in ctx2.
        $approvedusers = new approved_userlist($ctx2, 'mod_praisonslotpoll', [(int) $teacher1->id]);
        provider::delete_data_for_users($approvedusers);
        $this->assertSame(0, (int) $DB->get_field('praisonslotpoll', 'confirmedby', ['id' => $poll2->id]));
        $this->assertSame((int) $teacher2->id, (int) $DB->get_field('praisonslotpoll', 'confirmedby', ['id' => $poll3->id]));

        // 6. delete_data_for_all_users_in_context anonymizes confirmedby=0 in ctx3.
        provider::delete_data_for_all_users_in_context($ctx3);
        $this->assertSame(0, (int) $DB->get_field('praisonslotpoll', 'confirmedby', ['id' => $poll3->id]));
    }
}
