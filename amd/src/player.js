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
 * Focus video player: Video.js from core (media_videojs) plus progress tracking.
 *
 * @module     mod_focusvideo/player
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {get_string as getString, get_strings as getStrings} from 'core/str';
import {install as installFeatures} from 'mod_focusvideo/features';
import Tracker from 'mod_focusvideo/tracker';

const RATES = [1, 1.25, 1.5, 1.75, 2];
const STORAGE = {rate: 'mod_focusvideo/rate', volume: 'mod_focusvideo/volume'};

/**
 * Reads a number from localStorage (null if unavailable).
 *
 * @param {string} key
 * @returns {number|null}
 */
const readNumber = (key) => {
    try {
        const value = parseFloat(window.localStorage.getItem(key));
        return Number.isNaN(value) ? null : value;
    } catch (e) {
        return null;
    }
};

/**
 * Writes a value to localStorage, ignoring failures (private mode).
 *
 * @param {string} key
 * @param {number} value
 */
const writeNumber = (key, value) => {
    try {
        window.localStorage.setItem(key, String(value));
    } catch (e) {
        // Nothing to do: the value still applies to this page.
    }
};

/**
 * Video.js translations for the current language (the same ones core's media player uses).
 *
 * @param {string} language
 * @returns {Promise<object|null>}
 */
const loadLanguage = (language) => Ajax.call([{methodname: 'media_videojs_get_language', args: {lang: language}}])[0]
    .then((json) => JSON.parse(json))
    .catch(() => null);

/**
 * Starts the player.
 *
 * @param {object} config
 * @param {number} config.cmid
 * @param {string} config.playerid
 * @param {number} config.startat seconds to start at (resume point or ?t=)
 * @param {string} config.language
 */
export const init = async(config) => {
    const [videojs, translations] = await Promise.all([import('media_videojs/video-lazy'), loadLanguage(config.language)]);
    if (translations) {
        videojs.addLanguage(config.language, translations);
    }
    const player = videojs(config.playerid, {
        language: config.language,
        fluid: true,
        playbackRates: RATES,
        controlBar: {
            // Video.js only draws skip buttons for 5, 10 and 30 s: the 15 s ones are added in features.js.
            pictureInPictureToggle: true,
        },
    });

    // Speed and volume are remembered per browser.
    player.ready(() => {
        const rate = readNumber(STORAGE.rate);
        if (rate !== null && RATES.includes(rate)) {
            player.playbackRate(rate);
        }
        const volume = readNumber(STORAGE.volume);
        if (volume !== null) {
            player.volume(Math.max(0, Math.min(1, volume)));
        }
    });
    player.on('ratechange', () => writeNumber(STORAGE.rate, player.playbackRate()));
    player.on('volumechange', () => writeNumber(STORAGE.volume, player.volume()));

    // Start position: resume point or ?t=. The <video> element may have loaded its metadata before Video.js took
    // over (no new loadedmetadata event then), so this reads the element itself and also waits for its events.
    const media = player.el().querySelector('video');
    let pendingStart = config.startat > 0 && !!media;
    const seekToStart = () => {
        if (!pendingStart || media.readyState < 1 || !media.duration || Number.isNaN(media.duration)) {
            return;
        }
        pendingStart = false;
        if (config.startat < media.duration) {
            // On the element, not player.currentTime(): before the tech is ready Video.js defers the seek to the next
            // "canplay", which never comes if the element was already playable.
            media.currentTime = config.startat;
        }
    };
    if (media) {
        ['loadedmetadata', 'durationchange', 'canplay'].forEach((type) => media.addEventListener(type, seekToStart));
    }
    player.ready(seekToStart);

    const keys = ['theater', 'copylink', 'copied', 'skipback', 'skipforward'];
    const labels = await getStrings(keys.map((key) => ({key, component: 'mod_focusvideo'})));
    installFeatures(videojs, player, config, Object.fromEntries(keys.map((key, i) => [key, labels[i]])));

    const percentLabel = document.querySelector('[data-region="focusvideo-percent"]');
    const percentBar = document.querySelector('[data-region="focusvideo-progress"] .progress-bar');
    const tracker = new Tracker(player, config.cmid, async(result) => {
        if (percentBar) {
            percentBar.style.width = `${result.percent}%`;
            percentBar.parentElement.setAttribute('aria-valuenow', result.percent);
        }
        if (percentLabel) {
            percentLabel.textContent = await getString('watchedpercent', 'mod_focusvideo', result.percent);
        }
    });
    tracker.start();
};
