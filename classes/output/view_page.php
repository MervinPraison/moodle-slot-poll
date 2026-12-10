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
    private int $selectedconfirmoptionid;

    /**
     * Constructor.
     *
     * @param manager $manager The slot poll manager.
     * @param int $userid The current user ID.
     * @param int $groupid The active group ID.
     * @param string $groupmenu Pre-rendered group menu HTML.
     * @param string $aidraft Optional AI draft text.
     * @param int $selectedconfirmoptionid Optional pre-selected option ID for confirmation.
     */
    public function __construct(
        manager $manager,
        int $userid,
        int $groupid = 0,
        string $groupmenu = '',
        string $aidraft = '',
        int $selectedconfirmoptionid = 0
    ) {
        $this->manager = $manager;
        $this->userid = $userid;
        $this->groupid = $groupid;
        $this->groupmenu = $groupmenu;
        $this->aidraft = $aidraft;
        $this->selectedconfirmoptionid = $selectedconfirmoptionid;
    }

    /**
     * Export data for the Mustache template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $PAGE;

        $instance = $this->manager->get_instance();
        $cm = $this->manager->get_cm();
        $context = $this->manager->get_context();

        $isconfirmed = $this->manager->is_confirmed();
        $isclosed = $this->manager->is_closed();
        $isvotingopen = $this->manager->is_voting_open();

        $canvote = has_capability('mod/praisonslotpoll:vote', $context, $this->userid);
        $canviewreport = has_capability('mod/praisonslotpoll:viewreport', $context, $this->userid);
        $canconfirm = has_capability('mod/praisonslotpoll:confirm', $context, $this->userid);

        $showresults = $this->manager->can_user_see_results($this->userid, $this->groupid);
        $showvoternames = $showresults && $this->manager->can_user_see_voter_names($this->userid);

        $options = $this->manager->get_options(false, $this->groupid);
        $votecounts = $this->manager->get_vote_counts($this->groupid);
        $distinctvoters = $this->manager->count_distinct_voters($this->groupid);
        $votersbyoption = $showvoternames ? $this->manager->get_voters_by_option($this->groupid) : [];

        $selectedoptionids = $this->extract_voted_option_ids($this->manager->get_user_votes($this->userid));
        $hasuservoted = $this->manager->has_user_voted($this->userid);

        $confirmedoptionid = (int)($instance->confirmedoptionid ?? 0);
        $maxvotesdefault = (int)($instance->maxvotesperoption ?? 0);

        $maxcount = 0;
        foreach ($votecounts as $count) {
            if ((int)$count > $maxcount) {
                $maxcount = (int)$count;
            }
        }
        $denominator = max(1, $distinctvoters, $maxcount);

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

            $capacity = !empty($option->maxvotes) ? (int)$option->maxvotes : $maxvotesdefault;
            $hascapacity = $capacity > 0;
            $remaining = $hascapacity ? max(0, $capacity - $count) : 0;
            $isfull = $hascapacity && $remaining === 0;
            $selected = isset($selectedoptionids[$optid]);
            $disabled = !$isvotingopen || ($isfull && !$selected);
            $optconfirmed = $isconfirmed && $confirmedoptionid === $optid;

            $label = trim((string)($option->label ?? ''));
            $timerange = self::format_time_range((int)$option->timestart, (int)$option->timeend);
            if ($label === '') {
                $label = $timerange;
                $timerange = '';
            }

            $capacitylabel = '';
            if ($hascapacity) {
                if ($isfull) {
                    $capacitylabel = get_string('slotfull', 'mod_praisonslotpoll');
                } else {
                    $capacitylabel = get_string('spotsremaining', 'mod_praisonslotpoll', (object)[
                        'remaining' => $remaining,
                        'max' => $capacity,
                    ]);
                }
            }

            $voterslist = '';
            if ($showvoternames && !empty($votersbyoption[$optid])) {
                $names = [];
                foreach ($votersbyoption[$optid] as $voter) {
                    if (is_string($voter)) {
                        $names[] = $voter;
                    } else if (is_object($voter)) {
                        $names[] = fullname($voter);
                    }
                }
                $voterslist = implode(', ', $names);
            }

            $votecountlabel = $count === 1
                ? get_string('votecountsingle', 'mod_praisonslotpoll', $count)
                : get_string('votecountplural', 'mod_praisonslotpoll', $count);

            $optionitems[] = [
                'id' => $optid,
                'label' => $label,
                'timerange' => $timerange,
                'location' => trim((string)($option->location ?? '')),
                'selected' => $selected,
                'disabled' => $disabled,
                'isfull' => $isfull,
                'isconfirmed' => $optconfirmed,
                'hascapacity' => $hascapacity,
                'capacitylabel' => $capacitylabel,
                'votecount' => $count,
                'votecountlabel' => $votecountlabel,
                'percentage' => (int)round(($count / $denominator) * 100),
                'hasvoters' => $voterslist !== '',
                'voterslist' => $voterslist,
            ];

            $displayparts = [$label];
            if ($timerange !== '') {
                $displayparts[] = $timerange;
            }
            $confirmoptions[] = [
                'id' => $optid,
                'displaylabel' => implode(' - ', $displayparts) . ' (' . $votecountlabel . ')',
                'selected' => false,
            ];
        }

        $preselectedid = $this->selectedconfirmoptionid > 0 ? $this->selectedconfirmoptionid : $topoptionid;
        foreach ($confirmoptions as &$confirmopt) {
            if ($confirmopt['id'] === $preselectedid) {
                $confirmopt['selected'] = true;
            }
        }
        unset($confirmopt);

        $confirmedslot = null;
        if ($isconfirmed && $confirmedoptionid > 0) {
            $confirmedrecord = $this->manager->get_option($confirmedoptionid);
            if ($confirmedrecord) {
                $confirmedlabel = trim((string)($confirmedrecord->label ?? ''));
                $confirmedrange = self::format_time_range(
                    (int)$confirmedrecord->timestart,
                    (int)$confirmedrecord->timeend
                );
                if ($confirmedlabel === '') {
                    $confirmedlabel = $confirmedrange;
                    $confirmedrange = '';
                }
                $icalurl = new url('/mod/praisonslotpoll/ical.php', ['id' => $cm->id]);
                $confirmedslot = [
                    'label' => $confirmedlabel,
                    'timerange' => $confirmedrange,
                    'location' => trim((string)($confirmedrecord->location ?? '')),
                    'note' => trim((string)($instance->confirmnote ?? '')),
                    'icalurl' => $icalurl->out(false),
                ];
            }
        }

        $viewurl = new url('/mod/praisonslotpoll/view.php', ['id' => $cm->id]);
        $reporturl = new url('/mod/praisonslotpoll/report.php', ['id' => $cm->id]);
        if ($this->groupid > 0) {
            $reporturl->param('group', (string) $this->groupid);
        }

        $statuslabel = $this->get_status_label($isconfirmed, $isclosed, $isvotingopen);
        $windowlabel = $this->get_window_label((int)($instance->closeat ?? 0), $isclosed);

        $introhtml = '';
        $headerhandlesintro = isset($PAGE->activityheader)
            && method_exists($PAGE->activityheader, 'is_description_allowed')
            && $PAGE->activityheader->is_description_allowed();
        if (!$headerhandlesintro && !empty(trim(strip_tags((string)($instance->intro ?? ''))))) {
            $introhtml = format_module_intro('praisonslotpoll', $instance, $cm->id);
        }

        $aiavailable = $canconfirm && !$isconfirmed && ai_helper::is_available($context, $this->userid);

        return [
            'pollname' => format_string($instance->name, true, ['context' => $context]),
            'hasintro' => $introhtml !== '',
            'introhtml' => $introhtml,
            'groupmenu' => $this->groupmenu,
            'statuslabel' => $statuslabel,
            'timezonelabel' => core_date::get_user_timezone(),
            'haswindow' => $windowlabel !== '',
            'windowlabel' => $windowlabel,
            'distinctvoters' => $distinctvoters,
            'respondentslabel' => get_string('respondentscount', 'mod_praisonslotpoll', $distinctvoters),
            'isconfirmed' => $isconfirmed,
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
            'selectioncountertemplate' => get_string('selectedslotscount', 'mod_praisonslotpoll'),
            'options' => $optionitems,
            'canconfirm' => $canconfirm,
            'showconfirmpanel' => $canconfirm && !$isconfirmed && !empty($confirmoptions),
            'showreopenpanel' => $canconfirm && $isconfirmed,
            'confirmoptions' => $confirmoptions,
            'confirmnotevalue' => $this->aidraft !== '' ? $this->aidraft : '',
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
