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
 * Focus video: backup task.
 *
 * @package    mod_focusvideo
 * @category   backup
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/focusvideo/backup/moodle2/backup_focusvideo_stepslib.php');

/**
 * Backup task.
 */
class backup_focusvideo_activity_task extends backup_activity_task {
    /**
     * No settings.
     */
    protected function define_my_settings() {
    }

    /**
     * Steps.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_focusvideo_activity_structure_step('focusvideo_structure', 'focusvideo.xml'));
    }

    /**
     * Encodes links to the activity.
     *
     * @param string $content
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace("/({$base}\/mod\/focusvideo\/index.php\?id=)([0-9]+)/", '$@FOCUSVIDEOINDEX*$2@$', $content);
        return preg_replace("/({$base}\/mod\/focusvideo\/view.php\?id=)([0-9]+)/", '$@FOCUSVIDEOVIEWBYID*$2@$', $content);
    }
}
