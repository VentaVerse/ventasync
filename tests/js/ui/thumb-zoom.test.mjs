import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom } from '../support/mini-dom.mjs';
import { placeZoom, zoomSource, zoomName, mountThumbZoom } from '../../../resources/js/ui/thumb-zoom.js';

const viewport = { width: 1280, height: 800 };
const size = { width: 252, height: 280 };

test('the larger picture opens to the right of the small one, centered on it', () => {
    const spot = placeZoom({ left: 100, right: 186, top: 300, height: 86 }, size, viewport);
    assert.deepEqual(spot, { left: 198, top: 203, flipped: false });
});

test('it flips left when the right has no room, and stays inside the window', () => {
    const spot = placeZoom({ left: 1100, right: 1186, top: 10, height: 86 }, size, viewport);
    assert.equal(spot.flipped, true);
    assert.equal(spot.left, 1100 - 252 - 12);
    assert.equal(spot.top, 8);
    const low = placeZoom({ left: 100, right: 186, top: 760, height: 86 }, size, viewport);
    assert.equal(low.top, 800 - 280 - 8);
});

function picture(document, attrs = {}) {
    const button = document.createElement('button');
    button.className = 'thumb-zoom';
    Object.entries(attrs).forEach(([k, v]) => button.setAttribute(k, v));
    const img = document.createElement('img');
    img.setAttribute('src', '/cache/a-200x200.jpg');
    img.setAttribute('alt', 'Alt words');
    button.append(img);
    document.body.append(button);
    return button;
}

function fire(target, type, extra = {}) {
    const ev = new Event(type, { bubbles: true, cancelable: true });
    Object.assign(ev, extra);
    target.dispatchEvent(ev);
    return ev;
}

test('a larger copy and a caption are read from the button, else from the picture', () => {
    const { document } = installDom();
    const plain = picture(document);
    assert.deepEqual(zoomSource(plain), { small: '/cache/a-200x200.jpg', big: '/cache/a-200x200.jpg' });
    assert.equal(zoomName(plain), 'Alt words');
    const named = picture(document, { 'data-zoom-src': '/cache/a-500x500.jpg', 'data-zoom-name': 'Capo' });
    assert.deepEqual(zoomSource(named), { small: '/cache/a-200x200.jpg', big: '/cache/a-500x500.jpg' });
    assert.equal(zoomName(named), 'Capo');
});

test('hover opens it with the name as text, Escape closes it, a tap toggles it', () => {
    const { document } = installDom();
    const button = picture(document, { 'data-zoom-name': '<b>Capo</b>' });
    const win = { innerWidth: 1280, innerHeight: 800, Image: class { set src(v) { this.loaded = v; } }, requestAnimationFrame: (fn) => fn(), addEventListener() {} };
    const zoom = mountThumbZoom(document, win);
    assert.ok(zoom.box.hidden);

    fire(button.firstElementChild, 'pointerover', { pointerType: 'mouse' });
    assert.equal(zoom.box.hidden, false);
    assert.equal(zoom.current(), button);
    assert.ok(button.classList.contains('is-open'));
    assert.ok(zoom.box.classList.contains('is-on'));
    assert.equal(zoom.box.querySelector('.thumb-zoom__name').textContent, '<b>Capo</b>');

    fire(document.body, 'keydown', { key: 'Escape' });
    assert.ok(zoom.box.hidden);
    assert.equal(zoom.current(), null);

    const tap = fire(button, 'click', { pointerType: 'touch' });
    assert.equal(tap.defaultPrevented, true);
    assert.equal(zoom.current(), button);
    fire(button, 'click', { pointerType: 'touch' });
    assert.equal(zoom.current(), null);

    fire(button, 'pointerover', { pointerType: 'touch' });
    assert.equal(zoom.current(), null, 'a touch never opens it by hovering');
});

test('nothing is mounted on a page with no zoom buttons', () => {
    const { document } = installDom();
    assert.equal(mountThumbZoom(document, {}), null);
});
