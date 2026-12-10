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
 * Download PraisonAI Slot Poll responses using Moodle's dataformat API.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\context\module as context_module;
use core\dataformat;
use mod_praisonslotpoll\manager;

$id = required_param('id', PARAM_INT);
$dataformat = optional_param('dataformat', 'csv', PARAM_ALPHA);
$requestedgroup = optional_param('group', 0, PARAM_INT);

$cm = get_coursemodule_from_id('praisonslotpoll', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$instance = $DB->get_record('praisonslotpoll', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/praisonslotpoll:export', $context);
require_sesskey();

$plugins = \core_plugin_manager::instance()->get_plugins_of_type('dataformat');
if (!isset($plugins[$dataformat]) || !$plugins[$dataformat]->is_enabled()) {
    throw new \moodle_exception('invaliddataformat', 'mod_praisonslotpoll');
}

$manager = manager::create_from_coursemodule($cm, $course, $instance);
$groupid = $manager->get_effective_group_id((int)$USER->id, $requestedgroup);

$options = $manager->get_options(false, $groupid);
$columns = $manager->get_export_columns($options);
$rows = $manager->get_export_rows($groupid, $options);

$filename = clean_filename($instance->name . '_responses');
if ($filename === '') {
    $filename = 'praisonslotpoll_responses';
}

dataformat::download_data($filename, $dataformat, $columns, $rows);
