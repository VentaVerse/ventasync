/** The folder tree: the server's nested folders, flattened into a Map by path. No DOM. */

/**
 * @param {Array} nodes  [{ path, name, count, fixed, children }], as the tree endpoint gives them
 * @return {Map<string, {path, name, parent, count, fixed, children: string[]}>}
 */
export function buildTree(nodes) {
    const tree = new Map();
    const walk = (list, parent) => {
        (list || []).forEach((n) => {
            if (!n || typeof n.path !== 'string') return;
            tree.set(n.path, {
                path: n.path,
                name: parent === null ? 'Media' : n.name,
                parent,
                count: Number(n.count) || 0,
                fixed: Boolean(n.fixed),
                children: (n.children || []).map((c) => c.path),
            });
            walk(n.children, n.path);
        });
    };
    walk(nodes, null);
    return tree;
}

/** Folders whose name contains the term, plus every folder above them. */
export function filterTree(tree, term) {
    const needle = String(term || '').trim().toLowerCase();
    const keep = new Set();

    tree.forEach((node) => {
        if (needle !== '' && !node.name.toLowerCase().includes(needle)) return;
        keep.add(node.path);
        let parent = node.parent;
        while (parent !== null && tree.has(parent) && !keep.has(parent)) {
            keep.add(parent);
            parent = tree.get(parent).parent;
        }
    });

    return keep;
}

/** Every folder above a path, the library root first. */
export function ancestors(path) {
    const parts = String(path).split('/');
    return parts.slice(0, -1).map((_, i) => parts.slice(0, i + 1).join('/'));
}

/** "media/products/Demo" reads "Media / products / Demo": the root is always "Media", as the tree names it; other names keep their case. */
export function folderLabel(path) {
    const parts = String(path).split('/');
    if (parts[0]) parts[0] = 'Media';
    return parts.join(' / ');
}
