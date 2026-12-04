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
 * Focus video: backup structure.
 *
 * @package    mod_focusvideo
 * @category   backup
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The activity, its files and (with user data) each user's progress.
 */
class backup_focusvideo_activity_structure_step extends backup_activity_structure_step {
    /**
     * Structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $focusvideo = new backup_nested_element('focusvideo', ['id'], [
            'name', 'intro', 'introformat', 'completionpercent', 'timecreated', 'timemodified']);
        $progresses = new backup_nested_element('progresses');
        $progress = new backup_nested_element('progress', ['id'], [
            'userid', 'duration', 'segments', 'watched', 'lastposition', 'timecreated', 'timemodified']);
        $focusvideo->add_child($progresses);
        $progresses->add_child($progress);

        $focusvideo->set_source_table('focusvideo', ['id' => backup::VAR_ACTIVITYID]);
        if ($userinfo) {
            $progress->set_source_table('focusvideo_progress', ['focusvideo' => backup::VAR_PARENTID]);
        }
        $progress->annotate_ids('user', 'userid');

        $focusvideo->annotate_files('mod_focusvideo', 'intro', null);
        foreach (['video', 'captions', 'transcription'] as $area) {
            $focusvideo->annotate_files('mod_focusvideo', $area, null);
        }
        return $this->prepare_activity_structure($focusvideo);
    }
}
