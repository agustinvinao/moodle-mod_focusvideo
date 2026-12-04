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

/**
 * Tests for the progress model.
 *
 * @package    mod_focusvideo
 * @category   test
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_focusvideo\progress
 */
final class progress_test extends \advanced_testcase {
    public function test_merge_joins_overlapping_and_close_segments(): void {
        $merged = progress::merge([[10, 20], [0, 5], [19, 30], [30.5, 40], [50, 60], [55, 52]]);
        $this->assertSame([[0.0, 5.0], [10.0, 40.0], [50.0, 60.0]], $merged);
    }

    public function test_covered_and_percent(): void {
        $segments = progress::merge([[0, 30], [60, 90]]);
        $this->assertSame(60, progress::covered($segments));
        $this->assertSame(50, progress::percent(60, 121));
        // The last second is not required: 99 of 100 seconds is 100%.
        $this->assertSame(100, progress::percent(99, 100));
        $this->assertSame(0, progress::percent(10, 0));
    }

    public function test_plausible_limits_by_elapsed_time(): void {
        // 10 s elapsed at up to 2.5x plus 15 s of grace: 40 s.
        $this->assertTrue(progress::plausible([[0, 40]], 10));
        $this->assertFalse(progress::plausible([[0, 41]], 10));
        $this->assertTrue(progress::plausible([[0, 15]], 0));
    }

    public function test_record_accumulates_and_rejects_implausible(): void {
        $this->resetAfterTest();
        $start = 1000;
        progress::start(5, 7, $start);
        $first = progress::record(5, 7, 600, [[0, 20]], 20, $start + 10);
        $this->assertTrue($first['accepted']);
        $this->assertSame(20, $first['watched']);

        // Skipping ahead is not a segment: only what was played counts.
        $second = progress::record(5, 7, 600, [[300, 310]], 310, $start + 20);
        $this->assertSame(30, $second['watched']);

        // 200 s reported 10 s after the previous save: rejected, nothing added; the resume point still moves.
        $third = progress::record(5, 7, 600, [[310, 510]], 510, $start + 30);
        $this->assertFalse($third['accepted']);
        $this->assertSame(30, $third['watched']);
        $this->assertSame(510, (int)progress::get(5, 7)->lastposition);
    }

    public function test_import_only_adds(): void {
        $this->resetAfterTest();
        progress::start(9, 3, 1000);
        progress::record(9, 3, 100, [[50, 60]], 60, 1010);
        $result = progress::import(9, 3, 100, [[0, 40]], 40, 1020);
        $this->assertSame(50, $result['watched']);
        // A shorter import does not move the resume point back nor remove anything.
        $again = progress::import(9, 3, 100, [[0, 10]], 10, 1030);
        $this->assertSame(50, $again['watched']);
        $this->assertSame(60, (int)progress::get(9, 3)->lastposition);
    }
}
