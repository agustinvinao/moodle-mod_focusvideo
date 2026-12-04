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
 * Focus video: restore structure.
 *
 * @package    mod_focusvideo
 * @category   backup
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the activity, its files and (with user data) progress.
 */
class restore_focusvideo_activity_structure_step extends restore_activity_structure_step {
    /**
     * Paths.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [new restore_path_element('focusvideo', '/activity/focusvideo')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('focusvideo_progress', '/activity/focusvideo/progresses/progress');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * The activity record.
     *
     * @param array $data
     */
    protected function process_focusvideo($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('focusvideo', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * A progress record.
     *
     * @param array $data
     */
    protected function process_focusvideo_progress($data) {
        global $DB;
        $data = (object)$data;
        $data->focusvideo = $this->get_new_parentid('focusvideo');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->userid) {
            $DB->insert_record('focusvideo_progress', $data);
        }
    }

    /**
     * Files.
     */
    protected function after_execute() {
        foreach (['intro', 'video', 'captions', 'transcription'] as $area) {
            $this->add_related_files('mod_focusvideo', $area, null);
        }
    }
}
