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
 * The hub of a student, a teacher and an administrator, with a server that works, refuses, keeps silent or has logged them out.
 *
 * @module     local_studenthub/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, modules, page, refusal, seen, send, server, settle, template, text, type} from './kit/moodle.mjs';

const EVIL = '<img src=x onerror=alert(1)> & Co';
const $ = (selector) => document.querySelector(selector);
const $$ = (selector) => [...document.querySelectorAll(selector)];
const click = (target) => target.click();
const config = () => stubsOfMoodle('core/config');

const deadline = (more = {}) => ({timeline: [{name: 'Essay is due', course: 'A & B', url: '#', time: 'Tomorrow', canask: true, assigncmid: 7,
    min: '2027-02-01', max: '2027-03-01', value: '2027-02-03', reasonmax: 500, ...more}], hastimeline: true});
const queue = (more = {}) => ({hasrequests: true, requests: [{id: 12, student: EVIL, course: 'A & B', activity: 'Essay', due: '1 February', wanted: '5 February',
    reason: 'With p<0.05', late: false, min: '2027-02-02', value: '2027-02-05', ...more}]});
const engagement = {hasinactive: true, inactive: 2, inactivelabel: '2 students', courses: [{id: 4, name: 'Ethics', inactive: 2}], defaultmessage: 'Hello'};

/** Opens the hub. The widgets are rendered as the server would do it. */
const open = async({view = 'student', main = [], side = [], shortcuts = [], maxshortcuts = 4, ai = false, slow = []} = {}) => {
    const slot = ([name, context]) => ({name, title: name, visible: true, async: slow.includes(name),
        html: slow.includes(name) ? '' : template(`widget_${name}`, context)});
    const [left, right] = [main.map(slot), side.map(slot)];
    page(template('hub', {view, main: left, side: right, drawermain: left, drawerside: right, shortcuts: [], canpin: true, aiavailable: ai,
        density: 'airy', searchplaceholder: 'Search'}));
    window.console = console;
    const all = Object.fromEntries([...main, ...side]);
    server.answers({
        load_widget: ({name}) => ({template: `local_studenthub/widget_${name}`, data: JSON.stringify(all[name])}),
        save_layout: ({view: ignored, ...changes}) => changes,
        reset_layout: {main: [], side: [], hidden: []},
    });
    const layout = {main: main.map(([name]) => name), side: side.map(([name]) => name), hidden: [], shortcuts, density: 'airy', courseview: 'grid'};
    await (await load('hub')).init({view, layout, maxshortcuts, ai});
    await settle();
};
const badtoast = (key) => {
    assert.equal(seen.toasts.length, 1);
    assert.equal(seen.toasts[0].message, text(key));
    assert.deepEqual([seen.signin, seen.went, seen.exceptions], [[], [], []], 'The page stays as it is');
};
/** What people read when the server is in a state. */
const FAULTS = {refused: 'errorconnection', down: 'errorconnection', garbage: 'errorconnection', loggedout: 'errorsession'};

test('every module loads, also on a page without the hub', async() => {
    page();
    assert.deepEqual(modules(), ['api', 'customize', 'extensions', 'hub', 'request', 'search']);
    await Promise.all(modules().map(load));
    await (await load('hub')).init({});
});

test('a widget is loaded once it is shown, and works afterwards', async() => {
    await open({side: [['student_tabs', deadline()]], slow: ['student_tabs']});
    assert.deepEqual(server.named('load_widget').map(({args}) => args), [{view: 'student', name: 'student_tabs'}]);
    click($('[data-action="exttoggle"]'));
    assert.equal($('[data-region="extask"]').hidden, false);
    assert.equal(document.activeElement.name, 'date');
});

for (const state of ['refused', 'down', 'garbage', 'loggedout', 'hanging']) {
    test(`each widget says that it could not be loaded: server "${state}"`, async(t) => {
        const quiet = t.mock.method(console, 'warn', () => undefined);
        await open({main: [['course_grid', {}]], side: [['student_tabs', deadline()], ['momentum', {}]]});
        const api = await load('api');
        t.mock.timers.enable({apis: ['setTimeout']});
        server.state = state;
        const slots = $$('[data-widget][data-async]');
        const loading = slots.map(api.loadWidget);
        await settle();
        t.mock.timers.tick(60000);
        await settle();
        await Promise.all(loading);
        assert.equal(slots.length, 3);
        slots.forEach((slot) => {
            assert.equal(slot.textContent.trim(), text('widgeterror'));
            assert.equal(slot.dataset.async, '1', 'It is tried again when the widget is switched on');
        });
        assert.equal(quiet.mock.callCount(), 3);
        assert.deepEqual(seen.signin, []);
    });
}

for (const [state, message] of Object.entries(FAULTS)) {
    test(`a request for more time stays in the form: server "${state}"`, async() => {
        await open({side: [['student_tabs', deadline()]]});
        const form = $('[data-region="extask"]');
        click($('[data-action="exttoggle"]'));
        type(form.elements.reason, 'I was ill, p<0.05');
        server.state = state;
        send(form, 'submit');
        await settle();
        badtoast(message);
        assert.equal(form.elements.reason.value, 'I was ill, p<0.05');
        assert.equal($$('[data-region="deadline"] button').some((button) => button.disabled), false);
        assert.equal(send(window, 'beforeunload'), false, 'The browser asks before the text is lost');

        server.state = 'ok';
        server.answers({request_extension: {message: 'Asked'}});
        send(form, 'submit');
        await settle();
        assert.deepEqual(server.named('request_extension').at(-1).args, {cmid: 7, date: '2027-02-03', reason: 'I was ill, p<0.05'});
        assert.equal(seen.toasts.at(-1).message, 'Asked');
        assert.equal(send(window, 'beforeunload'), true);
    });
}

test('a request that is never answered ends after 20 seconds', async(t) => {
    await open({side: [['student_tabs', deadline()]]});
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    send($('[data-region="extask"]'), 'submit');
    await settle();
    assert.equal($('[data-region="extask"] [type="submit"]').disabled, true);
    t.mock.timers.tick(20000);
    await settle();
    badtoast('savefailed');
    assert.equal($('[data-region="extask"] [type="submit"]').disabled, false);
});

test('after logging in again in another tab, the same text can be sent', async() => {
    await open({side: [['student_tabs', deadline()]]});
    let fresh = false;
    server.answers({
        request_extension: () => {
            if (config().sesskey !== 'new') {
                throw refusal('invalidsesskey');
            }
            return {message: 'Asked'};
        },
        'page.php': () => `{"sesskey":"new","userId":${fresh ? 3 : 99}}`,
    });
    send($('[data-region="extask"]'), 'submit');
    await settle();
    badtoast('errorsession');
    assert.equal(config().sesskey, 'key', 'Nothing is sent in the name of the next person at this computer');
    fresh = true;
    send($('[data-region="extask"]'), 'submit');
    await settle();
    assert.equal(seen.toasts.at(-1).message, 'Asked');
});

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    await open();
    const {call} = await load('request');
    const config = stubsOfMoodle('core/config');
    const old = config.sesskey;
    server.answers({
        request_extension: () => {
            if (config.sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {done: true};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    const ask = () => call('local_studenthub_request_extension', {});
    assert.deepEqual(await Promise.all([ask(), ask()]), [{done: true}, {done: true}]);
});

test('declining asks once, shows the name as text and goes to the next request', async() => {
    await open({view: 'teacher', main: [['grading_queue', queue()]]});
    server.answers({decide_request: {message: 'Declined'}});
    const button = $('[data-action="extdecline"]');
    click(button);
    click(button);
    await settle();
    assert.equal(seen.questions.length, 1);
    assert.ok(seen.questions[0].question.includes('&lt;img src=x onerror=alert(1)&gt; &amp; Co'));
    seen.questions[0].answer(false);
    await settle();
    assert.equal(server.named('decide_request').length, 0);
    click(button);
    await settle();
    seen.questions[1].answer(true);
    await settle();
    assert.deepEqual(server.named('decide_request').map(({args}) => args), [{id: 12, approve: false}]);
    assert.equal(document.activeElement, $('[data-region="extrequests"] h3'));
    assert.equal($('img'), null);
});

test('approving with another date, and somebody else was faster', async() => {
    await open({view: 'teacher', main: [['grading_queue', queue()]]});
    server.answers({decide_request: refusal('exterroranswered', 'This request already has an answer.')});
    const form = $('[data-region="extgrant"]');
    form.elements.date.value = '2027-02-09';
    send(form, 'submit');
    click($('[data-action="extapprove"]'));
    await settle();
    assert.deepEqual(server.named('decide_request')[0].args, {id: 12, approve: true, date: '2027-02-09'});
    assert.equal(seen.toasts[0].message, 'This request already has an answer.');
    assert.equal(server.named('load_widget').length, 1, 'The list is read again');
});

for (const [state, message] of [...Object.entries(FAULTS), ['hanging', 'messagestimeout']]) {
    test(`the message to inactive students stays: server "${state}"`, async(t) => {
        await open({view: 'teacher', side: [['engagement', engagement]]});
        t.mock.timers.enable({apis: ['setTimeout']});
        const form = $('[data-region="messageform"]');
        click($('[data-action="messageinactive"]'));
        type(form.elements.message, 'Do you need help with A & B?');
        server.state = state;
        send(form, 'submit');
        send(form, 'submit');
        await settle();
        assert.equal(server.named('message_inactive').length, 1, 'A double click sends one message');
        t.mock.timers.tick(60000);
        await settle();
        assert.equal(seen.toasts.length, state === 'hanging' ? 0 : 1, 'Messages to a full course may take longer than a minute');
        t.mock.timers.tick(60000);
        await settle();
        badtoast(message);
        assert.deepEqual([form.hidden, form.elements.message.value], [false, 'Do you need help with A & B?']);
        assert.equal(form.querySelector('[type="submit"]').disabled, false);
        assert.equal(send(window, 'beforeunload'), false);

        server.state = 'ok';
        server.answers({message_inactive: {sent: 2}});
        send(form, 'submit');
        await settle();
        assert.deepEqual(server.named('message_inactive').at(-1).args, {courseid: 4, message: 'Do you need help with A & B?'});
        assert.equal(form.hidden, true);
        assert.equal(send(window, 'beforeunload'), true);
    });
}

test('shortcuts are text, whatever their name, and are locked while they are saved', async() => {
    await open({shortcuts: [{label: EVIL, url: '/a.php'}], maxshortcuts: 2});
    const form = $('[data-region="pinform"]');
    type(form.elements.label, "Costs $& and $' only");
    type(form.elements.url, '/b.php');
    send(form, 'submit');
    assert.equal(form.querySelector('[type="submit"]').disabled, true);
    await settle();
    assert.deepEqual(server.named('save_layout')[0].args.shortcuts, [{label: EVIL, url: '/a.php'}, {label: "Costs $& and $' only", url: '/b.php'}]);
    assert.deepEqual($$('.lsh-shortcut a').map((link) => [link.textContent, link.href]),
        [[EVIL, 'https://moodle.test/a.php'], ["Costs $& and $' only", 'https://moodle.test/b.php']]);
    assert.deepEqual($$('[data-action="unpin"]').map((button) => button.title), [text('unpin', undefined, EVIL), text('unpin', undefined, "Costs $& and $' only")]);
    assert.equal($('.lsh-pin').hidden, true, 'No more than the site allows');
    click($$('[data-action="unpin"]')[0]);
    await settle();
    assert.deepEqual(server.named('save_layout')[1].args.shortcuts.map(({url}) => url), ['/b.php']);
    assert.equal($('.lsh-pin').hidden, false);
});

test('a refused shortcut is not shown', async() => {
    await open();
    server.answers({save_layout: refusal('invalidparameter', 'No such page')});
    const form = $('[data-region="pinform"]');
    type(form.elements.label, 'Elsewhere');
    type(form.elements.url, 'https://example.org/');
    send(form, 'submit');
    await settle();
    assert.equal(seen.exceptions[0].message, 'No such page');
    assert.equal($$('.lsh-shortcut').length, 0);
    assert.equal(form.elements.label.value, 'Elsewhere');
    assert.equal(form.querySelector('[type="submit"]').disabled, false);
});

const three = {main: [['live_sessions', {}], ['course_grid', {}]], side: [['momentum', {}]]};
const drawer = (name) => $(`[data-region="drawer"] [data-widget="${name}"]`);
const inGrid = (column) => $$(`.lsh-column[data-column="${column}"] [data-widget]`).map((one) => one.dataset.widget);

test('widgets move with the keyboard, also into the other column and not past the ends', async() => {
    await open(three);
    click(drawer('live_sessions').querySelector('[data-action="moveup"]'));
    await settle();
    assert.equal(server.named('save_layout').length, 0);
    click(drawer('course_grid').querySelector('[data-action="movedown"]'));
    await settle();
    assert.deepEqual([inGrid('main'), inGrid('side')], [['live_sessions'], ['course_grid', 'momentum']]);
    assert.deepEqual(server.named('save_layout')[0].args, {view: 'student', main: ['live_sessions'], side: ['course_grid', 'momentum'], hidden: []});
    assert.equal(document.activeElement.dataset.action, 'movedown');
    assert.equal($('[data-region="savestate"]').hidden, false);
});

test('changes are saved one after the other, and a lost one does not stop the next', async(t) => {
    await open(three);
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const box = drawer('momentum').querySelector('[data-action="togglewidget"]');
    box.checked = false;
    send(box, 'change');
    click(drawer('course_grid').querySelector('[data-action="moveup"]'));
    await settle();
    assert.equal(server.named('save_layout').length, 1);
    assert.equal($('.lsh-column [data-widget="momentum"]').hidden, true);
    server.state = 'ok';
    t.mock.timers.tick(20000);
    await settle();
    badtoast('savefailed');
    assert.deepEqual(server.named('save_layout')[1].args, {view: 'student', main: ['course_grid', 'live_sessions'], side: ['momentum'], hidden: ['momentum']});
});

test('a hidden widget is loaded when it is switched on', async() => {
    await open({side: [['momentum', {}]], slow: ['momentum']});
    const section = $('.lsh-column [data-widget="momentum"]');
    section.dataset.async = '1';
    const box = drawer('momentum').querySelector('[data-action="togglewidget"]');
    send(box, 'change');
    await settle();
    assert.equal(server.named('load_widget').length, 2);
    assert.equal(section.dataset.async, '0');
});

test('the drawer closes with Escape and gives the focus back', async() => {
    await open(three);
    const toggle = $('[data-action="customize"]');
    toggle.checked = true;
    send(toggle, 'change');
    assert.equal($('[data-region="drawer"]').hidden, false);
    key(document.activeElement, 'Escape');
    assert.equal($('[data-region="drawer"]').hidden, true);
    assert.equal(document.activeElement, toggle);
    assert.equal(toggle.checked, false);
});

test('the layout goes back to the default after a question, or says why not', async() => {
    await open(three);
    const reset = $('[data-action="reset"]');
    click(reset);
    await settle();
    seen.questions[0].answer(false);
    await settle();
    assert.equal(server.named('reset_layout').length, 0);
    assert.deepEqual([seen.toasts, seen.exceptions], [[], []]);
    server.state = 'loggedout';
    click(reset);
    await settle();
    seen.questions[1].answer(true);
    await settle();
    badtoast('errorsession');
    server.state = 'ok';
    click(reset);
    await settle();
    seen.questions[2].answer(true);
    await settle();
    assert.deepEqual(seen.went, ['reload']);
});

const RESULT = {kind: 'course', kindlabel: 'Course', title: EVIL, detail: 'p<0.05', url: 'https://moodle.test/course/view.php?id=2'};
const search = (query) => {
    type($('#lsh-q'), query);
    send($('[data-region="searchform"]'), 'submit');
    return settle();
};
const panel = () => $('[data-region="results"]');

test('search: results are text, the shortcut finds the field, Escape closes', async() => {
    await open();
    server.answers({studenthub_search: {results: [RESULT], engine: 'native'}});
    key(document.body, 'k', {ctrlKey: true});
    assert.equal(document.activeElement.id, 'lsh-q');
    await search(' x ');
    assert.equal(server.requests.length, 0, 'One letter is no search');
    await search("  costs $& <b>  ");
    assert.deepEqual(server.named('_search')[0].args, {view: 'student', query: 'costs $& <b>'});
    assert.equal(panel().querySelector('h2').textContent, text('resultsfor', undefined, 'costs $& <b>'));
    assert.equal(panel().querySelector('a').textContent, EVIL);
    assert.ok(panel().textContent.includes('p<0.05'));
    assert.equal(panel().querySelector('img'), null);
    key(panel(), 'Escape');
    assert.equal(panel().hidden, true);
    assert.equal(document.activeElement.id, 'lsh-q');
});

test('search: a slow answer to an earlier search does not replace a later one', async() => {
    await open();
    const waiting = {};
    server.answers({studenthub_search: ({query}) => new Promise((resolve, reject) => {
        waiting[query] = {resolve, reject};
    })});
    await search('first');
    await search('second');
    waiting.second.resolve({results: [], engine: 'native'});
    await settle();
    waiting.first.reject(refusal('errorview'));
    await settle();
    assert.ok(panel().textContent.includes(text('noresults')));
    assert.ok(panel().textContent.includes('second'));
    assert.deepEqual(seen.exceptions, []);
});

for (const [state, message] of [...Object.entries(FAULTS), ['hanging', 'errortimeout']]) {
    test(`search: server "${state}"`, async(t) => {
        await open();
        t.mock.timers.enable({apis: ['setTimeout']});
        server.state = state;
        await search('statistics');
        t.mock.timers.tick(45000);
        await settle();
        badtoast(message);
        assert.equal(panel().hidden, true);
        assert.equal($('#lsh-q').value, 'statistics');
        assert.ok(seen.pending.every((one) => one.done !== false));
    });
}

test('AI answer: the policy is asked for once, and the results do not wait for the answer', async() => {
    await open({ai: true});
    let answer;
    server.answers({
        core_ai_get_policy_status: {status: false}, core_ai_set_policy_status: {success: true},
        studenthub_search: {results: [RESULT], engine: 'native'},
        ask_ai: () => new Promise((resolve) => {
            answer = resolve;
        }),
    });
    $('#lsh-ai').checked = true;
    await search('deadline');
    await search('deadline');
    assert.equal(seen.modals.length, 1);
    assert.equal(server.named('_search').length, 0, 'Nothing is sent before the answer to the policy');
    seen.modals[0].press('save');
    await settle();
    assert.deepEqual(server.named('set_policy').map(({args}) => args), [{contextid: 1}]);
    assert.equal(panel().querySelector('a').textContent, EVIL);
    assert.ok(panel().textContent.includes(text('aiwaiting')));
    answer({success: true, text: EVIL});
    await settle();
    assert.ok(panel().querySelector('.lsh-aianswer').textContent.includes(EVIL));
    assert.equal(panel().querySelector('img'), null);
    await search('another');
    assert.equal(server.named('get_policy').length, 1);
    answer({success: false, text: 'No answer today'});
    await settle();
    assert.ok(panel().querySelector('.alert-warning').textContent.includes('No answer today'));
});

test('AI answer: without the policy the search goes on alone', async() => {
    await open({ai: true});
    server.answers({core_ai_get_policy_status: {status: false}, core_ai_set_policy_status: {success: true},
        studenthub_search: {results: [], engine: 'native'}});
    $('#lsh-ai').checked = true;
    await search('deadline');
    seen.modals[0].press('cancel');
    await settle();
    assert.equal($('#lsh-ai').checked, false);
    assert.equal(server.named('ask_ai').length, 0);
    assert.ok(panel().textContent.includes(text('noresults')), 'The search goes on without it');
});
