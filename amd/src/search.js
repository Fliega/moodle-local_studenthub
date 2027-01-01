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
 * Hub search: Ctrl + K (Cmd + K on Mac) focuses the field, results appear below the toolbar, and the
 * optional AI switch adds a short answer grounded in those results.
 *
 * @module     local_studenthub/search
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Pending from 'core/pending';
import {getString, getStrings} from 'core/str';
import {failed} from 'local_studenthub/api';
import {call, explain} from 'local_studenthub/request';

/** @type {number} Time to wait for an AI answer. Some models need long. */
const AI_TIMEOUT = 90000;

/**
 * Creates an element with text.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} [text]
 * @returns {HTMLElement}
 */
const el = (tag, className, text) => {
    const node = document.createElement(tag);
    node.className = className;
    if (text !== undefined) {
        node.textContent = text;
    }
    return node;
};

/** @type {boolean} Whether the policy was accepted before, as far as this page knows. */
let accepted = false;

/**
 * Asks for the acceptance of the AI usage policy of the site, unless the user accepted it before.
 *
 * @returns {Promise<boolean>} Whether the policy is accepted.
 */
const policyAccepted = async() => {
    if (accepted || (await call('core_ai_get_policy_status', {userid: Config.userId})).status) {
        accepted = true;
        return true;
    }
    const modal = await ModalSaveCancel.create({
        title: getString('aiusagepolicy', 'core_ai'),
        body: getString('userpolicy', 'core_ai'),
        buttons: {
            save: getString('acceptai', 'core_ai'),
            cancel: getString('declineaipolicy', 'core_ai'),
        },
        large: true,
        removeOnClose: true,
        show: true,
    });
    const agreed = await new Promise((resolve) => {
        modal.getRoot().on(ModalEvents.save, () => resolve(true));
        modal.getRoot().on(ModalEvents.hidden, () => resolve(false));
    });
    if (agreed) {
        // The answer is refused until the acceptance is stored.
        await call('core_ai_set_policy_status', {contextid: Config.contextid});
        accepted = true;
    }
    return agreed;
};

/**
 * Starts the search.
 *
 * @param {Object} state Hub state.
 */
export const init = async(state) => {
    const form = state.root.querySelector('[data-region="searchform"]');
    const panel = state.root.querySelector('[data-region="results"]');
    if (!form || !panel) {
        return;
    }
    const [noresults, resultsfor, aianswer, aiwaiting, close, searching] = await getStrings(['noresults', 'resultsfor',
        'aianswer', 'aiwaiting', 'closeresults', 'searching'].map((key) => ({key, component: 'local_studenthub', param: '{$a}'})));
    const field = form.elements.q;

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            field.focus();
            field.select();
        }
    });

    const hide = () => {
        panel.hidden = true;
        panel.replaceChildren();
    };

    let last = 0;
    let asking = false;
    form.addEventListener('submit', async(e) => {
        e.preventDefault();
        const query = field.value.trim();
        if (asking) {
            // The question about the AI policy is open or on its way.
            return;
        }
        if (query.length < 2) {
            field.focus();
            return;
        }
        let ai = form.elements.ai && form.elements.ai.checked;
        if (ai) {
            asking = true;
            try {
                ai = await policyAccepted();
            } catch (error) {
                ai = false;
                failed(error);
            } finally {
                asking = false;
            }
            form.elements.ai.checked = ai;
        }
        // A slow answer to an earlier search must not replace the results of a later one.
        const current = ++last;
        const pending = new Pending('local_studenthub/search');
        panel.hidden = false;
        panel.replaceChildren(el('div', 'card-body small text-body-secondary', searching));
        // The results do not wait for the AI answer, which takes longer and may fail.
        const answering = ai ? call('local_studenthub_ask_ai', {view: state.view, query}, AI_TIMEOUT)
            .catch((error) => ({success: false, text: explain(error)})) : null;
        try {
            const found = await call('local_studenthub_search', {view: state.view, query});
            if (current !== last) {
                return;
            }
            const body = el('div', 'card-body');
            const head = el('div', 'd-flex align-items-center mb-2');
            head.append(el('h2', 'h6 mb-0 me-auto', resultsfor.replace('{$a}', () => query)));
            const closebutton = el('button', 'btn-close');
            closebutton.type = 'button';
            closebutton.setAttribute('aria-label', close);
            closebutton.addEventListener('click', hide);
            head.append(closebutton);
            body.append(head);
            const box = el('div', 'alert alert-info');
            const text = el('div', '', aiwaiting);
            if (answering) {
                box.append(el('div', 'small fw-semibold mb-1', aianswer), text);
                body.append(box);
            }
            if (!found.results.length) {
                body.append(el('p', 'text-body-secondary mb-0', noresults));
            }
            const list = el('ul', 'list-group list-group-flush');
            found.results.forEach((result) => {
                const item = el('li', 'list-group-item px-0');
                const link = el('a', 'fw-semibold', result.title);
                link.href = result.url;
                item.append(el('span', 'badge text-bg-light border me-2', result.kindlabel), link);
                if (result.detail) {
                    item.append(el('div', 'small text-body-secondary', result.detail));
                }
                list.append(item);
            });
            body.append(list);
            panel.replaceChildren(body);
            if (answering) {
                const answer = await answering;
                box.className = answer.success ? 'alert alert-info lsh-aianswer' : 'alert alert-warning';
                text.textContent = answer.text;
            }
        } catch (error) {
            // Nobody waits for the answer to an earlier search any more.
            if (current === last) {
                hide();
                failed(error);
            }
        } finally {
            pending.resolve();
        }
    });

    panel.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hide();
            field.focus();
        }
    });
};
