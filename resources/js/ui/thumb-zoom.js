/*
 * The picture zoom: a button.thumb-zoom wrapping a small picture opens a larger copy beside it on
 * hover, keyboard focus or a tap, on the left when the right has no room. It closes when the
 * pointer leaves, focus moves on, Escape is pressed, the page scrolls or a tap lands elsewhere.
 * data-zoom-src names a larger copy (else the small picture's own), data-zoom-name the caption.
 * Text goes on the page through textContent only.
 */

export function placeZoom(rect, size, viewport, gap = 12, edge = 8) {
    let left = rect.right + gap;
    let flipped = false;
    if (left + size.width > viewport.width - edge) {
        left = rect.left - size.width - gap;
        flipped = true;
    }
    if (left < edge) left = edge;
    let top = rect.top + rect.height / 2 - size.height / 2;
    top = Math.max(edge, Math.min(top, viewport.height - size.height - edge));

    return { left: Math.round(left), top: Math.round(top), flipped };
}

export function zoomSource(button) {
    const small = button.querySelector('img');
    const own = small ? (small.currentSrc || small.src || small.getAttribute('src') || '') : '';
    const big = (button.getAttribute('data-zoom-src') || '').trim();

    return { small: own, big: big !== '' ? big : own };
}

export function zoomName(button) {
    const named = button.getAttribute('data-zoom-name');
    if (named !== null && named.trim() !== '') return named.trim();
    const small = button.querySelector('img');

    return small ? (small.getAttribute('alt') || '').trim() : '';
}

export function mountThumbZoom(doc, win) {
    if (!doc.querySelector('.thumb-zoom')) return null;

    const box = doc.createElement('div');
    box.className = 'thumb-zoom__box';
    box.hidden = true;
    box.setAttribute('aria-hidden', 'true');
    const img = doc.createElement('img');
    img.className = 'thumb-zoom__img';
    img.alt = '';
    const name = doc.createElement('p');
    name.className = 'thumb-zoom__name';
    box.append(img, name);
    doc.body.append(box);

    let current = null;
    let pressing = false;

    function show(button) {
        const src = zoomSource(button);
        if (src.small === '') return;
        if (current && current !== button) current.classList.remove('is-open');
        current = button;
        button.classList.add('is-open');
        img.src = src.small;
        if (src.big !== src.small) {
            const pre = new win.Image();
            pre.onload = () => { if (current === button) img.src = src.big; };
            pre.src = src.big;
        }
        name.textContent = zoomName(button);
        name.hidden = name.textContent === '';
        box.hidden = false;
        const spot = placeZoom(button.getBoundingClientRect(), { width: box.offsetWidth, height: box.offsetHeight }, { width: win.innerWidth, height: win.innerHeight });
        box.style.left = spot.left + 'px';
        box.style.top = spot.top + 'px';
        box.classList.toggle('is-left', spot.flipped);
        win.requestAnimationFrame(() => { if (current === button) box.classList.add('is-on'); });
    }

    function hide() {
        if (current) current.classList.remove('is-open');
        current = null;
        box.classList.remove('is-on');
        box.hidden = true;
    }

    function focusVisible(el) {
        try { return el.matches(':focus-visible'); } catch (e) { return false; }
    }

    function zoomOf(target) {
        return target && target.closest ? target.closest('.thumb-zoom') : null;
    }

    doc.addEventListener('pointerover', (ev) => {
        if (ev.pointerType !== 'mouse') return;
        const button = zoomOf(ev.target);
        if (button && button !== current) show(button);
    });
    doc.addEventListener('pointerout', (ev) => {
        if (ev.pointerType !== 'mouse') return;
        const button = zoomOf(ev.target);
        if (!button || button !== current) return;
        if (ev.relatedTarget && button.contains(ev.relatedTarget)) return;
        if (doc.activeElement !== button || !focusVisible(button)) hide();
    });
    doc.addEventListener('pointerdown', (ev) => {
        pressing = true;
        if (current && !zoomOf(ev.target)) hide();
    }, true);
    doc.addEventListener('focusin', (ev) => {
        const button = zoomOf(ev.target);
        if (button && button === ev.target && !pressing) show(button);
    });
    doc.addEventListener('focusout', (ev) => {
        if (ev.target === current) hide();
    });
    doc.addEventListener('click', (ev) => {
        pressing = false;
        const button = zoomOf(ev.target);
        if (!button) return;
        ev.preventDefault();
        ev.stopPropagation();
        if (ev.pointerType === 'mouse') { if (current !== button) show(button); return; }
        if (current === button) hide(); else show(button);
    }, true);
    doc.addEventListener('keydown', (ev) => {
        pressing = false;
        if (ev.key === 'Escape' && current) hide();
    });
    doc.addEventListener('scroll', () => { if (current) hide(); }, { capture: true, passive: true });
    win.addEventListener('resize', () => { if (current) hide(); });

    return { box, show, hide, current: () => current };
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => mountThumbZoom(document, window));
    else mountThumbZoom(document, window);
}
