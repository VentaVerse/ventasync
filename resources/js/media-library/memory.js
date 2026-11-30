/**
 * What the library remembers between visits: the last folder for each kind of field and the
 * thumbnail size. Storage can be missing or refuse access (private windows, blocked site data),
 * so every access is guarded and forgetting is harmless.
 */

const PREFIX = 'media-library:';

function read(key) {
    try {
        return globalThis.localStorage.getItem(PREFIX + key);
    } catch {
        return null;
    }
}

function write(key, value) {
    try {
        globalThis.localStorage.setItem(PREFIX + key, value);
    } catch {
        // Not remembering is harmless.
    }
}

/** The remembered folder for a kind, or null when none is kept or it no longer exists. */
export function lastFolder(kind, exists) {
    const path = read(`last:${kind}`);
    try {
        return path && exists(path) ? path : null;
    } catch {
        return null;
    }
}

export function rememberFolder(kind, path) {
    write(`last:${kind}`, path);
}

export function thumbSize() {
    return read('size') === 'large' ? 'large' : 'small';
}

export function rememberThumbSize(size) {
    write('size', size === 'large' ? 'large' : 'small');
}
