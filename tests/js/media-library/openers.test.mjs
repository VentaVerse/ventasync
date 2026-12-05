import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';

const { document } = installDom();

// The library's field script reaches the library through the kit's media-fields.js.
const { createMediaPicker } = await import('../../../resources/js/media-library/picker.js');
await import('../../../resources/js/ui/media-fields.js');

const config = document.createElement('script');
config.setAttribute('type', 'application/json');
config.setAttribute('id', 'media-library-config');
config.textContent = '{}';
document.body.append(config);

test('the picker field and the kit share one way in', () => {
    const opened = [];
    window.MediaLibrary = { open: (options) => { opened.push(options); return { close() {} }; } };
    const picker = createMediaPicker({ mode: 'single', kind: 'brands' });
    picker.$el = { dispatchEvent() {}, closest: () => null };

    picker.show(null);

    assert.equal(opened.length, 1);
});
