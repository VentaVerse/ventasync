import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fold, matches } from '../../../resources/js/ui/search-menu.js';

test('an empty search matches every item', () => {
    assert.equal(matches('Bea Santos', ''), true);
    assert.equal(matches('Bea Santos', '   '), true);
});

test('a search matches any part of the name, whatever the case', () => {
    assert.equal(matches('Mark Villanueva', 'villa'), true);
    assert.equal(matches('Mark Villanueva', 'MARK V'), true);
    assert.equal(matches('Mark Villanueva', 'santos'), false);
});

test('accents and extra spaces do not stop a match', () => {
    assert.equal(matches('José  Peña', 'jose pena'), true);
    assert.equal(matches('Jose Pena', 'peña'), true);
    assert.equal(fold('  Niña   Ocampo '), 'nina ocampo');
});
