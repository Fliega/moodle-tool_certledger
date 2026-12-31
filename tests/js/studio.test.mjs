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
 * The editor for certificates: what is drawn, moved and typed, and that the server accepts what is stored.
 *
 * @module     tool_certledger/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import * as dom from './kit/dom.mjs';
import {choose, key, load, modules, page, send, settle, stub, template, type} from './kit/moodle.mjs';

const FORMATS = {a4landscape: [2970, 2100], a4portrait: [2100, 2970], cr80: [856, 540]};
const IMAGES = {'logo.png': 'https://moodle.test/logo.png', 'A & B "seal".png': 'https://moodle.test/seal.png?a=1&b=2'};

/** The limits of number fields, which the page of these tests does not check by itself. */
Object.defineProperty(dom.Element.prototype, 'validity', {
    configurable: true,
    get() {
        const limit = (name, otherwise) => (this.hasAttribute(name) ? Number(this.getAttribute(name)) : otherwise);
        const value = Number(this.value);
        return {valid: this.type !== 'number' || (value >= limit('min', -Infinity) && value <= limit('max', Infinity))};
    },
});

/** Entries of a list, as a browser makes them. */
globalThis.Option = function(label, value, selected, chosen) {
    const option = document.createElement('option');
    option.textContent = label;
    option.setAttribute('value', value);
    option.chosen = chosen;
    return option;
};

const title = (more = {}) => ({
    type: 'text', x: 250, y: 250, width: 2470, height: 180, text: 'Certificate', font: 'serif', size: 38, bold: true, italic: false,
    align: 'center', color: '#1d3c5a', ...more,
});
const frame = (more = {}) => ({type: 'box', x: 0, y: 0, width: 2970, height: 2100, fill: '', line: 12, color: '#1d3c5a', ...more});
const code = (more = {}) => ({type: 'qr', x: 2360, y: 1430, width: 360, height: 360, ...more});

/**
 * Checks a design as the server does.
 *
 * @param {Object} design
 */
const accepted = ({format, background, elements}) => {
    const number = (element, name, min, max) => assert.ok(
        Number.isInteger(element[name]) && element[name] >= min && element[name] <= max,
        `${element.type}: ${name} is ${element[name]}`
    );
    assert.ok(format in FORMATS);
    assert.match(background.color, /^#[0-9a-f]{6}$/);
    elements.forEach((element) => {
        number(element, 'x', -30, 3100);
        number(element, 'y', -30, 3100);
        number(element, 'width', 1, 3100);
        number(element, 'height', 1, 3100);
        if (element.type === 'text') {
            number(element, 'size', 4, 200);
        } else if (element.type === 'box') {
            number(element, 'line', 0, 200);
        } else if (element.type === 'qr') {
            assert.equal(element.width, element.height);
        } else {
            assert.ok(element.file in IMAGES);
        }
    });
};

/**
 * Opens the editor. One pixel on the screen is two tenths of a millimetre.
 *
 * @param {Object[]} elements
 * @param {Object} [more]
 * @returns {Promise<Object>}
 */
const open = async(elements = [], {format = 'a4landscape', images = IMAGES} = {}) => {
    const blank = {format, background: {color: '#ffffff', image: ''}, elements, images: []};
    const config = JSON.stringify({
        formats: FORMATS,
        images,
        labels: {text: 'Text', image: 'Image', qr: 'QR code', box: 'Box'},
        values: {'{recipient}': '<b>Ann</b> & Co', '{code}': '0000'},
        defaults: Object.fromEntries(Object.keys(FORMATS).map((name) => [name, {...blank, format: name, elements: [title()]}])),
    });
    const list = (values) => values.map((value) => ({value, label: value}));
    page(`<form>${template('studio', {
        config, formats: list(Object.keys(FORMATS)), fonts: list(['sans', 'serif', 'mono']), aligns: list(['left', 'center', 'right']),
        images: Object.keys(images), fields: ['{recipient}', '{code}'],
    })}<input type="hidden" id="certledger-design"><button id="save">Save</button><button id="preview">Preview</button></form>`);
    const dirty = [];
    stub('core_form/changechecker', {markFormAsDirty: (form) => dirty.push(form)});
    const byId = (id) => document.getElementById(`certledger-${id}`);
    byId('design').value = JSON.stringify(blank);
    byId('canvas').box = {left: 0, top: 0, width: FORMATS[format][0] / 2, height: FORMATS[format][1] / 2};
    (await load('studio')).init();
    const stored = () => {
        const design = JSON.parse(byId('design').value);
        accepted(design);
        return design;
    };
    const node = (index) => byId('canvas').querySelector(`[data-index="${index}"]`);
    const pointer = (target, name, x, y, options = {}) => send(target, `pointer${name}`, {
        clientX: x, clientY: y, pointerId: 1, button: 0, ...options,
    });
    return {
        byId, dirty, stored, node, pointer,
        press: (name, value) => document.querySelector(`[data-${name}="${value}"]`).click(),
        select: (index) => choose(byId('elements'), String(index)),
        element: (index) => stored().elements[index],
    };
};

for (const name of modules()) {
    test(`${name} loads and can be started`, async() => {
        page();
        stub('core_form/changechecker', {markFormAsDirty: () => undefined});
        assert.equal(typeof (await load(name)).init, 'function');
    });
}

test('Opening a design changes nothing and shows names as text', async() => {
    const {byId, dirty, node} = await open([frame(), title({text: '{recipient}: {unknown} <img src=x onerror=alert(1)>'})]);
    assert.equal(node(1).textContent, '<b>Ann</b> & Co: {unknown} <img src=x onerror=alert(1)>');
    assert.equal(byId('canvas').querySelector('img, b'), null);
    assert.deepEqual([...byId('elements').options].map((option) => option.textContent), [
        'Box', 'Text: {recipient}: {unknown} <img src=x onerro',
    ]);
    assert.equal(dirty.length, 0);
    assert.equal(byId('commands').hidden, true);
});

test('Only the fields of the chosen element are shown, in millimetres', async() => {
    const {byId, select} = await open([title({x: 205}), code(), frame({fill: '#aabbcc'})]);
    const shown = () => [...byId('properties').querySelectorAll('[data-types]')].filter((one) => !one.hidden)
        .map((one) => one.querySelector('[data-field]').dataset.field);
    select(0);
    assert.equal(Number(byId('x').value), 20.5);
    assert.ok(shown().includes('text') && shown().includes('size') && !shown().includes('line'));
    select(1);
    assert.deepEqual(shown(), ['x', 'y', 'width']);
    select(2);
    assert.equal(byId('filled').checked, true);
    assert.equal(byId('fill').value, '#aabbcc');
    assert.ok(!shown().includes('text'));
});

test('Typing is stored at once and does not disturb the field', async() => {
    const {byId, dirty, element, node, select} = await open([title()]);
    select(0);
    type(byId('text'), 'Awarded to <{recipient}> & "others"');
    assert.equal(element(0).text, 'Awarded to <{recipient}> & "others"');
    assert.equal(node(0).textContent, 'Awarded to <<b>Ann</b> & Co> & "others"');
    type(byId('width'), '100.04');
    assert.equal(byId('width').value, '100.04');
    assert.equal(element(0).width, 1000);
    byId('italic').click();
    assert.equal(element(0).italic, true);
    choose(byId('align'), 'right');
    assert.equal(element(0).align, 'right');
    assert.ok(dirty.length >= 4);
});

test('A number that is not possible keeps the last good one', async() => {
    const {byId, element, select} = await open([title()]);
    select(0);
    for (const [field, value] of [['width', ''], ['width', '0'], ['width', '999'], ['size', '3'], ['x', '-4'], ['size', '201']]) {
        type(byId(field), value);
    }
    assert.deepEqual([element(0).width, element(0).size, element(0).x], [2470, 38, 250]);
});

test('A field goes where the cursor is, in place of what is marked', async() => {
    const {byId, element, press, select} = await open([title({text: 'For NAME today'})]);
    select(0);
    byId('text').setSelectionRange(4, 8);
    press('insert', '{recipient}');
    assert.equal(element(0).text, 'For {recipient} today');
    assert.equal(document.activeElement, byId('text'));
});

test('New elements fit the page, on a card as well', async() => {
    const {element, press, stored} = await open([], {format: 'cr80'});
    ['text', 'image', 'qr', 'box'].forEach((name) => press('add', name));
    stored().elements.forEach(({x, y, width, height, type: name}) => {
        assert.ok(x + width <= 856 && y + height <= 540, name);
    });
    assert.equal(element(0).text, 'Text');
    assert.equal(element(1).file, 'logo.png');
});

test('Without an image, none can be added', async() => {
    const {byId, press} = await open([], {images: {}});
    press('add', 'image');
    assert.deepEqual(JSON.parse(byId('design').value).elements, []);
});

test('A copy is as large as the original', async() => {
    const {element, press, select, stored} = await open([frame(), title({width: 2900})]);
    select(0);
    press('command', 'duplicate');
    assert.deepEqual(element(2), frame({x: 50, y: 50}));
    select(1);
    press('command', 'duplicate');
    assert.equal(element(3).width, 2900);
    assert.equal(stored().elements.length, 4);
    assert.deepEqual(element(0), frame());
});

test('Copies of copies stay on the page', async() => {
    const {press, select, stored} = await open([code({x: 2900, y: 2000})]);
    select(0);
    for (let count = 0; count < 20; count++) {
        press('command', 'duplicate');
    }
    stored().elements.forEach(({x, y}) => assert.ok(x < 2970 && y < 2100, `${x}, ${y}`));
});

test('Order, and deleting the chosen one', async() => {
    const {byId, press, select, stored} = await open([title({text: 'a'}), title({text: 'b'}), title({text: 'c'})]);
    const order = () => stored().elements.map((element) => element.text).join('');
    select(0);
    press('command', 'forward');
    assert.equal(order(), 'bac');
    press('command', 'forward');
    press('command', 'forward');
    assert.equal(order(), 'bca');
    press('command', 'backward');
    assert.equal(order(), 'bac');
    press('command', 'delete');
    assert.equal(order(), 'bc');
    assert.equal(byId('commands').hidden, true);
    assert.equal(document.activeElement, byId('elements'));
    // Without a choice, the keyboard moves nothing.
    key(byId('canvas'), 'ArrowLeft');
    assert.equal(order(), 'bc');
});

test('Arrow keys move by a millimetre, with Shift by a tenth, and stop at the edge', async() => {
    const {byId, element, select} = await open([title({x: -25, y: 100})]);
    select(0);
    assert.equal(key(byId('canvas'), 'ArrowDown'), false);
    key(byId('canvas'), 'ArrowRight', {shiftKey: true});
    assert.deepEqual([element(0).x, element(0).y], [-24, 110]);
    key(byId('canvas'), 'ArrowLeft');
    key(byId('canvas'), 'ArrowLeft');
    assert.equal(element(0).x, -30);
    assert.equal(key(byId('canvas'), 'Tab'), true);
});

test('Dragging moves an element, and the handle changes its size', async() => {
    const {byId, element, node, pointer} = await open([title(), code()]);
    pointer(node(1), 'down', 1200, 800);
    pointer(byId('canvas'), 'move', 1100, 790);
    pointer(byId('canvas'), 'up', 1100, 790);
    assert.deepEqual([element(1).x, element(1).y], [2160, 1410]);
    pointer(byId('canvas'), 'move', 100, 100);
    assert.equal(element(1).x, 2160);

    pointer(byId('canvas').querySelector('.certledger-handle'), 'down', 0, 0);
    pointer(byId('canvas'), 'move', 20, 500);
    pointer(byId('canvas'), 'cancel', 20, 500);
    assert.deepEqual([element(1).width, element(1).height], [400, 400]);
    pointer(byId('canvas').querySelector('.certledger-handle'), 'down', 0, 0);
    pointer(byId('canvas'), 'move', -9000, 0);
    pointer(byId('canvas'), 'up', -9000, 0);
    assert.equal(element(1).width, 10);
});

test('A second finger does not take over the element of the first', async() => {
    const {byId, element, node, pointer} = await open([title(), code()]);
    pointer(node(0), 'down', 200, 200);
    pointer(node(1), 'down', 1200, 800, {pointerId: 2});
    pointer(byId('canvas'), 'move', 1250, 800, {pointerId: 2});
    pointer(byId('canvas'), 'move', 210, 200);
    pointer(byId('canvas'), 'up', 1250, 800, {pointerId: 2});
    pointer(byId('canvas'), 'move', 220, 200);
    pointer(byId('canvas'), 'up', 220, 200);
    assert.deepEqual([element(0).x, element(0).y], [290, 250]);
    assert.deepEqual([element(1).x, element(1).y], [2360, 1430]);
    // Afterwards the other one can be moved.
    pointer(node(1), 'down', 0, 0, {pointerId: 3});
    pointer(byId('canvas'), 'move', -10, 0, {pointerId: 3});
    assert.equal(element(1).x, 2340);
});

test('The menu of the right button does not leave an element at the pointer', async() => {
    const {byId, node, pointer} = await open([title()]);
    const before = byId('design').value;
    pointer(node(0), 'down', 200, 200, {button: 2});
    pointer(byId('canvas'), 'move', 400, 400, {button: -1});
    assert.equal(byId('design').value, before);
});

test('Another format takes everything along, there and back', async() => {
    const {byId, stored} = await open([frame({line: 1}), title(), code(), frame({line: 0})]);
    choose(byId('format'), 'cr80');
    const card = stored();
    assert.equal(card.format, 'cr80');
    assert.deepEqual([card.elements[0].width, card.elements[0].height], [856, 540]);
    assert.deepEqual([card.elements[0].line, card.elements[3].line], [1, 0]);
    card.elements.forEach(({x, y}) => assert.ok(x < 856 && y < 540));
    choose(byId('format'), 'a4portrait');
    assert.deepEqual([stored().elements[0].width, stored().elements[0].height], [2100, 2970]);
});

test('Starting again gives a fresh default each time', async() => {
    const {byId, element, press, select} = await open([code()]);
    press('command', 'default');
    select(0);
    type(byId('text'), 'Changed');
    press('command', 'default');
    assert.equal(element(0).text, 'Certificate');
    assert.equal(byId('elements').options.length, 1);
});

test('A box can be filled and emptied again', async() => {
    const {byId, element, select} = await open([frame()]);
    select(0);
    byId('filled').click();
    assert.equal(element(0).fill, '#ffffff');
    type(byId('fill'), '#ffcc00');
    assert.equal(element(0).fill, '#ffcc00');
    byId('filled').click();
    assert.equal(element(0).fill, '');
});

test('The name of an image cannot leave its place in the style', async() => {
    const {byId, node, stored} = await open([{type: 'image', x: 0, y: 0, width: 400, height: 200, file: 'A & B "seal".png'}]);
    assert.equal(node(0).style.backgroundImage, 'url("https://moodle.test/seal.png?a=1&b=2")');
    choose(byId('bgimage'), 'A & B "seal".png');
    assert.equal(stored().background.image, 'A & B "seal".png');
    assert.ok(byId('canvas').querySelector('.certledger-background'));
});

test('Enter in a field does not send the form, but makes a new line in the text', async() => {
    const {byId, select} = await open([title()]);
    select(0);
    assert.equal(key(byId('x'), 'Enter'), false);
    assert.equal(key(byId('text'), 'Enter'), true);
});

test('After a preview, leaving the page still warns; after saving, it does not', async() => {
    const {byId, dirty, select} = await open([title()]);
    const [save, preview] = ['save', 'preview'].map((id) => document.getElementById(id));
    preview.formTarget = '_blank';
    const wait = () => new Promise((resolve) => {
        setTimeout(resolve, 5);
    });
    preview.click();
    await wait();
    assert.equal(dirty.length, 0);
    select(0);
    type(byId('text'), 'Changed');
    const before = dirty.length;
    save.click();
    await wait();
    assert.equal(dirty.length, before);
    preview.click();
    await wait();
    await settle();
    assert.equal(dirty.length, before + 1);
});
