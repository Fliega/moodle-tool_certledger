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
 * Editor for the design of a document. Lengths are whole tenths of a millimetre; the server checks everything again.
 *
 * @module     tool_certledger/studio
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {markFormAsDirty} from 'core_form/changechecker';

/** Tenths of a millimetre in a point. */
const POINT = 3.5278;

/** What may stick out of the page. */
const BLEED = 30;

/** Fields shown in millimetres. */
const LENGTHS = ['x', 'y', 'width', 'height', 'line'];

const FONTS = {
    sans: 'FreeSans, Helvetica, Arial, sans-serif',
    serif: 'FreeSerif, "Times New Roman", Times, serif',
    mono: 'FreeMono, "Courier New", Courier, monospace',
};

const NEW_ELEMENTS = {
    text: {
        width: 800, height: 100, text: '', font: 'sans', size: 14, bold: false, italic: false, align: 'left', color: '#1d2733',
    },
    image: {width: 400, height: 200, file: ''},
    qr: {width: 300, height: 300},
    box: {width: 600, height: 300, fill: '', line: 5, color: '#1d3c5a'},
};

const byId = id => document.getElementById(`certledger-${id}`);
const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

/**
 * The editor.
 */
class Studio {
    /**
     * Reads the design from the form.
     */
    constructor() {
        this.root = byId('studio');
        this.canvas = byId('canvas');
        this.list = byId('elements');
        this.input = byId('design');
        this.config = JSON.parse(this.root.dataset.config);
        this.design = JSON.parse(this.input.value);
        this.selected = -1;
        this.pointer = null;
        this.listen();
        this.refresh();
        new ResizeObserver(() => this.draw()).observe(this.canvas);
    }

    /**
     * The selected element.
     *
     * @returns {Object|undefined}
     */
    get element() {
        return this.design.elements[this.selected];
    }

    /**
     * Width and height of the page.
     *
     * @returns {Number[]}
     */
    get size() {
        return this.config.formats[this.design.format];
    }

    /**
     * Listens to everything the person can do.
     */
    listen() {
        // Lists use "change", because not every browser and tool sends "input" for them.
        ['input', 'change'].forEach(type => this.root.addEventListener(type, e => {
            if (e.target.matches('select') === (type === 'change')) {
                this.onInput(e.target);
            }
        }));
        this.root.addEventListener('click', e => this.onClick(e.target.closest('button')));
        this.root.addEventListener('keydown', e => {
            // Enter would send the form.
            if (e.key === 'Enter' && e.target.matches('input')) {
                e.preventDefault();
            }
        });
        this.canvas.addEventListener('keydown', e => this.onKey(e));
        this.canvas.addEventListener('pointerdown', e => this.onPointerDown(e));
        // After a preview, which counts as sending the form, the changes are still not saved.
        this.input.form.addEventListener('submit', e => {
            if (this.changed && e.submitter?.formTarget === '_blank') {
                setTimeout(() => markFormAsDirty(this.input.form));
            }
        });
    }

    /**
     * Stores the design in the form and shows it.
     */
    change() {
        this.input.value = JSON.stringify(this.design);
        this.changed = true;
        markFormAsDirty(this.input.form);
        this.refresh();
    }

    /**
     * Shows everything.
     */
    refresh() {
        byId('format').value = this.design.format;
        byId('bgcolor').value = this.design.background.color;
        byId('bgimage').value = this.design.background.image;
        this.list.replaceChildren(...this.design.elements.map((element, index) => {
            const label = this.config.labels[element.type];
            const detail = element.text || element.file;
            return new Option(detail ? `${label}: ${detail.substring(0, 40)}` : label, index, false, index === this.selected);
        }));
        this.showProperties();
        this.draw();
    }

    /**
     * Shows the properties of the selected element.
     */
    showProperties() {
        const element = this.element;
        byId('commands').hidden = !element;
        byId('properties').querySelectorAll('[data-types]').forEach(wrapper => {
            wrapper.hidden = !element || !wrapper.dataset.types.split(' ').includes(element.type);
            const field = wrapper.querySelector('[data-field]');
            // The field in use stays as it is typed.
            if (!wrapper.hidden && field !== this.typing) {
                this.showValue(field, element);
            }
        });
    }

    /**
     * Shows one property.
     *
     * @param {HTMLElement} field
     * @param {Object} element
     */
    showValue(field, element) {
        const name = field.dataset.field;
        if (name === 'filled') {
            field.checked = element.fill !== '';
        } else if (field.type === 'checkbox') {
            field.checked = element[name];
        } else if (LENGTHS.includes(name)) {
            field.value = element[name] / 10;
        } else {
            field.value = element[name] || (name === 'fill' ? '#ffffff' : '');
        }
    }

    /**
     * Draws the page.
     */
    draw() {
        const [width, height] = this.size;
        this.canvas.style.aspectRatio = `${width} / ${height}`;
        this.canvas.style.backgroundColor = this.design.background.color;
        this.scale = this.canvas.clientWidth / width;
        const nodes = this.design.elements.map((element, index) => this.node(element, index));
        const image = this.design.background.image;
        if (image) {
            const background = document.createElement('div');
            background.className = 'certledger-background';
            background.style.backgroundImage = this.imageUrl(image);
            nodes.unshift(background);
        }
        if (this.element) {
            const {x, y, width: right, height: bottom} = this.element;
            const handle = document.createElement('div');
            handle.className = 'certledger-handle';
            handle.style.left = `${(x + right) * this.scale - 7}px`;
            handle.style.top = `${(y + bottom) * this.scale - 7}px`;
            nodes.push(handle);
        }
        this.canvas.replaceChildren(...nodes);
    }

    /**
     * An image for CSS.
     *
     * @param {String} name
     * @returns {String}
     */
    imageUrl(name) {
        return `url(${JSON.stringify(this.config.images[name] ?? '')})`;
    }

    /**
     * Draws an element.
     *
     * @param {Object} element
     * @param {Number} index
     * @returns {HTMLElement}
     */
    node(element, index) {
        const node = document.createElement('div');
        node.dataset.index = index;
        node.className = `certledger-${element.type}`;
        node.classList.toggle('certledger-selected', index === this.selected);
        const style = {};
        ['x', 'y', 'width', 'height'].forEach(key => {
            style[{x: 'left', y: 'top'}[key] ?? key] = `${element[key] * this.scale}px`;
        });
        if (element.type === 'text') {
            node.textContent = element.text.replace(/\{[a-z]+\}/g, field => this.config.values[field] ?? field);
            Object.assign(style, {
                fontFamily: FONTS[element.font],
                fontSize: `${element.size * POINT * this.scale}px`,
                fontWeight: element.bold ? 'bold' : 'normal',
                fontStyle: element.italic ? 'italic' : 'normal',
                textAlign: element.align,
                color: element.color,
            });
        } else if (element.type === 'image') {
            style.backgroundImage = this.imageUrl(element.file);
        } else if (element.type === 'box') {
            style.background = element.fill || 'none';
            style.border = `${element.line * this.scale}px solid ${element.color}`;
        }
        Object.assign(node.style, style);
        if (element.type === 'text') {
            this.fit(node, element);
        }
        return node;
    }

    /**
     * Makes the font smaller until the text fits, as the PDF does.
     *
     * @param {HTMLElement} node
     * @param {Object} element
     */
    fit(node, element) {
        this.canvas.append(node);
        for (let size = element.size; size > 4 && node.scrollHeight > node.clientHeight + 1; size--) {
            node.style.fontSize = `${(size - 1) * POINT * this.scale}px`;
        }
    }

    /**
     * A field was changed.
     *
     * @param {HTMLElement} target
     */
    onInput(target) {
        if (target === this.list) {
            this.select(Number(target.value));
        } else if (target === byId('format')) {
            this.setFormat(target.value);
        } else if (target === byId('bgcolor')) {
            this.design.background.color = target.value;
            this.change();
        } else if (target === byId('bgimage')) {
            this.design.background.image = target.value;
            this.change();
        } else if (target.dataset.field && this.element && target.validity.valid && (target.value || target.type !== 'number')) {
            this.typing = target;
            this.setProperty(target.dataset.field, target);
            this.typing = null;
        }
    }

    /**
     * Changes a property of the selected element.
     *
     * @param {String} name
     * @param {HTMLElement} field
     */
    setProperty(name, field) {
        const element = this.element;
        if (name === 'filled') {
            element.fill = field.checked ? byId('fill').value : '';
        } else if (field.type === 'checkbox') {
            element[name] = field.checked;
        } else if (field.type === 'number') {
            element[name] = Math.round(Number(field.value) * (LENGTHS.includes(name) ? 10 : 1));
        } else {
            element[name] = field.value;
        }
        if (element.type === 'qr') {
            element.height = element.width;
        }
        this.change();
    }

    /**
     * Changes the format. Everything moves and shrinks or grows with the page.
     *
     * @param {String} format
     */
    setFormat(format) {
        const [oldWidth, oldHeight] = this.size;
        this.design.format = format;
        const [width, height] = this.size;
        const horizontal = width / oldWidth;
        const vertical = height / oldHeight;
        const both = Math.min(horizontal, vertical);
        this.design.elements.forEach(element => {
            element.x = Math.max(-BLEED, Math.round(element.x * horizontal));
            element.y = Math.max(-BLEED, Math.round(element.y * vertical));
            element.width = clamp(Math.round(element.width * (element.type === 'qr' ? both : horizontal)), 1, 3100);
            element.height = element.type === 'qr' ? element.width : clamp(Math.round(element.height * vertical), 1, 3100);
            if (element.type === 'text') {
                element.size = clamp(Math.round(element.size * both), 4, 200);
            } else if (element.type === 'box') {
                element.line = clamp(Math.round(element.line * both), Math.min(element.line, 1), 200);
            }
        });
        this.change();
    }

    /**
     * A button was pressed.
     *
     * @param {HTMLElement|null} button
     */
    onClick(button) {
        const {add, command, insert} = button?.dataset ?? {};
        if (add) {
            this.add(this.fitted({type: add, x: 100, y: 100, ...NEW_ELEMENTS[add]}));
        } else if (insert) {
            const field = byId('text');
            field.setRangeText(insert, field.selectionStart, field.selectionEnd, 'end');
            this.setProperty('text', field);
            field.focus();
        } else if (command) {
            this.run(command);
        }
    }

    /**
     * Makes a new element small enough for the page.
     *
     * @param {Object} element
     * @returns {Object}
     */
    fitted(element) {
        const [width, height] = this.size;
        element.width = Math.min(element.width, width - 200);
        element.height = element.type === 'qr' ? element.width : Math.min(element.height, height - 200);
        return element;
    }

    /**
     * Adds an element in front of the others and selects it.
     *
     * @param {Object} element
     */
    add(element) {
        if (element.type === 'image' && !element.file) {
            element.file = Object.keys(this.config.images)[0];
        }
        if (element.type === 'text' && !element.text) {
            element.text = this.config.labels.text;
        }
        this.selected = this.design.elements.push(element) - 1;
        this.change();
    }

    /**
     * Runs a command.
     *
     * @param {String} command
     */
    run(command) {
        const elements = this.design.elements;
        if (command === 'default') {
            this.design = structuredClone(this.config.defaults[this.design.format]);
            this.selected = -1;
        } else if (command === 'duplicate') {
            // As large as the original, also if that fills the page.
            const {x, y} = this.element;
            this.add({...this.element});
            this.moveTo(x + 50, y + 50);
        } else if (command === 'delete') {
            elements.splice(this.selected, 1);
            this.selected = -1;
            this.list.focus();
        } else {
            const target = clamp(this.selected + (command === 'forward' ? 1 : -1), 0, elements.length - 1);
            elements.splice(target, 0, ...elements.splice(this.selected, 1));
            this.selected = target;
        }
        this.change();
    }

    /**
     * Selects an element.
     *
     * @param {Number} index
     */
    select(index) {
        this.selected = index;
        this.refresh();
    }

    /**
     * Moves the selected element with the arrow keys.
     *
     * @param {KeyboardEvent} e
     */
    onKey(e) {
        const direction = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[e.key];
        if (!direction || !this.element) {
            return;
        }
        e.preventDefault();
        const step = e.shiftKey ? 1 : 10;
        this.moveTo(this.element.x + direction[0] * step, this.element.y + direction[1] * step);
        this.change();
    }

    /**
     * Moves the selected element, but not off the page.
     *
     * @param {Number} x
     * @param {Number} y
     */
    moveTo(x, y) {
        const [width, height] = this.size;
        this.element.x = clamp(Math.round(x), -BLEED, width - 10);
        this.element.y = clamp(Math.round(y), -BLEED, height - 10);
    }

    /**
     * Selects an element, and moves it or changes its size until the button is released.
     *
     * @param {PointerEvent} e
     */
    onPointerDown(e) {
        // Only the main button and one finger at a time: a second one would take over the element of the first.
        if (e.button || this.pointer !== null) {
            return;
        }
        const resize = e.target.classList.contains('certledger-handle');
        const index = Number(e.target.dataset.index ?? -1);
        if (!resize && index !== this.selected) {
            this.selected = index;
            this.refresh();
        }
        if (!this.element) {
            return;
        }
        const start = {...this.element};
        const move = event => {
            if (event.pointerId !== this.pointer) {
                return;
            }
            const x = (event.clientX - e.clientX) / this.scale;
            const y = (event.clientY - e.clientY) / this.scale;
            if (resize) {
                this.element.width = clamp(Math.round(start.width + x), 10, 3100);
                this.element.height = start.type === 'qr' ? this.element.width : clamp(Math.round(start.height + y), 10, 3100);
            } else {
                this.moveTo(start.x + x, start.y + y);
            }
            this.change();
        };
        const stop = event => {
            if (event.pointerId !== this.pointer) {
                return;
            }
            this.pointer = null;
            this.canvas.removeEventListener('pointermove', move);
            this.canvas.removeEventListener('pointerup', stop);
            this.canvas.removeEventListener('pointercancel', stop);
        };
        this.pointer = e.pointerId;
        this.canvas.setPointerCapture(e.pointerId);
        this.canvas.addEventListener('pointermove', move);
        this.canvas.addEventListener('pointerup', stop);
        this.canvas.addEventListener('pointercancel', stop);
    }
}

/**
 * Starts the editor.
 */
export const init = () => {
    new Studio();
};
