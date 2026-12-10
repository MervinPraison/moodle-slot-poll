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

namespace mod_praisonslotpoll\event;

use core\url;

/**
 * The mod_praisonslotpoll vote submitted event.
 *
 * @property-read array $other {
 *      Extra information about the event.
 *
 *      - int[] optionids: Selected slot option IDs.
 *      - int groupid: Active group ID when voting.
 * }
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vote_submitted extends \core\event\base {
    /**
     * Init method.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'praisonslotpoll';
    }

    /**
     * Return localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventvotesubmitted', 'mod_praisonslotpoll');
    }

    /**
     * Returns description of what happened.
     *
     * @return string
     */
    public function get_description(): string {
        $optionids = implode(', ', $this->other['optionids'] ?? []);
        return "The user with id '{$this->userid}' submitted votes for slot option(s) [{$optionids}] "
            . "in the slot poll activity with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * Get URL related to the action.
     *
     * @return url
     */
    public function get_url(): url {
        return new url('/mod/praisonslotpoll/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Custom validation.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->other['optionids']) || !is_array($this->other['optionids'])) {
            throw new \coding_exception('The \'optionids\' value must be set in other as an array.');
        }
    }

    /**
     * Return objectid mapping for backup/restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'praisonslotpoll', 'restore' => 'praisonslotpoll'];
    }

    /**
     * Return other field mapping for backup/restore.
     *
     * @return array
     */
    public static function get_other_mapping(): array {
        return [
            'optionids' => self::NOT_MAPPED,
            'groupid' => ['db' => 'groups', 'restore' => 'group'],
        ];
    }
}
