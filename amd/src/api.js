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
 * Shared state and server calls of the hub modules.
 *
 * @module     local_studenthub/api
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable promise/no-nesting */

import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import {call, explain, islost} from 'local_studenthub/request';

/** @type {Object} State shared by the hub modules. */
export const state = {view: '', layout: null, root: null, enhance: null};

/** @type {number} Time to wait for a change to be saved. Later changes of the layout wait for it. */
const SAVE_TIMEOUT = 20000;

/**
 * Calls a function that changes something, and fails when no answer comes in time.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise}
 */
export const callInTime = (methodname, args) => call(methodname, args, SAVE_TIMEOUT);

/** @type {Promise} The last request to save the layout. */
let lastsave = Promise.resolve();

/**
 * Saves part of the layout and keeps the local copy in step.
 *
 * One request waits for the other. Sent at the same time, the older change could be stored last.
 *
 * @param {Object} changes Keys of local_studenthub_save_layout.
 * @returns {Promise<Object>} The stored layout.
 */
export const saveLayout = (changes) => {
    const save = lastsave
        .then(() => callInTime('local_studenthub_save_layout', Object.assign({view: state.view}, changes)))
        .then((layout) => {
            state.layout = Object.assign(state.layout, layout);
            return layout;
        });
    lastsave = save.catch(() => null);
    return save;
};

/**
 * Shows why something did not work, in the page: what somebody has typed stays where it is.
 *
 * @param {Object} error
 * @param {string} [text] Shown instead when no answer came in time.
 */
export const failed = (error, text) => {
    if (!islost(error)) {
        Notification.exception(error);
        return;
    }
    const message = error.errorcode === 'errortimeout' && text ? text : explain(error);
    addToast(message, {type: 'danger', autohide: false, closeButton: true});
};

/**
 * Shows why a change was not saved.
 *
 * @param {Object} error
 * @returns {Promise}
 */
export const saveFailed = async(error) => failed(error, await getString('savefailed', 'local_studenthub'));

/**
 * Loads a widget and renders its template into its slot.
 *
 * @param {HTMLElement} slot
 * @returns {Promise}
 */
export const loadWidget = (slot) => {
    const pending = new Pending('local_studenthub/widget');
    slot.dataset.async = 'loading';
    return call('local_studenthub_load_widget', {view: state.view, name: slot.dataset.widget})
        .then(({template, data}) => Templates.renderForPromise(template, JSON.parse(data)))
        .then(({html, js}) => {
            Templates.replaceNodeContents(slot, html, js);
            slot.dataset.async = '0';
            if (state.enhance) {
                state.enhance(slot);
            }
            return;
        })
        .catch((error) => {
            slot.dataset.async = '1';
            return getString('widgeterror', 'local_studenthub').then((text) => {
                slot.innerHTML = '';
                const card = document.createElement('div');
                card.className = 'card lsh-card';
                const body = document.createElement('div');
                body.className = 'card-body small text-body-secondary';
                body.textContent = text;
                card.append(body);
                slot.append(card);
                window.console.warn(error);
                return;
            });
        })
        .finally(() => pending.resolve());
};

