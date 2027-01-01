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
 * Hub page: widgets that load after the first paint, live countdowns, course views, shortcuts and outreach.
 *
 * @module     local_studenthub/hub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {state, failed, saveLayout, saveFailed, loadWidget} from 'local_studenthub/api';
import * as Customize from 'local_studenthub/customize';
import {init as extensions} from 'local_studenthub/extensions';
import {call, prepare} from 'local_studenthub/request';
import * as Search from 'local_studenthub/search';

/** @type {number} Time to wait for messages to a whole course. They are sent one after the other. */
const MESSAGES_TIMEOUT = 120000;

/**
 * Formats seconds as h:mm:ss or mm:ss.
 *
 * @param {number} seconds
 * @returns {string}
 */
const clock = (seconds) => {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    const two = (n) => String(n).padStart(2, '0');
    return h ? `${h}:${two(m)}:${two(s)}` : `${two(m)}:${two(s)}`;
};

/**
 * Starts countdowns of upcoming live sessions.
 *
 * @param {HTMLElement} scope
 */
const countdowns = (scope) => {
    scope.querySelectorAll('[data-region="live"]').forEach((box) => {
        const target = box.querySelector('[data-region="countdown"]');
        if (!target) {
            return;
        }
        const end = Date.now() + parseInt(box.dataset.seconds, 10) * 1000;
        const tick = () => {
            const left = Math.max(0, Math.round((end - Date.now()) / 1000));
            target.textContent = clock(left);
            if (left > 0 && document.body.contains(target)) {
                window.setTimeout(tick, 1000);
            }
        };
        tick();
    });
};

/**
 * Course view buttons of the course grid.
 *
 * @param {HTMLElement} scope
 */
const courseViews = (scope) => {
    const grid = scope.querySelector('[data-region="coursegrid"]');
    if (!grid) {
        return;
    }
    grid.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="courseview"]');
        if (!button) {
            return;
        }
        const value = button.dataset.value;
        grid.querySelectorAll('[data-action="courseview"]').forEach((b) => {
            const on = b === button;
            b.classList.toggle('btn-primary', on);
            b.classList.toggle('btn-outline-secondary', !on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        grid.querySelectorAll('[data-view]').forEach((pane) => {
            pane.hidden = pane.dataset.view !== value;
        });
        saveLayout({courseview: value}).catch(saveFailed);
    });
};

/**
 * Message form for inactive students.
 *
 * @param {HTMLElement} scope
 */
const outreach = (scope) => {
    const box = scope.querySelector('[data-region="engagement"]');
    if (!box) {
        return;
    }
    const toggle = box.querySelector('[data-action="messageinactive"]');
    const form = box.querySelector('[data-region="messageform"]');
    if (!toggle || !form) {
        return;
    }
    toggle.addEventListener('click', () => {
        form.hidden = !form.hidden;
        toggle.setAttribute('aria-expanded', form.hidden ? 'false' : 'true');
        if (!form.hidden) {
            form.elements.message.focus();
        }
    });
    let unsent = false;
    form.elements.message.addEventListener('input', () => {
        unsent = true;
    });
    window.addEventListener('beforeunload', (e) => {
        if (unsent && document.body.contains(form)) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        const pending = new Pending('local_studenthub/outreach');
        call('local_studenthub_message_inactive', {courseid: parseInt(form.elements.courseid.value, 10),
            message: form.elements.message.value}, MESSAGES_TIMEOUT)
            .then(({sent}) => getString('messagessent', 'local_studenthub', sent))
            .then((text) => {
                unsent = false;
                addToast(text);
                form.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
                return;
            })
            .catch(async(error) => failed(error, await getString('messagestimeout', 'local_studenthub')))
            .finally(() => {
                button.disabled = false;
                pending.resolve();
            });
    });
};

/**
 * Wires up the interactive parts of rendered widgets.
 *
 * @param {HTMLElement} scope
 */
const enhance = (scope) => {
    countdowns(scope);
    courseViews(scope);
    outreach(scope);
    extensions(scope);
};

/**
 * Pinning and unpinning shortcuts.
 */
const shortcuts = () => {
    const root = state.root;
    const form = root.querySelector('[data-region="pinform"]');
    const pin = root.querySelector('[data-action="pin"]');
    const render = () => {
        const list = root.querySelector('[data-region="shortcuts"]');
        list.querySelectorAll('.lsh-shortcut').forEach((li) => li.remove());
        const pinitem = list.querySelector('.lsh-pin');
        state.layout.shortcuts.forEach((shortcut, index) => {
            const li = document.createElement('li');
            li.className = 'lsh-shortcut';
            li.dataset.index = String(index);
            const a = document.createElement('a');
            a.className = 'btn btn-sm btn-outline-secondary rounded-3';
            a.href = state.wwwroot + shortcut.url;
            a.textContent = shortcut.label;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-link lsh-unpin p-0 ms-1';
            remove.dataset.action = 'unpin';
            remove.dataset.index = String(index);
            remove.title = state.strings.unpin.replace('{$a}', () => shortcut.label);
            remove.innerHTML = '<span aria-hidden="true">&times;</span>';
            const hidden = document.createElement('span');
            hidden.className = 'visually-hidden';
            hidden.textContent = remove.title;
            remove.append(hidden);
            li.append(a, remove);
            list.insertBefore(li, pinitem);
        });
        pinitem.hidden = state.layout.shortcuts.length >= state.maxshortcuts;
    };
    pin.addEventListener('click', () => {
        form.hidden = !form.hidden;
        pin.setAttribute('aria-expanded', form.hidden ? 'false' : 'true');
        if (!form.hidden) {
            form.elements.label.focus();
        }
    });
    // The list is sent as a whole, so the buttons are locked until the last change is answered.
    const lock = (locked) => root.querySelectorAll('[data-action="unpin"], [data-region="pinform"] [type="submit"]')
        .forEach((button) => {
            button.disabled = locked;
        });
    const save = (list) => {
        lock(true);
        return saveLayout({shortcuts: list}).finally(() => lock(false));
    };
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const shortcutsnew = state.layout.shortcuts.concat([{label: form.elements.label.value.trim(),
            url: form.elements.url.value.trim()}]);
        save(shortcutsnew)
            .then(() => {
                render();
                form.reset();
                form.hidden = true;
                pin.setAttribute('aria-expanded', 'false');
                return getString('shortcutpinned', 'local_studenthub');
            })
            .then((text) => addToast(text))
            .catch(saveFailed);
    });
    root.querySelector('[data-region="shortcuts"]').addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="unpin"]');
        if (!button) {
            return;
        }
        const index = parseInt(button.dataset.index, 10);
        const shortcutsnew = state.layout.shortcuts.filter((s, i) => i !== index);
        save(shortcutsnew)
            .then(() => {
                render();
                return getString('shortcutremoved', 'local_studenthub');
            })
            .then((text) => addToast(text))
            .catch(saveFailed);
    });
};

/**
 * Starts the hub.
 *
 * @param {Object} options From \local_studenthub\output\hub::js_options().
 */
export const init = async(options) => {
    const root = document.querySelector('[data-region="lsh-hub"]');
    if (!root) {
        return;
    }
    state.root = root;
    state.view = options.view;
    state.layout = options.layout;
    state.maxshortcuts = options.maxshortcuts;
    state.wwwroot = Config.wwwroot;
    state.enhance = enhance;
    [state.strings] = await Promise.all([
        getString('unpin', 'local_studenthub', '{$a}').then((unpin) => ({unpin})),
        prepare(),
    ]);
    enhance(root);
    root.querySelectorAll('[data-widget][data-async="1"]').forEach((slot) => {
        if (!slot.hidden) {
            loadWidget(slot);
        }
    });
    shortcuts();
    Customize.init(state);
    Search.init(state);
};
