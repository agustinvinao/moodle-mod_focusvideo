<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Focus video: settings form.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/focusvideo/lib.php');

/**
 * Settings form.
 */
class mod_focusvideo_mod_form extends moodleform_mod {
    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 1333), 'maxlength', 1333, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'mediahdr', get_string('media', 'focusvideo'));
        foreach (FOCUSVIDEO_FILEAREAS as $area) {
            $mform->addElement('filemanager', $area, get_string('file' . $area, 'focusvideo'), null,
                focusvideo_filemanager_options($area));
            $mform->addHelpButton($area, 'file' . $area, 'focusvideo');
        }
        $mform->addRule('video', null, 'required', null, 'client');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Loads the file areas into draft areas and the completion rule into its checkbox.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues) {
        foreach (FOCUSVIDEO_FILEAREAS as $area) {
            $draftid = file_get_submitted_draft_itemid($area);
            file_prepare_draft_area($draftid, $this->context->id ?? null, 'mod_focusvideo', $area, 0,
                focusvideo_filemanager_options($area));
            $defaultvalues[$area] = $draftid;
        }
        $suffix = $this->get_suffix();
        $percent = (int)($defaultvalues['completionpercent'] ?? 0);
        $defaultvalues['completionpercentenabled' . $suffix] = $percent > 0 ? 1 : 0;
        $defaultvalues['completionpercent' . $suffix] = $percent > 0 ? $percent : 100;
    }

    /**
     * Completion rule: percent watched.
     *
     * @return array
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $enabled = 'completionpercentenabled' . $suffix;
        $percent = 'completionpercent' . $suffix;
        $group = [
            $mform->createElement('checkbox', $enabled, '', get_string('completionpercent', 'focusvideo')),
            $mform->createElement('text', $percent, get_string('completionpercent', 'focusvideo'), ['size' => 3]),
        ];
        $groupname = 'completionpercentgroup' . $suffix;
        $mform->addGroup($group, $groupname, '', [' '], false);
        $mform->setType($percent, PARAM_INT);
        $mform->setDefault($percent, 100);
        $mform->hideIf($percent, $enabled, 'notchecked');
        return [$groupname];
    }

    /**
     * Whether the custom rule is on.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionpercentenabled' . $suffix]) && (int)($data['completionpercent' . $suffix] ?? 0) > 0;
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $suffix = $this->get_suffix();
        if (!empty($data['completionpercentenabled' . $suffix])) {
            $percent = (int)($data['completionpercent' . $suffix] ?? 0);
            if ($percent < 1 || $percent > 100) {
                $errors['completionpercentgroup' . $suffix] = get_string('completionpercentrange', 'focusvideo');
            }
        }
        return $errors;
    }
}
