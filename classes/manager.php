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

use cm_info;
use core\context\module;
use core\lock\lock_config;
use core\task\manager as task_manager;
use core\url;
use core_user\fields;
use mod_praisonslotpoll\event\poll_reopened;
use mod_praisonslotpoll\event\slot_confirmed;
use mod_praisonslotpoll\event\vote_retracted;
use mod_praisonslotpoll\event\vote_submitted;
use mod_praisonslotpoll\task\send_confirmation_notifications;
use moodle_exception;
use stdClass;

/**
 * Core domain manager for PraisonAI Slot Poll instances.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var int Never show results to students. */
    public const SHOW_RESULTS_NEVER = 0;

    /** @var int Show results to students after they vote. */
    public const SHOW_RESULTS_AFTER_VOTE = 1;

    /** @var int Show results to students after the poll closes or is confirmed. */
    public const SHOW_RESULTS_AFTER_CLOSE = 2;

    /** @var int Always show results to students. */
    public const SHOW_RESULTS_ALWAYS = 3;

    /** @var string Calendar event type for a confirmed slot. */
    public const CALENDAR_EVENT_TYPE_CONFIRMED = 'confirmedslot';

    /** @var string Notification ledger event type for a confirmed slot. */
    public const NOTIF_EVENT_CONFIRMED = 'slotconfirmed';

    /** @var cm_info The course module instance. */
    protected cm_info $cm;

    /** @var stdClass The course record. */
    protected stdClass $course;

    /** @var stdClass The praisonslotpoll instance record. */
    protected stdClass $instance;

    /** @var module The module context. */
    protected module $context;

    /**
     * Constructor.
     *
     * @param cm_info $cm The course module info object.
     * @param stdClass $course The course record.
     * @param stdClass $instance The praisonslotpoll record.
     */
    public function __construct(cm_info $cm, stdClass $course, stdClass $instance) {
        $this->cm = $cm;
        $this->course = $course;
        $this->instance = $instance;
        $this->context = module::instance((int) $cm->id);
    }

    /**
     * Create a manager from a course module object or cm_info.
     *
     * @param cm_info|stdClass $cm Course module record or cm_info.
     * @param stdClass|null $course Optional course record.
     * @param stdClass|null $instance Optional poll instance record.
     * @return self
     */
    public static function create_from_coursemodule(
        cm_info|stdClass $cm,
        ?stdClass $course = null,
        ?stdClass $instance = null
    ): self {
        global $DB;

        if ($course === null) {
            $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
        }

        if (!$cm instanceof cm_info) {
            $modinfo = get_fast_modinfo($course);
            if (!empty($modinfo->cms[$cm->id])) {
                $cm = $modinfo->get_cm($cm->id);
            } else {
                $cm = cm_info::create($cm);
            }
        }

        if ($instance === null) {
            $instance = $DB->get_record('praisonslotpoll', ['id' => $cm->instance], '*', MUST_EXIST);
        }

        return new self($cm, $course, $instance);
    }

    /**
     * Create a manager from a praisonslotpoll instance ID.
     *
     * @param int $instanceid The praisonslotpoll ID.
     * @return self
     */
    public static function create_from_instance(int $instanceid): self {
        global $DB;

        $instance = $DB->get_record('praisonslotpoll', ['id' => $instanceid], '*', MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $instance->course], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('praisonslotpoll', $instance->id, $course->id, false, MUST_EXIST);

        return self::create_from_coursemodule($cm, $course, $instance);
    }

    /**
     * Get the praisonslotpoll record.
     *
     * @return stdClass
     */
    public function get_instance(): stdClass {
        return $this->instance;
    }

    /**
     * Get the course module info object.
     *
     * @return cm_info
     */
    public function get_cm(): cm_info {
        return $this->cm;
    }

    /**
     * Get the course record.
     *
     * @return stdClass
     */
    public function get_course(): stdClass {
        return $this->course;
    }

    /**
     * Get the module context.
     *
     * @return module
     */
    public function get_context(): module {
        return $this->context;
    }

    /**
     * Check whether a winning slot has been confirmed.
     *
     * @return bool
     */
    public function is_confirmed(): bool {
        return !empty($this->instance->confirmedoptionid);
    }

    /**
     * Check whether the poll is closed (confirmed or past closeat).
     *
     * @param int|null $now Optional Unix timestamp for evaluation.
     * @return bool
     */
    public function is_closed(?int $now = null): bool {
        if ($this->is_confirmed()) {
            return true;
        }
        $now = $now ?? time();
        return !empty($this->instance->closeat) && (int) $this->instance->closeat <= $now;
    }

    /**
     * Check whether voting is currently open.
     *
     * @param int|null $now Optional Unix timestamp for evaluation.
     * @return bool
     */
    public function is_voting_open(?int $now = null): bool {
        return !$this->is_closed($now);
    }

    /**
     * Check whether the given user is allowed to see vote results.
     *
     * @param int $userid The user ID.
     * @param int|null $groupid Optional group ID context.
     * @return bool
     */
    public function can_user_see_results(int $userid, ?int $groupid = null): bool {
        if (has_capability('mod/praisonslotpoll:viewreport', $this->context, $userid)) {
            return true;
        }

        if ($groupid !== null && $groupid < 0) {
            return false;
        }

        switch ((int) $this->instance->showresults) {
            case self::SHOW_RESULTS_ALWAYS:
                return true;
            case self::SHOW_RESULTS_AFTER_VOTE:
                return $this->has_user_voted($userid);
            case self::SHOW_RESULTS_AFTER_CLOSE:
                return $this->is_closed();
            case self::SHOW_RESULTS_NEVER:
            default:
                return false;
        }
    }

    /**
     * Check whether the given user is allowed to see individual voter names.
     *
     * @param int $userid The user ID.
     * @return bool
     */
    public function can_user_see_voter_names(int $userid): bool {
        if (has_capability('mod/praisonslotpoll:viewreport', $this->context, $userid)) {
            return true;
        }

        return !empty($this->instance->publishnames) && $this->can_user_see_results($userid);
    }

    /**
     * Return the effective Moodle group mode for this activity.
     *
     * @return int One of NOGROUPS, SEPARATEGROUPS, VISIBLEGROUPS.
     */
    public function get_group_mode(): int {
        return (int) groups_get_activity_groupmode($this->cm, $this->course);
    }

    /**
     * Resolve the effective group ID for a user and requested group ID.
     *
     * Returns 0 for all participants (NOGROUPS, VISIBLEGROUPS, or accessallgroups),
     * a valid positive group ID when scoped to a group, or -1 if the user has no
     * accessible group in SEPARATEGROUPS mode.
     *
     * @param int $userid The user ID.
     * @param int $requestedgroupid The requested group ID (0 for all).
     * @return int
     */
    public function get_effective_group_id(int $userid, int $requestedgroupid = 0): int {
        $groupmode = $this->get_group_mode();
        if ($groupmode === NOGROUPS) {
            return 0;
        }

        $canaccessall = has_capability('moodle/site:accessallgroups', $this->context, $userid);
        $allowed = $this->get_allowed_group_ids($userid);

        if ($requestedgroupid > 0) {
            if (in_array($requestedgroupid, $allowed, true)) {
                return $requestedgroupid;
            }
            if ($groupmode === SEPARATEGROUPS && !$canaccessall) {
                return !empty($allowed) ? (int) reset($allowed) : -1;
            }
            return 0;
        }

        if ($groupmode === SEPARATEGROUPS && !$canaccessall) {
            return !empty($allowed) ? (int) reset($allowed) : -1;
        }

        return 0;
    }

    /**
     * Get the list of group IDs the given user is allowed to access in this activity.
     *
     * @param int $userid The user ID.
     * @return int[]
     */
    public function get_allowed_group_ids(int $userid): array {
        $groupmode = $this->get_group_mode();
        if ($groupmode === NOGROUPS) {
            return [];
        }

        $canaccessall = has_capability('moodle/site:accessallgroups', $this->context, $userid);
        if ($groupmode === VISIBLEGROUPS || $canaccessall) {
            $groups = groups_get_all_groups($this->course->id, 0, $this->cm->groupingid);
        } else {
            $groups = groups_get_all_groups($this->course->id, $userid, $this->cm->groupingid);
        }

        if (empty($groups)) {
            return [];
        }

        return array_values(array_map('intval', array_keys($groups)));
    }

    /**
     * Determine whether the user is permitted to access the given group ID.
     *
     * @param int $userid The user ID.
     * @param int $groupid The group ID (0 for all participants).
     * @return bool
     */
    public function is_user_allowed_in_group(int $userid, int $groupid): bool {
        $groupmode = $this->get_group_mode();
        if ($groupmode === NOGROUPS) {
            return $groupid === 0;
        }

        $canaccessall = has_capability('moodle/site:accessallgroups', $this->context, $userid);
        if ($groupid === 0) {
            return $groupmode === VISIBLEGROUPS || $canaccessall;
        }

        if ($groupid < 0) {
            return false;
        }

        return in_array($groupid, $this->get_allowed_group_ids($userid), true);
    }

    /**
     * Determine whether the user is permitted to vote in the given group scope.
     *
     * Unlike viewing in VISIBLEGROUPS mode, voting in a specific group requires
     * group membership (or accessallgroups). In VISIBLEGROUPS mode, group 0 is
     * permitted only for global options (option.groupid = 0).
     *
     * @param int $userid The user ID.
     * @param int $groupid The group ID (0 for all participants).
     * @return bool
     */
    public function can_user_vote_in_group(int $userid, int $groupid): bool {
        $groupmode = $this->get_group_mode();
        if ($groupmode === NOGROUPS) {
            return $groupid === 0;
        }

        if ($groupid < 0) {
            return false;
        }

        if (has_capability('moodle/site:accessallgroups', $this->context, $userid)) {
            if ($groupid === 0) {
                return true;
            }
            return in_array($groupid, $this->get_allowed_group_ids($userid), true);
        }

        if ($groupid === 0) {
            return $groupmode === VISIBLEGROUPS;
        }

        $allowed = $this->get_allowed_group_ids($userid);
        return in_array($groupid, $allowed, true) && groups_is_member($groupid, $userid);
    }

    /**
     * Check whether the given user is allowed to see the confirmed time slot.
     *
     * Enforces SEPARATEGROUPS isolation against both the confirmed option's group
     * and any linked calendar event's group.
     *
     * @param int $userid The user ID.
     * @return bool
     */
    public function can_user_see_confirmed_slot(int $userid): bool {
        global $DB;

        if (!$this->is_confirmed()) {
            return false;
        }

        $option = $this->get_option((int) $this->instance->confirmedoptionid);
        if ($option === null) {
            return false;
        }

        if (
            $this->get_group_mode() === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $this->context, $userid)
        ) {
            if ($this->get_effective_group_id($userid, 0) <= 0) {
                return false;
            }
            if ((int) $option->groupid > 0 && !$this->is_user_allowed_in_group($userid, (int) $option->groupid)) {
                return false;
            }
            if (!empty($this->instance->calendareventid)) {
                $eventrec = $DB->get_record('event', [
                    'id' => (int) $this->instance->calendareventid,
                    'modulename' => 'praisonslotpoll',
                    'instance' => $this->instance->id,
                ]);
                if (
                    $eventrec
                    && (int) $eventrec->groupid > 0
                    && !$this->is_user_allowed_in_group($userid, (int) $eventrec->groupid)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Get enrolled participant user IDs who can view this poll.
     *
     * @param int $groupid Group ID filter (0 for all, < 0 returns empty).
     * @return int[]
     */
    public function get_participant_user_ids(int $groupid = 0): array {
        if ($groupid < 0) {
            return [];
        }

        $users = get_enrolled_users(
            $this->context,
            'mod/praisonslotpoll:view',
            $groupid,
            'u.id',
            null,
            0,
            0,
            true
        );

        return array_values(array_map('intval', array_keys($users)));
    }

    /**
     * Get candidate time slot options for this poll.
     *
     * @param bool $includearchived Whether to include soft-archived slots.
     * @param int $groupid Optional group ID filter (0 for all, < 0 returns empty).
     * @return stdClass[] Keyed by option ID.
     */
    public function get_options(bool $includearchived = false, int $groupid = 0): array {
        global $DB;

        if ($groupid < 0) {
            return [];
        }

        $where = ['pollid = :pollid'];
        $params = ['pollid' => $this->instance->id];

        if (!$includearchived) {
            $where[] = 'isarchived = 0';
        }

        if ($groupid > 0) {
            $where[] = '(groupid = 0 OR groupid = :groupid)';
            $params['groupid'] = $groupid;
        }

        return $DB->get_records_select(
            'praisonslotpoll_options',
            implode(' AND ', $where),
            $params,
            'sortorder ASC, timestart ASC, id ASC'
        );
    }

    /**
     * Fetch a single slot option belonging to this poll.
     *
     * @param int $optionid The option ID.
     * @return stdClass|null
     */
    public function get_option(int $optionid): ?stdClass {
        global $DB;

        $record = $DB->get_record('praisonslotpoll_options', [
            'id' => $optionid,
            'pollid' => $this->instance->id,
        ]);

        return $record ?: null;
    }

    /**
     * Return the effective capacity limit for a slot option (0 = unlimited).
     *
     * @param stdClass $option Slot option record.
     * @return int
     */
    public function get_effective_max_votes(stdClass $option): int {
        if (!empty($option->maxvotes) && (int) $option->maxvotes > 0) {
            return (int) $option->maxvotes;
        }
        return max(0, (int) $this->instance->maxvotesperoption);
    }

    /**
     * Get the option IDs voted on by a user in this poll.
     *
     * @param int $userid The user ID.
     * @return int[]
     */
    public function get_user_votes(int $userid): array {
        global $DB;

        $optionids = $DB->get_fieldset_select(
            'praisonslotpoll_votes',
            'optionid',
            'pollid = :pollid AND userid = :userid',
            ['pollid' => $this->instance->id, 'userid' => $userid]
        );

        return array_values(array_map('intval', $optionids));
    }

    /**
     * Check whether the user has cast at least one vote in this poll.
     *
     * @param int $userid The user ID.
     * @return bool
     */
    public function has_user_voted(int $userid): bool {
        global $DB;

        return $DB->record_exists('praisonslotpoll_votes', [
            'pollid' => $this->instance->id,
            'userid' => $userid,
        ]);
    }

    /**
     * Get vote counts per option ID in a single GROUP BY query.
     *
     * Strictly filters by group membership when $groupid > 0 (or returns empty for $groupid < 0).
     *
     * @param int $groupid Group ID filter (0 for all participants).
     * @return array<int, int> Map of optionid => vote count.
     */
    public function get_vote_counts(int $groupid = 0): array {
        global $DB;

        if ($groupid < 0) {
            return [];
        }

        $params = ['pollid' => $this->instance->id];
        if ($groupid > 0) {
            $sql = 'SELECT v.optionid, COUNT(DISTINCT v.userid) AS votecount
                      FROM {praisonslotpoll_votes} v
                      JOIN {user} u ON u.id = v.userid AND u.deleted = 0
                      JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid = :groupid
                     WHERE v.pollid = :pollid
                  GROUP BY v.optionid';
            $params['groupid'] = $groupid;
        } else {
            $sql = 'SELECT v.optionid, COUNT(DISTINCT v.userid) AS votecount
                      FROM {praisonslotpoll_votes} v
                      JOIN {user} u ON u.id = v.userid AND u.deleted = 0
                     WHERE v.pollid = :pollid
                  GROUP BY v.optionid';
        }

        $records = $DB->get_records_sql($sql, $params);
        $counts = [];
        foreach ($records as $record) {
            $counts[(int) $record->optionid] = (int) $record->votecount;
        }

        return $counts;
    }

    /**
     * Count distinct users who have voted in this poll (optionally scoped to a group).
     *
     * @param int $groupid Group ID filter (0 for all participants).
     * @return int
     */
    public function count_distinct_voters(int $groupid = 0): int {
        global $DB;

        if ($groupid < 0) {
            return 0;
        }

        $params = ['pollid' => $this->instance->id];
        if ($groupid > 0) {
            $sql = 'SELECT COUNT(DISTINCT v.userid)
                      FROM {praisonslotpoll_votes} v
                      JOIN {user} u ON u.id = v.userid AND u.deleted = 0
                      JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid = :groupid
                     WHERE v.pollid = :pollid';
            $params['groupid'] = $groupid;
        } else {
            $sql = 'SELECT COUNT(DISTINCT v.userid)
                      FROM {praisonslotpoll_votes} v
                      JOIN {user} u ON u.id = v.userid AND u.deleted = 0
                     WHERE v.pollid = :pollid';
        }

        return (int) $DB->count_records_sql($sql, $params);
    }

    /**
     * Get voters grouped by option ID, including user name and picture fields.
     *
     * @param int $groupid Group ID filter (0 for all participants).
     * @return array<int, stdClass[]> Map of optionid => list of user objects.
     */
    public function get_voters_by_option(int $groupid = 0): array {
        global $DB;

        if ($groupid < 0) {
            return [];
        }

        $userfields = fields::for_name()->with_userpic()->get_sql('u', false, '', '', false);
        $params = ['pollid' => $this->instance->id];

        $groupjoin = '';
        if ($groupid > 0) {
            $groupjoin = 'JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid = :groupid';
            $params['groupid'] = $groupid;
        }

        $sql = "SELECT v.id AS voteid, v.optionid, v.timecreated AS votetimecreated,
                       v.timemodified AS votetimemodified, {$userfields->selects}
                  FROM {praisonslotpoll_votes} v
                  JOIN {user} u ON u.id = v.userid
                  {$groupjoin}
                 WHERE v.pollid = :pollid AND u.deleted = 0
              ORDER BY u.lastname ASC, u.firstname ASC, v.id ASC";

        $rows = $DB->get_records_sql($sql, $params);
        $grouped = [];
        foreach ($rows as $row) {
            $optionid = (int) $row->optionid;
            if (!isset($grouped[$optionid])) {
                $grouped[$optionid] = [];
            }
            $grouped[$optionid][] = $row;
        }

        return $grouped;
    }

    /**
     * Get per-participant report rows including selected option IDs and vote timestamps.
     *
     * @param int $groupid Group ID filter (0 for all participants).
     * @return stdClass[] List of row objects (user, userid, fullname, optionids, hasvoted, lastvoted).
     */
    public function get_report_rows(int $groupid = 0): array {
        global $DB;

        if ($groupid < 0) {
            return [];
        }

        $userfields = fields::for_name()->with_userpic()->get_sql('u', false, '', '', false);
        $enrolled = get_enrolled_users(
            $this->context,
            'mod/praisonslotpoll:view',
            $groupid,
            $userfields->selects,
            'u.lastname ASC, u.firstname ASC',
            0,
            0,
            true
        );

        $params = ['pollid' => $this->instance->id];
        $groupjoin = '';
        if ($groupid > 0) {
            $groupjoin = 'JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid = :groupid';
            $params['groupid'] = $groupid;
        }

        $sql = "SELECT v.id, v.userid, v.optionid, v.timemodified
                  FROM {praisonslotpoll_votes} v
                  {$groupjoin}
                 WHERE v.pollid = :pollid
              ORDER BY v.timemodified DESC, v.id ASC";
        $votes = $DB->get_records_sql($sql, $params);

        $votesbyuser = [];
        $lastvotedbyuser = [];
        foreach ($votes as $vote) {
            $uid = (int) $vote->userid;
            $votesbyuser[$uid][] = (int) $vote->optionid;
            $ts = (int) $vote->timemodified;
            if (!isset($lastvotedbyuser[$uid]) || $ts > $lastvotedbyuser[$uid]) {
                $lastvotedbyuser[$uid] = $ts;
            }
        }

        $rows = [];
        foreach ($enrolled as $user) {
            $uid = (int) $user->id;
            $selected = $votesbyuser[$uid] ?? [];
            $rows[] = (object) [
                'user' => $user,
                'userid' => $uid,
                'fullname' => fullname($user),
                'optionids' => $selected,
                'hasvoted' => !empty($selected),
                'lastvoted' => $lastvotedbyuser[$uid] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Synchronize time slot options from form submissions inside a transaction.
     *
     * Safely creates new options, updates existing options (preserving timestart/timeend
     * when votes already exist or the slot is confirmed), hard-deletes unvoted removed
     * slots, soft-archives voted removed slots so votes are never orphaned, and refuses
     * to remove or archive the currently confirmed slot.
     *
     * @param array $submittedslots List of slot arrays/objects.
     * @return void
     * @throws moodle_exception If attempting to delete or omit the confirmed slot.
     */
    public function sync_options(array $submittedslots): void {
        global $DB;

        $now = time();
        $existing = $DB->get_records('praisonslotpoll_options', ['pollid' => $this->instance->id]);
        $confirmedid = (int) $this->instance->confirmedoptionid;

        // Pre-validate confirmed slot protection before opening a delegated transaction.
        if ($confirmedid > 0 && isset($existing[$confirmedid])) {
            $confirmedkept = false;
            foreach ($submittedslots as $rawslot) {
                $slot = (array) $rawslot;
                if ((int) ($slot['id'] ?? 0) === $confirmedid) {
                    if (!empty($slot['delete'])) {
                        throw new moodle_exception('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
                    }
                    $confirmedkept = true;
                    break;
                }
            }
            if (!$confirmedkept && empty($existing[$confirmedid]->isarchived)) {
                throw new moodle_exception('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
            }
        }

        $transaction = $DB->start_delegated_transaction();

        try {
            $votecounts = $this->get_vote_counts(0);
            $seenids = [];
            $sortorder = 0;

            foreach ($submittedslots as $rawslot) {
                $slot = (array) $rawslot;
                $optionid = (int) ($slot['id'] ?? 0);
                $delete = !empty($slot['delete']);
                $timestart = (int) ($slot['timestart'] ?? 0);
                $timeend = (int) ($slot['timeend'] ?? 0);
                $label = isset($slot['label']) ? trim((string) $slot['label']) : '';
                $location = isset($slot['location']) ? trim((string) $slot['location']) : '';
                $maxvotes = max(0, (int) ($slot['maxvotes'] ?? 0));
                $hasgroupid = array_key_exists('groupid', $slot);
                $groupid = $hasgroupid ? max(0, (int) $slot['groupid']) : 0;

                if ($optionid > 0 && isset($existing[$optionid])) {
                    $seenids[$optionid] = true;
                    $current = $existing[$optionid];
                    $hasvotes = !empty($votecounts[$optionid]);
                    $isconfirmed = ($confirmedid > 0 && $confirmedid === $optionid);
                    $isprotected = $hasvotes || $isconfirmed;

                    if ($delete) {
                        if ($isconfirmed) {
                            throw new moodle_exception('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
                        }
                        if ($hasvotes) {
                            $current->isarchived = 1;
                            $current->timemodified = $now;
                            $DB->update_record('praisonslotpoll_options', $current);
                        } else {
                            $DB->delete_records('praisonslotpoll_options', [
                                'id' => $optionid,
                                'pollid' => $this->instance->id,
                            ]);
                        }
                        continue;
                    }

                    // Preserve timestamps on voted or confirmed options.
                    if (!$isprotected) {
                        if ($timestart > 0 && $timeend > $timestart) {
                            $current->timestart = $timestart;
                            $current->timeend = $timeend;
                        }
                    }

                    $current->label = ($label !== '') ? $label : null;
                    $current->location = ($location !== '') ? $location : null;
                    $current->maxvotes = $maxvotes;
                    if ($hasgroupid) {
                        $current->groupid = $groupid;
                    }
                    $current->sortorder = $sortorder++;
                    $current->isarchived = 0;
                    $current->timemodified = $now;
                    $DB->update_record('praisonslotpoll_options', $current);
                } else if (!$delete) {
                    if ($timestart <= 0 || $timeend <= $timestart) {
                        continue;
                    }

                    $record = (object) [
                        'pollid' => $this->instance->id,
                        'timestart' => $timestart,
                        'timeend' => $timeend,
                        'label' => ($label !== '') ? $label : null,
                        'location' => ($location !== '') ? $location : null,
                        'maxvotes' => $maxvotes,
                        'groupid' => $groupid,
                        'sortorder' => $sortorder++,
                        'isarchived' => 0,
                        'timecreated' => $now,
                        'timemodified' => $now,
                    ];
                    $DB->insert_record('praisonslotpoll_options', $record);
                }
            }

            // Handle any existing non-archived slots omitted from the submitted list.
            foreach ($existing as $optionid => $current) {
                if (isset($seenids[$optionid]) || !empty($current->isarchived)) {
                    continue;
                }
                if ($confirmedid > 0 && $confirmedid === (int) $optionid) {
                    throw new moodle_exception('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
                }
                $hasvotes = !empty($votecounts[$optionid]);
                if ($hasvotes) {
                    $current->isarchived = 1;
                    $current->timemodified = $now;
                    $DB->update_record('praisonslotpoll_options', $current);
                } else {
                    $DB->delete_records('praisonslotpoll_options', [
                        'id' => $optionid,
                        'pollid' => $this->instance->id,
                    ]);
                }
            }

        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        $transaction->allow_commit();
    }

    /**
     * Cast or update availability votes for a user.
     *
     * Validates poll state, multiplicity, option ownership, group isolation, and
     * enforces per-slot capacity limits with per-user and ascending-ID distributed locks.
     *
     * @param int $userid The voting user ID.
     * @param int[] $optionids Selected slot option IDs.
     * @param int $groupid Requested group ID (0 for default/all).
     * @return int[] Saved option IDs.
     * @throws moodle_exception If validation or capacity rules fail.
     */
    public function cast_votes(int $userid, array $optionids, int $groupid = 0): array {
        global $DB;

        if (!$this->is_voting_open()) {
            throw new moodle_exception('error:pollclosed', 'mod_praisonslotpoll');
        }

        $cleanids = array_values(array_unique(array_filter(
            array_map('intval', $optionids),
            static function (int $id): bool {
                return $id > 0;
            }
        )));
        sort($cleanids, SORT_NUMERIC);

        if (empty($this->instance->allowmultiple) && count($cleanids) > 1) {
            throw new moodle_exception('error:multiplenotallowed', 'mod_praisonslotpoll');
        }

        $groupmode = $this->get_group_mode();
        $effectivegroupid = $this->resolve_voting_group($userid, $groupid);
        $availableoptions = $this->get_votable_options($userid, $effectivegroupid);

        $lockids = [];
        foreach ($cleanids as $optid) {
            if (!isset($availableoptions[$optid])) {
                throw new moodle_exception('error:invalidoption', 'mod_praisonslotpoll');
            }
            if ($this->get_effective_max_votes($availableoptions[$optid]) > 0) {
                $lockids[] = $optid;
            }
        }

        $locks = [];
        $lockfactory = lock_config::get_lock_factory('mod_praisonslotpoll');
        $retractedonly = false;

        try {
            // Always serialize concurrent submissions for the same (poll, user) pair first.
            $userlock = $lockfactory->get_lock('user_' . $this->instance->id . '_' . $userid, 10);
            if (!$userlock) {
                throw new moodle_exception('error:locktimeout', 'mod_praisonslotpoll');
            }
            $locks[] = $userlock;

            // Acquire option locks in ascending option ID order to prevent deadlocks.
            sort($lockids, SORT_NUMERIC);
            foreach ($lockids as $optid) {
                $lock = $lockfactory->get_lock('poll_' . $this->instance->id . '_opt_' . $optid, 10);
                if (!$lock) {
                    throw new moodle_exception('error:locktimeout', 'mod_praisonslotpoll');
                }
                $locks[] = $lock;
            }

            $now = time();
            $currentvotes = $this->get_user_votes($userid);
            $availableids = array_map('intval', array_keys($availableoptions));
            $scopedcurrentvotes = array_values(array_intersect($currentvotes, $availableids));
            $toadd = [];
            $toremove = [];

            // Validate all business rules under locks BEFORE starting a delegated DB transaction
            // so validation exceptions never poison an outer transaction (e.g. on PostgreSQL).
            if (empty($cleanids)) {
                if (empty($scopedcurrentvotes) || empty($this->instance->allowmultiple)) {
                    throw new moodle_exception('error:nooptionselected', 'mod_praisonslotpoll');
                }
                if (empty($this->instance->allowretract)) {
                    throw new moodle_exception('error:retractnotallowed', 'mod_praisonslotpoll');
                }
                $toremove = $scopedcurrentvotes;
                $retractedonly = true;
            } else {
                $toadd = array_values(array_diff($cleanids, $scopedcurrentvotes));
                $toremove = array_values(array_diff($scopedcurrentvotes, $cleanids));

                if (!empty($toremove) && empty($this->instance->allowretract)) {
                    throw new moodle_exception('error:retractnotallowed', 'mod_praisonslotpoll');
                }

                // Enforce capacity limits under locks before mutating votes.
                if (!empty($toadd)) {
                    $this->assert_slot_capacities($toadd, $availableoptions, $groupmode, $effectivegroupid);
                }
            }

            if (!empty($toremove) || !empty($toadd)) {
                $transaction = $DB->start_delegated_transaction();

                try {
                    if (!empty($toremove)) {
                        [$insql, $inparams] = $DB->get_in_or_equal($toremove, SQL_PARAMS_NAMED, 'rm');
                        $inparams['pollid'] = $this->instance->id;
                        $inparams['userid'] = $userid;
                        $DB->delete_records_select(
                            'praisonslotpoll_votes',
                            "pollid = :pollid AND userid = :userid AND optionid {$insql}",
                            $inparams
                        );
                    }

                    foreach ($toadd as $optid) {
                        $record = (object) [
                            'pollid' => $this->instance->id,
                            'optionid' => $optid,
                            'userid' => $userid,
                            'groupid' => $effectivegroupid,
                            'timecreated' => $now,
                            'timemodified' => $now,
                        ];
                        $DB->insert_record('praisonslotpoll_votes', $record);
                    }
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                }

                $transaction->allow_commit();
            }
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }

        if ($retractedonly) {
            if (!$this->has_user_voted($userid)) {
                $this->update_completion_state($userid, COMPLETION_INCOMPLETE);
            }
            $event = vote_retracted::create([
                'objectid' => $this->instance->id,
                'context' => $this->context,
                'userid' => $userid,
            ]);
            $event->add_record_snapshot('course', $this->course);
            $event->add_record_snapshot('praisonslotpoll', $this->instance);
            $event->trigger();

            return [];
        }

        $this->update_completion_state($userid, COMPLETION_COMPLETE);

        $event = vote_submitted::create([
            'objectid' => $this->instance->id,
            'context' => $this->context,
            'userid' => $userid,
            'other' => [
                'optionids' => $cleanids,
                'groupid' => $effectivegroupid,
            ],
        ]);
        $event->add_record_snapshot('course', $this->course);
        $event->add_record_snapshot('praisonslotpoll', $this->instance);
        $event->trigger();

        return $cleanids;
    }

    /**
     * Retract all votes cast by the user in this poll.
     *
     * @param int $userid The user ID.
     * @return void
     * @throws moodle_exception If the poll is closed or retraction is disabled.
     */
    public function retract_votes(int $userid): void {
        global $DB;

        if (!$this->is_voting_open()) {
            throw new moodle_exception('error:pollclosed', 'mod_praisonslotpoll');
        }

        if (empty($this->instance->allowretract)) {
            throw new moodle_exception('error:retractnotallowed', 'mod_praisonslotpoll');
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('praisonslotpoll_votes', [
            'pollid' => $this->instance->id,
            'userid' => $userid,
        ]);
        $transaction->allow_commit();

        $this->update_completion_state($userid, COMPLETION_INCOMPLETE);

        $event = vote_retracted::create([
            'objectid' => $this->instance->id,
            'context' => $this->context,
            'userid' => $userid,
        ]);
        $event->add_record_snapshot('course', $this->course);
        $event->add_record_snapshot('praisonslotpoll', $this->instance);
        $event->trigger();
    }

    /**
     * Confirm a winning time slot, optionally creating a calendar event and queuing notifications.
     *
     * @param int $optionid The option ID to confirm.
     * @param int $actorid The confirming user ID.
     * @param string $note Optional confirmation note.
     * @param bool $createcalendar Whether to create/update a Moodle calendar event.
     * @param bool $notify Whether to queue confirmation notifications.
     * @param int $groupid Optional target group ID (0 for whole course/activity).
     * @return stdClass The updated praisonslotpoll instance record.
     * @throws moodle_exception If the option or group is invalid.
     */
    public function confirm_slot(
        int $optionid,
        int $actorid,
        string $note = '',
        bool $createcalendar = true,
        bool $notify = true,
        int $groupid = 0
    ): stdClass {
        global $DB;

        $option = $this->get_option($optionid);
        if ($option === null || !empty($option->isarchived)) {
            throw new moodle_exception('error:invalidoption', 'mod_praisonslotpoll');
        }

        $groupid = $this->validate_confirm_group($option, $actorid, $groupid);

        $now = time();
        $cleannote = trim($note);

        $transaction = $DB->start_delegated_transaction();

        $confirmseq = 1;
        try {
            $this->instance->confirmedoptionid = $optionid;
            $this->instance->confirmedby = $actorid;
            $this->instance->timeconfirmed = $now;
            $this->instance->confirmnote = ($cleannote !== '') ? $cleannote : null;
            $this->instance->timemodified = $now;

            if ($createcalendar) {
                $this->instance->calendareventid = $this->upsert_calendar_event($option, $cleannote, $groupid);
            } else {
                $this->delete_calendar_event();
                $this->instance->calendareventid = 0;
            }

            $DB->update_record('praisonslotpoll', $this->instance);

            $maxseq = (int) $DB->get_field_sql(
                'SELECT COALESCE(MAX(confirmseq), 0) FROM {praisonslotpoll_notifs} WHERE pollid = :pollid',
                ['pollid' => $this->instance->id]
            );
            $confirmseq = $maxseq + 1;

            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        \course_modinfo::purge_course_module_cache((int) $this->course->id, (int) $this->cm->id);

        if ($notify) {
            $task = new send_confirmation_notifications();
            $task->set_component('mod_praisonslotpoll');
            $task->set_custom_data((object) [
                'pollid' => (int) $this->instance->id,
                'optionid' => $optionid,
                'confirmseq' => $confirmseq,
                'sentby' => $actorid,
                'groupid' => $groupid,
                'note' => $cleannote,
                'timeconfirmed' => (int) $this->instance->timeconfirmed,
            ]);
            task_manager::queue_adhoc_task($task, true);
        }

        $event = slot_confirmed::create([
            'objectid' => $this->instance->id,
            'context' => $this->context,
            'userid' => $actorid,
            'other' => [
                'optionid' => $optionid,
                'groupid' => $groupid,
            ],
        ]);
        $event->add_record_snapshot('course', $this->course);
        $event->add_record_snapshot('praisonslotpoll', $this->instance);
        $event->trigger();

        return $this->instance;
    }

    /**
     * Reopen a confirmed poll and remove any linked calendar event.
     *
     * @param int $actorid The user ID reopening the poll.
     * @param int $groupid Optional active group context ID (0 for all).
     * @return void
     * @throws moodle_exception If the actor is not allowed to reopen in the target group.
     */
    public function reopen_poll(int $actorid, int $groupid = 0): void {
        global $DB;

        $this->assert_can_reopen($actorid, $groupid);

        $now = time();
        $transaction = $DB->start_delegated_transaction();

        try {
            $this->delete_calendar_event();

            $this->instance->confirmedoptionid = 0;
            $this->instance->confirmedby = 0;
            $this->instance->timeconfirmed = 0;
            $this->instance->confirmnote = null;
            $this->instance->calendareventid = 0;
            $this->instance->timemodified = $now;

            $DB->update_record('praisonslotpoll', $this->instance);

            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        \course_modinfo::purge_course_module_cache((int) $this->course->id, (int) $this->cm->id);

        $event = poll_reopened::create([
            'objectid' => $this->instance->id,
            'context' => $this->context,
            'userid' => $actorid,
        ]);
        $event->add_record_snapshot('course', $this->course);
        $event->add_record_snapshot('praisonslotpoll', $this->instance);
        $event->trigger();
    }

    /**
     * Refresh the linked Moodle calendar event metadata for the confirmed slot.
     *
     * Safely no-ops if the poll is not confirmed or the linked event no longer exists.
     *
     * @return void
     */
    public function refresh_confirmed_calendar_event(): void {
        global $DB;

        if (!$this->is_confirmed() || empty($this->instance->calendareventid)) {
            return;
        }

        $option = $this->get_option((int) $this->instance->confirmedoptionid);
        if ($option === null) {
            return;
        }

        $eventrec = $DB->get_record('event', [
            'id' => (int) $this->instance->calendareventid,
            'modulename' => 'praisonslotpoll',
            'instance' => $this->instance->id,
        ]);
        if (!$eventrec) {
            return;
        }

        $this->upsert_calendar_event(
            $option,
            (string) ($this->instance->confirmnote ?? ''),
            (int) $eventrec->groupid
        );
    }

    /**
     * Neutralize spreadsheet formula injection characters in CSV cells.
     *
     * Prefixes leading '=', '+', '-', '@', tab, or CR (even after leading whitespace)
     * with a single apostrophe so spreadsheet applications treat the cell as plain text.
     *
     * @param string $value Raw cell string.
     * @return string Safe cell string.
     */
    public static function neutralize_csv_cell(string $value): string {
        if ($value === '') {
            return '';
        }

        if (
            in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            || preg_match('/^\s+[=+\-@\t\r]/u', $value) === 1
        ) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Build an RFC 5545 iCalendar (.ics) document for the confirmed slot.
     *
     * @param int $userid The requesting user ID.
     * @return string RFC 5545 VCALENDAR content with CRLF line endings.
     * @throws moodle_exception If no slot is confirmed.
     */
    public function build_ical(int $userid): string {
        global $CFG;

        if (!$this->is_confirmed()) {
            throw new moodle_exception('error:notconfirmed', 'mod_praisonslotpoll');
        }

        $option = $this->get_option((int) $this->instance->confirmedoptionid);
        if ($option === null) {
            throw new moodle_exception('error:notconfirmed', 'mod_praisonslotpoll');
        }

        if (!$this->can_user_see_confirmed_slot($userid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $host = parse_url($CFG->wwwroot, PHP_URL_HOST) ?: 'moodle.local';
        $uid = 'praisonslotpoll-' . $this->instance->id . '-opt-' . $option->id . '@' . $host;
        $now = time();

        $summary = format_string($this->instance->name, true, ['context' => $this->context]);
        if (!empty($option->label)) {
            $summary .= ' - ' . format_string($option->label, true, ['context' => $this->context]);
        }

        $descriptionparts = [];
        if (!empty($this->instance->confirmnote)) {
            $descriptionparts[] = trim((string) $this->instance->confirmnote);
        }
        $activityurl = (new url('/mod/praisonslotpoll/view.php', ['id' => $this->cm->id]))->out(false);
        $descriptionparts[] = $activityurl;
        $description = implode("\n\n", $descriptionparts);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Moodle//mod_praisonslotpoll//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . self::escape_ical_text($uid),
            'DTSTAMP:' . gmdate('Ymd\THis\Z', $now),
            'DTSTART:' . gmdate('Ymd\THis\Z', (int) $option->timestart),
            'DTEND:' . gmdate('Ymd\THis\Z', (int) $option->timeend),
            'SUMMARY:' . self::escape_ical_text($summary),
            'DESCRIPTION:' . self::escape_ical_text($description),
        ];

        if (!empty($option->location)) {
            $lines[] = 'LOCATION:' . self::escape_ical_text(
                format_string($option->location, true, ['context' => $this->context])
            );
        }

        $lines[] = 'URL:' . $activityurl;
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Get column definitions for dataformat/CSV export.
     *
     * @param stdClass[] $options Active options to include as columns.
     * @return array<string, string> Map of column key => header label.
     */
    public function get_export_columns(array $options): array {
        $columns = [
            'fullname' => get_string('fullname'),
            'status' => get_string('export:status', 'mod_praisonslotpoll'),
        ];

        foreach ($options as $option) {
            $columns['option_' . $option->id] = self::neutralize_csv_cell(
                self::format_option_label($option)
            );
        }

        $columns['lastvoted'] = get_string('export:lastvoted', 'mod_praisonslotpoll');

        return $columns;
    }

    /**
     * Build neutralized export rows matching get_export_columns().
     *
     * @param int $groupid Group ID filter (0 for all participants).
     * @param stdClass[]|null $options Optional pre-fetched options array matching get_export_columns().
     * @return array<int, array<string, string>>
     */
    public function get_export_rows(int $groupid = 0, ?array $options = null): array {
        if ($options === null) {
            $options = $this->get_options(false, $groupid);
        }
        $reportrows = $this->get_report_rows($groupid);

        $yes = get_string('yes');
        $no = get_string('no');
        $votedstr = get_string('status:voted', 'mod_praisonslotpoll');
        $notvotedstr = get_string('status:notvoted', 'mod_praisonslotpoll');
        $datetimeformat = get_string('strftimedatetimeshort', 'langconfig');

        $rows = [];
        foreach ($reportrows as $reportrow) {
            $selectedmap = array_flip($reportrow->optionids);
            $row = [
                'fullname' => self::neutralize_csv_cell($reportrow->fullname),
                'status' => self::neutralize_csv_cell($reportrow->hasvoted ? $votedstr : $notvotedstr),
            ];

            foreach ($options as $option) {
                $row['option_' . $option->id] = isset($selectedmap[(int) $option->id]) ? $yes : $no;
            }

            $lastvoted = !empty($reportrow->lastvoted)
                ? userdate((int) $reportrow->lastvoted, $datetimeformat)
                : '';
            $row['lastvoted'] = self::neutralize_csv_cell($lastvoted);

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Format a time slot option into a readable string in the given timezone.
     *
     * @param stdClass $option Slot option record.
     * @param int|float|string $timezone Moodle timezone (99 for current user).
     * @return string
     */
    public static function format_option_label(stdClass $option, $timezone = 99): string {
        $dateformat = get_string('strftimedaydatetime', 'langconfig');
        $timeformat = get_string('strftimetime', 'langconfig');

        $startstr = userdate((int) $option->timestart, $dateformat, $timezone);
        $endstr = userdate((int) $option->timeend, $timeformat, $timezone);
        $text = $startstr . ' - ' . $endstr;

        if (!empty($option->label)) {
            $text .= ' (' . $option->label . ')';
        }

        return $text;
    }

    /**
     * Escape text values according to RFC 5545 section 3.3.11.
     *
     * @param string $text Raw text.
     * @return string Escaped RFC 5545 text.
     */
    protected static function escape_ical_text(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(';', '\;', $text);
        $text = str_replace(',', '\,', $text);
        $text = str_replace("\n", '\n', $text);
        return $text;
    }

    /**
     * Update activity completion state for a user if completionvote is enabled.
     *
     * @param int $userid The user ID.
     * @param int $possibleresult COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     * @return void
     */
    protected function update_completion_state(int $userid, int $possibleresult): void {
        global $CFG;

        require_once($CFG->dirroot . '/lib/completionlib.php');

        $completion = new \completion_info($this->course);
        if ($completion->is_enabled($this->cm) && !empty($this->instance->completionvote)) {
            $completion->update_state($this->cm, $possibleresult, $userid);
        }
    }

    /**
     * Create or update the linked Moodle calendar event for the confirmed slot.
     *
     * @param stdClass $option Confirmed option record.
     * @param string $note Optional confirmation note.
     * @param int $groupid Target group ID (0 for course/module level).
     * @return int The calendar event ID.
     */
    protected function upsert_calendar_event(stdClass $option, string $note, int $groupid): int {
        global $CFG;

        require_once($CFG->dirroot . '/calendar/lib.php');

        $duration = max(0, (int) $option->timeend - (int) $option->timestart);
        $eventname = format_string($this->instance->name, true, ['context' => $this->context]);
        if (!empty($option->label)) {
            $eventname .= ': ' . format_string($option->label, true, ['context' => $this->context]);
        }

        $description = format_module_intro('praisonslotpoll', $this->instance, $this->cm->id, false);
        if ($note !== '') {
            $description .= '<p>' . s($note) . '</p>';
        }

        $eventdata = new stdClass();
        $eventdata->name = $eventname;
        $eventdata->description = $description;
        $eventdata->format = FORMAT_HTML;
        $eventdata->courseid = (int) $this->course->id;
        $eventdata->groupid = $groupid;
        $eventdata->userid = 0;
        $eventdata->modulename = 'praisonslotpoll';
        $eventdata->instance = (int) $this->instance->id;
        $eventdata->eventtype = self::CALENDAR_EVENT_TYPE_CONFIRMED;
        $eventdata->type = CALENDAR_EVENT_TYPE_ACTION;
        $eventdata->timestart = (int) $option->timestart;
        $eventdata->timesort = (int) $option->timestart;
        $eventdata->timeduration = $duration;
        $eventdata->visible = instance_is_visible('praisonslotpoll', $this->instance);
        $eventdata->location = !empty($option->location) ? (string) $option->location : '';

        if (!empty($this->instance->calendareventid)) {
            $existing = $this->load_owned_calendar_event((int) $this->instance->calendareventid);
            if ($existing) {
                $existing->update($eventdata, false);
                return (int) $existing->id;
            }
        }

        $created = \calendar_event::create($eventdata, false);
        return (int) $created->id;
    }

    /**
     * Delete the linked Moodle calendar event if present.
     *
     * @return void
     */
    protected function delete_calendar_event(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');

        if (!empty($this->instance->calendareventid)) {
            $event = $this->load_owned_calendar_event((int) $this->instance->calendareventid);
            if ($event) {
                $event->delete();
            }
        }

        $orphans = $DB->get_records('event', [
            'modulename' => 'praisonslotpoll',
            'instance' => $this->instance->id,
            'eventtype' => self::CALENDAR_EVENT_TYPE_CONFIRMED,
        ]);
        foreach ($orphans as $orphan) {
            $event = \calendar_event::load($orphan);
            if ($event) {
                $event->delete();
            }
        }
    }

    /**
     * Safely load a calendar event owned by this poll instance without throwing on missing rows.
     *
     * @param int $eventid Calendar event ID.
     * @return \calendar_event|null
     */
    private function load_owned_calendar_event(int $eventid): ?\calendar_event {
        global $DB;

        $eventrec = $DB->get_record('event', [
            'id' => $eventid,
            'modulename' => 'praisonslotpoll',
            'instance' => $this->instance->id,
        ]);
        if (!$eventrec) {
            return null;
        }

        $event = \calendar_event::load($eventrec);
        return $event ?: null;
    }

    /**
     * Resolve and authorize the effective group ID for voting.
     *
     * @param int $userid The voting user ID.
     * @param int $groupid Requested group ID.
     * @return int Effective group ID.
     * @throws moodle_exception If the user is not permitted to vote in the requested/effective group.
     */
    private function resolve_voting_group(int $userid, int $groupid): int {
        if ($groupid < 0) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $groupmode = $this->get_group_mode();
        if ($groupmode === NOGROUPS) {
            if ($groupid > 0) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            return 0;
        }

        if ($groupid > 0 && !$this->can_user_vote_in_group($userid, $groupid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $effectivegroupid = $this->get_effective_group_id($userid, $groupid);
        if ($effectivegroupid < 0 || !$this->can_user_vote_in_group($userid, $effectivegroupid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        return $effectivegroupid;
    }

    /**
     * Return active slot options votable by the user in the resolved group scope.
     *
     * @param int $userid The voting user ID.
     * @param int $effectivegroupid The resolved effective group ID.
     * @return stdClass[] Keyed by option ID.
     */
    private function get_votable_options(int $userid, int $effectivegroupid): array {
        $options = $this->get_options(false, $effectivegroupid);

        if (
            $this->get_group_mode() !== NOGROUPS
            && $effectivegroupid === 0
            && !has_capability('moodle/site:accessallgroups', $this->context, $userid)
        ) {
            $options = array_filter(
                $options,
                static function (stdClass $option): bool {
                    return (int) $option->groupid === 0;
                }
            );
        }

        return $options;
    }

    /**
     * Assert that every option being added still has available capacity.
     *
     * In VISIBLEGROUPS mode, global options (groupid = 0) are counted across the whole poll
     * so participants cannot bypass capacity limits by switching groups.
     *
     * @param int[] $toadd Option IDs being added.
     * @param stdClass[] $availableoptions Active votable options keyed by ID.
     * @param int $groupmode Effective activity group mode.
     * @param int $effectivegroupid Effective voting group ID.
     * @return void
     * @throws moodle_exception If any option is already at capacity.
     */
    private function assert_slot_capacities(
        array $toadd,
        array $availableoptions,
        int $groupmode,
        int $effectivegroupid
    ): void {
        $globalcounts = null;
        $groupcounts = null;

        foreach ($toadd as $optid) {
            $option = $availableoptions[$optid];
            $limit = $this->get_effective_max_votes($option);
            if ($limit <= 0) {
                continue;
            }

            $useglobal = ($groupmode === NOGROUPS)
                || ($effectivegroupid === 0)
                || ($groupmode === VISIBLEGROUPS && (int) $option->groupid === 0);

            if ($useglobal) {
                if ($globalcounts === null) {
                    $globalcounts = $this->get_vote_counts(0);
                }
                $currentcount = $globalcounts[$optid] ?? 0;
            } else {
                if ($groupcounts === null) {
                    $groupcounts = $this->get_vote_counts($effectivegroupid);
                }
                $currentcount = $groupcounts[$optid] ?? 0;
            }

            if ($currentcount >= $limit) {
                throw new moodle_exception('error:slotfull', 'mod_praisonslotpoll');
            }
        }
    }

    /**
     * Validate and resolve the target group ID when confirming a slot.
     *
     * Never upgrades a negative group ID to 0, enforces SEPARATEGROUPS permissions,
     * and scopes group-only slots strictly to their owning group.
     *
     * @param stdClass $option The slot option being confirmed.
     * @param int $actorid The confirming user ID.
     * @param int $groupid Requested target group ID.
     * @return int Validated target group ID.
     * @throws moodle_exception If the actor or option is not allowed in the target group.
     */
    private function validate_confirm_group(stdClass $option, int $actorid, int $groupid): int {
        if ($groupid < 0) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        if ($groupid > 0) {
            $group = groups_get_group($groupid);
            if (!$group || (int) $group->courseid !== (int) $this->course->id) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
        }

        $groupmode = $this->get_group_mode();
        if ($groupmode !== NOGROUPS) {
            if (!$this->is_user_allowed_in_group($actorid, $groupid)) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            if (
                $groupid === 0
                && $groupmode === SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $this->context, $actorid)
            ) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
        }

        $optiongroupid = (int) $option->groupid;
        if ($optiongroupid > 0) {
            $optgroup = groups_get_group($optiongroupid);
            if (!$optgroup || (int) $optgroup->courseid !== (int) $this->course->id) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            if ($groupmode !== NOGROUPS && !$this->is_user_allowed_in_group($actorid, $optiongroupid)) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            if ($groupid > 0 && $groupid !== $optiongroupid) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            if ($groupid === 0) {
                $groupid = $optiongroupid;
            }
        }

        return $groupid;
    }

    /**
     * Assert that the actor is permitted to reopen the poll in the given group context.
     *
     * @param int $actorid The user ID reopening the poll.
     * @param int $groupid Requested group context ID.
     * @return void
     * @throws moodle_exception If the actor lacks permission in SEPARATEGROUPS mode.
     */
    private function assert_can_reopen(int $actorid, int $groupid): void {
        global $DB;

        if ($groupid < 0) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        if (
            $this->get_group_mode() !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->context, $actorid)
        ) {
            return;
        }

        if ($groupid > 0 && !$this->is_user_allowed_in_group($actorid, $groupid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        if ($this->get_effective_group_id($actorid, $groupid) <= 0) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $targetgids = [];
        if (!empty($this->instance->confirmedoptionid)) {
            $confirmedopt = $this->get_option((int) $this->instance->confirmedoptionid);
            if ($confirmedopt !== null && (int) $confirmedopt->groupid > 0) {
                $targetgids[] = (int) $confirmedopt->groupid;
            }
        }

        if (!empty($this->instance->calendareventid)) {
            $eventrec = $DB->get_record('event', [
                'id' => (int) $this->instance->calendareventid,
                'modulename' => 'praisonslotpoll',
                'instance' => $this->instance->id,
            ]);
            if ($eventrec && (int) $eventrec->groupid > 0) {
                $targetgids[] = (int) $eventrec->groupid;
            }
        }

        foreach (array_unique($targetgids) as $targetgid) {
            if (!$this->is_user_allowed_in_group($actorid, $targetgid)) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
        }
    }
}
