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
 * Focus video: module API.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/** File areas of the activity: the video, its subtitles (.vtt or .srt) and a plain-text transcription (.txt). */
const FOCUSVIDEO_FILEAREAS = ['video', 'captions', 'transcription'];

/**
 * Features supported.
 *
 * @param string $feature FEATURE_xx constant
 * @return mixed
 */
function focusvideo_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_ARCHETYPE => MOD_ARCHETYPE_RESOURCE,
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_GRADE_HAS_GRADE, FEATURE_GRADE_OUTCOMES => false,
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_CONTENT,
        default => null,
    };
}

/**
 * File manager options for each area.
 *
 * @param string $area
 * @return array
 */
function focusvideo_filemanager_options(string $area): array {
    $types = ['video' => ['video'], 'captions' => ['.vtt', '.srt'], 'transcription' => ['.txt']][$area];
    return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => $types,
        'return_types' => FILE_INTERNAL | FILE_REFERENCE | FILE_CONTROLLED_LINK];
}

/**
 * Saves the file areas from the form's draft areas (only those present in $data).
 *
 * @param stdClass $data form data
 * @param context_module $context
 */
function focusvideo_save_files(stdClass $data, context_module $context): void {
    foreach (FOCUSVIDEO_FILEAREAS as $area) {
        if (isset($data->$area)) {
            file_save_draft_area_files($data->$area, $context->id, 'mod_focusvideo', $area, 0,
                focusvideo_filemanager_options($area));
        }
    }
}

/**
 * Adds an instance.
 *
 * @param stdClass $data
 * @param mod_focusvideo_mod_form|null $mform
 * @return int new instance id
 */
function focusvideo_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = $data->timemodified = time();
    $data->completionpercent = focusvideo_completion_percent($data);
    $data->id = $DB->insert_record('focusvideo', $data);
    focusvideo_save_files($data, context_module::instance($data->coursemodule));
    return (int)$data->id;
}

/**
 * Updates an instance.
 *
 * @param stdClass $data
 * @param mod_focusvideo_mod_form|null $mform
 * @return bool
 */
function focusvideo_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $data->completionpercent = focusvideo_completion_percent($data);
    $DB->update_record('focusvideo', $data);
    focusvideo_save_files($data, context_module::instance($data->coursemodule));
    return true;
}

/**
 * Completion percent from form data: 0 when the rule is off.
 *
 * @param stdClass $data
 * @return int
 */
function focusvideo_completion_percent(stdClass $data): int {
    $suffix = '';
    foreach (array_keys((array)$data) as $key) {
        if (preg_match('/^completionpercentenabled(_.*)?$/', $key, $m)) {
            $suffix = $m[1] ?? '';
        }
    }
    if (property_exists($data, 'completionpercentenabled' . $suffix) && empty($data->{'completionpercentenabled' . $suffix})) {
        return 0;
    }
    $value = $data->{'completionpercent' . $suffix} ?? ($data->completionpercent ?? 0);
    return max(0, min(100, (int)$value));
}

/**
 * Deletes an instance and everything that depends on it.
 *
 * @param int $id
 * @return bool
 */
function focusvideo_delete_instance($id): bool {
    global $DB;
    if (!$DB->record_exists('focusvideo', ['id' => $id])) {
        return false;
    }
    $DB->delete_records('focusvideo_progress', ['focusvideo' => $id]);
    $DB->delete_records('focusvideo', ['id' => $id]);
    return true;
}

/**
 * Course module info: completion rule for the completion API.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function focusvideo_get_coursemodule_info($coursemodule) {
    global $DB;
    $record = $DB->get_record('focusvideo', ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionpercent');
    if (!$record) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $record->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('focusvideo', $record, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionpercent'] = (int)$record->completionpercent;
    }
    return $info;
}

/**
 * Active completion rules, for the activity information and reports.
 *
 * @param cm_info|stdClass $cm
 * @return array
 */
function mod_focusvideo_get_completion_active_rule_descriptions($cm): array {
    $percent = $cm->customdata['customcompletionrules']['completionpercent'] ?? 0;
    return $percent > 0 ? [get_string('completiondetail:percent', 'focusvideo', $percent)] : [];
}

/**
 * Content of a stored file, also for references to a repository.
 *
 * For a reference, stored_file::get_content() only returns what Moodle synchronised into its file pool, and some
 * repositories (File system among them) do not copy the content of non-image files: the file is read through its
 * repository instead. Temporary copies made by a repository are removed; an original file is never touched.
 *
 * @param stored_file $file
 * @return string
 */
function focusvideo_file_content(stored_file $file): string {
    global $CFG;
    if ($file->is_external_file()) {
        require_once($CFG->dirroot . '/repository/lib.php');
        try {
            $repository = repository::get_repository_by_id($file->get_repository_id(), SYSCONTEXTID);
            $path = $repository->get_file($file->get_reference())['path'] ?? '';
            if ($path !== '' && is_readable($path)) {
                $content = file_get_contents($path);
                $tempdir = realpath($CFG->tempdir);
                if ($tempdir !== false && str_starts_with((string)realpath($path), $tempdir . DIRECTORY_SEPARATOR)) {
                    @unlink($path);
                }
                return $content === false ? '' : $content;
            }
        } catch (Exception $e) {
            debugging('mod_focusvideo: cannot read ' . $file->get_filename() . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
    return $file->get_content();
}

/**
 * SubRip (.srt) to WebVTT.
 *
 * @param string $srt
 * @return string
 */
function focusvideo_srt_to_vtt(string $srt): string {
    $srt = preg_replace('/^\xEF\xBB\xBF/', '', $srt);
    $srt = str_replace(["\r\n", "\r"], "\n", $srt);
    $body = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2 --> $3.$4', $srt);
    return "WEBVTT\n\n" . ltrim($body);
}

/**
 * The single file of an area, or null.
 *
 * @param context_module $context
 * @param string $area
 * @return stored_file|null
 */
function focusvideo_area_file(context_module $context, string $area): ?stored_file {
    $files = get_file_storage()->get_area_files($context->id, 'mod_focusvideo', $area, 0, 'sortorder, filename', false);
    return $files ? reset($files) : null;
}

/**
 * Serves the files of the activity. Subtitles in .srt are served converted to WebVTT.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false if the file is not found
 */
function focusvideo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, FOCUSVIDEO_FILEAREAS, true)) {
        return false;
    }
    require_course_login($course, true, $cm);
    require_capability('mod/focusvideo:view', $context);
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_focusvideo', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    if ($filearea === 'captions' && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'srt') {
        send_file(focusvideo_srt_to_vtt(focusvideo_file_content($file)), pathinfo($filename, PATHINFO_FILENAME) . '.vtt',
            0, 0, true, false, 'text/vtt');
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Marks the activity viewed (event and completion).
 *
 * @param stdClass $focusvideo
 * @param stdClass $course
 * @param cm_info|stdClass $cm
 * @param context_module $context
 */
function focusvideo_view(stdClass $focusvideo, stdClass $course, $cm, context_module $context): void {
    $event = \mod_focusvideo\event\course_module_viewed::create(['objectid' => $focusvideo->id, 'context' => $context]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('course_modules', $cm instanceof cm_info ? $cm->get_course_module_record() : $cm);
    $event->add_record_snapshot('focusvideo', $focusvideo);
    $event->trigger();
    (new completion_info($course))->set_module_viewed($cm);
}
