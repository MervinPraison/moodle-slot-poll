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

namespace mod_praisonslotpoll\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use core\url;
use core_date;
use mod_praisonslotpoll\ai_helper;
use mod_praisonslotpoll\manager;

/**
 * Renderable for the main PraisonAI Slot Poll view page.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_page implements renderable, templatable {
    /** @var manager The slot poll manager. */
    private manager $manager;

    /** @var int Current user ID. */
    private int $userid;

    /** @var int Active effective group ID. */
    private int $groupid;

    /** @var string Pre-rendered Moodle group selector HTML. */
    private string $groupmenu;

    /** @var string Optional AI-drafted confirmation note text. */
    private string $aidraft;

    /** @var int Optional pre-selected option ID in the confirm form. */
    private int $selectedconfirmid;

    /**
     * Constructor.
     *
     * @param manager $manager The slot poll manager.
     * @param int $userid The current user ID.
     * @param int $groupid The active group ID.
     * @param string $groupmenu Pre-rendered group menu HTML.
     * @param string $aidraft Optional AI draft text.
     * @param int $selectedconfirmid Optional pre-selected option ID for confirmation.
     */
    public function __construct(
        manager $manager,
        int $userid,
        int $groupid = 0,
        string $groupmenu = '',
        string $aidraft = '',
        int $selectedconfirmid = 0
    ) {
        $this->manager = $manager;
        $this->userid = $userid;
        $this->groupid = $groupid;
        $this->groupmenu = $groupmenu;
        $this->aidraft = $aidraft;
        $this->selectedconfirmid = $selectedconfirmid;
    }

    /**
     * Export data for the Mustache template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $instance = $this->manager->get_instance();
        $cm = $this->manager->get_cm();
        $context = $this->manager->get_context();

        $isconfirmed = $this->manager->is_confirmed();
        $isclosed = $this->manager->is_closed();
        $isvotingopen = $this->manager->is_voting_open();
        $canseeconfirmed = $isconfirmed && $this->manager->can_user_see_confirmed_slot($this->userid);

        $canvote = has_capability('mod/praisonslotpoll:vote', $context, $this->userid);
        $canviewreport = has_capability('mod/praisonslotpoll:viewreport', $context, $this->userid);
        $canconfirm = has_capability('mod/praisonslotpoll:confirm', $context, $this->userid);

        $showresults = $this->manager->can_user_see_results($this->userid, $this->groupid);
        $showvoternames = $showresults && $this->manager->can_user_see_voter_names($this->userid);

        $options = $this->manager->get_options(false, $this->groupid);
        $votecounts = $this->manager->get_vote_counts($this->groupid);
        $distinctvoters = $this->manager->count_distinct_voters($this->groupid);
        $votersbyoption = $showvoternames ? $this->manager->get_voters_by_option($this->groupid) : [];

        $uservotes = $this->manager->get_user_votes($this->userid);
        $selectedids = $this->extract_voted_option_ids($uservotes);
        $hasuservoted = $this->manager->has_user_voted($this->userid);

        $confirmedid = (int)($instance->confirmedoptionid ?? 0);
        $denominator = $this->compute_denominator($votecounts, $distinctvoters);

        [$optionitems, $confirmoptions, $topoptionid] = $this->build_options_data(
            $options,
            $votecounts,
            $votersbyoption,
            $selectedids,
            [
                'isvotingopen' => $isvotingopen,
                'canseeconfirmed' => $canseeconfirmed,
                'confirmedid' => $confirmedid,
                'maxvotesdefault' => (int)($instance->maxvotesperoption ?? 0),
                'denominator' => $denominator,
                'showvoternames' => $showvoternames,
            ]
        );
        $confirmoptions = $this->mark_preselected_confirm($confirmoptions, $topoptionid);

        $confirmedslot = $canseeconfirmed && $confirmedid > 0
            ? $this->build_confirmed_slot($confirmedid, (int)$cm->id, (string)($instance->confirmnote ?? ''))
            : null;

        $viewurl = new url('/mod/praisonslotpoll/view.php', ['id' => $cm->id]);
        $reporturl = new url('/mod/praisonslotpoll/report.php', ['id' => $cm->id]);
        if ($this->groupid > 0) {
            $reporturl->param('group', (string)$this->groupid);
        }

        $windowlabel = $this->get_window_label((int)($instance->closeat ?? 0), $isclosed);
        $introhtml = $this->get_intro_html($instance, (int)$cm->id);
        $aiavailable = $canconfirm && !$isconfirmed && ai_helper::is_available($context, $this->userid);

        return [
            'pollname' => format_string($instance->name, true, ['context' => $context]),
            'hasintro' => $introhtml !== '',
            'introhtml' => $introhtml,
            'groupmenu' => $this->groupmenu,
            'statuslabel' => $this->get_status_label($isconfirmed, $isclosed, $isvotingopen),
            'timezonelabel' => core_date::get_user_timezone(),
            'haswindow' => $windowlabel !== '',
            'windowlabel' => $windowlabel,
            'distinctvoters' => $distinctvoters,
            'respondentslabel' => get_string('respondentscount', 'mod_praisonslotpoll', $distinctvoters),
            'isconfirmed' => $canseeconfirmed && $confirmedslot !== null,
            'confirmedslot' => $confirmedslot,
            'canviewreport' => $canviewreport,
            'reporturl' => $reporturl->out(false),
            'canvote' => $canvote,
            'isvotingopen' => $isvotingopen,
            'allowmultiple' => !empty($instance->allowmultiple),
            'allowupdate' => !empty($instance->allowretract),
            'hasuservoted' => $hasuservoted,
            'canretract' => $canvote && $isvotingopen && $hasuservoted && !empty($instance->allowretract),
            'showresults' => $showresults,
            'showvoternames' => $showvoternames,
            'hasoptions' => !empty($optionitems),
            'viewurl' => $viewurl->out(false),
            'sesskey' => sesskey(),
            'groupid' => $this->groupid,
            'selectioncounttemplate' => get_string('selectedslotscount', 'mod_praisonslotpoll', '{$a}'),
            'initialselectioncount' => get_string('selectedslotscount', 'mod_praisonslotpoll', count($uservotes)),
            'options' => $optionitems,
            'canconfirm' => $canconfirm,
            'showconfirmpanel' => $canconfirm && !$isconfirmed && !empty($confirmoptions),
            'showreopenpanel' => $canconfirm && $isconfirmed,
            'confirmoptions' => $confirmoptions,
            'confirmnotevalue' => $this->aidraft,
            'defaultcreatecalendar' => !empty($instance->createcalendar),
            'aiavailable' => $aiavailable,
            'hasaidraft' => $this->aidraft !== '',
            'aidrafttext' => $this->aidraft,
        ];
    }

    /**
     * Format a UTC start/end timestamp pair in the current user's timezone.
     *
     * @param int $timestart Start UTC timestamp.
     * @param int $timeend End UTC timestamp.
     * @return string
     */
    public static function format_time_range(int $timestart, int $timeend): string {
        if ($timestart <= 0) {
            return '';
        }

        $datefmt = get_string('strftimedatetimeshort', 'langconfig');
        $timefmt = get_string('strftimetime', 'langconfig');
        $startstr = userdate($timestart, $datefmt);

        if ($timeend <= $timestart) {
            return $startstr;
        }

        $sameday = userdate($timestart, '%Y-%m-%d') === userdate($timeend, '%Y-%m-%d');
        $endstr = $sameday ? userdate($timeend, $timefmt) : userdate($timeend, $datefmt);

        return $startstr . ' - ' . $endstr;
    }

    /**
     * Compute the denominator for percentage progress bars.
     *
     * @param array $votecounts Vote counts keyed by option ID.
     * @param int $distinctvoters Count of distinct voters.
     * @return int
     */
    private function compute_denominator(array $votecounts, int $distinctvoters): int {
        $maxcount = 0;
        foreach ($votecounts as $count) {
            if ((int)$count > $maxcount) {
                $maxcount = (int)$count;
            }
        }
        return max(1, $distinctvoters, $maxcount);
    }

    /**
     * Build template option items, confirm dropdown entries, and the leading option ID.
     *
     * @param array $options Active option records.
     * @param array $votecounts Vote counts keyed by option ID.
     * @param array $votersbyoption Voter lists keyed by option ID.
     * @param array $selectedids Map of option IDs voted by current user.
     * @param array $state Shared poll state flags and values.
     * @return array{0: array, 1: array, 2: int}
     */
    private function build_options_data(
        array $options,
        array $votecounts,
        array $votersbyoption,
        array $selectedids,
        array $state
    ): array {
        $optionitems = [];
        $confirmoptions = [];
        $topoptionid = 0;
        $topvotes = -1;

        foreach ($options as $option) {
            $optid = (int)$option->id;
            $count = (int)($votecounts[$optid] ?? 0);
            if ($count > $topvotes) {
                $topvotes = $count;
                $topoptionid = $optid;
            }

            $item = $this->build_option_item(
                $option,
                $count,
                isset($selectedids[$optid]),
                $votersbyoption[$optid] ?? [],
                $state
            );
            $optionitems[] = $item;

            $displayparts = [$item['label']];
            if ($item['timerange'] !== '') {
                $displayparts[] = $item['timerange'];
            }
            $confirmoptions[] = [
                'id' => $optid,
                'displaylabel' => implode(' - ', $displayparts) . ' (' . $item['votecountlabel'] . ')',
                'selected' => false,
            ];
        }

        return [$optionitems, $confirmoptions, $topoptionid];
    }

    /**
     * Build a single slot option's template context array.
     *
     * @param \stdClass $option Slot option record.
     * @param int $count Vote count for the option.
     * @param bool $selected Whether current user voted for this option.
     * @param array $voters Voter user objects or names for this option.
     * @param array $state Shared poll state flags and values.
     * @return array
     */
    private function build_option_item(
        \stdClass $option,
        int $count,
        bool $selected,
        array $voters,
        array $state
    ): array {
        $optid = (int)$option->id;
        $capacity = !empty($option->maxvotes) ? (int)$option->maxvotes : $state['maxvotesdefault'];
        $hascapacity = $capacity > 0;
        $remaining = $hascapacity ? max(0, $capacity - $count) : 0;
        $isfull = $hascapacity && $remaining === 0;
        $disabled = !$state['isvotingopen'] || ($isfull && !$selected);
        $optconfirmed = $state['canseeconfirmed'] && $state['confirmedid'] === $optid;

        [$label, $timerange] = self::resolve_option_display($option);
        $voterslist = $state['showvoternames'] ? $this->format_voters_list($voters) : '';
        $votecountlabel = $count === 1
            ? get_string('votecountsingle', 'mod_praisonslotpoll', $count)
            : get_string('votecountplural', 'mod_praisonslotpoll', $count);

        return [
            'id' => $optid,
            'label' => $label,
            'timerange' => $timerange,
            'location' => trim((string)($option->location ?? '')),
            'selected' => $selected,
            'disabled' => $disabled,
            'isfull' => $isfull,
            'isconfirmed' => $optconfirmed,
            'hascapacity' => $hascapacity,
            'capacitylabel' => $this->format_capacity_label($hascapacity, $isfull, $remaining, $capacity),
            'votecount' => $count,
            'votecountlabel' => $votecountlabel,
            'percentage' => (int)round(($count / $state['denominator']) * 100),
            'hasvoters' => $voterslist !== '',
            'voterslist' => $voterslist,
        ];
    }

    /**
     * Resolve display label and formatted time range for a slot option.
     *
     * @param \stdClass $option Slot option record.
     * @return array{0: string, 1: string}
     */
    private static function resolve_option_display(\stdClass $option): array {
        $label = trim((string)($option->label ?? ''));
        $timerange = self::format_time_range((int)$option->timestart, (int)$option->timeend);
        if ($label === '') {
            return [$timerange, ''];
        }
        return [$label, $timerange];
    }

    /**
     * Format the capacity badge label for an option.
     *
     * @param bool $hascapacity Whether the option has a capacity limit.
     * @param bool $isfull Whether capacity is exhausted.
     * @param int $remaining Remaining seats.
     * @param int $capacity Total capacity.
     * @return string
     */
    private function format_capacity_label(bool $hascapacity, bool $isfull, int $remaining, int $capacity): string {
        if (!$hascapacity) {
            return '';
        }
        if ($isfull) {
            return get_string('slotfull', 'mod_praisonslotpoll');
        }
        return get_string('spotsremaining', 'mod_praisonslotpoll', (object)[
            'remaining' => $remaining,
            'max' => $capacity,
        ]);
    }

    /**
     * Format a comma-separated list of voter full names.
     *
     * @param array $voters Voter records or strings.
     * @return string
     */
    private function format_voters_list(array $voters): string {
        if (empty($voters)) {
            return '';
        }

        $names = [];
        foreach ($voters as $voter) {
            if (is_string($voter)) {
                $names[] = $voter;
            } else if (is_object($voter)) {
                $names[] = fullname($voter);
            }
        }
        return implode(', ', $names);
    }

    /**
     * Mark the pre-selected option in the teacher confirmation selector.
     *
     * @param array $confirmoptions Confirmation option list.
     * @param int $topoptionid Leading option ID by vote count.
     * @return array
     */
    private function mark_preselected_confirm(array $confirmoptions, int $topoptionid): array {
        $preselectedid = $this->selectedconfirmid > 0 ? $this->selectedconfirmid : $topoptionid;
        foreach ($confirmoptions as $index => $confirmopt) {
            if ($confirmopt['id'] === $preselectedid) {
                $confirmoptions[$index]['selected'] = true;
            }
        }
        return $confirmoptions;
    }

    /**
     * Build the confirmed slot banner data when visible to the current user.
     *
     * @param int $confirmedid Confirmed option ID.
     * @param int $cmid Course module ID.
     * @param string $confirmnote Optional confirmation note.
     * @return array|null
     */
    private function build_confirmed_slot(int $confirmedid, int $cmid, string $confirmnote): ?array {
        $record = $this->manager->get_option($confirmedid);
        if (!$record) {
            return null;
        }

        [$label, $timerange] = self::resolve_option_display($record);
        $icalurl = new url('/mod/praisonslotpoll/ical.php', ['id' => $cmid]);

        return [
            'label' => $label,
            'timerange' => $timerange,
            'location' => trim((string)($record->location ?? '')),
            'note' => trim($confirmnote),
            'icalurl' => $icalurl->out(false),
        ];
    }

    /**
     * Render the activity intro HTML when the page activity header does not already handle it.
     *
     * @param \stdClass $instance Activity instance record.
     * @param int $cmid Course module ID.
     * @return string
     */
    private function get_intro_html(\stdClass $instance, int $cmid): string {
        global $PAGE;

        $headerhandlesintro = isset($PAGE->activityheader)
            && method_exists($PAGE->activityheader, 'is_description_allowed')
            && $PAGE->activityheader->is_description_allowed();
        if (!$headerhandlesintro && !empty(trim(strip_tags((string)($instance->intro ?? ''))))) {
            return format_module_intro('praisonslotpoll', $instance, $cmid);
        }
        return '';
    }

    /**
     * Normalize user votes returned by the manager into an option-ID lookup map.
     *
     * @param array $votes Votes returned by manager::get_user_votes().
     * @return array<int, bool>
     */
    private function extract_voted_option_ids(array $votes): array {
        $map = [];
        foreach ($votes as $vote) {
            if (is_object($vote) && isset($vote->optionid)) {
                $map[(int)$vote->optionid] = true;
            } else if (is_array($vote) && isset($vote['optionid'])) {
                $map[(int)$vote['optionid']] = true;
            } else if (is_numeric($vote)) {
                $map[(int)$vote] = true;
            }
        }
        return $map;
    }

    /**
     * Return a localized status label for the current poll state.
     *
     * @param bool $isconfirmed Whether a slot is confirmed.
     * @param bool $isclosed Whether the poll is closed.
     * @param bool $isvotingopen Whether voting is currently open.
     * @return string
     */
    private function get_status_label(bool $isconfirmed, bool $isclosed, bool $isvotingopen): string {
        if ($isconfirmed) {
            return get_string('statusconfirmed', 'mod_praisonslotpoll');
        }
        if ($isclosed) {
            return get_string('statusclosed', 'mod_praisonslotpoll');
        }
        if ($isvotingopen) {
            return get_string('statusopen', 'mod_praisonslotpoll');
        }
        return get_string('statusscheduled', 'mod_praisonslotpoll');
    }

    /**
     * Format the voting close deadline label if configured.
     *
     * @param int $closeat Close timestamp.
     * @param bool $isclosed Whether voting is already closed.
     * @return string
     */
    private function get_window_label(int $closeat, bool $isclosed): string {
        if ($closeat <= 0) {
            return '';
        }

        $formatted = userdate($closeat, get_string('strftimedatetimeshort', 'langconfig'));
        if ($isclosed) {
            return get_string('closedon', 'mod_praisonslotpoll', $formatted);
        }
        return get_string('closeson', 'mod_praisonslotpoll', $formatted);
    }
}
