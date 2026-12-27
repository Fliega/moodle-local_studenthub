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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Policy from 'core_ai/policy';
import {getString, getStrings} from 'core/str';
import {call} from 'local_studenthub/api';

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

/**
 * Asks for the acceptance of the AI usage policy of the site, unless the user accepted it before.
 *
 * @returns {Promise<boolean>} Whether the policy is accepted.
 */
const policyAccepted = async() => {
    if (await Policy.getPolicyStatus(Config.userId)) {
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
    const accepted = await new Promise((resolve) => {
        modal.getRoot().on(ModalEvents.save, () => resolve(true));
        modal.getRoot().on(`${ModalEvents.cancel} ${ModalEvents.hidden}`, () => resolve(false));
    });
    if (accepted) {
        // The answer is refused until the acceptance is stored.
        await Policy.acceptPolicy();
    }
    return accepted;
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
    const [noresults, resultsfor, aianswer, close, searching] = await getStrings(['noresults', 'resultsfor', 'aianswer',
        'closeresults', 'searching'].map((key) => ({key, component: 'local_studenthub'})));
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
    form.addEventListener('submit', async(e) => {
        e.preventDefault();
        const query = field.value.trim();
        if (query.length < 2) {
            field.focus();
            return;
        }
        let ai = form.elements.ai && form.elements.ai.checked;
        if (ai) {
            try {
                ai = await policyAccepted();
            } catch (error) {
                ai = false;
                Notification.exception(error);
            }
            form.elements.ai.checked = ai;
        }
        // A slow answer to an earlier search must not replace the results of a later one.
        const current = ++last;
        const pending = new Pending('local_studenthub/search');
        panel.hidden = false;
        panel.replaceChildren(el('div', 'card-body small text-body-secondary', searching));
        const requests = [call('local_studenthub_search', {view: state.view, query})];
        if (ai) {
            // The results are worth showing without an answer, too.
            requests.push(call('local_studenthub_ask_ai', {view: state.view, query})
                .catch((error) => ({success: false, text: error.message})));
        }
        Promise.all(requests).then(([found, answer]) => {
            if (current !== last) {
                return;
            }
            const body = el('div', 'card-body');
            const head = el('div', 'd-flex align-items-center mb-2');
            head.append(el('h2', 'h6 mb-0 me-auto', resultsfor.replace('{$a}', query)));
            const closebutton = el('button', 'btn-close');
            closebutton.type = 'button';
            closebutton.setAttribute('aria-label', close);
            closebutton.addEventListener('click', hide);
            head.append(closebutton);
            body.append(head);
            if (answer) {
                const box = el('div', answer.success ? 'alert alert-info lsh-aianswer' : 'alert alert-warning');
                box.append(el('div', 'small fw-semibold mb-1', aianswer), el('div', '', answer.text));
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
            return;
        }).catch((error) => {
            if (current === last) {
                hide();
            }
            Notification.exception(error);
        }).finally(() => pending.resolve());
    });

    panel.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hide();
            field.focus();
        }
    });
};
