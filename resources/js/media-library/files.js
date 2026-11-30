/** Checks a chosen file before it is sent, so a refusal is instant, and the words for uses. No DOM. */

const TYPES = {
    jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif',
    mp4: 'video/mp4', mov: 'video/quicktime', webm: 'video/webm',
};

/** Whether a library item is a video, by the type the server gave it. */
export function isVideo(file) {
    return !!file && file.type === 'video';
}

/** A video with no media_files row: listed everywhere and marked "Not indexed". */
export function unindexed(file) {
    return isVideo(file) && file.indexed === false;
}

/**
 * Whether a view may select the file at this path. The Media library page (manage) selects
 * every listed file, an un-indexed video included, to rename, move or delete it. A picker keeps
 * to its accept list (empty: anything) and never offers an un-indexed video, since the gallery
 * takes only an indexed one.
 */
export function selectable(path, file, { manage = false, accept = [] } = {}) {
    if (manage) return true;
    return (accept.length === 0 || accept.includes(extensionOf(path))) && !unindexed(file);
}

/** The picture to draw for a library item: its thumb, else its file; none for a video. */
export function pictureOf(file) {
    if (!file || isVideo(file)) return null;
    return file.thumb || file.url || null;
}

function extensionOf(name) {
    return String(name || '').split('.').pop().toLowerCase();
}

function megabytes(bytes) {
    const mb = bytes / 1024 / 1024;
    return Number.isInteger(mb) ? String(mb) : mb.toFixed(1);
}

/** The MIME types an upload may be, from the extensions the server takes. */
export function typesFor(extensions = []) {
    return [...new Set(extensions.map((e) => TYPES[String(e).toLowerCase()]).filter(Boolean))];
}

/**
 * Splits chosen files into those worth sending and those refused, with the reason in the
 * server's words where it has them.
 */
export function checkFiles(files, { maxBytes, extensions = ['jpg', 'jpeg', 'png', 'webp'], videoMaxBytes = 0, videoExtensions = [] } = {}) {
    const ok = [];
    const refused = [];
    const allowed = typesFor(extensions);
    const videos = typesFor(videoExtensions);

    Array.from(files).forEach((file) => {
        const type = file.type || TYPES[extensionOf(file.name)] || '';
        const isVid = videos.includes(type);
        const cap = isVid ? videoMaxBytes : maxBytes;
        if (isVid && !videoMaxBytes) {
            refused.push({ file, reason: `${file.name} is not a JPG, PNG or WebP image.` });
        } else if (!isVid && !allowed.includes(type)) {
            // Where videos are taken, a file sent as one is told so; elsewhere only pictures are.
            const meant = videoExtensions.length > 0 && (type.startsWith('video/') || videoExtensions.includes(extensionOf(file.name)));
            refused.push({ file, reason: meant ? `${file.name} is not an MP4, MOV or WebM video.` : `${file.name} is not a JPG, PNG or WebP image.` });
        } else if (cap && file.size > cap) {
            refused.push({ file, reason: `${file.name} is larger than ${megabytes(cap)} MB.` });
        } else {
            ok.push(file);
        }
    });

    return { ok, refused };
}

export { megabytes };

/** A video's length as a player shows it: 0:12, 4:05, 1:02:03; '' when unknown. */
export function formatDuration(ms) {
    if (!Number.isFinite(ms) || ms <= 0) return '';
    const total = Math.max(1, Math.round(ms / 1000));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = String(total % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

const SINGULAR = {
    products: 'product',
    variations: 'Variation',
    categories: 'category',
    brands: 'brand',
    menus: 'menu',
    settings: 'setting',
    orders: 'order',
};

const one = (label) => SINGULAR[label] || String(label).replace(/s$/, '');

/** "Used by 2 products", or "Used in 3 places" when the users are mixed. */
export function usedByText({ total, label } = {}) {
    if (!total) return '';
    if (!label) return total === 1 ? 'Used in 1 place' : `Used in ${total} places`;
    return `Used by ${total} ${total === 1 ? one(label) : label}`;
}

/** "2 products", "1 brand": one kind of user and how many. */
export function kindCount({ label, count } = {}) {
    const n = Number(count) || 0;
    return `${n.toLocaleString('en-US')} ${n === 1 ? one(label) : label}`;
}

/** "2 products, 1 brand": every kind of user of one picture. */
export function usesText(uses = []) {
    return uses.filter((u) => u && u.count > 0).map(kindCount).join(', ');
}
