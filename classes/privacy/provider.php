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

namespace mod_focusvideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy: the plugin stores what each user watched.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {
    /**
     * Stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('focusvideo_progress', [
            'userid' => 'privacy:metadata:focusvideo_progress:userid',
            'duration' => 'privacy:metadata:focusvideo_progress:duration',
            'segments' => 'privacy:metadata:focusvideo_progress:segments',
            'watched' => 'privacy:metadata:focusvideo_progress:watched',
            'lastposition' => 'privacy:metadata:focusvideo_progress:lastposition',
            'timemodified' => 'privacy:metadata:focusvideo_progress:timemodified',
        ], 'privacy:metadata:focusvideo_progress');
        return $collection;
    }

    /**
     * Contexts with data of the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'focusvideo'
                  JOIN {focusvideo_progress} p ON p.focusvideo = cm.instance
                 WHERE p.userid = :userid";
        $list = new contextlist();
        $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT p.userid
                  FROM {focusvideo_progress} p
                  JOIN {course_modules} cm ON cm.instance = p.focusvideo
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'focusvideo'
                 WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, ['cmid' => $context->instanceid]);
    }

    /**
     * Exports the progress of the user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $cm = get_coursemodule_from_id('focusvideo', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $record = $DB->get_record('focusvideo_progress', ['focusvideo' => $cm->instance, 'userid' => $userid]);
            if (!$record) {
                continue;
            }
            $data = helper::get_context_data($context, $contextlist->get_user());
            $data->duration = $record->duration;
            $data->watched = $record->watched;
            $data->segments = json_decode((string)$record->segments, true);
            $data->lastposition = $record->lastposition;
            $data->timemodified = transform::datetime($record->timemodified);
            writer::with_context($context)->export_data([], $data);
        }
    }

    /**
     * Deletes the data of all users in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($cm = self::cm($context)) {
            $DB->delete_records('focusvideo_progress', ['focusvideo' => $cm->instance]);
        }
    }

    /**
     * Deletes the data of a user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($cm = self::cm($context)) {
                $DB->delete_records('focusvideo_progress',
                    ['focusvideo' => $cm->instance, 'userid' => $contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Deletes the data of several users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        if (!$cm = self::cm($userlist->get_context())) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $DB->delete_records_select('focusvideo_progress', "focusvideo = :focusvideo AND userid {$insql}",
            ['focusvideo' => $cm->instance] + $params);
    }

    /**
     * Course module of a module context of this plugin, or null.
     *
     * @param \context $context
     * @return \stdClass|null
     */
    private static function cm(\context $context): ?\stdClass {
        if (!$context instanceof \context_module) {
            return null;
        }
        return get_coursemodule_from_id('focusvideo', $context->instanceid) ?: null;
    }
}
