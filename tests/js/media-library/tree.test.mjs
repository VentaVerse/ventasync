import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildTree, filterTree, ancestors, folderLabel } from '../../../resources/js/media-library/tree.js';

// Nested as the tree endpoint answers.
const nodes = [{
    path: 'media', name: 'media', count: 5, fixed: true, children: [
        { path: 'media/banners', name: 'banners', count: 1, children: [] },
        { path: 'media/products', name: 'products', count: 4, fixed: true, children: [
            { path: 'media/products/Demo', name: 'Demo', count: 2, children: [] },
            { path: 'media/products/demo', name: 'demo', count: 1, children: [] },
        ] },
    ],
}];

test('filtering keeps the folders a match sits in', () => {
    const keep = filterTree(buildTree(nodes), 'DEMO');
    assert.deepEqual([...keep].sort(), ['media', 'media/products', 'media/products/Demo', 'media/products/demo']);
});

test('folders differing by case stay separate', () => {
    const tree = buildTree(nodes);
    assert.equal(tree.get('media/products').children.length, 2);
    assert.equal(tree.get('media/products/Demo').count, 2);
    assert.equal(tree.get('media/products/demo').count, 1);
    assert.equal(tree.get('media/products/demo').parent, 'media/products');
});

test('the root reads Media and fixed folders are marked', () => {
    const tree = buildTree(nodes);
    assert.equal(tree.get('media').name, 'Media');
    assert.equal(tree.get('media').parent, null);
    assert.equal(tree.get('media/products').fixed, true);
    assert.equal(tree.get('media/banners').fixed, false);
});

test('ancestors and labels', () => {
    assert.deepEqual(ancestors('media/products/Demo'), ['media', 'media/products']);
    assert.equal(folderLabel('media/products/Demo'), 'Media / products / Demo');
});
