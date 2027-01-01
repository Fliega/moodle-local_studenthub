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
 * Requests for more time: asking in the timeline of a student, answering in the grading queue of a teacher.
 *
 * @module     local_studenthub/extensions
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {callInTime, loadWidget, saveFailed} from 'local_studenthub/api';

/** @type {Set<HTMLFormElement>} Forms with an explanation that has not been sent. */
const unsent = new Set();

/** @type {WeakSet<HTMLElement>} Requests whose question about declining is open. */
const asking = new WeakSet();

/**
 * Asks before the page is left with an unsent explanation.
 *
 * @param {Event} e
 */
const warn = (e) => {
    // Forms of a widget that was loaded again are no longer in the page.
    if ([...unsent].some((form) => document.body.contains(form))) {
        e.preventDefault();
        e.returnValue = '';
    }
};

/**
 * Sends a change, says how it went and shows the widget again.
 *
 * @param {HTMLElement} box Part of the widget whose buttons are locked meanwhile.
 * @param {string} method
 * @param {Object} args
 * @param {string} focus Selector of the element that gets the focus afterwards, because the used button is gone.
 * @returns {Promise}
 */
const send = async(box, method, args, focus) => {
    const pending = new Pending('local_studenthub/extensions');
    const slot = box.closest('[data-widget]');
    const buttons = [...box.querySelectorAll('button')];
    const lock = (locked) => buttons.forEach((button) => {
        button.disabled = locked;
    });
    lock(true);
    try {
        const {message} = await callInTime(method, args);
        unsent.delete(box.querySelector('[data-region="extask"]'));
        addToast(message);
        await loadWidget(slot);
        (slot.querySelector(focus) || slot.querySelector('h2'))?.focus();
    } catch (error) {
        lock(false);
        if (String(error.errorcode).startsWith('exterror')) {
            // Refusals with a reason for the user, for example a date that is too late. No need for an error window.
            addToast(error.message, {type: 'danger', autohide: false, closeButton: true});
        } else {
            await saveFailed(error);
        }
        if (error.errorcode === 'exterroranswered') {
            // Somebody else was faster, so what is shown is out of date.
            await loadWidget(slot);
        }
    } finally {
        pending.resolve();
    }
};

/**
 * Opens and closes the form next to a button.
 *
 * @param {HTMLElement} button
 */
const toggle = (button) => {
    const form = document.getElementById(button.getAttribute('aria-controls'));
    form.hidden = !form.hidden;
    button.setAttribute('aria-expanded', form.hidden ? 'false' : 'true');
    if (!form.hidden) {
        form.elements.date.focus();
    }
};

/**
 * Asks whether a request is to be declined, because the student cannot ask a second time.
 *
 * @param {HTMLElement} box
 */
const decline = async(box) => {
    if (asking.has(box)) {
        return;
    }
    asking.add(box);
    const [title, question, label] = await Promise.all([
        getString('extdecline', 'local_studenthub'),
        // The question is inserted as HTML, so the name is escaped.
        getString('extdeclineconfirm', 'local_studenthub', escapeText(box.dataset.student)),
        getString('extdecline', 'local_studenthub'),
    ]);
    try {
        await Notification.saveCancelPromise(title, question, label);
    } catch {
        return;
    } finally {
        asking.delete(box);
    }
    send(box, 'local_studenthub_decide_request', {id: parseInt(box.dataset.id, 10), approve: false},
        '[data-region="extrequests"] h3');
};

/**
 * Escapes plain text for use in HTML.
 *
 * @param {string} text
 * @returns {string}
 */
const escapeText = (text) => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Reacts to the buttons of a request.
 *
 * @param {HTMLElement} box
 */
const buttons = (box) => box.addEventListener('click', (e) => {
    const button = e.target.closest('[data-action]');
    const id = parseInt(button?.dataset.id || box.dataset.id, 10);
    switch (button?.dataset.action) {
        case 'exttoggle':
            toggle(button);
            break;
        case 'extwithdraw':
            send(box, 'local_studenthub_withdraw_request', {id}, `[data-cmid="${box.dataset.cmid}"]`);
            break;
        case 'extapprove':
            send(box, 'local_studenthub_decide_request', {id, approve: true}, '[data-region="extrequests"] h3');
            break;
        case 'extdecline':
            decline(box);
            break;
    }
});

/**
 * Wires up the requests in a rendered widget.
 *
 * @param {HTMLElement} scope
 */
export const init = (scope) => {
    scope.querySelectorAll('[data-region="deadline"]').forEach((box) => {
        buttons(box);
        const form = box.querySelector('[data-region="extask"]');
        form?.elements.reason.addEventListener('input', () => {
            unsent[form.elements.reason.value.trim() ? 'add' : 'delete'](form);
            // The same function is registered only once, however often a widget is loaded.
            window.addEventListener('beforeunload', warn);
        });
        form?.addEventListener('submit', (e) => {
            e.preventDefault();
            send(box, 'local_studenthub_request_extension', {cmid: parseInt(box.dataset.cmid, 10),
                date: form.elements.date.value, reason: form.elements.reason.value}, `[data-cmid="${box.dataset.cmid}"]`);
        });
    });
    scope.querySelectorAll('[data-region="extrequest"]').forEach((box) => {
        buttons(box);
        box.querySelector('[data-region="extgrant"]').addEventListener('submit', (e) => {
            e.preventDefault();
            send(box, 'local_studenthub_decide_request', {id: parseInt(box.dataset.id, 10), approve: true,
                date: e.target.elements.date.value}, '[data-region="extrequests"] h3');
        });
    });
};
