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

namespace mod_praisonslotpoll\privacy;

use core\context\module as context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   privacy
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Return the fields which contain personal data.
     *
     * @param collection $items A reference to the collection to use to store the metadata.
     * @return collection The updated collection of metadata items.
     */
    public static function get_metadata(collection $items): collection {
        $items->add_database_table(
            'praisonslotpoll',
            [
                'confirmedby' => 'privacy:metadata:praisonslotpoll:confirmedby',
                'confirmnote' => 'privacy:metadata:praisonslotpoll:confirmnote',
                'timeconfirmed' => 'privacy:metadata:praisonslotpoll:timeconfirmed',
            ],
            'privacy:metadata:praisonslotpoll'
        );

        $items->add_database_table(
            'praisonslotpoll_votes',
            [
                'pollid' => 'privacy:metadata:praisonslotpoll_votes:pollid',
                'optionid' => 'privacy:metadata:praisonslotpoll_votes:optionid',
                'userid' => 'privacy:metadata:praisonslotpoll_votes:userid',
                'groupid' => 'privacy:metadata:praisonslotpoll_votes:groupid',
                'timecreated' => 'privacy:metadata:praisonslotpoll_votes:timecreated',
                'timemodified' => 'privacy:metadata:praisonslotpoll_votes:timemodified',
            ],
            'privacy:metadata:praisonslotpoll_votes'
        );

        $items->add_database_table(
            'praisonslotpoll_notifs',
            [
                'pollid' => 'privacy:metadata:praisonslotpoll_notifs:pollid',
                'optionid' => 'privacy:metadata:praisonslotpoll_notifs:optionid',
                'userid' => 'privacy:metadata:praisonslotpoll_notifs:userid',
                'groupid' => 'privacy:metadata:praisonslotpoll_notifs:groupid',
                'eventtype' => 'privacy:metadata:praisonslotpoll_notifs:eventtype',
                'confirmseq' => 'privacy:metadata:praisonslotpoll_notifs:confirmseq',
                'sentby' => 'privacy:metadata:praisonslotpoll_notifs:sentby',
                'timesent' => 'privacy:metadata:praisonslotpoll_notifs:timesent',
            ],
            'privacy:metadata:praisonslotpoll_notifs'
        );

        $items->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        $items->add_subsystem_link('core_calendar', [], 'privacy:metadata:core_calendar');

        return $items;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user ID.
     * @return contextlist The list of contexts containing user info for the user.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $votesql = "SELECT c.id
                      FROM {context} c
                INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                INNER JOIN {praisonslotpoll_votes} v ON v.pollid = p.id
                     WHERE v.userid = :userid";

        $params = [
            'modname' => 'praisonslotpoll',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ];
        $contextlist->add_from_sql($votesql, $params);

        $notifsql = "SELECT c.id
                       FROM {context} c
                 INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                 INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                 INNER JOIN {praisonslotpoll_notifs} n ON n.pollid = p.id
                      WHERE n.userid = :userid OR n.sentby = :sentby";

        $notifparams = [
            'modname' => 'praisonslotpoll',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
            'sentby' => $userid,
        ];
        $contextlist->add_from_sql($notifsql, $notifparams);

        $confirmsql = "SELECT c.id
                         FROM {context} c
                   INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                   INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                   INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                        WHERE p.confirmedby = :userid";
        $contextlist->add_from_sql($confirmsql, $params);

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        if (!$context instanceof context_module) {
            return;
        }

        $params = [
            'cmid' => $context->instanceid,
            'modname' => 'praisonslotpoll',
        ];

        $votesql = "SELECT v.userid
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {praisonslotpoll} p ON p.id = cm.instance
                      JOIN {praisonslotpoll_votes} v ON v.pollid = p.id
                     WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $votesql, $params);

        $notifusersql = "SELECT n.userid
                           FROM {course_modules} cm
                           JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                           JOIN {praisonslotpoll} p ON p.id = cm.instance
                           JOIN {praisonslotpoll_notifs} n ON n.pollid = p.id
                          WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $notifusersql, $params);

        $notifsendersql = "SELECT n.sentby
                             FROM {course_modules} cm
                             JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                             JOIN {praisonslotpoll} p ON p.id = cm.instance
                             JOIN {praisonslotpoll_notifs} n ON n.pollid = p.id
                            WHERE cm.id = :cmid AND n.sentby > 0";
        $userlist->add_from_sql('sentby', $notifsendersql, $params);

        $confirmsql = "SELECT p.confirmedby
                         FROM {course_modules} cm
                         JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                         JOIN {praisonslotpoll} p ON p.id = cm.instance
                        WHERE cm.id = :cmid AND p.confirmedby > 0";
        $userlist->add_from_sql('confirmedby', $confirmsql, $params);
    }

    /**
     * Export personal data for the given approved_contextlist.
     *
     * @param approved_contextlist $contextlist A list of contexts approved for export.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (empty($contextlist->count())) {
            return;
        }

        $user = $contextlist->get_user();
        [$contextsql, $contextparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        $baseparams = [
            'modname' => 'praisonslotpoll',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $user->id,
        ] + $contextparams;

        $bycm = [];
        self::collect_votes_for_export($bycm, $contextsql, $baseparams);
        self::collect_notifs_for_export($bycm, $contextsql, $baseparams, (int)$user->id);
        self::collect_confirmations_for_export($bycm, $contextsql, $baseparams);

        foreach ($bycm as $cmid => $polldata) {
            $context = context_module::instance($cmid);
            self::export_poll_data_for_user($polldata, $context, $user);
        }
    }

    /**
     * Collect vote records grouped by course module ID for privacy export.
     *
     * @param array $bycm Reference to the export map keyed by cmid.
     * @param string $contextsql Context IN/equal SQL snippet.
     * @param array $baseparams Bound query parameters.
     */
    private static function collect_votes_for_export(array &$bycm, string $contextsql, array $baseparams): void {
        global $DB;

        $votesql = "SELECT v.id,
                           cm.id AS cmid,
                           v.optionid,
                           v.groupid,
                           v.timecreated,
                           v.timemodified,
                           o.label AS optionlabel,
                           o.timestart,
                           o.timeend
                      FROM {context} c
                INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                INNER JOIN {praisonslotpoll_votes} v ON v.pollid = p.id
                 LEFT JOIN {praisonslotpoll_options} o ON o.id = v.optionid
                     WHERE c.id {$contextsql}
                           AND v.userid = :userid
                  ORDER BY cm.id, v.id";

        $votes = $DB->get_recordset_sql($votesql, $baseparams);
        foreach ($votes as $vote) {
            $cmid = (int)$vote->cmid;
            self::ensure_cm_bucket($bycm, $cmid);
            $bycm[$cmid]['votes'][] = (object)[
                'optionid' => (int)$vote->optionid,
                'optionlabel' => $vote->optionlabel ?? '',
                'timestart' => !empty($vote->timestart) ? transform::datetime($vote->timestart) : '',
                'timeend' => !empty($vote->timeend) ? transform::datetime($vote->timeend) : '',
                'groupid' => (int)$vote->groupid,
                'timecreated' => transform::datetime($vote->timecreated),
                'timemodified' => transform::datetime($vote->timemodified),
            ];
        }
        $votes->close();
    }

    /**
     * Collect notification ledger records grouped by course module ID for privacy export.
     *
     * @param array $bycm Reference to the export map keyed by cmid.
     * @param string $contextsql Context IN/equal SQL snippet.
     * @param array $baseparams Bound query parameters.
     * @param int $userid The user ID being exported.
     */
    private static function collect_notifs_for_export(
        array &$bycm,
        string $contextsql,
        array $baseparams,
        int $userid
    ): void {
        global $DB;

        $notifsql = "SELECT n.id,
                            cm.id AS cmid,
                            n.optionid,
                            n.userid,
                            n.groupid,
                            n.eventtype,
                            n.confirmseq,
                            n.sentby,
                            n.timesent,
                            o.label AS optionlabel
                       FROM {context} c
                 INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                 INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                 INNER JOIN {praisonslotpoll_notifs} n ON n.pollid = p.id
                  LEFT JOIN {praisonslotpoll_options} o ON o.id = n.optionid
                      WHERE c.id {$contextsql}
                            AND (n.userid = :userid OR n.sentby = :sentby)
                   ORDER BY cm.id, n.id";

        $notifparams = $baseparams + ['sentby' => $userid];
        $notifs = $DB->get_recordset_sql($notifsql, $notifparams);
        foreach ($notifs as $notif) {
            $cmid = (int)$notif->cmid;
            self::ensure_cm_bucket($bycm, $cmid);
            $bycm[$cmid]['notifications'][] = (object)[
                'optionid' => (int)$notif->optionid,
                'optionlabel' => $notif->optionlabel ?? '',
                'groupid' => (int)$notif->groupid,
                'eventtype' => $notif->eventtype,
                'confirmseq' => (int)$notif->confirmseq,
                'recipient' => transform::yesno((int)$notif->userid === $userid),
                'sender' => transform::yesno((int)$notif->sentby === $userid),
                'timesent' => transform::datetime($notif->timesent),
            ];
        }
        $notifs->close();
    }

    /**
     * Collect poll confirmation records authored by the user for privacy export.
     *
     * @param array $bycm Reference to the export map keyed by cmid.
     * @param string $contextsql Context IN/equal SQL snippet.
     * @param array $baseparams Bound query parameters.
     */
    private static function collect_confirmations_for_export(array &$bycm, string $contextsql, array $baseparams): void {
        global $DB;

        $confirmsql = "SELECT p.id,
                              cm.id AS cmid,
                              p.confirmedoptionid,
                              p.confirmnote,
                              p.timeconfirmed,
                              o.label AS optionlabel
                         FROM {context} c
                   INNER JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                   INNER JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                   INNER JOIN {praisonslotpoll} p ON p.id = cm.instance
                    LEFT JOIN {praisonslotpoll_options} o ON o.id = p.confirmedoptionid
                        WHERE c.id {$contextsql}
                              AND p.confirmedby = :userid
                     ORDER BY cm.id, p.id";

        $confirmations = $DB->get_recordset_sql($confirmsql, $baseparams);
        foreach ($confirmations as $confirm) {
            $cmid = (int)$confirm->cmid;
            self::ensure_cm_bucket($bycm, $cmid);
            $bycm[$cmid]['confirmations'][] = (object)[
                'optionid' => (int)$confirm->confirmedoptionid,
                'optionlabel' => $confirm->optionlabel ?? '',
                'confirmnote' => $confirm->confirmnote ?? '',
                'timeconfirmed' => !empty($confirm->timeconfirmed) ? transform::datetime($confirm->timeconfirmed) : '',
            ];
        }
        $confirmations->close();
    }

    /**
     * Ensure an export bucket exists for the given course module ID.
     *
     * @param array $bycm Reference to the export map keyed by cmid.
     * @param int $cmid Course module ID.
     */
    private static function ensure_cm_bucket(array &$bycm, int $cmid): void {
        if (!isset($bycm[$cmid])) {
            $bycm[$cmid] = [
                'votes' => [],
                'notifications' => [],
                'confirmations' => [],
            ];
        }
    }

    /**
     * Export the supplied personal data for a single slot poll activity.
     *
     * @param array $polldata The personal data to export.
     * @param context_module $context The context of the activity.
     * @param \stdClass $user The user record.
     */
    protected static function export_poll_data_for_user(array $polldata, context_module $context, \stdClass $user): void {
        $contextdata = helper::get_context_data($context, $user);
        $contextdata = (object)array_merge((array)$contextdata, $polldata);
        writer::with_context($context)->export_data([], $contextdata);
        helper::export_context_files($context, $user);
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context The context to delete in.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if (!$context instanceof context_module) {
            return;
        }

        if ($cm = get_coursemodule_from_id('praisonslotpoll', $context->instanceid)) {
            $DB->delete_records('praisonslotpoll_votes', ['pollid' => $cm->instance]);
            $DB->delete_records('praisonslotpoll_notifs', ['pollid' => $cm->instance]);
            $DB->set_field('praisonslotpoll', 'confirmedby', 0, ['id' => $cm->instance]);
        }
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist A list of contexts approved for deletion.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        if (empty($contextlist->count())) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('praisonslotpoll', $context->instanceid);
            if (!$cm) {
                continue;
            }

            $DB->delete_records('praisonslotpoll_votes', [
                'pollid' => $cm->instance,
                'userid' => $userid,
            ]);
            $DB->delete_records('praisonslotpoll_notifs', [
                'pollid' => $cm->instance,
                'userid' => $userid,
            ]);
            $DB->set_field('praisonslotpoll_notifs', 'sentby', 0, [
                'pollid' => $cm->instance,
                'sentby' => $userid,
            ]);
            $DB->set_field('praisonslotpoll', 'confirmedby', 0, [
                'id' => $cm->instance,
                'confirmedby' => $userid,
            ]);
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();

        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('praisonslotpoll', $context->instanceid);
        if (!$cm) {
            return;
        }

        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }

        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = ['pollid' => $cm->instance] + $userparams;

        $DB->delete_records_select('praisonslotpoll_votes', "pollid = :pollid AND userid {$usersql}", $params);
        $DB->delete_records_select('praisonslotpoll_notifs', "pollid = :pollid AND userid {$usersql}", $params);
        $DB->set_field_select('praisonslotpoll_notifs', 'sentby', 0, "pollid = :pollid AND sentby {$usersql}", $params);
        $DB->set_field_select('praisonslotpoll', 'confirmedby', 0, "id = :pollid AND confirmedby {$usersql}", $params);
    }
}
