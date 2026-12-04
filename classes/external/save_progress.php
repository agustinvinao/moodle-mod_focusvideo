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

namespace mod_focusvideo\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_focusvideo\progress;

/**
 * Saves the segments of a video watched since the previous save, and updates completion.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_progress extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'duration' => new external_value(PARAM_FLOAT, 'Video duration in seconds'),
            'position' => new external_value(PARAM_FLOAT, 'Current playhead in seconds'),
            'segments' => new external_multiple_structure(new external_single_structure([
                'start' => new external_value(PARAM_FLOAT, 'Segment start in seconds'),
                'end' => new external_value(PARAM_FLOAT, 'Segment end in seconds'),
            ]), 'Segments played since the previous save', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Saves progress.
     *
     * @param int $cmid
     * @param float $duration
     * @param float $position
     * @param array $segments
     * @return array
     */
    public static function execute(int $cmid, float $duration, float $position, array $segments = []): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(),
            ['cmid' => $cmid, 'duration' => $duration, 'position' => $position, 'segments' => $segments]);
        $cm = get_coursemodule_from_id('focusvideo', $params['cmid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/focusvideo:view', $context);

        $pairs = array_map(fn($s) => [$s['start'], $s['end']], $params['segments']);
        $result = progress::record((int)$cm->instance, (int)$USER->id, $params['duration'], $pairs, $params['position'],
            time());

        $focusvideo = $DB->get_record('focusvideo', ['id' => $cm->instance], 'id, completionpercent', MUST_EXIST);
        $course = get_course($cm->course);
        $completion = new \completion_info($course);
        if ($focusvideo->completionpercent > 0 && $completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $USER->id);
        }
        $result['completed'] = $focusvideo->completionpercent > 0 && $result['percent'] >= $focusvideo->completionpercent;
        return $result;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'accepted' => new external_value(PARAM_BOOL, 'False if the segments did not fit in the elapsed time'),
            'watched' => new external_value(PARAM_INT, 'Seconds watched in total'),
            'percent' => new external_value(PARAM_INT, 'Percent watched'),
            'duration' => new external_value(PARAM_INT, 'Video duration in seconds'),
            'completed' => new external_value(PARAM_BOOL, 'Whether the completion percent is reached'),
        ]);
    }
}
