import { test } from 'node:test';
import assert from 'node:assert/strict';
import { normalize, matches, search } from '../../../resources/js/ui/settings.js';

const items = [
    { label: 'General', line: 'Your business details and time zone.', keywords: 'store name address' },
    { label: 'Email', line: 'The mail server and who email comes from.', keywords: ['smtp', 'sender'] },
    { label: 'Email templates', line: 'The words in each email the store sends.', keywords: '' },
    { label: 'Scheduled tasks', line: 'The jobs that run on their own.', keywords: 'cron schedule' },
    { label: 'Payments', line: 'In Extensions', keywords: 'gateway' },
];

test('normalize lowers case, folds spaces and drops accents', () => {
    assert.equal(normalize('  Café   SMTP '), 'cafe smtp');
    assert.equal(normalize(null), '');
});

test('a word matches the start of a word in the label, line or keywords', () => {
    assert.ok(matches(items[1], 'smtp'));
    assert.ok(matches(items[0], 'time'));
    assert.ok(matches(items[3], 'CRON'));
    assert.ok(!matches(items[0], 'ime'));
});

test('every word must match', () => {
    assert.ok(matches(items[1], 'mail server'));
    assert.ok(!matches(items[1], 'mail tax'));
});

test('an empty query matches every item but finds nothing to offer', () => {
    assert.ok(matches(items[0], '   '));
    assert.deepEqual(search(items, ''), []);
});

test('search covers every item, not only one group, and ranks names first', () => {
    assert.deepEqual(search(items, 'email').map((i) => i.label), ['Email', 'Email templates']);
    assert.deepEqual(search(items, 'smtp').map((i) => i.label), ['Email']);
    assert.deepEqual(search(items, 'gateway').map((i) => i.label), ['Payments']);
});

test('a name that starts with the word comes before a match in the line', () => {
    const labels = search(items, 'the').map((i) => i.label);
    assert.deepEqual(labels, ['Email', 'Email templates', 'Scheduled tasks']);
    assert.deepEqual(search(items, 'tasks').map((i) => i.label), ['Scheduled tasks']);
    assert.deepEqual(search(items, 'store').map((i) => i.label), ['General', 'Email templates']);
});

test('the limit caps the matches', () => {
    assert.equal(search(items, 'e', 2).length, 2);
});
