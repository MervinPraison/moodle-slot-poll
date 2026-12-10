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

namespace mod_praisonslotpoll\courseformat;

use cm_info;
use core\activity_dates;
use core\output\action_link;
use core\output\local\properties\button;
use core\output\local\properties\text_align;
use core\output\pix_icon;
use core\url;
use core_calendar\output\humandate;
use core_courseformat\local\overview\overviewitem;
use core_courseformat\output\local\overview\overviewdialog;
use mod_praisonslotpoll\manager;

/**
 * PraisonAI Slot Poll overview integration for Moodle 5.0+ course overview page.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overview extends \core_courseformat\activityoverviewbase {
    /** @var manager The slot poll manager instance. */
    private manager $manager;

    /** @var array|null Cached group-scoped statistics for teacher overview items. */
    private ?array $scopedstats = null;

    /**
     * Constructor.
     *
     * @param cm_info $cm The course module instance.
     */
    public function __construct(cm_info $cm) {
        parent::__construct($cm);
        $this->manager = manager::create_from_coursemodule($cm);
    }

    /**
     * Get the due/close date overview item.
     *
     * @return overviewitem|null
     */
    public function get_due_date_overview(): ?overviewitem {
        global $USER;

        $dates = activity_dates::get_dates_for_module($this->cm, (int)$USER->id);
        $closedate = null;
        foreach ($dates as $date) {
            if (in_array(($date['dataid'] ?? ''), ['closeat', 'timeclose'], true)) {
                $closedate = (int)$date['timestamp'];
                break;
            }
        }

        if (empty($closedate)) {
            $instance = $this->manager->get_instance();
            if (!empty($instance->closeat)) {
                $closedate = (int)$instance->closeat;
            }
        }

        if (empty($closedate)) {
            return new overviewitem(
                name: get_string('duedate', 'mod_praisonslotpoll'),
                value: null,
                content: '-',
            );
        }

        return new overviewitem(
            name: get_string('duedate', 'mod_praisonslotpoll'),
            value: $closedate,
            content: humandate::create_from_timestamp($closedate),
        );
    }

    /**
     * Get the actions overview item for teachers.
     *
     * @return overviewitem|null
     */
    public function get_actions_overview(): ?overviewitem {
        if (!has_capability('mod/praisonslotpoll:viewreport', $this->context)) {
            return null;
        }

        $stats = $this->get_scoped_stats();
        $respondents = $stats['respondents'];

        $content = new action_link(
            url: new url('/mod/praisonslotpoll/report.php', ['id' => $this->cm->id]),
            text: get_string('viewreport', 'mod_praisonslotpoll'),
            attributes: ['class' => button::BODY_OUTLINE->classes()],
        );

        return new overviewitem(
            name: get_string('actions'),
            value: get_string('respondentscount', 'mod_praisonslotpoll', $respondents),
            content: $content,
            textalign: text_align::CENTER,
        );
    }

    /**
     * Get extra overview items for the activity.
     *
     * @return array
     */
    public function get_extra_overview_items(): array {
        return [
            'pollstatus' => $this->get_extra_poll_status(),
            'respondents' => $this->get_extra_respondents(),
            'responded' => $this->get_extra_status_for_user(),
        ];
    }

    /**
     * Get the poll lifecycle status overview item.
     *
     * @return overviewitem
     */
    private function get_extra_poll_status(): overviewitem {
        if ($this->manager->is_confirmed()) {
            $status = get_string('statusconfirmed', 'mod_praisonslotpoll');
        } else if ($this->manager->is_closed()) {
            $status = get_string('statusclosed', 'mod_praisonslotpoll');
        } else if ($this->manager->is_voting_open()) {
            $status = get_string('statusopen', 'mod_praisonslotpoll');
        } else {
            $status = get_string('statusscheduled', 'mod_praisonslotpoll');
        }

        return new overviewitem(
            name: get_string('pollstatus', 'mod_praisonslotpoll'),
            value: $status,
            content: $status,
            textalign: text_align::CENTER,
        );
    }

    /**
     * Get the response status overview item for participants.
     *
     * @return overviewitem|null
     */
    private function get_extra_status_for_user(): ?overviewitem {
        global $USER;

        if (has_capability('mod/praisonslotpoll:viewreport', $this->context)) {
            return null;
        }

        $voted = $this->manager->has_user_voted((int)$USER->id);
        $statustext = $voted
            ? get_string('voted', 'mod_praisonslotpoll')
            : get_string('notvoted', 'mod_praisonslotpoll');

        $content = '-';
        if ($voted) {
            $content = new pix_icon(
                pix: 'i/checkedcircle',
                alt: $statustext,
                component: 'core',
                attributes: ['class' => 'text-success'],
            );
        }

        return new overviewitem(
            name: get_string('yourresponse', 'mod_praisonslotpoll'),
            value: $voted,
            content: $content,
            textalign: text_align::CENTER,
        );
    }

    /**
     * Get the count of respondents overview item for teachers.
     *
     * @return overviewitem|null
     */
    private function get_extra_respondents(): ?overviewitem {
        if (!has_capability('mod/praisonslotpoll:viewreport', $this->context)) {
            return null;
        }

        $stats = $this->get_scoped_stats();
        $respondents = $stats['respondents'];
        $counts = $stats['counts'];
        $options = $stats['options'];

        $description = '';
        if ($this->manager->is_confirmed()) {
            $description = get_string('statusconfirmed', 'mod_praisonslotpoll');
        }

        $dialog = new overviewdialog(
            buttoncontent: (string)$respondents,
            title: get_string('totalrespondents', 'mod_praisonslotpoll'),
            description: $description,
            definition: ['buttonclasses' => button::BODY_OUTLINE->classes()],
        );

        foreach ($options as $option) {
            $optionlabel = self::format_option_summary($option);
            $count = (int)($counts[$option->id] ?? 0);
            $dialog->add_item($optionlabel, (string)$count);
        }

        return new overviewitem(
            name: get_string('respondents', 'mod_praisonslotpoll'),
            value: $respondents,
            content: $dialog,
            textalign: text_align::CENTER,
        );
    }

    /**
     * Compute respondent counts, per-option tallies, and visible options scoped to the user's allowed groups.
     *
     * @return array{respondents: int, counts: array<int, int>, options: array}
     */
    private function get_scoped_stats(): array {
        if ($this->scopedstats !== null) {
            return $this->scopedstats;
        }

        if (!$this->needs_filtering_by_groups()) {
            $this->scopedstats = [
                'respondents' => $this->manager->count_distinct_voters(0),
                'counts' => $this->manager->get_vote_counts(0),
                'options' => $this->manager->get_options(false, 0),
            ];
            return $this->scopedstats;
        }

        $groupids = array_values(array_map('intval', array_keys($this->get_groups_for_filtering())));
        if (empty($groupids)) {
            $this->scopedstats = ['respondents' => 0, 'counts' => [], 'options' => []];
            return $this->scopedstats;
        }

        if (count($groupids) === 1) {
            $gid = $groupids[0];
            $this->scopedstats = [
                'respondents' => $this->manager->count_distinct_voters($gid),
                'counts' => $this->manager->get_vote_counts($gid),
                'options' => $this->manager->get_options(false, $gid),
            ];
            return $this->scopedstats;
        }

        $this->scopedstats = $this->aggregate_multi_group_stats($groupids);
        return $this->scopedstats;
    }

    /**
     * Aggregate deduplicated respondent counts, per-option counts, and options across multiple groups.
     *
     * @param int[] $groupids Allowed group IDs.
     * @return array{respondents: int, counts: array<int, int>, options: array}
     */
    private function aggregate_multi_group_stats(array $groupids): array {
        global $DB;

        $pollid = (int)$this->manager->get_instance()->id;
        [$insql, $inparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'gid');
        $params = ['pollid' => $pollid] + $inparams;

        $respondents = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT v.userid)
               FROM {praisonslotpoll_votes} v
               JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid {$insql}
              WHERE v.pollid = :pollid",
            $params
        );

        $countrecords = $DB->get_records_sql(
            "SELECT v.optionid, COUNT(DISTINCT v.userid) AS votecount
               FROM {praisonslotpoll_votes} v
               JOIN {groups_members} gm ON gm.userid = v.userid AND gm.groupid {$insql}
              WHERE v.pollid = :pollid
           GROUP BY v.optionid",
            $params
        );
        $counts = [];
        foreach ($countrecords as $record) {
            $counts[(int)$record->optionid] = (int)$record->votecount;
        }

        [$optinsql, $optinparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'ogid');
        $options = $DB->get_records_select(
            'praisonslotpoll_options',
            "pollid = :pollid AND isarchived = 0 AND (groupid = 0 OR groupid {$optinsql})",
            ['pollid' => $pollid] + $optinparams,
            'sortorder ASC, timestart ASC, id ASC'
        );

        return [
            'respondents' => $respondents,
            'counts' => $counts,
            'options' => $options,
        ];
    }

    /**
     * Build a compact human-readable label for a slot option.
     *
     * @param \stdClass $option The option record.
     * @return string
     */
    private static function format_option_summary(\stdClass $option): string {
        $label = trim((string)($option->label ?? ''));
        $timestart = (int)($option->timestart ?? 0);
        $time = $timestart > 0 ? userdate($timestart, get_string('strftimedatetimeshort', 'langconfig')) : '';

        if ($label !== '' && $time !== '') {
            return $label . ' (' . $time . ')';
        }
        return $label !== '' ? $label : $time;
    }
}
