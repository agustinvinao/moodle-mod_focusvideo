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
 * What Video.js does not bring: theater mode, a link to the current moment and page-wide keyboard shortcuts.
 *
 * @module     mod_focusvideo/features
 * @copyright  2026 Agustin Vinao
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const RATES = [1, 1.25, 1.5, 1.75, 2];
const SKIP = 15;

/**
 * "12:34" or "1:02:03".
 *
 * @param {number} seconds
 * @returns {string}
 */
const clock = (seconds) => {
    const s = Math.floor(seconds);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const pad = (n) => String(n).padStart(2, '0');
    return h > 0 ? `${h}:${pad(m)}:${pad(s % 60)}` : `${m}:${pad(s % 60)}`;
};

/**
 * Adds a control bar button with a Font Awesome icon.
 *
 * @param {object} videojs
 * @param {object} player
 * @param {object} options
 * @param {string} options.name component name
 * @param {string} options.icon Font Awesome classes
 * @param {string} options.label accessible label and tooltip
 * @param {function} options.onClick
 * @param {string} options.before name of the control to insert before
 * @param {string} [options.badge] small text over the icon
 * @returns {object} the button component
 */
const addButton = (videojs, player, {name, icon, label, onClick, before, badge}) => {
    const Button = videojs.getComponent('Button');
    const button = new Button(player, {clickHandler: onClick});
    button.addClass(`focusvideo-${name}`);
    button.controlText(label);
    const iconEl = document.createElement('i');
    iconEl.className = icon;
    iconEl.setAttribute('aria-hidden', 'true');
    button.el().prepend(iconEl);
    if (badge) {
        const badgeEl = document.createElement('span');
        badgeEl.className = 'focusvideo-badge';
        badgeEl.setAttribute('aria-hidden', 'true');
        badgeEl.textContent = badge;
        button.el().prepend(badgeEl);
    }
    const bar = player.getChild('ControlBar');
    const anchor = bar.getChild(before);
    bar.addChild(button, {}, anchor ? bar.children().indexOf(anchor) : bar.children().length);
    return button;
};

/**
 * Installs theater mode, the copy-link button and keyboard shortcuts.
 *
 * @param {object} videojs
 * @param {object} player
 * @param {object} config
 * @param {string} config.name activity name (for the copied link)
 * @param {string} config.url activity URL without t
 * @param {object} strings labels: theater, copylink, copied, skipback, skipforward
 */
export const install = (videojs, player, config, strings) => {
    const stage = player.el().closest('.focusvideo-stage') || player.el();

    // Theater mode: the player as large as fits in the tab (16:9) over a dark backdrop, without browser fullscreen.
    let backdrop = null;
    const setTheater = (on) => {
        stage.classList.toggle('focusvideo-theater', on);
        document.body.classList.toggle('focusvideo-theater-open', on);
        theater.toggleClass('focusvideo-active', on);
        if (on && !backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'focusvideo-backdrop';
            backdrop.addEventListener('click', () => setTheater(false));
            document.body.appendChild(backdrop);
        } else if (!on && backdrop) {
            backdrop.remove();
            backdrop = null;
        }
        player.trigger('playerresize');
    };
    const toggleTheater = () => setTheater(!stage.classList.contains('focusvideo-theater'));
    const theater = addButton(videojs, player, {name: 'theater', icon: 'fa fa-film', label: strings.theater,
        onClick: toggleTheater, before: 'FullscreenToggle'});

    // Link to the current moment, as Markdown: "[12:34 · Name](view.php?id=…&t=754)".
    const copyLink = () => {
        const seconds = Math.floor(player.currentTime());
        const url = new URL(config.url);
        url.searchParams.set('t', String(seconds));
        const text = `[${clock(seconds)} · ${config.name.replace(/[[\]]/g, '')}](${url.toString()})`;
        const done = () => {
            const icon = copy.el().querySelector('i');
            icon.className = 'fa fa-check';
            copy.controlText(strings.copied);
            window.setTimeout(() => {
                icon.className = 'fa fa-link';
                copy.controlText(strings.copylink);
            }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, () => window.prompt(strings.copylink, text));
        } else {
            window.prompt(strings.copylink, text);
        }
    };
    const copy = addButton(videojs, player, {name: 'copylink', icon: 'fa fa-link', label: strings.copylink,
        onClick: copyLink, before: 'PictureInPictureToggle'});

    // Keyboard shortcuts anywhere on the page (not while typing, nor with Ctrl/Cmd/Alt).
    const skip = (delta) => {
        const duration = player.duration() || 0;
        player.currentTime(Math.max(0, Math.min(duration, player.currentTime() + delta)));
    };
    const setRate = (step) => {
        const index = RATES.indexOf(player.playbackRate());
        const next = RATES[Math.max(0, Math.min(RATES.length - 1, (index === -1 ? 0 : index) + step))];
        player.playbackRate(next);
    };
    const toggleCaptions = () => {
        const tracks = Array.from(player.textTracks()).filter((t) => t.kind === 'captions' || t.kind === 'subtitles');
        if (!tracks.length) {
            return;
        }
        const showing = tracks.some((t) => t.mode === 'showing');
        tracks.forEach((t, i) => {
            t.mode = !showing && i === 0 ? 'showing' : 'disabled';
        });
    };
    const togglePip = () => {
        if (!document.pictureInPictureEnabled) {
            return;
        }
        if (player.isInPictureInPicture()) {
            player.exitPictureInPicture();
        } else {
            player.requestPictureInPicture();
        }
    };
    const back = addButton(videojs, player, {name: 'skipback', icon: 'fa fa-rotate-left', badge: String(SKIP),
        label: strings.skipback, onClick: () => skip(-SKIP), before: 'VolumePanel'});
    addButton(videojs, player, {name: 'skipforward', icon: 'fa fa-rotate-right', badge: String(SKIP),
        label: strings.skipforward, onClick: () => skip(SKIP), before: 'VolumePanel'});
    back.el().parentNode.insertBefore(back.el(), back.el().parentNode.firstChild.nextSibling);

    const actions = {
        ' ': () => (player.paused() ? player.play() : player.pause()),
        'k': () => (player.paused() ? player.play() : player.pause()),
        'ArrowLeft': () => skip(-SKIP),
        'j': () => skip(-SKIP),
        'ArrowRight': () => skip(SKIP),
        'l': () => skip(SKIP),
        'ArrowUp': () => player.volume(Math.min(1, player.volume() + 0.1)),
        'ArrowDown': () => player.volume(Math.max(0, player.volume() - 0.1)),
        '<': () => setRate(-1),
        '>': () => setRate(1),
        'm': () => player.muted(!player.muted()),
        'c': toggleCaptions,
        't': toggleTheater,
        'f': () => (player.isFullscreen() ? player.exitFullscreen() : player.requestFullscreen()),
        'n': copyLink,
        'p': togglePip,
    };
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && stage.classList.contains('focusvideo-theater') && !player.isFullscreen()) {
            setTheater(false);
            return;
        }
        if (e.ctrlKey || e.metaKey || e.altKey) {
            return;
        }
        const target = e.target;
        const tag = target && target.tagName ? target.tagName.toLowerCase() : '';
        const isRange = tag === 'input' && target.type === 'range';
        if ((tag === 'input' && !isRange) || tag === 'textarea' || tag === 'select' || (target && target.isContentEditable)) {
            return;
        }
        // Inside the player Video.js handles its own focus keys (e.g. space on a focused button): leave those alone.
        if (target && target.closest && target.closest('.vjs-control-bar button')) {
            if (e.key === ' ' || e.key === 'Enter') {
                return;
            }
        }
        const key = e.key.length === 1 && e.key !== '<' && e.key !== '>' ? e.key.toLowerCase() : e.key;
        const action = actions[key];
        if (!action) {
            return;
        }
        e.preventDefault();
        action();
        player.userActive(true);
    });
};
