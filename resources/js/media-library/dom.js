/** The one DOM helper the library builds every element with. */

export function h(tag, attrs = {}, ...kids) {
    const el = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([key, value]) => {
        if (value === null || value === undefined || value === false) return;
        if (key === 'class') el.className = value;
        else if (key === 'text') el.textContent = value;
        else if (key.startsWith('on') && typeof value === 'function') el.addEventListener(key.slice(2), value);
        else el.setAttribute(key, value === true ? '' : value);
    });
    kids.flat().forEach((kid) => {
        if (kid === null || kid === undefined || kid === false) return;
        el.append(typeof kid === 'object' ? kid : String(kid));
    });
    return el;
}

/**
 * ' mlib--standalone' on a page that does not load the admin UI kit, as its settings say
 * (<x-media-library standalone />), else ''. Such a page gets the library's own copy of the
 * controls; every other page draws them with the kit.
 */
export function hostClass() {
    try {
        const node = document.getElementById('media-library-config');
        return node && JSON.parse(node.textContent || '{}').standalone === true ? ' mlib--standalone' : '';
    } catch {
        return '';
    }
}
