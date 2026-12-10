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
use core_plugin_manager;
use mod_praisonslotpoll\ai_helper;
use mod_praisonslotpoll\manager;

/**
 * Renderable for the teacher response matrix and export report page.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_page implements renderable, templatable {
    /** @var manager The slot poll manager. */
    private manager $manager;

    /** @var int Current user ID. */
    private int $userid;

    /** @var int Active effective group ID. */
    private int $groupid;

    /** @var string Pre-rendered Moodle group selector HTML. */
    private string $groupmenu;

    /** @var string Optional AI availability summary text. */
    private string $aisummary;

    /**
     * Constructor.
     *
     * @param manager $manager The slot poll manager.
     * @param int $userid The current user ID.
     * @param int $groupid The active group ID.
     * @param string $groupmenu Pre-rendered group menu HTML.
     * @param string $aisummary Optional AI summary text.
     */
    public function __construct(
        manager $manager,
        int $userid,
        int $groupid = 0,
        string $groupmenu = '',
        string $aisummary = ''
    ) {
        $this->manager = $manager;
        $this->userid = $userid;
        $this->groupid = $groupid;
        $this->groupmenu = $groupmenu;
        $this->aisummary = $aisummary;
    }

    /**
     * Export data for the report Mustache template.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $instance = $this->manager->get_instance();
        $cm = $this->manager->get_cm();
        $context = $this->manager->get_context();

        $options = $this->manager->get_options(false, $this->groupid);
        $votecounts = $this->manager->get_vote_counts($this->groupid);
        $distinctvoters = $this->manager->count_distinct_voters($this->groupid);
        $rawrows = $this->manager->get_report_rows($this->groupid);

        $isconfirmed = $this->manager->is_confirmed();
        $isclosed = $this->manager->is_closed();
        $isvotingopen = $this->manager->is_voting_open();
        $confirmedid = (int)($instance->confirmedoptionid ?? 0);

        $optionitems = $this->build_option_items($options, $votecounts, $isconfirmed, $confirmedid);
        $rows = $this->build_participant_rows($rawrows, $optionitems);

        $viewurl = new url('/mod/praisonslotpoll/view.php', ['id' => $cm->id]);
        $reporturl = new url('/mod/praisonslotpoll/report.php', ['id' => $cm->id]);
        if ($this->groupid > 0) {
            $viewurl->param('group', (string)$this->groupid);
            $reporturl->param('group', (string)$this->groupid);
        }
        $exporturl = new url('/mod/praisonslotpoll/export.php');

        $canexport = has_capability('mod/praisonslotpoll:export', $context, $this->userid);
        $exportformats = $canexport ? $this->get_export_formats() : [];

        $canconfirm = has_capability('mod/praisonslotpoll:confirm', $context, $this->userid);
        $canaisummary = $canconfirm && ai_helper::is_available($context, $this->userid);

        return [
            'pollname' => format_string($instance->name, true, ['context' => $context]),
            'groupmenu' => $this->groupmenu,
            'viewurl' => $viewurl->out(false),
            'reporturl' => $reporturl->out(false),
            'timezonelabel' => core_date::get_user_timezone(),
            'distinctvoters' => $distinctvoters,
            'respondentslabel' => get_string('respondentscount', 'mod_praisonslotpoll', $distinctvoters),
            'statuslabel' => $this->get_status_label($isconfirmed, $isclosed, $isvotingopen),
            'hasrows' => !empty($rows),
            'options' => $optionitems,
            'rows' => $rows,
            'canexport' => $canexport && !empty($exportformats),
            'exporturl' => $exporturl->out(false),
            'cmid' => (int)$cm->id,
            'groupid' => $this->groupid,
            'sesskey' => sesskey(),
            'exportformats' => $exportformats,
            'canaisummary' => $canaisummary,
            'hasaisummary' => $this->aisummary !== '',
            'aisummarytext' => $this->aisummary,
        ];
    }

    /**
     * Build template header option metadata and totals.
     *
     * @param array $options Active option records.
     * @param array $votecounts Vote counts keyed by option ID.
     * @param bool $isconfirmed Whether a slot is confirmed.
     * @param int $confirmedid Confirmed option ID.
     * @return array
     */
    private function build_option_items(
        array $options,
        array $votecounts,
        bool $isconfirmed,
        int $confirmedid
    ): array {
        $optionitems = [];
        foreach ($options as $option) {
            $optid = (int)$option->id;
            $label = trim((string)($option->label ?? ''));
            $timerange = view_page::format_time_range((int)$option->timestart, (int)$option->timeend);
            if ($label === '') {
                $label = $timerange;
                $timerange = '';
            }
            $optionitems[] = [
                'id' => $optid,
                'label' => $label,
                'timerange' => $timerange,
                'votecount' => (int)($votecounts[$optid] ?? 0),
                'isconfirmed' => $isconfirmed && $confirmedid === $optid,
            ];
        }
        return $optionitems;
    }

    /**
     * Build participant rows for the availability matrix table.
     *
     * @param array $rawrows Rows returned by manager::get_report_rows().
     * @param array $optionitems Normalized option header items.
     * @return array
     */
    private function build_participant_rows(array $rawrows, array $optionitems): array {
        $yeslabel = get_string('available', 'mod_praisonslotpoll');
        $nolabel = get_string('notavailable', 'mod_praisonslotpoll');
        $datefmt = get_string('strftimedatetimeshort', 'langconfig');

        $rows = [];
        foreach ($rawrows as $rawrow) {
            $row = is_array($rawrow) ? (object)$rawrow : $rawrow;
            $votedmap = $this->extract_row_votes($row);
            $cells = [];
            foreach ($optionitems as $optionitem) {
                $voted = !empty($votedmap[$optionitem['id']]);
                $cells[] = [
                    'voted' => $voted,
                    'label' => $voted ? $yeslabel : $nolabel,
                ];
            }

            $timemodified = (int)($row->timemodified ?? $row->lastvoted ?? 0);
            $rows[] = [
                'fullname' => $this->extract_row_fullname($row),
                'timemodified' => $timemodified > 0 ? userdate($timemodified, $datefmt) : '-',
                'cells' => $cells,
            ];
        }
        return $rows;
    }

    /**
     * Extract a display full name from a report row object.
     *
     * @param \stdClass $row A row returned by manager::get_report_rows().
     * @return string
     */
    private function extract_row_fullname(\stdClass $row): string {
        if (isset($row->user) && is_object($row->user)) {
            return fullname($row->user);
        }
        if (isset($row->fullname)) {
            return (string)$row->fullname;
        }
        if (isset($row->firstname) || isset($row->lastname)) {
            return fullname($row);
        }
        return '';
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
     * Extract an optionid => bool map from a report row object.
     *
     * @param \stdClass $row A row returned by manager::get_report_rows().
     * @return array<int, bool>
     */
    private function extract_row_votes(\stdClass $row): array {
        $map = [];
        if (isset($row->optionids) && is_array($row->optionids)) {
            foreach ($row->optionids as $optid) {
                $map[(int)$optid] = true;
            }
            return $map;
        }
        if (isset($row->votes) && is_array($row->votes)) {
            foreach ($row->votes as $key => $val) {
                if (is_bool($val)) {
                    if ($val) {
                        $map[(int)$key] = true;
                    }
                } else if (is_int($val) || ctype_digit((string)$val)) {
                    if ($val === 1 || $val === '1') {
                        $map[(int)$key] = true;
                    } else if ((int)$val > 0) {
                        $map[(int)$val] = true;
                    }
                } else if (!empty($val)) {
                    $map[(int)$key] = true;
                }
            }
        }
        return $map;
    }

    /**
     * Return enabled Moodle dataformat plugins suitable for exporting responses.
     *
     * @return array
     */
    private function get_export_formats(): array {
        $formats = [];
        $plugins = core_plugin_manager::instance()->get_plugins_of_type('dataformat');
        foreach ($plugins as $plugin) {
            if (!$plugin->is_enabled()) {
                continue;
            }
            $formats[] = [
                'name' => $plugin->name,
                'label' => get_string('dataformat', 'dataformat_' . $plugin->name),
            ];
        }
        return $formats;
    }
}
