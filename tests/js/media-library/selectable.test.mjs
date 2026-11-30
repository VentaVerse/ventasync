// Which library files a view may select, run with: node --test tests/js/media-library/selectable.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { selectable, unindexed } from '../../../resources/js/media-library/files.js';

const loose = { path: 'media/loose.mp4', type: 'video', indexed: false };
const kept = { path: 'media/kept.mp4', type: 'video', indexed: true };
const picture = { path: 'media/front.jpg', type: 'image', indexed: false };
const videos = ['mp4', 'mov', 'webm'];
const pictures = ['jpg', 'jpeg', 'png', 'webp'];
const pick = (file, options) => selectable(file.path, file, options);

test('a video picker refuses an un-indexed video and takes an indexed one', () => {
    assert.equal(pick(loose, { accept: videos }), false);
    assert.equal(pick(kept, { accept: videos }), true);
    assert.equal(pick({ path: 'media/old.MP4', type: 'video' }, { accept: videos }), true, 'no flag, no refusal; the extension in any case');
});

test('a picker keeps to its accept list', () => {
    assert.equal(pick(picture, { accept: pictures }), true);
    assert.equal(pick(kept, { accept: pictures }), false);
    assert.equal(pick(picture, { accept: videos }), false);
    assert.equal(pick(kept, {}), true, 'an empty accept takes anything');
    assert.equal(pick(loose, {}), false, 'but still never an un-indexed video');
});

test('the Media library page selects every listed file, an un-indexed video included', () => {
    assert.equal(pick(loose, { manage: true, accept: pictures }), true);
    assert.equal(pick(kept, { manage: true, accept: pictures }), true);
});

test('only a video with no row is marked not indexed', () => {
    assert.equal(unindexed(loose), true);
    assert.equal(unindexed(kept), false);
    assert.equal(unindexed(picture), false);
    assert.equal(unindexed(null), false);
});
