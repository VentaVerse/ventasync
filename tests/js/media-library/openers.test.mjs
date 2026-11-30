import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';

const { document } = installDom();

// The library's field script and the admin UI kit both reach the library through the kit's
// media-fields.js, so a page that loads both wires each opener once.
const { createMediaPicker } = await import('../../../resources/js/media-library/picker.js');
await import('../../../resources/js/ui/media-fields.js');

const config = document.createElement('script');
config.setAttribute('type', 'application/json');
config.setAttribute('id', 'media-library-config');
config.textContent = '{}';
document.body.append(config);

const field = document.createElement('div');
field.setAttribute('data-image-field', '');
const input = document.createElement('input');
input.setAttribute('data-image-path', '');
const choose = document.createElement('button');
choose.setAttribute('data-media-pick', 'field');
field.append(input, choose);
document.body.append(field);

document.dispatchEvent(new Event('DOMContentLoaded'));

test('one click on an image field opens the library once', () => {
    const opened = [];
    window.MediaLibrary = { open: (options) => { opened.push(options); return { close() {} }; } };
    document.dispatchEvent(new CustomEvent('media:ready', { detail: window.MediaLibrary }));

    choose.click();

    assert.equal(opened.length, 1);
    assert.equal(opened[0].mode, 'single');
});

test('the picker field and the kit share one way in', () => {
    const opened = [];
    window.MediaLibrary = { open: (options) => { opened.push(options); return { close() {} }; } };
    const picker = createMediaPicker({ mode: 'single', kind: 'brands' });
    picker.$el = { dispatchEvent() {}, closest: () => null };

    picker.show(null);

    assert.equal(opened.length, 1);
});
