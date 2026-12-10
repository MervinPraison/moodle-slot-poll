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

use core\di;
use core\output\action_link;
use core\output\pix_icon;
use core_calendar\output\humandate;
use core_courseformat\local\overview\overviewfactory;
use core_courseformat\output\local\overview\overviewdialog;
use mod_praisonslotpoll\output\report_page;
use mod_praisonslotpoll\output\view_page;
use moodle_exception;
use stdClass;

/**
 * Tests for output renderables, renderer, AI helper positive/security paths, and Moodle 5.0+ course overview.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\output\view_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\output\report_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\output\renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\ai_helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_praisonslotpoll\courseformat\overview::class)]
final class output_and_overview_test extends \advanced_testcase {
    /**
     * Test view_page and report_page export_for_template() and renderer::render() for students, teachers, and SEPARATEGROUPS.
     */
    public function test_view_and_report_pages_export_and_render(): void {
        global $PAGE;

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group Alpha']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group Beta']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $studenta = $gen->create_and_enrol($course, 'student', [
            'firstname' => 'Alice',
            'lastname' => 'Alpha',
            'email' => 'alice.alpha@example.com',
        ]);
        $studentb = $gen->create_and_enrol($course, 'student', [
            'firstname' => 'Bob',
            'lastname' => 'Beta',
            'email' => 'bob.beta@example.com',
        ]);
        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            [
                'course' => $course->id,
                'name' => 'Renderable Poll',
                'showresults' => manager::SHOW_RESULTS_ALWAYS,
                'publishnames' => 1,
                'slots' => [],
            ],
            ['groupmode' => SEPARATEGROUPS]
        );
        $opta = $plugingen->create_option((int) $poll->id, [
            'label' => 'Alpha Session',
            'location' => 'Room 101',
            'groupid' => (int) $groupa->id,
        ]);
        $optb = $plugingen->create_option((int) $poll->id, [
            'label' => 'Beta Session',
            'location' => 'Room 202',
            'groupid' => (int) $groupb->id,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $manager->cast_votes((int) $studenta->id, [(int) $opta->id], (int) $groupa->id);
        $manager->cast_votes((int) $studentb->id, [(int) $optb->id], (int) $groupb->id);

        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/praisonslotpoll/view.php', ['id' => $poll->cmid]);
        $PAGE->set_course($course);
        $PAGE->set_cm($manager->get_cm(), $course);
        $renderer = $PAGE->get_renderer('mod_praisonslotpoll');

        // 1. Open poll view_page for studentA verifies selectioncounttemplate uses {$a} and renders cleanly.
        $this->setUser($studenta);
        $openview = new view_page($manager, (int) $studenta->id, (int) $groupa->id);
        $opendata = $openview->export_for_template($renderer);
        $this->assertStringContainsString('{$a}', $opendata['selectioncounttemplate']);
        $this->assertTrue($opendata['canvote']);
        $this->assertFalse($opendata['canconfirm']);
        $this->assertFalse($opendata['isconfirmed']);
        $openhtml = $renderer->render($openview);
        $this->assertStringContainsString('Alpha Session', $openhtml);
        $this->assertStringNotContainsString('Beta Session', $openhtml);

        // 2. Confirm Group A slot; verify Group A and teacher see confirmed banner + iCal, while Group B does NOT.
        $manager->confirm_slot((int) $opta->id, (int) $teacher->id, 'Alpha confirmed note', true, false, (int) $groupa->id);

        $this->setUser($studenta);
        $viewa = new view_page($manager, (int) $studenta->id, (int) $groupa->id);
        $dataa = $viewa->export_for_template($renderer);
        $this->assertTrue($dataa['isconfirmed']);
        $this->assertNotNull($dataa['confirmedslot']);
        $this->assertStringContainsString('ical.php', $dataa['confirmedslot']['icalurl']);
        $htmla = $renderer->render($viewa);
        $this->assertStringContainsString('Alpha confirmed note', $htmla);
        $this->assertStringContainsString('ical.php', $htmla);

        $this->setUser($studentb);
        $viewb = new view_page($manager, (int) $studentb->id, (int) $groupb->id);
        $datab = $viewb->export_for_template($renderer);
        $this->assertFalse($datab['isconfirmed']);
        $this->assertNull($datab['confirmedslot']);
        $htmlb = $renderer->render($viewb);
        $this->assertStringNotContainsString('Alpha confirmed note', $htmlb);
        $this->assertStringNotContainsString('ical.php', $htmlb);

        // 3. Teacher view_page and report_page export + render cleanly with zero email keys in report rows.
        $this->setUser($teacher);
        $teacherview = new view_page($manager, (int) $teacher->id, 0);
        $teacherdata = $teacherview->export_for_template($renderer);
        $this->assertTrue($teacherdata['isconfirmed']);
        $this->assertTrue($teacherdata['showreopenpanel']);
        $this->assertTrue($teacherdata['canviewreport']);
        $this->assertStringContainsString('Alpha confirmed note', $renderer->render($teacherview));

        $report = new report_page($manager, (int) $teacher->id, 0);
        $reportdata = $report->export_for_template($renderer);
        $this->assertTrue($reportdata['hasrows']);
        $this->assertNotEmpty($reportdata['rows']);
        foreach ($reportdata['rows'] as $row) {
            $this->assertArrayNotHasKey('email', $row);
            $this->assertArrayHasKey('fullname', $row);
            $this->assertArrayHasKey('cells', $row);
        }
        $reporthtml = $renderer->render($report);
        $this->assertStringContainsString('Alice Alpha', $reporthtml);
        $this->assertStringContainsString('Bob Beta', $reporthtml);
        $this->assertStringNotContainsString('alice.alpha@example.com', $reporthtml);
        $this->assertStringNotContainsString('bob.beta@example.com', $reporthtml);
    }

    /**
     * Test ai_helper::draft_confirmation_note() and summarize_availability() with mocked core_ai\manager.
     */
    public function test_ai_helper_positive_zero_pii_html_strip_and_security(): void {
        global $DB;

        if (!class_exists(\core_ai\manager::class)) {
            $this->markTestSkipped('Requires Moodle Core AI subsystem (4.5+).');
        }

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        /** @var \mod_praisonslotpoll_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('mod_praisonslotpoll');

        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $gen->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $gen->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $groupateacher = $gen->create_and_enrol($course, 'teacher');
        $studenta = $gen->create_and_enrol($course, 'student', [
            'firstname' => 'PiiFirstUnique',
            'lastname' => 'PiiLastUnique',
            'email' => 'secret.student.pii@example.com',
        ]);
        groups_add_member($groupa->id, $groupateacher->id);
        groups_add_member($groupa->id, $studenta->id);

        $poll = $gen->create_module(
            'praisonslotpoll',
            ['course' => $course->id, 'name' => 'AI Scheduling Poll', 'slots' => []],
            ['groupmode' => SEPARATEGROUPS]
        );
        $opta = $plugingen->create_option((int) $poll->id, [
            'label' => 'Tuesday Morning',
            'location' => 'Lab 3B',
            'groupid' => (int) $groupa->id,
        ]);
        $optb = $plugingen->create_option((int) $poll->id, [
            'label' => 'Wednesday Afternoon',
            'location' => 'Lab 4C',
            'groupid' => (int) $groupb->id,
        ]);

        $manager = manager::create_from_instance((int) $poll->id);
        $context = $manager->get_context();
        $manager->cast_votes((int) $studenta->id, [(int) $opta->id], (int) $groupa->id);

        $teacherrole = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        assign_capability('mod/praisonslotpoll:confirm', CAP_ALLOW, $teacherrole->id, $context->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $teacherrole->id, $context->id);

        \core_ai\manager::user_policy_accepted((int) $teacher->id, (int) $context->id);
        \core_ai\manager::user_policy_accepted((int) $groupateacher->id, (int) $context->id);

        $capturedprompts = [];
        $refmethod = new \ReflectionMethod(\core_ai\manager::class, 'get_providers_for_actions');
        if ($refmethod->isStatic()) {
            // Moodle 4.5 LTS defines get_providers_for_actions() as static, which PHPUnit mocks cannot stub.
            $promptsink = new stdClass();
            $promptsink->prompts = [];
            $mock = new class ($DB, $promptsink) extends \core_ai\manager {
                /** @var stdClass Prompt capture sink. */
                private stdClass $sink;

                /**
                 * Constructor.
                 *
                 * @param \moodle_database $db Database handle.
                 * @param stdClass $sink Prompt sink.
                 */
                public function __construct(\moodle_database $db, stdClass $sink) {
                    $this->sink = $sink;
                }

                /**
                 * Return a synthetic enabled provider for generate_text.
                 *
                 * @param array $actions Requested actions.
                 * @param bool $enabledonly Enabled only flag.
                 * @return array
                 */
                public static function get_providers_for_actions(array $actions, bool $enabledonly = false): array {
                    return [
                        \core_ai\aiactions\generate_text::class => [new stdClass()],
                    ];
                }

                /**
                 * Capture prompt text and return synthetic HTML response.
                 *
                 * @param \core_ai\aiactions\base $action Action instance.
                 * @return \core_ai\aiactions\responses\response_base
                 */
                public function process_action(
                    \core_ai\aiactions\base $action
                ): \core_ai\aiactions\responses\response_base {
                    $this->sink->prompts[] = (string) $action->get_configuration('prompttext');
                    $response = new \core_ai\aiactions\responses\response_generate_text(true);
                    $response->set_response_data([
                        'generatedcontent' => '<p>Confirmed for <strong>Tuesday Morning</strong> in Lab 3B.</p>',
                    ]);
                    return $response;
                }
            };
            $capturedprompts = &$promptsink->prompts;
        } else {
            $mock = $this->createMock(\core_ai\manager::class);
            $mock->method('get_providers_for_actions')->willReturn([
                \core_ai\aiactions\generate_text::class => [new stdClass()],
            ]);
            if (method_exists(\core_ai\manager::class, 'is_action_enabled_in_context')) {
                $mock->method('is_action_enabled_in_context')->willReturn(true);
            }
            $mock->method('process_action')->willReturnCallback(
                static function (\core_ai\aiactions\base $action) use (&$capturedprompts) {
                    $capturedprompts[] = (string) $action->get_configuration('prompttext');
                    $response = new \core_ai\aiactions\responses\response_generate_text(true);
                    $response->set_response_data([
                        'generatedcontent' => '<p>Confirmed for <strong>Tuesday Morning</strong> in Lab 3B.</p>',
                    ]);
                    return $response;
                }
            );
        }

        di::set(\core_ai\manager::class, $mock);

        try {
            $this->assertTrue(ai_helper::is_available($context, (int) $teacher->id));

            // 1. Positive path: draft_confirmation_note strips HTML and sends zero PII.
            $draft = ai_helper::draft_confirmation_note($manager, (int) $opta->id, (int) $teacher->id, (int) $groupa->id);
            $this->assertSame('Confirmed for Tuesday Morning in Lab 3B.', $draft);
            $this->assertCount(1, $capturedprompts);
            $this->assertStringContainsString('AI Scheduling Poll', $capturedprompts[0]);
            $this->assertStringContainsString('Lab 3B', $capturedprompts[0]);
            $this->assertStringNotContainsString('PiiFirstUnique', $capturedprompts[0]);
            $this->assertStringNotContainsString('PiiLastUnique', $capturedprompts[0]);
            $this->assertStringNotContainsString('secret.student.pii@example.com', $capturedprompts[0]);

            // 2. Positive path: summarize_availability strips HTML and sends zero PII.
            $summary = ai_helper::summarize_availability($manager, (int) $teacher->id, (int) $groupa->id);
            $this->assertSame('Confirmed for Tuesday Morning in Lab 3B.', $summary);
            $this->assertCount(2, $capturedprompts);
            $this->assertStringContainsString('Total respondents: 1', $capturedprompts[1]);
            $this->assertStringNotContainsString('PiiFirstUnique', $capturedprompts[1]);
            $this->assertStringNotContainsString('PiiLastUnique', $capturedprompts[1]);
            $this->assertStringNotContainsString('secret.student.pii@example.com', $capturedprompts[1]);

            // 3. SEPARATEGROUPS rejections: $groupid = -1 and wrong group on both AI methods.
            try {
                ai_helper::draft_confirmation_note($manager, (int) $opta->id, (int) $teacher->id, -1);
                $this->fail('Expected draft_confirmation_note with groupid=-1 to throw error:invalidgroup.');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:invalidgroup', $ex->errorcode);
            }

            try {
                ai_helper::draft_confirmation_note($manager, (int) $optb->id, (int) $groupateacher->id, (int) $groupa->id);
                $this->fail('Expected restricted teacher drafting for Group B option to throw error:invalidgroup.');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:invalidgroup', $ex->errorcode);
            }

            try {
                ai_helper::summarize_availability($manager, (int) $teacher->id, -1);
                $this->fail('Expected summarize_availability with groupid=-1 to throw error:invalidgroup.');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:invalidgroup', $ex->errorcode);
            }

            try {
                ai_helper::summarize_availability($manager, (int) $groupateacher->id, (int) $groupb->id);
                $this->fail('Expected restricted teacher summarizing Group B to throw error:invalidgroup.');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:invalidgroup', $ex->errorcode);
            }

            // 4. Reject draft_confirmation_note when poll is already confirmed.
            $manager->confirm_slot((int) $opta->id, (int) $teacher->id, 'Finalized', false, false, (int) $groupa->id);
            try {
                ai_helper::draft_confirmation_note($manager, (int) $opta->id, (int) $teacher->id, (int) $groupa->id);
                $this->fail('Expected draft_confirmation_note on confirmed poll to throw error:pollconfirmed.');
            } catch (moodle_exception $ex) {
                $this->assertSame('error:pollconfirmed', $ex->errorcode);
            }
        } finally {
            di::reset_container();
        }
    }

    /**
     * Test Moodle 5.0+ courseformat overview integration for teachers and students.
     */
    public function test_courseformat_overview_teacher_and_student(): void {
        if (!class_exists(\core_courseformat\activityoverviewbase::class)) {
            $this->markTestSkipped('Requires Moodle 5.0+');
        }

        $this->resetAfterTest();

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $closeat = time() + (2 * DAYSECS);
        $pollwithdue = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'name' => 'Overview Poll Due',
            'closeat' => $closeat,
        ]);
        $pollnodue = $gen->create_module('praisonslotpoll', [
            'course' => $course->id,
            'name' => 'Overview Poll No Due',
            'closeat' => 0,
        ]);

        $manager = manager::create_from_instance((int) $pollwithdue->id);
        $opt1 = array_values($manager->get_options())[0];
        $manager->cast_votes((int) $student1->id, [(int) $opt1->id]);

        $cmwithdue = get_fast_modinfo($course)->get_cm((int) $pollwithdue->cmid);
        $cmnodue = get_fast_modinfo($course)->get_cm((int) $pollnodue->cmid);

        // 1. Teacher view: due date, actions overview, respondents dialog, pollstatus, responded=null.
        $this->setUser($teacher);
        $teacheroverview = overviewfactory::create($cmwithdue);

        $due = $teacheroverview->get_due_date_overview();
        $this->assertNotNull($due);
        $this->assertSame($closeat, $due->get_value());
        $this->assertInstanceOf(humandate::class, $due->get_content());

        $nodueoverview = overviewfactory::create($cmnodue)->get_due_date_overview();
        $this->assertNotNull($nodueoverview);
        $this->assertNull($nodueoverview->get_value());
        $this->assertSame('-', $nodueoverview->get_content());

        $actions = $teacheroverview->get_actions_overview();
        $this->assertNotNull($actions);
        $this->assertInstanceOf(action_link::class, $actions->get_content());
        $this->assertSame(get_string('respondentscount', 'mod_praisonslotpoll', 1), $actions->get_value());

        $teacherextras = $teacheroverview->get_extra_overview_items();
        $this->assertSame(get_string('statusopen', 'mod_praisonslotpoll'), $teacherextras['pollstatus']->get_value());
        $this->assertSame(1, $teacherextras['respondents']->get_value());
        $this->assertInstanceOf(overviewdialog::class, $teacherextras['respondents']->get_content());
        $this->assertNull($teacherextras['responded']);

        // Student 1 has voted, so actions and respondents are hidden while the response icon is shown.
        $this->setUser($student1);
        $student1overview = overviewfactory::create($cmwithdue);
        $this->assertNull($student1overview->get_actions_overview());
        $s1extras = $student1overview->get_extra_overview_items();
        $this->assertNull($s1extras['respondents']);
        $this->assertTrue($s1extras['responded']->get_value());
        $this->assertInstanceOf(pix_icon::class, $s1extras['responded']->get_content());

        // Student 2 has not voted yet, so the response indicator should be false with a dash placeholder.
        $this->setUser($student2);
        $student2overview = overviewfactory::create($cmwithdue);
        $s2extras = $student2overview->get_extra_overview_items();
        $this->assertFalse($s2extras['responded']->get_value());
        $this->assertSame('-', $s2extras['responded']->get_content());
    }
}
