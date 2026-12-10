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
 * Defines backup_praisonslotpoll_activity_task class.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/praisonslotpoll/backup/moodle2/backup_praisonslotpoll_stepslib.php');

/**
 * Provides the steps to perform one complete backup of a PraisonAI Slot Poll instance.
 *
 * @package    mod_praisonslotpoll
 * @category   backup
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_praisonslotpoll_activity_task extends backup_activity_task {
    /**
     * No specific settings for this activity.
     */
    protected function define_my_settings() {
    }

    /**
     * Defines a backup step to store the instance data in the praisonslotpoll.xml file.
     */
    protected function define_my_steps() {
        $this->add_step(
            new backup_praisonslotpoll_activity_structure_step('praisonslotpoll_structure', 'praisonslotpoll.xml')
        );
    }

    /**
     * Encodes URLs to the index.php and view.php scripts.
     *
     * @param string $content Some HTML text that eventually contains URLs to the activity instance scripts.
     * @return string The content with the URLs encoded.
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');

        // Link to the list of slot polls.
        $search = '/(' . $base . '\/mod\/praisonslotpoll\/index.php\?id\=)([0-9]+)/';
        $content = preg_replace($search, '$@PRAISONSLOTPOLLINDEX*$2@$', $content);

        // Link to slot poll view by module ID.
        $search = '/(' . $base . '\/mod\/praisonslotpoll\/view.php\?id\=)([0-9]+)/';
        $content = preg_replace($search, '$@PRAISONSLOTPOLLVIEWBYID*$2@$', $content);

        return $content;
    }
}
