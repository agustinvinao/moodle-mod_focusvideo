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
 * Focus video: the player page.
 *
 * Query parameters: id (course module), t (optional, seconds: start there instead of resuming).
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$start = optional_param('t', -1, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'focusvideo');
$focusvideo = $DB->get_record('focusvideo', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/focusvideo:view', $context);

focusvideo_view($focusvideo, $course, $cm, $context);
$progress = \mod_focusvideo\progress::start((int)$focusvideo->id, (int)$USER->id, time());

$PAGE->set_url('/mod/focusvideo/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($focusvideo->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('mod-focusvideo');

$fileurl = function (?stored_file $file): string {
    return $file ? moodle_url::make_pluginfile_url($file->get_contextid(), 'mod_focusvideo', $file->get_filearea(),
        $file->get_itemid(), $file->get_filepath(), $file->get_filename())->out(false) : '';
};
$video = focusvideo_area_file($context, 'video');
$captions = focusvideo_area_file($context, 'captions');
$transcription = focusvideo_area_file($context, 'transcription');
$transcriptiontext = $transcription ? trim(core_text::convert(focusvideo_file_content($transcription), 'utf-8')) : '';

// Where to start: ?t= wins; otherwise resume, unless the video was (almost) finished.
$duration = (int)$progress->duration;
$resume = (int)$progress->lastposition;
if ($duration > 0 && $resume >= $duration - 5) {
    $resume = 0;
}
$startat = $start >= 0 ? $start : $resume;

$config = [
    'cmid' => (int)$cm->id,
    'playerid' => 'focusvideo-player-' . $cm->id,
    'startat' => $startat,
    'isresume' => $start < 0 && $resume > 0,
    'name' => format_string($focusvideo->name),
    'url' => (new moodle_url('/mod/focusvideo/view.php', ['id' => $cm->id]))->out(false),
    'language' => current_language(),
];
$PAGE->requires->js_call_amd('mod_focusvideo/player', 'init', [$config]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_focusvideo/player', [
    'playerid' => $config['playerid'],
    'videourl' => $fileurl($video),
    'videotype' => $video ? $video->get_mimetype() : '',
    'hasvideo' => (bool)$video,
    'captionsurl' => $fileurl($captions),
    'hascaptions' => (bool)$captions,
    'transcription' => $transcriptiontext,
    'hastranscription' => $transcriptiontext !== '',
    'percent' => \mod_focusvideo\progress::percent((int)$progress->watched, $duration),
]);
echo $OUTPUT->footer();
