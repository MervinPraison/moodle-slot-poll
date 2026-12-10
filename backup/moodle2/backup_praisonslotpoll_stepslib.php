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
 * Defines backup_praisonslotpoll_activity_structure_step class.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Define the complete praisonslotpoll structure for backup, with file and ID annotations.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_praisonslotpoll_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the structure for the praisonslotpoll activity backup.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $poll = new backup_nested_element('praisonslotpoll', ['id'], [
            'name',
            'intro',
            'introformat',
            'allowmultiple',
            'allowretract',
            'maxvotesperoption',
            'showresults',
            'publishnames',
            'closeat',
            'confirmedoptionid',
            'confirmedby',
            'timeconfirmed',
            'confirmnote',
            'calendareventid',
            'createcalendar',
            'completionvote',
            'timecreated',
            'timemodified',
        ]);

        $options = new backup_nested_element('options');
        $option = new backup_nested_element('option', ['id'], [
            'timestart',
            'timeend',
            'label',
            'location',
            'maxvotes',
            'groupid',
            'sortorder',
            'isarchived',
            'timecreated',
            'timemodified',
        ]);

        $votes = new backup_nested_element('votes');
        $vote = new backup_nested_element('vote', ['id'], [
            'optionid',
            'userid',
            'groupid',
            'timecreated',
            'timemodified',
        ]);

        $notifs = new backup_nested_element('notifs');
        $notif = new backup_nested_element('notif', ['id'], [
            'optionid',
            'userid',
            'groupid',
            'eventtype',
            'confirmseq',
            'sentby',
            'timesent',
        ]);

        // Build the tree.
        $poll->add_child($options);
        $options->add_child($option);

        $poll->add_child($votes);
        $votes->add_child($vote);

        $poll->add_child($notifs);
        $notifs->add_child($notif);

        // Define sources.
        $poll->set_source_table('praisonslotpoll', ['id' => backup::VAR_ACTIVITYID]);
        $option->set_source_table(
            'praisonslotpoll_options',
            ['pollid' => backup::VAR_PARENTID],
            'sortorder ASC, id ASC'
        );

        if ($userinfo) {
            $vote->set_source_table('praisonslotpoll_votes', ['pollid' => backup::VAR_PARENTID]);
            $notif->set_source_table('praisonslotpoll_notifs', ['pollid' => backup::VAR_PARENTID]);
        }

        // Define ID annotations.
        if ($userinfo) {
            $poll->annotate_ids('user', 'confirmedby');
        }
        $option->annotate_ids('group', 'groupid');
        $vote->annotate_ids('user', 'userid');
        $vote->annotate_ids('group', 'groupid');
        $notif->annotate_ids('user', 'userid');
        $notif->annotate_ids('user', 'sentby');
        $notif->annotate_ids('group', 'groupid');

        // Define file annotations.
        $poll->annotate_files('mod_praisonslotpoll', 'intro', null);

        return $this->prepare_activity_structure($poll);
    }
}
