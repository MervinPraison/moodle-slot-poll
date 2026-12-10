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
 * Download an RFC 5545 iCalendar (.ics) file for the confirmed slot.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\context\module as context_module;
use mod_praisonslotpoll\manager;

$id = required_param('id', PARAM_INT);

$cm = get_coursemodule_from_id('praisonslotpoll', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$instance = $DB->get_record('praisonslotpoll', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/praisonslotpoll:view', $context);

$manager = manager::create_from_coursemodule($cm, $course, $instance);
if (!$manager->is_confirmed()) {
    throw new \moodle_exception('pollnotconfirmed', 'mod_praisonslotpoll');
}
if (!$manager->can_user_see_confirmed_slot((int)$USER->id)) {
    throw new \moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
}

$ics = $manager->build_ical((int)$USER->id);
$basename = clean_filename($instance->name);
if ($basename === '') {
    $basename = 'slotpoll';
}
$filename = $basename . '.ics';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

echo $ics;
