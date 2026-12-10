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
 * Defines restore_praisonslotpoll_activity_structure_step class.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure step to restore one praisonslotpoll activity.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_praisonslotpoll_activity_structure_step extends restore_activity_structure_step {
    /** @var int Original confirmed option ID to remap after options are restored. */
    private int $oldconfirmedoptionid = 0;

    /** @var int Newly inserted poll record ID. */
    private int $newpollid = 0;

    /**
     * Define the restore paths.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('praisonslotpoll', '/activity/praisonslotpoll');
        $paths[] = new restore_path_element('praisonslotpoll_option', '/activity/praisonslotpoll/options/option');
        if ($userinfo) {
            $paths[] = new restore_path_element('praisonslotpoll_vote', '/activity/praisonslotpoll/votes/vote');
            $paths[] = new restore_path_element('praisonslotpoll_notif', '/activity/praisonslotpoll/notifs/notif');
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process the praisonslotpoll activity element.
     *
     * @param array $data The backed-up data.
     */
    protected function process_praisonslotpoll($data) {
        global $DB;

        $data = (object)$data;
        $data->course = $this->get_courseid();
        $userinfo = (bool)$this->get_setting_value('userinfo');

        if (!empty($data->closeat)) {
            $data->closeat = $this->apply_date_offset($data->closeat);
        }

        $data->calendareventid = 0;

        if (!$userinfo) {
            $this->oldconfirmedoptionid = 0;
            $data->confirmedoptionid = 0;
            $data->confirmedby = 0;
            $data->timeconfirmed = 0;
            $data->confirmnote = null;
        } else {
            if (!empty($data->timeconfirmed)) {
                $data->timeconfirmed = $this->apply_date_offset($data->timeconfirmed);
            }
            $this->oldconfirmedoptionid = !empty($data->confirmedoptionid) ? (int)$data->confirmedoptionid : 0;
            $data->confirmedoptionid = 0;

            if (!empty($data->confirmedby)) {
                $mappeduser = $this->get_mappingid('user', $data->confirmedby);
                $data->confirmedby = $mappeduser ? (int)$mappeduser : 0;
            } else {
                $data->confirmedby = 0;
            }
        }

        $newitemid = $DB->insert_record('praisonslotpoll', $data);
        $this->newpollid = (int)$newitemid;
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process a candidate time slot option element.
     *
     * @param array $data The backed-up option data.
     */
    protected function process_praisonslotpoll_option($data) {
        global $DB;

        $data = (object)$data;
        $userinfo = (bool)$this->get_setting_value('userinfo');
        if (!$userinfo && !empty($data->isarchived)) {
            return;
        }

        $oldid = $data->id;

        $data->pollid = $this->get_new_parentid('praisonslotpoll');
        $data->timestart = $this->apply_date_offset($data->timestart);
        $data->timeend = $this->apply_date_offset($data->timeend);

        if (!empty($data->groupid)) {
            $mappedgroup = $this->get_mappingid('group', $data->groupid);
            $data->groupid = $mappedgroup ? (int)$mappedgroup : 0;
        } else {
            $data->groupid = 0;
        }

        $newitemid = $DB->insert_record('praisonslotpoll_options', $data);
        $this->set_mapping('praisonslotpoll_option', $oldid, $newitemid);
    }

    /**
     * Process a user vote element.
     *
     * @param array $data The backed-up vote data.
     */
    protected function process_praisonslotpoll_vote($data) {
        global $DB;

        $data = (object)$data;

        $optionid = $this->get_mappingid('praisonslotpoll_option', $data->optionid);
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$optionid || !$userid) {
            return;
        }

        $data->pollid = $this->get_new_parentid('praisonslotpoll');
        $data->optionid = (int)$optionid;
        $data->userid = (int)$userid;

        if (!empty($data->groupid)) {
            $mappedgroup = $this->get_mappingid('group', $data->groupid);
            $data->groupid = $mappedgroup ? (int)$mappedgroup : 0;
        } else {
            $data->groupid = 0;
        }

        $DB->insert_record('praisonslotpoll_votes', $data);
    }

    /**
     * Process a notification log element.
     *
     * @param array $data The backed-up notification data.
     */
    protected function process_praisonslotpoll_notif($data) {
        global $DB;

        $data = (object)$data;

        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }

        $data->pollid = $this->get_new_parentid('praisonslotpoll');
        $data->userid = (int)$userid;

        if (!empty($data->optionid)) {
            $mappedoption = $this->get_mappingid('praisonslotpoll_option', $data->optionid);
            $data->optionid = $mappedoption ? (int)$mappedoption : 0;
        } else {
            $data->optionid = 0;
        }

        if (!empty($data->sentby)) {
            $mappedsentby = $this->get_mappingid('user', $data->sentby);
            $data->sentby = $mappedsentby ? (int)$mappedsentby : 0;
        } else {
            $data->sentby = 0;
        }

        if (!empty($data->groupid)) {
            $mappedgroup = $this->get_mappingid('group', $data->groupid);
            $data->groupid = $mappedgroup ? (int)$mappedgroup : 0;
        } else {
            $data->groupid = 0;
        }

        $DB->insert_record('praisonslotpoll_notifs', $data);
    }

    /**
     * Remap confirmedoptionid and restore intro files once all elements have been processed.
     */
    protected function after_execute() {
        global $DB;

        if ($this->newpollid > 0 && $this->oldconfirmedoptionid > 0) {
            $mappedoptionid = $this->get_mappingid('praisonslotpoll_option', $this->oldconfirmedoptionid);
            if ($mappedoptionid) {
                $DB->set_field(
                    'praisonslotpoll',
                    'confirmedoptionid',
                    (int)$mappedoptionid,
                    ['id' => $this->newpollid]
                );
            }
        }

        $this->add_related_files('mod_praisonslotpoll', 'intro', null);
    }
}
