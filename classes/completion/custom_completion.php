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

declare(strict_types=1);

namespace mod_focusvideo\completion;

use core_completion\activity_custom_completion;
use mod_focusvideo\progress;

/**
 * Completion rule: watched at least N% of the video.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * State of the rule for the user.
     *
     * @param string $rule
     * @return int
     */
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $required = (int)($this->cm->customdata['customcompletionrules']['completionpercent'] ?? 0);
        $record = progress::get((int)$this->cm->instance, (int)$this->userid);
        if (!$record) {
            return COMPLETION_INCOMPLETE;
        }
        $percent = progress::percent((int)$record->watched, (int)$record->duration);
        return $percent >= $required ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Rules defined by this module.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionpercent'];
    }

    /**
     * Descriptions shown to the user.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        $percent = $this->cm->customdata['customcompletionrules']['completionpercent'] ?? 0;
        return ['completionpercent' => get_string('completiondetail:percent', 'focusvideo', $percent)];
    }

    /**
     * Display order.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionpercent'];
    }
}
