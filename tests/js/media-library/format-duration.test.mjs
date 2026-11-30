// The library's length formatter, run with: node --test tests/js/media-library/format-duration.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatDuration } from '../../../resources/js/media-library/files.js';

test('a length reads as the player shows it', () => {
    assert.equal(formatDuration(12000), '0:12');
    assert.equal(formatDuration(400), '0:01');
    assert.equal(formatDuration(245000), '4:05');
    assert.equal(formatDuration(3600000), '1:00:00');
    assert.equal(formatDuration(3723000), '1:02:03');
    assert.equal(formatDuration(36001000), '10:00:01');
});

test('no length for null, 0 or less', () => {
    assert.equal(formatDuration(null), '');
    assert.equal(formatDuration(undefined), '');
    assert.equal(formatDuration(0), '');
    assert.equal(formatDuration(-5), '');
    assert.equal(formatDuration(Number.NaN), '');
});
