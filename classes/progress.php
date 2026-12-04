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

namespace mod_focusvideo;

use stdClass;

/**
 * What a user watched of a video.
 *
 * Progress is the set of watched segments ([start, end] in seconds), not the furthest point reached: skipping ahead
 * (seek bar, +15 s, a link with ?t=) moves the playhead but does not count as watched. Each save brings the segments
 * played since the previous save; they are accepted only if they fit in the wall-clock time elapsed at the fastest
 * playback speed (MAX_RATE), so a client cannot report more than it could have played.
 *
 * @package    mod_focusvideo
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** Fastest playback speed the player offers is 2x; the margin absorbs timer jitter. */
    const MAX_RATE = 2.5;

    /** Seconds of slack per save (buffering, clock differences, a save delayed by a paused tab). */
    const GRACE = 15;

    /** Segments closer than this (seconds) are merged: timeupdate events arrive every ~250 ms. */
    const MERGE_GAP = 1.0;

    /** The last seconds of a video count as watched: players rarely report exactly the duration. */
    const END_TOLERANCE = 1;

    /**
     * Sorts and merges overlapping or adjacent segments.
     *
     * @param array $segments [[start, end], ...] in seconds
     * @return array merged [[start, end], ...], each with start < end
     */
    public static function merge(array $segments): array {
        $clean = [];
        foreach ($segments as $segment) {
            [$start, $end] = [(float)($segment[0] ?? 0), (float)($segment[1] ?? 0)];
            if ($end > $start && $start >= 0) {
                $clean[] = [$start, $end];
            }
        }
        usort($clean, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($clean as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1] + self::MERGE_GAP) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        return array_map(fn($s) => [round($s[0], 2), round($s[1], 2)], $merged);
    }

    /**
     * Cuts segments to [0, duration].
     *
     * @param array $segments
     * @param float $duration
     * @return array
     */
    public static function clamp(array $segments, float $duration): array {
        $out = [];
        foreach ($segments as [$start, $end]) {
            $start = max(0.0, (float)$start);
            $end = $duration > 0 ? min($duration, (float)$end) : (float)$end;
            if ($end > $start) {
                $out[] = [$start, $end];
            }
        }
        return $out;
    }

    /**
     * Seconds covered by merged segments.
     *
     * @param array $segments merged segments
     * @return int
     */
    public static function covered(array $segments): int {
        $total = 0.0;
        foreach ($segments as [$start, $end]) {
            $total += $end - $start;
        }
        return (int)round($total);
    }

    /**
     * Percent watched (0–100). The last END_TOLERANCE seconds are not required.
     *
     * @param int $watched seconds covered
     * @param int $duration seconds
     * @return int
     */
    public static function percent(int $watched, int $duration): int {
        if ($duration <= 0) {
            return 0;
        }
        $required = max(1, $duration - self::END_TOLERANCE);
        return (int)min(100, floor($watched * 100 / $required));
    }

    /**
     * Whether the segments of one save could have been played in the elapsed wall-clock time.
     *
     * @param array $segments segments reported in this save
     * @param int $elapsed seconds since the previous save (or since the page was opened)
     * @return bool
     */
    public static function plausible(array $segments, int $elapsed): bool {
        $reported = 0.0;
        foreach ($segments as [$start, $end]) {
            $reported += max(0, $end - $start);
        }
        return $reported <= max(0, $elapsed) * self::MAX_RATE + self::GRACE;
    }

    /**
     * Progress record of a user for a video, or null.
     *
     * @param int $focusvideoid
     * @param int $userid
     * @return stdClass|null
     */
    public static function get(int $focusvideoid, int $userid): ?stdClass {
        global $DB;
        return $DB->get_record('focusvideo_progress', ['focusvideo' => $focusvideoid, 'userid' => $userid]) ?: null;
    }

    /**
     * Marks the start of a viewing session (page opened): the plausibility clock starts here. Creates the record.
     *
     * @param int $focusvideoid
     * @param int $userid
     * @param int $now
     * @return stdClass the progress record
     */
    public static function start(int $focusvideoid, int $userid, int $now): stdClass {
        global $DB;
        $record = self::get($focusvideoid, $userid);
        if (!$record) {
            $record = (object)['focusvideo' => $focusvideoid, 'userid' => $userid, 'duration' => 0, 'segments' => '[]',
                'watched' => 0, 'lastposition' => 0, 'timecreated' => $now, 'timemodified' => $now];
            $record->id = $DB->insert_record('focusvideo_progress', $record);
            return $record;
        }
        $DB->set_field('focusvideo_progress', 'timemodified', $now, ['id' => $record->id]);
        $record->timemodified = $now;
        return $record;
    }

    /**
     * Adds the segments of one save.
     *
     * @param int $focusvideoid
     * @param int $userid
     * @param float $duration video duration reported by the player
     * @param array $segments [[start, end], ...] played since the previous save
     * @param float $position current playhead, for resuming
     * @param int $now
     * @return array ['accepted' => bool, 'watched' => int, 'percent' => int, 'duration' => int]
     */
    public static function record(int $focusvideoid, int $userid, float $duration, array $segments, float $position,
            int $now): array {
        global $DB;
        $record = self::get($focusvideoid, $userid) ?? self::start($focusvideoid, $userid, $now);
        $storedduration = (int)$record->duration;
        $newduration = (int)round($duration);
        if ($newduration > 0) {
            $storedduration = max($storedduration, $newduration);
        }
        $segments = self::clamp($segments, $storedduration);
        $accepted = self::plausible($segments, $now - (int)$record->timemodified);
        $merged = json_decode((string)$record->segments, true) ?: [];
        if ($accepted) {
            $merged = self::merge(array_merge($merged, $segments));
        }
        $watched = self::covered($merged);
        $update = (object)[
            'id' => $record->id,
            'duration' => $storedduration,
            'segments' => json_encode($merged),
            'watched' => $watched,
            'lastposition' => (int)max(0, min($storedduration ?: PHP_INT_MAX, floor($position))),
            'timemodified' => $now,
        ];
        $DB->update_record('focusvideo_progress', $update);
        return ['accepted' => $accepted, 'watched' => $watched, 'percent' => self::percent($watched, $storedduration),
            'duration' => $storedduration];
    }

    /**
     * Brings in progress from elsewhere (migration): adds the segments without the plausibility check and keeps the
     * furthest resume point. Never removes what is already watched.
     *
     * @param int $focusvideoid
     * @param int $userid
     * @param int $duration
     * @param array $segments
     * @param int $position
     * @param int $now
     * @return array ['watched' => int, 'percent' => int]
     */
    public static function import(int $focusvideoid, int $userid, int $duration, array $segments, int $position,
            int $now): array {
        global $DB;
        $record = self::get($focusvideoid, $userid) ?? self::start($focusvideoid, $userid, $now);
        $storedduration = max((int)$record->duration, $duration);
        $merged = self::merge(array_merge(json_decode((string)$record->segments, true) ?: [],
            self::clamp($segments, $storedduration)));
        $watched = self::covered($merged);
        $DB->update_record('focusvideo_progress', (object)[
            'id' => $record->id,
            'duration' => $storedduration,
            'segments' => json_encode($merged),
            'watched' => $watched,
            'lastposition' => max((int)$record->lastposition, $position),
        ]);
        return ['watched' => $watched, 'percent' => self::percent($watched, $storedduration)];
    }
}
