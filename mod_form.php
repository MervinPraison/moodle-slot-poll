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
 * Activity instance settings form for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Module instance settings form class.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_praisonslotpoll_mod_form extends moodleform_mod {
    /**
     * Defines forms elements.
     *
     * @return void
     */
    public function definition(): void {
        global $CFG, $DB;

        $mform = $this->_form;

        // General section.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('pollname', 'mod_praisonslotpoll'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        // Poll settings section.
        $mform->addElement('header', 'pollsettingshdr', get_string('pollsettings', 'mod_praisonslotpoll'));

        $mform->addElement('advcheckbox', 'allowmultiple', get_string('allowmultiple', 'mod_praisonslotpoll'));
        $mform->addHelpButton('allowmultiple', 'allowmultiple', 'mod_praisonslotpoll');
        $mform->setDefault('allowmultiple', 1);

        $mform->addElement('advcheckbox', 'allowretract', get_string('allowretract', 'mod_praisonslotpoll'));
        $mform->addHelpButton('allowretract', 'allowretract', 'mod_praisonslotpoll');
        $mform->setDefault('allowretract', 1);

        $mform->addElement(
            'text',
            'maxvotesperoption',
            get_string('maxvotesperoption', 'mod_praisonslotpoll'),
            ['size' => '8']
        );
        $mform->setType('maxvotesperoption', PARAM_INT);
        $mform->setDefault('maxvotesperoption', 0);
        $mform->addRule('maxvotesperoption', null, 'numeric', null, 'client');
        $mform->addHelpButton('maxvotesperoption', 'maxvotesperoption', 'mod_praisonslotpoll');

        $showresultsoptions = [
            \mod_praisonslotpoll\manager::SHOW_RESULTS_NEVER => get_string('showresults:never', 'mod_praisonslotpoll'),
            \mod_praisonslotpoll\manager::SHOW_RESULTS_AFTER_VOTE => get_string('showresults:aftervote', 'mod_praisonslotpoll'),
            \mod_praisonslotpoll\manager::SHOW_RESULTS_AFTER_CLOSE => get_string('showresults:afterclose', 'mod_praisonslotpoll'),
            \mod_praisonslotpoll\manager::SHOW_RESULTS_ALWAYS => get_string('showresults:always', 'mod_praisonslotpoll'),
        ];
        $mform->addElement('select', 'showresults', get_string('showresults', 'mod_praisonslotpoll'), $showresultsoptions);
        $mform->setDefault('showresults', \mod_praisonslotpoll\manager::SHOW_RESULTS_AFTER_VOTE);
        $mform->addHelpButton('showresults', 'showresults', 'mod_praisonslotpoll');

        $mform->addElement('advcheckbox', 'publishnames', get_string('publishnames', 'mod_praisonslotpoll'));
        $mform->setDefault('publishnames', 0);
        $mform->addHelpButton('publishnames', 'publishnames', 'mod_praisonslotpoll');
        $mform->hideIf('publishnames', 'showresults', 'eq', \mod_praisonslotpoll\manager::SHOW_RESULTS_NEVER);

        $mform->addElement(
            'date_time_selector',
            'closeat',
            get_string('closeat', 'mod_praisonslotpoll'),
            ['optional' => true]
        );
        $mform->addHelpButton('closeat', 'closeat', 'mod_praisonslotpoll');

        $mform->addElement('advcheckbox', 'createcalendar', get_string('createcalendar', 'mod_praisonslotpoll'));
        $mform->setDefault('createcalendar', 1);
        $mform->addHelpButton('createcalendar', 'createcalendar', 'mod_praisonslotpoll');

        // Time slots repeating section.
        $mform->addElement('header', 'slotshdr', get_string('timeslots', 'mod_praisonslotpoll'));
        $mform->setExpanded('slotshdr', true);

        $defaultstart = (int) (ceil(time() / HOURSECS) * HOURSECS) + DAYSECS;
        $defaultend = $defaultstart + HOURSECS;

        $repeatarray = [];
        $repeatarray[] = $mform->createElement('hidden', 'optionid', 0);
        $repeatarray[] = $mform->createElement('hidden', 'optiongroupid', 0);
        $repeatarray[] = $mform->createElement(
            'advcheckbox',
            'optionenabled',
            get_string('slotno', 'mod_praisonslotpoll'),
            get_string('includeslot', 'mod_praisonslotpoll')
        );
        $repeatarray[] = $mform->createElement(
            'date_time_selector',
            'timestart',
            get_string('slotstart', 'mod_praisonslotpoll')
        );
        $repeatarray[] = $mform->createElement(
            'date_time_selector',
            'timeend',
            get_string('slotend', 'mod_praisonslotpoll')
        );
        $repeatarray[] = $mform->createElement(
            'text',
            'optionlabel',
            get_string('slotlabel', 'mod_praisonslotpoll'),
            ['size' => '48']
        );
        $repeatarray[] = $mform->createElement(
            'text',
            'optionlocation',
            get_string('slotlocation', 'mod_praisonslotpoll'),
            ['size' => '48']
        );
        $repeatarray[] = $mform->createElement(
            'text',
            'optionmaxvotes',
            get_string('slotmaxvotes', 'mod_praisonslotpoll'),
            ['size' => '8']
        );

        if (!empty($this->_instance)) {
            $repeatarray[] = $mform->createElement(
                'advcheckbox',
                'optiondelete',
                '',
                get_string('removeslot', 'mod_praisonslotpoll')
            );
        }

        if (!empty($this->_instance)) {
            $existingcount = (int) $DB->count_records('praisonslotpoll_options', [
                'pollid' => $this->_instance,
                'isarchived' => 0,
            ]);
            $repeatno = max(3, $existingcount);
        } else {
            $repeatno = 3;
        }

        $repeateloptions = [];
        $repeateloptions['optionid']['type'] = PARAM_INT;
        $repeateloptions['optionid']['default'] = 0;

        $repeateloptions['optiongroupid']['type'] = PARAM_INT;
        $repeateloptions['optiongroupid']['default'] = 0;

        $repeateloptions['optionenabled']['default'] = 0;

        $repeateloptions['timestart']['default'] = $defaultstart;
        $repeateloptions['timestart']['hideif'] = ['optionenabled', 'notchecked'];

        $repeateloptions['timeend']['default'] = $defaultend;
        $repeateloptions['timeend']['hideif'] = ['optionenabled', 'notchecked'];

        $repeateloptions['optionlabel']['type'] = PARAM_TEXT;
        $repeateloptions['optionlabel']['hideif'] = ['optionenabled', 'notchecked'];

        $repeateloptions['optionlocation']['type'] = PARAM_TEXT;
        $repeateloptions['optionlocation']['hideif'] = ['optionenabled', 'notchecked'];

        $repeateloptions['optionmaxvotes']['type'] = PARAM_INT;
        $repeateloptions['optionmaxvotes']['default'] = 0;
        $repeateloptions['optionmaxvotes']['rule'] = 'numeric';
        $repeateloptions['optionmaxvotes']['hideif'] = ['optionenabled', 'notchecked'];

        if (!empty($this->_instance)) {
            $repeateloptions['optiondelete']['default'] = 0;
            $repeateloptions['optiondelete']['hideif'] = ['optionid', 'eq', 0];
        }

        $this->repeat_elements(
            $repeatarray,
            $repeatno,
            $repeateloptions,
            'option_repeats',
            'option_add_fields',
            2,
            get_string('addmoreslots', 'mod_praisonslotpoll'),
            true
        );

        // Standard course module elements and submit buttons.
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Freeze start/end timestamps on existing slots that already have votes or are confirmed.
     *
     * @return void
     */
    public function definition_after_data(): void {
        global $DB;

        parent::definition_after_data();

        if (empty($this->_instance)) {
            return;
        }

        $mform = $this->_form;
        $pollid = (int) $this->_instance;

        $confirmedid = (int) $DB->get_field('praisonslotpoll', 'confirmedoptionid', ['id' => $pollid]);
        $votecounts = $DB->get_records_sql_menu(
            'SELECT v.optionid, COUNT(DISTINCT v.userid) AS cnt
               FROM {praisonslotpoll_votes} v
               JOIN {user} u ON u.id = v.userid AND u.deleted = 0
              WHERE v.pollid = :pollid
           GROUP BY v.optionid',
            ['pollid' => $pollid]
        );

        $index = 0;
        while ($mform->elementExists("optionid[{$index}]")) {
            $optid = (int) $mform->getElementValue("optionid[{$index}]");
            if ($optid > 0 && (!empty($votecounts[$optid]) || $optid === $confirmedid)) {
                if ($mform->elementExists("timestart[{$index}]")) {
                    $mform->freeze("timestart[{$index}]");
                }
                if ($mform->elementExists("timeend[{$index}]")) {
                    $mform->freeze("timeend[{$index}]");
                }
            }
            if ($optid > 0 && $optid === $confirmedid) {
                if ($mform->elementExists("optionenabled[{$index}]")) {
                    $mform->freeze("optionenabled[{$index}]");
                }
                if ($mform->elementExists("optiondelete[{$index}]")) {
                    $mform->freeze("optiondelete[{$index}]");
                }
            }
            $index++;
        }
    }

    /**
     * Prepare default form values for creating or editing a poll.
     *
     * @param array $defaultvalues Form default values passed by reference.
     * @return void
     */
    public function data_preprocessing(&$defaultvalues): void {
        global $DB;

        if (empty($this->_instance)) {
            $base = (int) (ceil(time() / HOURSECS) * HOURSECS) + DAYSECS;
            for ($i = 0; $i < 3; $i++) {
                $slotstart = $base + ($i * DAYSECS);
                if (!isset($defaultvalues["optionenabled[{$i}]"])) {
                    $defaultvalues["optionenabled[{$i}]"] = 1;
                }
                if (!isset($defaultvalues["timestart[{$i}]"])) {
                    $defaultvalues["timestart[{$i}]"] = $slotstart;
                }
                if (!isset($defaultvalues["timeend[{$i}]"])) {
                    $defaultvalues["timeend[{$i}]"] = $slotstart + HOURSECS;
                }
                if (!isset($defaultvalues["optionmaxvotes[{$i}]"])) {
                    $defaultvalues["optionmaxvotes[{$i}]"] = 0;
                }
                if (!isset($defaultvalues["optiongroupid[{$i}]"])) {
                    $defaultvalues["optiongroupid[{$i}]"] = 0;
                }
            }
            return;
        }

        $options = $DB->get_records(
            'praisonslotpoll_options',
            ['pollid' => $this->_instance, 'isarchived' => 0],
            'sortorder ASC, timestart ASC, id ASC'
        );

        $index = 0;
        foreach ($options as $option) {
            $defaultvalues["optionid[{$index}]"] = (int) $option->id;
            $defaultvalues["optiongroupid[{$index}]"] = (int) $option->groupid;
            $defaultvalues["optionenabled[{$index}]"] = 1;
            $defaultvalues["timestart[{$index}]"] = (int) $option->timestart;
            $defaultvalues["timeend[{$index}]"] = (int) $option->timeend;
            $defaultvalues["optionlabel[{$index}]"] = (string) ($option->label ?? '');
            $defaultvalues["optionlocation[{$index}]"] = (string) ($option->location ?? '');
            $defaultvalues["optionmaxvotes[{$index}]"] = (int) $option->maxvotes;
            $defaultvalues["optiondelete[{$index}]"] = 0;
            $index++;
        }
    }

    /**
     * Normalize unchecked completion checkboxes after form submission.
     *
     * @param stdClass $data Form submission data.
     * @return void
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);

        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            if (empty($data->{'completionvote' . $suffix})) {
                $data->{'completionvote' . $suffix} = 0;
            }
        }
    }

    /**
     * Validate poll configuration and candidate time slots.
     *
     * @param array $data Submitted form values.
     * @param array $files Uploaded files.
     * @return array Validation errors keyed by element name.
     */
    public function validation($data, $files): array {
        global $DB;

        $errors = parent::validation($data, $files);

        $globalmax = isset($data['maxvotesperoption']) ? (int) $data['maxvotesperoption'] : 0;
        if ($globalmax < 0) {
            $errors['maxvotesperoption'] = get_string('error:negativemaxvotes', 'mod_praisonslotpoll');
        }

        $confirmedid = 0;
        $votecounts = [];
        if (!empty($this->_instance)) {
            $pollid = (int) $this->_instance;
            $confirmedid = (int) $DB->get_field('praisonslotpoll', 'confirmedoptionid', ['id' => $pollid]);
            $votecounts = $DB->get_records_sql_menu(
                'SELECT v.optionid, COUNT(DISTINCT v.userid) AS cnt
                   FROM {praisonslotpoll_votes} v
                   JOIN {user} u ON u.id = v.userid AND u.deleted = 0
                  WHERE v.pollid = :pollid
               GROUP BY v.optionid',
                ['pollid' => $pollid]
            );
        }

        $repeatcount = (int) ($data['option_repeats'] ?? 0);
        $activecount = 0;
        $confirmedactive = false;

        for ($i = 0; $i < $repeatcount; $i++) {
            $optid = isset($data['optionid'][$i]) ? (int) $data['optionid'][$i] : 0;
            $enabled = !empty($data['optionenabled'][$i]);
            $deleted = !empty($data['optiondelete'][$i]);

            if ($confirmedid > 0 && $optid === $confirmedid && (!$enabled || $deleted)) {
                $errfield = $deleted ? "optiondelete[{$i}]" : "optionenabled[{$i}]";
                $errors[$errfield] = get_string('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
                continue;
            }

            if (!$enabled || $deleted) {
                continue;
            }

            $activecount++;
            if ($confirmedid > 0 && $optid === $confirmedid) {
                $confirmedactive = true;
            }

            $timestart = isset($data['timestart'][$i]) ? (int) $data['timestart'][$i] : 0;
            $timeend = isset($data['timeend'][$i]) ? (int) $data['timeend'][$i] : 0;
            if ($timestart <= 0) {
                $errors["timestart[{$i}]"] = get_string('error:invalidtimestart', 'mod_praisonslotpoll');
            } else if ($timeend <= $timestart) {
                $errors["timeend[{$i}]"] = get_string('error:timeendbeforestart', 'mod_praisonslotpoll');
            }

            $label = isset($data['optionlabel'][$i]) ? trim((string) $data['optionlabel'][$i]) : '';
            if (\core_text::strlen($label) > 255) {
                $errors["optionlabel[{$i}]"] = get_string('error:fieldtoolong', 'mod_praisonslotpoll', 255);
            }

            $location = isset($data['optionlocation'][$i]) ? trim((string) $data['optionlocation'][$i]) : '';
            if (\core_text::strlen($location) > 255) {
                $errors["optionlocation[{$i}]"] = get_string('error:fieldtoolong', 'mod_praisonslotpoll', 255);
            }

            $slotmax = isset($data['optionmaxvotes'][$i]) ? (int) $data['optionmaxvotes'][$i] : 0;
            if ($slotmax < 0) {
                $errors["optionmaxvotes[{$i}]"] = get_string('error:negativemaxvotes', 'mod_praisonslotpoll');
            } else if ($optid > 0 && !empty($votecounts[$optid])) {
                $existingcount = (int) $votecounts[$optid];
                $effectivemax = $slotmax > 0 ? $slotmax : max(0, $globalmax);
                if ($effectivemax > 0 && $effectivemax < $existingcount) {
                    $targetfield = $slotmax > 0 ? "optionmaxvotes[{$i}]" : 'maxvotesperoption';
                    $errors[$targetfield] = get_string(
                        'error:maxvotesbelowcurrent',
                        'mod_praisonslotpoll',
                        $existingcount
                    );
                }
            }
        }

        if ($confirmedid > 0 && !$confirmedactive && empty($errors)) {
            $errors['optionenabled[0]'] = get_string('error:cannotdeleteconfirmedslot', 'mod_praisonslotpoll');
        }

        if ($activecount < 1) {
            $errors['optionenabled[0]'] = get_string('error:atleastoneslot', 'mod_praisonslotpoll');
        }

        return $errors;
    }

    /**
     * Add custom completion rules to the activity form.
     *
     * @return array Names of added completion rule form elements.
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;

        $suffix = $this->get_suffix();
        $elname = 'completionvote' . $suffix;
        $mform->addElement('checkbox', $elname, '', get_string('completionvote', 'mod_praisonslotpoll'));

        return [$elname];
    }

    /**
     * Determine whether any custom completion rule is enabled in submitted data.
     *
     * @param array $data Submitted form data.
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        return !empty($data['completionvote' . $suffix]);
    }
}
