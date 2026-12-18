/**
 * Requests to the media library's endpoints. No DOM: the addresses and the CSRF token come in
 * through `config`, so the same code serves every page that hosts the library.
 *
 * The endpoints' own names are kept here, so the rest of the library speaks one language:
 * browse takes `folder`, sorts by `newest` or `name` and answers with `page` and `lastPage`;
 * usage takes `paths[]`; upload and import send `folder`; a new folder sends `parent`; delete is
 * a DELETE; a delete that holds pictures back is a 422 carrying `usage`.
 */

import { isPermissionDenied } from '../ui/permission-denied.js';

export class MediaApiError extends Error {
    constructor({ kind, status = 0, message = '', fields = {}, retryAfter = null, data = {} }) {
        super(message);
        this.name = 'MediaApiError';
        this.kind = kind;
        this.status = status;
        this.fields = fields;
        this.retryAfter = retryAfter;
        this.data = data;
    }
}

function kindOf(status, data) {
    if (status === 401 || status === 419) return 'unauthenticated';
    if (status === 403) return 'forbidden';
    if (status === 404) return 'not-found';
    if (status === 413) return 'too-large';
    if (status === 422 && data && data.usage && typeof data.usage === 'object') return 'in-use';
    if (status === 422) return 'validation';
    if (status === 429) return 'too-many';
    return 'server';
}

const FALLBACKS = {
    unauthenticated: 'Your session has ended. Sign in again.',
    forbidden: 'You are not allowed to do that.',
    'not-found': 'That could not be found.',
    'in-use': 'Something is using that picture.',
    'too-large': 'That is larger than the server accepts.',
    validation: 'Check what you entered and try again.',
    'too-many': 'Too many requests. Wait a moment and try again.',
    server: 'Something went wrong. Try again.',
};

const NETWORK = 'Could not reach the server. Check your connection.';

/** The error a refused answer stands for, however it was fetched. */
function failure(status, data, retryAfterHeader) {
    const kind = kindOf(status, data);
    const retry = Number.parseInt(retryAfterHeader ?? '', 10);

    return new MediaApiError({
        kind,
        status,
        message: data.message || FALLBACKS[kind],
        fields: data.errors || {},
        retryAfter: Number.isFinite(retry) ? retry : null,
        data: kind === 'in-use' ? data : {},
    });
}

/**
 * @param {object} config        { token, urls: { browse, tree, usage, upload, import, folder, rename, move, delete } }
 * @param {Function} fetchImpl   fetch, replaceable in tests
 * @param {Function} XhrImpl     XMLHttpRequest, for uploads that report progress
 */
export function createApi(config, fetchImpl = globalThis.fetch, XhrImpl = globalThis.XMLHttpRequest) {
    const urls = config.urls || {};
    const readHeaders = () => ({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' });

    async function send(url, { method = 'GET', query = null, body = null } = {}) {
        if (!url) throw new MediaApiError({ kind: 'forbidden', status: 403, message: FALLBACKS.forbidden });

        let target = url;
        if (query) {
            const params = new URLSearchParams();
            Object.entries(query).forEach(([key, value]) => {
                if (Array.isArray(value)) value.forEach((v) => params.append(`${key}[]`, String(v)));
                else if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
            });
            const text = params.toString();
            if (text) target += (url.includes('?') ? '&' : '?') + text;
        }

        const headers = readHeaders();
        const init = { method, headers, credentials: 'same-origin' };

        if (method !== 'GET') {
            headers['X-CSRF-TOKEN'] = config.token || '';
            if (body instanceof FormData) {
                init.body = body;
            } else {
                headers['Content-Type'] = 'application/json';
                init.body = JSON.stringify(body ?? {});
            }
        }

        let response;
        try {
            response = await fetchImpl(target, init);
        } catch {
            throw new MediaApiError({ kind: 'network', message: NETWORK });
        }

        let data = {};
        try {
            data = await response.json();
        } catch {
            data = {};
        }

        if (response.ok) return data;
        if (isPermissionDenied(response.status, data)) throw new MediaApiError({ kind: 'denied', status: 403 });

        throw failure(response.status, data || {}, response.headers?.get?.('Retry-After'));
    }

    /** The same POST as send(), through XMLHttpRequest so onProgress hears how much has gone (0 to 100). */
    function sendWithProgress(url, body, onProgress) {
        return new Promise((resolve, reject) => {
            const xhr = new XhrImpl();
            xhr.open('POST', url);
            Object.entries({ ...readHeaders(), 'X-CSRF-TOKEN': config.token || '' })
                .forEach(([name, value]) => xhr.setRequestHeader(name, value));
            xhr.withCredentials = true;

            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable && e.total > 0) onProgress(Math.min(100, Math.round((e.loaded / e.total) * 100)));
            };
            xhr.onerror = () => reject(new MediaApiError({ kind: 'network', message: NETWORK }));
            xhr.onload = () => {
                let data = {};
                try {
                    data = JSON.parse(xhr.responseText || '{}') || {};
                } catch {
                    data = {};
                }
                if (xhr.status >= 200 && xhr.status < 300) {
                    onProgress(100);
                    resolve(data);
                    return;
                }
                reject(failure(xhr.status, data, xhr.getResponseHeader('Retry-After')));
            };
            xhr.send(body);
        });
    }

    return {
        has: (endpoint) => Boolean(urls[endpoint]),
        /** The folders as the server nests them: [{ path, name, count, fixed, children }]. */
        tree: () => send(urls.tree),
        browse: ({ folder, q, sort, page } = {}) =>
            send(urls.browse, { query: { folder, q, sort: sort === 'name' ? 'name' : 'newest', page } }),
        upload(files, folder, { onProgress } = {}) {
            const form = new FormData();
            Array.from(files).forEach((file) => form.append('files[]', file));
            form.append('folder', folder);
            if (onProgress && XhrImpl && urls.upload) return sendWithProgress(urls.upload, form, onProgress);
            return send(urls.upload, { method: 'POST', body: form });
        },
        importUrl: (url, folder) => send(urls.import, { method: 'POST', body: { url, folder } }),
        makeFolder: (parent, name) => send(urls.folder, { method: 'POST', body: { parent, name } }),
        rename: (path, name) => send(urls.rename, { method: 'POST', body: { path, name } }),
        move: (paths, to) => send(urls.move, { method: 'POST', body: { paths, to } }),
        remove: (paths) => send(urls.delete, { method: 'DELETE', body: { paths } }),
        /**
         * Many pictures' uses, path => { total, label, uses }, in requests of at most `chunk`
         * paths (the endpoint takes up to the move limit), one after another.
         */
        async usageMany(paths, chunk = 200) {
            const all = {};
            for (let i = 0; i < paths.length; i += chunk) {
                Object.assign(all, await send(urls.usage, { query: { paths: paths.slice(i, i + chunk) } }));
            }
            return all;
        },
        /** One picture's uses: { total, label, uses: [{ label, count }] }. */
        async usage(path) {
            const data = await send(urls.usage, { query: { paths: [path] } });
            return data[path] || { total: 0, label: null, uses: [] };
        },
    };
}
