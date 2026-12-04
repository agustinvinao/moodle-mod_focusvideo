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
 * Records the segments of the video actually played and saves them every few seconds.
 *
 * A segment grows while the video plays continuously; a seek (seek bar, ±15 s, a ?t= link) closes it and the next
 * one starts where playback resumes, so jumping ahead never counts as watched. The server checks that the segments
 * of each save fit in the elapsed time (mod_focusvideo\progress).
 *
 * @module     mod_focusvideo/tracker
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

const SAVE_EVERY_MS = 10000;
/** Largest jump between two timeupdate events still treated as continuous playback (seconds, at 1x). */
const MAX_STEP = 1.5;

export default class Tracker {
    /**
     * @param {object} player Video.js player
     * @param {number} cmid
     * @param {function} onSaved called with the server result after each save
     */
    constructor(player, cmid, onSaved) {
        this.player = player;
        this.cmid = cmid;
        this.onSaved = onSaved;
        this.pending = [];
        this.current = null;
        this.last = null;
        this.saving = false;
        this.lastSaved = -1;
        this.played = false;
    }

    /**
     * Listens to the player and saves periodically, on pause, at the end and when the page is hidden.
     */
    start() {
        const player = this.player;
        // Until the video plays in this page, there is nothing to save: leaving the page right after opening it (or
        // after opening a ?t= link) must not move the resume point.
        player.on('playing', () => {
            this.played = true;
        });
        player.on('timeupdate', () => this.onTime());
        player.on('seeking', () => this.close());
        player.on('pause', () => {
            this.close();
            this.save();
        });
        player.on('ended', () => {
            this.close();
            this.save();
        });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                this.close();
                this.save();
            }
        });
        window.setInterval(() => this.save(), SAVE_EVERY_MS);
    }

    /**
     * Extends the current segment while playback is continuous.
     */
    onTime() {
        const player = this.player;
        const time = player.currentTime();
        if (player.paused() || player.seeking()) {
            this.last = time;
            return;
        }
        const step = time - (this.last ?? time);
        const continuous = this.last !== null && step >= 0 && step <= MAX_STEP * Math.max(1, player.playbackRate());
        if (continuous && this.current) {
            this.current.end = time;
        } else {
            this.close();
            this.current = {start: time, end: time};
        }
        this.last = time;
    }

    /**
     * Moves the open segment to the pending list.
     */
    close() {
        if (this.current && this.current.end > this.current.start) {
            this.pending.push(this.current);
        }
        this.current = null;
        this.last = null;
    }

    /**
     * Sends the pending segments (and the open one up to now). Failed saves keep their segments for the next try.
     */
    save() {
        const player = this.player;
        const duration = player.duration();
        if (!this.played || this.saving || !duration || Number.isNaN(duration)) {
            return;
        }
        const segments = this.pending.splice(0);
        if (this.current && this.current.end > this.current.start) {
            segments.push({start: this.current.start, end: this.current.end});
            this.current = {start: this.current.end, end: this.current.end};
        }
        const position = player.currentTime();
        if (!segments.length && Math.abs(position - this.lastSaved) < 1) {
            return;
        }
        this.saving = true;
        this.lastSaved = position;
        Ajax.call([{
            methodname: 'mod_focusvideo_save_progress',
            args: {cmid: this.cmid, duration, position, segments},
        }])[0]
            .then((result) => {
                this.saving = false;
                this.onSaved(result);
                return result;
            })
            .catch(() => {
                this.saving = false;
                this.lastSaved = -1;
                this.pending = segments.concat(this.pending);
            });
    }
}
