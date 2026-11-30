/**
 * The server's rule for folder names, message for message (App\Support\Media\FolderName), so a
 * refusal shows as the name is typed instead of after a request. No DOM.
 */

// What PHP's trim() removes: the server trims with it before it checks.
const PHP_SPACE = /^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g;
const SHAPE = /^[\p{L}\p{N}][\p{L}\p{N} ._,()&'-]*$/u;

export const phpTrim = (value) => String(value).replace(PHP_SPACE, '');

/** The message the server gives for a folder name, or null when it is fine. */
export function folderNameError(name, max = 60) {
    const n = phpTrim(typeof name === 'string' ? name : '');
    // Counted in characters, not UTF-16 units, as the server counts them.
    const length = [...n].length;

    if (length < 1 || length > max) return `A folder name must be 1 to ${max} characters.`;
    if (!SHAPE.test(n) || n.endsWith('.')) {
        return "A folder name starts with a letter or number, uses only letters, numbers, spaces and . _ , ( ) & ' -, and does not end with a dot.";
    }

    return null;
}

/** Whether a sibling already holds the name, compared as the server compares it (any case). */
export function nameTaken(name, siblings = []) {
    const lower = phpTrim(name).toLowerCase();
    return siblings.some((s) => String(s).toLowerCase() === lower);
}
