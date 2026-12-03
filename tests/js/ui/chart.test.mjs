import { test } from 'node:test';
import assert from 'node:assert/strict';
import { barSlots } from '../../../resources/js/ui/chart.js';

function close(a, b) {
    assert.ok(Math.abs(a - b) < 1e-9, `${a} is not ${b}`);
}

test('one series is one centered bar', () => {
    const { size, starts } = barSlots(1, 100, 48);
    close(size, 0.48);
    close(starts[0], -0.24);
});

test('three series stand side by side, left to right, without overlapping', () => {
    const { size, starts } = barSlots(3, 200, 48);
    assert.equal(starts.length, 3);
    assert.ok(starts[0] < starts[1] && starts[1] < starts[2]);
    assert.ok(starts[0] + size <= starts[1] + 1e-9, 'the first ends before the second starts');
    assert.ok(starts[1] + size <= starts[2] + 1e-9, 'the second ends before the third starts');
    close(starts[0] + starts[2] + size, 0);
});

test('two series group too, centered on the label', () => {
    const { size, starts } = barSlots(2, 200, 48);
    assert.ok(starts[0] + size <= starts[1] + 1e-9);
    close(starts[0] + starts[1] + size, 0);
});

test('a bar is never wider than the cap', () => {
    const { size } = barSlots(3, 1000, 48);
    assert.ok(size * 1000 <= 48 + 1e-9);
});
