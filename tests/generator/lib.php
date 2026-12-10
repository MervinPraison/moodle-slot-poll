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

/**
 * Data generator for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * mod_praisonslotpoll data generator class.
 *
 * @package    mod_praisonslotpoll
 * @category   test
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_praisonslotpoll_generator extends testing_module_generator {
    /**
     * Create a new praisonslotpoll activity instance with default future slots if none are supplied.
     *
     * @param stdClass|array|null $record Instance fields and optional slots/slotlabels.
     * @param array|null $options Course module options.
     * @return stdClass Created praisonslotpoll record (with cmid).
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;

        $now = time();
        if (!isset($record->allowmultiple)) {
            $record->allowmultiple = 1;
        }
        if (!isset($record->allowretract)) {
            $record->allowretract = 1;
        }
        if (!isset($record->maxvotesperoption)) {
            $record->maxvotesperoption = 0;
        }
        if (!isset($record->showresults)) {
            $record->showresults = \mod_praisonslotpoll\manager::SHOW_RESULTS_AFTER_VOTE;
        }
        if (!isset($record->publishnames)) {
            $record->publishnames = 0;
        }
        if (!isset($record->closeat)) {
            $record->closeat = 0;
        } else if (is_string($record->closeat) && !is_numeric($record->closeat)) {
            $parsed = strtotime($record->closeat);
            $record->closeat = $parsed !== false ? $parsed : 0;
        }
        if (!isset($record->createcalendar)) {
            $record->createcalendar = 1;
        }
        if (!isset($record->completionvote)) {
            $record->completionvote = 0;
        }
        if (!isset($record->timemodified)) {
            $record->timemodified = $now;
        }

        if (!property_exists($record, 'slots') && !isset($record->option_repeats) && !isset($record->timestart)) {
            $base = (int) (ceil($now / HOURSECS) * HOURSECS) + DAYSECS;
            $labels = ['Slot 1', 'Slot 2'];
            if (!empty($record->slotlabels) && is_string($record->slotlabels)) {
                $parsedlabels = preg_split('/\s*,\s*/', trim($record->slotlabels), -1, PREG_SPLIT_NO_EMPTY);
                if (!empty($parsedlabels)) {
                    $labels = $parsedlabels;
                }
            }
            $slots = [];
            foreach (array_values($labels) as $idx => $label) {
                $slotstart = $base + ($idx * DAYSECS);
                $slots[] = [
                    'timestart' => $slotstart,
                    'timeend' => $slotstart + HOURSECS,
                    'label' => $label,
                    'location' => '',
                    'maxvotes' => 0,
                    'groupid' => 0,
                ];
            }
            $record->slots = $slots;
        }

        return parent::create_instance($record, (array) $options);
    }

    /**
     * Create a candidate time slot option for an existing poll instance.
     *
     * @param int $pollid Parent praisonslotpoll ID.
     * @param array $record Optional overrides (timestart, timeend, label, location, maxvotes, groupid, sortorder, isarchived).
     * @return \stdClass Inserted praisonslotpoll_options record.
     */
    public function create_option(int $pollid, array $record = []): \stdClass {
        global $DB;

        $now = time();
        $existingcount = (int) $DB->count_records('praisonslotpoll_options', ['pollid' => $pollid]);
        $defaultstart = (int) (ceil($now / HOURSECS) * HOURSECS) + (($existingcount + 1) * DAYSECS);

        $timestart = isset($record['timestart']) ? (int) $record['timestart'] : $defaultstart;
        $timeend = isset($record['timeend']) ? (int) $record['timeend'] : ($timestart + HOURSECS);

        $label = array_key_exists('label', $record) ? $record['label'] : null;
        if (is_string($label)) {
            $label = trim($label);
            $label = ($label !== '') ? $label : null;
        }

        $location = array_key_exists('location', $record) ? $record['location'] : null;
        if (is_string($location)) {
            $location = trim($location);
            $location = ($location !== '') ? $location : null;
        }

        $option = (object) [
            'pollid' => $pollid,
            'timestart' => $timestart,
            'timeend' => $timeend,
            'label' => $label,
            'location' => $location,
            'maxvotes' => max(0, (int) ($record['maxvotes'] ?? 0)),
            'groupid' => max(0, (int) ($record['groupid'] ?? 0)),
            'sortorder' => isset($record['sortorder']) ? (int) $record['sortorder'] : $existingcount,
            'isarchived' => !empty($record['isarchived']) ? 1 : 0,
            'timecreated' => isset($record['timecreated']) ? (int) $record['timecreated'] : $now,
            'timemodified' => isset($record['timemodified']) ? (int) $record['timemodified'] : $now,
        ];

        $option->id = (int) $DB->insert_record('praisonslotpoll_options', $option);

        return $option;
    }

    /**
     * Create a direct vote record for testing.
     *
     * @param int $pollid Parent praisonslotpoll ID.
     * @param int $optionid Target option ID.
     * @param int $userid Voting user ID.
     * @param int $groupid Optional group ID (default 0).
     * @return \stdClass Inserted praisonslotpoll_votes record.
     */
    public function create_vote(int $pollid, int $optionid, int $userid, int $groupid = 0): \stdClass {
        global $DB;

        $now = time();
        $vote = (object) [
            'pollid' => $pollid,
            'optionid' => $optionid,
            'userid' => $userid,
            'groupid' => max(0, $groupid),
            'timecreated' => $now,
            'timemodified' => $now,
        ];

        $vote->id = (int) $DB->insert_record('praisonslotpoll_votes', $vote);

        return $vote;
    }
}
