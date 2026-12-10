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

use core\activity_dates;

/**
 * Class for fetching important dates in mod_praisonslotpoll for a given module instance and user.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends activity_dates {
    /**
     * Returns a list of important dates in mod_praisonslotpoll.
     *
     * @return array
     */
    protected function get_dates(): array {
        $closeat = (int) ($this->cm->customdata['closeat'] ?? 0);
        $confirmedoptionid = (int) ($this->cm->customdata['confirmedoptionid'] ?? 0);
        $now = time();
        $dates = [];

        if ($closeat > 0) {
            $closelabelid = $closeat > $now ? 'activitydate:closes' : 'activitydate:closed';
            $dates[] = [
                'dataid' => 'closeat',
                'label' => get_string($closelabelid, 'course'),
                'timestamp' => $closeat,
            ];
        }

        if ($confirmedoptionid > 0) {
            $manager = manager::create_from_coursemodule($this->cm);
            if ($manager->can_user_see_confirmed_slot((int) $this->userid)) {
                $option = $manager->get_option($confirmedoptionid);
                if ($option !== null && (int) $option->timestart > 0) {
                    $dates[] = [
                        'dataid' => 'confirmedslot',
                        'label' => get_string('activitydate:confirmedslot', 'mod_praisonslotpoll'),
                        'timestamp' => (int) $option->timestart,
                    ];
                }
            }
        }

        return $dates;
    }
}
