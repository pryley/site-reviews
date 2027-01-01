const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadTextControls } = require('./harness.js');

// a textarea setting saved as one line, a textarea setting and a text setting as SettingField builds them
const HTML = `
<form id="settings">
<div class="glsr-text-control glsr-text-control--single-line">
    <textarea id="subject" rows="1">Hello </textarea>
    <div class="glsr-text-control__toolbar">
        <select><option value="">Insert a tag</option><option value="site_title">site_title</option></select>
        <button type="button" class="button glsr-text-control__reset" data-default="The subject" data-tooltip="subject-reset-tooltip"></button>
        <span class="glsr-tooltip" id="subject-reset-tooltip" popover="manual" role="tooltip">Reset value to default</span>
    </div>
</div>
<div class="glsr-text-control">
    <textarea id="content">One two</textarea>
    <div class="glsr-text-control__toolbar">
        <select><option value="">Insert a tag</option><option value="site_url">site_url</option></select>
        <button type="button" class="button glsr-text-control__reset" data-default="The content"></button>
    </div>
</div>
<div class="glsr-text-control regular-text">
    <input type="text" id="format" value="d/m/Y" />
    <button type="button" class="button glsr-text-control__reset" data-default="F j, Y"></button>
</div>
<button type="submit" name="save" value="1">Save</button>
</form>`;

const control = (window, id) => {
    const field = window.document.getElementById(id);
    const root = field.closest('.glsr-text-control');
    return { field, reset: root.querySelector('button'), select: root.querySelector('select') };
};

const insert = (window, select, tag) => {
    select.value = tag;
    select.dispatchEvent(new window.Event('change', { bubbles: true }))
};

test('the tag select inserts its tag at the cursor of a one-line textarea', () => {
    const { window } = loadTextControls({ html: HTML });
    const { field, select } = control(window, 'subject');
    field.setSelectionRange(6, 6)
    insert(window, select, 'site_title')
    assert.equal(field.value, 'Hello {site_title}')
    assert.equal(select.value, '') // "Insert a tag" shows again
    assert.equal(window.document.activeElement, field)
});

test('the tag select replaces the selected text of a textarea setting', () => {
    const { window } = loadTextControls({ html: HTML });
    const { field, select } = control(window, 'content');
    field.setSelectionRange(4, 7)
    insert(window, select, 'site_url')
    assert.equal(field.value, 'One {site_url}')
    assert.equal(control(window, 'subject').field.value, 'Hello ')
});

test('the reset button writes the default of its setting', () => {
    const { window } = loadTextControls({ html: HTML });
    const { field, reset } = control(window, 'subject');
    reset.click()
    assert.equal(field.value, 'The subject')
    assert.equal(control(window, 'content').field.value, 'One two')
});

test('the reset button writes the default of an input', () => {
    const { window } = loadTextControls({ html: HTML });
    const { field, reset } = control(window, 'format');
    reset.click()
    assert.equal(field.value, 'F j, Y')
    assert.equal(window.document.activeElement, field)
});

test('a one-line textarea joins the lines of pasted text and a textarea setting keeps them', () => {
    const { window } = loadTextControls({ html: HTML });
    const paste = field => {
        const ev = new window.InputEvent('beforeinput', { bubbles: true, cancelable: true, data: 'one\r\n  two\nthree', inputType: 'insertFromPaste' });
        field.setSelectionRange(field.value.length, field.value.length)
        field.dispatchEvent(ev)
        return ev.defaultPrevented;
    };
    const subject = control(window, 'subject').field;
    assert.equal(paste(subject), true)
    assert.equal(subject.value, 'Hello one two three')
    assert.equal(paste(control(window, 'content').field), false)
});

test('Enter in a one-line textarea submits the form and adds no line', () => {
    const { window } = loadTextControls({ html: HTML });
    const { field } = control(window, 'subject');
    let submitted = 0;
    let submitter;
    window.document.getElementById('settings').addEventListener('submit', ev => {
        ev.preventDefault()
        submitted++
        submitter = ev.submitter?.name;
    })
    const enter = new window.KeyboardEvent('keydown', { bubbles: true, cancelable: true, key: 'Enter' });
    const lineBreak = new window.InputEvent('beforeinput', { bubbles: true, cancelable: true, inputType: 'insertLineBreak' });
    field.dispatchEvent(enter)
    field.dispatchEvent(lineBreak)
    assert.equal(enter.defaultPrevented, true)
    assert.equal(lineBreak.defaultPrevented, true)
    assert.equal(submitted, 1)
    assert.equal(submitter, 'save') // as Enter in a text input does
    assert.equal(field.value, 'Hello ')
    const inContent = new window.KeyboardEvent('keydown', { bubbles: true, cancelable: true, key: 'Enter' });
    control(window, 'content').field.dispatchEvent(inContent)
    assert.equal(inContent.defaultPrevented, false)
});

test('the reset button shows its tooltip on a screen without the admin bundle', () => {
    const { window } = loadTextControls({ html: HTML });
    const { reset } = control(window, 'subject');
    reset.focus()
    assert.ok('open' in window.document.getElementById('subject-reset-tooltip').dataset)
});
