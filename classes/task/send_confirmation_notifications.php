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

namespace mod_praisonslotpoll\task;

use core\message\message;
use core\task\adhoc_task;
use core\url;
use core_date;
use core_user;
use mod_praisonslotpoll\manager;

/**
 * Adhoc task to dispatch idempotent slot confirmation notifications via Moodle Messaging.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_confirmation_notifications extends adhoc_task {
    /**
     * Execute the notification task.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $data = $this->get_custom_data();
        if (empty($data->pollid) || empty($data->optionid)) {
            return;
        }

        $pollid = (int) $data->pollid;
        $optionid = (int) $data->optionid;
        $confirmseq = max(1, (int) ($data->confirmseq ?? 1));
        $sentby = (int) ($data->sentby ?? 0);
        $groupid = max(0, (int) ($data->groupid ?? 0));
        $note = trim((string) ($data->note ?? ''));

        $poll = $DB->get_record('praisonslotpoll', ['id' => $pollid]);
        if (!$poll || (int) $poll->confirmedoptionid !== $optionid) {
            // Poll was deleted, reopened, or re-confirmed with a different slot.
            return;
        }

        if (isset($data->timeconfirmed) && (int) $poll->timeconfirmed !== (int) $data->timeconfirmed) {
            // Poll was reopened and re-confirmed after this task was queued.
            return;
        }

        $option = $DB->get_record('praisonslotpoll_options', [
            'id' => $optionid,
            'pollid' => $pollid,
        ]);
        if (!$option) {
            return;
        }

        $pollmanager = manager::create_from_instance($pollid);
        $context = $pollmanager->get_context();
        $course = $pollmanager->get_course();
        $cm = $pollmanager->get_cm();

        // Resolve recipients strictly from enrolled users with view capability.
        $recipients = get_enrolled_users(
            $context,
            'mod/praisonslotpoll:view',
            $groupid,
            'u.*',
            'u.id ASC',
            0,
            0,
            true
        );
        if (empty($recipients)) {
            return;
        }

        // When targeting all participants on a grouping-restricted activity, filter to grouping members.
        if ($groupid === 0 && !empty($cm->groupingid)) {
            $groupingmembers = groups_get_grouping_members((int) $cm->groupingid, 'u.id');
            if (empty($groupingmembers)) {
                return;
            }
            $recipients = array_intersect_key($recipients, $groupingmembers);
            if (empty($recipients)) {
                return;
            }
        }

        $sender = null;
        if ($sentby > 0) {
            $sender = $DB->get_record('user', ['id' => $sentby, 'deleted' => 0, 'suspended' => 0]);
        }
        if (!$sender) {
            $sender = core_user::get_noreply_user();
        }

        $pollname = format_string($poll->name, true, ['context' => $context]);
        $coursename = format_string($course->fullname, true, ['context' => \core\context\course::instance($course->id)]);
        $activityurl = (new url('/mod/praisonslotpoll/view.php', ['id' => $cm->id]))->out(false);
        $location = !empty($option->location)
            ? format_string($option->location, true, ['context' => $context])
            : '';
        $optlabel = !empty($option->label)
            ? format_string($option->label, true, ['context' => $context])
            : '';

        $now = time();

        foreach ($recipients as $recipient) {
            if (!empty($recipient->deleted) || !empty($recipient->suspended)) {
                continue;
            }

            $ledgerkey = [
                'pollid' => $pollid,
                'optionid' => $optionid,
                'userid' => (int) $recipient->id,
                'eventtype' => manager::NOTIF_EVENT_CONFIRMED,
                'confirmseq' => $confirmseq,
            ];

            if ($DB->record_exists('praisonslotpoll_notifs', $ledgerkey)) {
                continue;
            }

            $ledgerrecord = (object) array_merge($ledgerkey, [
                'groupid' => $groupid,
                'sentby' => $sentby,
                'timesent' => $now,
            ]);

            try {
                $DB->insert_record('praisonslotpoll_notifs', $ledgerrecord);
            } catch (\dml_write_exception $e) {
                // Another worker already claimed this idempotency key.
                continue;
            }

            $tz = core_date::get_user_timezone($recipient);
            $slotformatted = manager::format_option_label($option, $tz);

            $a = (object) [
                'pollname' => $pollname,
                'coursename' => $coursename,
                'slot' => $slotformatted,
                'label' => $optlabel,
                'location' => $location,
                'note' => $note,
                'url' => $activityurl,
            ];

            $subject = get_string('message:slotconfirmedsubject', 'mod_praisonslotpoll', $a);
            $smallmessage = get_string('message:slotconfirmedsmall', 'mod_praisonslotpoll', $a);

            $plainlines = [
                get_string('message:slotconfirmedbody', 'mod_praisonslotpoll', $a),
            ];
            if ($location !== '') {
                $plainlines[] = get_string('location', 'mod_praisonslotpoll') . ': ' . $location;
            }
            if ($note !== '') {
                $plainlines[] = get_string('confirmnote', 'mod_praisonslotpoll') . ': ' . $note;
            }
            $plainlines[] = $activityurl;

            $htmlparts = [
                '<p>' . s(get_string('message:slotconfirmedbody', 'mod_praisonslotpoll', $a)) . '</p>',
            ];
            if ($location !== '') {
                $htmlparts[] = '<p><strong>' . s(get_string('location', 'mod_praisonslotpoll')) . ':</strong> '
                    . s($location) . '</p>';
            }
            if ($note !== '') {
                $htmlparts[] = '<p><strong>' . s(get_string('confirmnote', 'mod_praisonslotpoll')) . ':</strong> '
                    . s($note) . '</p>';
            }
            $htmlparts[] = '<p><a href="' . s($activityurl) . '">' . s($pollname) . '</a></p>';

            $message = new message();
            $message->component = 'mod_praisonslotpoll';
            $message->name = 'slotconfirmed';
            $message->userfrom = $sender;
            $message->userto = $recipient;
            $message->subject = $subject;
            $message->fullmessage = implode("\n\n", $plainlines);
            $message->fullmessageformat = (int) FORMAT_PLAIN;
            $message->fullmessagehtml = implode("\n", $htmlparts);
            $message->smallmessage = $smallmessage;
            $message->notification = 1;
            $message->contexturl = $activityurl;
            $message->contexturlname = $pollname;
            $message->courseid = (int) $course->id;

            message_send($message);
        }
    }
}
