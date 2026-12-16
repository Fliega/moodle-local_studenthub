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
 * Customize Hub drawer: show and hide widgets, reorder them by drag and drop or with the move buttons,
 * choose the density, and reset to the default layout.
 *
 * The dragged item is never moved while dragging: a marker shows where it will land, and the item moves on
 * drop. Every change is saved to the user's profile at once.
 *
 * @module     local_studenthub/customize
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {call, saveLayout, loadWidget} from 'local_studenthub/api';

/** @type {Object|null} Hub state. */
let state = null;

/** @type {HTMLElement|null} Item being dragged. */
let dragged = null;

/** @type {HTMLElement|null} Drop position marker. */
let marker = null;

/**
 * The drawer.
 *
 * @returns {HTMLElement}
 */
const drawer = () => state.root.querySelector('[data-region="drawer"]');

/**
 * Widget names of a drawer list, in order.
 *
 * @param {string} column
 * @returns {string[]}
 */
const order = (column) => Array.from(drawer().querySelectorAll(`[data-region="widgetlist"][data-column="${column}"] [data-widget]`))
    .map((li) => li.dataset.widget);

/**
 * Hidden widget names.
 *
 * @returns {string[]}
 */
const hidden = () => Array.from(drawer().querySelectorAll('[data-action="togglewidget"]'))
    .filter((input) => !input.checked && !input.disabled)
    .map((input) => input.closest('[data-widget]').dataset.widget);

/**
 * Shows "Saved to profile" for a moment.
 */
const saved = () => {
    const box = drawer().querySelector('[data-region="savestate"]');
    box.hidden = false;
    window.clearTimeout(saved.timer);
    saved.timer = window.setTimeout(() => {
        box.hidden = true;
    }, 4000);
};

/**
 * Moves the grid sections to match the drawer.
 */
const syncGrid = () => {
    ['main', 'side'].forEach((column) => {
        const target = state.root.querySelector(`.lsh-column[data-column="${column}"]`);
        order(column).forEach((name) => {
            const section = state.root.querySelector(`.lsh-column [data-widget="${name}"]`);
            if (section) {
                target.append(section);
            }
        });
    });
};

/**
 * Saves order and visibility.
 *
 * @returns {Promise}
 */
const saveOrder = () => {
    const pending = new Pending('local_studenthub/customize');
    return saveLayout({main: order('main'), side: order('side'), hidden: hidden()})
        .then(() => saved())
        .catch(Notification.exception)
        .finally(() => pending.resolve());
};

/**
 * Removes drag state. Called from both drop and dragend, because Chrome may skip one of them.
 */
const cleanup = () => {
    if (dragged) {
        dragged.classList.remove('lsh-dragging');
    }
    if (marker) {
        marker.remove();
    }
    dragged = null;
    marker = null;
    drawer().querySelectorAll('.lsh-dropzone').forEach((list) => list.classList.remove('lsh-dropzone'));
};

/**
 * The item before which a drop at this height lands, or null for the end of the list.
 *
 * @param {HTMLElement} list
 * @param {number} y
 * @returns {HTMLElement|null}
 */
const itemAfter = (list, y) => {
    const items = Array.from(list.querySelectorAll('[data-widget]')).filter((li) => li !== dragged);
    return items.find((li) => {
        const box = li.getBoundingClientRect();
        return y < box.top + box.height / 2;
    }) || null;
};

/**
 * Drag and drop between and within the two lists.
 */
const dragAndDrop = () => {
    const box = drawer();
    box.addEventListener('dragstart', (e) => {
        const item = e.target.closest('[data-widget]');
        if (!item) {
            return;
        }
        dragged = item;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', item.dataset.widget);
        // Styling in the next frame keeps the drag image looking like the item, not like the dimmed copy.
        window.requestAnimationFrame(() => item.classList.add('lsh-dragging'));
    });
    box.addEventListener('dragover', (e) => {
        const list = e.target.closest('[data-region="widgetlist"]');
        if (!dragged || !list) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        if (!marker) {
            marker = document.createElement('li');
            marker.className = 'lsh-dropmarker';
            marker.setAttribute('aria-hidden', 'true');
        }
        box.querySelectorAll('.lsh-dropzone').forEach((l) => l.classList.toggle('lsh-dropzone', l === list));
        list.classList.add('lsh-dropzone');
        const after = itemAfter(list, e.clientY);
        if (after) {
            if (marker.nextSibling !== after || marker.parentNode !== list) {
                list.insertBefore(marker, after);
            }
        } else if (marker.parentNode !== list || marker.nextSibling) {
            list.append(marker);
        }
    });
    box.addEventListener('drop', (e) => {
        if (!dragged || !marker || !marker.parentNode) {
            cleanup();
            return;
        }
        e.preventDefault();
        marker.parentNode.insertBefore(dragged, marker);
        const item = dragged;
        cleanup();
        syncGrid();
        saveOrder();
        item.querySelector('[data-action="moveup"]').focus();
    });
    box.addEventListener('dragend', cleanup);
};

/**
 * Keyboard alternative: move one place up or down, across the column boundary at the ends.
 *
 * @param {HTMLElement} item
 * @param {number} direction -1 or 1.
 */
const move = (item, direction) => {
    const list = item.parentNode;
    const lists = Array.from(drawer().querySelectorAll('[data-region="widgetlist"]'));
    if (direction < 0) {
        const previous = item.previousElementSibling;
        if (previous) {
            list.insertBefore(item, previous);
        } else if (lists.indexOf(list) > 0) {
            lists[lists.indexOf(list) - 1].append(item);
        } else {
            return;
        }
    } else {
        const next = item.nextElementSibling;
        if (next) {
            list.insertBefore(next, item);
        } else if (lists.indexOf(list) < lists.length - 1) {
            const other = lists[lists.indexOf(list) + 1];
            other.insertBefore(item, other.firstElementChild);
        } else {
            return;
        }
    }
    item.querySelector(direction < 0 ? '[data-action="moveup"]' : '[data-action="movedown"]').focus();
    syncGrid();
    saveOrder();
};

/**
 * Opens or closes the drawer.
 *
 * @param {boolean} open
 */
const setOpen = (open) => {
    const toggle = state.root.querySelector('[data-action="customize"]');
    drawer().hidden = !open;
    toggle.checked = open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    state.root.classList.toggle('lsh-customizing', open);
    if (open) {
        drawer().querySelector('.btn-close').focus();
    } else {
        toggle.focus();
    }
};

/**
 * Starts the drawer.
 *
 * @param {Object} hubstate
 */
export const init = (hubstate) => {
    state = hubstate;
    const box = drawer();
    const toggle = state.root.querySelector('[data-action="customize"]');
    toggle.addEventListener('change', () => setOpen(toggle.checked));
    box.querySelector('[data-action="closedrawer"]').addEventListener('click', () => setOpen(false));
    box.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setOpen(false);
        }
    });
    box.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="moveup"], [data-action="movedown"]');
        if (button) {
            move(button.closest('[data-widget]'), button.dataset.action === 'moveup' ? -1 : 1);
        }
    });
    box.addEventListener('change', (e) => {
        if (e.target.matches('[data-action="togglewidget"]')) {
            const name = e.target.closest('[data-widget]').dataset.widget;
            const section = state.root.querySelector(`.lsh-column [data-widget="${name}"]`);
            section.hidden = !e.target.checked;
            if (e.target.checked && section.dataset.async === '1') {
                loadWidget(section);
            }
            saveOrder();
        }
        if (e.target.name === 'lsh-density') {
            const density = e.target.value;
            state.root.classList.remove('lsh-density-airy', 'lsh-density-compact');
            state.root.classList.add('lsh-density-' + density);
            saveLayout({density}).then(() => saved()).catch(Notification.exception);
        }
    });
    box.querySelector('[data-action="reset"]').addEventListener('click', () => {
        Promise.all([getString('resetconfirm', 'local_studenthub'), getString('resetdefault', 'local_studenthub')])
            .then(([question, title]) => Notification.saveCancelPromise(title, question, title))
            .then(() => call('local_studenthub_reset_layout', {view: state.view}))
            .then(() => getString('layoutreset', 'local_studenthub'))
            .then((text) => {
                addToast(text);
                window.location.reload();
                return;
            })
            .catch((error) => {
                // Cancelling the confirmation rejects without an error object.
                if (error && error.message) {
                    Notification.exception(error);
                }
            });
    });
    dragAndDrop();
};
